-- Migração para correção de transações recorrentes e parceladas

ALTER TABLE transacoes
    ADD COLUMN IF NOT EXISTS dia_vencimento TINYINT NULL;
