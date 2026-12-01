<?php
// Painel "Moderação" da página da denúncia (só para agentes e administradores).
// Mostra apenas as ações que a tabela TRANSICOES permite no status atual.
// Espera: $denuncia e $usuario (incluído por denuncias/ver.php).
if (!isset($denuncia, $usuario)) {
    exit; // não é uma página: só funciona incluído por outra
}

$status_atual = $denuncia['status'];
$id_painel = (int) $denuncia['id'];
$destinos = TRANSICOES[$status_atual] ?? []; // usado só nas publicadas (pendente tem aprovar/rejeitar)
$rotulos_destino = ['aberta' => 'Aberta (voltar a aguardar)', 'em_andamento' => 'Em andamento', 'resolvida' => 'Resolvida'];
if ($status_atual === 'resolvida') {
    $rotulos_destino['em_andamento'] = 'Reabrir (em andamento)';
}

/** Campos escondidos comuns a todos os formulários do painel. */
function campos_moderacao(int $id, string $status, string $acao): string
{
    return csrf_campo()
        . '<input type="hidden" name="id" value="' . $id . '">'
        . '<input type="hidden" name="status_atual" value="' . e($status) . '">'
        . '<input type="hidden" name="acao" value="' . e($acao) . '">';
}
?>

<section id="moderacao" class="painel-moderacao" aria-labelledby="titulo-moderacao">
    <h2 id="titulo-moderacao" class="titulo-bloco"><i class="bi bi-shield-check" aria-hidden="true"></i> <?= $status_atual === 'pendente' ? 'Avaliar esta denúncia'
        : ($status_atual === 'rejeitada' ? 'Denúncia recusada' : 'Atualizar o andamento') ?></h2>

    <?php if (!pode_moderar($denuncia, $usuario)): ?>
        <p class="mb-0"><?= e(MSG_PROPRIA) ?></p>

    <?php elseif ($status_atual === 'pendente'): ?>
        <form method="post" action="/fiscaliza/agente/acao.php">
            <?= campos_moderacao($id_painel, $status_atual, 'aprovar') ?>
            <input type="hidden" name="versao" value="<?= e(versao_denuncia($conn, $id_painel)) ?>">
            <h3 class="h6">Aprovar e publicar</h3>
            <label class="form-label" for="prioridade-aprovar">Prioridade</label>
            <select class="form-select" id="prioridade-aprovar" name="prioridade" required>
                <?php foreach (PRIORIDADES as $p): ?>
                    <option value="<?= e($p) ?>"<?= $p === 'media' ? ' selected' : '' ?>><?= e(rotulo_prioridade($p)) ?></option>
                <?php endforeach; ?>
            </select>
            <label class="form-label mt-2" for="comentario-aprovar">Comentário para o cidadão <span class="texto-apoio">(opcional)</span></label>
            <textarea class="form-control" id="comentario-aprovar" name="comentario" rows="2" maxlength="1000"></textarea>
            <button class="btn btn-laranja w-100 mt-2"><i class="bi bi-check-lg" aria-hidden="true"></i> Aprovar e publicar</button>
        </form>

        <form method="post" action="/fiscaliza/agente/acao.php" class="separado"
              data-confirmar="Rejeitar esta denúncia? Ela não poderá ser publicada depois.">
            <?= campos_moderacao($id_painel, $status_atual, 'rejeitar') ?>
            <h3 class="h6">Rejeitar</h3>
            <label class="form-label" for="motivo">Motivo <span class="texto-apoio">(o cidadão vai ler)</span></label>
            <textarea class="form-control" id="motivo" name="motivo" rows="2" minlength="5" maxlength="255" required
                      placeholder="ex.: duplicada de outra denúncia, falta de informação, não é um problema urbano"></textarea>
            <button class="btn btn-outline-danger w-100 mt-2"><i class="bi bi-x-lg" aria-hidden="true"></i> Rejeitar</button>
        </form>

    <?php elseif ($status_atual === 'rejeitada'): ?>
        <p class="mb-0">Esta denúncia foi recusada: não há mais o que fazer nela.</p>

    <?php else: ?>
        <form method="post" action="/fiscaliza/agente/acao.php">
            <?= campos_moderacao($id_painel, $status_atual, 'status') ?>
            <h3 class="h6">Mudar status</h3>
            <label class="form-label" for="para">Novo status</label>
            <select class="form-select" id="para" name="para" required>
                <?php foreach ($destinos as $destino): ?>
                    <option value="<?= e($destino) ?>"><?= e($rotulos_destino[$destino] ?? rotulo_status($destino)) ?></option>
                <?php endforeach; ?>
            </select>
            <label class="form-label mt-2" for="comentario-status">Comentário <span class="texto-apoio">(o que foi feito ou por quê)</span></label>
            <textarea class="form-control" id="comentario-status" name="comentario" rows="2" minlength="5" maxlength="1000" required></textarea>
            <button class="btn btn-laranja w-100 mt-2">Mudar status</button>
        </form>

        <form method="post" action="/fiscaliza/agente/acao.php" class="separado">
            <?= campos_moderacao($id_painel, $status_atual, 'prioridade') ?>
            <label class="form-label" for="prioridade-mudar">Prioridade</label>
            <div class="input-group">
                <select class="form-select" id="prioridade-mudar" name="prioridade">
                    <?php foreach (PRIORIDADES as $p): ?>
                        <option value="<?= e($p) ?>"<?= $p === $denuncia['prioridade'] ? ' selected' : '' ?>><?= e(rotulo_prioridade($p)) ?></option>
                    <?php endforeach; ?>
                </select>
                <button class="btn btn-outline-secondary">Salvar</button>
            </div>
        </form>

        <form method="post" action="/fiscaliza/agente/acao.php" class="separado">
            <?= campos_moderacao($id_painel, $status_atual, 'comentar') ?>
            <label class="form-label" for="comentario-avulso">Comentar no histórico</label>
            <textarea class="form-control" id="comentario-avulso" name="comentario" rows="2" minlength="5" maxlength="1000" required></textarea>
            <button class="btn btn-outline-secondary w-100 mt-2">Registrar comentário</button>
        </form>
    <?php endif; ?>
</section>
