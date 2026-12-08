# Plataforma de Agendamentos - API Backend

API RESTful desenvolvida em PHP e PostgreSQL para a plataforma de agendamento de serviços de microempreendedores.

## Tecnologias
- **Linguagem:** PHP 8.x
- **Banco de Dados:** PostgreSQL (com travas de concorrência GiST)
- **Autenticação:** senhas com Argon2id + JWT com sessão no banco

## Como rodar

```bash
composer install
cp .env.example .env   # preencha DB_PASSWORD e JWT_SECRET
psql -h localhost -U postgres -d agendamento_db -f schema.sql
psql -h localhost -U postgres -d agendamento_db -f migrations/002_modulos.sql
psql -h localhost -U postgres -d agendamento_db -f migrations/003_fotos.sql
psql -h localhost -U postgres -d agendamento_db -f migrations/004_recuperacao_senha.sql
php -S localhost:8099 -t public
```

Um banco que já tem o `schema.sql` aplicado precisa só das migrações `002`, `003` e `004`, que preservam os dados.

## Organização

Cada recurso segue a mesma cadeia de herança da rota de login:

```
Controller  →  Model  →  entity  →  execultarQuery/ConnectBd
(try/catch)    (regras)  (SQL com prepared statements)
```

- `routes/Routes.php`: mapa de rotas, com perfis e permissões
- `app/middleware/Jwt.php`: valida o token e a sessão, e carrega o perfil e as permissões do banco a cada requisição
- `core/Validacao.php`: validações de entrada (respondem 422)
- `core/http/HttpException.php`: erros de regra com status HTTP (404, 409, 422...)

## Autenticação e permissões

Envie o token no header `Authorization: Bearer <token>`. O token expira em `JWT_TTL_MIN` minutos ou depois de `SESSAO_INATIVIDADE_MIN` minutos sem uso, e deixa de valer na hora no logout (tabela `sessao`).

Cada rota declara quem pode acessá-la:

| Perfil (`tipo`) | Acesso |
|---|---|
| `cliente` | busca, disponibilidade, os próprios agendamentos e as notificações |
| `prestador` | a própria agenda, bloqueios e escala. Cada ação exige uma permissão definida pelo administrador |
| `administrador` | tudo do próprio estabelecimento. Se também atende clientes (`atende: true` no login e em `/Me`), usa a própria jornada e os próprios bloqueios como um profissional |

Permissões do profissional (`PUT /Permissoes`):

| Permissão | O que libera |
|---|---|
| `agenda` | ver os atendimentos e o histórico de clientes |
| `confirmar` | mudar o status dos atendimentos |
| `bloquear` | bloquear horários |
| `relatorios` | `GET /Relatorios` |
| `contas` | `GET /Usuarios` |

Respostas de erro:

| Código | Situação |
|---|---|
| 401 | sem token, token inválido ou sessão expirada |
| 403 | perfil ou permissão insuficiente |
| 404 | não encontrado, ou o registro pertence a outro usuário ou estabelecimento |
| 406 | login inválido |
| 409 | conflito de horário (`"conflito": true`) ou e-mail repetido |
| 422 | dados inválidos, campo acima do tamanho permitido ou regra de negócio violada |
| 429 | muitas tentativas de login (padrão: 5 falhas na conta ou 50 no IP em 15 min; ver `LOGIN_*` no `.env`) |

## Rotas

Os parâmetros de listagem vão na query string. Os de escrita vão no corpo JSON. Datas usam `AAAA-MM-DD` e horários usam `HH:MM`.

### Acesso (públicas)
| Método | Rota | Corpo |
|---|---|---|
| POST | `/Login` | `email, password` |
| POST | `/Cadastro` | `nome, email, senha, telefone, consentimento` (cliente) |
| POST | `/CadastroNegocio` | `nome, email, senha, consentimento, atende?, especialidade?, estabelecimento{nome, categoria, telefone, endereco, cidade, abertura, fechamento, dias_funcionamento}` |

O login e os dois cadastros devolvem `{ token, expira_em, usuario{id, nome, email, tipo, estabelecimento_id, permissoes} }`.

### Conta (qualquer perfil logado)
| Método | Rota | Descrição |
|---|---|---|
| GET | `/Me` | perfil, estabelecimento e permissões |
| POST | `/Logout` | encerra a sessão |
| PUT | `/Perfil` | `nome, email, telefone`. Profissional: `especialidade, descricao`. Cliente: `consentimento_observacoes` |
| PUT | `/Senha` | `senha_atual, nova_senha` (encerra as outras sessões) |
| GET | `/MeusDados` | exporta os dados pessoais (LGPD art. 18) |
| POST | `/Foto` | multipart, campo `foto`: foto de perfil do próprio usuário |
| DELETE | `/Foto` | remove a foto de perfil |
| DELETE | `/MinhaConta` | `senha`. Só para clientes: cancela os horários futuros e anonimiza a conta |
| GET | `/Notificacoes?filtro=nao-lidas` | central de notificações |
| PUT | `/NotificacoesLidas` | marca todas como lidas |
| PUT | `/Notificacoes/{id}/Lida` | marca uma como lida |

### Busca e disponibilidade (qualquer perfil logado)
| Método | Rota | Descrição |
|---|---|---|
| GET | `/Estabelecimentos?busca=&categoria=` | busca sem acentos (RF06) |
| GET | `/Estabelecimentos/{id}` | dados, serviços ativos e equipe |
| GET | `/Disponibilidade?servico_id=&data=&prestador_id=&ignorar=` | horários livres, cada um com os `prestadores` disponíveis (RF01) |
| GET | `/DisponibilidadeDias?servico_id=&prestador_id=&dias=14` | próximos dias com horário livre |

Sem `prestador_id`, ou com `prestador_id=sem-preferencia`, a busca considera todos os profissionais que fazem o serviço.

### Cliente
| Método | Rota | Descrição |
|---|---|---|
| GET | `/MeusAgendamentos?aba=proximos\|anteriores\|cancelados` | |
| POST | `/MeusAgendamentos` | `servico_id, prestador_id (ou "sem-preferencia"), data, horario_inicio, consentimento?` |
| GET | `/MeusAgendamentos/{id}` | |
| PUT | `/MeusAgendamentos/{id}/Reagendar` | `data, horario_inicio` (dentro do prazo) |
| PUT | `/MeusAgendamentos/{id}/Cancelar` | dentro do prazo |

### Profissional
| Método | Rota | Permissão |
|---|---|---|
| GET | `/Atendimentos?data=&de=&ate=&status=a,b` | `agenda` |
| GET | `/Atendimentos/{id}` (com observações e histórico do cliente) | `agenda` |
| PUT | `/Atendimentos/{id}/Status` — `status: confirmado\|concluido\|no_show\|cancelado, presenca?` | `confirmar` |
| PUT | `/Atendimentos/{id}/Observacoes` — `observacoes, base_legal: true` | `agenda` |
| GET | `/ResumoAtendimentos?de=&ate=` | `agenda` |
| GET | `/HistoricoClientes?busca=` | `agenda` |
| GET/POST | `/Bloqueios` — `tipo: dia\|intervalo, data_inicio, data_fim, hora_inicio?, hora_fim?, motivo?` | `bloquear` |
| DELETE | `/Bloqueios/{id}` | `bloquear` |
| GET/PUT | `/MinhaEscala` — `jornadas: [{dia_semana, hora_inicio, hora_fim}]` | — |

`/Bloqueios` e `/MinhaEscala` também valem para o administrador que atende clientes; ele só vê e altera os próprios registros.

### Administrador
| Método | Rota | Descrição |
|---|---|---|
| GET | `/Painel?data=` | indicadores do dia, agenda e produtividade |
| GET | `/Agendamentos?data=&de=&ate=&status=&busca=&prestador_id=` | |
| POST | `/Agendamentos` | `cliente_nome, cliente_telefone?, servico_id, prestador_id, data, horario_inicio` (balcão ou telefone) |
| GET/PUT | `/Agendamentos/{id}` | o PUT remarca: `data, horario_inicio, prestador_id?` |
| PUT | `/Agendamentos/{id}/Status` | `status, presenca?` |
| GET/POST | `/Servicos` | `nome, descricao, duracao_estimada, preco, profissionais: [ids], ativo` |
| GET/PUT | `/Servicos/{id}` | |
| GET/POST | `/Profissionais` | o POST (`nome, email, especialidade?, telefone?`) devolve `senha_temporaria` uma única vez |
| PUT | `/Profissionais/{id}` | `especialidade, descricao, ativo`. Desativar cancela os agendamentos futuros dele e notifica os clientes (`agendamentos_cancelados`) |
| GET | `/Escala?semana=` | grade da semana, bloqueios e agendamentos em conflito |
| PUT | `/Escala/{prestador_id}` | `jornadas: [...]` |
| GET/PUT | `/MeuEstabelecimento` | dados e regras: `antecedencia_reserva_min, antecedencia_cancelamento_horas, intervalo_agenda_min, confirmacao_automatica, dias_funcionamento...` |
| POST/DELETE | `/MeuEstabelecimento/Foto` | multipart, campo `foto`: foto do estabelecimento |
| GET/PUT | `/Permissoes` | `permissoes: [...]` |
| GET | `/Auditoria?periodo=hoje\|7dias\|30dias&categoria=` | RF14 |
| GET | `/Relatorios?periodo=mes\|semana&de=&ate=&prestador_id=` | também liberado para o profissional com `relatorios` |
| GET | `/Usuarios` | também liberado para o profissional com `contas` |

## Regras principais
- **Double booking (RF10):** a disponibilidade é conferida na aplicação. A garantia final é a constraint `no_double_booking` do PostgreSQL, que vale para agendamentos `pendente` e `confirmado`: entre pedidos simultâneos do mesmo horário, só um passa.
- **Prazos (RF07):**
  - **Cliente:** reserva com pelo menos `antecedencia_reserva_min` minutos de antecedência. Cancela ou reagenda até `antecedencia_cancelamento_horas` antes do início.
  - **Profissional:** também só cancela dentro desse prazo.
  - **Administrador:** não tem limite.
- **LGPD:**
  - **Aceite do termo (RF11):** sem ele não há cadastro.
  - **Observações técnicas (RF12):** exigem a confirmação de base legal pelo profissional e, se o cliente tiver conta, o consentimento específico dele (`consentimento_observacoes` no perfil). O cliente não vê as observações nas próprias telas, só na exportação de dados.
- **Auditoria (RF14):** login, logout, falhas de login e operações sensíveis ficam em `log_acesso`.
- **Força bruta:** depois de `LOGIN_MAX_FALHAS_CONTA` falhas na mesma conta (ou `LOGIN_MAX_FALHAS_IP` no mesmo IP) em `LOGIN_JANELA_MIN` minutos, o login responde 429, inclusive com a senha certa, até a janela passar.

## Recuperação de senha por e-mail

| Método | Rota | Corpo |
|---|---|---|
| POST | `/RecuperarSenha` | `email` |
| POST | `/ValidarRecuperacao` | `token` (confere o link antes de mostrar o formulário) |
| POST | `/RedefinirSenha` | `token, nova_senha` |

Como funciona:
- **Pedido:** a resposta é sempre a mesma, exista o e-mail ou não, para não revelar quais e-mails têm conta. São no máximo 3 pedidos por hora para cada usuário.
- **Link:** o e-mail traz `FRONTEND_URL/redefinir-senha?token=...`. O link vale 1 hora e só pode ser usado uma vez, e pedir um novo invalida o anterior. O banco guarda só o hash SHA-256 do código.
- **Troca:** ao trocar a senha, todas as sessões abertas do usuário são encerradas. A auditoria registra o pedido e a troca.

O envio usa SMTP pela biblioteca PHPMailer, configurado no `.env` (`MAIL_HOST`, `MAIL_PORT`, `MAIL_ENCRYPTION`, `MAIL_USER`, `MAIL_PASSWORD`, `MAIL_FROM`, `MAIL_FROM_NAME`). Para o Gmail, use `smtp.gmail.com`, porta `587` e `tls`, com uma **senha de app** criada na conta Google (a senha normal da conta não funciona). Se o SMTP não estiver configurado, o pedido continua respondendo normalmente e o erro fica no log do servidor e na auditoria.

## Fotos

Usuários e estabelecimentos podem ter foto. O campo `foto` nas respostas traz o caminho público, por exemplo `/uploads/usuarios/ab12….webp`, servido pelo mesmo servidor da API.

Tratamento do upload ([core/TratamentoImagem.php](core/TratamentoImagem.php)):
- **Formatos:** só JPEG, PNG ou WebP. O conteúdo é conferido (`finfo` e `getimagesize`), não a extensão.
- **Limites:** até 2 MB e até 8000 px por lado.
- **Recodificação:** a imagem é recodificada em WebP e reduzida para caber em 800×800 px. Isso descarta metadados como o GPS do EXIF (dado pessoal) e qualquer conteúdo escondido no arquivo.
- **Nome do arquivo:** é aleatório. O nome original nunca é usado.
- **Arquivo anterior:** é apagado quando a foto é trocada ou removida, e também quando o cliente exclui a conta.

Os arquivos ficam em `public/uploads/`, que está no `.gitignore`.

## Testes

```bash
# banco separado: o teste cria e altera dados
createdb -h localhost -U postgres agendamento_test
psql -h localhost -U postgres -d agendamento_test -f schema.sql -f migrations/002_modulos.sql -f migrations/003_fotos.sql
DB_NAME=agendamento_test PHP_CLI_SERVER_WORKERS=4 php -S localhost:8097 -t public
php tests/api_test.php http://localhost:8097      # 108 verificações de ponta a ponta

psql -h localhost -U postgres -d agendamento_test -f test_double_booking.sql   # constraint RF10 direto no banco
```
