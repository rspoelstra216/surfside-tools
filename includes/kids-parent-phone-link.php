<?php
/** Test-only phone account linking. Existing grants remain authoritative. */
if (!defined('ABSPATH')) { exit; }

function surfside_kids_phone_link_binding($hash,$number,$family,$guardian) {
    return hash_hmac('sha256','kids-phone-link-v1|'.$hash.'|'.$number.'|'.$family.'|'.$guardian,wp_salt('auth'));
}

function surfside_kids_phone_link_pending($state) {
    return is_string($state) && preg_match('/\Aphone_(?:code_[0-5]|busy_[1-5])\z/',$state)===1;
}

/** Serialize with existing staff/email invitation and family mutations.
 * Never perform provider HTTP calls while holding the database transaction. */
function surfside_kids_phone_link_transaction($claims,$number,$operation) {
    if (!is_ssl() || !surfside_kids_operational() || !surfside_kids_parent_test_allowed($claims) ||
        $number===null || surfside_kids_phone_link_number($number)!==$number) return null;
    $hash=surfside_kids_parent_uid_hash($claims);
    global $wpdb;
    $t=surfside_kids_family_table_names();$old=$wpdb->suppress_errors(true);$transaction=false;
    try {
        $hint=surfside_kids_phone_link_candidate($number);
        if (!$hint) return null;
        $family=$hint['family_id'];$guardian=$hint['guardian_id'];
        $marker=bin2hex(random_bytes(16));
        if ($wpdb->query($wpdb->prepare('SET @surfside_kids_registration = %s',$marker))===false ||
            $wpdb->query('START TRANSACTION')===false) return null;
        $transaction=true;
        $locked=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['families']} WHERE id=%s AND is_test=1 AND @surfside_kids_registration=%s FOR UPDATE",$family,$marker));
        if ($wpdb->last_error || $locked!==$family || !surfside_kids_invite_guardian($family,$guardian) ||
            surfside_kids_phone_link_candidate($number)!==$hint) return null;
        $existing=surfside_kids_parent_account($hash);
        if ($wpdb->last_error || $existing) return null;
        $bound=surfside_kids_invite_guardian_account($guardian);
        if ($wpdb->last_error || $bound) return null;
        $invite=surfside_kids_invite_row($guardian);
        if ($wpdb->last_error || ($invite && $invite['family_id']!==$family)) return null;
        $binding=surfside_kids_phone_link_binding($hash,$number,$family,$guardian);
        $result=$operation($t,$family,$guardian,$hash,$invite,$binding,$marker);
        if ($result===null || $wpdb->query('COMMIT')===false) return null;
        $transaction=false;
        return $result;
    } finally {
        if ($transaction) $wpdb->query('ROLLBACK');
        $wpdb->query('SET @surfside_kids_registration = NULL');
        $wpdb->suppress_errors($old);
    }
}

function surfside_kids_phone_link_request($claims,$raw) {
    if (!surfside_kids_parent_test_allowed($claims)) return surfside_kids_parent_error('denied',403);
    $number=surfside_kids_phone_link_number(is_array($raw)?($raw['phone'] ?? null):null);
    if ($number===null || ($raw['confirm_sms'] ?? null)!==true) return surfside_kids_parent_error('invalid',400);
    if (!function_exists('surfside_tools_twilio_verify_credentials') || !surfside_tools_twilio_verify_credentials())
        return surfside_kids_parent_error('unavailable',503);
    $rate=surfside_tools_public_api_rate_limit('kids_phone_link_send',5,900);
    if (is_wp_error($rate)) return $rate;
    $hash=surfside_kids_parent_uid_hash($claims);
    // Separate per-account and per-number cooldowns in addition to the shared
    // direct-client limit. The locked invite row is the authoritative reservation.
    $uid_key='surfside_kids_phone_send_'.$hash;
    $phone_key='surfside_kids_phone_dest_'.hash_hmac('sha256',$number,wp_salt('auth'));
    if (get_transient($uid_key)!==false || get_transient($phone_key)!==false) return array('status'=>'requested');
    if (!set_transient($uid_key,1,60)) return surfside_kids_parent_error('failed',503);
    $reserved=surfside_kids_phone_link_transaction($claims,$number,static function($t,$family,$guardian,$hash,$invite,$binding,$marker) {
        $now=time();
        if ($invite && ($invite['state']==='cancelled' ||
            (surfside_kids_invite_pending($invite['state']) && $invite['expires_at']>gmdate('Y-m-d H:i:s',$now)))) return null;
        $token=bin2hex(random_bytes(32));
        // Existing email_hash column carries a domain-separated keyed binding
        // only for phone states; no raw phone or OTP is stored in the invite.
        $fields=array('family_id'=>$family,'token_hash'=>$token,'email_hash'=>$binding,
            'expires_at'=>gmdate('Y-m-d H:i:s',$now+900),'state'=>'phone_code_0','created_at'=>gmdate('Y-m-d H:i:s',$now));
        $ok=$invite ? surfside_kids_family_edit_update($t['parent_invites'],$fields,array('guardian_id'=>$guardian),$marker)
            : surfside_kids_family_insert($t['parent_invites'],array('guardian_id'=>$guardian)+$fields,$marker);
        $saved=$ok?surfside_kids_invite_row($guardian):null;
        if (!$saved || $GLOBALS['wpdb']->last_error || !surfside_kids_family_values_match($saved,$fields)) return null;
        $audit=surfside_kids_invite_audit($family,$guardian,'parent_phone_invite',$marker,$hash);
        return $audit===null?null:array('family'=>$family,'token'=>$token,'audit'=>$audit);
    });
    if ($reserved && surfside_kids_family_audit_confirm($reserved['family'],$reserved['audit']) && set_transient($phone_key,1,900)) {
        $sid=surfside_kids_phone_verify_request('start',$number);
        // Provider identifiers remain server-side, scoped to this exact issuance.
        // If the cache write or provider request fails, the reservation expires
        // without linking. Do not automatically resend on ambiguous failures.
        if (is_string($sid)) set_transient('surfside_kids_phone_sid_'.$reserved['token'],$sid,600);
    }
    // Same receipt for no match, restrictions, duplicates, or delivery failure.
    return array('status'=>'requested');
}

function surfside_kids_phone_link_redeem($claims,$raw) {
    if (!surfside_kids_parent_test_allowed($claims)) return surfside_kids_parent_error('denied',403);
    $number=surfside_kids_phone_link_number(is_array($raw)?($raw['phone'] ?? null):null);
    $code=is_array($raw)?($raw['code'] ?? null):null;
    if ($number===null || !is_string($code) || !preg_match('/\A[0-9]{6}\z/',$code)) return surfside_kids_parent_error('invalid',400);
    $rate=surfside_tools_public_api_rate_limit('kids_phone_link_check',20,900);
    if (is_wp_error($rate)) return $rate;
    $attempt=surfside_kids_phone_link_transaction($claims,$number,static function($t,$family,$guardian,$hash,$invite,$binding,$marker) {
        if (!$invite || !hash_equals($invite['email_hash'],$binding) || $invite['expires_at']<=gmdate('Y-m-d H:i:s') ||
            strtotime($invite['created_at'].' UTC')+600<=time() ||
            !preg_match('/\Aphone_code_([0-4])\z/',$invite['state'],$match)) return null;
        $sid=get_transient('surfside_kids_phone_sid_'.$invite['token_hash']);
        if (!is_string($sid) || !preg_match('/\AVE[0-9a-fA-F]{32}\z/',$sid)) return null;
        $next=(int)$match[1]+1;
        $busy='phone_busy_'.$next;
        if (!surfside_kids_family_edit_update($t['parent_invites'],array('state'=>$busy),
            array('guardian_id'=>$guardian,'state'=>$invite['state']),$marker)) return null;
        $saved=surfside_kids_invite_row($guardian);
        if (!$saved || $GLOBALS['wpdb']->last_error || $saved['state']!==$busy || $saved['token_hash']!==$invite['token_hash']) return null;
        return array('token'=>$invite['token_hash'],'sid'=>$sid,'attempt'=>$next,'state'=>$busy);
    });
    if (!$attempt) return surfside_kids_parent_error('denied',403);
    $approved=surfside_kids_phone_verify_request('check',$number,$attempt['sid'],$code)===true;
    $result=surfside_kids_phone_link_transaction($claims,$number,static function($t,$family,$guardian,$hash,$invite,$binding,$marker)use($attempt,$approved) {
        if (!$invite || !hash_equals($invite['email_hash'],$binding) || !hash_equals($invite['token_hash'],$attempt['token']) ||
            $invite['state']!==$attempt['state'] || $invite['expires_at']<=gmdate('Y-m-d H:i:s') ||
            strtotime($invite['created_at'].' UTC')+600<=time()) return null;
        if (!$approved) {
            $next='phone_code_'.$attempt['attempt'];
            if (!surfside_kids_family_edit_update($t['parent_invites'],array('state'=>$next),array('guardian_id'=>$guardian,'state'=>$attempt['state']),$marker)) return null;
            $saved=surfside_kids_invite_row($guardian);
            return $saved && !$GLOBALS['wpdb']->last_error && $saved['state']===$next && $saved['token_hash']===$invite['token_hash']?array('approved'=>false):null;
        }
        if (!surfside_kids_family_insert($t['parent_accounts'],array('uid_hash'=>$hash,'family_id'=>$family,'guardian_id'=>$guardian,
            'state'=>'active','created_at'=>gmdate('Y-m-d H:i:s')),$marker) ||
            !surfside_kids_family_edit_update($t['parent_invites'],array('state'=>'redeemed'),array('guardian_id'=>$guardian,'state'=>$attempt['state']),$marker)) return null;
        $saved=surfside_kids_invite_row($guardian);
        if (!$saved || $GLOBALS['wpdb']->last_error || $saved['state']!=='redeemed' || $saved['token_hash']!==$invite['token_hash']) return null;
        // Never add or restore child permissions.
        $audit=surfside_kids_invite_audit($family,$guardian,'parent_phone_account_link',$marker,$hash);
        return $audit===null?null:array('approved'=>true,'family'=>$family,'hash'=>$hash,'audit'=>$audit);
    });
    if ($approved || $attempt['attempt']>=5) delete_transient('surfside_kids_phone_sid_'.$attempt['token']);
    if (!$result || !$result['approved']) return surfside_kids_parent_error('denied',403);
    if (!surfside_kids_family_audit_confirm($result['family'],$result['audit'])) return surfside_kids_parent_error('failed',503);
    return surfside_kids_parent_profile($result['hash']);
}

function surfside_kids_phone_link_route($request) {
    $claims=surfside_kids_parent_identity($request);
    if (is_wp_error($claims)) return $claims;
    if (strlen($request->get_body())>512) return surfside_kids_parent_error('invalid',400);
    $raw=$request->get_json_params();
    return rest_ensure_response($request->get_route()==='/surfside/v1/kids-family/phone/request'?
        surfside_kids_phone_link_request($claims,$raw):surfside_kids_phone_link_redeem($claims,$raw));
}
add_action('rest_api_init',function(){
    foreach (array('/kids-family/phone/request','/kids-family/phone/check') as $route)
        register_rest_route('surfside/v1',$route,array('methods'=>'POST','permission_callback'=>function($request){
            $claims=surfside_kids_parent_identity($request);
            return is_wp_error($claims)?$claims:true;
        },'callback'=>'surfside_kids_phone_link_route'));
});
