# Primeiro deploy na Hostinger — MegaHotSpot (Sprint 9)

> **Sprint 10:** a parte manual de migrations, seed e deploy automático foi substituída pelo
> fluxo automático descrito em `docs/deploy-automatico.md`. Este guia continua válido para
> a configuração única do servidor (PHP/SSL/subdomínios/banco/env) e para conceitos gerais.

Guia único do **primeiro deploy** da plataforma `megatecnologias.com` na Hostinger Business
e do fluxo de atualizações posterior. Toda a configuração de servidor (hPanel) é feita pelo
Emanuel; o código e a documentação vêm do repositório.

---

## 1. Resumo do fluxo

```
Dev (branch de trabalho) → push da branch → revisão
    → merge para a main → push na main
    → webhook do GitHub → Git da Hostinger
    → pull automático para public_html/ → verificação manual
    → migrations manuais + variáveis de ambiente (quando houver) → smoke tests
```

- **Produção segue sempre a `main`.** Nunca configurar a Hostinger para outra branch.
- Push em branch de trabalho **não** faz deploy.
- Migrations e variáveis de ambiente **não** são automáticas.

| Item | Valor |
|---|---|
| Domínio | `megatecnologias.com` (sem `.br`) |
| API | `https://api.megatecnologias.com/api/v1/` |
| Painel | `https://painel.megatecnologias.com/admin/` e `/superadmin/` |
| Repositório | `https://github.com/megatecnologia-source/MegaHotSpot.git` |
| Branch de produção | `main` |
| Raiz do site | `public_html/` (a raiz do repositório) |
| Portal MikroTik | `hotspot/` — vai no repositório, lido pelo PHP, **bloqueado para acesso web** |

> `hotspot/` precisa existir em `public_html/` porque `api/v1/gerar_pacote.php` monta o ZIP a
> partir dele. Ele **não** é servido como site: o `.htaccess` da raiz responde 403 para
> `/hotspot/`. O pacote do roteador é gerado no painel e enviado ao MikroTik.

---

## 2. Pré-requisitos (Emanuel, antes de começar)

- [ ] Hospedagem Hostinger ativa e domínio `megatecnologias.com` apontando para os nameservers da Hostinger.
- [ ] Acesso ao hPanel e ao GitHub `megatecnologia-source/MegaHotSpot`.
- [ ] Sprint 8 na `main` (segurança, criptografia, `locations`, `visits`).
- [ ] `APP_ENCRYPTION_KEY` gerada fora do repositório: `openssl rand -base64 32`.
- [ ] Banco de produção vazio (o projeto foi apagado da Hostinger); se houver backup antigo, guardar à parte.
- [ ] Nenhum `.env`, backup `.sql` ou senha no repositório.

---

## 3. Passo 1 — PHP, domínio e SSL (hPanel)

1. **Domínio principal:** hPanel → Domínios → confirmar `megatecnologias.com` como principal da hospedagem.
2. **PHP:** hPanel → Avançado → Configuração PHP → selecionar **PHP 8.2** (mínimo 8.1).
3. **Extensões ativas:** `pdo_mysql`, `curl`, `json`, `mbstring`, `zip`, `openssl`, `fileinfo`.
4. **Erros em produção:** `display_errors = Off` e `log_errors = On`
   (o `.htaccess` da raiz também força isso quando o PHP roda como módulo Apache).
5. **SSL:** hPanel → Segurança → SSL → instalar Let's Encrypt para `megatecnologias.com`,
   `api.megatecnologias.com` e `painel.megatecnologias.com`. Ativar "Forçar HTTPS".

**Aceite:** `https://megatecnologias.com` abre com cadeado, PHP 8.2 ativo e as extensões listadas.

---

## 4. Passo 2 — Subdomínios `api` e `painel`

hPanel → Domínios → Subdomínios. Criar **os dois apontando para a mesma raiz `public_html/`**:

| Subdomínio | Pasta |
|---|---|
| `api.megatecnologias.com` | `public_html/` |
| `painel.megatecnologias.com` | `public_html/` |

- Se o hPanel não permitir dois subdomínios na mesma pasta, **não** apontar para pasta
  diferente sem avisar o Emanuel: registrar a limitação e usar `painel` como subdomínio
  principal com redirecionamento.
- Aguardar propagação de DNS e emissão do SSL dos subdomínios.

**Aceite:** `https://api.megatecnologias.com/` e `https://painel.megatecnologias.com/`
respondem em HTTPS (404 é aceitável antes do deploy).

---

## 5. Passo 3 — Banco MySQL novo

hPanel → Banco de Dados → MySQL:

1. Criar banco `u<id>_MegaHotSpot` (o `<id>` é o número da conta na Hostinger).
2. Criar usuário `u<id>_dbadmin` com senha forte gerada no hPanel.
3. Vincular usuário ao banco com **todos os privilégios**.
4. Anotar host (`localhost`/`127.0.0.1`), banco, usuário e senha **fora do repositório**
   (gerenciador de senhas). Nunca colar no código, nos docs ou no chat do Git.

**Aceite:** conexão de teste funciona pelo phpMyAdmin da Hostinger.

---

## 6. Passo 4 — Variáveis de ambiente (sem segredo no repositório)

A aplicação lê tudo por `getenv()`. `config/env.php` carrega, se existir, um arquivo de
ambiente **fora do `public_html/`** — esse é o método oficial deste deploy.

### 6.1 Método escolhido: arquivo `~/.megahotspot.env` (fora da raiz web)

1. No Gerenciador de Arquivos do hPanel, criar em `/home/u<id>/.megahotspot.env`
   (um nível **acima** de `public_html/`, nunca dentro dele):

   ```dotenv
   DB_HOST=localhost
   DB_NAME=u<id>_MegaHotSpot
   DB_USER=u<id>_dbadmin
   DB_PASS=TROCAR_AQUI
   APP_ENCRYPTION_KEY=TROCAR_AQUI
   APP_ENV=production
   ALLOWED_ORIGINS=https://painel.megatecnologias.com,https://api.megatecnologias.com
   ```

2. Permissões do arquivo: `600` (`chmod 600 ~/.megahotspot.env`), dono = usuário da hospedagem.
3. Não editar esse arquivo pelo Git e não copiá-lo para `public_html/`.
4. Se preferir manter o arquivo em outro caminho, definir `MEGAHOTSPOT_ENV_FILE`
   no ambiente do PHP apontando para ele.

Ordem de precedência do carregamento: variável já existente no ambiente (hPanel/`SetEnv`)
→ `MEGAHOTSPOT_ENV_FILE` → `~/.megahotspot.env`. Variáveis reais do sistema nunca são sobrescritas.

### 6.2 Alternativas aceitas

- **Env vars do hPanel**, se o plano oferecer o painel de variáveis de ambiente (basta criar as
  mesmas chaves; o `.env` deixa de ser necessário). Registrar no relatório se foi usado.
- **`SetEnv` no `.htaccess`** — só como último recurso: o auto-deploy sobrescreve o `.htaccess`
  a cada push, então os segredos seriam perdidos ou acabariam versionados. **Não usar.**

### 6.3 Verificação

- Sem variáveis: os painéis e a API respondem erro genérico (`Falha na conexão com o banco de
  dados.` / `Chave de criptografia não configurada.`) e **nada** é exibido em detalhe.
- Com as variáveis corretas: login do superadmin funciona e os endpoints da API respondem JSON.

---

## 7. Passo 5 — GitHub + deploy automático

1. hPanel → Avançado → **Git**:
   - Repository: `https://github.com/megatecnologia-source/MegaHotSpot.git`
   - Branch: `main`
   - Install directory: **em branco** (raiz, `public_html/`)
2. Ativar **Auto Deployment** e copiar a **Webhook URL**.
3. GitHub → Settings → Webhooks → Add webhook:
   - Payload URL: a URL da Hostinger
   - Content type: `application/json`
   - Evento: **Just the push event**
4. Confirmar que o webhook está ativo e o último delivery retornou **200**.

**Aceite:** um push de teste na `main` aparece no log de deploy do hPanel e atualiza `public_html/`.

> Repositório privado: configurar o deploy key/credencial que o hPanel pedir no próprio painel.

> **Branch de deploy é contrato.** Se o hPanel estiver apontando para uma branch de trabalho,
> os pushes na `main` não publicam nada e a produção fica em código antigo. Para detectar:
> `GET /api/v1/health` devolve `build` (12 hex do SHA-256 de `config/app.php`); compare com
> `sha256sum config/app.php` do commit publicado. O `deploy-check.yml` faz essa comparação
> automaticamente. Verificação manual: `bash scripts/verificar_producao.sh`.

---

## 8. Passo 6 — Primeiro pull, estrutura e permissões

1. Na ferramenta Git do hPanel, executar o **primeiro deploy/pull manual** da `main`.
2. Conferir a estrutura em `public_html/`:

   ```
   .htaccess   admin/   api/   config/   logs/   scripts/   sql/
   superadmin/ tests/   uploads/logos/   hotspot/ (bloqueado)
   ```

3. Conferir que `/hotspot/` **não responde como site**:
   `https://api.megatecnologias.com/hotspot/login.html` → **403**.
4. Permissões: pastas `755`, arquivos `644`; `logs/` e `uploads/logos/` com escrita para o
   usuário do servidor web (normalmente `755` já basta na Hostinger; se necessário, `775`).
5. Conferir que os arquivos de proteção vieram no deploy: `.htaccess`, `config/.htaccess`,
   `sql/.htaccess`, `logs/.htaccess`, `scripts/.htaccess`, `tests/.htaccess`,
   `uploads/logos/.htaccess`.

**Aceite:** `ls` mostra a estrutura acima; `config/`, `sql/`, `logs/`, `scripts/`, `tests/`,
`hotspot/` respondem **403** pela web.

---

## 9. Passo 7 — Schema, migrations e seed

> Fazer backup/export do banco antes de qualquer alteração.

1. **Banco novo:** importar `sql/schema.sql` no phpMyAdmin (o schema já é o estado final
   `001`→`012`; não é preciso rodar as migrations em banco criado do zero).
2. Se o banco já tiver dados de uma versão anterior, aplicar as migrations em ordem conforme
   `sql/migrations/README.md`, seguidas de `php scripts/migrate_encrypt_existing.php`.
3. Confirmar as tabelas: `superadmins`, `estabelecimentos`, `locations`, `leads`, `visits`,
   `consents`, `audit_logs`, `usuarios_admin`.
4. Confirmar as colunas da Sprint 8:
   - `leads`: `instagram`, `data_nascimento`, `genero`, `cpf_encrypted`, `cpf_last4`, `cpf_hash`
   - `estabelecimentos`: `mikrotik_api_pass_encrypted`
   - `leads`: `senha_hotspot_encrypted`
5. **Seed:** `sql/seed.sql` não contém senha em texto — os hashes são placeholders
   (`GERAR_HASH_SUPERADMIN` / `GERAR_HASH_ADMIN`). Gerar os hashes e importar:

   ```bash
   # no terminal local (ou no Terminal da Hostinger), fora do repositório
   php -r 'echo password_hash(readline("Senha superadmin: "), PASSWORD_DEFAULT), PHP_EOL;'
   ```

   Depois de importar, trocar a senha do superadmin no primeiro login.

**Aceite:** `SHOW TABLES` lista todas as tabelas; nenhuma senha em texto no repositório.

---

## 10. Passo 8 — Smoke tests do primeiro deploy

Substituir `<TOKEN>` pelo token de uma unidade de teste (Super-Admin → editar → token).

1. **Painel admin:** `https://painel.megatecnologias.com/admin/` abre e o login do estabelecimento funciona.
2. **Super-Admin:** `https://painel.megatecnologias.com/superadmin/` abre e lista estabelecimentos.
3. **Sync (push):**

   ```bash
   curl -sS -X POST https://api.megatecnologias.com/api/v1/sync.php \
     -H "Content-Type: application/json" \
     -H "X-Auth-Token: <TOKEN>" \
     -d '{"cpf":"52998224725","nome":"Lead Teste","whatsapp":"11999990000","email":"teste@example.com","data_nascimento":"1995-04-20","genero":"masculino","consent":true,"mac":"AA:BB:CC:DD:EE:FF"}'
   ```

   Esperado: **201** e lead gravado (pode cair em `pending` ou `synced`).
4. **Pull CGNAT:** `GET https://api.megatecnologias.com/api/v1/pending_users.php` com o mesmo
   `X-Auth-Token` → lead pendente na lista.
5. **Listagem:** `GET https://api.megatecnologias.com/api/v1/leads.php` com sessão ativa →
   lead com CPF mascarado (`***.***.***-25`).
6. **Export:** `GET https://api.megatecnologias.com/api/v1/export.php` baixa CSV com CPF mascarado.
7. **Pacote do portal:** Super-Admin → cliente → **Baixar pacote ZIP**; abrir `hotspot/login.html`
   do ZIP e conferir `api.megatecnologias.com` (sem `.br`) e o token correto.
8. **MikroTik de teste (se houver):** subir o ZIP, cadastrar no portal, entrar com CPF + 4
   últimos dígitos do WhatsApp e confirmar a visita no painel.
9. **Limpeza:** remover o lead/estabelecimento de teste ou marcar explicitamente como teste.

### 10.1 Verificações de segurança do servidor

| URL | Esperado |
|---|---|
| `https://api.megatecnologias.com/config/db.php` | 403 |
| `https://api.megatecnologias.com/sql/schema.sql` | 403 |
| `https://api.megatecnologias.com/logs/` | 403 |
| `https://api.megatecnologias.com/hotspot/login.html` | 403 |
| `https://api.megatecnologias.com/.env` | 403/404 |
| `https://painel.megatecnologias.com/admin/` | 200 com HTTPS |
| `https://painel.megatecnologias.com/superadmin/` | 200 com HTTPS |
| Webhook GitHub | último delivery 200 |

Antes de cada merge, rodar localmente:

```bash
bash scripts/verificar_pre_deploy.sh
```

---

## 11. Fluxo de atualizações depois do primeiro deploy

1. Desenvolver e testar em dev, na branch de trabalho.
2. Commit + push na branch — **não faz deploy**.
3. Abrir PR e revisar o diff (nenhum segredo, domínio sem `.br`, sem CDN externo).
4. Merge para a `main` → push na `main` → webhook → Hostinger atualiza `public_html/`.
5. Se houver migration: rodar no phpMyAdmin **antes ou logo depois** do deploy, conforme o PR
   indicar, sempre com backup/export prévio.
6. Se houver variável de ambiente nova: adicionar em `~/.megahotspot.env` **antes** do deploy.
7. Conferir o log de deploy no hPanel e repetir os smoke tests da seção 10.

**Nunca** apontar a Hostinger para uma branch de trabalho e **nunca** commitar `.env`,
backup `.sql` ou chave de criptografia.

---

## 12. Rollback rápido

1. Reverter o merge na `main` (`git revert -m 1 <merge_commit>`) e dar push — o webhook
   republica a versão anterior.
2. Se a migration quebrou dados: restaurar o export feito antes do deploy (phpMyAdmin → Importar).
3. Se o site cair por variável ausente: conferir `~/.megahotspot.env` e o log do hPanel.

---

## 13. Troubleshooting

| Sintoma | Causa provável | Ação |
|---|---|---|
| `500` em todas as páginas | `.htaccess` incompatível ou PHP antigo | Conferir log de erro do hPanel; validar `Options`/`Require`; voltar PHP 8.2 |
| `Falha na conexão com o banco de dados.` | variáveis ausentes/erradas | revisar `~/.megahotspot.env` e privilégios do usuário MySQL |
| `Chave de criptografia não configurada.` | `APP_ENCRYPTION_KEY` ausente ou inválida | gerar com `openssl rand -base64 32` (32 bytes em base64) |
| CORS bloqueando painel | `ALLOWED_ORIGINS` sem o subdomínio correto | incluir `https://painel.megatecnologias.com` e `https://api.megatecnologias.com` |
| Portal não cadastra (`Falha de comunicação com o servidor`) e preflight 204 sem `Access-Control-Allow-Origin` só para IP privado | produção rodando código antigo (Sprint 10 ou anterior); o CORS de gateway privado da Sprint 11 não foi publicado | conferir `build` do `/api/v1/health`; garantir hPanel na branch `main`; publicar o commit e rodar `bash scripts/verificar_producao.sh` |
| Webhook não dispara deploy | URL/evento errado ou repositório privado sem credencial | GitHub → Webhooks → Redeliver; conferir deploy key no hPanel |
| Logo não aparece no portal | arquivo não subiu em `uploads/logos/` | conferir permissões e refazer upload no Super-Admin |
| Zip do portal sem CSS/JS | `hotspot/` ausente no servidor | confirmar que o pull trouxe `hotspot/` (é necessário, mesmo bloqueado) |
