<?php
/** Internal phone verification primitives. No public routes or account mutations. */
if (!defined('ABSPATH')) { exit; }

function surfside_kids_phone_link_number($raw) {
    $phone=surfside_kids_web_phone_normalize($raw);
    if ($phone===null || !preg_match('/\A[2-9][0-9]{2}[2-9][0-9]{6}\z/',$phone)) return null;
    return '+1'.$phone;
}

/** Match exactly one guardian and membership across ALL records, before checking
 * test status. Shared phone numbers, orphaned guardians and duplicate memberships
 * require staff review. This is a hint, never an identity grant. */
function surfside_kids_phone_link_candidate($raw) {
    $number=surfside_kids_phone_link_number($raw);
    if ($number===null) return null;
    $phone=substr($number,2);
    global $wpdb;
    $t=surfside_kids_family_table_names();
    $clean="REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(g.phone,' ',''),'(',''),')',''),'.',''),'-','')";
    $rows=$wpdb->get_results($wpdb->prepare("SELECT g.id AS guardian_id,fg.family_id,f.is_test FROM {$t['guardians']} g
        LEFT JOIN {$t['family_guardians']} fg ON fg.guardian_id=g.id
        LEFT JOIN {$t['families']} f ON f.id=fg.family_id
        WHERE $clean IN (%s,%s,%s) LIMIT 2",$phone,'1'.$phone,$number),ARRAY_A);
    if ($wpdb->last_error || !is_array($rows) || count($rows)!==1) return null;
    $row=$rows[0];
    if ((int)($row['is_test'] ?? 0)!==1 || !surfside_kids_family_id_valid($row['family_id'] ?? null) ||
        !surfside_kids_family_id_valid($row['guardian_id'] ?? null)) return null;
    if (!surfside_kids_email_link_eligible($row['family_id'],$row['guardian_id'])) return null;
    return array('family_id'=>$row['family_id'],'guardian_id'=>$row['guardian_id']);
}

/** Provider operations are internal only. Callers must enforce preview identity,
 * request throttling, explicit request, and account-bound single-use state before
 * invoking either operation. Never expose raw provider data or retry POSTs automatically. */
function surfside_kids_phone_verify_request($operation,$number,$sid=null,$code=null) {
    if (!is_ssl() || !surfside_kids_operational() ||
        !function_exists('surfside_tools_twilio_verify_credentials') ||
        surfside_kids_phone_link_number($number)!==$number || $number===null) return null;
    $config=surfside_tools_twilio_verify_credentials();
    if ($config===null) return null;
    if ($operation==='start' && $sid===null && $code===null) {
        $resource='Verifications'; $fields=array('To'=>$number,'Channel'=>'sms');
    } elseif ($operation==='check' && is_string($sid) && preg_match('/\AVE[0-9a-fA-F]{32}\z/',$sid) &&
        is_string($code) && preg_match('/\A[0-9]{6}\z/',$code)) {
        $resource='VerificationCheck'; $fields=array('VerificationSid'=>$sid,'Code'=>$code);
    } else return null;
    $response=wp_remote_post('https://verify.twilio.com/v2/Services/'.rawurlencode($config['service_sid']).'/'.$resource,array(
        'timeout'=>10,'redirection'=>0,
        'headers'=>array('Authorization'=>'Basic '.base64_encode($config['key_sid'].':'.$config['key_secret']),
            'Accept'=>'application/json','Content-Type'=>'application/x-www-form-urlencoded'),
        'body'=>http_build_query($fields,'','&')
    ));
    if (is_wp_error($response) || !in_array((int)wp_remote_retrieve_response_code($response),array(200,201),true)) return null;
    $data=json_decode(wp_remote_retrieve_body($response),true);
    if (!is_array($data) || ($data['account_sid'] ?? null)!==$config['account_sid'] ||
        ($data['service_sid'] ?? null)!==$config['service_sid'] || ($data['to'] ?? null)!==$number ||
        ($data['channel'] ?? null)!=='sms' || !is_string($data['sid'] ?? null) ||
        !preg_match('/\AVE[0-9a-fA-F]{32}\z/',$data['sid'])) return null;
    if ($operation==='start') return ($data['status'] ?? null)==='pending' ? $data['sid'] : null;
    return $data['sid']===$sid && ($data['status'] ?? null)==='approved' && ($data['valid'] ?? null)===true ? true : null;
}
