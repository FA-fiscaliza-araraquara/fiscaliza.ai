<?php
// Relatórios (Tabela 6 do relatório do projeto). Só leitura: cada relatório tem
// uma função que lista (com ordenação por lista branca e, quando há, paginação)
// e outra que conta ou soma os totais com os mesmos filtros.

require_once __DIR__ . '/moderacao.php';
require_once __DIR__ . '/listagem.php';
require_once __DIR__ . '/usuarios.php';

/**
 * Colunas ordenáveis de cada relatório (lista branca: chave da URL => expressão SQL).
 * "x IS NULL, x" deixa os valores vazios ("—") sempre por último, nos dois sentidos,
 * porque a direção (ASC/DESC) só é acrescentada ao último termo.
 */
const ORDEM_REL_DENUNCIAS = [
    'codigo' => 'd.id', 'titulo' => 'd.titulo', 'categoria' => 'c.nome', 'bairro' => 'b.nome',
    'status' => 'd.status', 'prioridade' => SQL_ORDEM_PRIORIDADE, 'enviada' => 'd.criado_em',
    'publicada' => 'd.publicado_em IS NULL, d.publicado_em',
];
const ORDEM_REL_BAIRROS = [
    'bairro' => 'bairro', 'regiao' => 'regiao IS NULL, regiao', 'abertas' => 'abertas',
    'em_andamento' => 'em_andamento', 'resolvidas' => 'resolvidas', 'total' => 'total',
];
const ORDEM_REL_CATEGORIAS = [
    'categoria' => 'categoria', 'total' => 'total', 'resolvidas' => 'resolvidas',
    'percentual' => 'percentual_ordem IS NULL, percentual_ordem',
];
const ORDEM_REL_AGENTES = [
    'nome' => 'nome_completo', 'nivel' => 'u.nivel', 'avaliadas' => 'avaliadas', 'aprovadas' => 'aprovadas',
    'rejeitadas' => 'rejeitadas', 'resolvidas' => 'resolvidas', 'dias' => 'dias_ordem IS NULL, dias_ordem',
];
const ORDEM_REL_USUARIOS = [
    'nome' => 'nome_completo', 'email' => 'u.email', 'nivel' => 'u.nivel', 'situacao' => 'u.ativo',
    'cadastro' => 'u.criado_em', 'denuncias' => 'total_denuncias',
];

/** Data Y-m-d válida (checkdate) e com ano entre 2000 e 2100, ou null. */
function data_ou_null(string $data): ?string
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $data, $p) || !checkdate((int) $p[2], (int) $p[3], (int) $p[1])) {
        return null;
    }
    $ano = (int) $p[1];
    return ($ano >= 2000 && $ano <= 2100) ? $data : null;
}

/**
 * Período do filtro (campos "De" e "Até", opcionais e inclusivos).
 * Data inválida ou período invertido é ignorado, com um aviso para a página.
 */
function periodo_valido(string $de, string $ate): array
{
    $de = trim($de);
    $ate = trim($ate);
    $de_ok = data_ou_null($de);
    $ate_ok = data_ou_null($ate);
    $aviso = null;
    if (($de !== '' && $de_ok === null) || ($ate !== '' && $ate_ok === null)) {
        $aviso = 'Data inválida no período: essa data foi ignorada.';
    }
    if ($de_ok !== null && $ate_ok !== null && $de_ok > $ate_ok) {
        return ['de' => null, 'ate' => null, 'aviso' => 'A data inicial não pode ser depois da final.'];
    }
    return ['de' => $de_ok, 'ate' => $ate_ok, 'aviso' => $aviso];
}

/**
 * Trecho de WHERE para o período sobre $coluna (DATETIME). "Até" é inclusivo:
 * vira "< dia seguinte". Retorna [sql, tipos, valores] (sql vazio se sem período).
 */
function sql_periodo(string $coluna, array $filtros): array
{
    $sql = '';
    $tipos = '';
    $valores = [];
    if (!empty($filtros['de'])) {
        $sql .= " AND $coluna >= ?";
        $tipos .= 's';
        $valores[] = $filtros['de'] . ' 00:00:00';
    }
    if (!empty($filtros['ate'])) {
        $sql .= " AND $coluna < ?";
        $tipos .= 's';
        $valores[] = date('Y-m-d', strtotime($filtros['ate'] . ' +1 day')) . ' 00:00:00';
    }
    return [$sql, $tipos, $valores];
}

/** Percentual com uma casa decimal; null quando não há total (evita divisão por zero). */
function percentual(int $parte, int $total): ?float
{
    return $total > 0 ? round(100 * $parte / $total, 1) : null;
}

// ---------------------------------------------------------------------------
// Denúncias (detalhado)
// ---------------------------------------------------------------------------

/** WHERE do relatório de denúncias: período, status, categoria e bairro (todos opcionais). */
function filtro_relatorio_denuncias(array $filtros): array
{
    [$sql, $tipos, $valores] = sql_periodo('d.criado_em', $filtros);
    $sql = '1 = 1' . $sql;
    if (in_array($filtros['status'] ?? null, STATUS_FILA, true)) {
        $sql .= ' AND d.status = ?';
        $tipos .= 's';
        $valores[] = $filtros['status'];
    }
    foreach (['categoria_id', 'bairro_id'] as $campo) {
        if ((int) ($filtros[$campo] ?? 0) > 0) {
            $sql .= " AND d.$campo = ?";
            $tipos .= 'i';
            $valores[] = (int) $filtros[$campo];
        }
    }
    return [$sql, $tipos, $valores];
}

function relatorio_denuncias(mysqli $conn, array $filtros, array $ordem, array $paginacao): array
{
    [$where, $tipos, $valores] = filtro_relatorio_denuncias($filtros);
    $sql = "SELECT d.id, d.titulo, d.status, d.prioridade, d.criado_em, d.publicado_em,
            c.nome AS categoria, b.nome AS bairro
        FROM denuncias d
        JOIN categorias c ON c.id = d.categoria_id
        JOIN bairros b ON b.id = d.bairro_id
        WHERE $where
        ORDER BY {$ordem['sql']}, d.id DESC
        LIMIT ? OFFSET ?";
    array_push($valores, $paginacao['limite'], $paginacao['offset']);
    return mysqli_fetch_all(consultar($conn, $sql, $tipos . 'ii', $valores), MYSQLI_ASSOC);
}

function contar_relatorio_denuncias(mysqli $conn, array $filtros): int
{
    [$where, $tipos, $valores] = filtro_relatorio_denuncias($filtros);
    return (int) mysqli_fetch_row(consultar($conn, "SELECT COUNT(*) FROM denuncias d WHERE $where", $tipos, $valores))[0];
}

// ---------------------------------------------------------------------------
// Por bairro e por categoria (só denúncias públicas)
// ---------------------------------------------------------------------------

/**
 * Subconsulta com as contagens de denúncias públicas agrupadas por $coluna
 * (bairro_id ou categoria_id), já com o filtro de período.
 */
function sql_contagens_publicas(string $coluna, array $filtros): array
{
    [$periodo, $tipos, $valores] = sql_periodo('criado_em', $filtros);
    $sql = "SELECT $coluna AS chave,
            SUM(status = 'aberta') AS abertas,
            SUM(status = 'em_andamento') AS em_andamento,
            SUM(status = 'resolvida') AS resolvidas,
            COUNT(*) AS total
        FROM denuncias
        WHERE status IN (" . sql_status_publicos() . ")$periodo
        GROUP BY $coluna";
    return [$sql, $tipos, $valores];
}

/** FROM/WHERE do relatório por bairro (com busca e a opção de mostrar bairros zerados). */
function base_por_bairro(array $filtros): array
{
    [$contagens, $tipos, $valores] = sql_contagens_publicas('bairro_id', $filtros);
    $sql = "FROM bairros b LEFT JOIN ($contagens) x ON x.chave = b.id WHERE 1 = 1";
    if (($filtros['busca'] ?? '') !== '') {
        $termo = termo_like($filtros['busca']);
        $sql .= ' AND (b.nome LIKE ? OR b.regiao LIKE ?)';
        $tipos .= 'ss';
        array_push($valores, $termo, $termo);
    }
    if (empty($filtros['todos'])) {
        $sql .= ' AND x.total > 0';
    }
    return [$sql, $tipos, $valores];
}

/** Colunas: id, bairro, regiao, abertas, em_andamento, resolvidas, total (ordenáveis pelos apelidos). */
function relatorio_por_bairro(mysqli $conn, array $filtros, array $ordem, array $paginacao): array
{
    [$base, $tipos, $valores] = base_por_bairro($filtros);
    $sql = "SELECT b.id, b.nome AS bairro, b.regiao,
            COALESCE(x.abertas, 0) AS abertas, COALESCE(x.em_andamento, 0) AS em_andamento,
            COALESCE(x.resolvidas, 0) AS resolvidas, COALESCE(x.total, 0) AS total
        $base
        ORDER BY {$ordem['sql']}, b.nome
        LIMIT ? OFFSET ?";
    array_push($valores, $paginacao['limite'], $paginacao['offset']);
    return mysqli_fetch_all(consultar($conn, $sql, $tipos . 'ii', $valores), MYSQLI_ASSOC);
}

function contar_relatorio_por_bairro(mysqli $conn, array $filtros): int
{
    [$base, $tipos, $valores] = base_por_bairro($filtros);
    return (int) mysqli_fetch_row(consultar($conn, "SELECT COUNT(*) $base", $tipos, $valores))[0];
}

/** Soma das colunas do relatório por bairro, com os mesmos filtros. */
function totais_por_bairro(mysqli $conn, array $filtros): array
{
    [$base, $tipos, $valores] = base_por_bairro($filtros);
    $linha = mysqli_fetch_assoc(consultar($conn, "SELECT COALESCE(SUM(x.abertas), 0) AS abertas,
            COALESCE(SUM(x.em_andamento), 0) AS em_andamento, COALESCE(SUM(x.resolvidas), 0) AS resolvidas,
            COALESCE(SUM(x.total), 0) AS total $base", $tipos, $valores));
    return array_map('intval', $linha);
}

/**
 * Todas as categorias, com total de denúncias públicas, resolvidas e o percentual
 * resolvido (float com uma casa, ou null quando não há denúncias).
 * Chaves de ordenação úteis: categoria, total, resolvidas, percentual_ordem.
 */
function relatorio_por_categoria(mysqli $conn, array $filtros, array $ordem): array
{
    [$contagens, $tipos, $valores] = sql_contagens_publicas('categoria_id', $filtros);
    $sql = "SELECT c.id, c.nome AS categoria, c.icone, c.ativo,
            COALESCE(x.total, 0) AS total, COALESCE(x.resolvidas, 0) AS resolvidas,
            x.resolvidas / NULLIF(x.total, 0) AS percentual_ordem
        FROM categorias c LEFT JOIN ($contagens) x ON x.chave = c.id
        ORDER BY {$ordem['sql']}, c.nome";
    $linhas = mysqli_fetch_all(consultar($conn, $sql, $tipos, $valores), MYSQLI_ASSOC);
    foreach ($linhas as &$linha) {
        $linha['percentual'] = percentual((int) $linha['resolvidas'], (int) $linha['total']);
    }
    return $linhas;
}

function totais_por_categoria(mysqli $conn, array $filtros): array
{
    [$contagens, $tipos, $valores] = sql_contagens_publicas('categoria_id', $filtros);
    $linha = mysqli_fetch_assoc(consultar($conn, "SELECT COALESCE(SUM(x.total), 0) AS total,
            COALESCE(SUM(x.resolvidas), 0) AS resolvidas FROM ($contagens) x", $tipos, $valores));
    $total = (int) $linha['total'];
    $resolvidas = (int) $linha['resolvidas'];
    return ['total' => $total, 'resolvidas' => $resolvidas, 'percentual' => percentual($resolvidas, $total)];
}

// ---------------------------------------------------------------------------
// Desempenho dos agentes (só admin)
// ---------------------------------------------------------------------------

/**
 * Uma linha por agente ou admin (ativos e inativos), com o que cada um fez,
 * lido do histórico: aprovadas (pendente → aberta), rejeitadas (pendente →
 * rejeitada), avaliadas (as duas somadas) e resolvidas (denúncias diferentes
 * que ele levou para "resolvida"; reabrir e resolver de novo conta uma vez).
 * dias_medios: média de dias entre o envio e a resolução das denúncias
 * resolvidas em que ele é o responsável (float com uma casa, ou null).
 * O período vale para a data da ação (e para a data de resolução no tempo médio).
 * Chaves de ordenação: nome_completo, avaliadas, aprovadas, rejeitadas, resolvidas, dias_ordem.
 */
function relatorio_desempenho(mysqli $conn, array $filtros, array $ordem): array
{
    [$periodo_h, $tipos_h, $valores_h] = sql_periodo('criado_em', $filtros);
    [$periodo_r, $tipos_r, $valores_r] = sql_periodo('resolvido_em', $filtros);
    $sql = "SELECT u.id, CONCAT(u.nome, ' ', u.sobrenome) AS nome_completo, u.nivel, u.ativo,
            COALESCE(h.aprovadas, 0) + COALESCE(h.rejeitadas, 0) AS avaliadas,
            COALESCE(h.aprovadas, 0) AS aprovadas, COALESCE(h.rejeitadas, 0) AS rejeitadas,
            COALESCE(h.resolvidas, 0) AS resolvidas, t.dias AS dias_ordem
        FROM usuarios u
        LEFT JOIN (
            SELECT usuario_id,
                SUM(status_anterior = 'pendente' AND status_novo = 'aberta') AS aprovadas,
                SUM(status_anterior = 'pendente' AND status_novo = 'rejeitada') AS rejeitadas,
                COUNT(DISTINCT CASE WHEN status_novo = 'resolvida' AND status_anterior <> 'resolvida'
                    THEN denuncia_id END) AS resolvidas
            FROM historico WHERE 1 = 1$periodo_h
            GROUP BY usuario_id
        ) h ON h.usuario_id = u.id
        LEFT JOIN (
            SELECT agente_id, AVG(TIMESTAMPDIFF(SECOND, criado_em, resolvido_em)) / 86400 AS dias
            FROM denuncias
            WHERE status = 'resolvida' AND agente_id IS NOT NULL AND resolvido_em IS NOT NULL$periodo_r
            GROUP BY agente_id
        ) t ON t.agente_id = u.id
        WHERE u.nivel IN ('agente', 'admin')
        ORDER BY {$ordem['sql']}, nome_completo";
    $linhas = mysqli_fetch_all(consultar($conn, $sql, $tipos_h . $tipos_r, [...$valores_h, ...$valores_r]), MYSQLI_ASSOC);
    foreach ($linhas as &$linha) {
        $linha['dias_medios'] = $linha['dias_ordem'] === null ? null : round((float) $linha['dias_ordem'], 1);
    }
    return $linhas;
}

// ---------------------------------------------------------------------------
// Usuários (só admin)
// ---------------------------------------------------------------------------

/** WHERE do relatório de usuários: busca, nível, situação ('1'/'0') e período de cadastro. */
function filtro_relatorio_usuarios(array $filtros): array
{
    [$sql, $tipos, $valores] = sql_periodo('u.criado_em', $filtros);
    $sql = '1 = 1' . $sql;
    if (($filtros['busca'] ?? '') !== '') {
        $termo = termo_like($filtros['busca']);
        $sql .= " AND (CONCAT(u.nome, ' ', u.sobrenome) LIKE ? OR u.email LIKE ?)";
        $tipos .= 'ss';
        array_push($valores, $termo, $termo);
    }
    if (nivel_valido($filtros['nivel'] ?? null)) {
        $sql .= ' AND u.nivel = ?';
        $tipos .= 's';
        $valores[] = $filtros['nivel'];
    }
    if (in_array($filtros['ativo'] ?? null, ['0', '1'], true)) {
        $sql .= ' AND u.ativo = ?';
        $tipos .= 'i';
        $valores[] = (int) $filtros['ativo'];
    }
    return [$sql, $tipos, $valores];
}

/** Chaves de ordenação: nome_completo, email, nivel, ativo, criado_em, total_denuncias. */
function relatorio_usuarios(mysqli $conn, array $filtros, array $ordem, array $paginacao): array
{
    [$where, $tipos, $valores] = filtro_relatorio_usuarios($filtros);
    $sql = "SELECT u.id, CONCAT(u.nome, ' ', u.sobrenome) AS nome_completo, u.email, u.nivel, u.ativo, u.criado_em,
            COALESCE(d.total, 0) AS total_denuncias
        FROM usuarios u
        LEFT JOIN (SELECT autor_id, COUNT(*) AS total FROM denuncias GROUP BY autor_id) d ON d.autor_id = u.id
        WHERE $where
        ORDER BY {$ordem['sql']}, u.id
        LIMIT ? OFFSET ?";
    array_push($valores, $paginacao['limite'], $paginacao['offset']);
    return mysqli_fetch_all(consultar($conn, $sql, $tipos . 'ii', $valores), MYSQLI_ASSOC);
}

function contar_relatorio_usuarios(mysqli $conn, array $filtros): int
{
    [$where, $tipos, $valores] = filtro_relatorio_usuarios($filtros);
    return (int) mysqli_fetch_row(consultar($conn, "SELECT COUNT(*) FROM usuarios u WHERE $where", $tipos, $valores))[0];
}
