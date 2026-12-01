<?php
// Página de uma denúncia: dados, galeria de fotos, histórico e, para quem pode,
// edição da denúncia e gerenciamento das fotos.
require_once __DIR__ . '/../includes/moderacao.php';
require_once __DIR__ . '/../includes/usuarios.php';

$conn = db_conectar();
iniciar_sessao();
sincronizar_sessao($conn); // nível e situação atuais antes de decidir o que mostrar
$usuario = usuario_logado();

$id = (int) get_texto('id');
$denuncia = $id > 0 ? buscar_denuncia($conn, $id) : null;
if ($denuncia === null || !pode_ver_denuncia($denuncia, $usuario)) {
    flash_definir('danger', 'Denúncia não encontrada.');
    redirecionar('/fiscaliza/denuncias/index.php');
}

$fotos = fotos_da_denuncia($conn, $id);
$historico = historico_denuncia($conn, $id);
$etapas = etapas_progresso($denuncia, $historico);
$pode_editar = pode_editar_denuncia($denuncia, $usuario);
$pode_fotos = pode_gerenciar_fotos($denuncia, $usuario);
$pode_remover = pode_remover_foto($denuncia, $usuario);
$publicada = in_array($denuncia['status'], STATUS_PUBLICOS, true);
$acao_fotos = '/fiscaliza/denuncias/foto.php?denuncia=' . $id;

$titulo_pagina = $denuncia['titulo'];
require __DIR__ . '/../includes/cabecalho.php';
?>

<?php if (eh_autor($denuncia, $usuario)): ?>
    <a class="voltar" href="/fiscaliza/denuncias/minhas.php"><i class="bi bi-arrow-left" aria-hidden="true"></i> Minhas denúncias</a>
<?php else: ?>
    <a class="voltar" href="/fiscaliza/denuncias/index.php"><i class="bi bi-arrow-left" aria-hidden="true"></i> Problemas da cidade</a>
<?php endif; ?>

<article class="denuncia">
    <header class="denuncia-topo">
        <div>
            <p class="denuncia-local">
                <i class="bi bi-<?= e($denuncia['icone'] ?? 'tag') ?>" aria-hidden="true"></i>
                <?= e($denuncia['categoria']) ?> · <?= e($denuncia['bairro']) ?>
            </p>
            <h1><?= e($denuncia['titulo']) ?></h1>
            <?php if ($pode_editar): ?>
                <div class="denuncia-acoes">
                    <a class="btn btn-outline-secondary btn-sm" href="/fiscaliza/denuncias/editar.php?id=<?= $id ?>"><i class="bi bi-pencil" aria-hidden="true"></i> Editar</a>
                    <form method="post" action="/fiscaliza/denuncias/excluir.php"
                          data-confirmar="Excluir esta denúncia? As fotos também serão apagadas.">
                        <?= csrf_campo() ?>
                        <input type="hidden" name="id" value="<?= $id ?>">
                        <button class="btn btn-outline-danger btn-sm"><i class="bi bi-trash" aria-hidden="true"></i> Excluir</button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
        <div class="denuncia-selo-grande"><?= selo_status($denuncia['status']) ?></div>
    </header>

    <?php if ($denuncia['status'] === 'pendente'): ?>
        <div class="alert alert-secondary">
            <?= eh_autor($denuncia, $usuario)
                ? 'Esta denúncia aguarda a avaliação de um agente. Só você e a equipe da prefeitura podem vê-la.'
                : 'Esta denúncia aguarda avaliação e ainda não aparece para o público.' ?>
        </div>
    <?php elseif ($denuncia['status'] === 'rejeitada'): ?>
        <div class="alert alert-danger">
            <strong>A prefeitura recusou esta denúncia.</strong>
            <?= $denuncia['motivo_rejeicao'] ? 'Motivo: ' . e($denuncia['motivo_rejeicao']) : '' ?>
        </div>
    <?php endif; ?>

    <section class="cartao-bloco" aria-labelledby="titulo-progresso">
        <h2 id="titulo-progresso" class="titulo-bloco">Em que pé está</h2>
        <ol class="progresso progresso-<?= count($etapas) ?>">
            <?php foreach ($etapas as $etapa): ?>
                <li class="progresso-passo progresso-<?= e($etapa['estado']) ?>">
                    <span class="progresso-bola" aria-hidden="true"><i class="bi bi-<?= e($etapa['icone']) ?>"></i></span>
                    <strong><?= e($etapa['titulo']) ?></strong>
                    <span class="visually-hidden">(<?= e(ESTADOS_PROGRESSO[$etapa['estado']]) ?>)</span>
                    <span class="progresso-data">
                        <?= $etapa['data'] ? e(formatar_data($etapa['data'])) : ($etapa['estado'] === 'atual' ? 'agora' : 'aguardando') ?>
                    </span>
                </li>
            <?php endforeach; ?>
        </ol>
    </section>

    <div class="denuncia-colunas">
        <div>
            <section class="cartao-bloco" aria-labelledby="titulo-descricao">
                <h2 id="titulo-descricao" class="titulo-bloco">O problema</h2>
                <p class="denuncia-descricao"><?= nl2br(e($denuncia['descricao'])) ?></p>

                <h3 id="titulo-fotos" class="titulo-fotos">Fotos <span class="texto-apoio">(<?= count($fotos) ?> de <?= FOTO_MAX_POR_DENUNCIA ?>)</span></h3>
                <?php if (!$fotos): ?>
                    <p class="texto-apoio">Nenhuma foto enviada.</p>
                <?php else: ?>
                    <div class="galeria">
                        <?php foreach ($fotos as $foto): ?>
                            <figure class="galeria-item">
                                <button type="button" class="galeria-miniatura" data-bs-toggle="modal" data-bs-target="#modal-foto"
                                        data-src="<?= e(url_foto($foto['arquivo'])) ?>" data-legenda="<?= e($foto['legenda'] ?? '') ?>">
                                    <img src="<?= e(url_foto($foto['arquivo'])) ?>" alt="<?= e($foto['legenda'] ?? 'Foto da denúncia') ?>" loading="lazy">
                                    <span class="visually-hidden">Ver foto maior</span>
                                </button>
                                <?php if ($foto['legenda']): ?><figcaption><?= e($foto['legenda']) ?></figcaption><?php endif; ?>

                                <?php if ($pode_fotos || $pode_remover): ?>
                                    <details class="foto-gerenciar">
                                        <summary>Mudar esta foto</summary>
                                        <?php if ($pode_fotos): ?>
                                            <form method="post" action="<?= e($acao_fotos) ?>">
                                                <?= csrf_campo() ?>
                                                <input type="hidden" name="acao" value="legenda">
                                                <input type="hidden" name="foto_id" value="<?= (int) $foto['id'] ?>">
                                                <label class="form-label" for="legenda-<?= (int) $foto['id'] ?>">Legenda</label>
                                                <div class="input-group input-group-sm">
                                                    <input class="form-control" id="legenda-<?= (int) $foto['id'] ?>" name="legenda" maxlength="150" value="<?= e($foto['legenda'] ?? '') ?>">
                                                    <button class="btn btn-outline-secondary">Salvar</button>
                                                </div>
                                            </form>
                                            <form method="post" action="<?= e($acao_fotos) ?>" enctype="multipart/form-data">
                                                <?= csrf_campo() ?>
                                                <input type="hidden" name="acao" value="trocar">
                                                <input type="hidden" name="foto_id" value="<?= (int) $foto['id'] ?>">
                                                <label class="form-label" for="troca-<?= (int) $foto['id'] ?>">Trocar por outra</label>
                                                <div class="input-group input-group-sm">
                                                    <input class="form-control" type="file" id="troca-<?= (int) $foto['id'] ?>" name="arquivo[]" accept="image/jpeg,image/png,image/webp" required>
                                                    <button class="btn btn-outline-secondary">Trocar</button>
                                                </div>
                                            </form>
                                        <?php endif; ?>
                                        <form method="post" action="<?= e($acao_fotos) ?>" data-confirmar="Remover esta foto? Ela será apagada do servidor.">
                                            <?= csrf_campo() ?>
                                            <input type="hidden" name="acao" value="remover">
                                            <input type="hidden" name="foto_id" value="<?= (int) $foto['id'] ?>">
                                            <button class="btn btn-outline-danger btn-sm"><i class="bi bi-trash" aria-hidden="true"></i> Remover foto</button>
                                        </form>
                                    </details>
                                <?php endif; ?>
                            </figure>
                        <?php endforeach; ?>
                    </div>
                    <p class="texto-apoio mt-2">Clique numa foto para ver maior.</p>
                <?php endif; ?>

                <?php if ($pode_fotos && count($fotos) < FOTO_MAX_POR_DENUNCIA): ?>
                    <form class="adicionar-fotos" method="post" action="<?= e($acao_fotos) ?>" enctype="multipart/form-data">
                        <?= csrf_campo() ?>
                        <input type="hidden" name="acao" value="enviar">
                        <label class="form-label" for="novas-fotos"><i class="bi bi-camera" aria-hidden="true"></i> Adicionar fotos</label>
                        <div class="input-group">
                            <input class="form-control" type="file" id="novas-fotos" name="fotos[]" multiple
                                   accept="image/jpeg,image/png,image/webp" aria-describedby="ajuda-novas" required>
                            <button class="btn btn-laranja">Enviar</button>
                        </div>
                        <div class="form-text" id="ajuda-novas">
                            Ainda cabem <?= FOTO_MAX_POR_DENUNCIA - count($fotos) ?>. JPG, PNG ou WEBP de até 2 MB cada.
                        </div>
                    </form>
                <?php endif; ?>
            </section>
        </div>

        <div>
            <?php if (eh_equipe($usuario)) { require __DIR__ . '/../includes/painel_moderacao.php'; } ?>

            <section class="cartao-bloco" aria-labelledby="titulo-onde">
                <h2 id="titulo-onde" class="titulo-bloco">Onde fica</h2>
                <dl class="denuncia-dados">
                    <div><dt>Endereço</dt><dd><?= e($denuncia['endereco']) ?></dd></div>
                    <?php if ($denuncia['ponto_referencia']): ?>
                        <div><dt>Ponto de referência</dt><dd><?= e($denuncia['ponto_referencia']) ?></dd></div>
                    <?php endif; ?>
                    <div><dt>Bairro</dt><dd><?= e($denuncia['bairro']) ?></dd></div>
                    <?php if ($publicada): ?>
                        <div><dt>Urgência definida pela prefeitura</dt>
                            <dd><span class="selo-prioridade selo-prioridade-<?= e($denuncia['prioridade']) ?>"><?= e(rotulo_prioridade($denuncia['prioridade'])) ?></span></dd></div>
                    <?php endif; ?>
                    <?php if ($denuncia['agente_nome']): ?>
                        <div><dt>Agente responsável</dt><dd><?= e($denuncia['agente_nome']) ?></dd></div>
                    <?php endif; ?>
                </dl>
            </section>

            <section class="cartao-bloco" aria-labelledby="titulo-historico">
                <h2 id="titulo-historico" class="titulo-bloco">Respostas da prefeitura</h2>
                <ol class="linha-tempo">
                    <?php foreach (array_reverse($historico) as $passo): ?>
                        <li>
                            <i class="bi bi-<?= e(icone_status($passo['status_novo'])) ?>" aria-hidden="true"></i>
                            <strong><?= e(titulo_historico($passo)) ?></strong>
                            <?php if ($passo['comentario']): ?><p><?= nl2br(e($passo['comentario'])) ?></p><?php endif; ?>
                            <small>
                                <time datetime="<?= e($passo['criado_em']) ?>"><?= e(formatar_data($passo['criado_em'], true)) ?></time>
                                <?php if ($passo['usuario_nivel'] !== 'cidadao'): ?>
                                    · <?= e($passo['usuario_nome']) ?>, <?= e(mb_strtolower(rotulo_nivel($passo['usuario_nivel']))) ?>
                                <?php elseif (eh_autor($denuncia, $usuario)): ?>
                                    · você
                                <?php endif; ?>
                            </small>
                        </li>
                    <?php endforeach; ?>
                </ol>
            </section>
        </div>
    </div>
</article>

<div class="modal fade" id="modal-foto" tabindex="-1" aria-label="Foto ampliada" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <p class="modal-title" id="modal-legenda"></p>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body p-0"><img id="modal-imagem" class="img-fluid w-100" alt=""></div>
        </div>
    </div>
</div>

<script>
// Abre a foto clicada em tamanho maior, com a legenda.
document.getElementById('modal-foto').addEventListener('show.bs.modal', function (evento) {
    const botao = evento.relatedTarget;
    const imagem = document.getElementById('modal-imagem');
    imagem.src = botao.dataset.src;
    imagem.alt = botao.dataset.legenda || 'Foto da denúncia';
    document.getElementById('modal-legenda').textContent = botao.dataset.legenda || 'Foto da denúncia';
});
</script>

<?php require __DIR__ . '/../includes/rodape.php'; ?>
