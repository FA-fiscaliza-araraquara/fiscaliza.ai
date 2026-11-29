<?php
// Administração: criar (sem id) ou editar (?id=) uma categoria.
require_once __DIR__ . '/../includes/cadastros.php';
require_once __DIR__ . '/../includes/seguranca.php';

exigir_nivel(['admin']);
$conn = db_conectar();

$id = (int) get_texto('id');
$valores = ['nome' => '', 'descricao' => '', 'icone' => ''];
if ($id > 0) {
    $categoria = buscar_categoria($conn, $id);
    if ($categoria === null) {
        flash_definir('danger', 'Registro não encontrado.');
        redirecionar('/fiscaliza/admin/categorias.php');
    }
    foreach (array_keys($valores) as $campo) {
        $valores[$campo] = (string) $categoria[$campo];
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
    $validacao = validar_categoria($valores);
    $erros = $validacao['erros'];
    $limpos = $validacao['limpos'];

    $duplicado = 'Já existe uma categoria com este nome.';
    if (!isset($erros['nome']) && nome_em_uso($conn, 'categorias', $limpos['nome'], $id)) {
        $erros['nome'] = $duplicado;
    }
    if (!$erros && salvar_categoria($conn, $limpos, $id) === 0) {
        $erros['nome'] = $duplicado;
    }
    if (!$erros) {
        flash_definir('success', 'Categoria salva.');
        redirecionar('/fiscaliza/admin/categorias.php');
    }
}

$titulo_pagina = $id > 0 ? 'Editar categoria' : 'Nova categoria';
require __DIR__ . '/../includes/cabecalho.php';
?>

<div class="conta-cartao conta-cartao-largo">
    <a class="voltar" href="/fiscaliza/admin/categorias.php"><i class="bi bi-arrow-left" aria-hidden="true"></i> Categorias</a>
    <h1><?= e($titulo_pagina) ?></h1>
    <p class="conta-subtitulo">As categorias aparecem para o cidadão na hora de registrar uma denúncia.</p>

    <form method="post" novalidate>
        <?= csrf_campo() ?>
        <div class="mb-3">
            <label class="form-label" for="nome">Nome</label>
            <input class="form-control<?= classe_erro($erros, 'nome') ?>" id="nome" name="nome" maxlength="80"
                   value="<?= e($valores['nome']) ?>" required>
            <?= mensagem_erro($erros, 'nome') ?>
        </div>
        <div class="mb-3">
            <label class="form-label" for="descricao">Descrição <span class="texto-apoio">(opcional)</span></label>
            <textarea class="form-control<?= classe_erro($erros, 'descricao') ?>" id="descricao" name="descricao"
                      rows="2" maxlength="255"><?= e($valores['descricao']) ?></textarea>
            <?= mensagem_erro($erros, 'descricao') ?>
        </div>
        <div class="mb-3">
            <label class="form-label" for="icone">Ícone <span class="texto-apoio">(opcional)</span></label>
            <div class="input-group has-validation">
                <span class="input-group-text"><i id="previa-icone" class="bi bi-<?= e(preg_match('/^[a-z0-9-]+$/', $valores['icone']) ? $valores['icone'] : 'tag') ?>" aria-hidden="true"></i></span>
                <input class="form-control<?= classe_erro($erros, 'icone') ?>" id="icone" name="icone" maxlength="40"
                       value="<?= e($valores['icone']) ?>" placeholder="ex.: trash" aria-describedby="ajuda-icone">
                <?= mensagem_erro($erros, 'icone') ?>
            </div>
            <div class="form-text" id="ajuda-icone">Nome de um ícone do <a href="https://icons.getbootstrap.com" target="_blank" rel="noopener">Bootstrap Icons</a>, sem o "bi-".</div>
        </div>
        <button class="btn btn-laranja btn-lg w-100 mt-2" type="submit">Salvar categoria</button>
    </form>
</div>

<script>
// Prévia do ícone enquanto digita.
document.getElementById('icone').addEventListener('input', function () {
    const nome = this.value.trim();
    document.getElementById('previa-icone').className = 'bi bi-' + (/^[a-z0-9-]+$/.test(nome) ? nome : 'tag');
});
</script>

<?php require __DIR__ . '/../includes/rodape.php'; ?>
