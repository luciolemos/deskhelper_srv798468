O arquivo `.env` fica na raiz do projeto e é carregado por `public/index.php` com `Dotenv::createImmutable(...)->safeLoad()`. A documentação usa apenas exemplos fictícios; os valores privados da instalação não são exibidos aqui.

## Endereços e ambiente

| Variável | Efeito |
|---|---|
| `APP_ENV` | `production` desativa detalhes de erro na resposta e ativa registro de erros; `test` direciona o logger para stderr |
| `APP_BASE_PATH` | Prefixo das rotas e dos recursos, como `/deskhelper`; vazio para execução local na raiz |
| `APP_URL` | URL absoluta usada no link e na imagem do e-mail de recuperação; inclui o subdiretório, quando houver |
| `APP_DB_PATH` | Caminho do arquivo SQLite; prefira um caminho absoluto para uma instalação estável |

`APP_BASE_PATH` não recebe domínio. `APP_URL` recebe protocolo, domínio e base, sem acrescentar `/login` nem `/reset-password`. Exemplo coerente: base `/deskhelper` e URL `https://example.com/deskhelper`.

Se `APP_DB_PATH` estiver vazio, o nome do banco deriva de `APP_BASE_PATH`; sem base, deriva do nome do diretório do projeto. Neste projeto, base vazia ou `/deskhelper` resulta em `var/data/deskhelper.sqlite`. Alterar a base sem fixar o caminho do banco pode fazer a aplicação abrir outro arquivo.

## Credenciais iniciais

| Variável | Uso |
|---|---|
| `ADMIN_USER` | Usuário inicial do dashboard herdado e alternativa para o nome do administrador do service desk |
| `ADMIN_PASS` | Senha usada na criação inicial dos administradores |
| `DESKHELPER_ADMIN_EMAIL` | E-mail de login do primeiro administrador do service desk |
| `DESKHELPER_ADMIN_NAME` | Nome de exibição desse administrador |

Essas variáveis alimentam a inicialização. Com `users` já populada, o seed não altera contas, senhas ou perfis. Para trocar a senha de uma conta existente, use Minha conta ou a recuperação por e-mail.

## Transporte e destinatários de e-mail

| Variável | Uso |
|---|---|
| `MAILER_DSN` | Transporte, servidor, porta e credenciais utilizados pelo Symfony Mailer |
| `MAIL_FROM` | Remetente das mensagens de recuperação e contato |
| `CONTACT_TO` | Destinatário do formulário administrativo de contato |
| `APP_URL` | Base do link de recuperação; não define o destinatário |

Exemplo fictício de SMTP:

```dotenv
MAILER_DSN="smtp://usuario%40example.com:SENHA_CODIFICADA@smtp.example.com:587"
MAIL_FROM="Deskhelper <deskhelper@example.com>"
CONTACT_TO="suporte@example.com"
```

Codifique os componentes de usuário e senha com percent-encoding quando tiverem caracteres reservados: `@` vira `%40`, `:` vira `%3A` e `#` vira `%23`. Não codifique o DSN inteiro. Use host, porta e modalidade TLS informados pelo provedor; o exemplo não contém credenciais funcionais.

O transporte instalado negocia STARTTLS quando o servidor SMTP o oferece; `smtps://` seleciona TLS desde a conexão. Confira a compatibilidade da porta com o esquema escolhido. O tópico “Envio de e-mail” explica a diferença entre envio, aceitação pelo provedor e chegada à caixa postal.

## Aparência inicial

| Variável | Valores aceitos | Padrão do código |
|---|---|---|
| `APP_DEFAULT_THEME` | `blue`, `red`, `green`, `violet`, `amber` | `amber` |
| `APP_DEFAULT_MODE` | `light`, `dark` | `light` |
| `APP_DEFAULT_DARK_INTENSITY` | `neutral`, `vivid` | `neutral` |

Valores inválidos são substituídos pelos padrões. Preferências já gravadas no `localStorage` do navegador prevalecem sobre os padrões do ambiente.

## Exemplo para uma publicação

```dotenv
APP_ENV=production
APP_BASE_PATH=/deskhelper
APP_URL="https://example.com/deskhelper"
APP_DB_PATH="/var/www/deskhelper/var/data/deskhelper.sqlite"

APP_DEFAULT_THEME=amber
APP_DEFAULT_MODE=light
APP_DEFAULT_DARK_INTENSITY=neutral

ADMIN_USER=administrador
ADMIN_PASS="SUBSTITUA_POR_UMA_SENHA_FORTE"
DESKHELPER_ADMIN_EMAIL=admin@example.com
DESKHELPER_ADMIN_NAME="Administrador Deskhelper"

MAILER_DSN="smtp://usuario%40example.com:SENHA_CODIFICADA@smtp.example.com:587"
MAIL_FROM="Deskhelper <deskhelper@example.com>"
CONTACT_TO="suporte@example.com"
```

Adapte domínio, caminhos e credenciais antes do uso. Não versione o `.env` nem copie seus valores para chamados, screenshots ou documentação. Atualize `.env.example` quando novas variáveis forem introduzidas no código.

## Aplicar e diagnosticar mudanças

O `.env` é lido durante a inicialização da requisição. Variáveis já fornecidas ao ambiente têm prioridade devido ao carregamento imutável; confira também a configuração do serviço quando um valor aparentemente não mudar. Processos persistentes de desenvolvimento ou teste podem precisar ser reiniciados.

O fuso das datas apresentadas pela aplicação está definido em `app/routes.php` como `America/Fortaleza`. Não há uma variável de fuso no `.env` implementada atualmente.
