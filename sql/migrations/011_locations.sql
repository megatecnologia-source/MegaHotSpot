-- 011: Unidades independentes / locations (Sprint 8 — 8.10)

CREATE TABLE IF NOT EXISTS `locations` (
  `id`                          INT AUTO_INCREMENT PRIMARY KEY,
  `estabelecimento_id`          INT NOT NULL,
  `cliente_token`               CHAR(36) NOT NULL UNIQUE COMMENT 'UUID v4 — X-Auth-Token da unidade',
  `nome`                        VARCHAR(255) NOT NULL,
  `tipo`                        ENUM('restaurante','loja','academia','clinica') NOT NULL DEFAULT 'restaurante',
  `endereco`                    VARCHAR(255) DEFAULT NULL,
  `mikrotik_ip`                 VARCHAR(45) NOT NULL DEFAULT '',
  `mikrotik_port`               SMALLINT UNSIGNED NOT NULL DEFAULT 443,
  `mikrotik_api_user`           VARCHAR(100) NOT NULL DEFAULT '',
  `mikrotik_api_pass_encrypted` TEXT DEFAULT NULL,
  `mikrotik_profile`            VARCHAR(100) NOT NULL DEFAULT 'hotspot-guest',
  `ativo`                       TINYINT(1) NOT NULL DEFAULT 1,
  `data_criacao`                TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`estabelecimento_id`) REFERENCES `estabelecimentos`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Migra 1 location padrão para cada estabelecimento existente que ainda não possui unidade
INSERT INTO `locations` (
  `estabelecimento_id`, `cliente_token`, `nome`, `tipo`,
  `mikrotik_ip`, `mikrotik_port`, `mikrotik_api_user`, `mikrotik_api_pass_encrypted`, `mikrotik_profile`, `ativo`
)
SELECT
  e.`id`, UUID(), e.`nome`, 'restaurante',
  e.`mikrotik_ip`, e.`mikrotik_port`, e.`mikrotik_api_user`, e.`mikrotik_api_pass_encrypted`, e.`mikrotik_profile`, e.`ativo`
FROM `estabelecimentos` e
WHERE NOT EXISTS (
  SELECT 1 FROM `locations` l WHERE l.`estabelecimento_id` = e.`id`
);

ALTER TABLE `leads`
  ADD COLUMN `location_id` INT DEFAULT NULL AFTER `estabelecimento_id`,
  ADD INDEX `idx_location_sync` (`location_id`, `mikrotik_sync_status`),
  ADD CONSTRAINT `fk_leads_location` FOREIGN KEY (`location_id`) REFERENCES `locations`(`id`) ON DELETE SET NULL;

ALTER TABLE `consents`
  ADD CONSTRAINT `fk_consents_location` FOREIGN KEY (`location_id`) REFERENCES `locations`(`id`) ON DELETE SET NULL;
