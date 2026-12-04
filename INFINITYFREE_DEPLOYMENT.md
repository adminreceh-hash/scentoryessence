# INFINITYFREE DEPLOYMENT GUIDE — IR PARFUM

Panduan lengkap deploy project IR Parfum ke InfinityFree, dari awal sampai akhir.
Tanggal: 29 November 2026. Fakta hosting bersumber dari dokumentasi resmi InfinityFree (KB 122048, 49340, 49316, 49308, 49323, 49330, 49331, 49339, 49342, 49353) yang diverifikasi pada tanggal audit.

## 0. PRASYARAT & KONDISI PROJECT

- Project utama = folder `C:\laragon\www\irparfum2` (105 file, ±2,01 MB) — **tidak ada folder dist**; upload langsung isi folder ini ke `htdocs`.
- PHP target: **8.4** (tersedia di InfinityFree, tidak bisa dipilih versi lain di akun gratis).
- Database: MySQL/MariaDB via **vPanel**; PDO tersedia.
- Tidak ada kebutuhan SSH, cron, Composer, atau PHP `mail()` (aplikasi tidak memakainya).

## 1. MEMBUAT DATABASE (vPanel)

1. Login https://infinityfree.com/panel → **MySQL Databases**.
2. Klik **Create Database**. Catat:
   - **MySQL Host** (mis. `sqlXXX.infinityfree.com`) — **BUKAN localhost**.
   - **Database Name** (ber-prefiks akun).
   - **MySQL Username**.
   - **Password database = password vPanel/FTP Anda**.
3. Buka **phpMyAdmin** dari vPanel → pilih database baru.

## 2. IMPORT SCHEMA & SEED

1. phpMyAdmin → **Import** → pilih `database/exports/ir_parfum_infinityfree_schema.sql` (format SQL, charset utf-8) → **Go**.
   - Hasil: **37 tabel**, 40 FK, index & unique lengkap. Tanpa data.
2. Import lagi → `database/exports/ir_parfum_infinityfree_seed.sql` → **Go**.
   - Hasil: 11 bahan master (`materials`), 16 pengaturan (`pengaturan`).
3. Verifikasi: tabel `users` (0 baris), `resellers` (0), `schema_migrations` ada.

## 3. MEMBUAT AKUN OWNER PERTAMA (tanpa SSH/CLI)

1. Generate hash bcrypt di komputer lokal:
   ```bash
   php -r "echo password_hash('PASSWORD_MINIMAL_12_KARAKTER', PASSWORD_DEFAULT), PHP_EOL;"
   ```
2. phpMyAdmin → tab **SQL**:
   ```sql
   INSERT INTO `users` (`username`, `password`, `nama_lengkap`, `email`, `role`)
   VALUES ('owner', 'HASIL_HASH_BCRYPT', 'Pemilik IR Parfum', 'email@anda.com', 'admin');
   ```
3. Login aplikasi dengan username & password tersebut.

## 4. UPLOAD FILE

1. File Manager InfinityFree → buka folder **htdocs**.
2. Upload seluruh isi project (tanpa folder `htdocs` itu sendiri):
   - **Wajib:** semua `*.php` root, `sidebar.php`, `config/`, `models/`, `classes/`, `assets/`, `storage/` (dengan `.htaccess` di dalamnya), `.htaccess` (root), `.env.example`, `database/` (migrations & exports — akses web sudah diblokir).
   - **Disarankan tidak di-upload:** `tests/`, `docs/`, `.superpowers/`, laporan `*.md` (semuanya tetap terlindungi `.htaccess` jika ikut ter-upload, tapi lebih bersih tanpa itu).
   - **Wajib TIDAK di-upload:** `.env` lokal (berisi kredensial Laragon).
   - Pastikan file dotfiles (`.htaccess`, `.env`) **ikut ter-upload** — aktifkan "show hidden files" di File Manager/FTP.
3. Buat `.env` BARU di htdocs (dari `.env.example`):
   ```
   APP_ENV=production
   DB_HOST=sqlXXX.infinityfree.com   ← dari vPanel
   DB_NAME=if0_XXXXX_irparfum        ← dari vPanel
   DB_USER=if0_XXXXX                 ← dari vPanel
   DB_PASS=password_vpanel_anda      ← password vPanel/FTP
   ```
   Nilai di atas hanya format contoh — isi dengan nilai asli vPanel. **Jangan pernah menaruh password di file SQL, screenshot, atau chat.**

## 5. SSL & VERIFIKASI PASCA-DEPLOY

1. vPanel → **SSL Certificates** → aktifkan SSL gratis.
2. Buka `https://domain-anda/` — landing page tampil.
3. Login Owner (langkah 3) → Dashboard.
4. Verifikasi cepat:
   - Dashboard & seluruh menu terbuka tanpa error.
   - Master Material menampilkan 11 bahan seed.
   - Pengaturan menampilkan 16 nilai.
   - **Media & Gambar**: unggah 1 gambar (memastikan `storage/media/` writable & ekstensi fileinfo aktif).
   - Landing menampilkan produk dari database (atau empty-state bila belum ada produk).
5. Verifikasi `phpinfo()` SEKALI (buat file sementara, buka, lalu **hapus**):
   - `$_SERVER['HTTPS']` terisi → cookie `Secure` & HSTS aktif. Jika kosong, laporkan (perlu penanganan khusus — jangan abaikan).
   - Ekstensi `pdo_mysql` & `fileinfo` ada (gd opsional).
6. Pantau **error_log** & counter **hits/inode** di vPanel pada hari pertama.

## 6. SMOKE TEST CHECKLIST

| # | Item | Harapan |
|---|---|---|
| 1 | Landing `/` | 200, navbar & marquee berjalan, 0 console error |
| 2 | `/login.php` | 200, form tampil |
| 3 | Login Owner | → dashboard.php |
| 4 | Menu owner lengkap (19 item) | Semua halaman 200 |
| 5 | Buat reseller + akun reseller | Berhasil; reseller login → reseller_dashboard |
| 6 | Akses RBAC | reseller membuka halaman owner → 403/unauthorized |
| 7 | Unggah media | Berhasil; tampil di Media & Gambar |
| 8 | `/.env`, `/tests/…`, `/database/…`, `/*.sql` via browser | 403 Forbidden |
| 9 | Logout → login kembali | Sesi bersih |

## 7. CATATAN OPERASIONAL

- **Backup**: gunakan fitur backup/export phpMyAdmin secara berkala (schema + data).
- **Perubahan struktur DB**: seluruh perubahan dilakukan via phpMyAdmin (tanpa CLI); migration historis di `database/migrations/` tetap sumber kebenaran struktur.
- **Batasan gratis**: 50.000 hit/hari (media_public dihitung per gambar), storage 5 GB, inode terbatas, tanpa cron/mail — aplikasi ini tidak bergantung pada fitur yang tidak tersedia.
- **Dokumentasi terkait:** `database/exports/README_EXPORT.md`, `FINAL_SECURITY_AUDIT.md`, `FINAL_CLEANUP_REPORT.md`, `FINAL_INFINITYFREE_SQL_REPORT.md`, `PRE_DEPLOYMENT_AUDIT.md`.

## 8. CHECKLIST KESIAPAN DEPLOYMENT

- [x] Database lokal `ir_collections_fix` sinkron dengan migration kanonik (37 tabel, 40 FK) — VERIFIED
- [x] SQL export valid & teruji import di database terisolasi (schema+seed) — VERIFIED
- [x] Tanpa akun uji/transaksi/kredensial di file export — VERIFIED
- [x] Proteksi file sensitif teruji dengan Apache nyata (403) — VERIFIED
- [x] CSP nonce tanpa unsafe-inline; 0 inline handler; CSRF/RBAC/IDOR/ledger utuh — VERIFIED (15/15 suite)
- [x] Konfigurasi lokal Laragon dipertahankan (`.env` lokal tidak di-upload) — OK
- [x] Cleanup selesai + backup 434 file di luar project — OK
- [x] UI (landing, navbar owner/reseller, modul) terverifikasi di 7 ukuran viewport — VERIFIED
- [ ] Isi `.env` produksi dengan nilai vPanel (manual oleh pemilik)
- [ ] Buat akun Owner pertama via phpMyAdmin (manual oleh pemilik)
- [ ] Aktifkan SSL & verifikasi `$_SERVER['HTTPS']` (manual di hosting)
