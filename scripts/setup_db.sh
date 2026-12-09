#!/bin/bash
# Mega Hotspot SaaS — Script de Setup do Banco de Dados (Sprint 8)

echo "=== Setup Mega Hotspot DB ==="
read -p "Host MySQL [127.0.0.1]: " HOST
HOST=${HOST:-127.0.0.1}
read -p "Nome do banco [mega_hotspot]: " DBNAME
DBNAME=${DBNAME:-mega_hotspot}
read -p "Usuário MySQL: " DBUSER
read -sp "Senha MySQL: " DBPASS
echo ""
read -sp "Senha inicial do Superadmin [TROCAR_AQUI]: " PASS_SUPER
echo ""
PASS_SUPER=${PASS_SUPER:-TROCAR_AQUI}
read -sp "Senha inicial do Admin de teste [TROCAR_AQUI]: " PASS_ADMIN
echo ""
PASS_ADMIN=${PASS_ADMIN:-TROCAR_AQUI}

echo "Gerando hashes de senha..."
HASH_SUPER=$(php -r "echo password_hash(\$argv[1], PASSWORD_DEFAULT);" "$PASS_SUPER")
HASH_ADMIN=$(php -r "echo password_hash(\$argv[1], PASSWORD_DEFAULT);" "$PASS_ADMIN")

echo "Criando banco de dados (se não existir)..."
mysql -h "$HOST" -u "$DBUSER" -p"$DBPASS" -e "CREATE DATABASE IF NOT EXISTS \`$DBNAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

echo "Aplicando schema.sql..."
mysql -h "$HOST" -u "$DBUSER" -p"$DBPASS" "$DBNAME" < "$(dirname "$0")/../sql/schema.sql"

echo "Aplicando seed.sql com hashes gerados..."
SEED=$(cat "$(dirname "$0")/../sql/seed.sql")
SEED="${SEED//GERAR_HASH_SUPERADMIN/$HASH_SUPER}"
SEED="${SEED//GERAR_HASH_ADMIN/$HASH_ADMIN}"
echo "$SEED" | mysql -h "$HOST" -u "$DBUSER" -p"$DBPASS" "$DBNAME"

echo ""
echo "Banco configurado com sucesso!"
echo "Superadmin: admin@megatecnologias.com"
echo "Admin Estab: barteste@megatecnologias.com"
