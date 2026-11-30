<?php
// "Minhas denúncias": tudo o que o cidadão registrou, inclusive pendentes e rejeitadas.
require_once __DIR__ . '/../includes/denuncias.php';
require_once __DIR__ . '/../includes/listagem.php';

exigir_nivel(['cidadao']);
$conn = db_conectar();
$autor_id = usuario_logado()['id'];

$todos_status = ['pendente', 'rejeitada', 'aberta', 'em_andamento', 'resolvida'];
$status = in_array(get_texto('status'), $todos_status, true) ? get_texto('status') : null;
$ordem = ordenacao(
    ['titulo' => 'd.titulo', 'categoria' => 'c.nome', 'bairro' => 'b.nome', 'status' => 'd.status',
     'enviada' => 'd.criado_em', 'atualizada' => 'ultima_atualizacao'],
    'enviada', $_GET['ordem'] ?? null, $_GET['dir'] ?? null, 'desc'
);
$total = contar_do_autor($conn, $autor_id, $status);
$paginas = paginacao($total, 20, $_GET['pagina'] ?? 1);
$denuncias = listar_do_autor($conn, $autor_id, $status, $ordem, $paginas);
$tem_alguma = $status === null ? $total > 0 : contar_do_autor($conn, $autor_id, null) > 0;

$titulo_pagina = 'Minhas denúncias';
require __DIR__ . '/../includes/cabecalho.php';
?>

<div class="admin-topo">
    <div>
        <h1>Minhas denúncias</h1>
        <p class="admin-contagem"><?= $total ?> <?= $total === 1 ? 'denúncia' : 'denúncias' ?><?= $status ? ' com status ' . e(mb_strtolower(rotulo_status($status))) : '' ?></p>
    </div>
    <a class="btn btn-laranja" href="/fiscaliza/denuncias/nova.php"><i class="bi bi-plus-lg" aria-hidden="true"></i> Nova denúncia</a>
</div>

<?php if (!$tem_alguma): ?>
    <div class="vazio">
        <p>Você ainda não registrou nenhuma denúncia.</p>
        <a class="btn btn-laranja" href="/fiscaliza/denuncias/nova.php">Registrar denúncia</a>
    </div>
<?php else: ?>
    <form class="admin-busca" method="get">
        <label class="visually-hidden" for="status">Status</label>
        <select class="form-select filtro-nivel" id="status" name="status">
            <option value="">Todos os status</option>
            <?php foreach ($todos_status as $s): ?>
                <option value="<?= e($s) ?>"<?= $status === $s ? ' selected' : '' ?>><?= e(rotulo_status($s)) ?></option>
            <?php endforeach; ?>
        </select>
        <button class="btn btn-outline-secondary" type="submit">Filtrar</button>
        <?php if ($status): ?><a class="btn btn-link" href="/fiscaliza/denuncias/minhas.php">Limpar</a><?php endif; ?>
    </form>

    <?php if (!$denuncias): ?>
        <div class="vazio">Nenhuma denúncia com esse status.</div>
    <?php else: ?>
    <div class="table-responsive">
    <table class="table align-middle tabela-admin">
        <thead><tr>
            <?= link_ordenar('titulo', 'Título', $ordem) ?>
            <?= link_ordenar('categoria', 'Categoria', $ordem) ?>
            <?= link_ordenar('bairro', 'Bairro', $ordem) ?>
            <?= link_ordenar('status', 'Status', $ordem) ?>
            <?= link_ordenar('enviada', 'Enviada em', $ordem) ?>
            <?= link_ordenar('atualizada', 'Atualizada em', $ordem) ?>
            <th scope="col" class="text-end">Ações</th>
        </tr></thead>
        <tbody>
        <?php foreach ($denuncias as $d): ?>
            <tr>
                <td>
                    <a class="link-titulo" href="/fiscaliza/denuncias/ver.php?id=<?= (int) $d['id'] ?>"><?= e($d['titulo']) ?></a>
                    <?php if ($d['status'] === 'rejeitada' && $d['motivo_rejeicao']): ?>
                        <div class="texto-apoio">Motivo: <?= e($d['motivo_rejeicao']) ?></div>
                    <?php endif; ?>
                </td>
                <td><?= e($d['categoria']) ?></td>
                <td><?= e($d['bairro']) ?></td>
                <td><span class="badge-status badge-status-<?= e($d['status']) ?>"><?= e(rotulo_status($d['status'])) ?></span></td>
                <td><?= e(formatar_data($d['criado_em'])) ?></td>
                <td><?= e(formatar_data($d['ultima_atualizacao'])) ?></td>
                <td class="acoes-linha">
                    <a class="btn btn-sm btn-outline-secondary" href="/fiscaliza/denuncias/ver.php?id=<?= (int) $d['id'] ?>">Ver</a>
                    <?php if ($d['status'] === 'pendente'): ?>
                        <a class="btn btn-sm btn-outline-secondary" href="/fiscaliza/denuncias/editar.php?id=<?= (int) $d['id'] ?>">Editar</a>
                        <form method="post" action="/fiscaliza/denuncias/excluir.php"
                              data-confirmar="Excluir a denúncia &quot;<?= e($d['titulo']) ?>&quot;? As fotos também serão apagadas.">
                            <?= csrf_campo() ?>
                            <input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
                            <button class="btn btn-sm btn-outline-danger">Excluir</button>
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
<?php endif; ?>

<?php require __DIR__ . '/../includes/rodape.php'; ?>
