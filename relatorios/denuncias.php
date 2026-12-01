<?php
// Relatório de denúncias: todas (inclusive pendentes e rejeitadas), com filtros
// por período, status, categoria e bairro.
require_once __DIR__ . '/../includes/relatorio_ui.php';

exigir_nivel(['agente', 'admin']);
$conn = db_conectar();

$periodo = periodo_da_url();
$filtros = [
    'de'           => $periodo['de'],
    'ate'          => $periodo['ate'],
    'status'       => in_array(get_texto('status'), STATUS_FILA, true) ? get_texto('status') : null,
    'categoria_id' => (int) get_texto('categoria'),
    'bairro_id'    => (int) get_texto('bairro'),
];
$ordem = ordenacao(
    ['codigo' => 'd.id', 'titulo' => 'd.titulo', 'categoria' => 'c.nome', 'bairro' => 'b.nome', 'status' => 'd.status',
     'prioridade' => SQL_ORDEM_PRIORIDADE, 'enviada' => 'd.criado_em', 'publicada' => 'd.publicado_em'],
    'enviada', $_GET['ordem'] ?? null, $_GET['dir'] ?? null, 'desc'
);
$total = contar_relatorio_denuncias($conn, $filtros);
$paginas = paginacao($total, 25, $_GET['pagina'] ?? 1);
$linhas = relatorio_denuncias($conn, $filtros, $ordem, $paginas);

$categorias = opcoes_ativas($conn, 'categorias', $filtros['categoria_id']);
$bairros = opcoes_ativas($conn, 'bairros', $filtros['bairro_id']);

$titulo_pagina = 'Relatório de denúncias';
require __DIR__ . '/../includes/cabecalho.php';
?>

<?= topo_relatorio('Denúncias', 'Todas as denúncias, inclusive pendentes e rejeitadas.') ?>

<form class="filtros-denuncias filtros-relatorio" method="get">
    <?= campos_periodo('Enviadas entre') ?>
    <div>
        <label class="form-label" for="status">Status</label>
        <select class="form-select" id="status" name="status">
            <option value="">Todos</option>
            <?php foreach (STATUS_FILA as $s): ?>
                <option value="<?= e($s) ?>"<?= $filtros['status'] === $s ? ' selected' : '' ?>><?= e(rotulo_status($s)) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label class="form-label" for="categoria">Categoria</label>
        <select class="form-select" id="categoria" name="categoria">
            <option value="">Todas</option>
            <?php foreach ($categorias as $id => $nome): ?>
                <option value="<?= (int) $id ?>"<?= $filtros['categoria_id'] === $id ? ' selected' : '' ?>><?= e($nome) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label class="form-label" for="bairro">Bairro</label>
        <select class="form-select" id="bairro" name="bairro">
            <option value="">Todos</option>
            <?php foreach ($bairros as $id => $nome): ?>
                <option value="<?= (int) $id ?>"<?= $filtros['bairro_id'] === $id ? ' selected' : '' ?>><?= e($nome) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <?= botoes_filtro('/fiscaliza/relatorios/denuncias.php') ?>
</form>

<?= aviso_periodo($periodo) ?>
<?= resumo_filtros([
    texto_periodo($periodo),
    $filtros['status'] ? 'Status: ' . rotulo_status($filtros['status']) : '',
    $filtros['categoria_id'] ? 'Categoria: ' . ($categorias[$filtros['categoria_id']] ?? '?') : '',
    $filtros['bairro_id'] ? 'Bairro: ' . ($bairros[$filtros['bairro_id']] ?? '?') : '',
]) ?>

<?php if (!$linhas): ?>
    <?= vazio_relatorio() ?>
<?php else: ?>
    <p class="admin-contagem"><?= numero($total) ?> <?= $total === 1 ? 'denúncia' : 'denúncias' ?></p>
    <div class="table-responsive">
    <table class="table align-middle tabela-admin tabela-relatorio">
        <thead><tr>
            <?= link_ordenar('codigo', 'Código', $ordem) ?>
            <?= link_ordenar('titulo', 'Título', $ordem) ?>
            <?= link_ordenar('categoria', 'Categoria', $ordem) ?>
            <?= link_ordenar('bairro', 'Bairro', $ordem) ?>
            <?= link_ordenar('status', 'Status', $ordem) ?>
            <?= link_ordenar('prioridade', 'Prioridade', $ordem) ?>
            <?= link_ordenar('enviada', 'Enviada em', $ordem) ?>
            <?= link_ordenar('publicada', 'Publicada em', $ordem) ?>
        </tr></thead>
        <tbody>
        <?php foreach ($linhas as $d): ?>
            <tr>
                <td class="text-nowrap">#<?= (int) $d['id'] ?></td>
                <td><a class="link-titulo" href="/fiscaliza/denuncias/ver.php?id=<?= (int) $d['id'] ?>"><?= e($d['titulo']) ?></a></td>
                <td><?= e($d['categoria']) ?></td>
                <td><?= e($d['bairro']) ?></td>
                <td><span class="badge-status badge-status-<?= e($d['status']) ?>"><?= e(rotulo_status($d['status'])) ?></span></td>
                <td><?= in_array($d['status'], STATUS_PUBLICOS, true) ? e(rotulo_prioridade($d['prioridade'])) : '<span class="texto-apoio">—</span>' ?></td>
                <td class="text-nowrap"><?= e(formatar_data($d['criado_em'])) ?></td>
                <td class="text-nowrap"><?= $d['publicado_em'] ? e(formatar_data($d['publicado_em'])) : '<span class="texto-apoio">—</span>' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <div class="nao-imprimir"><?= html_paginacao($paginas) ?></div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/rodape.php'; ?>
