<?php
/** Interactive station sessions are separate from phone QR sessions and staff accounts. */
if (!defined('ABSPATH')) { exit; }

const SURFSIDE_KIDS_KIOSK_COOKIE='__Host-surfside_kids_kiosk';

function surfside_kids_kiosk_requested() {
    return ($_GET['kiosk'] ?? null)==='1';
}

function surfside_kids_web_form_action() {
    return SURFSIDE_KIDS_WEB_ENTRY.'1'.(surfside_kids_kiosk_requested()?'&kiosk=1':'');
}

function surfside_kids_kiosk_key($browser) {
    return 'surfside_kids_kiosk_'.hash_hmac('sha256',$browser,wp_salt('auth'));
}

function surfside_kids_kiosk_proof($browser) {
    return hash_hmac('sha256','surfside-kids-kiosk-start|'.$browser,wp_salt('auth'));
}

function surfside_kids_kiosk_generation($generation,$browser) {
    return $generation.'|kiosk|'.hash('sha256',$browser);
}

/** Called only after the browser pairing and start form have been validated. */
function surfside_kids_kiosk_issue($browser,$proof,$now=null) {
    $now=$now ?? time();
    if (!surfside_kids_web_qr_enabled() || !is_string($browser) || !is_string($proof) ||
        !hash_equals(surfside_kids_kiosk_proof($browser),$proof)) return null;
    $context=surfside_kids_browser_context($browser);
    if (is_wp_error($context) || $context['station']['mode']!=='interactive') return null;
    $id=(int)$context['station']['id'];
    $body='v2.'.$id.'.'.($now+SURFSIDE_KIDS_WEB_TTL).'.'.bin2hex(random_bytes(16));
    $token=$body.'.'.surfside_kids_web_sign($body,surfside_kids_kiosk_generation($context['credential']['generation'],$browser));
    $key=surfside_kids_kiosk_key($browser);
    if (!set_transient($key,hash('sha256',$token),SURFSIDE_KIDS_WEB_TTL)) return null;
    return $token;
}

/** Validate both the live browser pairing and the active per-browser session.
 * A new family or a reset invalidates the old kiosk token immediately.
 */
function surfside_kids_kiosk_signing_generation($cookie,$station,$generation) {
    $browser=$_COOKIE[SURFSIDE_KIDS_BROWSER_COOKIE] ?? null;
    if (!is_string($browser) || ($station['mode'] ?? '')!=='interactive') return null;
    $context=surfside_kids_browser_context($browser);
    if (is_wp_error($context) || (int)$context['station']['id']!==(int)$station['id'] ||
        $context['credential']['generation']!==$generation) return null;
    $active=get_transient(surfside_kids_kiosk_key($browser));
    if (!is_string($active) || !hash_equals($active,hash('sha256',$cookie))) return null;
    return surfside_kids_kiosk_generation($generation,$browser);
}

function surfside_kids_kiosk_forget($browser,$cookie) {
    if (is_string($browser) && preg_match('/\A[1-9][0-9]{0,17}\.[0-9a-f]{64}\z/',$browser))
        delete_transient(surfside_kids_kiosk_key($browser));
    if (is_string($cookie) && str_starts_with($cookie,'v2.'))
        delete_transient(surfside_kids_web_returning_key($cookie));
}

function surfside_kids_kiosk_reset() {
    surfside_kids_kiosk_forget($_COOKIE[SURFSIDE_KIDS_BROWSER_COOKIE] ?? null,$_COOKIE[SURFSIDE_KIDS_KIOSK_COOKIE] ?? null);
    setcookie(SURFSIDE_KIDS_KIOSK_COOKIE,'',array('expires'=>time()-3600,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict'));
    wp_safe_redirect(surfside_kids_station_display_url(),303);
    exit;
}

function surfside_kids_kiosk_start($method) {
    $browser=$_COOKIE[SURFSIDE_KIDS_BROWSER_COOKIE] ?? null;
    $origin=$_SERVER['HTTP_ORIGIN'] ?? '';
    $site=$_SERVER['HTTP_SEC_FETCH_SITE'] ?? '';
    $proof=$_POST['kiosk_proof'] ?? null;
    if ($method!=='POST' || (int)($_SERVER['CONTENT_LENGTH'] ?? 0)>1024 ||
        !in_array($origin,array('https://surfsidefellowship.org','','null'),true) ||
        !in_array($site,array('','same-origin'),true) ||
        !is_string($proof)) return false;
    // Forget any prior family before issuing a fresh kiosk credential.
    if (!is_string($browser) || !hash_equals(surfside_kids_kiosk_proof($browser),$proof)) return false;
    surfside_kids_kiosk_forget($browser,$_COOKIE[SURFSIDE_KIDS_KIOSK_COOKIE] ?? null);
    $token=surfside_kids_kiosk_issue($browser,$proof);
    if (!$token || !setcookie(SURFSIDE_KIDS_KIOSK_COOKIE,$token,array('expires'=>time()+SURFSIDE_KIDS_WEB_TTL,
        'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict'))) return false;
    wp_safe_redirect(surfside_kids_web_fresh_form_url().'&kiosk=1',303);
    exit;
}
