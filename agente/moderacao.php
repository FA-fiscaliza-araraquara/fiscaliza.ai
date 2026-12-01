<?php
// Fila de moderação (agentes e administradores): abas por status com a
// contagem, filtros, ordenação e paginação. As ações ficam na página da denúncia.
require_once __DIR__ . '/../includes/moderacao.php';
require_once __DIR__ . '/../includes/listagem.php';

exigir_nivel(['agente', 'admin']);
$conn = db_conectar();
$eu = usuario_logado();

$status = in_array(get_texto('status'), STATUS_FILA, true) ? get_texto('status') : 'pendente';
$pendentes = ($status === 'pendente');
$filtros = [
    'busca'        => get_texto('busca'),
    'categoria_id' => (int) get_texto('categoria'),
    'bairro_id'    => (int) get_texto('bairro'),
    // Na aba Pendentes a prioridade ainda não foi definida: o filtro não vale ali.
    'prioridade'   => !$pendentes && in_array(get_texto('prioridade'), PRIORIDADES, true) ? get_texto('prioridade') : null,
];
$filtrando = $filtros['busca'] !== '' || $filtros['categoria_id'] || $filtros['bairro_id'] || $filtros['prioridade'];

// Pendentes: quem esperou mais vem primeiro. Demais abas: urgente primeiro.
$ordem = ordenacao(
    ['titulo' => 'd.titulo', 'categoria' => 'c.nome', 'bairro' => 'b.nome', 'autor' => 'a.nome',
     'enviada' => 'd.criado_em', 'prioridade' => SQL_ORDEM_PRIORIDADE, 'responsavel' => 'g.nome'],
    $pendentes ? 'enviada' : 'prioridade', $_GET['ordem'] ?? null, $_GET['dir'] ?? null, 'asc'
);
$resumo = resumo_fila($conn);
$total = contar_fila($conn, $status, $filtros);
$paginas = paginacao($total, 20, $_GET['pagina'] ?? 1);
$denuncias = listar_fila($conn, $status, $filtros, $ordem, $paginas);

$categorias = opcoes_ativas($conn, 'categorias', $filtros['categoria_id']);
$bairros = opcoes_ativas($conn, 'bairros', $filtros['bairro_id']);

$rotulos_abas = ['pendente' => 'Pendentes', 'aberta' => 'Abertas', 'em_andamento' => 'Em andamento',
    'resolvida' => 'Resolvidas', 'rejeitada' => 'Rejeitadas'];

$titulo_pagina = 'Moderação';
require __DIR__ . '/../includes/cabecalho.php';
?>

<div class="admin-topo">
    <div>
        <h1>Moderação</h1>
        <p class="admin-contagem">
            <?= $resumo['pendente'] === 0 ? 'Nenhuma denúncia aguardando avaliação.'
                : ($resumo['pendente'] === 1 ? '1 denúncia aguardando avaliação.' : $resumo['pendente'] . ' denúncias aguardando avaliação.') ?>
        </p>
    </div>
</div>

<nav aria-label="Status das denúncias">
    <ul class="nav nav-tabs abas-fila">
        <?php foreach (STATUS_FILA as $aba): ?>
            <li class="nav-item">
                <a class="nav-link<?= $aba === $status ? ' active' : '' ?>"<?= $aba === $status ? ' aria-current="page"' : '' ?>
                   href="<?= e(url_com(['status' => $aba, 'pagina' => null, 'ordem' => null, 'dir' => null, 'prioridade' => null])) ?>">
                    <?= e($rotulos_abas[$aba]) ?>
                    <span class="contagem-aba<?= $aba === 'pendente' && $resumo[$aba] > 0 ? ' contagem-alerta' : '' ?>"><?= $resumo[$aba] ?></span>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
</nav>

<form class="filtros-denuncias filtros-fila" method="get" role="search">
    <input type="hidden" name="status" value="<?= e($status) ?>">
    <div>
        <label class="form-label" for="busca">Buscar</label>
        <input class="form-control" type="search" id="busca" name="busca" value="<?= e($filtros['busca']) ?>" placeholder="Título ou descrição">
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
    <?php if (!$pendentes): ?>
        <div>
            <label class="form-label" for="prioridade">Prioridade</label>
            <select class="form-select" id="prioridade" name="prioridade">
                <option value="">Todas</option>
                <?php foreach (PRIORIDADES as $p): ?>
                    <option value="<?= e($p) ?>"<?= $filtros['prioridade'] === $p ? ' selected' : '' ?>><?= e(rotulo_prioridade($p)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    <?php endif; ?>
    <div class="filtros-botoes">
        <button class="btn btn-outline-secondary" type="submit"><i class="bi bi-funnel" aria-hidden="true"></i> Filtrar</button>
        <?php if ($filtrando): ?><a class="btn btn-link" href="/fiscaliza/agente/moderacao.php?status=<?= e($status) ?>">Limpar</a><?php endif; ?>
    </div>
</form>

<?php if (!$denuncias): ?>
    <div class="vazio">
        <?= $pendentes && !$filtrando ? 'Nenhuma denúncia aguardando avaliação.' : 'Nenhuma denúncia com esses filtros.' ?>
    </div>
<?php else: ?>
    <p class="admin-contagem"><?= $total ?> <?= $total === 1 ? 'denúncia' : 'denúncias' ?> nesta aba<?= $filtrando ? ' com esses filtros' : '' ?></p>
    <div class="table-responsive">
    <table class="table align-middle tabela-admin">
        <thead><tr>
            <?= link_ordenar('titulo', 'Título', $ordem) ?>
            <?= link_ordenar('categoria', 'Categoria', $ordem) ?>
            <?= link_ordenar('bairro', 'Bairro', $ordem) ?>
            <?= link_ordenar('autor', 'Enviada por', $ordem) ?>
            <?= link_ordenar('enviada', 'Enviada em', $ordem) ?>
            <?php if (!$pendentes): ?>
                <?= link_ordenar('prioridade', 'Prioridade', $ordem) ?>
                <?= link_ordenar('responsavel', 'Responsável', $ordem) ?>
            <?php endif; ?>
            <th scope="col" class="text-end">Ação</th>
        </tr></thead>
        <tbody>
        <?php foreach ($denuncias as $d): ?>
            <?php $propria = (int) $d['autor_id'] === (int) $eu['id']; ?>
            <tr>
                <td>
                    <a class="link-titulo" href="/fiscaliza/denuncias/ver.php?id=<?= (int) $d['id'] ?>"><?= e($d['titulo']) ?></a>
                    <?php if ((int) $d['total_fotos'] > 0): ?>
                        <span class="texto-apoio ms-1" title="Fotos"><i class="bi bi-camera" aria-hidden="true"></i> <?= (int) $d['total_fotos'] ?></span>
                    <?php endif; ?>
                    <?php if ($propria): ?><div><span class="badge badge-inativo">Sua denúncia</span></div><?php endif; ?>
                </td>
                <td><?= e($d['categoria']) ?></td>
                <td><?= e($d['bairro']) ?></td>
                <td><?= e($d['autor_nome']) ?></td>
                <td><?= e(formatar_data($d['criado_em'])) ?></td>
                <?php if (!$pendentes): ?>
                    <td><span class="selo-prioridade selo-prioridade-<?= e($d['prioridade']) ?>"><?= e(rotulo_prioridade($d['prioridade'])) ?></span></td>
                    <td><?= $d['agente_nome'] !== null ? e($d['agente_nome']) : '<span class="texto-apoio">—</span>' ?></td>
                <?php endif; ?>
                <td class="acoes-linha">
                    <a class="btn btn-sm <?= $pendentes && !$propria ? 'btn-laranja' : 'btn-outline-secondary' ?>"
                       href="/fiscaliza/denuncias/ver.php?id=<?= (int) $d['id'] ?>#moderacao"><?= $pendentes && !$propria ? 'Avaliar' : 'Abrir' ?></a>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?= html_paginacao($paginas) ?>
<?php endif; ?>

<?php require __DIR__ . '/../includes/rodape.php'; ?>
