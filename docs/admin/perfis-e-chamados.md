O acesso ao Deskhelper depende de uma conta aprovada. As permissões são verificadas no servidor, inclusive quando alguém acessa uma URL diretamente.

## Cadastro e aprovação

O cadastro em `/register` cria uma conta pendente. Um administrador analisa as solicitações em `/admin/users/pending`, aprova o acesso e define o perfil. O gerenciamento das contas existentes fica em `/admin/users`.

Os estados da conta são `pending` (pendente), `active` (ativa), `rejected` (rejeitada) e `disabled` (desativada). Conta desativada ou rejeitada não recebe o mesmo acesso de uma conta ativa. A aprovação é administrativa; não existe confirmação de cadastro por link de e-mail neste fluxo.

## Permissões por perfil

| Ação | Usuário | Operador | Administrador |
|---|---|---|---|
| Abrir ticket | Sim | Sim | Sim |
| Ver e comentar tickets próprios | Sim | Sim | Sim |
| Ver e comentar tickets atribuídos a si | Conforme propriedade | Sim | Sim |
| Ver todos os tickets | Não | Não | Sim |
| Atualizar o fluxo do ticket | Não | Somente se atribuído a si | Sim |
| Atribuir ou reatribuir responsável | Não | Não | Sim |
| Gerenciar usuários e categorias | Não | Não | Sim |
| Acessar documentação técnica e contato | Não | Não | Sim |

Um operador pode acompanhar um ticket que abriu, mas a atualização do fluxo exige que o chamado esteja atribuído a ele. O backend desconsidera uma tentativa do operador de enviar outro responsável na atualização.

O menu **DOCUMENTAÇÃO** é comum às contas ativas dos três perfis. Cada pessoa encontra seu guia, assuntos comuns e perguntas frequentes correspondentes. O perfil efetivo segue a prioridade **Administrador → Operador → Usuário**, tanto na página inicial quanto na seleção de conteúdo; assim, uma conta com os perfis Usuário e Operador recebe a documentação de Operador. O administrador também consulta os manuais dos demais perfis em **Guias para suporte**.

As permissões por página são definidas no catálogo e verificadas no servidor, inclusive por URL direta. Os materiais de instalação, banco de dados, `.env`, SMTP e manutenção continuam exclusivos do administrador do service desk. `/documentacao` abre o guia adequado à conta. `/guide` e `/help` encaminham para o guia e as perguntas frequentes do perfil; os endereços antigos de `/admin/documentacao` continuam exigindo Admin e encaminham para as páginas atuais.

Na administração, **Tickets por categoria** fica somente no menu **Tickets**, logo abaixo de **Indicadores**. Ao abrir essa página, apenas esse item fica ativo, o grupo Tickets abre automaticamente e o caminho de navegação mostra **Deskhelper / Tickets / Tickets por categoria**. O endereço `/app?panel=category_summary` continua válido para links já existentes. Para operadores, o resumo **Categorias** permanece no Dashboard, limitado aos chamados visíveis para esse perfil.

Nas listas de usuários, cadastros pendentes, categorias e tickets, assim como em Backlog e Recentes, **Voltar aos indicadores** aparece no topo do conteúdo, depois do cabeçalho e acima dos filtros. O botão retorna aos indicadores gerais do Dashboard. O atalho **Ver indicadores**, quando disponível junto aos controles da lista, abre os indicadores específicos daquela seção.

## Sessão e proteção do acesso

Em cada requisição autenticada, `DeskhelperSessionMiddleware` consulta a conta no banco e atualiza seus perfis. A desativação remove a autenticação da sessão; a promoção ou remoção de um perfil passa a valer sem um novo login.

As rotas usam `DeskhelperAuthMiddleware` e, onde necessário, `DeskhelperRoleMiddleware`. As alterações por formulário exigem um token CSRF válido. O acesso a cada ticket também é verificado, evitando leitura e comentários em chamados de terceiros sem permissão.

O sistema preserva **pelo menos um administrador ativo**. Alterações de situação e perfil são transacionais, incluindo a proteção contra ações simultâneas que retirariam o último administrador.

No login, a quinta falha por e-mail em uma janela de cinco minutos provoca bloqueio por dez minutos; há também um limite de 30 falhas por IP na mesma janela. O bloqueio retorna HTTP 429 com o tempo de espera. Novas tentativas durante o bloqueio não estendem a duração. Um login válido limpa o contador da conta, mantendo o do IP.

## Categorias de solicitação

Em **Admin → Categorias de solicitação**, o botão **Nova categoria** está disponível nos indicadores e na lista. Informe o nome (até 80 caracteres), a ordem de apresentação e se a categoria ficará ativa. Números menores aparecem primeiro.

O identificador é gerado automaticamente a partir do nome, sem acentos e com hífens. Nomes equivalentes e identificadores já existentes são recusados, inclusive para categorias inativas. Em caso de erro, o formulário mantém os dados preenchidos.

Ao salvar, a lista mostra a categoria cadastrada. Categorias ativas aparecem na abertura de novos tickets; categorias inativas ficam disponíveis apenas na administração até serem ativadas. A lista permite editar o rótulo, a ordem e a situação ativa. O cadastro exige perfil administrador e proteção CSRF, inclusive no acesso direto à rota `/admin/categories/new`.

## Fluxo dos chamados

O ticket é criado como `open`, inicialmente sem responsável. As prioridades disponíveis são `low`, `medium` e `high` (baixa, média e alta). Categorias são mantidas em `/admin/categories`.

| Estado | Significado operacional |
|---|---|
| `open` — Aberto | Solicitação registrada, aguardando tratamento |
| `in_progress` — Em andamento | Atendimento em execução |
| `resolved` — Resolvido | Solução registrada |
| `closed` — Fechado | Atendimento encerrado |
| `cancelled` — Cancelado | Solicitação cancelada |

Esses são os estados aceitos pelo repositório; a lista não representa uma sequência obrigatória de transições. A data de resolução é preservada ao passar de resolvido para fechado. Reabrir um ticket remove a data de resolução; uma nova conclusão registra uma nova data.

Comentários e eventos compõem o histórico. Embora a tabela de comentários tenha um campo `is_internal`, o fluxo atual insere comentários com valor `0`; não trate um comentário comum como uma nota privada do operador.

## Notificações administrativas

O sininho na barra superior é exclusivo de administradores e resume as **pendências atuais**. Os alertas com quantidade maior que zero aparecem nesta ordem:

| Alerta | Cor | O que entra na contagem |
|---|---|---|
| Tickets de prioridade alta | Vermelho | Prioridade `high`, com status `open` ou `in_progress` |
| Tickets sem responsável | Âmbar | Sem responsável, com status `open` ou `in_progress` |
| Usuários pendentes | Azul | Contas com status `pending`, aguardando aprovação |
| Tickets em aberto | Neutro | Todos os tickets com status `open`, independentemente de prioridade ou responsável |

Tickets resolvidos, fechados ou cancelados não entram nesses alertas, mesmo que tenham prioridade alta ou estejam sem responsável. Cada categoria tem seu próprio contador, ícone e descrição; a identificação não depende apenas da cor.

O número do sininho soma **tickets distintos com alguma dessas pendências + cadastros pendentes**. Por exemplo, um ticket aberto, de prioridade alta e sem responsável aparece em três alertas, mas conta apenas **uma vez** no total. Com mais uma conta pendente, o total será **2**. Um ticket em andamento, com responsável e prioridade baixa ou média não entra no total. Quando há sobreposição, o painel explica essa regra.

O sininho e seu contador ficam vermelhos quando existe ticket ativo de prioridade alta; ficam em âmbar quando existem outras pendências. Sem pendências, o sininho fica neutro, sem contador, e o painel informa **Nenhuma pendência no momento.** Quantidades acima de 99 aparecem como `99+` no sininho; o total exato permanece no painel e no nome acessível do controle.

### Acesso às listas e atualização

Cada alerta abre a lista com os filtros correspondentes. Para prioridade alta e falta de responsável, o filtro de status usa **Ativos — abertos e em andamento** (`status=active`). Essa opção agrupa os dois estados para consulta; não é um novo status gravado no ticket. A lista administrativa também oferece o filtro **Atribuição**, preservado ao filtrar, ordenar ou alterar a quantidade de resultados por página.

O rodapé oferece **Ver tickets**, que abre todos os tickets ativos, incluindo aqueles em andamento sem alerta, e **Aprovar usuários**, que abre os cadastros pendentes. Os contadores representam o conjunto completo, mesmo quando a lista divide os resultados em páginas. Se outra pessoa alterar os dados entre a abertura do painel e o clique, a lista refletirá o estado mais recente.

As contagens são consultadas no banco ao carregar uma página autenticada. Resolva ou cancele o ticket, atribua o responsável ou aprove/rejeite a conta para retirar a pendência correspondente; os demais critérios podem manter o mesmo ticket em outro alerta. Abrir o sininho ou clicar em um alerta não marca itens como lidos. Não há histórico de leitura, atualização automática periódica, push ou envio de e-mail por esse componente.

O painel abre pelo clique ou pelo teclado. `Esc` fecha o painel e devolve o foco ao sininho quando a navegação estava dentro dele; clicar fora também fecha o painel. Em telas pequenas, o conteúdo permanece dentro da tela e permite rolagem quando necessário.

## Boas práticas

- Escreva títulos objetivos, por exemplo: **Não consigo acessar o SPED**.
- Escolha a categoria correspondente ao problema para facilitar a organização do atendimento.
- Na descrição, informe o que aconteceu, quando começou e o que já foi tentado.
- Use os comentários para complementar o ticket, sem abrir um novo assunto no mesmo chamado.
- Mantenha telefone e foto atualizados para facilitar a identificação e o contato durante o atendimento.

## Conta e foto de perfil

Em Minha conta (`/account`), o usuário pode manter seus dados e trocar a senha. A alteração de e-mail exige a senha atual; a troca de senha valida a senha atual e a confirmação da nova senha.

O formulário de avatar aceita PNG, JPG, JPEG e WEBP, com limite de 2 MB. Os arquivos ficam em `public/assets/img/avatar/uploads/`, e a rota `/avatar` atende a foto da conta autenticada. Preserve esses uploads em atualizações.

## Onde conferir as regras

As rotas ficam em `app/routes/auth.php`, `account.php`, `tickets.php`, `admin-users.php` e `admin-categories.php`. Os dados são consultados e alterados por `DeskhelperUserRepository` e `DeskhelperTicketRepository`. A validação de permissão para gerenciar o fluxo do ticket está nos auxiliares de `app/routes.php`.
