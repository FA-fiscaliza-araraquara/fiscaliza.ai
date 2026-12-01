<?php
// Formulário de denúncia em passos, usado por denuncias/nova.php e denuncias/editar.php.
// Espera: $valores, $erros, $erros_fotos, $tipos (tipos_de_problema), $bairros,
// $com_fotos, $tinha_fotos, $texto_botao e $nota_envio (texto embaixo do botão).
if (!isset($valores, $erros, $tipos, $bairros)) {
    exit; // não é uma página: só funciona incluído por outra
}

/** Atributos de acessibilidade ligando o campo à sua mensagem de erro. */
function aria_erro_denuncia(array $erros, string $campo): string
{
    return isset($erros[$campo]) ? ' aria-invalid="true" aria-describedby="erro-' . e($campo) . '"' : '';
}

/** Um quadrado de tipo de problema: botão de rádio com ícone e nome. */
function quadrado_tipo(array $tipo, string $escolhido, bool $com_erro): string
{
    $marcado = (string) $tipo['id'] === $escolhido ? ' checked' : '';
    $erro = $com_erro ? ' aria-invalid="true" aria-describedby="erro-categoria_id"' : '';
    return '<label class="tipo"><input class="visually-hidden" type="radio" name="categoria_id" value="'
        . (int) $tipo['id'] . '" data-icone="' . e($tipo['icone']) . '"' . $marcado . $erro . '>'
        . '<i class="bi bi-' . e($tipo['icone']) . '" aria-hidden="true"></i><span>' . e($tipo['nome']) . '</span></label>';
}

// Os 8 tipos mais usados aparecem direto (duas linhas de 4); os demais ficam em "Ver outros tipos".
$escolhido = (string) $valores['categoria_id'];
$principais = array_slice($tipos, 0, 8);
$outros = array_slice($tipos, 8);
$escolhido_em_outros = in_array($escolhido, array_map('strval', array_column($outros, 'id')), true);

// Resumo inicial (o JavaScript atualiza enquanto a pessoa preenche).
$resumo_problema = 'Escolha no passo 1';
$resumo_icone = 'question-circle';
foreach ($tipos as $tipo) {
    if ((string) $tipo['id'] === $escolhido) {
        $resumo_problema = $tipo['nome'];
        $resumo_icone = $tipo['icone'];
    }
}
$resumo_bairro = $bairros[(int) $valores['bairro_id']] ?? '';
$resumo_onde = trim($valores['endereco'] . ($resumo_bairro !== '' ? ' – ' . $resumo_bairro : ''), ' –');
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
            <p class="mb-0 mt-2"><strong>Escolha as fotos novamente.</strong></p>
        <?php endif; ?>
    </div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" novalidate>
    <?= csrf_campo() ?>
    <div class="denunciar">
        <div>
            <section class="etapa" aria-labelledby="etapa-1">
                <div class="etapa-titulo"><span aria-hidden="true">1</span><h2 id="etapa-1">Qual é o problema?</h2></div>

                <fieldset>
                    <legend class="form-label">Tipo de problema</legend>
                    <div class="tipos<?= isset($erros['categoria_id']) ? ' tipos-erro' : '' ?>">
                        <?php foreach ($principais as $tipo): ?><?= quadrado_tipo($tipo, $escolhido, isset($erros['categoria_id'])) ?><?php endforeach; ?>
                    </div>
                    <?php if ($outros): ?>
                        <details class="mais-tipos"<?= $escolhido_em_outros ? ' open' : '' ?>>
                            <summary><i class="bi bi-three-dots" aria-hidden="true"></i> Ver outros tipos de problema</summary>
                            <div class="tipos">
                                <?php foreach ($outros as $tipo): ?><?= quadrado_tipo($tipo, $escolhido, isset($erros['categoria_id'])) ?><?php endforeach; ?>
                            </div>
                        </details>
                    <?php endif; ?>
                    <?php if (isset($erros['categoria_id'])): ?>
                        <div class="invalid-feedback d-block" id="erro-categoria_id"><?= e($erros['categoria_id']) ?></div>
                    <?php endif; ?>
                </fieldset>

                <div class="mt-3">
                    <label class="form-label" for="titulo">Dê um nome curto para o problema</label>
                    <input class="form-control<?= classe_erro($erros, 'titulo') ?>" id="titulo" name="titulo" maxlength="120"
                           value="<?= e($valores['titulo']) ?>" placeholder="ex.: Buraco grande perto do semáforo" required<?= aria_erro_denuncia($erros, 'titulo') ?>>
                    <?= mensagem_erro($erros, 'titulo') ?>
                </div>
                <div class="mt-3">
                    <label class="form-label" for="descricao">Conte o que está acontecendo</label>
                    <textarea class="form-control<?= classe_erro($erros, 'descricao') ?>" id="descricao" name="descricao" rows="4"
                              maxlength="2000" required<?= aria_erro_denuncia($erros, 'descricao') ?>><?= e($valores['descricao']) ?></textarea>
                    <?= mensagem_erro($erros, 'descricao') ?>
                    <div class="form-text">Diga desde quando e se oferece risco para pessoas ou carros.</div>
                </div>
            </section>

            <section class="etapa" aria-labelledby="etapa-2">
                <div class="etapa-titulo"><span aria-hidden="true">2</span><h2 id="etapa-2">Onde fica?</h2></div>
                <div class="row g-3">
                    <div class="col-md-5">
                        <label class="form-label" for="bairro_id">Bairro</label>
                        <select class="form-select<?= classe_erro($erros, 'bairro_id') ?>" id="bairro_id" name="bairro_id" required<?= aria_erro_denuncia($erros, 'bairro_id') ?>>
                            <option value="">Escolha o bairro…</option>
                            <?php foreach ($bairros as $id => $nome): ?>
                                <option value="<?= (int) $id ?>"<?= (string) $id === (string) $valores['bairro_id'] ? ' selected' : '' ?>><?= e($nome) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?= mensagem_erro($erros, 'bairro_id') ?>
                    </div>
                    <div class="col-md-7">
                        <label class="form-label" for="endereco">Rua e número aproximado</label>
                        <input class="form-control<?= classe_erro($erros, 'endereco') ?>" id="endereco" name="endereco" maxlength="200"
                               value="<?= e($valores['endereco']) ?>" placeholder="ex.: Av. Bento de Abreu, 1200" required<?= aria_erro_denuncia($erros, 'endereco') ?>>
                        <?= mensagem_erro($erros, 'endereco') ?>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="ponto_referencia">Ponto de referência <span class="texto-apoio">(opcional)</span></label>
                        <input class="form-control<?= classe_erro($erros, 'ponto_referencia') ?>" id="ponto_referencia" name="ponto_referencia" maxlength="200"
                               value="<?= e($valores['ponto_referencia']) ?>" placeholder="ex.: em frente à padaria, perto da escola"<?= aria_erro_denuncia($erros, 'ponto_referencia') ?>>
                        <?= mensagem_erro($erros, 'ponto_referencia') ?>
                    </div>
                </div>
            </section>

            <?php if ($com_fotos): ?>
                <section class="etapa" aria-labelledby="etapa-3">
                    <div class="etapa-titulo"><span aria-hidden="true">3</span><h2 id="etapa-3">Fotos <span class="texto-apoio">(opcional, até 5)</span></h2></div>
                    <div class="caixa-fotos">
                        <i class="bi bi-camera" aria-hidden="true"></i>
                        <label class="form-label" for="fotos">Escolher fotos</label>
                        <input class="form-control" type="file" id="fotos" name="fotos[]" multiple
                               accept="image/jpeg,image/png,image/webp" aria-describedby="ajuda-fotos">
                    </div>
                    <div class="form-text" id="ajuda-fotos">JPG, PNG ou WEBP de até 2 MB cada. No celular, você pode tirar a foto na hora.</div>
                    <div id="aviso-fotos" class="aviso-fotos" role="status"></div>
                    <div id="previa-fotos" class="previa-fotos"></div>
                </section>
            <?php endif; ?>
        </div>

        <aside class="resumo-denuncia" aria-labelledby="titulo-resumo">
            <h2 id="titulo-resumo">Confira antes de enviar</h2>
            <dl>
                <dt>Problema</dt>
                <dd><i id="resumo-icone" class="bi bi-<?= e($resumo_icone) ?>" aria-hidden="true"></i> <span id="resumo-problema"><?= e($resumo_problema) ?></span></dd>
                <dt>Onde</dt>
                <dd id="resumo-onde"><?= $resumo_onde !== '' ? e($resumo_onde) : 'Preencha no passo 2' ?></dd>
                <?php if ($com_fotos): ?>
                    <dt>Fotos</dt>
                    <dd id="resumo-fotos">Nenhuma foto</dd>
                <?php endif; ?>
            </dl>
            <button class="btn btn-laranja btn-lg w-100" type="submit">
                <i class="bi bi-send" aria-hidden="true"></i> <?= e($texto_botao) ?>
            </button>
            <p class="resumo-nota"><?= e($nota_envio) ?></p>
        </aside>
    </div>
</form>

<script>
// Mantém o quadro "Confira antes de enviar" em dia com o que a pessoa preenche.
(function () {
    var bairro = document.getElementById('bairro_id');
    var endereco = document.getElementById('endereco');

    document.querySelectorAll('input[name="categoria_id"]').forEach(function (opcao) {
        opcao.addEventListener('change', function () {
            document.getElementById('resumo-problema').textContent = opcao.parentElement.textContent.trim();
            document.getElementById('resumo-icone').className = 'bi bi-' + opcao.dataset.icone;
        });
    });

    function atualizarOnde() {
        var partes = [endereco.value.trim()];
        if (bairro.value) {
            partes.push(bairro.options[bairro.selectedIndex].text);
        }
        var texto = partes.filter(function (parte) { return parte !== ''; }).join(' – ');
        document.getElementById('resumo-onde').textContent = texto || 'Preencha no passo 2';
    }
    bairro.addEventListener('change', atualizarOnde);
    endereco.addEventListener('input', atualizarOnde);
})();
</script>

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
    const quantas = this.files.length;
    document.getElementById('resumo-fotos').textContent =
        quantas === 0 ? 'Nenhuma foto' : (quantas === 1 ? '1 foto' : quantas + ' fotos');
});
</script>
<?php endif; ?>
