<?php
require_once __DIR__ . '/../includes/usuarios.php';

iniciar_sessao();
if (usuario_logado()) {
    redirecionar('/fiscaliza/index.php');
}

$erro = null;
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validar($_POST['csrf'] ?? null)) {
        flash_definir('danger', 'Sua sessão expirou. Tente novamente.');
        redirecionar('/fiscaliza/auth/login.php');
    }
    $email = trim(post_texto('email'));
    $resultado = autenticar(db_conectar(), $email, post_texto('senha'));
    if ($resultado['usuario'] !== null) {
        login_usuario($resultado['usuario']);
        flash_definir('success', 'Olá, ' . $resultado['usuario']['nome'] . '!');
        redirecionar('/fiscaliza/index.php');
    }
    $erro = $resultado['erro'];
}

$titulo_pagina = 'Entrar';
require __DIR__ . '/../includes/cabecalho.php';
?>

<div class="conta">
    <div class="conta-form">
        <h1>Entrar na sua conta</h1>
        <p class="conta-subtitulo">Use o e-mail e a senha que você cadastrou.</p>

        <?php if ($erro): ?>
            <div class="alert alert-danger" role="alert"><?= e($erro) ?></div>
        <?php endif; ?>

        <form method="post" action="/fiscaliza/auth/login.php" novalidate>
            <?= csrf_campo() ?>
            <div class="mb-3">
                <label class="form-label" for="email">E-mail</label>
                <input class="form-control" type="email" id="email" name="email" value="<?= e($email) ?>"
                       placeholder="seunome@email.com" autocomplete="email" required autofocus>
            </div>
            <div class="mb-4">
                <label class="form-label" for="senha">Senha</label>
                <?= campo_senha('senha', 'current-password') ?>
            </div>
            <button class="btn btn-laranja btn-lg w-100" type="submit">
                <i class="bi bi-box-arrow-in-right" aria-hidden="true"></i> Entrar
            </button>
        </form>

        <p class="conta-separador">Ainda não tem conta?</p>
        <a class="btn btn-outline-secondary btn-lg w-100" href="/fiscaliza/auth/cadastro.php">
            <i class="bi bi-person-plus" aria-hidden="true"></i> Criar minha conta
        </a>
        <p class="conta-nota">Quem tem 16 anos ou mais pode criar conta.</p>
    </div>
    <?php require __DIR__ . '/../includes/painel_conta.php'; ?>
</div>

<?php require __DIR__ . '/../includes/rodape.php'; ?>
