<?php
define('ABSPATH',__DIR__.'/');
$GLOBALS['options']=array(); $GLOBALS['allowed']=true;
function check($v,$m){if(!$v)throw new RuntimeException($m);}
class WP_Error { public function __construct(public $code,public $message){} }
function is_wp_error($v){return $v instanceof WP_Error;}
function add_action(...$a){} function add_shortcode(...$a){}
function get_option($k,$d=null){return $GLOBALS['options'][$k]??$d;}
function update_option($k,$v,$autoload=false){$GLOBALS['options'][$k]=$v;return true;}
function sanitize_text_field($v){return trim(strip_tags($v));}
function sanitize_textarea_field($v){return trim(strip_tags($v));}
function wp_html_excerpt($v,$n,$more){return substr($v,0,$n);}
function absint($v){return abs((int)$v);}
function wp_attachment_is_image($v){return $v===5;}
function wp_get_attachment_image_url($v,$size){return 'https://example.org/image.jpg';}
function wp_parse_url($v){return parse_url($v);}
function esc_url_raw($v,$protocols=null){return $v;}
function get_post_type($id){return 'page';}
function get_post_status($id){return 'publish';}
function get_post_field($key,$id){return $id===4?'secret':'';}
function get_page_uri($id){return $id===2?'dashboard/website-popups':($id===3?'portal':'events');}
function wp_timezone(){return new DateTimeZone('America/New_York');}
function current_datetime(){return new DateTimeImmutable('2026-12-23 17:00',wp_timezone());}
function is_user_logged_in(){return true;}
function current_user_can($v){return true;}
function surfside_tools_staff_has_permission($v){return $GLOBALS['allowed'] && $v==='website_popups';}
function wp_verify_nonce($v,$a){return $v==='good' && $a==='surfside_popup_save';}
function wp_unslash($v){return $v;}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower($v));}
function wp_generate_uuid4(){return 'test-campaign';}
require dirname(__DIR__).'/includes/website-popups.php';
$zone=wp_timezone(); $now=current_datetime();
$raw=array('headline'=>'Christmas at Surfside','message'=>'Candlelight Services','state'=>'published','starts_at'=>'2026-12-20T00:00','ends_at'=>'2026-12-25T00:00','image_id'=>5,'image_alt'=>'Christmas banner','button_label'=>'Events','button_url'=>'/events/','placement'=>'selected','pages'=>array(1,2,3,4),'frequency'=>'day');
$item=surfside_tools_popup_sanitize($raw,$zone);
check(!is_wp_error($item)&&$item['pages']===array(1),'Staff, portal and password pages excluded');
check(surfside_tools_popup_status($item,$now)==='Active','Active schedule');
check(surfside_tools_popup_status($item,new DateTimeImmutable('2026-12-19',$zone))==='Scheduled','Not active early');
check(surfside_tools_popup_status($item,new DateTimeImmutable('2026-12-25',$zone))==='Expired','Exclusive end');
check(is_wp_error(surfside_tools_popup_sanitize(array_replace($raw,array('ends_at'=>'')),$zone)),'Published campaign must expire');
check(is_wp_error(surfside_tools_popup_sanitize(array_replace($raw,array('starts_at'=>'2026-02-30T12:00')),$zone)),'Invalid calendar date rejected');
check(is_wp_error(surfside_tools_popup_sanitize(array_replace($raw,array('button_url'=>'javascript:alert(1)')),$zone)),'Unsafe URL rejected');
check(is_wp_error(surfside_tools_popup_sanitize(array_replace($raw,array('image_alt'=>'')),$zone)),'Image needs alt');
$GLOBALS['options'][SURFSIDE_POPUPS_OPTION]=array('active'=>$item,'draft'=>array_replace($item,array('state'=>'draft')),'future'=>array_replace($item,array('starts_at'=>'2026-12-24T00:00')),'expired'=>array_replace($item,array('ends_at'=>'2026-12-22T00:00')));
$data=surfside_tools_popups_public_data($now);
check(count($data['campaigns'])===1 && $data['campaigns'][0]['id']==='active','Only active campaign copy is public');
$_SERVER['REQUEST_METHOD']='POST'; $_POST=array('surfside_popup_action'=>'save','surfside_popup_nonce'=>'good','popup_id'=>'active','popup'=>$raw);
$GLOBALS['allowed']=false;
check(is_wp_error(surfside_tools_popups_handle_post()),'Permission required');
$GLOBALS['allowed']=true; $_POST['surfside_popup_nonce']='bad';
check(is_wp_error(surfside_tools_popups_handle_post()),'Nonce required');
$_POST['surfside_popup_nonce']='good'; $_POST['popup']['headline']='Updated';
check(!is_wp_error(surfside_tools_popups_handle_post()) && surfside_tools_popups_get()['active']['headline']==='Updated','Save succeeds');
$_POST['surfside_popup_action']='delete';
check(!is_wp_error(surfside_tools_popups_handle_post()) && !isset(surfside_tools_popups_get()['active']),'Delete succeeds');
echo "Website popup manager checks passed.\n";
