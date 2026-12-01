<?php
// Funções utilitárias gerais: escape de saída, sanitização, validações,
// mensagens flash e redirecionamento.

/** Escapa texto para exibição segura no HTML (prevenção de XSS). */
function e(?string $texto): string
{
    return htmlspecialchars($texto ?? '', ENT_QUOTES, 'UTF-8');
}

/** Remove tags HTML, espaços nas pontas e espaços repetidos. */
function limpar_texto(?string $texto): string
{
    $texto = strip_tags($texto ?? '');
    $texto = preg_replace('/\s+/u', ' ', $texto);
    return trim($texto);
}

/**
 * Como limpar_texto, mas para textos longos: mantém as quebras de linha
 * (no máximo uma linha em branco seguida) e junta espaços repetidos.
 */
function limpar_texto_longo(?string $texto): string
{
    $texto = strip_tags($texto ?? '');
    $texto = str_replace(["\r\n", "\r"], "\n", $texto);
    $texto = preg_replace('/[^\S\n]+/u', ' ', $texto);   // espaços e tabs viram um espaço
    $texto = preg_replace('/ *\n */u', "\n", $texto);     // sem espaços nas pontas das linhas
    $texto = preg_replace('/\n{3,}/u', "\n\n", $texto);
    return trim($texto);
}

function somente_digitos(?string $texto): string
{
    return preg_replace('/\D/', '', $texto ?? '');
}

/** Valida CPF (com ou sem máscara) pelos dígitos verificadores. */
function validar_cpf(?string $cpf): bool
{
    $cpf = somente_digitos($cpf);
    if (strlen($cpf) !== 11 || preg_match('/^(\d)\1{10}$/', $cpf)) {
        return false;
    }
    for ($posicao = 9; $posicao < 11; $posicao++) {
        $soma = 0;
        for ($i = 0; $i < $posicao; $i++) {
            $soma += (int) $cpf[$i] * (($posicao + 1) - $i);
        }
        $digito = ((10 * $soma) % 11) % 10;
        if ((int) $cpf[$posicao] !== $digito) {
            return false;
        }
    }
    return true;
}

/** Converte data do MySQL (Y-m-d ou Y-m-d H:i:s) para d/m/Y [H:i]. */
function formatar_data(?string $data_mysql, bool $com_hora = false): string
{
    if ($data_mysql === null || $data_mysql === '') {
        return '';
    }
    $timestamp = strtotime($data_mysql);
    if ($timestamp === false || str_starts_with($data_mysql, '0000')) {
        return ''; // data inválida ou "zerada" do MySQL
    }
    return date($com_hora ? 'd/m/Y H:i' : 'd/m/Y', $timestamp);
}

/** Guarda uma mensagem para exibir na próxima página ($tipo = classe de alerta do Bootstrap). */
function flash_definir(string $tipo, string $mensagem): void
{
    $_SESSION['flash'][] = ['tipo' => $tipo, 'mensagem' => $mensagem];
}

/** Retorna as mensagens guardadas e as apaga. */
function flash_obter(): array
{
    $mensagens = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $mensagens;
}

function redirecionar(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/** Item de menu com destaque quando é a página atual. */
function link_menu(string $url, string $icone, string $texto, string $pagina_atual): string
{
    $ativo = ($pagina_atual === $url);
    return '<li class="nav-item"><a class="nav-link' . ($ativo ? ' active' : '') . '"'
        . ($ativo ? ' aria-current="page"' : '') . ' href="' . e($url) . '">'
        . '<i class="bi bi-' . e($icone) . '" aria-hidden="true"></i> ' . e($texto) . '</a></li>';
}

/** Lê um campo de texto do POST; qualquer coisa que não seja string vira ''. */
function post_texto(string $campo): string
{
    $valor = $_POST[$campo] ?? '';
    return is_string($valor) ? $valor : '';
}

/** Lê um parâmetro de texto da URL; qualquer coisa que não seja string vira ''. */
function get_texto(string $campo): string
{
    $valor = $_GET[$campo] ?? '';
    return is_string($valor) ? $valor : '';
}

/**
 * Endereço de um arquivo de assets/ (CSS, JS) com a data da última mudança
 * (?v=...): quando o arquivo muda, o navegador baixa a versão nova em vez de
 * usar a antiga guardada no cache.
 */
function endereco_asset(string $caminho): string
{
    $arquivo = __DIR__ . '/../assets/' . $caminho;
    $versao = is_file($arquivo) ? '?v=' . filemtime($arquivo) : '';
    return '/fiscaliza/assets/' . $caminho . $versao;
}

/** Classe e mensagem de erro do Bootstrap para um campo de formulário. */
function classe_erro(array $erros, string $campo): string
{
    return isset($erros[$campo]) ? ' is-invalid' : '';
}

function mensagem_erro(array $erros, string $campo): string
{
    return isset($erros[$campo])
        ? '<div class="invalid-feedback" id="erro-' . e($campo) . '">' . e($erros[$campo]) . '</div>'
        : '';
}

/**
 * Campo de senha com o botão "Mostrar" (o JavaScript do rodapé troca para texto
 * e de volta). A mensagem de erro fica dentro do bloco, logo abaixo do campo.
 * $ajuda_id: id de um texto de ajuda que o leitor de tela deve ler junto.
 */
function campo_senha(string $nome, string $autocomplete, array $erros = [], bool $obrigatorio = true,
                     ?string $ajuda_id = null): string
{
    $descricao = [];
    if (isset($erros[$nome])) {
        $descricao[] = 'erro-' . $nome;
    }
    if ($ajuda_id !== null) {
        $descricao[] = $ajuda_id;
    }
    $id = e($nome);
    return '<div class="campo-senha">'
        . '<input class="form-control' . classe_erro($erros, $nome) . '" type="password" id="' . $id . '" name="' . $id . '"'
        . ' autocomplete="' . e($autocomplete) . '"'
        . ($obrigatorio ? ' required' : '')
        . (isset($erros[$nome]) ? ' aria-invalid="true"' : '')
        . ($descricao ? ' aria-describedby="' . e(implode(' ', $descricao)) . '"' : '') . '>'
        . '<button type="button" class="botao-mostrar" data-mostrar-senha="' . $id . '" aria-controls="' . $id . '"'
        . ' aria-label="Mostrar senha"><i class="bi bi-eye" aria-hidden="true"></i> <span>Mostrar</span></button>'
        . mensagem_erro($erros, $nome)
        . '</div>';
}
