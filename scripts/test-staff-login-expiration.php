<?php
/**
 * No-WordPress regression tests: signed-out direct page access and session
 * lifetime. Run: php scripts/test-staff-login-expiration.php
 */
define('ABSPATH', __DIR__ . '/');
define('HOUR_IN_SECONDS', 3600);
define('COOKIEPATH', '/');
define('COOKIE_DOMAIN', '');
$GLOBALS['test_logged_in'] = false;
$GLOBALS['test_page'] = 'dashboard/weekly-update';
$GLOBALS['test_is_page'] = true;
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/dashboard/weekly-update/?view=editor&tool=notes';

function add_action(...$args) {}
function add_filter(...$args) {}
function add_shortcode(...$args) {}
function wp_unslash($v) { return $v; }
function wp_parse_url($url, $component) { return parse_url($url, $component); }
function get_queried_object_id() { return 11; }
function get_page_uri($id) { return $GLOBALS['test_page']; }
function is_page(...$args) { return $GLOBALS['test_is_page']; }
function is_user_logged_in() { return $GLOBALS['test_logged_in']; }
function home_url($path = '') { return 'https://surfsidefellowship.org/' . ltrim((string) $path, '/'); }
function get_page_by_path($path) { return false; }
function add_query_arg($name, $value, $url) {
    return $url . (strpos($url, '?') === false ? '?' : '&') . http_build_query(array($name => $value));
}
function esc_url_raw($v) { return (string) $v; }
function wp_validate_redirect($candidate, $fallback) {
    $host = parse_url($candidate, PHP_URL_HOST);
    return $host === 'surfsidefellowship.org' ? $candidate : $fallback;
}
function wp_salt($auth) { return 'test-hmac-secret'; }
function wp_json_encode($v) { return json_encode($v); }
function sanitize_text_field($v) { return trim(strip_tags((string)$v)); }
function sanitize_email($v) { return trim((string)$v); }
function absint($v) { return abs((int)$v); }
function is_ssl() { return true; }
function verify_staff($ok, $what) { if (!$ok) throw new RuntimeException($what); }

require dirname(__DIR__) . '/includes/firebase-staff-auth.php';
require dirname(__DIR__) . '/includes/firebase-staff-login.php';
require dirname(__DIR__) . '/includes/staff-login-wordpress.php';
require dirname(__DIR__) . '/includes/direct-dashboard-login.php';

verify_staff(surfside_tools_staff_session_duration_seconds() === 12 * HOUR_IN_SECONDS,
    'Google and WordPress session duration is twelve hours');
$firebase_source = file_get_contents(dirname(__DIR__) . '/includes/firebase-staff-auth.php');
$wp_source = file_get_contents(dirname(__DIR__) . '/includes/staff-login-wordpress.php');
verify_staff(strpos($firebase_source, "'exp' => time() + surfside_tools_staff_session_duration_seconds()") !== false,
    'Firebase session expires twelve hours after sign-in instead of JWT token expiry');
verify_staff(strpos($wp_source, "'exp' => time() + surfside_tools_staff_session_duration_seconds()") !== false,
    'WordPress-credential session uses same duration');
verify_staff(strpos($firebase_source, '(int) $session[\'exp\'] <= time()') !== false &&
    strpos($wp_source, '(int) $session[\'exp\'] <= time()') !== false,
    'Both signed sessions enforce their expiration when read');

// Exercise both signed cookie parsers, not just their source checks.
function test_staff_signed_cookie($data) {
    $encoded = rtrim(strtr(base64_encode(json_encode($data)), '+/', '-_'), '=');
    return $encoded . '.' . hash_hmac('sha256', $encoded, 'test-hmac-secret');
}
$_COOKIE[surfside_tools_wp_staff_session_cookie_name()] = test_staff_signed_cookie(
    array('user_id'=>123, 'exp'=>time()-1));
verify_staff(surfside_tools_get_wp_staff_session() === null, 'Expired WordPress Tools cookie is rejected');
$_COOKIE[surfside_tools_firebase_session_cookie_name()] = test_staff_signed_cookie(
    array('uid'=>'test', 'email'=>'member@example.org', 'exp'=>time()-1));
verify_staff(surfside_tools_get_firebase_staff_session() === null, 'Expired Google Tools cookie is rejected');

$_COOKIE[surfside_tools_wp_staff_session_cookie_name()] = test_staff_signed_cookie(
    array('user_id'=>123, 'exp'=>time()+3600));
verify_staff(surfside_tools_get_wp_staff_session()['user_id'] === 123, 'Unexpired WordPress Tools cookie is accepted');
$_COOKIE[surfside_tools_firebase_session_cookie_name()] = test_staff_signed_cookie(
    array('uid'=>'test', 'email'=>'member@example.org', 'exp'=>time()+3600));
verify_staff(surfside_tools_get_firebase_staff_session()['uid'] === 'test', 'Unexpired Google Tools cookie is accepted');

$destination = surfside_tools_staff_login_redirect_destination();
verify_staff(strpos($destination, '/dashboard/login/?redirect_to=') !== false,
    'Signed-out deep dashboard URL opens Surfside login');
parse_str((string) parse_url($destination, PHP_URL_QUERY), $qs);
verify_staff(($qs['redirect_to'] ?? '') ===
    'https://surfsidefellowship.org/dashboard/weekly-update/?view=editor&tool=notes',
    'Login URL preserves the specific editor and its query parameters');
verify_staff(surfside_tools_safe_staff_login_redirect($qs['redirect_to']) === $qs['redirect_to'],
    'Valid same-site editor link is retained after login');

verify_staff(surfside_tools_safe_staff_login_redirect('https://evil.example/dashboard/') ===
    home_url('/dashboard/'), 'Unsafe external login redirect is discarded');
verify_staff(surfside_tools_safe_staff_login_redirect('https://surfsidefellowship.org/dashboard/login/') ===
    home_url('/dashboard/'), 'Login page redirect loop is discarded');
verify_staff(surfside_tools_safe_staff_login_redirect('https://surfsidefellowship.org/some-public-page/') ===
    home_url('/dashboard/'), 'Login redirect cannot escape the staff area');

$GLOBALS['test_page'] = 'dashboard/login';
$_SERVER['REQUEST_URI'] = '/dashboard/login/';
verify_staff(surfside_tools_staff_login_redirect_destination() === '', 'Login itself is not redirected');

$GLOBALS['test_page'] = 'dashboard/weekly-update';
$_SERVER['REQUEST_URI'] = '/dashboard/weekly-update/';
$GLOBALS['test_logged_in'] = true;
verify_staff(surfside_tools_staff_login_redirect_destination() === '',
    'Logged-in users are not redirected even if they lack this feature permission');
$GLOBALS['test_logged_in'] = false;

$_SERVER['REQUEST_METHOD'] = 'POST';
verify_staff(surfside_tools_staff_login_redirect_destination() === '',
    'Expired POST is not redirected and silently discarded');
$_SERVER['REQUEST_METHOD'] = 'GET';

$GLOBALS['test_page'] = 'sermons';
$_SERVER['REQUEST_URI'] = '/sermons/';
verify_staff(surfside_tools_staff_login_redirect_destination() === '',
    'Public site pages are not redirected');
$GLOBALS['test_is_page'] = false;
verify_staff(surfside_tools_staff_login_redirect_destination() === '',
    'Non-page requests are unaffected');

echo "PASS: Twelve-hour sessions, deep staff-page login redirects and safe return URLs.\n";
