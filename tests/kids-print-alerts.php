<?php
/** Standalone fixtures for the print heartbeat alert state machine and cron path. */
define('ABSPATH',__DIR__.'/');
define('DB_NAME','fixture');
define('SURFSIDE_KIDS_PRINT_CREDENTIAL','fixture_credential');
define('SURFSIDE_KIDS_PRINT_HEARTBEAT','fixture_heartbeat');
$options=array();
$mail=array();
$mail_ok=true;
$operational=true;
$role='admin';
$ssl=true;
$scheduled=false;
function add_action(...$args) {}
function add_filter(...$args) {}
function get_option($key,$default=false) { return $GLOBALS['options'][$key] ?? $default; }
function update_option($key,$value,$autoload=null) { $GLOBALS['options'][$key]=$value; return true; }
function delete_option($key) { unset($GLOBALS['options'][$key]); return true; }
function wp_cache_delete(...$args) {}
function is_email($email) { return filter_var($email,FILTER_VALIDATE_EMAIL); }
function wp_mail($email,$subject,$body) {
    $GLOBALS['mail'][]=array($email,$subject,$body);
    return $GLOBALS['mail_ok'];
}
function wp_next_scheduled($hook) { return $GLOBALS['scheduled']; }
function wp_schedule_event($time,$interval,$hook) { $GLOBALS['scheduled']=$time; return true; }
function wp_clear_scheduled_hook($hook) { $GLOBALS['scheduled']=false; return 1; }
function surfside_kids_operational() { return $GLOBALS['operational']; }
function surfside_kids_print_service_credential() { return get_option(SURFSIDE_KIDS_PRINT_CREDENTIAL,null); }
function surfside_kids_print_service_heartbeat_record($record) {
    $seen=get_option(SURFSIDE_KIDS_PRINT_HEARTBEAT,array());
    return ($seen['generation'] ?? null)===$record['generation'] ? ($seen['received_at'] ?? null) : null;
}
function surfside_tools_staff_page_url($page) { return 'https://example.test/dashboard/'.$page; }
function surfside_kids_can_configure_module() { return $GLOBALS['role']==='admin'; }
function is_ssl() { return $GLOBALS['ssl']; }
function wp_unslash($value) { return $value; }
function wp_verify_nonce($nonce,$action) { return $nonce==='valid' && $action==='surfside_kids_print_alerts'; }
function wp_die($message,$title='',$args=array()) { throw new RuntimeException((string)$args['response']); }

class AlertFixtureDatabase {
    public $options='fixture_options';
    public $last_error='';
    public $allow_lock=true;
    public $held=false;
    public function prepare($sql,...$args) { return $sql; }
    public function get_var($sql) {
        if (strpos($sql,'GET_LOCK')!==false) {
            if (!$this->allow_lock || $this->held) return 0;
            $this->held=true;
            return 1;
        }
        if (strpos($sql,'RELEASE_LOCK')!==false) {
            $this->held=false;
            return 1;
        }
        throw new LogicException('Unexpected SQL');
    }
}
$wpdb=new AlertFixtureDatabase();
require __DIR__.'/../includes/kids-print-alerts.php';
function expect($actual,$expected,$label) {
    if ($actual!==$expected) throw new RuntimeException($label.': '.var_export($actual,true));
}
function denied($role,$ssl,$nonce) {
    $GLOBALS['role']=$role;
    $GLOBALS['ssl']=$ssl;
    $_POST=array('surfside_kids_alert_nonce'=>$nonce,'print_alert_enabled'=>'1','print_alert_email'=>'ops@example.test');
    try {
        surfside_kids_print_alert_save();
        throw new LogicException('Unauthorized save accepted');
    } catch (RuntimeException $error) { expect($error->getMessage(),'403','denied save'); }
}
list($state,$event)=surfside_kids_print_alert_transition(false,'a',1000,1000);
expect($event,null,'initial monitoring silent');
list($state,$event)=surfside_kids_print_alert_transition($state,'a',1000,1299);
expect($event,null,'four minutes 59 seconds silent');
list($state,$event)=surfside_kids_print_alert_transition($state,'a',1000,1300);
expect($event,'offline','five minutes offline');
list($state,$event)=surfside_kids_print_alert_transition($state,'a',1000,1600);
expect($event,null,'no repeated outage');
list($state,$event)=surfside_kids_print_alert_transition($state,'a',1350,1600);
expect($event,null,'stale recovery heartbeat not accepted');
list($state,$event)=surfside_kids_print_alert_transition($state,'a',1600,1600);
expect($event,'recovered','fresh authenticated heartbeat');
list($state,$event)=surfside_kids_print_alert_transition($state,'a',1600,1899);
expect($event,null,'second outage grace');
list($state,$event)=surfside_kids_print_alert_transition($state,'a',1600,1900);
expect($event,'offline','second distinct outage');
list($state,$event)=surfside_kids_print_alert_transition($state,'b',null,1901);
expect($event,null,'credential rotation resets incident');
expect($state['offline'],false,'no false recovery on new pairing');
list($state,$event)=surfside_kids_print_alert_transition($state,'b',null,2201);
expect($event,'offline','no heartbeat after new-pairing grace');

expect(surfside_kids_print_alert_config()['enabled'],false,'default disabled');
surfside_kids_print_alert_schedule();
expect($scheduled,false,'disabled does not schedule');
surfside_kids_print_alert_tick();
expect(count($mail),0,'disabled no email');
denied('kids-manager',true,'valid');
denied('admin',false,'valid');
denied('admin',true,'invalid');
$role='admin'; $ssl=true;
$_POST=array('surfside_kids_alert_nonce'=>'valid','print_alert_enabled'=>'1','print_alert_email'=>'ops@example.test');
expect(surfside_kids_print_alert_save(),'alert_unavailable','no credential, no monitoring');
$options[SURFSIDE_KIDS_PRINT_CREDENTIAL]=array('generation'=>'a');
$_POST['print_alert_email']="bad\r\nBcc: x@example.test";
expect(surfside_kids_print_alert_save(),'alert_invalid','reject invalid recipient');
$_POST['print_alert_email']='ops@example.test';
expect(surfside_kids_print_alert_save(),'alert_saved','authorized enable');
expect((bool)$scheduled,true,'schedule created');
surfside_kids_print_alert_tick();
expect(count($mail),0,'first cron grace');
$now=time();
$options[SURFSIDE_KIDS_PRINT_ALERT_STATE]['since']=$now-301;
$options[SURFSIDE_KIDS_PRINT_HEARTBEAT]=array('generation'=>'a','received_at'=>$now-301);
$wpdb->allow_lock=false;
surfside_kids_print_alert_tick();
expect(count($mail),0,'no mail without lock');
$wpdb->allow_lock=true;
surfside_kids_print_alert_tick();
expect(count($mail),1,'one outage email');
$history=surfside_kids_print_alert_history($options[SURFSIDE_KIDS_PRINT_ALERT_STATE]);
expect(count($history),1,'outage recorded');
expect($history[0]['status'],'open','outage open');
expect($history[0]['last_seen'],$now-301,'last heartbeat retained');
expect($mail[0][0],'ops@example.test','explicit operations recipient only');
expect($mail[0][1],'Surfside Kids: print service offline','outage subject');
expect($options[SURFSIDE_KIDS_PRINT_ALERT_STATE]['delivery'],'accepted','mail acceptance recorded');
surfside_kids_print_alert_tick();
expect(count($mail),1,'duplicate cron suppressed');
expect(count(surfside_kids_print_alert_history($options[SURFSIDE_KIDS_PRINT_ALERT_STATE])),1,'duplicate check does not duplicate outage');
$options[SURFSIDE_KIDS_PRINT_HEARTBEAT]['received_at']=time();
surfside_kids_print_alert_tick();
expect(count($mail),2,'one recovery email');
$history=surfside_kids_print_alert_history($options[SURFSIDE_KIDS_PRINT_ALERT_STATE]);
expect(count($history),1,'recovery closes original outage');
expect($history[0]['status'],'recovered','outage recovered');
expect(is_int($history[0]['recovered_at']),true,'recovery timestamp retained');
expect($mail[1][1],'Surfside Kids: print service reconnected','recovery subject');
surfside_kids_print_alert_tick();
expect(count($mail),2,'duplicate recovery suppressed');
$options[SURFSIDE_KIDS_PRINT_HEARTBEAT]['received_at']=time()-301;
$mail_ok=false;
surfside_kids_print_alert_tick();
expect(count($mail),3,'failed mail attempted once');
expect($options[SURFSIDE_KIDS_PRINT_ALERT_STATE]['delivery'],'failed','failed delivery visible');
$history=surfside_kids_print_alert_history($options[SURFSIDE_KIDS_PRINT_ALERT_STATE]);
expect(count($history),2,'mail failure does not lose incident');
expect($history[1]['status'],'open','second incident open');
surfside_kids_print_alert_tick();
expect(count($mail),3,'no ambiguous retry');
unset($_POST['print_alert_enabled']);
expect(surfside_kids_print_alert_save(),'alert_saved','disable for maintenance');
expect($scheduled,false,'scheduled hook cleared');
$saved=get_option(SURFSIDE_KIDS_PRINT_ALERT_STATE,false);
expect(array_keys($saved),array('history'),'monitoring reset preserves history only');
expect(count($saved['history']),2,'both incidents retained');
expect($saved['history'][0]['status'],'recovered','closed incident remains intact');
expect($saved['history'][1]['status'],'interrupted','disable is not a recovery');
surfside_kids_print_alert_tick();
expect(count($mail),3,'disabled remains silent');
expect($wpdb->held,false,'lock released');
$legacy=array('generation'=>'old','since'=>1000,'offline'=>true,'offline_at'=>1300,'delivery'=>'accepted');
list($next,$event)=surfside_kids_print_alert_transition($legacy,'old',1600,1600);
$next=surfside_kids_print_alert_update_history($legacy,$next,$event,1600,1600);
expect($next['history'][0],array('detected_at'=>1300,'last_seen'=>null,'status'=>'recovered','recovered_at'=>1600,'recovery_heartbeat'=>1600),'legacy open outage retained on upgrade');
list($next,$event)=surfside_kids_print_alert_transition($legacy,'new',null,1600);
$next=surfside_kids_print_alert_update_history($legacy,$next,$event,null,1600);
expect($next['history'][0]['status'],'interrupted','rotation is not recovery');
$many=array('generation'=>'a','since'=>1000,'offline'=>false,'history'=>array_fill(0,250,array('status'=>'recovered','detected_at'=>100,'recovered_at'=>200)));
list($next,$event)=surfside_kids_print_alert_transition($many,'a',1000,1300);
$next=surfside_kids_print_alert_update_history($many,$next,$event,1000,1300);
expect(count($next['history']),250,'bounded history');
expect($next['history'][249]['status'],'open','latest incident retained');
expect(surfside_kids_print_alert_history_duration(2220),'37m 0s','duration display');
echo "Print service alert checks passed.\n";
