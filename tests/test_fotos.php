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
trocar_foto($conn, $id_foto, 1, arquivo_teste('foto.webp'), 'copy');
$trocada = buscar_foto($conn, $id_foto);
salvar_legenda($conn, $id_foto, 1, 'Nova legenda');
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

// O cidadão só exclui a própria denúncia enquanto pendente (conferido no SQL).
$id_ex = denuncia_teste($conn);
$arq_ex = buscar_foto($conn, salvar_foto($conn, $id_ex, arquivo_teste('foto.png'), null, 'copy'))['arquivo'];
$de_outro = excluir_denuncia_pendente($conn, $id_ex, 99);
mysqli_query($conn, "UPDATE denuncias SET status = 'aberta' WHERE id = $id_ex");
$ja_aprovada = excluir_denuncia_pendente($conn, $id_ex, 1);
$ainda_existe = buscar_denuncia($conn, $id_ex) !== null && is_file($pasta_teste . '/' . $arq_ex);
mysqli_query($conn, "UPDATE denuncias SET status = 'pendente' WHERE id = $id_ex");
$do_autor = excluir_denuncia_pendente($conn, $id_ex, 1);
teste('excluir_denuncia_pendente_so_do_autor', $de_outro === false && $ja_aprovada === false && $ainda_existe
    && $do_autor === true
    && iguais(null, buscar_denuncia($conn, $id_ex))
    && !is_file($pasta_teste . '/' . $arq_ex));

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

// ---- Revisão: falhas no meio do caminho não deixam meia denúncia nem arquivo órfão ----

/**
 * Um "mover" que copia o primeiro arquivo e falha no segundo (simula o disco
 * cheio no meio do envio). Zere $GLOBALS['mover_chamadas'] antes de usar.
 */
function mover_falha_no_segundo(string $de, string $para): bool
{
    $GLOBALS['mover_chamadas']++;
    return $GLOBALS['mover_chamadas'] === 1 ? copy($de, $para) : false;
}

$limpos_rev = ['titulo' => 'Tudo ou nada', 'descricao' => 'Descrição de teste comprida', 'endereco' => 'Rua teste',
    'ponto_referencia' => null, 'categoria_id' => 1, 'bairro_id' => 1];
$antes = (int) mysqli_fetch_row(mysqli_query($conn, 'SELECT COUNT(*) FROM denuncias'))[0];
$GLOBALS['mover_chamadas'] = 0;
$id_falhou = criar_denuncia_com_fotos($conn, $limpos_rev, 1, [arquivo_teste('foto.png'), arquivo_teste('foto.jpg')], 'mover_falha_no_segundo');
teste('criar_denuncia_com_fotos_tudo_ou_nada', $id_falhou === 0
    && iguais($antes, (int) mysqli_fetch_row(mysqli_query($conn, 'SELECT COUNT(*) FROM denuncias'))[0])
    && iguais([], glob($pasta_teste . '/*')));

$id_ok = criar_denuncia_com_fotos($conn, $limpos_rev, 1, [arquivo_teste('foto.png'), arquivo_teste('foto.jpg')], 'copy');
teste('criar_denuncia_com_fotos_ok', $id_ok > 0
    && iguais(2, count(fotos_da_denuncia($conn, $id_ok)))
    && iguais(2, count(glob($pasta_teste . '/*')))
    && iguais(1, count(historico_denuncia($conn, $id_ok))));

$GLOBALS['mover_chamadas'] = 0;
$msg_adicionar = adicionar_fotos($conn, $id_ok, 1, [arquivo_teste('foto.webp'), arquivo_teste('foto.png')], 'mover_falha_no_segundo');
teste('adicionar_fotos_tudo_ou_nada', iguais('Não foi possível salvar as fotos. Tente de novo.', $msg_adicionar)
    && iguais(2, count(fotos_da_denuncia($conn, $id_ok)))
    && iguais(2, count(glob($pasta_teste . '/*'))));

// O banco recusa a troca (gatilho de teste): o arquivo novo não pode ficar na pasta.
$foto_troca = fotos_da_denuncia($conn, $id_ok)[0];
mysqli_query($conn, "CREATE TRIGGER recusa_troca BEFORE UPDATE ON fotos FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'troca recusada no teste'");
$msg_troca = trocar_foto($conn, (int) $foto_troca['id'], 1, arquivo_teste('foto.webp'), 'copy');
mysqli_query($conn, 'DROP TRIGGER recusa_troca');
teste('trocar_foto_falha_no_banco_sem_orfao', iguais('Não foi possível trocar a foto. Tente de novo.', $msg_troca)
    && iguais(2, count(glob($pasta_teste . '/*')))
    && is_file($pasta_teste . '/' . $foto_troca['arquivo']));

excluir_denuncia($conn, $id_ok);

// Revisão da etapa 5: enviar, trocar e mudar legenda só na denúncia pendente
// do próprio autor, conferido no banco (com a linha travada) e não só no PHP.
$id_rv = denuncia_teste($conn);
$foto_rv = buscar_foto($conn, salvar_foto($conn, $id_rv, arquivo_teste('foto.png'), 'Legenda original', 'copy'));
$arquivos_antes = glob($pasta_teste . '/*');
$de_outro = adicionar_fotos($conn, $id_rv, 99, [arquivo_teste('foto.jpg')], 'copy');
mysqli_query($conn, "UPDATE denuncias SET status = 'aberta' WHERE id = $id_rv");
$apos_aprovar = adicionar_fotos($conn, $id_rv, 1, [arquivo_teste('foto.jpg')], 'copy');
$troca = trocar_foto($conn, (int) $foto_rv['id'], 1, arquivo_teste('foto.webp'), 'copy');
$legenda = salvar_legenda($conn, (int) $foto_rv['id'], 1, 'Legenda trocada depois');
$foto_depois = buscar_foto($conn, (int) $foto_rv['id']);
$msg_nao_pode = 'Esta denúncia não pode mais ser alterada.';
teste('fotos_so_na_pendente_do_autor', iguais($msg_nao_pode, $de_outro) && iguais($msg_nao_pode, $apos_aprovar)
    && iguais($msg_nao_pode, $troca) && $legenda === false
    && iguais(1, count(fotos_da_denuncia($conn, $id_rv)))
    && iguais($foto_rv['arquivo'], $foto_depois['arquivo'])
    && iguais('Legenda original', $foto_depois['legenda'])
    && iguais($arquivos_antes, glob($pasta_teste . '/*')));
excluir_denuncia($conn, $id_rv);

// Limpeza: pasta temporária e variável de ambiente.
foreach (glob($pasta_teste . '/*') ?: [] as $arquivo_sobrando) {
    unlink($arquivo_sobrando);
}
@rmdir($pasta_teste);
putenv('FISCALIZA_UPLOADS');
