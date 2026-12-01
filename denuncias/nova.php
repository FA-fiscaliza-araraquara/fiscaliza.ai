<?php
// Cidadão registra uma denúncia, com até 5 fotos. Ela nasce pendente.
require_once __DIR__ . '/../includes/fotos.php';

exigir_nivel(['cidadao']);
$conn = db_conectar();

$valores = array_fill_keys(['titulo', 'descricao', 'endereco', 'ponto_referencia', 'categoria_id', 'bairro_id'], '');
$erros = [];
$erros_fotos = [];
$tinha_fotos = false;

if (envio_grande_demais($_SERVER, $_POST)) {
    $erros_fotos[] = 'Os arquivos enviados são grandes demais. Envie no máximo 5 fotos de até 2 MB cada.';
    $tinha_fotos = true;
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validar($_POST['csrf'] ?? null)) {
        flash_definir('danger', 'Sua sessão expirou. Tente novamente.');
        redirecionar('/fiscaliza/denuncias/nova.php');
    }
    foreach (array_keys($valores) as $campo) {
        $valores[$campo] = post_texto($campo);
    }
    $validacao = validar_denuncia($conn, $valores);
    $erros = $validacao['erros'];
    $fotos = arquivos_enviados($_FILES['fotos'] ?? null);
    $tinha_fotos = $fotos !== [];
    $erros_fotos = validar_fotos($fotos, 0);

    // Só grava se os campos E as fotos estiverem certos.
    if (!$erros && !$erros_fotos) {
        $id = criar_denuncia_com_fotos($conn, $validacao['limpos'], usuario_logado()['id'], $fotos);
        if ($id > 0) {
            flash_definir('success', 'Denúncia enviada! Ela aparece para todos depois que um agente aprovar.');
            redirecionar('/fiscaliza/denuncias/ver.php?id=' . $id);
        }
        // 0: nada foi gravado (nem a denúncia nem as fotos), o cidadão pode tentar de novo.
        $erros_fotos[] = 'Não foi possível salvar a denúncia com as fotos. Tente de novo.';
    }
}

$tipos = tipos_de_problema($conn);
$bairros = opcoes_ativas($conn, 'bairros');
$com_fotos = true;
$texto_botao = 'Enviar denúncia';
$nota_envio = 'Um agente da prefeitura vai conferir antes de publicar. Você acompanha tudo em "Minhas denúncias".';

$titulo_pagina = 'Denunciar um problema';
require __DIR__ . '/../includes/cabecalho.php';
?>

<div class="pagina-denunciar">
    <h1>Denunciar um problema</h1>
    <p class="conta-subtitulo">São 3 passos. Os campos com "opcional" você pode deixar em branco.</p>
    <?php require __DIR__ . '/../includes/form_denuncia.php'; ?>
</div>

<?php require __DIR__ . '/../includes/rodape.php'; ?>
