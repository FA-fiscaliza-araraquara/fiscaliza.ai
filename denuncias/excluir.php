<?php
// O autor exclui a própria denúncia enquanto ela está pendente (só POST + CSRF).
// As fotos saem do disco; fotos e histórico saem do banco em cascata.
require_once __DIR__ . '/../includes/fotos.php';

exigir_login();
$conn = db_conectar();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirecionar('/fiscaliza/denuncias/minhas.php');
}
if (!csrf_validar($_POST['csrf'] ?? null)) {
    flash_definir('danger', 'Sua sessão expirou. Tente novamente.');
    redirecionar('/fiscaliza/denuncias/minhas.php');
}

$id = (int) post_texto('id');
$denuncia = $id > 0 ? buscar_denuncia($conn, $id) : null;
if ($denuncia === null || !pode_ver_denuncia($denuncia, usuario_logado())) {
    flash_definir('danger', 'Denúncia não encontrada.');
} elseif (!pode_editar_denuncia($denuncia, usuario_logado())) {
    flash_definir('danger', 'Esta denúncia não pode mais ser alterada.');
} elseif (!excluir_denuncia_pendente($conn, $id, usuario_logado()['id'])) {
    flash_definir('danger', 'Esta denúncia não pode mais ser alterada.'); // aprovada no meio tempo
} else {
    flash_definir('success', 'Denúncia excluída.');
}
redirecionar('/fiscaliza/denuncias/minhas.php');
