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

/**
 * Copia o arquivo enviado para a pasta com um nome aleatório e devolve
 * [nome no disco, tipo]. $mover é move_uploaded_file (nos testes, copy).
 */
function gravar_arquivo(array $arquivo, callable $mover): array
{
    $tipo = tipo_real($arquivo['tmp_name']);
    if (!isset(FOTO_TIPOS[$tipo])) {
        throw new InvalidArgumentException('Tipo de foto não permitido.');
    }
    $pasta = pasta_fotos();
    if (!is_dir($pasta)) {
        mkdir($pasta, 0755, true);
    }
    $nome = bin2hex(random_bytes(16)) . '.' . FOTO_TIPOS[$tipo];
    if (!$mover($arquivo['tmp_name'], $pasta . '/' . $nome)) {
        throw new RuntimeException('Não foi possível gravar a foto no servidor.');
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

/** Grava a foto (arquivo + linha no banco) e devolve o id. A foto já deve ter sido validada. */
function salvar_foto(mysqli $conn, int $denuncia_id, array $arquivo, ?string $legenda,
                     ?callable $mover = null): int
{
    [$nome, $tipo] = gravar_arquivo($arquivo, $mover ?? 'move_uploaded_file');
    $legenda = legenda_limpa($legenda);
    $original = mb_substr(basename((string) $arquivo['name']), 0, 255);
    $tamanho = (int) filesize(pasta_fotos() . '/' . $nome);
    try {
        $stmt = mysqli_prepare($conn, 'INSERT INTO fotos (denuncia_id, arquivo, nome_original, legenda, tipo_mime, tamanho_bytes)
            VALUES (?, ?, ?, ?, ?, ?)');
        mysqli_stmt_bind_param($stmt, 'issssi', $denuncia_id, $nome, $original, $legenda, $tipo, $tamanho);
        mysqli_stmt_execute($stmt);
    } catch (Throwable $erro) {
        apagar_arquivo($nome); // não deixa arquivo órfão se o banco recusar
        throw $erro;
    }
    return (int) mysqli_insert_id($conn);
}

function fotos_da_denuncia(mysqli $conn, int $denuncia_id): array
{
    $stmt = mysqli_prepare($conn, 'SELECT * FROM fotos WHERE denuncia_id = ? ORDER BY id');
    mysqli_stmt_bind_param($stmt, 'i', $denuncia_id);
    mysqli_stmt_execute($stmt);
    return mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
}

/** A foto com o autor e o status da sua denúncia (para conferir permissões). */
function buscar_foto(mysqli $conn, int $foto_id): ?array
{
    $stmt = mysqli_prepare($conn, 'SELECT f.*, d.autor_id, d.status
        FROM fotos f JOIN denuncias d ON d.id = f.denuncia_id WHERE f.id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $foto_id);
    mysqli_stmt_execute($stmt);
    return mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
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
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ii', $id, $autor_id);
    mysqli_stmt_execute($stmt);
    return mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
}

/**
 * Troca o arquivo de uma foto: grava o novo e só depois apaga o antigo.
 * Retorna false (sem mexer em nada) se a denúncia não é mais pendente do autor.
 */
function trocar_foto(mysqli $conn, int $foto_id, int $autor_id, array $arquivo, ?callable $mover = null): bool
{
    mysqli_begin_transaction($conn);
    $nome = null;
    try {
        $travada = travar_pendente_do_autor($conn, $foto_id, $autor_id, true);
        if ($travada === null) {
            mysqli_rollback($conn);
            return false;
        }
        [$nome, $tipo] = gravar_arquivo($arquivo, $mover ?? 'move_uploaded_file');
        $original = mb_substr(basename((string) $arquivo['name']), 0, 255);
        $tamanho = (int) filesize(pasta_fotos() . '/' . $nome);
        $stmt = mysqli_prepare($conn, 'UPDATE fotos SET arquivo = ?, nome_original = ?, tipo_mime = ?, tamanho_bytes = ?,
            enviado_em = NOW() WHERE id = ?');
        mysqli_stmt_bind_param($stmt, 'sssii', $nome, $original, $tipo, $tamanho, $foto_id);
        mysqli_stmt_execute($stmt);
        mysqli_commit($conn);
    } catch (Throwable $erro) {
        mysqli_rollback($conn);
        if ($nome !== null) {
            apagar_arquivo($nome); // o banco recusou: a foto antiga continua valendo
        }
        throw $erro;
    }
    apagar_arquivo($travada['arquivo']);
    return true;
}

/** Muda a legenda. Retorna false se a denúncia não é mais pendente do autor. */
function salvar_legenda(mysqli $conn, int $foto_id, int $autor_id, ?string $legenda): bool
{
    $legenda = legenda_limpa($legenda);
    mysqli_begin_transaction($conn);
    try {
        if (travar_pendente_do_autor($conn, $foto_id, $autor_id, true) === null) {
            mysqli_rollback($conn);
            return false;
        }
        $stmt = mysqli_prepare($conn, 'UPDATE fotos SET legenda = ? WHERE id = ?');
        mysqli_stmt_bind_param($stmt, 'si', $legenda, $foto_id);
        mysqli_stmt_execute($stmt);
        mysqli_commit($conn);
        return true;
    } catch (Throwable $erro) {
        mysqli_rollback($conn);
        throw $erro;
    }
}

function remover_foto(mysqli $conn, int $foto_id): void
{
    $foto = buscar_foto($conn, $foto_id);
    if ($foto === null) {
        return;
    }
    $stmt = mysqli_prepare($conn, 'DELETE FROM fotos WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $foto_id);
    mysqli_stmt_execute($stmt);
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
 * Salva várias fotos numa denúncia, tudo ou nada: se qualquer uma falhar, as
 * linhas são desfeitas (rollback), os arquivos já gravados são apagados e o
 * erro sobe para a página. Deve rodar dentro de uma transação aberta.
 */
function salvar_fotos_ou_desfazer(mysqli $conn, int $denuncia_id, array $arquivos, ?callable $mover): void
{
    $existentes = array_column(fotos_da_denuncia($conn, $denuncia_id), 'arquivo');
    try {
        foreach ($arquivos as $arquivo) {
            salvar_foto($conn, $denuncia_id, $arquivo, null, $mover);
        }
        mysqli_commit($conn);
    } catch (Throwable $erro) {
        $novos = array_diff(array_column(fotos_da_denuncia($conn, $denuncia_id), 'arquivo'), $existentes);
        mysqli_rollback($conn);
        array_map('apagar_arquivo', $novos);
        throw $erro;
    }
}

/** Cria a denúncia já com as fotos: se algo falhar, não fica nem a denúncia nem arquivo. */
function criar_denuncia_com_fotos(mysqli $conn, array $limpos, int $autor_id, array $arquivos,
                                  ?callable $mover = null): int
{
    mysqli_begin_transaction($conn);
    try {
        $id = inserir_denuncia($conn, $limpos, $autor_id);
    } catch (Throwable $erro) {
        mysqli_rollback($conn);
        throw $erro;
    }
    salvar_fotos_ou_desfazer($conn, $id, $arquivos, $mover);
    return $id;
}

/**
 * Acrescenta fotos a uma denúncia, tudo ou nada. Retorna false (sem gravar nada)
 * se a denúncia não é mais pendente do autor.
 */
function adicionar_fotos(mysqli $conn, int $denuncia_id, int $autor_id, array $arquivos, ?callable $mover = null): bool
{
    mysqli_begin_transaction($conn);
    try {
        if (travar_pendente_do_autor($conn, $denuncia_id, $autor_id) === null) {
            mysqli_rollback($conn);
            return false;
        }
    } catch (Throwable $erro) {
        mysqli_rollback($conn);
        throw $erro;
    }
    salvar_fotos_ou_desfazer($conn, $denuncia_id, $arquivos, $mover);
    return true;
}

/**
 * Exclusão feita pelo cidadão: só a própria denúncia e só enquanto pendente,
 * conferido no próprio DELETE. Os arquivos só são apagados se a linha saiu.
 */
function excluir_denuncia_pendente(mysqli $conn, int $id, int $autor_id): bool
{
    $arquivos = array_column(fotos_da_denuncia($conn, $id), 'arquivo');
    $stmt = mysqli_prepare($conn, "DELETE FROM denuncias WHERE id = ? AND autor_id = ? AND status = 'pendente'");
    mysqli_stmt_bind_param($stmt, 'ii', $id, $autor_id);
    mysqli_stmt_execute($stmt);
    if (mysqli_stmt_affected_rows($stmt) === 0) {
        return false;
    }
    array_map('apagar_arquivo', $arquivos);
    return true;
}

/** Exclui a denúncia: primeiro os arquivos das fotos, depois a linha (fotos e histórico vão em cascata). */
function excluir_denuncia(mysqli $conn, int $id): void
{
    $arquivos = array_column(fotos_da_denuncia($conn, $id), 'arquivo');
    $stmt = mysqli_prepare($conn, 'DELETE FROM denuncias WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    array_map('apagar_arquivo', $arquivos);
}
