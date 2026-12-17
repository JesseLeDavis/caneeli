<?php
/**
 * Fixing a mistyped customer email and sending an order's emails again.
 * Used by the order page (admin/order-detail.php, admin/order-email.php).
 *
 * The first send of each email still happens where it always has:
 * includes/fulfillment.php, webhook.php and admin/update-order-status.php.
 */
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/emails/templates.php';

/**
 * A likely correction for a mistyped address ("pat@gnail.com" gives
 * "pat@gmail.com"), or null when it looks fine. Only a suggestion: the
 * address is never changed without Annie saying so.
 */
function email_typo_suggestion(?string $email): ?string {
    $at = strrpos((string) $email, '@');
    if (!$at) return null;
    $domain = strtolower(substr($email, $at + 1));
    $known  = ['gmail.com', 'yahoo.com', 'hotmail.com', 'outlook.com', 'icloud.com', 'comcast.net', 'live.com', 'msn.com', 'aol.com', 'me.com'];
    // Real providers that are one letter away from another one.
    $real   = ['ymail.com', 'mail.com', 'email.com', 'live.ca', 'gmx.com', 'yahoo.ca', 'yahoo.co', 'aim.com', 'mac.com', 'ms.com', 'we.com'];
    if (in_array($domain, $known, true) || in_array($domain, $real, true)) return null;
    $letters = function (string $s): string { $a = str_split($s); sort($a); return implode('', $a); };
    foreach ($known as $k) {
        // Short domains are too easy to match by accident (msn, aol, me):
        // for those only the ending may be wrong.
        $typo = strlen($k) >= 8
            ? levenshtein($domain, $k) === 1 || (levenshtein($domain, $k) === 2 && $letters($domain) === $letters($k))
            : in_array($domain, [strtok($k, '.') . '.con', strtok($k, '.') . '.cmo', strtok($k, '.') . '.comm'], true);
        if ($typo) return substr($email, 0, $at + 1) . $k;
    }
    return null;
}

/**
 * The emails this order's customer should have by now:
 * key => ['label' => ..., 'sent_at' => ?string].
 */
function order_emails(array $order, ?array $quote): array {
    if (in_array($order['status'], ['pending', 'cancelled'], true)) return [];
    $emails = [];
    if ($quote) {
        $emails['confirmation'] = ['label' => 'Deposit receipt', 'sent_at' => $quote['deposit_email_sent_at'] ?? null];
    } elseif (empty($order['quote_id'])) {
        $emails['confirmation'] = ['label' => !empty($order['is_preorder']) ? 'Pre-order confirmation' : 'Order confirmation', 'sent_at' => $order['confirmation_email_sent_at'] ?? null];
    }
    if ($order['status'] === 'fulfilled' && !empty($order['tracking_number'])) {
        $emails['shipping'] = ['label' => 'Tracking email', 'sent_at' => $order['shipping_email_sent_at'] ?? null];
    }
    return $emails;
}

/**
 * Sends one of order_emails() to the address now on the order, whether or not
 * it went out before. Annie isn't BCC'd: she has her copy from the first time.
 */
function order_email_send(PDO $pdo, array $order, ?array $quote, string $key): bool {
    if (!isset(order_emails($order, $quote)[$key])) return false;
    $id = (int) $order['id'];

    if ($key === 'shipping') {
        $subject = 'Your ' . SITE_NAME . ' order has shipped';
        $html    = build_shipping_email($order);
        $stamp   = ["UPDATE orders SET shipping_email_sent_at = CURRENT_TIMESTAMP WHERE id = ?", $id];
    } elseif ($quote) {
        $subject = 'Deposit received for your ' . SITE_NAME . ' commission';
        $html    = build_deposit_receipt_email($quote);
        $stamp   = ["UPDATE custom_quotes SET deposit_email_sent_at = CURRENT_TIMESTAMP WHERE id = ?", (int) $quote['id']];
    } else {
        $items = $pdo->prepare("SELECT i.*, p.image_path FROM order_items i LEFT JOIN products p ON p.id = i.product_id WHERE i.order_id = ? ORDER BY i.id");
        $items->execute([$id]);
        $subject = 'Your ' . SITE_NAME . (!empty($order['is_preorder']) ? ' pre-order #' : ' order #') . $id;
        $html    = build_order_confirmation_email($order, $items->fetchAll());
        $stamp   = ["UPDATE orders SET confirmation_email_sent_at = CURRENT_TIMESTAMP WHERE id = ?", $id];
    }

    if (!send_mail($order['customer_email'], $order['customer_name'] ?? '', $subject, $html)) return false;
    $pdo->prepare($stamp[0])->execute([$stamp[1]]);
    return true;
}
