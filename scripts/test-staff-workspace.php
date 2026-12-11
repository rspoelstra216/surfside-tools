<?php
/** No-WordPress regression contract for front-end Surfside Tools workspace. */
define('ABSPATH', __DIR__ . '/');
define('SURFSIDE_TOOLS_URL', 'https://surfsidefellowship.org/wp-content/plugins/surfside-tools/');
define('SURFSIDE_TOOLS_VERSION', '3.3.0');
define('SURFSIDE_TOOLS_PATH', dirname(__DIR__) . '/');

$GLOBALS['ws_admin'] = true;
$GLOBALS['ws_logged_in'] = true;
$GLOBALS['ws_upload'] = true;
$GLOBALS['ws_options'] = true;
$GLOBALS['ws_tools_admin'] = true;
$GLOBALS['ws_uri'] = 'dashboard';
$GLOBALS['ws_main'] = true;
$GLOBALS['ws_loop'] = true;
$GLOBALS['ws_hooks'] = array();
$GLOBALS['ws_assets'] = array();

function add_action($hook,$fn,$priority=10) { $GLOBALS['ws_hooks'][$hook] = $fn; }
function add_filter($hook,$fn,$priority=10) { $GLOBALS['ws_hooks'][$hook] = $fn; }
function add_shortcode($tag,$fn) { $GLOBALS['ws_shortcodes'][$tag] = $fn; }
function is_admin() { return $GLOBALS['ws_admin']; }
function is_page() { return true; }
function is_user_logged_in() { return $GLOBALS['ws_logged_in']; }
function current_user_can($cap) {
    if ($cap === 'upload_files') return $GLOBALS['ws_upload'];
    if ($cap === 'manage_options') return $GLOBALS['ws_options'];
    return false;
}
function surfside_tools_current_user_is_tools_admin() { return $GLOBALS['ws_tools_admin']; }
/** Simulate the shared role-permissions service in this standalone navigation test. */
$GLOBALS['ws_staff_permissions'] = array_fill_keys(array(
    'weekly', 'featured', 'archived_notes', 'message_archive', 'weekly_media', 'live_slides',
    'calendar', 'volunteers', 'ministries', 'prayers', 'push', 'homepage', 'app_home',
    'information', 'website_navigation'
), true);
function surfside_tools_staff_has_permission($key) {
    return $GLOBALS['ws_tools_admin'] || (
        $GLOBALS['ws_logged_in'] && $GLOBALS['ws_upload']
        && !empty($GLOBALS['ws_staff_permissions'][$key])
    );
}
function get_queried_object_id() { return 100; }
function get_the_ID() { return 100; }
function get_page_uri($id) { return $GLOBALS['ws_uri']; }
function get_the_title($id) { return 'Legacy Management Screen'; }
function is_main_query() { return $GLOBALS['ws_main']; }
function in_the_loop() { return $GLOBALS['ws_loop']; }
function get_permalink($id=null) { return 'https://surfsidefellowship.org/' . trim($GLOBALS['ws_uri'],'/') . '/'; }
function surfside_tools_staff_page_url($path='') {
    $p='dashboard' . ($path!==''?'/'.trim($path,'/'):'');
    return 'https://surfsidefellowship.org/'.$p.'/';
}
function surfside_tools_youtube_manager_url($args=array()) {
    return add_query_arg(array_merge(array('view'=>'message-archive'),$args),surfside_tools_staff_page_url('site-management'));
}
function surfside_tools_r2_manager_url($args=array()) {
    return add_query_arg(array_merge(array('view'=>'roku-media'),$args),surfside_tools_staff_page_url('site-management'));
}
function add_query_arg($key,$value=null,$url=null) {
    if (is_array($key)) { $args=$key; $url=$value; } else { $args=array($key=>$value); }
    $parts=parse_url((string)$url); $query=array();
    parse_str((string)($parts['query']??''),$query);
    foreach($args as $k=>$v) $query[$k]=$v;
    return ($parts['scheme']??'https').'://'.($parts['host']??'surfsidefellowship.org')
        .($parts['path']??'/').($query?'?'.http_build_query($query):'');
}
function wp_parse_url($url,$part=-1) { return parse_url($url,$part); }
function wp_unslash($v) { return stripslashes($v); }
function sanitize_key($v) { return strtolower(preg_replace('/[^a-z0-9_-]/i','',(string)$v)); }
function esc_url($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function esc_html($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function esc_attr($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function wp_enqueue_style($name,$url,$deps,$ver) { $GLOBALS['ws_assets'][]=$name; }
function wp_enqueue_script($name,$url,$deps,$ver,$footer) { $GLOBALS['ws_assets'][]=$name; }
function check($assertion,$message) { if (!$assertion) throw new RuntimeException($message); }

require dirname(__DIR__) . '/includes/staff-workspace-navigation.php';
check(isset($GLOBALS['ws_shortcodes']['surfside_workspace_category']), 'Category landing page shortcode registered');
check(isset($GLOBALS['ws_hooks']['the_content']) && isset($GLOBALS['ws_hooks']['wp_enqueue_scripts']),
    'Registers scoped staff content and asset hooks');
$GLOBALS['ws_admin']=false;
check(surfside_tools_workspace_is_staff_page(),'Live authenticated staff dashboard detected');
$groups=surfside_tools_workspace_catalog();
check(array_keys($groups)===array('content','media','events','kids','community','appearance','settings'),
    'Seven task-based management sections including Surfside Kids');
$labels=array();
foreach($groups as $section)foreach($section['items'] as $item)$labels[$item['label']]=$item['url'];
foreach(array('Weekly Update','Archived Sermon Notes','Message Archive','Sermon Series',
    'Weekly Media','Sermon Highlights','Calendar Manager','Volunteer Needs','Open Surfside Kids','Prayer Requests',
    'Push Notifications','Website Navigation','YouVersion Integration','Staff Access') as $label) {
    check(isset($labels[$label]),'Search/navigation indexes '.$label);
}
check($groups['kids']['url'] === 'https://surfsidefellowship.org/dashboard/surfside-kids/'
    && $labels['Open Surfside Kids'] === $groups['kids']['url'],
    'Surfside Kids has its own direct workspace card');
foreach ($groups['events']['items'] as $item) {
    check(($item['permission'] ?? '') !== 'kids_landing', 'Kids is not nested under Events & Serving');
}
check(str_contains($labels['Weekly Media'],'/dashboard/site-management/?view=roku-media'),
    'Weekly Media preserves the established ?view= route');
check(str_contains($labels['Sermon Highlights'], '/dashboard/site-management/?view=sermon-highlights'),
    'New highlight editor has a stable staff-only deep link');
check(isset($labels['Streaming']) &&
    $labels['Streaming'] === 'https://surfsidefellowship.org/dashboard/site-settings/streaming/',
    'All streaming operations share one canonical management URL');
check(!isset($labels['Watch Live Settings']) && !isset($labels['Streaming Management']),
    'Legacy streaming editors do not appear as separate navigation entries');
check(!isset($labels['Twitch Integration']),
    'Twitch does not appear in a second settings category');
$streaming = array_values(array_filter($groups['media']['items'],
    static function ($item) { return $item['label'] === 'Streaming'; }));
check(count($streaming) === 1 && str_contains($streaming[0]['search'], 'Twitch'),
    'Searching for Twitch finds the unified Streaming tool regardless of tool order');
check(str_contains($labels['Prayer Requests'],'view=member-engagement')
    && str_contains($labels['Prayer Requests'],'tool=prayer-requests'),
    'Prayer review preserves deep links from existing email');
check(str_contains($labels['YouVersion Integration'],'#surfside-focus-youversion'),
    'Integrations search uses a focused accordion deep link');
$settings_items=$groups['settings']['items'];
$visible_settings=array_values(array_filter($settings_items,static function($item){return empty($item['search_only']);}));
check(array_column($visible_settings,'label')===array('Surfside Information','Integrations','Staff Access'),
    'Settings navigation lists only the three canonical destinations');
$settings_html=surfside_tools_workspace_category_shortcode(array('key'=>'settings'));
foreach(array('Google Maps','YouTube Integration','YouVersion Integration','Giving','Cloudflare Turnstile') as $alias) {
    check(!str_contains($settings_html,'>'.$alias.'</strong>'),'No duplicate landing card: '.$alias);
}
$settings_nav=surfside_tools_workspace_navigation($groups,array('label'=>'Integrations','group'=>'Settings & Access'));
check(substr_count($settings_nav,'<li hidden><a data-ss-link data-ss-search-only="1"')===5,
    'Individual integration links remain hidden until searched');
check(str_contains($settings_html,'>Integrations</strong>') && str_contains($settings_nav,'>Integrations</a>'),
    'Canonical Integrations remains accessible');
check(str_contains($labels['Calendar Defaults'],'/dashboard/calendar/?view=defaults')
    && str_contains($labels['Saved Places'],'/dashboard/calendar/?view=places'),
    'Calendar settings and Saved Places search point to Calendar rather than Integrations');
$wrapped=surfside_tools_workspace_wrap_content('<p>Existing editor remains unchanged</p>');
check(str_contains($wrapped,'data-surfside-workspace')
    && str_contains($wrapped,'Find a tool')
    && str_contains($wrapped,'Existing editor remains unchanged')
    && str_contains($wrapped,'aria-label="Breadcrumb"'),
    'Content shell preserves original rendered editor and provides search/breadcrumb');
check(preg_match_all('/\\sdata-ss-group(?=\\s|>)/', $wrapped)===7,'All permitted navigation groups rendered');
check(str_contains($wrapped, 'data-ss-group-key="media"'),
    'Breadcrumb categories match the shared, capability-filtered group keys');
$GLOBALS['ws_uri']='dashboard/site-settings/streaming';
$streamingWrapped=surfside_tools_workspace_wrap_content('<p>Streaming editor</p>');
check(str_contains($streamingWrapped, 'class="surfside-workspace-breadcrumb-group" href="https://surfsidefellowship.org/dashboard/messages-media/"')
    && str_contains($streamingWrapped, 'Messages &amp; Media</a>')
    && str_contains($streamingWrapped, '<span aria-current="page">Streaming</span>')
    && !str_contains($streamingWrapped, 'data-ss-breadcrumb-group'),
    'Streaming breadcrumb links to real Messages & Media page; only current tool is inert');
$GLOBALS['ws_uri']='dashboard/messages-media';
$categoryActive=surfside_tools_workspace_current($groups);
check($categoryActive['label']==='Messages & Media' && !empty($categoryActive['is_category']),
    'Category landing URL resolves to its own breadcrumb state');
$categoryWrapped=surfside_tools_workspace_wrap_content('<p>Category page</p>');
check(str_contains($categoryWrapped, '<span aria-current="page">Messages &amp; Media</span>')
    && !str_contains($categoryWrapped, '<span aria-current="page">Streaming</span>')
    && !str_contains($categoryWrapped, 'data-ss-breadcrumb-group'),
    'Category landing displays Dashboard › current category, with no duplicated final crumb');
$categoryHtml=surfside_tools_workspace_category_shortcode(array('key'=>'media'));
check(str_contains($categoryHtml, '<h1 id="surfside-workspace-category-title">Messages &amp; Media</h1>')
    && str_contains($categoryHtml, '>Streaming</strong>')
    && str_contains($categoryHtml, '>Message Archive</strong>')
    && str_contains($categoryHtml, 'view=roku-media'),
    'Overview lists all allowed existing tools without moving them');
check(!str_contains($categoryHtml, '<form'), 'Category overview is strictly navigation-only');
foreach (surfside_tools_workspace_category_definitions() as $key => $definition) {
    check(str_contains($groups[$key]['url'], '/dashboard/' . $definition['slug'] . '/'),
        'Every category has a real stable landing URL: ' . $key);
    if ($key === 'kids') continue; // Dedicated operational shortcode, not a category-index page.
    $html=surfside_tools_workspace_category_shortcode(array('key'=>$key));
    check(str_contains($html, esc_html($definition['title'])),
        'Each category has its own landing page: ' . $key);
}
$GLOBALS['ws_uri']='dashboard/surfside-kids';
$kidsWrapped=surfside_tools_workspace_wrap_content('<p>Kids workspace</p>');
check(str_contains($kidsWrapped, '<span aria-current="page">Surfside Kids</span>')
    && !str_contains($kidsWrapped, '<span aria-current="page">Open Surfside Kids</span>'),
    'Kids breadcrumb identifies the top-level workspace without duplicate crumb');
$GLOBALS['ws_uri']='dashboard';
check(!str_contains($wrapped,'<form method="post"'),
    'Navigation wrapper creates no new write actions');
$css = 'assets/css/staff-workspace.css';
$js = 'assets/js/staff-workspace.js';
check(surfside_tools_workspace_asset_version($css)
    === substr(hash_file('sha256', SURFSIDE_TOOLS_PATH . $css), 0, 12),
    'Workspace CSS cache key derives from actual deployed content');
check(surfside_tools_workspace_asset_version($js)
    === substr(hash_file('sha256', SURFSIDE_TOOLS_PATH . $js), 0, 12),
    'Workspace JS cache key derives from actual deployed content');
check(surfside_tools_workspace_asset_version('assets/does-not-exist.css') === SURFSIDE_TOOLS_VERSION,
    'Missing optional file falls back to plugin version safely');
surfside_tools_workspace_enqueue_assets();
check($GLOBALS['ws_assets']===array('surfside-workspace','surfside-workspace'),
    'Dashboard receives scoped style and JS only');

$_GET=array('view'=>'roku-media');
$GLOBALS['ws_uri']='dashboard/site-management';
$active=surfside_tools_workspace_current($groups);
check($active['label']==='Weekly Media' && $active['group']==='Messages & Media',
    'Weekly Media retains the ?view= route breadcrumb');
$_GET=array('view'=>'message-archive','tab'=>'series');
$active=surfside_tools_workspace_current($groups);
check($active['label']==='Sermon Series','Nested archive tab gets specific breadcrumb');
$GLOBALS['ws_uri']='dashboard';
$_GET=array('view'=>'member-engagement','tool'=>'prayer-requests','section'=>'pending');
$active=surfside_tools_workspace_current($groups);
check($active['label']==='Prayer Requests','Review email route retains a proper breadcrumb');

$GLOBALS['ws_uri']='dashboard/calendar';
$_GET=array('view'=>'defaults');
$active=surfside_tools_workspace_current($groups);
check($active['label']==='Calendar Defaults' && $active['group']==='Events & Serving',
    'Calendar Defaults gets a task-based breadcrumb');
$_GET=array('view'=>'places');
$active=surfside_tools_workspace_current($groups);
check($active['label']==='Saved Places' && $active['group']==='Events & Serving',
    'Saved Places gets a task-based breadcrumb');
$_GET=array();
$active=surfside_tools_workspace_current($groups);
check($active['label']==='Calendar Manager','Existing Calendar Manager route remains canonical');
$GLOBALS['ws_uri']='dashboard';

$GLOBALS['ws_options']=false;
$GLOBALS['ws_tools_admin']=false;
$staff=surfside_tools_workspace_catalog();
check(!isset($staff['kids']), 'Ordinary staff has no Kids dashboard group');
$staff_labels=array();
foreach($staff as $section)foreach($section['items'] as $item)$staff_labels[]=$item['label'];
foreach(array('Integrations','Staff Access','Streaming','Twitch Integration','Contact Routing',
    'YouTube Integration','Saved Places','Open Surfside Kids') as $hidden) {
    check(!in_array($hidden,$staff_labels,true),'Privileged tool hidden from staff search: '.$hidden);
}
check(in_array('Prayer Requests',$staff_labels,true)&&in_array('Weekly Media',$staff_labels,true)
    && in_array('Ministries',$staff_labels,true)
    && in_array('Surfside Information',$staff_labels,true),
    'Staff inherit enabled role permissions including ministries and church information');
$GLOBALS['ws_staff_permissions']['ministries'] = false;
$GLOBALS['ws_staff_permissions']['information'] = false;
$GLOBALS['ws_staff_permissions']['website_navigation'] = false;
$restricted_staff=surfside_tools_workspace_catalog();
$restricted_labels=array();
foreach($restricted_staff as $section)foreach($section['items'] as $item)$restricted_labels[]=$item['label'];
foreach(array('Ministries','Surfside Information','Website Navigation') as $hidden) {
    check(!in_array($hidden,$restricted_labels,true),
        'Disabled shared staff permission removes navigation and search item: '.$hidden);
}
$GLOBALS['ws_staff_permissions']['ministries'] = true;
$GLOBALS['ws_staff_permissions']['information'] = true;
$GLOBALS['ws_staff_permissions']['website_navigation'] = true;
$mediaStaffHtml=surfside_tools_workspace_category_shortcode(array('key'=>'media'));
check(!str_contains($mediaStaffHtml, '>Streaming</strong>') && str_contains($mediaStaffHtml, '>Weekly Media</strong>'),
    'Category landing obeys exactly the same staff permission filter as search and drawer');
$settingsStaffHtml=surfside_tools_workspace_category_shortcode(array('key'=>'settings'));
check(!str_contains($settingsStaffHtml, '>Staff Access</strong>'),
    'Restricted tools cannot leak from the category landing');
$GLOBALS['ws_staff_permissions']['integrations_page']=true;
$GLOBALS['ws_staff_permissions']['google_maps']=true;
$mapsStaff=surfside_tools_workspace_catalog();
$mapsLabels=array_column($mapsStaff['settings']['items'],'label');
check(in_array('Integrations',$mapsLabels,true) && in_array('Google Maps',$mapsLabels,true)
    && !in_array('Giving',$mapsLabels,true),'Maps-only staff retain canonical page and permitted search alias only');
unset($GLOBALS['ws_staff_permissions']['integrations_page'],$GLOBALS['ws_staff_permissions']['google_maps']);
$GLOBALS['ws_logged_in']=false;
check(!str_contains(surfside_tools_workspace_category_shortcode(array('key'=>'media')), 'Weekly Media'),
    'Signed-out visitors see no staff tool links');
$GLOBALS['ws_logged_in']=true;
$GLOBALS['ws_upload']=false;
check(!surfside_tools_workspace_is_staff_page(),'No workspace access without upload_files capability');
check(surfside_tools_workspace_wrap_content('Original')==='Original',
    'Non-staff view not wrapped');
$GLOBALS['ws_upload']=true;
$GLOBALS['ws_admin']=true;
check(!surfside_tools_workspace_is_staff_page(),'WordPress admin menu not affected');
$GLOBALS['ws_admin']=false;
$GLOBALS['ws_uri']='contact';
check(!surfside_tools_workspace_is_staff_page(),'Public church website does not show staff workspace');
$GLOBALS['ws_uri']='dashboard';
$GLOBALS['ws_main']=false;
check(surfside_tools_workspace_wrap_content('Original')==='Original',
    'Secondary content queries are not wrapped');
$GLOBALS['ws_main']=true;
$GLOBALS['ws_loop']=false;
check(surfside_tools_workspace_wrap_content('Original')==='Original',
    'Only the main post loop is wrapped');

echo "Staff workspace routing, search, permissions and scope checks passed.\n";
