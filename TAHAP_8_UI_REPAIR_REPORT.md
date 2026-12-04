# TAHAP 8 — UI/UX REPAIR & RESPONSIVE OPTIMIZATION REPORT

**Tanggal:** 29 November 2026 · **Lingkungan uji:** nginx test `:8080` (DB `irparfum_test_stabilization`) + produksi `:80` (DB `ir_collections_fix`) · **Alat:** Playwright (7 ukuran viewport), PHP lint, 15 test suite.

---

## 1. TEMUAN AWAL & AKAR MASALAH

### 1.1 Landing page (prioritas utama)

| # | Gejala | Akar masalah (VERIFIED) |
|---|---|---|
| L1 | Running text/marquee **tidak bergerak sama sekali** | `@keyframes tickerSlide` **tidak ada di seluruh file CSS** — `animation: tickerSlide 28s linear infinite` menunjuk keyframes yang tak pernah didefinisikan |
| L2 | Navbar mobile berantakan: link desktop tetap tampil di 390px, berhimpit dengan logo & tombol | Dua blok `@media` (1024 & 768) **tertelan komentar `/*` yang tidak ditutup** (header section di sekitar baris 2449/2465 CSS) — browser mengabaikan seluruh aturan responsive di dalamnya. Diverifikasi via CSSOM: blok media hilang dari stylesheet |
| L3 | Menu `reveal-on-scroll` tidak pernah muncul efeknya | Aturan `.reveal-on-scroll` ikut tertelan komentar yang sama |
| L4 | Seal hero tidak berputar, floating card tanpa fade | `@keyframes rotateSeal` & `@keyframes fadeUp` hilang; `modalFadeIn`/`modalSlideUp` juga sempat tertelan komentar lain (baris 1858) |
| L5 | Marquee bila berjalan akan "melompat" saat ulang (struktur 10 item dalam 1 track) | Track tunggal tanpa duplikasi grup — tidak mungkin loop seamless; diganti struktur 2 grup identik + `translateX(-50%)` |
| L6 | Sisa 1–7 px horizontal scroll di landing | `.landing-page-wrap { overflow-x: hidden }` tidak aktif karena rule-nya ikut rusak akibat sisa teks komentar (baris 1873–1875 tanpa pembuka `/*`); ditambah `overflow-x: clip` pada `html:has(> body.landing-page-wrap)` |
| L7 | Breakpoint menu mobile 768px — rentang 769–900px sempit (link + tombol portal berdesakan) | Breakpoint dinaikkan ke 900px + pengetatan gap/padding 1024px |

### 1.2 Laporan Kemitraan (reseller_laporan.php)

| # | Gejala | Akar masalah |
|---|---|---|
| K1 | 4 kartu statistik dipaksa satu baris; judul/nominal/deskripsi berhimpit & terpotong | `.stats-grid` minmax 220px + kartu memakai struktur lama (h3 + p + span di dalam flex-row) tanpa hierarki vertikal |
| K2 | Filter periode terlalu tinggi & renggang | Filter dibungkus card + `form-row` grid 220px — 4 field vertikal bertumpuk |
| K3 | Tabel melebar | Tanpa `min-width` khusus tabel — sebenarnya sudah dalam `.table-responsive`, namun kartu/track grid `minmax(360px,1fr)` di halaman lain memaksa lebar |

### 1.3 Workspace Reseller (6 halaman)

| # | Gejala | Akar masalah |
|---|---|---|
| R1 | reseller_dashboard overflow 67–137px di 430/390/360 | (a) H1 topbar "Workspace Mitra: …" tidak bisa menyusut — rantai `min-width:auto` pada flex item; (b) alert tagihan (teks + tombol) tidak mengecil |
| R2 | reseller_laporan_saya overflow 106px @1024, 37px @360 | Kartu statistik pola lama (h3+p+span horizontal) tanpa pembungkus `.stat-content` |
| R3 | Kartu statistik di 9 halaman memakai pola lama yang sama | Diperbaiki sentral dengan `:has()` agar konsisten di semua halaman |

### 1.4 Halaman Owner/Admin

| # | Gejala | Akar masalah |
|---|---|---|
| O1 | laporan.php, penjualan.php, pembelian.php, formula.php, produksi.php overflow 10–80px di 360–430px | `grid-template-columns: repeat(auto-fit, minmax(360px/420px, 1fr))` — track minimum melebihi lebar ponsel |

---

## 2. FILE YANG DIUBAH

| File | Perubahan |
|---|---|
| `assets/css/style.css` | (a) perbaiki 3 komentar CSS yang menelan aturan; (b) tambah `@keyframes tickerSlide/rotateSeal/fadeUp`; (c) marquee 2-grup seamless + `prefers-reduced-motion`; (d) navbar landing breakpoint 900px + gap 1024px + dropdown max-height scroll; (e) hero/section mobile (768 & 480) + clamp judul + floating card + CTA full-width; (f) `.stats-grid--report`, `.stat-card:not(:has(.stat-icon))` vertikal, `.stat-label/.stat-number/.stat-desc`, angka responsif ≤640px; (g) `.report-filter-grid` 1 baris → 2 kolom → 1 kolom; (h) `.topbar-left > * { min-width: 0 }` + `flex:1`; (i) `.alert.d-flex` min-width + shrink tombol; (j) `html:has(> body.landing-page-wrap) { overflow-x: clip }` |
| `index.php` | Struktur ticker jadi 2 grup identik (aria-hidden pada duplikat); tanpa perubahan data/query |
| `reseller_laporan.php` | Filter jadi `filter-form report-filter-grid` satu baris; 4 kartu statistik jadi hierarki label→nominal→deskripsi (`stat-label/stat-number/stat-desc`) — **query & perhitungan TIDAK diubah** |
| `laporan.php`, `penjualan.php`, `pembelian.php`, `formula.php`, `produksi.php` | `minmax(Npx, 1fr)` → `minmax(min(100%, Npx), 1fr)` |

**Tidak diubah:** business logic, query, autentikasi, RBAC, CSRF, CSP, session, ledger, migrasi, struktur database, data.

---

## 3. SCREENSHOT

Semua di `tests/temp/`. Sebelum/sesudah:

| Halaman | Sebelum | Sesudah |
|---|---|---|
| Landing desktop 1920 | `t8_before_landing_1920.png` | `t8_after_landing_1920.png` |
| Landing mobile 390 | `t8_before_landing_390.png` | `t8_after_landing_390.png` |
| Menu mobile landing (drawer) | — | `t8_after_landing_mobile_menu.png` |
| Laporan Kemitraan desktop 1920 | — | `t8_after_laporan_1920.png` |
| Laporan Kemitraan mobile 390 | `t8_before_laporan_390_reconstruction.png`* | `t8_after_laporan_390.png` |
| Dashboard Reseller 390 | — | `t8_after_rsl_dashboard.png` |
| Kasir Penjualan 390 | — | `t8_after_rsl_kasir.png` |
| Etalase Produk 390 | — | `t8_after_rsl_etalase.png` |
| Permintaan Stok (PO) 390 | — | `t8_after_rsl_po.png` |
| Tagihan & Pembayaran 390 | — | `t8_after_rsl_tagihan.png` |
| Laporan Kinerja 390 | — | `t8_after_rsl_kinerja.png` |
| Laporan Operasional (owner) 390 | — | `t8_after_owner_laporan.png` |
| Formula Racikan (owner) 390 | — | `t8_after_owner_formula.png` |
| Laporan Kemitraan (owner) 390 | — | `t8_after_owner_kemitraan.png` |

\* Screenshot "sebelum" Laporan Kemitraan adalah **rekonstruksi berlabel** (kartu 4-kolom dipaksa lewat injeksi style sementara, untuk menunjukkan kondisi sebelum perbaikan) karena perbaikan sudah diterapkan sebelum sesi screenshot dimulai. Screenshot landing "sebelum" adalah asli (diambil sebelum perbaikan). Tidak ada klaim screenshot yang direkayasa tanpa label.

---

## 4. HASIL PENGUJIAN

### 4.1 Landing (6 ukuran: 360/390/430/768/1366/1920)
| Pemeriksaan | Hasil |
|---|---|
| Horizontal overflow | **0 di semua ukuran** (scrollWidth = clientWidth) |
| Navbar mobile (≤900px): link tersembunyi, tombol titik-tiga tampil, drawer buka/tutup/backdrop/Escape/link-tutup | VERIFIED |
| Navbar desktop: logo + link + Portal Masuk proporsional | VERIFIED |
| Marquee bergerak kontinu | VERIFIED (perpindahan terukur ~27px/450ms di semua ukuran) |
| Marquee seamless | VERIFIED (grup 1961px = 1961px; track 3922px; loop = −50%) |
| `prefers-reduced-motion`: animasi mati, teks tetap terbaca | VERIFIED |
| Hero 1 kolom (mobile) / 2 kolom (desktop), judul clamp 30.4–56px | VERIFIED |
| Modal detail produk ≤90vh + scroll | VERIFIED |
| Console error / CSP violation | **0** |

### 4.2 Laporan Kemitraan (1920/1366/768/390)
| Ukuran | Kartu per baris | Filter kolom | Tabel | Overflow |
|---|---|---|---|---|
| 1920 | 4 | 1 baris | muat | 0 |
| 1366 | 4 | 1 baris | muat | 0 |
| 768 | 2×2 | 2 | scroll dalam container | 0 |
| 390 | 1 | 1 | scroll dalam container | 0 |

Nominal `nowrap` (Rp 0 / +Rp 0 tidak terpecah), hierarki label→nominal→deskripsi terpisah.

### 4.3 Sweep 7 ukuran (360–1920) — 6 halaman Reseller + 15 halaman Owner
| Kategori | Hasil |
|---|---|
| Halaman dengan overflow/leak setelah perbaikan | **0 dari 21 halaman × 7 ukuran (147 kombinasi)** |
| Console error | **0** |
| Modal reseller di 390px | panel 350×732, muat viewport, 0 overflow |
| Tabel lebar | selalu scroll hanya di `.table-responsive` |

Sebelum perbaikan: reseller_dashboard (overflow 67–137px), reseller_laporan_saya (7–106px), laporan/penjualan/pembelian/formula (10–80px). Semua kini 0.

### 4.4 Regression & keamanan
| Item | Hasil |
|---|---|
| PHP lint (80 file runtime+config+tests) | PASS, 0 error |
| 15 test suite (full_regression, e2e, http_rbac, reseller_module, unauthorized, idor, guard, media, rebrand, plf, landing, ui_consistency, csp, inline_handler, sidebar_nav) | **15/15 PASS** |
| CSP `script-src` tanpa unsafe-inline + nonce | PASS (header live) |
| 0 inline event handler | PASS |
| Sidebar scroll restoration | PASS |

---

## 5. RISIKO TERSISA

1. `:has()` dipakai untuk deteksi pola kartu statistik lama — didukung semua browser modern (Chrome 105+, Safari 15.4+, Firefox 121+); pada browser sangat lama kartu tetap tampil (hanya susunan horizontal, tidak rusak).
2. Screenshot "sebelum" Laporan Kemitraan adalah rekonstruksi berlabel (bukan tangkapan asli) — dicatat jujur di atas.
3. Google Fonts tetap menjadi satu-satunya dependensi eksternal landing (kosmetik; fallback serif/sans berfungsi).
4. Tidak ada perubahan pada data, query, atau keamanan — risiko regresi fungsional rendah dan telah diuji 15 suite.
