<?php
// Administração: criar (sem id) ou editar (?id=) um bairro.
require_once __DIR__ . '/../includes/cadastros.php';
require_once __DIR__ . '/../includes/seguranca.php';

exigir_nivel(['admin']);
$conn = db_conectar();

$id = (int) get_texto('id');
$valores = ['nome' => '', 'regiao' => ''];
if ($id > 0) {
    $bairro = buscar_bairro($conn, $id);
    if ($bairro === null) {
        flash_definir('danger', 'Registro não encontrado.');
        redirecionar('/fiscaliza/admin/bairros.php');
    }
    foreach (array_keys($valores) as $campo) {
        $valores[$campo] = (string) $bairro[$campo];
    }
}
$erros = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validar($_POST['csrf'] ?? null)) {
        flash_definir('danger', 'Sua sessão expirou. Tente novamente.');
        redirecionar($_SERVER['REQUEST_URI']);
    }
    foreach (array_keys($valores) as $campo) {
        $valores[$campo] = post_texto($campo);
    }
    $validacao = validar_bairro($valores);
    $erros = $validacao['erros'];
    $limpos = $validacao['limpos'];

    $duplicado = 'Já existe um bairro com este nome.';
    if (!isset($erros['nome']) && nome_em_uso($conn, 'bairros', $limpos['nome'], $id)) {
        $erros['nome'] = $duplicado;
    }
    if (!$erros && salvar_bairro($conn, $limpos, $id) === 0) {
        $erros['nome'] = $duplicado;
    }
    if (!$erros) {
        flash_definir('success', 'Bairro salvo.');
        redirecionar('/fiscaliza/admin/bairros.php');
    }
}

$titulo_pagina = $id > 0 ? 'Editar bairro' : 'Novo bairro';
require __DIR__ . '/../includes/cabecalho.php';
?>

<div class="conta-cartao conta-cartao-largo">
    <a class="voltar" href="/fiscaliza/admin/bairros.php"><i class="bi bi-arrow-left" aria-hidden="true"></i> Bairros</a>
    <h1><?= e($titulo_pagina) ?></h1>
    <p class="conta-subtitulo">Os bairros aparecem para o cidadão na hora de registrar uma denúncia.</p>

    <form method="post" novalidate>
        <?= csrf_campo() ?>
        <div class="mb-3">
            <label class="form-label" for="nome">Nome</label>
            <input class="form-control<?= classe_erro($erros, 'nome') ?>" id="nome" name="nome" maxlength="120"
                   value="<?= e($valores['nome']) ?>" required>
            <?= mensagem_erro($erros, 'nome') ?>
        </div>
        <div class="mb-3">
            <label class="form-label" for="regiao">Região <span class="texto-apoio">(opcional)</span></label>
            <input class="form-control<?= classe_erro($erros, 'regiao') ?>" id="regiao" name="regiao" maxlength="60"
                   value="<?= e($valores['regiao']) ?>" placeholder="ex.: Vila Xavier">
            <?= mensagem_erro($erros, 'regiao') ?>
        </div>
        <button class="btn btn-laranja btn-lg w-100 mt-2" type="submit">Salvar bairro</button>
    </form>
</div>

<?php require __DIR__ . '/../includes/rodape.php'; ?>
