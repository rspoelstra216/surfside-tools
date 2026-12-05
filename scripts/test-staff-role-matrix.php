<?php
/** Standalone tests for shared Tools permissions, migration and custom roles. */
define('ABSPATH', __DIR__ . '/');
$GLOBALS['role_options'] = array();
$GLOBALS['role_logged_in'] = true;
$GLOBALS['role_upload'] = true;
$GLOBALS['role_firebase'] = array('role'=>'staff');
$_POST = array();
$_GET = array();
$_SERVER['REQUEST_METHOD'] = 'GET';

function add_action(...$args) {}
function add_filter(...$args) {}
function get_option($name, $default = false) { return $GLOBALS['role_options'][$name] ?? $default; }
function update_option($name, $value, $autoload = false) { $GLOBALS['role_options'][$name] = $value; return true; }
function sanitize_key($v) { return strtolower(preg_replace('/[^a-z0-9_-]/i', '', (string) $v)); }
function sanitize_title($v) { return preg_replace('/[^a-z0-9-]/', '', str_replace(' ', '-', strtolower($v))); }
function sanitize_text_field($v) { return trim(strip_tags((string) $v)); }
function wp_unslash($v) { return $v; }
function wp_verify_nonce($nonce, $action) { return str_starts_with($action, 'surfside_role_remove_') ? $nonce === 'valid:' . $action : $nonce === 'valid'; }
function wp_create_nonce($action) { return 'valid:' . $action; }
function wp_nonce_field($action, $name) { echo '<input type="hidden" name="' . esc_attr($name) . '" value="' . esc_attr(wp_create_nonce($action)) . '">'; }
function esc_attr($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
function esc_html($v) { return esc_attr($v); }
function checked($value) { if ($value) echo 'checked="checked"'; }
function surfside_tools_get_permissions() { return $GLOBALS['role_assignments'] ?? array(); }
function is_user_logged_in() { return $GLOBALS['role_logged_in']; }
function current_user_can($cap) { return $cap === 'upload_files' && $GLOBALS['role_upload']; }
function surfside_tools_current_firebase_permission() { return $GLOBALS['role_firebase']; }
function surfside_tools_current_user_is_tools_admin() { return ($GLOBALS['role_firebase']['role'] ?? '') === 'admin'; }
function verify_role($assertion, $label) { if (!$assertion) throw new RuntimeException($label); }

require dirname(__DIR__) . '/includes/staff-role-permissions.php';
require dirname(__DIR__) . '/includes/staff-roles-ui.php';

verify_role(surfside_tools_role_definitions() === array('admin'=>'Tools Admin','staff'=>'Tools Staff'),
    'Built-in Tools roles remain intact');
verify_role(count(surfside_tools_staff_permission_definitions()) >= 15, 'All feature-level permissions available');
verify_role(count(surfside_tools_staff_advanced_permission_definitions()) >= 11, 'Additional capabilities independently assignable');
verify_role(count(surfside_tools_staff_protected_permission_definitions()) === 1, 'Role management remains nondelegable');
verify_role(surfside_tools_staff_has_permission('calendar'), 'Existing Staff features default to allowed');
verify_role(!surfside_tools_staff_has_permission('integrations') && !surfside_tools_staff_has_permission('saved_places'), 'Advanced permissions remain disabled by default');

$GLOBALS['role_options']['surfside_tools_staff_role_permissions'] = array(
    'weekly'=>false, 'messages'=>true, 'information'=>false
);
$staff = surfside_tools_staff_role_permissions();
verify_role(!$staff['weekly'] && !$staff['featured'] && !$staff['information'] && !$staff['website_navigation'],
    'Unmerged v507 Staff choices remain effective');
verify_role($staff['message_archive'] && $staff['weekly_media'], 'Old group permissions migrate to matching features');

$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = array('surfside_role_add_nonce'=>'valid', 'new_tools_role'=>'Calendar Editor');
$GLOBALS['role_firebase'] = array('role'=>'admin');
verify_role(str_contains(surfside_tools_role_management_handle_post(), 'added'), 'Admin creates named custom role');
verify_role(surfside_tools_role_is_assignable('calendar-editor'), 'New role becomes assignable');

$_POST = array('surfside_role_matrix_nonce'=>'valid',
    'role_permissions'=>array(
        'staff'=>array('weekly'=>'1', 'calendar'=>'1'),
        'calendar-editor'=>array('calendar'=>'1', 'volunteers'=>'1', 'integrations'=>'1', 'staff_access'=>'1')
    ));
verify_role(str_contains(surfside_tools_role_management_handle_post(), 'saved'), 'Admin saves matrix');
$GLOBALS['role_firebase'] = array('role'=>'calendar-editor');
verify_role(surfside_tools_staff_has_permission('calendar'), 'Custom role receives allowed calendar feature');
verify_role(surfside_tools_staff_has_permission('volunteers'), 'Custom role receives allowed volunteers feature');
verify_role(!surfside_tools_staff_has_permission('weekly'), 'Custom role does not inherit Staff permissions');
verify_role(surfside_tools_staff_has_permission('integrations'), 'Assigned role can receive All Integrations');
verify_role(surfside_tools_staff_has_permission('youtube_integration') && surfside_tools_staff_has_permission('giving'),
    'All Integrations grants its service-specific permissions');
verify_role(!surfside_tools_staff_has_permission('not_a_permission'), 'Unknown permissions denied');
verify_role(!surfside_tools_staff_has_permission('staff_access'), 'Staff management protected');

// A role with just one integration can open its page without other credentials.
$GLOBALS['role_options']['surfside_tools_role_matrix']['staff']['google_maps'] = true;
$GLOBALS['role_firebase'] = array('role'=>'staff');
verify_role(surfside_tools_staff_has_permission('google_maps') && surfside_tools_staff_has_permission('integrations_page'),
    'Maps-only role can access the relevant Integrations editor');
verify_role(!surfside_tools_staff_has_permission('youtube_integration') && !surfside_tools_staff_has_permission('turnstile'),
    'Maps-only permission does not unlock other integration credentials');

$GLOBALS['role_firebase'] = array('role'=>'admin');
verify_role(surfside_tools_staff_has_permission('integrations'), 'Admin retains integrations');
verify_role(surfside_tools_staff_has_permission('staff_access'), 'Admin retains staff management');
verify_role(surfside_tools_staff_permission_for_route('dashboard/settings')==='integrations_page',
    'Settings direct URL protected');
verify_role(surfside_tools_staff_permission_for_route('dashboard/access')==='staff_access',
    'Staff management direct URL protected');
$_GET = array('view'=>'places');
verify_role(surfside_tools_staff_permission_for_route('dashboard/calendar')==='saved_places',
    'Saved Places cannot bypass the calendar-level gate');
$_GET = array('view'=>'roku-media');
verify_role(surfside_tools_staff_permission_for_route('dashboard/site-management')==='weekly_media',
    'Weekly Media has separate authorization from Message Archive');
$_GET = array();

$_POST = array('surfside_role_remove_nonce'=>'valid:surfside_role_remove_calendar-editor', 'remove_tools_role'=>'calendar-editor');
verify_role(str_contains(surfside_tools_role_management_handle_post(), 'removed'),
    'Unused custom role can be removed');
$GLOBALS['role_firebase'] = array('role'=>'calendar-editor');
verify_role(!surfside_tools_role_is_assignable('calendar-editor'), 'Removed role becomes inactive');
verify_role(!surfside_tools_staff_has_permission('calendar'), 'Removed role fails closed');

// Previously created Kids roles remain ordinary custom roles; no migration or writes.
$GLOBALS['role_options']['surfside_tools_custom_roles'] = array('kids-admin'=>'Kids Admin','kids-volunteer'=>'Kids Volunteer');
$GLOBALS['role_options']['surfside_tools_role_matrix']['kids-admin'] = array('kids_admin'=>true,'kids_volunteer'=>true);
$GLOBALS['role_options']['surfside_tools_role_matrix']['kids-volunteer'] = array('kids_volunteer'=>true,'calendar'=>true);
$GLOBALS['role_firebase'] = array('role'=>'admin');
$prior = $GLOBALS['role_options'];
$_POST = array('surfside_kids_role_presets_nonce'=>'valid');
verify_role(surfside_tools_role_management_handle_post() === '', 'Retired preset action cannot mutate roles');
verify_role($GLOBALS['role_options'] === $prior, 'Saved role definitions and grants preserved');
verify_role(surfside_tools_role_definitions()['kids-admin'] === 'Kids Admin', 'Existing Kids Admin remains assignable');
verify_role(surfside_tools_role_definitions()['kids-volunteer'] === 'Kids Volunteer', 'Existing Kids Volunteer remains assignable');
verify_role(array_keys(array_filter(surfside_tools_staff_role_permissions('kids-admin'))) === array('kids_admin','kids_volunteer'), 'Existing admin grants retained');
verify_role(surfside_tools_staff_role_permissions('kids-volunteer')['calendar'], 'Customized volunteer grant retained');
verify_role(surfside_tools_staff_all_permission_definitions()['kids_admin']['group'] === 'Surfside Kids'
    && surfside_tools_staff_all_permission_definitions()['kids_volunteer']['group'] === 'Surfside Kids', 'Dedicated permission section retained');
// Deletion controls belong to the permission table and use isolated forms.
$_SERVER['REQUEST_METHOD'] = 'GET';
$_POST = array();
$html = surfside_tools_render_role_permissions_matrix();
verify_role(substr_count($html, '>Delete Role</button>') === 2, 'Only custom columns have Delete Role');
verify_role(str_contains($html, '<tfoot>') && !str_contains($html, 'surfside-role-custom-list'), 'Deletion appears in matrix footer, not separate list');
verify_role(str_contains($html, 'form="surfside-delete-role-kids-admin"') && str_contains($html, 'id="surfside-delete-role-kids-admin"'), 'Delete button has its own form');
verify_role($GLOBALS['role_options'] === $prior, 'Rendering does not change roles');
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = array('surfside_role_remove_nonce'=>'valid:surfside_role_remove_kids-admin','remove_tools_role'=>'kids-volunteer');
verify_role(str_contains(surfside_tools_role_management_handle_post(),'Security check failed'), 'Nonce cannot delete another role');
$_POST = array('surfside_role_remove_nonce'=>'valid:surfside_role_remove_staff','remove_tools_role'=>'staff');
verify_role(str_contains(surfside_tools_role_management_handle_post(),'cannot be removed'), 'Built-in Staff cannot be deleted');
$_POST = array('surfside_role_remove_nonce'=>'valid:surfside_role_remove_admin','remove_tools_role'=>'admin');
verify_role(str_contains(surfside_tools_role_management_handle_post(),'cannot be removed'), 'Built-in Admin cannot be deleted');
$GLOBALS['role_assignments'] = array(array('role'=>'kids-volunteer'));
$_POST = array('surfside_role_remove_nonce'=>'valid:surfside_role_remove_kids-volunteer','remove_tools_role'=>'kids-volunteer');
verify_role(str_contains(surfside_tools_role_management_handle_post(),'Reassign everyone'), 'Assigned custom role cannot be deleted');
verify_role($GLOBALS['role_options'] === $prior, 'Rejected delete requests preserve roles and grants');
$GLOBALS['role_assignments'] = array();
$GLOBALS['role_firebase'] = array('role'=>'staff');
verify_role(surfside_tools_role_management_handle_post() === '', 'Non-admin cannot delete role');
$GLOBALS['role_firebase'] = array('role'=>'admin');
verify_role(str_contains(surfside_tools_role_management_handle_post(),'removed'), 'Unassigned custom role can be deleted');
verify_role(!surfside_tools_role_is_assignable('kids-volunteer'), 'Deleted role no longer assignable');
verify_role(surfside_tools_staff_role_permissions('kids-admin') === array_merge(array_fill_keys(array_keys(surfside_tools_staff_all_permission_definitions()),false),array('kids_admin'=>true,'kids_volunteer'=>true)), 'Other custom grants remain intact');
$GLOBALS['role_logged_in'] = false;
$GLOBALS['role_firebase'] = array('role'=>'admin');
verify_role(!surfside_tools_staff_has_permission('staff_access'), 'Signed-out users never inherit Admin');
echo "Role matrix, migration, direct-route scopes and custom roles passed.\n";
