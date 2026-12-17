<?php
require_once __DIR__ . '/db.php';

/**
 * Look up a discount code. Returns the row or null.
 * Only returns codes that are active and not over max_uses.
 */
function discount_lookup(string $code): ?array {
    $code = strtoupper(trim($code));
    if ($code === '') return null;
    $stmt = getDB()->prepare("SELECT * FROM discount_codes WHERE code = ? AND active = 1");
    $stmt->execute([$code]);
    $row = $stmt->fetch();
    if (!$row) return null;
    if ($row['max_uses'] !== null && (int) $row['times_used'] >= (int) $row['max_uses']) {
        return null;
    }
    return $row;
}

/**
 * What a code takes off, in cents. The one place this is worked out: the cart
 * shows it and checkout.php hands Stripe the same number, so the two can't
 * differ.
 */
function discount_cents(array $code, int $subtotalCents): int {
    $off = $code['type'] === 'percent'
        ? (int) round($subtotalCents * (float) $code['value'] / 100)
        : (int) round((float) $code['value'] * 100);
    $off = max(0, min($off, $subtotalCents));
    // Stripe can't charge less than 50 cents, so a smaller total is free.
    return $subtotalCents - $off < 50 ? $subtotalCents : $off;
}

/** Returns dollar amount to subtract from subtotal. */
function discount_amount(array $code, float $subtotal): float {
    return discount_cents($code, (int) round($subtotal * 100)) / 100;
}

function discount_increment_usage(int $id): void {
    getDB()->prepare("UPDATE discount_codes SET times_used = times_used + 1 WHERE id = ?")->execute([$id]);
}
