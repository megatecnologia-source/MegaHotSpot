-- 005: Campos LGPD em estabelecimentos

ALTER TABLE `estabelecimentos`
  ADD COLUMN `lgpd_nome_empresa`        VARCHAR(255) DEFAULT NULL AFTER `boas_vindas`,
  ADD COLUMN `lgpd_cnpj`                VARCHAR(18)  DEFAULT NULL AFTER `lgpd_nome_empresa`,
  ADD COLUMN `lgpd_email_dpo`           VARCHAR(255) DEFAULT NULL AFTER `lgpd_cnpj`,
  ADD COLUMN `lgpd_url_politica`        VARCHAR(500) DEFAULT NULL AFTER `lgpd_email_dpo`,
  ADD COLUMN `lgpd_texto_consentimento` TEXT         DEFAULT NULL AFTER `lgpd_url_politica`;
