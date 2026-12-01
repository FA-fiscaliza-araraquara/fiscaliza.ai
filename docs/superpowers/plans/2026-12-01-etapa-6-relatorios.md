# Etapa 6 – Relatórios: plano de implementação

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Objetivo:** os relatórios da Tabela 6 do relatório do projeto, todos com filtros e **ordenação clicando no cabeçalho da coluna** (crescente e decrescente), como o professor exige: Denúncias, Denúncias por bairro, Denúncias por categoria (agente e admin), Desempenho dos agentes e Usuários (só admin). "Minhas denúncias" (cidadão) já existe desde a etapa 4 e só ganha a menção na página de relatórios.

**Arquitetura:** as consultas ficam em `includes/relatorios.php`, uma função de listar e uma de contar por relatório, usando as funções de listagem que já existem (`ordenacao`, `paginacao`, `link_ordenar`, `html_paginacao`). As páginas ficam em `relatorios/`, com uma página inicial que lista os relatórios permitidos para o nível de quem está logado.

**Tecnologias:** PHP 8.2 procedural, `mysqli`, Bootstrap 5.3, executor `tests/run.php`.

**Especificação:** `docs/Relatorio_Fiscaliza.ai.docx`, seção 3.4 e Tabela 6:

| Relatório | Conteúdo | Acesso |
|---|---|---|
| Denúncias | Código, título, categoria, bairro, status, prioridade, data de criação e de publicação. Filtros por período, status, categoria e bairro. | Agente, Admin |
| Denúncias por bairro | Total de denúncias por bairro, separadas em abertas, em andamento e resolvidas. | Agente, Admin |
| Denúncias por categoria | Total de denúncias por categoria e percentual resolvido. | Agente, Admin |
| Desempenho dos agentes | Denúncias avaliadas, aprovadas, rejeitadas e resolvidas por agente, e tempo médio até a resolução. | Admin |
| Usuários | Nome, e-mail, nível, situação, data de cadastro e quantidade de denúncias. | Admin |
| Minhas denúncias | Denúncias do próprio cidadão, com status atual e data da última atualização. | Cidadão (já existe) |

## Restrições globais

- Todas as restrições das etapas anteriores continuam valendo (procedural, `mysqli_prepare`, `e()`, ordenação **só por lista branca**, acesso conferido antes do cabeçalho).
- Relatórios só leem dados: nenhuma página desta etapa grava no banco. Filtros por `GET`, para o endereço do relatório filtrado poder ser guardado ou compartilhado.
- Todas as consultas funcionam com o modo estrito `ONLY_FULL_GROUP_BY` (o teste da etapa 3 passa a cobrir também os relatórios).
- Os comandos `git` de cada tarefa são executados pelo Bruno.

## Regras de negócio

**Período** (filtro comum, campos `de` e `ate` no formato `Y-m-d`, ambos opcionais e inclusivos):

| Situação | Comportamento |
|---|---|
| Data inválida (`2026-02-30`, `abc`) | ignorada, com o aviso "Data inválida no período: o filtro foi ignorado." |
| `de` depois de `ate` | ignorado, com o aviso "A data inicial não pode ser depois da final." |
| Data aplicada a | **Denúncias**, **por bairro** e **por categoria**: data de envio (`criado_em`). **Desempenho**: data da ação no histórico. **Usuários**: data de cadastro. |

**Contas de cada relatório:**

- **Denúncias:** todas as denúncias (inclusive pendentes e rejeitadas, que agentes e admins podem ver). Código = `#id`. Filtros: período, status, categoria, bairro. 25 por página. Ordem padrão: enviada em, decrescente.
- **Por bairro:** para cada bairro, quantas denúncias **abertas**, **em andamento** e **resolvidas**, e o **total** dessas três (denúncias públicas). Filtros: período, busca pelo nome do bairro ou da região, e "Mostrar também bairros sem denúncias" (desmarcado por padrão). Linha de totais no fim. Ordem padrão: total, decrescente.
- **Por categoria:** para cada categoria, o **total** de denúncias públicas, quantas **resolvidas** e o **percentual resolvido** (`resolvidas / total`, uma casa decimal; "—" quando o total é zero). Filtro: período. Linha de totais. Ordem padrão: total, decrescente.
- **Desempenho dos agentes:** uma linha por usuário `agente` ou `admin` (ativos e inativos). **Avaliadas** = aprovadas + rejeitadas. **Aprovadas** e **rejeitadas** = linhas do histórico feitas por ele com `pendente → aberta` / `pendente → rejeitada`. **Resolvidas** = denúncias diferentes que ele levou para `resolvida`. **Tempo médio até a resolução** = média, em dias com uma casa decimal, de `resolvido_em − criado_em` das denúncias resolvidas em que ele é o responsável (`agente_id`); "—" se não houver. Filtro: período (sobre a data da ação). Ordem padrão: avaliadas, decrescente.
- **Usuários:** nome completo, e-mail, nível, situação, data de cadastro e quantidade de denúncias enviadas. Filtros: busca (nome ou e-mail), nível, situação (ativos/inativos) e período de cadastro. 25 por página. Ordem padrão: nome.

**Em todos:** cabeçalhos clicáveis com seta, um resumo do filtro ativo acima da tabela ("De 01/11/2026 a 30/11/2026 · Status: Aberta"), botão **"Imprimir"** (`window.print()`, com CSS de impressão que esconde menu, filtros e paginação e mantém a tabela) e estado vazio "Nenhum dado para esses filtros.".

## Pontos de atenção na revisão

1. **Período invertido ou inválido** (`?de=2026-12-01&ate=2026-11-01`, `?de=abc`): aviso e filtro ignorado, sem erro de SQL. Teste `periodo_valido`.
2. **Ordenação maliciosa** em qualquer relatório: cai no padrão. Coberto pela lista branca e pelo teste `ordenacao_lista_branca` (etapa 3).
3. **Divisão por zero** no percentual (categoria sem denúncias): mostra "—". Teste `relatorio_por_categoria_percentual`.
4. **Agente reaberto e resolvido duas vezes:** conta 1 resolvida, não 2. Teste `desempenho_agentes_contagens`.
5. **Agente tentando abrir os relatórios de admin** (desempenho, usuários): barrado por `exigir_nivel(['admin'])`. Verificação no navegador.

---

### Task 1 (Tarefa 1): Relatórios de denúncias (detalhado, por bairro, por categoria)

**Arquivos:**
- Criar: `includes/relatorios.php` (inclui `moderacao.php` e `listagem.php`)
- Teste: `tests/test_relatorios.php`; modificar `tests/test_listas_modo_estrito.php` (acrescentar os três relatórios)

**Interfaces:**
- Produz:
  - `periodo_valido(string $de, string $ate): array` → `['de' => ?string, 'ate' => ?string, 'aviso' => ?string]` (datas válidas ou `null`, e a mensagem da tabela quando algo foi ignorado);
  - `relatorio_denuncias(mysqli $conn, array $filtros, array $ordem, array $paginacao): array` e `contar_relatorio_denuncias(mysqli, array $filtros): int`. Filtros: `de`, `ate`, `status`, `categoria_id`, `bairro_id`;
  - `relatorio_por_bairro(mysqli $conn, array $filtros, array $ordem, array $paginacao): array`, `contar_relatorio_por_bairro(...)` e `totais_por_bairro(mysqli, array $filtros): array` (`abertas`, `em_andamento`, `resolvidas`, `total`). Filtros: `de`, `ate`, `busca`, `todos` (bool: inclui bairros com total zero);
  - `relatorio_por_categoria(mysqli $conn, array $filtros, array $ordem): array` (sem paginação: são poucas categorias) com `total`, `resolvidas` e `percentual` (float ou `null`), e `totais_por_categoria(...)`;
  - `percentual(int $parte, int $total): ?float` (uma casa; `null` com total zero).

- [ ] **Passo 1: testes** (`tests/test_relatorios.php` cria denúncias próprias com datas e status controlados e apaga tudo no fim):
  - `periodo_valido`: datas válidas passam; `'2026-02-30'` e `'abc'` viram `null` com o aviso de data inválida; `de` depois de `ate` zera os dois com o aviso de ordem; vazio não gera aviso;
  - `relatorio_denuncias_filtros`: status, categoria, bairro e período filtram; a contagem bate com a lista; pendentes e rejeitadas aparecem;
  - `relatorio_denuncias_ordem`: `titulo` asc/desc invertem a lista;
  - `relatorio_por_bairro_contagens`: um bairro com 2 abertas, 1 em andamento, 1 resolvida e 1 pendente mostra 2/1/1 e total 4; sem `todos`, bairros zerados não aparecem; com `todos`, aparecem; os totais batem com a soma;
  - `relatorio_por_categoria_percentual`: 1 resolvida de 4 → 25.0; categoria sem denúncias → `null`; `percentual(1, 3)` = 33.3;
  - `relatorios_respeitam_periodo`: denúncia enviada fora do período não entra em nenhum dos três.
- [ ] **Passo 2: rodar e ver falhar.** `C:\xampp\php\php.exe tests/run.php`.
- [ ] **Passo 3: implementar.**
- [ ] **Passo 4: rodar e ver passar.** Esperado: `134 testes, 0 falhas` (o teste do modo estrito continua um só, agora cobrindo mais consultas).
- [ ] **Passo 5: commit** (Bruno): `git add includes tests docs` e `git commit -m "Relatórios de denúncias: detalhado, por bairro e por categoria"`.

---

### Task 2 (Tarefa 2): Relatórios de desempenho dos agentes e de usuários

**Arquivos:**
- Modificar: `includes/relatorios.php`, `tests/test_relatorios.php`, `tests/test_listas_modo_estrito.php`

**Interfaces:**
- Produz:
  - `relatorio_desempenho(mysqli $conn, array $filtros, array $ordem): array`: por agente/admin, `nome`, `nivel`, `ativo`, `avaliadas`, `aprovadas`, `rejeitadas`, `resolvidas` e `dias_medios` (float ou `null`). Filtros: `de`, `ate`;
  - `relatorio_usuarios(mysqli $conn, array $filtros, array $ordem, array $paginacao): array` e `contar_relatorio_usuarios(...)`. Filtros: `busca`, `nivel`, `ativo` (`'1'`, `'0'` ou vazio), `de`, `ate`. Reaproveita a ideia de `listar_usuarios` (etapa 3), com o período e a situação.

- [ ] **Passo 1: testes:**
  - `desempenho_agentes_contagens`: o agente aprova 2, rejeita 1 e resolve 1 que foi reaberta e resolvida de novo → avaliadas 3, aprovadas 2, rejeitadas 1, resolvidas 1; um agente sem ações aparece com zeros;
  - `desempenho_tempo_medio`: duas resolvidas em 2 e 4 dias (datas ajustadas no banco) → 3.0; sem resolvidas → `null`;
  - `desempenho_respeita_periodo`: ações fora do período não contam;
  - `relatorio_usuarios_filtros`: nível, situação, busca e período de cadastro filtram; a contagem bate;
  - `relatorio_usuarios_conta_denuncias`.
- [ ] **Passo 2: rodar e ver falhar.**
- [ ] **Passo 3: implementar.**
- [ ] **Passo 4: rodar e ver passar.** Esperado: `139 testes, 0 falhas`.
- [ ] **Passo 5: commit** (Bruno): `git add includes tests` e `git commit -m "Relatórios de desempenho dos agentes e de usuários"`.

---

### Task 3 (Tarefa 3): Páginas dos relatórios

**Arquivos:**
- Criar: `relatorios/index.php` (agente e admin: cartões com o nome, a descrição da Tabela 6 e o link de cada relatório permitido), `relatorios/denuncias.php`, `relatorios/bairros.php`, `relatorios/categorias.php` (agente e admin), `relatorios/agentes.php`, `relatorios/usuarios.php` (só admin), `includes/filtro_periodo.php` (os campos "De" e "Até" e o aviso, usados por todas)
- Modificar: `assets/css/estilo.css` (página de relatórios, linha de totais, `@media print`)

**Comportamento:** cada página segue o mesmo modelo: título, a descrição da Tabela 6, formulário de filtros (`GET`), resumo do filtro ativo, botão "Imprimir", tabela com `link_ordenar` em todas as colunas de dados, linha de totais onde a especificação pede, paginação onde há (denúncias e usuários) e o estado vazio. Os títulos das denúncias levam à página da denúncia. Na página inicial dos relatórios, um parágrafo explica que o cidadão acompanha as próprias denúncias em "Minhas denúncias".

- [ ] **Passo 1: implementar** as páginas e o CSS.
- [ ] **Passo 2:** `php -l` e `tests/run.php` (Esperado: `139 testes, 0 falhas`).
- [ ] **Passo 3: verificar no navegador** com dados de teste (um cidadão, dois agentes e umas 30 denúncias em vários status, bairros, categorias e datas): cada relatório como admin, com filtros, período invertido, ordenação nos dois sentidos de cada coluna e paginação; os totais conferidos com uma consulta direta no banco; a pré-visualização de impressão (`window.print` mostra só a tabela); como agente, `relatorios/agentes.php` e `relatorios/usuarios.php` barrados e os cartões deles escondidos; como cidadão, `relatorios/` barrado; 375 px e console. Ao final, apagar do banco real os dados de teste.
- [ ] **Passo 4: commit** (Bruno): `git add relatorios includes assets` e `git commit -m "Páginas dos relatórios com filtros, ordenação e impressão"`.

---

### Task 4 (Tarefa 4): Revisão, push e pull request

- [ ] Revisão final da branch por um revisor independente, com correção dos itens importantes (TDD), mais um commit se necessário.
- [ ] (Bruno) `git push -u origin etapa-6-relatorios`, abrir o PR "Etapa 6 – Relatórios", fazer o merge, apagar a branch no GitHub, `git switch main`, `git pull` e `git branch -d etapa-6-relatorios`.
