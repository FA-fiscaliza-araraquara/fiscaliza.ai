<?php
// Peças de tela comuns aos relatórios: topo com o botão Imprimir, campos de
// período, resumo dos filtros ativos e o estado vazio.

require_once __DIR__ . '/relatorios.php';

/** Lê ?de=&ate= da URL e valida (ver periodo_valido). */
function periodo_da_url(): array
{
    return periodo_valido(get_texto('de'), get_texto('ate'));
}

/** Título, descrição e o botão Imprimir. */
function topo_relatorio(string $titulo, string $descricao): string
{
    return '<div class="relatorio-topo">'
        . '<a class="voltar nao-imprimir" href="/fiscaliza/relatorios/index.php"><i class="bi bi-arrow-left" aria-hidden="true"></i> Relatórios</a>'
        . '<div class="relatorio-titulo"><div><h1>' . e($titulo) . '</h1>'
        . '<p class="conta-subtitulo">' . e($descricao) . '</p></div>'
        . '<button type="button" class="btn btn-outline-secondary nao-imprimir" onclick="window.print()">'
        . '<i class="bi bi-printer" aria-hidden="true"></i> Imprimir</button></div>'
        . '<p class="impresso-em">Fiscaliza.ai – emitido em ' . e(date('d/m/Y H:i')) . '</p>'
        . '</div>';
}

/** Campos "De" e "Até" (valores como vieram na URL, para o usuário corrigir). */
function campos_periodo(string $rotulo = 'Período'): string
{
    return '<fieldset class="campos-periodo"><legend class="form-label">' . e($rotulo) . '</legend>'
        . '<div class="d-flex gap-2">'
        . '<label class="visually-hidden" for="de">De</label>'
        . '<input class="form-control" type="date" id="de" name="de" value="' . e(get_texto('de')) . '" aria-label="De">'
        . '<label class="visually-hidden" for="ate">Até</label>'
        . '<input class="form-control" type="date" id="ate" name="ate" value="' . e(get_texto('ate')) . '" aria-label="Até">'
        . '</div></fieldset>';
}

/** Aviso do período (data inválida ou invertida), se houver. */
function aviso_periodo(array $periodo): string
{
    return $periodo['aviso'] !== null
        ? '<div class="alert alert-warning" role="status">' . e($periodo['aviso']) . '</div>'
        : '';
}

/** Descrição do período em texto ("De 01/11/2026 a 30/11/2026", "A partir de ..."), ou ''. */
function texto_periodo(array $periodo): string
{
    $de = $periodo['de'] !== null ? formatar_data($periodo['de']) : null;
    $ate = $periodo['ate'] !== null ? formatar_data($periodo['ate']) : null;
    if ($de && $ate) {
        return "De $de a $ate";
    }
    if ($de) {
        return "A partir de $de";
    }
    return $ate ? "Até $ate" : '';
}

/** Os filtros ativos como etiquetas, para a tela e para a impressão. */
function resumo_filtros(array $partes): string
{
    $ativas = [];
    foreach ($partes as $parte) {
        if ($parte !== '' && $parte !== null) {
            $ativas[] = $parte;
        }
    }
    $partes = $ativas;
    if (!$partes) {
        return '<p class="resumo-filtros">Sem filtros: todos os registros.</p>';
    }
    $html = '<p class="resumo-filtros">Filtros: ';
    foreach ($partes as $parte) {
        $html .= '<span class="etiqueta-filtro">' . e($parte) . '</span>';
    }
    return $html . '</p>';
}

/** Botões Filtrar e Limpar do formulário de filtros. */
function botoes_filtro(string $url_limpar): string
{
    return '<div class="filtros-botoes">'
        . '<button class="btn btn-outline-secondary" type="submit"><i class="bi bi-funnel" aria-hidden="true"></i> Filtrar</button>'
        . '<a class="btn btn-link" href="' . e($url_limpar) . '">Limpar</a></div>';
}

/** Na impressão, avisa qual página está saindo quando o relatório tem várias. */
function pagina_impressa(array $paginacao): string
{
    if ($paginacao['paginas'] <= 1) {
        return '';
    }
    return '<p class="impresso-em">Página ' . (int) $paginacao['pagina'] . ' de ' . (int) $paginacao['paginas']
        . ' (para imprimir outra página, navegue até ela e clique em Imprimir de novo).</p>';
}

function vazio_relatorio(): string
{
    return '<div class="vazio">Nenhum dado para esses filtros.</div>';
}

/** Número inteiro com separador de milhar brasileiro. */
function numero(int|string|null $valor): string
{
    return number_format((int) $valor, 0, ',', '.');
}

/** Float com uma casa e vírgula ("33,3"), ou "—". */
function decimal_ou_traco(?float $valor, string $sufixo = ''): string
{
    return $valor === null ? '—' : number_format($valor, 1, ',', '.') . $sufixo;
}
