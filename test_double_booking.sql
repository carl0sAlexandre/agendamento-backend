-- =====================================================================
-- TESTE DA CONSTRAINT ANTI-DOUBLE-BOOKING (RF10)
-- Este script cria dados mínimos, tenta seis cenários e, no final,
-- remove tudo o que criou (pode ser rodado quantas vezes quiser). Rode com:
--   psql -h localhost -U postgres -d agendamento_db -f test_double_booking.sql
-- Cada bloco mostra no terminal se o INSERT passou (esperado) ou foi
-- bloqueado (esperado também, quando é o cenário de conflito).
-- Requer schema.sql + migrations/002_modulos.sql.
-- =====================================================================

\echo '--- Preparando dados de teste (1 estabelecimento, 1 prestador, 1 cliente, 1 serviço) ---'

INSERT INTO estabelecimento (nome, categoria)
VALUES ('Estabelecimento Teste Double Booking', 'Barbearia')
RETURNING id \gset estabelecimento_

INSERT INTO usuario (nome, email, senha_hash, tipo, status_lgpd)
VALUES ('Prestador Teste DB', 'prestador.double-booking@teste.invalid', 'hash_fake', 'prestador', true)
RETURNING id \gset prestador_
INSERT INTO prestador (usuario_id, estabelecimento_id, especialidade)
VALUES (:'prestador_id', :'estabelecimento_id', 'Barbearia');

INSERT INTO usuario (nome, email, senha_hash, tipo, status_lgpd)
VALUES ('Cliente Teste DB', 'cliente.double-booking@teste.invalid', 'hash_fake', 'cliente', true)
RETURNING id \gset cliente_
INSERT INTO cliente (usuario_id) VALUES (:'cliente_id');

INSERT INTO servico (estabelecimento_id, nome, preco, duracao_estimada)
VALUES (:'estabelecimento_id', 'Corte de cabelo', 35.00, 30)
RETURNING id \gset servico_
INSERT INTO servico_prestador (servico_id, prestador_id) VALUES (:'servico_id', :'prestador_id');

\echo ''
\echo '=== CENÁRIO 1: primeiro agendamento das 10:00 às 10:30 — deve PASSAR ==='
INSERT INTO agendamento (estabelecimento_id, cliente_id, prestador_id, servico_id, data, horario_inicio, horario_fim)
VALUES (:'estabelecimento_id', :'cliente_id', :'prestador_id', :'servico_id', '2026-10-05', '10:00', '10:30');

\echo ''
\echo '=== CENÁRIO 2: mesmo prestador, mesmo horário exato — DEVE SER BLOQUEADO ==='
INSERT INTO agendamento (estabelecimento_id, cliente_id, prestador_id, servico_id, data, horario_inicio, horario_fim)
VALUES (:'estabelecimento_id', :'cliente_id', :'prestador_id', :'servico_id', '2026-10-05', '10:00', '10:30');

\echo ''
\echo '=== CENÁRIO 3: mesmo prestador, horário sobreposto parcialmente (10:15-10:45) — DEVE SER BLOQUEADO ==='
INSERT INTO agendamento (estabelecimento_id, cliente_id, prestador_id, servico_id, data, horario_inicio, horario_fim)
VALUES (:'estabelecimento_id', :'cliente_id', :'prestador_id', :'servico_id', '2026-10-05', '10:15', '10:45');

\echo ''
\echo '=== CENÁRIO 4: mesmo prestador, horário adjacente (10:30-11:00) — deve PASSAR (sem sobreposição) ==='
INSERT INTO agendamento (estabelecimento_id, cliente_id, prestador_id, servico_id, data, horario_inicio, horario_fim)
VALUES (:'estabelecimento_id', :'cliente_id', :'prestador_id', :'servico_id', '2026-10-05', '10:30', '11:00');

\echo ''
\echo '=== CENÁRIO 5: cancelar o 1º agendamento e tentar de novo no mesmo horário — deve PASSAR ==='
UPDATE agendamento SET status = 'cancelado'
 WHERE data = '2026-10-05' AND horario_inicio = '10:00' AND prestador_id = :'prestador_id';

INSERT INTO agendamento (estabelecimento_id, cliente_id, prestador_id, servico_id, data, horario_inicio, horario_fim)
VALUES (:'estabelecimento_id', :'cliente_id', :'prestador_id', :'servico_id', '2026-10-05', '10:00', '10:30');

\echo ''
\echo '=== CENÁRIO 6: agendamento PENDENTE também ocupa o horário (11:00 pendente, depois 11:10 confirmado) — o 2º DEVE SER BLOQUEADO ==='
INSERT INTO agendamento (estabelecimento_id, cliente_id, prestador_id, servico_id, data, horario_inicio, horario_fim, status)
VALUES (:'estabelecimento_id', :'cliente_id', :'prestador_id', :'servico_id', '2026-10-05', '11:00', '11:30', 'pendente');
INSERT INTO agendamento (estabelecimento_id, cliente_id, prestador_id, servico_id, data, horario_inicio, horario_fim)
VALUES (:'estabelecimento_id', :'cliente_id', :'prestador_id', :'servico_id', '2026-10-05', '11:10', '11:40');

\echo ''
\echo '--- Estado final dos agendamentos de teste ---'
SELECT id, prestador_id, data, horario_inicio, horario_fim, status
  FROM agendamento WHERE estabelecimento_id = :'estabelecimento_id' ORDER BY horario_inicio, id;

\echo ''
\echo '--- Limpando os dados de teste ---'
DELETE FROM agendamento WHERE estabelecimento_id = :'estabelecimento_id';
DELETE FROM estabelecimento WHERE id = :'estabelecimento_id';
DELETE FROM usuario WHERE id IN (:'prestador_id', :'cliente_id');
