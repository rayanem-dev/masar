#!/bin/sh
# Base jetable et serveur PHP local pour les tests (MariaDB requis). Usage : tests/serveur.sh [port]
set -e
PORT=${1:-8765}; DIR=${MASAR_TMP:-/tmp/masar-test}; ICI=$(cd "$(dirname "$0")/.." && pwd)
[ -n "$MYSQL" ] || pgrep -x mariadbd >/dev/null || { service mariadb start >/dev/null 2>&1 || (mysqld_safe --user=root >/dev/null 2>&1 &); sleep 4; }
${MYSQL:-mysql} -e "DROP DATABASE IF EXISTS masar_test; CREATE DATABASE masar_test CHARACTER SET utf8mb4; CREATE USER IF NOT EXISTS 'masar'@'localhost' IDENTIFIED BY 'masar-test'; GRANT ALL ON masar_test.* TO 'masar'@'localhost';"
rm -rf "$DIR"; mkdir -p "$DIR/stockage"
cat > "$DIR/config.php" <<CFG
<?php return ['db_dsn'=>'mysql:host=localhost;dbname=masar_test;charset=utf8mb4','db_user'=>'masar','db_pass'=>'masar-test',
'install_key'=>'cle-installation-de-test-0001','jawla_admin_key'=>'cle-console-de-test-0123456789abcdef0123','backup_key'=>'cle-sauvegarde-de-test-0123456789abcdef',
'stockage'=>'$DIR/stockage','sans_mail'=>'1','debug'=>'1','url'=>'http://localhost:$PORT'];
CFG
cd "$ICI/web"
MASAR_CONFIG="$DIR/config.php" PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:$PORT ../tests/routeur.php >"$DIR/php.log" 2>&1 &
echo $! > "$DIR/php.pid"; sleep 1
curl -sf -X POST http://127.0.0.1:$PORT/installer.php -d cle=cle-installation-de-test-0001 -d editeur=editeur -d mot_de_passe=editeur-test-123456
