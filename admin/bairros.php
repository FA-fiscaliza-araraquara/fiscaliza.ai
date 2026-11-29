<?php
// Administração: lista de bairros com busca, ordenação, paginação,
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
    } elseif (buscar_bairro($conn, $id) === null) {
        flash_definir('danger', 'Registro não encontrado.');
    } elseif (post_texto('acao') === 'alternar') {
        alternar_ativo($conn, 'bairros', $id);
        flash_definir('success', 'Situação alterada.');
    } elseif (post_texto('acao') === 'excluir') {
        if (excluir_registro($conn, 'bairros', $id)) {
            flash_definir('success', 'Bairro excluído.');
        } else {
            flash_definir('danger', 'Este bairro tem denúncias e não pode ser excluído. Desative-o.');
        }
    }
    redirecionar($_SERVER['REQUEST_URI']); // volta para a mesma busca e página
}

$busca = get_texto('busca');
$ordem = ordenacao(
    ['nome' => 'b.nome', 'regiao' => 'b.regiao', 'situacao' => 'b.ativo', 'denuncias' => 'total_denuncias'],
    'nome', $_GET['ordem'] ?? null, $_GET['dir'] ?? null
);
$total = contar_bairros($conn, $busca);
$paginas = paginacao($total, 20, $_GET['pagina'] ?? 1);
$bairros = listar_bairros($conn, $busca, $ordem, $paginas);

$titulo_pagina = 'Bairros';
require __DIR__ . '/../includes/cabecalho.php';
?>

<div class="admin-topo">
    <div>
        <h1>Bairros</h1>
        <p class="admin-contagem"><?= $total ?> <?= $total === 1 ? 'bairro' : 'bairros' ?><?= $busca !== '' ? ' encontrado(s)' : '' ?></p>
    </div>
    <a class="btn btn-laranja" href="/fiscaliza/admin/bairro_form.php"><i class="bi bi-plus-lg" aria-hidden="true"></i> Novo bairro</a>
</div>

<form class="admin-busca" method="get" role="search">
    <label class="visually-hidden" for="busca">Buscar bairro</label>
    <input class="form-control" type="search" id="busca" name="busca" value="<?= e($busca) ?>" placeholder="Buscar pelo nome ou pela região">
    <button class="btn btn-outline-secondary" type="submit"><i class="bi bi-search" aria-hidden="true"></i> Buscar</button>
    <?php if ($busca !== ''): ?><a class="btn btn-link" href="/fiscaliza/admin/bairros.php">Limpar</a><?php endif; ?>
</form>

<?php if (!$bairros): ?>
    <div class="vazio">Nenhum bairro encontrado<?= $busca !== '' ? ' para "' . e($busca) . '"' : '' ?>.</div>
<?php else: ?>
<div class="table-responsive">
<table class="table align-middle tabela-admin">
    <thead><tr>
        <?= link_ordenar('nome', 'Nome', $ordem) ?>
        <?= link_ordenar('regiao', 'Região', $ordem) ?>
        <?= link_ordenar('situacao', 'Situação', $ordem) ?>
        <?= link_ordenar('denuncias', 'Denúncias', $ordem) ?>
        <th scope="col" class="text-end">Ações</th>
    </tr></thead>
    <tbody>
    <?php foreach ($bairros as $b): ?>
        <tr class="<?= $b['ativo'] ? '' : 'linha-inativa' ?>">
            <td><strong><?= e($b['nome']) ?></strong></td>
            <td><?= $b['regiao'] !== null ? e($b['regiao']) : '<span class="texto-apoio">—</span>' ?></td>
            <td><span class="badge <?= $b['ativo'] ? 'badge-ativo' : 'badge-inativo' ?>"><?= $b['ativo'] ? 'Ativo' : 'Inativo' ?></span></td>
            <td><?= (int) $b['total_denuncias'] ?></td>
            <td class="acoes-linha">
                <a class="btn btn-sm btn-outline-secondary" href="/fiscaliza/admin/bairro_form.php?id=<?= (int) $b['id'] ?>">Editar</a>
                <form method="post">
                    <?= csrf_campo() ?>
                    <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                    <button class="btn btn-sm btn-outline-secondary" name="acao" value="alternar"><?= $b['ativo'] ? 'Desativar' : 'Ativar' ?></button>
                </form>
                <?php if ((int) $b['total_denuncias'] === 0): ?>
                <form method="post" data-confirmar="Excluir o bairro &quot;<?= e($b['nome']) ?>&quot;? Esta ação não pode ser desfeita.">
                    <?= csrf_campo() ?>
                    <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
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
