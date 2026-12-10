<?php
/** Public station scan and test phone lookup. No identity grant, attendance or print writes. */
if (!defined('ABSPATH')) { exit; }

const SURFSIDE_KIDS_WEB_ENTRY = 'https://surfsidefellowship.org/?surfside_kids_checkin=';
const SURFSIDE_KIDS_WEB_COOKIE = '__Host-surfside_kids_checkin';
const SURFSIDE_KIDS_WEB_TTL = 900;
require_once __DIR__ . '/kids-web-phone.php';
require_once __DIR__ . '/kids-web-returning.php';
require_once __DIR__ . '/kids-web-selection.php';
require_once __DIR__ . '/kids-web-guest.php';
require_once __DIR__ . '/kids-web-kiosk.php';

/** Only switch the display to universal QR on the origin supported by the app. */
function surfside_kids_web_qr_enabled() {
    return home_url('/') === 'https://surfsidefellowship.org/';
}

function surfside_kids_web_sign($body,$generation) {
    return hash_hmac('sha256','surfside-kids-web-entry-v1|'.$body.'|'.$generation,wp_salt('auth'));
}

/** Exchange a currently valid QR for a separate, station-only browser credential. */
function surfside_kids_web_issue($token,$now=null) {
    $now=$now ?? time();
    $station=surfside_kids_station_scan_validate($token,$now);
    if (is_wp_error($station)) return null;
    $id=(int)$station['id'];
    $credential=surfside_kids_station_credential($id);
    // Bind issuance to the same credential that authorized this scan.
    $parts=explode('.',$token);
    if (!$credential || !hash_equals(surfside_kids_station_scan_signature($id,(int)$parts[2],$credential['generation']),$parts[3])) return null;
    $body='v1.'.$id.'.'.($now+SURFSIDE_KIDS_WEB_TTL).'.'.bin2hex(random_bytes(16));
    return $body.'.'.surfside_kids_web_sign($body,$credential['generation']);
}

function surfside_kids_web_context($cookie,$now=null) {
    if (!is_ssl() || !surfside_kids_operational()) return null;
    $now=$now ?? time();
    if (!is_string($cookie) || !preg_match('/\A(v[12])\.([1-9][0-9]{0,17})\.([1-9][0-9]{0,10})\.([0-9a-f]{32})\.([0-9a-f]{64})\z/',$cookie,$p)) return null;
    $expires=(int)$p[3];
    if ($expires<=$now || $expires>$now+SURFSIDE_KIDS_WEB_TTL) return null;
    $id=(int)$p[2];
    $credential=surfside_kids_station_credential($id);
    $station=surfside_kids_station_record($id);
    if (!$credential || !$station || (int)$station['enabled']!==1 || !isset(surfside_kids_station_modes()[$station['mode']])) return null;
    $generation=$p[1]==='v2' ? surfside_kids_kiosk_signing_generation($cookie,$station,$credential['generation']) : $credential['generation'];
    if ($generation===null || !hash_equals(surfside_kids_web_sign(implode('.',array_slice($p,1,4)),$generation),$p[5])) return null;
    return array('station'=>$station,'expires_at'=>$expires);
}

/** The scan URL contains a credential; the clean form URL does not.
 * no-referrer also suppresses Origin on browser form POSTs, so use
 * same-origin only after the scan token has been removed.
 */
function surfside_kids_web_referrer_policy($value) {
    return $value==='1' ? 'same-origin' : 'no-referrer';
}

/** Mirror the established staff-route cache bypass, including anonymous
 * requests. The form contains a credential-bound token and is never shared.
 */
function surfside_kids_web_mark_uncacheable() {
    if (!isset($_GET['surfside_kids_checkin'])) return;
    if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE',true);
    do_action('litespeed_control_set_nocache','Surfside Kids browser check-in');
}
add_action('init','surfside_kids_web_mark_uncacheable',0);

function surfside_kids_web_send_no_store_headers() {
    if (!isset($_GET['surfside_kids_checkin']) || headers_sent()) return;
    nocache_headers();
    header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0',true);
    header('Surrogate-Control: no-store',true);
    header('Pragma: no-cache',true);
    header('Expires: Wed, 11 Jan 1984 05:00:00 GMT',true);
}
add_action('send_headers','surfside_kids_web_send_no_store_headers',100);

/** Public, independent cache buster, not a session ID or authorization proof.
 * Avoid reusing any previously cached clean form URL after a scan or retry.
 */
function surfside_kids_web_fresh_form_url() {
    return SURFSIDE_KIDS_WEB_ENTRY.'1&view='.bin2hex(random_bytes(16));
}

function surfside_kids_web_entry_document() {
    if (!isset($_GET['surfside_kids_checkin'])) return;
    // This early exit is strictly scoped to the explicit entry parameter.
    surfside_kids_web_mark_uncacheable();
    surfside_kids_web_send_no_store_headers();
    header('Referrer-Policy: '.surfside_kids_web_referrer_policy($_GET['surfside_kids_checkin']),true);
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header("Content-Security-Policy: default-src 'none'; style-src 'self'; script-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
    header('Content-Type: text/html; charset=UTF-8');
    $context=null;
    $lookup=null;
    $returning=null;
    $selection=null;
    $guest=null;
    $guest_raw=array();
    $kiosk=surfside_kids_kiosk_requested();
    $cookie=$_COOKIE[$kiosk?SURFSIDE_KIDS_KIOSK_COOKIE:SURFSIDE_KIDS_WEB_COOKIE] ?? null;
    if (!is_string($cookie) || !str_starts_with($cookie,$kiosk?'v2.':'v1.')) $cookie=null;
    $method=$_SERVER['REQUEST_METHOD'] ?? '';
    $value=$_GET['surfside_kids_checkin'];
    if (!is_ssl() || !surfside_kids_operational() || !surfside_kids_web_qr_enabled()) {
        status_header(503);
        $message='Web check-in is unavailable. Please ask a volunteer for assistance.';
    } elseif ($value==='kiosk-reset' && $method==='GET') {
        surfside_kids_kiosk_reset();
    } elseif ($value==='kiosk-start') {
        surfside_kids_kiosk_start($method);
        status_header(403);
        $kiosk=true;
        $message='Interactive check-in is unavailable. Return to the station and try again.';
    } elseif ($method!=='GET' && !($method==='POST' && $value==='1')) {
        status_header(405);
        header('Allow: GET, POST');
        $message='Please scan the station QR code to begin.';
    } elseif ($value!=='1') {
        $session=is_string($value)?surfside_kids_web_issue(wp_unslash($value)):null;
        if ($session && setcookie(SURFSIDE_KIDS_WEB_COOKIE,$session,array('expires'=>time()+SURFSIDE_KIDS_WEB_TTL,
            'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax'))) {
            // Remove the QR token from the visible URL before the next step.
            wp_safe_redirect(surfside_kids_web_fresh_form_url(),303);
            exit;
        }
        status_header(400);
        $message='This station code is expired or unavailable. Scan the current code to begin.';
    } else {
        $context=surfside_kids_web_context($cookie);
        status_header($context?200:401);
        $message=$context?'Enter your phone number to get started.':'Your check-in session has expired or is unavailable. Scan the current station code to begin.';
        if ($context && $method==='GET') delete_transient(surfside_kids_web_returning_key($cookie));
        if ($context && $method==='POST') {
            $length=(int)($_SERVER['CONTENT_LENGTH'] ?? 0);
            $raw=$length<=65536?wp_unslash($_POST):array();
            if (($raw['step'] ?? '')==='guest') {
                $guest=surfside_kids_web_guest_submit($cookie,$raw,$_SERVER['HTTP_ORIGIN'] ?? '',$_SERVER['HTTP_SEC_FETCH_SITE'] ?? '');
                $lookup=$guest;
                if ($guest['status']===400) $guest_raw=$raw;
            } elseif (($raw['step'] ?? '')==='selection' && $length<=16384) {
                $selection=surfside_kids_web_selection_submit($cookie,$raw,$_SERVER['HTTP_ORIGIN'] ?? '',
                    $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '',null,true);
                $lookup=$selection;
            } elseif (($raw['step'] ?? '')==='returning' && $length<=2048) {
                $returning=surfside_kids_web_returning_submit($cookie,$raw,$_SERVER['HTTP_ORIGIN'] ?? '',
                    $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '',null,true);
                $lookup=$returning;
            } else {
                $lookup=$length>1024?array('status'=>400):surfside_kids_web_phone_submit(
                    $cookie,$raw,$_SERVER['HTTP_ORIGIN'] ?? '',null,$_SERVER['HTTP_SEC_FETCH_SITE'] ?? '');
            }
            status_header($lookup['status']);
            $messages=array(
                200=>'Please confirm your last name.',
                400=>'Enter a valid 10-digit US phone number.',
                401=>'Your check-in session has expired. Scan the current station code to begin.',
                403=>'This request is unavailable. Please scan the station code again.',
                409=>'Please enter your phone number again to continue.',
                429=>'Too many attempts. Please ask a volunteer for assistance.',
                503=>'Check-in is temporarily unavailable. Please ask a volunteer for assistance.',
            );
            $message=$messages[$lookup['status']];
            if (!$returning && ($lookup['next'] ?? '')==='guest') {
                $message="We're glad you're here. Please take a few moments to tell us about your children.";
            } elseif (!$returning && ($lookup['next'] ?? '')==='ambiguous') {
                $message='This number is associated with more than one family. Please try another guardian phone number or ask a volunteer for assistance.';
            }
            if ($returning && $returning['status']===200) {
                $message=$returning['confirmed']?'Select the children you are checking in and confirm their classes.':'We could not confirm your family. Check your last name and phone number and try again.';
            } elseif ($returning && $returning['status']===400) {
                $message='Please enter your last name.';
            }
            if ($guest) {
                if ($guest['status']===200) $message='Your family is registered! Select your children to check in.';
                elseif ($guest['status']===400) $message='Please review the required fields, birth dates, classes and allergy details for each child.';
                elseif ($guest['status']===409) $message='Registration details changed or your family may already be saved. Enter your phone number again to continue.';
                elseif ($guest['status']===503) $message='Registration could not be confirmed. Please start over with your phone number or ask a volunteer for assistance.';
            }
            if ($selection && $selection['status']===200) {
                $message=!empty($selection['completed']) ?
                    'Your children are checked in! Collect any required labels at this station.' :
                    'Select at least one available child and a class for each. Please review your selections.';
            }
            if ($selection && $selection['status']!==200) {
                $message=$selection['status']===409 ?
                    'Check-in details changed. Start over to review current attendance before trying again.' :
                    ($selection['status']===503 ?
                        'Check-in could not be confirmed. Start over to review current attendance or ask a volunteer for assistance.' : $message);
            }
            if (isset($lookup['reference'])) $message.=' (Reference: '.$lookup['reference'].')';
            if (in_array($lookup['status'],array(401,403,429),true)) $context=null;
        }
    }
    if ($kiosk && !empty($selection['completed'])) {
        // A successful kiosk check-in ends its server-side family session now,
        // not when the success-screen countdown finishes.
        surfside_kids_kiosk_forget($_COOKIE[SURFSIDE_KIDS_BROWSER_COOKIE] ?? null,$cookie);
        setcookie(SURFSIDE_KIDS_KIOSK_COOKIE,'',array('expires'=>time()-3600,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict'));
    }
    if ($kiosk && !$context) $message='This kiosk session is unavailable or expired. Return to the station to begin again.';
    $reset_url=$kiosk?SURFSIDE_KIDS_WEB_ENTRY.'kiosk-reset':surfside_kids_web_fresh_form_url();
    $next=$context && ($lookup['status'] ?? null)===200 && !$returning && !$selection && !$guest;
    $show_guest=($next && ($lookup['next'] ?? '')==='guest') || ($context && ($guest['status'] ?? null)===400);
    $guest_phone=$show_guest ? surfside_kids_web_guest_phone(surfside_kids_web_returning_state($cookie,time())) : null;
    $guest_groups=$guest_phone!==null ? surfside_kids_parent_groups() : null;
    if ($show_guest && ($guest_phone===null || !$guest_groups)) {
        $show_guest=false;
        $message='Registration is temporarily unavailable. Please ask a volunteer for assistance.';
        status_header(503);
    }
    $show_returning=$context && (($next && ($lookup['next'] ?? '')==='returning') || ($returning && in_array($returning['status'],array(200,400),true)));
    $show_selection=$context && (isset($returning['options']) || isset($selection['options']) || isset($guest['options']));
    $guardian_claim=(!$kiosk && $context && !empty($selection['completed'])) ? ($selection['guardian_claim'] ?? null) : null;
    $heading='Get started';
    if (!$context) $heading='Check-in unavailable';
    elseif (!empty($selection['completed'])) $heading='Check-in complete';
    elseif ($show_selection) $heading='Select children';
    elseif ($show_guest) $heading='Welcome to Surfside';
    elseif ($show_returning) $heading='Confirm your family';
    $css=plugins_url('assets/css/kids-station-display.css',dirname(__DIR__).'/surfside-tools.php');
    $css_version=hash_file('sha256',dirname(__DIR__).'/assets/css/kids-station-display.css');
    if ($css_version) $css=add_query_arg('v',substr($css_version,0,16),$css);
    $kiosk_script=plugins_url('assets/js/kids-web-kiosk.js',dirname(__DIR__).'/surfside-tools.php');
    if ($kiosk) $kiosk_script=add_query_arg('v',substr(hash_file('sha256',dirname(__DIR__).'/assets/js/kids-web-kiosk.js'),0,16),$kiosk_script);
    $guest_script=plugins_url('assets/js/kids-web-guest.js',dirname(__DIR__).'/surfside-tools.php');
    if ($show_guest) $guest_script=add_query_arg('v',substr(hash_file('sha256',dirname(__DIR__).'/assets/js/kids-web-guest.js'),0,16),$guest_script);
    ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <title>Surfside Kids Check In</title>
    <link rel="stylesheet" href="<?php echo esc_url($css); ?>">
    <?php if ($kiosk): ?><script defer src="<?php echo esc_url($kiosk_script); ?>"></script><?php endif; ?>
    <?php if ($show_guest): ?><script defer src="<?php echo esc_url($guest_script); ?>"></script><?php endif; ?>
    <?php if ($guardian_claim): ?>
        <script defer src="<?php echo esc_url(plugins_url('assets/js/vendor/qrcode-generator.js',dirname(__DIR__).'/surfside-tools.php')); ?>"></script>
        <script defer src="<?php echo esc_url(add_query_arg('v',substr(hash_file('sha256',dirname(__DIR__).'/assets/js/kids-guardian-claim.js'),0,16),plugins_url('assets/js/kids-guardian-claim.js',dirname(__DIR__).'/surfside-tools.php'))); ?>"></script>
    <?php endif; ?>
</head>
<body class="kids-web-checkin<?php echo $kiosk?' kids-web-kiosk':''; ?>"<?php if ($kiosk): ?> data-reset-url="<?php echo esc_url($reset_url); ?>" data-complete="<?php echo !empty($selection['completed'])?'1':'0'; ?>" data-session-seconds="<?php echo $context?max(0,$context['expires_at']-time()):0; ?>"<?php endif; ?>>
<main>
    <header><p class="eyebrow">SURFSIDE KIDS</p><h1>Kids Check In</h1></header>
    <section id="station-setup">
        <h2><?php echo esc_html($heading); ?></h2>
        <p><?php echo esc_html($message); ?></p>
        <?php if ($context): ?>
            <p><strong><?php echo esc_html($context['station']['name']); ?></strong></p>
            <?php if (isset($lookup['preview_match'])) : ?>
                <p class="preview"><?php echo esc_html(array('matched'=>'Admin preview: one matching test family.','none'=>'Admin preview: no matching test family.','ambiguous'=>'Admin preview: more than one matching test family.')[$lookup['preview_match']]); ?></p>
            <?php endif; ?>
            <?php if (!empty($selection['completed'])) : ?>
                <?php if (!$kiosk): ?>
                    <?php if ($guardian_claim): ?>
                        <section class="kids-guardian-claim" aria-labelledby="kids-claim-title">
                            <h3 id="kids-claim-title">Guardian claim tag</h3>
                            <p><?php echo esc_html($guardian_claim['session_name']); ?></p>
                            <p class="kids-claim-code"><?php echo esc_html($guardian_claim['security_code']); ?></p>
                            <div class="kids-claim-qr" data-claim-qr="<?php echo esc_attr($guardian_claim['qr_token']); ?>" role="img" aria-label="Guardian claim QR"></div>
                            <p>Keep this tag private. Show the code to a Kids volunteer at pickup. QR checkout is not active in this preview; staff must verify pickup authorization.</p>
                            <p>Keep your printed tag as a backup. This browser receipt is not a persistent account.</p>
                        </section>
                    <?php endif; ?>
                    <section class="kids-account-invitation" aria-labelledby="kids-account-title">
                        <h3 id="kids-account-title">Make next time even easier</h3>
                        <p>Create a free My Surfside account and link your existing family for faster check-in directly from the Surfside app.</p>
                        <a class="kids-account-action" href="<?php echo esc_url('surfsidefellowship://my-surfside',array('surfsidefellowship')); ?>">Get Started with My Surfside</a>
                        <p class="kids-account-detail">Open the Surfside app and choose My Surfside &rarr; My Family. Choose Link an existing family using the email you provided at registration. If you need help, ask the Kids team. No need to register again.</p>
                        <p class="kids-account-stores">Need the app? <a href="https://apps.apple.com/us/app/surfside-community-fellowship/id6821099177">App Store</a> &middot; <a href="https://play.google.com/store/apps/details?id=org.surfsidefellowship.app">Google Play</a></p>
                        <p><a href="<?php echo esc_url($reset_url); ?>">Maybe later</a></p>
                    </section>
                <?php else: ?>
                    <p><a href="<?php echo esc_url($reset_url); ?>">Done</a></p>
                <?php endif; ?>
            <?php elseif ($show_selection) : ?>
                <?php if (empty($selection['prepared'])) surfside_kids_web_selection_form($lookup['options'],$cookie); ?>
                <p><a href="<?php echo esc_url($reset_url); ?>">Start over</a></p>
            <?php elseif ($show_guest) : ?>
                <?php surfside_kids_web_guest_form($cookie,$guest_phone,$guest_groups,$guest_raw); ?>
                <p><a href="<?php echo esc_url($reset_url); ?>">Use a different phone number</a></p>
            <?php elseif (!$show_returning) : ?>
                <form method="post" <?php if ($kiosk) echo 'autocomplete="off"'; ?> action="<?php echo esc_url(surfside_kids_web_form_action()); ?>">
                    <input type="hidden" name="surfside_kids_web_csrf" value="<?php echo esc_attr(surfside_kids_web_phone_csrf($cookie)); ?>">
                    <label>Phone number
                        <input type="tel" name="phone" inputmode="tel" autocomplete="<?php echo $kiosk?'off':'tel'; ?>" maxlength="32" placeholder="(321) 555-0123" required>
                    </label>
                    <button type="submit">Continue</button>
                </form>
            <?php else : ?>
                <?php if (empty($returning['confirmed'])) : ?>
                <p>Enter the last name of a guardian or child in your family.</p>
                    <form method="post" <?php if ($kiosk) echo 'autocomplete="off"'; ?> action="<?php echo esc_url(surfside_kids_web_form_action()); ?>">
                        <input type="hidden" name="step" value="returning">
                        <input type="hidden" name="surfside_kids_web_csrf" value="<?php echo esc_attr(surfside_kids_web_phone_csrf($cookie)); ?>">
                        <label>Last name<input name="guardian_last" maxlength="100" autocomplete="<?php echo $kiosk?'off':'family-name'; ?>" autocapitalize="words" required></label>
                        <button type="submit">Continue</button>
                    </form>
                <?php endif; ?>
                <p><a href="<?php echo esc_url($reset_url); ?>">Start over</a></p>
            <?php endif; ?>
            <?php if ($kiosk && empty($selection['completed'])): ?><p><a href="<?php echo esc_url($reset_url); ?>">Cancel and return to station</a></p><?php endif; ?>
            <p class="preview">Development preview — test families only.</p>
            <p>This preview creates test family records, records test attendance and may print test labels. Use test information only.</p>
        <?php elseif ($kiosk): ?>
            <p><a href="<?php echo esc_url($reset_url); ?>">Return to station</a></p>
        <?php elseif (in_array($lookup['reference'] ?? '',array('W04A','W04B'),true)): ?>
            <p><a href="<?php echo esc_url($reset_url); ?>">Reload phone entry</a></p>
        <?php endif; ?>
    </section>
</main>
</body>
</html>
    <?php
    exit;
}
add_action('template_redirect','surfside_kids_web_entry_document',-11);
