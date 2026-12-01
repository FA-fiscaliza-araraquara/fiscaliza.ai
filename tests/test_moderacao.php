<?php
// Regras da moderação. Cria um cidadão, um agente e denúncias próprias
// (com "ModTeste" no título) e apaga tudo no fim.

require_once __DIR__ . '/../includes/moderacao.php';
require_once __DIR__ . '/../includes/listagem.php';

$conn = db_conectar();

mysqli_query($conn, "INSERT INTO usuarios (nome, sobrenome, cpf, email, data_nascimento, senha_hash, nivel) VALUES
    ('Cida', 'ModTeste', '91000000001', 'cida.mod@teste.com', '2000-01-01', REPEAT('a', 64), 'cidadao'),
    ('Gil', 'ModTeste', '91000000002', 'gil.mod@teste.com', '2000-01-01', REPEAT('a', 64), 'agente')");
$id_cida = (int) mysqli_fetch_row(mysqli_query($conn, "SELECT id FROM usuarios WHERE email = 'cida.mod@teste.com'"))[0];
$id_gil = (int) mysqli_fetch_row(mysqli_query($conn, "SELECT id FROM usuarios WHERE email = 'gil.mod@teste.com'"))[0];
$cida = ['id' => $id_cida, 'nivel' => 'cidadao'];
$gil = ['id' => $id_gil, 'nivel' => 'agente'];
$admin = ['id' => 1, 'nivel' => 'admin'];

/** Cria uma denúncia pendente da Cida e devolve o id. */
function denuncia_mod(mysqli $conn, int $autor, string $titulo): int
{
    return criar_denuncia($conn, ['titulo' => "ModTeste $titulo", 'descricao' => 'Descrição de teste comprida',
        'endereco' => 'Rua teste', 'ponto_referencia' => null, 'categoria_id' => 1, 'bairro_id' => 1], $autor);
}

function linhas_historico(mysqli $conn, int $id): array
{
    return historico_denuncia($conn, $id);
}

teste('transicoes_permitidas',
    transicao_permitida('pendente', 'aberta') && transicao_permitida('pendente', 'rejeitada')
    && transicao_permitida('aberta', 'em_andamento') && transicao_permitida('aberta', 'resolvida')
    && transicao_permitida('em_andamento', 'resolvida') && transicao_permitida('em_andamento', 'aberta')
    && transicao_permitida('resolvida', 'em_andamento')
    && !transicao_permitida('rejeitada', 'aberta') && !transicao_permitida('pendente', 'resolvida')
    && !transicao_permitida('aberta', 'pendente') && !transicao_permitida('xyz', 'aberta')
    && !transicao_permitida('resolvida', 'resolvida'));

$propria_do_gil = ['status' => 'pendente', 'autor_id' => $id_gil];
$da_cida = ['status' => 'pendente', 'autor_id' => $id_cida];
teste('pode_moderar', pode_moderar($da_cida, $gil) && pode_moderar($da_cida, $admin)
    && !pode_moderar($da_cida, $cida) && !pode_moderar($da_cida, null)
    && !pode_moderar($propria_do_gil, $gil));

// Aprovar
$d1 = denuncia_mod($conn, $id_cida, 'Aprovar');
$erro = aprovar_denuncia($conn, $d1, $id_gil, 'alta', '');
$den = buscar_denuncia($conn, $d1);
$hist = linhas_historico($conn, $d1);
teste('aprovar_denuncia_publica', iguais(null, $erro)
    && iguais('aberta', $den['status']) && iguais('alta', $den['prioridade'])
    && $den['publicado_em'] !== null && iguais($id_gil, (int) $den['agente_id'])
    && iguais(2, count($hist))
    && iguais('pendente', $hist[1]['status_anterior']) && iguais('aberta', $hist[1]['status_novo'])
    && iguais('Denúncia aprovada e publicada.', $hist[1]['comentario'])
    && iguais($id_gil, (int) $hist[1]['usuario_id']));

$d2 = denuncia_mod($conn, $id_cida, 'Prioridade errada');
teste('aprovar_exige_prioridade',
    iguais('Escolha uma prioridade.', aprovar_denuncia($conn, $d2, $id_gil, 'altissima', ''))
    && iguais('pendente', buscar_denuncia($conn, $d2)['status'])
    && iguais(1, count(linhas_historico($conn, $d2))));

teste('agente_nao_avalia_a_propria', iguais('Você não pode avaliar uma denúncia que você mesmo enviou.',
    aprovar_denuncia($conn, denuncia_mod($conn, $id_gil, 'Do proprio agente'), $id_gil, 'alta', '')));

// Rejeitar
teste('rejeitar_exige_motivo',
    iguais('Informe o motivo da rejeição (5 a 255 caracteres).', rejeitar_denuncia($conn, $d2, $id_gil, 'ok'))
    && iguais('pendente', buscar_denuncia($conn, $d2)['status']));

$erro = rejeitar_denuncia($conn, $d2, $id_gil, 'Duplicada da denúncia anterior');
$den = buscar_denuncia($conn, $d2);
$hist = linhas_historico($conn, $d2);
teste('rejeitar_denuncia_grava_motivo', iguais(null, $erro)
    && iguais('rejeitada', $den['status']) && iguais('Duplicada da denúncia anterior', $den['motivo_rejeicao'])
    && iguais(null, $den['publicado_em']) && iguais(2, count($hist))
    && iguais('Duplicada da denúncia anterior', $hist[1]['comentario']));

// Conflito: o formulário achava que ainda estava pendente, mas já foi rejeitada.
teste('mudar_status_conflito',
    iguais('Esta denúncia foi alterada por outra pessoa enquanto você a avaliava. Confira e tente de novo.',
        aprovar_denuncia($conn, $d2, $id_gil, 'alta', ''))
    && iguais('Esta denúncia foi alterada por outra pessoa enquanto você a avaliava. Confira e tente de novo.',
        mudar_status($conn, $d1, $id_gil, 'em_andamento', 'resolvida', 'Resolvido pela equipe'))
    && iguais('rejeitada', buscar_denuncia($conn, $d2)['status'])
    && iguais(2, count(linhas_historico($conn, $d2))));

// Mudar status
teste('mudar_status_exige_comentario',
    iguais('Explique a mudança no comentário (5 a 1000 caracteres).',
        mudar_status($conn, $d1, $id_gil, 'aberta', 'em_andamento', ''))
    && iguais('aberta', buscar_denuncia($conn, $d1)['status']));

teste('mudar_status_transicao_proibida',
    iguais('Esta mudança de status não é permitida.', mudar_status($conn, $d1, $id_gil, 'aberta', 'pendente', 'Voltando'))
    && iguais('Esta mudança de status não é permitida.', mudar_status($conn, $d2, $id_gil, 'rejeitada', 'aberta', 'Reconsiderada'))
    && iguais('aberta', buscar_denuncia($conn, $d1)['status']));

$e1 = mudar_status($conn, $d1, $id_gil, 'aberta', 'em_andamento', 'Equipe enviada ao local');
$e2 = mudar_status($conn, $d1, 1, 'em_andamento', 'resolvida', 'Buraco tapado');
$den = buscar_denuncia($conn, $d1);
teste('mudar_status_resolvida_grava_data', iguais(null, $e1) && iguais(null, $e2)
    && iguais('resolvida', $den['status']) && $den['resolvido_em'] !== null
    && iguais($id_gil, (int) $den['agente_id'])  // o responsável continua sendo quem aprovou
    && iguais(4, count(linhas_historico($conn, $d1))));

$e3 = mudar_status($conn, $d1, $id_gil, 'resolvida', 'em_andamento', 'O buraco voltou a abrir');
$den = buscar_denuncia($conn, $d1);
teste('reabrir_limpa_data', iguais(null, $e3)
    && iguais('em_andamento', $den['status']) && iguais(null, $den['resolvido_em']));

// Prioridade e comentário
mysqli_query($conn, "UPDATE denuncias SET prioridade = 'media' WHERE id = $d1");
$erro = mudar_prioridade($conn, $d1, $id_gil, 'em_andamento', 'urgente');
$hist = linhas_historico($conn, $d1);
$ultimo = end($hist);
teste('mudar_prioridade_registra_historico', iguais(null, $erro)
    && iguais('urgente', buscar_denuncia($conn, $d1)['prioridade'])
    && iguais('Prioridade alterada de Média para Urgente.', $ultimo['comentario'])
    && iguais('em_andamento', $ultimo['status_anterior']) && iguais('em_andamento', $ultimo['status_novo'])
    && iguais('Escolha uma prioridade.', mudar_prioridade($conn, $d1, $id_gil, 'em_andamento', 'x')));

$antes = count(linhas_historico($conn, $d1));
$erro = comentar_denuncia($conn, $d1, $id_gil, 'em_andamento', 'Material de asfalto chega amanhã');
$hist = linhas_historico($conn, $d1);
teste('comentar_nao_muda_status', iguais(null, $erro)
    && iguais('em_andamento', buscar_denuncia($conn, $d1)['status'])
    && iguais($antes + 1, count($hist))
    && iguais('Material de asfalto chega amanhã', end($hist)['comentario'])
    && iguais('Escreva um comentário (5 a 1000 caracteres).', comentar_denuncia($conn, $d1, $id_gil, 'em_andamento', 'oi')));

// Fila
$p1 = denuncia_mod($conn, $id_cida, 'Fila velha');
$p2 = denuncia_mod($conn, $id_cida, 'Fila nova');
mysqli_query($conn, "UPDATE denuncias SET criado_em = '2026-01-01 10:00:00' WHERE id = $p1");
mysqli_query($conn, "UPDATE denuncias SET criado_em = '2026-06-01 10:00:00' WHERE id = $p2");
$a1 = denuncia_mod($conn, $id_cida, 'Baixa');
$a2 = denuncia_mod($conn, $id_cida, 'Urgente');
aprovar_denuncia($conn, $a1, $id_gil, 'baixa', '');
aprovar_denuncia($conn, $a2, $id_gil, 'urgente', '');

$ordem_pend = ordenacao(['enviada' => 'd.criado_em'], 'enviada', null, null, 'asc');
$ordem_pub = ordenacao(['prioridade' => SQL_ORDEM_PRIORIDADE], 'prioridade', null, null, 'asc');
$pag = paginacao(100, 100, 1);
$so_teste = ['busca' => 'ModTeste'];
$pendentes = listar_fila($conn, 'pendente', $so_teste, $ordem_pend, $pag);
$abertas = listar_fila($conn, 'aberta', $so_teste, $ordem_pub, $pag);
$urgentes = listar_fila($conn, 'aberta', $so_teste + ['prioridade' => 'urgente'], $ordem_pub, $pag);
$resumo = resumo_fila($conn);
teste('listar_fila_e_resumo',
    iguais(['pendente'], array_values(array_unique(array_column($pendentes, 'status'))))
    && iguais('ModTeste Fila velha', $pendentes[0]['titulo'])
    && iguais(['ModTeste Urgente', 'ModTeste Baixa'], array_column($abertas, 'titulo'))
    && iguais(['ModTeste Urgente'], array_column($urgentes, 'titulo'))
    && iguais('Cida', $abertas[0]['autor_nome']) && iguais('Gil', $abertas[0]['agente_nome'])
    && iguais(count($pendentes), contar_fila($conn, 'pendente', $so_teste))
    && iguais(['pendente', 'aberta', 'em_andamento', 'resolvida', 'rejeitada'], array_keys($resumo))
    && iguais(contar_fila($conn, 'aberta', []), $resumo['aberta']));

// Revisão: o agente só aprova o conteúdo que viu (versão do texto + fotos).
$dv = denuncia_mod($conn, $id_cida, 'Versao');
$v1 = versao_denuncia($conn, $dv);
$limpos_v = ['titulo' => 'ModTeste Versao trocada', 'descricao' => 'Outro texto, que o agente não leu',
    'endereco' => 'Rua teste', 'ponto_referencia' => null, 'categoria_id' => 1, 'bairro_id' => 1];
atualizar_denuncia($conn, $dv, $id_cida, $limpos_v);
$v2 = versao_denuncia($conn, $dv);
mysqli_query($conn, "INSERT INTO fotos (denuncia_id, arquivo, nome_original, tipo_mime, tamanho_bytes)
    VALUES ($dv, 'versao_teste.png', 'x.png', 'image/png', 1)");
$v3 = versao_denuncia($conn, $dv);
teste('versao_muda_com_conteudo', $v1 !== $v2 && $v2 !== $v3 && iguais($v3, versao_denuncia($conn, $dv)));

teste('aprovar_recusa_conteudo_alterado',
    iguais('O autor alterou esta denúncia enquanto você a avaliava. Confira o conteúdo atualizado e aprove de novo.',
        aprovar_denuncia($conn, $dv, $id_gil, 'alta', '', $v1))
    && iguais('pendente', buscar_denuncia($conn, $dv)['status'])
    && iguais(null, aprovar_denuncia($conn, $dv, $id_gil, 'alta', '', $v3))
    && iguais('aberta', buscar_denuncia($conn, $dv)['status']));
mysqli_query($conn, "DELETE FROM fotos WHERE denuncia_id = $dv");

// Limpeza
mysqli_query($conn, "DELETE FROM denuncias WHERE autor_id IN ($id_cida, $id_gil)");
mysqli_query($conn, "DELETE FROM usuarios WHERE id IN ($id_cida, $id_gil)");

// Quanto tempo a denúncia espera avaliação (cartões da fila de moderação).
teste('dias_esperando', iguais('Enviada hoje', dias_esperando('2026-12-01 08:00:00', '2026-12-01 23:00:00'))
    && iguais('Esperando há 1 dia', dias_esperando('2026-11-30 23:00:00', '2026-12-01 08:00:00'))
    && iguais('Esperando há 5 dias', dias_esperando('2026-11-26 10:00:00', '2026-12-01 09:00:00'))
    && iguais('Enviada hoje', dias_esperando('2026-12-02 10:00:00', '2026-12-01 09:00:00')));
