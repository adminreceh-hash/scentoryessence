# README EXPORT — Persiapan Database IR Parfum di InfinityFree

Panduan membuat database di InfinityFree dan mengimpor file export IR Parfum.
Tanggal penyusunan: 29 November 2026.

## File yang disediakan

| File | Isi |
|---|---|
| `ir_parfum_infinityfree_schema.sql` | Struktur lengkap 37 tabel + 40 foreign key + index/unique. Tanpa data, tanpa akun, tanpa kredensial. |
| `ir_parfum_infinityfree_seed.sql` | 11 bahan master (materials) + 16 pengaturan default (pengaturan). Tanpa akun/password. |

## 1. Membuat database di InfinityFree

1. Login ke **Control Panel (vPanel)** InfinityFree di https://infinityfree.com/panel.
2. Buka menu **MySQL Databases**.
3. Klik **Create Database**. Catat **tiga nilai yang muncul/digunakan**:
   - **MySQL Host** — contoh format `sqlXXX.infinityfree.com` (BUKAN `localhost`).
   - **Database Name** — nama ber-prefiks akun (mis. `if0_XXXXX_irparfum`).
   - **MySQL Username** — umumnya sama dengan username akun.
4. Password database = **password vPanel/FTP** akun Anda (dipakai juga sebagai `DB_PASS`).
5. Buka **phpMyAdmin** (tombol dari vPanel) → pilih database yang baru dibuat.

## 2. Mengimpor schema

1. Di phpMyAdmin, pastikan database target terpilih.
2. Menu **Import** → pilih file `ir_parfum_infinityfree_schema.sql`.
3. Format: SQL, karakter set: **utf-8** (atau utf8mb4 bila tersedia).
4. Klik **Go**. Hasil yang diharapkan: 37 tabel dibuat tanpa error.
5. Verifikasi cepat: tabel `users`, `resellers`, `media`, `schema_migrations` ada.

## 3. Mengimpor seed

1. Menu **Import** → pilih file `ir_parfum_infinityfree_seed.sql`.
2. Klik **Go**.
3. Verifikasi: `materials` = 11 baris, `pengaturan` = 16 baris.

## 4. Membuat akun Owner pertama (aman)

File export **sengaja tidak menyertakan akun apa pun**. Buat Owner manual:

1. Generate hash password bcrypt di komputer lokal Anda:
   ```bash
   php -r "echo password_hash('PASSWORD_ANDA_MINIMAL_12_KARAKTER', PASSWORD_DEFAULT), PHP_EOL;"
   ```
2. Di phpMyAdmin → tab **SQL**, jalankan (ganti nilai sesuai keinginan Anda):
   ```sql
   INSERT INTO `users` (`username`, `password`, `nama_lengkap`, `email`, `role`)
   VALUES ('owner', 'HASIL_HASH_BCRYPT', 'Pemilik IR Parfum', 'email@anda.com', 'admin');
   ```
3. Login ke aplikasi dengan username & password yang Anda pilih.

## 5. Mengonfigurasi aplikasi untuk database online

1. Di file manager InfinityFree (htdocs), buat/isi file `.env`:

   ```
   APP_ENV=production
   DB_HOST=sqlXXX.infinityfree.com   ← dari vPanel (MySQL Host)
   DB_NAME=if0_XXXXX_irparfum        ← dari vPanel (Database Name)
   DB_USER=if0_XXXXX                 ← dari vPanel (MySQL Username)
   DB_PASS=password_vpanel_anda      ← password vPanel/FTP Anda
   ```

   (Nilai di atas hanya format contoh — isi dengan nilai asli dari vPanel Anda.)

2. Pastikan file `.env` berada di root htdocs dan **tidak** dibagikan ke publik
   (aplikasi sudah memblokir akses dotfile via `.htaccess`; jangan ubah itu).
3. Aktifkan **SSL** di vPanel (menu SSL/HTTPS) agar cookie session `Secure` & HSTS aktif.
4. Setelah deploy, verifikasi ekstensi & HTTPS dengan `phpinfo()` sekali, lalu hapus
   file tersebut (ekstensi wajib: pdo_mysql, fileinfo; opsional: gd; mbstring & openssl
   untuk installer — installer CLI tidak dipakai di InfinityFree).

## 6. Verifikasi setelah import

- Login ke aplikasi dengan akun Owner (langkah 4).
- Buka Dashboard, Pengaturan (16 nilai tampil), Master Material (11 bahan tampil).
- Uji unggah 1 gambar di Media & Gambar (memastikan `storage/media/` writable).
- Buka landing page publik (index.php).
- Cek error log aplikasi tidak memuat galat DB.

## Catatan keamanan

- Jangan pernah menyimpan password database di file SQL, screenshot, atau dokumentasi.
- Password minimal 12 karakter untuk semua akun (aplikasi menegakkan ini saat membuat
  staf baru; untuk akun Owner pertama ikuti aturan yang sama).
- Jangan mengimpor dump legacy `migration.sql`/`scentory_essence.sql` (mengandung
  kredensial lama dan tidak kompatibel lintas versi).
