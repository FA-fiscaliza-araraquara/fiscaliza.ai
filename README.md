# Fiscaliza.ai

Plataforma web para os moradores de **Araraquara-SP** avisarem a prefeitura sobre problemas na cidade: buracos, postes apagados, vazamentos, esgoto, mato alto, lixo e entulho, focos de dengue e outros.

O cidadão denuncia o problema com fotos, um agente da prefeitura confere se o relato é verdadeiro e o publica, e todos acompanham cada passo até a solução.

> Projeto de Curricularização da Extensão – Programação Web (PHP) e Banco de Dados (MySQL)
> Análise e Desenvolvimento de Sistemas – 4º semestre – Fatec Araraquara
> Professor: Me. Leonardo José de Lima Ferrucci

![Página inicial do Fiscaliza.ai](docs/imagens/inicio.png)

## Autores

- Bruno Perez
- Gustavo Andriani
- Luccas Julio
- Matheus Becassi

## Documentação

| Documento | Arquivo |
|---|---|
| Manual de utilização (com capturas de tela de cada operação) | [PDF](docs/Manual_Fiscaliza.ai.pdf) · [Word](docs/Manual_Fiscaliza.ai.docx) |
| Relatório do projeto (com o código-fonte completo e o script do banco nos anexos) | [PDF](docs/Relatorio_Fiscaliza.ai.pdf) · [Word](docs/Relatorio_Fiscaliza.ai.docx) |
| Diagrama do banco de dados | [PNG](docs/diagrama_banco.png) |
| Script de geração do banco | [database/fiscaliza.sql](database/fiscaliza.sql) |
| Vídeo do sistema funcionando | [Dailymotion](https://www.dailymotion.com/video/k3SblYKKEbKC6INs9Y2) |

## O que o sistema faz

| Quem usa | O que pode fazer |
|---|---|
| **Visitante** (sem conta) | Ver os problemas publicados, procurar pelo bairro, filtrar e acompanhar o andamento de cada um. |
| **Cidadão** (16 anos ou mais) | Criar conta, denunciar em 3 passos com até 5 fotos, acompanhar em "Minhas denúncias", editar ou excluir enquanto aguarda avaliação e cuidar das fotos (enviar, legenda, trocar, remover). |
| **Agente** (prefeitura) | Avaliar as denúncias (publicar com prioridade ou recusar com motivo), atualizar o andamento, comentar e ver os relatórios. |
| **Administrador** | Tudo o que o agente faz, mais cadastrar usuários, tipos de problema e bairros, e ver os relatórios de usuários e de desempenho dos agentes. |

Ciclo de uma denúncia: **Aguardando avaliação → Publicada → Em andamento → Resolvida** (ou **Recusada**, com o motivo). Cada mudança fica registrada nas "Respostas da prefeitura" e aparece no quadro **Em que pé está** da página da denúncia.

| Denunciar um problema | Página da denúncia | Avaliar denúncias (equipe) |
|---|---|---|
| ![Formulário em 3 passos](docs/imagens/denunciar.png) | ![Quadro Em que pé está](docs/imagens/denuncia.png) | ![Fila de avaliação](docs/imagens/avaliar.png) |

### Acessibilidade

- Botões **A+ / A− / Alto contraste** em todas as páginas (a escolha fica guardada no navegador).
- Linguagem simples, situações sempre com ícone e texto, além da cor.
- Contraste de cores no padrão WCAG AA, navegação completa pelo teclado e atalho "Pular para o conteúdo".
- Layout que se ajusta ao celular.

## Tecnologias

- **PHP 8, exclusivamente procedural**: sem classes, objetos, exceções (`try/catch`) ou funções anônimas.
- **MariaDB / MySQL** com a extensão `mysqli` em estilo procedural e prepared statements em todas as consultas com dados do usuário.
- **Bootstrap 5.3**, Bootstrap Icons e a fonte Atkinson Hyperlegible.
- JavaScript só para conforto na tela. Nenhuma regra depende dele.
- XAMPP para rodar localmente.

### Segurança

- Senha com SHA-256 e salt derivado do login (e-mail).
- Prepared statements em todas as consultas com dados do usuário.
- Toda saída passa por `htmlspecialchars` (prevenção de XSS) e as entradas são validadas no servidor.
- Token anti-CSRF em todos os formulários.
- Três níveis de usuário, com a permissão conferida em cada página.
- Fotos com o tipo conferido pelo conteúdo, nome aleatório e pasta sem execução de PHP.

## Instalação

1. Instale o [XAMPP](https://www.apachefriends.org/) (PHP 8 e MariaDB 10.4 ou superior) e inicie os módulos **Apache** e **MySQL**.
2. Coloque o projeto em `C:\xampp\htdocs\fiscaliza`. Dá para descompactar o .zip entregue ou clonar o repositório:
   ```
   cd C:\xampp\htdocs
   git clone https://github.com/FA-fiscaliza-araraquara/fiscaliza.ai.git fiscaliza
   ```
3. Acesse `http://localhost/phpmyadmin`, abra **Importar**, selecione o arquivo `database/fiscaliza.sql` e clique em **Importar**. O script cria o banco `fiscaliza` com as tabelas, 21 categorias, 281 bairros de Araraquara e o administrador.
4. Se o seu MySQL tiver senha ou outro usuário, ajuste as constantes no começo de `config/conexao.php`.
5. No `php.ini` (XAMPP Control Panel → Apache → Config), confirme `upload_max_filesize = 2M` (ou maior) e `post_max_size = 12M` (ou maior) e reinicie o Apache.
6. Acesse **http://localhost/fiscaliza**.

## Primeiro acesso

| Campo  | Valor                |
|--------|----------------------|
| E-mail | `admin@fiscaliza.ai` |
| Senha  | `Admin@123`          |

Depois de entrar, troque a senha e cadastre os agentes em **Administração → Usuários**. Os cidadãos criam a própria conta em **Criar conta**.

## Testes automatizados

São 160 testes escritos em PHP procedural. Eles rodam num banco separado (`fiscaliza_teste`), recriado a cada execução, e não mexem nos dados do sistema:

```
cd C:\xampp\htdocs\fiscaliza
C:\xampp\php\php.exe tests/run.php
```

O resultado esperado é `160 testes, 0 falhas`.

## Estrutura das pastas

| Pasta | Conteúdo |
|---|---|
| `config/` | Conexão com o banco e funções de tratamento de erros |
| `includes/` | Regras do sistema (usuários, denúncias, fotos, moderação, relatórios, segurança) e o cabeçalho e o rodapé comuns |
| `auth/` | Criar conta, entrar e sair |
| `denuncias/` | Denunciar, editar, fotos, Minhas denúncias, lista pública e página da denúncia |
| `agente/` | Fila de avaliação e ações de moderação |
| `admin/` | Usuários, categorias e bairros |
| `relatorios/` | Relatórios ordenáveis e imprimíveis |
| `assets/` | Estilos (CSS) e scripts (JS) |
| `uploads/` | Fotos enviadas (sem execução de PHP) |
| `database/` | Script de geração do banco |
| `tests/` | Testes automatizados (bloqueados para o navegador) |
| `docs/` | Relatório, manual, diagrama e imagens |

## Declaração de uso de Inteligência Artificial

Este projeto foi desenvolvido com o apoio de uma ferramenta de Inteligência Artificial: o **Claude Code** (assistente de programação da Anthropic, com o modelo Claude).

A IA foi usada para:

- planejar as etapas de desenvolvimento e organizar as tarefas;
- escrever e revisar o código PHP, o SQL, o CSS e o JavaScript;
- escrever os testes automatizados e procurar erros;
- gerar e revisar a documentação (relatório, manual, README e capturas de tela).

O grupo definiu o tema, os requisitos e as regras do sistema, tomou as decisões ao longo do projeto, testou o sistema, revisou o resultado de cada etapa e fez os commits no repositório. A responsabilidade pelo conteúdo entregue é dos autores.
