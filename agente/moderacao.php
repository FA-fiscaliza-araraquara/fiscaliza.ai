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

// "Ordenar por": cada opção é "coluna-sentido". Pendentes: quem esperou mais vem
// primeiro. Demais abas: urgente primeiro.
$opcoes_ordem = $pendentes
    ? ['enviada-asc' => 'Mais antigas primeiro', 'enviada-desc' => 'Mais novas primeiro']
    : ['prioridade-asc' => 'Mais urgentes primeiro', 'prioridade-desc' => 'Menos urgentes primeiro',
       'enviada-asc' => 'Mais antigas primeiro', 'enviada-desc' => 'Mais novas primeiro',
       'responsavel-asc' => 'Responsável (A–Z)'];
$opcoes_ordem += ['bairro-asc' => 'Bairro (A–Z)', 'categoria-asc' => 'Tipo de problema (A–Z)',
    'titulo-asc' => 'Título (A–Z)', 'autor-asc' => 'Quem enviou (A–Z)'];
$pedida = isset($opcoes_ordem[get_texto('ordenar')]) ? explode('-', get_texto('ordenar')) : [null, null];
$ordem = ordenacao(
    ['titulo' => 'd.titulo', 'categoria' => 'c.nome', 'bairro' => 'b.nome', 'autor' => 'a.nome',
     'enviada' => 'd.criado_em', 'prioridade' => SQL_ORDEM_PRIORIDADE, 'responsavel' => 'g.nome'],
    $pendentes ? 'enviada' : 'prioridade', $pedida[0], $pedida[1], 'asc'
);
$ordem_atual = $ordem['chave'] . '-' . $ordem['dir'];
$resumo = resumo_fila($conn);
$total = contar_fila($conn, $status, $filtros);
$paginas = paginacao($total, 20, $_GET['pagina'] ?? 1);
$denuncias = listar_fila($conn, $status, $filtros, $ordem, $paginas);

$categorias = opcoes_ativas($conn, 'categorias', $filtros['categoria_id']);
$bairros = opcoes_ativas($conn, 'bairros', $filtros['bairro_id']);

$rotulos_abas = ['pendente' => 'Esperando avaliação', 'aberta' => 'Publicadas', 'em_andamento' => 'Sendo resolvidas',
    'resolvida' => 'Resolvidas', 'rejeitada' => 'Recusadas'];

$titulo_pagina = 'Avaliar denúncias';
require __DIR__ . '/../includes/cabecalho.php';
?>

<div class="admin-topo">
    <div>
        <h1>Avaliar denúncias</h1>
        <p class="admin-contagem">Confira se cada denúncia é verdadeira antes de publicar.
            Ordem agora: <?= e(mb_strtolower($opcoes_ordem[$ordem_atual] ?? '')) ?>.</p>
    </div>
</div>

<div class="resumo-fila">
    <div><strong><?= $resumo['pendente'] ?></strong> esperando avaliação</div>
    <div><strong><?= $resumo['aberta'] ?></strong> publicadas, ainda sem início</div>
    <div><strong><?= $resumo['em_andamento'] ?></strong> sendo resolvidas</div>
    <div><strong><?= $resumo['resolvida'] ?></strong> resolvidas</div>
</div>

<nav aria-label="Situação das denúncias">
    <ul class="abas-fila">
        <?php foreach (STATUS_FILA as $aba): ?>
            <li>
                <a class="aba-fila<?= $aba === $status ? ' ativa' : '' ?>"<?= $aba === $status ? ' aria-current="page"' : '' ?>
                   href="<?= e(url_com(['status' => $aba, 'pagina' => null, 'ordem' => null, 'dir' => null, 'ordenar' => null, 'prioridade' => null])) ?>">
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
        <label class="form-label" for="busca">Procurar</label>
        <input class="form-control" type="search" id="busca" name="busca" value="<?= e($filtros['busca']) ?>" placeholder="Palavra no título ou na descrição">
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
    <?php if (!$pendentes): ?>
        <div>
            <label class="form-label" for="prioridade">Urgência</label>
            <select class="form-select" id="prioridade" name="prioridade">
                <option value="">Todas</option>
                <?php foreach (PRIORIDADES as $p): ?>
                    <option value="<?= e($p) ?>"<?= $filtros['prioridade'] === $p ? ' selected' : '' ?>><?= e(rotulo_prioridade($p)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    <?php endif; ?>
    <div>
        <label class="form-label" for="ordenar">Ordenar por</label>
        <select class="form-select" id="ordenar" name="ordenar">
            <?php foreach ($opcoes_ordem as $valor => $rotulo): ?>
                <option value="<?= e($valor) ?>"<?= $valor === $ordem_atual ? ' selected' : '' ?>><?= e($rotulo) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="filtros-botoes">
        <button class="btn btn-outline-secondary" type="submit"><i class="bi bi-funnel" aria-hidden="true"></i> Filtrar</button>
        <?php if ($filtrando): ?><a class="btn btn-link" href="/fiscaliza/agente/moderacao.php?status=<?= e($status) ?>">Limpar</a><?php endif; ?>
    </div>
</form>

<?php if (!$denuncias): ?>
    <div class="vazio">
        <?= $pendentes && !$filtrando ? 'Nenhuma denúncia esperando avaliação. Tudo em dia!' : 'Nenhuma denúncia com esses filtros.' ?>
    </div>
<?php else: ?>
    <p class="admin-contagem"><?= $total ?> <?= $total === 1 ? 'denúncia' : 'denúncias' ?> nesta aba<?= $filtrando ? ' com esses filtros' : '' ?></p>
    <ul class="lista-casos">
        <?php foreach ($denuncias as $d): ?>
            <?php $propria = (int) $d['autor_id'] === (int) $eu['id']; ?>
            <li class="caso">
                <?php if ($d['capa']): ?>
                    <img class="caso-foto" src="<?= e(url_foto($d['capa'])) ?>" alt="" loading="lazy">
                <?php else: ?>
                    <div class="caso-foto caso-foto-vazia" aria-hidden="true"><i class="bi bi-<?= e($d['icone'] ?? 'tag') ?>"></i></div>
                <?php endif; ?>
                <div class="caso-texto">
                    <p class="caso-meta">
                        <span><i class="bi bi-<?= e($d['icone'] ?? 'tag') ?>" aria-hidden="true"></i> <?= e($d['categoria']) ?></span>
                        <span><i class="bi bi-geo-alt" aria-hidden="true"></i> <?= e($d['bairro']) ?></span>
                        <?php if ($pendentes): ?>
                            <span class="caso-espera"><i class="bi bi-clock-history" aria-hidden="true"></i> <?= e(dias_esperando($d['criado_em'])) ?></span>
                        <?php else: ?>
                            <span class="selo-prioridade selo-prioridade-<?= e($d['prioridade']) ?>">Urgência <?= e(mb_strtolower(rotulo_prioridade($d['prioridade']))) ?></span>
                        <?php endif; ?>
                    </p>
                    <h2 class="caso-titulo" id="caso-<?= (int) $d['id'] ?>"><a href="/fiscaliza/denuncias/ver.php?id=<?= (int) $d['id'] ?>"><?= e($d['titulo']) ?></a></h2>
                    <p class="caso-meta">
                        <span>Enviada por <?= e($d['autor_nome']) ?> em <?= e(formatar_data($d['criado_em'])) ?></span>
                        <span><i class="bi bi-images" aria-hidden="true"></i> <?= (int) $d['total_fotos'] === 0 ? 'Sem fotos' : ((int) $d['total_fotos'] === 1 ? '1 foto' : (int) $d['total_fotos'] . ' fotos') ?></span>
                        <?php if (!$pendentes): ?>
                            <span>Responsável: <?= $d['agente_nome'] !== null ? e($d['agente_nome']) : 'ninguém ainda' ?></span>
                        <?php endif; ?>
                        <?php if ($propria): ?><span class="badge badge-inativo">Sua denúncia</span><?php endif; ?>
                    </p>
                </div>
                <a class="btn <?= $pendentes && !$propria ? 'btn-laranja' : 'btn-outline-secondary' ?>"
                   aria-describedby="caso-<?= (int) $d['id'] ?>" href="/fiscaliza/denuncias/ver.php?id=<?= (int) $d['id'] ?>#moderacao">
                    <i class="bi bi-<?= $pendentes && !$propria ? 'search' : 'box-arrow-up-right' ?>" aria-hidden="true"></i>
                    <?= $pendentes && !$propria ? 'Avaliar' : 'Abrir' ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
    <?= html_paginacao($paginas) ?>
<?php endif; ?>

<?php require __DIR__ . '/../includes/rodape.php'; ?>
