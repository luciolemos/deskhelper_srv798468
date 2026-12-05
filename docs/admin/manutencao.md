Uma atualização precisa preservar os dados da instalação e permitir conferir o funcionamento antes de liberar o ambiente aos usuários.

## O que entra no backup

- Banco SQLite indicado pela configuração efetiva de `APP_DB_PATH`.
- `.env` e demais configurações privadas do ambiente.
- `public/assets/img/avatar/uploads/` e outros arquivos locais usados pela instalação.
- Configuração do servidor web e identificação da versão de código correspondente.

Armazene backups fora da raiz pública, com acesso restrito. Para obter um conjunto coerente de banco e uploads, suspenda temporariamente as operações de escrita enquanto captura esses dados.

## Cópia consistente do SQLite

Com o utilitário `sqlite3`, o comando `.backup` produz uma cópia consistente do banco, incluindo alterações confirmadas que possam estar em arquivos auxiliares. Evite copiar isoladamente um arquivo SQLite em uso com `cp`.

Exemplo para o caminho padrão; confirme o arquivo real e a permissão de leitura antes de executar:

```bash
cd /var/www/deskhelper
mkdir -p var/backups
backup_file="var/backups/deskhelper-$(date +%Y%m%d-%H%M%S).sqlite"
sqlite3 -readonly var/data/deskhelper.sqlite ".backup '$backup_file'"
sqlite3 -readonly "$backup_file" 'PRAGMA quick_check;'
```

O resultado esperado de `quick_check` é `ok`. Esse comando verifica o banco, mas não confirma a presença dos uploads nem o funcionamento das telas. Não mantenha a única cópia de segurança no mesmo disco do ambiente em operação.

## Restaurar e atualizar

Antes de restaurar, interrompa as escritas, preserve uma cópia do estado atual e confirme a versão de código compatível com o backup. Reponha banco, arquivos associados e configuração no local correto, com as permissões do processo PHP. Não substitua um banco aberto nem combine arquivos auxiliares de uma base antiga com outra restaurada.

Valide a restauração primeiro em um ambiente separado, com seu próprio `APP_DB_PATH`. Confira login, perfis, quantidades de registros, tickets, comentários e fotos.

Para atualização de código, instale as dependências do lock:

```bash
composer install --no-dev --optimize-autoloader
composer check-platform-reqs --no-dev
```

O bootstrap aplica apenas as mudanças de estrutura previstas no código. Preserve o banco e o `.env` existentes; não execute seeds de testes no ambiente publicado. Depois da atualização, confira login, painel, navegação e uma operação representativa de atendimento.

## Logs e problemas frequentes

O logger normalmente grava em `logs/app.log`. `APP_ENV=production` suprime detalhes de exceções na resposta e ativa o registro de erros. O servidor web/PHP também tem logs próprios, úteis se a aplicação falhar antes de inicializar o logger.

| Sintoma | O que conferir |
|---|---|
| Banco ou usuários parecem ter desaparecido | `APP_DB_PATH`, base da publicação e permissões; pode estar sendo aberto outro arquivo |
| Erro ao gravar SQLite | Espaço em disco e escrita no arquivo e no diretório |
| URLs ou imagens com 404 | Mapeamento para `public/`, rewrite e `APP_BASE_PATH` |
| Sessão expirada no formulário | Recarregamento da página, cookie de sessão e token CSRF |
| Login temporariamente bloqueado | HTTP 429, `Retry-After` e contadores de conta/IP |
| Administrador não consegue retirar um perfil | Proteção do último administrador ativo |
| E-mail de recuperação não chega | Conta, limites de pedidos, logs e configuração do transporte |

Não publique logs completos ou links de recuperação em chamados. Registre o horário e a ação que falhou para localizar a ocorrência com precisão.

## Testes de aplicação

Em uma cópia de desenvolvimento, instale as dependências incluindo as de teste e execute:

```bash
composer install
composer test
php vendor/phpstan/phpstan/phpstan analyse --configuration phpstan.neon.dist --no-progress
composer validate --strict
```

O PHPUnit cria um SQLite temporário por teste, com credenciais de teste, e remove os arquivos ao terminar. Os testes cobrem autenticação, autorização, proteção do último administrador, recuperação de senha, contato, conta e comportamento dos chamados. A documentação administrativa possui verificações de acesso por perfil e navegação.

## Testes no navegador

```bash
npm ci
node node_modules/playwright/cli.js install chromium
npm run test:visual
```

O Playwright inicia o servidor em `127.0.0.1:8086/deskhelper`, com SQLite e sessões temporários, através de `scripts/start-visual-server.sh`. O ambiente é removido ao encerrar. A suíte contempla celular, tablet e desktop.

Se `DESKHELPER_BASE_URL` for definida, o servidor temporário deixa de ser iniciado: os testes passam a atuar no endereço informado. Use somente um ambiente descartável com credenciais correspondentes, pois há testes que criam e alteram registros.

Os testes automatizados de e-mail não comprovam entrega por um provedor real. A validação de SMTP exige um envio controlado e conferência no destino.

## Manter a documentação atualizada

As páginas são arquivos Markdown em `docs/admin/`. O catálogo de títulos e submenus está em `app/content/documentation.php`; o carregamento protegido fica em `app/routes/documentation.php`; a apresentação está em `templates/deskhelper-documentation.twig`.

Para adicionar um tópico, cadastre seu identificador no catálogo e crie o arquivo `.md` com o mesmo nome. Use títulos de nível 2 (`##`) para alimentar automaticamente o sumário “Nesta página”. O sidebar destaca o tópico atual e mantém seu grupo aberto.

Revise os textos junto com mudanças de regras, variáveis e rotas. Exemplos devem conter dados fictícios. A documentação é versionada com o código e não depende de ler o `.env` privado nem de editar registros no banco.
