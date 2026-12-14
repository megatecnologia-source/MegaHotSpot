# Sprint 9 — Relatório do executor (repositório)

**Data:** 2026-12-14
**Branch:** `sprint-9-primeiro-deploy`
**Plano de referência:** `docs/sprints/SPRINT_9_plano-primeiro-deploy-hostinger.md`
**Guia de deploy:** `docs/deploy-hostinger.md`
**SPEC:** 1.2 — Sprint 9

> O que foi feito aqui é a parte de **código/repositório**. Os passos de hPanel (9.5 a 9.12)
> dependem de acesso à Hostinger e ficaram como checklist para o Emanuel na seção 4.

---

## 1. Resultado por tarefa do plano

| Tarefa | Situação | O que foi feito |
|---|---|---|
| 9.1 Merge da Sprint 8 na `main` | ✅ | Verificação da §7 executada na branch antes do merge; merge fast-forward para `02174df` |
| 9.2 Branch da Sprint 9 | ✅ | `sprint-9-primeiro-deploy` criada a partir da `main`; nenhum commit direto na `main` |
| 9.3 `.gitignore` + `.htaccess` | ✅ | `.gitignore` com segredos/logs/backups/uploads; `.htaccess` raiz com HTTPS, `-Indexes`, bloqueio de pastas e arquivos sensíveis; `Require all denied` em `config/`, `sql/`, `logs/`, `scripts/`, `tests/`; hardening em `uploads/logos/` |
| 9.4 Variáveis de ambiente | ✅ | `.env.example` alinhado; método definido e implementado: `~/.megahotspot.env` fora do `public_html/`, carregado por `config/env.php` |
| 9.5 a 9.12 (hPanel/servidor) | ⏳ | Dependem de acesso à Hostinger — checklist na seção 4 |

Extras (não numerados no plano):

- `admin/backup_orig/`, `superadmin/backup_orig/` e `hotspot/backup_orig/` removidos: eram cópias
  antigas de frontend com bootstrap via CDN que seriam servidas publicamente no primeiro deploy.
- `scripts/verificar_pre_deploy.sh` criado: automatiza a verificação da §7 para rodar antes de
  cada merge.

---

## 2. Método de variáveis de ambiente escolhido

**Arquivo fora do `public_html/` + loader no PHP** (`config/env.php`).

- Arquivo real: `/home/u<id>/.megahotspot.env` (permissão `600`, fora do Git e fora da raiz web).
- Precedência: ambiente real (hPanel/`SetEnv`/shell) → `MEGAHOTSPOT_ENV_FILE` → `~/.megahotspot.env`.
- `config/db.php`, `config/crypto.php` e `config/app.php` apenas passaram a incluir `env.php`;
  continuam lendo tudo por `getenv()` e falhando fechado sem mensagem detalhada.
- Por que não `SetEnv` no `.htaccess`: o auto-deploy sobrescreve o `.htaccess` a cada push, então o
  segredo seria perdido ou acabaria versionado.
- Teste local feito: arquivo com aspas, comentários e linha inválida carrega corretamente;
  sem `APP_ENCRYPTION_KEY` a aplicação lança erro genérico (`Chave de criptografia não configurada.`).

---

## 3. Verificação da §7 (resultado)

`bash scripts/verificar_pre_deploy.sh` → **tudo OK**:

- `php -l` em todos os arquivos PHP: sem erros.
- Domínio `megatecnologias.com` sem `.br` em código, portal e docs operacionais.
- Sem `Access-Control-Allow-Origin: *`.
- Sem CDN externo em `admin/`, `hotspot/` e `api/`.
- Sem credencial antiga (`u2378…674`) versionada; nenhum `.env`, `.sql.bak`, `.zip` no Git.
- `.htaccess` raiz + `config/`, `sql/`, `logs/`, `scripts/`, `tests/`, `uploads/logos/` presentes
  e com as regras esperadas.
- `logs/.gitkeep` versionado (garante a pasta no deploy).
- `config/db.php` sem fallback de credenciais; `config/env.php` presente.

---

## 4. Pendências para o Emanuel (hPanel — 9.5 a 9.12)

- [ ] **9.5** PHP 8.2 + extensões (`pdo_mysql`, `curl`, `json`, `mbstring`, `zip`, `openssl`), `display_errors = Off`, SSL Let's Encrypt e HTTPS forçado.
- [ ] **9.6** Subdomínios `api` e `painel` na mesma `public_html/` (registrar se o hPanel não permitir).
- [ ] **9.7** Banco `u<id>_MegaHotSpot` + usuário `u<id>_dbadmin`; criar `~/.megahotspot.env` com os valores reais.
- [ ] **9.8** Git na `main` + Auto Deployment + webhook (`application/json`, `Just the push event`, delivery 200).
- [ ] **9.9** Primeiro pull, permissões (`755`/`644`) e conferir 403 em `config/`, `sql/`, `logs/`, `scripts/`, `tests/` e `hotspot/`.
- [ ] **9.10** Importar `sql/schema.sql` e conferir tabelas/colunas da Sprint 8.
- [ ] **9.11** Seed do superadmin com hash gerado fora do repositório; trocar a senha no primeiro login.
- [ ] **9.12** Smoke tests (9 itens da §9.12 do plano) e limpeza dos dados de teste.

Credenciais necessárias (não registrar aqui): host/banco/usuário/senha MySQL e `APP_ENCRYPTION_KEY`.

---

## 5. Divergências e decisões registradas

1. **`hotspot/` vai para o servidor, mas bloqueado.** O plano diz que `hotspot/` “não vai para o
   `public_html/`”, porém `api/v1/gerar_pacote.php` monta o ZIP lendo essa pasta no filesystem.
   Como o auto-deploy publica o repositório inteiro, `hotspot/` é publicado e o `.htaccess` da raiz
   responde **403** para `/hotspot/`; o portal continua sendo servido apenas pelo MikroTik.
2. **`config/env.php` foi adicionado.** Necessário para o método “arquivo fora do `public_html/`”
   funcionar com `getenv()` na hospedagem compartilhada. Não altera a regra de falhar fechado.
3. **`backup_orig/` removido.** Continha Bootstrap via jsDelivr (violava a regra de “sem CDN”) e
   ficaria acessível em produção; o histórico do Git preserva os arquivos.
4. **Superadmin ainda usa Bootstrap via CDN (pendência).** A Sprint 8 removeu CDN apenas de
   `admin/index.php` e `admin/login.php`; `superadmin/*.php` continua com `cdn.jsdelivr.net`.
   Não está no escopo da Sprint 9 (a verificação do plano cobre `admin/`, `hotspot/` e `api/`),
   mas deve ser corrigido na próxima sprint para cumprir a regra do projeto.
5. **Subdomínios na mesma pasta** continuam dependendo de confirmação no hPanel (§9.6 do plano).

---

## 6. Riscos

- O primeiro deploy depende de as variáveis de ambiente existirem **antes** do primeiro acesso;
  ausência de `APP_ENCRYPTION_KEY` bloqueia cadastro/leitura de dados sensíveis (fail-closed).
- `Options`/`Require` no `.htaccess` são compatíveis com Apache 2.4 (Hostinger), mas se o servidor
  usar configuração restritiva o `.htaccess` pode gerar 500 — conferir o log no primeiro pull.
- O webhook só deve ser configurado depois do merge desta branch na `main`.
- Nenhum segredo foi commitado; se algum aparecer no diff, abortar o push.
