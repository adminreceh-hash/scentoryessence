# Tahap 5: Rebranding IR Parfum + Integrasi Landing Page — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Mengubah identitas publik menjadi IR Parfum, menjadikan `index.php` sebagai landing page (implementasi langsung `landingpage.php`, bukan redirect), menghubungkan slider produk ke database nyata, dan menyiapkan CSS landing dari website referensi.

**Architecture:** PHP multi-page eksisting dipertahankan. Landing page = `index.php` (publik) yang membaca `pengaturan` (identitas toko), `products` (+4 kolom baru untuk data landing), dan `MediaService` Tahap 4 untuk gambar terpublikasi. CSS landing di-append ke `assets/css/style.css` dari CSS referensi yang sudah diambil (blok baris 1314–2914). Migration `0003` bersifat aditif.

**Tech Stack:** PHP 8.4 murni, MySQL 8, vanilla JS/CSS. Tidak ada dependency baru.

**Spec:** Desain disetujui dalam percakapan Tahap 5 (26-11-2026): hapus 4 produk dummy; slider hanya produk nyata DB; empty-state profesional; 4 kolom aditif dikelola via Produk Jadi; gambar produk via sistem Media Tahap 4; logo publik `assets/irparfum.png`, logo operasional `assets/irparfum_ops.png` (tanpa border/shadow/filter); rebranding konsisten "IR Parfum"; "IR COLLECTIONS" tetap identitas internal; database tetap `ir_collections_fix`; business logic/keamanan tidak diubah.

## Global Constraints

- PHP 8.4.x only; MySQL 8; utf8mb4/utf8mb4_unicode_ci.
- Database final: `ir_collections_fix` (jangan di-drop; migration hanya aditif/non-destruktif).
- Database test terisolasi: `irparfum_test_stabilization` via nginx test runtime port 8080 (fastcgi DB_* override).
- Brand publik: `IR Parfum` (huruf kapital I-R). Brand internal sistem: `IR COLLECTIONS`.
- Logo: konten/proporsi tidak diubah; tanpa border, shadow, glow, filter.
- Jangan ubah: RBAC, CSRF, session, guard reseller, IDOR fix, ledger, transaksi, autentikasi.
- Tidak ada git repo di folder project: langkah commit di-skip (tidak ada VCS).
- Landing page tidak boleh menampilkan data fiktif (produk dummy dihapus total).

## Review Focus

1. Produk di `products` tanpa kolom baru (NULL) tidak boleh memunculkan error/teks fiktif di slider — teks fallback netral.
2. `image_path` kosong/file hilang/URL media tidak valid → tampil placeholder CSS, tidak ada ikon gambar rusak.
3. Kunjungan `/` oleh user yang sudah login tidak boleh redirect ke dashboard (landing publik).
4. `media_public.php` hanya menampilkan media PUBLISHED; slider tidak boleh memakai URL media DRAFT/ARCHIVED.
5. Tidak ada string `Scentory Essence`/`scentory` tersisa di file `.php` runtime (kecuali yang di-whitelist sebagai arsip).

---

### Task 1: Aset Logo Publik

**Files:**
- Create: `assets/irparfum.png` (salinan byte-identik dari `assets/irfarfum.png`)
- (Arsip tidak dihapus: `assets/irfarfum.png`, `assets/scentory2.png`, `assets/irparfum_ops.png`)

- [ ] **Step 1:** Salin file: `Copy-Item assets\irfarfum.png assets\irparfum.png`.
- [ ] **Step 2:** Verifikasi hash identik kedua file (`Get-FileHash` MD5 sama).

### Task 2: Migration 0003 (aditif, tahan kegagalan parsial) + Installer + Verifikasi DB Final

**Files:**
- Create: `database/migrations/0003_product_landing_fields.sql` (deklarasi 4 kolom)
- Create: `database/apply_product_landing_fields.php` (CLI idempotent untuk database yang SUDAH ada; cek keberadaan kolom per kolom sebelum ALTER)
- Modify: `install.php` (daftar `$migrations` + penerapan 0003 dengan cek `information_schema.COLUMNS` per kolom)
- Modify: `tests/installer_verify.php`
- Modify: `docs/PHP84_DEPLOYMENT.md` (daftar migration)
- DB: terapkan `0003` ke `ir_collections_fix` (user aplikasi, non-destruktif)

**Interfaces:**
- Consumes: pola migration eksisting; `schema_migrations` tracking.
- Produces: kolom `products.image_path VARCHAR(255) NULL`, `kategori_aroma VARCHAR(100) NULL`, `karakter_aroma TEXT NULL`, `label_produk VARCHAR(100) NULL` — nama persis ini dipakai Task 3, 6.

**Aturan keamanan parsial (revisi #1):**
- Definisi kolom tunggal: `database/migrations/0003_product_landing_fields.sql` berisi 4 pernyataan `ALTER TABLE products ADD COLUMN ...`.
- Penerapan SELALU didahului cek per kolom: `SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='products' AND COLUMN_NAME = ?`. ALTER dieksekusi hanya untuk kolom yang belum ada. Kegagalan di tengah (mis. kolom ke-3) tidak merusak kolom 1–2 dan proses dapat diulang dari awal dengan aman.
- Logika cek+terapkan yang sama dipakai di dua tempat: (a) `install.php` untuk instalasi baru; (b) `database/apply_product_landing_fields.php` (CLI, env `DB_*`, menolak bila koneksi gagal, output per kolom applied/skipped) untuk database yang sudah ada seperti `ir_collections_fix`.

- [ ] **Step 1:** Tulis `0003_product_landing_fields.sql` (4 ALTER; tanpa DROP/TRUNCATE/UPDATE data).
- [ ] **Step 2:** Implementasikan cek per kolom + terapkan di `install.php` (fungsi `addMissingProductLandingColumns(PDO $pdo)`) dan di `database/apply_product_landing_fields.php` (CLI).
- [ ] **Step 3:** Jalankan `php database/apply_product_landing_fields.php` (env DB final) → 4 kolom applied; jalankan LAGI → 4 kolom "already exists, skipped" (bukti idempoten); `SHOW COLUMNS FROM products` memuat 4 kolom.
- [ ] **Step 4:** Update `install.php`: tambahkan `'0003_product_landing_fields.sql'` di akhir array `$migrations` (tracking schema_migrations tetap; untuk file 0003 loop generik di-skip dan diganti fungsi cek-per-kolom).
- [ ] **Step 5:** Update `tests/installer_verify.php`: ekspektasi `$expectedMigrations` menjadi 5 item; tambah cek `products` memuat 4 kolom baru (information_schema).
- [ ] **Step 6:** Jalankan `php tests/installer_verify.php` (env DB final + BOOTSTRAP_*) → PASS semua; jalankan ulang `php install.php` → ditolak "database is not empty" (exit 1).
- [ ] **Step 7:** Update `docs/PHP84_DEPLOYMENT.md` daftar migration (tambah baris 0003 + catatan idempoten).

### Task 3: Empat Field Landing di Menu Produk Jadi (validasi ketat image_path)

**Files:**
- Modify: `config/config.php` (helper `validateProductImagePath(?string $raw, PDO $db): ?string` — satu sumber validasi dipakai `produk.php` DAN `index.php`)
- Modify: `produk.php` (handler save: validasi ketat; query INSERT/UPDATE: sertakan 4 kolom; modal: 4 input; tabel: tampilkan label/kategori singkat)

**Interfaces:**
- Consumes: kolom Task 2; `MediaService::getPublishedById()` Tahap 4.
- Produces:
  - `validateProductImagePath($raw, $db)` → mengembalikan nilai tervalidasi atau `null`.
  - Admin dapat mengelola `image_path`, `kategori_aroma`, `karakter_aroma`, `label_produk` via `produk.php`.

**Aturan validasi image_path (revisi #2):**
1. Bentuk yang diizinkan HANYA dua: (a) aset lokal `assets/...` — regex `^assets/[A-Za-z0-9_\-./]+$`, menolak substring `..`, menolak backslash/absolute/drive-letter, DAN file harus benar-benar ada (`is_file` pada path yang dirangkai dari root project); (b) `media_public.php?id=N` — regex `^media_public\.php\?id=(\d+)$` DAN `getPublishedById(N)` harus mengembalikan media berstatus PUBLISHED (server-side, bukan asumsi dari input).
2. Nilai lain (URL eksternal http/https, `javascript:`, path lain) → DITOLAK.
3. Di `produk.php`: input non-kosong yang gagal validasi → pesan error, data TIDAK disimpan (tidak di-null-kan diam-diam). Input kosong → NULL.
4. Output selalu di-escape (`htmlspecialchars`) di tabel produk DAN di landing; landing memanggil helper yang sama sebagai pertahanan kedua — nilai tersimpan yang tidak valid dirender sebagai placeholder, bukan `src`.
5. Path traversal: selain regex, `index.php` tidak pernah memakai `image_path` untuk `file_exists`/inklusi selain lewat helper (containment ke root project).

- [ ] **Step 1:** Tulis test unit kecil dalam `tests/product_landing_fields_test.php` (RED): helper menolak `../../config/config.php`, `C:\...`, `https://evil/x.jpg`, `javascript:alert(1)`, `media_public.php?id=999999` (tidak PUBLISHED), `assets/hilang.jpg`; menerima aset valid yang ada dan URL media PUBLISHED valid.
- [ ] **Step 2:** Implementasikan `validateProductImagePath()` di `config/config.php`.
- [ ] **Step 3:** Modifikasi handler `action === 'save'` di `produk.php`: validasi 4 field; `image_path` memakai helper (tolak bila invalid non-kosong); sertakan ke binding INSERT/UPDATE (NULL bila kosong).
- [ ] **Step 4:** Modal produk: 4 input + `openEditProductModal` mengisi nilai lama; tabel: badge `label_produk` + `kategori_aroma` singkat.
- [ ] **Step 5:** Uji HTTP (test nginx 8080, DB test): admin login; POST create/edit dengan 4 field valid (image_path = URL media PUBLISHED) → tersimpan; POST dengan image_path invalid (`https://evil`) → ditolak, nilai produk lama tidak berubah; cleanup produk test.
- [ ] **Step 6:** `php -l config/config.php produk.php`.

### Task 4: Rebranding Menyeluruh (Kode + Nilai DB)

**Files:**
- Modify: `config/config.php` (APP_NAME = 'IR Parfum'; komentar), `sidebar.php` (logo `assets/irparfum_ops.png`, alt "IR Parfum", `<h2>IR Parfum</h2>`), `login.php` (logo ops; footer "Sesi Aman Terenkripsi · IR Collections Ops"), `dashboard.php` (teks hero "...omnichannel IR Parfum."), `pengaturan.php` (default nama_toko 'IR Parfum'; placeholder email `contact@irparfum.com`), `users.php` (placeholder `nama@irparfum.com`), `reseller_tagihan_saya.php` (teks rekening: "IR Parfum" / "a.n. IR Parfum"), `barang.php` (komentar), `assets/css/dynamic.php` (komentar).
- Modify: `database/migrations/0001_core_schema.sql` (nilai seed `pengaturan`: nama_toko='IR Parfum', deskripsi_toko='Haute Parfumerie & Signature Pure Extrait', alamat_toko='Karawang, Jawa Barat', telepon_toko='089675680364', email_toko='ircollections025@gmail.com', catatan_struk='Terima kasih telah berbelanja di IR Parfum.') — hanya untuk instalasi baru.
- DB: `UPDATE pengaturan` pada `ir_collections_fix` — **hanya 6 kunci identitas di atas, satu UPDATE per kunci** (`WHERE kunci = ...`). Tidak ada UPDATE massal, tidak menyentuh kunci lain (warna_*, ppn_persen, footer_struk, dll.) (revisi #3).
- Create: `tests/rebrand_consistency_test.php`

**Interfaces:**
- Produces: `APP_NAME === 'IR Parfum'`; tidak ada "Scentory Essence"/"scentory" pada semua file `.php` kecuali whitelist arsip (`barang.php` komentar lama? tidak — ikut diganti; whitelist hanya bila ada yang memang arsip).

- [ ] **Step 1:** Tulis `tests/rebrand_consistency_test.php`: scan seluruh `*.php` di root, config, models, classes, assets; FAIL bila ditemukan `Scentory Essence`, `scentory2`, `scentory.id`, `Scentory Operations`; cek `APP_NAME === 'IR Parfum'`; cek DB final: `pengaturan.nama_toko = 'IR Parfum'`, `email_toko = 'ircollections025@gmail.com'`; cek file logo `assets/irparfum.png` dan `assets/irparfum_ops.png` ada.
- [ ] **Step 2:** Jalankan → FAIL (18 lokasi lama) — fase RED.
- [ ] **Step 3:** Terapkan seluruh penggantian teks di atas + 6 UPDATE per kunci di DB final (verifikasi sebelum-sesudah: 16 baris `pengaturan` tetap 16, hanya 6 nilai berubah).
- [ ] **Step 4:** Jalankan lagi → PASS.

### Task 5: CSS Landing dari Referensi + Aturan Logo

**Files:**
- Modify: `assets/css/style.css` (append blok landing dari CSS referensi baris 1314–2914; tambah kelas bersama yang belum ada: `badge-gold`, `:root --font-serif`, `btn-outline`, `btn-lg`, `form-label`, `form-control`, `reveal-on-scroll/.is-revealed`, `empty-state` landing bila belum ada; hapus `filter`/`drop-shadow` pada `.sidebar-brand-logo`, `.login-hero-logo`, dan pastikan `.landing-brand-logo`, `.footer-logo`, logo `<img>` lain TANPA border/shadow/filter)

- [ ] **Step 1:** Verifikasi blok landing CSS referensi memuat seluruh kelas yang dipakai `landingpage.php` (grep daftar kelas vs file CSS referensi).
- [ ] **Step 2:** Append blok landing + kelas bersama ke `style.css`; pastikan tidak menimpa aturan admin yang ada (hanya append; koreksi aturan logo shadow/filter).
- [ ] **Step 3:** Verifikasi grep: `style.css` memuat `.landing-navbar`, `.hero-editorial-grid`, `.product-slide-card`, `.scent-step-card`, `.conversion-cta-card`, `.landing-footer`, `@media (max-width: 480px)`; dan `drop-shadow`/`filter:` tidak muncul pada selector logo.
- [ ] **Step 4:** **Pemeriksaan visual (revisi #4):** lingkungan ini TIDAK memiliki browser untuk pengamatan rendering. Status visual akan dilaporkan **NOT VERIFIED** secara jujur; verifikasi yang dilakukan = inspeksi CSS source (selector + media query + kontras) + HTTP 200. Anda diminta melakukan pengecekan visual di browser (desktop & mobile) setelah implementasi; hasilnya saya catat sebagai panduan perbaikan bila ada selisih.

### Task 6: index.php = Implementasi Langsung Landing Page

**Files:**
- Modify: `index.php` (ditulis ulang dengan implementasi `landingpage.php` yang disesuaikan — BUKAN redirect; `landingpage.php` tetap utuh sebagai backup)
- Create: `tests/landing_page_test.php`

**Interfaces:**
- Consumes: kolom Task 2, `MediaService::getPublished()/mediaPublicUrl()` Tahap 4, nilai `pengaturan` Task 4, CSS Task 5, logo Task 1.
- Produces: `/` merender landing penuh (navbar, hero, ticker, slider `#koleksi`, `#filosofi`, `#arsitektur`, `#konsultasi`, footer, modal, drawer, JS) untuk publik termasuk user login.

- [ ] **Step 1:** Tulis `tests/landing_page_test.php` — **seluruh assertion memakai database test** (revisi #5), kecuali blok terpisah yang ditandai jelas sebagai "verifikasi database final":
  (a) CLI render `index.php` dengan env = DB test: body memuat section `#koleksi/#filosofi/#arsitektur/#konsultasi`, TIDAK memuat 4 nama produk dummy lama (`IR Parfum Signature No. 5`, `Vanilla Oud Velvet`, `Rose Damask Imperiale`, `Bleu Sauvage Extrait`), TIDAK memuat 'Scentory Essence'/'Fatal error', memuat 'IR Parfum'. Empty-state: bila count produk di DB test = 0 → assert markup empty-state tampil; bila count > 0 → assert kartu produk tampil (keduanya tervalidasi di DB test).
  (b) HTTP (test nginx 8080, DB test): GET `/` → 200; buat produk test dengan 4 field + `image_path` URL media PUBLISHED → GET `/` memuat nama & harga produk; produk dengan `image_path` invalid tersimpan → placeholder, tanpa `src` berbahaya; GET `/` dengan cookie user login → tetap 200 (tanpa redirect dashboard).
  (c) Verifikasi database final (ditandai eksplisit): CLI render `index.php` dengan env = DB final (produk kosong) → empty-state tampil, 6 nilai `pengaturan` identitas baru terpakai.
- [ ] **Step 2:** Jalankan → FAIL (index.php masih lama) — fase RED.
- [ ] **Step 3:** Tulis ulang `index.php`: salin struktur `landingpage.php`; hapus blok 4 produk dummy & ganti `if (empty($featured_products))` dengan empty-state markup (teks jujur: belum ada koleksi tersedia); slider query `products` dengan kolom baru; fallback gambar per produk: URL media → pakai; path ada → pakai; else placeholder `<div>` CSS; hero: `assets/hero-perfume.jpg` bila ada → else media PUBLISHED pertama → else sembunyikan area foto; TIDAK ada redirect `isLoggedIn`.
- [ ] **Step 4:** Jalankan → PASS; `php -l index.php`.

### Task 7: Regression Penuh + Verifikasi Akhir

**Files:**
- Test: seluruh suite eksisting + baru.

- [ ] **Step 1:** Start nginx test runtime (port 8080).
- [ ] **Step 2:** Jalankan berurutan: `full_regression_suite.php`, `e2e_legacy_and_crud_test.php`, `http_rbac_test.php`, `reseller_module_test.php`, `unauthorized_page_test.php`, `idor_cancel_po_test.php`, `reseller_active_guard_test.php`, `media_module_test.php`, `installer_verify.php`, `product_landing_fields_test.php`, `rebrand_consistency_test.php`, `landing_page_test.php` — semua PASS.
- [ ] **Step 3:** `php -l` seluruh file yang diubah.
- [ ] **Step 4:** Verifikasi `/` pada nginx Laragon (port 80, DB final): HTTP 200, judul IR Parfum, empty-state (produk final kosong).
- [ ] **Step 5:** Hentikan nginx test 8080; tulis laporan Tahap 5.
