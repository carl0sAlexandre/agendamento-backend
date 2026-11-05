CREATE EXTENSION IF NOT EXISTS btree_gist;

CREATE TABLE usuario (
    id              BIGSERIAL PRIMARY KEY,
    nome            VARCHAR(150)        NOT NULL,
    email           VARCHAR(180)        NOT NULL UNIQUE,
    senha_hash      VARCHAR(255)        NOT NULL,
    telefone        VARCHAR(20),
    tipo            VARCHAR(20)         NOT NULL CHECK (tipo IN ('cliente','prestador','administrador')),
    status_lgpd     BOOLEAN             NOT NULL DEFAULT FALSE,
    status_lgpd_em  TIMESTAMPTZ,
    ativo           BOOLEAN             NOT NULL DEFAULT TRUE,
    criado_em       TIMESTAMPTZ         NOT NULL DEFAULT now(),
    atualizado_em   TIMESTAMPTZ         NOT NULL DEFAULT now()
);

CREATE INDEX idx_usuario_email ON usuario (email);
CREATE INDEX idx_usuario_tipo  ON usuario (tipo);

CREATE TABLE prestador (
    usuario_id      BIGINT PRIMARY KEY REFERENCES usuario(id) ON DELETE CASCADE,
    especialidade   VARCHAR(120),
    descricao       TEXT,
    localizacao     VARCHAR(200),
    ativo_agenda    BOOLEAN NOT NULL DEFAULT TRUE
);

CREATE TABLE cliente (
    usuario_id      BIGINT PRIMARY KEY REFERENCES usuario(id) ON DELETE CASCADE
);

CREATE TABLE servico (
    id                  BIGSERIAL PRIMARY KEY,
    prestador_id        BIGINT NOT NULL REFERENCES prestador(usuario_id) ON DELETE CASCADE,
    nome                VARCHAR(150) NOT NULL,
    preco               NUMERIC(10,2) NOT NULL CHECK (preco >= 0),
    duracao_estimada    INTEGER NOT NULL CHECK (duracao_estimada > 0),
    ativo               BOOLEAN NOT NULL DEFAULT TRUE,
    criado_em           TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE INDEX idx_servico_prestador ON servico (prestador_id);

CREATE TABLE escala (
    id              BIGSERIAL PRIMARY KEY,
    prestador_id    BIGINT NOT NULL REFERENCES prestador(usuario_id) ON DELETE CASCADE,
    dia_semana      SMALLINT CHECK (dia_semana BETWEEN 0 AND 6),
    data_especifica DATE,
    hora_inicio     TIME NOT NULL,
    hora_fim        TIME NOT NULL,
    tipo            VARCHAR(20) NOT NULL DEFAULT 'disponivel' CHECK (tipo IN ('disponivel','bloqueio')),
    CHECK (hora_fim > hora_inicio),
    CHECK (
        (dia_semana IS NOT NULL AND data_especifica IS NULL) OR
        (dia_semana IS NULL AND data_especifica IS NOT NULL)
    )
);

CREATE INDEX idx_escala_prestador ON escala (prestador_id);

CREATE TABLE agendamento (
    id              BIGSERIAL PRIMARY KEY,
    cliente_id      BIGINT NOT NULL REFERENCES cliente(usuario_id),
    prestador_id    BIGINT NOT NULL REFERENCES prestador(usuario_id),
    servico_id      BIGINT NOT NULL REFERENCES servico(id),
    data            DATE   NOT NULL,
    horario_inicio  TIME   NOT NULL,
    horario_fim     TIME   NOT NULL,
    status          VARCHAR(20) NOT NULL DEFAULT 'confirmado'
                        CHECK (status IN ('confirmado','cancelado','concluido','no_show')),
    observacoes     TEXT,

    criado_em       TIMESTAMPTZ NOT NULL DEFAULT now(),
    atualizado_em   TIMESTAMPTZ NOT NULL DEFAULT now(),

    CHECK (horario_fim > horario_inicio),

    periodo tsrange GENERATED ALWAYS AS (
        tsrange(
            (data + horario_inicio)::timestamp,
            (data + horario_fim)::timestamp,
            '[)'
        )
    ) STORED
);

CREATE INDEX idx_agendamento_cliente   ON agendamento (cliente_id);
CREATE INDEX idx_agendamento_prestador ON agendamento (prestador_id, data);

ALTER TABLE agendamento
    ADD CONSTRAINT no_double_booking
    EXCLUDE USING gist (
        prestador_id WITH =,
        periodo      WITH &&
    )
    WHERE (status = 'confirmado');

CREATE OR REPLACE FUNCTION trg_atualiza_timestamp()
RETURNS TRIGGER AS $$
BEGIN
    NEW.atualizado_em = now();
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER usuario_atualiza_ts
    BEFORE UPDATE ON usuario
    FOR EACH ROW EXECUTE FUNCTION trg_atualiza_timestamp();

CREATE TRIGGER agendamento_atualiza_ts
    BEFORE UPDATE ON agendamento
    FOR EACH ROW EXECUTE FUNCTION trg_atualiza_timestamp();

CREATE TABLE sessao (
    id                  BIGSERIAL PRIMARY KEY,
    usuario_id          BIGINT NOT NULL REFERENCES usuario(id) ON DELETE CASCADE,
    token_hash          VARCHAR(64) NOT NULL UNIQUE,
    criado_em           TIMESTAMPTZ NOT NULL DEFAULT now(),
    ultima_atividade_em TIMESTAMPTZ NOT NULL DEFAULT now(),
    expira_em           TIMESTAMPTZ NOT NULL,
    ip_origem           VARCHAR(45),
    revogado            BOOLEAN NOT NULL DEFAULT FALSE
);

CREATE INDEX idx_sessao_token   ON sessao (token_hash) WHERE NOT revogado;
CREATE INDEX idx_sessao_usuario ON sessao (usuario_id);

CREATE TABLE log_acesso (
    id          BIGSERIAL PRIMARY KEY,
    usuario_id  BIGINT REFERENCES usuario(id) ON DELETE SET NULL,
    acao        VARCHAR(50) NOT NULL,
    detalhe     TEXT,
    ip_origem   VARCHAR(45),
    criado_em   TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE INDEX idx_log_acesso_usuario ON log_acesso (usuario_id);
CREATE INDEX idx_log_acesso_criado  ON log_acesso (criado_em);
