<?php
/** Development-only My Family API. No staff identity, matching or production data. */
if (!defined('ABSPATH')) { exit; }

function surfside_kids_parent_uid_hash($claims) {
    $uid=$claims['sub'] ?? null;
    if (!is_string($uid) || $uid==='' || strlen($uid)>128 || preg_match('/[\x00-\x1f\x7f]/',$uid)) return null;
    return hash('sha256',$uid);
}

function surfside_kids_parent_test_allowed($claims) {
    return surfside_kids_parent_preview_reason($claims)==='identity_allowed';
}

function surfside_kids_parent_error($code,$status) {
    $messages=array('unavailable'=>'My Family is not available yet.','auth'=>'Sign in to My Surfside again.',
        'denied'=>'My Family is not available for this account.','invalid'=>'Review the registration information.',
        'conflict'=>'This account already has a family.','stale'=>'Your family information changed. Refresh and try again.','failed'=>'My Family could not be loaded or saved.');
    return new WP_Error('kids_parent_'.$code,$messages[$code],array('status'=>$status));
}

function surfside_kids_parent_identity($request) {
    if (!is_ssl() || !surfside_kids_operational()) return surfside_kids_parent_error('unavailable',503);
    $header=$request->get_header('authorization');
    if (!is_string($header) || strlen($header)>8192 || !preg_match('/\ABearer ([A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+)\z/i',$header,$parts))
        return surfside_kids_parent_error('auth',401);
    // Reuse the existing project-pinned Firebase signature and expiry verifier.
    $claims=surfside_tools_verify_firebase_id_token($parts[1]);
    if (is_wp_error($claims) || !is_array($claims)) return surfside_kids_parent_error('auth',401);
    $reason=surfside_kids_parent_preview_reason($claims);
    surfside_kids_parent_diagnostic_context($request,$reason);
    if ($reason!=='identity_allowed') return surfside_kids_parent_error('denied',403);
    return $claims;
}

function surfside_kids_parent_account($hash) {
    global $wpdb;
    $t=surfside_kids_family_table_names();
    return $wpdb->get_row($wpdb->prepare("SELECT uid_hash,family_id,guardian_id,state FROM {$t['parent_accounts']} WHERE uid_hash=%s",$hash),ARRAY_A);
}

function surfside_kids_parent_groups() {
    global $wpdb;
    $t=surfside_kids_table_names();
    $rows=$wpdb->get_results("SELECT id,name,eligibility_guidance FROM {$t['groups']} WHERE enabled=1 ORDER BY sort_order,id LIMIT 101",ARRAY_A);
    if ($wpdb->last_error || !is_array($rows) || count($rows)>100) return null;
    return $rows;
}

/** Only newly registered, exclusive test-household data, and current explicit grants. */
function surfside_kids_parent_profile($hash) {
    global $wpdb;
    $t=surfside_kids_family_table_names();
    $account=surfside_kids_parent_account($hash);
    if ($wpdb->last_error) return surfside_kids_parent_error('failed',503);
    if (!$account) {
        $groups=surfside_kids_parent_groups();
        if ($groups===null) return surfside_kids_parent_error('failed',503);
        return array('status'=>'unregistered','groups'=>$groups,'relationships'=>surfside_kids_relationship_options());
    }
    if ($account['state']!=='active') return surfside_kids_parent_error('denied',403);
    // No family identifier is accepted from the client. Read through the active binding.
    $family=$wpdb->get_row($wpdb->prepare("SELECT f.id,f.name,g.id AS guardian_id,g.first_name,g.last_name,g.phone,g.email
        FROM {$t['parent_accounts']} a
        INNER JOIN {$t['families']} f ON f.id=a.family_id AND f.is_test=1
        INNER JOIN {$t['family_guardians']} m ON m.family_id=f.id AND m.guardian_id=a.guardian_id
        INNER JOIN {$t['guardians']} g ON g.id=m.guardian_id
        WHERE a.uid_hash=%s AND a.state='active'
        AND NOT EXISTS (SELECT 1 FROM {$t['family_guardians']} other WHERE other.guardian_id=g.id AND other.family_id<>f.id)",$hash),ARRAY_A);
    if ($wpdb->last_error || !$family) return surfside_kids_parent_error('denied',403);
    // Authorization, binding and child membership are checked in the same query.
    // No confidential notes, other adults' contact details or ungranted children.
    $children=$wpdb->get_results($wpdb->prepare("SELECT c.id,c.first_name,c.last_name,c.preferred_name,c.birth_date,c.grade,c.preferred_group_id,r.relationship,
        care.child_id AS care_child_id,care.allergy_status,care.allergies,care.medical_notes,care.care_instructions,
        care.emergency_name,care.emergency_phone,care.emergency_relationship
        FROM {$t['parent_accounts']} a
        INNER JOIN {$t['families']} f ON f.id=a.family_id AND f.is_test=1
        INNER JOIN {$t['family_guardians']} g ON g.family_id=f.id AND g.guardian_id=a.guardian_id
        INNER JOIN {$t['family_children']} m ON m.family_id=f.id
        INNER JOIN {$t['children']} c ON c.id=m.child_id
        INNER JOIN {$t['safety_events']} e ON e.family_id=f.id AND e.child_id=c.id AND e.subject_id=a.guardian_id AND e.kind='guardian_manage' AND e.state='granted'
        LEFT JOIN {$t['child_guardians']} r ON r.child_id=c.id AND r.guardian_id=a.guardian_id
        LEFT JOIN {$t['child_care']} care ON care.child_id=c.id
        WHERE a.uid_hash=%s AND a.state='active'
        AND NOT EXISTS (SELECT 1 FROM {$t['family_guardians']} og WHERE og.guardian_id=a.guardian_id AND og.family_id<>f.id)
        AND NOT EXISTS (SELECT 1 FROM {$t['family_children']} oc WHERE oc.child_id=c.id AND oc.family_id<>f.id)
        AND NOT EXISTS (SELECT 1 FROM {$t['safety_events']} n WHERE n.family_id=e.family_id AND n.child_id=e.child_id AND n.subject_id=e.subject_id AND n.kind=e.kind AND n.revision>e.revision)
        AND NOT EXISTS (SELECT 1 FROM {$t['safety_events']} x WHERE x.family_id=f.id AND x.child_id=c.id AND x.subject_id=a.guardian_id AND x.kind='restriction' AND x.state IN ('active','removal_requested')
            AND NOT EXISTS (SELECT 1 FROM {$t['safety_events']} y WHERE y.family_id=x.family_id AND y.child_id=x.child_id AND y.subject_id=x.subject_id AND y.kind=x.kind AND y.revision>x.revision))
        ORDER BY c.last_name,c.first_name,c.id LIMIT 101",$hash),ARRAY_A);
    if ($wpdb->last_error || !is_array($children) || count($children)>100) return surfside_kids_parent_error('failed',503);
    $groups=surfside_kids_parent_groups();
    if ($groups===null) return surfside_kids_parent_error('failed',503);
    $care_keys=array_flip(array('allergy_status','allergies','medical_notes','care_instructions','emergency_name','emergency_phone','emergency_relationship'));
    foreach ($children as &$child) {
        $care=($child['care_child_id'] ?? null)!==null ? array_intersect_key($child,$care_keys) : null;
        $child=array_diff_key($child,$care_keys,array('care_child_id'=>true));
        $child['revision']=surfside_kids_family_revision($child);
        $child['care']=$care;
        $child['care_revision']=surfside_kids_family_revision($care);
    }
    unset($child);
    $contact=array('first_name'=>$family['first_name'],'last_name'=>$family['last_name'],'phone'=>$family['phone'],'email'=>$family['email']);
    // Re-check the binding after the scoped reads; no stale link can be reused.
    $current=surfside_kids_parent_account($hash);
    if ($wpdb->last_error || $current!==$account) return surfside_kids_parent_error('denied',403);
    return array('status'=>'registered','family'=>array('id'=>$family['id'],'name'=>$family['name']),
        'contact'=>$contact,'contact_revision'=>surfside_kids_family_revision($contact),
        'children'=>$children,'groups'=>$groups,'relationships'=>surfside_kids_relationship_options());
}

function surfside_kids_parent_registration_fields($raw) {
    if (!is_array($raw) || ($raw['confirm_test_data'] ?? false)!==true || ($raw['confirm_authority'] ?? false)!==true) return null;
    $data=surfside_kids_family_registration_fields($raw);
    if ($data===null) return null;
    // Authority is explicitly attested, never inferred from a name/phone match.
    foreach ($data['children'] as $child) {
        if (!in_array($child['relationship'],array('Mother','Father','Legal guardian'),true)) return null;
    }
    return $data;
}

function surfside_kids_parent_register($hash,$raw) {
    global $wpdb;
    $t=surfside_kids_family_table_names();
    $data=surfside_kids_parent_registration_fields($raw);
    if ($data===null) return surfside_kids_parent_error('invalid',400);
    $old=$wpdb->suppress_errors(true); $transaction=false;
    try {
        $existing=surfside_kids_parent_account($hash);
        if ($wpdb->last_error) return surfside_kids_parent_error('failed',503);
        if ($existing) return $existing['state']==='active' ? surfside_kids_parent_error('conflict',409) : surfside_kids_parent_error('denied',403);
        $groups=surfside_kids_parent_groups();
        if ($groups===null) return surfside_kids_parent_error('failed',503);
        $allowed=array_map('intval',array_column($groups,'id'));
        foreach ($data['children'] as $child)
            if ($child['preferred_group_id']!==null && !in_array($child['preferred_group_id'],$allowed,true)) return surfside_kids_parent_error('invalid',400);
        $marker=bin2hex(random_bytes(16)); $family=bin2hex(random_bytes(16)); $guardian=bin2hex(random_bytes(16));
        $now=gmdate('Y-m-d H:i:s'); $times=array('created_at'=>$now,'updated_at'=>$now);
        if ($wpdb->query($wpdb->prepare('SET @surfside_kids_registration = %s',$marker))===false ||
            $wpdb->query('START TRANSACTION')===false) return surfside_kids_parent_error('failed',503);
        $transaction=true;
        // Reserve UID first; the unique primary key serializes concurrent registrations.
        if (!surfside_kids_family_insert($t['parent_accounts'],array('uid_hash'=>$hash,'family_id'=>$family,'guardian_id'=>$guardian,'state'=>'active','created_at'=>$now),$marker))
            return surfside_kids_parent_error('conflict',409);
        if (!surfside_kids_family_insert($t['families'],array('id'=>$family,'name'=>$data['name'],'is_test'=>1,'created_by_user_id'=>null)+$times,$marker) ||
            !surfside_kids_family_insert($t['guardians'],array('id'=>$guardian)+$data['guardian']+$times,$marker) ||
            !surfside_kids_family_insert($t['family_guardians'],array('family_id'=>$family,'guardian_id'=>$guardian,'created_at'=>$now),$marker))
            return surfside_kids_parent_error('failed',503);
        $actor=array('actor_user_id'=>0,'actor_firebase_hash'=>$hash,'recorded_at'=>$now);
        foreach ($data['children'] as $child) {
            $cid=bin2hex(random_bytes(16)); $relationship=$child['relationship']; unset($child['relationship']);
            if (!surfside_kids_family_insert($t['children'],array('id'=>$cid)+$child+$times,$marker) ||
                !surfside_kids_family_insert($t['family_children'],array('family_id'=>$family,'child_id'=>$cid,'created_at'=>$now),$marker) ||
                !surfside_kids_family_insert($t['child_guardians'],array('child_id'=>$cid,'guardian_id'=>$guardian,'relationship'=>$relationship)+$times,$marker))
                return surfside_kids_parent_error('failed',503);
            // Explicit initial grants apply ONLY to the newly created child/parent.
            foreach (array('guardian_manage','guardian_checkin') as $kind)
                if (!surfside_kids_family_insert($t['safety_events'],array('family_id'=>$family,'child_id'=>$cid,'subject_id'=>$guardian,'kind'=>$kind,'revision'=>1,'state'=>'granted','details'=>'[]')+$actor,$marker))
                    return surfside_kids_parent_error('failed',503);
            if (!surfside_kids_family_insert($t['pickup_events'],array('child_id'=>$cid,'guardian_id'=>$guardian,'revision'=>1,'state'=>'granted')+$actor,$marker))
                return surfside_kids_parent_error('failed',503);
        }
        $audit=bin2hex(random_bytes(16));
        if (!surfside_kids_family_insert($t['family_audit'],array('id'=>$audit,'family_id'=>$family,'action'=>'parent_test_registration','subject_id'=>$guardian,'child_id'=>'')+$actor,$marker) ||
            $wpdb->query('COMMIT')===false) return surfside_kids_parent_error('failed',503);
        $transaction=false;
        $saved=surfside_kids_parent_account($hash);
        if ($wpdb->last_error || ($saved['family_id'] ?? null)!==$family || !surfside_kids_family_audit_confirm($family,$audit))
            return surfside_kids_parent_error('failed',503);
        return surfside_kids_parent_profile($hash);
    } finally {
        if ($transaction) $wpdb->query('ROLLBACK');
        $wpdb->query('SET @surfside_kids_registration = NULL');
        $wpdb->suppress_errors($old);
    }
}

function surfside_kids_parent_route($request) {
    $claims=surfside_kids_parent_identity($request);
    if (is_wp_error($claims)) return $claims;
    $hash=surfside_kids_parent_uid_hash($claims);
    if ($request->get_method()==='GET') return rest_ensure_response(surfside_kids_parent_profile($hash));
    if (strlen($request->get_body())>32768) return surfside_kids_parent_error('invalid',400);
    if ($request->get_method()==='PATCH') return rest_ensure_response(surfside_kids_parent_update($hash,$request->get_json_params()));
    if ($request->get_method()!=='POST') return surfside_kids_parent_error('invalid',400);
    return rest_ensure_response(surfside_kids_parent_register($hash,$request->get_json_params()));
}

add_action('rest_api_init',function(){
    register_rest_route('surfside/v1','/kids-family',array(
        'methods'=>array('GET','POST','PATCH'),'permission_callback'=>function($request){
            $claims=surfside_kids_parent_identity($request);
            return is_wp_error($claims)?$claims:true;
        },'callback'=>'surfside_kids_parent_route'));
});
add_filter('rest_post_dispatch',function($response,$server,$request){
    if (in_array($request->get_route(),array('/surfside/v1/kids-family','/surfside/v1/kids-family/safety','/surfside/v1/kids-family/invitation','/surfside/v1/kids-family/phone/request','/surfside/v1/kids-family/phone/check','/surfside/v1/kids-family/members','/surfside/v1/kids-family/checkin','/surfside/v1/kids-family/checkin/complete'),true)) {
        $response->header('Cache-Control','private, no-store, max-age=0');
        $response->header('Pragma','no-cache');
        $response->header('Vary','Authorization',false);
    }
    surfside_kids_parent_diagnostic_finish($response,$request);
    return $response;
},10,3);
