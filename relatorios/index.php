<?php
// Página inicial dos relatórios: mostra os relatórios que o nível de quem está
// logado pode abrir (Tabela 6 do relatório do projeto).
require_once __DIR__ . '/../includes/relatorio_ui.php';

exigir_nivel(['agente', 'admin']);
$admin = usuario_logado()['nivel'] === 'admin';

$relatorios = [
    ['denuncias.php', 'list-ul', 'Denúncias',
     'Código, título, categoria, bairro, status, prioridade e datas de envio e publicação. Filtros por período, status, categoria e bairro.', false],
    ['bairros.php', 'geo-alt', 'Denúncias por bairro',
     'Quantas denúncias abertas, em andamento e resolvidas há em cada bairro.', false],
    ['categorias.php', 'tags', 'Denúncias por categoria',
     'Total de denúncias de cada categoria e o percentual já resolvido.', false],
    ['agentes.php', 'person-badge', 'Desempenho dos agentes',
     'Denúncias avaliadas, aprovadas, rejeitadas e resolvidas por agente, e o tempo médio até a resolução.', true],
    ['usuarios.php', 'people', 'Usuários',
     'Nome, e-mail, nível, situação, data de cadastro e quantidade de denúncias de cada usuário.', true],
];

$titulo_pagina = 'Relatórios';
require __DIR__ . '/../includes/cabecalho.php';
?>

<div class="admin-topo">
    <div>
        <h1>Relatórios</h1>
        <p class="admin-contagem">Todos os relatórios têm filtros, podem ser ordenados clicando no título das colunas e podem ser impressos.</p>
    </div>
</div>

<div class="row g-3">
    <?php foreach ($relatorios as [$arquivo, $icone, $nome, $descricao, $so_admin]): ?>
        <?php if ($so_admin && !$admin) { continue; } ?>
        <div class="col-md-6 col-lg-4">
            <a class="card h-100 cartao-relatorio" href="/fiscaliza/relatorios/<?= e($arquivo) ?>">
                <div class="card-body">
                    <i class="bi bi-<?= e($icone) ?> cartao-relatorio-icone" aria-hidden="true"></i>
                    <h2 class="h5"><?= e($nome) ?></h2>
                    <p class="mb-0"><?= e($descricao) ?></p>
                </div>
                <?php if ($so_admin): ?><div class="card-footer"><small>Só administradores</small></div><?php endif; ?>
            </a>
        </div>
    <?php endforeach; ?>
</div>

<p class="texto-apoio mt-4">O cidadão acompanha as próprias denúncias, com o status atual e a data da última atualização, em "Minhas denúncias".</p>

<?php require __DIR__ . '/../includes/rodape.php'; ?>
