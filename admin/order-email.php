<?php
/**
 * From the order page: change the customer's email address, send the order's
 * emails again, or both.
 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/order_emails.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_verify()) {
    http_response_code(403);
    exit;
}

$pdo  = getDB();
$id   = (int) ($_POST['id'] ?? 0);
$load = function () use ($pdo, $id): array {
    $o = $pdo->prepare("SELECT * FROM orders WHERE id = ?");
    $o->execute([$id]);
    $order = $o->fetch() ?: null;
    $quote = null;
    if ($order && !empty($order['quote_id'])) {
        $q = $pdo->prepare("SELECT * FROM custom_quotes WHERE id = ?");
        $q->execute([(int) $order['quote_id']]);
        $quote = $q->fetch() ?: null;
    }
    return [$order, $quote];
};
$back = function (string $msg, bool $ok) use ($id): never {
    header('Location: /admin/order-detail.php?id=' . $id . '&' . ($ok ? 'email_msg=' : 'email_err=') . urlencode($msg));
    exit;
};

[$order, $quote] = $load();
if (!$order) {
    header('Location: /admin/orders.php');
    exit;
}

$done = '';
if (isset($_POST['email'])) {
    $email = trim((string) $_POST['email']);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255) {
        $back('That doesn’t look like a full email address. Nothing was changed.', false);
    }
    $old = (string) $order['customer_email'];
    if ($email !== $old) {
        $line  = 'Email changed from ' . ($old ?: 'none') . ' to ' . $email . ' on ' . date('M j, Y') . '.';
        $notes = trim((string) ($order['notes'] ?? ''));
        $pdo->beginTransaction();
        $pdo->prepare("UPDATE orders SET customer_email = ?, notes = ? WHERE id = ?")
            ->execute([$email, $notes === '' ? $line : $notes . "\n" . $line, $id]);
        // A custom order's balance request and receipts go to the quote's address.
        if ($quote) {
            $pdo->prepare("UPDATE custom_quotes SET customer_email = ? WHERE id = ?")->execute([$email, (int) $quote['id']]);
        }
        $pdo->commit();
        $done = 'Email changed to ' . $email . '.';
        [$order, $quote] = $load();
    }
}

$sent = $failed = [];
$can  = order_emails($order, $quote);
foreach ((array) ($_POST['send'] ?? []) as $key) {
    if (!is_string($key) || !isset($can[$key])) continue;
    $ok = false;
    try {
        $ok = order_email_send($pdo, $order, $quote, $key);
    } catch (\Throwable $e) {
        error_log("order $id: resending $key failed: " . $e->getMessage());
    }
    if ($ok) $sent[] = $can[$key]['label']; else $failed[] = $can[$key]['label'];
}

if ($sent) $done = trim($done . ' ' . implode(' and ', $sent) . ' sent to ' . $order['customer_email'] . '.');
// Their private pay link went to the old address too.
if (isset($old) && $email !== $old && (float) ($order['balance_due'] ?? 0) > 0
    && (!empty($order['preorder_balance_requested_at']) || !empty($quote['balance_email_sent_at']))) {
    $done .= ' Their balance request went to the old address, so use Request balance to send it again.';
}
if ($failed) {
    $back(trim($done . ' ' . implode(' and ', $failed) . ' couldn’t be sent. Please try again in a few minutes.'), false);
}
$back($done ?: 'Nothing to change.', true);
