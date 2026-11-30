#!/usr/bin/env bash
# Ambil source app terbaru dari GitHub lalu build APK Android + versi web (iPhone/laptop) di LXC 101 (pkbm-apk).
# Pakai (di shell Proxmox): pct exec 101 -- bash -c "curl -fsSL https://raw.githubusercontent.com/setiyawanjr95-rgb/pkbm-widya-utama/main/deploy/update-apk.sh | bash"
# Hasil: https://apk-pkbm.netwarga.my.id/pkbm-widya-utama.apk dan https://apk-pkbm.netwarga.my.id/app/
# ONLY_WEB=1 : lewati build APK, hanya build versi web.
# Log lengkap juga ditulis ke /root/update-apk.log (berguna kalau console Proxmox membeku).
set -euo pipefail
exec > >(tee /root/update-apk.log) 2>&1
echo "Mulai: $(date '+%F %T')"
trap 'echo "GAGAL di baris $LINENO (exit $?) - lihat pesan di atas"' ERR
# Lewat systemd-run/pct exec, HOME bisa kosong: git (dipakai flutter) lalu menolak /opt/flutter
export HOME=/root
export PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin
git config --global --get-all safe.directory 2>/dev/null | grep -qx /opt/flutter \
  || git config --global --add safe.directory /opt/flutter
REPO="${REPO:-setiyawanjr95-rgb/pkbm-widya-utama}"
BRANCH="${BRANCH:-main}"
APP=/opt/pkbm/app
DIST=/opt/pkbm/dist
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

curl -fsSL "https://codeload.github.com/$REPO/tar.gz/refs/heads/$BRANCH" -o "$TMP/src.tar.gz"
mkdir -p "$TMP/android"
tar -xzf "$TMP/src.tar.gz" -C "$TMP/android" --strip-components=2 --wildcards '*/android/*'
tar -xzf "$TMP/src.tar.gz" -C "$TMP" --strip-components=1 --wildcards '*/deploy/pkbm-dist-server.py' '*/deploy/apply-branding.py'

rm -rf "$APP/lib" "$APP/web" "$APP/tool" "$APP/branding" "$APP/android/app/src/main/res"
cp -r "$TMP/android/lib" "$APP/lib"
cp -r "$TMP/android/web" "$APP/web"
cp -r "$TMP/android/tool" "$APP/tool"
cp -r "$TMP/android/android/app/src/main/res" "$APP/android/app/src/main/res"   # ikon bawaan repo
cp "$TMP/android/pubspec.yaml" "$APP/pubspec.yaml"
cp "$TMP/android/android/app/src/main/AndroidManifest.xml" "$APP/android/app/src/main/AndroidManifest.xml"
cp "$TMP/android/android/app/build.gradle.kts" "$APP/android/app/build.gradle.kts"   # desugaring untuk ota_update

# Nama, warna & ikon (dari logo) sesuai Pengaturan Website > Aplikasi di panel admin
. /etc/profile.d/flutter.sh
python3 "$TMP/deploy/apply-branding.py" "$APP" "${API_URL:-https://pkbm.netwarga.my.id/api}" \
  || echo "Peringatan: branding dari panel gagal dipasang, build pakai tampilan bawaan"

# Nomor build naik tiap build (menit sejak epoch): dipakai app untuk cek update (lib/core/updater.dart)
BUILD=$(( $(date +%s) / 60 ))
VERSION_LABEL="$(TZ=Asia/Jakarta date '+%-d-%-m-%Y %H:%M')"
sed -i "s/^version: .*/version: 1.0.$BUILD+$BUILD/" "$APP/pubspec.yaml"
cat > "$APP/lib/core/build_info.dart" <<INFO
// Ditulis otomatis oleh deploy/update-apk.sh
const appBuild = $BUILD;
const appVersion = '$VERSION_LABEL';
INFO
echo "Build nomor $BUILD ($VERSION_LABEL)"

# 1) APK Android
if [ "${ONLY_WEB:-0}" != 1 ]; then
  /usr/local/bin/build-pkbm
  # Link publik (Cloudflare) memakai nama tetap, arahkan ke build terbaru
  ln -sf "$(readlink $DIST/pkbm-widya-utama-terbaru.apk)" $DIST/pkbm-widya-utama.apk
  # Info versi untuk update dari dalam app (dibaca https://apk-pkbm.netwarga.my.id/version.json)
  APK_FILE="$(readlink $DIST/pkbm-widya-utama-terbaru.apk)"
  SHA="$(sha256sum "$DIST/$APK_FILE" | cut -d' ' -f1)"
  printf '{"build": %s, "version": "%s", "apk": "%s", "sha256": "%s"}\n' \
    "$BUILD" "$VERSION_LABEL" "$APK_FILE" "$SHA" > "$DIST/version.json.baru"
  mv "$DIST/version.json.baru" "$DIST/version.json"
  cat "$DIST/version.json"
fi
# Matikan Gradle/Kotlin daemon sisa build APK (memakan ±3 GB RAM) sebelum build web
(cd "$APP/android" && ./gradlew --stop </dev/null >/dev/null 2>&1) || true
pkill -f 'GradleDaemon|KotlinCompileDaemon' 2>/dev/null || true
sleep 2
free -m

# 2) Versi web di /app/ (semua file dari server sendiri, tanpa CDN Google)
. /etc/profile.d/flutter.sh
cd "$APP"
echo "Build versi web (bisa 5-15 menit)..."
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

echo "Selesai: $(date '+%F %T')"
echo "APK    : https://apk-pkbm.netwarga.my.id/pkbm-widya-utama.apk"
echo "Web app: https://apk-pkbm.netwarga.my.id/app/  (iPhone: Safari > Bagikan > Tambahkan ke Layar Utama)"
