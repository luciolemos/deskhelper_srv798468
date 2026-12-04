A recuperação começa pelo link **Esqueci minha senha**, na tela de login. O solicitante informa o e-mail de uma conta ativa e recebe um link para definir uma nova senha. O pedido, por si só, não altera a senha atual.

## Solicitação do link

1. `GET /forgot-password` apresenta o formulário com token CSRF.
2. `POST /forgot-password` valida a sessão do formulário e normaliza o e-mail.
3. `PasswordResetService::createToken()` aplica os limites por e-mail e endereço IP.
4. Para um e-mail válido de conta ativa e dentro dos limites, invalida os links anteriores e cria um novo token.
5. `PasswordResetMailer` monta a mensagem e tenta entregá-la ao transporte de e-mail configurado.

Após um pedido com CSRF válido, a tela apresenta uma resposta neutra: se o e-mail corresponder a uma conta ativa, as instruções serão enviadas. A mesma resposta é usada para conta inexistente, conta não ativa, limite atingido e falha de envio. Ela não comprova que uma mensagem saiu pelo SMTP.

## Geração e armazenamento do token

O token é gerado por `random_bytes(32)` e convertido em **64 caracteres hexadecimais**. O banco recebe apenas `hash('sha256', $token)` em `password_reset_tokens.token_hash`.

O link tem validade de **30 minutos** e pode ser usado **uma única vez**. Um novo pedido que efetivamente gera outro token marca os anteriores como utilizados. Pedidos recusados pelo limite não geram token nem substituem o link ainda válido.

O endereço enviado é formado por `APP_URL` mais `/reset-password?token=...`. O token original aparece no link recebido, mas não é armazenado em texto aberto na tabela. Trate o link completo como informação privada.

## Limites de solicitação

| Identificador | Limite | Janela |
|---|---|---|
| E-mail normalizado | 3 solicitações | 1 hora |
| IP da conexão | 10 solicitações | 1 hora |

Os contadores ficam em `password_reset_attempts`, com identificadores em hash, quantidade e timestamps. A janela começa na primeira solicitação daquele contador. A limitação é persistida no SQLite, por isso trocar de navegador ou de sessão não reinicia a cota por e-mail.

Os contadores são consumidos antes da consulta à conta ativa. Assim, um pedido pode contar para a cota sem gerar mensagem; uma falha do SMTP também não devolve a cota. Os dois limites são avaliados, inclusive quando um deles já foi atingido.

O IP vem de `REMOTE_ADDR`. O fluxo não confia em cabeçalhos de encaminhamento enviados pelo cliente. Em publicação com proxy, verifique qual endereço efetivamente chega ao PHP: várias pessoas podem compartilhar o mesmo contador de IP.

## Definição da nova senha

`GET /reset-password` verifica formato, hash, validade e utilização do token. Um link inválido, vencido ou usado apresenta uma mensagem de erro.

O envio do formulário por `POST /reset-password` exige CSRF válido, senha de **pelo menos 8 caracteres**, confirmação idêntica e token válido. A validação do token é repetida na gravação, dentro de uma transação.

Ao concluir, o sistema:

- Grava a nova senha com `password_hash(..., PASSWORD_DEFAULT)` em `users.password_hash`.
- Marca todos os tokens ainda abertos da conta como utilizados.
- Registra o evento `password_reset` em `ticket_events`.
- Remove o contador de bloqueio de login por e-mail da conta, mantendo o contador por IP.
- Redireciona para `/login`, com a orientação de entrar usando a nova senha.

A recuperação não ativa uma conta desativada nem muda seu perfil. Também não existe, nesse fluxo, uma revogação global das sessões que já estavam abertas em outros navegadores. A troca de senha autenticada em Minha conta é outro fluxo e exige a senha atual.

## Falhas de envio e diagnóstico

Se o envio lançar uma exceção, a rota invalida o token recém-criado e registra **`Password reset e-mail failed`** no logger. Como a geração já havia invalidado os links anteriores, eles não voltam a funcionar após a falha.

Se os primeiros pedidos chegaram e os seguintes pararam, confira os contadores antes de alterar o SMTP. Verifique também a situação da conta, o e-mail cadastrado, `APP_URL`, o horário do servidor, os logs e o spam da caixa de destino.

Tokens vencidos/utilizados e contadores expirados são removidos durante o processamento de novos pedidos. Essa limpeza não depende de um cron específico implementado no projeto.

## Arquivos responsáveis

O fluxo HTTP está em `app/routes/auth.php`; a geração, limites e troca de senha estão em `src/Application/Security/PasswordResetService.php`; o conteúdo da mensagem e o transporte estão em `PasswordResetMailer.php`. A cobertura automatizada está em `tests/Application/Actions/DeskhelperPasswordResetTest.php`.
