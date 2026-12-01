<?php
// Relatórios (Tabela 6 do relatório do projeto). Só leitura: cada relatório tem
// uma função que lista (com ordenação por lista branca e, quando há, paginação)
// e outra que conta ou soma os totais com os mesmos filtros.

require_once __DIR__ . '/moderacao.php';
require_once __DIR__ . '/listagem.php';

/** Data Y-m-d válida (checkdate), ou null. */
function data_ou_null(string $data): ?string
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $data, $p) || !checkdate((int) $p[2], (int) $p[3], (int) $p[1])) {
        return null;
    }
    return $data;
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
        $aviso = 'Data inválida no período: o filtro foi ignorado.';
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
