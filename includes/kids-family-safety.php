<?php
/** Test-family safety configuration only. No operational check-in or release authority. */
if (!defined('ABSPATH')) { exit; }

function surfside_kids_safety_actions() {
    return array('add_pickup_person','add_authorized_person','add_restricted_person','external_pickup','guardian_checkin','guardian_manage',
        'restrict_pickup','request_restriction_removal','approve_restriction_removal','decline_restriction_removal','sms_consent');
}

function surfside_kids_safety_states() {
    return array('person'=>array('registered'),'external_pickup'=>array('granted','revoked'),
        'guardian_checkin'=>array('granted','revoked'),'guardian_manage'=>array('granted','revoked'),
        'restriction'=>array('active','removal_requested','removed'),'sms'=>array('granted','revoked'));
}

function surfside_kids_safety_event($profile,$kind,$child,$subject) {
    return $profile['safety']['events'][$kind][$child][$subject] ?? null;
}

function surfside_kids_safety_restricted($profile,$child,$subject) {
    return in_array(surfside_kids_safety_event($profile,'restriction',$child,$subject)['state'] ?? '',
        array('active','removal_requested'),true);
}

/** Read only latest events, and filter to exclusive test-household members. */
function surfside_kids_safety_read($family,$care) {
    if (!surfside_kids_family_access()) return null;
    return surfside_kids_safety_read_internal($family,$care);
}

/** Internal repository read; caller must establish household/child scope first. */
function surfside_kids_safety_read_internal($family,$care) {
    if (!surfside_kids_family_id_valid($family)) return null;
    global $wpdb;
    $t=surfside_kids_family_table_names();
    $eligible=$wpdb->get_results($wpdb->prepare("SELECT g.guardian_id FROM {$t['family_guardians']} g
        INNER JOIN {$t['families']} f ON f.id=g.family_id AND f.is_test=1
        INNER JOIN {$t['guardians']} p ON p.id=g.guardian_id
        WHERE g.family_id=%s AND NOT EXISTS (SELECT 1 FROM {$t['family_guardians']} o WHERE o.guardian_id=g.guardian_id AND o.family_id<>g.family_id)
        ORDER BY g.guardian_id LIMIT 101",$family),ARRAY_A);
    if ($wpdb->last_error || !is_array($eligible) || count($eligible)>100) return null;
    $guardians=array_column($eligible,'guardian_id');
    $rows=$wpdb->get_results($wpdb->prepare("SELECT e.family_id,e.child_id,e.subject_id,e.kind,e.revision,e.state,e.details,e.actor_user_id,e.recorded_at
        FROM {$t['safety_events']} e INNER JOIN {$t['families']} f ON f.id=e.family_id AND f.is_test=1
        WHERE e.family_id=%s AND NOT EXISTS (SELECT 1 FROM {$t['safety_events']} n WHERE n.family_id=e.family_id
        AND n.child_id=e.child_id AND n.subject_id=e.subject_id AND n.kind=e.kind AND n.revision>e.revision)
        ORDER BY e.kind,e.child_id,e.subject_id LIMIT 50001",$family),ARRAY_A);
    if ($wpdb->last_error || !is_array($rows) || count($rows)>50000) return null;
    $events=array(); $states=surfside_kids_safety_states();
    foreach ($rows as $row) {
        $kind=$row['kind']; $child=$row['child_id']; $subject=$row['subject_id'];
        if (!isset($states[$kind]) || !in_array($row['state'],$states[$kind],true) ||
            !surfside_kids_family_id_valid($subject) || (int)$row['revision']<1) return null;
        if ($kind==='sms' ? ($child!=='' || !in_array($subject,$guardians,true)) :
            !array_key_exists($child,$care)) continue;
        $details=json_decode($row['details'],true);
        if (!is_array($details)) return null;
        $row['details']=$details;
        $events[$kind][$child][$subject]=$row;
    }
    foreach ($events as $kind=>$by_child) {
        if (in_array($kind,array('person','sms'),true)) continue;
        foreach ($by_child as $child=>$by_subject) foreach ($by_subject as $subject=>$row) {
            $guardian=in_array($subject,$guardians,true);
            $external=isset($events['person'][$child][$subject]);
            if (($kind==='external_pickup' && !$external) ||
                (in_array($kind,array('guardian_checkin','guardian_manage'),true) && !$guardian) ||
                ($kind==='restriction' && !$guardian && !$external)) unset($events[$kind][$child][$subject]);
        }
    }
    return array('guardians'=>$guardians,'events'=>$events);
}

function surfside_kids_safety_append($family,$child,$subject,$kind,$current,$state,$details,$marker,$firebase_hash=null) {
    $next=(int)($current['revision'] ?? 0)+1;
    $states=surfside_kids_safety_states();
    if ($next<1 || $next>2147483647 || !isset($states[$kind]) || !in_array($state,$states[$kind],true)) return false;
    $json=json_encode($details,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    if (!is_string($json)) return false;
    return surfside_kids_family_insert(surfside_kids_family_table_names()['safety_events'],array(
        'family_id'=>$family,'child_id'=>$child,'subject_id'=>$subject,'kind'=>$kind,'revision'=>$next,
        'state'=>$state,'details'=>$json,'actor_user_id'=>$firebase_hash===null?(int)get_current_user_id():0,'recorded_at'=>gmdate('Y-m-d H:i:s'))+($firebase_hash===null?array():array('actor_firebase_hash'=>$firebase_hash)),$marker);
}

function surfside_kids_family_audit_append($family,$action,$subject,$child,$marker) {
    $id=bin2hex(random_bytes(16));
    return surfside_kids_family_insert(surfside_kids_family_table_names()['family_audit'],array(
        'id'=>$id,'family_id'=>$family,'action'=>$action,'subject_id'=>$subject,'child_id'=>$child,
        'actor_user_id'=>(int)get_current_user_id(),'recorded_at'=>gmdate('Y-m-d H:i:s')),$marker) ? $id : null;
}

function surfside_kids_family_audit_confirm($family,$id) {
    global $wpdb;
    $t=surfside_kids_family_table_names();
    $row=$wpdb->get_row($wpdb->prepare("SELECT id FROM {$t['family_audit']} WHERE family_id=%s AND id=%s",$family,$id),ARRAY_A);
    return !$wpdb->last_error && ($row['id'] ?? null)===$id;
}

function surfside_kids_family_audit_list($family) {
    if (!surfside_kids_family_access() || !surfside_kids_family_id_valid($family)) return null;
    global $wpdb;
    $t=surfside_kids_family_table_names();
    $rows=$wpdb->get_results($wpdb->prepare("SELECT a.id,a.action,a.subject_id,a.child_id,a.actor_user_id,a.actor_firebase_hash,a.recorded_at
        FROM {$t['family_audit']} a INNER JOIN {$t['families']} f ON f.id=a.family_id AND f.is_test=1
        WHERE a.family_id=%s ORDER BY a.recorded_at DESC,a.id DESC LIMIT 50",$family),ARRAY_A);
    return $wpdb->last_error || !is_array($rows) ? null : $rows;
}

function surfside_kids_safety_kind($action) {
    if (in_array($action,array('add_pickup_person','add_authorized_person','add_restricted_person'),true)) return 'person';
    if ($action==='sms_consent') return 'sms';
    if (in_array($action,array('restrict_pickup','request_restriction_removal','approve_restriction_removal','decline_restriction_removal'),true)) return 'restriction';
    return $action;
}

function surfside_kids_sms_disclosure() {
    return 'I agree to receive recurring automated, non-promotional text messages from Surfside Community Fellowship regarding my children’s check-in, pickup, and care, including digital pickup claim tags and requests to contact children’s ministry staff. Message frequency varies. Message and data rates may apply. Reply STOP to opt out or HELP for assistance. Consent is optional and is not required for children’s ministry participation or standard check-in and pickup.';
}

function surfside_kids_sms_version() { return 'kids-care-v3'; }

function surfside_kids_safety_person_fields($raw) {
    $name=surfside_kids_family_text($raw['name'] ?? null,160,true);
    $phone=surfside_kids_family_text($raw['phone'] ?? null,32);
    $relationship=$raw['relationship'] ?? null;
    if ($name===null || $phone===null || !surfside_kids_relationship_valid($relationship) ||
        ($phone!=='' && (!preg_match('/\A[0-9+(). xX-]{7,32}\z/',$phone) || strlen(preg_replace('/\D/','',$phone))<7))) return null;
    return array('name'=>$name,'phone'=>$phone,'relationship'=>$relationship);
}

/** Prevent obvious duplicate-person entry; actual identity matching is not inferred. */
function surfside_kids_safety_guardian_name_available($profile,$subject,$fields) {
    $name=trim($fields['first_name'].' '.$fields['last_name']);
    foreach ($profile['guardians'] as $g) {
        if ($g['id']!==$subject && strcasecmp(trim($g['first_name'].' '.$g['last_name']),$name)===0) return false;
    }
    foreach ($profile['safety']['events']['person'] ?? array() as $people)
        foreach ($people as $p) if (strcasecmp(trim($p['details']['name']),$name)===0) return false;
    return true;
}

/** Revoke consent when the phone changes, even if it is later changed back. */
function surfside_kids_sms_phone_change($profile,$family,$subject,$new_phone,$marker) {
    $adult=surfside_kids_family_edit_row($profile,'guardians',$subject);
    $current=surfside_kids_safety_event($profile,'sms','',$subject);
    if ($adult['phone']===$new_phone || ($current['state'] ?? '')!=='granted') return true;
    return surfside_kids_safety_append($family,'',$subject,'sms',$current,'revoked',array(
        'phone'=>$current['details']['phone'],'version'=>$current['details']['version'],'source'=>'phone_changed'),$marker);
}

/** On restriction creation, withdraw preexisting grants; removal never restores them. */
function surfside_kids_safety_revoke_grants($profile,$family,$child,$subject,$external,$marker,$firebase_hash=null) {
    if (!$external) {
        $pickup=surfside_kids_pickup_record($profile,$subject,$child);
        if (($pickup['state'] ?? '')==='granted') {
            $next=(int)$pickup['revision']+1;
            if ($next>2147483647 || !surfside_kids_family_insert(surfside_kids_family_table_names()['pickup_events'],array(
                'child_id'=>$child,'guardian_id'=>$subject,'revision'=>$next,'state'=>'revoked',
                'actor_user_id'=>$firebase_hash===null?(int)get_current_user_id():0,'recorded_at'=>gmdate('Y-m-d H:i:s'))+($firebase_hash===null?array():array('actor_firebase_hash'=>$firebase_hash)),$marker)) return false;
        }
    }
    foreach ($external ? array('external_pickup') : array('guardian_checkin','guardian_manage') as $kind) {
        $current=surfside_kids_safety_event($profile,$kind,$child,$subject);
        if (($current['state'] ?? '')==='granted' && !surfside_kids_safety_append($family,$child,$subject,$kind,$current,'revoked',array(),$marker,$firebase_hash)) return false;
    }
    return true;
}

function surfside_kids_safety_transition($profile,$action,$child,$subject,$raw) {
    $kind=surfside_kids_safety_kind($action);
    $current=surfside_kids_safety_event($profile,$kind,$child,$subject);
    $state=$current['state'] ?? '';
    if ($kind==='person') {
        if ($current!==null || count($profile['safety']['events']['person'][$child] ?? array())>=50) return null;
        $details=surfside_kids_safety_person_fields($raw);
        if ($details===null) return null;
        // Avoid obvious duplicate identities; do not infer identity by name.
        $names=array();
        foreach ($profile['guardians'] as $g) $names[]=$g['first_name'].' '.$g['last_name'];
        foreach ($profile['safety']['events']['person'][$child] ?? array() as $p) $names[]=$p['details']['name'];
        foreach ($names as $name) if (strcasecmp(trim($name),trim($details['name']))===0) return null;
        if ($action==='add_restricted_person') {
            $note=surfside_kids_care_text($raw['note'] ?? null,1500);
            if ($note===null || $note==='') return null;
        }
        return array('registered',$details);
    }
    if (in_array($kind,array('external_pickup','guardian_checkin','guardian_manage'),true)) {
        $next=$raw['state'] ?? null;
        if (!surfside_kids_pickup_state_valid($next) || ($next==='granted' && surfside_kids_safety_restricted($profile,$child,$subject))) return null;
        return array($next,array());
    }
    if ($kind==='sms') {
        $adult=surfside_kids_family_edit_row($profile,'guardians',$subject);
        $next=$raw['state'] ?? null;
        if (!$adult || !surfside_kids_pickup_state_valid($next)) return null;
        if ($next==='granted' && (($raw['attest'] ?? '')!=='1' || ($raw['phone'] ?? null)!==$adult['phone'] ||
            ($raw['version'] ?? null)!==surfside_kids_sms_version() || strlen(preg_replace('/\D/','',$adult['phone']))<7)) return null;
        return array($next,array('phone'=>$adult['phone'],'version'=>surfside_kids_sms_version(),'source'=>'staff_attestation'));
    }
    $note=surfside_kids_care_text($raw['note'] ?? null,1500);
    if ($note===null || $note==='') return null;
    if ($action==='restrict_pickup' && in_array($state,array('','removed'),true)) return array('active',array('note'=>$note));
    $details=$current['details'] ?? array();
    if ($action==='request_restriction_removal' && $state==='active') {
        $details['request']=$note; unset($details['decision']);
        return array('removal_requested',$details);
    }
    if ($state==='removal_requested' && in_array($action,array('approve_restriction_removal','decline_restriction_removal'),true)) {
        $details['decision']=$note;
        return array($action==='approve_restriction_removal'?'removed':'active',$details);
    }
    return null;
}

function surfside_kids_safety_manage($action,$family,$subject,$child,$revision,$raw) {
    if (!surfside_kids_family_access()) return 'family_denied';
    if (!in_array($action,surfside_kids_safety_actions(),true) || !surfside_kids_family_id_valid($family) ||
        !surfside_kids_family_id_valid($subject) || ($action==='sms_consent' ? $child!=='' : !surfside_kids_family_id_valid($child)) ||
        !is_string($revision) || !preg_match('/\A[0-9a-f]{64}\z/',$revision) || !is_array($raw)) return 'family_invalid';
    global $wpdb;
    $t=surfside_kids_family_table_names(); $old=$wpdb->suppress_errors(true); $transaction=false;
    try {
        $marker=bin2hex(random_bytes(16));
        if ($wpdb->query($wpdb->prepare('SET @surfside_kids_registration = %s',$marker))===false ||
            $wpdb->query('START TRANSACTION')===false) return 'family_failed';
        $transaction=true;
        $locked=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['families']} WHERE id=%s AND is_test=1 AND @surfside_kids_registration=%s FOR UPDATE",$family,$marker));
        if ($wpdb->last_error || $locked!==$family) return 'family_failed';
        $profile=surfside_kids_test_family_profile($family);
        if ($profile===null) return 'family_failed';
        if ($child!=='' && (!array_key_exists($child,$profile['care']) ||
            !surfside_kids_family_exclusive_member($t['family_children'],'child_id',$child,$family))) return 'family_shared';
        $guardian=in_array($subject,$profile['safety']['guardians'],true);
        $external=surfside_kids_safety_event($profile,'person',$child,$subject)!==null;
        if ($guardian && !surfside_kids_family_exclusive_member($t['family_guardians'],'guardian_id',$subject,$family)) return 'family_shared';
        $kind=surfside_kids_safety_kind($action);
        if ($kind==='person') {
            if ($external) return 'family_duplicate';
            if (surfside_kids_family_edit_row($profile,'guardians',$subject)!==null) return 'family_invalid';
        } elseif (($kind==='external_pickup' && !$external) ||
            (in_array($kind,array('guardian_checkin','guardian_manage','sms'),true) && !$guardian) ||
            ($kind==='restriction' && !$guardian && !$external)) return 'family_failed';
        $current=surfside_kids_safety_event($profile,$kind,$child,$subject);
        if (!hash_equals(surfside_kids_family_revision($current),$revision)) return 'family_stale';
        $transition=surfside_kids_safety_transition($profile,$action,$child,$subject,$raw);
        if ($transition===null) return 'family_invalid';
        list($state,$details)=$transition;
        if ($action==='restrict_pickup' && !surfside_kids_safety_revoke_grants($profile,$family,$child,$subject,$external,$marker)) return 'family_failed';
        if (!surfside_kids_safety_append($family,$child,$subject,$kind,$current,$state,$details,$marker)) return 'family_failed';
        // Register and explicitly grant/restrict the new identity atomically.
        if ($action==='add_authorized_person' &&
            !surfside_kids_safety_append($family,$child,$subject,'external_pickup',null,'granted',array(),$marker)) return 'family_failed';
        if ($action==='add_restricted_person' &&
            !surfside_kids_safety_append($family,$child,$subject,'restriction',null,'active',
                array('note'=>surfside_kids_care_text($raw['note'],1500)),$marker)) return 'family_failed';
        $audit=surfside_kids_family_audit_append($family,$action,$subject,$child,$marker);
        if ($audit===null || $wpdb->query('COMMIT')===false) return 'family_failed';
        $transaction=false;
        return surfside_kids_family_audit_confirm($family,$audit) ? 'family_saved' : 'family_failed';
    } finally {
        if ($transaction) $wpdb->query('ROLLBACK');
        $wpdb->query('SET @surfside_kids_registration = NULL');
        $wpdb->suppress_errors($old);
    }
}
