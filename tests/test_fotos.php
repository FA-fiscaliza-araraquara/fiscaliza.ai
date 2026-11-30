<?php
// Regras das fotos. As fotos vão para uma pasta temporária (FISCALIZA_UPLOADS),
// que é apagada no fim, junto com as denúncias criadas aqui.

$pasta_teste = sys_get_temp_dir() . '/fiscaliza_fotos_teste_' . getmypid();
@mkdir($pasta_teste);
putenv('FISCALIZA_UPLOADS=' . $pasta_teste);

require_once __DIR__ . '/../includes/fotos.php';

$conn = db_conectar();
$fixtures = __DIR__ . '/fixtures';

/** Simula um item de $_FILES apontando para uma fixture. */
function arquivo_teste(string $fixture, ?string $nome = null, int $erro = UPLOAD_ERR_OK): array
{
    $caminho = __DIR__ . '/fixtures/' . $fixture;
    return ['name' => $nome ?? $fixture, 'tmp_name' => $caminho, 'size' => filesize($caminho), 'error' => $erro];
}

/** Cria uma denúncia direto no banco (autor = admin, id 1). */
function denuncia_teste(mysqli $conn, string $status = 'pendente'): int
{
    mysqli_query($conn, "INSERT INTO denuncias (titulo, descricao, endereco, categoria_id, bairro_id, autor_id, status)
        VALUES ('Foto teste', 'Descrição de teste', 'Rua teste', 1, 1, 1, '$status')");
    return (int) mysqli_insert_id($conn);
}

$files = ['name' => ['a.png', '', 'b.jpg'], 'type' => ['', '', ''], 'tmp_name' => ['/t/a', '', '/t/b'],
    'error' => [UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE, UPLOAD_ERR_OK], 'size' => [10, 0, 20]];
$lista = arquivos_enviados($files);
teste('arquivos_enviados_normaliza', iguais(2, count($lista))
    && iguais(['name' => 'b.jpg', 'tmp_name' => '/t/b', 'size' => 20, 'error' => UPLOAD_ERR_OK], $lista[1])
    && iguais([], arquivos_enviados(null))
    && iguais([], arquivos_enviados('texto'))
    && iguais([], arquivos_enviados(['name' => 'x'])));

teste('validar_foto_aceita_tipos', iguais(null, validar_foto(arquivo_teste('foto.png')))
    && iguais(null, validar_foto(arquivo_teste('foto.jpg')))
    && iguais(null, validar_foto(arquivo_teste('foto.webp'))));

teste('validar_foto_recusa_disfarce',
    iguais('A foto falsa.jpg não é JPG, PNG ou WEBP.', validar_foto(arquivo_teste('falsa.jpg'))));

$grande = arquivo_teste('foto.png', 'grande.png');
$grande['size'] = 2 * 1024 * 1024 + 1;
teste('validar_foto_tamanho_e_erro',
    iguais('A foto grande.png passa de 2 MB.', validar_foto($grande))
    && iguais('A foto x.png passa de 2 MB.', validar_foto(arquivo_teste('foto.png', 'x.png', UPLOAD_ERR_INI_SIZE)))
    && iguais('Não foi possível receber a foto x.png. Tente de novo.', validar_foto(arquivo_teste('foto.png', 'x.png', UPLOAD_ERR_PARTIAL))));

teste('validar_fotos_limite',
    in_array('Cada denúncia pode ter no máximo 5 fotos.',
        validar_fotos([arquivo_teste('foto.png'), arquivo_teste('foto.jpg')], 4), true)
    && iguais([], validar_fotos([arquivo_teste('foto.png')], 4))
    && iguais(['A foto falsa.jpg não é JPG, PNG ou WEBP.'], validar_fotos([arquivo_teste('falsa.jpg')], 0)));

teste('envio_grande_demais',
    envio_grande_demais(['REQUEST_METHOD' => 'POST', 'CONTENT_LENGTH' => (string) (50 * 1024 * 1024)], [])
    && !envio_grande_demais(['REQUEST_METHOD' => 'POST', 'CONTENT_LENGTH' => (string) (50 * 1024 * 1024)], ['csrf' => 'x'])
    && !envio_grande_demais(['REQUEST_METHOD' => 'GET'], []));

$id_den = denuncia_teste($conn);
$id_foto = salvar_foto($conn, $id_den, arquivo_teste('foto.png', 'minha foto.png'), 'Vista da rua', 'copy');
$foto = buscar_foto($conn, $id_foto);
teste('salvar_foto_nome_aleatorio', $id_foto > 0
    && (bool) preg_match('/^[0-9a-f]{32}\.png$/', $foto['arquivo'])
    && is_file($pasta_teste . '/' . $foto['arquivo'])
    && iguais('minha foto.png', $foto['nome_original'])
    && iguais('image/png', $foto['tipo_mime'])
    && iguais(filesize($fixtures . '/foto.png'), (int) $foto['tamanho_bytes'])
    && iguais('Vista da rua', $foto['legenda'])
    && iguais('pendente', $foto['status'])
    && iguais(1, (int) $foto['autor_id'])
    && iguais(1, count(fotos_da_denuncia($conn, $id_den))));

$antigo = $foto['arquivo'];
trocar_foto($conn, $id_foto, arquivo_teste('foto.webp'), 'copy');
$trocada = buscar_foto($conn, $id_foto);
salvar_legenda($conn, $id_foto, 'Nova legenda');
teste('trocar_foto_apaga_antigo', !is_file($pasta_teste . '/' . $antigo)
    && is_file($pasta_teste . '/' . $trocada['arquivo'])
    && str_ends_with($trocada['arquivo'], '.webp')
    && iguais('image/webp', $trocada['tipo_mime'])
    && iguais('Nova legenda', buscar_foto($conn, $id_foto)['legenda']));

$arquivo_removido = $trocada['arquivo'];
remover_foto($conn, $id_foto);
teste('remover_foto_apaga_arquivo', !is_file($pasta_teste . '/' . $arquivo_removido)
    && iguais(null, buscar_foto($conn, $id_foto)));

$f1 = buscar_foto($conn, salvar_foto($conn, $id_den, arquivo_teste('foto.png'), null, 'copy'))['arquivo'];
$f2 = buscar_foto($conn, salvar_foto($conn, $id_den, arquivo_teste('foto.jpg'), null, 'copy'))['arquivo'];
excluir_denuncia($conn, $id_den);
teste('excluir_denuncia_apaga_fotos', !is_file($pasta_teste . '/' . $f1) && !is_file($pasta_teste . '/' . $f2)
    && iguais(null, buscar_denuncia($conn, $id_den))
    && iguais([], fotos_da_denuncia($conn, $id_den)));

$autor = ['id' => 1, 'nivel' => 'cidadao'];
$outro = ['id' => 99, 'nivel' => 'cidadao'];
$agente = ['id' => 98, 'nivel' => 'agente'];
$pendente = ['status' => 'pendente', 'autor_id' => 1];
$aberta = ['status' => 'aberta', 'autor_id' => 1];
teste('pode_gerenciar_fotos',
    pode_gerenciar_fotos($pendente, $autor) && !pode_gerenciar_fotos($aberta, $autor)
    && !pode_gerenciar_fotos($pendente, $outro) && !pode_gerenciar_fotos($pendente, $agente)
    && pode_remover_foto($pendente, $autor) && !pode_remover_foto($aberta, $autor)
    && pode_remover_foto($aberta, $agente) && !pode_remover_foto($pendente, $outro)
    && !pode_remover_foto($pendente, null));

// Limpeza: pasta temporária e variável de ambiente.
array_map('unlink', glob($pasta_teste . '/*') ?: []);
@rmdir($pasta_teste);
putenv('FISCALIZA_UPLOADS');
