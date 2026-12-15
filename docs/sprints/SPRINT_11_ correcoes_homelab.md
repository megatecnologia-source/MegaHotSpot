# MegaHotSpot — Plano de correções após teste no homelab (2026-12-15)

> Para executar no Antigravity. Muse não cria nem altera código do MegaHotSpot:
> este documento é o plano detalhado. Commit/push/merge são do Emanuel/Antigravity.
> Nenhum segredo neste arquivo: nada de token, senha, CPF ou WhatsApp reais.

## Contexto confirmado em campo (RB760iGS, RouterOS 7.23.1, CGNAT, pull)

- Deploy automático no ar; health da API OK; portal em `flash/hotspot/login.html`.
- Rede do hotspot `172.16.0.0/24`, gateway `172.16.0.1`, AP Tenda N300 na ether3,
  perfil `hotspot-guest` 15M/15M, sessão 2h.
- Walled Garden pré-login só liberou depois de corrigir o loop de DNS do MikroTik
  (o assistente tinha colocado `172.16.0.1`, ele mesmo, como primeiro DNS).
  Com DNS externo (AdGuard) + `allow-remote-requests=yes`, `curl` pré-login para
  o health retornou 200.
- Cadastro salvou ("Cadastro salvo!") só depois de acrescentar temporariamente
  `http://172.16.0.1` em `ALLOWED_ORIGINS` no `.megahotspot.env` (workaround).
- Script `mega-hotspot-sync` + scheduler de 30s estão rodando e criando usuário.
- Loop final: lead de teste com CPF começando com zero nunca sai de `pending`;
  o usuário criado no MikroTik ficou com 10 dígitos (zero inicial perdido) e o
  script recria/atualiza o mesmo usuário a cada 30s.
- Atualização ~18:10: confirmação manual via `confirm_sync.php` com o username
  completo de 11 dígitos retornou `updated:1`; painel zerou "Pendentes de Sync",
  lead ficou com badge SYNC (1 lead, 2 visitas, CPF mascarado) e o scheduler
  voltou a logar só "Nenhum usuario pendente" a cada 30s. Isso prova que o
  travamento é a perda do zero antes da confirmação, não o endpoint em si.
  Pendente de campo: cadastro novo com CPF sem zero inicial liberando a
  navegação sozinho (ciclo completo sem intervenção manual).

## Regras que não mudam

- Usuário do hotspot = CPF só números (11 dígitos, **com** zero inicial quando houver);
  senha = 4 últimos dígitos do WhatsApp. Não trocar esse modelo.
- Deploy só por push na `main`, com migrations automáticas. Sem etapa manual recorrente.
- Sem login social, sem SMS/e-mail de campanha, anúncios só do estabelecimento.
- Não pedir nem registrar segredos; token da unidade de teste foi exposto em print/log
  e o cliente de teste será deletado após os testes — nunca reutilizar esse token.

---

## Correção 1 (bloqueante) — CORS dos endpoints públicos do portal

### Evidência
Console do navegador no PC da rede do hotspot: portal em `http://172.16.0.1`
chamando `POST https://api.megatecnologias.com/api/v1/sync.php`; preflight
respondia 204 **sem** `Access-Control-Allow-Origin` para essa origem; Firefox
bloqueava e a tela mostrava "Falha de comunicação com o servidor". Lead não era criado.

### Causa
Na Sprint 8 o CORS foi restringido aos domínios oficiais
(`ALLOWED_ORIGINS=https://painel...,https://api...,https://megatecnologias.com`),
mas o portal de **cada cliente** roda no IP do gateway do MikroTik dele
(`http://10.x`, `http://172.16–31.x`, `http://192.168.x`), que muda por cliente.
Não dá para cadastrar origem por cliente no `.env`.

### O que fazer
1. Separar CORS em dois grupos:
   - **Endpoints públicos do portal** (os chamados pelo `login.html` pré-login:
     cadastro/sync, polling de status e retorno/login — confirmar a lista real
     lendo o portal e a API, não assumir): aceitar origem que seja
     `http://` + IP privado (10.0.0.0/8, 172.16.0.0/12, 192.168.0.0/16),
     refletindo a origem recebida em `Access-Control-Allow-Origin`
     (nunca `*` junto com credenciais), com `Vary: Origin`,
     `Access-Control-Allow-Methods` e `Access-Control-Allow-Headers: Content-Type`
     (e os headers que o portal realmente usa), preflight `OPTIONS` → 204.
     Sem `Access-Control-Allow-Credentials` nesses endpoints, salvo prova de necessidade.
   - **Painel/superadmin e endpoints autenticados**: manter restrição a
     `ALLOWED_ORIGINS` como está. Não afrouxar.
2. Não depender de `ALLOWED_ORIGINS` conter IP de gateway. Depois do deploy e
   da validação em campo, o Emanuel remove `,http://172.16.0.1` do `.env`
   (passo único dele, fora do código) e o portal tem que continuar funcionando.
3. Rate limit / validação do payload do cadastro continuam valendo — CORS
   liberado para gateway privado não é autenticação; a proteção é validação +
   token da unidade onde já existe.

### Aceitação
- `curl -i -X OPTIONS https://api.megatecnologias.com/api/v1/sync.php -H "Origin: http://172.16.0.1" -H "Access-Control-Request-Method: POST" -H "Access-Control-Request-Headers: content-type"`
  → 204 com `Access-Control-Allow-Origin: http://172.16.0.1`.
- Mesmo teste com `Origin: http://192.168.88.1` e `Origin: http://10.0.0.1` → liberado.
- `Origin: https://site-qualquer.example` em endpoint de painel → **sem** ACAO.
- Cadastro real pelo portal sem o workaround no `.env` → "Cadastro salvo!".

---

## Correção 2 (bloqueante) — CPF com zero inicial perde o zero e trava em `pending`

### Evidência
Lead de teste com CPF começando com zero: usuário criado no MikroTik com
10 dígitos; `confirm_sync.php` só aceita username com 11 dígitos
(`if (strlen($username) !== 11) continue;`), ignora a confirmação em silêncio,
lead nunca sai de `pending` e o scheduler reprocessa a cada 30s para sempre.
CPF real começando com zero quebra igual em cliente de verdade.

### O que fazer — achar onde o zero cai, não só remendar a ponta
Investigar e corrigir em **todas** as camadas, tratando CPF/username como
string de 11 dígitos do início ao fim:
1. Portal (`hotspot/login.html` e JS): nenhum `parseInt`/`Number()`/máscara que
   coma zero inicial no CPF nem no username enviado ao login do MikroTik.
2. `api/v1/sync.php`: validação/normalização preserva zero inicial; gravação
   no banco como string formatada ou só dígitos, sempre 11.
3. Banco: conferir tipo da coluna do CPF (não pode ser numérico); se houver
   registro já truncado, migration de correção com `LPAD(...,11,'0')` onde for seguro.
4. `api/v1/pending_users.php`: `username` sai no JSON **como string** de 11
   dígitos (testar o JSON bruto: `"0123..."`, não número).
5. Script RouterOS: conferir se `:deserialize ... from=json` mantém a string
   com zero inicial ao criar `/ip hotspot user` e ao montar `confirmados`
   (já vai entre aspas). Se o RouterOS converter, documentar e contornar no
   script (ex.: completar com zero à esquerda até 11 antes de criar/confirmar).
6. `api/v1/confirm_sync.php` (defesa em profundidade): normalizar username
   recebido com `str_pad($username, 11, '0', STR_PAD_LEFT)` antes de validar,
   e **não ignorar em silêncio**: retornar no JSON quantos foram confirmados e
   quantos rejeitados (sem expor CPF completo em log; mascarar).
7. Anti-loop: lead `pending` reprocessado indefinidamente é sintoma — registrar
   tentativas/último erro ou, no mínimo, log no servidor quando `confirm_sync`
   rejeitar username, para não depender de olhar log do MikroTik.

### Aceitação
- Cadastro com CPF válido começando com zero (dígito verificador correto):
  lead salvo → `pending_users.php` devolve username string de 11 dígitos →
  usuário no MikroTik com 11 dígitos → `confirm_sync` marca `synced` →
  scheduler para de reprocessar (log sem "Processando 1" repetido) →
  portal libera navegação.
- Cadastro com CPF sem zero inicial continua funcionando igual.
- Retorno/login com CPF de zero inicial + 4 últimos do WhatsApp funciona.

---

## Correção 3 — Script pull e pacote do cliente (o que faltou em campo)

### Evidência
- Pacote ZIP da unidade só traz a pasta `hotspot`: sem script pull, sem instruções.
- Script da Task 7.5 (`docs/sprints/SPRINT_7_nat_cgnat.md`) não roda como está
  no RouterOS 7.23.1: `output=user as-value keep-result=yes` →
  `failure: please use 'output' option`. O que funcionou em campo foi
  `output=user as-value` **sem** `keep-result=yes`, corpo em memória.
- Versão intermediária gravando `mega-pending.json` funcionou manual, mas o
  scheduler falhava `cannot open file: permission denied` (política de arquivo
  do dono do script/scheduler), mesmo com política `ftp`. Não usar arquivo.
- Políticas precisam incluir `write` (sem ela não cria usuário) — em campo o
  script foi salvo só com `read,test` e falhou sem mensagem clara.
- Log de criação/alteração de script no RouterOS imprime o source inteiro,
  **incluindo o token**. Instrução de suporte tem que mandar filtrar
  `/log print where topics~"script"` e nunca colar log de `system,info`.

### O que fazer
1. Atualizar o script oficial (docs + onde mais ele viver) para a forma validada:
   `/tool fetch ... output=user as-value` sem `keep-result`, sem arquivo temporário,
   políticas `read,write,test` no script **e** no scheduler, e deixar explícito
   se `dont-require-permissions` é necessário ou não no dono usado na instalação
   (em campo ficou `yes` com `ftp,read,write,test` — validar o mínimo necessário
   e documentar; não deixar `ftp` se não precisar).
2. Incluir no pacote ZIP da unidade (ou gerar no painel, junto do ZIP):
   script pull já com placeholder claro do token + instruções curtas de
   instalação (script, scheduler 30s, Walled Garden, perfil, `flash/hotspot`).
   Token real nunca vai no repositório nem em documento compartilhado.
3. Script logar o resultado da confirmação (quantos confirmados) e tratar
   "nenhum pendente" sem poluir o log de erro a cada 30s, se possível.

### Aceitação
- Instalação limpa seguindo só o pacote/instruções: script roda manual e pelo
  scheduler sem erro, cria usuário e confirma; log filtrado não expõe token.

---

## Correção 4 — Checklist de implantação (docs/deploy-mikrotik.md)

Registrar as lições de campo para o próximo cliente não repetir:
1. Portal vai em `flash/hotspot` (perfil `html-directory=flash/hotspot`);
   subir na raiz faz abrir a página padrão do MikroTik.
2. Assistente `/ip hotspot setup` sobrescreve `flash/hotspot` com padrões e
   pode apagar Walled Garden e user profile — conferir tudo depois de usá-lo.
3. DNS do MikroTik nunca apontando para ele mesmo (loop); cliente pré-login
   depende desse DNS para resolver a API. Conferir `/ip dns print` na instalação.
4. Walled Garden por `dst-host=api.megatecnologias.com` tcp/443 amarrado ao
   servidor do hotspot; regra por IP fixo é frágil (IP da hospedagem rotaciona).
5. Validar o AP antes: AP doméstico antigo (Intelbras RF301 no teste) derrubava
   o link a cada poucos segundos com o Hotspot Server ativo; com Tenda N300 estabilizou.
6. Em CGNAT, botão "Testar MikroTik" falha por desenho — o caminho é o pull.
7. Teste de aceitação pré-login: aparelho sem login, dados móveis desligados,
   abrir `https://api.megatecnologias.com/api/v1/health` → `{"status":"ok"}`.

---

## Correção 5 — Apagar/gerenciar lead no painel (gap visto em campo)

### Evidência
No painel do estabelecimento, o lead de teste travado em PENDENTE só tinha ação
de WhatsApp — não há botão de apagar lead. Para parar o loop foi preciso chamar
`confirm_sync.php` manualmente com token, o que nenhum cliente/operador deveria
precisar fazer. Lead de teste, cadastro errado ou pedido de exclusão (LGPD)
precisam de caminho no painel.

### O que fazer
1. Ação de excluir lead no painel (e/ou superadmin) com confirmação, respeitando
   o escopo do estabelecimento/unidade e registrando em `audit_logs` quem excluiu
   (sem gravar CPF completo no log).
2. Definir o efeito colateral: excluir lead `pending` tira ele da fila do pull;
   excluir lead já sincronizado deve, no mínimo, registrar que o usuário pode
   continuar existindo no MikroTik até expirar/remover — idealmente enfileirar
   remoção no próximo ciclo pull, se o desenho atual permitir sem complicar.
3. Não expor token nem exigir chamada manual de API para operação rotineira.

### Aceitação
- Criar lead de teste `pending`, excluir pelo painel, scheduler para de
  processá-lo no ciclo seguinte e o card de pendentes zera.
- Exclusão fica auditada e não vaza CPF completo em log/tela.

---

## Ordem sugerida e entrega

1. Correção 2 (CPF zero) e Correção 1 (CORS) — são as que quebram cliente real.
2. Correção 3 (script/pacote), Correção 4 (checklist) e Correção 5 (apagar lead).
3. Testes em desenvolvimento primeiro; só commitar com certeza; push na `main`
   dispara o deploy automático (migrations incluídas, se houver).
4. Relatório curto da sprint: o que mudou, testes feitos (incl. CPF com zero e
   preflight com origem de gateway), e o que o Emanuel precisa fazer em campo
   (remover workaround do `.env`, deletar cliente de teste, retestar cadastro).

## Fora de escopo agora
Preços de planos, provedor de WhatsApp, Instagram obrigatório/opcional e demais
decisões de produto já registradas — não mexer sem decisão do Emanuel.

---

## Adendo 2026-12-15 ~18:25 — teste completo aprovado + duas alterações pedidas

Teste de campo fechado: cadastro novo com CPF sem zero inicial sincronizou
sozinho pelo scheduler, usuário ficou ativo no hotspot1 com fila 15M/15M e
navegou. Ciclo completo validado no homelab.

### Alteração A — Redirecionamento pós-login por unidade

- Novo campo na unidade (location): URL de redirecionamento pós-login,
  editável no superadmin e/ou painel do estabelecimento.
- Casos de uso: Instagram da loja, landing page de promoção, cardápio digital.
- Campo vazio = comportamento atual (libera direto, sem redirecionar).
- A API devolve a URL ao portal na resposta do cadastro/status; o portal só
  redireciona depois de confirmar que o acesso foi liberado (sync concluído
  e login no MikroTik feito), nunca antes.
- Validar URL: somente http/https, rejeitar javascript:/data: e afins.
- Testar no navegador cativo do iPhone e do Android: o redirecionamento pode
  abrir dentro da janela do portal; garantir que não trava a liberação.
- Critério de aceitação: unidade com URL configurada redireciona o cliente
  para ela após liberar; unidade sem URL libera direto; URL inválida é
  rejeitada no cadastro com mensagem clara.

### Alteração B — Usuário do hotspot = primeiro nome + 4 últimos do WhatsApp

Decisão do Emanuel em 2026-12-15, substituindo a regra anterior
(usuário = CPF só números) registrada acima:

- Username no MikroTik: primeiro nome normalizado (minúsculas, sem acento,
  só letras) + 4 últimos dígitos do WhatsApp. Ex.: `emanuel4737`.
- Colisão (mesmo nome + mesmos 4 dígitos em pessoas diferentes na mesma
  unidade): acrescentar sufixo numérico sequencial até ficar único na unidade.
- O CPF continua sendo coletado e guardado como identificador do lead no
  banco/painel; só deixa de ser o username do hotspot.
- Atualizar todas as camadas juntas: geração do username no cadastro,
  `pending_users.php`, `confirm_sync.php` (confirmar pelo username novo, sem
  assumir 11 dígitos), login de retorno no portal e script pull (se houver
  qualquer validação de formato).
- Atenção de segurança a decidir na implementação: se a senha continuar
  sendo os 4 últimos do WhatsApp, ela fica visível no próprio username.
  Avaliar trocar a senha para outro dado que o cliente saiba (ex.: 4 últimos
  do CPF) ou aceitar o risco por ser Wi-Fi de visitante com shared-users=1.
- Critério de aceitação: novo cadastro cria usuário `nome+4digitos` no
  MikroTik, confirma sync sem loop, login de retorno funciona, dois clientes
  com mesmo primeiro nome coexistem e CPF com zero inicial não trava mais
  (o username não depende mais do CPF).

---

## Decisões finais do Emanuel (2026-12-15 ~18:27) — valem sobre o texto acima

1. **Senha continua como está**: 4 últimos dígitos do WhatsApp, mesmo ficando
   visível no username novo. Não trocar, não propor de novo.
2. **Username novo substitui o CPF** (Alteração B). Consequência para a
   Correção 2: ela continua valendo para o CPF como dado do lead (string de
   11 dígitos, zero inicial preservado no banco/painel/validação), mas o
   username do hotspot e o `confirm_sync` não dependem mais do CPF. Não
   implementar as duas coisas como se fossem independentes: desenhar uma vez,
   com username `nome+4digitos` de ponta a ponta.
3. **Redirecionamento pós-login por unidade** (Alteração A) entra nesta sprint.

## Rédeas para o agente executor — ler antes de tocar em qualquer arquivo

1. **Escopo fechado**: somente Correções 1, 3, 4, 5 e Alterações A e B deste
   documento, com a Correção 2 ajustada pela decisão 2 acima. Nada fora disso.
   Sem refatoração oportunista, sem trocar stack, sem renomear o que funciona.
2. **Antes de codar**: ler a SPEC atual, este plano inteiro e os arquivos reais
   envolvidos (portal, `sync.php`, `pending_users.php`, `confirm_sync.php`,
   painel, superadmin, migrations). Se algo neste plano contradisser o código
   real, parar e reportar a contradição com arquivo/linha — não inventar
   endpoint, coluna ou comportamento para "fazer caber".
3. **Não alucinar**: nenhum nome de arquivo, rota, coluna, variável de ambiente
   ou campo que não exista no repositório pode ser assumido. Campo novo
   (URL de redirecionamento, username persistido se necessário) entra via
   migration automática no padrão das migrations existentes.
4. **Regras travadas**: senha = 4 últimos do WhatsApp; username =
   primeiro nome normalizado + 4 últimos do WhatsApp (sufixo em colisão);
   sem login social; sem SMS/e-mail de campanha; anúncios só do
   estabelecimento; deploy só por push na `main` com migrations automáticas;
   nenhum segredo em código, doc, log ou commit.
5. **Segurança não afrouxa**: CORS liberado só para origem de gateway privado
   nos endpoints públicos do portal; painel/superadmin seguem restritos a
   `ALLOWED_ORIGINS`. URL de redirecionamento só http/https validada.
   CPF mascarado em tela/log como já está.
6. **Compatibilidade**: lead/usuário antigo já sincronizado não pode quebrar o
   painel nem travar o pull. Se a troca de username exigir migração de dados,
   ela roda sozinha no deploy e é idempotente.
7. **Testes obrigatórios antes de commitar** (desenvolvimento primeiro):
   preflight CORS com origem `172.16.0.1`, `192.168.88.1`, `10.0.0.1` e origem
   pública negada no painel; cadastro com CPF de zero inicial; dois clientes
   com mesmo primeiro nome; colisão nome+4dígitos; login de retorno;
   redirecionamento com URL válida, vazia e inválida; excluir lead pending;
   script pull manual e via scheduler sem erro e sem arquivo temporário.
8. **Entrega**: relatório curto ao final com (a) arquivos alterados e por quê,
   (b) testes executados e resultado, (c) o que o Emanuel precisa fazer em
   campo, (d) qualquer desvio deste plano e o motivo. Sem relatório, não está pronto.
9. **Se travar**: reportar o bloqueio exato (arquivo, erro, o que já tentou)
   em vez de contornar com gambiarra silenciosa.

## Prompt pronto para colar no Antigravity

```text
Execute o plano em megahotspot-plano-correcoes-homelab-2026-12-15.md na ordem:
Correção 1 (CORS), Alteração B (username nome+4 últimos do WhatsApp, senha
inalterada) junto com a Correção 2 ajustada, Alteração A (redirecionamento
pós-login por unidade), Correções 3, 4 e 5. Leia a SPEC e os arquivos reais
antes de codar. Escopo fechado: nada fora do plano, sem refatoração
oportunista, sem inventar endpoint/coluna/rota que não exista no repositório.
Se o plano contradisser o código real, pare e reporte com arquivo/linha.
Teste em desenvolvimento todos os critérios de aceitação do plano antes de
commitar. Deploy só por push na main, migrations automáticas. Nenhum segredo
em código, doc ou log. Entregue relatório curto: arquivos alterados, testes e
resultado, passos de campo para o Emanuel e qualquer desvio do plano.
```
