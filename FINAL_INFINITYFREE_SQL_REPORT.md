# FINAL INFINITYFREE SQL REPORT — IR PARFUM

**Tanggal:** 29 November 2026 · **Sumber kebenaran:** database final `ir_collections_fix` (struktur aktual) + migration kanonik `database/migrations/*.sql` (0001_core_schema, 20261129_security_inventory, 20261129_reseller_module, 0002_media, 0003_product_landing_fields).

---

## 1. FILE YANG DIHASILKAN — `database/exports/`

| File | Ukuran | Isi |
|---|---|---|
| `ir_parfum_infinityfree_schema.sql` | 34.2 KB | Struktur 37 tabel, 40 FK, index, unique, enum, default — **tanpa data** |
| `ir_parfum_infinityfree_seed.sql` | 2.6 KB | 11 bahan master (materials) + 16 pengaturan (pengaturan), sumber migration 0001 |
| `README_EXPORT.md` | — | Panduan lengkap: buat DB di vPanel, ambil DB_HOST/NAME/USER/PASS, import via phpMyAdmin, buat akun Owner pertama dengan hash bcrypt, konfigurasi `.env` produksi, verifikasi pasca-import |

## 2. STRUKTUR YANG DIEKSPOR (divalidasi)

| Objek | Jumlah | Status |
|---|---|---|
| Tabel | **37** | VERIFIED (sama dengan DB final & migration) |
| PRIMARY KEY | **37** | VERIFIED |
| FOREIGN KEY | **40** (29 CASCADE, 10 SET NULL, 1 RESTRICT) | VERIFIED |
| UNIQUE KEY | **17** | VERIFIED |
| Key/index sekunder | **47** entri (termasuk index FK otomatis) | VERIFIED |
| View / Trigger / CHECK | 0 / 0 / 0 | VERIFIED (tidak ada yang hilang) |
| Engine | InnoDB 100% | VERIFIED |
| Collation | `utf8mb4_unicode_ci` 100% | VERIFIED (kompatibel MySQL 5.7+ / MariaDB 10.x) |

## 3. PROSES PEMBUATAN & NORMALISASI

1. `mysqldump --no-data --default-character-set=utf8mb4 --skip-comments` dari `ir_collections_fix` (via `--result-file`, UTF-8 murni).
2. Normalisasi: version-comment `/*!50503 … */` → statement biasa (agar dieksekusi penuh di MariaDB/5.7); counter `AUTO_INCREMENT=N` dihapus (anomali counter lokal tidak ikut; counter segar di hosting).
3. Verifikasi scan: tidak ada `utf8mb4_0900`, `/*!800`, `CHECK (`, `VISIBLE/INVISIBLE` — **0 temuan**.
4. Tidak ada `CREATE DATABASE`, `USE`, kredensial, atau `INSERT` di file schema (0 INSERT).
5. Seed disalin verbatim dari migration kanonik 0001 (bukan dari data uji), tanpa akun/password.

## 4. VALIDASI IMPORT (database uji terisolasi)

Dibuat database scratch `irparfum_export_validation` (terpisah dari semua DB project), import schema → import seed, lalu diverifikasi:

| Pemeriksaan | Hasil |
|---|---|
| Tabel terbentuk | 37 ✓ |
| FK terbentuk | 40 ✓ |
| materials | 11 baris ✓ |
| pengaturan | 16 baris ✓ |
| users / resellers / transaksi | 0 / 0 / 0 ✓ |
| Error import | 0 ✓ |

Database scratch **dihapus kembali** setelah validasi (tidak ada DB project yang disentuh; `ir_collections_fix` tidak diubah).

## 5. KEAMANAN EXPORT

- Tidak ada credential/password DB di kedua file SQL (scan kata `password` hanya muncul di komentar penjelasan seed yang menyatakan ketiadaan password).
- Tidak ada akun Owner, akun uji, reseller A/B, transaksi lokal, atau data pribadi.
- Password default **tidak** dibuat — akun Owner pertama dibuat manual dengan hash bcrypt (prosedur di README).
- Dump legacy (`migration.sql`, `database/migration.sql`, `scentory_essence.sql`) **tidak digunakan** dan wajib dikecualikan dari upload.

## 6. YANG PERLU DIKONFIGURASI MANUAL DI INFINITYFREE

| Item | Sumber | Status |
|---|---|---|
| `DB_HOST` | vPanel → MySQL Databases → MySQL Host (`sqlXXX.infinityfree.com`) | NEEDS MANUAL CONFIGURATION — diisi oleh pemilik |
| `DB_NAME` | vPanel → Create Database | NEEDS MANUAL CONFIGURATION |
| `DB_USER` | vPanel → MySQL Username | NEEDS MANUAL CONFIGURATION |
| `DB_PASS` | Password vPanel/FTP | NEEDS MANUAL CONFIGURATION — **tidak ditulis di mana pun** |
| `APP_ENV=production` | File `.env` di server | NEEDS MANUAL CONFIGURATION |
| Akun Owner pertama | Hash bcrypt lokal → INSERT via phpMyAdmin (SQL contoh di README) | NEEDS MANUAL CONFIGURATION |
| SSL/HTTPS | vPanel | NEEDS MANUAL CONFIGURATION |
| Ekstensi PHP | Verifikasi `phpinfo()` pasca-deploy (pdo_mysql & fileinfo wajib; gd opsional) | NEEDS MANUAL CONFIGURATION |

## 7. RISIKO TERSISA

1. **Kompatibilitas MariaDB** (target hosting): struktur bebas fitur MySQL 8-only — VERIFIED. Namun `sql_mode` default 5.7 (strict + ONLY_FULL_GROUP_BY) berbeda dengan dev lokal (kosong); disarankan smoke-test query laporan setelah import.
2. Counter `AUTO_INCREMENT` segar di hosting (anomali lokal tidak ikut) — baik untuk DB baru.
3. Import via phpMyAdmin perlu urutan: schema → seed → akun Owner (dokumentasikan di README).
4. Tidak ada proses otomatis sinkronisasi DB lokal↔hosting; semua perubahan manual lewat SQL bila diperlukan (bukan blocker untuk go-live).
