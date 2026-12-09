<?php
/** Standalone web phone lookup fixtures. No actual family records. */
if (PHP_SAPI !== 'cli') exit;
define('ABSPATH',__DIR__.'/');
$admin=false;
$context_valid=true;
$origin_enabled=true;
$ip_limited=false;
$transients=array();
define('ARRAY_A','ARRAY_A');
function surfside_kids_family_id_valid($id) { return is_string($id) && preg_match('/^[0-9a-f]{32}$/D',$id)===1; }
function surfside_kids_family_text($value,$limit,$required=false) {
    return is_string($value) && strlen(trim($value))<=$limit && (!$required || trim($value)!=='') ? trim($value) : null;
}
function wp_salt($scheme) { return 'fixture-salt'; }
function surfside_kids_web_qr_enabled() { return $GLOBALS['origin_enabled']; }
function surfside_kids_web_context($cookie,$now) {
    return $GLOBALS['context_valid'] && $cookie==='valid-session' && $now<1900
        ? array('expires_at'=>1900) : null;
}
function surfside_kids_family_table_names() {
    return array('families'=>'fixture_families','family_guardians'=>'fixture_members','guardians'=>'fixture_guardians','family_children'=>'fixture_family_children','children'=>'fixture_children','safety_events'=>'fixture_safety');
}
function surfside_kids_table_names() {
    return surfside_kids_family_table_names()+array('groups'=>'fixture_groups','sessions'=>'fixture_sessions','attendance'=>'fixture_attendance');
}
function surfside_tools_public_api_rate_limit($bucket,$limit,$window) { return !$GLOBALS['ip_limited']; }
function is_wp_error($value) { return $value===false; }
function get_transient($key) {
    $value=$GLOBALS['transients'][$key] ?? false;
    // Mirror database-backed WordPress options across HTTP requests.
    return is_int($value) ? (string)$value : $value;
}
function set_transient($key,$value,$ttl) { $GLOBALS['transients'][$key]=$value; return true; }
function is_user_logged_in() { return $GLOBALS['admin']; }
function surfside_kids_can_configure_module() { return $GLOBALS['admin']; }
class PhoneFixtureDatabase {
    public $last_error='';
    public $rows=array();
    public $eligible=array();
    public $children=array();
    public $groups=array();
    public $sessions=array();
    public $recorded=array();
    public $reads=0;
    public $sql='';
    public $args=array();
    function prepare($sql,...$args) { $this->sql=$sql; $this->args=$args; return $sql; }
    function get_col($sql) {
        $this->reads++;
        return strpos($sql,'SELECT child_id FROM fixture_attendance')!==false ? $this->recorded : $this->rows;
    }
    function get_results($sql,$mode) {
        $this->reads++;
        if (strpos($sql,'SELECT c.id,c.first_name')!==false) return $this->children;
        if (strpos($sql,'SELECT c.id')!==false) return $this->eligible;
        if (strpos($sql,'FROM fixture_groups')!==false) return $this->groups;
        if (strpos($sql,'FROM fixture_sessions')!==false) return $this->sessions;
        return $this->rows;
    }
}
$wpdb=new PhoneFixtureDatabase();
require __DIR__.'/../includes/kids-web-phone.php';
require __DIR__.'/../includes/kids-web-returning.php';
require __DIR__.'/../includes/kids-web-selection.php';
require __DIR__.'/../includes/kids-attendance.php';
require __DIR__.'/../includes/kids-sessions.php';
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
expect(surfside_kids_web_phone_submit('valid-session',$raw,'null',1000,'same-origin'),array('status'=>200,'next'=>'returning'),'opaque Origin with valid session and proof accepted');
expect(surfside_kids_web_phone_submit('valid-session',$raw,'',1000),array('status'=>200,'next'=>'returning'),'omitted browser headers with valid session and proof accepted');
expect(surfside_kids_web_phone_submit('valid-session',$raw+array('middleware_field'=>'ignored'),$origin,1000,'same-origin'),array('status'=>200,'next'=>'returning'),'incidental bounded form fields ignored');
$transients=array();
foreach (array(array(),array('family-secret'),array('family-secret','other-secret')) as $rows) {
    $wpdb->rows=$rows;
    expect(surfside_kids_web_phone_submit('valid-session',$raw,$origin,1000),array('status'=>200,'next'=>array('guest','returning','ambiguous')[count($rows)]),'public route follows test-only match count');
}
expect(strpos($wpdb->sql,'f.is_test=1')!==false,true,'test records only');
expect(strpos($wpdb->sql,'LIMIT 2')!==false,true,'bounded result');
expect($wpdb->args,array('3215550123','13215550123','+13215550123'),'bound normalized phone variants');
$admin=true;
foreach (array('none'=>array(),'matched'=>array('family-secret'),'ambiguous'=>array('family-secret','other-secret')) as $match=>$rows) {
    $wpdb->rows=$rows;
    expect(surfside_kids_web_phone_submit('valid-session',$raw,$origin,1000),array('status'=>200,'next'=>array('none'=>'guest','matched'=>'returning','ambiguous'=>'ambiguous')[$match],'preview_match'=>$match),'admin preview classification only');
}
$wpdb->last_error='fixture failure';
expect(surfside_kids_web_phone_submit('valid-session',$raw,$origin,1000),array('status'=>503),'database failure fail closed');
$wpdb->last_error='';
$ip_limited=true;
expect(surfside_kids_web_phone_submit('valid-session',$raw,$origin,1000),array('status'=>429),'IP limit');
$ip_limited=false;
$transients=array();
$admin=false;
for ($i=0;$i<10;$i++) expect(surfside_kids_web_phone_submit('valid-session',$raw,$origin,1000),array('status'=>200,'next'=>'ambiguous'),'allowed bounded attempts');
$reads=$wpdb->reads;
expect(surfside_kids_web_phone_submit('valid-session',$raw,$origin,1000),array('status'=>429),'session limit');
expect($wpdb->reads,$reads,'limit prevents extra lookup');
expect(strpos(json_encode($transients),'3215550123'),false,'limiter stores no phone');
$transients=array();
$family=str_repeat('a',32);
$wpdb->rows=array($family);
expect(surfside_kids_web_phone_submit('valid-session',$raw,$origin,1000),array('status'=>200,'next'=>'returning'),'lookup starts returning context');
$state=surfside_kids_web_returning_state('valid-session',1000);
expect($state['family'],$family,'unique candidate retained internally');
expect(surfside_kids_web_returning_state('another-session',1000),null,'state bound to station cookie');
expect(surfside_kids_web_returning_state('valid-session',1900),null,'state expires');
$details=array('step'=>'returning','surfside_kids_web_csrf'=>surfside_kids_web_phone_csrf('valid-session'),
    'guardian_last'=>'Parent');
$guardian=str_repeat('c',32);
$wpdb->rows=array(array('id'=>$guardian,'phone'=>'(321) 555-0123'));
$wpdb->eligible=array(array('id'=>str_repeat('d',32)));
expect(surfside_kids_web_returning_submit('valid-session',$details,$origin,'same-origin',1000),array('status'=>200,'confirmed'=>true),'only confirmation returned');
expect(strpos($wpdb->sql,"e.kind='guardian_checkin'")!==false,true,'explicit grant required');
expect(strpos($wpdb->sql,"x.kind='restriction'")!==false,true,'restriction blocks confirmation');
expect(strpos($wpdb->sql,'LIMIT 1')!==false,true,'multiple siblings do not make guardian ambiguous');
expect(strpos($wpdb->sql,'OR c.last_name=%s')!==false,true,'eligible child surname accepted');
expect($wpdb->args,array($family,$guardian,'Parent','Parent','3215550123','13215550123','+13215550123'),'exact guardian and current phone rechecked');
$wpdb->eligible=array();
expect(surfside_kids_web_returning_submit('valid-session',$details,$origin,'same-origin',1000),array('status'=>200,'confirmed'=>false),'no eligible children denied');
$wpdb->eligible=array(array('id'=>str_repeat('d',32)));
$wpdb->rows=array(array('id'=>$guardian,'phone'=>'3215550123'),array('id'=>str_repeat('e',32),'phone'=>'3215550123'));
expect(surfside_kids_web_returning_submit('valid-session',$details,$origin,'same-origin',1000),array('status'=>200,'confirmed'=>false),'shared guardian identity denied before eligibility');
expect(strpos($wpdb->sql,'SELECT g.id,g.phone')!==false,true,'no grant-based disambiguation');

$wpdb->rows=array(array('id'=>$guardian,'phone'=>'3215550199'));
expect(surfside_kids_web_returning_submit('valid-session',$details,$origin,'same-origin',1000),array('status'=>200,'confirmed'=>false),'changed guardian phone denied');
$wpdb->rows=array();
expect(surfside_kids_web_returning_submit('valid-session',$details,$origin,'same-origin',1000),array('status'=>200,'confirmed'=>false),'no permitted child generic failure');
expect(surfside_kids_web_returning_submit('valid-session',$details,'https://evil.example','cross-site',1000),array('status'=>403),'foreign returning POST denied');
$bad=$details; $bad['surfside_kids_web_csrf']='bad';
expect(surfside_kids_web_returning_submit('valid-session',$bad,$origin,'same-origin',1000),array('status'=>403),'invalid returning proof denied');
$bad=$details; $bad['guardian_last']='';
expect(surfside_kids_web_returning_submit('valid-session',$bad,$origin,'same-origin',1000),array('status'=>400),'empty surname denied');
expect(surfside_kids_web_returning_submit('valid-session',$details,$origin,'same-origin',1900),array('status'=>401),'expired station denied');
$transients=array(); $wpdb->rows=array($family,str_repeat('b',32));
expect(surfside_kids_web_phone_submit('valid-session',$raw,$origin,1000),array('status'=>200,'next'=>'ambiguous'),'ambiguous match cannot route to registration');
expect(surfside_kids_web_returning_state('valid-session',1000)['family'],null,'ambiguous candidate not selected');
expect(surfside_kids_web_returning_submit('valid-session',$details,$origin,'same-origin',1000),array('status'=>200,'confirmed'=>false),'ambiguous family cannot confirm');
$transients=array();
$key='surfside_kids_web_phone_'.hash_hmac('sha256','valid-session',wp_salt('auth'));
foreach (array('1','9') as $stored) {
    $transients[$key]=$stored;
    expect(surfside_kids_web_phone_rate_limit('valid-session',1900,1000),true,'database string counter increments');
    expect(get_transient($key),(string)((int)$stored+1),'counter persists increment');
}
foreach (array('10','11','-1','1e0','01','1.0',array(),true) as $stored) {
    $transients[$key]=$stored;
    expect(surfside_kids_web_phone_rate_limit('valid-session',1900,1000),false,'exhausted or malformed counter denied');
}
$transients=array();
$wpdb->rows=array($family);
expect(surfside_kids_web_phone_submit('valid-session',$raw,$origin,1000),array('status'=>200,'next'=>'returning'),'selection begins with phone');
$child1=str_repeat('d',32); $child2=str_repeat('f',32); $session=str_repeat('1',32);
$wpdb->rows=array(array('id'=>$guardian,'phone'=>'3215550123'));
$wpdb->eligible=array(array('id'=>$child1));
$wpdb->children=array(
    array('id'=>$child1,'first_name'=>'First','last_name'=>'Test','preferred_name'=>'','preferred_group_id'=>2),
    array('id'=>$child2,'first_name'=>'Second','last_name'=>'Test','preferred_name'=>'Nickname','preferred_group_id'=>9));
$wpdb->groups=array(array('id'=>2,'name'=>'Nursery'),array('id'=>3,'name'=>'Kids'));
$wpdb->sessions=array(
    array('id'=>$session,'name'=>'Test service','starts_at'=>gmdate('Y-m-d H:i:s',1000),'opens_at'=>gmdate('Y-m-d H:i:s',900),'closes_at'=>gmdate('Y-m-d H:i:s',1500),'state'=>'open','group_ids'=>'[2,3]'),
    array('id'=>str_repeat('2',32),'name'=>'Future','starts_at'=>gmdate('Y-m-d H:i:s',1600),'opens_at'=>gmdate('Y-m-d H:i:s',1500),'closes_at'=>gmdate('Y-m-d H:i:s',1800),'state'=>'scheduled','group_ids'=>'[2]'));
$select=array('step'=>'selection','surfside_kids_web_csrf'=>$details['surfside_kids_web_csrf'],
    'session_id'=>$session,'selected'=>array($child1),'group'=>array($child1=>'3'));
expect(surfside_kids_web_selection_submit('valid-session',$select,$origin,'same-origin',1000),array('status'=>409),'surname required before selection');
$reply=surfside_kids_web_returning_submit('valid-session',$details,$origin,'same-origin',1000,true);
expect($reply['status'],200,'returning options available');
expect(count($reply['options']),1,'only open sessions offered');
expect($reply['options'][0]['children'][0]['group'],'2','saved ministry selected');
expect($reply['options'][0]['children'][1]['group'],'','unavailable ministry not selected');
expect($reply['options'][0]['children'][1]['name'],'Nickname Test','preferred name used');
expect(surfside_kids_web_selection_submit('valid-session',$select,$origin,'same-origin',1000)['prepared'],true,'ministry override valid');
$bad=$select; $bad['selected']=array($child1,$child1);
expect(surfside_kids_web_selection_validate($reply['options'],$bad),false,'duplicate selection denied');
$bad=$select; $bad['selected']=array(str_repeat('9',32));
expect(surfside_kids_web_selection_validate($reply['options'],$bad),false,'foreign child denied');
$bad=$select; $bad['group'][$child1]='9';
expect(surfside_kids_web_selection_validate($reply['options'],$bad),false,'unavailable group denied');
$bad=$select; $bad['group'][$child1]=array('3');
expect(surfside_kids_web_selection_validate($reply['options'],$bad),false,'malformed ministry denied');
$bad=$select; $bad['session_id']=str_repeat('2',32);
expect(surfside_kids_web_selection_validate($reply['options'],$bad),false,'future session denied');
$wpdb->recorded=array($child1);
expect(surfside_kids_web_selection_submit('valid-session',$select,$origin,'same-origin',1000)['prepared'],false,'already recorded selection denied');
$wpdb->recorded=array();
$wpdb->eligible=array();
expect(surfside_kids_web_selection_submit('valid-session',$select,$origin,'same-origin',1000),array('status'=>409),'revoked check-in eligibility rechecked');
$wpdb->eligible=array(array('id'=>$child1));
expect(surfside_kids_web_selection_submit('valid-session',$select,$origin,'same-origin',1600)['prepared'],false,'expired event cannot prepare');
expect(surfside_kids_web_selection_submit('valid-session',$select,$origin,'same-origin',1900),array('status'=>401),'expired station cannot prepare');
echo "Web phone lookup checks passed.\n";
