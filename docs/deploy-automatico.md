# Deploy 100% automático — guia rápido (Sprint 10)

Depois de uma configuração inicial feita **uma única vez** no hPanel, o fluxo do dia a dia é só:

```text
testa em dev → commit → push na main → site atualizado, banco migrado, tudo conferido
```

Nada de abrir hPanel, phpMyAdmin ou rodar migration na mão a cada deploy.

---

## 1. Como funciona

```text
push na main
   ├─► Hostinger (Implantação Git) atualiza public_html/
   ├─► Cron (1 min) → php scripts/deploy_runner.php
   │      ├─ nada mudou? sai em silêncio, sem tocar no banco
   │      └─ mudou? lock → valida env → backup → migrations → seed → opcache
   │                → health interno → grava estado e log
   └─► GitHub Actions (deploy-check.yml) confere de fora:
          health da API + painel + redirecionamento da raiz
```

- Quem migra é o **cron no servidor**, depois que os arquivos novos já chegaram (sem corrida).
- O GitHub Actions é só fiscal externo: não acessa banco, não usa secrets, não dispara nada.
- Não existe endpoint web de deploy: `scripts/deploy_runner.php` só roda em CLI e responde 403
  se acessado pelo navegador (além de `scripts/` estar bloqueada no `.htaccess` da raiz).

Arquivos envolvidos:

| Arquivo | Papel |
|---|---|
| `scripts/deploy_runner.php` | Runner do deploy (CLI, idempotente, com lock) |
| `scripts/migrate.php` | Motor de migrations + CLI manual (`--status`) |
| `sql/migrations/000_schema_inicial.sql` | Baseline idempotente do schema final |
| `.github/workflows/deploy-check.yml` | Health check externo pós-push na `main` |
| `api/v1/health.php` + `api/v1/.htaccess` | `GET /api/v1/health` |
| `api/v1/superadmin_password.php` + `superadmin/trocar_senha.php` | Troca de senha (obrigatória no primeiro login) |
| `superadmin/assets/superadmin.css` | CSS local do Super Admin, sem CDN/framework |
| `config/app.php`, `config/env.php` | Bases configuráveis + carregamento do `.megahotspot.env` |

### Onde ficam os arquivos de controle (fora de `public_html/`)

Tudo fica na mesma pasta do `.megahotspot.env` (em produção, normalmente `/home/u<id>/`):

- `.megahotspot.env` — segredos (permissão `600`, nunca no Git)
- `.megahotspot-deploy-state.json` — hash aplicado, status `ok`/`failed`, migrations da rodada
- `.megahotspot-deploy.log` — log legível (1 linha por evento, sem segredos; rotaciona em 1 MB)
- `.megahotspot-deploy.lock` — lock contra execuções simultâneas
- `backups/megahotspot-AAAAMMDD-HHMMSS.sql` — backups automáticos (mantém os 10 últimos)

---

## 2. Configuração única (Emanuel, ~15 min, uma vez só)

> Nenhuma senha vai para o chat, para o repositório ou para o agente. Só placeholders.

1. **Subdomínios** — hPanel → **Domínios → Subdomínios**
   - Criar `painel` e `api`, ambos com pasta **`public_html`** (não `public_html/painel` nem `public_html/api`).
   - Ativar SSL dos dois em **Segurança → SSL**.
   - Se o DNS for gerenciado fora da Hostinger, criar registros A `painel` e `api` apontando para o IP do domínio principal.

2. **Banco** — hPanel → **Bancos de dados → Bancos de dados MySQL**
   - Criar banco `u<id>_MegaHotSpot` e usuário `u<id>_dbadmin` com senha forte.
   - Vincular o usuário ao banco com **todos os privilégios**.

3. **Ambiente** — Gerenciador de arquivos → um nível acima de `public_html/`
   - Criar `.megahotspot.env` com permissão **600**, preenchido a partir do `.env.example`:
     ```dotenv
     DB_HOST=localhost
     DB_NAME=u<id>_MegaHotSpot
     DB_USER=u<id>_dbadmin
     DB_PASS=TROCAR_AQUI
     APP_ENCRYPTION_KEY=TROCAR_AQUI
     APP_ENV=production
     ALLOWED_ORIGINS=https://painel.megatecnologias.com,https://api.megatecnologias.com
     PAINEL_BASE_URL=https://painel.megatecnologias.com
     API_BASE_URL=https://api.megatecnologias.com
     SUPERADMIN_EMAIL=TROCAR_AQUI
     SUPERADMIN_PASSWORD=TROCAR_AQUI
     CRON_TOKEN=TROCAR_AQUI
     ```
   - Gerar `APP_ENCRYPTION_KEY` com `openssl rand -base64 32` e `CRON_TOKEN` com
     `openssl rand -hex 32`, fora do repositório.
   - `SUPERADMIN_EMAIL` / `SUPERADMIN_PASSWORD` são usados **só uma vez**, se a tabela
     `superadmins` estiver vazia. O primeiro login é obrigado a definir uma senha nova antes de
     abrir o painel.

4. **Cron** — hPanel → **Avançado → Cron Jobs** → novo cron **a cada 1 minuto**
   - Use o comando que a tela do hPanel indicar (caminho do PHP e da pasta variam por conta).
     Modelo:
     ```text
     /usr/bin/php /home/u<id>/domains/megatecnologias.com/public_html/scripts/deploy_runner.php >> /home/u<id>/.megahotspot-deploy.log 2>&1
     ```
   - Trocar `<id>` pelo número real da conta e confirmar o caminho exato do PHP mostrado pelo
     hPanel (pode ser um PHP versionado, ex.: `/usr/bin/php8.3`).
   - Se o hPanel limitar o intervalo mínimo do cron, usar o menor intervalo permitido e anotar
     aqui: `__________`.

5. **Deploy Git** — hPanel → **Implantações**
   - Conferir: repositório `megatecnologia-source/MegaHotSpot`, branch **`main`**,
     diretório raiz **`public_html`**, deploy automático ligado.

> **Atenção (hotfix de CORS da Sprint 11):** a branch configurada no hPanel precisa ser
> `main`. Se estiver em uma branch de trabalho antiga, o push na `main` **não** chega em
> produção — o site continua rodando código velho e o bug reaparece mesmo com os testes
> locais verdes. O health agora devolve um `build` (SHA-256 de `config/app.php`) e o
> deploy-check compara esse valor com o commit enviado; divergência = deploy na branch errada.
> Para conferir na hora: `bash scripts/verificar_producao.sh`.

Depois disso, o hPanel não é mais necessário para deploy.

---

## 3. Fluxo do dia a dia

1. Testar em dev.
2. Commit e push na branch de trabalho → nada acontece em produção.
3. Merge para a `main` + push → em poucos minutos:
   - Hostinger atualiza os arquivos;
   - cron detecta a mudança, faz backup (se houver migration pendente e dados), roda
     migrations pendentes e cria o superadmin se necessário;
   - GitHub Actions confirma health **com o build do commit enviado**, preflight CORS dos
     endpoints do portal (gateways MikroTik privados), painel e redirecionamento da raiz.
4. Se o Actions ficar vermelho: olhar `.megahotspot-deploy.log` no servidor e o log da
   implantação no hPanel. Se o `build` do health for diferente do commit, a Hostinger está
   publicando outra branch (ver seção 2, item 5) ou o deploy não rodou.

### Nova migration

Crie `sql/migrations/013_descricao.sql` e faça push na `main`. O runner aplica automaticamente.
**Nunca edite migration já aplicada** — o checksum é verificado e o runner falha se mudar.
Correções entram sempre como migration nova.

### Variável de ambiente nova

Se o runner precisar de uma chave nova, ele falha registrando **apenas o nome** da chave que
falta (nunca o valor). Adicione essa linha no `.megahotspot.env` uma vez e o próximo ciclo do
cron conclui o deploy.

---

## 4. Como ler o log e o estado

```bash
# últimas linhas do log
tail -n 50 ~/.megahotspot-deploy.log

# estado da última rodada (hash, status, migrations aplicadas, erro)
cat ~/.megahotspot-deploy-state.json

# migrations aplicadas x pendentes (em dev ou via terminal da Hostinger)
php scripts/migrate.php --status
```

- Status `ok` + hash igual ao atual → o cron não faz nada nos próximos ciclos.
- Status `failed` → o hash aplicado não é atualizado, então o cron tenta de novo a cada minuto
  até a causa ser corrigida. O campo `error` do estado e o log mostram o motivo (sem segredos).

---

## 5. Health checks

- `GET https://api.megatecnologias.com/api/v1/health` → `200 {"status":"ok","build":"<12 hex>"}`
  quando banco, tabelas e `APP_ENCRYPTION_KEY` estão ok; `503 {"status":"error"}` (genérico)
  caso contrário. O `build` é o SHA-256 (12 primeiros hex) de `config/app.php` lido do disco:
  identifica **qual código está realmente em produção**, sem expor versão/path/segredo.
- `GET https://painel.megatecnologias.com/admin/` → login/painel.
- `GET https://megatecnologias.com/` → redireciona para `PAINEL_BASE_URL/admin/`.
- Preflight CORS do portal: `OPTIONS` em `sync.php`, `sync_status.php`, `visit.php` e
  `mac_check.php` com `Origin: http://172.16.0.1` (e demais gateways privados) precisa
  responder `204` com `Access-Control-Allow-Origin` igual à origem e `Vary: Origin`.
- GitHub Actions (`.github/workflows/deploy-check.yml`) repete essas checagens por até ~6 min
  (18 tentativas a cada 20 s) após cada push na `main`, incluindo a comparação do `build`.
- Verificação manual equivalente: `bash scripts/verificar_producao.sh`
  (use `SKIP_BUILD=1` se o checkout local não for o commit publicado).

---

## 6. Rollback

- **Código:** revert do commit na `main` + push → Hostinger redeploya a versão anterior.
- **Banco:** migrations são só para frente. Se uma migration quebrar, restaurar o backup
  automático gerado antes dela (`backups/megahotspot-*.sql`) e corrigir com migration nova.
  Nunca editar migration já aplicada.
- **Cron parado:** o site continua no ar com o código novo, mas migrations param de rodar; o
  Actions fica vermelho no health e o log mostra a última rodada.

---

## 7. Solução de problemas

| Sintoma | Causa provável | Ação |
|---|---|---|
| Log: `Variáveis de ambiente obrigatórias ausentes: X` | chave vazia/ausente no `.megahotspot.env` | adicionar a chave (só o nome aparece no log) |
| Log: `Migration já aplicada foi alterada` | editou um arquivo de migration já aplicada | reverter a edição e criar migration nova |
| Log: `Banco existente está em schema anterior ao baseline` | banco antigo (Sprint 7 ou anterior) | seguir a seção "Banco existente antigo" em `sql/migrations/README.md` |
| Log: `Falha ao gerar backup` | sem permissão de escrita em `backups/` | garantir escrita para o usuário da hospedagem (a migration não roda sem backup) |
| Cron não faz nada | hash igual ao estado `ok` | normal: só roda quando muda algo em `sql/` ou `VERSION` |
| Actions vermelho, health 503 | banco/env incorretos ou cron não rodou | conferir log e estado; testar o comando do cron manualmente no hPanel |
| Health 200 mas painel não abre | permissões de arquivos no deploy | conferir permissões `755`/`644` e o log da implantação |
| Cadastro do portal: `Falha de comunicação com o servidor` e preflight 204 sem `Access-Control-Allow-Origin` para `http://172.16.0.1`/`192.168.x.x`/`10.x.x.x` | produção rodando código anterior à Sprint 11 (deploy parado ou branch errada) | comparar `build` do health com `sha256sum config/app.php`; publicar o commit na branch configurada no hPanel (deve ser `main`); rodar `bash scripts/verificar_producao.sh` |
| `build` do health diferente do commit enviado | hPanel publica outra branch ou webhook/deploy não rodou | corrigir a branch no hPanel para `main`, forçar o deploy e conferir o log; o Actions fica vermelho enquanto divergir |

---

## 8. Observações honestas

- A Hostinger compartilhada não tem API para criar subdomínio, banco ou arquivo de ambiente a
  partir do GitHub: por isso a configuração única da seção 2 é manual.
- O caminho do PHP/pasta e o intervalo mínimo do cron dependem da conta e só podem ser
  confirmados no hPanel.
- O superadmin criado pelo seed fica com `must_change_password = 1`: o primeiro login redireciona
  para `superadmin/trocar_senha.php` e só libera o painel depois de definir a senha nova. A troca
  também pode ser feita a qualquer momento pelo link "Alterar senha".
