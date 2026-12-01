<?php
// Ações de moderação (só POST + CSRF), enviadas pelo painel da página da denúncia:
// aprovar, rejeitar, status, prioridade e comentar. Cada formulário manda também
// o status_atual que a página mostrou: se mudou, a ação é recusada (conflito).
require_once __DIR__ . '/../includes/moderacao.php';

exigir_nivel(['agente', 'admin']);
$conn = db_conectar();
$agente_id = usuario_logado()['id'];

$id = (int) post_texto('id');
$voltar = '/fiscaliza/denuncias/ver.php?id=' . $id . '#moderacao';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirecionar('/fiscaliza/agente/moderacao.php');
}
if (!csrf_validar($_POST['csrf'] ?? null)) {
    flash_definir('danger', 'Sua sessão expirou. Tente novamente.');
    redirecionar($voltar);
}

$denuncia = $id > 0 ? buscar_denuncia($conn, $id) : null;
if ($denuncia === null) {
    flash_definir('danger', 'Denúncia não encontrada.');
    redirecionar('/fiscaliza/agente/moderacao.php');
}
if (!pode_moderar($denuncia, usuario_logado())) {
    flash_definir('danger', MSG_PROPRIA);
    redirecionar($voltar);
}

$status_atual = post_texto('status_atual');
$acao = post_texto('acao');
$sucesso = '';

switch ($acao) {
    case 'aprovar':
        // Aprovar e rejeitar sempre partem de "pendente": a própria função confere isso.
        $erro = aprovar_denuncia($conn, $id, $agente_id, post_texto('prioridade'), post_texto('comentario'),
            post_texto('versao'));
        $sucesso = 'Denúncia aprovada e publicada.';
        break;
    case 'rejeitar':
        $erro = rejeitar_denuncia($conn, $id, $agente_id, post_texto('motivo'));
        $sucesso = 'Denúncia rejeitada.';
        break;
    case 'status':
        $para = post_texto('para');
        $erro = mudar_status($conn, $id, $agente_id, $status_atual, $para, post_texto('comentario'));
        $sucesso = 'Status alterado para ' . mb_strtolower(rotulo_status($para)) . '.';
        break;
    case 'prioridade':
        $erro = mudar_prioridade($conn, $id, $agente_id, $status_atual, post_texto('prioridade'));
        $sucesso = 'Prioridade alterada.';
        break;
    case 'comentar':
        $erro = comentar_denuncia($conn, $id, $agente_id, $status_atual, post_texto('comentario'));
        $sucesso = 'Comentário registrado.';
        break;
    default:
        $erro = MSG_TRANSICAO;
}

if ($erro !== null) {
    flash_definir('danger', $erro);
} else {
    flash_definir('success', $sucesso);
}
redirecionar($voltar);
