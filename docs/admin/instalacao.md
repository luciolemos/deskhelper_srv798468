Este roteiro descreve uma instalação nova. Em uma atualização, preserve o `.env`, o banco existente e os arquivos enviados pelos usuários.

## Requisitos

O `composer.json` declara **PHP 8.2 ou superior** e exige JSON, PDO e PDO SQLite. O projeto também utiliza funções de `mbstring`; confira todas as exigências das dependências no ambiente de destino. O README registra validação com PHP 8.4 e Composer 2.

É necessário um servidor web com PHP, ou o servidor embutido para desenvolvimento. Node.js e npm são usados nos testes de navegador; a aplicação PHP não depende de um processo Node em execução.

```bash
php -v
composer --version
composer install
composer check-platform-reqs
```

Use `composer install` para respeitar as versões do arquivo de lock. Execute os comandos na raiz da cópia do projeto e com o PHP correspondente ao ambiente que atenderá as requisições web.

## Preparar o ambiente

1. Disponibilize uma cópia do repositório, por exemplo em `/var/www/deskhelper`.
2. Instale as dependências com Composer.
3. Crie o `.env` somente se ele ainda não existir.
4. Ajuste os endereços da aplicação, o caminho do banco e as credenciais iniciais.
5. Garanta que o processo PHP consiga escrever no diretório do banco, nos logs e nos uploads de avatar.

```bash
cd /var/www/deskhelper
test -f .env || cp .env.example .env
mkdir -p var/data logs public/assets/img/avatar/uploads
```

Ajuste proprietário e grupo conforme o usuário real do PHP/servidor web. O diretório do SQLite precisa ser gravável para permitir arquivos auxiliares de transação. Mantenha `.env` legível pelo PHP e restrito aos responsáveis pela instalação.

## Executar localmente na raiz

No `.env`, use uma base vazia e o endereço local completo:

```dotenv
APP_ENV=development
APP_BASE_PATH=
APP_URL="http://127.0.0.1:8080"
APP_DB_PATH="/var/www/deskhelper/var/data/deskhelper.sqlite"
```

```bash
php -S 127.0.0.1:8080 -t public
```

Abra `http://127.0.0.1:8080/login`. O servidor embutido serve para desenvolvimento. O caminho de exemplo do banco deve ser adaptado se a cópia estiver em outro diretório.

## Publicar em um subdiretório

Para um endereço como `https://example.com/deskhelper`, configure:

```dotenv
APP_ENV=production
APP_BASE_PATH=/deskhelper
APP_URL="https://example.com/deskhelper"
APP_DB_PATH="/var/www/deskhelper/var/data/deskhelper.sqlite"
```

O servidor web deve mapear esse endereço para **`public/`**, com encaminhamento das rotas para `public/index.php`. No Apache, o projeto fornece `public/.htaccess`, que exige suporte a rewrite e autorização para aplicar suas regras. A configuração do servidor deve concordar com `APP_BASE_PATH`.

Publique somente a pasta `public/`; banco, `.env`, código e dependências ficam fora da raiz pública. Use o caminho absoluto real do servidor em `APP_DB_PATH`. Um domínio de exemplo e um caminho de outra máquina não devem ser copiados como configuração final.

## Banco e primeiro administrador

Não há um comando de migração separado obrigatório para a primeira execução. Quando a conexão do service desk é criada, `DeskhelperSchemaManager` aplica `docs/deskhelper-schema.sql`, ajusta as colunas previstas e insere os perfis e categorias iniciais.

Antes do primeiro acesso, defina `ADMIN_PASS`, `DESKHELPER_ADMIN_EMAIL` e `DESKHELPER_ADMIN_NAME`; `ADMIN_USER` também participa do seed e do painel herdado. Substitua os valores demonstrativos por dados próprios.

O administrador do service desk só é criado se a tabela `users` estiver vazia. Faça login com **`DESKHELPER_ADMIN_EMAIL` e `ADMIN_PASS`**. Alterar essas variáveis depois não troca a senha de uma conta existente nem restaura privilégios administrativos.

## Conferir a instalação

Após o primeiro login, confira painel, categorias e usuários. Configure o envio de e-mail antes de disponibilizar a recuperação de senha. Faça uma validação controlada de solicitação de acesso, aprovação e atendimento de ticket.

Confirme também que URLs e imagens incluem o prefixo correto, que o link de recuperação aponta para o endereço público e que banco e uploads permanecem disponíveis após uma atualização. O tópico “Manutenção e testes” apresenta a suíte automatizada com banco descartável.
