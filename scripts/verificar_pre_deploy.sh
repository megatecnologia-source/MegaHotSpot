#!/bin/bash
# =============================================================================
# MegaHotSpot — verificação pré-deploy (Sprint 9, §7 do plano)
# Roda localmente antes de abrir/mergear PR para a main.
# Uso: bash scripts/verificar_pre_deploy.sh
# Saída: [OK] / [FALHA]; termina com código 1 se algo falhar.
# =============================================================================

set -u
cd "$(dirname "$0")/.." || exit 1

FALHAS=0
ok()    { echo "[OK]    $1"; }
falha() { echo "[FALHA] $1"; FALHAS=$((FALHAS + 1)); }

echo "=== MegaHotSpot — verificação pré-deploy ==="
echo

# -----------------------------------------------------------------------------
# 1. Sintaxe PHP (todos os arquivos do projeto)
# -----------------------------------------------------------------------------
ERROS_PHP=$(find . -name "*.php" -not -path "./.git/*" -print0 \
    | xargs -0 -n1 php -l 2>&1 | grep -v "No syntax errors detected")
if [ -z "$ERROS_PHP" ]; then
    ok "php -l em todos os arquivos PHP"
else
    falha "erros de sintaxe PHP:"
    echo "$ERROS_PHP"
fi

# -----------------------------------------------------------------------------
# 2. Domínio sem .br em código, docs operacionais e portal
# -----------------------------------------------------------------------------
DOMINIO_ERRADO=$(grep -R "megatecnologias\.com\.br" \
    --include="*.php" --include="*.html" --include="*.js" --include="*.css" \
    admin api config hotspot superadmin \
    2>/dev/null)
if [ -z "$DOMINIO_ERRADO" ]; then
    ok "domínio sem .br em código/portal"
else
    falha "domínio com .br encontrado:"
    echo "$DOMINIO_ERRADO"
fi

# -----------------------------------------------------------------------------
# 3. CORS sem wildcard
# -----------------------------------------------------------------------------
CORS_ERRADO=$(grep -R "Access-Control-Allow-Origin: \*" api/ config/ 2>/dev/null)
if [ -z "$CORS_ERRADO" ]; then
    ok "sem CORS wildcard"
else
    falha "CORS com wildcard:"
    echo "$CORS_ERRADO"
fi

# -----------------------------------------------------------------------------
# 4. Sem CDN externo nos painéis e no portal (escopo do plano: admin/hotspot/api)
# -----------------------------------------------------------------------------
CDN_ERRADO=$(grep -R "cdn\.jsdelivr\|unpkg\|cdnjs\|googleapis\.com/css" \
    admin/ hotspot/ api/ 2>/dev/null)
if [ -z "$CDN_ERRADO" ]; then
    ok "sem CDN externo em admin/, hotspot/ e api/"
else
    falha "CDN externo encontrado:"
    echo "$CDN_ERRADO"
fi

# Pendência conhecida (não bloqueia o deploy, mas deve ser tratada): superadmin
# ainda usa Bootstrap via CDN. Registrar no relatório da sprint.
CDN_SUPERADMIN=$(grep -R "cdn\.jsdelivr\|unpkg\|cdnjs" superadmin/ 2>/dev/null)
if [ -n "$CDN_SUPERADMIN" ]; then
    echo "[AVISO] superadmin/ ainda usa CDN externo (pendência conhecida):"
    echo "$CDN_SUPERADMIN" | sed 's/^/        /'
fi

# -----------------------------------------------------------------------------
# 5. Sem credenciais antigas / segredos versionados
# -----------------------------------------------------------------------------
PADRAO_CRED="u2378""73674"
CRED_ANTIGA=$(grep -R "$PADRAO_CRED" \
    --include="*.php" --include="*.html" --include="*.sql" --include="*.sh" \
    --include="*.md" . 2>/dev/null | grep -v "^./docs/sprints/")
if [ -z "$CRED_ANTIGA" ]; then
    ok "sem credencial antiga"
else
    falha "credencial antiga encontrada:"
    echo "$CRED_ANTIGA"
fi

ENV_VERSIONADO=$(git ls-files | grep -E '(^|/)\.env$|(^|/)\.env\.local$|(^|/)\.megahotspot\.env$' || true)
if [ -z "$ENV_VERSIONADO" ]; then
    ok "nenhum arquivo .env versionado"
else
    falha "arquivo de ambiente versionado:"
    echo "$ENV_VERSIONADO"
fi

BACKUP_VERSIONADO=$(git ls-files | grep -E '\.(sql\.bak|bak|zip|tar\.gz)$' || true)
if [ -z "$BACKUP_VERSIONADO" ]; then
    ok "nenhum backup/artefato versionado"
else
    falha "backup/artefato versionado:"
    echo "$BACKUP_VERSIONADO"
fi

# -----------------------------------------------------------------------------
# 6. Proteções de servidor (.htaccess)
# -----------------------------------------------------------------------------
for arq in .htaccess config/.htaccess sql/.htaccess logs/.htaccess scripts/.htaccess tests/.htaccess uploads/logos/.htaccess; do
    if [ -f "$arq" ]; then
        ok "existe $arq"
    else
        falha "faltando $arq"
    fi
done

for regra in "RewriteRule \^(config|sql|logs|scripts|tests|docs|hotspot)" "Options -Indexes" "FilesMatch"; do
    if grep -q "$regra" .htaccess; then
        ok "regra no .htaccess raiz: $regra"
    else
        falha "regra ausente no .htaccess raiz: $regra"
    fi
done

if git ls-files --error-unmatch logs/.gitkeep >/dev/null 2>&1; then
    ok "logs/ versionado (.gitkeep)"
else
    falha "logs/.gitkeep não versionado (a pasta não existirá no deploy)"
fi

# -----------------------------------------------------------------------------
# 7. Configuração sem fallback de credenciais
# -----------------------------------------------------------------------------
if grep -q "getenv('DB_PASS')" config/db.php && ! grep -qE "new PDO\(.*(root|password)" config/db.php; then
    ok "config/db.php lê credenciais do ambiente"
else
    falha "config/db.php não lê credenciais do ambiente"
fi

if [ -f config/env.php ]; then
    ok "config/env.php presente (carrega .megahotspot.env fora do public_html)"
else
    falha "config/env.php ausente"
fi

echo
if [ "$FALHAS" -eq 0 ]; then
    echo "=== Verificação concluída: tudo OK ==="
    exit 0
fi

echo "=== Verificação concluída com $FALHAS falha(s) ==="
exit 1
