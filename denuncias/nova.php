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
        try {
            $id = criar_denuncia_com_fotos($conn, $validacao['limpos'], usuario_logado()['id'], $fotos);
            flash_definir('success', 'Denúncia enviada! Ela aparece para todos depois que um agente aprovar.');
            redirecionar('/fiscaliza/denuncias/ver.php?id=' . $id);
        } catch (Throwable $erro) {
            // Nada foi gravado (nem a denúncia nem as fotos): o cidadão pode tentar de novo.
            error_log('Fiscaliza.ai: falha ao salvar denúncia: ' . $erro->getMessage());
            $erros_fotos[] = 'Não foi possível salvar a denúncia com as fotos. Tente de novo.';
        }
    }
}

$categorias = opcoes_ativas($conn, 'categorias');
$bairros = opcoes_ativas($conn, 'bairros');
$com_fotos = true;
$texto_botao = 'Enviar denúncia';

$titulo_pagina = 'Nova denúncia';
require __DIR__ . '/../includes/cabecalho.php';
?>

<div class="conta-cartao cartao-denuncia-form">
    <h1>Nova denúncia</h1>
    <p class="conta-subtitulo">Um agente confere cada denúncia antes de publicá-la. Você acompanha tudo em "Minhas denúncias".</p>
    <?php require __DIR__ . '/../includes/form_denuncia.php'; ?>
</div>

<?php require __DIR__ . '/../includes/rodape.php'; ?>
