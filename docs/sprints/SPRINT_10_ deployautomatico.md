# MegaHotSpot — Deploy 100% automático: só push no GitHub

**Projeto:** MegaHotSpot — github.com/megatecnologia-source/MegaHotSpot
**Data:** 2026-12-14
**Autor do plano:** Muse (apenas planejamento — nenhum código foi alterado aqui)
**Executor de código:** outro agente, no Antigravity. É ele quem cria os scripts, commita e faz push.
**Substitui:** a parte manual de migrations/seed/deploy do plano anterior (`primeiro-deploy-completo-plano-antigravity.md`). As Fases A e B daquele plano viram a **configuração única** abaixo.

## 0. A decisão do Emanuel (2026-12-14)

> “Não, quero o deploy todo automático, crie scripts e o que for necessário, eu quero apenas mandar pro github.”

Ou seja: depois de uma configuração inicial feita **uma única vez**, o fluxo dele é só:

```text
testa em dev → commit → push na main → site atualizado, banco migrado, tudo conferido
```

Sem abrir hPanel, sem phpMyAdmin, sem rodar migration na mão, sem criar arquivo no servidor a cada deploy.

## 1. O que dá para automatizar e o que não dá (honestidade técnica)

A Hostinger compartilhada (Business Web Hosting, PHP 8.3) não oferece API para um script criar subdomínio, banco de dados ou arquivo de ambiente a partir do GitHub. Isso é limitação da hospedagem, não do projeto.

Portanto:

**Uma única vez, manualmente no hPanel (configuração inicial, ~15 minutos):**
1. Criar `painel.megatecnologias.com` e `api.megatecnologias.com` → pasta `public_html/`, com SSL.
2. Criar o banco MySQL e o usuário, com todos os privilégios.
3. Criar `/home/u<id>/.megahotspot.env` fora de `public_html/`, permissão 600, com os segredos.
4. Criar **um** cron job de 1 em 1 minuto apontando para o script de deploy (comando pronto na §5).

**Para sempre depois disso, automático a cada push na `main`:**
- Atualização dos arquivos em `public_html/` (webhook Git da Hostinger, já funcionando: última implantação Concluído em 2026-12-14 22:15).
- Detecção de que chegou código novo.
- Backup do banco antes de migrar.
- Criação das tabelas no primeiro deploy e migrations nos seguintes, em ordem, uma única vez cada.
- Seed do superadmin somente se ainda não existir nenhum.
- Limpeza de cache/opcache quando disponível.
- Health check interno e registro do resultado.
- Verificação externa no GitHub Actions, que fica verde só se o site responder.

Se uma variável de ambiente **nova** for necessária no futuro, o script de deploy deve falhar de forma clara listando só o **nome** da variável que falta, e o Emanuel adiciona essa linha no `.megahotspot.env` uma vez. Nenhum script pode inventar segredo nem guardar segredo no repositório.

## 2. Arquitetura do deploy automático

```text
Emanuel: push na main
   │
   ├─► Hostinger (webhook Git) ─► atualiza public_html/
   │
   ├─► Cron na Hostinger, a cada 1 min
   │      └─► php scripts/deploy_runner.php   (somente CLI, nunca via web)
   │             ├─ nada mudou? sai em silêncio, sem tocar no banco
   │             └─ mudou? lock → valida env → backup → migrations → seed → health → grava estado
   │
   └─► GitHub Actions (push na main)
          └─► aguarda e confere https://api.megatecnologias.com/api/v1/health
              e https://painel.megatecnologias.com/admin/ até responderem
```

**Por que cron no servidor e não só GitHub Actions chamando uma URL de deploy?**
Porque o pull da Hostinger leva alguns segundos. Se o Actions chamasse o endpoint imediatamente, poderia executar o código antigo. O cron roda **no servidor, depois** que os arquivos novos já chegaram, então não há corrida. O Actions entra só como fiscal externo: ele confirma, de fora, que o site ficou no ar.

**Por que não endpoint web de deploy?**
Porque seria uma URL pública capaz de migrar banco. Mesmo com assinatura HMAC, é superfície de ataque desnecessária. Script somente-CLI via cron é mais seguro e mais simples.

## 3. Arquivos que o agente do Antigravity deve criar/alterar

Branch de trabalho: `deploy-automatico`, a partir da `main` atual (`4eaa402`).

| Arquivo | O que é |
|---|---|
| `scripts/deploy_runner.php` | O coração da automação. Somente CLI. Idempotente. |
| `scripts/migrate.php` | Motor de migrations reutilizável (chamado pelo runner; também rodável na mão em dev). |
| `sql/migrations/000_schema_inicial.sql` | Baseline: o `sql/schema.sql` atual vira a migration 000, para o primeiro deploy criar tudo sozinho. |
| `sql/migrations/001_*.sql` … `012_*.sql` | Migrations já existentes da Sprint 8, mantidas e registradas. |
| `.github/workflows/deploy-check.yml` | Fiscal externo pós-push: health check com espera e tentativas. |
| `api/v1/.htaccess` (criar) e/ou ajuste em `api/v1/router.php` | Fazer `GET /api/v1/health` responder (hoje dá 404). |
| `config/app.php`, `config/env.php` | `PAINEL_BASE_URL` e `API_BASE_URL` vindos do ambiente, com padrão de produção. |
| `.env.example` | Todas as chaves necessárias, sem valores reais. |
| `docs/deploy-automatico.md` | Guia curto: configuração única, fluxo do dia a dia, como ler o log, rollback. |
| `SPEC.md`, `TASKS.md` | Registrar a decisão e as tarefas desta fase. |

## 4. Especificação de cada peça

### 4.1 `scripts/deploy_runner.php`

Regras obrigatórias:
1. **Somente CLI:** se `php_sapi_name() !== 'cli'`, responder 403 e sair. Nunca executável pelo navegador, mesmo que alguém descubra o caminho. A pasta `scripts/` continua bloqueada no `.htaccess` da raiz.
2. **Lock:** `flock()` em arquivo de lock fora de `public_html/` (ex.: `/home/u<id>/.megahotspot-deploy.lock`). Se outro runner já estiver rodando, sair sem fazer nada.
3. **Detecção de mudança:** calcular hash (SHA-256) do conteúdo de `sql/migrations/*.sql` + `sql/schema.sql` (se existir) + um arquivo `VERSION` na raiz, se o projeto adotar. Comparar com o estado gravado em `/home/u<id>/.megahotspot-deploy-state.json`. Se igual, sair com código 0 sem tocar no banco. É isso que permite rodar a cada minuto sem custo.
4. **Validação do ambiente:** carregar `/home/u<id>/.megahotspot.env` (um nível acima de `public_html/`; em dev, `../.megahotspot.env`). Conferir as chaves obrigatórias: `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, `APP_ENCRYPTION_KEY`, `APP_ENV`, `ALLOWED_ORIGINS`, `PAINEL_BASE_URL`, `API_BASE_URL`, `SUPERADMIN_EMAIL`, `SUPERADMIN_PASSWORD`, `CRON_TOKEN`. Se faltar alguma, registrar no log **só os nomes** que faltam, gravar estado como `failed` e sair com código diferente de zero. Nunca logar valor de segredo.
5. **Backup antes de migrar:** se houver migration pendente e o banco já tiver tabelas, gerar dump para `/home/u<id>/backups/megahotspot-AAAAMMDD-HHMMSS.sql`, fora de `public_html/`, usando `mysqldump` se estiver disponível; se não estiver, gerar dump via PHP/PDO. Manter os últimos 10 backups e apagar os mais antigos. Se o backup falhar e já existirem dados, **abortar** a migration e registrar o erro. No primeiro deploy, com banco vazio, backup é dispensável.
6. **Migrations:** chamar o motor da §4.2.
7. **Seed:** se a tabela `superadmins` estiver vazia, criar o superadmin com `SUPERADMIN_EMAIL` e hash bcrypt de `SUPERADMIN_PASSWORD`, marcado para trocar a senha no primeiro login. Se já existir qualquer superadmin, não fazer nada. Nunca recriar, nunca resetar senha em deploy.
8. **Cache:** se `opcache_reset()` existir e estiver disponível, chamar. Ignorar silenciosamente se não estiver.
9. **Health interno:** conectar no banco, conferir que as tabelas esperadas existem (`superadmins`, `estabelecimentos`, `locations`, `leads`, `visits`, `consents`, `audit_logs`, `usuarios_admin`) e que nenhuma migration ficou pendente.
10. **Estado e log:** gravar `/home/u<id>/.megahotspot-deploy-state.json` com hash aplicado, data/hora, migrations executadas nesta rodada e status `ok`/`failed`. Log legível em `/home/u<id>/.megahotspot-deploy.log`, uma linha por evento, sem segredos. Rotacionar ou truncar o log se passar de ~1 MB.
11. **Falha não quebra o site:** se uma migration falhar no meio, parar, não executar as seguintes, não gravar o hash como aplicado (para tentar de novo na próxima rodada depois da correção) e deixar o código anterior servindo o que conseguir. Registrar o erro completo no log.

### 4.2 `scripts/migrate.php` — motor de migrations

1. Criar, se não existir, a tabela de controle:
   `schema_migrations (id INT AUTO_INCREMENT PRIMARY KEY, migration VARCHAR(255) UNIQUE, checksum CHAR(64), applied_at DATETIME)`.
2. Listar `sql/migrations/*.sql` em ordem alfabética/numérica (`000`, `001`, …).
3. Para cada arquivo ainda não registrado: executar o SQL, registrar nome + checksum SHA-256 + data/hora.
4. Se um arquivo já aplicado tiver checksum diferente do registrado, **parar e avisar no log**: migration já aplicada nunca deve ser editada; correção se faz com migration nova.
5. Migrations devem ser escritas de forma idempotente sempre que possível (`CREATE TABLE IF NOT EXISTS`, `ADD COLUMN` protegido por verificação), porque MySQL não faz rollback de DDL.
6. A migration `000_schema_inicial.sql` contém o schema completo atual, para o banco vazio do primeiro deploy nascer pronto. As migrations 001..012 da Sprint 8 precisam ser revisadas contra esse baseline para não tentarem recriar o que a 000 já criou — se a 000 já refletir o estado final, as antigas devem ser marcadas como aplicadas no baseline ou ajustadas com `IF NOT EXISTS`. O agente deve decidir isso lendo os arquivos reais e registrar a decisão em `sql/migrations/README.md`.
7. Aceite: rodar o migrate duas vezes seguidas; na segunda, nenhuma migration executa e nada quebra.

### 4.3 Rota de health e bases configuráveis

1. `GET https://api.megatecnologias.com/api/v1/health` deve responder JSON de sucesso quando banco e ambiente estiverem ok, e erro genérico quando não estiverem. Sem segredo, sem caminho de arquivo, sem versão detalhada.
2. `PAINEL_BASE_URL` e `API_BASE_URL` vêm do `.megahotspot.env`, com padrão `https://painel.megatecnologias.com` e `https://api.megatecnologias.com`.
3. `index.php` da raiz continua redirecionando para `PAINEL_BASE_URL . '/admin/'`.
4. `gerar_pacote.php` gera o portal com a API base da configuração, sempre sem `.br`.

### 4.4 `.github/workflows/deploy-check.yml`

1. Dispara em `push` na branch `main` (somente nela).
2. Aguarda a Hostinger atualizar e o cron rodar: tentar por até ~6 minutos, a cada 20–30 segundos:
   - `GET https://api.megatecnologias.com/api/v1/health` → sucesso
   - `GET https://painel.megatecnologias.com/admin/` → 200 ou redirecionamento para login
   - `GET https://megatecnologias.com/` → redireciona para o painel
3. Se tudo responder, job verde. Se estourar o tempo, job vermelho com as URLs e status observados, para o Emanuel saber que o push subiu mas o site não ficou saudável.
4. O workflow **não** acessa banco, **não** usa senha da Hostinger e **não** precisa de secret. Ele só confere de fora.
5. Não usar o workflow para disparar migration: quem migra é o cron no servidor (§2).

## 5. Configuração única (Emanuel, uma vez só, com o agente guiando)

> O agente prepara o checklist numerado e aguarda a confirmação. Nenhuma senha vai para o chat, para o repo ou para o agente.

1. **Subdomínios:** hPanel → **Domínios → Subdomínios** → criar `painel` e `api`, os dois com pasta **`public_html`** (não `public_html/painel` nem `public_html/api`). Ativar SSL dos dois em **Segurança → SSL**. Se o DNS for gerenciado fora da Hostinger, criar os registros A `painel` e `api` apontando para o IP do domínio principal.
2. **Banco:** hPanel → **Bancos de dados → Bancos de dados MySQL** → criar banco `u<id>_MegaHotSpot`, usuário `u<id>_dbadmin` com senha forte, vincular com todos os privilégios.
3. **Ambiente:** Gerenciador de arquivos → um nível acima de `public_html/` → criar `.megahotspot.env` com permissão **600**, preenchido a partir do `.env.example` (incluindo `SUPERADMIN_EMAIL` e `SUPERADMIN_PASSWORD` iniciais e `APP_ENCRYPTION_KEY` gerada fora do repo).
4. **Cron:** hPanel → **Avançado → Cron Jobs** → novo cron **a cada 1 minuto** com o comando que a própria tela indicar para PHP, no formato:
   ```text
   /usr/bin/php /home/u<id>/domains/megatecnologias.com/public_html/scripts/deploy_runner.php >> /home/u<id>/.megahotspot-deploy.log 2>&1
   ```
   O agente deve confirmar o caminho exato do PHP e da pasta que o hPanel mostrar para esta conta, e entregar o comando final pronto para colar, trocando `<id>` pelo id real. Se o hPanel limitar o intervalo mínimo do cron, usar o menor intervalo permitido e registrar isso no guia.
5. **Deploy Git:** confirmar em hPanel → **Implantações** que a fonte é o repositório, branch **`main`**, diretório raiz **`public_html`**, com deploy automático ligado. Isso já está funcionando; é só conferência.

Depois disso, o Emanuel não precisa mais abrir o hPanel para deploy.

## 6. Fluxo do dia a dia (o objetivo final)

1. Emanuel testa em dev.
2. Commit e push na branch de trabalho → nada acontece em produção.
3. Merge para a `main` e push → em poucos minutos:
   - Hostinger atualiza os arquivos;
   - cron detecta a mudança, faz backup, roda migrations pendentes e seed se necessário;
   - GitHub Actions confirma health e painel no ar.
4. Se o Actions ficar vermelho, olhar `.megahotspot-deploy.log` no servidor e o log da implantação no hPanel.

## 7. Testes de aceite (o agente deve executar e relatar)

Em dev:
1. `php -l` em todos os arquivos criados/alterados.
2. Banco vazio → rodar `php scripts/deploy_runner.php` → tabelas criadas, superadmin criado, estado `ok`.
3. Rodar o runner de novo → nenhuma migration executa, nada muda, saída limpa.
4. Adicionar uma migration de teste → rodar → só ela executa; rodar de novo → nada executa.
5. Remover uma chave do `.env` de dev → runner falha listando só o nome da chave, sem vazar valor.
6. Acessar `scripts/deploy_runner.php` pelo navegador em dev → 403.
7. `GET /api/v1/health` em dev → sucesso; sem banco → erro genérico.
8. `grep` por `megatecnologias.com.br`, CORS `*`, CDN externo e segredo no diff → nada encontrado.

Em produção, depois do merge para a `main`:
9. Push na `main` → implantação Concluído no hPanel, sem abrir phpMyAdmin.
10. Em até ~2 minutos, `https://api.megatecnologias.com/api/v1/health` responde sucesso.
11. `https://megatecnologias.com` redireciona e abre o painel, sem erro de DNS.
12. Login do superadmin com a senha inicial funciona e pede/permite a troca.
13. Criar estabelecimento e location de teste, gerar pacote do portal com `api.megatecnologias.com`, testar sync de lead e visita no painel.
14. GitHub Actions verde no commit da `main`.
15. Segundo push qualquer na `main` (ex.: ajuste de doc) → deploy repete sem recriar tabela, sem resetar superadmin e sem erro.

## 8. Rollback

- **Código:** revert do commit na `main` + push → Hostinger redeploya a versão anterior automaticamente.
- **Banco:** migrations são só para frente. Se uma migration quebrar, restaurar o backup automático gerado antes dela (`/home/u<id>/backups/`) e corrigir com migration nova. Nunca editar migration já aplicada.
- **Cron parado:** se o cron for removido, o site continua no ar com o código novo, mas migrations param de rodar; o Actions fica vermelho no health e o log mostra a última rodada.

## 9. Regras que continuam valendo

1. Usuário/senha do visitante como na v1: usuário = CPF só números, senha = 4 últimos dígitos do WhatsApp. Não mudar.
2. Nenhum segredo no repositório, nos docs, nos logs ou no chat. Só placeholders.
3. Stack atual: PHP 8 procedural (produção 8.3), MySQL InnoDB utf8mb4, vanilla JS, sem CDN no portal.
4. Deploy só por push na `main`. Branch de trabalho não faz deploy.
5. Se a cópia local divergir deste plano, parar, anotar e pedir decisão ao Emanuel.
6. Fora desta fase: planos/cobrança, campanhas de WhatsApp, promoção do dia, passo Instagram, PWA, login social, SMS, e-mail, hotspot pago.

## 10. Entrega esperada do agente do Antigravity

- Branch `deploy-automatico` com os arquivos da §3 e os testes da §7 em dev relatados.
- Comando de cron final, pronto para o Emanuel colar no hPanel, com os caminhos reais da conta.
- Checklist numerado da configuração única (§5), sem pedir nem registrar senha.
- Merge para a `main` somente após o Emanuel confirmar os testes em dev e concluir a configuração única.
- Relatório final com os resultados observados em produção (§7, itens 9–15), sem afirmar o que não foi testado.
