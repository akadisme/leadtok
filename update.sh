#!/bin/bash
# =====================================================================
#  리드톡 업데이트  —  코디야 서버에서:  sudo leadtok-update
#  GitHub(akadisme/leadtok) 최신 파일을 받아 /var/www/leadtok/lt 에 덮어쓰고
#  권한 맞추기 + 테이블 점검까지 자동으로 해요. (config.php·DB·설정은 그대로)
#  자동 모드(--auto): 5분마다 새 버전이 있는지 보고, 있을 때만 업데이트
# =====================================================================
set -e
AUTO=0; [ "$1" = "--auto" ] && AUTO=1
VER_FILE="/var/lib/leadtok/version"
REPO="akadisme/leadtok"
WEBROOT="/var/www/leadtok"
SETUP_DIR="/home/ubuntu/leadtok_setup"

if [ "$(id -u)" -ne 0 ]; then echo "sudo 를 붙여서 실행해 주세요: sudo leadtok-update"; exit 1; fi
if [ ! -f "$WEBROOT/data/dbconfig.php" ]; then
  echo "리드톡이 아직 설치되지 않았어요. 먼저 설치를 끝내 주세요: sudo bash $SETUP_DIR/install.sh"; exit 1
fi

if [ $AUTO -eq 1 ]; then
  NEW=$(curl -fsSL "https://api.github.com/repos/${REPO}/contents/VERSION?ref=main" -H "Accept: application/vnd.github.raw" 2>/dev/null | tr -d '[:space:]')
  OLD=$(cat "$VER_FILE" 2>/dev/null | tr -d '[:space:]')
  [ -z "$NEW" ] && exit 0
  [ "$NEW" = "$OLD" ] && exit 0
  echo "$(date '+%F %T') 새 버전 $NEW 발견 (지금 $OLD)"
fi

echo "▶ GitHub에서 최신 파일 받는 중..."
TMP=$(mktemp -d)
curl -fsSL "https://codeload.github.com/${REPO}/tar.gz/refs/heads/main?t=$(date +%s)" -o "$TMP/lt.tgz"
tar xzf "$TMP/lt.tgz" -C "$TMP"
SRC=$(find "$TMP" -maxdepth 1 -mindepth 1 -type d | head -1)
[ -d "$SRC/lt" ] || { echo "받은 파일에 lt 폴더가 없어요."; rm -rf "$TMP"; exit 1; }

echo "▶ 파일 덮어쓰기"
rsync -a --exclude 'config.php' "$SRC/lt/" "$WEBROOT/lt/"
mkdir -p "$SETUP_DIR"
rsync -a --exclude 'config.php' "$SRC/lt/" "$SETUP_DIR/lt/"
cp "$SRC/install.sh" "$SETUP_DIR/install.sh"

# 그누보드 쪽 파일 (리드톡 테마 · 로그인/가입 화면 · QR 로그인 · 10년 로그인 유지)
if [ -d "$SRC/root" ]; then
  echo "▶ 로그인·회원가입·QR 로그인 파일 덮어쓰기"
  rsync -a "$SRC/root/" "$WEBROOT/"
  # 휴대폰 화면도 같은 회원 스킨을 쓰게
  mkdir -p "$WEBROOT/mobile/skin/member"
  rsync -a --delete "$WEBROOT/skin/member/leadtok/" "$WEBROOT/mobile/skin/member/leadtok/"
  for d in theme/leadtok skin/member/leadtok mobile/skin/member/leadtok qrlogin; do
    chown -R ubuntu:www-data "$WEBROOT/$d"; find "$WEBROOT/$d" -type d -exec chmod 755 {} \; ; find "$WEBROOT/$d" -type f -exec chmod 644 {} \;
  done
  for f in index.php robots.txt sitemap.xml llms.txt; do [ -f "$WEBROOT/$f" ] && chown ubuntu:www-data "$WEBROOT/$f" && chmod 644 "$WEBROOT/$f"; done
  for f in a00_lt_keep.extend.php a01_lt_app.extend.php qrlogin_button.extend.php; do [ -f "$WEBROOT/extend/$f" ] && chown ubuntu:www-data "$WEBROOT/extend/$f" && chmod 644 "$WEBROOT/extend/$f"; done
  mkdir -p "$WEBROOT/data/chat_faq" && chown www-data:www-data "$WEBROOT/data/chat_faq" && chmod 755 "$WEBROOT/data/chat_faq"
fi

# 그누보드 화면(로그인·회원가입)에서도 리드톡 파비콘이 보이게
[ -f "$WEBROOT/lt/assets/icon/favicon.ico" ] && cp "$WEBROOT/lt/assets/icon/favicon.ico" "$WEBROOT/favicon.ico" && chown ubuntu:www-data "$WEBROOT/favicon.ico" && chmod 664 "$WEBROOT/favicon.ico"

echo "▶ 권한 맞추기"
chown -R ubuntu:www-data "$WEBROOT/lt"
find "$WEBROOT/lt" -type d -exec chmod 775 {} \;
find "$WEBROOT/lt" -type f -exec chmod 664 {} \;
chmod 640 "$WEBROOT/lt/config.php"
chown -R ubuntu:ubuntu "$SETUP_DIR"

echo "▶ 테이블 점검"
sudo -u www-data php "$WEBROOT/lt/install_tables.php"

# 업데이트 명령 자체도 최신으로
install -m 755 "$SRC/update.sh" /usr/local/bin/leadtok-update
VER=$(cat "$SRC/VERSION" 2>/dev/null | tr -d '[:space:]')
mkdir -p /var/lib/leadtok && echo "$VER" > "$VER_FILE"

# 5분마다 새 버전 자동 확인 (처음 한 번 등록되면 그 뒤로는 터미널 없이 자동 업데이트)
# 자동 실행: 당근 시트 확인 + 메타 리드 5분 확인 (웹훅이 빠뜨린 리드 · 연결 끊김 감지)
cat > /etc/cron.d/leadtok <<CRON
*/5 * * * * www-data /usr/bin/php $WEBROOT/lt/cron/daangn.php >> /var/log/leadtok_daangn.log 2>&1
*/5 * * * * www-data /usr/bin/php $WEBROOT/lt/cron/meta_poll.php >> /var/log/leadtok_meta_poll.log 2>&1
CRON
chmod 644 /etc/cron.d/leadtok
touch /var/log/leadtok_daangn.log /var/log/leadtok_meta_poll.log && chown www-data:www-data /var/log/leadtok_daangn.log /var/log/leadtok_meta_poll.log

if [ ! -f /etc/cron.d/leadtok-update ]; then
  echo "*/5 * * * * root /usr/local/bin/leadtok-update --auto >> /var/log/leadtok_update.log 2>&1" > /etc/cron.d/leadtok-update
  chmod 644 /etc/cron.d/leadtok-update
  echo "▶ 자동 업데이트 등록 완료 (5분마다 확인)"
fi
rm -rf "$TMP"
echo ""
echo "================================================"
echo " 리드톡 업데이트 완료!  버전: $VER"
echo "================================================"
