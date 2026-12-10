<?php
/** Test-only guardian claim display. A claim is a lookup aid, never release authorization. */
if (!defined('ABSPATH')) { exit; }

function surfside_kids_guardian_claim_tag($family,$session,$code,$name,$starts,$expires) {
    if (!surfside_kids_family_id_valid($family) || !surfside_kids_family_id_valid($session) ||
        !is_string($code) || !preg_match('/\A[23456789ABCDEFGHJKLMNPQRSTUVWXYZ]{6}\z/',$code) ||
        !is_string($name) || $name==='' || !is_string($starts) || !is_string($expires)) return null;
    // The QR contains no family or child identifier; the session and printed
    // code locate the claim, and the MAC authenticates its scope. Staff must
    // independently verify pickup authorization and restrictions.
    $sig=hash_hmac('sha256','surfside-kids-guardian-claim-v1|'.$family.'|'.$session.'|'.$code,wp_salt('auth'));
    return array('session_id'=>$session,'session_name'=>$name,
        'starts_at'=>str_replace(' ','T',$starts).'Z','expires_at'=>str_replace(' ','T',$expires).'Z',
        'security_code'=>$code,'qr_token'=>'skc1.'.$session.'.'.$code.'.'.$sig);
}

/** Recover tags only for the guardian who recorded an eligible, outstanding
 * check-in. Do not depend on the check-in opening window (pickup is later).
 * The 24-hour display limit is not automatic checkout or release.
 */
function surfside_kids_parent_guardian_claims($hash,$now=null) {
    $now=$now ?? time();
    global $wpdb;
    $t=surfside_kids_table_names();
    $account=surfside_kids_parent_account($hash);
    if ($wpdb->last_error || !$account || $account['state']!=='active') return surfside_kids_parent_error('denied',403);
    $rows=$wpdb->get_results($wpdb->prepare("SELECT DISTINCT s.id AS session_id,s.name AS session_name,s.starts_at,
        a.family_id,a.checked_in_at,c.security_code
        FROM {$t['parent_accounts']} p
        INNER JOIN {$t['families']} f ON f.id=p.family_id AND f.is_test=1
        INNER JOIN {$t['family_guardians']} g ON g.family_id=f.id AND g.guardian_id=p.guardian_id
        INNER JOIN {$t['guardians']} adult ON adult.id=g.guardian_id
        INNER JOIN {$t['attendance']} a ON a.family_id=f.id AND a.guardian_id=p.guardian_id
        INNER JOIN {$t['family_children']} m ON m.family_id=f.id AND m.child_id=a.child_id
        INNER JOIN {$t['children']} child ON child.id=m.child_id
        INNER JOIN {$t['sessions']} s ON s.id=a.session_id
        INNER JOIN {$t['session_claims']} c ON c.session_id=s.id AND c.family_id=f.id AND c.is_test=1
        INNER JOIN {$t['safety_events']} e ON e.family_id=f.id AND e.child_id=a.child_id AND e.subject_id=p.guardian_id AND e.kind='guardian_checkin' AND e.state='granted'
        WHERE p.uid_hash=%s AND p.state='active' AND a.is_test=1 AND a.state='checked_in'
        AND a.station_id IS NOT NULL AND a.requires_guardian_pickup=1 AND a.checked_in_at>%s AND a.checked_in_at<=%s
        AND NOT EXISTS (SELECT 1 FROM {$t['family_guardians']} og WHERE og.guardian_id=p.guardian_id AND og.family_id<>f.id)
        AND NOT EXISTS (SELECT 1 FROM {$t['family_children']} oc WHERE oc.child_id=a.child_id AND oc.family_id<>f.id)
        AND NOT EXISTS (SELECT 1 FROM {$t['safety_events']} n WHERE n.family_id=e.family_id AND n.child_id=e.child_id AND n.subject_id=e.subject_id AND n.kind=e.kind AND n.revision>e.revision)
        AND NOT EXISTS (SELECT 1 FROM {$t['safety_events']} x WHERE x.family_id=f.id AND x.subject_id=p.guardian_id AND x.kind='restriction' AND x.state IN ('active','removal_requested')
            AND NOT EXISTS (SELECT 1 FROM {$t['safety_events']} y WHERE y.family_id=x.family_id AND y.child_id=x.child_id AND y.subject_id=x.subject_id AND y.kind=x.kind AND y.revision>x.revision))
        ORDER BY a.checked_in_at DESC LIMIT 101",$hash,gmdate('Y-m-d H:i:s',$now-86400),gmdate('Y-m-d H:i:s',$now)),ARRAY_A);
    if ($wpdb->last_error || !is_array($rows) || count($rows)>100) return surfside_kids_parent_error('failed',503);
    $tags=array();
    foreach ($rows as $row) {
        if ($row['family_id']!==$account['family_id']) return surfside_kids_parent_error('denied',403);
        if (isset($tags[$row['session_id']])) continue;
        $checked=strtotime($row['checked_in_at'].' UTC');
        if ($checked===false || $checked>$now || $checked+86400<=$now) continue;
        $tag=surfside_kids_guardian_claim_tag($row['family_id'],$row['session_id'],$row['security_code'],$row['session_name'],
            $row['starts_at'],gmdate('Y-m-d H:i:s',$checked+86400));
        if (!$tag) return surfside_kids_parent_error('failed',503);
        $tags[$row['session_id']]=$tag;
    }
    $current=surfside_kids_parent_account($hash);
    if ($wpdb->last_error || $current!==$account) return surfside_kids_parent_error('denied',403);
    return array('claims'=>array_values($tags));
}

function surfside_kids_guardian_claims_route($request) {
    $claims=surfside_kids_parent_identity($request);
    if (is_wp_error($claims)) return $claims;
    $result=surfside_kids_parent_guardian_claims(surfside_kids_parent_uid_hash($claims));
    if (is_wp_error($result)) return $result;
    $response=rest_ensure_response($result);
    $response->header('Cache-Control','private, no-store, max-age=0');
    return $response;
}
add_action('rest_api_init',function(){
    register_rest_route('surfside/v1','/kids-family/checkin/claims',array('methods'=>'GET',
        'permission_callback'=>function($request){
            $claims=surfside_kids_parent_identity($request);
            return is_wp_error($claims)?$claims:true;
        },'callback'=>'surfside_kids_guardian_claims_route'));
});
