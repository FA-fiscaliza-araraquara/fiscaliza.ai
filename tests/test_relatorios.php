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
    && iguais(['de' => null, 'ate' => '2026-03-31', 'aviso' => 'Data inválida no período: essa data foi ignorada.'],
        periodo_valido('2026-02-30', '2026-03-31'))
    && iguais('Data inválida no período: essa data foi ignorada.', periodo_valido('abc', '')['aviso'])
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

// ---- Tarefa 2: desempenho dos agentes e usuários ----
mysqli_query($conn, "INSERT INTO usuarios (nome, sobrenome, cpf, email, data_nascimento, senha_hash, nivel) VALUES
    ('RelUser', 'Cidada', '92000000001', 'cd.rel@teste.com', '2000-01-01', REPEAT('a', 64), 'cidadao'),
    ('RelUser', 'Agente Um', '92000000002', 'ag1.rel@teste.com', '2000-01-01', REPEAT('a', 64), 'agente'),
    ('RelUser', 'Agente Dois', '92000000003', 'ag2.rel@teste.com', '2000-01-01', REPEAT('a', 64), 'agente')");
$ids_rel = array_column(mysqli_fetch_all(mysqli_query($conn,
    "SELECT email, id FROM usuarios WHERE email LIKE '%.rel@teste.com'"), MYSQLI_ASSOC), 'id', 'email');
$cd = (int) $ids_rel['cd.rel@teste.com'];
$ag1 = (int) $ids_rel['ag1.rel@teste.com'];
$ag2 = (int) $ids_rel['ag2.rel@teste.com'];

/** Denúncia pendente da cidadã de teste. */
function nova_rel(mysqli $conn, int $autor, string $titulo): int
{
    return criar_denuncia($conn, ['titulo' => "RelTeste $titulo", 'descricao' => 'Descrição de teste',
        'endereco' => 'Rua teste', 'ponto_referencia' => null, 'categoria_id' => 1, 'bairro_id' => 1], $autor);
}
$d1 = nova_rel($conn, $cd, 'Desempenho 1');
$d2 = nova_rel($conn, $cd, 'Desempenho 2');
$d3 = nova_rel($conn, $cd, 'Desempenho 3');
nova_rel($conn, $cd, 'Desempenho 4');
aprovar_denuncia($conn, $d1, $ag1, 'alta', '');
aprovar_denuncia($conn, $d2, $ag1, 'media', '');
rejeitar_denuncia($conn, $d3, $ag1, 'Duplicada de outra');
mudar_status($conn, $d1, $ag1, 'aberta', 'resolvida', 'Resolvido na primeira vez');
mudar_status($conn, $d1, $ag1, 'resolvida', 'em_andamento', 'O problema voltou');
mudar_status($conn, $d1, $ag1, 'em_andamento', 'resolvida', 'Resolvido de novo');

$ordem_desemp = ordenacao(['avaliadas' => 'avaliadas'], 'avaliadas', null, null, 'desc');
$desemp = array_column(relatorio_desempenho($conn, [], $ordem_desemp), null, 'id');
teste('desempenho_agentes_contagens',
    iguais([3, 2, 1, 1], array_map('intval', [$desemp[$ag1]['avaliadas'], $desemp[$ag1]['aprovadas'],
        $desemp[$ag1]['rejeitadas'], $desemp[$ag1]['resolvidas']]))
    && iguais([0, 0, 0, 0], array_map('intval', [$desemp[$ag2]['avaliadas'], $desemp[$ag2]['aprovadas'],
        $desemp[$ag2]['rejeitadas'], $desemp[$ag2]['resolvidas']]))
    && iguais(null, $desemp[$ag2]['dias_medios'])
    && !isset($desemp[$cd])
    && isset($desemp[1]));  // o admin também aparece

// Tempo médio: d1 resolvida em 2 dias e d2 em 4 dias → 3.0
mudar_status($conn, $d2, $ag1, 'aberta', 'resolvida', 'Resolvido');
mysqli_query($conn, "UPDATE denuncias SET criado_em = resolvido_em - INTERVAL 2 DAY WHERE id = $d1");
mysqli_query($conn, "UPDATE denuncias SET criado_em = resolvido_em - INTERVAL 4 DAY WHERE id = $d2");
$desemp = array_column(relatorio_desempenho($conn, [], $ordem_desemp), null, 'id');
teste('desempenho_tempo_medio', iguais(3.0, $desemp[$ag1]['dias_medios'])
    && iguais(2, (int) $desemp[$ag1]['resolvidas']));

// Período: a rejeição "aconteceu" em 2025 e fica fora de um período só com hoje.
mysqli_query($conn, "UPDATE historico SET criado_em = '2025-01-01 10:00:00'
    WHERE denuncia_id = $d3 AND status_novo = 'rejeitada'");
$hoje = date('Y-m-d');
$desemp_hoje = array_column(relatorio_desempenho($conn, ['de' => $hoje, 'ate' => $hoje], $ordem_desemp), null, 'id');
teste('desempenho_respeita_periodo', iguais(0, (int) $desemp_hoje[$ag1]['rejeitadas'])
    && iguais(2, (int) $desemp_hoje[$ag1]['aprovadas'])
    && iguais(2, (int) $desemp_hoje[$ag1]['avaliadas']));

// Usuários
mysqli_query($conn, "UPDATE usuarios SET ativo = 0 WHERE id = $ag2");
mysqli_query($conn, "UPDATE usuarios SET criado_em = '2025-05-05 10:00:00' WHERE id = $cd");
$ordem_usu = ordenacao(['nome' => 'nome_completo'], 'nome', null, null);
$busca = ['busca' => 'RelUser'];
/** E-mails do relatório de usuários com a busca de teste e mais alguns filtros. */
function emails_rel(mysqli $conn, array $filtros, array $ordem, array $pagina): array
{
    return array_column(relatorio_usuarios($conn, ['busca' => 'RelUser'] + $filtros, $ordem, $pagina), 'email');
}
teste('relatorio_usuarios_filtros',
    iguais(['ag2.rel@teste.com', 'ag1.rel@teste.com'], emails_rel($conn, ['nivel' => 'agente'], $ordem_usu, $tudo))  // 'Agente Dois' < 'Agente Um'
    && iguais(['ag2.rel@teste.com'], emails_rel($conn, ['ativo' => '0'], $ordem_usu, $tudo))
    && iguais(['ag1.rel@teste.com', 'cd.rel@teste.com'], emails_rel($conn, ['ativo' => '1'], $ordem_usu, $tudo))
    && iguais(['cd.rel@teste.com'], emails_rel($conn, ['de' => '2025-05-01', 'ate' => '2025-05-31'], $ordem_usu, $tudo))
    && iguais(3, contar_relatorio_usuarios($conn, $busca))
    && iguais(1, contar_relatorio_usuarios($conn, $busca + ['ativo' => '0']))
    && iguais(3, count(emails_rel($conn, ['nivel' => 'hacker', 'ativo' => 'x'], $ordem_usu, $tudo))));

$linha_cd = array_column(relatorio_usuarios($conn, $busca, $ordem_usu, $tudo), null, 'email')['cd.rel@teste.com'];
teste('relatorio_usuarios_conta_denuncias', iguais(4, (int) $linha_cd['total_denuncias'])
    && iguais('RelUser Cidada', $linha_cd['nome_completo'])
    && array_key_exists('criado_em', $linha_cd) && array_key_exists('nivel', $linha_cd));

mysqli_query($conn, "DELETE FROM denuncias WHERE autor_id = $cd");
mysqli_query($conn, "DELETE FROM historico WHERE usuario_id IN ($cd, $ag1, $ag2)");
mysqli_query($conn, "DELETE FROM usuarios WHERE id IN ($cd, $ag1, $ag2)");

// ---- Revisão da etapa 6 ----

// Ano absurdo passava no checkdate e esvaziava o relatório sem aviso.
teste('periodo_ano_absurdo',
    iguais(['de' => null, 'ate' => null, 'aviso' => 'Data inválida no período: essa data foi ignorada.'], periodo_valido('', '9999-12-31'))
    && iguais(null, periodo_valido('0001-01-01', '')['de'])
    && iguais('2000-01-01', periodo_valido('2000-01-01', '')['de']));

// Todas as colunas ordenáveis de todos os relatórios, nos dois sentidos.
// (Se alguma der erro de SQL, falha_banco() para o executor ali mesmo.)
/** Roda o relatório pelo nome, com a ordenação pedida, e devolve as linhas. */
function rodar_relatorio(mysqli $conn, string $nome, array $ordem, array $pagina): array
{
    switch ($nome) {
        case 'denuncias':  return relatorio_denuncias($conn, [], $ordem, $pagina);
        case 'bairros':    return relatorio_por_bairro($conn, ['todos' => true], $ordem, $pagina);
        case 'categorias': return relatorio_por_categoria($conn, [], $ordem);
        case 'agentes':    return relatorio_desempenho($conn, [], $ordem);
        default:           return relatorio_usuarios($conn, [], $ordem, $pagina);
    }
}
$todas = ['denuncias' => ORDEM_REL_DENUNCIAS, 'bairros' => ORDEM_REL_BAIRROS, 'categorias' => ORDEM_REL_CATEGORIAS,
    'agentes' => ORDEM_REL_AGENTES, 'usuarios' => ORDEM_REL_USUARIOS];
$rodadas = 0;
foreach ($todas as $nome => $colunas) {
    foreach (array_keys($colunas) as $chave) {
        foreach (['asc', 'desc'] as $dir) {
            rodar_relatorio($conn, $nome, ordenacao($colunas, $chave, $chave, $dir), $tudo);
            $rodadas++;
        }
    }
}
teste('relatorios_todas_as_ordenacoes', $rodadas === 2 * (count(ORDEM_REL_DENUNCIAS) + count(ORDEM_REL_BAIRROS)
    + count(ORDEM_REL_CATEGORIAS) + count(ORDEM_REL_AGENTES) + count(ORDEM_REL_USUARIOS)));

// "—" (sem valor) fica sempre por último, nos dois sentidos.
$cat_asc = relatorio_por_categoria($conn, [], ordenacao(ORDEM_REL_CATEGORIAS, 'percentual', 'percentual', 'asc'));
$cat_desc = relatorio_por_categoria($conn, [], ordenacao(ORDEM_REL_CATEGORIAS, 'percentual', 'percentual', 'desc'));
$perc_asc = array_column($cat_asc, 'percentual');
$perc_desc = array_column($cat_desc, 'percentual');
teste('relatorios_nulos_por_ultimo', $perc_asc[0] !== null && end($perc_asc) === null
    && $perc_desc[0] !== null && end($perc_desc) === null
    && $perc_asc[0] <= $perc_asc[1] && $perc_desc[0] >= $perc_desc[1]);

// Limpeza
mysqli_query($conn, "DELETE FROM denuncias WHERE titulo LIKE 'RelTeste %'");
