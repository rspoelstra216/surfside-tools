<?php
/** Dedicated minimal kiosk document; no theme or user data; persistent HttpOnly station pairing. */
if (!defined('ABSPATH')) { exit; }

function surfside_kids_station_display_url() {
    return add_query_arg('surfside_kids_station_display','1',home_url('/'));
}

function surfside_kids_station_display_requested() {
    return isset($_GET['surfside_kids_station_display']) && $_GET['surfside_kids_station_display']==='1';
}

function surfside_kids_station_display_document() {
    if (!surfside_kids_station_display_requested()) return;
    // Scope this early exit to the explicit display query, not general site visits.
    if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE',true);
    do_action('litespeed_control_set_nocache','Surfside Kids station display');
    nocache_headers();
    header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0',true);
    header('Surrogate-Control: no-store',true);
    header('Referrer-Policy: no-referrer');
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; connect-src 'self'; img-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
    header('X-Frame-Options: DENY');
    header('Content-Type: text/html; charset=UTF-8');
    if (!is_ssl() || !surfside_kids_operational()) {
        status_header(503);
        echo '<!doctype html><html lang="en"><meta charset="utf-8"><title>Station unavailable</title><p>Station display is unavailable. Ask a Kids Administrator for assistance.</p></html>';
        exit;
    }
    status_header(200);
    $css=plugins_url('assets/css/kids-station-display.css',dirname(__DIR__).'/surfside-tools.php');
    $qr=plugins_url('assets/js/vendor/qrcode-generator.js',dirname(__DIR__).'/surfside-tools.php');
    $script=add_query_arg('v',substr(hash_file('sha256',dirname(__DIR__).'/assets/js/kids-station-display.js'),0,16),plugins_url('assets/js/kids-station-display.js',dirname(__DIR__).'/surfside-tools.php'));
    $css=add_query_arg('v',substr(hash_file('sha256',dirname(__DIR__).'/assets/css/kids-station-display.css'),0,16),$css);
    ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <title>Surfside Kids Station</title>
    <link rel="stylesheet" href="<?php echo esc_url($css); ?>">
    <script defer src="<?php echo esc_url($qr); ?>"></script>
    <script defer src="<?php echo esc_url($script); ?>"></script>
</head>
<body class="kids-station-home">
<main id="kids-station" data-universal-qr="<?php echo surfside_kids_web_qr_enabled()?'1':'0'; ?>" data-endpoint="<?php echo esc_url(rest_url('surfside/v1/kids-station/browser-qr')); ?>" data-pair-endpoint="<?php echo esc_url(rest_url('surfside/v1/kids-station/browser-pair')); ?>">
    <header><p class="eyebrow">SURFSIDE KIDS</p><h1 id="station-name">Check-in station</h1><p id="station-location"></p></header>
    <section id="station-setup" hidden aria-labelledby="setup-title">
        <h2 id="setup-title">Pair this kiosk</h2>
        <p>Enter the station ID and secret from Kids Settings once. This browser reconnects automatically until its pairing is revoked, replaced or cleared.</p>
        <form id="station-form" autocomplete="off">
            <label>Station ID<input id="station-id" autocomplete="off" inputmode="numeric" pattern="[1-9][0-9]{0,17}" maxlength="18" required></label>
            <label>Station secret<input id="station-secret" type="password" pattern="[0-9a-f]{64}" minlength="64" maxlength="64" autocomplete="new-password" required></label>
            <button type="submit">Pair and connect</button>
        </form>
    </section>
    <section id="station-display" hidden aria-labelledby="display-title">
        <h2 id="display-title">Scan to check in</h2>
        <p class="subtitle">Use the Surfside app or your phone’s camera.</p>
        <div class="qr-frame"><canvas id="station-qr" hidden role="img" aria-label="Rotating station QR code"></canvas><p id="qr-placeholder">Connecting securely…</p></div>
        <p id="station-countdown"></p>
        <form id="station-interactive" method="post" action="<?php echo esc_url(SURFSIDE_KIDS_WEB_ENTRY.'kiosk-start'); ?>" hidden autocomplete="off">
            <input type="hidden" id="station-kiosk-proof" name="kiosk_proof" value="">
            <p class="station-alternative"><span>or</span></p>
            <p class="subtitle">Prefer to use this screen?</p>
            <button type="submit">Check In Here</button>
        </form>
        <p class="preview">Development preview — test families only.</p>
        <div class="actions"><button id="station-fullscreen" type="button">Full screen</button></div>
    </section>
    <p id="station-status" role="status" aria-live="polite">Connecting to saved station…</p>
    <noscript>JavaScript is required to render station QR codes locally.</noscript>
</main>
</body>
</html>
    <?php
    exit;
}
add_action('template_redirect','surfside_kids_station_display_document',-10);
