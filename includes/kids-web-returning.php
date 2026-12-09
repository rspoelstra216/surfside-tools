<?php
/** Test-only returning-family confirmation. No profile access or attendance authority. */
if (!defined('ABSPATH')) { exit; }

function surfside_kids_web_returning_key($cookie) {
    return 'surfside_kids_web_returning_'.hash_hmac('sha256',$cookie,wp_salt('auth'));
}

function surfside_kids_web_returning_phone_hash($phone) {
    return hash_hmac('sha256','surfside-kids-web-returning-phone|'.$phone,wp_salt('auth'));
}

/** A bounded lookup result, scoped to this station cookie, not a grant. */
function surfside_kids_web_returning_begin($cookie,$phone,$ids,$expires,$now) {
    if ($expires<=$now || !is_array($ids) || count($ids)>2) return false;
    $family=count($ids)===1 && surfside_kids_family_id_valid($ids[0]) ? $ids[0] : null;
    $key=surfside_kids_web_returning_key($cookie);
    $state=array('family'=>$family,'phone_hash'=>surfside_kids_web_returning_phone_hash($phone),
        'expires'=>$expires);
    // WordPress returns false for unchanged transient values. A repeated
    // lookup of the same phone within the same station session is valid.
    if (get_transient($key)===$state) return true;
    return set_transient($key,$state,$expires-$now) || get_transient($key)===$state;
}

function surfside_kids_web_returning_state($cookie,$now) {
    $state=get_transient(surfside_kids_web_returning_key($cookie));
    if (!is_array($state) || !is_int($state['expires'] ?? null) || $state['expires']<=$now ||
        !is_string($state['phone_hash'] ?? null)) return null;
    return $state;
}

function surfside_kids_web_returning_fields($raw) {
    $fields=array();
    foreach (array('guardian_first','guardian_last','child_first','child_last') as $key) {
        $value=surfside_kids_family_text($raw[$key] ?? null,100,true);
        if ($value===null) return null;
        $fields[$key]=$value;
    }
    $birth=$raw['child_birth'] ?? null;
    if (!is_string($birth) || !preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/',$birth,$parts) ||
        !checkdate((int)$parts[2],(int)$parts[3],(int)$parts[1]) || $birth<'1900-01-01' ||
        $birth>gmdate('Y-m-d')) return null;
    $fields['child_birth']=$birth;
    return $fields;
}

/** Only confirm the exact submitted child, never disclose a sibling roster.
 * A knowledge match is not proof of legal guardianship. Existing explicit
 * check-in grants and restrictions must also pass. No grant is minted here.
 */
function surfside_kids_web_returning_match($state,$fields) {
    $family=$state['family'] ?? null;
    if (!surfside_kids_family_id_valid($family)) return false;
    global $wpdb;
    $t=surfside_kids_family_table_names();
    $rows=$wpdb->get_results($wpdb->prepare("SELECT g.phone
        FROM {$t['families']} f
        INNER JOIN {$t['family_guardians']} fg ON fg.family_id=f.id
        INNER JOIN {$t['guardians']} g ON g.id=fg.guardian_id
        INNER JOIN {$t['family_children']} fc ON fc.family_id=f.id
        INNER JOIN {$t['children']} c ON c.id=fc.child_id
        INNER JOIN {$t['safety_events']} e ON e.family_id=f.id AND e.child_id=c.id
            AND e.subject_id=g.id AND e.kind='guardian_checkin' AND e.state='granted'
        WHERE f.id=%s AND f.is_test=1 AND g.first_name=%s AND g.last_name=%s
            AND (c.first_name=%s OR (c.preferred_name<>'' AND c.preferred_name=%s))
            AND c.last_name=%s AND c.birth_date=%s
            AND NOT EXISTS (SELECT 1 FROM {$t['family_guardians']} og WHERE og.guardian_id=g.id AND og.family_id<>f.id)
            AND NOT EXISTS (SELECT 1 FROM {$t['family_children']} oc WHERE oc.child_id=c.id AND oc.family_id<>f.id)
            AND NOT EXISTS (SELECT 1 FROM {$t['safety_events']} n WHERE n.family_id=e.family_id AND n.child_id=e.child_id AND n.subject_id=e.subject_id AND n.kind=e.kind AND n.revision>e.revision)
            AND NOT EXISTS (SELECT 1 FROM {$t['safety_events']} x WHERE x.family_id=f.id AND x.child_id=c.id AND x.subject_id=g.id
                AND x.kind='restriction' AND x.state IN ('active','removal_requested')
                AND NOT EXISTS (SELECT 1 FROM {$t['safety_events']} y WHERE y.family_id=x.family_id AND y.child_id=x.child_id AND y.subject_id=x.subject_id AND y.kind=x.kind AND y.revision>x.revision))
        LIMIT 3",$family,$fields['guardian_first'],$fields['guardian_last'],$fields['child_first'],$fields['child_first'],$fields['child_last'],$fields['child_birth']),ARRAY_A);
    if ($wpdb->last_error || !is_array($rows)) return null;
    $count=0;
    foreach ($rows as $row) {
        $phone=surfside_kids_web_phone_normalize($row['phone'] ?? null);
        if ($phone!==null && hash_equals($state['phone_hash'],surfside_kids_web_returning_phone_hash($phone))) $count++;
    }
    return count($rows)<3 && $count===1;
}

function surfside_kids_web_returning_submit($cookie,$raw,$origin,$fetch_site,$now=null) {
    $now=$now ?? time();
    if (!surfside_kids_web_qr_enabled() ||
        !in_array($origin,array('https://surfsidefellowship.org','','null'),true) ||
        !in_array($fetch_site,array('','same-origin'),true)) return array('status'=>403);
    $context=surfside_kids_web_context($cookie,$now);
    if (!$context) return array('status'=>401);
    if (!is_array($raw) || !is_string($raw['surfside_kids_web_csrf'] ?? null) ||
        !hash_equals(surfside_kids_web_phone_csrf($cookie),$raw['surfside_kids_web_csrf'])) return array('status'=>403);
    $state=surfside_kids_web_returning_state($cookie,$now);
    if (!$state) return array('status'=>409);
    if (!surfside_kids_web_phone_rate_limit($cookie,$context['expires_at'],$now)) return array('status'=>429);
    $fields=surfside_kids_web_returning_fields($raw);
    if ($fields===null) return array('status'=>400);
    $match=surfside_kids_web_returning_match($state,$fields);
    if ($match===null) return array('status'=>503);
    // The only success information is confirmation of details already supplied.
    // No child identifier, stored name, birth date, care, pickup or other data.
    return array('status'=>200,'confirmed'=>$match);
}
