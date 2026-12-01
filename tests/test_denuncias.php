<?php

require_once __DIR__ . '/../includes/denuncias.php';

$conn = db_conectar();

teste('estatisticas_banco_vazio', iguais(
    ['aberta' => 0, 'em_andamento' => 0, 'resolvida' => 0, 'total' => 0],
    estatisticas_publicas($conn)
));

// Dados de exemplo: autor = admin (id 1), categoria 1, bairro 1.
$exemplos = [
    ['Pendente',  'pendente',  null],
    ['Rejeitada', 'rejeitada', null],
    ['Aberta A',  'aberta',    '2026-11-20 10:00:00'],
    ['Aberta B',  'aberta',    '2026-11-24 10:00:00'],
    ['Resolvida', 'resolvida', '2026-11-22 10:00:00'],
];
$stmt = mysqli_prepare($conn, "INSERT INTO denuncias
    (titulo, descricao, endereco, categoria_id, bairro_id, autor_id, status, publicado_em)
    VALUES (?, 'Descrição de teste', 'Rua de teste, 100', 1, 1, 1, ?, ?)");
foreach ($exemplos as [$titulo, $status, $publicado_em]) {
    mysqli_stmt_bind_param($stmt, 'sss', $titulo, $status, $publicado_em);
    mysqli_stmt_execute($stmt);
}

teste('estatisticas_ignora_pendente_e_rejeitada', iguais(
    ['aberta' => 2, 'em_andamento' => 0, 'resolvida' => 1, 'total' => 3],
    estatisticas_publicas($conn)
));

$ultimas = ultimas_denuncias_publicadas($conn, 2);
$status_obtidos = array_column($ultimas, 'status');
teste('ultimas_so_publicas_e_ordenadas', count($ultimas) === 2
    && !in_array('pendente', $status_obtidos, true)
    && !in_array('rejeitada', $status_obtidos, true)
    && iguais('Aberta B', $ultimas[0]['titulo'])
    && iguais('Resolvida', $ultimas[1]['titulo'])
    && $ultimas[0]['categoria'] !== '' && $ultimas[0]['icone'] !== '' && $ultimas[0]['bairro'] !== '');

teste('rotulo_status', iguais('Em andamento', rotulo_status('em_andamento')));

// Etapa 7: linguagem simples e selo com cor + ícone + texto.
teste('rotulo_status_linguagem_simples',
    iguais('Aguardando avaliação', rotulo_status('pendente'))
    && iguais('Publicada', rotulo_status('aberta'))
    && iguais('Em andamento', rotulo_status('em_andamento'))
    && iguais('Resolvida', rotulo_status('resolvida'))
    && iguais('Recusada', rotulo_status('rejeitada')));

$selo = selo_status('resolvida');
teste('selo_status_cor_icone_texto',
    str_contains($selo, 'badge-status-resolvida')
    && str_contains($selo, 'bi-check-circle')
    && str_contains($selo, 'Resolvida')
    && str_contains($selo, 'aria-hidden="true"')
    && !str_contains(selo_status('<script>'), '<script>'));

// ---- Etapa 4, Tarefa 2: regras das denúncias ----
// Usuários e denúncias criados aqui são apagados no fim (outros testes contam usuários).
require_once __DIR__ . '/../includes/listagem.php';

mysqli_query($conn, "INSERT INTO usuarios (nome, sobrenome, cpf, email, data_nascimento, senha_hash, nivel) VALUES
    ('Autor', 'Teste', '90000000001', 'autor@teste.com', '2000-01-01', REPEAT('a', 64), 'cidadao'),
    ('Outro', 'Teste', '90000000002', 'outro@teste.com', '2000-01-01', REPEAT('a', 64), 'cidadao'),
    ('Agente', 'Teste', '90000000003', 'agente@teste.com', '2000-01-01', REPEAT('a', 64), 'agente')");
$id_autor = (int) mysqli_fetch_row(mysqli_query($conn, "SELECT id FROM usuarios WHERE email = 'autor@teste.com'"))[0];
$autor  = ['id' => $id_autor, 'nome' => 'Autor', 'nivel' => 'cidadao'];
$outro  = ['id' => $id_autor + 1, 'nome' => 'Outro', 'nivel' => 'cidadao'];
$agente = ['id' => $id_autor + 2, 'nome' => 'Agente', 'nivel' => 'agente'];
$admin  = ['id' => 1, 'nome' => 'Administrador', 'nivel' => 'admin'];

teste('limpar_texto_longo_mantem_paragrafos',
    iguais("Linha 1\n\nLinha 2 x", limpar_texto_longo("  Linha 1\r\n\r\n\r\n\r\nLinha   2 <b>x</b> ")));

$dados_ok = [
    'titulo' => ' Buraco enorme ', 'descricao' => "Buraco na frente do número 100,\ncarros desviando.",
    'endereco' => 'Rua São Bento, 100', 'ponto_referencia' => '', 'categoria_id' => '1', 'bairro_id' => '1',
];
$r = validar_denuncia($conn, $dados_ok);
teste('validar_denuncia_ok', iguais([], $r['erros'])
    && iguais(['titulo' => 'Buraco enorme', 'descricao' => "Buraco na frente do número 100,\ncarros desviando.",
        'endereco' => 'Rua São Bento, 100', 'ponto_referencia' => null, 'categoria_id' => 1, 'bairro_id' => 1], $r['limpos']));

$r = validar_denuncia($conn, ['titulo' => 'Oi', 'descricao' => 'curta', 'endereco' => '',
    'ponto_referencia' => str_repeat('x', 201), 'categoria_id' => '999', 'bairro_id' => 'abc']);
teste('validar_denuncia_erros',
    iguais('Informe um título (5 a 120 caracteres).', $r['erros']['titulo'] ?? null)
    && iguais('Descreva o problema (20 a 2000 caracteres).', $r['erros']['descricao'] ?? null)
    && iguais('Informe o endereço (5 a 200 caracteres).', $r['erros']['endereco'] ?? null)
    && iguais('O ponto de referência pode ter no máximo 200 caracteres.', $r['erros']['ponto_referencia'] ?? null)
    && iguais('Escolha uma categoria.', $r['erros']['categoria_id'] ?? null)
    && iguais('Escolha um bairro.', $r['erros']['bairro_id'] ?? null));

mysqli_query($conn, 'UPDATE categorias SET ativo = 0 WHERE id = 2');
$com_inativa = array_merge($dados_ok, ['categoria_id' => '2']);
teste('validar_denuncia_categoria_inativa',
    iguais('Escolha uma categoria.', validar_denuncia($conn, $com_inativa)['erros']['categoria_id'] ?? null)
    && !isset(validar_denuncia($conn, $com_inativa, ['categoria_id' => 2, 'bairro_id' => 1])['erros']['categoria_id'])
    && !isset(opcoes_ativas($conn, 'categorias')[2])
    && isset(opcoes_ativas($conn, 'categorias', 2)[2]));
mysqli_query($conn, 'UPDATE categorias SET ativo = 1 WHERE id = 2');

$id_nova = criar_denuncia($conn, validar_denuncia($conn, $dados_ok)['limpos'], $id_autor);
$nova = buscar_denuncia($conn, $id_nova);
$hist = historico_denuncia($conn, $id_nova);
teste('criar_denuncia_pendente_com_historico', $id_nova > 0
    && iguais('pendente', $nova['status'] ?? null)
    && iguais($id_autor, (int) ($nova['autor_id'] ?? 0))
    && iguais('Autor', $nova['autor_nome'] ?? null)
    && iguais(1, count($hist))
    && iguais('Denúncia enviada.', $hist[0]['comentario'] ?? null)
    && array_key_exists('status_anterior', $hist[0]) && iguais(null, $hist[0]['status_anterior'])
    && iguais('pendente', $hist[0]['status_novo'] ?? null));

$matriz_ok = true;
foreach (['pendente', 'rejeitada', 'aberta'] as $status) {
    $d = ['status' => $status, 'autor_id' => $id_autor];
    $publica = ($status === 'aberta');
    $matriz_ok = $matriz_ok
        && iguais($publica, pode_ver_denuncia($d, null))
        && iguais(true, pode_ver_denuncia($d, $autor))
        && iguais($publica, pode_ver_denuncia($d, $outro))
        && iguais(true, pode_ver_denuncia($d, $agente))
        && iguais(true, pode_ver_denuncia($d, $admin));
}
teste('pode_ver_denuncia', $matriz_ok);

teste('pode_editar_denuncia',
    pode_editar_denuncia(['status' => 'pendente', 'autor_id' => $id_autor], $autor)
    && !pode_editar_denuncia(['status' => 'aberta', 'autor_id' => $id_autor], $autor)
    && !pode_editar_denuncia(['status' => 'pendente', 'autor_id' => $id_autor], $outro)
    && !pode_editar_denuncia(['status' => 'pendente', 'autor_id' => $id_autor], $agente)
    && !pode_editar_denuncia(['status' => 'pendente', 'autor_id' => $id_autor], null));

$gravou = atualizar_denuncia($conn, $id_nova, $id_autor, array_merge(validar_denuncia($conn, $dados_ok)['limpos'],
    ['titulo' => 'Buraco ainda maior', 'ponto_referencia' => 'Em frente à padaria', 'bairro_id' => 2]));
$editada = buscar_denuncia($conn, $id_nova);
teste('atualizar_denuncia_grava', $gravou === true
    && iguais('Buraco ainda maior', $editada['titulo'])
    && iguais('Em frente à padaria', $editada['ponto_referencia'])
    && iguais(2, (int) $editada['bairro_id']));

// Só grava se a denúncia ainda estiver pendente E for do autor (conferido no SQL).
$outra_edicao = array_merge(validar_denuncia($conn, $dados_ok)['limpos'], ['titulo' => 'Tentativa indevida']);
$de_outro = atualizar_denuncia($conn, $id_nova, $id_autor + 1, $outra_edicao);
mysqli_query($conn, "UPDATE denuncias SET status = 'aberta' WHERE id = $id_nova");
$ja_aprovada = atualizar_denuncia($conn, $id_nova, $id_autor, $outra_edicao);
mysqli_query($conn, "UPDATE denuncias SET status = 'pendente' WHERE id = $id_nova");
teste('atualizar_denuncia_so_pendente', $de_outro === false && $ja_aprovada === false
    && iguais('Buraco ainda maior', buscar_denuncia($conn, $id_nova)['titulo']));

// Uma rejeitada do autor e uma aberta de outro autor, com categoria 3.
mysqli_query($conn, "INSERT INTO denuncias (titulo, descricao, endereco, categoria_id, bairro_id, autor_id, status, motivo_rejeicao)
    VALUES ('Rejeitada do autor', 'Descrição de teste longa', 'Rua X', 1, 1, $id_autor, 'rejeitada', 'Duplicada')");
mysqli_query($conn, "INSERT INTO denuncias (titulo, descricao, endereco, categoria_id, bairro_id, autor_id, status, publicado_em)
    VALUES ('Poste apagado', 'Lâmpada queimada há semanas', 'Rua Y', 3, 1, " . ($id_autor + 1) . ", 'aberta', NOW())");

$ordem_pub = ordenacao(['publicado' => 'd.publicado_em'], 'publicado', null, null, 'desc');
$pag = paginacao(100, 100, 1);
$todas = listar_publicas($conn, [], $ordem_pub, $pag);
$st = array_unique(array_column($todas, 'status'));
$por_cat = listar_publicas($conn, ['categoria_id' => 3], $ordem_pub, $pag);
$ignora = listar_publicas($conn, ['status' => 'pendente'], $ordem_pub, $pag);
$busca = listar_publicas($conn, ['busca' => 'lâmpada'], $ordem_pub, $pag);
teste('listar_publicas_filtros', count($todas) === 4
    && !in_array('pendente', $st, true) && !in_array('rejeitada', $st, true)
    && iguais(['Poste apagado'], array_column($por_cat, 'titulo'))
    && iguais(4, count($ignora))
    && iguais(['Poste apagado'], array_column($busca, 'titulo'))
    && iguais(4, contar_publicas($conn, []))
    && iguais(1, contar_publicas($conn, ['categoria_id' => 3]))
    && array_key_exists('total_fotos', $todas[0]) && array_key_exists('capa', $todas[0]));

// Etapa 7: a busca da página inicial também procura pelo nome do bairro.
$nome_bairro1 = mysqli_fetch_row(mysqli_query($conn, 'SELECT nome FROM bairros WHERE id = 1'))[0];
$nome_bairro_vazio = mysqli_fetch_row(mysqli_query($conn, 'SELECT nome FROM bairros WHERE id = 200'))[0];
teste('listar_publicas_busca_por_bairro',
    iguais(4, contar_publicas($conn, ['busca' => $nome_bairro1]))
    && iguais(4, count(listar_publicas($conn, ['busca' => mb_strtoupper($nome_bairro1)], $ordem_pub, $pag)))
    && iguais(0, contar_publicas($conn, ['busca' => $nome_bairro_vazio])));

$ordem_aut = ordenacao(['enviada' => 'd.criado_em'], 'enviada', null, null, 'desc');
$minhas = listar_do_autor($conn, $id_autor, null, $ordem_aut, $pag);
$rejeitadas = listar_do_autor($conn, $id_autor, 'rejeitada', $ordem_aut, $pag);
teste('listar_do_autor_so_dele', iguais(2, count($minhas))
    && iguais(2, contar_do_autor($conn, $id_autor, null))
    && iguais(['Rejeitada do autor'], array_column($rejeitadas, 'titulo'))
    && iguais('Duplicada', $rejeitadas[0]['motivo_rejeicao'])
    && array_key_exists('ultima_atualizacao', $minhas[0])
    && !in_array('Poste apagado', array_column($minhas, 'titulo'), true));

mysqli_query($conn, "DELETE FROM denuncias WHERE autor_id IN ($id_autor, " . ($id_autor + 1) . ")");
mysqli_query($conn, "DELETE FROM usuarios WHERE email IN ('autor@teste.com', 'outro@teste.com', 'agente@teste.com')");

teste('rotulo_prioridade', iguais('Média', rotulo_prioridade('media')) && iguais('Urgente', rotulo_prioridade('urgente')) && iguais('Baixa', rotulo_prioridade('baixa')));

// Tipos de problema para os quadrados do formulário: os mais usados primeiro.
$stmt = mysqli_prepare($conn, "INSERT INTO denuncias (titulo, descricao, endereco, categoria_id, bairro_id, autor_id, status)
    VALUES ('TipoTeste', 'Descrição de teste', 'Rua de teste, 100', ?, 1, 1, ?)");
// Só contam as publicadas: 60 recusadas da categoria 4 não a colocam na frente.
foreach ([[21, 50, 'aberta'], [5, 49, 'resolvida'], [4, 60, 'rejeitada'], [4, 60, 'pendente']] as [$categoria, $quantas, $situacao]) {
    for ($i = 0; $i < $quantas; $i++) {
        mysqli_stmt_bind_param($stmt, 'is', $categoria, $situacao);
        mysqli_stmt_execute($stmt);
    }
}
mysqli_query($conn, 'UPDATE categorias SET ativo = 0 WHERE id = 2');
mysqli_query($conn, 'UPDATE categorias SET icone = NULL WHERE id = 3');
$tipos = tipos_de_problema($conn);
$ids_tipos = array_column($tipos, 'id');
$tipo_3 = $tipos[array_search(3, $ids_tipos, true)] ?? [];
teste('tipos_de_problema_mais_usados_primeiro', iguais([21, 5], array_slice($ids_tipos, 0, 2))
    && !in_array(2, $ids_tipos, true)
    && in_array(2, array_column(tipos_de_problema($conn, 2), 'id'), true)
    && iguais(['id' => 3, 'nome' => 'Iluminação pública', 'icone' => 'tag'], $tipo_3)
    && count($ids_tipos) === count(opcoes_ativas($conn, 'categorias')));
mysqli_query($conn, "UPDATE categorias SET ativo = 1 WHERE id = 2");
mysqli_query($conn, "UPDATE categorias SET icone = 'lightbulb' WHERE id = 3");
mysqli_query($conn, "DELETE FROM denuncias WHERE titulo = 'TipoTeste'");

// Barra "Em que pé está": passos, estado de cada um e a data em que aconteceu.
$hist_prog = [
    ['status_novo' => 'pendente',     'criado_em' => '2026-11-10 18:30:00'],
    ['status_novo' => 'aberta',       'criado_em' => '2026-11-11 10:12:00'],
    ['status_novo' => 'em_andamento', 'criado_em' => '2026-11-13 09:40:00'],
];
$base_prog = ['status' => 'em_andamento', 'criado_em' => '2026-11-10 18:30:00',
    'publicado_em' => '2026-11-11 10:12:00', 'resolvido_em' => null];
$prog = etapas_progresso($base_prog, $hist_prog);
teste('progresso_em_andamento',
    iguais(['Enviada', 'Conferida e publicada', 'Em andamento', 'Resolvida'], array_column($prog, 'titulo'))
    && iguais(['feita', 'feita', 'atual', 'futura'], array_column($prog, 'estado'))
    && iguais(['2026-11-10 18:30:00', '2026-11-11 10:12:00', '2026-11-13 09:40:00', null], array_column($prog, 'data'))
    && iguais(['check-lg', 'check-lg', 'tools', 'flag'], array_column($prog, 'icone')));

$prog = etapas_progresso(['status' => 'pendente', 'publicado_em' => null] + $base_prog, array_slice($hist_prog, 0, 1));
teste('progresso_pendente', iguais(['feita', 'atual', 'futura', 'futura'], array_column($prog, 'estado'))
    && iguais(['2026-11-10 18:30:00', null, null, null], array_column($prog, 'data')));

$prog = etapas_progresso(['status' => 'aberta'] + $base_prog, array_slice($hist_prog, 0, 2));
teste('progresso_publicada', iguais(['feita', 'feita', 'futura', 'futura'], array_column($prog, 'estado'))
    && iguais(null, $prog[2]['data']));

// Resolvida depois de reaberta: vale a data mais recente de cada passo.
$hist_reaberta = array_merge($hist_prog, [
    ['status_novo' => 'resolvida',    'criado_em' => '2026-11-14 08:00:00'],
    ['status_novo' => 'em_andamento', 'criado_em' => '2026-11-15 08:00:00'],
    ['status_novo' => 'resolvida',    'criado_em' => '2026-11-16 08:00:00'],
]);
$prog = etapas_progresso(['status' => 'resolvida', 'resolvido_em' => '2026-11-16 08:00:00'] + $base_prog, $hist_reaberta);
teste('progresso_resolvida', iguais(['feita', 'feita', 'feita', 'feita'], array_column($prog, 'estado'))
    && iguais('2026-11-15 08:00:00', $prog[2]['data'])
    && iguais('2026-11-16 08:00:00', $prog[3]['data']));

$prog = etapas_progresso(['status' => 'rejeitada', 'publicado_em' => null] + $base_prog,
    [$hist_prog[0], ['status_novo' => 'rejeitada', 'criado_em' => '2026-11-11 09:00:00']]);
teste('progresso_recusada', iguais(['Enviada', 'Recusada'], array_column($prog, 'titulo'))
    && iguais(['feita', 'recusada'], array_column($prog, 'estado'))
    && iguais('2026-11-11 09:00:00', $prog[1]['data'])
    && iguais('x-lg', $prog[1]['icone']));

// Título de cada item de "Respostas da prefeitura".
teste('titulo_historico', iguais('Enviada', titulo_historico(['status_anterior' => null, 'status_novo' => 'pendente']))
    && iguais('Em andamento', titulo_historico(['status_anterior' => 'aberta', 'status_novo' => 'em_andamento']))
    && iguais('Atualização', titulo_historico(['status_anterior' => 'aberta', 'status_novo' => 'aberta'])));

// Resolvida direto da publicada (sem "em andamento"): o passo do meio foi pulado.
$prog = etapas_progresso(['status' => 'resolvida', 'resolvido_em' => '2026-11-12 10:00:00'] + $base_prog,
    [$hist_prog[0], $hist_prog[1], ['status_novo' => 'resolvida', 'criado_em' => '2026-11-12 10:00:00']]);
teste('progresso_resolvida_sem_andamento', iguais(['feita', 'feita', 'feita', 'feita'], array_column($prog, 'estado'))
    && iguais(null, $prog[2]['data']));

// O texto embaixo de cada passo da barra.
teste('texto_data_etapa', iguais('10/11/2026', texto_data_etapa(['estado' => 'feita', 'data' => '2026-11-10 18:30:00']))
    && iguais('agora', texto_data_etapa(['estado' => 'atual', 'data' => null]))
    && iguais('aguardando', texto_data_etapa(['estado' => 'futura', 'data' => null]))
    && iguais('pulada', texto_data_etapa(['estado' => 'feita', 'data' => null])));

// Volta de status: o título conta o que aconteceu de verdade.
teste('titulo_historico_volta', iguais('Voltou a aguardar o início', titulo_historico(['status_anterior' => 'em_andamento', 'status_novo' => 'aberta']))
    && iguais('Voltou a aguardar o início', titulo_historico(['status_anterior' => 'resolvida', 'status_novo' => 'aberta']))
    && iguais('Reaberta', titulo_historico(['status_anterior' => 'resolvida', 'status_novo' => 'em_andamento']))
    && iguais('Publicada', titulo_historico(['status_anterior' => 'pendente', 'status_novo' => 'aberta'])));
