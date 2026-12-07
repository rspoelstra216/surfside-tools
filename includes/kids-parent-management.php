<?php
/** My Family development-only edits. Reuse staff validators and family locks. */
if (!defined('ABSPATH')) { exit; }

function surfside_kids_parent_update_fields($action,$raw,$current) {
    if (!is_array($raw)) return null;
    if ($action==='edit_contact') {
        // Identity names remain staff-managed; changes cannot disguise a restricted person.
        $fields=surfside_kids_guardian_fields(array('first_name'=>$current['first_name'],'last_name'=>$current['last_name'],
            'phone'=>$raw['phone'] ?? null,'email'=>$raw['email'] ?? null));
        return $fields===null ? null : array_intersect_key($fields,array('phone'=>true,'email'=>true));
    }
    if ($action==='edit_child') {
        // Keep legal identity changes and relationships staff-managed during preview.
        $fields=surfside_kids_child_fields(array('first_name'=>$current['first_name'],'last_name'=>$current['last_name'],
            'preferred_name'=>$raw['preferred_name'] ?? null,'birth_date'=>$raw['birth_date'] ?? null,
            'grade'=>$raw['grade'] ?? null,'preferred_group_id'=>$raw['preferred_group_id'] ?? null));
        return $fields===null ? null : array_diff_key($fields,array('first_name'=>true,'last_name'=>true));
    }
    if ($action==='edit_care') {
        $fields=surfside_kids_care_fields($raw);
        if ($fields===null) return null;
        // Require an explicit acknowledgment to remove a previously recorded allergy.
        if (($current['allergy_status'] ?? '')==='reported' && $fields['allergy_status']!=='reported' &&
            ($raw['confirm_clear_allergies'] ?? false)!==true) return null;
        return $fields;
    }
    return null;
}

function surfside_kids_parent_revoke_sms_for_phone($account,$hash,$old_phone,$new_phone,$marker) {
    if ($old_phone===$new_phone) return true;
    global $wpdb;
    $t=surfside_kids_family_table_names();
    $current=$wpdb->get_row($wpdb->prepare("SELECT revision,state,details FROM {$t['safety_events']}
        WHERE family_id=%s AND child_id='' AND subject_id=%s AND kind='sms' ORDER BY revision DESC LIMIT 1 FOR UPDATE",
        $account['family_id'],$account['guardian_id']),ARRAY_A);
    if ($wpdb->last_error) return false;
    if (!$current || $current['state']==='revoked') return true;
    $details=json_decode($current['details'],true);
    $revision=(int)$current['revision']+1;
    if ($current['state']!=='granted' || !is_array($details) || !is_string($details['phone'] ?? null) ||
        !is_string($details['version'] ?? null) || $revision<2 || $revision>2147483647) return false;
    $json=json_encode(array('phone'=>$details['phone'],'version'=>$details['version'],'source'=>'phone_changed'));
    if (!is_string($json)) return false;
    return surfside_kids_family_insert($t['safety_events'],array('family_id'=>$account['family_id'],'child_id'=>'',
        'subject_id'=>$account['guardian_id'],'kind'=>'sms','revision'=>$revision,'state'=>'revoked','details'=>$json,
        'actor_user_id'=>0,'actor_firebase_hash'=>$hash,'recorded_at'=>gmdate('Y-m-d H:i:s')),$marker);
}

function surfside_kids_parent_update($hash,$raw) {
    if (!is_array($raw) || !in_array($raw['action'] ?? null,array('edit_contact','edit_child','edit_care'),true) ||
        !is_string($raw['revision'] ?? null) || !preg_match('/\A[0-9a-f]{64}\z/',$raw['revision']) ||
        !is_array($raw['profile'] ?? null)) return surfside_kids_parent_error('invalid',400);
    $action=$raw['action']; $child=$raw['child_id'] ?? '';
    if ($action==='edit_contact' ? $child!=='' : !surfside_kids_family_id_valid($child))
        return surfside_kids_parent_error('invalid',400);
    global $wpdb;
    $t=surfside_kids_family_table_names();
    $old=$wpdb->suppress_errors(true); $transaction=false;
    try {
        $account=surfside_kids_parent_account($hash);
        if ($wpdb->last_error || !$account || $account['state']!=='active') return surfside_kids_parent_error('denied',403);
        $family=$account['family_id']; $guardian=$account['guardian_id'];
        if (!surfside_kids_family_id_valid($family) || !surfside_kids_family_id_valid($guardian)) return surfside_kids_parent_error('denied',403);
        $marker=bin2hex(random_bytes(16));
        if ($wpdb->query($wpdb->prepare('SET @surfside_kids_registration = %s',$marker))===false ||
            $wpdb->query('START TRANSACTION')===false) return surfside_kids_parent_error('failed',503);
        $transaction=true;
        // Same lock as staff editing and restriction changes. No stale authorization write.
        $locked=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['families']} WHERE id=%s AND is_test=1 AND @surfside_kids_registration=%s FOR UPDATE",$family,$marker));
        if ($wpdb->last_error || $locked!==$family) return surfside_kids_parent_error('denied',403);
        $bound=$wpdb->get_row($wpdb->prepare("SELECT uid_hash,family_id,guardian_id,state FROM {$t['parent_accounts']} WHERE uid_hash=%s FOR UPDATE",$hash),ARRAY_A);
        if ($wpdb->last_error || $bound!==$account ||
            !surfside_kids_family_exclusive_member($t['family_guardians'],'guardian_id',$guardian,$family))
            return surfside_kids_parent_error('denied',403);
        $profile=surfside_kids_parent_profile($hash);
        if (is_wp_error($profile) || ($profile['status'] ?? '')!=='registered') return surfside_kids_parent_error('denied',403);
        if ($action==='edit_contact') {
            $current=$profile['contact']; $revision=$profile['contact_revision'];
        } else {
            $row=surfside_kids_family_edit_row($profile,'children',$child);
            if (!$row || !surfside_kids_family_exclusive_member($t['family_children'],'child_id',$child,$family))
                return surfside_kids_parent_error('denied',403);
            $current=$action==='edit_care' ? $row['care'] : $row;
            $revision=$action==='edit_care' ? $row['care_revision'] : $row['revision'];
        }
        if (!hash_equals($revision,$raw['revision'])) return surfside_kids_parent_error('stale',409);
        $fields=surfside_kids_parent_update_fields($action,$raw['profile'],$current);
        if ($fields===null) return surfside_kids_parent_error('invalid',400);
        if ($action==='edit_child' && $fields['preferred_group_id']!==null &&
            (string)$fields['preferred_group_id']!==(string)$current['preferred_group_id'] &&
            !in_array($fields['preferred_group_id'],array_map('intval',array_column($profile['groups'],'id')),true))
            return surfside_kids_parent_error('invalid',400);
        $now=gmdate('Y-m-d H:i:s');
        if ($action==='edit_contact') {
            if (!surfside_kids_parent_revoke_sms_for_phone($account,$hash,$current['phone'],$fields['phone'],$marker) ||
                !surfside_kids_family_edit_update($t['guardians'],$fields+array('updated_at'=>$now),array('id'=>$guardian),$marker))
                return surfside_kids_parent_error('failed',503);
        } elseif ($action==='edit_child') {
            if (!surfside_kids_family_edit_update($t['children'],$fields+array('updated_at'=>$now),array('id'=>$child),$marker))
                return surfside_kids_parent_error('failed',503);
        } else {
            $values=$fields+array('updated_by_user_id'=>0,'updated_at'=>$now);
            $ok=$current===null
                ? surfside_kids_family_insert($t['child_care'],array('child_id'=>$child)+$values+array('created_at'=>$now),$marker)
                : surfside_kids_family_edit_update($t['child_care'],$values,array('child_id'=>$child),$marker);
            if (!$ok) return surfside_kids_parent_error('failed',503);
        }
        $audit=bin2hex(random_bytes(16));
        if (!surfside_kids_family_insert($t['family_audit'],array('id'=>$audit,'family_id'=>$family,'action'=>'parent_'.$action,
            'subject_id'=>$action==='edit_contact'?$guardian:$child,'child_id'=>$child,
            'actor_user_id'=>0,'actor_firebase_hash'=>$hash,'recorded_at'=>$now),$marker) ||
            $wpdb->query('COMMIT')===false) return surfside_kids_parent_error('failed',503);
        $transaction=false;
        if (!surfside_kids_family_audit_confirm($family,$audit)) return surfside_kids_parent_error('failed',503);
        return surfside_kids_parent_profile($hash);
    } finally {
        if ($transaction) $wpdb->query('ROLLBACK');
        $wpdb->query('SET @surfside_kids_registration = NULL');
        $wpdb->suppress_errors($old);
    }
}

/** Full-household management is deliberately required for additions in this preview.
 * Never return the internal roster or an explanation of hidden children to the caller.
 */
function surfside_kids_parent_member_context($hash) {
    global $wpdb;
    $t=surfside_kids_family_table_names();
    $ctx=surfside_kids_parent_safety_context($hash);
    if ($ctx===null) return null;
    $family=$ctx['account']['family_id'];
    $rows=$wpdb->get_results($wpdb->prepare("SELECT child_id FROM {$t['family_children']} WHERE family_id=%s ORDER BY child_id LIMIT 101",$family),ARRAY_A);
    if ($wpdb->last_error || !is_array($rows) || !$rows || count($rows)>100) return null;
    $all=array_column($rows,'child_id');
    $visible=array_column($ctx['parent']['children'],'id');
    sort($all); sort($visible);
    if ($all!==$visible) return null;
    // Shared guardians and shared children are not supported in this milestone.
    $guardians=array_column($ctx['guardians'],'id');
    $eligible=$ctx['safety']['guardians'];
    sort($guardians); sort($eligible);
    if ($guardians!==$eligible) return null;
    $view=surfside_kids_parent_safety_view($ctx);
    $ctx['member_revision']=surfside_kids_family_revision(array($ctx['guardians'],$ctx['parent']['children'],$view['children']));
    return $ctx;
}

function surfside_kids_parent_member_options($hash) {
    $ctx=surfside_kids_parent_member_context($hash);
    if ($ctx===null) return surfside_kids_parent_error('denied',403);
    return array('revision'=>$ctx['member_revision'],'can_add_child'=>count($ctx['parent']['children'])<100,
        'can_add_guardian'=>count($ctx['guardians'])<100);
}

function surfside_kids_parent_member_fields($raw) {
    if (!is_array($raw) || ($raw['confirm_test_data'] ?? false)!==true || ($raw['confirm_authority'] ?? false)!==true ||
        !is_array($raw['profile'] ?? null) || !is_string($raw['revision'] ?? null) ||
        !preg_match('/\A[0-9a-f]{64}\z/',$raw['revision'])) return null;
    $action=$raw['action'] ?? null;
    if ($action==='add_guardian') return surfside_kids_guardian_fields($raw['profile']);
    if ($action!=='add_child' || !in_array($raw['profile']['relationship'] ?? null,array('Mother','Father','Legal guardian'),true)) return null;
    $fields=surfside_kids_child_fields($raw['profile']);
    return $fields===null ? null : $fields+array('relationship'=>$raw['profile']['relationship']);
}

function surfside_kids_parent_member_add($hash,$raw) {
    $fields=surfside_kids_parent_member_fields($raw);
    if ($fields===null) return surfside_kids_parent_error('invalid',400);
    $adult=$raw['action']==='add_guardian';
    global $wpdb;
    $t=surfside_kids_family_table_names();
    $old=$wpdb->suppress_errors(true); $transaction=false;
    try {
        $account=surfside_kids_parent_account($hash);
        if ($wpdb->last_error || !$account || $account['state']!=='active') return surfside_kids_parent_error('denied',403);
        $family=$account['family_id']; $self=$account['guardian_id'];
        if (!surfside_kids_family_id_valid($family) || !surfside_kids_family_id_valid($self)) return surfside_kids_parent_error('denied',403);
        $marker=bin2hex(random_bytes(16));
        if ($wpdb->query($wpdb->prepare('SET @surfside_kids_registration = %s',$marker))===false ||
            $wpdb->query('START TRANSACTION')===false) return surfside_kids_parent_error('failed',503);
        $transaction=true;
        $locked=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['families']} WHERE id=%s AND is_test=1 AND @surfside_kids_registration=%s FOR UPDATE",$family,$marker));
        if ($wpdb->last_error || $locked!==$family) return surfside_kids_parent_error('denied',403);
        $bound=$wpdb->get_row($wpdb->prepare("SELECT uid_hash,family_id,guardian_id,state FROM {$t['parent_accounts']} WHERE uid_hash=%s FOR UPDATE",$hash),ARRAY_A);
        if ($wpdb->last_error || $bound!==$account ||
            !surfside_kids_family_exclusive_member($t['family_guardians'],'guardian_id',$self,$family)) return surfside_kids_parent_error('denied',403);
        $ctx=surfside_kids_parent_member_context($hash);
        if ($ctx===null || $ctx['account']!==$account) return surfside_kids_parent_error('denied',403);
        if (!hash_equals($ctx['member_revision'],$raw['revision'])) return surfside_kids_parent_error('stale',409);
        foreach ($ctx['parent']['children'] as $child)
            if (!surfside_kids_family_exclusive_member($t['family_children'],'child_id',$child['id'],$family)) return surfside_kids_parent_error('denied',403);
        if ($adult) {
            if (count($ctx['guardians'])>=100 || !surfside_kids_safety_guardian_name_available($ctx,'',$fields))
                return surfside_kids_parent_error('invalid',400);
        } else {
            if (count($ctx['parent']['children'])>=100) return surfside_kids_parent_error('invalid',400);
            foreach ($ctx['parent']['children'] as $child)
                if (strcasecmp(trim($child['first_name'].' '.$child['last_name']),trim($fields['first_name'].' '.$fields['last_name']))===0)
                    return surfside_kids_parent_error('invalid',400);
            if ($fields['preferred_group_id']!==null &&
                !in_array($fields['preferred_group_id'],array_map('intval',array_column($ctx['parent']['groups'],'id')),true))
                return surfside_kids_parent_error('invalid',400);
        }
        $id=bin2hex(random_bytes(16)); $now=gmdate('Y-m-d H:i:s');
        $times=array('created_at'=>$now,'updated_at'=>$now);
        $actor=array('actor_user_id'=>0,'actor_firebase_hash'=>$hash,'recorded_at'=>$now);
        if ($adult) {
            // No new account, relationship, or permission is implied by creating a guardian.
            if (!surfside_kids_family_insert($t['guardians'],array('id'=>$id)+$fields+$times,$marker) ||
                !surfside_kids_family_insert($t['family_guardians'],array('family_id'=>$family,'guardian_id'=>$id,'created_at'=>$now),$marker))
                return surfside_kids_parent_error('failed',503);
        } else {
            $relationship=$fields['relationship']; unset($fields['relationship']);
            if (!surfside_kids_family_insert($t['children'],array('id'=>$id)+$fields+$times,$marker) ||
                !surfside_kids_family_insert($t['family_children'],array('family_id'=>$family,'child_id'=>$id,'created_at'=>$now),$marker) ||
                !surfside_kids_family_insert($t['child_guardians'],array('child_id'=>$id,'guardian_id'=>$self,'relationship'=>$relationship)+$times,$marker))
                return surfside_kids_parent_error('failed',503);
            // As in initial synthetic registration, only the submitting guardian
            // gets explicit initial grants for this newly created child.
            foreach (array('guardian_manage','guardian_checkin') as $kind)
                if (!surfside_kids_family_insert($t['safety_events'],array('family_id'=>$family,'child_id'=>$id,'subject_id'=>$self,
                    'kind'=>$kind,'revision'=>1,'state'=>'granted','details'=>'[]')+$actor,$marker)) return surfside_kids_parent_error('failed',503);
            if (!surfside_kids_family_insert($t['pickup_events'],array('child_id'=>$id,'guardian_id'=>$self,'revision'=>1,'state'=>'granted')+$actor,$marker))
                return surfside_kids_parent_error('failed',503);
        }
        $audit=bin2hex(random_bytes(16));
        if (!surfside_kids_family_insert($t['family_audit'],array('id'=>$audit,'family_id'=>$family,'action'=>'parent_'.$raw['action'],
            'subject_id'=>$id,'child_id'=>$adult?'':$id)+$actor,$marker) ||
            $wpdb->query('COMMIT')===false) return surfside_kids_parent_error('failed',503);
        $transaction=false;
        if (!surfside_kids_family_audit_confirm($family,$audit)) return surfside_kids_parent_error('failed',503);
        return surfside_kids_parent_profile($hash);
    } finally {
        if ($transaction) $wpdb->query('ROLLBACK');
        $wpdb->query('SET @surfside_kids_registration = NULL');
        $wpdb->suppress_errors($old);
    }
}

function surfside_kids_parent_members_route($request) {
    $claims=surfside_kids_parent_identity($request);
    if (is_wp_error($claims)) return $claims;
    $hash=surfside_kids_parent_uid_hash($claims);
    if ($request->get_method()==='GET') return rest_ensure_response(surfside_kids_parent_member_options($hash));
    if ($request->get_method()!=='POST' || strlen($request->get_body())>8192) return surfside_kids_parent_error('invalid',400);
    return rest_ensure_response(surfside_kids_parent_member_add($hash,$request->get_json_params()));
}
add_action('rest_api_init',function(){
    register_rest_route('surfside/v1','/kids-family/members',array(
        'methods'=>array('GET','POST'),'permission_callback'=>function($request){
            $claims=surfside_kids_parent_identity($request);
            return is_wp_error($claims)?$claims:true;
        },'callback'=>'surfside_kids_parent_members_route'));
});
