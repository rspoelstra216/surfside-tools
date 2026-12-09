<?php
/** Station-authorized synthetic attendance only. No label dispatch or pickup. */
if (!defined('ABSPATH')) { exit; }

/** Read current station configuration and signing generation under the existing
 * attendance transaction. Lock the canonical Kids credential row for revocation checks.
 * Schema v16 explicitly verifies InnoDB for these locks.
 */
function surfside_kids_completion_station($token,$marker,&$station_row=null) {
    if (!is_ssl() || !surfside_kids_operational() ||
        !is_string($token) || !preg_match('/\Av1\.([1-9][0-9]{0,17})\.([1-9][0-9]{0,10})\.([0-9a-f]{64})\z/',$token,$parts))
        return null;
    global $wpdb;
    $id=(int)$parts[1];
    $record=surfside_kids_station_credential_row($id,$marker);
    if (!surfside_kids_station_credential_valid($record)) return null;
    $t=surfside_kids_table_names();
    $station=$wpdb->get_row($wpdb->prepare("SELECT id,enabled,mode,printer_id FROM {$t['stations']} WHERE id=%d
        AND @surfside_kids_registration=%s FOR UPDATE",$id,$marker),ARRAY_A);
    if ($wpdb->last_error || !$station || (int)$station['id']!==$id || (int)$station['enabled']!==1 ||
        !isset(surfside_kids_station_modes()[$station['mode']])) return null;
    $slot=(int)$parts[2]; $current=intdiv(time(),SURFSIDE_KIDS_STATION_QR_PERIOD);
    if (($slot!==$current && $slot!==$current-1) ||
        !hash_equals(surfside_kids_station_scan_signature($id,$slot,$record['generation']),$parts[3])) return null;
    $station_row=$station;
    return $id;
}

/** Revalidate the browser station credential under the same locks as app
 * completion. Its 15-minute lifetime is independent of QR rotation.
 */
function surfside_kids_completion_web_station($cookie,$marker,&$station_row=null,$now=null) {
    $now=$now ?? time();
    if (!is_ssl() || !surfside_kids_operational() || !surfside_kids_web_qr_enabled() ||
        !is_string($cookie) || !preg_match('/\A(v[12])\.([1-9][0-9]{0,17})\.([1-9][0-9]{0,10})\.([0-9a-f]{32})\.([0-9a-f]{64})\z/',$cookie,$p)) return null;
    $expires=(int)$p[3];
    if ($expires<=$now || $expires>$now+SURFSIDE_KIDS_WEB_TTL) return null;
    $id=(int)$p[2];
    $record=surfside_kids_station_credential_row($id,$marker);
    if (!surfside_kids_station_credential_valid($record)) return null;
    global $wpdb;
    $t=surfside_kids_table_names();
    $station=$wpdb->get_row($wpdb->prepare("SELECT id,enabled,mode,printer_id FROM {$t['stations']} WHERE id=%d
        AND @surfside_kids_registration=%s FOR UPDATE",$id,$marker),ARRAY_A);
    if ($wpdb->last_error || !$station || (int)$station['id']!==$id || (int)$station['enabled']!==1 ||
        !isset(surfside_kids_station_modes()[$station['mode']])) return null;
    $generation=$p[1]==='v2' ? surfside_kids_kiosk_signing_generation($cookie,$station,$record['generation']) : $record['generation'];
    if ($generation===null || !hash_equals(surfside_kids_web_sign(implode('.',array_slice($p,1,4)),$generation),$p[5])) return null;
    $station_row=$station;
    return $id;
}

function surfside_kids_parent_checkin_complete($claims,$raw) {
    if (!is_array($raw) || !is_string($raw['scan_token'] ?? null) ||
        !is_bool($raw['print_guardian_tag'] ?? null) ||
        !surfside_kids_family_id_valid($raw['session_id'] ?? null) ||
        surfside_kids_attendance_selection($raw['children'] ?? null)===null)
        return surfside_kids_parent_error('invalid',400);
    if (!is_ssl() || !surfside_kids_operational() || !is_array($claims) ||
        !surfside_kids_parent_test_allowed($claims)) return surfside_kids_parent_error('denied',403);
    // Cheap rejection before opening a transaction; definitive uncached
    // authorization is repeated inside it. Never accept a client station ID.
    $station=surfside_kids_station_scan_validate($raw['scan_token']);
    if (is_wp_error($station)) return new WP_Error('kids_station_expired','Scan a fresh station QR code.',array('status'=>409));
    $receipt=surfside_kids_record_test_attendance($claims,$raw['session_id'],$raw['children'],$raw['scan_token'],$raw['print_guardian_tag']);
    if (is_wp_error($receipt)) return $receipt;
    // Do not expose claim codes until the separate guardian claim-delivery
    // authorization workflow is implemented. No print intent is a print job.
    return array('status'=>'checked_in','test_only'=>true,'session_id'=>$receipt['session_id'],
        'station_id'=>(string)$station['id'],'children'=>$receipt['children'],
        'new_count'=>$receipt['new_count'],'printing_enabled'=>false);
}

function surfside_kids_parent_checkin_completion_route($request) {
    $claims=surfside_kids_parent_identity($request);
    if (is_wp_error($claims)) return $claims;
    if ($request->get_method()!=='POST' || strlen($request->get_body())>8192 ||
        !$request->is_json_content_type()) return surfside_kids_parent_error('invalid',400);
    return rest_ensure_response(surfside_kids_parent_checkin_complete($claims,$request->get_json_params()));
}

function surfside_kids_register_completion_route() {
    register_rest_route('surfside/v1','/kids-family/checkin/complete',array('methods'=>'POST',
        'permission_callback'=>function($request){
            $claims=surfside_kids_parent_identity($request);
            return is_wp_error($claims)?$claims:true;
        },'callback'=>'surfside_kids_parent_checkin_completion_route'));
}
add_action('rest_api_init','surfside_kids_register_completion_route');
