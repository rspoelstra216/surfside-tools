<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Keep every Surfside Tools staff route out of full-page caches.
 *
 * Staff authentication may be backed by a Surfside-specific session cookie
 * rather than WordPress's standard logged-in cookie. Cache layers therefore
 * cannot safely infer whether a /dashboard response is public or authenticated.
 */
function surfside_tools_dashboard_request_is_staff_path() {
    $request_uri = isset($_SERVER['REQUEST_URI']) ? wp_unslash($_SERVER['REQUEST_URI']) : '';
    if (!$request_uri) {
        return false;
    }

    $path = (string) wp_parse_url($request_uri, PHP_URL_PATH);
    return $path !== '' && (bool) preg_match('#/dashboard(?:/|$)#', $path);
}

/**
 * Mark staff paths uncacheable before normal page rendering. Both the login
 * page and redirect responses must bypass full-page caches even when there is
 * no standard WordPress logged-in cookie (Surfside uses its own sessions).
 */
function surfside_tools_staff_mark_uncacheable() {
    if (!surfside_tools_dashboard_request_is_staff_path()) return;
    if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
}
add_action('init', 'surfside_tools_staff_mark_uncacheable', 0);

/**
 * Explicit browser and intermediary no-store headers. These also apply to
 * unauthenticated staff login and dashboard redirect responses. They cannot
 * retroactively clear a response previously cached upstream of WordPress.
 */
function surfside_tools_staff_send_no_store_headers() {
    if (!surfside_tools_dashboard_request_is_staff_path() || headers_sent()) return;
    nocache_headers();
    header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0', true);
    header('Surrogate-Control: no-store', true);
    header('Pragma: no-cache', true);
    header('Expires: Wed, 11 Jan 1984 05:00:00 GMT', true);
}
add_action('send_headers', 'surfside_tools_staff_send_no_store_headers', 100);

function surfside_tools_disable_dashboard_page_cache() {
    if (!surfside_tools_dashboard_request_is_staff_path()) {
        return;
    }

    surfside_tools_staff_mark_uncacheable();
    if (function_exists('surfside_tools_prevent_cache')) {
        surfside_tools_prevent_cache();
    }

    // Surfside's existing helper sets no-store; reinforce it after the normal
    // WordPress header helpers so authenticated and redirect paths agree.
    surfside_tools_staff_send_no_store_headers();

    // LiteSpeed cannot infer custom Surfside staff sessions from WordPress's
    // regular auth cookie, so staff paths must bypass its full-page cache.
    do_action('litespeed_control_set_nocache', 'Surfside Tools staff dashboard');
}
add_action('template_redirect', 'surfside_tools_disable_dashboard_page_cache', 0);

/**
 * Signed-out staff members should see the dedicated login page, not a
 * misleading "you do not have permission" message on individual editors.
 * Keep the entire requested staff URL, including view/tool query arguments.
 *
 * Existing authenticated users without permission are NOT redirected: they
 * correctly receive a permission-denied response from the feature guard.
 * Never redirect a POST, since that could silently discard a form submission.
 */
function surfside_tools_staff_login_redirect_destination() {
    if (!is_page() || is_user_logged_in()) return '';
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', array('GET', 'HEAD'), true)) return '';
    $page_id = get_queried_object_id();
    if (!$page_id) return '';
    $page_path = trim((string) get_page_uri($page_id), '/');
    if (($page_path !== 'dashboard' && strpos($page_path, 'dashboard/') !== 0)
        || $page_path === 'dashboard/login') return '';

    $request_uri = isset($_SERVER['REQUEST_URI']) ? wp_unslash($_SERVER['REQUEST_URI']) : '';
    $request_path = (string) wp_parse_url($request_uri, PHP_URL_PATH);
    if (!$request_path || !surfside_tools_dashboard_request_is_staff_path()) return '';

    // home_url() makes the return URL same-origin; the login helper validates
    // that the destination remains under /dashboard/ before rendering it.
    $return_to = home_url($request_uri);
    return surfside_tools_firebase_login_page_url($return_to);
}

function surfside_tools_redirect_unauthenticated_staff_pages() {
    $destination = surfside_tools_staff_login_redirect_destination();
    if (!$destination) return;
    wp_safe_redirect($destination, 302, 'Surfside Tools');
    exit;
}
add_action('template_redirect', 'surfside_tools_redirect_unauthenticated_staff_pages', 1);
