<?php
/**
 * The next series release: its name, artwork, when it drops, and helpers for
 * the home page banner and the admin dashboard's drop card.
 *
 * To announce a different series later, change the constants below. The banner
 * replaces the home page hero: a countdown until the drop, then "out now". The
 * usual hero returns SERIES_BAR_DAYS_AFTER days later.
 */

const SERIES_NAME       = 'The Goldfish Collection';
// Banner art: transparent, with the series name lettered in black, so it needs
// a light background. Width and height are the file's own.
const SERIES_ART        = 'assets/images/series/goldfish-collection.webp';
const SERIES_ART_SIZE   = [1400, 876];
const SERIES_RELEASE    = '2026-12-16 18:00';            // local time below
const SERIES_TIMEZONE   = 'America/Los_Angeles';          // 6pm Pacific
const SERIES_SHOP_URL   = '/pages/shop/';
const SERIES_BAR_DAYS_AFTER = 14;

function series_release_ts(): int {
    static $ts = null;
    return $ts ??= (new DateTimeImmutable(SERIES_RELEASE, new DateTimeZone(SERIES_TIMEZONE)))->getTimestamp();
}

/**
 * 'soon' before the drop, 'live' after it, 'over' once the hero goes back.
 * On the test site, ?drop=soon|live|over previews a state.
 */
function series_state(): string {
    if (defined('APP_ENV') && APP_ENV === 'test' && in_array($_GET['drop'] ?? '', ['soon', 'live', 'over'], true)) {
        return $_GET['drop'];
    }
    $now = time();
    if ($now < series_release_ts()) return 'soon';
    if ($now < series_release_ts() + SERIES_BAR_DAYS_AFTER * 86400) return 'live';
    return 'over';
}

/** "Nov 30, 6pm PT" style label for the release time. */
function series_release_label(): string {
    $d = (new DateTimeImmutable('@' . series_release_ts()))->setTimezone(new DateTimeZone(SERIES_TIMEZONE));
    $time = $d->format('i') === '00' ? $d->format('ga') : $d->format('g:ia');
    return $d->format('M j') . ', ' . $time . ' PT';
}

/** "tonight at 6pm PT" on the day itself, "Nov 30, 6pm PT" before that. */
function series_release_when(): string {
    $tz  = new DateTimeZone(SERIES_TIMEZONE);
    $d   = (new DateTimeImmutable('@' . series_release_ts()))->setTimezone($tz);
    if ($d->format('Y-m-d') !== (new DateTimeImmutable('now', $tz))->format('Y-m-d')) {
        return series_release_label();
    }
    $time = $d->format('i') === '00' ? $d->format('ga') : $d->format('g:ia');
    return ((int) $d->format('G') >= 17 ? 'tonight' : 'today') . ' at ' . $time . ' PT';
}

/** [days, hours, minutes, seconds] until the drop, never negative. */
function series_time_left(): array {
    $s = max(0, series_release_ts() - time());
    return [intdiv($s, 86400), intdiv($s % 86400, 3600), intdiv($s % 3600, 60), $s % 60];
}

/** Prints the countdown boxes; main.js keeps them ticking. */
function render_series_clock(): void {
    [$d, $h, $m, $s] = series_time_left();
    echo '<div class="series-clock" role="timer" aria-label="Time until release">';
    foreach ([['d', $d, 'Days'], ['h', $h, 'Hours'], ['m', $m, 'Minutes'], ['s', $s, 'Seconds']] as [$k, $v, $label]) {
        if ($k === 'd' && $v === 0) continue; // no "00 days" on the last day
        printf('<div class="series-clock__unit"><span class="series-clock__num" data-drop-%s>%02d</span><span class="series-clock__label">%s</span></div>', $k, $v, $label);
    }
    echo '</div>';
}
