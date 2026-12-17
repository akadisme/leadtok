#!/bin/bash
# =====================================================================
#  리드톡(leadtok.kr) 자동 설치 · 업데이트 스크립트  — 코디야 서버용
#  실행:  sudo bash /home/ubuntu/leadtok_setup/install.sh
#  - 처음 실행: 그누보드 설치 + DB + 아파치 + https + 자동실행(cron) + 리드톡
#  - 다시 실행: 리드톡 파일만 새것으로 바꾸고 테이블 점검 (기존 데이터·설정 유지)
# =====================================================================
set -e

DOMAIN="leadtok.kr"
WEBROOT="/var/www/leadtok"
DB_NAME="leadtok"
DB_USER="leadtok"
ADMIN_ID="ltadmin"
SETUP_DIR="$(cd "$(dirname "$0")" && pwd)"
INFO_FILE="/home/ubuntu/leadtok_admin.txt"

if [ "$(id -u)" -ne 0 ]; then echo "sudo 를 붙여서 실행해 주세요: sudo bash $0"; exit 1; fi
if [ ! -d "$SETUP_DIR/lt" ]; then echo "lt 폴더가 없어요. leadtok_setup 폴더를 통째로 올렸는지 확인해 주세요."; exit 1; fi

say(){ echo -e "\n\033[1;36m▶ $1\033[0m"; }

# ---------- 필요한 프로그램 ----------
say "필요한 프로그램 확인"
PHPV=$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;' 2>/dev/null || echo "8.3")
export DEBIAN_FRONTEND=noninteractive
apt-get update -qq >/dev/null
apt-get install -y -qq curl rsync dnsutils certbot python3-certbot-apache \
  php${PHPV}-curl php${PHPV}-mbstring php${PHPV}-gd php${PHPV}-mysql php${PHPV}-xml php${PHPV}-zip >/dev/null
a2enmod rewrite >/dev/null 2>&1 || true

FIRST_INSTALL=1
[ -f "$WEBROOT/data/dbconfig.php" ] && FIRST_INSTALL=0

if [ $FIRST_INSTALL -eq 1 ]; then
  read -p "관리자 이메일 (https 인증서 알림 + 그누보드 관리자용): " ADMIN_EMAIL
  while [[ ! "$ADMIN_EMAIL" =~ ^[^@]+@[^@]+\.[^@]+$ ]]; do read -p "이메일 형식으로 다시 입력해 주세요: " ADMIN_EMAIL; done
  DB_PASS=$(openssl rand -hex 16)
  ADMIN_PASS="Lt$(openssl rand -hex 5)!"

  # ---------- 그누보드 받기 ----------
  say "그누보드 최신 버전 내려받기"
  mkdir -p "$WEBROOT"
  TMP=$(mktemp -d)
  TARURL=$(curl -s https://api.github.com/repos/gnuboard/gnuboard5/releases/latest | grep -m1 '"tarball_url"' | cut -d'"' -f4)
  [ -z "$TARURL" ] && TARURL="https://github.com/gnuboard/gnuboard5/archive/refs/heads/master.tar.gz"
  curl -sL "$TARURL" -o "$TMP/g5.tgz"
  tar xzf "$TMP/g5.tgz" -C "$TMP"
  G5SRC=$(find "$TMP" -maxdepth 1 -mindepth 1 -type d | head -1)
  rsync -a "$G5SRC"/ "$WEBROOT"/
  rm -rf "$TMP"
  mkdir -p "$WEBROOT/data"
  chown -R www-data:www-data "$WEBROOT/data"
  chmod 707 "$WEBROOT/data"

  # ---------- DB ----------
  say "DB 만들기"
  mysql -e "CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
  mysql -e "CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';"
  mysql -e "ALTER USER '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';"
  mysql -e "GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'localhost'; FLUSH PRIVILEGES;"
fi

# ---------- 아파치 ----------
say "아파치 사이트 설정"
VHOST="/etc/apache2/sites-available/${DOMAIN}.conf"
if [ ! -f "$VHOST" ]; then
cat > "$VHOST" <<EOF
<VirtualHost *:80>
    ServerName ${DOMAIN}
    ServerAlias www.${DOMAIN}
    DocumentRoot ${WEBROOT}
    <Directory ${WEBROOT}>
        Options FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
    ErrorLog \${APACHE_LOG_DIR}/leadtok_error.log
    CustomLog \${APACHE_LOG_DIR}/leadtok_access.log combined
</VirtualHost>
EOF
  a2ensite "${DOMAIN}.conf" >/dev/null
fi
apache2ctl configtest >/dev/null 2>&1 && systemctl reload apache2

# ---------- 그누보드 설치 (처음만) ----------
if [ $FIRST_INSTALL -eq 1 ]; then
  say "그누보드 설치 진행"
  curl -s -o /tmp/leadtok_g5_install.html -H "Host: ${DOMAIN}" -X POST "http://127.0.0.1/install/install_db.php" \
    --data-urlencode "mysql_host=localhost" --data-urlencode "mysql_user=${DB_USER}" --data-urlencode "mysql_pass=${DB_PASS}" \
    --data-urlencode "mysql_db=${DB_NAME}" --data-urlencode "table_prefix=g5_" --data-urlencode "admin_id=${ADMIN_ID}" \
    --data-urlencode "admin_pass=${ADMIN_PASS}" --data-urlencode "admin_name=리드톡관리자" --data-urlencode "admin_email=${ADMIN_EMAIL}" \
    --data-urlencode "g5_install=0" --data-urlencode "g5_shop_install=0"
  if [ ! -f "$WEBROOT/data/dbconfig.php" ]; then
    echo "그누보드 설치에 실패했어요. /tmp/leadtok_g5_install.html 내용을 보여 주세요."; exit 1
  fi
  rm -rf "$WEBROOT/install"
  mysql --default-character-set=utf8mb4 "$DB_NAME" -e "UPDATE g5_config SET cf_title='리드톡';" || true
  # 첫 화면을 리드톡으로
  [ -f "$WEBROOT/index.php" ] && mv "$WEBROOT/index.php" "$WEBROOT/index.gnuboard.php"
  printf "<?php\nheader('Location: /lt/');\nexit;\n" > "$WEBROOT/index.php"
fi

# ---------- 리드톡 파일 ----------
say "리드톡 파일 올리기"
mkdir -p "$WEBROOT/lt"
rsync -a --exclude 'config.php' "$SETUP_DIR/lt/" "$WEBROOT/lt/"
if [ ! -f "$WEBROOT/lt/config.php" ]; then
  KEY=$(openssl rand -hex 32)
  printf "<?php\n// 리드톡 암호화 키 - 절대 바꾸거나 지우지 마세요 (바꾸면 저장된 토큰·키를 못 읽어요)\ndefine('LT_ENC_KEY', '%s');\n" "$KEY" > "$WEBROOT/lt/config.php"
fi

# ---------- 권한 ----------
say "파일 권한 맞추기"
chown -R ubuntu:www-data "$WEBROOT"
find "$WEBROOT" -type d -not -path "$WEBROOT/data*" -exec chmod 775 {} \;
find "$WEBROOT" -type f -not -path "$WEBROOT/data*" -exec chmod 664 {} \;
chown -R www-data:www-data "$WEBROOT/data"
chmod 707 "$WEBROOT/data"
chmod 640 "$WEBROOT/lt/config.php"

# ---------- 리드톡 테이블 ----------
say "리드톡 테이블 준비"
sudo -u www-data php "$WEBROOT/lt/install_tables.php"

# ---------- 자동실행 (당근 시트 5분마다) ----------
say "당근 시트 자동 확인(5분마다) 등록"
touch /var/log/leadtok_daangn.log && chown www-data:www-data /var/log/leadtok_daangn.log
cat > /etc/cron.d/leadtok <<EOF
*/5 * * * * www-data /usr/bin/php ${WEBROOT}/lt/cron/daangn.php >> /var/log/leadtok_daangn.log 2>&1
EOF
chmod 644 /etc/cron.d/leadtok

# ---------- https ----------
if [ ! -f "/etc/letsencrypt/live/${DOMAIN}/fullchain.pem" ]; then
  say "https 인증서 확인"
  MYIP=$(curl -s https://checkip.amazonaws.com | tr -d '[:space:]')
  DNSIP=$(dig +short "${DOMAIN}" A | tail -1)
  WWWIP=$(dig +short "www.${DOMAIN}" A | tail -1)
  if [ "$MYIP" = "$DNSIP" ]; then
    [ -z "$ADMIN_EMAIL" ] && read -p "인증서 알림 받을 이메일: " ADMIN_EMAIL
    DOMS="-d ${DOMAIN}"; [ "$MYIP" = "$WWWIP" ] && DOMS="$DOMS -d www.${DOMAIN}"
    certbot --apache $DOMS --non-interactive --agree-tos -m "$ADMIN_EMAIL" --redirect || echo "※ 인증서 발급 실패 - 잠시 뒤 이 스크립트를 다시 실행해 주세요."
  else
    echo "※ ${DOMAIN} 가 아직 이 서버(${MYIP})를 가리키지 않아요 (지금: ${DNSIP:-없음})."
    echo "  가비아 DNS 에 @ 와 www A 레코드를 ${MYIP} 로 넣고, 몇 분 뒤 이 스크립트를 다시 실행하면 https 가 켜져요."
  fi
fi

# ---------- 마무리 ----------
if [ $FIRST_INSTALL -eq 1 ]; then
  cat > "$INFO_FILE" <<EOF
[리드톡 관리자 정보]  만든 날: $(date '+%Y-%m-%d %H:%M')
사이트      : https://${DOMAIN}
관리자 아이디: ${ADMIN_ID}
관리자 비번  : ${ADMIN_PASS}
리드톡 관리  : https://${DOMAIN}/lt/adm/
DB 이름/계정 : ${DB_NAME} / ${DB_USER}
DB 비밀번호  : ${DB_PASS}
EOF
  chown ubuntu:ubuntu "$INFO_FILE"; chmod 600 "$INFO_FILE"
fi

echo ""
echo "================================================================"
echo " 리드톡 설치·업데이트 완료!"
if [ $FIRST_INSTALL -eq 1 ]; then cat "$INFO_FILE"; else echo " (업데이트 모드: 기존 데이터와 설정은 그대로예요)"; fi
echo " 관리자 정보 파일: $INFO_FILE"
echo "================================================================"
