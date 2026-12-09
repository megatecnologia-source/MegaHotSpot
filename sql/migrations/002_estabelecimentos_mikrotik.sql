-- 002: Integração MikroTik em estabelecimentos

ALTER TABLE `estabelecimentos`
  ADD COLUMN `mikrotik_ip`       VARCHAR(45) NOT NULL DEFAULT '' AFTER `nome`,
  ADD COLUMN `mikrotik_port`     SMALLINT UNSIGNED NOT NULL DEFAULT 443 AFTER `mikrotik_ip`,
  ADD COLUMN `mikrotik_api_user` VARCHAR(100) NOT NULL DEFAULT '' AFTER `mikrotik_port`,
  ADD COLUMN `mikrotik_api_pass` VARCHAR(255) NOT NULL DEFAULT '' AFTER `mikrotik_api_user`,
  ADD COLUMN `mikrotik_profile`  VARCHAR(100) NOT NULL DEFAULT 'hotspot-guest' AFTER `mikrotik_api_pass`;
