#!/usr/bin/env bash
# Pasang service pengenal wajah untuk absen (sekali saja) di LXC 102 (pkbm-web).
# Pakai (di shell Proxmox), SETELAH update-pkbm-web supaya folder face-service sudah ada:
#   pct exec 102 -- bash -c "curl -fsSL https://raw.githubusercontent.com/setiyawanjr95-rgb/pkbm-widya-utama/<SHA>/deploy/install-face.sh | bash"
# Hasil: service systemd "pkbm-face" di 127.0.0.1:8765 (tidak dibuka ke luar), dipanggil Laravel.
# Aman dijalankan ulang.
set -euo pipefail
export HOME=/root PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin
APP=/var/www/pkbm
BASE=/opt/pkbm-face
SRC="$APP/face-service"
ZOO=https://github.com/opencv/opencv_zoo/raw/main/models

[ -f "$SRC/face_service.py" ] || { echo "GAGAL: $SRC belum ada, jalankan update-pkbm-web dulu"; exit 1; }

echo "== Paket Python"
apt-get update -q >/dev/null
DEBIAN_FRONTEND=noninteractive apt-get install -y -q python3-venv python3-pip curl >/dev/null

echo "== Virtualenv + OpenCV"
mkdir -p "$BASE/models"
[ -x "$BASE/venv/bin/python" ] || python3 -m venv "$BASE/venv"
"$BASE/venv/bin/pip" install -q --upgrade pip
"$BASE/venv/bin/pip" install -q -r "$SRC/requirements.txt"

echo "== Model wajah (OpenCV Zoo: YuNet + SFace)"
get_model() {  # $1 = folder di zoo, $2 = nama file, $3 = ukuran minimal (byte)
  local f="$BASE/models/$2"
  if [ ! -s "$f" ] || [ "$(stat -c %s "$f")" -lt "$3" ]; then
    curl -fsSL "$ZOO/$1/$2" -o "$f.baru"
    [ "$(stat -c %s "$f.baru")" -ge "$3" ] || { echo "GAGAL: unduhan $2 terlalu kecil"; exit 1; }
    mv "$f.baru" "$f"
  fi
}
get_model face_detection_yunet face_detection_yunet_2023mar.onnx 200000
get_model face_recognition_sface face_recognition_sface_2021dec.onnx 30000000
chown -R www-data:www-data "$BASE"

echo "== Service systemd pkbm-face"
cat > /etc/systemd/system/pkbm-face.service <<SVC
[Unit]
Description=Pengenal wajah absen PKBM (127.0.0.1:8765)
After=network.target

[Service]
User=www-data
Environment=FACE_MODEL_DIR=$BASE/models
Environment=FACE_HOST=127.0.0.1
Environment=FACE_PORT=8765
ExecStart=$BASE/venv/bin/python $SRC/face_service.py
Restart=always
RestartSec=3
MemoryMax=1G

[Install]
WantedBy=multi-user.target
SVC
systemctl daemon-reload
systemctl enable pkbm-face >/dev/null 2>&1
systemctl restart pkbm-face

echo "== update-pkbm-web ikut restart pkbm-face"
if ! grep -q pkbm-face /usr/local/bin/update-pkbm-web; then
  sed -i 's|^php artisan up$|systemctl restart pkbm-face 2>/dev/null \|\| true\nphp artisan up|' /usr/local/bin/update-pkbm-web
fi

echo "== Hapus selfie absen > 90 hari tiap malam"
echo "15 3 * * * www-data cd $APP && php artisan attendance:prune-selfies --days=90 >/dev/null 2>&1" > /etc/cron.d/pkbm-face

echo "== Cek service"
for i in 1 2 3 4 5 6 7 8 9 10; do
  if curl -fsS http://127.0.0.1:8765/health >/dev/null 2>&1; then
    echo "OK: pkbm-face jalan"
    echo "Selesai."
    exit 0
  fi
  sleep 2
done
echo "GAGAL: pkbm-face belum jalan. Cek: journalctl -u pkbm-face -n 30"
exit 1
