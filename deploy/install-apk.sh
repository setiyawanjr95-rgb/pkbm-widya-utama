#!/usr/bin/env bash
# =====================================================================
#  Setup kontainer build APK PKBM Widya Utama (jalankan di host Proxmox)
#  Pakai: bash <(curl -fsSL https://raw.githubusercontent.com/setiyawanjr95-rgb/pkbm-widya-utama/main/deploy/install-apk.sh)
#  IP statis: IP_CONFIG="192.168.101.6/24,gw=192.168.101.1" bash <(curl -fsSL ...)
# =====================================================================
set -euo pipefail

# ---------- Konfigurasi (boleh diubah lewat env) ----------
REPO="${REPO:-setiyawanjr95-rgb/pkbm-widya-utama}"
BRANCH="${BRANCH:-main}"
CTID="${CTID:-101}"
CT_HOSTNAME="pkbm-apk"
CORES="${CORES:-4}"
RAM_MB="${RAM_MB:-6144}"      # build Android butuh RAM lumayan, minimal 4096
SWAP_MB=2048
DISK_GB="${DISK_GB:-40}"
STORAGE="${STORAGE:-local-lvm}"
TPL_STORAGE="${TPL_STORAGE:-local}"
BRIDGE="${BRIDGE:-vmbr0}"
IP_CONFIG="${IP_CONFIG:-dhcp}"
FLUTTER_VERSION="${FLUTTER_VERSION:-3.41.6}"
CMDTOOLS_ZIP="commandlinetools-linux-11076708_latest.zip"
CT_PASSWORD="$(openssl rand -hex 6)"
# ---------------------------------------------------------

log() { echo -e "\n\033[1;34m==> $*\033[0m"; }

if pct status "$CTID" >/dev/null 2>&1; then
  # Pengaman: jangan pernah menimpa kontainer lain yang kebetulan memakai ID ini
  EXISTING_HOST="$(pct config "$CTID" | awk '/^hostname:/ {print $2}')"
  if [ "$EXISTING_HOST" != "$CT_HOSTNAME" ]; then
    echo "Kontainer $CTID sudah dipakai '$EXISTING_HOST', bukan $CT_HOSTNAME. Batal."
    echo "Pakai ID lain, contoh: CTID=105 bash <(curl -fsSL ...)"
    exit 1
  fi
  log "Kontainer $CTID ($CT_HOSTNAME) sudah ada, lanjut instalasi di dalamnya"
  CT_PASSWORD="(tidak berubah)"
  pct status "$CTID" | grep -q running || pct start "$CTID"
else
  log "Kontainer baru: ID $CTID, hostname $CT_HOSTNAME"
  pveam update >/dev/null
  TPL="$(pveam available --section system | awk '/debian-12-standard/ {print $2}' | sort -V | tail -1)"
  [ -n "$TPL" ] || { echo "Template Debian 12 tidak ditemukan"; exit 1; }
  pveam list "$TPL_STORAGE" | grep -q "$TPL" || pveam download "$TPL_STORAGE" "$TPL"
  pct create "$CTID" "$TPL_STORAGE:vztmpl/$TPL" \
    --hostname "$CT_HOSTNAME" --cores "$CORES" --memory "$RAM_MB" --swap "$SWAP_MB" \
    --rootfs "$STORAGE:$DISK_GB" \
    --net0 "name=eth0,bridge=$BRIDGE,ip=$IP_CONFIG" \
    --unprivileged 1 --features nesting=1 --onboot 1 \
    --password "$CT_PASSWORD" \
    --description "Build server APK PKBM Widya Utama (Flutter + Android SDK) + cloudflared. APK: http://IP:8080/"
  pct start "$CTID"
fi

log "Menunggu jaringan kontainer"
for i in $(seq 1 60); do
  if pct exec "$CTID" -- bash -c "getent hosts deb.debian.org >/dev/null && ip -4 addr show eth0 | grep -q inet"; then break; fi
  sleep 2
done

cat > /tmp/pkbm-ct-setup-apk.sh <<'CTSETUP'
set -euo pipefail
export DEBIAN_FRONTEND=noninteractive HOME=/root
export PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin
export LC_ALL=C.UTF-8 LANG=C.UTF-8
log() { echo -e "\n\033[1;34m==> $*\033[0m"; }

log "Install paket dasar"
apt-get update -q
apt-get install -y -q curl git unzip xz-utils zip ca-certificates gnupg openjdk-17-jdk-headless python3 >/dev/null
timedatectl set-timezone Asia/Jakarta 2>/dev/null || ln -sf /usr/share/zoneinfo/Asia/Jakarta /etc/localtime

log "Install cloudflared (token tunnel dipasang terpisah)"
if ! command -v cloudflared >/dev/null; then
  mkdir -p --mode=0755 /usr/share/keyrings
  curl -fsSL https://pkg.cloudflare.com/cloudflare-main.gpg -o /usr/share/keyrings/cloudflare-main.gpg
  echo "deb [signed-by=/usr/share/keyrings/cloudflare-main.gpg] https://pkg.cloudflare.com/cloudflared bookworm main" > /etc/apt/sources.list.d/cloudflared.list
  apt-get update -q && apt-get install -y -q cloudflared >/dev/null
fi

log "Install Flutter $FLUTTER_VERSION (lama, tergantung internet)"
if [ ! -x /opt/flutter/bin/flutter ]; then
  curl -fL --retry 3 -o /tmp/flutter.tar.xz \
    "https://storage.googleapis.com/flutter_infra_release/releases/stable/linux/flutter_linux_${FLUTTER_VERSION}-stable.tar.xz"
  tar -xf /tmp/flutter.tar.xz -C /opt && rm /tmp/flutter.tar.xz
fi
git config --global --add safe.directory '*'

log "Install Android SDK"
export ANDROID_HOME=/opt/android-sdk
if [ ! -x $ANDROID_HOME/cmdline-tools/latest/bin/sdkmanager ]; then
  mkdir -p $ANDROID_HOME/cmdline-tools
  curl -fL --retry 3 -o /tmp/cmdtools.zip "https://dl.google.com/android/repository/${CMDTOOLS_ZIP}"
  rm -rf /tmp/cmdtools && unzip -q /tmp/cmdtools.zip -d /tmp/cmdtools
  mv /tmp/cmdtools/cmdline-tools $ANDROID_HOME/cmdline-tools/latest
  rm -rf /tmp/cmdtools /tmp/cmdtools.zip
fi
cat > /etc/profile.d/flutter.sh <<'ENV'
export ANDROID_HOME=/opt/android-sdk
export ANDROID_SDK_ROOT=/opt/android-sdk
export JAVA_HOME=/usr/lib/jvm/java-17-openjdk-amd64
export PATH=/opt/flutter/bin:/opt/android-sdk/cmdline-tools/latest/bin:/opt/android-sdk/platform-tools:$PATH
ENV
. /etc/profile.d/flutter.sh
yes | sdkmanager --licenses >/dev/null 2>&1 || true
sdkmanager "platform-tools" "platforms;android-36" "build-tools;36.0.0" "ndk;28.2.13676358" </dev/null >/dev/null
flutter config --no-analytics --android-sdk "$ANDROID_HOME" </dev/null >/dev/null
flutter precache --android </dev/null >/dev/null
yes | flutter doctor --android-licenses >/dev/null 2>&1 || true

log "Ambil source aplikasi dari GitHub ($REPO@$BRANCH)"
mkdir -p /opt/pkbm/dist
rm -rf /opt/pkbm/app && mkdir -p /opt/pkbm/app
curl -fsSL "https://codeload.github.com/$REPO/tar.gz/refs/heads/$BRANCH" | tar -xz -C /opt/pkbm/app --strip-components=2 --wildcards '*/android/*'
sed -i 's/^org.gradle.jvmargs=.*/org.gradle.jvmargs=-Xmx4G -XX:MaxMetaspaceSize=1G -XX:+HeapDumpOnOutOfMemoryError/' /opt/pkbm/app/android/gradle.properties
printf 'REPO=%s\nBRANCH=%s\n' "$REPO" "$BRANCH" > /etc/pkbm-apk.conf

# build-pkbm: build APK + link publik (nama tetap untuk Cloudflare)
cat > /usr/local/bin/build-pkbm <<'BUILD'
#!/usr/bin/env bash
set -euo pipefail
. /etc/profile.d/flutter.sh
cd /opt/pkbm/app
flutter pub get </dev/null
flutter build apk --release </dev/null
mkdir -p /opt/pkbm/dist
STAMP=$(date +%Y%m%d-%H%M)
cp build/app/outputs/flutter-apk/app-release.apk /opt/pkbm/dist/pkbm-widya-utama-$STAMP.apk
ln -sf pkbm-widya-utama-$STAMP.apk /opt/pkbm/dist/pkbm-widya-utama-terbaru.apk
ln -sf pkbm-widya-utama-$STAMP.apk /opt/pkbm/dist/pkbm-widya-utama.apk
ls -1t /opt/pkbm/dist/pkbm-widya-utama-2*.apk | tail -n +6 | xargs -r rm -f   # simpan 5 build terakhir
IP=$(hostname -I | awk '{print $1}')
echo "APK siap: http://$IP:8080/pkbm-widya-utama.apk"
echo "Publik  : https://apk-pkbm.netwarga.my.id/pkbm-widya-utama.apk"
BUILD
chmod +x /usr/local/bin/build-pkbm

log "Server download APK di port 8080"
cat > /etc/systemd/system/pkbm-apk-server.service <<'SVC'
[Unit]
Description=Download APK PKBM Widya Utama (port 8080)
After=network-online.target

[Service]
ExecStart=/usr/bin/python3 -m http.server 8080 --directory /opt/pkbm/dist
Restart=always

[Install]
WantedBy=multi-user.target
SVC
systemctl daemon-reload
systemctl enable --now pkbm-apk-server >/dev/null 2>&1

log "Build APK pertama (10-20 menit)"
/usr/local/bin/build-pkbm
CTSETUP

pct push "$CTID" /tmp/pkbm-ct-setup-apk.sh /root/pkbm-ct-setup-apk.sh
rm -f /tmp/pkbm-ct-setup-apk.sh
pct exec "$CTID" -- env REPO="$REPO" BRANCH="$BRANCH" FLUTTER_VERSION="$FLUTTER_VERSION" CMDTOOLS_ZIP="$CMDTOOLS_ZIP" \
  bash /root/pkbm-ct-setup-apk.sh </dev/null

CT_IP="$(pct exec "$CTID" -- bash -c "ip -4 -o addr show eth0 | awk '{print \$4}' | cut -d/ -f1")"
cat <<DONE

=====================================================================
 Server APK PKBM siap!
 Kontainer    : $CTID ($CT_HOSTNAME), IP $CT_IP
 Root CT      : password $CT_PASSWORD   (simpan baik-baik)
 Download lokal: http://$CT_IP:8080/pkbm-widya-utama.apk
 Build ulang  : pct exec $CTID -- /usr/local/bin/build-pkbm
 Update+build : pct exec $CTID -- bash -c "curl -fsSL https://raw.githubusercontent.com/$REPO/$BRANCH/deploy/update-apk.sh | bash"

 Cloudflare tunnel (connector lama ikut hilang):
 Zero Trust > Networks > Tunnels > tunnel lama > Configure > pilih Debian,
 salin perintah "sudo cloudflared service install <token>", lalu jalankan
 di shell Proxmox (tanpa sudo):
   pct exec $CTID -- cloudflared service install <token-dari-dashboard>
 Cek Public Hostname: apk-pkbm -> http://localhost:8080,
 pkbm -> http://<IP pkbm-web>:80
=====================================================================
DONE
