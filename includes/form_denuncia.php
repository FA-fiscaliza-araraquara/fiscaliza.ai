<?php
// Formulário de denúncia, usado por denuncias/nova.php e denuncias/editar.php.
// Espera: $valores, $erros, $erros_fotos, $categorias, $bairros, $com_fotos e $texto_botao.
if (!isset($valores, $erros, $categorias, $bairros)) {
    exit; // não é uma página: só funciona incluído por outra
}

/** Atributos de acessibilidade ligando o campo à sua mensagem de erro. */
function aria_erro_denuncia(array $erros, string $campo): string
{
    return isset($erros[$campo]) ? ' aria-invalid="true" aria-describedby="erro-' . e($campo) . '"' : '';
}
?>

<?php if ($erros || $erros_fotos): ?>
    <div class="alert alert-danger" role="alert">
        Corrija os campos destacados abaixo.
        <?php if ($erros_fotos): ?>
            <ul class="mb-0 mt-2">
                <?php foreach ($erros_fotos as $erro): ?><li><?= e($erro) ?></li><?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php if ($com_fotos && $tinha_fotos): ?>
            <p class="mb-0 mt-2"><strong>Selecione as fotos novamente.</strong></p>
        <?php endif; ?>
    </div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" novalidate>
    <?= csrf_campo() ?>
    <div class="row g-3">
        <div class="col-12">
            <label class="form-label" for="titulo">Título</label>
            <input class="form-control<?= classe_erro($erros, 'titulo') ?>" id="titulo" name="titulo" maxlength="120"
                   value="<?= e($valores['titulo']) ?>" placeholder="ex.: Buraco grande no meio da rua" required<?= aria_erro_denuncia($erros, 'titulo') ?>>
            <?= mensagem_erro($erros, 'titulo') ?>
        </div>
        <div class="col-sm-6">
            <label class="form-label" for="categoria_id">Categoria</label>
            <select class="form-select<?= classe_erro($erros, 'categoria_id') ?>" id="categoria_id" name="categoria_id" required<?= aria_erro_denuncia($erros, 'categoria_id') ?>>
                <option value="">Escolha…</option>
                <?php foreach ($categorias as $id => $nome): ?>
                    <option value="<?= (int) $id ?>"<?= (string) $id === (string) $valores['categoria_id'] ? ' selected' : '' ?>><?= e($nome) ?></option>
                <?php endforeach; ?>
            </select>
            <?= mensagem_erro($erros, 'categoria_id') ?>
        </div>
        <div class="col-sm-6">
            <label class="form-label" for="bairro_id">Bairro</label>
            <select class="form-select<?= classe_erro($erros, 'bairro_id') ?>" id="bairro_id" name="bairro_id" required<?= aria_erro_denuncia($erros, 'bairro_id') ?>>
                <option value="">Escolha…</option>
                <?php foreach ($bairros as $id => $nome): ?>
                    <option value="<?= (int) $id ?>"<?= (string) $id === (string) $valores['bairro_id'] ? ' selected' : '' ?>><?= e($nome) ?></option>
                <?php endforeach; ?>
            </select>
            <?= mensagem_erro($erros, 'bairro_id') ?>
        </div>
        <div class="col-12">
            <label class="form-label" for="endereco">Endereço</label>
            <input class="form-control<?= classe_erro($erros, 'endereco') ?>" id="endereco" name="endereco" maxlength="200"
                   value="<?= e($valores['endereco']) ?>" placeholder="Rua e número aproximado" required<?= aria_erro_denuncia($erros, 'endereco') ?>>
            <?= mensagem_erro($erros, 'endereco') ?>
        </div>
        <div class="col-12">
            <label class="form-label" for="ponto_referencia">Ponto de referência <span class="texto-apoio">(opcional)</span></label>
            <input class="form-control<?= classe_erro($erros, 'ponto_referencia') ?>" id="ponto_referencia" name="ponto_referencia" maxlength="200"
                   value="<?= e($valores['ponto_referencia']) ?>" placeholder="ex.: em frente à padaria"<?= aria_erro_denuncia($erros, 'ponto_referencia') ?>>
            <?= mensagem_erro($erros, 'ponto_referencia') ?>
        </div>
        <div class="col-12">
            <label class="form-label" for="descricao">Descrição</label>
            <textarea class="form-control<?= classe_erro($erros, 'descricao') ?>" id="descricao" name="descricao" rows="5"
                      maxlength="2000" required<?= aria_erro_denuncia($erros, 'descricao') ?>><?= e($valores['descricao']) ?></textarea>
            <?= mensagem_erro($erros, 'descricao') ?>
            <div class="form-text">Conte o que está acontecendo, desde quando e se oferece risco.</div>
        </div>
        <?php if ($com_fotos): ?>
            <div class="col-12">
                <label class="form-label" for="fotos">Fotos <span class="texto-apoio">(opcional)</span></label>
                <input class="form-control" type="file" id="fotos" name="fotos[]" multiple
                       accept="image/jpeg,image/png,image/webp" aria-describedby="ajuda-fotos">
                <div class="form-text" id="ajuda-fotos">Até 5 fotos JPG, PNG ou WEBP de até 2 MB cada.</div>
                <div id="aviso-fotos" class="aviso-fotos" role="status"></div>
                <div id="previa-fotos" class="previa-fotos"></div>
            </div>
        <?php endif; ?>
    </div>
    <button class="btn btn-laranja btn-lg w-100 mt-4" type="submit"><?= e($texto_botao) ?></button>
</form>

<?php if ($com_fotos): ?>
<script>
// Prévia das fotos escolhidas e aviso antecipado dos limites (o servidor confere de novo).
document.getElementById('fotos').addEventListener('change', function () {
    const previa = document.getElementById('previa-fotos');
    const avisos = [];
    previa.innerHTML = '';
    if (this.files.length > 5) {
        avisos.push('Escolha no máximo 5 fotos.');
    }
    Array.from(this.files).forEach(function (arquivo) {
        if (arquivo.size > 2 * 1024 * 1024) {
            avisos.push('A foto ' + arquivo.name + ' passa de 2 MB.');
        }
        if (!['image/jpeg', 'image/png', 'image/webp'].includes(arquivo.type)) {
            avisos.push('A foto ' + arquivo.name + ' não é JPG, PNG ou WEBP.');
            return;
        }
        const img = document.createElement('img');
        img.src = URL.createObjectURL(arquivo);
        img.alt = arquivo.name;
        previa.appendChild(img);
    });
    document.getElementById('aviso-fotos').textContent = avisos.join(' ');
});
</script>
<?php endif; ?>
