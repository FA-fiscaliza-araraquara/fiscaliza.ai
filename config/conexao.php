<?php
// Configuração e conexão com o banco de dados (MySQL/MariaDB via mysqli procedural).
// Ajuste as constantes abaixo se o seu MySQL tiver outro usuário ou senha.
//
// Tratamento de erros 100% procedural: o mysqli não lança exceções
// (MYSQLI_REPORT_OFF); cada função confere o valor de retorno e usa
// mysqli_errno()/mysqli_error() para saber o que aconteceu.

define('DB_HOST', 'localhost');
define('DB_USUARIO', 'root');
define('DB_SENHA', '');
define('DB_NOME', getenv('FISCALIZA_DB') ?: 'fiscaliza');

// Códigos de erro do MySQL que o sistema trata (os demais mostram a página de erro).
define('ERRO_DUPLICADO', 1062);   // chave única repetida (e-mail, CPF, nome)
define('ERRO_EM_USO', 1451);      // registro ainda usado por outra tabela

// Horário de Brasília para todas as datas do sistema (o php.ini do XAMPP pode vir
// com outro fuso, o que mudaria o "hoje" usado na regra dos 16 anos).
date_default_timezone_set('America/Sao_Paulo');

mysqli_report(MYSQLI_REPORT_OFF);

/** Mostra a página amigável de erro do banco e encerra (sem detalhes técnicos na tela). */
function mostrar_erro_banco(): never
{
    $pagina_erro = __DIR__ . '/../includes/erro_banco.php';
    if (is_file($pagina_erro)) {
        require $pagina_erro;
    } else {
        if (!headers_sent()) {
            http_response_code(503);
        }
        echo 'Não foi possível conectar ao banco de dados.';
    }
    exit;
}

/**
 * Erro inesperado do banco: registra o detalhe no log do PHP e mostra a página
 * amigável. Se havia uma transação aberta, o MySQL a desfaz ao fechar a conexão.
 */
function falha_banco(mysqli $conn, string $onde): never
{
    error_log('Fiscaliza.ai – erro de banco em ' . $onde . ': ' . mysqli_errno($conn) . ' ' . mysqli_error($conn));
    mostrar_erro_banco();
}

/** Abre a conexão uma vez por requisição e devolve sempre a mesma. */
function db_conectar(): mysqli
{
    static $conn = null;
    if ($conn !== null) {
        return $conn;
    }
    $conexao = @mysqli_connect(DB_HOST, DB_USUARIO, DB_SENHA, DB_NOME); // @: o aviso vai para o log abaixo
    if ($conexao === false) {
        error_log('Fiscaliza.ai – falha ao conectar: ' . mysqli_connect_errno() . ' ' . mysqli_connect_error());
        mostrar_erro_banco();
    }
    if (!mysqli_set_charset($conexao, 'utf8mb4')) {
        falha_banco($conexao, 'mysqli_set_charset');
    }
    $conn = $conexao;
    return $conn;
}

/** mysqli_prepare que nunca devolve false: se o SQL não puder ser preparado, mostra a página de erro. */
function preparar(mysqli $conn, string $sql): mysqli_stmt
{
    $stmt = mysqli_prepare($conn, $sql);
    if ($stmt === false) {
        falha_banco($conn, 'preparar');
    }
    return $stmt;
}

/**
 * Executa e devolve se deu certo. Usado quando o erro faz parte da regra
 * (ex.: e-mail duplicado): quem chama confere mysqli_errno($conn).
 */
function executar(mysqli_stmt $stmt): bool
{
    return mysqli_stmt_execute($stmt);
}

/** Executa; qualquer erro mostra a página de erro do banco. */
function executar_ou_parar(mysqli $conn, mysqli_stmt $stmt): void
{
    if (!mysqli_stmt_execute($stmt)) {
        falha_banco($conn, 'executar');
    }
}

/** Resultado de um SELECT preparado e já executado. */
function resultado(mysqli $conn, mysqli_stmt $stmt): mysqli_result
{
    $resultado = mysqli_stmt_get_result($stmt);
    if ($resultado === false) {
        falha_banco($conn, 'resultado');
    }
    return $resultado;
}

/** Abre uma transação (tudo o que vier depois só vale com confirmar_transacao). */
function iniciar_transacao(mysqli $conn): void
{
    if (!mysqli_begin_transaction($conn)) {
        falha_banco($conn, 'iniciar_transacao');
    }
}

/** Grava de vez tudo o que foi feito desde iniciar_transacao. */
function confirmar_transacao(mysqli $conn): void
{
    if (!mysqli_commit($conn)) {
        falha_banco($conn, 'confirmar_transacao');
    }
}

/** mysqli_query para SQL fixo (sem nenhum dado vindo do usuário); erro mostra a página de erro. */
function consultar_ou_parar(mysqli $conn, string $sql): mysqli_result|bool
{
    $resultado = mysqli_query($conn, $sql);
    if ($resultado === false) {
        falha_banco($conn, 'consultar');
    }
    return $resultado;
}
