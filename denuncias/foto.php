<?php
// Ações de foto (só POST + CSRF): enviar, trocar, legenda e remover.
// A permissão é conferida na denúncia DA FOTO (ou na do formulário, para "enviar"),
// nunca num id que só aparece na URL. O ?denuncia= da URL serve apenas para voltar
// à página certa quando o envio é grande demais e o PHP descarta o POST.
require_once __DIR__ . '/../includes/fotos.php';

exigir_login();
$conn = db_conectar();
$usuario = usuario_logado();
$voltar = '/fiscaliza/denuncias/ver.php?id=' . (int) get_texto('denuncia');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirecionar($voltar);
}
if (envio_grande_demais($_SERVER, $_POST)) {
    flash_definir('danger', 'Os arquivos enviados são grandes demais. Envie no máximo 5 fotos de até 2 MB cada.');
    redirecionar($voltar);
}
if (!csrf_validar($_POST['csrf'] ?? null)) {
    flash_definir('danger', 'Sua sessão expirou. Tente novamente.');
    redirecionar($voltar);
}

/** Sai da página com uma mensagem de erro. */
function recusar(string $mensagem, string $url): never
{
    flash_definir('danger', $mensagem);
    redirecionar($url);
}

$acao = post_texto('acao');

if ($acao === 'enviar') {
    $denuncia = buscar_denuncia($conn, (int) get_texto('denuncia'));
    if ($denuncia === null || !pode_ver_denuncia($denuncia, $usuario)) {
        recusar('Denúncia não encontrada.', '/fiscaliza/denuncias/index.php');
    }
    $voltar = '/fiscaliza/denuncias/ver.php?id=' . (int) $denuncia['id'];
    if (!pode_gerenciar_fotos($denuncia, $usuario)) {
        recusar('Esta denúncia não pode mais ser alterada.', $voltar);
    }
    $arquivos = arquivos_enviados($_FILES['fotos'] ?? null);
    if (!$arquivos) {
        recusar('Escolha pelo menos uma foto.', $voltar);
    }
    $erros = validar_fotos($arquivos, count(fotos_da_denuncia($conn, (int) $denuncia['id'])));
    if ($erros) {
        recusar(implode(' ', $erros), $voltar);
    }
    foreach ($arquivos as $arquivo) {
        salvar_foto($conn, (int) $denuncia['id'], $arquivo, null);
    }
    flash_definir('success', count($arquivos) === 1 ? 'Foto enviada.' : 'Fotos enviadas.');
    redirecionar($voltar);
}

// As demais ações agem sobre uma foto existente.
$foto = buscar_foto($conn, (int) post_texto('foto_id'));
if ($foto === null || !pode_ver_denuncia($foto, $usuario)) {
    recusar('Denúncia não encontrada.', '/fiscaliza/denuncias/index.php');
}
$voltar = '/fiscaliza/denuncias/ver.php?id=' . (int) $foto['denuncia_id'];

if ($acao === 'remover') {
    if (!pode_remover_foto($foto, $usuario)) {
        recusar('Esta denúncia não pode mais ser alterada.', $voltar);
    }
    remover_foto($conn, (int) $foto['id']);
    flash_definir('success', 'Foto removida.');
    redirecionar($voltar);
}

if (!pode_gerenciar_fotos($foto, $usuario)) {
    recusar('Esta denúncia não pode mais ser alterada.', $voltar);
}

if ($acao === 'legenda') {
    $erro = erro_legenda(post_texto('legenda'));
    if ($erro !== null) {
        recusar($erro, $voltar);
    }
    salvar_legenda($conn, (int) $foto['id'], post_texto('legenda'));
    flash_definir('success', 'Legenda salva.');
    redirecionar($voltar);
}

if ($acao === 'trocar') {
    $arquivos = arquivos_enviados($_FILES['arquivo'] ?? null);
    if (count($arquivos) !== 1) {
        recusar('Escolha uma foto para colocar no lugar.', $voltar);
    }
    $erro = validar_foto($arquivos[0]);
    if ($erro !== null) {
        recusar($erro, $voltar);
    }
    trocar_foto($conn, (int) $foto['id'], $arquivos[0]);
    flash_definir('success', 'Foto trocada.');
    redirecionar($voltar);
}

redirecionar($voltar);
