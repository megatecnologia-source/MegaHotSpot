-- 014: Username do hotspot (nome + 4 dígitos), URL de redirecionamento pós-login
-- e ajuste da coluna legada cpf para o formato mascarado completo (***.***.***-XXXX) (Sprint 11)

ALTER TABLE `leads`
  MODIFY COLUMN `cpf` VARCHAR(16) DEFAULT NULL COMMENT 'Legado mascarado (***.***.***-XXXX) — remoção planejada em sprint futura',
  ADD COLUMN `hotspot_username` VARCHAR(100) DEFAULT NULL AFTER `cpf_hash`,
  ADD UNIQUE KEY `uq_leads_estab_location_username` (`estabelecimento_id`, `location_id`, `hotspot_username`);

ALTER TABLE `locations`
  ADD COLUMN `redirect_url` VARCHAR(500) DEFAULT NULL AFTER `mikrotik_profile`;
