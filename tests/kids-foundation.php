<?php
/** Standalone permission and schema-state regression checks. No WordPress DB. */
if (PHP_SAPI !== 'cli') { exit; }
define('ABSPATH', __DIR__ . '/');
$options = array();
$role = 'disabled';
$logged_in = true;
function get_option($key, $default = false) {
    return $GLOBALS['options'][$key] ?? $default;
}
function is_user_logged_in() { return $GLOBALS['logged_in']; }
function current_user_can($key) { return $GLOBALS['logged_in'] && $key === 'upload_files'; }
function sanitize_key($value) { return preg_replace('/[^a-z0-9_-]/', '', strtolower($value)); }
// WordPress sanitizes custom role labels; this standalone fixture uses plain text.
function sanitize_text_field($value) { return trim(strip_tags((string) $value)); }
function surfside_tools_current_firebase_permission() { return array('role'=>$GLOBALS['role']); }
function add_action(...$args) {}
function add_filter(...$args) {}
function add_shortcode(...$args) {}
function surfside_tools_staff_page_url($path) { return '/dashboard/' . $path; }
function add_query_arg($key, $value, $url) { return $url . '?' . $key . '=' . $value; }
require __DIR__ . '/../includes/staff-role-permissions.php';
require __DIR__ . '/../includes/kids-checkin.php';
require __DIR__ . '/../includes/staff-workspace-navigation.php';
function expect($value, $expected, $label) {
    if ($value !== $expected) {
        fwrite(STDERR, "FAIL: $label\n");
        exit(1);
    }
}
expect(surfside_kids_operational(), false, 'default disabled');
expect(surfside_kids_can_view_foundation(), false, 'disabled role denied');
$role = 'staff';
expect(surfside_tools_staff_has_permission('kids_admin'), false, 'legacy staff no admin grant');
expect(surfside_tools_staff_has_permission('kids_volunteer'), false, 'legacy staff no volunteer grant');
expect(surfside_tools_staff_has_permission('kids_landing'), false, 'legacy staff no dashboard');
$role = 'admin';
expect(surfside_kids_can_configure_module(), true, 'Tools admin can configure');
expect(surfside_kids_can_view_foundation(), true, 'Tools admin sees disabled setup');
expect(surfside_kids_can_operate(), false, 'disabled module denies operations even to admin');
$options[SURFSIDE_KIDS_ENABLED_OPTION] = '1';
expect(surfside_kids_operational(), false, 'enable without installed schema fails closed');
$options[SURFSIDE_KIDS_SCHEMA_OPTION] = 2;
expect(surfside_kids_operational(), false, 'unknown schema fails closed');
$options[SURFSIDE_KIDS_SCHEMA_OPTION] = 1;
expect(surfside_kids_can_operate(), true, 'admin enabled with matching schema');
$options['surfside_tools_custom_roles'] = array('kids-volunteer'=>'Kids Volunteer','kids-manager'=>'Kids Manager');
$options['surfside_tools_role_matrix'] = array(
    'kids-volunteer'=>array('kids_volunteer'=>true),
    'kids-manager'=>array('kids_admin'=>true),
);
$role = 'kids-volunteer';
expect(surfside_tools_staff_has_permission('kids_landing'), true, 'volunteer enabled dashboard');
expect(surfside_kids_can_operate(), true, 'volunteer operations');
expect(surfside_kids_can_manage(), false, 'volunteer no management');
expect(surfside_kids_can_configure_module(), false, 'volunteer cannot toggle');
$role = 'kids-manager';
expect(surfside_kids_can_manage(), true, 'manager enabled');
expect(surfside_kids_can_operate(), true, 'manager inherits operations');
expect(surfside_kids_can_configure_module(), false, 'manager cannot toggle');
$options[SURFSIDE_KIDS_ENABLED_OPTION] = '0';
expect(surfside_kids_can_manage(), false, 'disabled manager operations denied');
expect(surfside_kids_can_view_foundation(), true, 'manager may view setup status');
$role = 'kids-volunteer';
expect(surfside_kids_can_view_foundation(), false, 'disabled volunteer dashboard denied');
$role = 'removed';
expect(surfside_kids_can_view_foundation(), false, 'removed role denied');
$logged_in = false;
$role = 'admin';
expect(surfside_kids_can_configure_module(), false, 'logged-out admin denied');
expect(surfside_tools_staff_permission_for_route('dashboard/surfside-kids'), 'kids_landing', 'route permission');
$logged_in = true;
$role = 'admin';
$catalog = surfside_tools_workspace_catalog();
expect(isset($catalog['kids']), true, 'Kids has a top-level dashboard card');
expect($catalog['kids']['url'], '/dashboard/surfside-kids', 'Kids card links to existing workspace');
expect(count($catalog['kids']['items']), 1, 'One Kids entry at foundation stage');
foreach ($catalog['events']['items'] as $item) {
    expect(($item['permission'] ?? '') === 'kids_landing', false, 'Kids not nested under Events & Serving');
}
$role = 'staff';
expect(isset(surfside_tools_workspace_catalog()['kids']), false, 'Unassigned staff has no Kids card');
$role = 'kids-volunteer';
expect(isset(surfside_tools_workspace_catalog()['kids']), false, 'Disabled module hides volunteer card');
$options[SURFSIDE_KIDS_ENABLED_OPTION] = '1';
expect(isset(surfside_tools_workspace_catalog()['kids']), true, 'Enabled module shows volunteer card');
echo "Surfside Kids foundation checks passed.\n";
