#!/usr/bin/env bash
# Ambil source app terbaru dari GitHub lalu build APK Android + versi web (iPhone/laptop) di LXC 101 (pkbm-apk).
# Pakai (di shell Proxmox): pct exec 101 -- bash -c "curl -fsSL https://raw.githubusercontent.com/setiyawanjr95-rgb/pkbm-widya-utama/main/deploy/update-apk.sh | bash"
# Hasil: https://apk-pkbm.netwarga.my.id/pkbm-widya-utama.apk dan https://apk-pkbm.netwarga.my.id/app/
set -euo pipefail
REPO="${REPO:-setiyawanjr95-rgb/pkbm-widya-utama}"
BRANCH="${BRANCH:-main}"
APP=/opt/pkbm/app
DIST=/opt/pkbm/dist
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

curl -fsSL "https://codeload.github.com/$REPO/tar.gz/refs/heads/$BRANCH" -o "$TMP/src.tar.gz"
mkdir -p "$TMP/android"
tar -xzf "$TMP/src.tar.gz" -C "$TMP/android" --strip-components=2 --wildcards '*/android/*'
tar -xzf "$TMP/src.tar.gz" -C "$TMP" --strip-components=1 --wildcards '*/deploy/pkbm-dist-server.py'

rm -rf "$APP/lib" "$APP/web"
cp -r "$TMP/android/lib" "$APP/lib"
cp -r "$TMP/android/web" "$APP/web"
cp "$TMP/android/pubspec.yaml" "$APP/pubspec.yaml"
cp "$TMP/android/android/app/src/main/AndroidManifest.xml" "$APP/android/app/src/main/AndroidManifest.xml"

# 1) APK Android
/usr/local/bin/build-pkbm
# Link publik (Cloudflare) memakai nama tetap, arahkan ke build terbaru
ln -sf "$(readlink $DIST/pkbm-widya-utama-terbaru.apk)" $DIST/pkbm-widya-utama.apk

# 2) Versi web di /app/ (semua file dari server sendiri, tanpa CDN Google)
. /etc/profile.d/flutter.sh
cd "$APP"
flutter build web --release --no-web-resources-cdn --base-href /app/ </dev/null
rm -rf "$DIST/app.baru" "$DIST/app.lama"
cp -r build/web "$DIST/app.baru"
[ -d "$DIST/app" ] && mv "$DIST/app" "$DIST/app.lama"
mv "$DIST/app.baru" "$DIST/app"
rm -rf "$DIST/app.lama"

# 3) Server port 8080: tipe .wasm benar + no-cache supaya update langsung terpakai
install -m 755 "$TMP/deploy/pkbm-dist-server.py" /usr/local/bin/pkbm-dist-server
mkdir -p /etc/systemd/system/pkbm-apk-server.service.d
cat > /etc/systemd/system/pkbm-apk-server.service.d/override.conf <<'SVC'
[Service]
ExecStart=
ExecStart=/usr/bin/python3 /usr/local/bin/pkbm-dist-server /opt/pkbm/dist 8080
SVC
systemctl daemon-reload
systemctl restart pkbm-apk-server

echo "APK    : https://apk-pkbm.netwarga.my.id/pkbm-widya-utama.apk"
echo "Web app: https://apk-pkbm.netwarga.my.id/app/  (iPhone: Safari > Bagikan > Tambahkan ke Layar Utama)"
