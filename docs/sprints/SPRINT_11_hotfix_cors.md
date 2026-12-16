# Sprint 11 — Hotfix: CORS do portal em produção

## 1. Sintoma

Em produção (`https://api.megatecnologias.com`), o preflight `OPTIONS` de
`sync.php`, `sync_status.php`, `visit.php` e `mac_check.php` respondia `204` **sem**
`Access-Control-Allow-Origin` para os gateways MikroTik privados:

- `http://172.16.0.1`
- `http://192.168.88.1`
- `http://10.0.0.1`

A origem oficial `https://painel.megatecnologias.com` continuava recebendo
`Access-Control-Allow-Origin`. Resultado no portal: `Falha de comunicação com o servidor`
e cadastro bloqueado. Os testes locais passavam.

## 2. Diagnóstico (evidência coletada em 16/12/2026)

A resposta de produção foi reproduzida com `curl -X OPTIONS`:

- origem privada: `204`, `Access-Control-Allow-Methods`/`Allow-Headers` presentes,
  **sem** `Access-Control-Allow-Origin` e **sem** `Vary: Origin`;
- origem do painel: `204` com `Access-Control-Allow-Origin` e `Vary: Origin`.

Isso é exatamente o comportamento da função `apply_cors_headers()` da Sprint 10
(commit `706e536`), e **não** o da Sprint 11 (`apply_portal_cors_headers()` em `1e40eb7`).

Sinais que confirmaram qual código está no ar:

| Verificação | Produção | `origin/main` (`6176b2c`, árvore = `706e536`) | Sprint 11 (`1e40eb7`) |
|---|---|---|---|
| `GET /api/v1/health.php` | `200 {"status":"ok"}` | existe, responde `{"status":"ok"}` | existe |
| `GET /api/v1/lead_delete.php` | `404` (página padrão da Hostinger) | arquivo não existe | existe |
| `GET /api/v1/location_create.php` | `401` JSON | existe | existe |
| CORS de IP privado | sem `ACAO` | `apply_cors_headers` | `apply_portal_cors_headers` |

Estado do repositório no momento do diagnóstico (após `git fetch`):

```text
origin/main                  6176b2c  Merge PR #1 (deploy-automatico @ 706e536) = Sprint 10
origin/deploy-automatico     706e536  Sprint 10
deploy-automatico (local)    1e40eb7  Sprint 11 — nunca enviado ao remoto
```

`git diff 706e536 origin/main` é vazio: a árvore da `main` era exatamente a Sprint 10,
igual ao que produção servia.

### Causa raiz

**O commit da Sprint 11 (`1e40eb7`) nunca foi publicado.** Ele existia apenas no
repositório local, à frente tanto de `origin/deploy-automatico` (`706e536`) quanto de
`origin/main` (`6176b2c`, que incorporou a Sprint 10 pelo PR #1). A produção estava
rodando corretamente a `main` (Sprint 10), cuja função `apply_cors_headers()` só reflete
origens listadas em `ALLOWED_ORIGINS`.

Como os testes locais rodam contra a árvore de trabalho (que já contém o commit da
Sprint 11), eles passavam — o teste não conseguia detectar que o código testado nunca
chegou ao servidor.

Não havia bug de regex/ordem de headers, cache/opcache, carregamento de ambiente nem
branch errada no hPanel: o código da Sprint 11 simplesmente nunca saiu da máquina de
desenvolvimento.

## 3. Correção

### 3.1 Publicação (ação de deploy — aprovada)

Enviar `deploy-automatico` para `origin/deploy-automatico` (fast-forward de `706e536`
para o commit do hotfix) e integrar na `main` (`merge` de `deploy-automatico` em cima do
merge do PR #1) + push. O deploy runner aplicará a migration `014` pendente (com backup
automático). Verificação pós-deploy: `bash scripts/verificar_producao.sh` deve sair com
código 0.

### 3.2 Detecção de deploy parado/branch errada

- `api/v1/health.php`: passa a devolver
  `{"status":"ok","build":"<12 primeiros hex do SHA-256 de config/app.php>"}`.
  O hash é lido direto do disco (sem opcache) e não expõe caminho, versão ou segredo.
- `.github/workflows/deploy-check.yml`: agora faz checkout do commit enviado, calcula o
  mesmo `build` de `config/app.php` e só considera o health ok quando o build vivo é
  igual ao do commit. Depois verifica o preflight CORS real dos quatro endpoints do
  portal para `http://172.16.0.1`, `http://192.168.88.1` e `http://10.0.0.1`, exige
  `Vary: Origin` e confirma que origem pública continua negada. Se o deploy não publicou
  o commit, o Actions falha informando `build` vivo x esperado e a branch do hPanel.
- `scripts/verificar_producao.sh` (novo): verificação manual de produção equivalente
  (health + build + preflight CORS + negação de origem pública).

### 3.3 Teste de regressão reproduzindo produção

- `tests/sprint11_cors_deploy_test.php` (novo): sobe o servidor embutido do PHP com
  `ALLOWED_ORIGINS=https://painel.megatecnologias.com,https://megatecnologias.com`
  (sem IP privado, como em produção) e um arquivo de ambiente isolado; não precisa de
  banco porque o preflight responde `204` antes de qualquer query. Valida:
  - garantia estática de que os quatro endpoints usam `apply_portal_cors_headers()` e
    não `apply_cors_headers()`;
  - `health.php` publica `build` calculado de `config/app.php`;
  - `204` + `Access-Control-Allow-Origin` igual à origem + `Vary: Origin` + sem `*`/sem
    credenciais para as três origens privadas (e com porta) nos quatro endpoints;
  - origem oficial do painel continua liberada;
  - origens públicas, `https` em IP privado, faixa vizinha (`172.15.0.1`) e sufixo
    malicioso (`172.16.0.1.evil.example`) continuam negadas;
  - requisição sem `Origin` não recebe `ACAO`.
- `scripts/verificar_pre_deploy.sh`: executa o novo teste antes do deploy.

### 3.4 Documentação

- `docs/deploy-automatico.md` e `docs/deploy-hostinger.md`: contrato da branch `main`,
  sintoma do CORS privado, uso do `build` do health e do `scripts/verificar_producao.sh`.
- `SPEC.md`: contrato do health e do deploy-check atualizados.

## 4. Testes executados

| Teste | Resultado |
|---|---|
| `php tests/sprint11_cors_deploy_test.php` (código atual) | **141 passed, 0 failed** |
| `TEST_DOCROOT=<checkout 706e536> php tests/sprint11_cors_deploy_test.php` (código que está em produção) | **97 passed, 44 failed** — reproduz exatamente a falha de `ACAO`/`Vary` nos quatro endpoints |
| `php tests/sprint11_unit_tests.php` | **73 passed, 0 failed** |
| `php tests/sprint8_unit_tests.php` | **34 passed, 0 failed** |
| `bash scripts/verificar_pre_deploy.sh` | **tudo OK** (inclui lint PHP e o novo teste) |
| `bash scripts/verificar_producao.sh` (antes do deploy) | **14 falhas** — confirma health sem `build`, CORS privado ausente e deploy defasado |
| `php tests/sprint11_integration_tests.php` | não reexecutado neste hotfix (os endpoints CORS não foram alterados; suíte já passou 145/145 na Sprint 11). Rodar em Docker após o deploy se desejado. |

## 5. Checklist operacional

1. [ ] Aprovar a publicação (push em `main` e `deploy-automatico`).
2. [ ] Conferir hPanel → Git: branch `main`, diretório `public_html/`.
3. [ ] Backup/export do banco antes do deploy (migration `014` pendente; o runner também
       gera backup automático).
4. [ ] Após o deploy, `bash scripts/verificar_producao.sh` → 0 falhas.
5. [ ] Confirmar `Access-Control-Allow-Origin` para `http://172.16.0.1` no preflight e
       cadastro pelo portal do MikroTik sem incluir IP privado em `ALLOWED_ORIGINS`.
