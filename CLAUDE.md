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

Versi web app (buat iPhone/laptop, PWA gratis tanpa akun Apple): `https://apk-pkbm.netwarga.my.id/app/` (dibangun di CT 101, disajikan `/usr/local/bin/pkbm-dist-server` port 8080).

## Deploy ke produksi (shell Proxmox node SERVER)

1. Web/API/DB: `pct exec 102 -- /usr/local/bin/update-pkbm-web` (otomatis backup DB + migrate).
2. APK + versi web. Jalanin lewat systemd biar nggak ikut mati kalau console beku, dan URL raw pakai **SHA commit** biar nggak kena cache GitHub:
   ```
   pct exec 101 -- curl -fsSL https://raw.githubusercontent.com/setiyawanjr95-rgb/pkbm-widya-utama/<SHA>/deploy/update-apk.sh -o /root/update-apk.sh
   pct exec 101 -- systemctl reset-failed pkbm-web-build
   pct exec 101 -- systemd-run --unit=pkbm-web-build /bin/bash /root/update-apk.sh
   pct exec 101 -- tail -n 8 /root/update-apk.log
   ```
   Pakai `--setenv=ONLY_WEB=1` kalau cuma mau build versi web. Log di `/root/update-apk.log` diakhiri `Selesai:` atau `GAGAL di baris ...`.
- Jangan pakai `build-pkbm` langsung, soalnya dia nge-build kode lama di `/opt/pkbm/app` dan nggak narik dari GitHub.
- Jangan pakai `cmd &` di dalam `pct exec ... bash -c`, karena prosesnya ikut mati pas sesi selesai.

## Dev lokal (laptop Fedora, tanpa sudo)

- Flutter 3.41.6 di `~/flutter` (versinya sama kayak server). Jangan upgrade ke 3.50+, soalnya versi itu butuh Gradle 9/AGP 9.
- PHP lewat podman, image `pkbm-php:8.3` (serversideup/php:8.3-cli + intl). Mount pakai `:z`, bukan `:Z`.
  - Server: dari `web/` jalanin `podman run -d --name pkbm-web-dev --user 0 -e SHOW_WELCOME_MESSAGE=false -p 8000:8000 -v $PWD:/app:z -w /app pkbm-php:8.3 php artisan serve --host 0.0.0.0 --port 8000`
  - Tes: `podman run --rm --user 0 -e SHOW_WELCOME_MESSAGE=false -v $PWD:/app:z -w /app pkbm-php:8.3 php vendor/bin/phpunit --testsuite Feature`
- App ke server lokal: `flutter run -d emulator-5554 --dart-define=API_URL=http://10.0.2.2:8000/api`. Versi web: `flutter build web --release --no-web-resources-cdn --base-href /app/`.
- `web/CLAUDE.md` itu boilerplate Laravel Boost yang nyuruh install PHP 8.5 + laravel/boost. **Jangan diikuti.**

## Status fitur (per 2026-12-04)

- Udah jalan di produksi:
  - Absen online per jadwal (hadir/izin/sakit/alpa, kolom `track_attendance`, menu Absensi + ekspor CSV di admin)
  - Link kelas online
  - Versi web/PWA buat iPhone
  - Materi H5P (upload `.h5p`, pemutar `/h5p/{id}`, skor masuk Nilai)
  - Batas upload 64 MB
- Udah jalan di produksi (sejak 2026-11-29): **mode tutor** di app. Akun `tutor`/`admin` yang login otomatis masuk tampilan tutor (`android/lib/screens/tutor/`, API `/api/tutor/*` di `TutorController`). Isinya kelola materi & tugas, nilai kiriman, isi absen, sama kirim pengumuman per kelas. Tutor cuma bisa akses mapel yang `courses.tutor_id`-nya dia (diatur admin di form Mapel → "Akun tutor"), admin bisa akses semua mapel. Soal kuis tetap diedit lewat panel admin.
- Tampilan app diatur dari panel (Pengaturan Website): logo/nama/slogan (tab Identitas), kontak bantuan (tab Kontak), warna & nama pendek (tab Aplikasi). App ngambil dari `GET /api/app-config` tiap dibuka (`lib/core/branding.dart`), jadi langsung berlaku tanpa build ulang. Ikon & nama di layar HP dibikin waktu build sama `deploy/apply-branding.py` (dipanggil `update-apk.sh`). Makanya deploy web dulu, baru build APK.
- `AppColors.primary/primaryDark/primaryDeep/primaryLight/accent` sekarang bisa berubah waktu app jalan, jadi **jangan dipakai di dalam ekspresi `const`**.
- Rekap absen, update APK dari app, dan verifikasi wajah udah di produksi (web + APK build 30-11-2026 18:12). Service `pkbm-face` di CT 102 aktif (dicek 2026-12-04).
- Rekap absen **per mapel per semester**. Semester dihitung otomatis dari tanggal (`app/Support/Semester.php`): Ganjil = Jul–Des, Genap = Jan–Jun, key `2026-1` / `2026-2`. Logika hitungnya di `app/Support/AttendanceRecap.php`. Satu pertemuan dihitung kalau udah ada absen, atau jadwal wajib absen udah selesai (alpa). Tampil di panel (menu Akademik → Rekap Absensi, plus ekspor CSV), app warga belajar (`GET /api/attendance-recap`), dan app tutor (`GET /api/tutor/courses/{id}/attendance-recap`).
- Jam pakai format 24 jam: picker panel `->native(false)->displayFormat(...)`, app maksa `alwaysUse24HourFormat` di `main.dart`.
- Update APK dari dalam app (`lib/core/updater.dart`, plugin `ota_update` 7.x, butuh desugaring di `app/build.gradle.kts`). `update-apk.sh` ngisi nomor build (menit sejak epoch) ke `lib/core/build_info.dart` + `pubspec.yaml`, terus nulis `/opt/pkbm/dist/version.json`. App ngecek file itu tiap dibuka, bisa juga lewat menu "Cek Pembaruan". Build lokal (`appBuild = 0`) nggak ngecek otomatis. Android tetap minta pengguna tekan "Instal" sekali.
- **Verifikasi wajah buat absen hadir** (semua jadwal yang wajib absen). Warga belajar daftar wajah sekali dari app (Profil → Verifikasi Wajah, plus centang persetujuan), terus admin setujui di panel (Warga Belajar → tombol Wajah). Absen hadir wajib selfie dari kamera, dan kalau nggak cocok, **absennya ditolak**. Izin/sakit nggak perlu selfie, tutor/admin tetap bisa ngisi manual. Pengenalnya OpenCV YuNet + SFace di `web/face-service/face_service.py`, jalan sebagai service `pkbm-face` di CT 102 (127.0.0.1:8765, dipasang pakai `deploy/install-face.sh`). Pencocokannya (cosine, batas `FACE_MATCH_THRESHOLD` 0.363) di `app/Support/FaceVerifier.php`. Foto disimpan di disk `local` (privat), dibuka lewat route `faces.*` khusus staf. Selfie dihapus otomatis setelah 90 hari (`attendance:prune-selfies`, cron dari install-face.sh).
- iPhone pakai PWA (gratis). Folder `android/ios/` sama workflow `.github/workflows/ios.yml` (manual) disimpan buat nanti kalau mau masuk App Store.
- **Ujian berwaktu/CBT** (di produksi sejak 2026-12-04, APK build 4-12-2026 22:25). Tabel `exams`, `exam_questions`, `exam_attempts`. Panel: Akademik → Ujian (CBT), soal + tab Pengerjaan buat nilai esai/reset. API warga belajar di `ExamController` (`/api/exams`, `/api/exam-attempts/*`), app `lib/screens/ujian_screen.dart` (menu Ujian di beranda). Tipe soal: pg, bs, isian, esai. Waktu dari server (`deadline_at` = min(mulai + durasi, tutup), toleransi 30 detik), jawaban disimpan tiap soal, lewat waktu dikumpulkan otomatis (lazy, waktu diakses). Kunci jawaban nggak pernah dikirim sebelum ditutup. Nilai masuk Grade kategori `Ujian` (percobaan terbaik). Opsi wajib verifikasi wajah pas mulai. Belum ada: bank soal, mode tutor di app buat ujian.
- **Rapor per semester** (di produksi sejak 2026-12-04, APK build 4-12-2026 22:54). Hitungnya di `app/Support/ReportCard.php`: rata-rata Tugas/Kuis/Ujian dikali bobot mapel (`courses.weight_tugas/kuis/ujian`, bawaan 30/20/50, harus total 100), kategori kosong bobotnya dibagi ke yang lain. Nilai masuk semester sesuai `grades.created_at`. Predikat A ≥ 90, B ≥ 80, C ≥ KKM (`courses.kkm`, bawaan 70), D di bawah KKM. Panel: Akademik → Rapor (filter semester + kelas, ekspor Excel lewat openspout, catatan per siswa di tabel `report_notes`), cetak di `/admin/rapor/cetak` (HTML A4, simpan PDF lewat browser). Tempat & NIP kepala buat tanda tangan ada di Pengaturan Website → tab Rapor. App: tombol Rapor di layar Nilai (`GET /api/report-card`).
- **Kenaikan kelas + riwayat kelas + import Excel** (di produksi sejak 2026-12-04, web saja). Pilihan A (disepakati 2026-12-05): siswa tetap nyambung ke mapel lewat teks `paket` + `kelas`, belum ada rombel/kelas paralel. Riwayat di `student_class_histories` (`academic_year` 2026 = 2026/2027, `result` naik/tinggal/lulus). Hook `Student::saved` nyatet kelas tahun ajaran berjalan tiap paket/kelas berubah, kenaikan kelas (`app/Support/ClassPromotion.php`, panel Akademik → Kenaikan Kelas, khusus admin) nulis riwayatnya sendiri dan nyimpen pakai `saveQuietly`. Kelas terakhir (6/9/12) = lulus → `active` false + `graduated_at`. Rapor pakai riwayat (`Student::coursesIn`, `ReportCards::roster`), jadi rapor tahun lalu tetap pakai mapel kelas lama. Import siswa: Warga Belajar → Import (`app/Support/StudentImport.php`, xlsx/csv lewat openspout, NISN lama = update tanpa ganti password).
- **Progres & syarat buka materi** (di produksi sejak 2026-12-04, APK build 4-12-2026 23:18). PDF/video selesai lewat tombol "Tandai selesai" (bukan lagi waktu dibuka). Kuis selalu selesai lewat nilai, H5P cuma kalau dikasih `learning_materials.min_score` (H5P tanpa nilai minimal tetap selesai pas dibuka). Data selesai lama tetap dihitung. Mapel bisa diset `courses.sequential` (form Mapel → "Materi harus berurutan"), materi berikutnya terkunci (API `locked`/`lock_reason`, endpoint materi balikin 423 kalau masih terkunci). Ujian bisa diset `exams.require_materials` (ujian baru bisa mulai kalau semua materi mapelnya selesai, ada `materials_remaining`). Logikanya di `app/Support/LearningProgress.php`. Panel: Akademik → Progres Belajar (siswa × materi). App tutor: tab Siswa nampilin progres materi tiap siswa.
- **Forum diskusi + timeline tenggat** (di produksi sejak 2026-12-04, APK build 4-12-2026 23:40). Forum per mapel: tabel `forum_topics` (pinned, locked, last_activity_at) + `forum_replies` (is_answer). API bareng siswa & staf di `ForumController` (`/api/forum/courses`, `/api/courses/{id}/topics`, `/api/topics/*`, `/api/replies/*`), akses siswa = mapel kelasnya, tutor = `manageableCourses()`. Foto opsional di disk `public` (`forum/{course}`). Notifikasi in-app tipe `diskusi`: topik dari tutor → semua siswa kelas, balasan → pembuat topik, tandai jawaban → penanya. App: `lib/data/forum_api.dart` (dipakai mode siswa & tutor), `lib/screens/forum_screen.dart`, tile Diskusi di beranda, ikon Diskusi di AppBar layar mapel (siswa & tutor). Panel: Akademik → Diskusi (sematkan/kunci/hapus, lihat balasan). Timeline: `GET /api/timeline` (tugas + ujian, 14 hari ke belakang, status selesai/terlambat/akan_datang/menunggu), beranda "Tenggat Terdekat" + `lib/screens/timeline_screen.dart`.
- **Yang masih nunggu (per 2026-12-04 malam):**
  - Laporan: tawaran update APK 4-12-2026 23:40 nggak muncul di HP. Server udah dicek aman (`version.json` nggak ke-cache, APK di server udah berisi fitur forum/timeline). Dugaan penyebabnya: app cuma ngecek update pas dibuka dari nol (`AppUpdater.checkOnStartup()` di `splash_screen.dart`), jadi kalau app dibuka lagi dari daftar aplikasi terbaru, pengecekannya nggak jalan. Lagi nunggu hasil tes pengguna lewat Profil → Cek Pembaruan. Kalau versi di Profil lebih tua dari 30-11-2026, berarti HP itu belum punya updater, jadi harus instal manual sekali.
  - Usulan yang belum disetujui: cek update juga tiap app balik dari latar belakang (`AppLifecycleState.resumed`), maksimal sekali per 30 menit.
  - Batasan forum: tutor belum dapet notifikasi kalau siswa nanya (notifikasi app baru buat siswa, nunggu FCM). Postingan belum bisa diedit, belum ada like/reaksi.
  - Batasan lama: CBT belum punya bank soal dan belum ada di app tutor. Rapor belum punya deskripsi Kurikulum Merdeka, sikap, dan wali kelas. Kenaikan kelas belum ada rombel paralel. `AttendanceRecap` masih pakai daftar siswa aktif sekarang per kelompok.
- Berikutnya (urutan rekomendasi 2026-12-04): push FCM (nunggu pengguna bikin project Firebase, file konfigurasinya ditaruh langsung di server, jangan lewat chat), materi offline (PDF/video disimpan di HP).

## Catatan kerja

- Web console Proxmox suka motong paste yang panjang: kasih perintah 1 baris, atau `curl ... | bash` dari repo.
- `pct exec` butuh path lengkap (misalnya `/usr/local/bin/build-pkbm`).
- Perintah `flutter` di dalam script harus pakai `</dev/null`.
- Jangan pernah minta atau menulis token, password, atau isi `.env` ke chat maupun ke repo.
- Komunikasi pakai bahasa Indonesia santai. Sebelum eksekusi, kasih opsi plus-minus dan rekomendasi.
