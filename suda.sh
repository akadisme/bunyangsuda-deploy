#!/usr/bin/env bash
# 분양수다 서버 설치·업데이트 (같은 명령으로 처음 설치도, 업데이트도 됩니다)
set -euo pipefail

DOMAIN="${SUDA_DOMAIN:-suda.codiya.kr}"
REPO="${SUDA_REPO:-akadisme/bunyangsuda-deploy}"
BRANCH="${SUDA_BRANCH:-main}"
ROOT="/var/www/suda"
CHAT_DIR="/opt/suda-chat"
ENV_DIR="/etc/suda"
ENV_FILE="$ENV_DIR/suda.env"
G5_TAG="v5.6.70"
ADMIN_EMAIL="admin@codiya.kr"
SRC_TGZ="${SUDA_SRC_TGZ:-}"

say()  { echo -e "\n\033[1;32m▶ $*\033[0m"; }
warn() { echo -e "\033[1;33m⚠ $*\033[0m"; }
die()  { echo -e "\n\033[1;31m✖ $*\033[0m"; exit 1; }
trap 'echo -e "\n\033[1;31m✖ 설치 중 오류가 났어요 (줄 $LINENO). 이 화면을 캡처해서 보내 주세요.\033[0m"' ERR

[ "$(id -u)" = "0" ] || die "sudo 를 붙여서 실행해 주세요."
export DEBIAN_FRONTEND=noninteractive

# ---------------------------------------------------------------
say "1/9 기본 도구 확인"
apt-get update -qq
apt-get install -y -qq curl ca-certificates tar rsync openssl >/dev/null

# ---------------------------------------------------------------
say "2/9 소스 받기"
TMP="$(mktemp -d)"
if [ -n "$SRC_TGZ" ] && [ -f "$SRC_TGZ" ]; then
  tar -xzf "$SRC_TGZ" -C "$TMP" --strip-components=1
else
  curl -fsSL "https://codeload.github.com/$REPO/tar.gz/refs/heads/$BRANCH" -o "$TMP/src.tgz" || die "GitHub에서 파일을 받지 못했어요. 저장소 이름($REPO)과 공개 설정을 확인해 주세요."
  tar -xzf "$TMP/src.tgz" -C "$TMP" --strip-components=1
fi
[ -f "$TMP/sql/suda.sql" ] || die "저장소에 sql/suda.sql 이 없어요. 압축파일 안의 폴더를 그대로 올렸는지 확인해 주세요."
# 이 스크립트 자체도 최신으로
install -m 755 "$TMP/suda.sh" /usr/local/bin/suda-update 2>/dev/null || true

# ---------------------------------------------------------------
say "3/9 웹서버·PHP 확인"
if systemctl is-active --quiet apache2 2>/dev/null; then WEB=apache
elif systemctl is-active --quiet nginx 2>/dev/null; then WEB=nginx
elif command -v apache2 >/dev/null 2>&1; then WEB=apache
elif command -v nginx >/dev/null 2>&1; then WEB=nginx
else apt-get install -y -qq apache2 >/dev/null; WEB=apache; fi
echo "  웹서버: $WEB"

if ! command -v php >/dev/null 2>&1; then apt-get install -y -qq php-cli >/dev/null; fi
PV="$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"
echo "  PHP: $PV"
apt-get install -y -qq "php$PV-mysql" "php$PV-gd" "php$PV-mbstring" "php$PV-curl" "php$PV-xml" "php$PV-zip" >/dev/null || warn "PHP 확장 일부를 설치하지 못했어요."

if [ "$WEB" = apache ]; then
  MODS="$(apache2ctl -M 2>/dev/null || true)"
  if ! grep -qiE 'php|proxy_fcgi' <<< "$MODS"; then
    apt-get install -y -qq "libapache2-mod-php$PV" >/dev/null
  fi
  a2enmod -q rewrite proxy proxy_http proxy_wstunnel headers >/dev/null
else
  apt-get install -y -qq "php$PV-fpm" >/dev/null
  systemctl enable --now "php$PV-fpm" >/dev/null
  FPM_SOCK="$(ls /run/php/php$PV-fpm.sock 2>/dev/null || ls /run/php/*.sock | head -1)"
fi

# ---------------------------------------------------------------
say "4/9 데이터베이스 확인"
if ! command -v mysql >/dev/null 2>&1; then
  apt-get install -y -qq mariadb-server >/dev/null
  systemctl enable --now mariadb >/dev/null
fi
if mysql -uroot -e 'select 1' >/dev/null 2>&1; then MYSQL=(mysql -uroot)
elif [ -f /etc/mysql/debian.cnf ] && mysql --defaults-file=/etc/mysql/debian.cnf -e 'select 1' >/dev/null 2>&1; then MYSQL=(mysql --defaults-file=/etc/mysql/debian.cnf)
elif [ -n "${SUDA_DB_ROOT_PASS:-}" ]; then MYSQL=(mysql -uroot "-p$SUDA_DB_ROOT_PASS")
else die "DB 관리자(root)로 접속하지 못했어요. 이 화면을 캡처해서 보내 주세요."; fi

mkdir -p "$ENV_DIR"; chmod 700 "$ENV_DIR"
FIRST=0
if [ ! -f "$ENV_FILE" ]; then
  FIRST=1
  LISTEN="$(ss -ltn 2>/dev/null || true)"
  PORT=3100; while grep -q ":$PORT " <<< "$LISTEN"; do PORT=$((PORT+1)); done
  cat > "$ENV_FILE" <<EOF
SUDA_DB_NAME=suda
SUDA_DB_USER=suda
SUDA_DB_PASS=$(openssl rand -hex 16)
SUDA_SECRET=$(openssl rand -hex 32)
SUDA_CHAT_PORT=$PORT
SUDA_G5_PREFIX=g5_
EOF
  chmod 600 "$ENV_FILE"
fi
set -a; . "$ENV_FILE"; set +a
SOCK="$("${MYSQL[@]}" -N -e 'select @@socket' 2>/dev/null || true)"
grep -q '^SUDA_DB_SOCKET=' "$ENV_FILE" || echo "SUDA_DB_SOCKET=$SOCK" >> "$ENV_FILE"
"${MYSQL[@]}" -e "CREATE DATABASE IF NOT EXISTS \`$SUDA_DB_NAME\` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$SUDA_DB_USER'@'localhost' IDENTIFIED BY '$SUDA_DB_PASS';
ALTER USER '$SUDA_DB_USER'@'localhost' IDENTIFIED BY '$SUDA_DB_PASS';
GRANT ALL PRIVILEGES ON \`$SUDA_DB_NAME\`.* TO '$SUDA_DB_USER'@'localhost';
FLUSH PRIVILEGES;"

# ---------------------------------------------------------------
say "5/9 웹 설정 (주소: $DOMAIN)"
CERT="/etc/letsencrypt/live/$DOMAIN/fullchain.pem"
write_web_conf() {
  local P="$SUDA_CHAT_PORT"
  if [ "$WEB" = apache ]; then
    local INNER="  DocumentRoot $ROOT
  <Directory $ROOT>
    Options -Indexes +FollowSymLinks
    AllowOverride All
    Require all granted
  </Directory>
  <IfModule php_module>
    php_value upload_max_filesize 20M
    php_value post_max_size 25M
  </IfModule>
  <IfModule php7_module>
    php_value upload_max_filesize 20M
    php_value post_max_size 25M
  </IfModule>
  RewriteEngine On
  RewriteRule ^/\$ /suda/ [R=302,L]
  RewriteCond %{HTTP:Upgrade} =websocket [NC]
  RewriteRule ^/socket.io/(.*) ws://127.0.0.1:$P/socket.io/\$1 [P,L]
  ProxyPass /socket.io/ http://127.0.0.1:$P/socket.io/
  ProxyPassReverse /socket.io/ http://127.0.0.1:$P/socket.io/
  ErrorLog \${APACHE_LOG_DIR}/suda_error.log
  CustomLog \${APACHE_LOG_DIR}/suda_access.log combined"
    if [ -f "$CERT" ]; then
      a2enmod -q ssl >/dev/null
      cat > /etc/apache2/sites-available/suda.conf <<EOF
<VirtualHost *:80>
  ServerName $DOMAIN
  DocumentRoot $ROOT
  RewriteEngine On
  RewriteCond %{REQUEST_URI} !^/.well-known/acme-challenge/
  RewriteRule ^ https://$DOMAIN%{REQUEST_URI} [R=301,L]
</VirtualHost>
<VirtualHost *:443>
  ServerName $DOMAIN
$INNER
  SSLEngine on
  SSLCertificateFile /etc/letsencrypt/live/$DOMAIN/fullchain.pem
  SSLCertificateKeyFile /etc/letsencrypt/live/$DOMAIN/privkey.pem
</VirtualHost>
EOF
    else
      cat > /etc/apache2/sites-available/suda.conf <<EOF
<VirtualHost *:80>
  ServerName $DOMAIN
$INNER
</VirtualHost>
EOF
    fi
    a2ensite -q suda >/dev/null
    apache2ctl configtest >/dev/null 2>&1 || { apache2ctl configtest; die "웹서버 설정 검사에 실패했어요."; }
    systemctl reload apache2
  else
    local INNER="  root $ROOT;
  index index.php index.html;
  client_max_body_size 25m;
  location ^~ /.well-known/acme-challenge/ { allow all; }
  location = / { return 302 /suda/; }
  location /socket.io/ {
    proxy_pass http://127.0.0.1:$P;
    proxy_http_version 1.1;
    proxy_set_header Upgrade \$http_upgrade;
    proxy_set_header Connection \"upgrade\";
    proxy_set_header Host \$host;
    proxy_set_header X-Forwarded-For \$remote_addr;
    proxy_read_timeout 600s;
  }
  location ~* ^/data/(session|cache|tmp|log)/ { deny all; }
  location ~* ^/data/.*\\.php\$ { deny all; }
  location ~ \\.php\$ {
    include snippets/fastcgi-php.conf;
    fastcgi_pass unix:$FPM_SOCK;
  }"
    local CONF=/etc/nginx/sites-available/suda.conf
    [ -d /etc/nginx/sites-available ] || CONF=/etc/nginx/conf.d/suda.conf
    if [ -f "$CERT" ]; then
      cat > "$CONF" <<EOF
server {
  listen 80;
  server_name $DOMAIN;
  location ^~ /.well-known/acme-challenge/ { root $ROOT; }
  location / { return 301 https://$DOMAIN\$request_uri; }
}
server {
  listen 443 ssl;
  server_name $DOMAIN;
  ssl_certificate /etc/letsencrypt/live/$DOMAIN/fullchain.pem;
  ssl_certificate_key /etc/letsencrypt/live/$DOMAIN/privkey.pem;
$INNER
}
EOF
    else
      cat > "$CONF" <<EOF
server {
  listen 80;
  server_name $DOMAIN;
$INNER
}
EOF
    fi
    [ -d /etc/nginx/sites-enabled ] && ln -sf "$CONF" /etc/nginx/sites-enabled/suda.conf
    nginx -t >/dev/null 2>&1 || { nginx -t; die "웹서버 설정 검사에 실패했어요."; }
    systemctl reload nginx
  fi
}

mkdir -p "$ROOT"
if [ ! -f "$ROOT/common.php" ]; then
  echo "  그누보드 $G5_TAG 받는 중..."
  curl -fsSL "https://codeload.github.com/gnuboard/gnuboard5/tar.gz/refs/tags/$G5_TAG" -o "$TMP/g5.tgz"
  tar -xzf "$TMP/g5.tgz" -C "$ROOT" --strip-components=1
fi
mkdir -p "$ROOT/data/suda"
chown -R www-data:www-data "$ROOT/data"
write_web_conf

# ---------------------------------------------------------------
say "6/9 그누보드 설치"
if [ ! -f "$ROOT/data/dbconfig.php" ]; then
  ADMIN_ID="${SUDA_ADMIN_ID:-sudaadmin}"
  ADMIN_PASS="${SUDA_ADMIN_PASS:-Suda$(openssl rand -hex 5)!}"
  if [ -f "$CERT" ]; then URL="https://$DOMAIN"; RES="$DOMAIN:443:127.0.0.1"; else URL="http://$DOMAIN"; RES="$DOMAIN:80:127.0.0.1"; fi
  curl -s -k --resolve "$RES" "$URL/install/install_db.php" -o "$TMP/g5install.html" \
    --data-urlencode "mysql_host=localhost" --data-urlencode "mysql_user=$SUDA_DB_USER" --data-urlencode "mysql_pass=$SUDA_DB_PASS" \
    --data-urlencode "mysql_db=$SUDA_DB_NAME" --data-urlencode "table_prefix=$SUDA_G5_PREFIX" \
    --data-urlencode "admin_id=$ADMIN_ID" --data-urlencode "admin_pass=$ADMIN_PASS" --data-urlencode "admin_name=관리자" \
    --data-urlencode "admin_email=$ADMIN_EMAIL" --data-urlencode "g5_install=0" --data-urlencode "g5_shop_install=0"
  if [ ! -f "$ROOT/data/dbconfig.php" ]; then
    sed -e 's/<[^>]*>//g' "$TMP/g5install.html" | grep -v '^\s*$' | tail -15
    die "그누보드 설치가 끝나지 않았어요. 위 내용을 캡처해서 보내 주세요."
  fi
  rm -rf "$ROOT/install"
  printf '관리자 주소: %s/adm/\n아이디: %s\n비밀번호: %s\n' "$URL" "$ADMIN_ID" "$ADMIN_PASS" > "$ENV_DIR/admin.txt"
  chmod 600 "$ENV_DIR/admin.txt"
  NEW_ADMIN=1
else
  echo "  이미 설치되어 있어요 (건너뜀)"
  # 관리자 아이디·비밀번호 바꾸기 (명령에 SUDA_ADMIN_ID, SUDA_ADMIN_PASS 를 붙였을 때만)
  if [ -n "${SUDA_ADMIN_ID:-}" ] && [ -n "${SUDA_ADMIN_PASS:-}" ]; then
    [[ "$SUDA_ADMIN_ID" =~ ^[a-zA-Z0-9_]{3,20}$ ]] || die "관리자 아이디는 영문·숫자 3~20글자로 정해 주세요."
    HASH="$(SUDA_ADMIN_PASS="$SUDA_ADMIN_PASS" php -r 'define("_GNUBOARD_",1); require $argv[1]."/lib/pbkdf2.compat.php"; echo create_hash(getenv("SUDA_ADMIN_PASS"));' "$ROOT")"
    P="$SUDA_G5_PREFIX"
    OLD_ADMIN="$("${MYSQL[@]}" -N "$SUDA_DB_NAME" -e "select cf_admin from ${P}config limit 1")"
    if [ -z "$("${MYSQL[@]}" -N "$SUDA_DB_NAME" -e "select mb_id from ${P}member where mb_id='$SUDA_ADMIN_ID'")" ]; then
      "${MYSQL[@]}" "$SUDA_DB_NAME" -e "insert into ${P}member (mb_id, mb_password, mb_name, mb_nick, mb_nick_date, mb_email, mb_level, mb_datetime, mb_ip, mb_email_certify, mb_open, mb_open_date, mb_memo, mb_lost_certify, mb_profile, mb_signature, mb_agree_log)
        values ('$SUDA_ADMIN_ID', '$HASH', '관리자', '관리자', curdate(), '$ADMIN_EMAIL', 10, now(), '127.0.0.1', now(), 0, curdate(), '', '', '', '', '')"
    else
      "${MYSQL[@]}" "$SUDA_DB_NAME" -e "update ${P}member set mb_password='$HASH', mb_level=10, mb_leave_date='', mb_intercept_date='' where mb_id='$SUDA_ADMIN_ID'"
    fi
    "${MYSQL[@]}" "$SUDA_DB_NAME" -e "update ${P}config set cf_admin='$SUDA_ADMIN_ID'"
    if [ -n "$OLD_ADMIN" ] && [ "$OLD_ADMIN" != "$SUDA_ADMIN_ID" ] && [ -z "$("${MYSQL[@]}" -N "$SUDA_DB_NAME" -e "select 1 from suda_member where mb_id='$OLD_ADMIN'" 2>/dev/null)" ]; then
      "${MYSQL[@]}" "$SUDA_DB_NAME" -e "delete from ${P}member where mb_id='$OLD_ADMIN'"
    fi
    if [ -f "$CERT" ]; then AURL="https://$DOMAIN"; else AURL="http://$DOMAIN"; fi
    printf '관리자 주소: %s/adm/\n아이디: %s\n비밀번호: %s\n' "$AURL" "$SUDA_ADMIN_ID" "$SUDA_ADMIN_PASS" > "$ENV_DIR/admin.txt"
    chmod 600 "$ENV_DIR/admin.txt"
    echo "  관리자 계정을 $SUDA_ADMIN_ID 로 바꿨어요"
  fi
fi
rm -rf "$ROOT/install"

# ---------------------------------------------------------------
say "7/9 분양수다 파일·DB 반영"
rsync -a "$TMP/web/" "$ROOT/"
cat > "$ROOT/data/suda_secret.php" <<EOF
<?php
define('SUDA_SECRET', '$SUDA_SECRET');
define('SUDA_CHAT_PORT', $SUDA_CHAT_PORT);
EOF
printf 'upload_max_filesize=20M\npost_max_size=25M\n' > "$ROOT/.user.ini"
cp "$ROOT/.user.ini" "$ROOT/adm/.user.ini"
OWNER=root; id ubuntu >/dev/null 2>&1 && OWNER=ubuntu
chown -R "$OWNER":www-data "$ROOT"
chown -R www-data:www-data "$ROOT/data"
chmod 640 "$ROOT/data/suda_secret.php"
find "$ROOT/suda" "$ROOT/adm" -type f -name '*.php' -exec chmod 664 {} +
"${MYSQL[@]}" "$SUDA_DB_NAME" < "$TMP/sql/suda.sql"
# 그누보드 사이트 이름
"${MYSQL[@]}" "$SUDA_DB_NAME" -e "update ${SUDA_G5_PREFIX}config set cf_title = '분양수다' where cf_title in ('', '그누보드5');" || true

# ---------------------------------------------------------------
say "8/9 실시간 채팅 서버"
NODE_MAJOR="$(node -v 2>/dev/null | sed 's/v\([0-9]*\).*/\1/' || echo 0)"
if [ -z "$NODE_MAJOR" ] || [ "$NODE_MAJOR" -lt 18 ]; then
  echo "  Node.js 20 설치 중..."
  curl -fsSL https://deb.nodesource.com/setup_20.x | bash - >/dev/null
  apt-get install -y -qq nodejs >/dev/null
fi
mkdir -p "$CHAT_DIR"
rsync -a --delete --exclude node_modules "$TMP/chat/" "$CHAT_DIR/"
(cd "$CHAT_DIR" && npm install --omit=dev --no-audit --no-fund --silent)
cat > /etc/systemd/system/suda-chat.service <<EOF
[Unit]
Description=Bunyangsuda chat server
After=network.target mariadb.service mysql.service

[Service]
EnvironmentFile=$ENV_FILE
WorkingDirectory=$CHAT_DIR
ExecStart=$(command -v node) $CHAT_DIR/server.js
Restart=always
RestartSec=3
User=www-data
Group=www-data

[Install]
WantedBy=multi-user.target
EOF
systemctl daemon-reload
systemctl enable suda-chat >/dev/null 2>&1
systemctl restart suda-chat
sleep 2
systemctl is-active --quiet suda-chat || { journalctl -u suda-chat -n 20 --no-pager; die "채팅 서버가 켜지지 않았어요."; }

# ---------------------------------------------------------------
say "9/9 보안 연결(https) 확인"
if [ ! -f "$CERT" ]; then
  MYIP="$(curl -fsS --max-time 5 https://checkip.amazonaws.com 2>/dev/null | tr -d '[:space:]' || true)"
  DNSIP="$(getent ahostsv4 "$DOMAIN" 2>/dev/null | awk 'NR==1{print $1}' || true)"
  if [ -n "$MYIP" ] && [ "$MYIP" = "$DNSIP" ]; then
    apt-get install -y -qq certbot >/dev/null
    if [ "$WEB" = apache ]; then HOOK="systemctl reload apache2"; else HOOK="systemctl reload nginx"; fi
    if certbot certonly --webroot -w "$ROOT" -d "$DOMAIN" --non-interactive --agree-tos -m "$ADMIN_EMAIL" --deploy-hook "$HOOK" >/dev/null 2>&1; then
      write_web_conf
      echo "  https 연결 완료"
    else
      warn "https 인증서를 받지 못했어요. 라이트세일 방화벽에서 80, 443 포트가 열려 있는지 확인한 뒤 같은 명령을 다시 실행해 주세요."
    fi
  else
    warn "$DOMAIN 주소가 아직 이 서버($MYIP)를 가리키지 않아요 (지금: ${DNSIP:-없음}). 가비아 연결이 퍼진 뒤 같은 명령을 다시 실행하면 https가 자동으로 붙어요."
  fi
else
  echo "  이미 https 연결되어 있어요"
fi

# 점검
if [ -f "$CERT" ]; then URL="https://$DOMAIN"; RES="$DOMAIN:443:127.0.0.1"; else URL="http://$DOMAIN"; RES="$DOMAIN:80:127.0.0.1"; fi
APP_CODE="$(curl -s -k -o /dev/null -w '%{http_code}' --resolve "$RES" "$URL/suda/")"
SIO_CODE="$(curl -s -k -o /dev/null -w '%{http_code}' --resolve "$RES" "$URL/socket.io/?EIO=4&transport=polling")"
rm -rf "$TMP"

echo
echo "=============================================="
echo " 분양수다 설치·업데이트 완료"
echo "=============================================="
echo " 앱 화면 점검: $APP_CODE (200이면 정상)"
echo " 채팅 서버 점검: $SIO_CODE (200이면 정상)"
echo " 앱 주소: $URL"
echo " 관리자: $URL/adm/  →  왼쪽 메뉴 '분양수다'"
if [ "${NEW_ADMIN:-0}" = 1 ]; then
  echo
  echo " ★ 처음 설치라 관리자 계정을 만들었어요. 꼭 적어 두세요!"
  cat "$ENV_DIR/admin.txt"
else
  echo " 관리자 계정은 이 명령으로 다시 볼 수 있어요: sudo cat $ENV_DIR/admin.txt"
fi
echo "=============================================="
