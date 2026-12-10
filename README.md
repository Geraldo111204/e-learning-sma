# LearnHub - E-Learning SMA

Aplikasi e-learning SMA berbasis Laravel 13 (PHP 8.4, Blade, Tailwind CSS 4).
Tiga peran: **admin**, **guru**, **siswa**.

## Menjalankan

```bash
composer install
copy .env.example .env      # lalu atur DB_DATABASE, DB_USERNAME, DB_PASSWORD
php artisan key:generate
php artisan migrate --force
php artisan db:seed         # hanya untuk data contoh
npm install
npm run build
php artisan serve
```

Akun contoh (password `password`): `admin@sekolah.test`, `guru@sekolah.test`, `siswa@sekolah.test`.

Pastikan di `.env`: `APP_LOCALE=id`, `APP_FALLBACK_LOCALE=id`, `APP_FAKER_LOCALE=id_ID`.

## Scheduler (wajib untuk quiz)

Quiz yang waktunya habis ditutup otomatis oleh perintah `quizzes:finalize-expired` setiap menit.

- Development: `php artisan schedule:work`
- Windows/XAMPP: Task Scheduler, jalankan tiap 1 menit `php.exe artisan schedule:run` (Start in: folder proyek)
- Linux: `* * * * * cd /path/proyek && php artisan schedule:run >> /dev/null 2>&1`

## Fitur utama

- **Admin**: pengguna (import guru dan siswa dari daftar "Nama, email, NIS/NIP", pencarian, reset password), mapel (dengan KKM), tahun ajaran, kelas, penempatan siswa, penugasan guru, tutup semester, kenaikan kelas (opsi salin penugasan guru), pemantauan kelengkapan nilai, absensi (rekap, ekspor, koreksi), peringatan siswa, pemberitahuan, log aktivitas.
- **Guru**: materi (berkas atau YouTube), absensi per pertemuan, tugas, quiz (pilihan ganda dan essay), bobot nilai, rekap nilai dengan UTS/UAS, KKM dan predikat, ekspor CSV dan cetak rekap, checklist kelengkapan nilai, pemberitahuan.
- **Siswa**: materi, tugas, quiz (sekali kerja, ada timer), nilai per periode dengan predikat, absensi sendiri, peringatan dari admin, pemberitahuan.

## KKM dan predikat

Setiap mata pelajaran punya **KKM** (0 sampai 100, bawaan 75) yang diatur admin di menu Mata Pelajaran. Predikat dihitung dari KKM dengan interval = (100 - KKM) / 3:

- **D**: di bawah KKM
- **C**: mulai KKM
- **B**: mulai KKM + interval
- **A**: mulai KKM + 2 x interval

Contoh KKM 75: A >= 91.67, B >= 83.33, C >= 75, D < 75. Nilai akhir di bawah KKM ditandai merah dan berbadge "Di bawah KKM" di Rekap Nilai guru dan Nilai Saya siswa. Predikat untuk nilai yang masih "Belum lengkap" bersifat sementara.

## Ekspor dan cetak rekap nilai

Di halaman Rekap Nilai guru:

- **Ekspor CSV**: berkas UTF-8 dengan BOM, pemisah titik koma, desimal koma, siap dibuka di Excel. Kolom: No, nama, tugas, quiz, UTS, UAS, nilai akhir, predikat, KKM, status KKM, kelengkapan. Sel yang diawali karakter rumus (= + - @) diberi tanda petik agar aman.
- **Cetak**: halaman khusus cetak (A4) berisi kop rekap, tabel nilai, jumlah siswa di bawah KKM, dan kolom tanda tangan guru. Tekan tombol Cetak lalu simpan sebagai PDF bila perlu.
- Guru hanya bisa mengekspor dan mencetak penugasan miliknya sendiri, termasuk periode arsip.

## Keamanan akun

- **Ganti password wajib**: akun yang dibuat admin, hasil import, atau hasil reset password ditandai `must_change_password`. Saat masuk, pengguna diarahkan ke halaman Ganti Password dan tidak bisa membuka halaman lain (kecuali Keluar) sampai password diganti. Akun lama tidak dipaksa.
- **Reset password** (menu Pengguna): admin menekan Reset password, sistem membuat password acak yang ditampilkan SEKALI di layar. Sampaikan ke pengguna; password itu tidak disimpan di log.
- **Lupa password**: di halaman masuk ada tautan "Lupa password?". Pengguna memasukkan email, lalu semua admin aktif menerima pemberitahuan "Permintaan reset password" yang tautannya membuka daftar Pengguna terfilter. Admin memverifikasi pemiliknya dan menekan Reset password. Jawaban ke pengguna selalu sama (tidak membocorkan email terdaftar), satu akun hanya bisa meminta sekali per 6 jam, dan rute dibatasi 5 permintaan per menit.
- **NIS/NIP**: kolom opsional dan unik di form pengguna dan sebagai kolom ketiga import. Bisa dicari di kotak Cari.

## Log aktivitas

Menu admin **Log Aktivitas** mencatat: tutup semester, kenaikan kelas, aktif/nonaktif akun, reset password, import akun, koreksi absensi, dan pencabutan peringatan. Bisa difilter aksi, pelaku/isi, dan tanggal. Catatan tidak bisa diubah atau dihapus lewat aplikasi.

## Pemberitahuan

Ikon lonceng di header dan menu Pemberitahuan tersedia untuk semua role. Pemberitahuan bisa ditandai dibaca satu per satu atau sekaligus.

## Kelengkapan nilai dan kenaikan kelas

Satu penugasan mengajar dianggap **lengkap** bila:

1. bobot nilai sudah disimpan dan totalnya 100%,
2. semua siswa aktif punya nilai UTS dan UAS,
3. tidak ada pengumpulan tugas terpublikasi yang belum dinilai,
4. tidak ada essay quiz yang belum dinilai,
5. tidak ada percobaan quiz kedaluwarsa yang belum ditutup.

- **Dashboard admin** menampilkan kartu Kelengkapan Nilai (jumlah lengkap, rincian masalah per guru dan mapel). Tombol **Ingatkan** mengirim pemberitahuan ke guru; guru yang sama tidak bisa diingatkan lagi dalam 12 jam.
- **Dashboard guru** menampilkan banner pengingat dari admin dan checklist kelengkapan dengan tautan langsung ke halaman yang perlu diselesaikan.
- **Kenaikan Kelas** dikunci selama masih ada penugasan yang belum lengkap (pemeriksaan juga dilakukan di server). Menu Semester hanya menampilkan peringatan dan tidak memblokir penutupan semester ganjil.
- **Salin penugasan guru** (opsional, default mati): menyalin guru dan mapel semester genap ke kelas bernama sama di tahun ajaran baru beserta bobot nilainya. Pratinjau jumlah ditampilkan sebelum dijalankan; guru nonaktif dilewati.

## Peringatan siswa

Menu admin **Peringatan Siswa** (kelompok Kesiswaan).

- **Membuat**: pilih kelas tahun ajaran aktif dulu, lalu siswa, kategori (akademik, absensi, disiplin, lainnya), tingkat (1 ringan, 2 sedang, 3 berat), dan isi peringatan. Siswa otomatis menerima pemberitahuan. Form bisa diisi otomatis lewat alamat `admin/warnings/create?student_id=..&category=..&level=..&message=..`.
- **Memantau**: daftar dengan filter siswa, kelas, kategori, tingkat, dan status. Halaman riwayat per siswa memuat semua peringatan beserta status baca dan pencabutan.
- **Mencabut**: peringatan tidak bisa dihapus. Admin hanya bisa mencabut dengan alasan; peringatan tetap tersimpan di riwayat dan siswa menerima pemberitahuan pencabutan.
- **Siswa** melihat peringatan aktif di dashboard dan di menu Peringatan Saya, lalu menekan "Saya sudah membaca" sebagai tanda terima.

## Absensi

- **Guru** (menu Absensi): buat sesi per pertemuan (nomor, tanggal, topik), isi status tiap siswa (H hadir, S sakit, I izin, A alpa; tombol "Semua hadir"), simpan, lalu **Tutup Absensi**. Setelah ditutup guru tidak bisa mengubah atau menghapus. Periode arsip hanya bisa dilihat. Rekap kehadiran per kelas dan mapel tersedia di tombol Rekap kehadiran.
- **Admin** (menu Absensi, kelompok Kesiswaan): lihat semua data dengan filter tahun ajaran, semester, kelas, mapel, siswa, dan rentang tanggal; rekap per kelas dan per siswa; **Ekspor CSV** (UTF-8 dengan BOM, pemisah titik koma, cocok dibuka di Excel). Panel **Siswa berisiko** menampilkan siswa dengan kehadiran di bawah ambang atau alpa melebihi batas, dengan tombol **Beri peringatan** yang membuka form peringatan terisi otomatis (kategori absensi).
- **Koreksi admin**: hanya untuk sesi yang sudah ditutup, lewat form yang mewajibkan alasan, nama penyetuju, dan referensi persetujuan offline (nomor atau tanggal berita acara). Sistem tidak punya alur persetujuan online: persetujuan terjadi di luar sistem dan admin hanya mencatatnya. Setiap koreksi tersimpan permanen di riwayat (menu Riwayat koreksi) dan di Log Aktivitas, dan catatan yang pernah dikoreksi diberi badge "Dikoreksi admin".
- **Siswa** (menu Absensi Saya): persentase per mapel, rincian per pertemuan, peringatan visual bila di bawah ambang, serta ringkasan di dashboard.
- Persentase hanya dihitung dari pertemuan yang sudah ditutup. Ambang diatur di `config/attendance.php` atau `.env`: `ATTENDANCE_MIN_PERCENT` (bawaan 75) dan `ATTENDANCE_MAX_ALPHA` (bawaan 3).

## Catatan penting

- **Berkas privat**: materi, lampiran tugas, dan jawaban siswa disimpan di `storage/app/private` dan hanya bisa diunduh setelah login dengan hak akses yang sesuai. Bila memiliki materi lama dari versi sebelumnya, jalankan sekali: `php artisan materials:move-to-private` (tambahkan `--dry-run` untuk simulasi).
- **Bobot nilai**: total empat komponen (Tugas, Quiz, UTS, UAS) harus 100%. Opsi "hitung 0" membuat tugas yang lewat batas tanpa pengumpulan dan quiz yang tertutup tanpa dikerjakan dihitung 0. Nilai akhir bertanda "Belum lengkap" bila ada komponen berbobot yang kosong.
- **Periode arsip**: data semester atau tahun ajaran lama hanya bisa dilihat. Quiz, bobot, absensi, dan konten periode arsip tidak bisa diubah.
- **Unique index**: satu kelas hanya punya satu guru untuk satu mapel per semester (database ikut menjaga ini).

## Tes

```bash
php artisan test
```

Tes memakai SQLite in-memory, jadi ekstensi PHP `pdo_sqlite` dan `sqlite3` harus aktif.
