<?php
/** Internal personalized TEST label contract. No endpoint, dispatch or pickup grant. */
if (!defined('ABSPATH')) { exit; }

/** Birthdays today through seven days ahead, based on the session's local date.
 * Feb 29 is observed on Feb 28 in non-leap years for this indicator only.
 */
function surfside_kids_label_birthday($birth,$session_date) {
    if (!is_string($birth) || !preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/',$birth,$p) ||
        !checkdate((int)$p[2],(int)$p[3],(int)$p[1])) return false;
    if ($birth>$session_date->format('Y-m-d')) return false;
    foreach (array((int)$session_date->format('Y'),(int)$session_date->format('Y')+1) as $year) {
        $day=(int)$p[3]; $month=(int)$p[2];
        if ($month===2 && $day===29 && !checkdate(2,29,$year)) $day=28;
        $candidate=$session_date->setDate($year,$month,$day);
        if ($candidate >= $session_date && $candidate <= $session_date->modify('+7 days')) return true;
    }
    return false;
}

function surfside_kids_label_text($value,$limit) {
    if (!is_string($value) || strlen($value)>$limit*4 || !preg_match('//u',$value)) return null;
    $value=trim(preg_replace('/[\s\p{Cc}]+/u',' ',$value));
    if ($value==='' || (function_exists('mb_strlen')?mb_strlen($value,'UTF-8'):strlen($value))>$limit) return null;
    return $value;
}

/** Current allergy facts, never silently turn unknown into none or drop a warning. */
function surfside_kids_label_allergy($status,$allergies) {
    if ($status===null || $status==='unknown') return array('status'=>'unknown','text'=>'');
    if ($status==='none_reported' && $allergies==='') return array('status'=>'none_reported','text'=>'');
    if ($status!=='reported') return null;
    $text=surfside_kids_label_text($allergies,500);
    return $text===null?null:array('status'=>'reported','text'=>$text);
}

/** Caller must authorize the held intent and hold the family/session locks before
 * using this internal resolver; do not return the payload to a browser or log it.
 * Only current test family records and original attendance are eligible.
 * QR is intentionally inert until a separate scoped pickup-token contract exists.
 */
function surfside_kids_resolve_test_label_payload($intent) {
    if (!surfside_kids_operational() || !is_ssl() || !is_array($intent) || !in_array($intent['state'] ?? '',array('held','auto_pending'),true) ||
        !surfside_kids_family_id_valid($intent['id'] ?? null) ||
        !surfside_kids_family_id_valid($intent['family_id'] ?? null) ||
        !surfside_kids_family_id_valid($intent['session_id'] ?? null) ||
        !surfside_kids_live_profile_supported($intent['profile'] ?? null) ||
        !in_array((string)($intent['guardian_tag'] ?? ''),array('0','1'),true)) return null;
    $ids=json_decode($intent['child_ids'] ?? '',true);
    if (!is_array($ids) || !array_is_list($ids) || count($ids)>8) return null;
    foreach ($ids as $id) if (!surfside_kids_family_id_valid($id)) return null;
    $tag=(int)$intent['guardian_tag']===1;
    if (count(array_unique($ids))!==count($ids) || count($ids)+(int)$tag!==(int)($intent['label_count'] ?? 0) ||
        (!$ids && !$tag)) return null;
    global $wpdb;
    $t=surfside_kids_table_names(); $family=$intent['family_id']; $session=$intent['session_id'];
    $claim=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['session_claims']} WHERE session_id=%s AND family_id=%s",$session,$family),ARRAY_A);
    if ($wpdb->last_error || !$claim || (int)$claim['is_test']!==1 ||
        !preg_match('/\A[23456789ABCDEFGHJKLMNPQRSTUVWXYZ]{6}\z/',$claim['security_code'])) return null;
    $f=$wpdb->get_row($wpdb->prepare("SELECT id FROM {$t['families']} WHERE id=%s AND is_test=1",$family),ARRAY_A);
    if ($wpdb->last_error || ($f['id'] ?? null)!==$family) return null;
    $s=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['sessions']} WHERE id=%s",$session),ARRAY_A);
    if ($wpdb->last_error || !$s) return null;
    $name=surfside_kids_label_text($s['name'],120);
    if ($name===null) return null;
    $utc=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$s['starts_at'],new DateTimeZone('UTC'));
    if (!$utc || $utc->format('Y-m-d H:i:s')!==$s['starts_at']) return null;
    $date=$utc->setTimezone(wp_timezone())->setTime(0,0);
    $safety=surfside_kids_safety_read_internal($family,array_fill_keys($ids,null));
    if ($safety===null) return null;
    $children=array();
    foreach ($ids as $id) {
        if (!surfside_kids_family_exclusive_member($t['family_children'],'child_id',$id,$family)) return null;
        $attendance=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['attendance']} WHERE session_id=%s AND child_id=%s",$session,$id),ARRAY_A);
        if ($wpdb->last_error || !$attendance || $attendance['family_id']!==$family ||
            (int)$attendance['is_test']!==1 || (int)$attendance['requires_label']!==1 ||
            (int)$attendance['station_id']!==(int)$intent['station_id'] || $attendance['state']!=='checked_in') return null;
        $person=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['children']} WHERE id=%s",$id),ARRAY_A);
        if ($wpdb->last_error || !$person) return null;
        $group=$wpdb->get_row($wpdb->prepare("SELECT name FROM {$t['groups']} WHERE id=%d",(int)$attendance['group_id']),ARRAY_A);
        if ($wpdb->last_error || !$group) return null;
        $care=$wpdb->get_row($wpdb->prepare("SELECT allergy_status,allergies FROM {$t['child_care']} WHERE child_id=%s",$id),ARRAY_A);
        if ($wpdb->last_error) return null;
        $allergy=surfside_kids_label_allergy($care['allergy_status'] ?? null,$care['allergies'] ?? '');
        $child_name=surfside_kids_label_text(($person['preferred_name']!==''?$person['preferred_name']:$person['first_name']).' '.$person['last_name'],201);
        $group_name=surfside_kids_label_text($group['name'],120);
        if ($child_name===null || $group_name===null || $allergy===null) return null;
        $restricted=false;
        foreach ($safety['events']['restriction'][$id] ?? array() as $restriction) {
            if (in_array($restriction['state'],array('active','removal_requested'),true)) $restricted=true;
        }
        $children[]=array('name'=>$child_name,'group'=>$group_name,'allergy'=>$allergy,
            'birthday'=>surfside_kids_label_birthday($person['birth_date'],$date),'pickup_alert'=>$restricted);
    }
    // Guardian-only groups are supported without inventing a child label. Require
    // an original tag request at this station in the same test family/session.
    if ($tag) {
        $requested=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t['attendance']} WHERE session_id=%s AND family_id=%s
            AND station_id=%d AND is_test=1 AND requires_guardian_pickup=1 AND guardian_tag_requested=1 AND state='checked_in'",
            $session,$family,(int)$intent['station_id']));
        if ($wpdb->last_error || (int)$requested<1) return null;
    }
    return array('version'=>1,'test_only'=>true,'session_name'=>$name,'session_date'=>$date->format('Y-m-d'),
        'security_code'=>$claim['security_code'],'children'=>$children,'guardian_tag'=>$tag,
        'guardian_qr'=>$tag?'SURFSIDE-TEST-NOT-VALID':null);
}
