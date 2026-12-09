-- Seed de dados de teste (Sprint 8)
-- Troque os hashes abaixo pelos gerados em scripts/setup_db.sh antes de usar em staging/teste.

-- Superadmin (placeholder de hash — gere via scripts/setup_db.sh)
INSERT INTO `superadmins` (`email`, `password_hash`) VALUES (
  'admin@megatecnologias.com',
  'GERAR_HASH_SUPERADMIN'
);

-- Estabelecimento de teste (sem senha em texto puro no repositório)
INSERT INTO `estabelecimentos` (
  `cliente_token`, `nome`, `logo_url`, `email_login`, `password_hash`,
  `mikrotik_ip`, `mikrotik_port`, `mikrotik_api_user`, `mikrotik_api_pass`, `mikrotik_profile`,
  `cor_primaria`, `cor_secundaria`, `cor_fundo1`, `cor_fundo2`, `boas_vindas`,
  `lgpd_nome_empresa`, `lgpd_cnpj`, `lgpd_email_dpo`, `lgpd_url_politica`, `lgpd_texto_consentimento`
) VALUES (
  'd2a23ebf-8f8d-4a11-82f5-db981f3b0e12',
  'Bar do Teste',
  '',
  'barteste@megatecnologias.com',
  'GERAR_HASH_ADMIN',
  '192.168.88.1', 443, 'api-megahotspot', '', 'hotspot-guest',
  '#6C63FF', '#4CAF50', '#0f0f1a', '#1a1a3e',
  'Bem-vindo ao Bar do Teste! Wi-Fi grátis para você.',
  'Bar do Teste Ltda.', '00.000.000/0001-00', 'privacidade@bardoteste.com.br', '',
  'Autorizo o uso dos meus dados conforme a LGPD — Lei 13.709/2018.'
);

-- Unidade inicial (Location) do estabelecimento de teste
INSERT INTO `locations` (
  `estabelecimento_id`, `cliente_token`, `nome`, `tipo`, `endereco`,
  `mikrotik_ip`, `mikrotik_port`, `mikrotik_api_user`, `mikrotik_profile`
) VALUES (
  1,
  'e4f5a6b7-1122-4c33-9d44-556677889900',
  'Bar do Teste — Matriz',
  'restaurante',
  'Rua Exemplo, 100',
  '192.168.88.1', 443, 'api-megahotspot', 'hotspot-guest'
);

-- Lead de exemplo (CPF mascarado + hash para teste local)
INSERT INTO `leads` (
  `estabelecimento_id`, `location_id`, `cpf`, `cpf_last4`, `cpf_hash`,
  `nome`, `whatsapp`, `email`, `instagram`, `data_nascimento`, `genero`,
  `mac_address`, `mikrotik_sync_status`, `mikrotik_synced_at`
) VALUES (
  1, 1, '***.***.***-25', '4725', SHA2('52998224725', 256),
  'João Teste', '11999990000', 'joao@teste.com', 'joaoteste', '1995-04-20', 'masculino',
  'AA:BB:CC:DD:EE:FF', 'synced', CURRENT_TIMESTAMP
);

-- Consentimento e visita inicial de exemplo
INSERT INTO `consents` (`lead_id`, `estabelecimento_id`, `location_id`, `versao_termo`, `texto_consentimento`, `ip_address`)
VALUES (1, 1, 1, '1.0', 'Autorizo o uso dos meus dados conforme a LGPD — Lei 13.709/2018.', '127.0.0.1');

INSERT INTO `visits` (`lead_id`, `estabelecimento_id`, `location_id`, `mac_address`, `ip_address`, `source`)
VALUES (1, 1, 1, 'AA:BB:CC:DD:EE:FF', '192.168.88.50', 'first');
