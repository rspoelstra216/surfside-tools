<?php
/** Synthetic attendance transaction shared by test fixtures and station-authorized completion. */
if (!defined('ABSPATH')) { exit; }

function surfside_kids_attendance_selection($raw) {
    if (!is_array($raw) || !$raw || count($raw)>8) return null;
    $selected=array();
    foreach ($raw as $row) {
        if (!is_array($row) || !surfside_kids_family_id_valid($row['child_id'] ?? null) ||
            !is_string($row['group_id'] ?? null) || !preg_match('/\A[1-9][0-9]{0,17}\z/',$row['group_id']) ||
            isset($selected[$row['child_id']])) return null;
        $selected[$row['child_id']]=(int)$row['group_id'];
    }
    ksort($selected);
    return $selected;
}

function surfside_kids_attendance_code() {
    $alphabet='23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
    $code='';
    for ($i=0;$i<6;$i++) $code.=$alphabet[random_int(0,strlen($alphabet)-1)];
    return $code;
}

/** Record a held, test-only print request inside the attendance transaction.
 * No worker can claim this outbox. Never include names, care notes or security codes.
 * Printer unavailability does not prevent attendance; preserve the original routing.
 */
function surfside_kids_record_print_intent($t,$marker,$session_id,$family,$station,$new,$groups,$print_guardian_tag,$now) {
    global $wpdb;
    $children=array(); $tag=false;
    foreach ($new as $child=>$group) {
        if ((int)$groups[$group]['requires_label']===1) $children[]=$child;
        if ($print_guardian_tag && (int)$groups[$group]['requires_guardian_pickup']===1) $tag=true;
    }
    if (!$children && !$tag) return true;
    $printer_id=empty($station['printer_id'])?null:(int)$station['printer_id'];
    $printer=null;
    if ($printer_id!==null) {
        $printer=$wpdb->get_row($wpdb->prepare("SELECT id,slug,profile,enabled FROM {$t['printers']} WHERE id=%d
            AND @surfside_kids_registration=%s FOR UPDATE",$printer_id,$marker),ARRAY_A);
        if ($wpdb->last_error) return false;
    }
    $routable=$printer && (int)$printer['id']===$printer_id && (int)$printer['enabled']===1 &&
        surfside_kids_live_profile_supported($printer['profile']);
    $encoded=wp_json_encode($children);
    if (!is_string($encoded)) return false;
    return surfside_kids_family_insert($t['print_intents'],array(
        'id'=>bin2hex(random_bytes(16)),'session_id'=>$session_id,'family_id'=>$family,
        'station_id'=>(int)$station['id'],'printer_id'=>$printer_id,
        'printer_slug'=>$printer['slug'] ?? null,'profile'=>$printer['profile'] ?? null,
        'child_ids'=>$encoded,'guardian_tag'=>$tag?1:0,'label_count'=>count($children)+($tag?1:0),
        'state'=>$routable?(surfside_kids_live_count_supported(count($children)+($tag?1:0),'family_test')?'auto_pending':'held'):'needs_printer','created_at'=>$now),$marker);
}

/** Caller must already have verified the Firebase token. This is a test-only
 * repository method. The external completion route always supplies a station token.
 * The null-token path is retained for internal regression fixtures only.
 */
function surfside_kids_record_test_attendance($claims,$session_id,$raw,$station_token=null,$print_guardian_tag=false) {
    if (!is_ssl() || !surfside_kids_operational() || !is_array($claims) ||
        !surfside_kids_parent_test_allowed($claims)) return surfside_kids_parent_error('denied',403);
    return surfside_kids_attendance_transaction(surfside_kids_parent_uid_hash($claims),$session_id,$raw,$station_token,$print_guardian_tag);
}

/** Browser completion remains test-only and requires a live confirmed station session.
 * No Firebase identity is fabricated or assigned to the browser.
 */
function surfside_kids_record_web_test_attendance($cookie,$session_id,$raw) {
    if (!is_ssl() || !surfside_kids_operational() || !surfside_kids_web_qr_enabled() ||
        !surfside_kids_web_context($cookie)) return surfside_kids_parent_error('denied',403);
    return surfside_kids_attendance_transaction(null,$session_id,$raw,null,true,$cookie);
}

/** Internal repository transaction. Both entry points retain their own authentication. */
function surfside_kids_attendance_transaction($hash,$session_id,$raw,$station_token,$print_guardian_tag,$web_cookie=null) {
    $selected=surfside_kids_attendance_selection($raw);
    if ($selected===null || !surfside_kids_family_id_valid($session_id)) return surfside_kids_parent_error('invalid',400);
    $web=$web_cookie!==null;
    if (!$web && !is_string($hash)) return surfside_kids_parent_error('denied',403);
    global $wpdb;
    $t=surfside_kids_table_names(); $old=$wpdb->suppress_errors(true); $transaction=false;
    try {
        if ($web) {
            $state=surfside_kids_web_returning_state($web_cookie,time());
            if (!$state || !is_string($state['confirmed_surname'] ?? null)) return surfside_kids_parent_error('denied',403);
            $family=$state['family'] ?? null; $guardian=$state['confirmed_guardian'] ?? null;
        } else {
            $account=surfside_kids_parent_account($hash);
            if ($wpdb->last_error || !$account || $account['state']!=='active') return surfside_kids_parent_error('denied',403);
            $family=$account['family_id']; $guardian=$account['guardian_id'];
        }
        if (!surfside_kids_family_id_valid($family) || !surfside_kids_family_id_valid($guardian)) return surfside_kids_parent_error('denied',403);
        $marker=bin2hex(random_bytes(16));
        if ($wpdb->query($wpdb->prepare('SET @surfside_kids_registration = %s',$marker))===false ||
            $wpdb->query('START TRANSACTION')===false) return surfside_kids_parent_error('failed',503);
        $transaction=true;
        // Same family lock as guardian changes and restrictions; then session lock.
        $locked=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['families']} WHERE id=%s AND is_test=1 AND @surfside_kids_registration=%s FOR UPDATE",$family,$marker));
        if ($wpdb->last_error || $locked!==$family) return surfside_kids_parent_error('denied',403);
        if ($web) {
            $current=surfside_kids_web_returning_state($web_cookie,time());
            if ($current!==$state || surfside_kids_web_returning_match($state,array('guardian_last'=>$state['confirmed_surname']),$confirmed)!==true ||
                $confirmed['id']!==$guardian) return surfside_kids_parent_error('denied',403);
        } else {
            $bound=$wpdb->get_row($wpdb->prepare("SELECT uid_hash,family_id,guardian_id,state FROM {$t['parent_accounts']} WHERE uid_hash=%s FOR UPDATE",$hash),ARRAY_A);
            if ($wpdb->last_error || $bound!==$account) return surfside_kids_parent_error('denied',403);
        }
        if (!surfside_kids_family_exclusive_member($t['family_guardians'],'guardian_id',$guardian,$family)) return surfside_kids_parent_error('denied',403);
        $session=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['sessions']} WHERE id=%s AND @surfside_kids_registration=%s FOR UPDATE",$session_id,$marker),ARRAY_A);
        if ($wpdb->last_error || !$session) return surfside_kids_parent_error('denied',403);
        if (surfside_kids_session_status($session,gmdate('Y-m-d H:i:s'))!=='open') return surfside_kids_parent_error('stale',409);
        $participating=json_decode($session['group_ids'],true);
        if (!is_array($participating) || !$participating) return surfside_kids_parent_error('failed',503);
        $station_id=null; $station_row=null;
        if ($web || $station_token!==null) {
            $station_id=$web ? surfside_kids_completion_web_station($web_cookie,$marker,$station_row) :
                surfside_kids_completion_station($station_token,$marker,$station_row);
            if ($station_id===null) return new WP_Error('kids_station_expired','Scan a fresh station QR code.',array('status'=>409));
        }
        $group_sql="SELECT id,requires_label,requires_guardian_pickup FROM {$t['groups']} WHERE enabled=1 ORDER BY id LIMIT 101";
        $groups=$wpdb->get_results($group_sql.($station_id!==null?' FOR UPDATE':''),ARRAY_A);
        if ($wpdb->last_error || !is_array($groups) || count($groups)>100) return surfside_kids_parent_error('failed',503);
        $groups=array_column($groups,null,'id');
        // Check-in authority is independent of profile-management and pickup authority.
        $safety=surfside_kids_safety_read_internal($family,array_fill_keys(array_keys($selected),null));
        if ($safety===null || !in_array($guardian,$safety['guardians'],true)) return surfside_kids_parent_error('denied',403);
        $ctx=array('safety'=>$safety);
        $new=array(); $expected=array();
        foreach ($selected as $child=>$group) {
            if (!surfside_kids_family_exclusive_member($t['family_children'],'child_id',$child,$family) ||
                ($safety['events']['guardian_checkin'][$child][$guardian]['state'] ?? '')!=='granted' ||
                surfside_kids_safety_restricted($ctx,$child,$guardian)) return surfside_kids_parent_error('denied',403);
            $person=$wpdb->get_row($wpdb->prepare("SELECT id FROM {$t['children']} WHERE id=%s",$child),ARRAY_A);
            if ($wpdb->last_error || !$person) return surfside_kids_parent_error('denied',403);
            if (!in_array($group,$participating,true) || !isset($groups[$group])) return surfside_kids_parent_error('invalid',400);
            $existing=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['attendance']} WHERE session_id=%s AND child_id=%s",$session_id,$child),ARRAY_A);
            if ($wpdb->last_error) return surfside_kids_parent_error('failed',503);
            if ($existing) {
                if ($existing['family_id']!==$family || (int)$existing['group_id']!==$group ||
                    (int)$existing['is_test']!==1 || ($station_id!==null && empty($existing['station_id']))) return surfside_kids_parent_error('stale',409);
                $expected[$child]=$existing;
            } else $new[$child]=$group;
        }
        $claim=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['session_claims']} WHERE session_id=%s AND family_id=%s",$session_id,$family),ARRAY_A);
        if ($wpdb->last_error) return surfside_kids_parent_error('failed',503);
        if (!$claim) {
            if ($expected) return surfside_kids_parent_error('failed',503);
            $code=null;
            for ($attempt=0;$attempt<12;$attempt++) {
                $candidate=surfside_kids_attendance_code();
                $collision=$wpdb->get_row($wpdb->prepare("SELECT family_id FROM {$t['session_claims']} WHERE session_id=%s AND security_code=%s",$session_id,$candidate),ARRAY_A);
                if ($wpdb->last_error) return surfside_kids_parent_error('failed',503);
                if (!$collision) { $code=$candidate; break; }
            }
            if ($code===null) return surfside_kids_parent_error('failed',503);
            $claim=array('session_id'=>$session_id,'family_id'=>$family,'security_code'=>$code,'is_test'=>1,'created_at'=>gmdate('Y-m-d H:i:s'));
            if (!surfside_kids_family_insert($t['session_claims'],$claim,$marker)) return surfside_kids_parent_error('failed',503);
        }
        if ((int)$claim['is_test']!==1 || !preg_match('/\A[23456789ABCDEFGHJKLMNPQRSTUVWXYZ]{6}\z/',$claim['security_code'])) return surfside_kids_parent_error('failed',503);
        // A code is never a pickup authorization. Record station and tag intent, not a physical print or release.
        $now=gmdate('Y-m-d H:i:s');
        if (surfside_kids_session_status($session,$now)!=='open') return surfside_kids_parent_error('stale',409);
        foreach ($new as $child=>$group) {
            $row=array('session_id'=>$session_id,'child_id'=>$child,'family_id'=>$family,'group_id'=>$group,
                'guardian_id'=>$guardian,'actor_firebase_hash'=>$web?'':$hash,'is_test'=>1,
                'requires_label'=>(int)$groups[$group]['requires_label'],'requires_guardian_pickup'=>(int)$groups[$group]['requires_guardian_pickup'],
                'state'=>'checked_in','checked_in_at'=>$now);
            if ($station_id!==null) {
                $row['station_id']=$station_id;
                $row['guardian_tag_requested']=$print_guardian_tag && (int)$groups[$group]['requires_guardian_pickup']===1?1:0;
            }
            if (!surfside_kids_family_insert($t['attendance'],$row,$marker)) return surfside_kids_parent_error('failed',503);
            $expected[$child]=$row;
        }
        if ($station_id!==null && $new && !surfside_kids_record_print_intent($t,$marker,$session_id,$family,$station_row,$new,$groups,$print_guardian_tag,$now))
            return surfside_kids_parent_error('failed',503);
        // A token may expire during the transaction; do not commit a stale scan.
        if ($station_id!==null && ($web ? surfside_kids_completion_web_station($web_cookie,$marker) :
            surfside_kids_completion_station($station_token,$marker))!==$station_id)
            return new WP_Error('kids_station_expired','Scan a fresh station QR code.',array('status'=>409));
        if ($web && surfside_kids_web_returning_state($web_cookie,time())!==$state)
            return surfside_kids_parent_error('denied',403);
        if (surfside_kids_session_status($session,gmdate('Y-m-d H:i:s'))!=='open') return surfside_kids_parent_error('stale',409);
        if ($wpdb->query('COMMIT')===false) return surfside_kids_parent_error('failed',503);
        $transaction=false;
        // Confirm the complete committed batch, including the original family code.
        $saved=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['session_claims']} WHERE session_id=%s AND family_id=%s",$session_id,$family),ARRAY_A);
        if ($wpdb->last_error || !surfside_kids_family_values_match($saved,$claim)) return surfside_kids_parent_error('failed',503);
        foreach ($expected as $child=>$row) {
            $saved=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['attendance']} WHERE session_id=%s AND child_id=%s",$session_id,$child),ARRAY_A);
            if ($wpdb->last_error || !surfside_kids_family_values_match($saved,$row)) return surfside_kids_parent_error('failed',503);
        }
        $tag=null;
        // Return a personal-phone receipt only for an actual outstanding pickup
        // check-in by this guardian. Never expose a sibling's code via youth-only
        // attendance, a different collecting guardian, or the shared kiosk.
        if ($web && str_starts_with($web_cookie,'v1.')) {
            $restricted=false;
            foreach ($safety['events']['restriction'] ?? array() as $subjects) {
                if (in_array($subjects[$guardian]['state'] ?? '',array('active','removal_requested'),true)) $restricted=true;
            }
            if (!$restricted) foreach ($expected as $row) {
                if ($row['guardian_id']!==$guardian || (int)$row['requires_guardian_pickup']!==1 ||
                    $row['state']!=='checked_in' || empty($row['station_id'])) continue;
                $checked=strtotime($row['checked_in_at'].' UTC');
                if ($checked===false || $checked+86400<=time()) continue;
                $tag=surfside_kids_guardian_claim_tag($family,$session_id,$claim['security_code'],$session['name'] ?? '',
                    $session['starts_at'] ?? '',gmdate('Y-m-d H:i:s',$checked+86400));
                if ($tag) break;
            }
        }
        return array('session_id'=>$session_id,'security_code'=>$claim['security_code'],'children'=>array_keys($selected),'new_count'=>count($new),'guardian_claim'=>$tag);
    } finally {
        if ($transaction) $wpdb->query('ROLLBACK');
        $wpdb->query('SET @surfside_kids_registration = NULL');
        $wpdb->suppress_errors($old);
    }
}
