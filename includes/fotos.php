<?php
// Fotos das denúncias: envio (upload), troca, legenda e remoção.
// Regras do relatório (Tabela 5): JPG, PNG ou WEBP conferidos pelo conteúdo
// com finfo, até 2 MB cada, até 5 por denúncia, nome aleatório no servidor.

require_once __DIR__ . '/denuncias.php';

const FOTO_MAX_BYTES = 2 * 1024 * 1024;
const FOTO_MAX_POR_DENUNCIA = 5;
const FOTO_TIPOS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

/** Pasta onde as fotos ficam no disco (os testes trocam por uma pasta temporária). */
function pasta_fotos(): string
{
    return getenv('FISCALIZA_UPLOADS') ?: __DIR__ . '/../uploads/denuncias';
}

/** Endereço público de uma foto, para usar no <img src>. */
function url_foto(string $arquivo): string
{
    return '/fiscaliza/uploads/denuncias/' . rawurlencode($arquivo);
}

/**
 * Transforma $_FILES['fotos'] (campo com "multiple") numa lista de
 * ['name', 'tmp_name', 'size', 'error'], sem os campos deixados vazios.
 */
function arquivos_enviados(mixed $campo): array
{
    if (!is_array($campo) || !isset($campo['name'], $campo['tmp_name'], $campo['size'], $campo['error'])) {
        return [];
    }
    $lista = [];
    foreach ((array) $campo['name'] as $i => $nome) {
        $erro = (int) ($campo['error'][$i] ?? UPLOAD_ERR_NO_FILE);
        if ($erro === UPLOAD_ERR_NO_FILE || !is_string($nome)) {
            continue;
        }
        $lista[] = [
            'name'     => $nome,
            'tmp_name' => (string) ($campo['tmp_name'][$i] ?? ''),
            'size'     => (int) ($campo['size'][$i] ?? 0),
            'error'    => $erro,
        ];
    }
    return $lista;
}

/** Converte valores do php.ini como "40M" em bytes. */
function ini_bytes(string $valor): int
{
    $numero = (int) $valor;
    return match (strtoupper(substr(trim($valor), -1))) {
        'G' => $numero * 1024 ** 3,
        'M' => $numero * 1024 ** 2,
        'K' => $numero * 1024,
        default => $numero,
    };
}

/**
 * O envio passou do post_max_size? Nesse caso o PHP descarta tudo e o $_POST
 * chega vazio (até o token CSRF some), então a página avisa em vez de dizer
 * "sessão expirada".
 */
function envio_grande_demais(array $server, array $post): bool
{
    return ($server['REQUEST_METHOD'] ?? '') === 'POST'
        && $post === []
        && (int) ($server['CONTENT_LENGTH'] ?? 0) > ini_bytes((string) ini_get('post_max_size'));
}

/** Tipo real do arquivo, lido do conteúdo (não da extensão nem do navegador). */
function tipo_real(string $caminho): string
{
    return is_file($caminho) ? (string) finfo_file(finfo_open(FILEINFO_MIME_TYPE), $caminho) : '';
}

/** Mensagem de erro da foto, ou null se ela pode ser aceita. */
function validar_foto(array $arquivo): ?string
{
    $nome = limpar_texto($arquivo['name'] ?? '') ?: 'enviada';
    $erro = (int) ($arquivo['error'] ?? UPLOAD_ERR_NO_FILE);

    if ($erro === UPLOAD_ERR_INI_SIZE || $erro === UPLOAD_ERR_FORM_SIZE
        || ($erro === UPLOAD_ERR_OK && (int) $arquivo['size'] > FOTO_MAX_BYTES)) {
        return "A foto $nome passa de 2 MB.";
    }
    if ($erro !== UPLOAD_ERR_OK) {
        return "Não foi possível receber a foto $nome. Tente de novo.";
    }
    if (!isset(FOTO_TIPOS[tipo_real($arquivo['tmp_name'])])) {
        return "A foto $nome não é JPG, PNG ou WEBP.";
    }
    return null;
}

/** Erros de um conjunto de fotos novas, considerando as que a denúncia já tem. */
function validar_fotos(array $arquivos, int $ja_existentes): array
{
    $erros = [];
    if ($ja_existentes + count($arquivos) > FOTO_MAX_POR_DENUNCIA) {
        $erros[] = 'Cada denúncia pode ter no máximo 5 fotos.';
    }
    foreach ($arquivos as $arquivo) {
        $erro = validar_foto($arquivo);
        if ($erro !== null) {
            $erros[] = $erro;
        }
    }
    return $erros;
}

/** Mensagens devolvidas pelas funções que mexem nas fotos (a página mostra a que vier). */
const MSG_NAO_PODE_ALTERAR = 'Esta denúncia não pode mais ser alterada.';
const MSG_FOTOS_FALHARAM = 'Não foi possível salvar as fotos. Tente de novo.';
const MSG_TROCA_FALHOU = 'Não foi possível trocar a foto. Tente de novo.';

/**
 * Copia o arquivo enviado para a pasta com um nome aleatório e devolve
 * [nome no disco, tipo], ou null se o tipo não for permitido ou a cópia falhar.
 * $mover é move_uploaded_file (nos testes, copy ou outra função de teste).
 */
function gravar_arquivo(array $arquivo, callable $mover): ?array
{
    $tipo = tipo_real($arquivo['tmp_name']);
    if (!isset(FOTO_TIPOS[$tipo])) {
        return null;
    }
    $pasta = pasta_fotos();
    if (!is_dir($pasta)) {
        mkdir($pasta, 0755, true);
    }
    $nome = bin2hex(random_bytes(16)) . '.' . FOTO_TIPOS[$tipo];
    if (!$mover($arquivo['tmp_name'], $pasta . '/' . $nome)) {
        error_log('Fiscaliza.ai – não foi possível gravar a foto ' . $nome);
        return null;
    }
    return [$nome, $tipo];
}

function apagar_arquivo(string $arquivo): void
{
    $caminho = pasta_fotos() . '/' . basename($arquivo);
    if (is_file($caminho)) {
        unlink($caminho);
    }
}

/** Apaga uma lista de arquivos de foto. */
function apagar_arquivos(array $arquivos): void
{
    foreach ($arquivos as $arquivo) {
        apagar_arquivo($arquivo);
    }
}

/**
 * Confirma a transação. Se o banco recusar o commit, apaga os arquivos novos
 * (o banco desfaz as linhas, então eles ficariam esquecidos na pasta) e mostra
 * a página de erro.
 */
function confirmar_ou_apagar(mysqli $conn, array $arquivos_novos): void
{
    if (!mysqli_commit($conn)) {
        apagar_arquivos($arquivos_novos);
        falha_banco($conn, 'confirmar fotos');
    }
}

/** Legenda opcional: limpa, até 150 caracteres (validada antes por erro_legenda). */
function legenda_limpa(?string $legenda): ?string
{
    $legenda = limpar_texto($legenda);
    return $legenda === '' ? null : $legenda;
}

function erro_legenda(?string $legenda): ?string
{
    return mb_strlen(limpar_texto($legenda)) > 150 ? 'A legenda pode ter no máximo 150 caracteres.' : null;
}

/**
 * Grava a foto (arquivo + linha no banco) e devolve o id, ou 0 se algo falhar.
 * Se o banco recusar, o arquivo já copiado é apagado (não fica órfão).
 * A foto já deve ter sido validada.
 */
function salvar_foto(mysqli $conn, int $denuncia_id, array $arquivo, ?string $legenda,
                     ?callable $mover = null): int
{
    // Prepara antes de copiar: se o banco falhar aqui, nenhum arquivo fica para trás.
    $stmt = preparar($conn, 'INSERT INTO fotos (denuncia_id, arquivo, nome_original, legenda, tipo_mime, tamanho_bytes)
        VALUES (?, ?, ?, ?, ?, ?)');
    $gravado = gravar_arquivo($arquivo, $mover ?? 'move_uploaded_file');
    if ($gravado === null) {
        return 0;
    }
    [$nome, $tipo] = $gravado;
    $legenda = legenda_limpa($legenda);
    $original = mb_substr(basename((string) $arquivo['name']), 0, 255);
    $tamanho = (int) filesize(pasta_fotos() . '/' . $nome);
    mysqli_stmt_bind_param($stmt, 'issssi', $denuncia_id, $nome, $original, $legenda, $tipo, $tamanho);
    if (!executar($stmt)) {
        error_log('Fiscaliza.ai – banco recusou a foto: ' . mysqli_errno($conn) . ' ' . mysqli_error($conn));
        apagar_arquivo($nome);
        return 0;
    }
    return (int) mysqli_insert_id($conn);
}

function fotos_da_denuncia(mysqli $conn, int $denuncia_id): array
{
    $stmt = preparar($conn, 'SELECT * FROM fotos WHERE denuncia_id = ? ORDER BY id');
    mysqli_stmt_bind_param($stmt, 'i', $denuncia_id);
    executar_ou_parar($conn, $stmt);
    return mysqli_fetch_all(resultado($conn, $stmt), MYSQLI_ASSOC);
}

/** A foto com o autor e o status da sua denúncia (para conferir permissões). */
function buscar_foto(mysqli $conn, int $foto_id): ?array
{
    $stmt = preparar($conn, 'SELECT f.*, d.autor_id, d.status
        FROM fotos f JOIN denuncias d ON d.id = f.denuncia_id WHERE f.id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $foto_id);
    executar_ou_parar($conn, $stmt);
    return mysqli_fetch_assoc(resultado($conn, $stmt));
}

/**
 * Dentro de uma transação aberta: trava a linha da denúncia e confere, no banco,
 * que ela é do autor e ainda está pendente. Assim nenhuma foto entra, muda ou
 * troca de legenda no instante em que um agente aprova (a aprovação trava a
 * mesma linha). Recebe o id da denúncia ou, com $pela_foto, o id de uma foto.
 */
function travar_pendente_do_autor(mysqli $conn, int $id, int $autor_id, bool $pela_foto = false): ?array
{
    $sql = $pela_foto
        ? "SELECT d.id, f.arquivo FROM fotos f JOIN denuncias d ON d.id = f.denuncia_id
           WHERE f.id = ? AND d.autor_id = ? AND d.status = 'pendente' FOR UPDATE"
        : "SELECT d.id FROM denuncias d WHERE d.id = ? AND d.autor_id = ? AND d.status = 'pendente' FOR UPDATE";
    $stmt = preparar($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ii', $id, $autor_id);
    executar_ou_parar($conn, $stmt);
    return mysqli_fetch_assoc(resultado($conn, $stmt));
}

/**
 * Troca o arquivo de uma foto: grava o novo e só depois apaga o antigo.
 * Devolve null quando deu certo, ou a mensagem para mostrar (sem mudar nada).
 */
function trocar_foto(mysqli $conn, int $foto_id, int $autor_id, array $arquivo, ?callable $mover = null): ?string
{
    iniciar_transacao($conn);
    $travada = travar_pendente_do_autor($conn, $foto_id, $autor_id, true);
    if ($travada === null) {
        mysqli_rollback($conn);
        return MSG_NAO_PODE_ALTERAR;
    }
    // Prepara antes de copiar: se o banco falhar aqui, nenhum arquivo fica para trás.
    $stmt = preparar($conn, 'UPDATE fotos SET arquivo = ?, nome_original = ?, tipo_mime = ?, tamanho_bytes = ?,
        enviado_em = NOW() WHERE id = ?');
    $gravado = gravar_arquivo($arquivo, $mover ?? 'move_uploaded_file');
    if ($gravado === null) {
        mysqli_rollback($conn);
        return MSG_TROCA_FALHOU;
    }
    [$nome, $tipo] = $gravado;
    $original = mb_substr(basename((string) $arquivo['name']), 0, 255);
    $tamanho = (int) filesize(pasta_fotos() . '/' . $nome);
    mysqli_stmt_bind_param($stmt, 'sssii', $nome, $original, $tipo, $tamanho, $foto_id);
    if (!executar($stmt)) {
        error_log('Fiscaliza.ai – banco recusou a troca: ' . mysqli_errno($conn) . ' ' . mysqli_error($conn));
        mysqli_rollback($conn);
        apagar_arquivo($nome); // o banco recusou: a foto antiga continua valendo
        return MSG_TROCA_FALHOU;
    }
    confirmar_ou_apagar($conn, [$nome]);
    apagar_arquivo($travada['arquivo']);
    return null;
}

/** Muda a legenda. Retorna false se a denúncia não é mais pendente do autor. */
function salvar_legenda(mysqli $conn, int $foto_id, int $autor_id, ?string $legenda): bool
{
    $legenda = legenda_limpa($legenda);
    iniciar_transacao($conn);
    if (travar_pendente_do_autor($conn, $foto_id, $autor_id, true) === null) {
        mysqli_rollback($conn);
        return false;
    }
    $stmt = preparar($conn, 'UPDATE fotos SET legenda = ? WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'si', $legenda, $foto_id);
    executar_ou_parar($conn, $stmt);
    confirmar_transacao($conn);
    return true;
}

function remover_foto(mysqli $conn, int $foto_id): void
{
    $foto = buscar_foto($conn, $foto_id);
    if ($foto === null) {
        return;
    }
    $stmt = preparar($conn, 'DELETE FROM fotos WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $foto_id);
    executar_ou_parar($conn, $stmt);
    apagar_arquivo($foto['arquivo']);
}

/** Enviar, trocar e mudar legenda: só o autor, enquanto a denúncia está pendente. */
function pode_gerenciar_fotos(array $denuncia, ?array $usuario): bool
{
    return pode_editar_denuncia($denuncia, $usuario);
}

/** Remover: o autor enquanto pendente, ou agente/admin (foto imprópria) em qualquer status. */
function pode_remover_foto(array $denuncia, ?array $usuario): bool
{
    return pode_editar_denuncia($denuncia, $usuario) || eh_equipe($usuario);
}

/**
 * Salva várias fotos numa denúncia, tudo ou nada, dentro de uma transação já
 * aberta: se qualquer uma falhar, desfaz tudo (rollback), apaga os arquivos já
 * copiados e devolve false. Se todas entrarem, confirma e devolve true.
 */
function salvar_fotos_ou_desfazer(mysqli $conn, int $denuncia_id, array $arquivos, ?callable $mover): bool
{
    $existentes = array_column(fotos_da_denuncia($conn, $denuncia_id), 'arquivo');
    foreach ($arquivos as $arquivo) {
        if (salvar_foto($conn, $denuncia_id, $arquivo, null, $mover) === 0) {
            $novos = array_diff(array_column(fotos_da_denuncia($conn, $denuncia_id), 'arquivo'), $existentes);
            mysqli_rollback($conn);
            apagar_arquivos($novos);
            return false;
        }
    }
    confirmar_ou_apagar($conn, array_diff(array_column(fotos_da_denuncia($conn, $denuncia_id), 'arquivo'), $existentes));
    return true;
}

/**
 * Cria a denúncia já com as fotos. Devolve o id, ou 0 se algo falhar
 * (nesse caso não fica nem a denúncia nem arquivo).
 */
function criar_denuncia_com_fotos(mysqli $conn, array $limpos, int $autor_id, array $arquivos,
                                  ?callable $mover = null): int
{
    iniciar_transacao($conn);
    $id = inserir_denuncia($conn, $limpos, $autor_id);
    return salvar_fotos_ou_desfazer($conn, $id, $arquivos, $mover) ? $id : 0;
}

/**
 * Acrescenta fotos a uma denúncia, tudo ou nada. Devolve null quando deu certo,
 * ou a mensagem para mostrar (denúncia que não é mais pendente do autor, ou falha).
 */
function adicionar_fotos(mysqli $conn, int $denuncia_id, int $autor_id, array $arquivos, ?callable $mover = null): ?string
{
    iniciar_transacao($conn);
    if (travar_pendente_do_autor($conn, $denuncia_id, $autor_id) === null) {
        mysqli_rollback($conn);
        return MSG_NAO_PODE_ALTERAR;
    }
    return salvar_fotos_ou_desfazer($conn, $denuncia_id, $arquivos, $mover) ? null : MSG_FOTOS_FALHARAM;
}

/**
 * Exclusão feita pelo cidadão: só a própria denúncia e só enquanto pendente,
 * conferido no próprio DELETE. Os arquivos só são apagados se a linha saiu.
 */
function excluir_denuncia_pendente(mysqli $conn, int $id, int $autor_id): bool
{
    $arquivos = array_column(fotos_da_denuncia($conn, $id), 'arquivo');
    $stmt = preparar($conn, "DELETE FROM denuncias WHERE id = ? AND autor_id = ? AND status = 'pendente'");
    mysqli_stmt_bind_param($stmt, 'ii', $id, $autor_id);
    executar_ou_parar($conn, $stmt);
    if (mysqli_stmt_affected_rows($stmt) === 0) {
        return false;
    }
    apagar_arquivos($arquivos);
    return true;
}

/** Exclui a denúncia: primeiro os arquivos das fotos, depois a linha (fotos e histórico vão em cascata). */
function excluir_denuncia(mysqli $conn, int $id): void
{
    $arquivos = array_column(fotos_da_denuncia($conn, $id), 'arquivo');
    $stmt = preparar($conn, 'DELETE FROM denuncias WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    executar_ou_parar($conn, $stmt);
    apagar_arquivos($arquivos);
}
