#!/bin/bash
# =====================================================================
#  리드톡 업데이트  —  코디야 서버에서:  sudo leadtok-update
#  GitHub(akadisme/leadtok) 최신 파일을 받아 /var/www/leadtok/lt 에 덮어쓰고
#  권한 맞추기 + 테이블 점검까지 자동으로 해요. (config.php·DB·설정은 그대로)
# =====================================================================
set -e
REPO="akadisme/leadtok"
WEBROOT="/var/www/leadtok"
SETUP_DIR="/home/ubuntu/leadtok_setup"

if [ "$(id -u)" -ne 0 ]; then echo "sudo 를 붙여서 실행해 주세요: sudo leadtok-update"; exit 1; fi
if [ ! -f "$WEBROOT/data/dbconfig.php" ]; then
  echo "리드톡이 아직 설치되지 않았어요. 먼저 설치를 끝내 주세요: sudo bash $SETUP_DIR/install.sh"; exit 1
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
VER=$(cat "$SRC/VERSION" 2>/dev/null || echo "-")
rm -rf "$TMP"
echo ""
echo "================================================"
echo " 리드톡 업데이트 완료!  버전: $VER"
echo "================================================"
