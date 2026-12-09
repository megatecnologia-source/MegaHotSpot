-- 007: Suporte NAT/CGNAT Pull Sync (Sprint 7)

ALTER TABLE `leads`
  ADD COLUMN `senha_hotspot`        VARCHAR(10) DEFAULT NULL COMMENT 'Legado — substituído por senha_hotspot_encrypted na Sprint 8' AFTER `data_atualizacao`,
  ADD COLUMN `mikrotik_sync_status` ENUM('pending','synced','error') NOT NULL DEFAULT 'pending' AFTER `senha_hotspot`,
  ADD COLUMN `mikrotik_synced_at`   TIMESTAMP NULL DEFAULT NULL AFTER `mikrotik_sync_status`,
  ADD INDEX `idx_sync_status` (`estabelecimento_id`, `mikrotik_sync_status`);
