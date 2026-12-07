<?php
/** Station-scoped credentials and short-lived scan authorization. No attendance or printing. */
if (!defined('ABSPATH')) { exit; }

const SURFSIDE_KIDS_STATION_QR_ROUTE = '/surfside/v1/kids-station/qr';
const SURFSIDE_KIDS_STATION_QR_PERIOD = 30;

function surfside_kids_station_access() {
    return is_user_logged_in() && is_ssl() && surfside_kids_can_manage();
}

function surfside_kids_station_record($id) {
    if (!is_int($id) || $id<1) return null;
    global $wpdb;
    $table=surfside_kids_table_names()['stations'];
    $row=$wpdb->get_row($wpdb->prepare("SELECT id,slug,name,location,enabled,mode,printer_id FROM $table WHERE id=%d",$id),ARRAY_A);
    return $wpdb->last_error || !$row || (int)$row['id']!==$id?null:$row;
}

function surfside_kids_station_credential_key($id) {
    return 'surfside_kids_station_credential_'.$id;
}

function surfside_kids_station_credential_valid($record) {
    return is_array($record) && is_string($record['digest'] ?? null) &&
        preg_match('/\A[0-9a-f]{64}\z/',$record['digest']) &&
        is_string($record['generation'] ?? null) &&
        preg_match('/\A[0-9a-f]{32}\z/',$record['generation']);
}

function surfside_kids_station_credential_row($id,$marker=null) {
    if (!is_int($id) || $id<1) return null;
    global $wpdb;
    $table=surfside_kids_table_names()['station_credentials'];
    $sql="SELECT digest,generation FROM $table WHERE station_id=%d";
    $query=$marker===null?$wpdb->prepare($sql,$id):
        $wpdb->prepare($sql.' AND @surfside_kids_registration=%s FOR UPDATE',$id,$marker);
    $row=$wpdb->get_row($query,ARRAY_A);
    return $wpdb->last_error?null:$row;
}

function surfside_kids_station_credential($id) {
    $record=surfside_kids_station_credential_row($id);
    return surfside_kids_station_credential_valid($record)?$record:null;
}

/** Explicit version upgrade only. Copy legacy generation and digest without
 * overwriting any existing canonical row, including a revoked tombstone.
 * Never fall back to the old option after migration. Browser cookie binding
 * continues to work because its existing generation and digest are unchanged.
 */
function surfside_kids_migrate_station_credentials(&$failure) {
    global $wpdb;
    $tables=surfside_kids_table_names();
    $ids=$wpdb->get_col("SELECT id FROM {$tables['stations']} ORDER BY id LIMIT 101");
    if ($wpdb->last_error || !is_array($ids) || count($ids)>100)
        return surfside_kids_schema_failure($failure,'station_credentials','migration');
    foreach ($ids as $value) {
        $id=(int)$value;
        if ($id<1) return surfside_kids_schema_failure($failure,'station_credentials','migration');
        $existing=surfside_kids_station_credential_row($id);
        if ($wpdb->last_error) return surfside_kids_schema_failure($failure,'station_credentials','migration');
        if ($existing!==null) {
            if (surfside_kids_station_credential_valid($existing) ||
                ($existing['digest']===null && $existing['generation']===null)) continue;
            return surfside_kids_schema_failure($failure,'station_credentials','migration');
        }
        $raw=$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",surfside_kids_station_credential_key($id)));
        if ($wpdb->last_error) return surfside_kids_schema_failure($failure,'station_credentials','migration');
        $record=$raw===null?null:@unserialize($raw,array('allowed_classes'=>false));
        if ($raw!==null && !surfside_kids_station_credential_valid($record))
            return surfside_kids_schema_failure($failure,'station_credentials','migration');
        $table=$tables['station_credentials'];
        $sql=$record===null?
            $wpdb->prepare("INSERT INTO $table (station_id,digest,generation) VALUES (%d,NULL,NULL) ON DUPLICATE KEY UPDATE station_id=station_id",$id):
            $wpdb->prepare("INSERT INTO $table (station_id,digest,generation) VALUES (%d,%s,%s) ON DUPLICATE KEY UPDATE station_id=station_id",$id,$record['digest'],$record['generation']);
        if ($wpdb->query($sql)===false) return surfside_kids_schema_failure($failure,'station_credentials','migration');
        $saved=surfside_kids_station_credential_row($id);
        if (!$saved || ($record!==null?$saved!==$record:($saved['digest']!==null || $saved['generation']!==null)))
            return surfside_kids_schema_failure($failure,'station_credentials','migration');
    }
    return true;
}

function surfside_kids_station_pair($id,$secret) {
    if (!surfside_kids_station_access()) return 'station_denied';
    if (!is_string($secret) || !preg_match('/\A[0-9a-f]{64}\z/',$secret) || !surfside_kids_station_record($id)) return 'station_invalid';
    $previous=surfside_kids_station_credential($id);
    global $wpdb;
    if ($wpdb->last_error) return 'station_failed';
    $digest=hash('sha256',$secret);
    if ($previous && hash_equals($previous['digest'],$digest)) return 'station_fresh';
    $record=array('digest'=>$digest,'generation'=>bin2hex(random_bytes(16)));
    $table=surfside_kids_table_names()['station_credentials'];
    if ($wpdb->query($wpdb->prepare("INSERT INTO $table (station_id,digest,generation) VALUES (%d,%s,%s) ON DUPLICATE KEY UPDATE digest=VALUES(digest),generation=VALUES(generation)",$id,$record['digest'],$record['generation']))===false) return 'station_failed';
    return surfside_kids_station_credential($id)===$record?'station_paired':'station_failed';
}

function surfside_kids_station_revoke($id) {
    if (!surfside_kids_station_access()) return 'station_denied';
    if (!surfside_kids_station_record($id)) return 'station_invalid';
    global $wpdb;
    $table=surfside_kids_table_names()['station_credentials'];
    if ($wpdb->query($wpdb->prepare("INSERT INTO $table (station_id,digest,generation) VALUES (%d,NULL,NULL) ON DUPLICATE KEY UPDATE digest=NULL,generation=NULL",$id))===false) return 'station_failed';
    $saved=surfside_kids_station_credential_row($id);
    return $saved===array('digest'=>null,'generation'=>null)?'station_revoked':'station_failed';
}

function surfside_kids_station_error($status=401) {
    return new WP_Error('kids_station_unavailable','Station unavailable or authorization expired.',array('status'=>$status));
}

/** Server-controlled signing key, domain-separated and generation-bound. */
function surfside_kids_station_scan_signature($id,$slot,$generation) {
    return hash_hmac('sha256','surfside-kids-station-scan-v1|'.$id.'|'.$slot.'|'.$generation,wp_salt('auth'));
}

function surfside_kids_station_scan_token($id,$generation,$now) {
    $slot=intdiv($now,SURFSIDE_KIDS_STATION_QR_PERIOD);
    return 'v1.'.$id.'.'.$slot.'.'.surfside_kids_station_scan_signature($id,$slot,$generation);
}

/** Accept current and immediately previous 30-second slot, never a future slot.
 * QR possession authorizes station selection only, not family identity or pickup.
 * Future completion must call this again, under the appropriate transaction.
 */
function surfside_kids_station_scan_validate($token,$now=null) {
    if (!is_ssl() || !surfside_kids_operational()) return surfside_kids_station_error(503);
    if (!is_string($token) || !preg_match('/\Av1\.([1-9][0-9]{0,17})\.([1-9][0-9]{0,10})\.([0-9a-f]{64})\z/',$token,$parts))
        return surfside_kids_station_error();
    $now=$now ?? time();
    $slot=(int)$parts[2]; $current=intdiv($now,SURFSIDE_KIDS_STATION_QR_PERIOD);
    if ($slot!==$current && $slot!==$current-1) return surfside_kids_station_error();
    $id=(int)$parts[1];
    $record=surfside_kids_station_credential($id);
    if (!$record || !hash_equals(surfside_kids_station_scan_signature($id,$slot,$record['generation']),$parts[3])) return surfside_kids_station_error();
    $station=surfside_kids_station_record($id);
    if (!$station || (int)$station['enabled']!==1 || !isset(surfside_kids_station_modes()[$station['mode']])) return surfside_kids_station_error();
    return $station;
}

/** This endpoint accepts only the dedicated station secret, not parent or staff credentials. */
function surfside_kids_station_authenticate($request) {
    if (!is_ssl() || !surfside_kids_operational()) return surfside_kids_station_error(503);
    $header=$request->get_header('authorization');
    if (!is_string($header) || !preg_match('/\ABearer ([1-9][0-9]{0,17})\.([0-9a-f]{64})\z/i',$header,$parts))
        return surfside_kids_station_error();
    $id=(int)$parts[1]; $record=surfside_kids_station_credential($id);
    if (!$record || !hash_equals($record['digest'],hash('sha256',$parts[2]))) return surfside_kids_station_error();
    $station=surfside_kids_station_record($id);
    if (!$station || (int)$station['enabled']!==1 || !isset(surfside_kids_station_modes()[$station['mode']])) return surfside_kids_station_error();
    return array('station'=>$station,'credential'=>$record);
}

function surfside_kids_station_qr_permission($request) {
    $context=surfside_kids_station_authenticate($request);
    return is_wp_error($context)?$context:true;
}

function surfside_kids_station_qr($request) {
    $context=surfside_kids_station_authenticate($request);
    if (is_wp_error($context)) return $context;
    if (strlen($request->get_body())>256 || !$request->is_json_content_type() ||
        $request->get_json_params()!==array('protocol_version'=>1)) return surfside_kids_station_error(400);
    return rest_ensure_response(surfside_kids_station_qr_payload($context));
}

function surfside_kids_station_qr_payload($context) {
    $row=$context['station']; $id=(int)$row['id']; $now=time();
    $slot=intdiv($now,SURFSIDE_KIDS_STATION_QR_PERIOD);
    return array('protocol_version'=>1,'station_id'=>(string)$id,'name'=>$row['name'],'location'=>$row['location'],
        'mode'=>$row['mode'],'scan_token'=>surfside_kids_station_scan_token($id,$context['credential']['generation'],$now),
        'server_time'=>gmdate('Y-m-d\TH:i:s\Z',$now),
        'rotate_at'=>gmdate('Y-m-d\TH:i:s\Z',($slot+1)*SURFSIDE_KIDS_STATION_QR_PERIOD),
        'expires_at'=>gmdate('Y-m-d\TH:i:s\Z',($slot+2)*SURFSIDE_KIDS_STATION_QR_PERIOD),
        'completion_enabled'=>false);
}

function surfside_kids_register_station_routes() {
    register_rest_route('surfside/v1','/kids-station/qr',array('methods'=>'POST',
        'permission_callback'=>'surfside_kids_station_qr_permission','callback'=>'surfside_kids_station_qr'));
}
add_action('rest_api_init','surfside_kids_register_station_routes');

function surfside_kids_station_no_cache($response,$server,$request) {
    if (in_array($request->get_route(),array(SURFSIDE_KIDS_STATION_QR_ROUTE,'/surfside/v1/kids-station/browser-pair','/surfside/v1/kids-station/browser-qr'),true)) {
        $response->header('Cache-Control','private, no-store, max-age=0');
        $response->header('Pragma','no-cache');
        $response->header('Vary',$request->get_route()===SURFSIDE_KIDS_STATION_QR_ROUTE?'Authorization':'Authorization, Cookie',false);
    }
    return $response;
}
add_filter('rest_post_dispatch','surfside_kids_station_no_cache',10,3);

function surfside_kids_handle_station_credential($action) {
    if (!surfside_kids_station_access()) wp_die('Kids Administrator and HTTPS required.','',array('response'=>403));
    $id=surfside_kids_equipment_id($_POST['station_id'] ?? null);
    $nonce=$_POST['surfside_kids_station_nonce'] ?? null;
    if (!$id || !is_string($nonce) || !wp_verify_nonce(wp_unslash($nonce),'surfside_kids_'.$action.'_'.$id))
        wp_die('Invalid request. Reload the page.','',array('response'=>403));
    if ($action==='station_revoke') return surfside_kids_station_revoke($id);
    if ($action!=='station_pair') return 'station_invalid';
    $secret=$_POST['station_secret'] ?? null;
    return surfside_kids_station_pair($id,is_string($secret)?wp_unslash($secret):null);
}

function surfside_kids_station_pairing_form($row) {
    if (!surfside_kids_station_access()) return;
    $id=(int)$row['id']; $record=surfside_kids_station_credential($id);
    $url=surfside_kids_dashboard_url('settings');
    wp_enqueue_script('surfside-kids-station-pairing',plugins_url('assets/js/kids-station-pairing.js',dirname(__DIR__).'/surfside-tools.php'),array(),'1.0.0',true);
    ?>
    <details class="surfside-kids-equipment-entry surfside-kids-station-pairing">
        <summary>Station display pairing — <?php echo $record?'Configured':'Not configured'; ?></summary>
        <p><a href="<?php echo esc_url(surfside_kids_station_display_url()); ?>" target="_blank" rel="noopener noreferrer">Open station display</a> (opens a new tab)</p>
        <p class="surfside-staff-muted">Station ID: <?php echo esc_html((string)$id); ?>. This is a separate display credential, not a staff login. Scan completion is disabled during the preview.</p>
        <form method="post" action="<?php echo esc_url($url); ?>" autocomplete="off">
            <?php wp_nonce_field('surfside_kids_station_pair_'.$id,'surfside_kids_station_nonce'); ?>
            <input type="hidden" name="surfside_kids_action" value="station_pair">
            <input type="hidden" name="station_id" value="<?php echo esc_attr($id); ?>">
            <label>Fresh station secret <input type="password" name="station_secret" minlength="64" maxlength="64" pattern="[0-9a-f]{64}" autocomplete="new-password" required></label>
            <button type="button" class="surfside-staff-button-secondary" data-kids-generate-secret>Generate secret</button>
            <p class="surfside-staff-muted">Generate a fresh secret, copy it securely, then save. Enter it once on the intended kiosk. Replacing or revoking the credential invalidates its paired browser and QR codes. Never put the secret in a URL or scan code.</p>
            <button type="submit" class="surfside-staff-button-secondary"><?php echo $record?'Replace credential':'Pair station'; ?></button>
        </form>
        <?php if ($record) : ?>
            <form method="post" action="<?php echo esc_url($url); ?>" onsubmit="return window.confirm('Revoke this station display credential?');">
                <?php wp_nonce_field('surfside_kids_station_revoke_'.$id,'surfside_kids_station_nonce'); ?>
                <input type="hidden" name="surfside_kids_action" value="station_revoke">
                <input type="hidden" name="station_id" value="<?php echo esc_attr($id); ?>">
                <button type="submit" class="surfside-staff-button-secondary">Revoke credential</button>
            </form>
        <?php endif; ?>
    </details>
    <?php
}
