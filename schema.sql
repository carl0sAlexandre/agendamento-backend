-- =====================================================================
-- Plataforma Web de Agendamento — Schema do banco de dados
-- Derivado do Diagrama de Classes (Figura 1) do TCC.
-- PostgreSQL 14+ (usa EXCLUDE constraint com GiST, requer btree_gist)
-- =====================================================================

-- Extensão necessária para permitir EXCLUDE com igualdade (=) combinada
-- a sobreposição de intervalo (&&) no mesmo índice GiST.
CREATE EXTENSION IF NOT EXISTS btree_gist;

-- ---------------------------------------------------------------------
-- USUARIO (superclasse abstrata do diagrama: Prestador e Cliente herdam
-- dela). Implementada como "tabela pai" via herança de tabela relacional
-- (chave estrangeira 1:1), e não herança física do Postgres, para manter
-- portabilidade e simplicidade de FKs.
-- ---------------------------------------------------------------------
CREATE TABLE usuario (
    id              BIGSERIAL PRIMARY KEY,
    nome            VARCHAR(150)        NOT NULL,
    email           VARCHAR(180)        NOT NULL UNIQUE,
    senha_hash      VARCHAR(255)        NOT NULL,   -- bcrypt/Argon2, nunca texto puro
    telefone        VARCHAR(20),
    tipo            VARCHAR(20)         NOT NULL CHECK (tipo IN ('cliente','prestador','administrador')),
    status_lgpd     BOOLEAN             NOT NULL DEFAULT FALSE,  -- aceite do termo (RF11)
    status_lgpd_em  TIMESTAMPTZ,                                  -- carimbo do consentimento
    ativo           BOOLEAN             NOT NULL DEFAULT TRUE,
    criado_em       TIMESTAMPTZ         NOT NULL DEFAULT now(),
    atualizado_em   TIMESTAMPTZ         NOT NULL DEFAULT now()
);

CREATE INDEX idx_usuario_email ON usuario (email);
CREATE INDEX idx_usuario_tipo  ON usuario (tipo);

-- ---------------------------------------------------------------------
-- PRESTADOR (herança de Usuario via FK 1:1)
-- ---------------------------------------------------------------------
CREATE TABLE prestador (
    usuario_id      BIGINT PRIMARY KEY REFERENCES usuario(id) ON DELETE CASCADE,
    especialidade   VARCHAR(120),
    descricao       TEXT,
    localizacao     VARCHAR(200),        -- foco no município de Acreúna (RF06)
    ativo_agenda    BOOLEAN NOT NULL DEFAULT TRUE
);

-- ---------------------------------------------------------------------
-- CLIENTE (herança de Usuario via FK 1:1)
-- ---------------------------------------------------------------------
CREATE TABLE cliente (
    usuario_id      BIGINT PRIMARY KEY REFERENCES usuario(id) ON DELETE CASCADE
);

-- ---------------------------------------------------------------------
-- SERVICO (oferecido por um Prestador — associação "oferece")
-- ---------------------------------------------------------------------
CREATE TABLE servico (
    id                  BIGSERIAL PRIMARY KEY,
    prestador_id        BIGINT NOT NULL REFERENCES prestador(usuario_id) ON DELETE CASCADE,
    nome                VARCHAR(150) NOT NULL,
    preco               NUMERIC(10,2) NOT NULL CHECK (preco >= 0),
    duracao_estimada    INTEGER NOT NULL CHECK (duracao_estimada > 0), -- minutos
    ativo               BOOLEAN NOT NULL DEFAULT TRUE,
    criado_em           TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE INDEX idx_servico_prestador ON servico (prestador_id);

-- ---------------------------------------------------------------------
-- ESCALA (agenda de trabalho do prestador, por dia da semana ou data
-- específica — usada para RF04 e RF08, e para validar disponibilidade)
-- ---------------------------------------------------------------------
CREATE TABLE escala (
    id              BIGSERIAL PRIMARY KEY,
    prestador_id    BIGINT NOT NULL REFERENCES prestador(usuario_id) ON DELETE CASCADE,
    dia_semana      SMALLINT CHECK (dia_semana BETWEEN 0 AND 6), -- 0=domingo ... 6=sábado; NULL se for bloqueio de data específica
    data_especifica DATE,                                        -- usado para bloqueios pontuais (RF08); NULL se for regra semanal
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

-- ---------------------------------------------------------------------
-- AGENDAMENTO (classe central do diagrama — associações "realiza" com
-- Cliente e "gerencia" com Prestador, e "contém" com Servico)
-- ---------------------------------------------------------------------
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
    observacoes     TEXT,               -- RF12: histórico/observações técnicas
                                         -- ATENÇÃO LGPD: pode conter dado sensível
                                         -- (art. 5º, II) em nichos de estética — ver
                                         -- seção 3.5 do TCC quanto a consentimento
                                         -- específico e restrição de acesso.
    criado_em       TIMESTAMPTZ NOT NULL DEFAULT now(),
    atualizado_em   TIMESTAMPTZ NOT NULL DEFAULT now(),

    CHECK (horario_fim > horario_inicio),

    -- Coluna gerada: combina data + hora em um intervalo de timestamp,
    -- necessária para a EXCLUDE constraint abaixo (não se compara TIME
    -- puro entre datas diferentes; é preciso ancorar a data).
    periodo tsrange GENERATED ALWAYS AS (
        tsrange(
            (data + horario_inicio)::timestamp,
            (data + horario_fim)::timestamp,
            '[)'   -- intervalo semiaberto: 10:00–10:30 não conflita com 10:30–11:00
        )
    ) STORED
);

CREATE INDEX idx_agendamento_cliente   ON agendamento (cliente_id);
CREATE INDEX idx_agendamento_prestador ON agendamento (prestador_id, data);

-- =====================================================================
-- A PROMESSA CENTRAL DO TRABALHO (RF10): impedir o double booking.
--
-- Uma EXCLUDE constraint com GiST garante, em nível de banco de dados —
-- não apenas na aplicação —, que dois agendamentos do MESMO prestador
-- nunca tenham períodos que se sobrepõem, desde que ambos estejam com
-- status 'confirmado'. Agendamentos cancelados não entram na checagem
-- (índice parcial via WHERE), permitindo reagendar um horário liberado.
-- =====================================================================
ALTER TABLE agendamento
    ADD CONSTRAINT no_double_booking
    EXCLUDE USING gist (
        prestador_id WITH =,
        periodo      WITH &&
    )
    WHERE (status = 'confirmado');

-- ---------------------------------------------------------------------
-- Gatilho simples para manter "atualizado_em" em dia (útil para futuros
-- relatórios de auditoria / LGPD, art. 37).
-- ---------------------------------------------------------------------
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

-- ---------------------------------------------------------------------
-- SESSAO — apoia o RNF09 (expiração automática de sessão por inatividade
-- e invalidação de token no logout). O token em si NUNCA é armazenado;
-- guarda-se apenas o hash SHA-256 dele, mesmo princípio de não guardar
-- segredo em texto puro aplicado às senhas (seção 3.5 do TCC).
-- ---------------------------------------------------------------------
CREATE TABLE sessao (
    id                  BIGSERIAL PRIMARY KEY,
    usuario_id          BIGINT NOT NULL REFERENCES usuario(id) ON DELETE CASCADE,
    token_hash          VARCHAR(64) NOT NULL UNIQUE, -- sha256 hex
    criado_em           TIMESTAMPTZ NOT NULL DEFAULT now(),
    ultima_atividade_em TIMESTAMPTZ NOT NULL DEFAULT now(),
    expira_em           TIMESTAMPTZ NOT NULL,
    ip_origem           VARCHAR(45),
    revogado            BOOLEAN NOT NULL DEFAULT FALSE
);

CREATE INDEX idx_sessao_token   ON sessao (token_hash) WHERE NOT revogado;
CREATE INDEX idx_sessao_usuario ON sessao (usuario_id);

-- ---------------------------------------------------------------------
-- LOG_ACESSO — trilha de auditoria exigida pela seção 3.5 (art. 37 LGPD):
-- usuário, ação, data/hora e IP de origem.
-- ---------------------------------------------------------------------
CREATE TABLE log_acesso (
    id          BIGSERIAL PRIMARY KEY,
    usuario_id  BIGINT REFERENCES usuario(id) ON DELETE SET NULL,
    acao        VARCHAR(50) NOT NULL,   -- ex.: 'login_sucesso', 'login_falha', 'logout'
    detalhe     TEXT,
    ip_origem   VARCHAR(45),
    criado_em   TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE INDEX idx_log_acesso_usuario ON log_acesso (usuario_id);
CREATE INDEX idx_log_acesso_criado  ON log_acesso (criado_em);
