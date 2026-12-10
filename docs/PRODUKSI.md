# Panduan produksi LearnHub SMA

## 1. Pengaturan .env wajib sebelum dipakai sekolah

- `APP_ENV=production` dan `APP_DEBUG=false` (jangan pernah menyalakan debug di produksi).
- `APP_URL` diisi alamat sebenarnya. Bila diawali `https://`, aplikasi otomatis memaksa semua tautan memakai HTTPS. Bila sekolah memakai HTTP biasa (jaringan lokal), isi `http://...` dan fitur ini tidak aktif.
- `SESSION_DRIVER=database` (tabel `sessions` dibuat oleh migration).
- `SESSION_SECURE_COOKIE=true` HANYA bila situs memakai HTTPS. Di HTTP biasa, login akan gagal bila opsi ini aktif.
- `LOG_LEVEL=warning` supaya log tidak membengkak.
- `DB_*` diisi akun database khusus aplikasi (bukan root) dengan password kuat.
- `TRUSTED_PROXIES` diisi IP proxy/load balancer bila ada (atau `*` bila semua dipercaya).
- Opsional: `ATTENDANCE_MIN_PERCENT`, `ATTENDANCE_MAX_ALPHA`, `BACKUP_KEEP`, `BACKUP_MYSQLDUMP`, `BACKUP_PATH`.
- Setelah mengubah .env jalankan: `php artisan config:clear` lalu (opsional) `php artisan config:cache`.
- Pastikan `php artisan migrate --force` sudah dijalankan dan tabel `sessions` ada.

## 2. HTTPS

- Pasang sertifikat (Let's Encrypt atau sertifikat sekolah) di web server dan arahkan HTTP ke HTTPS.
- Setelah HTTPS aktif: ubah `APP_URL` ke `https://...`, aktifkan `SESSION_SECURE_COOKIE=true`, lalu `php artisan config:clear`.
- Aplikasi mengirim header HSTS hanya bila permintaan memakai HTTPS.

## 3. Scheduler (wajib)

Satu entri scheduler menjalankan dua tugas: penutupan quiz kedaluwarsa (tiap menit) dan backup harian (02:00).

- Linux: `* * * * * cd /path/proyek && php artisan schedule:run >> /dev/null 2>&1`
- Windows: Task Scheduler, tiap 1 menit, `php.exe artisan schedule:run`, Start in folder proyek.

## 4. Backup dan pemulihan

- Perintah manual: `php artisan backup:run`. Hasil: `storage/backups/backup_YYYYMMDD_HHMMSS.zip`.
- Isi paket: `database.sql` (atau `database.sqlite`), folder `files/` (materi, lampiran tugas, jawaban siswa), dan `manifest.txt`.
- Paket terbaru yang disimpan diatur `BACKUP_KEEP` (bawaan 14).
- MySQL butuh `mysqldump`. Bila tidak ada di PATH, isi `BACKUP_MYSQLDUMP` dengan path lengkap. Ekstensi PHP `zip` harus aktif.
- Salin paket secara berkala ke tempat lain (disk eksternal atau penyimpanan awan). Backup di server yang sama tidak melindungi dari kerusakan server.
- Pemulihan database: `mysql -u USER -p e_learning_sma < database.sql`. Pemulihan berkas: salin isi folder `files/` ke `storage/app/private/`.
- Uji pemulihan di komputer lain minimal sekali sebelum go-live.

## 5. Web server dan PHP

- Document root harus `public/`. Folder lain tidak boleh bisa diakses dari web.
- Batas unggah: `upload_max_filesize` dan `post_max_size` minimal 12M (aplikasi membatasi 10 MB per berkas). Nginx: `client_max_body_size 12m;`
- Izin tulis hanya untuk `storage/` dan `bootstrap/cache/`.
- Aplikasi mengirim header X-Frame-Options, X-Content-Type-Options, Referrer-Policy, Permissions-Policy. CSP belum dipasang karena aplikasi memakai skrip inline.

## 6. Keamanan akun

- Login dibatasi 5 percobaan per menit per kombinasi email dan IP.
- Akun nonaktif langsung keluar di halaman mana pun. Sesi di perangkat lain putus otomatis bila password diganti atau direset; sesi yang dipakai untuk mengganti tetap hidup.
- Password awal dan hasil reset wajib diganti saat masuk pertama.
- Semua aksi sensitif tercatat di menu Log Aktivitas.
