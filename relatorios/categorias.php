<?php
// Relatório por categoria: total de denúncias publicadas e percentual resolvido.
require_once __DIR__ . '/../includes/relatorio_ui.php';

exigir_nivel(['agente', 'admin']);
$conn = db_conectar();

$periodo = periodo_da_url();
$filtros = ['de' => $periodo['de'], 'ate' => $periodo['ate']];
$ordem = ordenacao(
    ['categoria' => 'categoria', 'total' => 'total', 'resolvidas' => 'resolvidas', 'percentual' => 'percentual_ordem'],
    'total', $_GET['ordem'] ?? null, $_GET['dir'] ?? null, 'desc'
);
$linhas = relatorio_por_categoria($conn, $filtros, $ordem);
$totais = totais_por_categoria($conn, $filtros);

$titulo_pagina = 'Relatório por categoria';
require __DIR__ . '/../includes/cabecalho.php';
?>

<?= topo_relatorio('Denúncias por categoria', 'Total de denúncias publicadas em cada categoria e o percentual já resolvido.') ?>

<form class="filtros-denuncias filtros-relatorio" method="get">
    <?= campos_periodo('Enviadas entre') ?>
    <?= botoes_filtro('/fiscaliza/relatorios/categorias.php') ?>
</form>

<?= aviso_periodo($periodo) ?>
<?= resumo_filtros([texto_periodo($periodo)]) ?>

<div class="table-responsive">
<table class="table align-middle tabela-admin tabela-relatorio">
    <thead><tr>
        <?= link_ordenar('categoria', 'Categoria', $ordem) ?>
        <?= link_ordenar('total', 'Total', $ordem) ?>
        <?= link_ordenar('resolvidas', 'Resolvidas', $ordem) ?>
        <?= link_ordenar('percentual', '% resolvido', $ordem) ?>
    </tr></thead>
    <tbody>
    <?php foreach ($linhas as $l): ?>
        <tr class="<?= $l['ativo'] ? '' : 'linha-inativa' ?>">
            <td>
                <i class="bi bi-<?= e($l['icone'] ?? 'tag') ?> me-1" aria-hidden="true"></i><?= e($l['categoria']) ?>
                <?php if (!$l['ativo']): ?><span class="badge badge-inativo ms-1">Inativa</span><?php endif; ?>
            </td>
            <td class="col-num"><?= numero($l['total']) ?></td>
            <td class="col-num"><?= numero($l['resolvidas']) ?></td>
            <td class="coluna-percentual">
                <?php if ($l['percentual'] === null): ?>
                    <span class="texto-apoio">—</span>
                <?php else: ?>
                    <span class="barra-percentual" aria-hidden="true"><span style="width: <?= e((string) $l['percentual']) ?>%"></span></span>
                    <?= e(decimal_ou_traco($l['percentual'], '%')) ?>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot><tr class="linha-totais">
        <th scope="row">Total</th>
        <td class="col-num"><?= numero($totais['total']) ?></td>
        <td class="col-num"><?= numero($totais['resolvidas']) ?></td>
        <td class="coluna-percentual"><?= e(decimal_ou_traco($totais['percentual'], '%')) ?></td>
    </tr></tfoot>
</table>
</div>

<?php require __DIR__ . '/../includes/rodape.php'; ?>
