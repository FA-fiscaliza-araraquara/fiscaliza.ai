<?php
// Relatório por bairro: denúncias abertas, em andamento e resolvidas (as públicas).
require_once __DIR__ . '/../includes/relatorio_ui.php';

exigir_nivel(['agente', 'admin']);
$conn = db_conectar();

$periodo = periodo_da_url();
$filtros = [
    'de'    => $periodo['de'],
    'ate'   => $periodo['ate'],
    'busca' => get_texto('busca'),
    'todos' => get_texto('todos') === '1',
];
$ordem = ordenacao(
    ['bairro' => 'bairro', 'regiao' => 'regiao', 'abertas' => 'abertas', 'em_andamento' => 'em_andamento',
     'resolvidas' => 'resolvidas', 'total' => 'total'],
    'total', $_GET['ordem'] ?? null, $_GET['dir'] ?? null, 'desc'
);
$quantos = contar_relatorio_por_bairro($conn, $filtros);
$paginas = paginacao($quantos, 30, $_GET['pagina'] ?? 1);
$linhas = relatorio_por_bairro($conn, $filtros, $ordem, $paginas);
$totais = totais_por_bairro($conn, $filtros);

$titulo_pagina = 'Relatório por bairro';
require __DIR__ . '/../includes/cabecalho.php';
?>

<?= topo_relatorio('Denúncias por bairro', 'Denúncias publicadas em cada bairro, separadas em abertas, em andamento e resolvidas.') ?>

<form class="filtros-denuncias filtros-relatorio" method="get">
    <?= campos_periodo('Enviadas entre') ?>
    <div>
        <label class="form-label" for="busca">Bairro ou região</label>
        <input class="form-control" type="search" id="busca" name="busca" value="<?= e($filtros['busca']) ?>" placeholder="ex.: Vila Xavier">
    </div>
    <div class="form-check align-self-center">
        <input class="form-check-input" type="checkbox" id="todos" name="todos" value="1"<?= $filtros['todos'] ? ' checked' : '' ?>>
        <label class="form-check-label" for="todos">Mostrar também bairros sem denúncias</label>
    </div>
    <?= botoes_filtro('/fiscaliza/relatorios/bairros.php') ?>
</form>

<?= aviso_periodo($periodo) ?>
<?= resumo_filtros([
    texto_periodo($periodo),
    $filtros['busca'] !== '' ? 'Busca: ' . $filtros['busca'] : '',
    $filtros['todos'] ? 'Inclui bairros sem denúncias' : '',
]) ?>

<?php if (!$linhas): ?>
    <?= vazio_relatorio() ?>
<?php else: ?>
    <p class="admin-contagem"><?= numero($quantos) ?> <?= $quantos === 1 ? 'bairro' : 'bairros' ?></p>
    <div class="table-responsive">
    <table class="table align-middle tabela-admin tabela-relatorio">
        <thead><tr>
            <?= link_ordenar('bairro', 'Bairro', $ordem) ?>
            <?= link_ordenar('regiao', 'Região', $ordem) ?>
            <?= link_ordenar('abertas', 'Abertas', $ordem) ?>
            <?= link_ordenar('em_andamento', 'Em andamento', $ordem) ?>
            <?= link_ordenar('resolvidas', 'Resolvidas', $ordem) ?>
            <?= link_ordenar('total', 'Total', $ordem) ?>
        </tr></thead>
        <tbody>
        <?php foreach ($linhas as $l): ?>
            <tr>
                <td><?= e($l['bairro']) ?></td>
                <td><?= $l['regiao'] !== null ? e($l['regiao']) : '<span class="texto-apoio">—</span>' ?></td>
                <td class="col-num"><?= numero($l['abertas']) ?></td>
                <td class="col-num"><?= numero($l['em_andamento']) ?></td>
                <td class="col-num"><?= numero($l['resolvidas']) ?></td>
                <td class="col-num"><strong><?= numero($l['total']) ?></strong></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot><tr class="linha-totais">
            <th scope="row" colspan="2">Total<?= $paginas['paginas'] > 1 ? ' (todas as páginas)' : '' ?></th>
            <td class="col-num"><?= numero($totais['abertas']) ?></td>
            <td class="col-num"><?= numero($totais['em_andamento']) ?></td>
            <td class="col-num"><?= numero($totais['resolvidas']) ?></td>
            <td class="col-num"><?= numero($totais['total']) ?></td>
        </tr></tfoot>
    </table>
    </div>
    <div class="nao-imprimir"><?= html_paginacao($paginas) ?></div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/rodape.php'; ?>
