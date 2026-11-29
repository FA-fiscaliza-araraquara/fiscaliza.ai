<?php
// Regras de usuário: validação do cadastro, criação de conta e autenticação.

require_once __DIR__ . '/../config/conexao.php';
require_once __DIR__ . '/seguranca.php';

/** O login é o e-mail, sempre em minúsculas e sem espaços nas pontas. */
function normalizar_email(?string $email): string
{
    return strtolower(trim($email ?? ''));
}

/** Data Y-m-d válida, a partir de 1900 e não futura. */
function data_nascimento_valida(string $data): bool
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $data, $partes)
        || !checkdate((int) $partes[2], (int) $partes[3], (int) $partes[1])) {
        return false;
    }
    return $data >= '1900-01-01' && $data <= date('Y-m-d');
}

/**
 * Valida os campos do cadastro (sem consultar o banco).
 * Retorna ['erros' => [campo => mensagem], 'limpos' => [dados prontos para gravar]].
 */
function validar_cadastro(array $dados): array
{
    $limpos = [
        'nome'            => limpar_texto($dados['nome'] ?? ''),
        'sobrenome'       => limpar_texto($dados['sobrenome'] ?? ''),
        'cpf'             => somente_digitos($dados['cpf'] ?? ''),
        'email'           => normalizar_email($dados['email'] ?? ''),
        'data_nascimento' => trim($dados['data_nascimento'] ?? ''),
    ];
    $senha = (string) ($dados['senha'] ?? '');
    $confirmacao = (string) ($dados['confirmacao'] ?? '');
    $erros = erros_nome($limpos);

    if (!validar_cpf($limpos['cpf'])) {
        $erros['cpf'] = 'CPF inválido.';
    }

    if (strlen($limpos['email']) > 150 || !filter_var($limpos['email'], FILTER_VALIDATE_EMAIL)) {
        $erros['email'] = 'E-mail inválido.';
    }

    if (!data_nascimento_valida($limpos['data_nascimento'])) {
        $erros['data_nascimento'] = 'Data de nascimento inválida.';
    } elseif ($limpos['data_nascimento'] > date('Y-m-d', strtotime('-16 years'))) {
        $erros['data_nascimento'] = 'Você precisa ter pelo menos 16 anos para se cadastrar.';
    }

    $erros += erros_senha($senha, $confirmacao);

    return ['erros' => $erros, 'limpos' => $limpos];
}

/** Regras de nome e sobrenome (cadastro e edição). */
function erros_nome(array $limpos): array
{
    $erros = [];
    $tamanho_nome = mb_strlen($limpos['nome']);
    if ($tamanho_nome < 2 || $tamanho_nome > 60) {
        $erros['nome'] = 'Informe seu nome (2 a 60 letras).';
    }
    $tamanho_sobrenome = mb_strlen($limpos['sobrenome']);
    if ($tamanho_sobrenome < 2 || $tamanho_sobrenome > 100) {
        $erros['sobrenome'] = 'Informe seu sobrenome (2 a 100 letras).';
    }
    return $erros;
}

/** Regras de força e confirmação da senha (cadastro e nova senha). */
function erros_senha(string $senha, string $confirmacao): array
{
    $erros = [];
    if (mb_strlen($senha) < 8 || !preg_match('/\p{L}/u', $senha) || !preg_match('/\d/', $senha)) {
        $erros['senha'] = 'A senha precisa ter pelo menos 8 caracteres, com letras e números.';
    }
    if ($senha !== $confirmacao) {
        $erros['confirmacao'] = 'As senhas não conferem.';
    }
    return $erros;
}

function email_existe(mysqli $conn, string $email): bool
{
    $email = normalizar_email($email);
    $stmt = mysqli_prepare($conn, 'SELECT 1 FROM usuarios WHERE email = ?');
    mysqli_stmt_bind_param($stmt, 's', $email);
    mysqli_stmt_execute($stmt);
    return mysqli_fetch_row(mysqli_stmt_get_result($stmt)) !== null;
}

function cpf_existe(mysqli $conn, string $cpf): bool
{
    $cpf = somente_digitos($cpf);
    $stmt = mysqli_prepare($conn, 'SELECT 1 FROM usuarios WHERE cpf = ?');
    mysqli_stmt_bind_param($stmt, 's', $cpf);
    mysqli_stmt_execute($stmt);
    return mysqli_fetch_row(mysqli_stmt_get_result($stmt)) !== null;
}

/**
 * Grava um novo usuário a partir dos dados limpos de validar_cadastro().
 * Retorna o id, ou 0 se o e-mail ou o CPF já existirem (inclusive quando dois
 * cadastros iguais chegam ao mesmo tempo e o banco recusa o segundo).
 */
function criar_usuario(mysqli $conn, array $limpos, string $senha, string $nivel = 'cidadao'): int
{
    $hash = gerar_hash_senha($limpos['email'], $senha);
    $stmt = mysqli_prepare($conn, 'INSERT INTO usuarios
        (nome, sobrenome, cpf, email, data_nascimento, senha_hash, nivel)
        VALUES (?, ?, ?, ?, ?, ?, ?)');
    mysqli_stmt_bind_param($stmt, 'sssssss', $limpos['nome'], $limpos['sobrenome'], $limpos['cpf'],
        $limpos['email'], $limpos['data_nascimento'], $hash, $nivel);
    try {
        mysqli_stmt_execute($stmt);
    } catch (mysqli_sql_exception $erro) {
        if ($erro->getCode() === 1062) { // chave única duplicada
            return 0;
        }
        throw $erro;
    }
    return (int) mysqli_insert_id($conn);
}

/**
 * Confere e-mail e senha.
 * Retorna ['usuario' => ['id','nome','nivel'] ou null, 'erro' => mensagem ou null].
 */
function autenticar(mysqli $conn, string $email, string $senha): array
{
    $email = normalizar_email($email);
    $stmt = mysqli_prepare($conn, 'SELECT id, nome, nivel, senha_hash, ativo FROM usuarios WHERE email = ?');
    mysqli_stmt_bind_param($stmt, 's', $email);
    mysqli_stmt_execute($stmt);
    $linha = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if ($linha === null || !verificar_senha($email, $senha, $linha['senha_hash'])) {
        return ['usuario' => null, 'erro' => 'E-mail ou senha incorretos.'];
    }
    if ((int) $linha['ativo'] !== 1) {
        return ['usuario' => null, 'erro' => 'Esta conta está desativada. Procure a administração.'];
    }
    return [
        'usuario' => ['id' => (int) $linha['id'], 'nome' => $linha['nome'], 'nivel' => $linha['nivel']],
        'erro'    => null,
    ];
}

// ---------------------------------------------------------------------------
// Administração de usuários (só o admin)
// ---------------------------------------------------------------------------

const NIVEIS = ['cidadao' => 'Cidadão', 'agente' => 'Agente', 'admin' => 'Administrador'];

function rotulo_nivel(string $nivel): string
{
    return NIVEIS[$nivel] ?? $nivel;
}

function nivel_valido(mixed $nivel): bool
{
    return is_string($nivel) && isset(NIVEIS[$nivel]);
}

/** Mostra só o miolo do CPF: ***.982.247-** */
function mascarar_cpf(string $cpf): string
{
    return '***.' . substr($cpf, 3, 3) . '.' . substr($cpf, 6, 3) . '-**';
}

/**
 * Valida a edição feita pelo admin: nome, sobrenome, nível, situação e nova
 * senha opcional (em branco = mantém a atual). E-mail e CPF não são editáveis.
 * $atual = ['nivel' => ..., 'ativo' => ...] como estão hoje no banco.
 */
function validar_edicao_usuario(array $dados, bool $propria_conta, array $atual): array
{
    $limpos = [
        'nome'      => limpar_texto($dados['nome'] ?? ''),
        'sobrenome' => limpar_texto($dados['sobrenome'] ?? ''),
        'nivel'     => (string) ($dados['nivel'] ?? ''),
        'ativo'     => ($dados['ativo'] ?? '') === '1' ? 1 : 0,
    ];
    $erros = erros_nome($limpos);

    if (!nivel_valido($limpos['nivel'])) {
        $erros['nivel'] = 'Escolha um nível válido.';
    } elseif ($propria_conta
        && ($limpos['nivel'] !== $atual['nivel'] || $limpos['ativo'] !== (int) $atual['ativo'])) {
        $erros['nivel'] = 'Você não pode alterar o seu próprio nível nem desativar a sua conta.';
    }

    $senha = (string) ($dados['senha'] ?? '');
    $confirmacao = (string) ($dados['confirmacao'] ?? '');
    if ($senha !== '' || $confirmacao !== '') {
        $erros += erros_senha($senha, $confirmacao);
    }
    return ['erros' => $erros, 'limpos' => $limpos];
}

/** Grava a edição. A nova senha (se houver) usa o e-mail atual como sal. */
function atualizar_usuario(mysqli $conn, int $id, array $limpos, ?string $nova_senha): void
{
    $stmt = mysqli_prepare($conn, 'UPDATE usuarios SET nome = ?, sobrenome = ?, nivel = ?, ativo = ? WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'sssii', $limpos['nome'], $limpos['sobrenome'], $limpos['nivel'], $limpos['ativo'], $id);
    mysqli_stmt_execute($stmt);

    if ($nova_senha !== null && $nova_senha !== '') {
        $usuario = buscar_usuario($conn, $id);
        $hash = gerar_hash_senha($usuario['email'], $nova_senha);
        $stmt = mysqli_prepare($conn, 'UPDATE usuarios SET senha_hash = ? WHERE id = ?');
        mysqli_stmt_bind_param($stmt, 'si', $hash, $id);
        mysqli_stmt_execute($stmt);
    }
}

/** Dados do usuário, sem o hash da senha. */
function buscar_usuario(mysqli $conn, int $id): ?array
{
    $stmt = mysqli_prepare($conn, 'SELECT id, nome, sobrenome, cpf, email, data_nascimento, nivel, ativo, criado_em
        FROM usuarios WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    return mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
}

/** WHERE comum à lista e à contagem: busca em nome completo e e-mail; nível opcional. */
function filtro_usuarios(string $busca, ?string $nivel): array
{
    $termo = '%' . addcslashes(limpar_texto($busca), '%_\\') . '%';
    $sql = "(CONCAT(u.nome, ' ', u.sobrenome) LIKE ? OR u.email LIKE ?)";
    $tipos = 'ss';
    $valores = [$termo, $termo];
    if (nivel_valido($nivel)) {
        $sql .= ' AND u.nivel = ?';
        $tipos .= 's';
        $valores[] = $nivel;
    }
    return [$sql, $tipos, $valores];
}

function listar_usuarios(mysqli $conn, string $busca, ?string $nivel, array $ordem, array $paginacao): array
{
    [$where, $tipos, $valores] = filtro_usuarios($busca, $nivel);
    // A contagem vem de uma subconsulta: funciona também com ONLY_FULL_GROUP_BY.
    $stmt = mysqli_prepare($conn, "SELECT u.id, u.nome, u.sobrenome, u.cpf, u.email, u.nivel, u.ativo, u.criado_em,
            COALESCE(d.total, 0) AS total_denuncias
        FROM usuarios u
        LEFT JOIN (SELECT autor_id, COUNT(*) AS total FROM denuncias GROUP BY autor_id) d
               ON d.autor_id = u.id
        WHERE $where
        ORDER BY {$ordem['sql']}, u.id
        LIMIT ? OFFSET ?");
    $valores[] = $paginacao['limite'];
    $valores[] = $paginacao['offset'];
    mysqli_stmt_bind_param($stmt, $tipos . 'ii', ...$valores);
    mysqli_stmt_execute($stmt);
    return mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
}

function contar_usuarios(mysqli $conn, string $busca, ?string $nivel): int
{
    [$where, $tipos, $valores] = filtro_usuarios($busca, $nivel);
    $stmt = mysqli_prepare($conn, "SELECT COUNT(*) FROM usuarios u WHERE $where");
    mysqli_stmt_bind_param($stmt, $tipos, ...$valores);
    mysqli_stmt_execute($stmt);
    return (int) mysqli_fetch_row(mysqli_stmt_get_result($stmt))[0];
}
