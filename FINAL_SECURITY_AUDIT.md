# FINAL SECURITY AUDIT — IR PARFUM

**Tanggal:** 29 November 2026 · **Metode:** audit kode + pengujian aktif (15 suite, browser, Apache nyata untuk .htaccess). Status: VERIFIED / NOT VERIFIED / NEEDS MANUAL CONFIGURATION.

## 1. RINGKASAN

| Severity | Jumlah |
|---|---|
| CRITICAL | **0** |
| HIGH | **0** |
| MEDIUM | **0** (2 temuan dari audit sebelumnya telah diperbaiki) |
| LOW | 3 (hardening opsional, lihat §3) |
| INFO | 5 |

## 2. HASIL PER ITEM

### 2.1 Injection & Output
| Item | Status | Bukti |
|---|---|---|
| SQL Injection — seluruh query pakai prepared statement + bind; interpolasi hanya konstanta/whitelist/int | **VERIFIED** | models/*, halaman CRUD; test http_rbac & e2e PASS |
| Stored XSS atribut `data-unit` (pembelian.php) | **DIPERBAIKI & VERIFIED** | `e()` di pembelian.php:178-182 (perbaikan final cleanup) |
| Echo DB tanpa escape (material/formula/pembelian unit & category) | **DIPERBAIKI & VERIFIED** | `e()` di material.php:496, formula.php:258, pembelian.php:182 |
| XSS output landing & halaman lain | **VERIFIED** | htmlspecialchars/e()/JSON_HEX di seluruh output |
| Path traversal / LFI / RFI | **VERIFIED** | 0 include/fopen dengan input request; MediaService absolutePath + realpath containment |

### 2.2 Autentikasi, Session, RBAC
| Item | Status |
|---|---|
| Password hashing bcrypt (password_hash/verify, tanpa md5/sha1) | **VERIFIED** |
| Brute-force: login_attempts 5×/15 menit per user+IP-hash, pesan generik | **VERIFIED** |
| Session: strict mode, cookie-only, HttpOnly, SameSite=Lax, idle 1800 dtk, regenerate saat login | **VERIFIED** |
| RBAC: requireLogin/requireRole/requireActiveReseller terpetakan benar di semua halaman | **VERIFIED** (browser: kasir→users 403, reseller→users 403, reseller→owner 403) |
| Guard reseller aktif: re-validasi DB tiap request, fail-closed | **VERIFIED** (reseller_active_guard_test PASS) |

### 2.3 CSRF, IDOR, Integritas Transaksi
| Item | Status |
|---|---|
| CSRF global semua POST (hash_equals) + csrfField di 65 form | **VERIFIED** (http_rbac PASS) |
| IDOR cancelPO (`?int $resellerId` + filter kepemilikan + role check) | **VERIFIED** (idor_cancel_po_test 42 asersi PASS) |
| IDOR data reseller lain (penjualan/PO/tagihan/laporan di-scope session reseller_id) | **VERIFIED** |
| Inventory ledger `stock_movements` + recordStockMovement di 6 alur | **VERIFIED** (full_regression & media_module PASS) |

### 2.4 Upload & File
| Item | Status |
|---|---|
| Media upload: MIME whitelist finfo, maks 5 MB, 8000px, nama acak, re-encode GD (fallback aman), anti-traversal | **VERIFIED** (media_module_test PASS) |
| Eksekusi PHP di storage dicegah (`Require all denied`) | **VERIFIED** |
| media_public.php: hanya id numerik + status PUBLISHED + containment | **VERIFIED** |

### 2.5 HTTP & Header
| Item | Status |
|---|---|
| CSP: `default-src 'self'`; `script-src 'self' 'nonce-…'` **TANPA unsafe-inline** (style-src unsafe-inline dipertahankan sesuai kebutuhan aplikasi) | **VERIFIED** (header live + test_csp_nonce) |
| 0 inline event handler (94 → 0) | **VERIFIED** (inline_handler_test PASS) |
| X-Frame-Options DENY, nosniff, Referrer-Policy, Permissions-Policy, base-uri, form-action, frame-ancestors none, object-src none, HSTS saat HTTPS | **VERIFIED** |
| Info disclosure: display_errors=0 saat APP_ENV=production, handler 500 generik, Options -Indexes | **VERIFIED** |

### 2.6 Proteksi File Publik (diuji dengan Apache 2.4 nyata, port 8081 sementara)
| Resource | Hasil |
|---|---|
| `/.env` (dotfile) | **403** |
| `/tests/…` | **403** |
| `/config/…`, `/models/…`, `/classes/…`, `/database/…`, `/docs/…`, `/storage/…`, `/.superpowers/…` | **403** |
| `*.sql`, `*.md`, `*.json`, `*.log`, `*.bak`, `*.ini`, `*.sh`, `*.bat`, `*.yaml`, `*.yml` | **403** |
| Aset publik (assets/*.png) & halaman | **200** |

**Catatan penting:** server lokal port 80 adalah **nginx** (tidak membaca `.htaccess`); proteksi di atas berlaku pada hosting Apache/LiteSpeed InfinityFree ("Full .htaccess Support" — diverifikasi di audit Tahap 7). NOT VERIFIED di lingkungan lokal-nginx.

## 3. LOW (hardening opsional, tidak memblokir deploy)
1. Rate-limit login belum punya lockout global per-akun & delay (mitigasi timing enumeration).
2. Pembuatan akun reseller (reseller.php) belum menerapkan kebijakan kekuatan password seperti users.php.
3. Nama cookie session default `PHPSESSID` (opsional unik) & belum ada header COOP/CORP.

## 4. NEEDS MANUAL CONFIGURATION (pasca-deploy di hosting)
1. Verifikasi `$_SERVER['HTTPS']` di balik edge SSL InfinityFree via `phpinfo()` (sekali, lalu hapus) — menentukan cookie `Secure` & HSTS.
2. Verifikasi ekstensi wajib: pdo_mysql, fileinfo (gd opsional).
3. Rotasi password DB bila diinginkan (nilai lama hanya tersimpan di backup lokal di luar project).
4. `APP_ENV=production` + DB_* dari vPanel di `.env` server.

## 5. KESIMPULAN
Tidak ada temuan CRITICAL/HIGH/MEDIUM tersisa. Baseline keamanan Tahap 1–6 utuh, temuan MEDIUM audit Tahap 7 telah ditutup pada final cleanup, proteksi akses file diverifikasi dengan Apache nyata. Aplikasi siap deploy dari sisi keamanan dengan catatan konfigurasi manual pada §4.
