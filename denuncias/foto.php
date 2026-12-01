<?php
// Ações de foto (só POST + CSRF): enviar, trocar, legenda e remover.
// "enviar" age na denúncia do ?denuncia= da URL; as outras ações agem na
// denúncia DA FOTO (foto_id), nunca num id solto do formulário. Em todos os
// casos a permissão é conferida na denúncia certa, lida do banco. O ?denuncia=
// também serve para voltar à página certa quando o envio é grande demais e o
// PHP descarta o POST.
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
    try {
        if (!adicionar_fotos($conn, (int) $denuncia['id'], (int) $usuario['id'], $arquivos)) {
            recusar('Esta denúncia não pode mais ser alterada.', $voltar);
        }
    } catch (Throwable $erro) {
        error_log('Fiscaliza.ai: falha ao enviar fotos: ' . $erro->getMessage());
        recusar('Não foi possível salvar as fotos. Tente de novo.', $voltar);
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
    if (!salvar_legenda($conn, (int) $foto['id'], (int) $usuario['id'], post_texto('legenda'))) {
        recusar('Esta denúncia não pode mais ser alterada.', $voltar);
    }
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
    try {
        if (!trocar_foto($conn, (int) $foto['id'], (int) $usuario['id'], $arquivos[0])) {
            recusar('Esta denúncia não pode mais ser alterada.', $voltar);
        }
    } catch (Throwable $erro) {
        error_log('Fiscaliza.ai: falha ao trocar foto: ' . $erro->getMessage());
        recusar('Não foi possível trocar a foto. Tente de novo.', $voltar);
    }
    flash_definir('success', 'Foto trocada.');
    redirecionar($voltar);
}

redirecionar($voltar);
