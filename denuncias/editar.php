<?php
// O autor edita a própria denúncia enquanto ela está pendente.
// As fotos são geridas na página da denúncia (ver.php).
require_once __DIR__ . '/../includes/fotos.php';

exigir_login();
$conn = db_conectar();

$id = (int) get_texto('id');
$denuncia = $id > 0 ? buscar_denuncia($conn, $id) : null;
if ($denuncia === null || !pode_ver_denuncia($denuncia, usuario_logado())) {
    flash_definir('danger', 'Denúncia não encontrada.');
    redirecionar('/fiscaliza/denuncias/index.php');
}
if (!pode_editar_denuncia($denuncia, usuario_logado())) {
    flash_definir('danger', 'Esta denúncia não pode mais ser alterada.');
    redirecionar('/fiscaliza/denuncias/ver.php?id=' . $id);
}

$valores = [];
foreach (['titulo', 'descricao', 'endereco', 'ponto_referencia', 'categoria_id', 'bairro_id'] as $campo) {
    $valores[$campo] = (string) $denuncia[$campo];
}
$erros = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validar($_POST['csrf'] ?? null)) {
        flash_definir('danger', 'Sua sessão expirou. Tente novamente.');
        redirecionar('/fiscaliza/denuncias/editar.php?id=' . $id);
    }
    foreach (array_keys($valores) as $campo) {
        $valores[$campo] = post_texto($campo);
    }
    $validacao = validar_denuncia($conn, $valores, $denuncia);
    $erros = $validacao['erros'];
    if (!$erros) {
        if (!atualizar_denuncia($conn, $id, usuario_logado()['id'], $validacao['limpos'])) {
            flash_definir('danger', 'Esta denúncia não pode mais ser alterada.');
            redirecionar('/fiscaliza/denuncias/ver.php?id=' . $id);
        }
        flash_definir('success', 'Denúncia atualizada.');
        redirecionar('/fiscaliza/denuncias/ver.php?id=' . $id);
    }
}

$tipos = tipos_de_problema($conn, (int) $denuncia['categoria_id']);
$bairros = opcoes_ativas($conn, 'bairros', (int) $denuncia['bairro_id']);
$erros_fotos = [];
$tinha_fotos = false;
$com_fotos = false;
$texto_botao = 'Salvar alterações';
$nota_envio = 'Você pode alterar a denúncia até um agente avaliá-la. Para mexer nas fotos, use a página da denúncia.';

$titulo_pagina = 'Editar denúncia';
require __DIR__ . '/../includes/cabecalho.php';
?>

<div class="pagina-denunciar">
    <a class="voltar" href="/fiscaliza/denuncias/ver.php?id=<?= $id ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> Voltar para a denúncia</a>
    <h1>Editar denúncia</h1>
    <p class="conta-subtitulo">Mude o que precisar e salve. As fotos ficam na página da denúncia.</p>
    <?php require __DIR__ . '/../includes/form_denuncia.php'; ?>
</div>

<?php require __DIR__ . '/../includes/rodape.php'; ?>
