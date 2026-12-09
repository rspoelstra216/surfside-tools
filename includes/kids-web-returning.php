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
    // Only an unmatched lookup can start registration. Keep the normalized
    // phone in this short-lived server-side state so guests never retype it.
    if (count($ids)===0) $state['guest_phone']=$phone;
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
    $last=surfside_kids_family_text($raw['guardian_last'] ?? null,100,true);
    return $last===null ? null : array('guardian_last'=>$last);
}

/** Confirm one unambiguous guardian with at least one eligible child.
 * Match the guardian's surname or a child's surname in that household. Resolve identity
 * ambiguity BEFORE checking child permissions; never select a guardian merely
 * because one of two people sharing the details has a grant. This preview
 * returns a boolean and optionally an internal guardian context; no authority.
 */
function surfside_kids_web_returning_match($state,$fields,&$guardian=null) {
    $guardian=null;
    $family=$state['family'] ?? null;
    if (!surfside_kids_family_id_valid($family)) return false;
    global $wpdb;
    $t=surfside_kids_family_table_names();
    $rows=$wpdb->get_results($wpdb->prepare("SELECT g.id,g.phone
        FROM {$t['families']} f
        INNER JOIN {$t['family_guardians']} fg ON fg.family_id=f.id
        INNER JOIN {$t['guardians']} g ON g.id=fg.guardian_id
        WHERE f.id=%s AND f.is_test=1 AND (g.last_name=%s OR EXISTS (
            SELECT 1 FROM {$t['family_children']} fm INNER JOIN {$t['children']} child ON child.id=fm.child_id
            WHERE fm.family_id=f.id AND child.last_name=%s))
        ORDER BY g.id LIMIT 101",$family,$fields['guardian_last'],$fields['guardian_last']),ARRAY_A);
    if ($wpdb->last_error || !is_array($rows) || count($rows)>100) return null;
    $matched=array();
    foreach ($rows as $row) {
        $phone=surfside_kids_web_phone_normalize($row['phone'] ?? null);
        if ($phone!==null && hash_equals($state['phone_hash'],surfside_kids_web_returning_phone_hash($phone))) {
            if (!surfside_kids_family_id_valid($row['id'] ?? null)) return null;
            $matched[]=$row['id'];
        }
    }
    if (count($matched)!==1) return false;
    // Recheck the exact matched guardian and current contact when evaluating
    // eligibility. Multiple eligible siblings are normal, not ambiguity.
    $clean="REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(g.phone,' ',''),'(',''),')',''),'.',''),'-','')";
    $phone=null;
    foreach ($rows as $row) if ($row['id']===$matched[0]) $phone=surfside_kids_web_phone_normalize($row['phone']);
    $eligible=$wpdb->get_results($wpdb->prepare("SELECT c.id
        FROM {$t['families']} f
        INNER JOIN {$t['family_guardians']} fg ON fg.family_id=f.id
        INNER JOIN {$t['guardians']} g ON g.id=fg.guardian_id
        INNER JOIN {$t['family_children']} fc ON fc.family_id=f.id
        INNER JOIN {$t['children']} c ON c.id=fc.child_id
        INNER JOIN {$t['safety_events']} e ON e.family_id=f.id AND e.child_id=c.id
            AND e.subject_id=g.id AND e.kind='guardian_checkin' AND e.state='granted'
        WHERE f.id=%s AND f.is_test=1 AND g.id=%s AND (g.last_name=%s OR c.last_name=%s)
            AND $clean IN (%s,%s,%s)
            AND NOT EXISTS (SELECT 1 FROM {$t['family_guardians']} og WHERE og.guardian_id=g.id AND og.family_id<>f.id)
            AND NOT EXISTS (SELECT 1 FROM {$t['family_children']} oc WHERE oc.child_id=c.id AND oc.family_id<>f.id)
            AND NOT EXISTS (SELECT 1 FROM {$t['safety_events']} n WHERE n.family_id=e.family_id AND n.child_id=e.child_id AND n.subject_id=e.subject_id AND n.kind=e.kind AND n.revision>e.revision)
            AND NOT EXISTS (SELECT 1 FROM {$t['safety_events']} x WHERE x.family_id=f.id AND x.child_id=c.id AND x.subject_id=g.id
                AND x.kind='restriction' AND x.state IN ('active','removal_requested')
                AND NOT EXISTS (SELECT 1 FROM {$t['safety_events']} y WHERE y.family_id=x.family_id AND y.child_id=x.child_id AND y.subject_id=x.subject_id AND y.kind=x.kind AND y.revision>x.revision))
        LIMIT 1",$family,$matched[0],$fields['guardian_last'],$fields['guardian_last'],$phone,'1'.$phone,'+1'.$phone),ARRAY_A);
    if ($wpdb->last_error || !is_array($eligible)) return null;
    if (count($eligible)!==1) return false;
    $guardian=array('id'=>$matched[0],'phone'=>$phone);
    return true;
}

function surfside_kids_web_returning_submit($cookie,$raw,$origin,$fetch_site,$now=null,$selection_preview=false) {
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
    $match=surfside_kids_web_returning_match($state,$fields,$guardian);
    if ($match===null) return array('status'=>503);
    // No child identifier, stored name, birth date, care, pickup or other data.
    // A phone and surname are low-assurance confirmation, not identity proof.
    $result=array('status'=>200,'confirmed'=>$match);
    if ($selection_preview) {
        // Reset any previous selection proof on a new confirmation attempt.
        unset($state['confirmed_surname'],$state['confirmed_guardian']);
        if ($match) {
            $state['confirmed_surname']=$fields['guardian_last'];
            $state['confirmed_guardian']=$guardian['id'];
        }
        $key=surfside_kids_web_returning_key($cookie);
        if (get_transient($key)!==$state && !set_transient($key,$state,$state['expires']-$now) &&
            get_transient($key)!==$state) return array('status'=>503);
        if ($match) {
            $options=surfside_kids_web_selection_options($state,$fields,$guardian,$now);
            if ($options===null) return array('status'=>503);
            $result['options']=$options;
        }
    }
    return $result;
}
