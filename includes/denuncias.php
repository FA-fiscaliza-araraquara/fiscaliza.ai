<?php
// Consultas e auxiliares de denúncias.

require_once __DIR__ . '/../config/conexao.php';
require_once __DIR__ . '/cadastros.php';
require_once __DIR__ . '/seguranca.php';

/** Status que aparecem publicamente (denúncias aprovadas por um agente). */
const STATUS_PUBLICOS = ['aberta', 'em_andamento', 'resolvida'];

/** Lista dos status públicos para usar em "status IN (...)" (valores fixos do código, não do usuário). */
function sql_status_publicos(): string
{
    return "'" . implode("', '", STATUS_PUBLICOS) . "'";
}

/** Nome do status em linguagem simples, para qualquer morador entender. */
function rotulo_status(string $status): string
{
    $rotulos = [
        'pendente'     => 'Aguardando avaliação',
        'rejeitada'    => 'Recusada',
        'aberta'       => 'Publicada',
        'em_andamento' => 'Em andamento',
        'resolvida'    => 'Resolvida',
    ];
    return $rotulos[$status] ?? $status;
}

/** Ícone (Bootstrap Icons) de cada status. */
function icone_status(string $status): string
{
    $icones = [
        'pendente'     => 'hourglass-split',
        'rejeitada'    => 'x-circle',
        'aberta'       => 'megaphone',
        'em_andamento' => 'tools',
        'resolvida'    => 'check-circle',
    ];
    return $icones[$status] ?? 'circle';
}

/** Selo do status: cor + ícone + texto (nunca só a cor, para quem não diferencia cores). */
function selo_status(string $status): string
{
    return '<span class="badge-status badge-status-' . e($status) . '">'
        . '<i class="bi bi-' . e(icone_status($status)) . '" aria-hidden="true"></i> '
        . e(rotulo_status($status)) . '</span>';
}

/** Como cada estado de um passo da barra de progresso é lido pelo leitor de tela. */
const ESTADOS_PROGRESSO = [
    'feita'    => 'concluído',
    'atual'    => 'acontecendo agora',
    'futura'   => 'ainda não aconteceu',
    'recusada' => 'recusada',
];

/**
 * Título de um item do histórico: "Enviada" no primeiro, "Atualização" quando o
 * status não mudou (comentário ou prioridade), um texto próprio quando a
 * denúncia voltou atrás, ou o novo status.
 */
function titulo_historico(array $passo): string
{
    $de = $passo['status_anterior'];
    $para = $passo['status_novo'];
    if ($de === null) {
        return 'Enviada';
    }
    if ($de === $para) {
        return 'Atualização';
    }
    if ($para === 'aberta' && in_array($de, ['em_andamento', 'resolvida'], true)) {
        return 'Voltou a aguardar o início';
    }
    if ($de === 'resolvida' && $para === 'em_andamento') {
        return 'Reaberta';
    }
    return rotulo_status($para);
}

/**
 * Texto embaixo de um passo da barra: a data em que aconteceu, "agora" (passo
 * atual), "aguardando" (ainda não chegou) ou "pulada" (a denúncia foi resolvida
 * direto da publicada, sem passar por "em andamento").
 */
function texto_data_etapa(array $etapa): string
{
    if ($etapa['data'] !== null) {
        return formatar_data($etapa['data']);
    }
    $textos = ['feita' => 'pulada', 'atual' => 'agora'];
    return $textos[$etapa['estado']] ?? 'aguardando';
}

/** Data mais recente em que o histórico registrou a mudança para $status (ou null). */
function data_do_status(array $historico, string $status): ?string
{
    $data = null;
    foreach ($historico as $passo) {
        if ($passo['status_novo'] === $status) {
            $data = $passo['criado_em']; // o histórico vem do mais antigo para o mais novo
        }
    }
    return $data;
}

/**
 * Passos da barra "Em que pé está" da página da denúncia. Cada passo:
 * ['titulo', 'estado' (feita, atual, futura ou recusada), 'data' (ou null), 'icone'].
 * Recusada mostra só dois passos: enviada e recusada.
 */
function etapas_progresso(array $denuncia, array $historico): array
{
    $status = $denuncia['status'];
    $enviada = ['titulo' => 'Enviada', 'estado' => 'feita', 'data' => $denuncia['criado_em'], 'icone' => 'check-lg'];
    if ($status === 'rejeitada') {
        return [$enviada, ['titulo' => 'Recusada', 'estado' => 'recusada',
            'data' => data_do_status($historico, 'rejeitada'), 'icone' => 'x-lg']];
    }

    $publicada = in_array($status, STATUS_PUBLICOS, true);
    $andamento = $status === 'em_andamento';
    $resolvida = $status === 'resolvida';
    return [
        $enviada,
        ['titulo' => 'Conferida e publicada', 'estado' => $publicada ? 'feita' : 'atual',
            'data' => $publicada ? $denuncia['publicado_em'] : null,
            'icone' => $publicada ? 'check-lg' : 'hourglass-split'],
        ['titulo' => 'Em andamento', 'estado' => $resolvida ? 'feita' : ($andamento ? 'atual' : 'futura'),
            'data' => $resolvida || $andamento ? data_do_status($historico, 'em_andamento') : null,
            'icone' => $resolvida ? 'check-lg' : 'tools'],
        ['titulo' => 'Resolvida', 'estado' => $resolvida ? 'feita' : 'futura',
            'data' => $resolvida ? $denuncia['resolvido_em'] : null,
            'icone' => $resolvida ? 'check-lg' : 'flag'],
    ];
}

function rotulo_prioridade(string $prioridade): string
{
    $rotulos = ['baixa' => 'Baixa', 'media' => 'Média', 'alta' => 'Alta', 'urgente' => 'Urgente'];
    return $rotulos[$prioridade] ?? $prioridade;
}

/** Quantidade de denúncias públicas por status, mais o total. */
function estatisticas_publicas(mysqli $conn): array
{
    $numeros = array_fill_keys(STATUS_PUBLICOS, 0);
    $resultado = consultar_ou_parar($conn, 'SELECT status, COUNT(*) AS qtd FROM denuncias
        WHERE status IN (' . sql_status_publicos() . ') GROUP BY status');
    while ($linha = mysqli_fetch_assoc($resultado)) {
        $numeros[$linha['status']] = (int) $linha['qtd'];
    }
    $numeros['total'] = array_sum($numeros);
    return $numeros;
}

/** Últimas denúncias publicadas, da mais recente para a mais antiga. */
function ultimas_denuncias_publicadas(mysqli $conn, int $limite): array
{
    $stmt = preparar($conn, "SELECT d.id, d.titulo, d.status, d.publicado_em,
            c.nome AS categoria, c.icone, b.nome AS bairro
        FROM denuncias d
        JOIN categorias c ON c.id = d.categoria_id
        JOIN bairros b ON b.id = d.bairro_id
        WHERE d.status IN (" . sql_status_publicos() . ")
        ORDER BY d.publicado_em DESC, d.id DESC
        LIMIT ?");
    mysqli_stmt_bind_param($stmt, 'i', $limite);
    executar_ou_parar($conn, $stmt);
    return mysqli_fetch_all(resultado($conn, $stmt), MYSQLI_ASSOC);
}

// ---------------------------------------------------------------------------
// Etapa 4: registro, edição, permissões e listas
// ---------------------------------------------------------------------------

/** [id => nome] das categorias ou bairros ativos, mais $incluir_id (o atual, na edição). */
function opcoes_ativas(mysqli $conn, string $tabela, int $incluir_id = 0): array
{
    if (!tabela_permitida($tabela)) {
        return [];
    }
    $stmt = preparar($conn, "SELECT id, nome FROM $tabela WHERE ativo = 1 OR id = ? ORDER BY nome");
    mysqli_stmt_bind_param($stmt, 'i', $incluir_id);
    executar_ou_parar($conn, $stmt);
    $opcoes = [];
    foreach (mysqli_fetch_all(resultado($conn, $stmt), MYSQLI_ASSOC) as $linha) {
        $opcoes[(int) $linha['id']] = $linha['nome'];
    }
    return $opcoes;
}

/**
 * Tipos de problema (categorias ativas) para os quadrados do formulário, com o
 * ícone, os mais comuns primeiro: contam só as denúncias publicadas (pendentes e
 * recusadas não mudam a ordem). Empate: a ordem do cadastro. $incluir_id
 * mantém a categoria da denúncia em edição, mesmo se desativada.
 * Devolve [['id' => int, 'nome' => string, 'icone' => string], ...].
 */
function tipos_de_problema(mysqli $conn, int $incluir_id = 0): array
{
    $stmt = preparar($conn, "SELECT c.id, c.nome, c.icone, COUNT(d.id) AS usos
        FROM categorias c
        LEFT JOIN denuncias d ON d.categoria_id = c.id AND d.status IN ('aberta', 'em_andamento', 'resolvida')
        WHERE c.ativo = 1 OR c.id = ?
        GROUP BY c.id, c.nome, c.icone
        ORDER BY usos DESC, c.id");
    mysqli_stmt_bind_param($stmt, 'i', $incluir_id);
    executar_ou_parar($conn, $stmt);
    $tipos = [];
    foreach (mysqli_fetch_all(resultado($conn, $stmt), MYSQLI_ASSOC) as $linha) {
        $tipos[] = ['id' => (int) $linha['id'], 'nome' => $linha['nome'], 'icone' => $linha['icone'] ?: 'tag'];
    }
    return $tipos;
}

/**
 * Valida os campos da denúncia. $atual é a denúncia em edição: a categoria e o
 * bairro dela continuam valendo mesmo se tiverem sido desativados depois.
 */
function validar_denuncia(mysqli $conn, array $dados, ?array $atual = null): array
{
    $referencia = limpar_texto($dados['ponto_referencia'] ?? '');
    $limpos = [
        'titulo'           => limpar_texto($dados['titulo'] ?? ''),
        'descricao'        => limpar_texto_longo($dados['descricao'] ?? ''),
        'endereco'         => limpar_texto($dados['endereco'] ?? ''),
        'ponto_referencia' => $referencia === '' ? null : $referencia,
        'categoria_id'     => (int) somente_digitos((string) ($dados['categoria_id'] ?? '')),
        'bairro_id'        => (int) somente_digitos((string) ($dados['bairro_id'] ?? '')),
    ];
    if (!ctype_digit((string) ($dados['categoria_id'] ?? ''))) {
        $limpos['categoria_id'] = 0;
    }
    if (!ctype_digit((string) ($dados['bairro_id'] ?? ''))) {
        $limpos['bairro_id'] = 0;
    }
    $erros = [];

    $tamanho = mb_strlen($limpos['titulo']);
    if ($tamanho < 5 || $tamanho > 120) {
        $erros['titulo'] = 'Informe um título (5 a 120 caracteres).';
    }
    $tamanho = mb_strlen($limpos['descricao']);
    if ($tamanho < 20 || $tamanho > 2000) {
        $erros['descricao'] = 'Descreva o problema (20 a 2000 caracteres).';
    }
    $tamanho = mb_strlen($limpos['endereco']);
    if ($tamanho < 5 || $tamanho > 200) {
        $erros['endereco'] = 'Informe o endereço (5 a 200 caracteres).';
    }
    if ($referencia !== '' && mb_strlen($referencia) > 200) {
        $erros['ponto_referencia'] = 'O ponto de referência pode ter no máximo 200 caracteres.';
    }
    if (!isset(opcoes_ativas($conn, 'categorias', (int) ($atual['categoria_id'] ?? 0))[$limpos['categoria_id']])) {
        $erros['categoria_id'] = 'Escolha uma categoria.';
    }
    if (!isset(opcoes_ativas($conn, 'bairros', (int) ($atual['bairro_id'] ?? 0))[$limpos['bairro_id']])) {
        $erros['bairro_id'] = 'Escolha um bairro.';
    }
    return ['erros' => $erros, 'limpos' => $limpos];
}

/**
 * Grava a denúncia como pendente e o primeiro passo do histórico, SEM abrir
 * transação (quem chama decide). Retorna o id.
 */
function inserir_denuncia(mysqli $conn, array $limpos, int $autor_id): int
{
    $stmt = preparar($conn, "INSERT INTO denuncias
        (titulo, descricao, endereco, ponto_referencia, categoria_id, bairro_id, autor_id, status)
        VALUES (?, ?, ?, ?, ?, ?, ?, 'pendente')");
    mysqli_stmt_bind_param($stmt, 'ssssiii', $limpos['titulo'], $limpos['descricao'], $limpos['endereco'],
        $limpos['ponto_referencia'], $limpos['categoria_id'], $limpos['bairro_id'], $autor_id);
    executar_ou_parar($conn, $stmt);
    $id = (int) mysqli_insert_id($conn);

    $stmt = preparar($conn, "INSERT INTO historico (denuncia_id, usuario_id, status_anterior, status_novo, comentario)
        VALUES (?, ?, NULL, 'pendente', 'Denúncia enviada.')");
    mysqli_stmt_bind_param($stmt, 'ii', $id, $autor_id);
    executar_ou_parar($conn, $stmt);
    return $id;
}

/**
 * Grava a denúncia e o histórico numa transação: ou entram os dois, ou nenhum.
 * (Se o banco falhar no meio, a página de erro aparece e o MySQL desfaz a
 * transação ao fechar a conexão.)
 */
function criar_denuncia(mysqli $conn, array $limpos, int $autor_id): int
{
    iniciar_transacao($conn);
    $id = inserir_denuncia($conn, $limpos, $autor_id);
    confirmar_transacao($conn);
    return $id;
}

/**
 * Grava a edição do autor. A condição "é do autor e ainda está pendente" vai no
 * próprio SQL: se um agente aprovou no meio tempo, nada muda e retorna false.
 */
function atualizar_denuncia(mysqli $conn, int $id, int $autor_id, array $limpos): bool
{
    $stmt = preparar($conn, "UPDATE denuncias SET titulo = ?, descricao = ?, endereco = ?,
        ponto_referencia = ?, categoria_id = ?, bairro_id = ?
        WHERE id = ? AND autor_id = ? AND status = 'pendente'");
    mysqli_stmt_bind_param($stmt, 'ssssiiii', $limpos['titulo'], $limpos['descricao'], $limpos['endereco'],
        $limpos['ponto_referencia'], $limpos['categoria_id'], $limpos['bairro_id'], $id, $autor_id);
    executar_ou_parar($conn, $stmt);
    if (mysqli_stmt_affected_rows($stmt) > 0) {
        return true;
    }
    // Nada mudou: ou não pode, ou o autor salvou sem alterar nada (aí ainda é dele e pendente).
    $denuncia = buscar_denuncia($conn, $id);
    return $denuncia !== null && (int) $denuncia['autor_id'] === $autor_id && $denuncia['status'] === 'pendente';
}

/** A denúncia com categoria, ícone, bairro, autor e agente; null se não existir. */
function buscar_denuncia(mysqli $conn, int $id): ?array
{
    $stmt = preparar($conn, "SELECT d.*, c.nome AS categoria, c.icone, b.nome AS bairro,
            a.nome AS autor_nome, g.nome AS agente_nome
        FROM denuncias d
        JOIN categorias c ON c.id = d.categoria_id
        JOIN bairros b ON b.id = d.bairro_id
        JOIN usuarios a ON a.id = d.autor_id
        LEFT JOIN usuarios g ON g.id = d.agente_id
        WHERE d.id = ?");
    mysqli_stmt_bind_param($stmt, 'i', $id);
    executar_ou_parar($conn, $stmt);
    return mysqli_fetch_assoc(resultado($conn, $stmt));
}

function eh_autor(array $denuncia, ?array $usuario): bool
{
    return $usuario !== null && (int) $denuncia['autor_id'] === (int) $usuario['id'];
}

function eh_equipe(?array $usuario): bool
{
    return nivel_permitido($usuario, ['agente', 'admin']);
}

/** Publicadas: todos. Pendentes e rejeitadas: o autor, agentes e admins. */
function pode_ver_denuncia(array $denuncia, ?array $usuario): bool
{
    return in_array($denuncia['status'], STATUS_PUBLICOS, true)
        || eh_autor($denuncia, $usuario)
        || eh_equipe($usuario);
}

/** Só o autor, e só enquanto a denúncia está pendente. */
function pode_editar_denuncia(array $denuncia, ?array $usuario): bool
{
    return $denuncia['status'] === 'pendente' && eh_autor($denuncia, $usuario);
}

/** Passos do histórico, do mais antigo para o mais recente, com o nome de quem fez. */
function historico_denuncia(mysqli $conn, int $denuncia_id): array
{
    $stmt = preparar($conn, "SELECT h.*, u.nome AS usuario_nome, u.nivel AS usuario_nivel
        FROM historico h JOIN usuarios u ON u.id = h.usuario_id
        WHERE h.denuncia_id = ? ORDER BY h.criado_em, h.id");
    mysqli_stmt_bind_param($stmt, 'i', $denuncia_id);
    executar_ou_parar($conn, $stmt);
    return mysqli_fetch_all(resultado($conn, $stmt), MYSQLI_ASSOC);
}

/** WHERE da lista pública. Filtros opcionais: busca, categoria_id, bairro_id, status (só os públicos). */
function filtro_publicas(array $filtros): array
{
    $sql = 'd.status IN (' . sql_status_publicos() . ')';
    $tipos = '';
    $valores = [];
    if (($filtros['busca'] ?? '') !== '') {
        // Procura no título, na descrição e no nome do bairro (a busca da página inicial é por bairro).
        $termo = termo_like($filtros['busca']);
        $sql .= ' AND (d.titulo LIKE ? OR d.descricao LIKE ?
            OR d.bairro_id IN (SELECT id FROM bairros WHERE nome LIKE ?))';
        $tipos .= 'sss';
        array_push($valores, $termo, $termo, $termo);
    }
    foreach (['categoria_id', 'bairro_id'] as $campo) {
        if ((int) ($filtros[$campo] ?? 0) > 0) {
            $sql .= " AND d.$campo = ?";
            $tipos .= 'i';
            $valores[] = (int) $filtros[$campo];
        }
    }
    if (in_array($filtros['status'] ?? null, STATUS_PUBLICOS, true)) {
        $sql .= ' AND d.status = ?';
        $tipos .= 's';
        $valores[] = $filtros['status'];
    }
    return [$sql, $tipos, $valores];
}

/** Executa um SELECT preparado com tipos/valores possivelmente vazios. */
function consultar(mysqli $conn, string $sql, string $tipos, array $valores): mysqli_result
{
    $stmt = preparar($conn, $sql);
    if ($tipos !== '') {
        mysqli_stmt_bind_param($stmt, $tipos, ...$valores);
    }
    executar_ou_parar($conn, $stmt);
    return resultado($conn, $stmt);
}

function listar_publicas(mysqli $conn, array $filtros, array $ordem, array $paginacao): array
{
    [$where, $tipos, $valores] = filtro_publicas($filtros);
    $sql = "SELECT d.id, d.titulo, d.status, d.prioridade, d.publicado_em,
            c.nome AS categoria, c.icone, b.nome AS bairro,
            (SELECT COUNT(*) FROM fotos f WHERE f.denuncia_id = d.id) AS total_fotos,
            (SELECT f.arquivo FROM fotos f WHERE f.denuncia_id = d.id ORDER BY f.id LIMIT 1) AS capa
        FROM denuncias d
        JOIN categorias c ON c.id = d.categoria_id
        JOIN bairros b ON b.id = d.bairro_id
        WHERE $where
        ORDER BY {$ordem['sql']}, d.id DESC
        LIMIT ? OFFSET ?";
    array_push($valores, $paginacao['limite'], $paginacao['offset']);
    return mysqli_fetch_all(consultar($conn, $sql, $tipos . 'ii', $valores), MYSQLI_ASSOC);
}

function contar_publicas(mysqli $conn, array $filtros): int
{
    [$where, $tipos, $valores] = filtro_publicas($filtros);
    return (int) mysqli_fetch_row(consultar($conn, "SELECT COUNT(*) FROM denuncias d WHERE $where", $tipos, $valores))[0];
}

/** WHERE de "Minhas denúncias": do autor, com filtro de status opcional. */
function filtro_do_autor(int $autor_id, ?string $status): array
{
    $sql = 'd.autor_id = ?';
    $tipos = 'i';
    $valores = [$autor_id];
    if (in_array($status, ['pendente', 'rejeitada', 'aberta', 'em_andamento', 'resolvida'], true)) {
        $sql .= ' AND d.status = ?';
        $tipos .= 's';
        $valores[] = $status;
    }
    return [$sql, $tipos, $valores];
}

function listar_do_autor(mysqli $conn, int $autor_id, ?string $status, array $ordem, array $paginacao): array
{
    [$where, $tipos, $valores] = filtro_do_autor($autor_id, $status);
    $sql = "SELECT d.id, d.titulo, d.status, d.motivo_rejeicao, d.criado_em,
            COALESCE(d.atualizado_em, d.criado_em) AS ultima_atualizacao,
            c.nome AS categoria, c.icone, b.nome AS bairro
        FROM denuncias d
        JOIN categorias c ON c.id = d.categoria_id
        JOIN bairros b ON b.id = d.bairro_id
        WHERE $where
        ORDER BY {$ordem['sql']}, d.id DESC
        LIMIT ? OFFSET ?";
    array_push($valores, $paginacao['limite'], $paginacao['offset']);
    return mysqli_fetch_all(consultar($conn, $sql, $tipos . 'ii', $valores), MYSQLI_ASSOC);
}

function contar_do_autor(mysqli $conn, int $autor_id, ?string $status): int
{
    [$where, $tipos, $valores] = filtro_do_autor($autor_id, $status);
    return (int) mysqli_fetch_row(consultar($conn, "SELECT COUNT(*) FROM denuncias d WHERE $where", $tipos, $valores))[0];
}
