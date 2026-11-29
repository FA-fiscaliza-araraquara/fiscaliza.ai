<?php
// Administração: lista de usuários com busca, filtro por nível, ordenação e paginação.
require_once __DIR__ . '/../includes/usuarios.php';
require_once __DIR__ . '/../includes/listagem.php';

exigir_nivel(['admin']);
$conn = db_conectar();

$busca = get_texto('busca');
$nivel = nivel_valido(get_texto('nivel')) ? get_texto('nivel') : null;
$ordem = ordenacao(
    ['nome' => 'u.nome', 'email' => 'u.email', 'nivel' => 'u.nivel', 'situacao' => 'u.ativo',
     'cadastro' => 'u.criado_em', 'denuncias' => 'total_denuncias'],
    'nome', $_GET['ordem'] ?? null, $_GET['dir'] ?? null
);
$total = contar_usuarios($conn, $busca, $nivel);
$paginas = paginacao($total, 20, $_GET['pagina'] ?? 1);
$usuarios = listar_usuarios($conn, $busca, $nivel, $ordem, $paginas);
$filtrando = $busca !== '' || $nivel !== null;

$titulo_pagina = 'Usuários';
require __DIR__ . '/../includes/cabecalho.php';
?>

<div class="admin-topo">
    <div>
        <h1>Usuários</h1>
        <p class="admin-contagem"><?= $total ?> <?= $total === 1 ? 'usuário' : 'usuários' ?><?= $filtrando ? ' encontrado(s)' : '' ?></p>
    </div>
    <a class="btn btn-laranja" href="/fiscaliza/admin/usuario_form.php"><i class="bi bi-person-plus" aria-hidden="true"></i> Novo usuário</a>
</div>

<form class="admin-busca admin-busca-larga" method="get" role="search">
    <label class="visually-hidden" for="busca">Buscar usuário</label>
    <input class="form-control" type="search" id="busca" name="busca" value="<?= e($busca) ?>" placeholder="Buscar pelo nome ou e-mail">
    <label class="visually-hidden" for="nivel">Nível</label>
    <select class="form-select filtro-nivel" id="nivel" name="nivel">
        <option value="">Todos os níveis</option>
        <?php foreach (NIVEIS as $valor => $rotulo): ?>
            <option value="<?= e($valor) ?>"<?= $nivel === $valor ? ' selected' : '' ?>><?= e($rotulo) ?></option>
        <?php endforeach; ?>
    </select>
    <button class="btn btn-outline-secondary" type="submit"><i class="bi bi-search" aria-hidden="true"></i> Buscar</button>
    <?php if ($filtrando): ?><a class="btn btn-link" href="/fiscaliza/admin/usuarios.php">Limpar</a><?php endif; ?>
</form>

<?php if (!$usuarios): ?>
    <div class="vazio">Nenhum usuário encontrado com esses filtros.</div>
<?php else: ?>
<div class="table-responsive">
<table class="table align-middle tabela-admin">
    <thead><tr>
        <?= link_ordenar('nome', 'Nome', $ordem) ?>
        <?= link_ordenar('email', 'E-mail', $ordem) ?>
        <?= link_ordenar('nivel', 'Nível', $ordem) ?>
        <?= link_ordenar('situacao', 'Situação', $ordem) ?>
        <?= link_ordenar('cadastro', 'Cadastro', $ordem) ?>
        <?= link_ordenar('denuncias', 'Denúncias', $ordem) ?>
        <th scope="col" class="text-end">Ações</th>
    </tr></thead>
    <tbody>
    <?php foreach ($usuarios as $u): ?>
        <tr class="<?= $u['ativo'] ? '' : 'linha-inativa' ?>">
            <td>
                <strong><?= e($u['nome'] . ' ' . $u['sobrenome']) ?></strong>
                <div class="texto-apoio">CPF <?= e(mascarar_cpf($u['cpf'])) ?></div>
            </td>
            <td><?= e($u['email']) ?></td>
            <td><span class="badge badge-nivel-<?= e($u['nivel']) ?>"><?= e(rotulo_nivel($u['nivel'])) ?></span></td>
            <td><span class="badge <?= $u['ativo'] ? 'badge-ativo' : 'badge-inativo' ?>"><?= $u['ativo'] ? 'Ativo' : 'Inativo' ?></span></td>
            <td><?= e(formatar_data($u['criado_em'])) ?></td>
            <td><?= (int) $u['total_denuncias'] ?></td>
            <td class="acoes-linha">
                <a class="btn btn-sm btn-outline-secondary" href="/fiscaliza/admin/usuario_form.php?id=<?= (int) $u['id'] ?>">Editar</a>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?= html_paginacao($paginas) ?>
<?php endif; ?>

<?php require __DIR__ . '/../includes/rodape.php'; ?>
