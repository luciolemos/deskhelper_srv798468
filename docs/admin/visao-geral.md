O **Deskhelper** é o service desk interno do **16º Batalhão de Infantaria Motorizado**. Ele reúne solicitações de suporte, responsáveis e histórico de atendimento em uma aplicação web, acessível após cadastro e aprovação.

## O que o projeto faz

- Recebe solicitações de acesso e permite que administradores aprovem, rejeitem ou desativem contas.
- Organiza usuários em perfis de usuário, operador e administrador.
- Registra chamados com título, descrição, categoria, setor solicitante e prioridade.
- Permite atribuir responsáveis, acompanhar status e conversar pelos comentários do ticket.
- Exibe indicadores, backlog e distribuição de chamados por categoria e responsável.
- Resume pendências no sininho administrativo, destacando prioridade alta em vermelho, falta de responsável em âmbar e cadastros pendentes em azul, com links para as listas filtradas.
- Permite atualizar a conta, a senha e a foto de perfil.
- Recupera senhas por link enviado por e-mail e oferece um formulário administrativo de contato.

O acompanhamento dos chamados acontece nas telas do sistema. Os fluxos de e-mail implementados são recuperação de senha e contato; abrir um chamado, aprovar uma conta ou mudar um status não dispara automaticamente uma mensagem de e-mail.

## Como o atendimento acontece

1. A pessoa solicita acesso e aguarda a aprovação de um administrador.
2. Após o login, abre um ticket e informa o problema e o setor solicitante.
3. O administrador acompanha a fila e atribui o atendimento a um responsável.
4. O operador trata os tickets atribuídos a ele e registra o andamento.
5. O solicitante acompanha o status e complementa as informações pelos comentários.

O administrador acompanha todos os tickets. Os demais perfis têm visibilidade limitada aos próprios chamados e, no caso dos operadores, também aos chamados atribuídos a eles.

## Tecnologias utilizadas

| Componente | Uso no projeto |
|---|---|
| PHP e Slim 4 | Inicialização, rotas HTTP, validações e regras de acesso |
| Twig | Templates das páginas e componentes compartilhados |
| PHP-DI | Construção e injeção de serviços e repositórios |
| SQLite e PDO | Persistência em arquivo, sem serviço MySQL |
| Symfony Mailer | Envio de e-mail pelo transporte definido no ambiente |
| phpdotenv | Leitura das variáveis do arquivo `.env` |
| Monolog | Registro de erros da aplicação |
| CommonMark | Conversão desta documentação de Markdown para HTML |
| PHPUnit, PHPStan e Playwright | Testes de aplicação, análise estática e testes no navegador |

As versões exatas das dependências estão em `composer.lock` e `package-lock.json`.

## Organização dos arquivos

| Caminho | Responsabilidade |
|---|---|
| `public/index.php` | Entrada HTTP e inicialização da aplicação |
| `app/routes.php` e `app/routes/` | Auxiliares compartilhados e módulos de rotas |
| `app/dependencies.php` | Serviços, Twig e conexões com o banco |
| `app/settings.php` | Tratamento de erros e destino dos logs |
| `src/Application/Middleware/` | Sessão, autenticação e autorização por perfil |
| `src/Application/Security/` | Limites de login e recuperação de senha |
| `src/Application/Notification/` | Serviço de envio do formulário de contato |
| `src/Infrastructure/Persistence/Deskhelper/` | Estrutura do banco e repositórios de usuários e tickets |
| `templates/` e `public/assets/` | Páginas, estilos, scripts e imagens |
| `docs/deskhelper-schema.sql` | Estrutura SQL inicial do service desk |
| `docs/admin/` | Conteúdo destas páginas de documentação |
| `tests/` e `scripts/` | Testes automatizados e ambiente descartável de validação |

## Relação com o painel herdado

O repositório mantém módulos `legacy-*` do antigo dashboard de grupos, subgrupos e cards. Esse painel usa tabelas como `admins`, `groups`, `sections` e `cards`; seu login fica em `/admin/login`.

A administração do service desk usa `/login`, `/app`, `/admin/users` e o usuário da tabela `users` com perfil `admin`. As sessões de autenticação são distintas. Estar autenticado no painel herdado não concede acesso à documentação administrativa do Deskhelper.

`docs/dashboard-legado.md` e o guia antigo `docs/sqlite-operacao.md` tratam do painel herdado. Para usuários, chamados e recuperação de senha, utilize os tópicos desta documentação.
