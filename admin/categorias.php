<?php
// Administração: lista de categorias com busca, ordenação, paginação,
// ativar/desativar e excluir.
require_once __DIR__ . '/../includes/cadastros.php';
require_once __DIR__ . '/../includes/listagem.php';
require_once __DIR__ . '/../includes/seguranca.php';

exigir_nivel(['admin']);
$conn = db_conectar();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int) post_texto('id');
    if (!csrf_validar($_POST['csrf'] ?? null)) {
        flash_definir('danger', 'Sua sessão expirou. Tente novamente.');
    } elseif (buscar_categoria($conn, $id) === null) {
        flash_definir('danger', 'Registro não encontrado.');
    } elseif (post_texto('acao') === 'alternar') {
        alternar_ativo($conn, 'categorias', $id);
        flash_definir('success', 'Situação alterada.');
    } elseif (post_texto('acao') === 'excluir') {
        if (excluir_registro($conn, 'categorias', $id)) {
            flash_definir('success', 'Categoria excluída.');
        } else {
            flash_definir('danger', 'Esta categoria tem denúncias e não pode ser excluída. Desative-a.');
        }
    }
    redirecionar($_SERVER['REQUEST_URI']); // volta para a mesma busca e página
}

$busca = get_texto('busca');
$ordem = ordenacao(
    ['nome' => 'c.nome', 'situacao' => 'c.ativo', 'denuncias' => 'total_denuncias'],
    'nome', $_GET['ordem'] ?? null, $_GET['dir'] ?? null
);
$total = contar_categorias($conn, $busca);
$paginas = paginacao($total, 20, $_GET['pagina'] ?? 1);
$categorias = listar_categorias($conn, $busca, $ordem, $paginas);

$titulo_pagina = 'Categorias';
require __DIR__ . '/../includes/cabecalho.php';
?>

<div class="admin-topo">
    <div>
        <h1>Categorias</h1>
        <p class="admin-contagem"><?= $total ?> <?= $total === 1 ? 'categoria' : 'categorias' ?><?= $busca !== '' ? ' encontrada(s)' : '' ?></p>
    </div>
    <a class="btn btn-laranja" href="/fiscaliza/admin/categoria_form.php"><i class="bi bi-plus-lg" aria-hidden="true"></i> Nova categoria</a>
</div>

<form class="admin-busca" method="get" role="search">
    <label class="visually-hidden" for="busca">Buscar categoria</label>
    <input class="form-control" type="search" id="busca" name="busca" value="<?= e($busca) ?>" placeholder="Buscar pelo nome">
    <button class="btn btn-outline-secondary" type="submit"><i class="bi bi-search" aria-hidden="true"></i> Buscar</button>
    <?php if ($busca !== ''): ?><a class="btn btn-link" href="/fiscaliza/admin/categorias.php">Limpar</a><?php endif; ?>
</form>

<?php if (!$categorias): ?>
    <div class="vazio">Nenhuma categoria encontrada<?= $busca !== '' ? ' para "' . e($busca) . '"' : '' ?>.</div>
<?php else: ?>
<div class="table-responsive">
<table class="table align-middle tabela-admin">
    <thead><tr>
        <th scope="col" class="coluna-icone"><span class="visually-hidden">Ícone</span></th>
        <?= link_ordenar('nome', 'Nome', $ordem) ?>
        <?= link_ordenar('situacao', 'Situação', $ordem) ?>
        <?= link_ordenar('denuncias', 'Denúncias', $ordem) ?>
        <th scope="col" class="text-end">Ações</th>
    </tr></thead>
    <tbody>
    <?php foreach ($categorias as $c): ?>
        <tr class="<?= $c['ativo'] ? '' : 'linha-inativa' ?>">
            <td class="coluna-icone"><i class="bi bi-<?= e($c['icone'] ?? 'tag') ?>" aria-hidden="true"></i></td>
            <td>
                <strong><?= e($c['nome']) ?></strong>
                <?php if ($c['descricao']): ?><div class="texto-apoio"><?= e($c['descricao']) ?></div><?php endif; ?>
            </td>
            <td><span class="badge <?= $c['ativo'] ? 'badge-ativo' : 'badge-inativo' ?>"><?= $c['ativo'] ? 'Ativa' : 'Inativa' ?></span></td>
            <td><?= (int) $c['total_denuncias'] ?></td>
            <td class="acoes-linha">
                <a class="btn btn-sm btn-outline-secondary" href="/fiscaliza/admin/categoria_form.php?id=<?= (int) $c['id'] ?>">Editar</a>
                <form method="post">
                    <?= csrf_campo() ?>
                    <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                    <button class="btn btn-sm btn-outline-secondary" name="acao" value="alternar"><?= $c['ativo'] ? 'Desativar' : 'Ativar' ?></button>
                </form>
                <?php if ((int) $c['total_denuncias'] === 0): ?>
                <form method="post" data-confirmar="Excluir a categoria &quot;<?= e($c['nome']) ?>&quot;? Esta ação não pode ser desfeita.">
                    <?= csrf_campo() ?>
                    <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                    <button class="btn btn-sm btn-outline-danger" name="acao" value="excluir">Excluir</button>
                </form>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?= html_paginacao($paginas) ?>
<?php endif; ?>

<?php require __DIR__ . '/../includes/rodape.php'; ?>
