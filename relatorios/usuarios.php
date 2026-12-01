<?php
// Relatório de usuários (só admin).
require_once __DIR__ . '/../includes/relatorio_ui.php';

exigir_nivel(['admin']);
$conn = db_conectar();

$periodo = periodo_da_url();
$filtros = [
    'de'    => $periodo['de'],
    'ate'   => $periodo['ate'],
    'busca' => get_texto('busca'),
    'nivel' => nivel_valido(get_texto('nivel')) ? get_texto('nivel') : null,
    'ativo' => in_array(get_texto('ativo'), ['0', '1'], true) ? get_texto('ativo') : null,
];
$ordem = ordenacao(
    ['nome' => 'nome_completo', 'email' => 'u.email', 'nivel' => 'u.nivel', 'situacao' => 'u.ativo',
     'cadastro' => 'u.criado_em', 'denuncias' => 'total_denuncias'],
    'nome', $_GET['ordem'] ?? null, $_GET['dir'] ?? null
);
$total = contar_relatorio_usuarios($conn, $filtros);
$paginas = paginacao($total, 25, $_GET['pagina'] ?? 1);
$linhas = relatorio_usuarios($conn, $filtros, $ordem, $paginas);

$titulo_pagina = 'Relatório de usuários';
require __DIR__ . '/../includes/cabecalho.php';
?>

<?= topo_relatorio('Usuários', 'Pessoas cadastradas, com nível, situação, data de cadastro e quantas denúncias enviaram.') ?>

<form class="filtros-denuncias filtros-relatorio" method="get">
    <div>
        <label class="form-label" for="busca">Nome ou e-mail</label>
        <input class="form-control" type="search" id="busca" name="busca" value="<?= e($filtros['busca']) ?>">
    </div>
    <div>
        <label class="form-label" for="nivel">Nível</label>
        <select class="form-select" id="nivel" name="nivel">
            <option value="">Todos</option>
            <?php foreach (NIVEIS as $valor => $rotulo): ?>
                <option value="<?= e($valor) ?>"<?= $filtros['nivel'] === $valor ? ' selected' : '' ?>><?= e($rotulo) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label class="form-label" for="ativo">Situação</label>
        <select class="form-select" id="ativo" name="ativo">
            <option value="">Todas</option>
            <option value="1"<?= $filtros['ativo'] === '1' ? ' selected' : '' ?>>Ativos</option>
            <option value="0"<?= $filtros['ativo'] === '0' ? ' selected' : '' ?>>Inativos</option>
        </select>
    </div>
    <?= campos_periodo('Cadastrados entre') ?>
    <?= botoes_filtro('/fiscaliza/relatorios/usuarios.php') ?>
</form>

<?= aviso_periodo($periodo) ?>
<?= resumo_filtros([
    $filtros['busca'] !== '' ? 'Busca: ' . $filtros['busca'] : '',
    $filtros['nivel'] ? 'Nível: ' . rotulo_nivel($filtros['nivel']) : '',
    $filtros['ativo'] === '1' ? 'Só ativos' : ($filtros['ativo'] === '0' ? 'Só inativos' : ''),
    texto_periodo($periodo) !== '' ? 'Cadastro: ' . mb_strtolower(texto_periodo($periodo)) : '',
]) ?>

<?php if (!$linhas): ?>
    <?= vazio_relatorio() ?>
<?php else: ?>
    <p class="admin-contagem"><?= numero($total) ?> <?= $total === 1 ? 'usuário' : 'usuários' ?></p>
    <div class="table-responsive">
    <table class="table align-middle tabela-admin tabela-relatorio">
        <thead><tr>
            <?= link_ordenar('nome', 'Nome', $ordem) ?>
            <?= link_ordenar('email', 'E-mail', $ordem) ?>
            <?= link_ordenar('nivel', 'Nível', $ordem) ?>
            <?= link_ordenar('situacao', 'Situação', $ordem) ?>
            <?= link_ordenar('cadastro', 'Cadastro', $ordem) ?>
            <?= link_ordenar('denuncias', 'Denúncias', $ordem) ?>
        </tr></thead>
        <tbody>
        <?php foreach ($linhas as $l): ?>
            <tr class="<?= $l['ativo'] ? '' : 'linha-inativa' ?>">
                <td><?= e($l['nome_completo']) ?></td>
                <td><?= e($l['email']) ?></td>
                <td><span class="badge badge-nivel-<?= e($l['nivel']) ?>"><?= e(rotulo_nivel($l['nivel'])) ?></span></td>
                <td><span class="badge <?= $l['ativo'] ? 'badge-ativo' : 'badge-inativo' ?>"><?= $l['ativo'] ? 'Ativo' : 'Inativo' ?></span></td>
                <td class="text-nowrap"><?= e(formatar_data($l['criado_em'])) ?></td>
                <td class="col-num"><?= numero($l['total_denuncias']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <div class="nao-imprimir"><?= html_paginacao($paginas) ?></div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/rodape.php'; ?>
