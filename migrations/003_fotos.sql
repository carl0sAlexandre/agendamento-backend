-- =====================================================================
-- Migração 003 — fotos de estabelecimentos e usuários.
-- Guarda só o caminho público do arquivo (ex.: /uploads/usuarios/ab12.webp);
-- o arquivo fica em public/uploads, fora do banco.
--   psql -h localhost -U postgres -d agendamento_db -f migrations/003_fotos.sql
-- =====================================================================
BEGIN;

ALTER TABLE usuario         ADD COLUMN foto VARCHAR(255);
ALTER TABLE estabelecimento ADD COLUMN foto VARCHAR(255);

COMMIT;
