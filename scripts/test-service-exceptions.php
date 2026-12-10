<?php
/**
 * No-WordPress regression test for service exceptions.
 * Run: php scripts/test-service-exceptions.php
 */
define('ABSPATH', __DIR__ . '/');
define('SURFSIDE_TOOLS_URL', 'https://surfsidefellowship.org/wp-content/plugins/surfside-tools/');
$GLOBALS['options'] = array();
$_SERVER['REQUEST_METHOD'] = 'GET';
$_POST = array();

function check($value, $message) { if (!$value) throw new RuntimeException($message); }
function add_action(...$args) {}
function add_filter(...$args) {}
function add_shortcode(...$args) {}
function register_setting(...$args) {}
function apply_filters($name, $value) { return $value; }
function get_option($key, $default = null) { return $GLOBALS['options'][$key] ?? $default; }
function update_option($key, $value, $autoload = false) {
    $GLOBALS['options'][$key] = $value;
    return true;
}
function absint($v) { return abs((int) $v); }
function sanitize_text_field($v) { return trim(strip_tags((string)$v)); }
function sanitize_textarea_field($v) { return trim(strip_tags((string)$v)); }
function sanitize_email($v) { return trim((string)$v); }
function sanitize_key($v) { return strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$v)); }
function esc_url_raw($v) { return (string)$v; }
function wp_json_encode($v) { return json_encode($v); }
function wp_unslash($v) { return $v; }
function wp_verify_nonce($token, $action) { return $token === 'good' && in_array($action, array('surfside_information_update','surfside_calendar_manager'), true); }
function is_user_logged_in() { return true; }
function current_user_can($capability) { return in_array($capability, array('manage_options','upload_files'), true); }
$GLOBALS['calendar_permission'] = true;
function surfside_tools_staff_has_permission($key) { return $key === 'calendar' && $GLOBALS['calendar_permission']; }
function wp_nonce_field($action, $name) { echo '<input type="hidden" name="' . esc_attr($name) . '" value="good">'; }
function esc_attr($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function esc_html($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function esc_textarea($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function home_url($path = '') { return 'https://surfsidefellowship.org' . $path; }
function get_permalink($post) { return ''; }
function date_i18n($format, $stamp) { return date($format, $stamp); }
function current_datetime() { return new DateTimeImmutable('2026-11-07T10:00:00-05:00'); }
function surfside_tools_get_announcements_data() { return array('items' => array()); }
function surfside_tools_get_message_data() { return array(); }
function rest_ensure_response($v) { return $v; }
function wp_kses_post($v) { return $v; }
$GLOBALS['events'] = array(
    11=>array('date'=>'2026-11-04','recurrence_type'=>'weekly','recurrence_weekdays'=>array(3),'start_time'=>'07:30','recurrence_exceptions'=>array('2026-12-23')),
    12=>array('date'=>'2026-12-24','recurrence_type'=>'none'),
    13=>array('date'=>'2026-11-01','recurrence_type'=>'monthly_weekday','recurrence_week_of_month'=>1,'recurrence_weekday'=>7),
    14=>array('date'=>'2026-11-01','recurrence_type'=>'daily','recurrence_end_date'=>'2026-11-02'),
    15=>array('date'=>'2026-11-01','recurrence_type'=>'daily','recurrence_interval'=>2),
    16=>array('date'=>'2026-11-10','recurrence_type'=>'monthly_date','recurrence_day_of_month'=>10),
);
class WP_Query {
    public $posts;
    function __construct($args) { $this->posts = array_map(function($id){return get_post($id);}, array_keys($GLOBALS['events'])); }
}
function get_post($id) { return isset($GLOBALS['events'][$id]) ? (object)array('ID'=>$id,'post_type'=>'surfside_event','post_status'=>'publish','post_content'=>'') : null; }
function get_post_status($id) { return get_post($id)->post_status ?? false; }
function get_the_title($id) { return array(11=>'Prayer Breakfast',12=>'Special Event',13=>'Monthly Meeting',14=>'Ended Series',15=>'Daily Event',16=>'Monthly Date')[$id] ?? ''; }
function get_post_meta($id,$key,$single) { return $GLOBALS['events'][$id][str_replace('_surfside_event_','',$key)] ?? ''; }
function update_post_meta($id,$key,$value) { $GLOBALS['events'][$id][str_replace('_surfside_event_','',$key)]=$value; return true; }
function wp_reset_postdata() {}


require dirname(__DIR__) . '/includes/site-information.php';
require dirname(__DIR__) . '/includes/site-information-manager.php';
require dirname(__DIR__) . '/includes/mobile-api.php';

require dirname(__DIR__) . '/includes/watch-live-stream.php';
require dirname(__DIR__) . '/includes/calendar-manager.php';

$defaults = surfside_tools_site_information_defaults();
$defaults['services'][0]['canceled_dates'] = array('2026-12-26', '2027-01-02', '2026-12-27', '2026-02-30', '2026-12-26');
$defaults['services'][1]['canceled_dates'] = array('2026-11-08', '2026-11-15');
surfside_tools_update_site_information($defaults);
$services = surfside_tools_site_information_services();
check($services[0]['canceled_dates'] === array('2026-12-26', '2027-01-02'), 'Only unique, valid matching dates are stored');
check(!isset(surfside_tools_site_information_service_schedule('2026-12-26')[6]), 'Canceled Saturday is excluded');
check(isset(surfside_tools_site_information_service_schedule('2026-12-27')[7]), 'Sunday is unaffected');
check(isset(surfside_tools_site_information_service_schedule('2027-01-09')[6]), 'Saturday automatically resumes');
check(surfside_tools_watch_live_next_service()['date']->format('Y-m-d') === '2026-11-22', 'Next livestream skips consecutive canceled Sundays');

$event = array('title'=>'Saturday Worship','date'=>'2026-12-19','start_time'=>'18:00','recurrence_type'=>'weekly','recurrence_weekdays'=>array(6));
$occurrences = surfside_tools_calendar_event_occurrences($event, '2026-12-19', '2027-01-09');
check(array_column($occurrences, 'date') === array('2026-12-19','2027-01-09'), 'Matching recurring calendar services skip canceled dates');
$event['recurrence_type'] = 'none';
$event['date'] = '2026-12-26';
check(count(surfside_tools_calendar_event_occurrences($event,'2026-12-26','2026-12-26')) === 1, 'One-time services are preserved');

$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = array('surfside_calendar_action'=>'restore_service','surfside_calendar_nonce'=>'good','exception_service'=>'saturday','exception_date'=>'2026-12-26');
check(str_contains(surfside_tools_calendar_handle_submission(), 'Service restored'), 'Calendar-only staff can restore an occurrence');
check(isset(surfside_tools_site_information_service_schedule('2026-12-26')[6]), 'Restored service is available');
$_POST['surfside_calendar_action']='skip_service';
$_POST['exception_date']='2026-12-27';
check(str_contains(surfside_tools_calendar_handle_submission(), 'Choose a date'), 'Wrong weekday is rejected');
$_POST['exception_date']='2026-12-26';
$_POST['surfside_calendar_nonce']='bad';
check(str_contains(surfside_tools_calendar_handle_submission(), 'Security check failed'), 'Bad nonce rejected');
$_POST['surfside_calendar_nonce']='good';
$GLOBALS['calendar_permission']=false;
check(str_contains(surfside_tools_calendar_handle_submission(), 'do not have permission'), 'Calendar permission required');
check(isset(surfside_tools_site_information_service_schedule('2026-12-26')[6]), 'Rejected changes do not mutate schedule');
check(surfside_tools_calendar_render_service_exceptions() === '', 'Controls hidden without calendar permission');
$GLOBALS['calendar_permission']=true;
check(str_contains(surfside_tools_calendar_handle_submission(), 'Service skipped'), 'Calendar staff can skip a service');
$panel = surfside_tools_calendar_render_service_exceptions();
check(str_contains($panel, 'Schedule Exceptions') && str_contains($panel, 'December 26, 2026') && str_contains($panel, 'January 2, 2027'), 'Calendar panel displays saved exceptions');
check(str_contains($panel, 'event:11') && str_contains($panel, 'Prayer Breakfast') && str_contains($panel, 'December 23, 2026'), 'Existing recurring exceptions visible');
check(!str_contains($panel, 'event:12') && !str_contains($panel, 'event:14'), 'One-time and ended series not offered');
$_POST = array('surfside_calendar_action'=>'skip_schedule','surfside_calendar_nonce'=>'good','exception_target'=>'event:11','exception_date'=>'2026-12-30');
$GLOBALS['calendar_permission']=false;
check(str_contains(surfside_tools_calendar_handle_submission(), 'do not have permission'), 'Recurring exception needs calendar permission');
$GLOBALS['calendar_permission']=true;
$_POST['surfside_calendar_nonce']='bad';
check(str_contains(surfside_tools_calendar_handle_submission(), 'Security check failed'), 'Recurring exception needs valid nonce');
$_POST['surfside_calendar_nonce']='good';
check(str_contains(surfside_tools_calendar_handle_submission(), 'Only the selected occurrence'), 'Recurring event skipped');
check($GLOBALS['events'][11]['recurrence_exceptions']===array('2026-12-23','2026-12-30'), 'Existing skip preserved in canonical metadata');
$remaining=surfside_tools_calendar_event_occurrences(surfside_tools_calendar_get_event(11),'2026-12-16','2027-01-06');
check(array_column($remaining,'date')===array('2026-12-16','2027-01-06'), 'Only skipped occurrences removed');
$_POST['exception_date']='2026-12-31';
check(str_contains(surfside_tools_calendar_handle_submission(), 'not an active occurrence'), 'Wrong weekday rejected');
$_POST['exception_date']='2026-02-30';
check(str_contains(surfside_tools_calendar_handle_submission(), 'valid date'), 'Impossible date rejected');
$_POST['exception_target']='event:12'; $_POST['exception_date']='2026-12-24';
check(str_contains(surfside_tools_calendar_handle_submission(), 'Only recurring events'), 'One-time event rejected');
$_POST['exception_target']='event:13'; $_POST['exception_date']='2026-12-06';
check(str_contains(surfside_tools_calendar_handle_submission(), 'Only the selected occurrence'), 'Monthly weekday event skipped');
$_POST['exception_target']='event:15'; $_POST['exception_date']='2026-11-03';
check(str_contains(surfside_tools_calendar_handle_submission(), 'Only the selected occurrence'), 'Daily interval event skipped');
$_POST['exception_target']='event:16'; $_POST['exception_date']='2026-12-10';
check(str_contains(surfside_tools_calendar_handle_submission(), 'Only the selected occurrence'), 'Monthly date event skipped');
$_POST['surfside_calendar_action']='restore_schedule'; $_POST['exception_target']='event:11'; $_POST['exception_date']='2026-12-30';
check(str_contains(surfside_tools_calendar_handle_submission(), 'Occurrence restored'), 'Recurring occurrence restored');
check($GLOBALS['events'][11]['recurrence_exceptions']===array('2026-12-23'), 'Other skip still stored');
$_POST['exception_target']='service:saturday'; $_POST['exception_date']='2026-12-26';
check(str_contains(surfside_tools_calendar_handle_submission(), 'Service restored'), 'Unified dropdown restores service');
$_POST['surfside_calendar_action']='skip_schedule';
check(str_contains(surfside_tools_calendar_handle_submission(), 'Service skipped'), 'Unified dropdown skips service');
$informationSource = file_get_contents(dirname(__DIR__) . '/includes/site-information-manager.php');
check(str_contains($informationSource, "surfside_tools_calendar_workspace_url('services')") && !str_contains($informationSource, 'name="add_service_exception"'), 'Information links directly to the Service Exceptions tab');
$calendarSource = file_get_contents(dirname(__DIR__) . '/includes/calendar-manager.php');
check(!str_contains($calendarSource, 'echo surfside_tools_calendar_render_service_exceptions();') && !str_contains($calendarSource, 'href="#surfside-calendar-service-exceptions"'), 'Manage Events no longer embeds or jumps to the exception panel');
$api=surfside_tools_mobile_api_app();
check($api['services'][0]['canceled_dates'] === array('2026-12-26','2027-01-02'), 'Public API includes canceled dates');
require dirname(__DIR__) . '/includes/weekend-services.php';
$service = array('canceled_dates' => array('2026-12-26', '2027-01-02'));
check(surfside_tools_weekend_service_exception_notice($service, '2026-12-09') === 'No service December 26 or January 2', 'Combined cross-year public notice');
check(surfside_tools_weekend_service_exception_notice($service, '2026-12-26') === 'No service December 26 or January 2', 'Notice remains on the skipped date');
check(surfside_tools_weekend_service_exception_notice($service, '2026-12-27') === 'No service January 2', 'Past exception drops from notice');
check(surfside_tools_weekend_service_exception_notice($service, '2027-01-03') === '', 'No notice after the last exception');
echo "Service exception checks passed.\n";
