<?php
/**
 * IR PARFUM — PUBLIC LANDING PAGE (index.php)
 * Implementasi langsung dari landingpage.php (bukan redirect).
 * Slider hanya menampilkan produk nyata dari database; tanpa data dummy.
 * Gambar produk: aset lokal tervalidasi atau media PUBLISHED via
 * media_public.php (MediaService Tahap 4). Empty-state jujur bila kosong.
 */
require_once 'config/config.php';
require_once 'models/Pengaturan.php';

$database = new Database();
$db = $database->getConnection();
$pengaturan = new Pengaturan($db);

$nama_toko = $pengaturan->get('nama_toko') ?? APP_NAME;
$alamat_toko = $pengaturan->get('alamat_toko') ?? 'Karawang, Jawa Barat';
$email_toko = $pengaturan->get('email_toko') ?? 'ircollections025@gmail.com';

// Produk untuk slider: data nyata dari database (tanpa fallback dummy)
$stmt = $db->query("SELECT id, name, size_ml, stock, harga_jual, deskripsi, image_path, kategori_aroma, karakter_aroma, label_produk FROM products ORDER BY id ASC");
$featured_products = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Gambar hero: aset statis bila tersedia, selain itu media PUBLISHED pertama,
// selain itu area foto disembunyikan (tanpa gambar karangan).
$hero_image = null;
if (is_file(__DIR__ . '/assets/vanallure.jpeg')) {
    $hero_image = 'assets/vanallure.jpeg';
} elseif (is_file(__DIR__ . '/assets/hero-perfume.jpg')) {
    $hero_image = 'assets/hero-perfume.jpg';
} else {
    $mediaService = new MediaService($db);
    $published = $mediaService->getPublished(1);
    if (!empty($published[0]['id'])) {
        $hero_image = mediaPublicUrl((int) $published[0]['id']);
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($nama_toko); ?> — Haute Parfumerie & Signature Pure Extrait</title>
    <meta name="description" content="Maison de parfum yang menghadirkan karya wewangian siap pakai berkualitas tinggi dalam standar Pure Extrait berkonsentrasi tinggi yang tahan lama sepanjang hari.">
    <link rel="icon" type="image/png" href="assets/irparfum.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,400;0,500;0,600;0,700;1,400;1,600&family=Plus+Jakarta+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="assets/css/dynamic.php?v=<?php echo time(); ?>">
</head>
<body class="landing-page-wrap">

    <header class="landing-navbar" id="landingNav">
        <div class="landing-nav-container">
            <a href="index.php" class="landing-brand" aria-label="<?php echo htmlspecialchars($nama_toko); ?>">
                <img src="assets/irparfum.png" alt="<?php echo htmlspecialchars($nama_toko); ?>" class="landing-brand-logo">
            </a>

            <nav>
                <ul class="landing-nav-links">
                    <li><a href="#koleksi" class="landing-nav-link">Koleksi Siap Pakai</a></li>
                    <li><a href="#filosofi" class="landing-nav-link">Filosofi Racikan</a></li>
                    <li><a href="#arsitektur" class="landing-nav-link">Arsitektur Aroma</a></li>
                </ul>
            </nav>
            <div class="landing-nav-actions">
         
                <a href="login.php" class="btn-portal-outline" title="Akses Portal Administrator & Reseller">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                    <span>Portal Masuk</span>
                </a>

                <button type="button" class="mobile-dots-menu-btn" id="mobileDotsBtn" aria-label="Menu Navigasi Mobile" aria-expanded="false">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor">
                        <circle cx="12" cy="5" r="2.2"/>
                        <circle cx="12" cy="12" r="2.2"/>
                        <circle cx="12" cy="19" r="2.2"/>
                    </svg>
                </button>
            </div>
        </div>
    </header>

 
    <div class="mobile-nav-backdrop" id="mobileNavBackdrop"></div>
    <div class="mobile-nav-dropdown" id="mobileNavDropdown" aria-hidden="true">
        <ul class="mobile-nav-list">
            <li>
                <a href="#koleksi" class="mobile-nav-item mobile-menu-link">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
                    <span>Koleksi Siap Pakai</span>
                </a>
            </li>
            <li>
                <a href="#filosofi" class="mobile-nav-item mobile-menu-link">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/></svg>
                    <span>Filosofi Racikan</span>
                </a>
            </li>
            <li>
                <a href="#arsitektur" class="mobile-nav-item mobile-menu-link">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="12 2 2 22 22 22"/></svg>
                    <span>Arsitektur Aroma</span>
                </a>
            </li>
        </ul>

        <div class="mobile-nav-divider"></div>

        <div class="mobile-nav-actions">
            <a href="login.php" class="btn btn-outline btn-sm" style="width: 100%; justify-content: center; padding: 9px; margin-top: 4px;">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                <span>Portal Masuk Mitra</span>
            </a>
        </div>
    </div>


    <main>
        <section class="hero-editorial-section">
            <div class="hero-editorial-grid">
                <div class="hero-editorial-left reveal-on-scroll">
                    <div class="hero-vol-kicker">
                        <span class="status-pulse-dot"></span>
                        <span>Maison de Parfum • Signature Handcrafted Collection</span>
                    </div>

                    <h1 class="hero-editorial-title">
                        Kemewahan Racikan <em>Pure Extrait</em> yang Menangkap Karakter Unik Anda
                    </h1>

                    <p class="hero-editorial-lead">
                        Bukan sekadar aroma pasaran. Setiap varian di IR Parfum adalah <strong>karya racikan eksklusif</strong> dalam standar <strong>Pure Extrait berkonsentrasi tinggi</strong>. Formula siap pakai yang otentik, memikat, dan berkelas—hadir untuk menyempurnakan penampilan Anda dengan jejak kemewahan yang bertahan sepanjang hari.
                    </p>

                    <div class="hero-editorial-actions">
                        <a href="#koleksi" class="btn btn-primary btn-lg">
                            <span>Pilih Koleksi Siap Pakai</span>
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><polyline points="19 12 12 19 5 12"/></svg>
                        </a>
                    </div>
                    <div class="hero-editorial-specs">
                        <div class="hero-spec-item">
                            <span class="hero-spec-dot"></span>
                            <span>Standar Pure Extrait Tinggi</span>
                        </div>
                        <div class="hero-spec-item">
                            <span class="hero-spec-dot"></span>
                            <span>Tahan Lama Sepanjang Hari</span>
                        </div>
                        <div class="hero-spec-item">
                            <span class="hero-spec-dot"></span>
                            <span>Formula Siap Pakai Otentik</span>
                        </div>
                        <div class="hero-spec-item">
                            <span class="hero-spec-dot"></span>
                            <span>Karakter Aroma Tidak Pasaran</span>
                        </div>
                    </div>
                </div>

                <?php if ($hero_image !== null): ?>
                <div class="hero-editorial-right reveal-on-scroll">
                    <div class="hero-visual-showcase">
                        <div class="hero-photo-wrapper">
                            <img src="<?php echo htmlspecialchars($hero_image); ?>" alt="IR Parfum Pure Extrait Edition" class="hero-main-photo">
                        </div>
                        <div class="hero-artisan-seal" aria-hidden="true">
                            <svg viewBox="0 0 100 100" class="seal-svg">
                                <path id="sealPath" d="M 50, 50 m -36, 0 a 36,36 0 1,1 72,0 a 36,36 0 1,1 -72,0" fill="none"/>
                                <text font-size="8.2" font-weight="600" letter-spacing="2.2" fill="#B8924A">
                                    <textPath href="#sealPath" startOffset="0%">✦ HAUTE PARFUMERIE ✦ SIGNATURE BLEND ✦</textPath>
                                </text>
                            </svg>
                            <span class="seal-center-mark">IR</span>
                        </div>

                        <div class="hero-floating-card">
                            <span class="hero-floating-card-kicker">SIGNATURE COLLECTION № 01</span>
                            <div class="hero-floating-card-title">Pure Extrait de Parfum • 50ml</div>
                            <div class="hero-floating-card-notes">
                                Calabrian Bergamot & Royal Aged Oud<br>
                                Formula Siap Pakai • Tahan Sepanjang Hari
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

            </div>
        </section>

        <section class="editorial-ticker-wrap" aria-label="Brand Highlights">
            <div class="editorial-ticker-track">
                <div class="editorial-ticker-group">
                    <span class="editorial-ticker-item"><span class="ticker-diamond">✦</span> SIGNATURE HANDCRAFTED BLEND</span>
                    <span class="editorial-ticker-item"><span class="ticker-diamond">✦</span> FORMULA SIAP PAKAI OTENTIK & TIDAK PASARAN</span>
                    <span class="editorial-ticker-item"><span class="ticker-diamond">✦</span> STANDAR PURE EXTRAIT BERKONSENTRASI TINGGI</span>
                    <span class="editorial-ticker-item"><span class="ticker-diamond">✦</span> JEJAK AROMA MEWAH SEPANJANG HARI</span>
                    <span class="editorial-ticker-item"><span class="ticker-diamond">✦</span> KOMPOSISI AROMA ELEGAN & MEMIKAT</span>
                </div>
                <div class="editorial-ticker-group" aria-hidden="true">
                    <span class="editorial-ticker-item"><span class="ticker-diamond">✦</span> SIGNATURE HANDCRAFTED BLEND</span>
                    <span class="editorial-ticker-item"><span class="ticker-diamond">✦</span> FORMULA SIAP PAKAI OTENTIK & TIDAK PASARAN</span>
                    <span class="editorial-ticker-item"><span class="ticker-diamond">✦</span> STANDAR PURE EXTRAIT BERKONSENTRASI TINGGI</span>
                    <span class="editorial-ticker-item"><span class="ticker-diamond">✦</span> JEJAK AROMA MEWAH SEPANJANG HARI</span>
                    <span class="editorial-ticker-item"><span class="ticker-diamond">✦</span> KOMPOSISI AROMA ELEGAN & MEMIKAT</span>
                </div>
            </div>
        </section>

        <section class="slider-section" id="koleksi">
            <div class="slider-container">
                <div class="slider-header reveal-on-scroll">
                    <div>
                        <span class="slider-kicker">Koleksi Siap Pakai • Signature Creation</span>
                        <h2 class="slider-title">Koleksi Varian Jadi Siap Pakai & Edisi Eksklusif</h2>
                        <p style="margin-top: 6px; color: var(--text-secondary); max-width: 600px;">
                            Setiap botol merupakan formula siap pakai yang diracik khusus dengan karakter kuat dan berkelas dalam standar Pure Extrait berkonsentrasi tinggi. Cukup pilih varian yang paling mewakili kepribadian Anda.
                        </p>
                    </div>
                    <?php if (!empty($featured_products)): ?>
                    <div class="slider-controls">
                        <div class="slider-index-indicator">
                            <span id="sliderCurrentIdx">01</span> / <span id="sliderTotalIdx"><?php echo str_pad((string)count($featured_products), 2, '0', STR_PAD_LEFT); ?></span>
                        </div>
                        <button class="slider-arrow-btn" id="slidePrevBtn" aria-label="Geser ke kiri">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
                        </button>
                        <button class="slider-arrow-btn" id="slideNextBtn" aria-label="Geser ke kanan">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
                        </button>
                    </div>
                    <?php endif; ?>
                </div>


                <div class="slider-viewport" id="productSliderTrack">
                    <?php if (empty($featured_products)): ?>
                        <div class="slider-empty-state">
                            <h3>Koleksi sedang dipersiapkan</h3>
                            <p>Varian siap pakai akan segera tampil di sini. Nantikan koleksi signature IR Parfum berikutnya.</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($featured_products as $index => $prod): ?>
                            <?php 
                                $label = !empty($prod['label_produk']) ? $prod['label_produk'] : 'Signature Pure Extrait';
                                $kategori = !empty($prod['kategori_aroma']) ? $prod['kategori_aroma'] : 'Pure Extrait Collection';
                                $karakter = !empty($prod['karakter_aroma']) ? $prod['karakter_aroma'] : '';
                                $img = validateProductImagePath($prod['image_path'] ?? '', $db);
                                $price_formatted = 'Rp ' . number_format($prod['harga_jual'], 0, ',', '.');
                            ?>
                            <article class="product-slide-card reveal-on-scroll" data-index="<?php echo $index; ?>">
                                <div class="product-card-image-wrap">
                                    <div class="product-badge-overlay">
                                        <span class="badge badge-gold"><?php echo htmlspecialchars($label); ?></span>
                                    </div>
                                    <?php if ($img !== null): ?>
                                    <img src="<?php echo htmlspecialchars($img); ?>" alt="<?php echo htmlspecialchars($prod['name']); ?>" class="product-card-image" loading="lazy">
                                    <?php else: ?>
                                    <div class="product-card-image-placeholder" aria-hidden="true">IR</div>
                                    <?php endif; ?>
                                </div>

                                <div class="product-card-body">
                                    <span class="product-category-meta"><?php echo htmlspecialchars($kategori); ?> • <?php echo round($prod['size_ml']); ?>ml</span>
                                    <h3 class="product-card-title"><?php echo htmlspecialchars($prod['name']); ?></h3>
                                    <p class="product-card-desc"><?php echo htmlspecialchars($prod['deskripsi'] ?? 'Formula wewangian siap pakai yang berkelas dan memikat.'); ?></p>

                                    <?php if ($karakter !== ''): ?>
                                    <div class="product-notes-box">
                                        <strong style="color: var(--text-primary); font-size: 0.74rem; text-transform: uppercase; display: block; margin-bottom: 3px;">Karakter Aroma:</strong>
                                        <span><?php echo nl2br(htmlspecialchars($karakter)); ?></span>
                                    </div>
                                    <?php endif; ?>

                                    <div class="product-card-footer">
                                        <div class="product-price-wrap">
                                            <span class="product-price-label">Harga Koleksi</span>
                                            <span class="product-price-amount"><?php echo $price_formatted; ?></span>
                                        </div>
                                        <div style="display: flex; gap: 8px;">
                                            <button type="button" 
                                                    class="btn btn-outline btn-sm open-aroma-detail"
                                                    data-id="<?php echo (int)$prod['id']; ?>"
                                                    data-name="<?php echo htmlspecialchars($prod['name']); ?>"
                                                    data-label="<?php echo htmlspecialchars($label); ?>"
                                                    data-kategori="<?php echo htmlspecialchars($kategori); ?>"
                                                    data-karakter="<?php echo htmlspecialchars($karakter); ?>"
                                                    data-desc="<?php echo htmlspecialchars($prod['deskripsi'] ?? ''); ?>"
                                                    data-price="<?php echo $price_formatted; ?>"
                                                    data-size="<?php echo round($prod['size_ml']); ?>ml Pure Extrait">
                                                Detail
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </section>


        <section class="atelier-spread-section" id="filosofi">
            <div class="atelier-spread-grid">
                
                <div class="atelier-quote-card reveal-on-scroll">
                    <p class="atelier-quote-text">
                        "Parfum sejati bukanlah topeng penutup, melainkan cermin karakter terdalam yang diekspresikan melalui keanggunan molekul aroma berkualitas tinggi."
                    </p>
                    <div class="atelier-quote-author">
                        IR | PARFUM Maison • <?php echo htmlspecialchars($alamat_toko); ?>
                    </div>
                </div>


                <div class="atelier-pillars-list reveal-on-scroll">
                    <div class="atelier-pillar-item">
                        <span class="pillar-number">01</span>
                        <div class="pillar-content">
                            <h3>Signature Handcrafted Formula</h3>
                            <p>Bukan parfum pabrikan massal dan bukan aroma pasaran. Setiap varian diracik dengan formula orisinal berkarakter kuat untuk menghasilkan wewangian siap pakai yang otentik dan berkelas.</p>
                        </div>
                    </div>

                    <div class="atelier-pillar-item">
                        <span class="pillar-number">02</span>
                        <div class="pillar-content">
                            <h3>Standar Pure Extrait Berkonsentrasi Tinggi</h3>
                            <p>Diformulasikan dalam standar Pure Extrait berkonsentrasi tinggi tanpa kompromi bahan pelarut berlebih. Aromanya mengikat kuat di serat pakaian dan kulit, memberikan ketahanan mewah sepanjang hari.</p>
                        </div>
                    </div>

                    <div class="atelier-pillar-item">
                        <span class="pillar-number">03</span>
                        <div class="pillar-content">
                            <h3>Harmoni Komposisi Aroma Berkelas</h3>
                            <p>Kurasi bahan wewangian premium yang seimbang, halus, dan lembut di kulit tanpa aroma yang menyengat di hidung—menghadirkan identitas wangi eksklusif yang memikat seketika.</p>
                        </div>
                    </div>
                </div>

            </div>
        </section>

        <section class="scent-architecture-wrap" id="arsitektur">
            <div class="scent-architecture-container">
                <div class="section-header-centered reveal-on-scroll">
                    <span class="hero-kicker-badge">Arsitektur Olfaktori</span>
                    <h2 style="font-size: 2.3rem; margin-bottom: 12px;">Evolusi Tiga Fase Aroma Siap Pakai di Kulit Anda</h2>
                    <p style="color: var(--text-secondary); line-height: 1.7; max-width: 620px; margin: 0 auto;">
                        Formula siap pakai ini dirancang dengan presisi agar mekar secara bertahap di kulit Anda—menghadirkan jejak keharuman mewah yang konsisten sejak semprotan pertama hingga sepanjang hari.
                    </p>
                </div>

                <div class="scent-timeline-grid">
                    <div class="scent-step-card reveal-on-scroll">
                        <span class="scent-step-time">Fase Awal • 0 - 15 Menit</span>
                        <h3 class="scent-step-title">Top Notes (Impresi Kesegaran Pertama)</h3>
                        <p class="scent-step-desc">
                            Sentuhan awal aroma segar membuka wewangian dengan memikat dan elegan, memberikan impresi spontan yang langsung mencuri perhatian.
                        </p>
                        <div class="scent-step-notes">Calabrian Bergamot, Green Cardamom, Neroli</div>
                    </div>

                    <div class="scent-step-card reveal-on-scroll">
                        <span class="scent-step-time">Fase Utama • 15 Menit - 4 Jam</span>
                        <h3 class="scent-step-title">Heart Notes (Jiwa Karakter Aroma)</h3>
                        <p class="scent-step-desc">
                            Saat berpadu dengan suhu tubuh, karakter utama aroma mulai menghangat dan memancarkan wangi yang harmonis, lembut, dan elegan.
                        </p>
                        <div class="scent-step-notes">Damask Rose Absolute, Tuscan Iris, French Lavender</div>
                    </div>

                    <div class="scent-step-card reveal-on-scroll">
                        <span class="scent-step-time">Fase Abadi • Sepanjang Hari</span>
                        <h3 class="scent-step-title">Base Notes (Jejak Tanda Tangan Abadi)</h3>
                        <p class="scent-step-desc">
                            Standar Pure Extrait berkonsentrasi tinggi mengunci molekul aroma di serat kain dan kulit, menghasilkan jejak kemewahan yang bertahan sepanjang hari.
                        </p>
                        <div class="scent-step-notes">Royal Aged Oud, Bourbon Vanilla, Mysore Sandalwood</div>
                    </div>
                </div>
            </div>
        </section>

    </main>

    <!-- FOOTER -->
    <footer class="landing-footer">
        <div class="footer-container">
            <div class="footer-top">
                <div class="footer-brand-wrap">
                    <img src="assets/irparfum.png" alt="<?php echo htmlspecialchars($nama_toko); ?>" class="footer-logo">
                    <p class="footer-desc">
                        Maison de parfum yang menghadirkan karya wewangian siap pakai berkualitas tinggi dalam standar Pure Extrait berkonsentrasi tinggi yang tahan lama sepanjang hari.
                    </p>
                </div>

                <div class="footer-links-col">
                    <h5>Navigasi</h5>
                    <ul class="footer-links-list">
                        <li><a href="#koleksi">Koleksi Siap Pakai</a></li>
                        <li><a href="#filosofi">Filosofi Racikan</a></li>
                        <li><a href="#arsitektur">Arsitektur Aroma</a></li>
                        <li><a href="login.php">Portal Masuk Mitra</a></li>
                    </ul>
                </div>

                <div class="footer-links-col">
                    <h5>Atelier & Kontak</h5>
                    <ul class="footer-links-list">
                        <li><span style="color: var(--text-muted); font-size: 0.85rem;"><?php echo htmlspecialchars($alamat_toko); ?></span></li>
                        <li><a href="mailto:<?php echo htmlspecialchars($email_toko); ?>"><?php echo htmlspecialchars($email_toko); ?></a></li>
                    </ul>
                </div>
            </div>

            <div class="footer-bottom">
                <span>&copy; <?php echo date('Y'); ?> <?php echo htmlspecialchars($nama_toko); ?>. Seluruh hak cipta dilindungi undang-undang.</span>
                <span>Haute Parfumerie • Standar Pure Extrait Tahan Lama Sepanjang Hari</span>
            </div>
        </div>
    </footer>

    <!-- MODAL DETAIL AROMA -->
    <div class="modal-backdrop" id="aromaDetailModal">
        <div class="modal-dialog">
            <div class="modal-header">
                <div>
                    <span id="modalAromaBadge" class="badge badge-gold" style="margin-bottom: 6px;"></span>
                    <h3 class="modal-title" id="modalAromaName">Nama Parfum</h3>
                    <span id="modalAromaCategory" style="font-size: 0.8rem; color: var(--primary-accent); text-transform: uppercase; letter-spacing: 0.08em; font-weight: 600;"></span>
                </div>
                <button type="button" class="modal-close-btn" id="closeAromaModal">&times;</button>
            </div>
            <div class="modal-body">
                <div style="background: var(--bg-main); padding: 18px; border-radius: var(--radius-md); border: 1px solid var(--border-color); margin-bottom: 20px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                        <span style="font-size: 0.82rem; color: var(--text-muted); text-transform: uppercase;">Ukuran & Standar:</span>
                        <strong id="modalAromaSize" style="color: var(--text-primary); font-size: 0.95rem;"></strong>
                    </div>
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <span style="font-size: 0.82rem; color: var(--text-muted); text-transform: uppercase;">Harga Koleksi:</span>
                        <span id="modalAromaPrice" style="font-family: var(--font-serif); font-size: 1.4rem; font-weight: 700; color: var(--primary-accent);"></span>
                    </div>
                </div>

                <div style="margin-bottom: 20px;">
                    <h4 style="font-size: 0.95rem; margin-bottom: 8px;">Karakter Olfaktori Pilihan:</h4>
                    <p id="modalAromaDesc" style="font-size: 0.9rem; line-height: 1.6;"></p>
                </div>

                <div style="background: var(--bg-surface); border: 1px solid var(--border-subtle); padding: 16px; border-radius: var(--radius-sm);">
                    <h4 style="font-size: 0.95rem; margin-bottom: 8px; color: var(--text-primary);">Harmoni Komposisi Aroma:</h4>
                    <div id="modalAromaNotes" style="font-size: 0.86rem; color: var(--text-secondary); line-height: 1.7; white-space: pre-line;"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary" id="closeAromaModal2">Tutup</button>
            </div>
        </div>
    </div>


    <script nonce="<?php echo cspNonce(); ?>">
    document.addEventListener('DOMContentLoaded', function() {

        // 1. SCROLL REVEAL OBSERVER
        const revealElements = document.querySelectorAll('.reveal-on-scroll');
        const revealObserver = new IntersectionObserver(function(entries, observer) {
            entries.forEach(function(entry) {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-revealed');
                    observer.unobserve(entry.target);
                }
            });
        }, {
            threshold: 0.10,
            rootMargin: '0px 0px -40px 0px'
        });

        revealElements.forEach(function(el) { revealObserver.observe(el); });

        // 2. SMOOTH SWIPEABLE PRODUCT SLIDER (DRAG & ARROWS)
        const slider = document.getElementById('productSliderTrack');
        const prevBtn = document.getElementById('slidePrevBtn');
        const nextBtn = document.getElementById('slideNextBtn');
        const currentIdxEl = document.getElementById('sliderCurrentIdx');

        if (slider) {
            const scrollStep = 360;

            if (prevBtn) {
                prevBtn.addEventListener('click', function() {
                    slider.scrollBy({ left: -scrollStep, behavior: 'smooth' });
                });
            }
            if (nextBtn) {
                nextBtn.addEventListener('click', function() {
                    slider.scrollBy({ left: scrollStep, behavior: 'smooth' });
                });
            }

            // Update current index on scroll
            slider.addEventListener('scroll', function() {
                const scrollLeft = slider.scrollLeft;
                const cardWidth = 320;
                const activeIndex = Math.min(
                    <?php echo count($featured_products); ?>,
                    Math.max(1, Math.round(scrollLeft / cardWidth) + 1)
                );
                if (currentIdxEl) {
                    currentIdxEl.textContent = String(activeIndex).padStart(2, '0');
                }
            }, { passive: true });

            // Mouse Drag to Scroll
            let isDown = false;
            let startX;
            let scrollLeftStart;

            slider.addEventListener('mousedown', function(e) {
                // Ignore if clicked on a button or link
                if (e.target.closest('button') || e.target.closest('a')) return;
                isDown = true;
                slider.classList.add('is-dragging');
                startX = e.pageX - slider.offsetLeft;
                scrollLeftStart = slider.scrollLeft;
            });

            slider.addEventListener('mouseleave', function() {
                isDown = false;
                slider.classList.remove('is-dragging');
            });

            slider.addEventListener('mouseup', function() {
                isDown = false;
                slider.classList.remove('is-dragging');
            });

            slider.addEventListener('mousemove', function(e) {
                if (!isDown) return;
                e.preventDefault();
                const x = e.pageX - slider.offsetLeft;
                const walk = (x - startX) * 1.5;
                slider.scrollLeft = scrollLeftStart - walk;
            });
        }

        // 3. DETAIL AROMA MODAL
        const aromaModal = document.getElementById('aromaDetailModal');
        const closeAromaBtns = [document.getElementById('closeAromaModal'), document.getElementById('closeAromaModal2')];
        const detailBtns = document.querySelectorAll('.open-aroma-detail');

        detailBtns.forEach(function(btn) {
            btn.addEventListener('click', function() {
                const name = btn.dataset.name;
                const label = btn.dataset.label;
                const kategori = btn.dataset.kategori;
                const karakter = btn.dataset.karakter;
                const desc = btn.dataset.desc;
                const price = btn.dataset.price;
                const size = btn.dataset.size;

                document.getElementById('modalAromaName').textContent = name;
                document.getElementById('modalAromaBadge').textContent = label;
                document.getElementById('modalAromaCategory').textContent = kategori;
                document.getElementById('modalAromaSize').textContent = size;
                document.getElementById('modalAromaPrice').textContent = price;
                document.getElementById('modalAromaDesc').textContent = desc || 'Racikan eksklusif dengan karakter aroma baru yang presisi.';
                document.getElementById('modalAromaNotes').textContent = karakter;

                aromaModal.classList.add('active');
            });
        });

        closeAromaBtns.forEach(function(btn) {
            if (btn) {
                btn.addEventListener('click', function() {
                    aromaModal.classList.remove('active');
                });
            }
        });

        aromaModal.addEventListener('click', function(e) {
            if (e.target === aromaModal) {
                aromaModal.classList.remove('active');
            }
        });

        // 5. MOBILE THREE-DOTS MENU HANDLER
        const dotsBtn = document.getElementById('mobileDotsBtn');
        const navDropdown = document.getElementById('mobileNavDropdown');
        const navBackdrop = document.getElementById('mobileNavBackdrop');
        const mobileLinks = document.querySelectorAll('.mobile-menu-link');

        function openMobileMenu() {
            navDropdown.classList.add('active');
            navBackdrop.classList.add('active');
            dotsBtn.classList.add('active');
            dotsBtn.setAttribute('aria-expanded', 'true');
            navDropdown.setAttribute('aria-hidden', 'false');
        }

        function closeMobileMenu() {
            navDropdown.classList.remove('active');
            navBackdrop.classList.remove('active');
            dotsBtn.classList.remove('active');
            dotsBtn.setAttribute('aria-expanded', 'false');
            navDropdown.setAttribute('aria-hidden', 'true');
        }

        if (dotsBtn && navDropdown) {
            dotsBtn.addEventListener('click', function(e) {
                e.stopPropagation();
                if (navDropdown.classList.contains('active')) {
                    closeMobileMenu();
                } else {
                    openMobileMenu();
                }
            });

            if (navBackdrop) {
                navBackdrop.addEventListener('click', closeMobileMenu);
            }

            mobileLinks.forEach(function(link) {
                link.addEventListener('click', closeMobileMenu);
            });

            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape' && navDropdown.classList.contains('active')) {
                    closeMobileMenu();
                }
            });
        }
    });
    </script>
</body>
</html>
