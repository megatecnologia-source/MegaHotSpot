# Sprint 9 — Plano detalhado do primeiro deploy na Hostinger

**Projeto:** MegaHotSpot — github.com/megatecnologia-source/MegaHotSpot
**Data do plano:** 2026-12-08
**Autor do plano:** Muse (apenas planejamento — nenhum código foi alterado aqui)
**Executor:** outro agente, no Antigravity, no projeto atual. É ele quem faz commit e push para o GitHub.
**Situação:** o projeto foi apagado da Hostinger. Não existe deploy atual. Esta é a Sprint 9, o primeiro deploy, e ela já deixa o fluxo de atualizações posteriores pronto.

## 0. Regras que não podem ser quebradas

1. **Usuário e senha ficam como já estão na v1. NÃO mudar.**
   - Usuário no MikroTik = CPF só com números.
   - Senha = 4 últimos dígitos do **WhatsApp**.
2. **Nenhuma senha real pode entrar no código, nos docs, nos seeds ou nos logs.** Usar sempre placeholder como `TROCAR_AQUI`.
3. **Não mudar a stack:** PHP 8.x procedural, MySQL InnoDB utf8mb4, HTML/CSS/JS vanilla, sem frameworks e sem CDN externo no portal.
4. **Ordem obrigatória:** Sprint 8 primeiro (segurança + alinhamento), merge para a `main`, e só depois a Sprint 9 faz o primeiro deploy da `main`. Não fazer o primeiro deploy da v1 antiga sem a Sprint 8, e não fazer deploy da branch da Sprint 8 direto em produção.
5. **Nunca commitar `.env`, credencial, chave de criptografia ou backup de banco.**
6. **Trabalhar em branch nova para a Sprint 9** (ex.: `sprint-9-primeiro-deploy`), merge para a `main` só após passar em toda a verificação da §7. O deploy em produção só acontece por push na `main` (ver §6).

## 1. Nomenclatura do projeto (usar exatamente estes nomes)

Usar os nomes que já existem no projeto, sem inventar outros:

| Item | Nome no projeto |
|---|---|
| Domínio | `megatecnologias.com` (sem `.br`, confirmado em 2026-12-08) |
| Subdomínio da API | `api.megatecnologias.com` |
| Subdomínio do painel | `painel.megatecnologias.com` |
| Repositório | `https://github.com/megatecnologia-source/MegaHotSpot.git` |
| Branch de produção | `main` |
| Branch da Sprint 8 | branch criada na Sprint 8 (ex.: `sprint-8-seguranca-alinhamento`) |
| Branch desta sprint | `sprint-9-primeiro-deploy` |
| Pasta no servidor | `public_html/` (raiz da hospedagem) |
| Painel do estabelecimento | `public_html/admin/` — acesso por `https://painel.megatecnologias.com/admin/` |
| Painel do superadmin | `public_html/superadmin/` — acesso por `https://painel.megatecnologias.com/superadmin/` |
| API | `public_html/api/v1/` — acesso por `https://api.megatecnologias.com/api/v1/` |
| Configuração | `public_html/config/` — `config/db.php`, `config/security.php`, `config/crypto.php` (criado na Sprint 8) |
| Banco — arquivos | `public_html/sql/` — `sql/schema.sql`, `sql/seed.sql`, `sql/migrations/` |
| Scripts | `public_html/scripts/` — `scripts/setup_db.sh`, `scripts/build_release.sh` |
| Portal MikroTik | `hotspot/` — **NÃO vai para o servidor** (é o pacote gerado por `api/v1/gerar_pacote.php`) |
| Logs | `public_html/logs/` — protegido, sem acesso via web |
| Uploads | `public_html/uploads/logos/` |
| Banco de dados — nome sugerido | `u<id>_MegaHotSpot` (o `<id>` é o número que a Hostinger der na criação; não usar o nome antigo sem confirmar) |
| Usuário do banco — nome sugerido | `u<id>_dbadmin` (criar novo na Hostinger, com senha forte gerada no hPanel) |
| Perfil de hotspot no MikroTik | `hotspot-guest` (padrão em `estabelecimentos.mikrotik_profile`) |
| Token do estabelecimento | `cliente_token`, UUID v4, coluna `estabelecimentos.cliente_token` |

Se algum nome acima estiver diferente na cópia do Antigravity, o executor deve parar, anotar a divergência no relatório e pedir decisão ao Emanuel antes de continuar.

## 2. Pré-requisitos (Emanuel — antes de começar)

1. Hospedagem Hostinger ativa, com o domínio `megatecnologias.com` apontado para os nameservers da Hostinger. Confirmar no hPanel que o domínio está como ativo e com SSL.
2. Acesso ao hPanel, ao GitHub (`megatecnologia-source/MegaHotSpot`) e ao banco atual de testes, se houver.
3. Sprint 8 concluída e com `php -l` e greps de segurança passando. Se a Sprint 8 não estiver pronta, não iniciar a Sprint 9.
4. Senha nova do banco e `APP_ENCRYPTION_KEY` geradas fora do repo (ver Sprint 8, §3). Guardar em local seguro, fora do GitHub.
5. Backup do banco antigo, se existir algum dado que precise ser preservado. Como o projeto foi apagado da Hostinger, assumir que o banco de produção está vazio até prova em contrário.

## 3. Visão do fluxo final (primeiro deploy + atualizações)

```
Dev (Antigravity, branch sprint-9) → push branch → revisão → merge para main
    → push na main → webhook do GitHub → Hostinger Git (hPanel)
    → pull automático para public_html/ → verificação manual
    → migrations manuais + variáveis de ambiente → testes em produção
```

Depois do primeiro deploy, toda atualização segue o mesmo fluxo: testar em dev, commitar na branch de trabalho, merge para a `main`, push na `main` dispara o deploy automático. Migration de banco e mudança de variável de ambiente continuam manuais (ver §6).

## 4. Fase 1 — Preparar o repositório para o primeiro deploy

### 9.1 — Merge da Sprint 8 para a `main`
- Arquivos: nenhum código novo aqui, só Git.
- Passos:
  1. No GitHub, abrir o pull request da branch da Sprint 8 para a `main`.
  2. Revisar o diff: confirmar que não há senha real, que `config/db.php` não tem mais fallback, que o domínio é `megatecnologias.com` (sem `.br`) e que a SPEC está na versão 1.1.
  3. Rodar a verificação da Sprint 8, §7, na branch antes do merge.
  4. Fazer o merge (squash ou merge commit, conforme o padrão que o Emanuel já usa) e confirmar que a `main` tem o conteúdo da Sprint 8.
- Aceite: `main` contém `config/crypto.php`, `consents`, `audit_logs`, `locations`, `visits`, Instagram/nascimento/gênero em `leads`, e nenhum segredo no diff.

### 9.2 — Criar a branch da Sprint 9
- Passos:
  1. Criar `sprint-9-primeiro-deploy` a partir da `main` já com a Sprint 8.
  2. Todo o trabalho desta sprint é feito nessa branch.
- Aceite: branch criada, sem commit direto na `main` durante a Sprint 9.

### 9.3 — `.gitignore`, `.htaccess` e proteção de pastas
- Arquivos: `.gitignore` (editar), `public_html/.htaccess` (criar/editar na raiz do repo), `logs/.htaccess` (criar), `config/.htaccess` (criar), `sql/.htaccess` (criar).
- Passos:
  1. Garantir no `.gitignore`: `.env`, `*.env`, `logs/*.log`, `*.sql.bak`, `*.zip`, `uploads/logos/*` (manter só o `.gitkeep`).
  2. Na raiz (`public_html/.htaccess` no servidor, `.htaccess` na raiz do repo): forçar HTTPS, desativar listagem de diretório (`Options -Indexes`), definir `DirectoryIndex index.php`, e negar acesso direto a `config/`, `sql/`, `logs/`, `scripts/` e a arquivos `.env`, `.md` e `.sql` via web.
  3. Em `logs/.htaccess`, `config/.htaccess` e `sql/.htaccess`: `Deny from all` / `Require all denied` (conforme a versão do Apache da Hostinger).
  4. Verificar que `hotspot/` continua fora do deploy (não vai para o `public_html/` no servidor — ver 9.6).
- Aceite: acessar `https://api.megatecnologias.com/config/db.php` e `https://api.megatecnologias.com/sql/schema.sql` pelo navegador retorna 403/404, nunca o conteúdo do arquivo.

### 9.4 — Configuração de ambiente (sem segredo no repo)
- Arquivos: `.env.example` (confirmar que existe da Sprint 8), `docs/deploy-hostinger.md` (editar), `config/db.php` (não alterar o código, só confirmar que lê de ambiente).
- Passos:
  1. Confirmar que `.env.example` tem as chaves vazias: `DB_HOST=`, `DB_NAME=`, `DB_USER=`, `DB_PASS=`, `APP_ENCRYPTION_KEY=`, `APP_ENV=production`, `ALLOWED_ORIGINS=https://painel.megatecnologias.com,https://api.megatecnologias.com`.
  2. Definir e documentar em `docs/deploy-hostinger.md` o método escolhido na Hostinger compartilhada para injetar essas variáveis (opções, em ordem de preferência: variáveis de ambiente do hPanel, se disponível; arquivo de configuração fora de `public_html/`; `SetEnv` no `.htaccess` da raiz — nunca commitar o arquivo com valores reais).
  3. O executor deve testar o método escolhido em staging/dev e registrar no relatório qual foi usado.
- Aceite: a aplicação sobe sem variável e falha com erro genérico; com as variáveis corretas, conecta no banco.

## 5. Fase 2 — Configurar a Hostinger do zero

### 9.5 — PHP, domínio e SSL
- Onde: hPanel → Hospedagem → Gerenciar.
- Passos:
  1. Confirmar o domínio `megatecnologias.com` como domínio principal da hospedagem.
  2. Selecionar PHP 8.1 ou superior (recomendado 8.2, conforme `docs/deploy-hostinger.md`).
  3. Ativar as extensões: `pdo_mysql`, `curl`, `json`, `mbstring`, `zip`, `openssl`.
  4. Ativar SSL gratuito (Let's Encrypt) para `megatecnologias.com`, `api.megatecnologias.com` e `painel.megatecnologias.com`, e forçar HTTPS.
  5. Desativar exibição de erros PHP em produção (`display_errors = Off`); erros vão para `logs/`.
- Aceite: `https://megatecnologias.com` abre com cadeado; PHP 8.2 ativo; extensões listadas como ativas.

### 9.6 — Subdomínios `api` e `painel`
- Onde: hPanel → Domínios → Subdomínios.
- Passos:
  1. Criar `api.megatecnologias.com` apontando para `public_html/` (a mesma raiz do domínio principal).
  2. Criar `painel.megatecnologias.com` apontando para `public_html/` (a mesma raiz).
  3. Justificativa: a API é acessada por `https://api.megatecnologias.com/api/v1/sync.php` e o painel por `https://painel.megatecnologias.com/admin/` e `/superadmin/`. Se o hPanel não permitir dois subdomínios na mesma pasta, registrar a limitação e usar a alternativa documentada no relatório (ex.: `painel` apontando para `public_html/` com redirecionamento, nunca para uma pasta diferente sem avisar o Emanuel).
  4. Aguardar propagação de DNS e SSL dos subdomínios.
- Aceite: `https://api.megatecnologias.com/` e `https://painel.megatecnologias.com/` respondem com HTTPS, mesmo que ainda retornem 404 até o deploy.

### 9.7 — Banco de dados MySQL novo
- Onde: hPanel → Banco de Dados → MySQL.
- Passos:
  1. Criar banco novo com o nome sugerido na §1 (`u<id>_MegaHotSpot`, com o `<id>` que a Hostinger der).
  2. Criar usuário novo (`u<id>_dbadmin`) com senha forte gerada no hPanel. Anotar host (geralmente `localhost` ou `127.0.0.1`), nome do banco, usuário e senha fora do repo.
  3. Vincular o usuário ao banco com todos os privilégios.
  4. Anotar os valores para configurar as variáveis de ambiente na §9.4. Não colar a senha em nenhum arquivo do repo.
- Aceite: conexão de teste com o banco novo funciona a partir da hospedagem (via phpMyAdmin ou script de teste temporário, removido depois).

### 9.8 — Conectar o GitHub na Hostinger (deploy automático)
- Onde: hPanel → Hospedagem → Gerenciar → Avançado → Git.
- Passos:
  1. Configurar repositório: `https://github.com/megatecnologia-source/MegaHotSpot.git`, branch `main`, diretório de instalação em branco (raiz, `public_html/`).
  2. Ativar **Auto Deployment** e copiar a Webhook URL gerada pela Hostinger.
  3. No GitHub → Settings → Webhooks → Add webhook: colar a URL, `application/json`, evento `Just the push event`, e salvar.
  4. Confirmar que o webhook está ativo e que o último delivery retornou 200.
  5. Documentar em `docs/deploy-hostinger.md` que o deploy automático só dispara por push na `main`.
- Aceite: um push de teste na `main` (ex.: um commit de docs) aparece no log de deploy do hPanel e atualiza o `public_html/`.

### 9.9 — Primeiro pull e estrutura no servidor
- Passos:
  1. No hPanel, na ferramenta Git, fazer o primeiro deploy/pull manual da `main`.
  2. Confirmar a estrutura em `public_html/`: `admin/`, `api/`, `config/`, `logs/`, `sql/`, `superadmin/`, `uploads/logos/`, `.htaccess`.
  3. Confirmar que `hotspot/` **não** foi para o servidor como pasta de produção (o pacote do portal é gerado por `api/v1/gerar_pacote.php` e enviado para o MikroTik, não servido pela Hostinger).
  4. Ajustar permissões: pastas `755`, arquivos `644`, `logs/` e `uploads/logos/` com escrita para o servidor web.
- Aceite: `ls` no `public_html/` mostra a estrutura esperada; nenhum arquivo do `hotspot/` está servindo como site.

## 6. Fase 3 — Banco, seed e testes do primeiro deploy

### 9.10 — Rodar schema + migrations no banco novo
- Arquivos: `sql/schema.sql`, `sql/migrations/` (da Sprint 8), `sql/seed.sql`.
- Passos:
  1. Importar `sql/schema.sql` no banco novo via phpMyAdmin (ou `mysql` no terminal da Hostinger, se disponível).
  2. Aplicar as migrations em ordem (`001` a `012`, conforme `sql/migrations/README.md` da Sprint 8).
  3. Confirmar as tabelas: `superadmins`, `estabelecimentos`, `locations`, `leads`, `visits`, `consents`, `audit_logs`, `usuarios_admin`.
  4. Confirmar as colunas novas da Sprint 8 em `leads` (`instagram`, `data_nascimento`, `genero`, `cpf_encrypted`, `cpf_last4`, `cpf_hash`) e em `estabelecimentos` (`mikrotik_api_pass_encrypted`).
- Aceite: `SHOW TABLES` lista as tabelas esperadas; nenhum erro na importação.

### 9.11 — Seed do superadmin (sem senha em texto no repo)
- Arquivos: `sql/seed.sql`, `scripts/setup_db.sh`.
- Passos:
  1. Revisar `sql/seed.sql`: ele deve criar 1 superadmin e 1 estabelecimento de teste, com hash bcrypt gerado na hora, nunca com senha em texto puro no arquivo.
  2. Se o seed atual tiver senha em texto, corrigir o seed para gerar o hash via `scripts/setup_db.sh` ou via comando manual, e não commitar a senha.
  3. Rodar o seed no banco novo e anotar o e-mail do superadmin fora do repo.
  4. Trocar a senha do superadmin após o primeiro login.
- Aceite: login em `https://painel.megatecnologias.com/superadmin/` funciona com o superadmin criado; senha de teste trocada após o login.

### 9.12 — Testes do primeiro deploy (em produção, com dados de teste)
- Passos, nesta ordem:
  1. `https://painel.megatecnologias.com/admin/` abre e o login do estabelecimento funciona.
  2. `https://painel.megatecnologias.com/superadmin/` abre e lista estabelecimentos.
  3. `POST https://api.megatecnologias.com/api/v1/sync.php` com token de teste e lead de teste retorna 201 e cria o lead com `mikrotik_sync_status = pending` ou `synced`.
  4. `GET https://api.megatecnologias.com/api/v1/pending_users.php` com o mesmo token retorna o lead pendente.
  5. `GET https://api.megatecnologias.com/api/v1/leads.php` com sessão ativa retorna o lead com CPF mascarado.
  6. `GET https://api.megatecnologias.com/api/v1/export.php` baixa o CSV com CPF mascarado.
  7. Gerar o pacote do portal em `api/v1/gerar_pacote.php` e baixar o ZIP; confirmar que o `login.html` dentro do ZIP tem `api.megatecnologias.com` (sem `.br`) e o token correto.
  8. Testar o portal no MikroTik de teste, se houver um disponível: cadastro, login com CPF + 4 últimos do WhatsApp, e confirmação da visita no painel.
  9. Remover os leads e o estabelecimento de teste após os testes, ou marcar claramente como teste.
- Aceite: todos os itens acima passam; nenhum dado de teste permanece como se fosse dado real.

## 7. Verificação obrigatória (executor roda no Antigravity, antes do merge)

```bash
php -l config/db.php config/crypto.php api/v1/sync.php api/v1/pending_users.php api/v1/confirm_sync.php api/v1/leads.php api/v1/export.php api/v1/visit.php api/v1/sync_status.php api/v1/router.php api/v1/gerar_pacote.php
grep -R "megatecnologias.com.br" --include="*.php" --include="*.html" --include="*.md" . || echo "OK dominio megatecnologias.com, sem .br"
grep -R "Access-Control-Allow-Origin: \*" api/ || echo "OK sem CORS *"
grep -R "cdn.jsdelivr\|unpkg\|cdnjs" admin/ hotspot/ api/ || echo "OK sem CDN"
grep -R "u237873674" --include="*.php" --include="*.md" --include="*.sql" . || echo "OK sem credencial antiga"
git status --short
git diff --stat
```

Verificação no servidor (após o primeiro deploy):

- `https://api.megatecnologias.com/config/db.php` retorna 403/404, não o código.
- `https://api.megatecnologias.com/sql/schema.sql` retorna 403/404.
- `https://painel.megatecnologias.com/admin/` e `/superadmin/` abrem com HTTPS.
- Webhook do GitHub com último delivery 200.
- Tabelas e colunas da §9.10 presentes no banco.

## 8. Fluxo de atualizações posteriores (deixar pronto)

Depois do primeiro deploy, o fluxo é:

1. Testar em dev, como o Emanuel já faz.
2. Commit e push na branch de trabalho — **não faz deploy**.
3. Merge para a `main` — push na `main` dispara o webhook e a Hostinger atualiza o `public_html/` automaticamente.
4. Se a atualização tiver migration, rodar a migration manualmente no banco antes ou logo depois do deploy, conforme a migration exigir (documentar em cada PR se precisa rodar antes ou depois).
5. Se a atualização precisar de variável de ambiente nova, configurar no hPanel **antes** do deploy.
6. Verificar o log de deploy no hPanel e testar os endpoints da §9.12.

Não mudar a branch de deploy no hPanel para uma branch de trabalho. A produção segue sempre a `main`.

## 9. Arquivos que precisam de alteração na SPEC e nos docs

1. **`SPEC.md` → versão 1.2 — Sprint 9.** Adicionar: domínios `api.megatecnologias.com` e `painel.megatecnologias.com`, estrutura de deploy em `public_html/`, subdomínios apontando para a mesma raiz, e a seção de primeiro deploy. Manter usuário/senha da v1.
2. **`TASKS.md`:** adicionar Sprint 9 com as tarefas 9.1 a 9.12, cada uma com checkbox.
3. **`docs/deploy-hostinger.md`:** reescrever como guia do primeiro deploy (esta sprint), com os passos 9.5 a 9.9, o método de variáveis de ambiente escolhido, e o fluxo de atualizações da §8.
4. **`docs/deploy-mikrotik.md`:** confirmar que nada muda no MikroTik por causa do primeiro deploy, salvo o endereço da API já correto (`api.megatecnologias.com`).
5. **`docs/novo-cliente.md`:** confirmar que o fluxo de novo cliente continua valendo após o primeiro deploy.
6. **`CLAUDE.md`:** se alguma regra de deploy mudar, atualizar.

## 10. O que fica fora desta Sprint 9

- Planos, assinaturas, cobrança.
- Campanhas de WhatsApp, segmentos, promoção do dia, passo "seguir no Instagram".
- PWA, login social, SMS, e-mail marketing, hotspot pago/voucher.
- Mudança de branch de deploy no hPanel.
- Migração de dados antigos (o banco de produção está vazio após o apagamento).

## 11. Riscos e pendências para o Emanuel decidir

1. **Nome exato do banco e do usuário novos** — depende do `<id>` que a Hostinger der na criação; confirmar antes de configurar as variáveis.
2. **Método de variáveis de ambiente na Hostinger compartilhada** — o executor deve confirmar qual método o hPanel oferece e registrar no relatório.
3. **Subdomínios na mesma pasta** — confirmar que o hPanel permite `api` e `painel` apontando para o mesmo `public_html/`.
4. **Cliente piloto para o primeiro teste com MikroTik real** — definir qual estabelecimento testa primeiro após o deploy.
5. **Senha do superadmin inicial** — gerar fora do repo e trocar após o primeiro login.

## 12. Entrega esperada do executor (Antigravity)

- Branch `sprint-9-primeiro-deploy` com os arquivos da §4 e §9.
- `SPEC.md` 1.2 + `TASKS.md` com Sprint 9 marcada.
- `docs/deploy-hostinger.md` reescrito como guia do primeiro deploy.
- Relatório curto no commit / PR descrevendo: o que foi configurado, o método de variáveis de ambiente escolhido, o resultado da verificação da §7, e o resultado dos testes da §9.12.
- Nenhum segredo real no commit. Se algum segredo for encontrado no diff, abortar o push e avisar o Emanuel.
- O primeiro deploy em produção só acontece após o merge da Sprint 9 para a `main` e a confirmação do Emanuel.
