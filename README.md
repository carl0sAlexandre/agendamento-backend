# Plataforma de Agendamentos - API Backend

API RESTful desenvolvida em PHP e PostgreSQL para a plataforma de agendamento de serviços de micro-entrepreneurs.

## Tecnologias
- **Linguagem:** PHP 8.x
- **Banco de Dados:** PostgreSQL (com travas de concorrência GIST)
- **Autenticação:** Bcrypt + Sessions/JWT

## Como rodar

```bash
composer install
cp .env.example .env   # preencha DB_PASSWORD e JWT_SECRET
php -S localhost:8000 -t public
```

## Autenticação

| Rota          | Método | Token | Descrição                                   |
|---------------|--------|-------|---------------------------------------------|
| `/login`      | POST   | não   | `{"email","password"}` → token JWT + usuário |
| `/me`         | GET    | sim   | Dados do usuário logado                      |
| `/logout`     | POST   | sim   | Revoga a sessão do token (RNF09)             |

Envie o token no header `Authorization: Bearer <token>`. O token expira em
`JWT_TTL_MIN` minutos ou após `SESSAO_INATIVIDADE_MIN` minutos sem uso, e deixa
de valer imediatamente no logout (tabela `sessao`).
