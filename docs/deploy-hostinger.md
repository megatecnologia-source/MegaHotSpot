# Deploy na Hostinger Business Plan

Este guia detalha o processo de deploy da plataforma Mega Hotspot SaaS em ambiente Hostinger.

## Pré-requisitos
- Conta Hostinger Business ativa
- Domínio `megatecnologias.com` apontado para a Hostinger
- Acesso ao hPanel

---

## Passo 1 — Configurar PHP 8.x
1. hPanel → Hosting → Gerenciar → PHP Configuration
2. Selecionar PHP 8.1 ou superior (Recomendado: 8.2)
3. Extensões necessárias (verificar se estão ativas): `pdo_mysql`, `openssl`, `curl`, `json`, `mbstring`, `zip`, `fileinfo`.

---

## Passo 2 — Criar banco de dados MySQL
1. hPanel → Banco de Dados → MySQL
2. Criar banco: ex. `seu_banco_megahotspot`
3. Criar usuário: ex. `seu_usuario_db` com senha forte (nunca salvar senhas reais no repositório)
4. Vincular usuário ao banco com "Todos os privilégios"
5. Anotar: host (geralmente `127.0.0.1` ou `localhost`), nome do banco, usuário e senha.

---

## Passo 3 — Gerar chave de criptografia e configurar variáveis de ambiente (Obrigatório)

A partir da **Sprint 8**, `config/db.php` e `config/crypto.php` **não possuem fallbacks em código** e falham fechado se alguma variável obrigatória estiver ausente.

1. Gere uma chave AES-256-GCM (32 bytes em base64) no terminal local, fora do repositório:
   ```bash
   openssl rand -base64 32
   ```
2. Configure no ambiente da Hostinger (hPanel / `.env` fora do Git ou variáveis do servidor web — consulte `.env.example` para os nomes exatos):
   - `DB_HOST=127.0.0.1`
   - `DB_NAME=seu_banco_megahotspot`
   - `DB_USER=seu_usuario_db`
   - `DB_PASS=TROCAR_AQUI`
   - `APP_ENCRYPTION_KEY=TROCAR_PELA_CHAVE_BASE64_GERADA`
   - `APP_ENV=production`
   - `ALLOWED_ORIGINS=https://painel.megatecnologias.com,https://api.megatecnologias.com`

> ⚠️ **Importante:** nunca faça commit de `.env`, chaves de criptografia ou senhas reais. Se a senha do banco já esteve em histórico anterior, rotacione-a no hPanel antes do deploy.

---

## Passo 4 — Deploy Automático via Git (Recomendado)

1. **Acessar a ferramenta Git:** hPanel → Hospedagem → Gerenciar → Avançado → Git.
2. **Configurar Repositório:**
   - **Repository URL:** `https://github.com/megatecnologia-source/MegaHotSpot.git`
   - **Branch:** `main`
   - **Install Directory:** Deixe em branco para instalar na raiz (`public_html/`).
3. **Configurar Webhook para Auto-Deploy:**
   - Após configurar o repositório, clique em **"Auto Deployment"**.
   - Copie a **Webhook URL** gerada pela Hostinger.
   - No GitHub → Settings → Webhooks → Add webhook → cole a URL, selecione `application/json` e o evento `Just the push event`.

**Atenção:** A pasta `hotspot/` é o template usado pelo `gerar_pacote.php` para montar o ZIP do roteador MikroTik — não acesse diretamente em produção como site público.

---

## Passo 5 — Backup e Migrations SQL

> ⚠️ **Obrigatório:** Faça backup completo do banco atual (hPanel → Backups ou `mysqldump`) antes de rodar qualquer migration em produção, e teste antes em uma cópia local/staging.

- **Banco novo:** importe `sql/schema.sql` e depois `sql/seed.sql` (altere as senhas de exemplo imediatamente).
- **Banco existente:** siga a ordem em `sql/migrations/README.md` (`008` a `012`) e execute o script de criptografia dos registros legados:
  ```bash
  php scripts/migrate_encrypt_existing.php
  ```

---

## Passo 6 — Configurar subdomínios
Crie os subdomínios no hPanel (Domínios → Subdomínios):
- `painel.megatecnologias.com` → aponta para `/public_html`
- `api.megatecnologias.com` → aponta para `/public_html`

---

## Passo 7 — Ativar SSL (HTTPS)
1. hPanel → Segurança → SSL
2. Instalar certificados Let's Encrypt para todos os subdomínios criados.
3. **Importante:** A comunicação com a REST API do MikroTik e o tráfego de tokens/dados LGPD exigem HTTPS funcional.

---

## Passo 8 — Testar Instalação
Acesse `https://painel.megatecnologias.com/superadmin/login.php` e realize o login com as credenciais criadas no setup/seed (lembrando de alterar a senha padrão após o primeiro acesso).
