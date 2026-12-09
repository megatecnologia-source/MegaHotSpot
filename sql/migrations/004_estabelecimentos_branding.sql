-- 004: Identidade visual (branding) do portal captivo

ALTER TABLE `estabelecimentos`
  ADD COLUMN `logo_url`       VARCHAR(500) DEFAULT NULL AFTER `nome`,
  ADD COLUMN `cor_primaria`   VARCHAR(7)   NOT NULL DEFAULT '#6C63FF' AFTER `mikrotik_profile`,
  ADD COLUMN `cor_secundaria` VARCHAR(7)   NOT NULL DEFAULT '#4CAF50' AFTER `cor_primaria`,
  ADD COLUMN `cor_fundo1`     VARCHAR(7)   NOT NULL DEFAULT '#0f0f1a' AFTER `cor_secundaria`,
  ADD COLUMN `cor_fundo2`     VARCHAR(7)   NOT NULL DEFAULT '#1a1a3e' AFTER `cor_fundo1`,
  ADD COLUMN `boas_vindas`    VARCHAR(255) DEFAULT NULL AFTER `cor_fundo2`;
