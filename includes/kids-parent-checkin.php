<?php
/** Parent check-in preparation only. No attendance, claim or print writes. */
if (!defined('ABSPATH')) { exit; }

/** Read the minimum check-in projection, independent of profile-management grants.
 * Authorization is part of the child query; do not expose care or pickup records.
 */
function surfside_kids_parent_checkin_options($hash) {
    global $wpdb;
    $t=surfside_kids_table_names();
    $account=surfside_kids_parent_account($hash);
    if ($wpdb->last_error || !$account || $account['state']!=='active') return surfside_kids_parent_error('denied',403);
    // Even a household with zero eligible children must have a valid test binding.
    $family=$wpdb->get_row($wpdb->prepare("SELECT f.id,g.id AS guardian_id
        FROM {$t['parent_accounts']} a
        INNER JOIN {$t['families']} f ON f.id=a.family_id AND f.is_test=1
        INNER JOIN {$t['family_guardians']} m ON m.family_id=f.id AND m.guardian_id=a.guardian_id
        INNER JOIN {$t['guardians']} g ON g.id=m.guardian_id
        WHERE a.uid_hash=%s AND a.state='active'
        AND NOT EXISTS (SELECT 1 FROM {$t['family_guardians']} other WHERE other.guardian_id=g.id AND other.family_id<>f.id)",$hash),ARRAY_A);
    if ($wpdb->last_error || !$family || $family['id']!==$account['family_id'] || $family['guardian_id']!==$account['guardian_id'])
        return surfside_kids_parent_error('denied',403);
    $children=$wpdb->get_results($wpdb->prepare("SELECT c.id,c.first_name,c.last_name,c.preferred_name,c.preferred_group_id
        FROM {$t['parent_accounts']} a
        INNER JOIN {$t['families']} f ON f.id=a.family_id AND f.is_test=1
        INNER JOIN {$t['family_guardians']} g ON g.family_id=f.id AND g.guardian_id=a.guardian_id
        INNER JOIN {$t['family_children']} m ON m.family_id=f.id
        INNER JOIN {$t['children']} c ON c.id=m.child_id
        INNER JOIN {$t['safety_events']} e ON e.family_id=f.id AND e.child_id=c.id AND e.subject_id=a.guardian_id AND e.kind='guardian_checkin' AND e.state='granted'
        WHERE a.uid_hash=%s AND a.state='active'
        AND NOT EXISTS (SELECT 1 FROM {$t['family_guardians']} og WHERE og.guardian_id=a.guardian_id AND og.family_id<>f.id)
        AND NOT EXISTS (SELECT 1 FROM {$t['family_children']} oc WHERE oc.child_id=c.id AND oc.family_id<>f.id)
        AND NOT EXISTS (SELECT 1 FROM {$t['safety_events']} n WHERE n.family_id=e.family_id AND n.child_id=e.child_id AND n.subject_id=e.subject_id AND n.kind=e.kind AND n.revision>e.revision)
        AND NOT EXISTS (SELECT 1 FROM {$t['safety_events']} x WHERE x.family_id=f.id AND x.child_id=c.id AND x.subject_id=a.guardian_id AND x.kind='restriction' AND x.state IN ('active','removal_requested')
            AND NOT EXISTS (SELECT 1 FROM {$t['safety_events']} y WHERE y.family_id=x.family_id AND y.child_id=x.child_id AND y.subject_id=x.subject_id AND y.kind=x.kind AND y.revision>x.revision))
        ORDER BY c.last_name,c.first_name,c.id LIMIT 101",$hash),ARRAY_A);
    if ($wpdb->last_error || !is_array($children) || count($children)>100) return surfside_kids_parent_error('failed',503);
    $groups=$wpdb->get_results("SELECT id,name,eligibility_guidance,requires_label,requires_guardian_pickup FROM {$t['groups']} WHERE enabled=1 ORDER BY sort_order,id LIMIT 101",ARRAY_A);
    if ($wpdb->last_error || !is_array($groups) || count($groups)>100) return surfside_kids_parent_error('failed',503);
    $group_map=array();
    foreach ($groups as $group) {
        $id=(string)$group['id'];
        $group_map[$id]=array('id'=>$id,'name'=>$group['name'],'eligibility_guidance'=>$group['eligibility_guidance'],
            'requires_label'=>(int)$group['requires_label']===1,'requires_guardian_pickup'=>(int)$group['requires_guardian_pickup']===1);
    }
    $now=gmdate('Y-m-d H:i:s');
    $until=gmdate('Y-m-d H:i:s',time()+7*86400);
    $rows=$wpdb->get_results($wpdb->prepare("SELECT id,name,starts_at,opens_at,closes_at,group_ids,state FROM {$t['sessions']}
        WHERE closes_at>%s AND starts_at<=%s AND state IN ('scheduled','open')
        ORDER BY starts_at,id LIMIT 101",$now,$until),ARRAY_A);
    if ($wpdb->last_error || !is_array($rows) || count($rows)>100) return surfside_kids_parent_error('failed',503);
    $sessions=array();
    foreach ($rows as $row) {
        $status=surfside_kids_session_status($row,$now);
        if (!in_array($status,array('scheduled','open'),true)) continue;
        $ids=json_decode($row['group_ids'],true);
        if (!is_array($ids) || count($ids)>100) return surfside_kids_parent_error('failed',503);
        $available=array();
        foreach ($ids as $id) {
            if (!is_int($id) || $id<1) return surfside_kids_parent_error('failed',503);
            if (isset($group_map[$id])) $available[]=(string)$id;
        }
        if (!$available) continue;
        $sessions[]=array('id'=>$row['id'],'name'=>$row['name'],'starts_at'=>str_replace(' ','T',$row['starts_at']).'Z',
            'opens_at'=>str_replace(' ','T',$row['opens_at']).'Z','closes_at'=>str_replace(' ','T',$row['closes_at']).'Z',
            'status'=>$status,'group_ids'=>$available);
    }
    // Already recorded attendance is not a new selection. Scope the read to
    // the currently authorized children, test family and returned sessions.
    $session_ids=array_column($sessions,'id'); $child_ids=array_column($children,'id');
    $recorded=array();
    if ($session_ids && $child_ids) {
        $s_place=implode(',',array_fill(0,count($session_ids),'%s'));
        $c_place=implode(',',array_fill(0,count($child_ids),'%s'));
        $args=array_merge(array($account['family_id']),$session_ids,$child_ids);
        $attendance=$wpdb->get_results($wpdb->prepare("SELECT session_id,child_id FROM {$t['attendance']}
            WHERE family_id=%s AND is_test=1 AND session_id IN ($s_place) AND child_id IN ($c_place) LIMIT 10001",...$args),ARRAY_A);
        if ($wpdb->last_error || !is_array($attendance) || count($attendance)>10000) return surfside_kids_parent_error('failed',503);
        foreach ($attendance as $row) $recorded[$row['session_id']][]=$row['child_id'];
    }
    foreach ($sessions as &$session) $session['recorded_child_ids']=$recorded[$session['id']] ?? array();
    unset($session);
    // Do not reveal family IDs, codes, existing guardian identities or care.
    $projection=array();
    foreach ($children as $child) $projection[]=array('id'=>$child['id'],'first_name'=>$child['first_name'],'last_name'=>$child['last_name'],
        'preferred_name'=>$child['preferred_name'],'preferred_group_id'=>$child['preferred_group_id']===null?null:(string)$child['preferred_group_id']);
    $current=surfside_kids_parent_account($hash);
    if ($wpdb->last_error || $current!==$account) return surfside_kids_parent_error('denied',403);
    return array('children'=>$projection,'groups'=>array_values($group_map),'sessions'=>$sessions);
}

/** A preparation is an ephemeral validated selection, not a reservation or credential.
 * The actual station completion must independently authorize every selected child.
 */
function surfside_kids_parent_checkin_prepare($hash,$raw) {
    if (!is_array($raw) || !surfside_kids_family_id_valid($raw['session_id'] ?? null) ||
        !is_bool($raw['print_guardian_tag'] ?? null)) return surfside_kids_parent_error('invalid',400);
    $selected=surfside_kids_attendance_selection($raw['children'] ?? null);
    if ($selected===null) return surfside_kids_parent_error('invalid',400);
    $options=surfside_kids_parent_checkin_options($hash);
    if (is_wp_error($options)) return $options;
    $session=surfside_kids_family_edit_row($options,'sessions',$raw['session_id']);
    if (!$session) return surfside_kids_parent_error('stale',409);
    $allowed=array_fill_keys(array_column($options['children'],'id'),true);
    $groups=array_column($options['groups'],null,'id');
    $children=array(); $requires_pickup=false;
    foreach ($selected as $id=>$group) {
        if (!isset($allowed[$id])) return surfside_kids_parent_error('denied',403);
        if (!in_array((string)$group,$session['group_ids'],true) || !isset($groups[$group])) return surfside_kids_parent_error('invalid',400);
        if (in_array($id,$session['recorded_child_ids'],true)) return surfside_kids_parent_error('stale',409);
        $requires_pickup=$requires_pickup || $groups[$group]['requires_guardian_pickup'];
        $children[]=array('child_id'=>$id,'group_id'=>(string)$group);
    }
    return array('status'=>'prepared','session_id'=>$session['id'],'expires_at'=>$session['closes_at'],
        'children'=>$children,'print_guardian_tag'=>$requires_pickup && $raw['print_guardian_tag']);
}

function surfside_kids_parent_checkin_route($request) {
    $claims=surfside_kids_parent_identity($request);
    if (is_wp_error($claims)) return $claims;
    $hash=surfside_kids_parent_uid_hash($claims);
    if ($request->get_method()==='GET') return rest_ensure_response(surfside_kids_parent_checkin_options($hash));
    if ($request->get_method()!=='POST' || strlen($request->get_body())>8192) return surfside_kids_parent_error('invalid',400);
    return rest_ensure_response(surfside_kids_parent_checkin_prepare($hash,$request->get_json_params()));
}
add_action('rest_api_init',function(){
    register_rest_route('surfside/v1','/kids-family/checkin',array(
        'methods'=>array('GET','POST'),'permission_callback'=>function($request){
            $claims=surfside_kids_parent_identity($request);
            return is_wp_error($claims)?$claims:true;
        },'callback'=>'surfside_kids_parent_checkin_route'));
});
