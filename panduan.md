# PANDUAN DEPLOYMENT IR PARFUM → INFINITYFREE

Panduan ringkas: struktur file yang di-upload + langkah deployment dari awal sampai aplikasi berjalan.

---

## 1. STRUKTUR FILE YANG DI-UPLOAD

Upload isi project berikut ke folder `htdocs` (jangan upload folder `htdocs`-nya sendiri, hanya isinya).

```
htdocs/
│
├── .htaccess                     ← WAJIB (proteksi keamanan; aktifkan "show hidden files" di FTP)
├── .env.example                  ← template (opsional, berguna)
│
│   # ── Halaman runtime (39 file + sidebar) ──
├── index.php                     ← landing page publik
├── login.php
├── logout.php
├── unauthorized.php
├── media_public.php              ← endpoint gambar
├── struk.php                     ← cetak struk
├── dashboard.php
├── penjualan.php
├── produksi.php
├── pembelian.php
├── stok.php
├── material.php
├── formula.php
├── produk.php
├── aset.php
├── customer.php
├── kategori.php
├── vendor.php
├── laporan.php
├── log.php
├── users.php
├── pengaturan.php
├── media.php
├── reseller.php
├── reseller_po.php
├── reseller_harga.php
├── reseller_tagihan.php
├── reseller_laporan.php
├── reseller_dashboard.php
├── reseller_penjualan.php
├── reseller_etalase.php
├── reseller_po_saya.php
├── reseller_tagihan_saya.php
├── reseller_laporan_saya.php
├── sidebar.php
├── barang.php                    ← alias URL lama → material
├── laporan_penjualan.php         ← alias URL lama → laporan
├── laporan_pembelian.php         ← alias URL lama → laporan
│
│   # ── Folder pendukung ──
├── config/
│   ├── config.php
│   ├── database.php
│   └── security.php
│
├── models/
│   ├── Barang.php
│   ├── Customer.php
│   ├── KategoriBarang.php
│   ├── Pembelian.php
│   ├── Pengaturan.php
│   ├── Penjualan.php
│   ├── Reseller.php
│   ├── ResellerInvoice.php
│   ├── ResellerPayment.php
│   ├── ResellerPO.php
│   ├── ResellerProduct.php
│   ├── ResellerSale.php
│   ├── ResellerStock.php
│   ├── User.php
│   └── Vendor.php
│
├── classes/
│   └── MediaService.php
│
├── assets/
│   ├── css/
│   │   ├── style.css
│   │   └── dynamic.php           ← CSS dinamis (palet dari pengaturan)
│   ├── irparfum.png              ← logo publik (landing)
│   ├── irparfum_ops.png          ← logo operasional (sidebar & login)
│   └── vanallure.jpeg            ← gambar hero landing
│
└── storage/
    ├── .htaccess                 ← WAJIB (menolak akses web ke media)
    └── media/                    ← kosong; aplikasi membuat subfolder otomatis
```

**JANGAN di-upload:** `.env` (lokal Laragon), folder `tests/`, `docs/`, `.superpowers/`, `database/`, `install.php`, dan semua laporan `*.md` di root.

**Catatan:** file SQL (`database/exports/*.sql`) diimpor langsung dari **komputer lokal** ke phpMyAdmin — tidak perlu di-upload ke server.

---

## 2. LANGKAH DEPLOYMENT

### Langkah 1 — Buat database (vPanel)
1. Login **https://infinityfree.com/panel** → menu **MySQL Databases**.
2. Klik **Create Database**, lalu **catat 4 nilai ini**:
   - **MySQL Host** → contoh format `sqlXXX.infinityfree.com` (BUKAN `localhost`)
   - **Database Name**
   - **MySQL Username**
   - **Password database = password vPanel/FTP** Anda
3. Klik **phpMyAdmin** dari vPanel → pilih database yang baru dibuat.

### Langkah 2 — Import schema & seed
1. phpMyAdmin → **Import** → pilih file dari komputer lokal:
   `database/exports/ir_parfum_infinityfree_schema.sql` → **Go**
   → Hasil: **37 tabel** terbentuk (struktur saja, tanpa data).
2. Import lagi: `database/exports/ir_parfum_infinityfree_seed.sql` → **Go**
   → Hasil: **11 bahan master** + **16 pengaturan** default.

### Langkah 3 — Buat akun Owner pertama
1. Di komputer lokal (Laragon), buka terminal lalu jalankan:
   ```bash
   php -r "echo password_hash('PASSWORD_MINIMAL_12_KARAKTER', PASSWORD_DEFAULT), PHP_EOL;"
   ```
   Salin hasil hash-nya.
2. phpMyAdmin → tab **SQL**, jalankan:
   ```sql
   INSERT INTO `users` (`username`, `password`, `nama_lengkap`, `email`, `role`)
   VALUES ('owner', 'HASIL_HASH_BCRYPT', 'Pemilik IR Parfum', 'email@anda.com', 'admin');
   ```

### Langkah 4 — Upload file
1. File Manager InfinityFree → buka **htdocs**.
2. Upload seluruh file & folder sesuai struktur di seksi 1.
3. **Aktifkan tampilan file tersembunyi** agar `.htaccess` (root) dan `.htaccess` di dalam `storage/` ikut ter-upload.

### Langkah 5 — Buat `.env` produksi di server
Di `htdocs`, buat file baru bernama `.env` (salin isi `.env.example`, isi dengan nilai dari Langkah 1):
```
APP_ENV=production
DB_HOST=sqlXXX.infinityfree.com
DB_NAME=nama_database_anda
DB_USER=username_database_anda
DB_PASS=password_vpanel_anda
```
> Nilai di atas contoh format — isi dengan nilai asli vPanel. Jangan bagikan password ke siapa pun.

### Langkah 6 — Aktifkan SSL
1. vPanel → **SSL Certificates** → aktifkan SSL gratis untuk domain Anda.
2. Akses aplikasi via `https://`.

### Langkah 7 — Verifikasi (smoke test)
| # | Cek | Harapan |
|---|---|---|
| 1 | Buka `https://domain-anda/` | Landing tampil, marquee berjalan |
| 2 | `/login.php` | Form login tampil |
| 3 | Login dengan akun Owner | Masuk ke Dashboard |
| 4 | Klik semua menu owner | Semua halaman terbuka |
| 5 | Master Material | 11 bahan seed tampil |
| 6 | Pengaturan | 16 nilai tampil |
| 7 | Media & Gambar → unggah 1 gambar | Berhasil (storage writable) |
| 8 | Buat reseller + akunnya → login reseller | Masuk ke Workspace Reseller |
| 9 | Buka `https://domain-anda/.env` | 403 Forbidden |

### Langkah 8 — Verifikasi sekali pakai (lalu hapus)
1. Buat file sementara `cek.php` berisi `<?php phpinfo(); ?>`, buka sekali, cek:
   - `$_SERVER['HTTPS']` terisi → keamanan cookie/HSTS aktif.
   - Ekstensi `pdo_mysql` dan `fileinfo` tersedia.
2. **Hapus `cek.php`** setelah selesai.

---

## 3. TIDAK TERSEDIA DI INFINITYFREE (sudah diantisipasi)
| Fitur | Status aplikasi |
|---|---|
| SSH/CLI | Tidak dipakai — install via phpMyAdmin |
| Cron job | Tidak dibutuhkan |
| PHP `mail()` | Tidak dipakai (0 penggunaan) |
| Composer | Tidak dipakai (0 dependensi) |
| Remote MySQL | Tidak dibutuhkan |

---

## 4. KONTAK DARURAT
Jika ada kendala:
- **Cek error_log** di vPanel.
- **Periksa `.env`** — salah host/nama/user/pass adalah penyebab paling umum "Layanan database tidak tersedia".
- **Pastikan `.htaccess` ter-upload** — tanpanya file sensitif tidak terlindungi.
- Dokumentasi lengkap: `INFINITYFREE_DEPLOYMENT.md`, `FINAL_SECURITY_AUDIT.md`, `database/exports/README_EXPORT.md`.
