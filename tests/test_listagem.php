<?php

require_once __DIR__ . '/../includes/listagem.php';

$colunas = ['nome' => 'u.nome', 'criado' => 'u.criado_em'];

teste('ordenacao_padrao', iguais(['chave' => 'nome', 'sql' => 'u.nome ASC', 'dir' => 'asc'],
    ordenacao($colunas, 'nome', null, null)));

teste('ordenacao_desc', iguais(['chave' => 'criado', 'sql' => 'u.criado_em DESC', 'dir' => 'desc'],
    ordenacao($colunas, 'nome', 'criado', 'desc')));

teste('ordenacao_lista_branca', iguais(['chave' => 'nome', 'sql' => 'u.nome ASC', 'dir' => 'asc'],
    ordenacao($colunas, 'nome', 'nome;DROP TABLE x', 'xyz')));

teste('paginacao_calculo', iguais(['pagina' => 3, 'paginas' => 3, 'offset' => 40, 'limite' => 20],
    paginacao(45, 20, '3')));

teste('paginacao_limites',
    iguais(1, paginacao(45, 20, 0)['pagina'])
    && iguais(1, paginacao(45, 20, -3)['pagina'])
    && iguais(1, paginacao(45, 20, 'abc')['pagina'])
    && iguais(1, paginacao(45, 20, ['x'])['pagina'])
    && iguais(1, paginacao(45, 20, null)['pagina'])
    && iguais(3, paginacao(45, 20, 999)['pagina'])
    && iguais(['pagina' => 1, 'paginas' => 1, 'offset' => 0, 'limite' => 20], paginacao(0, 20, 5)));

$_GET = ['busca' => '"><script>', 'ordem' => 'nome', 'dir' => 'asc', 'pagina' => '2'];
$th = link_ordenar('nome', 'Nome', ordenacao($colunas, 'nome', 'nome', 'asc'));
teste('link_ordenar_escapa', !str_contains($th, '<script>')
    && str_contains($th, 'dir=desc')            // coluna atual: inverte a direção
    && str_contains($th, 'aria-sort="ascending"')
    && !str_contains($th, 'pagina='));          // ao reordenar, volta para a página 1
$_GET = [];

$c2 = ['nome' => 'nome', 'data' => 'publicado_em'];
teste('ordenacao_dir_padrao',
    iguais('nome DESC', ordenacao($c2, 'nome', null, null, 'desc')['sql'])
    && iguais('nome ASC', ordenacao($c2, 'nome', 'nome', 'asc', 'desc')['sql'])
    && iguais('nome DESC', ordenacao($c2, 'nome', 'xyz', 'qualquer', 'desc')['sql'])
    && iguais('publicado_em ASC', ordenacao($c2, 'nome', 'data', null, 'desc')['sql']));
