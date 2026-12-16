#!/bin/bash
# =============================================================================
# MegaHotSpot — verificação de produção (hotfix de CORS da Sprint 11)
#
# Confere de fora, sem tocar no banco:
#   1. /api/v1/health responde ok e com o MESMO build do commit local
#      (detecta produção rodando código antigo / branch de deploy errada);
#   2. preflight OPTIONS dos endpoints do portal reflete a origem do gateway
#      MikroTik (http://172.16.0.1, http://192.168.88.1, http://10.0.0.1);
#   3. origem pública continua negada (sem Access-Control-Allow-Origin).
#
# Uso:
#   bash scripts/verificar_producao.sh
#   API_BASE=https://api.megatecnologias.com bash scripts/verificar_producao.sh
#   SKIP_BUILD=1 bash scripts/verificar_producao.sh   # se o checkout local não é o publicado
#
# Sai com código 1 se qualquer verificação falhar.
# =============================================================================

set -u
cd "$(dirname "$0")/.." || exit 1

API_BASE="${API_BASE:-https://api.megatecnologias.com}"
API_BASE="${API_BASE%/}"
PANEL_ORIGIN="${PANEL_ORIGIN:-https://painel.megatecnologias.com}"

FALHAS=0
ok()    { echo "[OK]    $1"; }
falha() { echo "[FALHA] $1"; FALHAS=$((FALHAS + 1)); }

# Header de resposta (último valor) para um preflight OPTIONS
header_for() {
    local url="$1" origin="$2" method="$3" wanted="$4"
    curl -sS -D - -o /dev/null -X OPTIONS "$url" \
        -H "Origin: $origin" \
        -H "Access-Control-Request-Method: $method" \
        -H "Access-Control-Request-Headers: content-type,x-auth-token" \
        --max-time 20 2>/dev/null \
        | tr -d '\r' \
        | awk -F': ' -v wanted="$wanted" 'tolower($1)==wanted{print $2}' \
        | tail -n1
}

echo "=== Verificação de produção: $API_BASE ==="
echo

# -----------------------------------------------------------------------------
# 1. Health + build implantado
# -----------------------------------------------------------------------------
HEALTH_JSON=$(mktemp)
HEALTH_CODE=$(curl -sS -o "$HEALTH_JSON" -w '%{http_code}' --max-time 20 "$API_BASE/api/v1/health" 2>/dev/null || echo "000")
HEALTH_BODY=$(cat "$HEALTH_JSON" 2>/dev/null || true)
rm -f "$HEALTH_JSON"
LIVE_BUILD=$(printf '%s' "$HEALTH_BODY" | sed -n 's/.*"build"[[:space:]]*:[[:space:]]*"\([a-f0-9]*\)".*/\1/p')

if [ "$HEALTH_CODE" = "200" ] && printf '%s' "$HEALTH_BODY" | grep -q '"status":"ok"'; then
    ok "health HTTP 200: $HEALTH_BODY"
else
    falha "health HTTP $HEALTH_CODE: ${HEALTH_BODY:-<sem corpo>}"
fi

if [ "${SKIP_BUILD:-0}" = "1" ]; then
    echo "[SKIP]  comparação de build desativada (SKIP_BUILD=1); build vivo: ${LIVE_BUILD:-<ausente>}"
else
    EXPECTED_BUILD=$(sha256sum config/app.php | cut -c1-12)
    if [ "$LIVE_BUILD" = "$EXPECTED_BUILD" ]; then
        ok "build publicado confere com este checkout ($EXPECTED_BUILD)"
    else
        falha "build publicado '${LIVE_BUILD:-<ausente>}' != esperado '$EXPECTED_BUILD' — produção NÃO está rodando este commit (confira a branch de deploy no hPanel)"
    fi
fi

# -----------------------------------------------------------------------------
# 2. CORS do portal para os gateways MikroTik
# -----------------------------------------------------------------------------
for endpoint_method in "sync.php:POST" "sync_status.php:GET" "visit.php:POST" "mac_check.php:POST"; do
    ENDPOINT="${endpoint_method%%:*}"
    METHOD="${endpoint_method##*:}"
    for ORIGIN in "http://172.16.0.1" "http://192.168.88.1" "http://10.0.0.1"; do
        ACAO=$(header_for "$API_BASE/api/v1/$ENDPOINT" "$ORIGIN" "$METHOD" "access-control-allow-origin")
        if [ "$ACAO" = "$ORIGIN" ]; then
            ok "$ENDPOINT reflete $ORIGIN"
        else
            falha "$ENDPOINT [$ORIGIN] ACAO='${ACAO:-<ausente>}' (esperado '$ORIGIN')"
        fi
    done
done

VARY=$(header_for "$API_BASE/api/v1/sync.php" "http://172.16.0.1" "POST" "vary")
if printf '%s' "$VARY" | grep -qi 'origin'; then
    ok "sync.php envia Vary: Origin"
else
    falha "sync.php sem Vary: Origin (recebido: '${VARY:-<ausente>}')"
fi

# -----------------------------------------------------------------------------
# 3. Origens não autorizadas continuam negadas
# -----------------------------------------------------------------------------
ACAO_PANEL=$(header_for "$API_BASE/api/v1/sync.php" "$PANEL_ORIGIN" "POST" "access-control-allow-origin")
if [ "$ACAO_PANEL" = "$PANEL_ORIGIN" ]; then
    ok "sync.php mantém a origem oficial do painel"
else
    falha "sync.php não reflete a origem oficial '$PANEL_ORIGIN' (ACAO='${ACAO_PANEL:-<ausente>}')"
fi

ACAO_PUBLICA=$(header_for "$API_BASE/api/v1/sync.php" "https://origem-nao-autorizada.example" "POST" "access-control-allow-origin")
if [ -z "$ACAO_PUBLICA" ]; then
    ok "sync.php nega origem pública"
else
    falha "sync.php liberou origem pública (ACAO='$ACAO_PUBLICA')"
fi

echo
if [ "$FALHAS" -eq 0 ]; then
    echo "=== Produção OK: build, CORS do portal e restrição de origens conferem ==="
    exit 0
fi

echo "=== Produção com $FALHAS falha(s) ==="
exit 1
