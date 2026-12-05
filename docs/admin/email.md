O Deskhelper utiliza **Symfony Mailer**. Os serviços montam a mensagem e chamam o transporte diretamente durante a requisição HTTP. Não há uma fila de envio, worker ou tarefa de cron de e-mail implementada nesses fluxos.

## Quais ações enviam mensagens

| Fluxo | Destinatário | Configuração necessária |
|---|---|---|
| Recuperação de senha | E-mail da conta ativa que solicitou o link | `MAILER_DSN`, `MAIL_FROM`, `APP_URL` |
| Formulário administrativo de contato | Endereço configurado em `CONTACT_TO` | `MAILER_DSN`, `MAIL_FROM`, `CONTACT_TO` |

Abertura, atribuição, comentários, resolução de tickets e aprovação de usuários não têm notificação automática por e-mail implementada. O envio de contato não abre um chamado.

Os alertas do sininho administrativo são exibidos na própria interface, com dados atuais de tickets e cadastros. O componente não aciona o transporte de e-mail e não depende da configuração SMTP. Suas cores, filtros e contagens estão descritos em “Perfis e chamados”.

## Configuração do SMTP

Os dois serviços constroem o transporte com `Transport::fromDsn()` e utilizam `MAILER_DSN`. Exemplo demonstrativo:

```dotenv
APP_URL="https://example.com/deskhelper"
MAILER_DSN="smtp://usuario%40example.com:SENHA_CODIFICADA@smtp.example.com:587"
MAIL_FROM="Deskhelper <deskhelper@example.com>"
CONTACT_TO="suporte@example.com"
```

Substitua usuário, senha, servidor, porta e remetente por valores autorizados pelo provedor. Caracteres reservados no usuário e na senha devem ser codificados individualmente no DSN. Quando o provedor exigir uma credencial específica para aplicativos, use essa credencial conforme a configuração da conta.

Na versão instalada, o transporte SMTP tem negociação automática de STARTTLS quando disponível e com OpenSSL habilitado. `smtps://` utiliza TLS desde a abertura da conexão. Escolha esquema e porta compatíveis com o provedor; não desative a verificação de certificado para contornar um erro de configuração.

O `.env` contém as credenciais reais. A interface de documentação não consulta nem mostra esses valores.

## Mensagem de recuperação de senha

`PasswordResetMailer` cria versões de texto e HTML com identidade do 16º BI Mtz, saudação com posto/graduação abreviado e nome, data do pedido, botão de redefinição e aviso de expiração em 30 minutos.

O remetente vem de `MAIL_FROM`; o destinatário é o e-mail da conta. `APP_URL` determina o endereço do link e do escudo institucional. Se estiver incorreta, uma mensagem pode ser aceita pelo provedor e ainda assim conter um link que não abre a aplicação correta.

A falta de DSN, remetente ou URL causa exceção. A rota registra a falha e inutiliza o novo token, preservando a resposta neutra da tela. Os limites de pedidos podem impedir o envio antes mesmo de o serviço de e-mail ser chamado.

## Formulário administrativo de contato

As rotas `GET /contato` e `POST /contato` exigem autenticação do service desk e perfil administrador. O formulário pede nome, e-mail, assunto e mensagem, com proteção CSRF.

Nome e assunto têm limite de 120 caracteres, e a mensagem de 1.500. O assunto não aceita quebras de linha, e o e-mail precisa ser válido. O campo oculto `website` atua como armadilha contra preenchimentos automatizados: se for preenchido, a página simula sucesso e não envia e-mail.

`ContactMailer` envia versões de texto e HTML para `CONTACT_TO`, com assunto prefixado por `[Deskhelper]`. `MAIL_FROM` permanece como remetente, e o endereço informado no formulário é colocado em **Reply-To**, para orientar a resposta ao autor.

Uma submissão válida mostra sucesso quando o serviço retorna sem erro de transporte. Falhas mostram uma mensagem de indisponibilidade e são registradas no logger. Não há gravação dessa mensagem como ticket no banco.

## Como verificar um envio

Separe três etapas: **formulário aceito**, **mensagem aceita pelo transporte/provedor** e **mensagem recebida na caixa postal**. A resposta neutra da recuperação não prova o envio, e a aceitação pelo SMTP não garante que o destinatário encontrará a mensagem na caixa de entrada.

Para uma verificação funcional, use uma conta ativa e uma caixa controlada, respeite os limites e confirme o recebimento e o funcionamento do link. Consulte os registros do provedor quando disponíveis, além de spam, bloqueios de remetente e mensagens de devolução. O código registra falhas; não mantém um painel de comprovantes de entrega.

## Diagnóstico por sintoma

| Sintoma | Conferência inicial |
|---|---|
| Recuperação mostra resposta neutra sem mensagem | Conta ativa, endereço cadastrado e limites em `password_reset_attempts` |
| Primeiros links chegaram, seguintes não | Limite de 3 pedidos por e-mail e 10 por IP em uma hora |
| Erro de autenticação SMTP | Credencial, percent-encoding do DSN e autorização do provedor |
| Timeout ou erro TLS | Host, porta, acesso de rede, OpenSSL e certificado |
| E-mail chega, mas o link abre outro endereço | `APP_URL`, incluindo o subdiretório da publicação |
| Contato falha, recuperação funciona | `CONTACT_TO` e validações do formulário |
| Link expirou ou já foi usado | Prazo de 30 minutos, uso anterior ou emissão de um novo token |

As mensagens de falha são `Password reset e-mail failed`, `Contact email is not configured.` e `Contact email delivery failed.`. Em operação normal, consulte `logs/app.log`; com a variável `docker` definida, o logger usa stdout, e em `APP_ENV=test`, stderr. Remova dados privados de trechos de log antes de compartilhá-los.

## Arquivos responsáveis

Os serviços são `src/Application/Security/PasswordResetMailer.php` e `src/Application/Notification/ContactMailer.php`. As rotas ficam em `app/routes/auth.php` e, no caso de contato, `app/routes/legacy-public.php`, embora o formulário esteja protegido pela autenticação atual do service desk.
