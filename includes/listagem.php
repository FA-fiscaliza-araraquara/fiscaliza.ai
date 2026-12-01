<?php
// Listas com busca, ordenação e paginação. A coluna e a direção da ordenação
// nunca vão direto da URL para o SQL: só valem as da lista branca $colunas.

require_once __DIR__ . '/funcoes.php';

/**
 * $colunas: [chave da URL => expressão SQL], por exemplo ['nome' => 'u.nome'].
 * $dir_padrao: direção usada na coluna padrão quando nenhuma direção válida foi pedida.
 * Retorna ['chave' => ..., 'sql' => 'u.nome ASC', 'dir' => 'asc'|'desc'].
 */
function ordenacao(array $colunas, string $padrao, mixed $pedida, mixed $direcao, string $dir_padrao = 'asc'): array
{
    $chave = (is_string($pedida) && isset($colunas[$pedida])) ? $pedida : $padrao;
    if ($chave === $pedida && ($direcao === 'asc' || $direcao === 'desc')) {
        $dir = $direcao;
    } elseif ($chave === $padrao) {
        $dir = $dir_padrao === 'desc' ? 'desc' : 'asc';
    } else {
        $dir = 'asc';
    }
    return ['chave' => $chave, 'sql' => $colunas[$chave] . ' ' . strtoupper($dir), 'dir' => $dir];
}

/** Calcula a página atual (sempre entre 1 e o total de páginas) e o OFFSET/LIMIT. */
function paginacao(int $total, int $por_pagina, mixed $pedida): array
{
    $paginas = max(1, (int) ceil($total / $por_pagina));
    $pagina = (is_string($pedida) || is_int($pedida)) ? (int) $pedida : 1;
    $pagina = min(max($pagina, 1), $paginas);
    return [
        'pagina'  => $pagina,
        'paginas' => $paginas,
        'offset'  => ($pagina - 1) * $por_pagina,
        'limite'  => $por_pagina,
    ];
}

/** URL da página atual trocando alguns parâmetros (null remove o parâmetro). */
function url_com(array $trocas): string
{
    $parametros = [];
    foreach (array_merge($_GET, $trocas) as $nome => $valor) {
        if ($valor !== null && !is_array($valor)) { // null remove; listas vindas da URL são ignoradas
            $parametros[$nome] = $valor;
        }
    }
    $caminho = strtok($_SERVER['REQUEST_URI'] ?? '', '?') ?: '';
    return $caminho . ($parametros ? '?' . http_build_query($parametros) : '');
}

/** Cabeçalho <th> clicável: ordena pela coluna e inverte a direção se ela já é a atual. */
function link_ordenar(string $chave, string $rotulo, array $ordem_atual): string
{
    $atual = ($ordem_atual['chave'] === $chave);
    $nova_dir = ($atual && $ordem_atual['dir'] === 'asc') ? 'desc' : 'asc';
    $url = url_com(['ordem' => $chave, 'dir' => $nova_dir, 'pagina' => null]);

    $aria = '';
    $seta = '';
    if ($atual) {
        $aria = ' aria-sort="' . ($ordem_atual['dir'] === 'asc' ? 'ascending' : 'descending') . '"';
        $seta = ' <i class="bi bi-arrow-' . ($ordem_atual['dir'] === 'asc' ? 'up' : 'down') . '" aria-hidden="true"></i>';
    }
    return '<th scope="col"' . $aria . '><a class="link-ordenar" href="' . e($url) . '">'
        . e($rotulo) . $seta . '</a></th>';
}

/** Um item (link) da navegação de páginas. */
function item_paginacao(int $pagina, string $texto, bool $ativo = false, bool $desabilitado = false): string
{
    $classe = 'page-item' . ($ativo ? ' active' : '') . ($desabilitado ? ' disabled' : '');
    $aria = $ativo ? ' aria-current="page"' : '';
    return '<li class="' . $classe . '"><a class="page-link" href="' . e(url_com(['pagina' => $pagina])) . '"'
        . $aria . '>' . e($texto) . '</a></li>';
}

/** Navegação de páginas do Bootstrap (vazia quando só há uma página). */
function html_paginacao(array $paginacao): string
{
    if ($paginacao['paginas'] <= 1) {
        return '';
    }
    $atual = $paginacao['pagina'];
    $html = item_paginacao($atual - 1, 'Anterior', false, $atual === 1);
    for ($p = 1; $p <= $paginacao['paginas']; $p++) {
        // Mostra a primeira, a última e duas de cada lado da atual.
        if ($p === 1 || $p === $paginacao['paginas'] || abs($p - $atual) <= 2) {
            $html .= item_paginacao($p, (string) $p, $p === $atual);
        } elseif (abs($p - $atual) === 3) {
            $html .= '<li class="page-item disabled"><span class="page-link">…</span></li>';
        }
    }
    $html .= item_paginacao($atual + 1, 'Próxima', false, $atual === $paginacao['paginas']);
    return '<nav aria-label="Páginas"><ul class="pagination justify-content-center">' . $html . '</ul></nav>';
}
