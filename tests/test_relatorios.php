<?php
// Relatórios. Cria denúncias próprias (título "RelTeste") em bairros e
// categorias que os outros testes não usam, com datas e status controlados,
// e apaga tudo no fim.

require_once __DIR__ . '/../includes/relatorios.php';

$conn = db_conectar();
const REL_B1 = 50, REL_B2 = 51, REL_B_VAZIO = 52;
const REL_C1 = 20, REL_C2 = 19, REL_C_VAZIA = 18;

/** Insere uma denúncia de teste do admin e devolve o id. */
function denuncia_rel(mysqli $conn, string $titulo, int $bairro, int $categoria, string $status, string $criado): int
{
    $publicado = in_array($status, STATUS_PUBLICOS, true) ? "'$criado'" : 'NULL';
    $resolvido = $status === 'resolvida' ? "'$criado' + INTERVAL 2 DAY" : 'NULL';
    mysqli_query($conn, "INSERT INTO denuncias (titulo, descricao, endereco, categoria_id, bairro_id, autor_id, status,
        criado_em, publicado_em, resolvido_em)
        VALUES ('RelTeste $titulo', 'Descrição de teste', 'Rua teste', $categoria, $bairro, 1, '$status',
        '$criado', $publicado, $resolvido)");
    return (int) mysqli_insert_id($conn);
}

denuncia_rel($conn, 'A aberta 1', REL_B1, REL_C1, 'aberta', '2026-03-10 09:00:00');
denuncia_rel($conn, 'B aberta 2', REL_B1, REL_C1, 'aberta', '2026-03-11 09:00:00');
denuncia_rel($conn, 'C andamento', REL_B1, REL_C2, 'em_andamento', '2026-03-12 09:00:00');
denuncia_rel($conn, 'D resolvida', REL_B1, REL_C1, 'resolvida', '2026-03-13 09:00:00');
denuncia_rel($conn, 'E pendente', REL_B1, REL_C1, 'pendente', '2026-03-14 09:00:00');
denuncia_rel($conn, 'F rejeitada', REL_B2, REL_C2, 'rejeitada', '2026-03-15 09:00:00');
denuncia_rel($conn, 'G antiga', REL_B2, REL_C2, 'aberta', '2025-01-01 09:00:00');

$tudo = paginacao(1000, 1000, 1);
$marco = ['de' => '2026-03-01', 'ate' => '2026-03-31'];

// Período
teste('periodo_valido',
    iguais(['de' => '2026-03-01', 'ate' => '2026-03-31', 'aviso' => null], periodo_valido('2026-03-01', '2026-03-31'))
    && iguais(['de' => null, 'ate' => null, 'aviso' => null], periodo_valido('', ''))
    && iguais(['de' => null, 'ate' => '2026-03-31', 'aviso' => 'Data inválida no período: o filtro foi ignorado.'],
        periodo_valido('2026-02-30', '2026-03-31'))
    && iguais('Data inválida no período: o filtro foi ignorado.', periodo_valido('abc', '')['aviso'])
    && iguais(['de' => null, 'ate' => null, 'aviso' => 'A data inicial não pode ser depois da final.'],
        periodo_valido('2026-12-01', '2026-11-01')));

// Denúncias (detalhado)
$ordem_titulo = ordenacao(['titulo' => 'd.titulo'], 'titulo', 'titulo', 'asc');
$do_b1 = relatorio_denuncias($conn, ['bairro_id' => REL_B1], $ordem_titulo, $tudo);
$abertas_b1 = relatorio_denuncias($conn, ['bairro_id' => REL_B1, 'status' => 'aberta'], $ordem_titulo, $tudo);
$c2_marco = relatorio_denuncias($conn, ['categoria_id' => REL_C2] + $marco, $ordem_titulo, $tudo);
teste('relatorio_denuncias_filtros', iguais(5, count($do_b1))
    && in_array('pendente', array_column($do_b1, 'status'), true)
    && iguais(['RelTeste A aberta 1', 'RelTeste B aberta 2'], array_column($abertas_b1, 'titulo'))
    && iguais(['RelTeste C andamento', 'RelTeste F rejeitada'], array_column($c2_marco, 'titulo'))
    && iguais(5, contar_relatorio_denuncias($conn, ['bairro_id' => REL_B1]))
    && iguais(2, contar_relatorio_denuncias($conn, ['categoria_id' => REL_C2] + $marco))
    && array_key_exists('publicado_em', $do_b1[0]) && array_key_exists('categoria', $do_b1[0]));

$desc = relatorio_denuncias($conn, ['bairro_id' => REL_B1], ordenacao(['titulo' => 'd.titulo'], 'titulo', 'titulo', 'desc'), $tudo);
teste('relatorio_denuncias_ordem', iguais(array_reverse(array_column($do_b1, 'titulo')), array_column($desc, 'titulo')));

// Por bairro
$ordem_bairro = ordenacao(['total' => 'total'], 'total', null, null, 'desc');
$linhas = relatorio_por_bairro($conn, [], $ordem_bairro, $tudo);
$por_id = array_column($linhas, null, 'id');
$com_todos = relatorio_por_bairro($conn, ['todos' => true], $ordem_bairro, $tudo);
$totais = totais_por_bairro($conn, []);
teste('relatorio_por_bairro_contagens',
    iguais(['abertas' => 2, 'em_andamento' => 1, 'resolvidas' => 1, 'total' => 4],
        array_map('intval', array_intersect_key($por_id[REL_B1] ?? [], array_flip(['abertas', 'em_andamento', 'resolvidas', 'total']))))
    && !isset($por_id[REL_B_VAZIO])
    && in_array(REL_B_VAZIO, array_map('intval', array_column($com_todos, 'id')), true)
    && iguais(count($linhas), contar_relatorio_por_bairro($conn, []))
    && iguais(array_sum(array_column($linhas, 'total')), $totais['total'])
    && iguais(array_sum(array_column($linhas, 'abertas')), $totais['abertas']));

// Por categoria
$cats = array_column(relatorio_por_categoria($conn, [], ordenacao(['total' => 'total'], 'total', null, null, 'desc')), null, 'id');
teste('relatorio_por_categoria_percentual',
    iguais(3, (int) $cats[REL_C1]['total']) && iguais(1, (int) $cats[REL_C1]['resolvidas'])
    && iguais(33.3, $cats[REL_C1]['percentual'])
    && iguais(0.0, $cats[REL_C2]['percentual'])
    && iguais(null, $cats[REL_C_VAZIA]['percentual'])
    && iguais(33.3, percentual(1, 3)) && iguais(null, percentual(0, 0))
    && iguais(25.0, percentual(1, 4)));

// Período nos três
$b2_marco = array_column(relatorio_por_bairro($conn, $marco, $ordem_bairro, $tudo), null, 'id');
$cats_marco = array_column(relatorio_por_categoria($conn, $marco, ordenacao(['total' => 'total'], 'total', null, null)), null, 'id');
teste('relatorios_respeitam_periodo',
    iguais(0, contar_relatorio_denuncias($conn, ['bairro_id' => REL_B2, 'status' => 'aberta'] + $marco))
    && !isset($b2_marco[REL_B2])
    && iguais(1, (int) $cats_marco[REL_C2]['total']));

// Limpeza
mysqli_query($conn, "DELETE FROM denuncias WHERE titulo LIKE 'RelTeste %'");
