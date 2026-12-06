<?php
/** Staff-reviewed account linkage, not a grant of child permissions. Test records only. */
if (!defined('ABSPATH')) { exit; }

function surfside_kids_invite_email_hash($email) {
    if (!is_string($email) || !is_email(trim($email))) return null;
    return hash('sha256',strtolower(trim($email)));
}

function surfside_kids_invite_row($guardian) {
    global $wpdb;
    $t=surfside_kids_family_table_names();
    return $wpdb->get_row($wpdb->prepare("SELECT guardian_id,family_id,token_hash,email_hash,expires_at,state,created_at FROM {$t['parent_invites']} WHERE guardian_id=%s FOR UPDATE",$guardian),ARRAY_A);
}

function surfside_kids_invite_guardian_account($guardian) {
    global $wpdb;
    $t=surfside_kids_family_table_names();
    return $wpdb->get_row($wpdb->prepare("SELECT uid_hash,family_id,guardian_id,state FROM {$t['parent_accounts']} WHERE guardian_id=%s FOR UPDATE",$guardian),ARRAY_A);
}

function surfside_kids_invite_guardian($family,$guardian) {
    global $wpdb;
    $t=surfside_kids_family_table_names();
    if (!surfside_kids_family_exclusive_member($t['family_guardians'],'guardian_id',$guardian,$family)) return null;
    $row=$wpdb->get_row($wpdb->prepare("SELECT g.id,g.first_name,g.last_name,g.email FROM {$t['guardians']} g WHERE g.id=%s FOR UPDATE",$guardian),ARRAY_A);
    return $wpdb->last_error ? null : $row;
}

function surfside_kids_invite_audit($family,$guardian,$action,$marker,$hash=null) {
    $id=bin2hex(random_bytes(16));
    $fields=array('id'=>$id,'family_id'=>$family,'action'=>$action,'subject_id'=>$guardian,'child_id'=>'',
        'actor_user_id'=>$hash===null?(int)get_current_user_id():0,'recorded_at'=>gmdate('Y-m-d H:i:s'));
    if ($hash!==null) $fields['actor_firebase_hash']=$hash;
    return surfside_kids_family_insert(surfside_kids_family_table_names()['family_audit'],$fields,$marker)?$id:null;
}

/** Staff must verify the person's identity and account email out of band before issuing. */
function surfside_kids_invite_staff($action,$family,$guardian,$confirmed=false) {
    if (!surfside_kids_family_access() || !in_array($action,array('issue','cancel','revoke'),true) ||
        !surfside_kids_family_id_valid($family) || !surfside_kids_family_id_valid($guardian) || $confirmed!==true) return null;
    global $wpdb;
    $t=surfside_kids_family_table_names();$old=$wpdb->suppress_errors(true);$transaction=false;
    try {
        $marker=bin2hex(random_bytes(16));
        if ($wpdb->query($wpdb->prepare('SET @surfside_kids_registration = %s',$marker))===false ||
            $wpdb->query('START TRANSACTION')===false) return null;
        $transaction=true;
        $locked=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['families']} WHERE id=%s AND is_test=1 AND @surfside_kids_registration=%s FOR UPDATE",$family,$marker));
        if ($wpdb->last_error || $locked!==$family) return null;
        $adult=surfside_kids_invite_guardian($family,$guardian);
        if (!$adult) return null;
        $account=surfside_kids_invite_guardian_account($guardian);
        if ($wpdb->last_error || ($account && $account['family_id']!==$family)) return null;
        $invite=surfside_kids_invite_row($guardian);
        if ($wpdb->last_error || ($invite && $invite['family_id']!==$family)) return null;
        $code=null;
        if ($action==='issue') {
            if ($account) return null; // revoked accounts require a separate reviewed recovery process.
            $email=surfside_kids_invite_email_hash($adult['email']);
            if ($email===null) return null;
            $code=bin2hex(random_bytes(32));
            $fields=array('family_id'=>$family,'token_hash'=>hash('sha256',$code),'email_hash'=>$email,
                'expires_at'=>gmdate('Y-m-d H:i:s',time()+86400),'state'=>'pending','created_at'=>gmdate('Y-m-d H:i:s'));
            $ok=$invite ? surfside_kids_family_edit_update($t['parent_invites'],$fields,array('guardian_id'=>$guardian),$marker)
                : surfside_kids_family_insert($t['parent_invites'],array('guardian_id'=>$guardian)+$fields,$marker);
            if (!$ok) return null;
        } elseif ($action==='cancel') {
            if (!$invite || $invite['state']!=='pending' ||
                !surfside_kids_family_edit_update($t['parent_invites'],array('state'=>'cancelled'),array('guardian_id'=>$guardian),$marker)) return null;
        } else {
            if (!$account || $account['state']!=='active' ||
                !surfside_kids_family_edit_update($t['parent_accounts'],array('state'=>'revoked'),array('uid_hash'=>$account['uid_hash']),$marker)) return null;
            if ($invite && $invite['state']==='pending' &&
                !surfside_kids_family_edit_update($t['parent_invites'],array('state'=>'cancelled'),array('guardian_id'=>$guardian),$marker)) return null;
        }
        $audit=surfside_kids_invite_audit($family,$guardian,'staff_account_'.$action,$marker);
        if ($audit===null || $wpdb->query('COMMIT')===false) return null;
        $transaction=false;
        if (!surfside_kids_family_audit_confirm($family,$audit)) return null;
        return array('action'=>$action,'code'=>$code);
    } finally {
        if ($transaction) $wpdb->query('ROLLBACK');
        $wpdb->query('SET @surfside_kids_registration = NULL');
        $wpdb->suppress_errors($old);
    }
}

function surfside_kids_invite_valid($invite,$token_hash,$email_hash,$current_email,$now) {
    return is_array($invite) && $invite['state']==='pending' && $invite['expires_at']>$now &&
        is_string($email_hash) && is_string($current_email) &&
        hash_equals($invite['token_hash'],$token_hash) && hash_equals($invite['email_hash'],$email_hash) &&
        hash_equals($invite['email_hash'],$current_email);
}

/** Redeem only with the verified, allowlisted Firebase identity and the separately shared secret. */
function surfside_kids_invite_redeem($claims,$raw) {
    if (!surfside_kids_parent_test_allowed($claims)) return surfside_kids_parent_error('denied',403);
    $hash=surfside_kids_parent_uid_hash($claims);
    $email=surfside_kids_invite_email_hash($claims['email'] ?? null);
    $code=is_array($raw)?($raw['code'] ?? null):null;
    if ($email===null || !is_string($code) || !preg_match('/\A[0-9a-f]{64}\z/',trim($code))) return surfside_kids_parent_error('invalid',400);
    $token=hash('sha256',trim($code));
    global $wpdb;
    $t=surfside_kids_family_table_names();$old=$wpdb->suppress_errors(true);$transaction=false;
    try {
        $hint=$wpdb->get_row($wpdb->prepare("SELECT guardian_id,family_id FROM {$t['parent_invites']} WHERE token_hash=%s",$token),ARRAY_A);
        if ($wpdb->last_error || !$hint) return surfside_kids_parent_error('denied',403);
        $family=$hint['family_id'];$guardian=$hint['guardian_id'];
        if (!surfside_kids_family_id_valid($family) || !surfside_kids_family_id_valid($guardian)) return surfside_kids_parent_error('denied',403);
        $marker=bin2hex(random_bytes(16));
        if ($wpdb->query($wpdb->prepare('SET @surfside_kids_registration = %s',$marker))===false ||
            $wpdb->query('START TRANSACTION')===false) return surfside_kids_parent_error('failed',503);
        $transaction=true;
        $locked=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['families']} WHERE id=%s AND is_test=1 AND @surfside_kids_registration=%s FOR UPDATE",$family,$marker));
        if ($wpdb->last_error || $locked!==$family) return surfside_kids_parent_error('denied',403);
        $adult=surfside_kids_invite_guardian($family,$guardian);
        if (!$adult) return surfside_kids_parent_error('denied',403);
        $invite=surfside_kids_invite_row($guardian);
        if ($wpdb->last_error || !$invite || $invite['family_id']!==$family ||
            !surfside_kids_invite_valid($invite,$token,$email,surfside_kids_invite_email_hash($adult['email']),gmdate('Y-m-d H:i:s')))
            return surfside_kids_parent_error('denied',403);
        $existing=surfside_kids_parent_account($hash);
        if ($wpdb->last_error || $existing) return surfside_kids_parent_error('conflict',409);
        $bound=surfside_kids_invite_guardian_account($guardian);
        if ($wpdb->last_error || $bound) return surfside_kids_parent_error('conflict',409);
        if (!surfside_kids_family_insert($t['parent_accounts'],array('uid_hash'=>$hash,'family_id'=>$family,'guardian_id'=>$guardian,
            'state'=>'active','created_at'=>gmdate('Y-m-d H:i:s')),$marker) ||
            !surfside_kids_family_edit_update($t['parent_invites'],array('state'=>'redeemed'),array('guardian_id'=>$guardian),$marker))
            return surfside_kids_parent_error('failed',503);
        // No new pickup, check-in or management grants. Current staff-reviewed grants determine visibility.
        $audit=surfside_kids_invite_audit($family,$guardian,'parent_account_link',$marker,$hash);
        if ($audit===null || $wpdb->query('COMMIT')===false) return surfside_kids_parent_error('failed',503);
        $transaction=false;
        if (!surfside_kids_family_audit_confirm($family,$audit)) return surfside_kids_parent_error('failed',503);
        return surfside_kids_parent_profile($hash);
    } finally {
        if ($transaction) $wpdb->query('ROLLBACK');
        $wpdb->query('SET @surfside_kids_registration = NULL');
        $wpdb->suppress_errors($old);
    }
}

function surfside_kids_invite_route($request) {
    $claims=surfside_kids_parent_identity($request);
    if (is_wp_error($claims)) return $claims;
    if (strlen($request->get_body())>2048) return surfside_kids_parent_error('invalid',400);
    return rest_ensure_response(surfside_kids_invite_redeem($claims,$request->get_json_params()));
}
add_action('rest_api_init',function(){
    register_rest_route('surfside/v1','/kids-family/invitation',array(
        'methods'=>'POST','permission_callback'=>function($request){
            $claims=surfside_kids_parent_identity($request);
            return is_wp_error($claims)?$claims:true;
        },'callback'=>'surfside_kids_invite_route'));
});

function surfside_kids_invite_panel($profile,$adult) {
    if (!surfside_kids_family_access() || !in_array($adult['id'],$profile['safety']['guardians'],true)) return;
    $family=$profile['family']['id'];$guardian=$adult['id'];
    global $wpdb;
    $t=surfside_kids_family_table_names();
    $account=$wpdb->get_row($wpdb->prepare("SELECT state FROM {$t['parent_accounts']} WHERE guardian_id=%s AND family_id=%s",$guardian,$family),ARRAY_A);
    if ($wpdb->last_error) return;
    $invite=$wpdb->get_row($wpdb->prepare("SELECT state,expires_at FROM {$t['parent_invites']} WHERE guardian_id=%s AND family_id=%s",$guardian,$family),ARRAY_A);
    if ($wpdb->last_error) return;
    $status=$account ? ($account['state']==='active'?'Linked':'Revoked') : (($invite['state'] ?? '')==='pending' && $invite['expires_at']>gmdate('Y-m-d H:i:s')?'Invitation pending':'Not linked');
    echo '<details class="surfside-kids-profile-edit"><summary>My Surfside account · '.esc_html($status).'</summary>';
    if ($account && $account['state']!=='active') echo '<p>Account recovery requires a separate reviewed workflow.</p>';
    else {
        $actions=$account?array('revoke'=>'Revoke account access'):array('issue'=>'Create invitation');
        if (!$account && ($invite['state'] ?? '')==='pending') $actions['cancel']='Cancel invitation';
        foreach ($actions as $action=>$label) {
            if ($action==='issue' && surfside_kids_invite_email_hash($adult['email'])===null) { echo '<p>Add the verified account email before creating an invitation.</p>'; continue; }
            $nonce='surfside_kids_invite_'.$action.'_'.$family.'_'.$guardian;
            echo '<form method="post" action="'.esc_url(add_query_arg('family_id',$family,surfside_kids_dashboard_url('families'))).'" autocomplete="off">';
            foreach (array('surfside_kids_action'=>'parent_account_'.$action,'family_id'=>$family,'guardian_id'=>$guardian,'surfside_kids_invite_nonce'=>wp_create_nonce($nonce)) as $key=>$value)
                echo '<input type="hidden" name="'.esc_attr($key).'" value="'.esc_attr($value).'">';
            echo '<label><input type="checkbox" name="confirm" value="1" required> '.esc_html($action==='issue'?'I verified this guardian and their My Surfside account email; share the code privately with this person only.':'Confirm this account action.').'</label>';
            echo '<button class="surfside-staff-button-secondary" type="submit">'.esc_html($label).'</button></form>';
        }
    }
    echo '</details>';
}

function surfside_kids_handle_invite_action($action) {
    if (!surfside_kids_family_access()) wp_die('Access denied.','',array('response'=>403));
    $family=isset($_POST['family_id']) && is_string($_POST['family_id'])?wp_unslash($_POST['family_id']):'';
    $guardian=isset($_POST['guardian_id']) && is_string($_POST['guardian_id'])?wp_unslash($_POST['guardian_id']):'';
    $nonce=isset($_POST['surfside_kids_invite_nonce']) && is_string($_POST['surfside_kids_invite_nonce'])?wp_unslash($_POST['surfside_kids_invite_nonce']):'';
    if (!surfside_kids_family_id_valid($family) || !surfside_kids_family_id_valid($guardian) ||
        !wp_verify_nonce($nonce,'surfside_kids_invite_'.$action.'_'.$family.'_'.$guardian)) wp_die('Invalid request.','',array('response'=>403));
    $result=surfside_kids_invite_staff($action,$family,$guardian,($_POST['confirm'] ?? '')==='1');
    $back=esc_url(add_query_arg('family_id',$family,surfside_kids_dashboard_url('families')));
    if (!$result) wp_die('Unable to complete this account action. <a href="'.$back.'">Return to family</a>','',array('response'=>400));
    // Secret is shown once in an uncached POST response; never in a URL, log or database plaintext.
    $message=$result['code']!==null?'<p>Share this one-time code privately with the verified guardian. It expires in 24 hours. Do not share it in a group message.</p><p><code>'.esc_html($result['code']).'</code></p>':'<p>Account action completed.</p>';
    wp_die($message.'<p><a href="'.$back.'">Return to family</a></p>','My Surfside account',array('response'=>200));
}
