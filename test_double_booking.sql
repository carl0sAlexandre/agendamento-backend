-- =====================================================================
-- TESTE DA CONSTRAINT ANTI-DOUBLE-BOOKING (RF10)
-- Este script cria dados mínimos e tenta cinco cenários. Rode com:
--   psql -h localhost -U agendaapp -d agendamento_db -f test_double_booking.sql
-- Cada bloco mostra no terminal se o INSERT passou (esperado) ou foi
-- bloqueado (esperado também, quando é o cenário de conflito).
-- =====================================================================

\echo '--- Preparando dados de teste (1 prestador, 1 cliente, 1 serviço) ---'

INSERT INTO usuario (nome, email, senha_hash, tipo, status_lgpd)
VALUES ('Prestador Teste', 'prestador@teste.com', 'hash_fake', 'prestador', true)
RETURNING id \gset prestador_
INSERT INTO prestador (usuario_id, especialidade, localizacao)
VALUES (:'prestador_id', 'Barbearia', 'Acreúna-GO');

INSERT INTO usuario (nome, email, senha_hash, tipo, status_lgpd)
VALUES ('Cliente Teste', 'cliente@teste.com', 'hash_fake', 'cliente', true)
RETURNING id \gset cliente_
INSERT INTO cliente (usuario_id) VALUES (:'cliente_id');

INSERT INTO servico (prestador_id, nome, preco, duracao_estimada)
VALUES (:'prestador_id', 'Corte de cabelo', 35.00, 30)
RETURNING id \gset servico_

\echo ''
\echo '=== CENÁRIO 1: primeiro agendamento das 10:00 às 10:30 — deve PASSAR ==='
INSERT INTO agendamento (cliente_id, prestador_id, servico_id, data, horario_inicio, horario_fim)
VALUES (:'cliente_id', :'prestador_id', :'servico_id', '2026-10-05', '10:00', '10:30');

\echo ''
\echo '=== CENÁRIO 2: mesmo prestador, mesmo horário exato — DEVE SER BLOQUEADO ==='
INSERT INTO agendamento (cliente_id, prestador_id, servico_id, data, horario_inicio, horario_fim)
VALUES (:'cliente_id', :'prestador_id', :'servico_id', '2026-10-05', '10:00', '10:30');

\echo ''
\echo '=== CENÁRIO 3: mesmo prestador, horário sobreposto parcialmente (10:15-10:45) — DEVE SER BLOQUEADO ==='
INSERT INTO agendamento (cliente_id, prestador_id, servico_id, data, horario_inicio, horario_fim)
VALUES (:'cliente_id', :'prestador_id', :'servico_id', '2026-10-05', '10:15', '10:45');

\echo ''
\echo '=== CENÁRIO 4: mesmo prestador, horário adjacente (10:30-11:00) — deve PASSAR (sem sobreposição) ==='
INSERT INTO agendamento (cliente_id, prestador_id, servico_id, data, horario_inicio, horario_fim)
VALUES (:'cliente_id', :'prestador_id', :'servico_id', '2026-10-05', '10:30', '11:00');

\echo ''
\echo '=== CENÁRIO 5: cancelar o 1º agendamento e tentar de novo no mesmo horário — deve PASSAR ==='
UPDATE agendamento SET status = 'cancelado'
 WHERE data = '2026-10-05' AND horario_inicio = '10:00' AND prestador_id = :'prestador_id';

INSERT INTO agendamento (cliente_id, prestador_id, servico_id, data, horario_inicio, horario_fim)
VALUES (:'cliente_id', :'prestador_id', :'servico_id', '2026-10-05', '10:00', '10:30');

\echo ''
\echo '--- Estado final da tabela agendamento ---'
SELECT id, prestador_id, data, horario_inicio, horario_fim, status
FROM agendamento ORDER BY id;
