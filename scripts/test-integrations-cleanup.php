<?php
/**
 * Phase 2C integration page layout and form isolation regression tests.
 *
 * Intentionally standalone: tests page rendering without an installed WP site.
 */
define('ABSPATH', __DIR__ . '/');
$GLOBALS['is_admin'] = true;
$GLOBALS['logged_in'] = true;
$GLOBALS['ssl'] = true;
$GLOBALS['twilio_requests'] = array();
$GLOBALS['twilio_response'] = array();
$GLOBALS['called'] = array();
$GLOBALS['shortcodes'] = array();
$GLOBALS['saved_options'] = array(
    'surfside_tools_settings' => array(
        'google_maps_api_key' => 'existing-google-key',
        'this_week_mode' => 'sunday',
        'default_event_duration' => 90,
        'future_option' => 'preserve',
    ),
);
$_SERVER['REQUEST_METHOD'] = 'GET';
$_POST = array();
$_GET = array();

function check($ok, $message) {
    if (!$ok) throw new RuntimeException($message);
}
function add_shortcode($name, $callback) { $GLOBALS['shortcodes'][$name] = $callback; }
function add_action($name, $callback, $priority = 10) { $GLOBALS['actions'][$name] = $callback; }
function is_ssl() { return $GLOBALS['ssl']; }
function is_user_logged_in() { return $GLOBALS['logged_in']; }
function current_user_can($cap) { return $cap === 'manage_options' && $GLOBALS['is_admin']; }
function surfside_tools_prevent_cache() { $GLOBALS['called'][] = 'prevent_cache'; }
function surfside_tools_staff_enqueue_styles() { $GLOBALS['called'][] = 'enqueue_styles'; }
function surfside_tools_staff_page_url($path = '') {
    return 'https://surfsidefellowship.org/dashboard/' . trim($path, '/') . '/';
}
function wp_json_encode($value) { return json_encode($value); }
function wp_unslash($value) { return stripslashes($value); }
function sanitize_key($value) { return strtolower(preg_replace('/[^a-z0-9_-]/i', '', (string) $value)); }
function sanitize_text_field($value) { return (string) $value; }
function wp_verify_nonce($nonce, $action) { return $nonce === 'valid-' . $action; }
function wp_nonce_field($action, $name) {
    echo '<input type="hidden" name="' . $name . '" value="valid-' . $action . '">';
}
function get_option($key, $default = false) { return $GLOBALS['saved_options'][$key] ?? $default; }
function update_option($key, $value, $autoload = false) { $GLOBALS['saved_options'][$key] = $value; return true; }
function delete_option($key) { unset($GLOBALS['saved_options'][$key]); return true; }
function wp_remote_post($url,$args) { $GLOBALS['twilio_posts'][]=array($url,$args); return $GLOBALS['twilio_response']; }
function wp_remote_get($url,$args) { $GLOBALS['twilio_requests'][]=array($url,$args); return $GLOBALS['twilio_response']; }
function is_wp_error($value) { return false; }
function wp_remote_retrieve_response_code($response) { return $response['code'] ?? 0; }
function wp_remote_retrieve_body($response) { return $response['body'] ?? ''; }
function esc_url($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function esc_attr($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function esc_html($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function add_query_arg($key, $value, $url = null) {
    if (is_array($key)) {
        $url = $value;
        $values = $key;
    } else {
        $values = array($key => $value);
    }
    return $url . (strpos($url, '?') === false ? '?' : '&') . http_build_query($values);
}
function surfside_tools_twitch_settings_handle_post() { return ''; }
function esc_url_raw($value) { return $value; }
function surfside_tools_app_settings() { return get_option('surfside_tools_app_settings', array()); }
function surfside_tools_contact_settings() { return get_option('surfside_tools_contact_settings', array()); }
require dirname(__DIR__) . '/includes/church-settings-polish.php';
function surfside_tools_youtube_settings_panel() {
    return '<details id="surfside-youtube" class="surfside-front-settings-card">' .
      '<summary>YouTube Sermon Archive</summary>' .
      '<form method="post"><button type="submit">Save YouTube Settings</button></form></details>';
}
function surfside_tools_youversion_settings_panel() {
    return '<details id="surfside-youversion" class="surfside-front-settings-card">' .
      '<summary>YouVersion</summary><form method="post" class="surfside-youversion-form">' .
      '<button name="surfside_youversion_settings_action" value="save">Save</button></form></details>';
}
function surfside_tools_visual_css_settings_panel() {
    return '<details class="surfside-front-settings-card surfside-visual-css-settings-card">' .
      '<summary>Reveal &amp; Countdown Styling</summary>' .
      '<form method="post"><button type="submit">Save Visual CSS</button></form></details>';
}
function surfside_tools_staff_login_box() { return 'login'; }

define('ARRAY_A','ARRAY_A');
function surfside_kids_operational() { return $GLOBALS['kids_operational'] ?? true; }
function surfside_kids_family_id_valid($id) { return is_string($id) && preg_match('/\A[0-9a-f]{32}\z/',$id)===1; }
function surfside_kids_family_table_names() { return array('guardians'=>'fixture_guardians','family_guardians'=>'fixture_members','families'=>'fixture_families'); }
function surfside_kids_email_link_eligible($family,$guardian) { return $GLOBALS['phone_eligible'] ?? true; }
class PhoneLinkFixture {
    public $last_error='';
    public $rows=array();
    public $query;
    function prepare($sql,...$args) { return array($sql,$args); }
    function get_results($query,$mode) { $this->query=$query; return $this->rows; }
}
require dirname(__DIR__) . '/includes/kids-web-phone.php';
require dirname(__DIR__) . '/includes/kids-phone-verify.php';
require dirname(__DIR__) . '/includes/twilio-verify-settings.php';
require dirname(__DIR__) . '/includes/frontend-settings.php';
check(isset($GLOBALS['shortcodes']['surfside_staff_settings']),
    'Existing shortcode retained');

$html = surfside_tools_staff_settings_shortcode();
$sections = array(
    'External connections',
    'Church services',
    'Advanced appearance',
);
$last = 0;
foreach ($sections as $label) {
    $pos = strpos($html, '>' . $label . '</h2>');
    check($pos !== false && $pos >= $last, 'Logical integration section in order: ' . $label);
    $last = $pos;
}
foreach (array(
    'Google Maps', 'YouTube Sermon Archive', 'YouVersion', 'Twilio — Surfside Kids Verify',
    'Giving', 'Cloudflare Turnstile', 'Reveal &amp; Countdown Styling',
) as $label) {
    check(strpos($html, $label) !== false, 'Integration remains available: ' . $label);
}
foreach (array(
    'Save Twilio Verify Settings',
    'Save Google Maps Settings',
    'Save YouTube Settings',
    'Save Giving Settings',
    'Save Turnstile Settings',
    'Save Visual CSS',
) as $control) {
    check(strpos($html, $control) !== false, 'Visible local save action: ' . $control);
}
check(strpos($html, 'surfside-front-settings-form') !== false &&
      strpos($html, 'surfside-shared-integrations-form') !== false &&
      strpos($html, 'surfside-youversion-form') !== false,
    'Independent service forms preserved');
check(strpos($html, 'Save Integrations</button>') === false &&
      strpos($html, 'surfside-integrations-save-all') === false &&
      strpos($html, "const forms=[") === false,
    'Old fetch-based global Save Integrations control removed');
check(strpos($html, 'Open Streaming Settings') === false &&
      strpos($html, 'Open Twitch Connection') === false &&
      strpos($html, 'Open Calendar Defaults') === false &&
      strpos($html, 'Open Saved Places') === false,
    'No duplicate external-workspace cards clutter Integrations');
check(strpos($html, '#surfside-focus-calendar-defaults') !== false &&
      strpos($html, '#surfside-focus-saved-places') !== false &&
      strpos($html, '#surfside-focus-twitch') !== false &&
      strpos($html, 'view=defaults') !== false &&
      strpos($html, 'view=places') !== false &&
      strpos($html, 'stream_tab=twitch') !== false &&
      strpos($html, 'window.location.replace(target)') !== false,
    'Old hash bookmarks route to the new Calendar and Streaming workspaces');
check(strpos($html, "'#surfside-youtube': 'surfside-youtube'") !== false &&
      strpos($html, "'#surfside-youversion': 'surfside-youversion'") !== false,
    'POST redirect to YouTube/YouVersion reopens the correct accordion');
check(strpos($html, 'display:none!important}.surfside-youversion-row') === false,
    'YouVersion Save button is not hidden');
check(strpos($html, 'surfside-shared-integrations-save') === false &&
      strpos($html, 'surfside-front-settings .surfside-visual-css-settings-card form>p{display:block!important') !== false,
    'No detached shared Save button; appearance Save remains visible');
$maps_start = strpos($html, '<details id="surfside-google-maps"');
$maps_end = strpos($html, '</details>', $maps_start);
check(strpos($html, 'Save Google Maps Settings', $maps_start) < $maps_end, 'Maps save sits inside the accordion');
foreach (array('giving'=>'Giving','turnstile'=>'Turnstile') as $target=>$label) {
    $start = strpos($html, '<details id="surfside-'.$target.'"');
    $end = strpos($html, '</details>', $start);
    check($start !== false && strpos($html, 'Save '.$label.' Settings', $start) < $end, 'Local save inside '.$target.' accordion');
}
check(strpos($html,'value="save_giving"')!==false && strpos($html,'value="save_turnstile"')!==false,'Independent action values');
check(strpos($html,'grid-template-columns:minmax(0,1fr) auto 22px')!==false,'Shared right-aligned status and expander columns');
$GLOBALS['saved_options']['surfside_tools_app_settings']=array('giving_url'=>'https://example.org/old','other'=>'keep');
$GLOBALS['saved_options']['surfside_tools_contact_settings']=array('turnstile_site_key'=>'old-site','turnstile_secret_key'=>'old-secret','recipients'=>array('care'=>'keep'));
$_SERVER['REQUEST_METHOD']='POST';
$_POST=array('surfside_church_integrations_action'=>'save_giving','surfside_church_integrations_nonce'=>'valid-surfside_church_integrations_save','giving_url'=>'https://example.org/new','turnstile_site_key'=>'forged');
surfside_tools_church_settings_shared_save();
check(get_option('surfside_tools_app_settings')===array('giving_url'=>'https://example.org/new','other'=>'keep'),'Giving keeps unrelated app settings');
check(get_option('surfside_tools_contact_settings')['turnstile_site_key']==='old-site','Giving cannot change Turnstile');
$_POST=array('surfside_church_integrations_action'=>'save_turnstile','surfside_church_integrations_nonce'=>'valid-surfside_church_integrations_save','turnstile_site_key'=>'new-site','turnstile_secret_key'=>'','giving_url'=>'https://example.org/forged');
surfside_tools_church_settings_shared_save();
check(get_option('surfside_tools_contact_settings')===array('turnstile_site_key'=>'new-site','turnstile_secret_key'=>'old-secret','recipients'=>array('care'=>'keep')),'Turnstile preserves secret and contact routing');
check(get_option('surfside_tools_app_settings')['giving_url']==='https://example.org/new','Turnstile cannot change Giving');
$_POST['surfside_church_integrations_nonce']='wrong'; $_POST['turnstile_site_key']='forged';
surfside_tools_church_settings_shared_save();
check(get_option('surfside_tools_contact_settings')['turnstile_site_key']==='new-site','Bad nonce cannot save Turnstile');
$_POST=array('surfside_church_integrations_action'=>'save_shared_integrations','surfside_church_integrations_nonce'=>'valid-surfside_church_integrations_save','giving_url'=>'https://example.org/legacy');
surfside_tools_church_settings_shared_save();
check(get_option('surfside_tools_app_settings')['giving_url']==='https://example.org/legacy' && get_option('surfside_tools_contact_settings')['turnstile_site_key']==='new-site','Legacy form without Turnstile fields cannot clear them');

$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = array(
    'surfside_front_settings_action' => 'save_settings',
    'surfside_front_settings_nonce' => 'valid-surfside_front_settings',
    'google_maps_api_key' => 'changed-key',
);
$notice = surfside_tools_frontend_settings_handle_post();
check(strpos($notice, 'Google Maps settings saved') !== false, 'Maps own submit still supported');
$stored = get_option('surfside_tools_settings');
check($stored['google_maps_api_key'] === 'changed-key' &&
      $stored['this_week_mode'] === 'sunday' &&
      $stored['default_event_duration'] === 90 &&
      $stored['future_option'] === 'preserve',
    'Independent Google save preserves calendar and unrelated options');

$_POST['surfside_front_settings_nonce'] = 'wrong';
surfside_tools_frontend_settings_handle_post();
check(get_option('surfside_tools_settings')['google_maps_api_key'] === 'changed-key',
    'Invalid nonce cannot overwrite Maps');
// Exercise the actual Twilio module through the same Integrations shortcode.
$account='AC'.str_repeat('a',32);
$key='SK'.str_repeat('b',32);
$service='VA'.str_repeat('c',32);
$secret='synthetic-secret-1234567890';
$save=array('surfside_twilio_verify_action'=>'save','surfside_twilio_verify_nonce'=>'valid-surfside_twilio_verify',
    'surfside_twilio_account_sid'=>$account,'surfside_twilio_key_sid'=>$key,'surfside_twilio_service_sid'=>$service,
    'surfside_twilio_key_secret'=>$secret);
$_POST=$save;
$html=surfside_tools_staff_settings_shortcode();
check(strpos($html,'Twilio Verify configuration saved')!==false,'Twilio save routed from Integrations');
check(strpos($html,$secret)===false,'Saved secret never rendered');
check(surfside_tools_twilio_verify_credentials()['key_secret']===$secret,'Dedicated option stores secret');
check(get_option('surfside_tools_settings')===$stored,'Twilio save leaves shared options unchanged');
check(count($GLOBALS['twilio_requests'])===0,'Save does not contact provider');
$_POST=array_replace($save,array('surfside_twilio_verify_nonce'=>'wrong','surfside_twilio_key_secret'=>'another-secret-123456'));
surfside_tools_twilio_verify_handle_post();
check(surfside_tools_twilio_verify_credentials()['key_secret']===$secret,'Bad nonce cannot replace credentials');
$_POST=array_replace($save,array('surfside_twilio_key_secret'=>''));
surfside_tools_twilio_verify_handle_post();
check(surfside_tools_twilio_verify_credentials()['key_secret']===$secret,'Blank secret preserves same key');
$_POST=array_replace($save,array('surfside_twilio_key_sid'=>'SK'.str_repeat('d',32),'surfside_twilio_key_secret'=>''));
surfside_tools_twilio_verify_handle_post();
check(surfside_tools_twilio_verify_credentials()['key_sid']===$key,'Changing key requires new secret');
$_POST=array('surfside_twilio_verify_action'=>'test','surfside_twilio_verify_nonce'=>'valid-surfside_twilio_verify');
$GLOBALS['ssl']=false;
surfside_tools_twilio_verify_handle_post();
check(count($GLOBALS['twilio_requests'])===0 && surfside_tools_twilio_verify_panel()==='','Non-HTTPS cannot test or render');
$GLOBALS['ssl']=true;
$GLOBALS['is_admin']=false;
surfside_tools_twilio_verify_handle_post();
check(count($GLOBALS['twilio_requests'])===0 && surfside_tools_twilio_verify_panel()==='','Non-admin cannot test or render');
$GLOBALS['is_admin']=true;
$GLOBALS['twilio_response']=array('code'=>200,'body'=>json_encode(array('sid'=>$service,'account_sid'=>$account)));
$notice=surfside_tools_twilio_verify_handle_post();
check(strpos($notice,'No text message was sent')!==false,'Read-only connection verified');
list($url,$args)=$GLOBALS['twilio_requests'][0];
check($url==='https://verify.twilio.com/v2/Services/'.$service && $args['redirection']===0,'Fixed read-only endpoint, no redirect');
check($args['headers']['Authorization']==='Basic '.base64_encode($key.':'.$secret),'API key authentication');
$GLOBALS['twilio_response']['body']=json_encode(array('sid'=>$service,'account_sid'=>'AC'.str_repeat('f',32)));
check(strpos(surfside_tools_twilio_verify_handle_post(),'could not be confirmed')!==false,'Wrong account rejected');
// Internal Verify transport: all network responses are synthetic.
$GLOBALS['twilio_posts']=array();
$number='+13215550123';
$sid='VE'.str_repeat('e',32);
check(surfside_kids_phone_link_number('(321) 555-0123')===$number,'Formatted number normalized');
check(surfside_kids_phone_link_number('+44 1234567890')===null,'Non-NANP number rejected');
$wpdb=new PhoneLinkFixture();
$guardian=str_repeat('1',32); $family=str_repeat('2',32);
$row=array('guardian_id'=>$guardian,'family_id'=>$family,'is_test'=>1);
$wpdb->rows=array($row);
check(surfside_kids_phone_link_candidate($number)===array('family_id'=>$family,'guardian_id'=>$guardian),'Unique eligible test guardian');
check($wpdb->query[1]===array('3215550123','13215550123',$number) && !str_contains($wpdb->query[0],'WHERE f.is_test'),'All matching records considered before preview filtering');
$wpdb->rows=array($row,array_replace($row,array('is_test'=>0)));
check(surfside_kids_phone_link_candidate($number)===null,'Mixed test and production duplicate denied');
$wpdb->rows=array(array_replace($row,array('is_test'=>0)));
check(surfside_kids_phone_link_candidate($number)===null,'Production guardian denied');
$wpdb->rows=array($row); $GLOBALS['phone_eligible']=false;
check(surfside_kids_phone_link_candidate($number)===null,'Ineligible guardian denied');
$GLOBALS['phone_eligible']=true;
$wpdb->last_error='fixture';
check(surfside_kids_phone_link_candidate($number)===null,'Database failure denied');
$wpdb->last_error='';
$body=array('sid'=>$sid,'account_sid'=>$account,'service_sid'=>$service,'to'=>$number,'channel'=>'sms','status'=>'pending','valid'=>false);
$GLOBALS['twilio_response']=array('code'=>201,'body'=>json_encode($body));
check(surfside_kids_phone_verify_request('start',$number)===$sid,'Start returns only verification SID');
list($url,$args)=$GLOBALS['twilio_posts'][0];
check($url==='https://verify.twilio.com/v2/Services/'.$service.'/Verifications' && $args['redirection']===0,'Fixed start endpoint');
parse_str($args['body'],$fields);
check($fields===array('To'=>$number,'Channel'=>'sms'),'SMS-only start body');
check(surfside_kids_phone_verify_request('check',$number,$sid,'012345')===null,'Pending is not approval');
$approved=array_replace($body,array('status'=>'approved','valid'=>true));
$GLOBALS['twilio_response']['body']=json_encode($approved);
check(surfside_kids_phone_verify_request('check',$number,$sid,'012345')===true,'Exact approved verification');
list($url,$args)=end($GLOBALS['twilio_posts']);
parse_str($args['body'],$fields);
check($url==='https://verify.twilio.com/v2/Services/'.$service.'/VerificationCheck' && $fields===array('VerificationSid'=>$sid,'Code'=>'012345'),'Check scoped to verification SID and preserves leading zero');
foreach (array('sid'=>'VE'.str_repeat('f',32),'service_sid'=>'VA'.str_repeat('f',32),'account_sid'=>'AC'.str_repeat('f',32),'to'=>'+13215550124','channel'=>'call','valid'=>false) as $field=>$wrong) {
    $GLOBALS['twilio_response']['body']=json_encode(array_replace($approved,array($field=>$wrong)));
    check(surfside_kids_phone_verify_request('check',$number,$sid,'012345')===null,'Mismatched provider result rejected: '.$field);
}
$GLOBALS['twilio_response']=array('code'=>404,'body'=>json_encode($approved));
check(surfside_kids_phone_verify_request('check',$number,$sid,'012345')===null,'Expired/consumed provider verification fails closed');
$count=count($GLOBALS['twilio_posts']);
check(surfside_kids_phone_verify_request('check',$number,$sid,'12345')===null,'Invalid code blocked locally');
$GLOBALS['kids_operational']=false;
check(surfside_kids_phone_verify_request('start',$number)===null && count($GLOBALS['twilio_posts'])===$count,'Disabled module or invalid input does not call provider');
$GLOBALS['kids_operational']=true;
$_POST=array('surfside_twilio_verify_action'=>'remove','surfside_twilio_verify_nonce'=>'valid-surfside_twilio_verify');
surfside_tools_twilio_verify_handle_post();
check(surfside_tools_twilio_verify_credentials()===null,'Authorized removal clears credentials');

$GLOBALS['is_admin'] = false;
$denied = surfside_tools_staff_settings_shortcode();
check(strpos($denied, 'do not have permission') !== false,
    'Non-admin does not get settings');
$GLOBALS['is_admin'] = true;
$GLOBALS['logged_in'] = false;
check(surfside_tools_staff_settings_shortcode() === 'login',
    'Anonymous visitors still get login screen');

$youtube = file_get_contents(dirname(__DIR__) . '/includes/youtube-sermon-settings.php');
$youversion = file_get_contents(dirname(__DIR__) . '/includes/youversion-settings.php');
$visual = file_get_contents(dirname(__DIR__) . '/includes/visual-utilities-settings.php');
$shared = file_get_contents(dirname(__DIR__) . '/includes/church-settings-polish.php');
check(strpos($youtube, "wp_nonce_field('surfside_youtube_settings'") !== false &&
      strpos($youtube, 'Save YouTube Settings') !== false &&
      strpos($youtube, 'Sync Now') !== false,
    'YouTube nonce, save and sync remain');
check(strpos($youversion, 'name="surfside_youversion_settings_action" value="save"') !== false &&
      strpos($youversion, "'surfside_youversion_settings'") !== false,
    'YouVersion nonce and save remain');
check(strpos($visual, 'Save Visual CSS') !== false &&
      strpos($visual, "'surfside_visual_css_settings'") !== false,
    'Visual CSS nonce and save remain');
check(strpos($shared, "wp_nonce_field('surfside_church_integrations_save'") !== false &&
      strpos($shared, 'if ($can_giving)') !== false &&
      strpos($shared, 'if ($can_turnstile)') !== false &&
      strpos($shared, 'value="save_giving"') !== false &&
      strpos($shared, 'value="save_turnstile"') !== false &&
      strpos($shared, 'Save Giving Settings') !== false &&
      strpos($shared, 'Save Turnstile Settings') !== false,
    'Shared service nonce and independent Giving/Turnstile saves remain');

echo "PASS: Integrations grouping, local saves, old-link redirects, permissions and options\n";
