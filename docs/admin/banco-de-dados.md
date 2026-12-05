O service desk usa **SQLite através de PDO**. Os dados ficam em um arquivo; não há configuração de host, porta, usuário ou senha MySQL para este módulo.

## Localização do arquivo

O caminho é resolvido em `app/dependencies.php`: primeiro `APP_DB_PATH`; se estiver vazio, `var/data/` mais o nome derivado da base da aplicação ou do diretório do projeto.

O caminho padrão para a cópia chamada `deskhelper`, com base vazia ou `/deskhelper`, é `/var/www/deskhelper/var/data/deskhelper.sqlite`. A instalação pode usar outro arquivo explicitamente configurado. Confirme o caminho antes de qualquer diagnóstico ou backup; não deduza o banco ativo pelo primeiro `.sqlite` encontrado.

O usuário do processo PHP precisa de permissão de leitura e escrita no arquivo e no diretório. O SQLite é binário e não deve ser editado em um editor de texto.

## Estrutura do service desk

| Tabela | Conteúdo |
|---|---|
| `users` | Identificação, e-mail, hash da senha, setor, telefone, avatar e situação da conta |
| `roles` | Perfis `user`, `operator` e `admin` |
| `user_roles` | Associação entre usuários e perfis |
| `ticket_categories` | Categorias, situação ativa e ordem de apresentação |
| `tickets` | Solicitante, responsável, categoria, setor, descrição, prioridade, status e datas |
| `ticket_comments` | Comentários vinculados ao ticket e ao autor |
| `ticket_events` | Histórico de eventos de tickets e contas; dados complementares em JSON |
| `deskhelper_login_attempts` | Contadores e bloqueios temporários de login por conta/IP |
| `password_reset_tokens` | Hash do token de recuperação, usuário, validade e marca de utilização |
| `password_reset_attempts` | Limites de pedidos de recuperação por e-mail/IP |

Um ticket pertence a um solicitante e a uma categoria, podendo ter um responsável. Comentários e eventos registram a evolução do atendimento. Alguns eventos de conta têm `ticket_id` vazio, como a criação do administrador inicial e a redefinição de senha.

O sininho administrativo calcula as pendências diretamente em `tickets` e `users`, sem tabela de notificações nem controle de leitura. O repositório agrega os tickets ativos e conta uma única vez cada ticket presente nos alertas; os cadastros pendentes são somados separadamente. As regras completas estão em “Perfis e chamados”, na seção “Notificações administrativas”.

O campo `password_hash` contém o resultado de `password_hash(..., PASSWORD_DEFAULT)`. O token de recuperação é salvo como SHA-256. Os identificadores dos contadores de login e recuperação também usam hashes; não há senha nem token de recuperação em texto aberto nessas tabelas.

## Inicialização e mudanças de estrutura

`DeskhelperSchemaManager::bootstrap()` aplica o SQL de `docs/deskhelper-schema.sql` com tabelas e índices criados quando ausentes. Também verifica as colunas `users.avatar_path` e `tickets.request_sector`, cadastra os perfis e insere categorias iniciais que ainda não existem.

O primeiro administrador só é criado quando não existe nenhum usuário. Em uma base populada, o bootstrap não recupera administradores removidos nem troca senhas. As tabelas de limites de login e recuperação também são criadas nas instalações existentes.

Operações críticas usam `SqliteTransaction::write()` com `BEGIN IMMEDIATE`, confirmação ou rollback. Isso mantém juntas as alterações de status e perfil e protege regras como a preservação do último administrador ativo e o uso único do token de recuperação.

## Consultas de diagnóstico

Abra em modo somente leitura, substituindo o caminho pelo arquivo confirmado da instalação. O comando `sqlite3` é uma ferramenta administrativa opcional; a aplicação utiliza PDO.

```bash
sqlite3 -readonly /var/www/deskhelper/var/data/deskhelper.sqlite
```

```sql
.tables
.schema tickets
PRAGMA quick_check;
PRAGMA foreign_key_check;

SELECT status, COUNT(*) AS quantidade FROM users GROUP BY status;
SELECT status, COUNT(*) AS quantidade FROM tickets GROUP BY status;

SELECT r.slug, COUNT(*) AS vinculos
FROM user_roles ur JOIN roles r ON r.id = ur.role_id
GROUP BY r.slug;

SELECT COUNT(*) AS sem_responsavel
FROM tickets
WHERE assigned_to_user_id IS NULL
  AND status IN ('open', 'in_progress');
```

Os horários das tabelas de limitação e tokens são timestamps Unix. As datas usuais de usuários e tickets são textos de data e hora. Exemplo sem exibir tokens ou identificadores pessoais:

```sql
SELECT COUNT(*) AS links_validos
FROM password_reset_tokens
WHERE used_at IS NULL
  AND expires_at > CAST(strftime('%s', 'now') AS INTEGER);

SELECT substr(bucket_key, 1, instr(bucket_key, ':') - 1) AS tipo,
       requests, datetime(expires_at, 'unixepoch') AS expira_em_utc
FROM password_reset_attempts
WHERE expires_at > CAST(strftime('%s', 'now') AS INTEGER);
```

## Dados herdados e arquivos externos

Tabelas do dashboard anterior podem coexistir no mesmo SQLite. Elas atendem módulos de grupos, subgrupos, cards e login legado. Não exclua tabelas herdadas presumindo que o service desk seja o único consumidor do arquivo.

Os uploads de avatar ficam em `public/assets/img/avatar/uploads/`; o banco guarda a referência. Um backup só do SQLite não preserva essas imagens. O tópico “Manutenção e testes” descreve o conjunto de arquivos que deve acompanhar o banco.
