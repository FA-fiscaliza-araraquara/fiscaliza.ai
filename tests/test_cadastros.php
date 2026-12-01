<?php
// Regras de categorias e bairros (administração). Tudo o que estes testes
// criam é apagado no fim, porque test_denuncias.php espera o banco sem denúncias.

require_once __DIR__ . '/../includes/cadastros.php';
require_once __DIR__ . '/../includes/listagem.php';

$conn = db_conectar();

$r = validar_categoria(['nome' => '  Fio  solto ', 'descricao' => '<b>Fiação</b> caída', 'icone' => 'lightning']);
teste('validar_categoria_ok', iguais([], $r['erros'])
    && iguais(['nome' => 'Fio solto', 'descricao' => 'Fiação caída', 'icone' => 'lightning'], $r['limpos']));

$r = validar_categoria(['nome' => 'A', 'descricao' => str_repeat('x', 256), 'icone' => 'Bi Trash!']);
teste('validar_categoria_erros',
    iguais('Informe o nome (2 a 80 caracteres).', $r['erros']['nome'] ?? null)
    && iguais('A descrição pode ter no máximo 255 caracteres.', $r['erros']['descricao'] ?? null)
    && iguais('Ícone inválido. Use o nome do Bootstrap Icons, por exemplo: trash.', $r['erros']['icone'] ?? null));

teste('validar_categoria_opcionais_vazios', iguais(['nome' => 'Fio solto', 'descricao' => null, 'icone' => null],
    validar_categoria(['nome' => 'Fio solto', 'descricao' => ' ', 'icone' => ''])['limpos']));

$r = validar_bairro(['nome' => 'A', 'regiao' => str_repeat('x', 61)]);
teste('validar_bairro_erros',
    iguais('Informe o nome (2 a 120 caracteres).', $r['erros']['nome'] ?? null)
    && iguais('A região pode ter no máximo 60 caracteres.', $r['erros']['regiao'] ?? null));

$id_buraco = (int) mysqli_fetch_row(mysqli_query($conn, "SELECT id FROM categorias WHERE nome = 'Buraco na via'"))[0];
teste('nome_em_uso_ignora_maiusculas_e_proprio_id',
    nome_em_uso($conn, 'categorias', 'BURACO NA VIA')
    && !nome_em_uso($conn, 'categorias', 'Buraco na via', $id_buraco)
    && !nome_em_uso($conn, 'categorias', 'Categoria que não existe'));

// Tabela fora da lista fixa: nada é consultado nem gravado.
teste('nome_em_uso_tabela_invalida', !tabela_permitida('usuarios')
    && nome_em_uso($conn, 'usuarios', 'x') === true
    && buscar_registro($conn, 'usuarios', 1) === null
    && excluir_registro($conn, 'usuarios', 1) === false);

$id_cat = salvar_categoria($conn, ['nome' => 'Teste categoria', 'descricao' => null, 'icone' => 'bug']);
salvar_categoria($conn, ['nome' => 'Teste categoria 2', 'descricao' => 'Editada', 'icone' => null], $id_cat);
$cat = buscar_categoria($conn, $id_cat);
teste('salvar_e_editar_categoria', $id_cat > 0
    && iguais('Teste categoria 2', $cat['nome'] ?? null)
    && iguais('Editada', $cat['descricao'] ?? null)
    && $cat !== null && iguais(null, $cat['icone'])
    && iguais(null, buscar_categoria($conn, 999999)));

$id_bai = salvar_bairro($conn, ['nome' => 'Bairro teste', 'regiao' => null]);
salvar_bairro($conn, ['nome' => 'Bairro teste 2', 'regiao' => 'Centro'], $id_bai);
$bai = buscar_bairro($conn, $id_bai);
teste('salvar_e_editar_bairro', $id_bai > 0
    && iguais('Bairro teste 2', $bai['nome'] ?? null)
    && iguais('Centro', $bai['regiao'] ?? null));

$ordem = ordenacao(['nome' => 'b.nome'], 'nome', 'nome', 'desc');
$lista = listar_bairros($conn, 'vila', $ordem, paginacao(1000, 1000, 1));
$nomes = array_column($lista, 'nome');
$todos_tem_vila = $lista !== [];
foreach ($lista as $l) {
    if (mb_stripos($l['nome'], 'vila') === false && mb_stripos($l['regiao'] ?? '', 'vila') === false) {
        $todos_tem_vila = false;
    }
}
teste('listar_bairros_busca_e_ordem', $todos_tem_vila
    && iguais(count($lista), contar_bairros($conn, 'vila'))
    && mb_strtolower($nomes[0]) >= mb_strtolower(end($nomes))
    && array_key_exists('total_denuncias', $lista[0]));

teste('contar_categorias_sem_busca', iguais(22, contar_categorias($conn, '')));

alternar_ativo($conn, 'categorias', $id_cat);
$desativada = (int) buscar_categoria($conn, $id_cat)['ativo'];
alternar_ativo($conn, 'categorias', $id_cat);
teste('alternar_ativo_inverte', iguais(0, $desativada) && iguais(1, (int) buscar_categoria($conn, $id_cat)['ativo']));

// Uma denúncia usando a categoria e o bairro de teste.
mysqli_query($conn, "INSERT INTO denuncias (titulo, descricao, endereco, categoria_id, bairro_id, autor_id)
    VALUES ('Em uso', 'Teste', 'Rua teste', $id_cat, $id_bai, 1)");
$id_den = mysqli_insert_id($conn);

teste('excluir_categoria_em_uso', iguais(false, excluir_registro($conn, 'categorias', $id_cat))
    && buscar_categoria($conn, $id_cat) !== null
    && iguais(1, (int) (listar_categorias($conn, 'Teste categoria 2', ordenacao(['nome' => 'c.nome'], 'nome', null, null), paginacao(1, 20, 1))[0]['total_denuncias'] ?? 0)));
teste('excluir_bairro_em_uso', iguais(false, excluir_registro($conn, 'bairros', $id_bai))
    && buscar_bairro($conn, $id_bai) !== null);

mysqli_query($conn, "DELETE FROM denuncias WHERE id = $id_den");
teste('excluir_sem_denuncias', excluir_registro($conn, 'categorias', $id_cat)
    && excluir_registro($conn, 'bairros', $id_bai)
    && buscar_categoria($conn, $id_cat) === null
    && buscar_bairro($conn, $id_bai) === null);
