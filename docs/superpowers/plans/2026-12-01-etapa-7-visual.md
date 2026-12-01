# Etapa 7 – Novo visual (simples para todas as idades): plano de implementação

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Objetivo:** aplicar ao site inteiro o visual aprovado nas maquetes (caminho B + Araraquara): fácil para qualquer morador, dos mais novos aos mais velhos, moderno sem perder a cara de serviço público. **Só aparência e textos**: as regras, as permissões e a segurança das etapas 1 a 6 não mudam.

**Referência visual aprovada:** as 6 maquetes (Início, Entrar, Denunciar, Página da denúncia, Avaliar denúncias, Relatório) mostradas ao Bruno em 2026-12-01.

**Tecnologias:** PHP 8.2 procedural (sem mudança), Bootstrap 5.3 como base (grade, modal, formulários), tema próprio em `assets/css/estilo.css`, fonte **Atkinson Hyperlegible** (Google Fonts, feita para baixa visão), Bootstrap Icons, um JS pequeno sem bibliotecas para acessibilidade e para a animação.

## Decisões de design (aprovadas)

**Paleta** (substitui o azul-petróleo e o laranja antigos):

| Nome | Cor | Uso |
|---|---|---|
| azul | `#0a7fc9` | cabeçalho, topo da página inicial |
| azul-escuro | `#065a91` | botões secundários, links, números dos passos |
| azul-tinta | `#0a3d62` | faixa de acessibilidade, rodapé, textos em fundo claro |
| azul-claro | `#e3f3fc` | ícones e cabeçalhos de tabela |
| laranja | `#ff8c1a` (texto `#2b1400` por cima) | **só** a ação principal de cada tela e o carrinho |
| fundo / linha / texto | `#f3f5f8` / `#dde2e8` / `#1c2530` | página, bordas, texto |
| verde, âmbar, vermelho, cinza (claros e escuros) | como nas maquetes | selos de situação |

**Regras de usabilidade (valem para todas as telas):**
- Letra base de **18 px**; títulos de 34 px; nada abaixo de 15 px.
- Botões com pelo menos **48 px** de altura, sempre com **ícone e texto**. O texto começa com um verbo e diz o que acontece ("Enviar denúncia", "Avaliar", "Salvar alterações").
- **Uma** ação principal laranja por tela. O resto é azul ou só contorno.
- Situação sempre com **cor + ícone + texto** (nunca só a cor).
- Foco do teclado bem visível (contorno laranja de 3 px).
- Animações respeitam "reduzir movimento" do sistema, e o carrinho tem botão de pausar.

**Faixa no topo de todas as páginas:** aviso "Este canal não atende emergências. Em caso de risco, ligue 199 (Defesa Civil) ou 193 (Bombeiros)." (na área da equipe: "Área da equipe da prefeitura"), e os botões **A+ Aumentar letra**, **A− Diminuir** e **Alto contraste**. A escolha fica guardada no navegador (`localStorage`) e vale para todas as páginas.

**Linguagem simples (textos que mudam):**

| Antes | Depois |
|---|---|
| Moderação (menu e título) | Avaliar denúncias |
| Denúncias (menu) | Problemas da cidade |
| Nova denúncia | Denunciar um problema |
| status `pendente` | Aguardando avaliação |
| status `aberta` | Publicada |
| status `rejeitada` | Recusada |
| (em andamento e resolvida continuam iguais) | |
| Prioridade (para o cidadão) | Urgência |

**Identidade de Araraquara:** a ilustração própria do horizonte da cidade (sol da Morada do Sol, torres da Igreja Matriz, refletores da Arena da Fonte Luminosa, locomotiva e laranjeiras) grande na página inicial, com o carrinho laranja parando em cada ponto, e numa faixa fina abaixo do cabeçalho nas outras páginas. Fotos reais ficam para depois (só fotos do grupo ou com licença livre).

## Restrições globais

- Nenhuma regra de negócio, permissão, validação ou consulta de segurança muda. Os **143 testes** continuam passando, e o roteiro ponta a ponta (59 verificações) é rodado de novo no fim, com os textos atualizados.
- PHP procedural, `e()` em toda saída, CSRF em todo `POST` (iguais às etapas anteriores).
- Os comandos `git` de cada tarefa são executados pelo Bruno.

## Pontos de atenção na revisão

1. **Contraste:** todo texto sobre cor passa em WCAG AA (4,5:1; 3:1 para texto grande), inclusive no alto contraste. Verificado com um cálculo no navegador na Tarefa 6.
2. **Celular (375 px):** nenhuma página com rolagem lateral; os quadrados de tipo de problema e os botões continuam fáceis de tocar.
3. **Teclado:** dá para usar os quadrados de tipo de problema, as abas e os botões de acessibilidade só com Tab, Espaço e Enter.
4. **Animação:** pausa funciona; com "reduzir movimento" o carrinho fica parado.
5. **Impressão dos relatórios** continua mostrando só a tabela (a faixa e o cabeçalho novos também somem na impressão).

---

### Task 1 (Tarefa 1): Base do novo visual

**Arquivos:** `assets/css/estilo.css` (reescrito com a paleta e as regras acima), `assets/js/acessibilidade.js` (novo), `includes/cabecalho.php`, `includes/rodape.php`, `includes/denuncias.php` (`rotulo_status`), `tests/test_denuncias.php`.

- [ ] **Passo 1: teste** `rotulo_status_linguagem_simples`: `pendente` → "Aguardando avaliação", `aberta` → "Publicada", `rejeitada` → "Recusada", `em_andamento` → "Em andamento", `resolvida` → "Resolvida".
- [ ] **Passo 2: rodar e ver falhar.** Depois implementar e ver passar.
- [ ] **Passo 3:** cabeçalho novo (faixa de acessibilidade/emergência, marca com o sol, menu com os nomes novos e ícones, nome do usuário e Sair), faixa fina do horizonte, rodapé novo, CSS base (fonte, cores, botões, campos, selos, cartões, tabelas, foco, alto contraste, impressão) e o JS de acessibilidade.
- [ ] **Passo 4: verificar** todas as páginas abrindo, com a faixa funcionando (A+, A−, contraste, lembrando a escolha). Esperado: `144 testes, 0 falhas`.
- [ ] **Passo 5: commit** (Bruno): `git add assets includes tests docs` e `git commit -m "Novo visual: base, cabeçalho com acessibilidade e linguagem simples"`.

### Task 2 (Tarefa 2): Página inicial

**Arquivos:** `index.php`, `assets/js/carrinho.js` (novo), `includes/denuncias.php` (`filtro_publicas`), `tests/test_denuncias.php`.

- [ ] **Passo 1: teste** `listar_publicas_busca_por_bairro`: a busca também encontra pelo **nome do bairro** (a busca "Problemas pelo nome do bairro" da página inicial leva para a lista pública com `?busca=`).
- [ ] **Passo 2:** ver falhar, implementar, ver passar (`145 testes`).
- [ ] **Passo 3:** topo com a ilustração e o carrinho (pausa e "reduzir movimento"), saudação ("Olá, {nome}!" ou "Olá!"), busca por bairro, os três cartões de tarefa (o de denunciar em laranja; para visitante ele leva ao login), "Como funciona", "Resolvidos recentemente" e os números.
- [ ] **Passo 4: commit** (Bruno): `git add index.php assets includes tests` e `git commit -m "Nova página inicial com Araraquara e o carrinho"`.

### Task 3 (Tarefa 3): Entrar e criar conta

**Arquivos:** `auth/login.php`, `auth/cadastro.php`, CSS.

- [ ] Layout em duas colunas da maquete (formulário + painel azul "Com a sua conta você pode"), botão "Mostrar" na senha, textos simples ("Entrar na sua conta", "Criar minha conta", "Quem tem 16 anos ou mais pode criar conta.").
- [ ] **Commit** (Bruno): `git add auth assets` e `git commit -m "Novo visual: entrar e criar conta"`.

### Task 4 (Tarefa 4): Telas do cidadão e do público

**Arquivos:** `denuncias/nova.php`, `editar.php`, `includes/form_denuncia.php`, `denuncias/ver.php`, `denuncias/minhas.php`, `denuncias/index.php`, CSS.

- [ ] **Denunciar um problema:** os 3 passos numerados; tipo de problema em **quadrados com ícone** (botões de rádio acessíveis, mostrando os 7 mais comuns e "Ver outros tipos" abrindo os demais); bairro; fotos com prévia; resumo "Confira antes de enviar" ao lado.
- [ ] **Página da denúncia:** barra de progresso (Enviada → Conferida e publicada → Em andamento → Resolvida; recusada mostra o motivo), "Respostas da prefeitura" em linha do tempo, galeria, "Onde fica".
- [ ] **Minhas denúncias e Problemas da cidade:** novo estilo de tabela e de cartões, mantendo filtros e ordenação.
- [ ] **Commit** (Bruno): `git add denuncias includes assets` e `git commit -m "Novo visual: denunciar, página da denúncia e listas"`.

### Task 5 (Tarefa 5): Área da equipe

**Arquivos:** `agente/moderacao.php`, `includes/painel_moderacao.php`, `admin/*.php`, `relatorios/*.php`, `includes/relatorio_ui.php`, CSS; `includes/moderacao.php` + teste para `dias_esperando()`.

- [ ] **Teste** `dias_esperando`: hoje → "Enviada hoje", 1 dia → "Esperando há 1 dia", 5 dias → "Esperando há 5 dias".
- [ ] **Avaliar denúncias:** resumo em números, abas em pílulas com contagem, filtros, cada denúncia como cartão (foto, tipo, bairro, "Esperando há X dias" em laranja, botão Avaliar), "Ordenar por" mantendo a ordenação.
- [ ] Painel de avaliação na página da denúncia, administração e relatórios no novo estilo (filtros num quadro, etiquetas, tabela com setas e totais).
- [ ] **Commit** (Bruno): `git add agente admin relatorios includes assets tests` e `git commit -m "Novo visual: área da equipe e relatórios"`.

### Task 6 (Tarefa 6): Verificação geral, revisão e pull request

- [ ] Roteiro ponta a ponta de novo (textos atualizados), 375 px em todas as páginas, alto contraste, teclado, contraste WCAG, impressão.
- [ ] Revisão independente, correções importantes, commit se necessário.
- [ ] (Bruno) push, PR "Etapa 7 – Novo visual", merge, apagar a branch.
