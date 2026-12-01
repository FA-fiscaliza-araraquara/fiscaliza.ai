# Etapa 5 – Moderação (área do agente): plano de implementação

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Objetivo:** agentes e administradores avaliam as denúncias pendentes (aprovam definindo a prioridade, ou rejeitam com motivo), acompanham o atendimento mudando o status (aberta → em andamento → resolvida) e a prioridade, e comentam no histórico, que o cidadão vê na página da denúncia.

**Arquitetura:** as regras ficam em `includes/moderacao.php` (transições permitidas, validações e as gravações, cada uma numa transação com o registro no `historico`). A fila fica em `agente/moderacao.php`; as ações são feitas num painel "Moderação" na própria página da denúncia (`denuncias/ver.php`), que envia para `agente/acao.php` (só `POST`).

**Tecnologias:** PHP 8.2 procedural, `mysqli`, Bootstrap 5.3, executor `tests/run.php`.

**Especificação:** `docs/Relatorio_Fiscaliza.ai.docx`, seção 3.1 (fila de moderação, alterar status e prioridade, comentar no histórico, remover fotos impróprias: agente e admin) e seção 3.2 (ciclo de vida: pendente → aberta → em andamento → resolvida; pendente → rejeitada com motivo; cada mudança gera um registro no histórico; ao aprovar, o agente define a prioridade, usada para ordenar a fila).

## Restrições globais

- Todas as restrições das etapas anteriores continuam valendo (procedural, `mysqli_prepare`, `e()`, CSRF em todo `POST`, acesso conferido antes do cabeçalho, ordenação por lista branca).
- Páginas e ações de moderação começam com `exigir_nivel(['agente', 'admin'])`.
- **Toda gravação confere o status esperado no próprio SQL** (`UPDATE ... WHERE id = ? AND status = ?`). Se nenhuma linha mudar, outra pessoa alterou a denúncia antes: nada é gravado e aparece a mensagem de conflito.
- Toda mudança de status ou de prioridade, e todo comentário, gera **uma linha no `historico`**, na mesma transação.
- Os comandos `git` de cada tarefa são executados pelo Bruno.

## Regras de negócio (textos exatos)

**Transições permitidas** (`const TRANSICOES`)

| De | Para | Ação | Exige |
|---|---|---|---|
| pendente | aberta | Aprovar e publicar | prioridade; comentário opcional |
| pendente | rejeitada | Rejeitar | motivo |
| aberta | em_andamento, resolvida | Mudar status | comentário |
| em_andamento | resolvida, aberta | Mudar status | comentário |
| resolvida | em_andamento | Reabrir | comentário |
| rejeitada | (nenhuma) | — | — |

Efeitos: aprovar grava `publicado_em = NOW()`, a prioridade e `agente_id` (o agente responsável). Ir para `resolvida` grava `resolvido_em = NOW()`; sair de `resolvida` limpa `resolvido_em`. Qualquer ação de quem ainda não é o responsável, numa denúncia sem responsável, o torna responsável.

| Situação | Mensagem |
|---|---|
| Prioridade fora de baixa/media/alta/urgente | "Escolha uma prioridade." |
| Motivo da rejeição vazio, curto ou longo | "Informe o motivo da rejeição (5 a 255 caracteres)." |
| Comentário de mudança de status fora de 5 a 1000 | "Explique a mudança no comentário (5 a 1000 caracteres)." |
| Comentário avulso fora de 5 a 1000 | "Escreva um comentário (5 a 1000 caracteres)." |
| Transição fora da tabela | "Esta mudança de status não é permitida." |
| Agente/admin avaliando a própria denúncia | "Você não pode avaliar uma denúncia que você mesmo enviou." |
| O status mudou entre abrir a página e enviar | "Esta denúncia foi alterada por outra pessoa enquanto você a avaliava. Confira e tente de novo." |

Comentários automáticos no histórico: aprovar sem comentário → "Denúncia aprovada e publicada."; mudar prioridade → "Prioridade alterada de {Antiga} para {Nova}." (status anterior e novo iguais ao atual).

Flashes: "Denúncia aprovada e publicada.", "Denúncia rejeitada.", "Status alterado para {rótulo}.", "Prioridade alterada.", "Comentário registrado.".

**Fila de moderação** (`agente/moderacao.php`): abas por status com a contagem de cada uma (Pendentes, Abertas, Em andamento, Resolvidas, Rejeitadas); filtros por busca, categoria, bairro e prioridade; tabela ordenável (título, categoria, bairro, autor, enviada em, prioridade, responsável); 20 por página. Ordem padrão: **pendentes** das mais antigas para as mais novas (quem esperou mais vem primeiro); **demais abas** por prioridade (urgente → baixa) e depois as mais antigas.

## Pontos de atenção na revisão

1. **Dois agentes ao mesmo tempo** (um aprova e o outro rejeita a mesma pendente): só a primeira ação vale; a segunda recebe a mensagem de conflito. Teste `mudar_status_conflito`.
2. **Transição forjada no `POST`** (ex.: `rejeitada → aberta`, `pendente → resolvida`, status inexistente): recusada. Teste `transicoes_permitidas`.
3. **Cidadão chamando `agente/acao.php`** direto: barrado por `exigir_nivel`. Verificação no navegador.
4. **Autor editando no instante da aprovação** (item adiado da etapa 4): `atualizar_denuncia` e a exclusão do cidadão passam a exigir `status = 'pendente'` e o `autor_id` no próprio SQL. Testes `atualizar_denuncia_so_pendente` e `excluir_denuncia_pendente_so_do_autor`.
5. **Histórico completo:** cada ação gera exatamente uma linha, com quem fez, status anterior, status novo e comentário. Testes de cada ação conferem o histórico.

---

### Task 1 (Tarefa 1): Ajustes adiados (corrida com a aprovação e sessão no ver.php)

**Arquivos:**
- Modificar: `includes/denuncias.php` (`atualizar_denuncia`), `includes/fotos.php` (nova `excluir_denuncia_pendente`), `denuncias/editar.php`, `denuncias/excluir.php`, `denuncias/ver.php` e `denuncias/index.php` (sincronizar a sessão antes de calcular permissões)
- Teste: `tests/test_denuncias.php`, `tests/test_fotos.php`

**Interfaces:**
- Produz:
  - `atualizar_denuncia(mysqli $conn, int $id, int $autor_id, array $limpos): bool`: `UPDATE ... WHERE id = ? AND autor_id = ? AND status = 'pendente'`; retorna se gravou;
  - `excluir_denuncia_pendente(mysqli $conn, int $id, int $autor_id): bool`: a mesma condição no `DELETE`, apagando os arquivos só se excluiu. `excluir_denuncia` continua existindo para uso interno e nos testes;
  - `editar.php` e `excluir.php`: quando retornar `false`, flash "Esta denúncia não pode mais ser alterada.";
  - `ver.php` e `index.php` chamam `sincronizar_sessao($conn)` antes de `usuario_logado()`.

- [ ] **Passo 1: testes** `atualizar_denuncia_so_pendente` (grava na pendente do autor; retorna `false` e não muda nada se a denúncia estiver `aberta` ou se o `autor_id` for outro) e `excluir_denuncia_pendente_so_do_autor` (não exclui a aberta nem a de outro autor; exclui a pendente do autor e apaga os arquivos). O teste atual `atualizar_denuncia_grava` passa a usar a nova assinatura.
- [ ] **Passo 2: rodar e ver falhar.**
- [ ] **Passo 3: implementar.**
- [ ] **Passo 4: rodar e ver passar.** Esperado: `110 testes, 0 falhas`.
- [ ] **Passo 5: commit** (Bruno): `git add includes denuncias tests docs` e `git commit -m "Edição e exclusão do cidadão só enquanto pendente, conferido no SQL"`.

---

### Task 2 (Tarefa 2): Regras da moderação

**Arquivos:**
- Criar: `includes/moderacao.php` (inclui `fotos.php`)
- Teste: `tests/test_moderacao.php`

**Interfaces:**
- Produz:
  - `const PRIORIDADES = ['urgente', 'alta', 'media', 'baixa']` (ordem da fila), `const TRANSICOES` (a tabela acima, `[de => [para, ...]]`);
  - `transicao_permitida(string $de, string $para): bool`;
  - `pode_moderar(array $denuncia, ?array $usuario): bool`: agente ou admin, e não é o autor;
  - `aprovar_denuncia(mysqli $conn, int $id, int $agente_id, string $prioridade, string $comentario): ?string`, `rejeitar_denuncia(mysqli, int $id, int $agente_id, string $motivo): ?string`, `mudar_status(mysqli, int $id, int $agente_id, string $de, string $para, string $comentario): ?string`, `mudar_prioridade(mysqli, int $id, int $agente_id, string $de_status, string $prioridade): ?string`, `comentar_denuncia(mysqli, int $id, int $agente_id, string $de_status, string $comentario): ?string`. Todas validam, gravam numa transação (a denúncia com `WHERE id = ? AND status = ?` + a linha do histórico) e retornam `null` quando deu certo ou a mensagem de erro da tabela;
  - `listar_fila(mysqli $conn, string $status, array $filtros, array $ordem, array $paginacao): array` e `contar_fila(mysqli, string $status, array $filtros): int` (filtros: `busca`, `categoria_id`, `bairro_id`, `prioridade`; cada linha traz autor, responsável e `total_fotos`);
  - `resumo_fila(mysqli $conn): array` (`[status => quantidade]` dos cinco status, para as abas).

- [ ] **Passo 1: testes** (`tests/test_moderacao.php` cria um cidadão, um agente e denúncias próprias, e apaga tudo no fim):
  - `transicoes_permitidas`: as da tabela valem; `rejeitada → aberta`, `pendente → resolvida`, `aberta → pendente` e `xyz → aberta` não;
  - `pode_moderar`: agente e admin sim; cidadão e visitante não; agente que é o autor não;
  - `aprovar_denuncia_publica`: status `aberta`, prioridade gravada, `publicado_em` preenchido, `agente_id` = o agente, e 1 linha nova no histórico (`pendente → aberta`, "Denúncia aprovada e publicada." quando sem comentário);
  - `aprovar_exige_prioridade`: `'altissima'` → "Escolha uma prioridade." e nada muda;
  - `rejeitar_denuncia_grava_motivo` e `rejeitar_exige_motivo` (`'ok'` → mensagem do motivo);
  - `mudar_status_resolvida_grava_data` e `reabrir_limpa_data`;
  - `mudar_status_exige_comentario`;
  - `mudar_status_transicao_proibida`: `aberta → pendente` → "Esta mudança de status não é permitida.";
  - `mudar_status_conflito`: com o status esperado errado (a denúncia já está `rejeitada`, mas o formulário diz `pendente`) → mensagem de conflito, e nem a denúncia nem o histórico mudam;
  - `mudar_prioridade_registra_historico` ("Prioridade alterada de Média para Urgente.", status anterior e novo iguais);
  - `comentar_nao_muda_status`;
  - `listar_fila_e_resumo`: a aba `pendente` traz só pendentes, da mais antiga para a mais nova; a aba `aberta` ordena urgente antes de baixa; o filtro de prioridade funciona; o resumo bate com as contagens.
- [ ] **Passo 2: rodar e ver falhar.**
- [ ] **Passo 3: implementar.**
- [ ] **Passo 4: rodar e ver passar.** Esperado: `124 testes, 0 falhas`.
- [ ] **Passo 5: commit** (Bruno): `git add includes tests` e `git commit -m "Regras da moderação: aprovar, rejeitar, status, prioridade e histórico"`.

---

### Task 3 (Tarefa 3): Fila de moderação

**Arquivos:**
- Criar: `agente/moderacao.php`
- Modificar: `assets/css/estilo.css`

**Comportamento:** abas (links `?status=`) com o rótulo e a contagem; filtros (busca, categoria, bairro, prioridade) num formulário `GET` que mantém a aba; tabela ordenável com `link_ordenar` (padrões da seção "Fila de moderação"); o título leva para `denuncias/ver.php?id=`; selo de prioridade nas abas publicadas; denúncia do próprio usuário marcada "Sua denúncia" (ele não pode avaliá-la). Estado vazio na aba Pendentes: "Nenhuma denúncia aguardando avaliação."; nas outras: "Nenhuma denúncia com esses filtros.".

- [ ] **Passo 1: implementar** a página e o CSS.
- [ ] **Passo 2:** `php -l` e `tests/run.php` (Esperado: `124 testes, 0 falhas`).
- [ ] **Passo 3: verificar no navegador** como agente de teste: abas e contagens, filtros, ordenação e paginação; como cidadão, `agente/moderacao.php` é barrado; 375 px e console.
- [ ] **Passo 4: commit** (Bruno): `git add agente assets` e `git commit -m "Fila de moderação com abas, filtros e ordenação"`.

---

### Task 4 (Tarefa 4): Painel de moderação na página da denúncia

**Arquivos:**
- Criar: `agente/acao.php` (só `POST` + CSRF; ações `aprovar`, `rejeitar`, `status`, `prioridade`, `comentar`)
- Modificar: `denuncias/ver.php` (painel "Moderação" para quem `pode_moderar`), `assets/css/estilo.css`

**Comportamento:**
- **ver.php:** para quem `pode_moderar`, um painel ao lado dos dados com o que a tabela de transições permite no status atual: na pendente, "Aprovar e publicar" (prioridade + comentário opcional) e "Rejeitar" (motivo); nas publicadas, "Mudar status" (só as opções permitidas + comentário), "Prioridade" e "Comentar". Cada formulário envia também o `status_atual` que a página mostrou (é ele que detecta o conflito). Para o agente que é o autor, o painel mostra só "Você não pode avaliar uma denúncia que você mesmo enviou.".
- **acao.php:** `exigir_nivel(['agente', 'admin'])`; busca a denúncia; confere `pode_moderar`; chama a função da Tarefa 2; com erro, flash `danger` com a mensagem; com sucesso, o flash da tabela. Sempre volta para `denuncias/ver.php?id=`.

- [ ] **Passo 1: implementar.**
- [ ] **Passo 2:** `php -l` e `tests/run.php` (Esperado: `124 testes, 0 falhas`).
- [ ] **Passo 3: verificar no navegador** com um cidadão e um agente de teste: o cidadão envia uma denúncia; o agente a vê na fila, aprova com prioridade alta (ela aparece na página inicial e na lista pública), muda para "em andamento" com comentário, troca a prioridade, comenta e resolve; o cidadão vê o histórico completo na página da denúncia e em "Minhas denúncias"; outra denúncia é rejeitada com motivo e o cidadão vê o motivo; abrir a mesma pendente em duas abas e agir nas duas (a segunda recebe a mensagem de conflito); `POST` forjado do cidadão em `agente/acao.php` é barrado; 375 px e console. Ao final, apagar do banco real os dados de teste.
- [ ] **Passo 4: commit** (Bruno): `git add agente denuncias assets` e `git commit -m "Painel de moderação na página da denúncia"`.

---

### Task 5 (Tarefa 5): Revisão, push e pull request

- [ ] Revisão final da branch por um revisor independente, com correção dos itens importantes (TDD), mais um commit se necessário.
- [ ] (Bruno) `git push -u origin etapa-5-moderacao`, abrir o PR "Etapa 5 – Moderação", fazer o merge, apagar a branch no GitHub, `git switch main`, `git pull` e `git branch -d etapa-5-moderacao`.
