# 📋 Mega Hotspot SaaS — Task Tracker

> Metodologia: SDD (Specification-Driven Development)  
> Spec principal: `SPEC.md` | Sprints: `docs/sprints/`

---

## Sprint 1 — Banco de Dados [`docs/sprints/SPRINT_1_database.md`]
- [x] **1.1** Criar `sql/schema.sql` — incluir colunas de branding (`cor_primaria`, `cor_fundo1/2`, `boas_vindas`) e LGPD (`lgpd_nome_empresa`, `lgpd_cnpj`, `lgpd_email_dpo`, `lgpd_url_politica`, `lgpd_texto_consentimento`) — ver addendum
- [x] **1.2** Criar `sql/seed.sql` (1 superadmin + 1 estabelecimento + 1 lead de teste)
- [x] **1.3** Criar `scripts/setup_db.sh` (setup interativo com geração de hash bcrypt)

## Sprint 2 — API [`docs/sprints/SPRINT_2_api.md`]
- [x] **2.1** Criar `api/v1/router.php` (MikroTikRouter — REST API integration service)
- [x] **2.2** Expandir `api/v1/sync.php` (UPSERT + novos campos + chamada ao MikroTik)
- [x] **2.3** Criar `api/v1/leads.php` (listagem paginada, auth por sessão)
- [x] **2.4** Criar `logs/` com `.htaccess` e `.gitignore`

## Sprint 3 — Portal Captivo [`docs/sprints/SPRINT_3_captive_portal.md`] + [`SPRINT_3_ADDENDUM_branding_lgpd.md`]
- [x] **3.1** Reescrever `hotspot/login.html` (dual-mode + HOTSPOT_CONFIG expandido com branding + LGPD)
- [x] **3.2** Reescrever `hotspot/css/style.css` (dark mode + estilos LGPD + classes legadas preservadas)

## Sprint 4 — Super-Admin Panel [`docs/sprints/SPRINT_4_superadmin.md`]
- [x] **4.1** Criar `superadmin/auth.php`
- [x] **4.2** Criar `superadmin/login.php` + `api/v1/superlogin.php`
- [x] **4.3** Criar `superadmin/index.php` + `api/v1/estabelecimento_toggle.php`
- [x] **4.4** Criar `superadmin/novo.php` + `api/v1/estabelecimento_create.php` (com seções Identidade Visual + LGPD)
- [x] **4.5** Criar `superadmin/editar.php` + `api/v1/estabelecimento_update.php` + `api/v1/router_test.php`
- [x] **4.6** Criar `superadmin/logout.php`
- [x] **4.7** Criar `api/v1/gerar_pacote.php` (gera ZIP personalizado do hotspot para download)

## Sprint 5 — Documentação de Deploy [`docs/sprints/SPRINT_5_deploy.md`]
- [x] **5.1** Criar `docs/deploy-hostinger.md`
- [x] **5.2** Criar `docs/deploy-mikrotik.md`
- [x] **5.3** Criar `docs/novo-cliente.md`

## Sprint 6 — Melhorias do Painel Admin [`docs/sprints/SPRINT_6_admin_improvements.md`]
- [x] **6.1** Redesenhar `admin/index.php` (cards de métricas + tabela via fetch)
- [x] **6.2** Criar `api/v1/export.php` (CSV com BOM UTF-8)
- [x] **6.3** Atualizar este `TASKS.md` ao concluir

## Sprint 7 — Suporte NAT/CGNAT [`docs/sprints/SPRINT_7_nat_cgnat.md`]
- [x] **7.1** Criar `sql/migration_sprint7.sql` (ALTER TABLE leads — 3 novas colunas)
- [x] **7.2** Modificar `api/v1/sync.php` (salvar senha_hotspot + tentativa hybrid push/pull)
- [x] **7.3** Criar `api/v1/pending_users.php` (consultado pelo Scheduler do MikroTik)
- [x] **7.4** Criar `api/v1/confirm_sync.php` (MikroTik confirma criação dos usuários)
- [x] **7.5** Cadastrar Script RouterOS `mega-hotspot-sync` em cada MikroTik de cliente
- [x] **7.6** Criar Scheduler RouterOS (interval=30s)
- [x] **7.7** Atualizar `docs/deploy-mikrotik.md` com Passo 9 (Pull Sync)
- [x] **7.8** Atualizar `admin/index.php` (card Pendentes + coluna Sync status na tabela)

## Sprint 8 — Segurança, LGPD e Alinhamento ao Modelo [`docs/sprints/SPRINT_8_melhoras na seguranca.md`]
- [x] **8.1** `config/db.php`: remover credenciais fallback, criar `.env.example`, garantir `.env` no `.gitignore`, atualizar `docs/deploy-hostinger.md`
- [x] **8.2** Criar `config/crypto.php` (AES-256-GCM + SHA-256 `hash_cpf` + `mask_cpf`, fail-closed sem `APP_ENCRYPTION_KEY`)
- [x] **8.3** Criptografar CPF (`cpf_encrypted`, `cpf_last4`, `cpf_hash`) e `mikrotik_api_pass_encrypted` + mascaramento no painel/CSV
- [x] **8.4** Criptografar `senha_hotspot_encrypted` em repouso mantendo regra (4 últimos dígitos do WhatsApp)
- [x] **8.5** Criar tabelas `consents` e `audit_logs` e gravar consentimento obrigatório (`CONSENT_VERSION = '1.0'`) em `sync.php`
- [x] **8.6** Restringir CORS em `api/v1/sync.php` (e endpoints do portal) via `ALLOWED_ORIGINS`
- [x] **8.7** Remover CDN externo de `admin/index.php` e `admin/login.php` (substituir ícones por SVG inline / CSS local)
- [x] **8.8** Verificar consistência do domínio `megatecnologias.com` (sem `.br`) e centralizar URLs base em `config/app.php`
- [x] **8.9** Cadastro: adicionar `instagram` (opcional), `data_nascimento` (obrigatória, >= 13 anos) e `genero` em `leads`, `sync.php`, `leads.php`, `export.php`, `admin/index.php` e `hotspot/login.html`
- [x] **8.10** Criar `locations` (unidades independentes com token próprio e fallback para estabelecimento) + CRUD no Super-Admin + pacote ZIP por location
- [x] **8.11** Criar `visits` (frequência de retorno), `POST /api/v1/visit.php`, registro em `sync.php`/`alogin.html`/`login.html` e métricas de visitas no painel
- [x] **8.12** Recadastro / revalidação após 6 meses (`needs_revalidation`) em `sync.php`, `leads.php` e `hotspot/login.html`
- [x] **8.13** Corrigir corrida de 15s em `hotspot/login.html` com `GET /api/v1/sync_status.php` (polling 3s até 35s)
- [x] **8.14** Retorno automático por MAC/cookie em `hotspot/login.html` + `POST /api/v1/mac_check.php` (documentando limitação de MAC aleatório)
- [x] **8.15** Consolidar migrations em `sql/migrations/` (`001` a `012`), atualizar `sql/schema.sql`, criar `sql/migrations/README.md` e marcar legado

## Sprint 9 — Primeiro deploy na Hostinger [`docs/sprints/SPRINT_9_plano-primeiro-deploy-hostinger.md`]

> Concluído no repositório: 9.1 a 9.4. As tarefas 9.5 a 9.12 são executadas no hPanel/servidor
> pelo Emanuel, seguindo `docs/deploy-hostinger.md` e o `docs/sprints/SPRINT_9_relatorio.md`.

- [x] **9.1** Merge da Sprint 8 para a `main` (fast-forward `02174df`) com a verificação da §7 aprovada antes do merge
- [x] **9.2** Criar branch `sprint-9-primeiro-deploy` a partir da `main` (sem commit direto na `main`)
- [x] **9.3** `.gitignore` (segredos, logs, backups, uploads), `.htaccess` raiz (HTTPS, sem listagem, bloqueio de `config/ sql/ logs/ scripts/ tests/ docs/ hotspot/` e de `.env/.md/.sql/.sh/.zip/.log`) e `Require all denied` em `config/`, `sql/`, `logs/`, `scripts/`, `tests/` e `uploads/logos/`
- [x] **9.4** `.env.example` alinhado (`APP_ENV=production`, `ALLOWED_ORIGINS`) e método de variáveis definido e documentado: `~/.megahotspot.env` fora do `public_html/` carregado por `config/env.php`
- [ ] **9.5** hPanel: PHP 8.2 + extensões (`pdo_mysql`, `curl`, `json`, `mbstring`, `zip`, `openssl`), `display_errors = Off`, domínio principal e SSL Let's Encrypt + HTTPS forçado
- [ ] **9.6** hPanel: subdomínios `api.megatecnologias.com` e `painel.megatecnologias.com` apontando para a mesma `public_html/` (registrar se o hPanel não permitir)
- [ ] **9.7** hPanel: banco MySQL novo (`u<id>_MegaHotSpot` / `u<id>_dbadmin`) e `~/.megahotspot.env` com os valores reais (fora do repositório)
- [ ] **9.8** hPanel: Git na `main` + Auto Deployment + webhook do GitHub (`application/json`, `Just the push event`, último delivery 200)
- [ ] **9.9** Primeiro pull manual, conferir estrutura e permissões (`755`/`644`), e confirmar 403 em `config/`, `sql/`, `logs/`, `scripts/`, `tests/` e `hotspot/`
- [ ] **9.10** Importar `sql/schema.sql` no banco novo e conferir tabelas/colunas da Sprint 8 (`locations`, `visits`, `consents`, `audit_logs`, `cpf_encrypted`, `senha_hotspot_encrypted`, `mikrotik_api_pass_encrypted`)
- [ ] **9.11** Seed do superadmin com hash gerado fora do repositório e troca da senha após o primeiro login
- [ ] **9.12** Smoke tests em produção (9 itens da §9.12 do plano) e limpeza dos dados de teste

### Extras da Sprint 9 (fora da numeração do plano)
- [x] Remover `admin/backup_orig/`, `superadmin/backup_orig/` e `hotspot/backup_orig/` (cópias antigas com CDN externo que seriam servidas em produção)
- [x] `scripts/verificar_pre_deploy.sh` — verificação automatizada da §7 (PHP lint, domínio sem `.br`, CORS, CDN, segredos, `.htaccess`, env) para rodar antes de cada merge

## Sprint 10 — Deploy 100% automático [`docs/sprints/SPRINT_10_ deployautomatico.md`] [`docs/deploy-automatico.md`]

- [x] **10.1** `scripts/deploy_runner.php` — runner CLI (403 via web), lock, detecção de mudança por hash, validação de env (só nomes), backup antes de migrar, seed do superadmin, opcache, health interno, estado JSON e log
- [x] **10.2** `scripts/migrate.php` — motor de migrations com `schema_migrations` + checksum SHA-256, baseline marcado, CLI manual (`--status`)
- [x] **10.3** `sql/migrations/000_schema_inicial.sql` — baseline idempotente do schema final; `001`..`012` mantidas e marcadas no baseline; decisão registrada em `sql/migrations/README.md`
- [x] **10.4** `api/v1/health.php` + `api/v1/.htaccess` — `GET /api/v1/health` (200 ok / 503 genérico)
- [x] **10.5** `config/app.php` e `config/env.php` — `PAINEL_BASE_URL` e `API_BASE_URL` via ambiente com padrão de produção; `.env.example` com todas as chaves (inclui `SUPERADMIN_EMAIL`, `SUPERADMIN_PASSWORD`, `CRON_TOKEN`)
- [x] **10.6** `.github/workflows/deploy-check.yml` — fiscal externo pós-push na `main` (~6 min de tentativas, sem secrets)
- [x] **10.7** `docs/deploy-automatico.md` + `SPEC.md` 1.3 + este `TASKS.md`
- [x] **10.8** Testes de aceite em dev (§7 do plano, itens 1–8) — executados localmente com MySQL 8.0 em container e PHP 8.3; ver `docs/sprints/SPRINT_10_relatorio.md`
- [ ] **10.9** Configuração única no hPanel (subdomínios, banco, `.megahotspot.env`, cron 1 min, Git na `main`) — Emanuel
- [ ] **10.10** Testes em produção (§7 do plano, itens 9–15) após merge na `main`

### Pendências resolvidas (10.11–10.13)
- [x] **10.11** Remover Bootstrap/Bootstrap Icons via CDN do `superadmin/` — CSS local em `superadmin/assets/superadmin.css`, sem framework
- [x] **10.12** Troca de senha no primeiro login — migration `013_superadmins_must_change_password.sql`, `must_change_password`, `superadmin/trocar_senha.php`, `api/v1/superadmin_password.php` e audit log
- [x] **10.13** Motor de migrations executa `013+` após o baseline (não marca sem executar) e docs/README/schema atualizados

---

## Já prontos (não tocar)
- [x] `api/v1/login.php`
- [x] `admin/auth.php`
- [x] `admin/logout.php`
- [x] `tests/mock_mikrotik.sh`
- [x] `hotspot/status.html`
- [x] `hotspot/logout.html`
- [x] `hotspot/error.html`
- [x] `hotspot/md5.js`
- [x] `hotspot/img/`
