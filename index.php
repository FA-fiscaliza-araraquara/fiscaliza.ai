<?php
// Página inicial: a cidade com o carrinho, a busca por bairro, as tarefas
// principais em cartões grandes, como funciona e o que está acontecendo.
require_once __DIR__ . '/includes/denuncias.php';

$conn = db_conectar();
$numeros = estatisticas_publicas($conn);
$ultimas = ultimas_denuncias_publicadas($conn, 4);

$titulo_pagina = 'Início';
$pagina_cheia = true;
require __DIR__ . '/includes/cabecalho.php';

// As tarefas mudam conforme quem está usando o site.
$entrar = '/fiscaliza/auth/login.php';
if ($equipe_menu) {
    $tarefas = [
        ['/fiscaliza/agente/moderacao.php', 'inboxes', 'Avaliar denúncias', 'Confira as denúncias que chegaram e publique as verdadeiras.', 'Avaliar agora', true],
        ['/fiscaliza/denuncias/index.php', 'map', 'Ver problemas da cidade', 'O que os moradores já avisaram, por bairro.', 'Ver problemas', false],
        ['/fiscaliza/relatorios/index.php', 'bar-chart', 'Ver relatórios', 'Números por bairro, por tipo de problema e da equipe.', 'Abrir relatórios', false],
    ];
} else {
    $cidadao = ($nivel_menu === 'cidadao');
    $tarefas = [
        [$cidadao ? '/fiscaliza/denuncias/nova.php' : $entrar, 'camera', 'Denunciar um problema',
         'Buraco, poste apagado, lixo, vazamento, mato alto e outros.', $cidadao ? 'Começar agora' : 'Entrar para denunciar', true],
        [$cidadao ? '/fiscaliza/denuncias/minhas.php' : $entrar, 'clipboard-check', 'Acompanhar minhas denúncias',
         'Veja o que já foi feito e as respostas da prefeitura.', $cidadao ? 'Ver minhas denúncias' : 'Entrar para acompanhar', false],
        ['/fiscaliza/denuncias/index.php', 'map', 'Ver problemas da cidade',
         'Confira o que os moradores já avisaram, por bairro.', 'Ver problemas', false],
    ];
}
?>

<section class="hero" aria-labelledby="titulo-hero">
    <div class="hero-texto">
        <div class="container">
            <h1 id="titulo-hero">
                <?= $usuario_menu ? 'Olá, ' . e($usuario_menu['nome']) . '!' : 'Olá!' ?>
                O que aconteceu no seu bairro?
            </h1>
            <p>Avise a prefeitura em poucos passos e acompanhe até resolver. Vamos cuidar da Morada do Sol juntos.</p>
        </div>
    </div>
    <svg class="hero-cidade" viewBox="0 -70 1280 400" preserveAspectRatio="xMidYMax slice" role="img"
         aria-label="Desenho de Araraquara: o sol, as torres da Igreja Matriz, os refletores da Arena da Fonte Luminosa, uma locomotiva, laranjeiras e um carrinho percorrendo a cidade">
        <circle cx="1040" cy="196" r="92" fill="#ffb347"/>
        <circle cx="1040" cy="196" r="128" fill="none" stroke="#ffb347" stroke-width="3" stroke-dasharray="6 14" opacity=".7"/>
        <g fill="#0866a3"><rect x="0" y="214" width="1280" height="50"/><rect x="40" y="186" width="90" height="40"/><rect x="150" y="196" width="60" height="30"/><rect x="1130" y="176" width="90" height="50"/><rect x="1230" y="190" width="50" height="36"/></g>
        <g fill="#065a91">
            <rect x="610" y="120" width="6" height="110"/><rect x="594" y="110" width="38" height="16"/>
            <rect x="700" y="132" width="6" height="98"/><rect x="684" y="122" width="38" height="16"/>
            <path d="M594 230 Q656 172 722 230 Z"/>
            <rect x="790" y="124" width="26" height="106"/><polygon points="790,124 803,92 816,124"/><rect x="802" y="74" width="3" height="20"/><rect x="796" y="80" width="15" height="3"/>
            <rect x="876" y="124" width="26" height="106"/><polygon points="876,124 889,92 902,124"/><rect x="888" y="74" width="3" height="20"/><rect x="882" y="80" width="15" height="3"/>
            <rect x="816" y="156" width="60" height="74"/><polygon points="816,156 846,130 876,156"/>
            <rect x="950" y="190" width="120" height="34" rx="4"/><rect x="964" y="168" width="40" height="24"/><rect x="1036" y="174" width="18" height="18"/>
            <rect x="1176" y="196" width="6" height="30"/><rect x="1236" y="196" width="6" height="30"/><rect x="460" y="206" width="6" height="24"/><rect x="520" y="206" width="6" height="24"/>
        </g>
        <g fill="#1f8a4c"><circle cx="1179" cy="186" r="20"/><circle cx="1239" cy="186" r="20"/><circle cx="463" cy="196" r="18"/><circle cx="523" cy="196" r="18"/></g>
        <g fill="#ff9f1c"><circle cx="1172" cy="181" r="4"/><circle cx="1186" cy="190" r="4"/><circle cx="1233" cy="182" r="4"/><circle cx="1245" cy="190" r="4"/><circle cx="458" cy="192" r="4"/><circle cx="469" cy="199" r="4"/><circle cx="518" cy="190" r="4"/><circle cx="529" cy="200" r="4"/></g>
        <rect x="0" y="252" width="1280" height="78" fill="#2b3a4a"/>
        <line x1="0" y1="291" x2="1280" y2="291" stroke="#f2f4f7" stroke-width="4" stroke-dasharray="26 20"/>
        <g id="carrinho-marcador" opacity="0">
            <rect id="carrinho-caixa" width="200" height="34" rx="17" fill="#fff"/>
            <text id="carrinho-texto" x="100" y="23" text-anchor="middle" font-size="17" font-weight="700" fill="#0a3d62" font-family="Atkinson Hyperlegible, sans-serif"></text>
            <polygon id="carrinho-ponta" fill="#fff"/>
        </g>
        <g id="carrinho" transform="translate(806,252)">
            <rect x="0" y="14" width="78" height="24" rx="7" fill="#ff8c1a"/>
            <path d="M15 14 L24 0 L54 0 L66 14 Z" fill="#ff8c1a"/>
            <path d="M27 4 L38 4 L38 14 L21 14 Z M43 4 L52 4 L59 14 L43 14 Z" fill="#cfe9fa"/>
            <rect x="33" y="-9" width="12" height="9" rx="3" fill="#fff"/>
            <circle cx="20" cy="40" r="9" fill="#1c2530"/><circle cx="20" cy="40" r="4" fill="#d6dbe1"/>
            <circle cx="60" cy="40" r="9" fill="#1c2530"/><circle cx="60" cy="40" r="4" fill="#d6dbe1"/>
            <rect x="73" y="20" width="6" height="6" rx="1" fill="#fff3c4"/>
        </g>
    </svg>
    <button type="button" class="pausar-animacao" id="carrinho-pausar" hidden>
        <i class="bi bi-pause-fill" aria-hidden="true"></i> Pausar animação
    </button>
</section>

<div class="container">
    <form class="busca-bairro" method="get" action="/fiscaliza/denuncias/index.php" role="search">
        <i class="bi bi-search" aria-hidden="true"></i>
        <label class="visually-hidden" for="busca-bairro">Procurar problemas pelo nome do bairro</label>
        <input id="busca-bairro" name="busca" type="search" maxlength="80"
               placeholder="Nome do bairro">
        <button class="btn btn-primary" type="submit">Procurar</button>
    </form>

    <div class="tarefas">
        <?php foreach ($tarefas as [$url, $icone, $titulo, $texto, $acao, $principal]): ?>
            <a class="tarefa<?= $principal ? ' tarefa-principal' : '' ?>" href="<?= e($url) ?>">
                <span class="tarefa-icone"><i class="bi bi-<?= e($icone) ?>" aria-hidden="true"></i></span>
                <h2><?= e($titulo) ?></h2>
                <p><?= e($texto) ?></p>
                <span class="tarefa-ir"><?= e($acao) ?> <i class="bi bi-arrow-right" aria-hidden="true"></i></span>
            </a>
        <?php endforeach; ?>
    </div>

    <div class="inicio-duas">
        <section class="quadro" id="como-funciona" aria-labelledby="titulo-como-funciona">
            <h2 id="titulo-como-funciona">Como funciona</h2>
            <ol class="passos-inicio">
                <li><span aria-hidden="true">1</span><div><strong>Você avisa</strong>Escolha o tipo de problema, diga onde é e, se puder, mande uma foto.</div></li>
                <li><span aria-hidden="true">2</span><div><strong>Um agente confere</strong>A equipe da prefeitura verifica e publica para todos verem.</div></li>
                <li><span aria-hidden="true">3</span><div><strong>Você acompanha</strong>Cada passo do atendimento aparece na página da sua denúncia.</div></li>
            </ol>
        </section>

        <section class="quadro" aria-labelledby="titulo-recentes">
            <div class="quadro-titulo">
                <h2 id="titulo-recentes">Acontecendo na cidade</h2>
                <a href="/fiscaliza/denuncias/index.php">Ver todos</a>
            </div>
            <?php if (!$ultimas): ?>
                <p class="vazio-simples">Ainda não há problemas publicados. Quando a prefeitura publicar o primeiro, ele aparece aqui.</p>
            <?php else: ?>
                <ul class="lista-recentes">
                    <?php foreach ($ultimas as $d): ?>
                        <li>
                            <a href="/fiscaliza/denuncias/ver.php?id=<?= (int) $d['id'] ?>">
                                <span class="recente-titulo"><i class="bi bi-<?= e($d['icone'] ?? 'tag') ?>" aria-hidden="true"></i> <?= e($d['titulo']) ?></span>
                                <small><?= e($d['bairro']) ?> · publicado em <?= e(formatar_data($d['publicado_em'])) ?></small>
                            </a>
                            <?= selo_status($d['status']) ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>

    <div class="numeros-inicio" role="group" aria-label="Números da cidade">
        <div class="quadro"><strong><?= (int) $numeros['aberta'] ?></strong>publicados, esperando a prefeitura</div>
        <div class="quadro"><strong><?= (int) $numeros['em_andamento'] ?></strong>sendo resolvidos agora</div>
        <div class="quadro"><strong><?= (int) $numeros['resolvida'] ?></strong>já resolvidos</div>
    </div>
</div>

<script src="<?= e(endereco_asset('js/carrinho.js')) ?>"></script>
<?php require __DIR__ . '/includes/rodape.php'; ?>
