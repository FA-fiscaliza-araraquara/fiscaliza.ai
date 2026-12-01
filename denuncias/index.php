<?php
// Lista pública das denúncias publicadas (aberta, em andamento, resolvida),
// com busca, filtros, ordenação e paginação. Visitantes também veem.
require_once __DIR__ . '/../includes/fotos.php';
require_once __DIR__ . '/../includes/listagem.php';

$conn = db_conectar();
iniciar_sessao();
sincronizar_sessao($conn);

$filtros = [
    'busca'        => get_texto('busca'),
    'categoria_id' => (int) get_texto('categoria'),
    'bairro_id'    => (int) get_texto('bairro'),
    'status'       => in_array(get_texto('status'), STATUS_PUBLICOS, true) ? get_texto('status') : null,
];
$opcoes_ordem = [
    'recentes' => ['Mais recentes', 'publicado', 'desc'],
    'antigas'  => ['Mais antigas', 'publicado', 'asc'],
    'titulo'   => ['Título (A–Z)', 'titulo', 'asc'],
];
$escolhida = isset($opcoes_ordem[get_texto('ordem')]) ? get_texto('ordem') : 'recentes';
$ordem = ordenacao(['publicado' => 'd.publicado_em', 'titulo' => 'd.titulo'], 'publicado',
    $opcoes_ordem[$escolhida][1], $opcoes_ordem[$escolhida][2], 'desc');

$total = contar_publicas($conn, $filtros);
$paginas = paginacao($total, 12, $_GET['pagina'] ?? 1);
$denuncias = listar_publicas($conn, $filtros, $ordem, $paginas);
$filtrando = $filtros['busca'] !== '' || $filtros['categoria_id'] || $filtros['bairro_id'] || $filtros['status'];

$categorias = opcoes_ativas($conn, 'categorias', $filtros['categoria_id']);
$bairros = opcoes_ativas($conn, 'bairros', $filtros['bairro_id']);

$titulo_pagina = 'Problemas da cidade';
require __DIR__ . '/../includes/cabecalho.php';
?>

<div class="admin-topo">
    <div>
        <h1>Problemas da cidade</h1>
        <p class="admin-contagem">O que os moradores avisaram e o que a prefeitura já fez.
            <?= $total ?> <?= $total === 1 ? 'problema publicado' : 'problemas publicados' ?><?= $filtrando ? ' com esses filtros' : '' ?>.</p>
    </div>
    <?php if (nivel_permitido(usuario_logado(), ['cidadao'])): ?>
        <a class="btn btn-laranja btn-lg" href="/fiscaliza/denuncias/nova.php"><i class="bi bi-camera" aria-hidden="true"></i> Denunciar um problema</a>
    <?php endif; ?>
</div>

<form class="filtros-denuncias" method="get" role="search">
    <div>
        <label class="form-label" for="busca">Buscar</label>
        <input class="form-control" type="search" id="busca" name="busca" value="<?= e($filtros['busca']) ?>" placeholder="Palavra ou nome do bairro">
    </div>
    <div>
        <label class="form-label" for="categoria">Tipo de problema</label>
        <select class="form-select" id="categoria" name="categoria">
            <option value="">Todos os tipos</option>
            <?php foreach ($categorias as $id => $nome): ?>
                <option value="<?= (int) $id ?>"<?= $filtros['categoria_id'] === $id ? ' selected' : '' ?>><?= e($nome) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label class="form-label" for="bairro">Bairro</label>
        <select class="form-select" id="bairro" name="bairro">
            <option value="">Todos os bairros</option>
            <?php foreach ($bairros as $id => $nome): ?>
                <option value="<?= (int) $id ?>"<?= $filtros['bairro_id'] === $id ? ' selected' : '' ?>><?= e($nome) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label class="form-label" for="status">Situação</label>
        <select class="form-select" id="status" name="status">
            <option value="">Todas</option>
            <?php foreach (STATUS_PUBLICOS as $s): ?>
                <option value="<?= e($s) ?>"<?= $filtros['status'] === $s ? ' selected' : '' ?>><?= e(rotulo_status($s)) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label class="form-label" for="ordem">Ordenar por</label>
        <select class="form-select" id="ordem" name="ordem">
            <?php foreach ($opcoes_ordem as $valor => [$rotulo]): ?>
                <option value="<?= e($valor) ?>"<?= $escolhida === $valor ? ' selected' : '' ?>><?= e($rotulo) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="filtros-botoes">
        <button class="btn btn-outline-secondary" type="submit"><i class="bi bi-funnel" aria-hidden="true"></i> Filtrar</button>
        <?php if ($filtrando || $escolhida !== 'recentes'): ?><a class="btn btn-link" href="/fiscaliza/denuncias/index.php">Limpar</a><?php endif; ?>
    </div>
</form>

<?php if (!$denuncias): ?>
    <div class="vazio"><?= $filtrando ? 'Nenhuma denúncia encontrada com esses filtros.' : 'Nenhuma denúncia publicada ainda.' ?></div>
<?php else: ?>
    <div class="row g-3">
        <?php foreach ($denuncias as $d): ?>
            <div class="col-sm-6 col-lg-4">
                <a class="card h-100 cartao-denuncia" href="/fiscaliza/denuncias/ver.php?id=<?= (int) $d['id'] ?>">
                    <?php if ($d['capa']): ?>
                        <img class="cartao-capa" src="<?= e(url_foto($d['capa'])) ?>" alt="" loading="lazy">
                    <?php else: ?>
                        <div class="cartao-capa cartao-capa-vazia" aria-hidden="true"><i class="bi bi-<?= e($d['icone'] ?? 'tag') ?>"></i></div>
                    <?php endif; ?>
                    <div class="card-body">
                        <p class="cartao-categoria">
                            <i class="bi bi-<?= e($d['icone'] ?? 'tag') ?>" aria-hidden="true"></i> <?= e($d['categoria']) ?>
                        </p>
                        <h2 class="h5"><?= e($d['titulo']) ?></h2>
                        <p class="cartao-bairro"><i class="bi bi-geo-alt" aria-hidden="true"></i> <?= e($d['bairro']) ?></p>
                    </div>
                    <div class="card-footer d-flex justify-content-between align-items-center">
                        <?= selo_status($d['status']) ?>
                        <small>
                            <?php if ((int) $d['total_fotos'] > 0): ?>
                                <span class="me-2"><i class="bi bi-camera" aria-hidden="true"></i> <?= (int) $d['total_fotos'] ?><span class="visually-hidden"> <?= (int) $d['total_fotos'] === 1 ? 'foto' : 'fotos' ?></span></span>
                            <?php endif; ?>
                            <span class="visually-hidden">Publicada em</span> <?= e(formatar_data($d['publicado_em'])) ?>
                        </small>
                    </div>
                </a>
            </div>
        <?php endforeach; ?>
    </div>
    <div class="mt-4"><?= html_paginacao($paginas) ?></div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/rodape.php'; ?>
