<?php
// Segurança: sessão, hash de senha (SHA-256 + salt do login), token CSRF,
// usuário logado e controle de acesso por nível.

require_once __DIR__ . '/funcoes.php';
require_once __DIR__ . '/../config/conexao.php';

function iniciar_sessao(): void
{
    // Já iniciada, ou já houve saída (não dá mais para enviar o cookie).
    if (session_status() === PHP_SESSION_ACTIVE || headers_sent()) {
        return;
    }
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_start();
}

/** salt = SHA-256 do login (e-mail normalizado); hash = SHA-256(salt . senha). */
function gerar_hash_senha(string $email, string $senha): string
{
    $salt = hash('sha256', strtolower(trim($email)));
    return hash('sha256', $salt . $senha);
}

function verificar_senha(string $email, string $senha, string $hash_salvo): bool
{
    return hash_equals($hash_salvo, gerar_hash_senha($email, $senha));
}

function csrf_token(): string
{
    iniciar_sessao();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/** Campo oculto para colocar dentro de todo <form method="post">. */
function csrf_campo(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

/** Aceita qualquer valor vindo de $_POST: só string não vazia e igual ao da sessão é válida. */
function csrf_validar(mixed $token): bool
{
    iniciar_sessao();
    if (empty($_SESSION['csrf']) || !is_string($token) || $token === '') {
        return false;
    }
    return hash_equals($_SESSION['csrf'], $token);
}

/** Registra o login na sessão. $usuario precisa ter id, nome e nivel. */
function login_usuario(array $usuario): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
    unset($_SESSION['csrf']); // token novo a cada login
    $_SESSION['usuario'] = [
        'id'    => (int) $usuario['id'],
        'nome'  => $usuario['nome'],
        'nivel' => $usuario['nivel'],
    ];
}

function usuario_logado(): ?array
{
    iniciar_sessao();
    return $_SESSION['usuario'] ?? null;
}

function nivel_permitido(?array $usuario, array $niveis): bool
{
    return $usuario !== null && in_array($usuario['nivel'] ?? null, $niveis, true);
}

/**
 * Relê no banco o usuário da sessão: atualiza nome e nível e, se a conta foi
 * desativada (ou não existe mais), encerra a sessão. Retorna o usuário ou null.
 */
function sincronizar_sessao(mysqli $conn): ?array
{
    $usuario = usuario_logado();
    if ($usuario === null) {
        return null;
    }
    $stmt = mysqli_prepare($conn, 'SELECT nome, nivel, ativo FROM usuarios WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $usuario['id']);
    mysqli_stmt_execute($stmt);
    $linha = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if ($linha === null || (int) $linha['ativo'] !== 1) {
        unset($_SESSION['usuario'], $_SESSION['csrf']);
        return null;
    }
    $_SESSION['usuario']['nome'] = $linha['nome'];
    $_SESSION['usuario']['nivel'] = $linha['nivel'];
    return $_SESSION['usuario'];
}

function exigir_login(): void
{
    if (usuario_logado() === null) {
        flash_definir('warning', 'Faça login para continuar.');
        redirecionar('/fiscaliza/auth/login.php');
    }
    if (sincronizar_sessao(db_conectar()) === null) {
        flash_definir('warning', 'Sua conta foi desativada. Procure a administração.');
        redirecionar('/fiscaliza/auth/login.php');
    }
}

/** Uso no topo de páginas restritas: exigir_nivel(['agente', 'admin']); */
function exigir_nivel(array $niveis): void
{
    exigir_login();
    if (!nivel_permitido(usuario_logado(), $niveis)) {
        flash_definir('danger', 'Você não tem permissão para acessar esta página.');
        redirecionar('/fiscaliza/index.php');
    }
}
