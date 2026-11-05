BEGIN;

CREATE OR REPLACE FUNCTION unaccent_lower(texto TEXT) RETURNS TEXT AS $$
    SELECT translate(lower(texto), 'áàâãäéèêëíìîïóòôõöúùûüç', 'aaaaaeeeeiiiiooooouuuuc')
$$ LANGUAGE sql IMMUTABLE;

CREATE TABLE estabelecimento (
    id                              BIGSERIAL PRIMARY KEY,
    administrador_id                BIGINT REFERENCES usuario(id) ON DELETE SET NULL,
    nome                            VARCHAR(150) NOT NULL,
    categoria                       VARCHAR(60)  NOT NULL DEFAULT 'Outro',
    descricao                       TEXT,
    telefone                        VARCHAR(20),
    endereco                        VARCHAR(200),
    cidade                          VARCHAR(100) NOT NULL DEFAULT 'Acreúna — GO',
    abertura                        TIME NOT NULL DEFAULT '09:00',
    fechamento                      TIME NOT NULL DEFAULT '18:00',
    dias_funcionamento              SMALLINT[] NOT NULL DEFAULT '{1,2,3,4,5,6}',
    intervalo_agenda_min            INTEGER NOT NULL DEFAULT 30 CHECK (intervalo_agenda_min BETWEEN 5 AND 240),
    antecedencia_reserva_min        INTEGER NOT NULL DEFAULT 60 CHECK (antecedencia_reserva_min >= 0),
    antecedencia_cancelamento_horas INTEGER NOT NULL DEFAULT 2 CHECK (antecedencia_cancelamento_horas >= 0),
    confirmacao_automatica          BOOLEAN NOT NULL DEFAULT TRUE,
    permissoes_profissional         TEXT[] NOT NULL DEFAULT '{agenda,confirmar,bloquear}',
    ativo                           BOOLEAN NOT NULL DEFAULT TRUE,
    criado_em                       TIMESTAMPTZ NOT NULL DEFAULT now(),
    atualizado_em                   TIMESTAMPTZ NOT NULL DEFAULT now(),
    CHECK (fechamento > abertura)
);

CREATE UNIQUE INDEX uq_estabelecimento_admin ON estabelecimento (administrador_id) WHERE administrador_id IS NOT NULL;

CREATE TRIGGER estabelecimento_atualiza_ts
    BEFORE UPDATE ON estabelecimento
    FOR EACH ROW EXECUTE FUNCTION trg_atualiza_timestamp();

ALTER TABLE prestador
    ADD COLUMN estabelecimento_id BIGINT REFERENCES estabelecimento(id) ON DELETE CASCADE,
    ADD COLUMN convite_pendente   BOOLEAN NOT NULL DEFAULT FALSE;

DO $$
DECLARE p RECORD; novo_id BIGINT;
BEGIN
    FOR p IN SELECT pr.usuario_id, u.nome, pr.localizacao
               FROM prestador pr JOIN usuario u ON u.id = pr.usuario_id
              WHERE pr.estabelecimento_id IS NULL
    LOOP
        INSERT INTO estabelecimento (nome, endereco)
        VALUES ('Estabelecimento de ' || p.nome, p.localizacao)
        RETURNING id INTO novo_id;
        UPDATE prestador SET estabelecimento_id = novo_id WHERE usuario_id = p.usuario_id;
    END LOOP;
END $$;

ALTER TABLE prestador ALTER COLUMN estabelecimento_id SET NOT NULL;
CREATE INDEX idx_prestador_estabelecimento ON prestador (estabelecimento_id);

ALTER TABLE servico
    ADD COLUMN estabelecimento_id BIGINT REFERENCES estabelecimento(id) ON DELETE CASCADE,
    ADD COLUMN descricao          TEXT;

UPDATE servico s SET estabelecimento_id = p.estabelecimento_id
  FROM prestador p WHERE p.usuario_id = s.prestador_id;

ALTER TABLE servico ALTER COLUMN estabelecimento_id SET NOT NULL;
CREATE INDEX idx_servico_estabelecimento ON servico (estabelecimento_id);

CREATE TABLE servico_prestador (
    servico_id   BIGINT NOT NULL REFERENCES servico(id) ON DELETE CASCADE,
    prestador_id BIGINT NOT NULL REFERENCES prestador(usuario_id) ON DELETE CASCADE,
    PRIMARY KEY (servico_id, prestador_id)
);
CREATE INDEX idx_servico_prestador_prestador ON servico_prestador (prestador_id);

INSERT INTO servico_prestador (servico_id, prestador_id)
SELECT id, prestador_id FROM servico;

ALTER TABLE servico DROP COLUMN prestador_id;

DELETE FROM escala WHERE dia_semana IS NULL;
ALTER TABLE escala DROP COLUMN data_especifica;
ALTER TABLE escala DROP COLUMN tipo;
ALTER TABLE escala ALTER COLUMN dia_semana SET NOT NULL;
ALTER TABLE escala
    ADD CONSTRAINT escala_sem_sobreposicao
    EXCLUDE USING gist (
        prestador_id WITH =,
        dia_semana   WITH =,
        tsrange('2000-01-01'::date + hora_inicio, '2000-01-01'::date + hora_fim) WITH &&
    );

CREATE TABLE bloqueio (
    id           BIGSERIAL PRIMARY KEY,
    prestador_id BIGINT NOT NULL REFERENCES prestador(usuario_id) ON DELETE CASCADE,
    data_inicio  DATE NOT NULL,
    data_fim     DATE NOT NULL,
    hora_inicio  TIME,
    hora_fim     TIME,
    motivo       VARCHAR(150),
    criado_em    TIMESTAMPTZ NOT NULL DEFAULT now(),
    CHECK (data_fim >= data_inicio),
    CHECK ((hora_inicio IS NULL AND hora_fim IS NULL) OR (hora_inicio IS NOT NULL AND hora_fim > hora_inicio))
);
CREATE INDEX idx_bloqueio_prestador ON bloqueio (prestador_id, data_inicio, data_fim);

ALTER TABLE cliente ADD COLUMN consentimento_sensivel_em TIMESTAMPTZ;

ALTER TABLE agendamento
    ADD COLUMN estabelecimento_id         BIGINT REFERENCES estabelecimento(id),
    ADD COLUMN valor                      NUMERIC(10,2) NOT NULL DEFAULT 0 CHECK (valor >= 0),
    ADD COLUMN cliente_nome               VARCHAR(150),
    ADD COLUMN cliente_telefone           VARCHAR(20),
    ADD COLUMN presenca_confirmada        BOOLEAN NOT NULL DEFAULT FALSE,
    ADD COLUMN observacoes_registradas_em TIMESTAMPTZ,
    ADD COLUMN observacoes_autor_id       BIGINT REFERENCES usuario(id) ON DELETE SET NULL,
    ADD COLUMN criado_por                 BIGINT REFERENCES usuario(id) ON DELETE SET NULL;

UPDATE agendamento a SET estabelecimento_id = s.estabelecimento_id, valor = s.preco
  FROM servico s WHERE s.id = a.servico_id;

ALTER TABLE agendamento ALTER COLUMN estabelecimento_id SET NOT NULL;
ALTER TABLE agendamento ALTER COLUMN cliente_id DROP NOT NULL;
ALTER TABLE agendamento
    ADD CONSTRAINT agendamento_identifica_cliente CHECK (cliente_id IS NOT NULL OR cliente_nome IS NOT NULL);

ALTER TABLE agendamento DROP CONSTRAINT agendamento_status_check;
ALTER TABLE agendamento
    ADD CONSTRAINT agendamento_status_check
    CHECK (status IN ('pendente','confirmado','cancelado','concluido','no_show'));

ALTER TABLE agendamento DROP CONSTRAINT no_double_booking;
ALTER TABLE agendamento
    ADD CONSTRAINT no_double_booking
    EXCLUDE USING gist (
        prestador_id WITH =,
        periodo      WITH &&
    )
    WHERE (status IN ('confirmado','pendente'));

CREATE INDEX idx_agendamento_estabelecimento ON agendamento (estabelecimento_id, data);

CREATE TABLE notificacao (
    id             BIGSERIAL PRIMARY KEY,
    usuario_id     BIGINT NOT NULL REFERENCES usuario(id) ON DELETE CASCADE,
    agendamento_id BIGINT REFERENCES agendamento(id) ON DELETE SET NULL,
    tipo           VARCHAR(20) NOT NULL CHECK (tipo IN ('confirmado','pendente','alterado','cancelado','lembrete')),
    titulo         VARCHAR(150) NOT NULL,
    detalhe        TEXT,
    lida           BOOLEAN NOT NULL DEFAULT FALSE,
    criado_em      TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX idx_notificacao_usuario ON notificacao (usuario_id, criado_em DESC);

ALTER TABLE log_acesso
    ADD COLUMN estabelecimento_id BIGINT REFERENCES estabelecimento(id) ON DELETE SET NULL;
CREATE INDEX idx_log_acesso_estabelecimento ON log_acesso (estabelecimento_id, criado_em DESC);

COMMIT;
