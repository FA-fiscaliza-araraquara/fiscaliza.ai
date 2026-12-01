<?php
// Regras das tabelas de apoio administradas pelo admin: categorias e bairros.

require_once __DIR__ . '/../config/conexao.php';
require_once __DIR__ . '/funcoes.php';

/** Únicas tabelas aceitas pelas funções genéricas abaixo (o nome entra no SQL). */
const TABELAS_CADASTRO = ['categorias', 'bairros'];

/** A tabela pode ser usada pelas funções genéricas? (o nome entra no SQL, por isso a lista fixa) */
function tabela_permitida(string $tabela): bool
{
    return in_array($tabela, TABELAS_CADASTRO, true);
}

/** Texto opcional: limpo, ou null quando vazio. */
function texto_opcional(?string $texto): ?string
{
    $texto = limpar_texto($texto);
    return $texto === '' ? null : $texto;
}

/** Valida nome (2 a 80), descrição (até 255) e ícone (nome do Bootstrap Icons). */
function validar_categoria(array $dados): array
{
    $limpos = [
        'nome'      => limpar_texto($dados['nome'] ?? ''),
        'descricao' => texto_opcional($dados['descricao'] ?? ''),
        'icone'     => texto_opcional($dados['icone'] ?? ''),
    ];
    $erros = [];

    $tamanho = mb_strlen($limpos['nome']);
    if ($tamanho < 2 || $tamanho > 80) {
        $erros['nome'] = 'Informe o nome (2 a 80 caracteres).';
    }
    if ($limpos['descricao'] !== null && mb_strlen($limpos['descricao']) > 255) {
        $erros['descricao'] = 'A descrição pode ter no máximo 255 caracteres.';
    }
    if ($limpos['icone'] !== null && !preg_match('/^[a-z0-9-]{1,40}$/', $limpos['icone'])) {
        $erros['icone'] = 'Ícone inválido. Use o nome do Bootstrap Icons, por exemplo: trash.';
    }
    return ['erros' => $erros, 'limpos' => $limpos];
}

/** Valida nome (2 a 120) e região (até 60). */
function validar_bairro(array $dados): array
{
    $limpos = [
        'nome'   => limpar_texto($dados['nome'] ?? ''),
        'regiao' => texto_opcional($dados['regiao'] ?? ''),
    ];
    $erros = [];

    $tamanho = mb_strlen($limpos['nome']);
    if ($tamanho < 2 || $tamanho > 120) {
        $erros['nome'] = 'Informe o nome (2 a 120 caracteres).';
    }
    if ($limpos['regiao'] !== null && mb_strlen($limpos['regiao']) > 60) {
        $erros['regiao'] = 'A região pode ter no máximo 60 caracteres.';
    }
    return ['erros' => $erros, 'limpos' => $limpos];
}

/** O nome já existe? (a collation do banco ignora maiúsculas e acentos) */
function nome_em_uso(mysqli $conn, string $tabela, string $nome, int $ignorar_id = 0): bool
{
    if (!tabela_permitida($tabela)) {
        return true; // tabela desconhecida: trata como "em uso" para nada ser gravado
    }
    $stmt = preparar($conn, "SELECT 1 FROM $tabela WHERE nome = ? AND id <> ?");
    mysqli_stmt_bind_param($stmt, 'si', $nome, $ignorar_id);
    executar_ou_parar($conn, $stmt);
    return mysqli_fetch_row(resultado($conn, $stmt)) !== null;
}

/** Executa um INSERT/UPDATE; devolve false se o banco recusar por nome duplicado. */
function executar_sem_duplicar(mysqli $conn, mysqli_stmt $stmt): bool
{
    if (executar($stmt)) {
        return true;
    }
    if (mysqli_errno($conn) === ERRO_DUPLICADO) {
        return false;
    }
    falha_banco($conn, 'executar_sem_duplicar');
}

/** Insere (id 0) ou atualiza. Retorna o id, ou 0 se o nome já existir. */
function salvar_categoria(mysqli $conn, array $limpos, int $id = 0): int
{
    if ($id === 0) {
        $stmt = preparar($conn, 'INSERT INTO categorias (nome, descricao, icone) VALUES (?, ?, ?)');
        mysqli_stmt_bind_param($stmt, 'sss', $limpos['nome'], $limpos['descricao'], $limpos['icone']);
    } else {
        $stmt = preparar($conn, 'UPDATE categorias SET nome = ?, descricao = ?, icone = ? WHERE id = ?');
        mysqli_stmt_bind_param($stmt, 'sssi', $limpos['nome'], $limpos['descricao'], $limpos['icone'], $id);
    }
    if (!executar_sem_duplicar($conn, $stmt)) {
        return 0;
    }
    return $id === 0 ? (int) mysqli_insert_id($conn) : $id;
}

function salvar_bairro(mysqli $conn, array $limpos, int $id = 0): int
{
    if ($id === 0) {
        $stmt = preparar($conn, 'INSERT INTO bairros (nome, regiao) VALUES (?, ?)');
        mysqli_stmt_bind_param($stmt, 'ss', $limpos['nome'], $limpos['regiao']);
    } else {
        $stmt = preparar($conn, 'UPDATE bairros SET nome = ?, regiao = ? WHERE id = ?');
        mysqli_stmt_bind_param($stmt, 'ssi', $limpos['nome'], $limpos['regiao'], $id);
    }
    if (!executar_sem_duplicar($conn, $stmt)) {
        return 0;
    }
    return $id === 0 ? (int) mysqli_insert_id($conn) : $id;
}

function buscar_registro(mysqli $conn, string $tabela, int $id): ?array
{
    if (!tabela_permitida($tabela)) {
        return null;
    }
    $stmt = preparar($conn, "SELECT * FROM $tabela WHERE id = ?");
    mysqli_stmt_bind_param($stmt, 'i', $id);
    executar_ou_parar($conn, $stmt);
    return mysqli_fetch_assoc(resultado($conn, $stmt));
}

function buscar_categoria(mysqli $conn, int $id): ?array
{
    return buscar_registro($conn, 'categorias', $id);
}

function buscar_bairro(mysqli $conn, int $id): ?array
{
    return buscar_registro($conn, 'bairros', $id);
}

/** Termo de busca para LIKE, com % e _ escapados. */
function termo_like(string $busca): string
{
    return '%' . addcslashes(limpar_texto($busca), '%_\\') . '%';
}

/** $ordem vem de ordenacao() (lista branca) e $paginacao de paginacao(). */
function listar_categorias(mysqli $conn, string $busca, array $ordem, array $paginacao): array
{
    $termo = termo_like($busca);
    // A contagem vem de uma subconsulta: funciona também com ONLY_FULL_GROUP_BY.
    $stmt = preparar($conn, "SELECT c.*, COALESCE(d.total, 0) AS total_denuncias
        FROM categorias c
        LEFT JOIN (SELECT categoria_id, COUNT(*) AS total FROM denuncias GROUP BY categoria_id) d
               ON d.categoria_id = c.id
        WHERE c.nome LIKE ?
        ORDER BY {$ordem['sql']}, c.id
        LIMIT ? OFFSET ?");
    mysqli_stmt_bind_param($stmt, 'sii', $termo, $paginacao['limite'], $paginacao['offset']);
    executar_ou_parar($conn, $stmt);
    return mysqli_fetch_all(resultado($conn, $stmt), MYSQLI_ASSOC);
}

function contar_categorias(mysqli $conn, string $busca): int
{
    $termo = termo_like($busca);
    $stmt = preparar($conn, 'SELECT COUNT(*) FROM categorias WHERE nome LIKE ?');
    mysqli_stmt_bind_param($stmt, 's', $termo);
    executar_ou_parar($conn, $stmt);
    return (int) mysqli_fetch_row(resultado($conn, $stmt))[0];
}

function listar_bairros(mysqli $conn, string $busca, array $ordem, array $paginacao): array
{
    $termo = termo_like($busca);
    $stmt = preparar($conn, "SELECT b.*, COALESCE(d.total, 0) AS total_denuncias
        FROM bairros b
        LEFT JOIN (SELECT bairro_id, COUNT(*) AS total FROM denuncias GROUP BY bairro_id) d
               ON d.bairro_id = b.id
        WHERE b.nome LIKE ? OR b.regiao LIKE ?
        ORDER BY {$ordem['sql']}, b.id
        LIMIT ? OFFSET ?");
    mysqli_stmt_bind_param($stmt, 'ssii', $termo, $termo, $paginacao['limite'], $paginacao['offset']);
    executar_ou_parar($conn, $stmt);
    return mysqli_fetch_all(resultado($conn, $stmt), MYSQLI_ASSOC);
}

function contar_bairros(mysqli $conn, string $busca): int
{
    $termo = termo_like($busca);
    $stmt = preparar($conn, 'SELECT COUNT(*) FROM bairros WHERE nome LIKE ? OR regiao LIKE ?');
    mysqli_stmt_bind_param($stmt, 'ss', $termo, $termo);
    executar_ou_parar($conn, $stmt);
    return (int) mysqli_fetch_row(resultado($conn, $stmt))[0];
}

/** Ativa o que está inativo e desativa o que está ativo. */
function alternar_ativo(mysqli $conn, string $tabela, int $id): void
{
    if (!tabela_permitida($tabela)) {
        return;
    }
    $stmt = preparar($conn, "UPDATE $tabela SET ativo = 1 - ativo WHERE id = ?");
    mysqli_stmt_bind_param($stmt, 'i', $id);
    executar_ou_parar($conn, $stmt);
}

/** Exclui só se nenhuma denúncia usa o registro. Retorna se excluiu. */
function excluir_registro(mysqli $conn, string $tabela, int $id): bool
{
    if (!tabela_permitida($tabela)) {
        return false;
    }
    $coluna = $tabela === 'categorias' ? 'categoria_id' : 'bairro_id';
    $stmt = preparar($conn, "SELECT 1 FROM denuncias WHERE $coluna = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'i', $id);
    executar_ou_parar($conn, $stmt);
    if (mysqli_fetch_row(resultado($conn, $stmt)) !== null) {
        return false;
    }
    $stmt = preparar($conn, "DELETE FROM $tabela WHERE id = ?");
    mysqli_stmt_bind_param($stmt, 'i', $id);
    if (!executar($stmt)) {
        if (mysqli_errno($conn) === ERRO_EM_USO) { // uma denúncia chegou entre a conferência e o DELETE
            return false;
        }
        falha_banco($conn, 'excluir_registro');
    }
    return mysqli_stmt_affected_rows($stmt) > 0;
}
