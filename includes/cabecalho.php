<?php
// Cabeçalho padrão de todas as páginas.
// Antes de incluir, defina: $titulo_pagina = 'Nome da página';
// Opcional: $pagina_cheia = true  → o <main> não é um .container (a página
// monta as próprias faixas de largura total, como a página inicial).

require_once __DIR__ . '/seguranca.php';
iniciar_sessao();
if (usuario_logado() !== null) {
    sincronizar_sessao(db_conectar()); // conta desativada some do menu também nas páginas públicas
}

$usuario_menu = usuario_logado();
$nivel_menu = $usuario_menu['nivel'] ?? null;
$equipe_menu = in_array($nivel_menu, ['agente', 'admin'], true);
$pagina_atual = $_SERVER['SCRIPT_NAME'] ?? '';
$pagina_cheia = $pagina_cheia ?? false;
?>
<!doctype html>
<html lang="pt-br">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($titulo_pagina ?? 'Início') ?> | Fiscaliza Araraquara</title>
    <script>
    // Aplica antes de desenhar a página a letra e o contraste escolhidos (sem "piscar").
    (function () {
        try {
            var raiz = document.documentElement;
            var nivel = parseInt(localStorage.getItem('fz-letra') || '0', 10);
            if (nivel) { raiz.style.fontSize = (112.5 + 12.5 * nivel) + '%'; }
            if (localStorage.getItem('fz-contraste') === '1') { raiz.classList.add('alto-contraste'); }
        } catch (erro) { /* navegador sem localStorage: segue o padrão */ }
    })();
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Atkinson+Hyperlegible:ital,wght@0,400;0,700;1,400&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="/fiscaliza/assets/css/estilo.css" rel="stylesheet">
</head>
<body>
<a class="visually-hidden-focusable pular-conteudo" href="#conteudo">Pular para o conteúdo</a>

<div class="faixa-acessibilidade">
    <div class="container">
        <p class="faixa-aviso">
            <?php if ($equipe_menu): ?>
                <i class="bi bi-shield-check" aria-hidden="true"></i> Você está na área da equipe da prefeitura.
            <?php else: ?>
                <i class="bi bi-exclamation-circle" aria-hidden="true"></i>
                Este canal não atende emergências. Em caso de risco, ligue <strong>199</strong> (Defesa Civil) ou <strong>193</strong> (Bombeiros).
            <?php endif; ?>
        </p>
        <div class="faixa-botoes" role="group" aria-label="Acessibilidade">
            <button type="button" data-acessibilidade="aumentar" aria-label="Aumentar letra"><span aria-hidden="true">A+</span><span class="rotulo-longo" aria-hidden="true"> Aumentar letra</span></button>
            <button type="button" data-acessibilidade="diminuir" aria-label="Diminuir letra"><span aria-hidden="true">A−</span><span class="rotulo-longo" aria-hidden="true"> Diminuir letra</span></button>
            <button type="button" data-acessibilidade="contraste" aria-pressed="false"><i class="bi bi-circle-half" aria-hidden="true"></i> <span class="rotulo-longo">Alto </span>contraste</button>
        </div>
    </div>
</div>

<?php
// Nome do usuário e botão Sair (ou Entrar / Criar conta): aparece na primeira
// linha no computador e dentro do menu no celular.
ob_start();
?>
                <div class="area-usuario">
                    <?php if ($usuario_menu): ?>
                        <span class="usuario-nome">
                            <i class="bi bi-<?= $equipe_menu ? 'person-badge' : 'person-circle' ?>" aria-hidden="true"></i>
                            <?= e($usuario_menu['nome']) ?>
                        </span>
                        <form method="post" action="/fiscaliza/auth/logout.php" class="m-0">
                            <?= csrf_campo() ?>
                            <button type="submit" class="botao-sair"><i class="bi bi-box-arrow-right" aria-hidden="true"></i> Sair</button>
                        </form>
                    <?php else: ?>
                        <a class="botao-entrar" href="/fiscaliza/auth/login.php"><i class="bi bi-person" aria-hidden="true"></i> Entrar</a>
                        <a class="botao-criar-conta" href="/fiscaliza/auth/cadastro.php">Criar conta</a>
                    <?php endif; ?>
                </div>
<?php $area_usuario = ob_get_clean(); ?>
<header class="cabecalho">
    <nav class="navbar navbar-expand-lg" aria-label="Menu principal">
        <div class="container cabecalho-linha">
            <a class="marca" href="/fiscaliza/index.php">
                <i class="bi bi-sun-fill" aria-hidden="true"></i>
                <span>Fiscaliza Araraquara<small>Canal de problemas urbanos</small></span>
            </a>
            <div class="d-none d-lg-block"><?= $area_usuario ?></div>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#menu"
                    aria-controls="menu" aria-expanded="false">
                <i class="bi bi-list" aria-hidden="true"></i> Menu
            </button>
        </div>
        <div class="container">
            <div class="collapse navbar-collapse" id="menu">
                <ul class="navbar-nav menu-principal">
                    <?= link_menu('/fiscaliza/index.php', 'house', 'Início', $pagina_atual) ?>
                    <?= link_menu('/fiscaliza/denuncias/index.php', 'map', 'Problemas da cidade', $pagina_atual) ?>
                    <?php if ($nivel_menu === 'cidadao'): ?>
                        <?= link_menu('/fiscaliza/denuncias/nova.php', 'camera', 'Denunciar um problema', $pagina_atual) ?>
                        <?= link_menu('/fiscaliza/denuncias/minhas.php', 'clipboard-check', 'Minhas denúncias', $pagina_atual) ?>
                    <?php endif; ?>
                    <?php if ($equipe_menu): ?>
                        <?= link_menu('/fiscaliza/agente/moderacao.php', 'inboxes', 'Avaliar denúncias', $pagina_atual) ?>
                        <?= link_menu('/fiscaliza/relatorios/index.php', 'bar-chart', 'Relatórios', $pagina_atual) ?>
                    <?php endif; ?>
                    <?php if ($nivel_menu === 'admin'): ?>
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="bi bi-gear" aria-hidden="true"></i> Administração
                            </a>
                            <ul class="dropdown-menu">
                                <li><a class="dropdown-item" href="/fiscaliza/admin/usuarios.php"><i class="bi bi-people" aria-hidden="true"></i> Usuários</a></li>
                                <li><a class="dropdown-item" href="/fiscaliza/admin/categorias.php"><i class="bi bi-tags" aria-hidden="true"></i> Tipos de problema</a></li>
                                <li><a class="dropdown-item" href="/fiscaliza/admin/bairros.php"><i class="bi bi-geo-alt" aria-hidden="true"></i> Bairros</a></li>
                            </ul>
                        </li>
                    <?php endif; ?>
                </ul>
                <div class="d-lg-none menu-usuario-celular"><?= $area_usuario ?></div>
            </div>
        </div>
    </nav>
</header>
<?php if (!$pagina_cheia): ?>
<div class="horizonte-fino" aria-hidden="true">
    <svg viewBox="0 0 1280 46" preserveAspectRatio="xMidYMax slice" focusable="false">
        <circle cx="1040" cy="42" r="24" fill="#ffb347"/>
        <g fill="#065a91">
            <rect x="0" y="34" width="1280" height="12"/>
            <rect x="756" y="8" width="11" height="30"/><polygon points="756,8 761.5,0 767,8"/>
            <rect x="800" y="8" width="11" height="30"/><polygon points="800,8 805.5,0 811,8"/>
            <rect x="767" y="18" width="33" height="20"/>
            <rect x="598" y="10" width="3" height="28"/><rect x="590" y="7" width="19" height="5"/>
            <rect x="650" y="14" width="3" height="24"/><rect x="642" y="11" width="19" height="5"/>
            <rect x="890" y="22" width="64" height="14" rx="2"/><rect x="898" y="14" width="18" height="10"/>
            <rect x="1140" y="26" width="3" height="10"/><rect x="200" y="20" width="70" height="16"/><rect x="290" y="26" width="50" height="10"/>
        </g>
        <g fill="#1f8a4c"><circle cx="1141" cy="24" r="9"/><circle cx="470" cy="28" r="8"/></g>
    </svg>
</div>
<?php endif; ?>

<main id="conteudo" class="<?= $pagina_cheia ? 'pagina-cheia' : 'container py-4' ?>">
<?php if ($pagina_cheia): ?><div class="container"><?php endif; ?>
<?php foreach (flash_obter() as $aviso): ?>
    <div class="alert alert-<?= e($aviso['tipo']) ?> alert-dismissible fade show<?= $pagina_cheia ? ' mt-3' : '' ?>" role="alert">
        <?= e($aviso['mensagem']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
    </div>
<?php endforeach; ?>
<?php if ($pagina_cheia): ?></div><?php endif; ?>
