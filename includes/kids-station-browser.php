<?php
/** Persistent, revocable browser-only station pairing. Not a WordPress login. */
if (!defined('ABSPATH')) { exit; }

const SURFSIDE_KIDS_BROWSER_COOKIE='__Host-surfside_kids_station';

function surfside_kids_browser_origin_allowed($request) {
    $parts=parse_url(home_url('/'));
    if (!$parts || ($parts['scheme'] ?? '')!=='https' || empty($parts['host'])) return false;
    $origin='https://'.$parts['host'];
    if (isset($parts['port']) && (int)$parts['port']!==443) $origin.=':'.$parts['port'];
    return $request->get_header('origin')===$origin;
}

function surfside_kids_browser_request_valid($request) {
    return is_ssl() && surfside_kids_browser_origin_allowed($request) &&
        strlen($request->get_body())<=256 && $request->is_json_content_type() &&
        $request->get_json_params()===array('protocol_version'=>1);
}

function surfside_kids_browser_credential_key($id) {
    return 'surfside_kids_station_browser_'.$id;
}

/** A new browser pairing supersedes the previous browser credential for this station.
 * Generation binding also invalidates it when the administrator rotates/revokes the secret.
 */
function surfside_kids_browser_issue($context) {
    $id=(int)$context['station']['id'];
    $generation=$context['credential']['generation'];
    $current=surfside_kids_station_credential($id);
    if (!$current || $current!==$context['credential']) return null;
    $token=bin2hex(random_bytes(32));
    $record=array('generation'=>$generation,'digest'=>hash('sha256',$token));
    $key=surfside_kids_browser_credential_key($id);
    update_option($key,$record,false);
    if (get_option($key,false)!==$record || surfside_kids_station_credential($id)!==$current) return null;
    return $id.'.'.$token;
}

function surfside_kids_browser_context($cookie) {
    if (!is_ssl() || !surfside_kids_operational()) return surfside_kids_station_error(503);
    if (!is_string($cookie) || !preg_match('/\A([1-9][0-9]{0,17})\.([0-9a-f]{64})\z/',$cookie,$parts))
        return surfside_kids_station_error();
    global $wpdb;
    $id=(int)$parts[1];
    $current=surfside_kids_station_credential($id);
    if ($wpdb->last_error) return surfside_kids_station_error(503);
    $record=get_option(surfside_kids_browser_credential_key($id),false);
    if (!$current || !is_array($record) || ($record['generation'] ?? '')!==$current['generation'] ||
        !is_string($record['digest'] ?? null) || !hash_equals($record['digest'],hash('sha256',$parts[2])))
        return surfside_kids_station_error();
    $station=surfside_kids_station_record($id);
    if ($wpdb->last_error) return surfside_kids_station_error(503);
    if (!$station || (int)$station['enabled']!==1 || !isset(surfside_kids_station_modes()[$station['mode']]))
        return surfside_kids_station_error();
    return array('station'=>$station,'credential'=>$current);
}

/** Cookie is a separate opaque, station-scoped bearer value; no admin secret or staff privileges.
 * Use a rolling 365-day expiry (browsers may impose shorter limits).
 */
function surfside_kids_browser_set_cookie($value) {
    return setcookie(SURFSIDE_KIDS_BROWSER_COOKIE,$value,array('expires'=>time()+365*86400,
        'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict'));
}

function surfside_kids_browser_pair_permission($request) {
    if (!surfside_kids_browser_request_valid($request)) return surfside_kids_station_error(403);
    return surfside_kids_station_qr_permission($request);
}

function surfside_kids_browser_pair($request) {
    if (!surfside_kids_browser_request_valid($request)) return surfside_kids_station_error(403);
    $context=surfside_kids_station_authenticate($request);
    if (is_wp_error($context)) return $context;
    $token=surfside_kids_browser_issue($context);
    if (!$token || !surfside_kids_browser_set_cookie($token)) return surfside_kids_station_error(503);
    return rest_ensure_response(array('protocol_version'=>1,'paired'=>true,'station_id'=>(string)$context['station']['id']));
}

function surfside_kids_browser_qr_permission($request) {
    if (!surfside_kids_browser_request_valid($request)) return surfside_kids_station_error(403);
    $context=surfside_kids_browser_context($_COOKIE[SURFSIDE_KIDS_BROWSER_COOKIE] ?? null);
    return is_wp_error($context)?$context:true;
}

function surfside_kids_browser_qr($request) {
    if (!surfside_kids_browser_request_valid($request)) return surfside_kids_station_error(403);
    $cookie=$_COOKIE[SURFSIDE_KIDS_BROWSER_COOKIE] ?? null;
    $context=surfside_kids_browser_context($cookie);
    if (is_wp_error($context)) return $context;
    if (!surfside_kids_browser_set_cookie($cookie)) return surfside_kids_station_error(503);
    $payload=surfside_kids_station_qr_payload($context);
    if (surfside_kids_web_qr_enabled() && $context['station']['mode']==='interactive')
        $payload['kiosk_proof']=surfside_kids_kiosk_proof($cookie);
    return rest_ensure_response($payload);
}

function surfside_kids_register_browser_routes() {
    register_rest_route('surfside/v1','/kids-station/browser-pair',array('methods'=>'POST',
        'permission_callback'=>'surfside_kids_browser_pair_permission','callback'=>'surfside_kids_browser_pair'));
    register_rest_route('surfside/v1','/kids-station/browser-qr',array('methods'=>'POST',
        'permission_callback'=>'surfside_kids_browser_qr_permission','callback'=>'surfside_kids_browser_qr'));
}
add_action('rest_api_init','surfside_kids_register_browser_routes');
