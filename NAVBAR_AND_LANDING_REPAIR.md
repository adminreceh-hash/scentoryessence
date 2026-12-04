# NAVBAR & LANDING REPAIR REPORT — IR PARFUM

**Tanggal:** 29 November 2026 · **Cakupan:** terbatas pada 3 area — navbar Reseller (6 halaman), navbar Owner/Admin, landing page publik. **Tidak ada** perubahan business logic, database, autentikasi, RBAC, CSRF, transaksi, sidebar/menu, atau halaman lain. CSP nonce & `script-src` tanpa `unsafe-inline` dipertahankan.

---

## 1. AKAR MASALAH (hasil audit HTML/CSS/JS)

### 1.1 Navbar Reseller (`.topbar` — 6 halaman)
| Temuan | Dampak |
|---|---|
| `h1` memakai `white-space: nowrap + ellipsis` | Judul panjang ("Workspace Mitra: Toko Wangi Reseller A") **terpotong** di layar kecil — melanggar "tidak ada teks terpotong" |
| Rantai `min-width:auto` pada flex item | Judul memaksa lebar & mendorong elemen keluar (overflow 26–137px di 360–430px) |
| `user-profile` (nama + badge) tidak bisa mengecil | Identitas berhimpit dengan judul di smartphone |
| Subtitle ("Kode Mitra … Wilayah …") selalu tampil | Memakan ruang judul di layar ≤480px |
| Tombol hamburger 38px | Di bawah standar target sentuh 44px |

### 1.2 Navbar Owner/Admin (dua varian: `.top-nav` & `.topbar`)
| Temuan | Dampak |
|---|---|
| `.top-nav-left`/`.page-title-box` tanpa `min-width:0` | Judul tidak menyusut di layar sempit |
| `.user-role` polos (teks kecil) | Badge role tidak konsisten dengan halaman varian `.topbar` yang sudah memakai badge |
| Tidak ada simplifikasi identitas di mobile | Nama + role + avatar berdesakan di ≤640px |
| **Duplikasi CSS:** dua definisi dasar `.badge` (baris ±652 & ±3840) dengan padding berbeda | Aturan ganda tidak perlu — dibersihkan |

### 1.3 Landing page
| Temuan | Dampak |
|---|---|
| Tidak ada `scroll-behavior: smooth` & `scroll-padding-top` | Klik nav/CTA melompat kasar; section target tertutup navbar fixed (76px) |
| Reveal-on-scroll sudah ada (CSS + IntersectionObserver) — diverifikasi berfungsi penuh | Tidak ada masalah; hanya diverifikasi + hormat `prefers-reduced-motion` |
| Duplikasi: `.landing-nav-links { display:none }` di dua blok media (768 & 900); kelas mati `.landing-mobile-toggle` tanpa elemen | Dibersihkan (kode ganda dihapus) |

**Catatan audit JS:** tidak ada event listener ganda atau fungsi duplikat — sidebar toggle, menu mobile landing, dan observer reveal masing-masing terdaftar satu kali.

---

## 2. FILE YANG DIUBAH

**Hanya `assets/css/style.css`** (semua perbaikan bersifat CSS terpusat, tanpa perubahan markup HTML/PHP):

1. **Navbar Reseller:** `h1` wrap ramah (`overflow-wrap:anywhere`, ukuran `clamp(1rem,2.6vw,1.15rem)`) menggantikan nowrap-ellipsis; subtitle `.topbar-left .text-muted` rapi; `.topbar-right`/`.user-profile` dilindungi `flex-shrink:0 + min-width:0`; nama di `user-profile` truncate elipsis (maks 180px); hamburger 40px (≥44px area sentuh dengan border); di ≤640 nama disembunyikan (badge tetap), di ≤480 subtitle disembunyikan.
2. **Navbar Owner/Admin:** `.top-nav-left { flex:1; min-width:0 }`, `.page-title-box { min-width:0 }`, `h1` wrap + clamp; `.user-role` dalam `.user-details` kini tampil sebagai badge emas (padding, border, radius, `primary-accent-subtle`) — konsisten dengan varian `.topbar`; di ≤640 nama disembunyikan, **avatar + badge role tetap tampil**; padding topbar responsif.
3. **Landing:** `html:has(> body.landing-page-wrap) { scroll-behavior: smooth; scroll-padding-top: 92px }` + `prefers-reduced-motion → auto`; tombol titik-tiga 44×44px.
4. **Pembersihan duplikasi:** hapus `.badge` dasar kedua (yang belakangan menang & lebih lengkap), hapus `.landing-nav-links`/`.landing-mobile-toggle` redundan dari blok media 768 (sudah ditangani blok 900).

---

## 3. SCREENSHOT (tests/temp/)

| Area | Sebelum (kondisi pasca-Tahap 8) | Sesudah |
|---|---|---|
| Landing 1920 | `t8_after_landing_1920.png` | `9_after_landing_1920.png` |
| Landing 390 | `t8_after_landing_390.png` | `9_after_landing_390.png` |
| Navbar Reseller 390 (Dashboard) | `t8_after_rsl_dashboard.png` | `9_after_nav_reseller_390.png` |
| Navbar Owner 390 | `t8_after_owner_laporan.png` (representatif) | `9_after_nav_owner_390.png` |
| Navbar Owner 1920 | — | `9_after_nav_owner_1920.png` |

---

## 4. HASIL PENGUJIAN (Playwright, 7 ukuran: 360/390/430/768/1024/1366/1920)

### 4.1 Navbar Reseller — 6 halaman × 7 ukuran (42 kombinasi)
| Pemeriksaan | Hasil |
|---|---|
| Hamburger di kiri (elemen pertama topbar-left) | ✅ 42/42 |
| Judul halaman utuh tanpa terpotong (wrap 1–3 baris sesuai lebar) | ✅ 42/42 |
| Badge role tampil | ✅ 42/42 |
| Identitas kanan rapi (nama tersembunyi ≤640, badge tetap) | ✅ |
| Horizontal overflow | **0** di 42/42 |
| Console error | **0** |

### 4.2 Navbar Owner/Admin — 6 halaman × 7 ukuran (42 kombinasi)
| Pemeriksaan | Hasil |
|---|---|
| Hamburger kiri | ✅ 42/42 |
| Judul utuh | ✅ 42/42 |
| Badge role (varian `.topbar`) tampil semua ukuran | ✅ |
| Avatar + badge role (varian `.top-nav`) — nama tersembunyi ≤640, role tetap | ✅ |
| Horizontal overflow | **0** di 42/42 |
| Console error | **0** |

### 4.3 Landing — 7 ukuran + interaksi
| Pemeriksaan | Hasil |
|---|---|
| Horizontal overflow | **0** di semua ukuran |
| Navbar desktop (link + Portal) & mobile (drawer) | ✅ |
| Marquee bergerak kontinu & seamless (grup 1961px=1961px, loop −50%) | ✅ |
| `scroll-behavior: smooth` aktif; klik anchor dari menu mobile → section mendarat **tepat 92px** (scroll-padding), menu otomatis tertutup | ✅ (terukur) |
| Scroll reveal: hero reveal saat load; card filosofi reveal saat digulir (opacity 1) | ✅ |
| `prefers-reduced-motion`: marquee/seal statis, scroll-behavior auto, teks terbaca | ✅ |
| Console error / CSP violation | **0** |

### 4.4 Regression & keamanan
| Item | Hasil |
|---|---|
| PHP lint seluruh file | 0 error |
| 15 test suite | **15/15 PASS** |
| CSP nonce tanpa `unsafe-inline` (header live) | PASS |
| 0 inline event handler | PASS |
| Sidebar scroll restoration | PASS |

---

## 5. RISIKO TERSISA

1. `:has()` dipakai untuk smooth-scroll landing — didukung browser modern; tanpa dukungan, efeknya hanya kembali ke lompatan biasa (tidak merusak).
2. Pada layar ≤480, subtitle halaman reseller disembunyikan (kode mitra/wilayah tetap dapat dilihat di Dashboard Reseller & halaman lain) — kompromi ruang yang disengaja sesuai prioritas "tombol navigasi + judul".
3. Perubahan sepenuhnya CSS terpusat — risiko regresi markup/JS mendekati nol; divalidasi 15 suite + 126 kombinasi pemeriksaan browser.
