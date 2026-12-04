# PRE-DEPLOYMENT AUDIT — IR PARFUM → INFINITYFREE

**Tanggal audit:** 29 November 2026
**Metode:** Read-only. Tidak ada file yang diubah/dibuat/dihapus, tidak ada migration, tidak ada perubahan database, tidak ada upload ke hosting.
**Sumber:** Pemeriksaan langsung codebase `C:\laragon\www\irparfum2`, query `SELECT/SHOW/DESCRIBE` database `ir_collections_fix`, eksekusi 15 test suite terhadap DB terisolasi `irparfum_test_stabilization`, browser automation (Playwright), dan dokumentasi resmi InfinityFree yang diakses pada tanggal audit.

Status yang dipakai: `VERIFIED` (terbukti) · `NOT VERIFIED` (belum bisa dibuktikan) · `BLOCKED` (terhalang lingkungan) · `NEEDS MANUAL CONFIGURATION` (butuh pengisian manual saat deploy).

---

## 1. EXECUTIVE SUMMARY

| Aspek | Hasil |
|---|---|
| Kesiapan deploy | **SIAP DENGAN SYARAT** — runtime kompatibel penuh dengan InfinityFree; yang tersisa adalah pekerjaan konfigurasi manual (bukan perbaikan kode wajib) |
| Keamanan | **0 CRITICAL, 0 HIGH, 2 MEDIUM, 5 LOW, 8 INFO** — baseline kuat, semua perbaikan Tahap 1–6 terverifikasi utuh |
| Database final | **37 tabel VERIFIED**, 40 FK, struktur **100% sinkron** dengan 5 migration kanonik; 1 anomali counter AUTO_INCREMENT (MEDIUM, operasional) |
| Pengujian | **15/15 suite PASS** (8 suite sempat BLOCKED oleh crash PHP-FPM lokal — murni lingkungan, lulus setelah restart) |
| Lint PHP | **119/119 file bersih** |
| UI/Frontend | Landing, sidebar owner & reseller, scroll restoration, navigasi mobile — **semua terverifikasi** di browser (desktop & mobile) |
| Data produksi | DB final **bersih** (0 produk, 0 transaksi) — aman direkonstruksi ulang dari migration kapan pun |
| Blocker deploy | (1) Installer CLI tidak bisa jalan di InfinityFree → ganti prosedur phpMyAdmin; (2) kredensial DB & akun admin harus dibuat manual; (3) bersihkan artefak dev/tes & kredensial bocor sebelum upload |

**Kesimpulan:** Aplikasi IR Parfum layak deploy ke InfinityFree setelah menyelesaikan paket pekerjaan persiapan (P0–P3) pada seksi 14. Tidak ada temuan yang mengharuskan pengerjaan ulang fitur.

---

## 2. KONDISI KESELURUHAN PROJECT

| Metrik | Nilai | Status |
|---|---|---|
| Total file | 476 | VERIFIED |
| Total ukuran | ±6,65 MB | VERIFIED |
| Halaman PHP runtime root | 39 (3 legacy tanpa link nav, 3 alias redirect) | VERIFIED |
| Config + .htaccess | 6 file | VERIFIED |
| Models | 16 (13 dipakai runtime, 3 hanya dipakai test / tidak terpakai) | VERIFIED |
| Classes | 1 (MediaService) | VERIFIED |
| Assets | 7 (1 duplikat, 1 hanya-test, 1 referensi dangling non-fatal) | VERIFIED |
| Migrasi kanonik | 5 file `database/migrations/*.sql` | VERIFIED |
| Dump SQL legacy | 3 file (BUKAN kanonik, 1 memuat kredensial lama) | VERIFIED |
| Test suites | 19 file PHP + infrastruktur | VERIFIED |
| Artefak dev/temp | .playwright-cli (321 file), 36 file `*.yaml` salah tempat di root, log/pid nginx test, screenshot | VERIFIED |

**Catatan arsitektur (fakta):**
- `config/config.php` adalah bootstrap universal (±40 file me-require-nya): parser `.env` buatan sendiri, autoload `classes/`+`models/`, guard RBAC, CSRF global untuk semua POST, error handler produksi.
- `index.php` adalah landing publik (file `landingpage.php` sudah dilebur; tidak ada lagi).
- 3 halaman legacy tanpa entri sidebar: `customer.php`, `kategori.php`, `vendor.php` — masih berfungsi via URL langsung dan tertutup test.
- 3 stub alias URL lama: `barang.php` → material, `laporan_penjualan.php` & `laporan_pembelian.php` → laporan.

---

## 3. INVENTARIS STRUKTUR FILE

### 3.1 Ringkasan per kategori

| Kategori | Jumlah | Byte | Status dominan |
|---|---|---|---|
| Halaman PHP root | 39 | 621.009 | RUNTIME |
| Config (.env, .env.example, config×3, .htaccess×2) | 6 | 15.161 | RUNTIME; `.env` SENSITIVE |
| Models | 16 | 106.197 | RUNTIME; 3 tidak dipakai runtime |
| Classes | 1 | 11.953 | RUNTIME |
| Assets | 7 | 1.281.000 | RUNTIME; 1 DUPLICATE, 1 TEST-ONLY, 1 dangling |
| Storage | 2 | 280 | RUNTIME (1 artefak test) |
| Database | 8 | 101.700 | INSTALL; 3 dump SENSITIVE/LEGACY |
| Tests | 35 | 2.206.914 | DEV/TEST; 2 SENSITIVE |
| Docs | 5 | 57.700 | DOC (2 legacy) |
| Server nginx test (conf+log+pid) | 3+ | 374.800 | DEV/TEMP (live) |
| .playwright-cli | 321 | 2.070.737 | TEMP/DEV |
| Lain-lain (yaml root, dump root, md) | 38 | 214.900 | TEMP/DUPLICATE/DOC |

### 3.2 Halaman runtime — status pemakaian (VERIFIED)

| File | Status | Bukti pemakaian |
|---|---|---|
| index.php | RUNTIME (landing publik) | Entry point; hero vanallure.jpeg; produk dari tabel `products` |
| login.php, logout.php, unauthorized.php, media_public.php | RUNTIME | Redirect/config & form & endpoint gambar |
| struk.php | RUNTIME | window.open dari penjualan.php:425 |
| install.php | INSTALL (CLI-only, HTTP→404) | tests/installer_verify + docs |
| barang.php, laporan_penjualan.php, laporan_pembelian.php | ALIAS (redirect) | sidebar.php:140,242 + kompatibilitas URL lama |
| 17 halaman owner + 6 halaman reseller + sidebar.php | RUNTIME | sidebar.php + guard RBAC |
| customer.php, kategori.php, vendor.php | RUNTIME (LEGACY, tanpa link nav) | Hanya tests + URL langsung |
| models/Barang.php, models/Pembelian.php | UNUSED (runtime) | Hanya dipakai tests/e2e |
| models/ResellerStock.php | UNUSED | 0 instansiasi di seluruh project |
| assets/irfarfum.png | DUPLICATE/UNUSED | md5 identik `assets/irparfum.png` |
| assets/irparfum_symbol.png | TEST-ONLY | Hanya tests/ui_consistency_test.php:62 |
| assets/hero-perfume.jpg | DANGLING (referensi) | Dirujuk index.php:29 & produk.php:421 — file TIDAK ada (fallback is_file, non-fatal) |
| database/migration.sql, database/scentory_essence.sql, migration.sql (root) | SENSITIVE + UNUSED (dump legacy) | Bukan bagian install kanonik; memuat kredensial lama |
| storage/media/2026/11/plftest*.png | TEMP (artefak test) | Dibuat product_landing_fields_test |

### 3.3 Duplikat (md5) — VERIFIED

| Pasangan | Keterangan |
|---|---|
| `laporan_penjualan.php` = `laporan_pembelian.php` (177 B) | Alias identik (fungsional, biaya 177 B) |
| `assets/irparfum.png` = `assets/irfarfum.png` (287 KB) | Nama lama tidak dipakai |
| 33 dari 36 `*.yaml` di root | Byte-identik dengan snapshot `.playwright-cli` (artefak salah tempat) |

### 3.4 File sensitif (risiko bila ikut di-upload) — VERIFIED

| # | Path | Isi berisiko |
|---|---|---|
| 1 | `.env` | DB_NAME/DB_USER/DB_PASS produksi asli. Terblokir `.htaccess` di Apache; bocor bila server tanpa .htaccess |
| 2 | `tests/landing_page_test.php:263-264` | **Kredensial DB produksi di-hardcode** di file test |
| 3 | `database/migration.sql`, `database/scentory_essence.sql`, `migration.sql` (root) | Akun admin lama + hash bcrypt + password plaintext di komentar. Hash **tidak ada** di DB live (VERIFIED) |
| 4 | `tests/setup_demo_passwords.php` | Skrip WRITE DB yang mereset semua akun demo ke password `password` |
| 5 | `tests/nginx-runtime-access.log` | Log request (IP, URL, query) — live |
| 6 | `tests/nginx-irparfum.conf:46-49` | Kredensial DB test (root/kosong) + path absolut |

---

## 4. HASIL AUDIT SETIAP MODUL

**Seluruh 25 halaman + landing page: FUNGSIONAL.** Guard RBAC benar di semua halaman (VERIFIED, bukti file:baris di seksi 5.5).

| Modul | Guard | Dependensi | Status |
|---|---|---|---|
| Dashboard | requireRole(admin,kasir,gudang) | DB (GREATEST/MONTH — MySQL/MariaDB) | ✅ |
| Penjualan & Kasir | requireRole(admin,kasir) | DB transaksional | ✅ |
| Produksi Parfum | requireRole(admin,gudang) | DB (bulk + repack) | ✅ |
| Pembelian | requireRole(admin,gudang) | DB | ✅ |
| Monitoring Stok | requireRole(admin,kasir,gudang) | DB | ✅ |
| Master Material | requireRole(admin,gudang) | DB + ledger stock_movements | ✅ |
| Formula Racikan | requireRole(admin,gudang) | DB (validasi 100 ml) | ✅ |
| Produk Jadi | requireRole(admin,gudang) | DB + validasi image_path | ✅ |
| Manajemen Aset | requireRole(admin,gudang) | DB | ✅ |
| Manajemen Reseller | requireRole(admin) | Reseller/ResellerProduct/User | ✅ |
| PO & Konsinyasi | requireRole(admin) | ResellerPO | ✅ |
| Sistem Harga & Margin | requireRole(admin) | ResellerProduct | ✅ |
| Tagihan & Pembayaran | requireRole(admin) | ResellerInvoice/Payment | ✅ |
| Laporan Kemitraan | requireRole(admin) | DB | ✅ |
| Laporan Operasional | requireRole(admin,kasir) | DB | ✅ |
| Log Aktivitas | requireRole(admin) | audit_logs (LIMIT 200) | ✅ |
| Staf & Pengguna | requireRole(admin) | User (password ≥12 char) | ✅ |
| Pengaturan | requireRole(admin) | Pengaturan key-value | ✅ |
| Media & Gambar | requireRole(admin) | finfo (WAJIB), GD (opsional), tulis storage/media | ✅ butuh writable dir |
| Dashboard Reseller | requireActiveReseller | DB, cek status aktif tiap request | ✅ |
| Kasir Penjualan (reseller) | requireActiveReseller | ResellerSale/ResellerProduct, anti-IDOR | ✅ |
| Etalase Produk (reseller) | requireActiveReseller | ResellerProduct | ✅ |
| Permintaan Stok PO (reseller) | requireActiveReseller | ResellerPO, anti-IDOR | ✅ |
| Tagihan (reseller) | requireActiveReseller | ResellerInvoice/Payment | ✅ |
| Laporan Kinerja (reseller) | requireActiveReseller | DB di-scope reseller_id | ✅ |
| Landing publik (index.php) | Publik | DB + Google Fonts | ✅; **risiko 500 bila DB total down** (tanpa try/catch) |

**Dependensi eksternal:** `mail()` **0 penggunaan** · `curl` runtime **0** · `exec` shell runtime **0** · file_get_contents ke URL **0** (satu-satunya jaringan eksternal = Google Fonts, kosmetik, sudah di-whitelist CSP).

**Ekstensi PHP dibutuhkan (bukti kode):** `pdo_mysql` WAJIB · `fileinfo` WAJIB (upload) · `mbstring`+`openssl` dicek installer · `gd` OPSIONAL (fallback move_uploaded_file di MediaService) · `session/hash` core.

**Potensi error di hosting (9 item):** lihat seksi 7 (kompatibilitas) dan 8 (konfigurasi).

---

## 5. HASIL AUDIT KEAMANAN

Ringkasan: **CRITICAL 0 · HIGH 0 · MEDIUM 2 · LOW 5 · INFO 8**

### 5.1 Temuan MEDIUM

| # | Temuan | Lokasi | Dampak & eksploitasi | Rekomendasi |
|---|---|---|---|---|
| M1 | **Stored XSS — injeksi atribut HTML** `data-unit` tanpa escape | `pembelian.php:180` | `unit` material dari DB (input staf gudang) bisa mem-break atribut → script jalan saat admin membuka pembelian.php. CSP nonce TIDAK memblokir event-handler attribute. | Escape dengan `e()` pada `data-unit` + echo lain di bawahnya |
| M2 | **`.env` kredensial DB nyata di webroot** | `.env` | Terblokir `.htaccess` (Apache). Bocor bila di-hosting di server tanpa .htaccess (nginx/static) atau bila folder di-zip dan dibagikan. | Rotasi DB_PASS; jangan upload `.env`; buat ulang di server dengan nilai vPanel |

### 5.2 Temuan LOW

| # | Temuan | Lokasi |
|---|---|---|
| L1 | Echo nilai DB tanpa escape (konteks teks `<option>`) | `pembelian.php:182`, `material.php:250`, `formula.php:258` |
| L2 | Pembuatan akun reseller tanpa kebijakan kekuatan password (beda dengan users.php) | `reseller.php:31,40-59` |
| L3 | Rate-limit login tanpa lockout global per-akun & tanpa delay; potensi enumerasi username via timing `password_verify` | `models/User.php:41-62`, `login.php` |
| L4 | Dump SQL legacy berisi hash admin lama (hash TIDAK ada di DB live — diverifikasi) | `database/migration.sql:595`, `database/scentory_essence.sql:656` |
| L5 | `.env` lokal `APP_ENV=local` → display_errors aktif di lingkungan ini | `.env` |

### 5.3 Temuan INFO
Struk lintas-kasir tanpa cek kepemilikan (aplikasi toko tunggal, admin-only); cookie `Secure` hanya saat HTTPS; nama cookie session default `PHPSESSID`; `style-src 'unsafe-inline'` (kebutuhan aplikasi saat ini — sesuai instruksi tidak diubah di tahap audit); belum ada header COOP/CORP (hardening opsional); fallback penyimpanan byte asli di MediaService bila GD gagal (tetap lolos finfo + storage deny-all); 3 akun uji masih di DB final; `tests/setup_demo_passwords.php` test-only.

### 5.4 Verifikasi perbaikan Tahap 1–6 — SEMUA UTUH (VERIFIED)

| Perbaikan | Status |
|---|---|
| SQL Injection (prepared statement menyeluruh; interpolasi hanya konstanta/whitelist/int) | ✅ VERIFIED |
| CSRF global (semua POST wajib token; hash_equals) | ✅ VERIFIED |
| IDOR cancelPO (`?int $resellerId` + filter kepemilikan + role check) | ✅ VERIFIED |
| Guard reseller aktif (re-validasi DB tiap request, fail-closed) | ✅ VERIFIED |
| Media upload (finfo whitelist, nama acak, anti-traversal realpath, storage deny-all, GD re-encode) | ✅ VERIFIED |
| Inventory ledger (`stock_movements` + recordStockMovement di 6 alur) | ✅ VERIFIED |
| Auth & session (regenerate, strict, httponly, samesite, idle 30 mnt) | ✅ VERIFIED |
| Password hashing bcrypt (tanpa md5/sha1/plaintext) | ✅ VERIFIED |
| Brute-force (login_attempts 5×/15 mnt per user+IP-hash) | ✅ VERIFIED |
| CSP: `script-src 'self' 'nonce-…'` **TANPA unsafe-inline** (test live header PASS) | ✅ VERIFIED |
| 94 inline event handler → 0 (test inline_handler PASS) | ✅ VERIFIED |
| Sidebar sessionStorage (hanya posisi scroll, tanpa data sensitif) | ✅ VERIFIED |
| Path traversal / LFI / RFI (0 include dengan input request) | ✅ VERIFIED |
| Info disclosure (display_errors=0 saat production, handler 500 generik, Options -Indexes, blokir .env/.sql/config/storage/database/tests/docs) | ✅ VERIFIED |

### 5.5 Pemetaan guard (VERIFIED)
`requireRole(admin,gudang)`: formula, produk, pembelian, material, produksi, aset · `requireRole(admin,kasir)`: penjualan, laporan, struk · `requireRole(admin)`: users, pengaturan, media, kategori, customer, vendor, log, reseller, reseller_po, reseller_harga, reseller_tagihan, reseller_laporan · `requireActiveReseller`: 6 halaman reseller · alias: requireLogin + redirect ke halaman bertarget (guard ketat ada di tujuan).

---

## 6. HASIL AUDIT DATABASE (`ir_collections_fix`)

### 6.1 Fakta (VERIFIED)
- Server lokal: **MySQL 8.0.30**; engine **InnoDB 37/37**; collation **utf8mb4_unicode_ci** di semua tabel; `sql_mode` kosong (lokal).
- **37 tabel** = baseline ✓. Views/Triggers/Routines/Events/CHECK: **0 semua**.
- **40 FK** (single-column): 29 CASCADE · 10 SET NULL · 1 RESTRICT (products→formulas).
- `schema_migrations`: 5 baris — `0001_core_schema.sql`, `20261129_security_inventory.sql`, `20261129_reseller_module.sql`, `0002_media.sql`, `0003_product_landing_fields.sql`.
- Unique constraint penting: users.username, barang.kode_barang, resellers.user_id & kode_reseller, reseller_products & reseller_stocks (reseller_id,product_id), reseller_invoices.sale_id, no seri transaksi, media.stored_filename.
- Enum penting: users.role (admin/kasir/gudang/reseller), materials.category & unit, stock_movements.entity_type, status PO 8 nilai.
- Data final: **products 0 · sales_orders 0 · media 0 · formulas 0**; users 4 (1 owner bootstrap + 3 test), resellers 2 (test), materials 11 (seed 0001), pengaturan 16 (seed), stock_movements 11 (opening balance), audit_logs 21, login_attempts 21.

### 6.2 Sinkronisasi migration vs DB — **STRUKTUR 100% SINKRON** (VERIFIED)
- (a) Ada di migration, tidak di DB: **0**. (b) Ada di DB, tidak di migration: hanya `schema_migrations` (buatan installer — wajar). (c) Perbedaan tipe/null/default: **0** (kolom landing 0003 & enum extension 2026… tersedia di posisi benar).

### 6.3 Anomali (bukan mismatch struktur)

| # | Anomali | Detail | Severity |
|---|---|---|---|
| A1 | **Counter AUTO_INCREMENT < MAX(id)+1** | `audit_logs` & `login_attempts`: 21 baris, MAX(id)=21, tapi AUTO_INCREMENT=4 → risiko duplicate-key 1062 pada insert berikutnya (InnoDB biasanya self-heal, tapi tidak terjamin) | MEDIUM (operasional) |
| A2 | Timestamp migration 0003 = 17:30:59, 31 mnt setelah 4 lainnya (16:59:25) | Konsisten dengan alur apply terpisah; mekanisme pencatatan id=5 NOT VERIFIED (end state benar) | INFO |
| A3 | `tests/installer_verify.php` akan FAIL bila dijalankan sekarang | Verifier menuntut users=1; DB berisi 4 users + 2 resellers test | INFO (dampak ke test, bukan runtime) |
| A4 | Dump legacy BUKAN kanonik | `database/migration.sql` & `scentory_essence.sql` memakai `utf8mb4_0900_ai_ci` (MySQL 8-only) + kredensial lama; DB aktual 100% unicode_ci (dibangun dari migration kanonik) | INFO (larangan pakai) |

### 6.4 Kompatibilitas MySQL 8 vs 5.7/MariaDB — VERIFIED
- Jalur kanonik (`database/migrations/*.sql` + query aplikasi): **tidak ada** fitur MySQL 8-only (0 CHECK/CTE/WINDOW/JSON_SQL/FULLTEXT/NOW(3)/REGEXP/datetime(3)). Aman untuk MySQL 5.7 / MariaDB.
- Dump legacy: MySQL 8-only (utf8mb4_0900) → wajib dikecualikan.
- Perhatian: `sql_mode` server lokal kosong; hosting 5.7 default strict + ONLY_FULL_GROUP_BY — perilaku query edge-case bisa berbeda; disarankan uji ulang dengan sql_mode default 5.7 (bukan blocker).

---

## 7. HASIL AUDIT KOMPATIBILITAS INFINITYFREE

Fakta dari sumber resmi InfinityFree (diakses 29 Nov 2026): KB 122048, 49340, 49339, 49316, 49242, 49308, 49330, 49331, 49323, 49353 + homepage infinityfree.com.

| Aspek | Kondisi InfinityFree | Kebutuhan aplikasi | Status |
|---|---|---|---|
| Versi PHP | **PHP 8.4** (tidak bisa pilih versi di akun gratis) | Target persis PHP 8.4.x (installer/preflight; runtime butuh ≥8.0) | **KOMPATIBEL** |
| DB engine | MySQL 8.0 / MariaDB 11.4 | PDO mysql utf8mb4, prepared statement | **KOMPATIBEL** |
| PDO & mysqli | Tersedia semua akun | PDO eksklusif | **KOMPATIBEL** |
| DB host | Harus hostname vPanel (`sqlXXX.infinityfree.com`), **bukan localhost** | DB_HOST dari env | **NEEDS MANUAL CONFIGURATION** |
| Remote MySQL dari luar | Tidak tersedia | Tidak dibutuhkan | **KOMPATIBEL** |
| SSH/CLI | Tidak ada | `install.php` & `apply_product_landing_fields.php` CLI-only | **TIDAK KOMPATIBEL** → ganti prosedur phpMyAdmin (seksi 10) |
| Cron | Tidak ada | Tidak ada cron di runtime | **KOMPATIBEL** |
| PHP `mail()` | Dibatasi keras | 0 penggunaan mail() | **KOMPATIBEL** |
| Upload PHP | Maks 20 MB | Aplikasi membatasi 5 MB | **KOMPATIBEL** |
| Batas ukuran file akun | PHP 1 MB / .htaccess 10 kB / lain 10 MB | PHP terbesar 59 KB, .htaccess <1 kB, gambar <400 kB | **KOMPATIBEL** |
| Storage & inode | 5 GB; inode terbatas (angka resmi NOT VERIFIED) | Media filesystem kecil | **KOMPATIBEL** (pantau counter) |
| Hits harian | 50.000/hari → suspend 24 jam | Ops internal + media_public per-gambar = 1 hit | **KOMPATIBEL** (waspadai crawl bot) |
| SSL/HTTPS | SSL gratis via panel | Deteksi HTTPS + cookie Secure + HSTS | **NEEDS MANUAL CONFIGURATION** + verifikasi `$_SERVER['HTTPS']` pasca-deploy (**NOT VERIFIED** untuk edge proxy) |
| .htaccess | Didukung penuh | Dipakai (blokir .env/storage/listing) | **KOMPATIBEL** |
| Browser Security System | Hanya akses browser | Landing + media_public diakses browser | **KOMPATIBEL** (smoke test jangan pakai curl dari luar) |
| Ekstensi (gd/mbstring/fileinfo/openssl) | Daftar resmi tidak dipublikasikan → **NOT VERIFIED**; cara resmi = cek `phpinfo()` | Wajib: pdo_mysql, fileinfo; opsional: gd | **BUTUH VERIFIKASI** pasca-deploy |
| Composer | Tidak ada CLI | Tidak ada composer.json/vendor | **KOMPATIBEL** |
| Database dibuat | Via vPanel (hak user terbatas, tanpa CREATE DATABASE) | Installer mencoba CREATE DATABASE (tak terpakai di hosting) | **TIDAK KOMPATIBEL** untuk installer (irrelevant) |

**Kesimpulan kompatibilitas:** runtime **KOMPATIBEL**; dua penyesuaian prosedur deploy (bukan kode): (1) impor migrasi + bootstrap admin via phpMyAdmin, (2) isi `.env` produksi dari vPanel.

---

## 8. HASIL AUDIT KONFIGURASI PRODUCTION

### 8.1 Mekanisme konfigurasi (VERIFIED)
```
env server → .env (parser manual di config/config.php:7-32) → TANPA fallback kredensial (exception 500)
```
- `config/database.php`: kredensial murni `getenv()`; kosong → RuntimeException. **Tidak ada fallback root/password kosong.** ✅
- Error reporting: `APP_ENV=production` → display_errors=0 + error_reporting(E_ALL) + handler global (log detail, tampil pesan generik 500). ✅
- Path: autoload & storage berbasis `__DIR__` (portabel). Halaman memakai require relatif dari root dokumen. ✅
- BASE_URL auto-detect dari request (bukan hardcode). ✅

### 8.2 Nilai hardcode lokal — pemeriksaan (VERIFIED)
- `C:\laragon`, `127.0.0.1`, `irparfum2.test`, `:8080`, `:9003/:9004`, user DB `root`, password kosong → **0 di file runtime**. Hanya ada di `.env` (127.0.0.1 — wajib diganti) dan `tests/*` (tidak ikut deploy).
- `localhost` hanya sebagai fallback `HTTP_HOST` kosong (config.php:59) — risiko rendah.

### 8.3 Temuan konfigurasi

| # | Temuan | Status |
|---|---|---|
| C1 | `isHttpsRequest()` tidak membaca `X-Forwarded-Proto`; perilaku `$_SERVER['HTTPS']` di balik edge SSL InfinityFree **NOT VERIFIED** → berpotensi cookie tanpa flag Secure & tanpa HSTS (bukan kegagalan login). Verifikasi `phpinfo()` pasca-deploy | NEEDS MANUAL CONFIGURATION |
| C2 | `.htaccess` root tidak memblokir ekstensi `*.yaml` — 36 file yaml di root akan bisa diunduh bila ikut ter-upload | MEDIUM (hindari upload / perluas blokir saat perbaikan) |
| C3 | `.env` lokal berisi kredensial Laragon — wajib diganti nilai vPanel, dan file lama tidak ikut di-upload | NEEDS MANUAL CONFIGURATION |
| C4 | `docs/PHP84_DEPLOYMENT.md` benar & mutakhir; `Report.md` LAMA & menyesatkan (menyarankan dump legacy + memuat kredensial lama) — jangan diikuti | INFO |
| C5 | Session: strict mode, cookie-only, HttpOnly, SameSite=Lax, idle 1800 dtk — sesuai; nama cookie default PHPSESSID (opsional unik) | INFO |
| C6 | Timezone: `NOW()/CURDATE()` (TZ server) vs `date()` (TZ PHP) bisa beda — set date.timezone di hosting | LOW |

### 8.4 Nilai yang harus diisi dari vPanel saat deploy (TANPA nilai fiktif)
| Variabel `.env` produksi | Sumber |
|---|---|
| `DB_HOST` | vPanel → MySQL Databases → **MySQL Host** (`sqlXXX.infinityfree.com`) |
| `DB_NAME` | vPanel → Create Database (nama ber-prefiks akun) |
| `DB_USER` | vPanel → MySQL Username |
| `DB_PASS` | Password vPanel/FTP akun (TIDAK ditampilkan di laporan ini) |
| `APP_ENV` | `production` |
| Akun Owner awal | Dibuat manual: hash bcrypt `password_hash()` di mesin lokal → INSERT via phpMyAdmin |

---

## 9. DAFTAR KANDIDAT FILE CLEANUP

Tidak ada satu pun yang dieksekusi. Klasifikasi A–F dengan rekomendasi.

### A. WAJIB DIPERTAHANKAN (deploy)
Semua halaman PHP runtime root (39, termasuk 3 legacy + 3 alias — lihat 3.2), `config/*.php` (3), `.env.example`, `.htaccess` (root) & `storage/.htaccess`, `sidebar.php`, `classes/MediaService.php`, 13 models runtime, `assets/css/style.css` & `assets/css/dynamic.php`, `assets/irparfum.png`, `assets/irparfum_ops.png`, `assets/vanallure.jpeg`, `database/migrations/*.sql` (5 file), direktori `storage/` (kosong, writable).

### B. HANYA UNTUK DEVELOPMENT (pertahankan di lokal, JANGAN upload)
| Path | Fungsi | Risiko jika dihapus | Rekomendasi |
|---|---|---|---|
| `.playwright-cli/` (321 file) | Log & snapshot otomasi browser | Tidak ada (dev) | Tidak di-upload |
| `tests/nginx-irparfum.conf`, `tests/nginx-runtime-*.log`, `tests/nginx-runtime.pid`, `tests/logs/` | Runtime server test 8080 | Test HTTP butuh nginx test | Pertahankan lokal; matikan proses sebelum packaging |
| `docs/superpowers/`, `.superpowers/`, `progress.md` | Tooling & catatan dev | Tidak ada | Tidak di-upload |
| `tests/php84_preflight.php`, `tests/installer_verify.php`, `tests/audit_schema.php`, `tests/run_migration.php` | Verifikasi CLI | Butuh saat instalasi di VPS/CLI | Pertahankan lokal |

### C. HANYA UNTUK TESTING (pertahankan di lokal, JANGAN upload)
| Path | Fungsi | Rekomendasi |
|---|---|---|
| 14 file `tests/*_test.php` + `tests/setup_demo_passwords.php` | 15 suite regression | Pertahankan lokal |
| `tests/temp/*` (9 screenshot + style.css.bak + 5 dir nginx temp) | Artefak uji UI | Hapus atau biarkan lokal; tidak di-upload |
| `storage/media/2026/11/plftest*.png` | Artefak uji upload | Hapus lokal (opsional) |

### D. FILE SEMENTARA / CACHE
| Path | Fungsi | Rekomendasi |
|---|---|---|
| 36 file `*.yaml` di root (33 byte-identik dgn snapshot .playwright-cli) | Snapshot Playwright salah tempat, 0 referensi kode | **Hapus** (setelah persetujuan) |
| `tests/nginx-runtime-access.log` (319 KB, live), `error.log` | Log server test | Matikan nginx test lalu hapus |
| `tests/temp/*.png` | Screenshot | Hapus |

### E. FILE DUPLIKAT
| Path | Fungsi | Pemeriksaan dependensi | Rekomendasi |
|---|---|---|---|
| `assets/irfarfum.png` | Duplikat byte-identik `irparfum.png` | 0 referensi runtime (hanya docs) | **Hapus** |
| `laporan_pembelian.php` (= laporan_penjualan.php) | Alias URL lama (177 B) | sidebar.php:242 kenali kedua nama | Pertahankan (kompatibilitas URL, biaya nol) |
| 33 `*.yaml` root | Duplikat snapshot | 0 referensi | Hapus (masuk kategori D) |

### F. FILE SENSITIF — TIDAK BOLEH DI-UPLOAD
| Path | Alasan | Rekomendasi |
|---|---|---|
| `.env` | Kredensial DB produksi asli | Buat ulang di server; rotasi DB_PASS karena pernah tertulis juga di `tests/landing_page_test.php:264` |
| `tests/landing_page_test.php` | Hardcode DB_USER+DB_PASS produksi | Setelah persetujuan: ganti hardcode dgn env var; rotasi DB_PASS |
| `database/migration.sql`, `database/scentory_essence.sql`, `migration.sql` (root) | Kredensial admin lama + hash + collation MySQL 8-only | **Hapus/arsipkan di luar project**; bukan bagian jalur deploy |
| `tests/setup_demo_passwords.php` | WRITE DB password demo | Jangan upload; aman di lokal |

**Catatan keputusan yang butuh persetujuan Anda (tidak dieksekusi):**
1. Nasib 3 halaman legacy (`customer.php`, `kategori.php`, `vendor.php`) — fungsional, tanpa link nav: **pertahankan** (aman) atau arsipkan.
2. `models/ResellerStock.php` (0 instansiasi), `models/Barang.php` & `models/Pembelian.php` (hanya test) — pertahankan (autoload harmless) atau pindahkan.
3. `assets/irparfum_symbol.png` — hanya dipakai `tests/ui_consistency_test.php`; sidebar saat ini memakai `irparfum_ops.png` (full lockup, 180×60, terpusat — kondisi aktual terverifikasi di browser).

---

## 10. RANCANGAN DATABASE SQL EXPORT — `database/exports/ir_parfum_infinityfree_schema.sql`

**Belum dibuat (sesuai aturan audit).** Rancangan yang direkomendasikan:

### 10.1 Sumber kebenaran
Ekspor dihasilkan dari **migration kanonik** (0001 → 20261129_security_inventory → 20261129_reseller_module → 0002_media → 0003_product_landing_fields), **BUKAN** dari dump legacy (A4), dan divalidasi silang dengan struktur `ir_collections_fix` (sudah 100% sinkron).

### 10.2 Struktur file yang direkomendasikan (3 file)

```
database/exports/
├── ir_parfum_infinityfree_schema.sql   # STRUKTUR SAJA (tanpa data)
│     - 37 CREATE TABLE (urutan dependensi kanonik, SET FOREIGN_KEY_CHECKS=0/1 di pembungkus)
│     - Semua index, UNIQUE, FK (CASCADE/SET NULL/RESTRICT sesuai DB final)
│     - InnoDB + utf8mb4_unicode_ci eksplisit per tabel (aman MySQL 5.7/MariaDB)
│     - TANPA: CHECK constraints, collation utf8mb4_0900, sintaks MySQL 8-only
│     - Counter AUTO_INCREMENT segar (secara alami menyembuhkan anomali A1)
├── ir_parfum_infinityfree_seed.sql     # SEED WAJIB (dipisah dari data operasional)
│     - 11 baris materials (seed 0001)
│     - 16 baris pengaturan (seed 0001)
│     - TANPA users, resellers, transaksi, audit_logs, login_attempts, media,
│       stock_movements opening balance (dibuat ulang oleh aplikasi saat stok dientri)
└── README_EXPORT.md                     # Urutan import: schema → seed → bootstrap admin
```

### 10.3 Ketentuan isi (audit)
- **Ya:** seluruh 37 tabel bisa diekspor; 40 FK, index & constraint terpertahankan (0 view/trigger/CHECK — tidak ada yang hilang).
- **Ya:** seed dapat dipisah — DB final 100% bersih dari data operasional (0 transaksi).
- **Ya:** akun test & transaksi lokal otomatis tidak ikut (tidak dimasukkan ke seed; users dikosongkan).
- **Ya:** tanpa kebocoran kredensial — akun Owner dibuat manual pasca-import dengan hash bcrypt baru (prosedur seksi 8.4); dump legacy dengan kredensial lama DIKECUALIKAN.
- **Ya:** SQL kompatibel MySQL 5.7/MariaDB (jalur kanonik bebas fitur 8.0-only — VERIFIED).
- **Ya:** import via phpMyAdmin dimungkinkan (file < 2 MB; SET FOREIGN_KEY_CHECKS untuk urutan; phpMyAdmin menangani charset utf8mb4).
- **Catatan:** sebelum ekspor final, sembuhkan anomali A1 (AUTO_INCREMENT audit_logs/login_attempts) agar struktur hasil dump konsisten — pekerjaan perbaikan, menunggu persetujuan.

---

## 11. HASIL PENGUJIAN

Lingkungan: PHP CLI 8.4.28; server test nginx `:8080` + PHP-FPM 9003/9004; DB terisolasi `irparfum_test_stabilization`. **Tidak ada test destruktif terhadap `ir_collections_fix`** (rebrand_consistency hanya SELECT).

| # | Suite | Hasil | Catatan |
|---|---|---|---|
| 1 | PHP lint (119 file) | **PASS** (0 error) | |
| 2 | full_regression_suite | **PASS** | |
| 3 | e2e_legacy_and_crud | **PASS** | |
| 4 | http_rbac (52 asersi) | **PASS** | Sempat BLOCKED (FPM crash) → PASS setelah restart lingkungan |
| 5 | reseller_module (22 skenario) | **PASS** | Sempat BLOCKED → PASS |
| 6 | unauthorized_page | **PASS** | Sempat BLOCKED → PASS |
| 7 | idor_cancel_po (42 asersi) | **PASS** | |
| 8 | reseller_active_guard | **PASS** | Sempat BLOCKED → PASS |
| 9 | media_module | **PASS** | Sempat BLOCKED → PASS |
| 10 | rebrand_consistency (10/10) | **PASS** | |
| 11 | product_landing_fields | **PASS** | Sempat BLOCKED → PASS |
| 12 | landing_page | **PASS** | Sempat BLOCKED → PASS |
| 13 | ui_consistency (29/29) | **PASS** | |
| 14 | test_csp_nonce (header live) | **PASS** | Sempat BLOCKED → PASS |
| 15 | inline_handler | **PASS** | |
| 16 | sidebar_nav (baru, Tahap 6.5) | **PASS** | |

**Ringkasan: 15/15 PASS · 1 lint PASS.** Kegagalan sementara (8 suite) murni **BLOCKED lingkungan** — proses PHP-FPM lokal mati di tengah run; setelah restart FPM seluruhnya lulus tanpa perubahan kode. Catatan: proses FPM/npx test lokal terbukti rapuh (2× mati selama sesi) — risiko dev, bukan risiko aplikasi.

**UI (Playwright, desktop & mobile, test :8080 + produksi :80):** landing 0 console error; sidebar owner 20 item + logo ops terpusat; reseller 6 item; scroll restoration sidebar (200→200, reveal menu aktif, mobile toggle buka/tutup) — semua **VERIFIED**.

---

## 12. DAFTAR RISIKO

| # | Risiko | Severity | Kategori |
|---|---|---|---|
| R1 | Stored XSS atribut `data-unit` (pembelian.php:180) | MEDIUM | Keamanan |
| R2 | `.env` kredensial produksi di webroot (+ hardcode di landing_page_test.php) | MEDIUM | Kebocoran kredensial |
| R3 | AUTO_INCREMENT audit_logs/login_attempts di bawah MAX(id) → duplicate-key potensial | MEDIUM | Operasional DB |
| R4 | Installer CLI tidak jalan di InfinityFree → butuh prosedur phpMyAdmin manual | MEDIUM | Deploy |
| R5 | `$_SERVER['HTTPS']` di balik edge SSL NOT VERIFIED → cookie Secure/HSTS bisa tidak aktif | MEDIUM | Deploy/keamanan |
| R6 | `*.yaml` root tidak diblokir .htaccess (36 file, bila ter-upload) | MEDIUM | Info disclosure |
| R7 | Landing 500 tanpa fallback bila DB total down | LOW | Ketersediaan |
| R8 | Echo DB tanpa escape di 3 titik (defense-in-depth) | LOW | Keamanan |
| R9 | Tanpa kebijakan kekuatan password akun reseller | LOW | Keamanan |
| R10 | Rate-limit tanpa lockout global/delay; timing enumeration | LOW | Keamanan |
| R11 | sql_mode hosting 5.7 (strict+ONLY_FULL_GROUP_BY) vs lokal kosong — perilaku edge-case belum diuji | LOW | Kompatibilitas |
| R12 | Timezone server vs PHP (WIB) | LOW | Operasional |
| R13 | Batas upload hosting mungkin < 5 MB bila admin mengubah (default 20 MB — aman) | LOW | Deploy |
| R14 | Hit budget 50k/hari — crawl bot pada media_public bisa memicu suspend 24 jam | LOW | Hosting |
| R15 | Akun test (3 users + 2 resellers) masih di DB final | LOW | Kebersihan data |
| R16 | Dump legacy berisi kredensial lama (hash tidak ada di DB live) | LOW | Kebersihan repo |
| R17 | Nginx test + FPM lokal rapuh (2× mati) | INFO | Lingkungan dev |

---

## 13. DAFTAR PERBAIKAN YANG DIREKOMENDASIKAN (belum dieksekusi)

**Keamanan**
1. Escape `e()` pada `pembelian.php:180` (data-unit) + echo `:182`, `material.php:250`, `formula.php:258`. (M1, L1)
2. Rotasi DB_PASS produksi + hapus hardcode di `tests/landing_page_test.php` (ganti env var). (M2)
3. Terapkan kebijakan kekuatan password saat buat akun reseller (samakan dengan users.php). (L2)
4. Opsional: lockout global per-akun + usleep kecil saat gagal login + retensi login_attempts. (L3)
5. Opsional: header COOP/CORP, nama session unik. (INFO)

**Database**
6. Sembuhkan AUTO_INCREMENT `audit_logs` & `login_attempts` (ALTER TABLE ... AUTO_INCREMENT=22). (R3)
7. Bersihkan akun test dari `ir_collections_fix` (3 users, 2 resellers, 21 log) bila DB ini jadi produksi. (R15)

**Deploy/konfigurasi**
8. Buat `database/exports/ir_parfum_infinityfree_schema.sql` + seed + README sesuai rancangan seksi 10. (R4)
9. Dokumentasikan prosedur phpMyAdmin: import 5 migration berurutan → bootstrap admin (hash bcrypt lokal → INSERT). (R4)
10. Perluas blokir `.htaccess` untuk `*.yaml` (atau pastikan yaml tidak di-upload). (R6, C2)
11. Set `APP_ENV=production` + isi DB_* dari vPanel di `.env` server. (C3)
12. Verifikasi pasca-deploy via phpinfo: ekstensi (pdo_mysql/fileinfo/mbstring/openssl) + `$_SERVER['HTTPS']`. (R5)
13. Opsional: try/catch graceful pada index.php saat DB down. (R7)

**Kebersihan repo (setelah persetujuan)**
14. Hapus 36 `*.yaml` root, `.playwright-cli/`, screenshots & log nginx test, `plftest*.png`. (D)
15. Hapus/arsipkan `assets/irfarfum.png`, 3 dump legacy, `Report.md`, `doc.md` (atau pindah ke folder arsip di luar project). (E, F)
16. Matikan nginx test & FPM sebelum packaging. (B)

---

## 14. PRIORITAS PEKERJAAN

| Prioritas | Item | Alasan |
|---|---|---|
| **P0 — wajib sebelum upload** | (13.8) buat export SQL + (13.9) prosedur phpMyAdmin & bootstrap admin; (13.11) `.env` produksi; (13.2) rotasi kredensial; (13.14/15) jangan upload file sensitif/legacy; (13.16) matikan server test | Tanpa ini deploy tidak aman/tidak mungkin |
| **P1 — wajib sebelum go-live** | (13.1) escape XSS M1; (13.6) AUTO_INCREMENT; (13.7) bersihkan akun test; (13.10) blokir yaml; (13.12) verifikasi phpinfo & HTTPS | Keamanan & integritas data produksi |
| **P2 — hardening dianjurkan** | (13.3) kekuatan password reseller; (13.4) lockout login; (13.13) fallback landing | Defense-in-depth |
| **P3 — opsional/kosmetik** | (13.5) COOP/CORP + session name; timezone; favicon; hero-perfume.jpg fallback | Nilai kecil |

---

## 15. ESTIMASI URUTAN IMPLEMENTASI SETELAH PERSETUJUAN

1. **Persetujuan Anda** atas daftar perbaikan 13 & keputusan seksi 9 (3 butir yang butuh keputusan).
2. **Perbaikan kode kecil** (P1/P2): escape XSS, kebijakan password, lockout login — lalu rerun 15 suite + lint (regresi penuh).
3. **Perbaikan DB lokal** (read-only → setelah persetujuan): ALTER AUTO_INCREMENT + bersihkan akun test; verifikasi ulang `installer_verify.php`.
4. **Generate SQL export** (P0): 3 file di `database/exports/` dari migration kanonik, divalidasi ulang terhadap `ir_collections_fix`.
5. **Dokumentasi deploy**: update `docs/PHP84_DEPLOYMENT.md` dengan prosedur InfinityFree (vPanel + phpMyAdmin + bootstrap admin), arsipkan `Report.md`.
6. **Cleanup repo** (setelah persetujuan): hapus artefak D/E/F, matikan nginx test, buat daftar "yang di-upload" final.
7. **Paket upload**: daftar file produksi (kategori A seksi 9) tanpa tests/dev/sensitive.
8. **Deploy bertahap**: upload → buat DB di vPanel → import schema+seed → bootstrap admin → aktifkan SSL → verifikasi phpinfo (ekstensi, HTTPS, error log) → smoke test (login, landing, media upload, reseller flow).
9. **Post-deploy**: pantau error_log & counter hit/inode hari pertama.

---

### Kepatuhan Tahap 7
Tidak ada perubahan source code, tidak ada penghapusan/pemindahan file, tidak ada migration, tidak ada perubahan struktur database, tidak ada perubahan konfigurasi/kredensial, tidak ada upload ke hosting. Seluruh pekerjaan Tahap 1–6 dijadikan baseline dan diverifikasi tetap utuh. Laporan ini satu-satunya output.
