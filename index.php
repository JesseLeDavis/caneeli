<?php
if (time() < strtotime('2026-05-01 18:00:00 America/Los_Angeles')) {
    header('Location: /coming-soon.php');
    exit;
}
require_once __DIR__ . '/config/config.php'; // SITE_URL, used below before header.php loads it
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/seo.php';

// AI agents that ask for Markdown get the same summary as /llms.txt instead
// of the HTML page. Safe behind Hostinger's CDN: pages are sent no-store, and
// Vary tells any other cache the two versions differ.
header('Vary: Accept', false);
if (prefers_markdown()) {
    require_once __DIR__ . '/includes/llms.php';
    header('Content-Type: text/markdown; charset=utf-8');
    echo llms_markdown();
    exit;
}
header('Link: </>; rel="alternate"; type="text/markdown"', false);

include 'includes/db.php';
require_once 'includes/product_card.php';
require_once 'includes/series_drop.php';

// Pieces you can buy right now: featured first, then the newest. Sold pieces
// stay in the shop but don't take up this shelf.
$stmt = getDB()->query("SELECT * FROM products
    WHERE active = 1 AND status = 'active' AND stock_qty > 0
    ORDER BY featured DESC, updated_at DESC
    LIMIT 8");
$featured = $stmt->fetchAll();

$pageTitle = "Home";
$fullTitle = 'Caneeli Designs | Handmade Stained Glass Lamps & Ceramic Lighting';
// Tells search engines and AI agents who the business is (name, logo,
// profiles, how to get in touch), what the site is, and what's on the shelf
// with prices. Product pages carry the full Product/Offer details.
$siteUrl = rtrim(SITE_URL, '/');
$structuredData = [
    '@context' => 'https://schema.org',
    '@graph'   => [
        [
            '@type'        => 'Organization',
            '@id'          => $siteUrl . '/#organization',
            'name'         => 'Caneeli Designs',
            'url'          => $siteUrl . '/',
            'logo'         => $siteUrl . '/assets/images/favicon-512.png',
            'description'  => 'Handmade stained glass lamps, hand-sculpted ceramic lighting and the salmon series, made by Annie in her Oregon studio. Custom commissions welcome.',
            'founder'      => ['@type' => 'Person', 'name' => 'Annie'],
            'address'      => ['@type' => 'PostalAddress', 'addressRegion' => 'OR', 'addressCountry' => 'US'],
            'areaServed'   => 'US',
            'contactPoint' => [
                '@type'             => 'ContactPoint',
                'contactType'       => 'customer service',
                'url'               => $siteUrl . '/pages/contact',
                'availableLanguage' => 'English',
            ],
            'sameAs'       => ['https://www.instagram.com/caneelidesigns/', 'https://www.tiktok.com/@caneeli.designs'],
        ],
        [
            '@type'     => 'WebSite',
            '@id'       => $siteUrl . '/#website',
            'name'      => 'Caneeli Designs',
            'url'       => $siteUrl . '/',
            'publisher' => ['@id' => $siteUrl . '/#organization'],
        ],
    ],
];
if ($featured) {
    $structuredData['@graph'][] = [
        '@type'           => 'ItemList',
        'name'            => 'Hot off the shelf',
        'itemListElement' => array_map(fn($p, $i) => [
            '@type'    => 'ListItem',
            'position' => $i + 1,
            'item'     => [
                '@type'  => 'Product',
                'name'   => $p['name'],
                'url'    => $siteUrl . '/pages/shop/product?id=' . (int) $p['id'],
                'brand'  => ['@id' => $siteUrl . '/#organization'],
                'offers' => [
                    '@type'         => 'Offer',
                    'price'         => number_format((float) $p['price'], 2, '.', ''),
                    'priceCurrency' => 'USD',
                    'availability'  => 'https://schema.org/InStock',
                ],
            ] + (!empty($p['image_path']) ? ['image' => seo_url($p['image_path'])] : []),
        ], $featured, array_keys($featured)),
    ];
}
include 'includes/header.php';
?>

<?php $dropState = series_state(); if ($dropState !== 'over'): ?>
<!-- New series banner (includes/series_drop.php), in place of the hero until
     the drop is over. main.js ticks the countdown and reloads at the release
     time so it switches to "out now". -->
<section class="hero home-hero series-banner<?php echo $dropState === 'live' ? ' is-live' : ''; ?>" id="new-series"
         data-drop-release="<?php echo series_release_ts() * 1000; ?>">
    <div class="container">
        <div class="home-hero__copy">
            <h1 class="large_title"><?php echo $dropState === 'live' ? 'Out now' : 'Dropping ' . htmlspecialchars(series_release_when()); ?></h1>
            <?php if ($dropState === 'soon') render_series_clock(); ?>
            <div class="button-container">
                <a href="<?php echo SERIES_SHOP_URL; ?>" class="btn red-button">Shop the collection</a>
                <a href="/pages/contact.php" class="btn">Commission a piece</a>
            </div>
        </div>
        <img class="series-banner__art" src="/<?php echo SERIES_ART; ?>" alt="<?php echo htmlspecialchars(SERIES_NAME); ?>"
             width="<?php echo SERIES_ART_SIZE[0]; ?>" height="<?php echo SERIES_ART_SIZE[1]; ?>" fetchpriority="high">
    </div>
</section>
<?php else: ?>
<!-- Hero -->
<section class="hero home-hero">
    <div class="container">
        <div class="home-hero__copy">
            <h1 class="large_title">Give your space<br class="home-hero__br"> a little character</h1>
            <p class="home-hero__lede">Handmade pieces that turn "fine, I guess" into "wait, I love it here."</p>
            <div class="button-container">
                <a href="/pages/shop/" class="btn red-button">Shop the collection</a>
                <a href="/pages/contact.php" class="btn">Commission a piece</a>
            </div>
        </div>
        <?php /* Procreate animation with a transparent background. Safari only
                 keeps the transparency in HEVC (.mov); Chrome and Firefox get
                 VP9 WebM. The .mov must come first: its video/quicktime type is
                 one only Safari claims, so other browsers skip to the WebM. */ ?>
        <video class="hero-fish" autoplay muted loop playsinline preload="auto"
               poster="/assets/images/hero/hero_fish.webp" aria-hidden="true">
            <source src="/assets/images/hero/hero_fish.mov" type='video/quicktime; codecs="hvc1"'>
            <source src="/assets/images/hero/hero_fish.webm" type="video/webm">
        </video>
    </div>
</section>
<?php endif; ?>

<?php if (!empty($featured)): ?>
<!-- Hot off the shelf -->
<section class="hot-shelf" aria-labelledby="hot-shelf-title">
    <div class="container">
        <div class="hot-shelf__header">
            <h2 class="hot-shelf__title" id="hot-shelf-title">Hot off the shelf</h2>
            <p class="hot-shelf__sub">New and favorite pieces from the studio.</p>
        </div>

        <div class="shelf-row" data-shelf>
            <button type="button" class="shelf-row__arrow shelf-row__arrow--prev" data-shelf-prev aria-label="Previous pieces" disabled>&#8249;</button>
            <ul class="shelf-row__track" data-shelf-track>
                <?php foreach ($featured as $p): ?>
                    <li class="shelf-row__item"><?php render_product_card($p); ?></li>
                <?php endforeach; ?>
            </ul>
            <button type="button" class="shelf-row__arrow shelf-row__arrow--next" data-shelf-next aria-label="More pieces">&#8250;</button>
        </div>

        <div class="hot-shelf__cta">
            <a href="/pages/shop/" class="btn btn--light">See every piece</a>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- Studio + commissions -->
<?php $pelican = file_get_contents(__DIR__ . '/assets/images/pelican.svg'); ?>
<section class="home-panes">
    <div class="container home-panes__grid">
        <div class="pane pane--mustard">
            <span class="pane__mark"><?php echo $pelican; ?></span>
            <h2 class="pane__title">Made by hand in Oregon</h2>
            <p>Annie traded 3D animation for a garage studio in Oregon. She makes stained glass lamps, salmon in every form, and hand-sculpted ceramic lighting like the salmon lava lamp that started it all.</p>
            <a href="/pages/about.php" class="btn">Meet Annie</a>
        </div>
        <div class="pane pane--blue">
            <span class="pane__mark"><?php echo $pelican; ?></span>
            <h2 class="pane__title">Have something in mind?</h2>
            <p>A lamp for a particular corner, a piece in your colors, a gift that means something. Tell Annie what you're picturing and she'll send you a quote.</p>
            <a href="/pages/contact.php" class="btn red-button">Start a commission</a>
        </div>
    </div>
</section>

<?php include 'includes/footer.php'; ?>
