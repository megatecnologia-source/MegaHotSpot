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
- **Ambiente:** Variáveis vêm do ambiente real (hPanel/`SetEnv`) ou do arquivo `~/.megahotspot.env` fora do `public_html/`, carregado por `config/env.php`. Nunca versionar `.env`, chaves ou backups `.sql`.
- **Proteção web:** `config/`, `sql/`, `logs/`, `scripts/`, `tests/`, `docs/` e `hotspot/` respondem 403 (`.htaccess` da raiz + `.htaccess` por pasta). Não criar arquivo sensível fora dessas pastas.

## 🚀 Deploy (Hostinger)
- **Produção = branch `main`** (`https://github.com/megatecnologia-source/MegaHotSpot.git`), publicada em `public_html/` por Git + webhook. Push em branch de trabalho não publica.
- **Fluxo:** branch de trabalho → PR → `bash scripts/verificar_pre_deploy.sh` → merge na `main` → push → webhook → verificação no hPanel.
- **Migrations e variáveis de ambiente são manuais** e documentadas em cada PR; backup/export do banco antes de qualquer migration.
- **Domínios:** `megatecnologias.com` (sem `.br`), `api.megatecnologias.com` e `painel.megatecnologias.com` apontando para a mesma `public_html/`.
- **Guia oficial:** `docs/deploy-hostinger.md`. Relatórios de sprint em `docs/sprints/`.

## 🗂️ Estrutura de Pastas
- `/api/v1`: Endpoints JSON (`sync.php`, `sync_status.php`, `visit.php`, `mac_check.php`, `pending_users.php`, `confirm_sync.php`, `leads.php`, `export.php`, `router.php`, etc.)
- `/admin`: Painel administrativo do estabelecimento
- `/superadmin`: Painel mestre da Mega Tecnologias (estabelecimentos + `locations`)
- `/hotspot`: Pacote do portal captivo para upload no MikroTik (bloqueado para acesso web em produção)
- `/config`: `db.php`, `crypto.php`, `security.php`, `app.php`, `env.php`
- `/sql`: `schema.sql`, `seed.sql` e `/sql/migrations/` (`001`..`012`)
- `/scripts`: `setup_db.sh`, `build_release.sh`, `migrate_encrypt_existing.php`, `verificar_pre_deploy.sh`
- `/.htaccess`: HTTPS, sem listagem de diretório e bloqueio de pastas/arquivos sensíveis
