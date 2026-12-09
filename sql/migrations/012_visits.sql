-- 012: Histórico de visitas / frequência de retorno (Sprint 8 — 8.11)

CREATE TABLE IF NOT EXISTS `visits` (
  `id`                 INT AUTO_INCREMENT PRIMARY KEY,
  `lead_id`            INT NOT NULL,
  `estabelecimento_id` INT NOT NULL,
  `location_id`        INT DEFAULT NULL,
  `mac_address`        VARCHAR(17) DEFAULT NULL,
  `ip_address`         VARCHAR(45) DEFAULT NULL,
  `started_at`         TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `ended_at`           TIMESTAMP NULL DEFAULT NULL,
  `duration_seconds`   INT DEFAULT NULL,
  `bytes`              BIGINT DEFAULT NULL,
  `source`             ENUM('first','return','recadastro') NOT NULL DEFAULT 'first',
  INDEX `idx_visits_estab_date` (`estabelecimento_id`, `started_at`),
  INDEX `idx_visits_lead` (`lead_id`, `started_at`),
  INDEX `idx_visits_location` (`location_id`, `started_at`),
  FOREIGN KEY (`lead_id`) REFERENCES `leads`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`estabelecimento_id`) REFERENCES `estabelecimentos`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`location_id`) REFERENCES `locations`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
