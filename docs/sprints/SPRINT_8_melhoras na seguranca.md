# Sprint 8 — Plano detalhado para execução no Antigravity

**Projeto:** MegaHotSpot — github.com/megatecnologia-source/MegaHotSpot
**Data do plano:** 2026-12-08
**Autor do plano:** Muse (apenas planejamento — nenhum código foi alterado aqui)
**Executor:** outro agente, no Antigravity, no projeto atual. É ele quem faz commit e push para o GitHub.
**Base:** v1, branch `main`, SPEC 1.0 congelada de 2026-05-12, 7 sprints concluídas no `TASKS.md`.

## 0. Regras que não podem ser quebradas

1. **Usuário e senha ficam como já estão na v1. NÃO mudar.**
   - Usuário no MikroTik = CPF só com números (ex.: `52998224725`).
   - Senha = 4 últimos dígitos do **WhatsApp** (não do CPF).
   - A ideia anterior de trocar para e-mail + 4 últimos do CPF está **cancelada** por decisão do Emanuel em 2026-12-08.
2. **Nenhuma senha real pode entrar no código, nos docs, nos seeds ou nos logs.** Se um arquivo de exemplo precisar de senha, usar placeholder como `TROCAR_AQUI`.
3. **Não mudar a stack:** PHP 8.x procedural, MySQL InnoDB utf8mb4, HTML/CSS/JS vanilla, sem frameworks e sem CDN externo no portal.
4. **Não quebrar o que já funciona:** captura de lead, sync híbrido push/pull da Sprint 7, painéis admin e superadmin, geração de pacote ZIP.
5. **Toda query com PDO + prepared statements.** Nada de concatenar variável em SQL.
6. **Trabalhar em branch nova** (ex.: `sprint-8-seguranca-alinhamento`), nunca direto na `main`. Só fazer merge após passar em toda a verificação da §7.
7. **Se um item deste plano conflitar com a SPEC 1.0, atualizar a SPEC primeiro** (ver §6) e só depois codar.

## 1. O que a v1 já tem (não refazer)

- `SPEC.md`, `TASKS.md`, `CLAUDE.md`, docs em `docs/` e `docs/sprints/` (Sprints 1 a 7).
- Banco com 4 tabelas em `sql/schema.sql`: `superadmins`, `estabelecimentos`, `leads`, `usuarios_admin` (reserva).
- `estabelecimentos`: `cliente_token` UUID, branding (`cor_primaria`, `cor_secundaria`, `cor_fundo1/2`, `boas_vindas`, `logo_url`), LGPD (`lgpd_nome_empresa`, `lgpd_cnpj`, `lgpd_email_dpo`, `lgpd_url_politica`, `lgpd_texto_consentimento`), MikroTik (`mikrotik_ip`, `mikrotik_port`, `mikrotik_api_user`, `mikrotik_api_pass`, `mikrotik_profile` com padrão `hotspot-guest`).
- `leads`: `estabelecimento_id`, `cpf` formatado, `nome`, `whatsapp`, `email` opcional, `mac_address`, `data_cadastro`, `data_atualizacao`, `senha_hotspot`, `mikrotik_sync_status` (`pending`/`synced`/`error`), `mikrotik_synced_at`. Chave única (`estabelecimento_id`, `cpf`).
- `api/v1/sync.php`: valida `X-Auth-Token`, faz UPSERT do lead, tenta push via `router.php` (REST API MikroTik, timeout 5s), se falhar deixa `pending`.
- `api/v1/pending_users.php` + `api/v1/confirm_sync.php` + script RouterOS `mega-hotspot-sync` + scheduler a cada 30s (Sprint 7, pull para CGNAT).
- `api/v1/router.php`: classe `MikroTikRouter`, REST `https://IP:443/rest`, Basic Auth, `criarOuAtualizarUsuario()`.
- `hotspot/login.html`: duas abas (Primeiro Acesso / Já tenho cadastro), validação de CPF, máscaras, checkbox LGPD, `HOTSPOT_CONFIG` por cliente.
- `api/v1/gerar_pacote.php`: gera ZIP personalizado do portal por estabelecimento.
- `admin/index.php`: métricas total / hoje / 7 dias / mês / pendentes de sync, listagem de leads, exportação CSV em `api/v1/export.php`.
- `superadmin/`: criar, editar, ativar/desativar estabelecimento, testar roteador, gerar pacote.
- Deploy documentado em `docs/deploy-hostinger.md` (Hostinger Business, PHP 8.1/8.2) e `docs/deploy-mikrotik.md`.

## 2. O que está errado ou faltando (diagnóstico que este plano resolve)

| # | Problema | Onde | Gravidade |
|---|---|---|---|
| S1 | `config/db.php` tem valores fallback de banco embutidos no código, em repositório público | `config/db.php` | Crítica — rotacionar a senha antes de qualquer deploy |
| S2 | CPF guardado em texto puro e formatado; `senha_hotspot` em texto puro; `mikrotik_api_pass` em texto puro | `sql/schema.sql`, `leads`, `estabelecimentos` | Crítica — LGPD |
| S3 | Não existe registro de quem consentiu, quando, qual versão do termo, IP | sem tabela `consents` / `audit_logs` | Alta — LGPD |
| S4 | `sync.php` libera CORS com `Access-Control-Allow-Origin: *` | `api/v1/sync.php` | Alta |
| S5 | `admin/index.php` carrega Bootstrap Icons de CDN externo, violando a regra "sem CDN" da SPEC | `admin/index.php` | Média |
| S6 | ~~Domínio — corrigido em 2026-12-08: o domínio real é `megatecnologias.com`, sem `.br`, e o código já usa esse domínio. Não trocar. Apenas verificar que não há ocorrência com `.com.br`~~ | — | Resolvido |
| A1 | Cadastro sem Instagram, data de nascimento e gênero | `leads`, `sync.php`, `login.html`, `leads.php`, `export.php` | Alta — modelo travado |
| A2 | Não existe tabela de visitas — painel conta cadastros novos, não retornos | sem `visits` | Alta — é o valor do produto |
| A3 | Não existe unidade/local — 1 estabelecimento = 1 MikroTik | sem `locations` | Alta — modelo prevê multi-unidade |
| A4 | `login.html` espera 15 segundos fixos após o cadastro e ignora a resposta da API; em CGNAT o pull leva até 30s, o login falha na primeira tentativa | `hotspot/login.html` | Alta — UX / corrida |
| A5 | Retorno exige digitar CPF + senha toda vez; sem liberação automática por MAC/cookie | `hotspot/login.html` | Média |
| A6 | Sem recadastro / revalidação após 6 meses | `sync.php`, `login.html` | Média — modelo + Marco Civil |
| A7 | `sql/migrations.sql` está desatualizado em relação ao `schema.sql`; não há caminho único de migração | `sql/` | Média |

Fora desta Sprint 8 (não fazer agora): planos/assinaturas/cobrança, campanhas de WhatsApp, segmentos, promoção do dia, passo "seguir no Instagram", PWA, login social, SMS, e-mail marketing, hotspot pago/voucher.

## 3. Pré-requisitos manuais (Emanuel — antes ou durante a execução)

Fazer fora do Antigravity, na Hostinger / hPanel:

1. **Rotacionar a senha do banco** (`u237873674_MegaHotSpot` / usuário `u237873674_dbadmin` — não escrever a senha nova em nenhum arquivo do repo).
2. **Gerar uma chave de criptografia** para a aplicação: 32 bytes aleatórios em base64 (ex.: `openssl rand -base64 32` no terminal local, fora do repo). Guardar como `APP_ENCRYPTION_KEY` nas variáveis de ambiente da Hostinger. Nunca commitar essa chave.
3. **Confirmar as variáveis de ambiente na Hostinger:** `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, `APP_ENCRYPTION_KEY`, `APP_ENV=production`, `ALLOWED_ORIGINS=https://painel.megatecnologias.com,https://api.megatecnologias.com`.
4. **Fazer backup do banco atual** antes de rodar qualquer migration da §4 e §5.
5. **Não rodar migration em produção sem testar antes** em cópia local / staging com o `sql/seed.sql`.

## 4. Fase 0 — Segurança (fazer primeiro, nesta ordem)

### 8.1 — `config/db.php`: tirar credencial do código
- Arquivos: `config/db.php`, `.env.example` (criar), `.gitignore` (editar), `docs/deploy-hostinger.md` (editar).
- Passos:
  1. Remover todos os valores fallback de host, banco, usuário e senha. Ler só de `getenv('DB_HOST')`, `DB_NAME`, `DB_USER`, `DB_PASS`.
  2. Se qualquer variável estiver vazia, lançar exceção genérica ("Falha na conexão com o banco de dados.") sem revelar qual variável falta e sem revelar valor.
  3. Manter PDO com `ERRMODE_EXCEPTION`, `EMULATE_PREPARES=false`, `FETCH_ASSOC`, charset `utf8mb4`.
  4. Criar `.env.example` com as chaves vazias: `DB_HOST=`, `DB_NAME=`, `DB_USER=`, `DB_PASS=`, `APP_ENCRYPTION_KEY=`, `ALLOWED_ORIGINS=`. Sem valores reais.
  5. Garantir que `.env` esteja no `.gitignore`.
  6. Atualizar `docs/deploy-hostinger.md` com o passo de configurar as variáveis no hPanel, sem colar senha real.
- Aceite: `grep -R` por nome do banco e usuário antigos não retorna nada em código ou docs fora do histórico do Git; `php -l config/db.php` passa; subir a app sem as variáveis retorna erro genérico, não conecta.

### 8.2 — Criptografia em repouso: criar `config/crypto.php`
- Arquivos: `config/crypto.php` (criar), `config/db.php` (não mexer além de 8.1), `sql/migrations/008_*.sql` (criar, ver 8.8).
- Passos:
  1. Criar helper com `openssl_encrypt` / `openssl_decrypt`, AES-256-GCM, IV aleatório por valor, chave vinda só de `APP_ENCRYPTION_KEY` (base64, 32 bytes). Se a chave estiver ausente ou inválida, falhar fechado.
  2. Funções: `encrypt_value(string): string`, `decrypt_value(string): ?string`, `hash_cpf(string): string` (SHA-256 do CPF só com números, para busca sem descriptografar).
  3. Não logar valores descriptografados.
- Aceite: `php -l config/crypto.php` passa; teste manual (fora do repo) criptografa e descriptografa o mesmo valor e retorna igual; sem a chave, a função falha sem vazar o valor.

### 8.3 — Criptografar CPF e senha do MikroTik (migration + código)
- Arquivos: `sql/migrations/008_*.sql`, `sql/schema.sql`, `api/v1/sync.php`, `api/v1/pending_users.php`, `api/v1/router.php`, `api/v1/leads.php`, `api/v1/export.php`, `superadmin/editar.php`, `superadmin/novo.php`, `api/v1/estabelecimento_create.php`, `api/v1/estabelecimento_update.php`.
- Passos:
  1. Migration: em `leads`, adicionar `cpf_encrypted TEXT`, `cpf_last4 CHAR(4)`, `cpf_hash CHAR(64)`; em `estabelecimentos`, adicionar `mikrotik_api_pass_encrypted TEXT`. Manter a coluna `cpf` antiga temporariamente só para a migração de dados, com plano de remoção em sprint futura (documentar no relatório da execução).
  2. Em `sync.php`: ao receber o CPF, normalizar (só números), calcular `cpf_hash` e `cpf_last4`, criptografar o CPF completo e gravar nas novas colunas. A chave única de UPSERT passa a ser (`estabelecimento_id`, `cpf_hash`).
  3. Em `pending_users.php`: descriptografar só o necessário para montar `username` (CPF só números) e `password` (`senha_hotspot` criptografada — ver 8.4) no momento da resposta. Não devolver CPF completo no JSON.
  4. Em `estabelecimento_create.php` / `update.php`: criptografar `mikrotik_api_pass` na gravação e descriptografar só dentro de `router.php` / `router_test.php` no momento da conexão.
  5. Em `leads.php` e `export.php`: nunca devolver CPF completo. Exibir só mascarado `***.***.***-XX` (usar `cpf_last4`).
  6. Em `admin/index.php`: exibir CPF mascarado na tabela.
- Aceite: um SELECT direto no banco não mostra CPF completo nem senha do MikroTik em texto puro; painel e CSV mostram só o mascarado; sync + pull continuam criando o usuário no MikroTik.

### 8.4 — `senha_hotspot`: parar de guardar em texto puro solto
- Arquivos: `sql/migrations/008_*.sql`, `api/v1/sync.php`, `api/v1/pending_users.php`.
- Passos:
  1. Renomear o conceito no banco para `senha_hotspot_encrypted TEXT` (ou manter o nome e trocar o conteúdo para o valor criptografado — escolher uma opção e documentar).
  2. Em `sync.php`: criptografar os 4 dígitos com `config/crypto.php` antes de gravar.
  3. Em `pending_users.php`: descriptografar só para montar a resposta ao MikroTik.
  4. Manter a regra: senha = 4 últimos dígitos do WhatsApp, sem mudar.
- Aceite: SELECT no banco não mostra os 4 dígitos em texto puro; pull continua funcionando.

### 8.5 — Criar `consents` e `audit_logs`
- Arquivos: `sql/migrations/009_*.sql`, `sql/schema.sql`, `api/v1/sync.php`.
- Tabelas:
  - `consents`: `id`, `lead_id`, `estabelecimento_id`, `location_id` (nullable), `versao_termo VARCHAR(20)`, `texto_consentimento TEXT`, `ip_address VARCHAR(45)`, `user_agent VARCHAR(255)`, `criado_em TIMESTAMP`.
  - `audit_logs`: `id`, `estabelecimento_id`, `ator_tipo` (`lead`/`admin`/`superadmin`), `ator_id`, `acao VARCHAR(100)`, `detalhes TEXT`, `ip_address VARCHAR(45)`, `criado_em TIMESTAMP`.
- Passos:
  1. Criar as tabelas na migration e no `schema.sql`.
  2. Em `sync.php`: após o UPSERT do lead, gravar uma linha em `consents` com a versão do termo vigente (definir `CONSENT_VERSION = '1.0'` em constante no código) e uma linha em `audit_logs` com ação `lead_cadastro`.
  3. Não gravar o termo sem o checkbox marcado — o portal já exige, o backend deve revalidar e retornar 400 se o consentimento não vier.
- Aceite: cada cadastro novo gera 1 linha em `consents` e 1 em `audit_logs`; sem consentimento, `sync.php` retorna 400 e não cria lead.

### 8.6 — CORS em `sync.php`
- Arquivo: `api/v1/sync.php`.
- Passos:
  1. Remover `header('Access-Control-Allow-Origin: *')`.
  2. Ler `ALLOWED_ORIGINS` do ambiente, comparar com `Origin` da requisição e só refletir a origem se ela estiver na lista. Sem `Origin` (caso do `fetch` do portal no MikroTik), não bloquear por CORS, mas manter a autenticação por `X-Auth-Token`.
  3. Manter `Access-Control-Allow-Methods: POST, OPTIONS` e `Allow-Headers: Content-Type, X-Auth-Token`.
- Aceite: requisição de origem fora da lista não recebe `Allow-Origin`; requisição com token válido do portal continua funcionando.

### 8.7 — Remover CDN de `admin/index.php`
- Arquivo: `admin/index.php`.
- Passos:
  1. Remover o `<link>` para `cdn.jsdelivr.net/npm/bootstrap-icons`.
  2. Substituir os ícones usados por SVG inline local ou por texto, sem adicionar outro CDN.
  3. Verificar que `hotspot/` continua sem nenhum CDN externo.
- Aceite: `grep -R "cdn.jsdelivr\|cdn.jsdelivr\|unpkg\|cdnjs" admin/ hotspot/ api/` não retorna nada.

### 8.8 — Domínio: NÃO trocar — corrigido em 2026-12-08
- O domínio comprado é `megatecnologias.com`, sem `.br`. O código da v1 já usa `api.megatecnologias.com` e `painel.megatecnologias.com`, portanto está correto.
- Arquivos: nenhum para trocar. Apenas verificar.
- Passos:
  1. Confirmar que `api.megatecnologias.com` e `painel.megatecnologias.com` estão consistentes em código e docs.
  2. Centralizar a base da API em uma constante/config quando possível, para o próximo ajuste ser em um só lugar.
- Aceite: `grep -R "megatecnologias.com.br" --include="*.php" --include="*.html" --include="*.md" .` não retorna nada fora do histórico do Git.

## 5. Fase 1 — Alinhamento ao modelo (depois da Fase 0)

### 8.9 — Cadastro: Instagram, data de nascimento, gênero
- Arquivos: `sql/migrations/010_*.sql`, `sql/schema.sql`, `hotspot/login.html`, `api/v1/sync.php`, `api/v1/leads.php`, `api/v1/export.php`, `admin/index.php`, `api/v1/gerar_pacote.php` (se o bloco de config precisar refletir os campos).
- Passos:
  1. Migration: em `leads`, adicionar `instagram VARCHAR(100)`, `data_nascimento DATE`, `genero VARCHAR(20)`.
  2. Em `login.html`: adicionar os 3 campos na aba Primeiro Acesso, com validação — Instagram sem `@` inicial e sem espaços, nascimento como data válida e idade mínima definida no plano (sugerir 13 anos e registrar a decisão), gênero como lista fechada (`feminino`, `masculino`, `outro`, `prefiro_nao_informar`).
  3. Em `sync.php`: aceitar, validar e gravar os 3 campos no UPSERT. Instagram, nascimento e gênero são obrigatórios no modelo travado — se o Emanuel decidir depois que algum vira opcional, registrar a mudança na SPEC antes de mudar o código.
  4. Em `leads.php` e `export.php`: incluir as novas colunas no retorno/CSV.
  5. Em `admin/index.php`: exibir as novas colunas na tabela e no filtro de busca (nome, CPF mascarado, WhatsApp, Instagram).
- Aceite: cadastro novo com os 3 campos aparece completo no painel e no CSV; cadastro sem um deles retorna 400 com mensagem clara.

### 8.10 — Criar `locations` (unidades independentes)
- Arquivos: `sql/migrations/011_*.sql`, `sql/schema.sql`, `superadmin/novo.php`, `superadmin/editar.php`, `superadmin/index.php`, `api/v1/estabelecimento_create.php`, `api/v1/estabelecimento_update.php`, `api/v1/gerar_pacote.php`.
- Tabela `locations`: `id`, `estabelecimento_id` (FK), `nome VARCHAR(255)`, `tipo ENUM('restaurante','loja','academia','clinica')`, `endereco VARCHAR(255)`, `mikrotik_ip`, `mikrotik_port`, `mikrotik_api_user`, `mikrotik_api_pass_encrypted`, `mikrotik_profile`, `ativo TINYINT(1) DEFAULT 1`, `data_criacao TIMESTAMP`.
- Passos:
  1. Criar a tabela. Migrar os dados atuais: para cada `estabelecimento` existente, criar 1 `location` com nome = nome do estabelecimento, tipo a definir com o Emanuel, e copiar os campos MikroTik do estabelecimento para a location.
  2. Adicionar `location_id` nullable em `leads` (e depois em `visits`, `consents`).
  3. Em `sync.php` e `pending_users.php`: resolver o local pelo token. Decisão recomendada (documentar se mudar): o `cliente_token` passa a poder ser por local — o superadmin gera um token por location, mantendo o token do estabelecimento como fallback para locations antigas sem token próprio.
  4. No superadmin: permitir criar/editar/listar locations dentro do estabelecimento, gerar pacote por location (não só por estabelecimento).
  5. Manter compatibilidade: leads antigos sem `location_id` continuam visíveis no painel do estabelecimento.
- Aceite: um estabelecimento com 2 locations tem portais, tokens e leads separados por local; o painel do estabelecimento vê os dois, sem misturar.

### 8.11 — Criar `visits` (frequência de retorno)
- Arquivos: `sql/migrations/012_*.sql`, `sql/schema.sql`, `api/v1/visit.php` (criar), `api/v1/leads.php`, `admin/index.php`, `hotspot/alogin.html` (avaliar — ver passo 3).
- Tabela `visits`: `id`, `lead_id`, `estabelecimento_id`, `location_id`, `mac_address VARCHAR(17)`, `ip_address VARCHAR(45)`, `started_at TIMESTAMP`, `ended_at TIMESTAMP NULL`, `duration_seconds INT NULL`, `bytes BIGINT NULL`, `source ENUM('first','return','recadastro')`.
- Passos:
  1. Criar a tabela e o endpoint `POST /api/v1/visit.php` (auth por `X-Auth-Token` do local, body com `lead_id` ou `cpf_hash`, `mac`, `ip`, `source`).
  2. Registrar uma visita em `sync.php` no primeiro cadastro com `source='first'`.
  3. Para retorno: avaliar e documentar a forma escolhida — opção recomendada é chamar `visit.php` a partir de `alogin.html` / `status.html` quando o MikroTik confirma o login, com `source='return'`. Se essa chamada não for viável no Hotspot, registrar a visita no próximo `sync.php` / `pending_users.php` quando o usuário já existir e documentar a limitação.
  4. Em `leads.php` e `admin/index.php`: trocar as métricas de "cadastros hoje / 7 dias / mês" por "visitas hoje / novos hoje / recorrentes hoje", e mostrar por lead: total de visitas, última visita e frequência nos últimos 30/60 dias.
- Aceite: um mesmo lead que conecta 3 vezes gera 1 lead e 3 linhas em `visits`; o painel mostra "veio X vezes" corretamente.

### 8.12 — Recadastro / revalidação após 6 meses
- Arquivos: `api/v1/sync.php`, `api/v1/leads.php`, `hotspot/login.html`.
- Passos:
  1. Em `sync.php` e `leads.php`: calcular `needs_revalidation = 1` quando `data_atualizacao` tem mais de 6 meses.
  2. No portal: no retorno, se `needs_revalidation` for verdadeiro, abrir a aba de atualização com os campos já preenchidos e pedir confirmação/correção antes de liberar. Registrar a visita com `source='recadastro'` e atualizar `data_atualizacao`.
  3. Documentar que o prazo de 6 meses casa com a guarda de logs do Marco Civil.
- Aceite: lead com mais de 6 meses sem atualizar vê a tela de confirmação na próxima conexão; após confirmar, `data_atualizacao` renova e o histórico de visitas é preservado.

### 8.13 — Corrigir a corrida de 15 segundos no `login.html`
- Arquivos: `hotspot/login.html`, `api/v1/sync_status.php` (criar).
- Passos:
  1. Remover o `setInterval` fixo de 15 segundos que ignora a resposta da API.
  2. Criar `GET /api/v1/sync_status.php?cpf_hash=...` com auth por `X-Auth-Token`, retornando `{"status":"pending"|"synced"|"error"}` a partir de `leads.mikrotik_sync_status`.
  3. No `login.html`: após o POST em `sync.php`, fazer polling em `sync_status.php` a cada 3 segundos, por até 35 segundos. Quando voltar `synced`, submeter o form ao MikroTik. Se voltar `error` ou expirar o tempo, mostrar mensagem clara ("Ainda estamos liberando seu acesso, toque em Tentar novamente") com botão de retry — nunca travar a tela.
  4. Manter o fallback: se o push direto já tiver criado o usuário, o status já vem `synced` e o login é imediato.
- Aceite: em CGNAT, o primeiro login funciona após o pull (até 30s + polling) sem erro; em IP público, continua imediato.

### 8.14 — Retorno automático por MAC/cookie (mínimo viável)
- Arquivos: `hotspot/login.html`, `api/v1/sync.php` (se precisar de endpoint de checagem).
- Passos:
  1. No retorno, se o MAC já estiver vinculado a um lead daquele local e o cookie do Hotspot ainda for válido, liberar sem pedir CPF + senha novamente.
  2. Documentar a limitação no código e na SPEC: iOS/Android usam MAC aleatório, então o retorno automático pode falhar e o login manual (CPF + 4 últimos do WhatsApp) continua como fallback.
  3. Não guardar MAC como único identificador — o vínculo principal continua sendo o lead (CPF hash).
- Aceite: mesmo celular, segunda conexão no mesmo dia, libera sem digitar senha quando o MAC não mudou; quando muda, pede login manual e funciona.

### 8.15 — Consolidar migrations
- Arquivos: `sql/migrations/` (criar pasta), `sql/schema.sql`, `sql/migrations.sql` (marcar como legado, não apagar sem explicar).
- Passos:
  1. Criar `sql/migrations/001_schema_inicial.sql` até `012_*.sql` cobrindo: schema atual, Sprint 7, e as migrations 008 a 012 desta sprint, em ordem.
  2. Atualizar `sql/schema.sql` para refletir o estado final após a Sprint 8.
  3. Documentar em `sql/migrations/README.md` a ordem de execução e o comando para aplicar em um banco novo e em um banco existente.
- Aceite: banco novo criado só com `schema.sql` tem as mesmas tabelas que um banco antigo migrado com `001` a `012`.

## 6. Arquivos que precisam de alteração na SPEC e nos docs

Atualizar antes ou junto do código, nesta ordem:

1. **`SPEC.md` → versão 1.1 — Sprint 8.** Mudar: cadastro (adicionar Instagram, nascimento, gênero), tabelas (adicionar `locations`, `visits`, `consents`, `audit_logs`; atualizar `leads` e `estabelecimentos`), contratos de API (adicionar `visit.php` e `sync_status.php`; atualizar `sync.php` e `leads.php`), fluxo de login (polling no lugar dos 15s), seção de segurança (criptografia, CORS, sem segredo no código), e domínio `.com.br`. Manter a seção 4.1/4.2 com usuário/senha da v1 (CPF + 4 últimos do WhatsApp) — não trocar.
2. **`TASKS.md`:** adicionar Sprint 8 com as tarefas 8.1 a 8.15, cada uma com checkbox, e marcar conforme forem concluídas. Manter as Sprints 1 a 7 como concluídas.
3. **`docs/arquitetura_e_fluxo.md`:** incluir `locations` e `visits` no diagrama e o polling de `sync_status.php`.
4. **`docs/banco_de_dados.md`:** documentar as novas tabelas e as colunas criptografadas/mascaradas.
5. **`docs/deploy-hostinger.md`:** variáveis de ambiente, chave de criptografia, e o passo de backup antes das migrations.
6. **`docs/deploy-mikrotik.md`:** se o passo de pull mudar por causa do polling, atualizar o Passo 9.
7. **`CLAUDE.md`:** se alguma regra de codificação mudar (ex.: helper de criptografia obrigatório), atualizar.

Não precisa pedir arquivo nenhum ao Emanuel para isso — os arquivos já foram lidos a partir do repositório. Se algum arquivo estiver diferente na cópia dele no Antigravity, o executor deve avisar antes de sobrescrever.

## 7. Verificação obrigatória (o executor roda no Antigravity, antes do commit)

Rodar nesta ordem, e só commitar se tudo passar:

```bash
php -l config/db.php config/crypto.php api/v1/sync.php api/v1/pending_users.php api/v1/confirm_sync.php api/v1/leads.php api/v1/export.php api/v1/visit.php api/v1/sync_status.php api/v1/router.php api/v1/gerar_pacote.php
grep -R "Access-Control-Allow-Origin: \*" api/ || echo "OK sem CORS *"
grep -R "cdn.jsdelivr\|unpkg\|cdnjs" admin/ hotspot/ api/ || echo "OK sem CDN"
grep -R "megatecnologias.com.br" --include="*.php" --include="*.html" --include="*.md" . || echo "OK dominio megatecnologias.com, sem .br"
grep -R "u237873674" --include="*.php" --include="*.md" --include="*.sql" . || echo "OK sem credencial antiga"
git status --short
git diff --stat
```

Testes funcionais mínimos (com banco de teste, nunca em produção):

1. Cadastro novo com Instagram, nascimento e gênero → lead criado, `consents` com 1 linha, visita com `source='first'`, usuário criado no MikroTik (push ou pull).
2. Cadastro sem consentimento → 400, sem lead.
3. Retorno com CPF + 4 últimos do WhatsApp → login libera; segunda visita registrada.
4. Lead com `data_atualizacao` > 6 meses → tela de revalidação aparece.
5. Simular CGNAT (sem IP público no MikroTik) → lead fica `pending`, scheduler cria em até 30s, polling no portal aguarda e libera sem erro.
6. Painel: CPF aparece mascarado; CSV exporta mascarado; busca por Instagram funciona.
7. Estabelecimento com 2 locations → leads e portais separados.

## 8. O que fica fora desta Sprint 8

- Planos, assinaturas, cobrança e limites de leads.
- Campanhas de WhatsApp, segmentos, automações (aniversário, sumido há 30 dias).
- Promoção do dia e passo "seguir no Instagram".
- PWA do painel.
- Login social, SMS, e-mail marketing, hotspot pago/voucher.
- Exportação de audiência para Meta Ads.

Esses itens ficam para a próxima sprint, após a Sprint 8 ser validada em um cliente piloto.

## 9. Riscos e pendências para o Emanuel decidir

1. **Preços dos planos** — ainda não definidos; sem isso não dá para implementar cobrança.
2. **Tempo/velocidade por tipo de estabelecimento** — definir para restaurante, loja, academia e clínica (ex.: restaurante 2h, academia o dia todo?).
3. **Provedor da API oficial do WhatsApp Business** — define custo por mensagem; não é desta sprint, mas trava a próxima.
4. **Visitante sem Instagram** — bloquear ou permitir pular? Recomendação no plano: permitir pular e registrar `instagram = null`, para não perder o lead.
5. **Primeiro cliente piloto** — qual estabelecimento testa primeiro a Sprint 8.
6. **Idade mínima no cadastro** — sugerido 13 anos no item 8.9; confirmar.
7. **Token por location vs. por estabelecimento** — decisão recomendada no item 8.10 é token por location com fallback; confirmar antes de codar 8.10.

## 10. Entrega esperada do executor (Antigravity)

- Branch `sprint-8-seguranca-alinhamento` com todos os arquivos da §4 e §5.
- Migrations em `sql/migrations/` + `sql/schema.sql` atualizado.
- `SPEC.md` 1.1 + `TASKS.md` com Sprint 8 marcada.
- Relatório curto no commit / PR descrevendo: arquivos alterados, decisões tomadas nos itens 8.10 e 8.11, e o resultado da verificação da §7.
- Nenhum segredo real no commit. Se algum segredo for encontrado no diff, abortar o push e avisar o Emanuel.
