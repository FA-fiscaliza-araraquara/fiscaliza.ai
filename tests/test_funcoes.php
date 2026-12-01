<?php

require_once __DIR__ . '/../includes/funcoes.php';

teste('e_escapa_html', iguais('&lt;script&gt;&quot;x&quot;&#039;', e('<script>"x"\''))
    && iguais('', e(null)));

teste('limpar_texto_remove_tags_e_espacos', iguais('Poste apagado', limpar_texto("  <b>Poste</b>   apagado \n")));

teste('somente_digitos', iguais('52998224725', somente_digitos('529.982.247-25')));

teste('cpf_valido', validar_cpf('52998224725') && validar_cpf('529.982.247-25'));

teste('cpf_invalido', !validar_cpf('52998224724') && !validar_cpf('11111111111')
    && !validar_cpf('123') && !validar_cpf('') && !validar_cpf(null));

teste('formatar_data', iguais('26/11/2026 14:05', formatar_data('2026-11-26 14:05:00', true))
    && iguais('26/11/2026', formatar_data('2026-11-26'))
    && iguais('', formatar_data(null)));

$_SESSION = [];
flash_definir('success', 'Salvo');
teste('flash_ida_e_volta', iguais([['tipo' => 'success', 'mensagem' => 'Salvo']], flash_obter())
    && iguais([], flash_obter()));

$_GET = ['busca' => 'vila', 'lista' => ['x']];
teste('get_texto', iguais('vila', get_texto('busca')) && iguais('', get_texto('lista')) && iguais('', get_texto('nada')));
$_GET = [];

teste('formatar_data_invalida', iguais('', formatar_data('abc'))
    && iguais('', formatar_data('0000-00-00'))
    && iguais('', formatar_data('0000-00-00 00:00:00', true)));

// Campo de senha com o botão "Mostrar" (entrar, criar conta e formulário do admin).
$html_senha = campo_senha('senha', 'current-password');
teste('campo_senha_com_botao_mostrar', str_contains($html_senha, 'type="password" id="senha" name="senha"')
    && str_contains($html_senha, 'autocomplete="current-password"')
    && str_contains($html_senha, ' required')
    && str_contains($html_senha, '<button type="button"')
    && str_contains($html_senha, 'data-mostrar-senha="senha"')
    && str_contains($html_senha, 'aria-controls="senha"')
    && str_contains($html_senha, 'aria-label="Mostrar senha"')
    && str_contains($html_senha, '>Mostrar</span>')
    && !str_contains($html_senha, 'is-invalid')
    && !str_contains($html_senha, 'aria-describedby'));

$html_senha = campo_senha('confirmacao', 'new-password', ['confirmacao' => 'As senhas <não> conferem.'], false, 'ajuda-senha');
teste('campo_senha_com_erro_e_ajuda', str_contains($html_senha, 'class="form-control is-invalid"')
    && str_contains($html_senha, 'aria-invalid="true"')
    && str_contains($html_senha, 'aria-describedby="erro-confirmacao ajuda-senha"')
    && str_contains($html_senha, 'id="erro-confirmacao">As senhas &lt;não&gt; conferem.</div>')
    && !str_contains($html_senha, ' required'));

// Endereço de CSS/JS com a data do arquivo: depois de uma atualização o navegador baixa de novo.
teste('endereco_asset_com_versao', preg_match('#^/fiscaliza/assets/css/estilo\.css\?v=\d+$#', endereco_asset('css/estilo.css')) === 1
    && iguais('/fiscaliza/assets/js/nao-existe.js', endereco_asset('js/nao-existe.js')));
