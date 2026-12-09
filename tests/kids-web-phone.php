<?php
/** Standalone web phone lookup fixtures. No actual family records. */
if (PHP_SAPI !== 'cli') exit;
define('ABSPATH',__DIR__.'/');
$admin=false;
$context_valid=true;
$origin_enabled=true;
$ip_limited=false;
$transients=array();
function wp_salt($scheme) { return 'fixture-salt'; }
function surfside_kids_web_qr_enabled() { return $GLOBALS['origin_enabled']; }
function surfside_kids_web_context($cookie,$now) {
    return $GLOBALS['context_valid'] && $cookie==='valid-session' && $now<1900
        ? array('expires_at'=>1900) : null;
}
function surfside_kids_family_table_names() {
    return array('families'=>'fixture_families','family_guardians'=>'fixture_members','guardians'=>'fixture_guardians');
}
function surfside_tools_public_api_rate_limit($bucket,$limit,$window) { return !$GLOBALS['ip_limited']; }
function is_wp_error($value) { return $value===false; }
function get_transient($key) { return $GLOBALS['transients'][$key] ?? false; }
function set_transient($key,$value,$ttl) { $GLOBALS['transients'][$key]=$value; return true; }
function is_user_logged_in() { return $GLOBALS['admin']; }
function surfside_kids_can_configure_module() { return $GLOBALS['admin']; }
class PhoneFixtureDatabase {
    public $last_error='';
    public $rows=array();
    public $reads=0;
    public $sql='';
    public $args=array();
    function prepare($sql,...$args) { $this->sql=$sql; $this->args=$args; return $sql; }
    function get_col($sql) { $this->reads++; return $this->rows; }
}
$wpdb=new PhoneFixtureDatabase();
require __DIR__.'/../includes/kids-web-phone.php';
function expect($actual,$expected,$message) {
    if ($actual!==$expected) throw new RuntimeException($message.': '.var_export($actual,true));
}
foreach (array('3215550123','(321) 555-0123','321.555.0123','1 321 555 0123','+1 (321) 555-0123') as $phone)
    expect(surfside_kids_web_phone_normalize($phone),'3215550123','normalized US number');
foreach (array('',null,array(),'321555012','3215550123 x5','+44 1234567890','3215550123 OR 1=1',str_repeat('1',33)) as $phone)
    expect(surfside_kids_web_phone_normalize($phone),null,'invalid phone rejected');
$origin='https://surfsidefellowship.org';
$raw=array('phone'=>'(321) 555-0123','surfside_kids_web_csrf'=>surfside_kids_web_phone_csrf('valid-session'));
expect(surfside_kids_web_phone_submit('valid-session',$raw,'https://evil.example',1000),array('status'=>403,'reference'=>'W02'),'foreign origin denied');
expect(surfside_kids_web_phone_submit('bad-session',$raw,$origin,1000),array('status'=>401),'invalid session denied');
expect(surfside_kids_web_phone_submit('valid-session',$raw,$origin,1900),array('status'=>401),'expired session denied');
expect(surfside_kids_web_phone_submit('valid-session',array('phone'=>'3215550123','surfside_kids_web_csrf'=>'bad'),$origin,1000),array('status'=>403,'reference'=>'W04A'),'CSRF denied');
expect(surfside_kids_web_phone_submit('valid-session',$raw,'null',1000,'cross-site'),array('status'=>403,'reference'=>'W02'),'opaque origin with cross-site metadata denied');
expect(surfside_kids_web_phone_submit('valid-session',$raw,$origin,1000,'same-site'),array('status'=>403,'reference'=>'W02'),'sibling origin metadata denied');
expect(surfside_kids_web_phone_submit('valid-session',array('phone'=>'3215550123','surfside_kids_web_csrf'=>'bad'),'',1000),array('status'=>403,'reference'=>'W04A'),'absent Origin does not bypass CSRF');
expect(surfside_kids_web_phone_submit('valid-session',array('phone'=>'3215550123'),'null',1000),array('status'=>403,'reference'=>'W03'),'missing form proof denied');
expect(surfside_kids_web_phone_submit('bad-session',$raw,'',1000),array('status'=>401),'absent Origin does not bypass station session');
expect(surfside_kids_web_phone_submit('valid-session',array('phone'=>'3215550123','surfside_kids_web_csrf'=>surfside_kids_web_phone_csrf('different-session')),$origin,1000),array('status'=>403,'reference'=>'W04B'),'well formed stale form proof denied');
expect($wpdb->reads,0,'invalid requests never query families');
$wpdb->rows=array('test-family');
expect(surfside_kids_web_phone_submit('valid-session',$raw,'null',1000,'same-origin'),array('status'=>200),'opaque Origin with valid session and proof accepted');
expect(surfside_kids_web_phone_submit('valid-session',$raw,'',1000),array('status'=>200),'omitted browser headers with valid session and proof accepted');
expect(surfside_kids_web_phone_submit('valid-session',$raw+array('middleware_field'=>'ignored'),$origin,1000,'same-origin'),array('status'=>200),'incidental bounded form fields ignored');
$transients=array();
foreach (array(array(),array('family-secret'),array('family-secret','other-secret')) as $rows) {
    $wpdb->rows=$rows;
    expect(surfside_kids_web_phone_submit('valid-session',$raw,$origin,1000),array('status'=>200),'public result identical for all match outcomes');
}
expect(strpos($wpdb->sql,'f.is_test=1')!==false,true,'test records only');
expect(strpos($wpdb->sql,'LIMIT 2')!==false,true,'bounded result');
expect($wpdb->args,array('3215550123','13215550123','+13215550123'),'bound normalized phone variants');
$admin=true;
foreach (array('none'=>array(),'matched'=>array('family-secret'),'ambiguous'=>array('family-secret','other-secret')) as $match=>$rows) {
    $wpdb->rows=$rows;
    expect(surfside_kids_web_phone_submit('valid-session',$raw,$origin,1000),array('status'=>200,'preview_match'=>$match),'admin preview classification only');
}
$wpdb->last_error='fixture failure';
expect(surfside_kids_web_phone_submit('valid-session',$raw,$origin,1000),array('status'=>503),'database failure fail closed');
$wpdb->last_error='';
$ip_limited=true;
expect(surfside_kids_web_phone_submit('valid-session',$raw,$origin,1000),array('status'=>429),'IP limit');
$ip_limited=false;
$transients=array();
$admin=false;
for ($i=0;$i<10;$i++) expect(surfside_kids_web_phone_submit('valid-session',$raw,$origin,1000),array('status'=>200),'allowed bounded attempts');
$reads=$wpdb->reads;
expect(surfside_kids_web_phone_submit('valid-session',$raw,$origin,1000),array('status'=>429),'session limit');
expect($wpdb->reads,$reads,'limit prevents extra lookup');
expect(strpos(json_encode($transients),'3215550123'),false,'limiter stores no phone');
echo "Web phone lookup checks passed.\n";
