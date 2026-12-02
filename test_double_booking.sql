\set QUIET on
\pset footer off
\echo '--- Preparando dados de teste (1 estabelecimento, 2 prestadores, 1 cliente, 1 serviço) ---'

INSERT INTO estabelecimento (nome, categoria)
VALUES ('Estabelecimento Teste Double Booking', 'Barbearia')
RETURNING id \gset estabelecimento_

INSERT INTO usuario (nome, email, senha_hash, tipo, status_lgpd)
VALUES ('Prestador A', 'prestador.a.double-booking@teste.invalid', 'hash_fake', 'prestador', true)
RETURNING id \gset prestador_a_
INSERT INTO prestador (usuario_id, estabelecimento_id, especialidade)
VALUES (:'prestador_a_id', :'estabelecimento_id', 'Barbearia');

INSERT INTO usuario (nome, email, senha_hash, tipo, status_lgpd)
VALUES ('Prestador B', 'prestador.b.double-booking@teste.invalid', 'hash_fake', 'prestador', true)
RETURNING id \gset prestador_b_
INSERT INTO prestador (usuario_id, estabelecimento_id, especialidade)
VALUES (:'prestador_b_id', :'estabelecimento_id', 'Barbearia');

INSERT INTO usuario (nome, email, senha_hash, tipo, status_lgpd)
VALUES ('Cliente Teste DB', 'cliente.double-booking@teste.invalid', 'hash_fake', 'cliente', true)
RETURNING id \gset cliente_
INSERT INTO cliente (usuario_id) VALUES (:'cliente_id');

INSERT INTO servico (estabelecimento_id, nome, preco, duracao_estimada)
VALUES (:'estabelecimento_id', 'Corte de cabelo', 35.00, 30)
RETURNING id \gset servico_
INSERT INTO servico_prestador (servico_id, prestador_id)
VALUES (:'servico_id', :'prestador_a_id'), (:'servico_id', :'prestador_b_id');

\set QUIET off
\set ECHO queries

\echo ''
\echo '=== REFERÊNCIA: agendamento confirmado do Prestador A das 10h00 às 10h30 ==='
INSERT INTO agendamento (estabelecimento_id, cliente_id, prestador_id, servico_id, data, horario_inicio, horario_fim)
VALUES (:'estabelecimento_id', :'cliente_id', :'prestador_a_id', :'servico_id', '2026-12-14', '10:00', '10:30')
RETURNING id, prestador_id, data, horario_inicio, horario_fim, status;

\echo ''
\echo '=== CENÁRIO 1 – sobreposição total: Prestador A, 10h00 às 10h30 (esperado: REJEITADO) ==='
INSERT INTO agendamento (estabelecimento_id, cliente_id, prestador_id, servico_id, data, horario_inicio, horario_fim)
VALUES (:'estabelecimento_id', :'cliente_id', :'prestador_a_id', :'servico_id', '2026-12-14', '10:00', '10:30')
RETURNING id, prestador_id, data, horario_inicio, horario_fim, status;

\echo ''
\echo '=== CENÁRIO 2 – sobreposição parcial: Prestador A, 10h15 às 10h45 (esperado: REJEITADO) ==='
INSERT INTO agendamento (estabelecimento_id, cliente_id, prestador_id, servico_id, data, horario_inicio, horario_fim)
VALUES (:'estabelecimento_id', :'cliente_id', :'prestador_a_id', :'servico_id', '2026-12-14', '10:15', '10:45')
RETURNING id, prestador_id, data, horario_inicio, horario_fim, status;

\echo ''
\echo '=== CENÁRIO 3 – horários adjacentes: Prestador A, 10h30 às 11h00 (esperado: ACEITO) ==='
INSERT INTO agendamento (estabelecimento_id, cliente_id, prestador_id, servico_id, data, horario_inicio, horario_fim)
VALUES (:'estabelecimento_id', :'cliente_id', :'prestador_a_id', :'servico_id', '2026-12-14', '10:30', '11:00')
RETURNING id, prestador_id, data, horario_inicio, horario_fim, status;

\echo ''
\echo '=== CENÁRIO 4 – mesmo horário com outro prestador: Prestador B, 10h00 às 10h30 (esperado: ACEITO) ==='
INSERT INTO agendamento (estabelecimento_id, cliente_id, prestador_id, servico_id, data, horario_inicio, horario_fim)
VALUES (:'estabelecimento_id', :'cliente_id', :'prestador_b_id', :'servico_id', '2026-12-14', '10:00', '10:30')
RETURNING id, prestador_id, data, horario_inicio, horario_fim, status;

\echo ''
\echo '=== CENÁRIO 5 – horário liberado por cancelamento: cancela a referência e reagenda Prestador A, 10h00 às 10h30 (esperado: ACEITO) ==='
UPDATE agendamento SET status = 'cancelado'
 WHERE prestador_id = :'prestador_a_id' AND data = '2026-12-14' AND horario_inicio = '10:00' AND status = 'confirmado'
RETURNING id, prestador_id, horario_inicio, horario_fim, status;
INSERT INTO agendamento (estabelecimento_id, cliente_id, prestador_id, servico_id, data, horario_inicio, horario_fim)
VALUES (:'estabelecimento_id', :'cliente_id', :'prestador_a_id', :'servico_id', '2026-12-14', '10:00', '10:30')
RETURNING id, prestador_id, data, horario_inicio, horario_fim, status;

\echo ''
\echo '=== CENÁRIO 6 – horário ocupado por agendamento pendente: pendente 11h00 às 11h30, depois Prestador A 11h10 às 11h40 (esperado: REJEITADO) ==='
INSERT INTO agendamento (estabelecimento_id, cliente_id, prestador_id, servico_id, data, horario_inicio, horario_fim, status)
VALUES (:'estabelecimento_id', :'cliente_id', :'prestador_a_id', :'servico_id', '2026-12-14', '11:00', '11:30', 'pendente')
RETURNING id, prestador_id, data, horario_inicio, horario_fim, status;
INSERT INTO agendamento (estabelecimento_id, cliente_id, prestador_id, servico_id, data, horario_inicio, horario_fim)
VALUES (:'estabelecimento_id', :'cliente_id', :'prestador_a_id', :'servico_id', '2026-12-14', '11:10', '11:40')
RETURNING id, prestador_id, data, horario_inicio, horario_fim, status;

\echo ''
\echo '=== ESTADO FINAL da agenda de 14/12/2026 ==='
SELECT a.id, u.nome AS prestador, a.horario_inicio, a.horario_fim, a.status
  FROM agendamento a JOIN usuario u ON u.id = a.prestador_id
 WHERE a.estabelecimento_id = :'estabelecimento_id'
 ORDER BY u.nome, a.horario_inicio, a.id;

\set ECHO none
\set QUIET on
\echo ''
\echo '--- Limpando os dados de teste ---'
DELETE FROM agendamento WHERE estabelecimento_id = :'estabelecimento_id';
DELETE FROM estabelecimento WHERE id = :'estabelecimento_id';
DELETE FROM usuario WHERE id IN (:'prestador_a_id', :'prestador_b_id', :'cliente_id');
