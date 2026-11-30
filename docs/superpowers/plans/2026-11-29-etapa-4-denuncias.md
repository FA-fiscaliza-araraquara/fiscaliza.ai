# Etapa 4 – Denúncias e fotos: plano de implementação

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Objetivo:** o cidadão registra denúncias com até 5 fotos, edita ou exclui enquanto estão pendentes e acompanha tudo em "Minhas denúncias". Qualquer pessoa vê as denúncias publicadas, numa lista com filtros e numa página de detalhe com galeria de fotos e histórico.

**Arquitetura:** a regra de negócio fica em `includes/denuncias.php` (dados e permissões) e `includes/fotos.php` (upload, troca, legenda e remoção). As páginas de `denuncias/` só leem o formulário, conferem a permissão com essas funções e exibem o resultado. A pasta das fotos pode ser trocada por variável de ambiente nos testes, como já é feito com o banco.

**Tecnologias:** PHP 8.2 procedural, `mysqli`, extensão `fileinfo` (`finfo`), Bootstrap 5.3, executor `tests/run.php`.

**Especificação:** `docs/Relatorio_Fiscaliza.ai.docx`, seções 3.1 (permissões), 3.2 (ciclo de vida), 3.3 (gerenciamento de imagens, Tabela 5) e 4.4 (o cidadão só edita se for o autor e a denúncia estiver pendente); tabelas `denuncias`, `fotos` e `historico` de `database/fiscaliza.sql`.

## Restrições globais

- Todas as restrições das etapas anteriores continuam valendo: PHP procedural, `mysqli_prepare`, `e()` em toda saída, CSRF em todo `POST`, acesso conferido antes do `cabecalho.php`, ordenação só por lista branca.
- **Permissão conferida no servidor e na consulta**, nunca só escondendo botões: editar e excluir exigem `autor_id = usuário logado` e `status = 'pendente'`.
- Denúncia `pendente` ou `rejeitada` que o usuário não pode ver responde igual a uma inexistente ("Denúncia não encontrada."), para não revelar que ela existe.
- **Fotos** (Tabela 5 do relatório): JPG, PNG ou WEBP conferidos pelo **conteúdo** com `finfo` (nunca pela extensão nem pelo tipo enviado pelo navegador), até **2 MB** cada, até **5 por denúncia**, nome no servidor `bin2hex(random_bytes(16))` + extensão do tipo real, guardadas em `uploads/denuncias/`. Arquivo trocado ou removido é apagado do disco.
- Os comandos `git` de cada tarefa são executados pelo Bruno.

## Regras de negócio (textos exatos)

**Campos da denúncia**

| Campo | Regra | Mensagem |
|---|---|---|
| titulo | `limpar_texto`, 5 a 120 caracteres | "Informe um título (5 a 120 caracteres)." |
| descricao | `limpar_texto_longo` (mantém as quebras de linha), 20 a 2000 | "Descreva o problema (20 a 2000 caracteres)." |
| endereco | `limpar_texto`, 5 a 200 | "Informe o endereço (5 a 200 caracteres)." |
| ponto_referencia | `limpar_texto`, opcional, até 200 | "O ponto de referência pode ter no máximo 200 caracteres." |
| categoria_id | categoria **ativa** (na edição, a categoria atual também vale, mesmo se desativada depois) | "Escolha uma categoria." |
| bairro_id | bairro **ativo** (mesma exceção na edição) | "Escolha um bairro." |

**Fotos**

| Situação | Mensagem |
|---|---|
| Arquivo maior que 2 MB (ou recusado pelo PHP por tamanho) | "A foto {nome} passa de 2 MB." |
| Conteúdo não é JPG, PNG nem WEBP | "A foto {nome} não é JPG, PNG ou WEBP." |
| Outro erro de envio | "Não foi possível receber a foto {nome}. Tente de novo." |
| Fotos existentes + novas > 5 | "Cada denúncia pode ter no máximo 5 fotos." |
| Legenda acima de 150 caracteres | "A legenda pode ter no máximo 150 caracteres." |
| Envio inteiro maior que o limite do PHP (`post_max_size`, o `$_POST` chega vazio) | "Os arquivos enviados são grandes demais. Envie no máximo 5 fotos de até 2 MB cada." |
| Formulário com erro | as fotos não ficam guardadas; aviso "Selecione as fotos novamente." |

**Permissões**

| Ação | Quem |
|---|---|
| Registrar denúncia | só `cidadao` |
| Editar, excluir, enviar/trocar foto, mudar legenda | o autor, enquanto `pendente` |
| Remover foto | o autor enquanto `pendente`, ou `agente`/`admin` em qualquer status |
| Ver denúncia `aberta`, `em_andamento`, `resolvida` | todos, inclusive visitantes |
| Ver denúncia `pendente` ou `rejeitada` | o autor, `agente` e `admin` |

Ao registrar, a denúncia nasce `pendente` e ganha o primeiro registro no `historico` (status anterior `NULL`, novo `pendente`, comentário "Denúncia enviada."). Excluir apaga do disco os arquivos das fotos e, por `ON DELETE CASCADE`, as linhas de `fotos` e `historico`.

Flashes: "Denúncia enviada! Ela aparece para todos depois que um agente aprovar.", "Denúncia atualizada.", "Denúncia excluída.", "Foto enviada.", "Foto trocada.", "Legenda salva.", "Foto removida.", "Esta denúncia não pode mais ser alterada.", "Denúncia não encontrada.".

## Pontos de atenção na revisão

1. **Arquivo disfarçado** (um `.php` ou texto renomeado para `.jpg`, ou com tipo `image/jpeg` forjado): recusado pelo conteúdo. Teste `validar_foto_recusa_disfarce`.
2. **Cidadão mexendo na denúncia de outro** ou na própria depois de aprovada (forjando o `id` no `POST`): recusado. Testes `pode_editar_denuncia` e `pode_gerenciar_fotos`.
3. **Pendente alheia pela URL** (`ver.php?id=` de uma denúncia pendente de outra pessoa): "Denúncia não encontrada.". Teste `pode_ver_denuncia`.
4. **Envio acima do `post_max_size`:** mensagem clara em vez de "Sua sessão expirou". Teste `envio_grande_demais`.
5. **Arquivos órfãos:** excluir a denúncia, trocar ou remover foto não deixa arquivo sobrando em `uploads/denuncias/`. Testes `trocar_foto_apaga_antigo`, `remover_foto_apaga_arquivo` e `excluir_denuncia_apaga_fotos`.

---

### Task 1 (Tarefa 1): Ajustes adiados das revisões

**Arquivos:**
- Modificar: `includes/denuncias.php` (as consultas usam `STATUS_PUBLICOS` em vez de repetir os três status no SQL), `includes/funcoes.php` (`formatar_data`), `includes/cabecalho.php` (sincroniza a sessão), `includes/listagem.php` (direção padrão)
- Teste: `tests/test_funcoes.php`, `tests/test_listagem.php`

**Interfaces:**
- Produz:
  - `formatar_data('abc')` e `formatar_data('0000-00-00')` retornam `''` em vez de `01/01/1970`;
  - `ordenacao(array $colunas, string $padrao, mixed $pedida, mixed $direcao, string $dir_padrao = 'asc')`: quando a coluna é a padrão e nenhuma direção válida foi pedida, usa `$dir_padrao` (as listas de denúncias abrem das mais recentes para as mais antigas);
  - `cabecalho.php` chama `sincronizar_sessao(db_conectar())` quando há alguém logado, assim uma conta desativada some do menu também nas páginas públicas (item adiado da etapa 3).

- [ ] **Passo 1: testes** `formatar_data_invalida` e `ordenacao_dir_padrao` (`ordenacao($c, 'nome', null, null, 'desc')` → `DESC`; `('nome', 'asc', 'desc')` → `ASC`; `('xyz', 'qualquer', 'desc')` → `DESC`).
- [ ] **Passo 2: rodar e ver falhar.**
- [ ] **Passo 3: implementar** os quatro ajustes. Os testes de `test_denuncias.php` continuam passando sem mudança.
- [ ] **Passo 4: rodar e ver passar.** Esperado: `82 testes, 0 falhas`, e a página inicial responde 200.
- [ ] **Passo 5: commit** (Bruno): `git add includes tests` e `git commit -m "Ajustes adiados: datas inválidas, status públicos e sessão no cabeçalho"`.

---

### Task 2 (Tarefa 2): Regras das denúncias

**Arquivos:**
- Modificar: `includes/denuncias.php`, `includes/funcoes.php` (`limpar_texto_longo`)
- Teste: `tests/test_denuncias.php`

**Interfaces:**
- Consome: `ordenacao`, `paginacao`, `termo_like` (de `cadastros.php`, que passa a ser incluído por `denuncias.php`).
- Produz:
  - `limpar_texto_longo(?string $texto): string`: `strip_tags`, `\r\n` → `\n`, espaços repetidos dentro da linha viram um, mais de duas quebras seguidas viram duas, `trim`;
  - `validar_denuncia(mysqli $conn, array $dados, ?array $atual = null): array` → `['erros' => ..., 'limpos' => [titulo, descricao, endereco, ponto_referencia (null se vazio), categoria_id (int), bairro_id (int)]]`, com as mensagens da tabela. `$atual` é a denúncia sendo editada (libera a categoria e o bairro atuais mesmo inativos);
  - `opcoes_ativas(mysqli $conn, string $tabela, int $incluir_id = 0): array` (`[id => nome]` das categorias ou bairros ativos, mais o `$incluir_id`), para os `<select>`;
  - `criar_denuncia(mysqli $conn, array $limpos, int $autor_id): int` (status `pendente` + registro no histórico, numa transação);
  - `atualizar_denuncia(mysqli $conn, int $id, array $limpos): void`;
  - `buscar_denuncia(mysqli $conn, int $id): ?array` (com nome da categoria, ícone, bairro, nome do autor e do agente);
  - `pode_ver_denuncia(array $denuncia, ?array $usuario): bool`, `pode_editar_denuncia(array $denuncia, ?array $usuario): bool` (o autor e `pendente`);
  - `historico_denuncia(mysqli $conn, int $id): array` (mais antigo primeiro, com o nome de quem fez);
  - `listar_publicas(mysqli $conn, array $filtros, array $ordem, array $paginacao): array` e `contar_publicas(mysqli, array $filtros): int`. Filtros opcionais: `busca` (título ou descrição), `categoria_id`, `bairro_id`, `status` (só os públicos; outro valor é ignorado). Cada linha traz `total_fotos` e o arquivo da primeira foto (`capa`);
  - `listar_do_autor(mysqli $conn, int $autor_id, ?string $status, array $ordem, array $paginacao): array` e `contar_do_autor(...)`. Traz também `motivo_rejeicao` e `ultima_atualizacao` (`COALESCE(atualizado_em, criado_em)`).

- [ ] **Passo 1: testes** (o arquivo já cria 5 denúncias de exemplo; os novos testes vêm depois dos atuais e apagam o que criarem).
  - `limpar_texto_longo_mantem_paragrafos`: `"  Linha 1\r\n\r\n\r\n\r\nLinha   2 <b>x</b> "` → `"Linha 1\n\nLinha 2 x"`;
  - `validar_denuncia_ok` e `validar_denuncia_erros` (título `'Oi'`, descrição curta, endereço vazio, referência com 201 caracteres, categoria `999`, bairro `'abc'`, cada um com a mensagem exata);
  - `validar_denuncia_categoria_inativa`: categoria desativada é recusada na criação e aceita na edição quando é a atual;
  - `criar_denuncia_pendente_com_historico`: status `pendente`, `autor_id` certo e 1 linha no histórico com o comentário "Denúncia enviada.";
  - `pode_ver_denuncia`: matriz com visitante, autor, outro cidadão, agente e admin × `pendente`, `rejeitada` e `aberta`;
  - `pode_editar_denuncia`: só o autor e só `pendente`;
  - `atualizar_denuncia_grava`;
  - `listar_publicas_filtros`: não traz `pendente` nem `rejeitada`; o filtro de status `pendente` é ignorado; o filtro de categoria e a busca funcionam; a contagem bate com a lista;
  - `listar_do_autor_so_dele`: traz pendentes e rejeitadas do autor e nada de outro autor.
- [ ] **Passo 2: rodar e ver falhar.**
- [ ] **Passo 3: implementar.**
- [ ] **Passo 4: rodar e ver passar.** Esperado: `92 testes, 0 falhas`.
- [ ] **Passo 5: commit** (Bruno): `git add includes tests` e `git commit -m "Regras das denúncias: validação, permissões e listas"`.

---

### Task 3 (Tarefa 3): Regras das fotos

**Arquivos:**
- Criar: `includes/fotos.php`, `tests/fixtures/` (uma imagem PNG, uma JPG e uma WEBP pequenas, mais `falsa.jpg` com texto PHP dentro)
- Modificar: `includes/denuncias.php` (`excluir_denuncia`)
- Teste: `tests/test_fotos.php`

**Interfaces:**
- Produz (`includes/fotos.php`):
  - `const FOTO_MAX_BYTES = 2 * 1024 * 1024`, `const FOTO_MAX_POR_DENUNCIA = 5`, `const FOTO_TIPOS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp']`;
  - `pasta_fotos(): string`: `getenv('FISCALIZA_UPLOADS')` ou `uploads/denuncias` (os testes usam uma pasta temporária);
  - `arquivos_enviados(mixed $campo): array`: transforma `$_FILES['fotos']` (envio múltiplo) numa lista de `['name','tmp_name','size','error']`, ignorando os vazios (`UPLOAD_ERR_NO_FILE`) e qualquer formato inesperado;
  - `envio_grande_demais(array $server, array $post): bool`: `POST` com `$post` vazio e `CONTENT_LENGTH` acima de `post_max_size`;
  - `validar_foto(array $arquivo): ?string`: a mensagem de erro da tabela, ou `null`; o tipo vem de `finfo_file(..., FILEINFO_MIME_TYPE)`;
  - `validar_fotos(array $arquivos, int $ja_existentes): array` (lista de mensagens, incluindo a do limite de 5);
  - `salvar_foto(mysqli $conn, int $denuncia_id, array $arquivo, ?string $legenda, callable $mover = 'move_uploaded_file'): int`. Os testes passam `'copy'` como `$mover`, porque `move_uploaded_file` só aceita arquivos de um envio real;
  - `fotos_da_denuncia(mysqli, int): array`, `buscar_foto(mysqli, int): ?array` (com o `autor_id` e o `status` da denúncia);
  - `trocar_foto(mysqli, int $foto_id, array $arquivo, callable $mover = 'move_uploaded_file'): void` (grava a nova e só depois apaga o arquivo antigo);
  - `salvar_legenda(mysqli, int $foto_id, ?string $legenda): void`;
  - `remover_foto(mysqli, int $foto_id): void` (linha e arquivo);
  - `pode_gerenciar_fotos(array $denuncia, ?array $usuario): bool` (enviar, trocar e legenda) e `pode_remover_foto(array $denuncia, ?array $usuario): bool`;
  - em `denuncias.php`: `excluir_denuncia(mysqli $conn, int $id): void` apaga os arquivos e depois a linha.

- [ ] **Passo 1: testes** (`tests/test_fotos.php` aponta `FISCALIZA_UPLOADS` para uma pasta temporária e a apaga no fim).
  - `arquivos_enviados_normaliza`: um `$_FILES` múltiplo com 3 itens, um deles vazio → 2 itens; `null` e uma string → `[]`;
  - `validar_foto_aceita_tipos`: PNG, JPG e WEBP das fixtures → `null`;
  - `validar_foto_recusa_disfarce`: `falsa.jpg` → "A foto falsa.jpg não é JPG, PNG ou WEBP.";
  - `validar_foto_tamanho_e_erro`: `size` acima de 2 MB → mensagem de 2 MB; `UPLOAD_ERR_INI_SIZE` → mensagem de 2 MB; `UPLOAD_ERR_PARTIAL` → "Não foi possível receber…";
  - `validar_fotos_limite`: 2 novas com 4 existentes → mensagem do limite;
  - `envio_grande_demais`: `CONTENT_LENGTH` de 50 MB com `$post` vazio → `true`; com `$post` preenchido → `false`;
  - `salvar_foto_nome_aleatorio`: o arquivo existe na pasta com nome de 32 caracteres hexadecimais + `.png`, e o banco guarda `nome_original`, `tipo_mime` e `tamanho_bytes` reais;
  - `trocar_foto_apaga_antigo`: depois da troca, o arquivo antigo não existe e o novo existe;
  - `remover_foto_apaga_arquivo` e `excluir_denuncia_apaga_fotos`;
  - `pode_gerenciar_fotos`: o autor só com `pendente`; o agente pode remover, mas não trocar.
- [ ] **Passo 2: rodar e ver falhar.**
- [ ] **Passo 3: criar as fixtures e implementar.**
- [ ] **Passo 4: rodar e ver passar.** Esperado: `103 testes, 0 falhas`.
- [ ] **Passo 5: commit** (Bruno): `git add includes tests` e `git commit -m "Regras das fotos: upload seguro, troca, legenda e remoção"`.

---

### Task 4 (Tarefa 4): Páginas do cidadão

**Arquivos:**
- Criar: `denuncias/nova.php`, `denuncias/editar.php`, `denuncias/_formulario.php` (o formulário usado pelas duas), `denuncias/excluir.php` (só `POST`), `denuncias/minhas.php`
- Modificar: `assets/css/estilo.css`

**Comportamento:**
- **nova.php** (`exigir_nivel(['cidadao'])`): título, descrição, endereço, ponto de referência, categoria, bairro e até 5 fotos (`<input type="file" name="fotos[]" multiple accept="image/jpeg,image/png,image/webp">`, com a dica "Até 5 fotos JPG, PNG ou WEBP de até 2 MB cada"). Valida os campos **e** as fotos antes de gravar qualquer coisa; com tudo certo, cria a denúncia, salva as fotos e vai para `ver.php?id=` com o flash de envio. O `<form>` usa `enctype="multipart/form-data"`. Uma prévia em JS mostra as miniaturas escolhidas e avisa no navegador quando passa de 5 fotos ou de 2 MB (o servidor confere de novo).
- **editar.php** (`?id=`): só se `pode_editar_denuncia`; senão, flash "Esta denúncia não pode mais ser alterada." e vai para `ver.php`. O mesmo formulário, preenchido, sem o campo de fotos (as fotos são geridas na página da denúncia).
- **excluir.php:** `POST` + CSRF + `pode_editar_denuncia`, chama `excluir_denuncia`, flash "Denúncia excluída." e volta para `minhas.php`.
- **minhas.php** (`exigir_nivel(['cidadao'])`): tabela ordenável (título, categoria, bairro, status, enviada em, última atualização; padrão: enviada em, decrescente), filtro por status, 20 por página, link "Ver" em cada linha e "Editar"/"Excluir" (com `data-confirmar`) nas pendentes. A denúncia rejeitada mostra o motivo abaixo do título. Estado vazio: "Você ainda não registrou nenhuma denúncia." com o botão "Registrar denúncia".

- [ ] **Passo 1: implementar** as páginas e o CSS.
- [ ] **Passo 2:** `php -l` em cada arquivo e `tests/run.php` (Esperado: `103 testes, 0 falhas`).
- [ ] **Passo 3: verificar no navegador** como um cidadão de teste: registrar com 2 fotos; tentar 6 fotos; tentar uma foto de 3 MB; tentar um `.txt` renomeado para `.jpg`; editar; ver na lista com o filtro "Pendente"; excluir (as fotos somem da pasta); abrir `editar.php?id=` de uma denúncia de outra pessoa; 375 px e console. Ao final, apagar do banco real os dados de teste e as fotos da pasta.
- [ ] **Passo 4: commit** (Bruno): `git add denuncias assets` e `git commit -m "Páginas do cidadão: registrar, editar, excluir e minhas denúncias"`.

---

### Task 5 (Tarefa 5): Páginas públicas e gerenciamento de fotos

**Arquivos:**
- Criar: `denuncias/index.php`, `denuncias/ver.php`, `denuncias/foto.php` (só `POST`: enviar, trocar, legenda, remover)
- Modificar: `assets/css/estilo.css`

**Comportamento:**
- **index.php** (público): filtros por busca, categoria, bairro e status; ordenação em `<select>` ("Mais recentes", "Mais antigas", "Título A–Z"; usa `ordenacao` com `publicado_em` desc como padrão); cartões no mesmo estilo da página inicial, com a foto de capa quando houver; 12 por página. Estado vazio: "Nenhuma denúncia encontrada com esses filtros.".
- **ver.php** (`?id=`): se `!pode_ver_denuncia`, flash "Denúncia não encontrada." e vai para `index.php`. Mostra título, status, prioridade (se publicada), categoria, bairro, endereço, ponto de referência, descrição (`nl2br(e())`), datas, a galeria de fotos (miniaturas que abrem a imagem em tamanho real num modal do Bootstrap, com a legenda) e o histórico em linha do tempo. A rejeitada mostra o motivo. Para quem pode: botões "Editar" e "Excluir", formulário "Adicionar fotos" (se houver menos de 5) e, em cada foto, "Trocar", "Legenda" e "Remover".
- **foto.php:** `POST` + CSRF; ações `enviar` (`denuncia_id`), `trocar`, `legenda` e `remover` (`foto_id`), cada uma conferindo `pode_gerenciar_fotos` / `pode_remover_foto` da denúncia **da foto** (não de um id vindo do formulário); trata `envio_grande_demais`; volta para `ver.php?id=` com o flash.

- [ ] **Passo 1: implementar** as páginas e o CSS.
- [ ] **Passo 2:** `php -l` e `tests/run.php` (Esperado: `103 testes, 0 falhas`).
- [ ] **Passo 3: verificar no navegador:** como cidadão, adicionar, trocar, legendar e remover fotos de uma denúncia pendente; aprovar a denúncia direto no banco (`UPDATE denuncias SET status='aberta', publicado_em=NOW()`) e conferir que ela aparece na página inicial e em `index.php` como visitante, com filtros e ordenação; conferir que os botões de foto sumiram para o autor e que um `POST` forjado em `foto.php` é recusado; como admin, remover uma foto; abrir uma pendente alheia como visitante ("Denúncia não encontrada."); 375 px e console. Ao final, limpar os dados e as fotos de teste.
- [ ] **Passo 4: commit** (Bruno): `git add denuncias assets` e `git commit -m "Lista pública, página da denúncia e gerenciamento de fotos"`.

---

### Task 6 (Tarefa 6): Revisão, push e pull request

- [ ] Revisão final da branch por um revisor independente, com correção dos itens importantes (TDD), mais um commit se necessário.
- [ ] (Bruno) `git push -u origin etapa-4-denuncias`, abrir o PR "Etapa 4 – Denúncias e fotos", fazer o merge, `git switch main`, `git pull` e `git branch -d etapa-4-denuncias`.
