-- Migração para Etapa 2: Conector Nubank MCP

ALTER TABLE usuarios
    ADD COLUMN IF NOT EXISTS nubank_mcp_url VARCHAR(255) NULL DEFAULT 'https://nu-mcp.nubank.com.br/',
    ADD COLUMN IF NOT EXISTS nubank_mcp_token TEXT NULL;
