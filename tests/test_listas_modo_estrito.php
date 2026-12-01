<?php
// As listas da administração precisam funcionar também em servidores com o
// modo estrito ONLY_FULL_GROUP_BY ligado (comum em MySQL/MariaDB fora do XAMPP).

require_once __DIR__ . '/../includes/cadastros.php';
require_once __DIR__ . '/../includes/usuarios.php';
require_once __DIR__ . '/../includes/listagem.php';
require_once __DIR__ . '/../includes/relatorios.php';

$conn = db_conectar();
$modo_original = mysqli_fetch_row(mysqli_query($conn, 'SELECT @@SESSION.sql_mode'))[0];
mysqli_query($conn, "SET SESSION sql_mode = CONCAT(@@SESSION.sql_mode, ',ONLY_FULL_GROUP_BY')");

$pagina = paginacao(100, 100, 1);
try {
    $c = listar_categorias($conn, '', ordenacao(['nome' => 'c.nome'], 'nome', null, null), $pagina);
    $b = listar_bairros($conn, '', ordenacao(['nome' => 'b.nome'], 'nome', null, null), $pagina);
    $u = listar_usuarios($conn, '', null, ordenacao(['nome' => 'u.nome'], 'nome', null, null), $pagina);
    teste('listas_funcionam_com_only_full_group_by', count($c) > 0 && count($b) > 0 && count($u) > 0
        && array_key_exists('total_denuncias', $c[0])
        && array_key_exists('total_denuncias', $b[0])
        && array_key_exists('total_denuncias', $u[0]));
} catch (mysqli_sql_exception $erro) {
    teste('listas_funcionam_com_only_full_group_by', iguais('sem erro de SQL', $erro->getMessage()));
}

// Relatórios (etapa 6): também precisam rodar no modo estrito.
try {
    $periodo = ['de' => '2020-01-01', 'ate' => '2030-12-31'];
    $r1 = relatorio_denuncias($conn, $periodo, ordenacao(['enviada' => 'd.criado_em'], 'enviada', null, null, 'desc'), $pagina);
    $r2 = relatorio_por_bairro($conn, $periodo + ['todos' => true], ordenacao(['total' => 'total'], 'total', null, null, 'desc'), $pagina);
    $r3 = relatorio_por_categoria($conn, $periodo, ordenacao(['percentual' => 'percentual_ordem'], 'percentual', null, null, 'desc'));
    totais_por_bairro($conn, $periodo);
    totais_por_categoria($conn, $periodo);
    relatorio_desempenho($conn, $periodo, ordenacao(['avaliadas' => 'avaliadas'], 'avaliadas', null, null, 'desc'));
    relatorio_usuarios($conn, $periodo, ordenacao(['nome' => 'nome_completo'], 'nome', null, null), $pagina);
    teste('relatorios_funcionam_com_only_full_group_by', count($r2) > 0 && count($r3) > 0 && is_array($r1));
} catch (mysqli_sql_exception $erro) {
    teste('relatorios_funcionam_com_only_full_group_by', iguais('sem erro de SQL', $erro->getMessage()));
}

$stmt = mysqli_prepare($conn, 'SET SESSION sql_mode = ?');
mysqli_stmt_bind_param($stmt, 's', $modo_original);
mysqli_stmt_execute($stmt);
