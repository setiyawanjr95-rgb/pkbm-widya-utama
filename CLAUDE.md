# PKBM Widya Utama

Aplikasi pendidikan PKBM Widya Utama.

- `web/` — Laravel + Filament (panel admin, website publik, API).
- `android/` — aplikasi Flutter untuk warga belajar.
- `deploy/` — script instalasi di Proxmox.

## Server

Proxmox node **SERVER** (akses lewat `pve3.netwarga.my.id`):

| CT | Nama | IP | Isi |
|----|------|----|-----|
| 102 | pkbm-web | 192.168.100.7 | nginx + PHP 8.3 + MariaDB. App di `/var/www/pkbm`, update pakai `/usr/local/bin/update-pkbm-web` |
| 101 | pkbm-apk | 192.168.100.6 | Flutter + Android SDK. Build pakai `/usr/local/bin/build-pkbm`, APK di `/opt/pkbm/dist` (port 8080) |

Akses publik lewat Cloudflare tunnel `pkbm` (connector jalan di CT 102):

- `pkbm.netwarga.my.id` → `192.168.100.7:80`
- `apk-pkbm.netwarga.my.id` → `192.168.100.6:8080`

## Catatan kerja

- Web console Proxmox suka motong paste yang panjang: kasih perintah 1 baris, atau `curl ... | bash` dari repo.
- `pct exec` butuh path lengkap (misalnya `/usr/local/bin/build-pkbm`).
- Perintah `flutter` di dalam script harus pakai `</dev/null`.
- Jangan pernah minta atau menulis token, password, atau isi `.env` ke chat maupun ke repo.
- Komunikasi pakai bahasa Indonesia santai. Sebelum eksekusi, kasih opsi plus-minus dan rekomendasi.
