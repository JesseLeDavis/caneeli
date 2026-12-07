<?php
/**
 * Plain-Markdown summary of the site for AI agents and LLM tools.
 *
 * Served two ways, from the same text:
 *   /llms.txt                          (llms.php, rewrite in .htaccess)
 *   /  with "Accept: text/markdown"    (index.php hands off here)
 *
 * Pulls the pieces for sale live from the database, so it never goes stale.
 * Keep the prose in step with includes/seo.php and pages/terms.php.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/product_categories.php';

/** Collapse whitespace and strip Markdown-breaking characters from DB text. */
function llms_clean(string $text, int $max = 0): string {
    $text = trim(preg_replace('/\s+/', ' ', strip_tags($text)));
    $text = str_replace(['[', ']'], ['(', ')'], $text);
    return $max && mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max - 1)) . '…' : $text;
}

function llms_markdown(): string {
    $base = rtrim(SITE_URL, '/');
    $out  = [];

    $out[] = '# Caneeli Designs';
    $out[] = '';
    $out[] = '> Handmade stained glass lamps on hardwood bases, hand-sculpted ceramic lighting and the salmon series, made by Annie in her Oregon studio. One-of-a-kind pieces for sale online, plus custom commissions. Prices in USD; shipping is included in the price; ships within the U.S. only.';
    $out[] = '';
    $out[] = 'Buying happens on the product pages (Stripe checkout). Commissions start with the contact form: Annie replies with a quote, a deposit holds the spot, and the balance is paid before shipping.';
    $out[] = '';

    $out[] = '## Key pages';
    $out[] = '';
    $out[] = "- [Shop]($base/pages/shop/): every piece, with prices and availability";
    $out[] = "- [About]($base/pages/about): Annie and the studio";
    $out[] = "- [Contact and commissions]($base/pages/contact): ask a question or request a custom piece";
    $out[] = "- [Shipping, returns and terms]($base/pages/terms)";
    $out[] = "- [Privacy]($base/pages/privacy)";
    $out[] = "- [Sitemap]($base/sitemap.xml)";
    $out[] = '';

    $out[] = '## Shop by category';
    $out[] = '';
    foreach (PRODUCT_CATEGORIES as $cat) {
        $out[] = "- [$cat]($base/pages/shop/?" . http_build_query(['category' => $cat]) . ')';
    }
    $out[] = '';

    try {
        $rows = getDB()->query("SELECT id, name, price, category, description, status, stock_qty
            FROM products WHERE active = 1
            ORDER BY (status = 'sold_out' OR stock_qty <= 0) ASC, sort_order ASC, created_at DESC")->fetchAll();
    } catch (\Throwable $e) {
        error_log('llms: ' . $e->getMessage());
        $rows = [];
    }
    if ($rows) {
        $out[] = '## Pieces';
        $out[] = '';
        foreach ($rows as $p) {
            $sold  = ($p['status'] ?? '') === 'sold_out' || (int) $p['stock_qty'] <= 0;
            $state = ($p['status'] ?? '') === 'preorder'
                ? ($sold ? 'pre-orders full' : 'pre-order')
                : ($sold ? 'sold' : 'available');
            $line  = '- [' . llms_clean($p['name']) . "]($base/pages/shop/product?id=" . (int) $p['id'] . '): '
                . formatPrice((float) $p['price']) . " USD, $state";
            if (!empty($p['category'])) $line .= ', ' . llms_clean($p['category']);
            $desc = llms_clean((string) ($p['description'] ?? ''), 160);
            if ($desc !== '') $line .= ". $desc";
            $out[] = $line;
        }
        $out[] = '';
    }

    $out[] = '## Elsewhere';
    $out[] = '';
    $out[] = '- [Instagram](https://www.instagram.com/caneelidesigns/)';
    $out[] = '- [TikTok](https://www.tiktok.com/@caneeli.designs)';

    return implode("\n", $out) . "\n";
}
