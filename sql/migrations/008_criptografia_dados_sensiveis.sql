-- 008: Criptografia em repouso (Sprint 8 — 8.3 e 8.4)
-- Após aplicar esta migration, execute: php scripts/migrate_encrypt_existing.php

ALTER TABLE `estabelecimentos`
  ADD COLUMN `mikrotik_api_pass_encrypted` TEXT DEFAULT NULL AFTER `mikrotik_api_pass`;

ALTER TABLE `leads`
  ADD COLUMN `cpf_encrypted`           TEXT DEFAULT NULL AFTER `cpf`,
  ADD COLUMN `cpf_last4`               CHAR(4) DEFAULT NULL AFTER `cpf_encrypted`,
  ADD COLUMN `cpf_hash`                CHAR(64) DEFAULT NULL AFTER `cpf_last4`,
  ADD COLUMN `senha_hotspot_encrypted` TEXT DEFAULT NULL AFTER `senha_hotspot`,
  MODIFY COLUMN `cpf`                  VARCHAR(14) DEFAULT NULL COMMENT 'Legado mascarado (***.***.***-XX) — remoção planejada em sprint futura',
  DROP INDEX `uq_lead_por_estabelecimento`,
  ADD UNIQUE KEY `uq_lead_por_estabelecimento_hash` (`estabelecimento_id`, `cpf_hash`),
  ADD INDEX `idx_mac_address` (`estabelecimento_id`, `mac_address`);
