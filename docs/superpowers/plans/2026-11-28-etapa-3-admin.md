# Etapa 3 – Área do administrador: plano de implementação

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Objetivo:** o administrador gerencia usuários (cria agentes e outros admins, muda o nível, desativa contas e redefine senhas), categorias e bairros, em listas com busca, ordenação e paginação.

**Arquitetura:** as regras ficam em `includes/` (funções puras de validação e funções de banco que recebem `mysqli`). As páginas de `admin/` só leem o formulário, chamam essas funções e exibem o resultado. Um conjunto de funções de listagem (`includes/listagem.php`) cuida de ordenar e paginar com segurança e será reaproveitado nos relatórios da etapa 6.

**Tecnologias:** PHP 8.2 procedural, `mysqli`, Bootstrap 5.3, executor `tests/run.php`.

**Especificação:** `docs/Relatorio_Fiscaliza.ai.docx` (seção 3.1, tabela de permissões: "Gerenciar usuários e níveis" e "Gerenciar categorias e bairros" só para o admin; seção 3: "categorias e bairros podem ser editados ou excluídos pela interface do administrador"), `database/fiscaliza.sql` (tabelas `usuarios`, `categorias` e `bairros`).

## Restrições globais

- Todas as restrições das etapas 1 e 2 continuam valendo: PHP procedural, `mysqli_prepare` em toda consulta com valor variável, `e()` em toda saída, CSRF em todo `POST` (flash "Sua sessão expirou. Tente novamente."), acesso conferido **antes** de incluir `cabecalho.php`.
- Todas as páginas de `admin/` começam com `exigir_nivel(['admin'])`.
- Ações que mudam dados (salvar, excluir, ativar/desativar) só por `POST`. Links `GET` só leem.
- Nome de coluna e direção de `ORDER BY` **nunca** vêm direto do usuário: só de uma lista fixa (lista branca).
- Os comandos `git` de cada tarefa são executados pelo Bruno.

## Regras de negócio (textos exatos)

**Usuários**

| Situação | Regra | Mensagem |
|---|---|---|
| Criar usuário | mesmos campos e validações do cadastro (incluindo 16 anos) e mais o campo nível (`cidadao`, `agente` ou `admin`) | as mesmas da etapa 2; nível inválido: "Escolha um nível válido." |
| Editar usuário | pode mudar nome, sobrenome, nível e situação (ativo); **e-mail e CPF não mudam**, porque o e-mail é o login e o sal da senha | — |
| Nova senha (opcional na edição) | mesma regra de força e confirmação do cadastro; em branco = mantém a senha | as mesmas da etapa 2 |
| Própria conta | o admin **não** pode mudar o próprio nível nem se desativar (assim sempre sobra um admin ativo) | "Você não pode alterar o seu próprio nível nem desativar a sua conta." |
| Usuário desativado ou rebaixado que já estava logado | na próxima página protegida a sessão é atualizada pelo banco; se estiver inativo, sai da conta | flash `warning` "Sua conta foi desativada. Procure a administração." |
| Usuários não são excluídos | apenas desativados (eles são autores de denúncias e do histórico) | — |

**Categorias e bairros**

| Campo | Regra | Mensagem |
|---|---|---|
| categoria.nome | `limpar_texto`, 2 a 80 caracteres, único (sem diferenciar maiúsculas) | "Informe o nome (2 a 80 caracteres)." / "Já existe uma categoria com este nome." |
| categoria.descricao | `limpar_texto`, até 255, opcional | "A descrição pode ter no máximo 255 caracteres." |
| categoria.icone | opcional; se preenchido, `^[a-z0-9-]{1,40}$` (nome do Bootstrap Icons, sem o `bi-`) | "Ícone inválido. Use o nome do Bootstrap Icons, por exemplo: trash." |
| bairro.nome | `limpar_texto`, 2 a 120, único | "Informe o nome (2 a 120 caracteres)." / "Já existe um bairro com este nome." |
| bairro.regiao | `limpar_texto`, até 60, opcional | "A região pode ter no máximo 60 caracteres." |
| Excluir | só se nenhuma denúncia usa o registro; senão, oferece desativar | "Esta categoria tem denúncias e não pode ser excluída. Desative-a." / "Este bairro tem denúncias e não pode ser excluído. Desative-o." |
| Desativar | o registro some dos formulários de nova denúncia (etapa 4), mas continua nas denúncias antigas | — |

Flashes de sucesso: "Usuário criado.", "Usuário atualizado.", "Categoria salva.", "Categoria excluída.", "Bairro salvo.", "Bairro excluído.", "Situação alterada.".

## Pontos de atenção na revisão

1. **Ordenação maliciosa** (`?ordem=nome;DROP TABLE` ou `?dir=xyz`): cai na ordenação padrão, sem erro. Teste `ordenacao_lista_branca`.
2. **Página fora do intervalo** (`?pagina=0`, `-3`, `999`, `abc`): vira a primeira ou a última página válida. Teste `paginacao_limites`.
3. **Admin tentando se rebaixar ou se desativar** (inclusive forjando o `POST`): recusado no servidor. Teste `admin_nao_altera_propria_conta`.
4. **Cadastro duplicado ao mesmo tempo** (dois envios simultâneos com o mesmo e-mail): mostra "Este e-mail já está cadastrado." em vez da página de erro do banco. Teste `criar_usuario_duplicado_sem_excecao`.
5. **Excluir categoria ou bairro em uso:** recusado com a mensagem clara, sem página de erro do banco. Testes `excluir_categoria_em_uso` e `excluir_bairro_em_uso`.

---

### Task 1 (Tarefa 1): Segurança das contas (sessão sincronizada e ajustes herdados)

**Arquivos:**
- Modificar: `includes/seguranca.php`, `includes/usuarios.php`, `auth/cadastro.php`
- Teste: `tests/test_seguranca.php`, `tests/test_usuarios.php`

**Interfaces:**
- Produz:
  - `exigir_login(): void` passa a reler o usuário no banco (`id` da sessão → `nome`, `nivel`, `ativo`). Se não existir ou estiver inativo: limpa a sessão, flash `warning` "Sua conta foi desativada. Procure a administração." e redireciona para o login. Se existir, atualiza `nome` e `nivel` na sessão. `exigir_nivel` continua chamando `exigir_login` primeiro;
  - `sincronizar_sessao(mysqli $conn): ?array`: a parte testável disso (retorna o usuário atualizado ou `null` e limpa a sessão);
  - `login_usuario` passa também a gerar um **novo token CSRF** (item adiado da etapa 2);
  - `criar_usuario(...)` retorna `0` quando o banco recusa por e-mail ou CPF duplicado (erro 1062), em vez de lançar exceção. `auth/cadastro.php` trata o `0` como "Este e-mail já está cadastrado.";
  - a regra da senha passa a contar caracteres com `mb_strlen` (item adiado).

- [ ] **Passo 1: testes.**
  - `sincronizar_sessao_atualiza_nivel`: com a sessão de um usuário criado como `cidadao` e o banco alterado para `agente`, retorna `nivel = 'agente'` e a sessão também;
  - `sincronizar_sessao_inativo_desloga`: com `ativo = 0`, retorna `null` e `usuario_logado()` passa a ser `null`;
  - `login_renova_csrf`: o token antes e depois de `login_usuario` são diferentes;
  - `criar_usuario_duplicado_sem_excecao`: criar duas vezes os mesmos dados retorna `0` na segunda, sem exceção;
  - `senha_conta_caracteres`: `'çãõéáíó1'` (8 caracteres, 15 bytes) é aceita e `'çãõ1'` é recusada.
- [ ] **Passo 2: rodar e ver falhar.** `C:\xampp\php\php.exe tests/run.php`.
- [ ] **Passo 3: implementar.**
- [ ] **Passo 4: rodar e ver passar.** Esperado: `48 testes, 0 falhas`.
- [ ] **Passo 5: commit** (Bruno): `git add includes auth tests` e `git commit -m "Sessão sincronizada com o banco e ajustes da revisão"`.

---

### Task 2 (Tarefa 2): Funções de listagem (busca, ordenação e paginação)

**Arquivos:**
- Criar: `includes/listagem.php`
- Teste: `tests/test_listagem.php`

**Interfaces:**
- Produz:
  - `ordenacao(array $colunas, string $padrao, ?string $pedida, ?string $direcao): array`. `$colunas` mapeia o nome que vai na URL para a expressão SQL (ex.: `['nome' => 'u.nome', 'criado' => 'u.criado_em']`). Retorna `['chave' => ..., 'sql' => 'u.nome ASC', 'dir' => 'asc'|'desc']`; chave ou direção fora da lista viram o padrão e `asc`;
  - `paginacao(int $total, int $por_pagina, mixed $pedida): array`. Retorna `['pagina', 'paginas', 'offset', 'limite']`, com `pagina` entre 1 e `paginas` (mínimo 1 página, mesmo com total 0);
  - `link_ordenar(string $chave, string $rotulo, array $ordem_atual): string`: link do cabeçalho da tabela que mantém os outros parâmetros da URL (`busca`, filtros), inverte a direção quando a coluna já é a atual e mostra a seta (`bi-arrow-up` / `bi-arrow-down`), com `aria-sort` na `<th>`;
  - `html_paginacao(array $paginacao): string`: navegação do Bootstrap ("Anterior", números, "Próxima") que mantém os outros parâmetros da URL.

- [ ] **Passo 1: testes.**
  - `ordenacao_padrao`: sem parâmetros, retorna o padrão `asc`;
  - `ordenacao_desc`: `('criado', 'desc')` retorna `'u.criado_em DESC'`;
  - `ordenacao_lista_branca`: `('nome;DROP TABLE x', 'xyz')` retorna o padrão `ASC`;
  - `paginacao_calculo`: total 45, 20 por página, página 3 → `paginas = 3`, `offset = 40`, `limite = 20`;
  - `paginacao_limites`: `0`, `-3`, `'abc'` e `['x']` viram a página 1; `999` vira a última; total 0 → 1 página;
  - `link_ordenar_escapa`: com `$_GET['busca'] = '"><script>'`, o link gerado não contém `<script>` sem escape.
- [ ] **Passo 2: rodar e ver falhar.**
- [ ] **Passo 3: implementar** `includes/listagem.php`.
- [ ] **Passo 4: rodar e ver passar.** Esperado: `54 testes, 0 falhas`.
- [ ] **Passo 5: commit** (Bruno): `git add includes/listagem.php tests/test_listagem.php` e `git commit -m "Funções de listagem: ordenação e paginação seguras"`.

---

### Task 3 (Tarefa 3): Categorias e bairros

**Arquivos:**
- Criar: `includes/cadastros.php` (regras de categorias e bairros), `admin/categorias.php`, `admin/categoria_form.php`, `admin/bairros.php`, `admin/bairro_form.php`
- Modificar: `assets/css/estilo.css` (tabelas e barra de ações da administração)
- Teste: `tests/test_cadastros.php`

**Interfaces:**
- Consome: `ordenacao`, `paginacao`, `link_ordenar`, `html_paginacao` (Tarefa 2).
- Produz (`includes/cadastros.php`):
  - `validar_categoria(array $dados): array` e `validar_bairro(array $dados): array`, no formato `['erros' => [...], 'limpos' => [...]]` das mensagens da tabela (sem banco);
  - `nome_em_uso(mysqli $conn, string $tabela, string $nome, int $ignorar_id = 0): bool`, com `$tabela` só `'categorias'` ou `'bairros'` (outro valor lança `InvalidArgumentException`);
  - `salvar_categoria(mysqli $conn, array $limpos, int $id = 0): int` e `salvar_bairro(...)`: inserem (id 0) ou atualizam, e retornam o id;
  - `buscar_categoria(mysqli, int): ?array`, `buscar_bairro(mysqli, int): ?array`;
  - `listar_categorias(mysqli, string $busca, array $ordem, array $paginacao): array` e `contar_categorias(mysqli, string $busca): int`, e o mesmo para bairros (a busca filtra o nome com `LIKE`, e em bairros também a região). Cada linha traz `total_denuncias`;
  - `alternar_ativo(mysqli $conn, string $tabela, int $id): void`;
  - `excluir_registro(mysqli $conn, string $tabela, int $id): bool`: retorna `false` sem excluir quando há denúncias usando o registro.
- Páginas:
  - **listas** (`categorias.php`, `bairros.php`): campo de busca, tabela com colunas ordenáveis (categorias: ícone, nome, situação, nº de denúncias; bairros: nome, região, situação, nº de denúncias), 20 por página, botão "Nova categoria" / "Novo bairro" e, em cada linha, "Editar" (link), "Ativar"/"Desativar" e "Excluir" (formulários `POST` com CSRF; o excluir pede confirmação com `confirm()`);
  - **formulários** (`categoria_form.php?id=`, `bairro_form.php?id=`): mesmo formulário para criar e editar; id inexistente → flash `danger` "Registro não encontrado." e volta à lista; erros nos campos como no cadastro; a categoria mostra a prévia do ícone.

- [ ] **Passo 1: testes.**
  - `validar_categoria_ok` e `validar_categoria_erros` (nome `'A'`, descrição com 256 caracteres, ícone `'Bi Trash!'`, cada um com a mensagem exata);
  - `validar_bairro_erros` (nome `'A'`, região com 61 caracteres);
  - `nome_em_uso_ignora_maiusculas_e_proprio_id`: `'BURACO NA VIA'` está em uso, mas não quando se ignora o id da própria categoria;
  - `nome_em_uso_tabela_invalida`: `'usuarios'` lança `InvalidArgumentException`;
  - `salvar_e_editar_categoria` e `salvar_e_editar_bairro`;
  - `listar_bairros_busca_e_ordem`: busca `'vila'` só traz nomes ou regiões com "vila", e a ordem `nome desc` vem invertida;
  - `excluir_categoria_em_uso` e `excluir_bairro_em_uso`: com uma denúncia de teste usando o registro, retorna `false` e o registro continua; sem denúncias, retorna `true` e some;
  - `alternar_ativo_inverte`.
- [ ] **Passo 2: rodar e ver falhar.**
- [ ] **Passo 3: implementar** `includes/cadastros.php`.
- [ ] **Passo 4: rodar e ver passar.** Esperado: `66 testes, 0 falhas`.
- [ ] **Passo 5: implementar as 4 páginas** e o CSS.
- [ ] **Passo 6: verificar no navegador** como admin: buscar "vila" em bairros, ordenar por nome nos dois sentidos, ir para a página 2, criar a categoria "Teste", editar, desativar, ativar e excluir; tentar salvar com nome repetido; abrir `admin/categorias.php` como cidadão (deve ser barrado); conferir em 375 px e no console.
- [ ] **Passo 7: commit** (Bruno): `git add includes/cadastros.php admin assets tests` e `git commit -m "Administração de categorias e bairros"`.

---

### Task 4 (Tarefa 4): Usuários

**Arquivos:**
- Modificar: `includes/usuarios.php`
- Criar: `admin/usuarios.php`, `admin/usuario_form.php`
- Teste: `tests/test_usuarios.php`

**Interfaces:**
- Consome: `validar_cadastro`, `criar_usuario` (Tarefa 1), funções de listagem (Tarefa 2).
- Produz:
  - `const NIVEIS = ['cidadao' => 'Cidadão', 'agente' => 'Agente', 'admin' => 'Administrador']` e `rotulo_nivel(string): string`;
  - `validar_edicao_usuario(array $dados, bool $propria_conta, array $atual): array`: valida nome, sobrenome, nível, ativo e a nova senha opcional (com confirmação). Se `$propria_conta` e o nível ou o ativo mudarem, gera o erro "Você não pode alterar o seu próprio nível nem desativar a sua conta.";
  - `atualizar_usuario(mysqli $conn, int $id, array $limpos, ?string $nova_senha): void` (a nova senha é gravada com `gerar_hash_senha` do e-mail atual);
  - `buscar_usuario(mysqli, int): ?array` (sem o `senha_hash`);
  - `listar_usuarios(mysqli, string $busca, ?string $nivel, array $ordem, array $paginacao): array` e `contar_usuarios(mysqli, string $busca, ?string $nivel): int`. A busca filtra nome, sobrenome e e-mail; o filtro de nível é opcional. Cada linha traz `total_denuncias`.
- Páginas:
  - **`usuarios.php`:** busca, filtro por nível, tabela ordenável (nome, e-mail, nível, situação, cadastro, nº de denúncias), 20 por página, botão "Novo usuário", "Editar" por linha. CPF aparece mascarado (`***.982.247-**`);
  - **`usuario_form.php`:** sem `id` = criar (campos do cadastro + nível); com `id` = editar (e-mail e CPF só leitura, com a explicação "O e-mail é o login e não pode ser alterado."; nível; situação; "Nova senha" e confirmação opcionais). Na própria conta, nível e situação aparecem desabilitados.

- [ ] **Passo 1: testes.**
  - `rotulo_nivel_conhecido`;
  - `validar_edicao_ok` e `validar_edicao_nivel_invalido` ("Escolha um nível válido.");
  - `validar_edicao_senha_opcional`: senha em branco não gera erro; senha fraca gera a mensagem da etapa 2;
  - `admin_nao_altera_propria_conta`: com `$propria_conta = true`, mudar o nível ou o ativo gera o erro exato; manter os dois não gera;
  - `atualizar_usuario_nova_senha`: depois de atualizar com nova senha, `autenticar` funciona com a nova e falha com a antiga;
  - `listar_usuarios_filtro_nivel`: com o filtro `'admin'`, só vêm admins;
  - `buscar_usuario_sem_hash`: o array não tem a chave `senha_hash`.
- [ ] **Passo 2: rodar e ver falhar.**
- [ ] **Passo 3: implementar** as funções.
- [ ] **Passo 4: rodar e ver passar.** Esperado: `75 testes, 0 falhas`.
- [ ] **Passo 5: implementar as 2 páginas.**
- [ ] **Passo 6: verificar no navegador:** como admin, criar o agente "Teste Agente", entrar com ele em outra janela anônima, desativá-lo pelo admin e recarregar a janela do agente (deve sair com a mensagem); mudar o nível de um cidadão para agente e ver o menu mudar; tentar se rebaixar (campo desabilitado e, forjando o `POST`, erro); redefinir uma senha; 375 px e console. Ao final, apagar do banco real os usuários de teste.
- [ ] **Passo 7: commit** (Bruno): `git add includes/usuarios.php admin tests` e `git commit -m "Administração de usuários"`.

---

### Task 5 (Tarefa 5): Revisão, push e pull request

- [ ] Revisão final da branch por um revisor independente, com correção dos itens importantes (TDD), mais um commit se necessário.
- [ ] (Bruno) `git push -u origin etapa-3-admin`, abrir o PR "Etapa 3 – Área do administrador", fazer o merge, `git switch main` e `git pull`.
