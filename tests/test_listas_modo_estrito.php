<?php
// As listas da administração precisam funcionar também em servidores com o
// modo estrito ONLY_FULL_GROUP_BY ligado (comum em MySQL/MariaDB fora do XAMPP).

require_once __DIR__ . '/../includes/cadastros.php';
require_once __DIR__ . '/../includes/usuarios.php';
require_once __DIR__ . '/../includes/listagem.php';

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

$stmt = mysqli_prepare($conn, 'SET SESSION sql_mode = ?');
mysqli_stmt_bind_param($stmt, 's', $modo_original);
mysqli_stmt_execute($stmt);
