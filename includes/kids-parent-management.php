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
