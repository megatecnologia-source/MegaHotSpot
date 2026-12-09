# Contexto do Projeto: Mega Hotspot SaaS

## 🎯 Visão Geral
Plataforma SaaS minimalista para captura de leads e controle de visitas via MikroTik Hotspot. O roteador autentica localmente e sincroniza os dados via REST API (Push/Pull). O sistema oferece painéis para donos de estabelecimentos e Super-Admin.

## 💻 Stack Tecnológica
- **Ambiente:** Hostinger Business / Ubuntu Server (LAMP Stack).
- **Linguagem:** PHP 8.x nativo (Estilo funcional/procedural limpo, sem frameworks).
- **Banco de Dados:** MySQL (InnoDB, utf8mb4).
- **Frontend:** HTML/CSS/JS vanilla sem frameworks nem CDN externo no portal ou painel admin.

## 🏗️ Arquitetura Multi-Tenant
- **Isolamento:** Cada unidade (`locations`) possui um `cliente_token` UUID único (com fallback para o `cliente_token` do estabelecimento).
- **Relacionamento:** Tabelas de dados (`locations`, `leads`, `visits`, `consents`, `audit_logs`, `usuarios_admin`) vinculadas a `estabelecimentos` via FK.
- **Segurança de Dados:** Consultas ao banco devem sempre filtrar pelo `estabelecimento_id` da sessão ativa ou token validado.

## 📏 Regras de Codificação
- **DB:** Uso obrigatório de PDO com Prepared Statements. Proibido concatenar variáveis em SQL.
- **Credenciais:** `config/db.php` lê exclusivamente variáveis de ambiente (`DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`) — proibido manter fallbacks ou senhas no código.
- **Criptografia em repouso:** Dados sensíveis (`cpf_encrypted`, `senha_hotspot_encrypted`, `mikrotik_api_pass_encrypted`) devem usar obrigatoriamente `config/crypto.php` (AES-256-GCM via `APP_ENCRYPTION_KEY`, com busca por `cpf_hash` SHA-256 e exibição mascarada `***.***.***-XX`). Nunca logar valores descriptografados.
- **LGPD & Auditoria:** Todo cadastro/recadastro exige consentimento explícito (`consents`) e registra evento em `audit_logs`.
- **CORS:** Restringir via `ALLOWED_ORIGINS` (`config/app.php`), nunca `Access-Control-Allow-Origin: *`.
- **Respostas:** Endpoints de API devem retornar cabeçalhos `application/json` e códigos de status HTTP corretos (200, 201, 400, 401, 403, 405, 500).
- **Sessão:** Autenticação do Dashboard via `PHP Session` segura (`session_regenerate_id(true)` e cookies `httponly`).

## 🗂️ Estrutura de Pastas
- `/api/v1`: Endpoints JSON (`sync.php`, `sync_status.php`, `visit.php`, `mac_check.php`, `pending_users.php`, `confirm_sync.php`, `leads.php`, `export.php`, `router.php`, etc.)
- `/admin`: Painel administrativo do estabelecimento
- `/superadmin`: Painel mestre da Mega Tecnologias (estabelecimentos + `locations`)
- `/hotspot`: Pacote do portal captivo para upload no MikroTik
- `/config`: `db.php`, `crypto.php`, `security.php`, `app.php`
- `/sql`: `schema.sql`, `seed.sql` e `/sql/migrations/` (`001`..`012`)
