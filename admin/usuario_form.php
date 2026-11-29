<?php
// Administração: criar usuário (sem id, com qualquer nível) ou editar (?id=).
// Na edição, e-mail e CPF não mudam: o e-mail é o login e o sal da senha.
require_once __DIR__ . '/../includes/usuarios.php';

exigir_nivel(['admin']);
$conn = db_conectar();

$id = (int) get_texto('id');
$editando = $id > 0;
$usuario = null;
$propria_conta = false;
$erros = [];

if ($editando) {
    $usuario = buscar_usuario($conn, $id);
    if ($usuario === null) {
        flash_definir('danger', 'Registro não encontrado.');
        redirecionar('/fiscaliza/admin/usuarios.php');
    }
    $propria_conta = ($id === usuario_logado()['id']);
    $valores = [
        'nome' => $usuario['nome'], 'sobrenome' => $usuario['sobrenome'],
        'nivel' => $usuario['nivel'], 'ativo' => (string) $usuario['ativo'],
    ];
} else {
    $valores = ['nome' => '', 'sobrenome' => '', 'cpf' => '', 'email' => '', 'data_nascimento' => '', 'nivel' => 'agente'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validar($_POST['csrf'] ?? null)) {
        flash_definir('danger', 'Sua sessão expirou. Tente novamente.');
        redirecionar($_SERVER['REQUEST_URI']);
    }
    foreach (array_keys($valores) as $campo) {
        $valores[$campo] = post_texto($campo);
    }
    $senha = post_texto('senha');
    $confirmacao = post_texto('confirmacao');

    if ($editando) {
        $validacao = validar_edicao_usuario($valores + ['senha' => $senha, 'confirmacao' => $confirmacao],
            $propria_conta, $usuario);
        $erros = $validacao['erros'];
        if (!$erros) {
            atualizar_usuario($conn, $id, $validacao['limpos'], $senha);
            flash_definir('success', 'Usuário atualizado.');
            redirecionar('/fiscaliza/admin/usuarios.php');
        }
    } else {
        $validacao = validar_cadastro($valores + ['senha' => $senha, 'confirmacao' => $confirmacao]);
        $erros = $validacao['erros'];
        $limpos = $validacao['limpos'];
        if (!nivel_valido($valores['nivel'])) {
            $erros['nivel'] = 'Escolha um nível válido.';
        }
        if (!isset($erros['cpf']) && cpf_existe($conn, $limpos['cpf'])) {
            $erros['cpf'] = 'Este CPF já está cadastrado.';
        }
        if (!isset($erros['email']) && email_existe($conn, $limpos['email'])) {
            $erros['email'] = 'Este e-mail já está cadastrado.';
        }
        if (!$erros && criar_usuario($conn, $limpos, $senha, $valores['nivel']) === 0) {
            $erros['email'] = 'Este e-mail já está cadastrado.';
        }
        if (!$erros) {
            flash_definir('success', 'Usuário criado.');
            redirecionar('/fiscaliza/admin/usuarios.php');
        }
    }
}

$titulo_pagina = $editando ? 'Editar usuário' : 'Novo usuário';
require __DIR__ . '/../includes/cabecalho.php';

/** Atributos de acessibilidade ligando o campo à sua mensagem de erro. */
function aria_erro(array $erros, string $campo): string
{
    return isset($erros[$campo]) ? ' aria-invalid="true" aria-describedby="erro-' . e($campo) . '"' : '';
}
?>

<div class="conta-cartao conta-cartao-largo">
    <a class="voltar" href="/fiscaliza/admin/usuarios.php"><i class="bi bi-arrow-left" aria-hidden="true"></i> Usuários</a>
    <h1><?= e($titulo_pagina) ?></h1>
    <p class="conta-subtitulo">
        <?= $editando ? 'Altere os dados, o nível de acesso ou a situação da conta.'
                      : 'Crie contas de agentes e administradores. Cidadãos também podem se cadastrar sozinhos.' ?>
    </p>

    <?php if ($erros): ?>
        <div class="alert alert-danger" role="alert">Corrija os campos destacados abaixo.</div>
    <?php endif; ?>

    <form method="post" novalidate>
        <?= csrf_campo() ?>
        <div class="row g-3">
            <div class="col-sm-5">
                <label class="form-label" for="nome">Nome</label>
                <input class="form-control<?= classe_erro($erros, 'nome') ?>" id="nome" name="nome" maxlength="60"
                       value="<?= e($valores['nome']) ?>" required<?= aria_erro($erros, 'nome') ?>>
                <?= mensagem_erro($erros, 'nome') ?>
            </div>
            <div class="col-sm-7">
                <label class="form-label" for="sobrenome">Sobrenome</label>
                <input class="form-control<?= classe_erro($erros, 'sobrenome') ?>" id="sobrenome" name="sobrenome" maxlength="100"
                       value="<?= e($valores['sobrenome']) ?>" required<?= aria_erro($erros, 'sobrenome') ?>>
                <?= mensagem_erro($erros, 'sobrenome') ?>
            </div>

            <?php if ($editando): ?>
                <div class="col-12">
                    <dl class="dados-fixos">
                        <div><dt>E-mail</dt><dd><?= e($usuario['email']) ?></dd></div>
                        <div><dt>CPF</dt><dd><?= e(mascarar_cpf($usuario['cpf'])) ?></dd></div>
                        <div><dt>Cadastro</dt><dd><?= e(formatar_data($usuario['criado_em'])) ?></dd></div>
                    </dl>
                    <div class="form-text">O e-mail é o login e não pode ser alterado.</div>
                </div>
            <?php else: ?>
                <div class="col-sm-6">
                    <label class="form-label" for="cpf">CPF</label>
                    <input class="form-control<?= classe_erro($erros, 'cpf') ?>" id="cpf" name="cpf" inputmode="numeric" maxlength="14"
                           placeholder="000.000.000-00" value="<?= e($valores['cpf']) ?>" required<?= aria_erro($erros, 'cpf') ?>>
                    <?= mensagem_erro($erros, 'cpf') ?>
                </div>
                <div class="col-sm-6">
                    <label class="form-label" for="data_nascimento">Data de nascimento</label>
                    <input class="form-control<?= classe_erro($erros, 'data_nascimento') ?>" type="date" id="data_nascimento"
                           name="data_nascimento" min="1900-01-01" max="<?= e(date('Y-m-d', strtotime('-16 years'))) ?>"
                           value="<?= e($valores['data_nascimento']) ?>" required<?= aria_erro($erros, 'data_nascimento') ?>>
                    <?= mensagem_erro($erros, 'data_nascimento') ?>
                </div>
                <div class="col-12">
                    <label class="form-label" for="email">E-mail</label>
                    <input class="form-control<?= classe_erro($erros, 'email') ?>" type="email" id="email" name="email" maxlength="150"
                           value="<?= e($valores['email']) ?>" autocomplete="off" required<?= aria_erro($erros, 'email') ?>>
                    <?= mensagem_erro($erros, 'email') ?>
                    <div class="form-text">A pessoa vai usar este e-mail para entrar.</div>
                </div>
            <?php endif; ?>

            <div class="col-sm-6">
                <label class="form-label" for="nivel">Nível de acesso</label>
                <select class="form-select<?= classe_erro($erros, 'nivel') ?>" id="nivel"
                        name="<?= $propria_conta ? 'nivel_bloqueado' : 'nivel' ?>"<?= $propria_conta ? ' disabled' : '' ?><?= aria_erro($erros, 'nivel') ?>>
                    <?php foreach (NIVEIS as $valor => $rotulo): ?>
                        <option value="<?= e($valor) ?>"<?= $valores['nivel'] === $valor ? ' selected' : '' ?>><?= e($rotulo) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= mensagem_erro($erros, 'nivel') ?>
            </div>

            <?php if ($editando): ?>
                <div class="col-sm-6">
                    <label class="form-label" for="ativo">Situação</label>
                    <select class="form-select" id="ativo"
                            name="<?= $propria_conta ? 'ativo_bloqueado' : 'ativo' ?>"<?= $propria_conta ? ' disabled' : '' ?>>
                        <option value="1"<?= $valores['ativo'] === '1' ? ' selected' : '' ?>>Ativo</option>
                        <option value="0"<?= $valores['ativo'] !== '1' ? ' selected' : '' ?>>Inativo (não consegue entrar)</option>
                    </select>
                </div>
                <?php if ($propria_conta): ?>
                    <?php // Campos travados não são enviados pelo navegador; mandamos os valores atuais. ?>
                    <input type="hidden" name="nivel" value="<?= e($usuario['nivel']) ?>">
                    <input type="hidden" name="ativo" value="<?= (int) $usuario['ativo'] ?>">
                    <div class="col-12 form-text mt-1">Esta é a sua conta: você não pode mudar o próprio nível nem se desativar.</div>
                <?php endif; ?>
            <?php endif; ?>

            <div class="col-12"><h2 class="titulo-secao"><?= $editando ? 'Redefinir senha' : 'Senha inicial' ?></h2>
                <?php if ($editando): ?><p class="texto-apoio mb-0">Deixe em branco para manter a senha atual.</p><?php endif; ?>
            </div>
            <div class="col-sm-6">
                <label class="form-label" for="senha"><?= $editando ? 'Nova senha' : 'Senha' ?></label>
                <input class="form-control<?= classe_erro($erros, 'senha') ?>" type="password" id="senha" name="senha"
                       autocomplete="new-password" aria-describedby="<?= isset($erros['senha']) ? 'erro-senha ' : '' ?>ajuda-senha"<?= isset($erros['senha']) ? ' aria-invalid="true"' : '' ?>>
                <?= mensagem_erro($erros, 'senha') ?>
                <div class="form-text" id="ajuda-senha">Mínimo de 8 caracteres, com letras e números.</div>
            </div>
            <div class="col-sm-6">
                <label class="form-label" for="confirmacao">Confirme a senha</label>
                <input class="form-control<?= classe_erro($erros, 'confirmacao') ?>" type="password" id="confirmacao" name="confirmacao"
                       autocomplete="new-password"<?= aria_erro($erros, 'confirmacao') ?>>
                <?= mensagem_erro($erros, 'confirmacao') ?>
            </div>
        </div>
        <button class="btn btn-laranja btn-lg w-100 mt-4" type="submit"><?= $editando ? 'Salvar alterações' : 'Criar usuário' ?></button>
    </form>
</div>

<?php if (!$editando): ?>
<script>
// Máscara do CPF enquanto digita (o servidor aceita com ou sem máscara).
document.getElementById('cpf').addEventListener('input', function () {
    const d = this.value.replace(/\D/g, '').slice(0, 11);
    this.value = d.replace(/(\d{3})(\d)/, '$1.$2')
                  .replace(/(\d{3})\.(\d{3})(\d)/, '$1.$2.$3')
                  .replace(/\.(\d{3})(\d{1,2})$/, '.$1-$2');
});
</script>
<?php endif; ?>

<?php require __DIR__ . '/../includes/rodape.php'; ?>
