<?php
// Relatório de desempenho dos agentes (só admin).
require_once __DIR__ . '/../includes/relatorio_ui.php';

exigir_nivel(['admin']);
$conn = db_conectar();

$periodo = periodo_da_url();
$filtros = ['de' => $periodo['de'], 'ate' => $periodo['ate']];
$ordem = ordenacao(
    ['nome' => 'nome_completo', 'nivel' => 'u.nivel', 'avaliadas' => 'avaliadas', 'aprovadas' => 'aprovadas',
     'rejeitadas' => 'rejeitadas', 'resolvidas' => 'resolvidas', 'dias' => 'dias_ordem'],
    'avaliadas', $_GET['ordem'] ?? null, $_GET['dir'] ?? null, 'desc'
);
$linhas = relatorio_desempenho($conn, $filtros, $ordem);

$titulo_pagina = 'Desempenho dos agentes';
require __DIR__ . '/../includes/cabecalho.php';
?>

<?= topo_relatorio('Desempenho dos agentes',
    'Denúncias avaliadas, aprovadas, rejeitadas e resolvidas por agente e administrador, e o tempo médio do envio até a resolução.') ?>

<form class="filtros-denuncias filtros-relatorio" method="get">
    <?= campos_periodo('Ações entre') ?>
    <?= botoes_filtro('/fiscaliza/relatorios/agentes.php') ?>
</form>

<?= aviso_periodo($periodo) ?>
<?= resumo_filtros([texto_periodo($periodo)]) ?>

<?php if (!$linhas): ?>
    <?= vazio_relatorio() ?>
<?php else: ?>
    <div class="table-responsive">
    <table class="table align-middle tabela-admin tabela-relatorio">
        <thead><tr>
            <?= link_ordenar('nome', 'Nome', $ordem) ?>
            <?= link_ordenar('nivel', 'Nível', $ordem) ?>
            <?= link_ordenar('avaliadas', 'Avaliadas', $ordem) ?>
            <?= link_ordenar('aprovadas', 'Aprovadas', $ordem) ?>
            <?= link_ordenar('rejeitadas', 'Rejeitadas', $ordem) ?>
            <?= link_ordenar('resolvidas', 'Resolvidas', $ordem) ?>
            <?= link_ordenar('dias', 'Tempo médio até resolver', $ordem) ?>
        </tr></thead>
        <tbody>
        <?php foreach ($linhas as $l): ?>
            <tr class="<?= $l['ativo'] ? '' : 'linha-inativa' ?>">
                <td>
                    <?= e($l['nome_completo']) ?>
                    <?php if (!$l['ativo']): ?><span class="badge badge-inativo ms-1">Inativo</span><?php endif; ?>
                </td>
                <td><span class="badge badge-nivel-<?= e($l['nivel']) ?>"><?= e(rotulo_nivel($l['nivel'])) ?></span></td>
                <td class="col-num"><strong><?= numero($l['avaliadas']) ?></strong></td>
                <td class="col-num"><?= numero($l['aprovadas']) ?></td>
                <td class="col-num"><?= numero($l['rejeitadas']) ?></td>
                <td class="col-num"><?= numero($l['resolvidas']) ?></td>
                <td class="col-num"><?= e(decimal_ou_traco($l['dias_medios'], $l['dias_medios'] === null ? '' : ' dias')) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <p class="texto-apoio">Avaliadas = aprovadas + rejeitadas. Uma denúncia reaberta e resolvida de novo conta uma vez em "Resolvidas".</p>
<?php endif; ?>

<?php require __DIR__ . '/../includes/rodape.php'; ?>
