<?php
/** Dedicated, printer-scoped machine credentials and authenticated heartbeat. */
if (!defined('ABSPATH')) { exit; }

const SURFSIDE_KIDS_PRINT_CREDENTIAL = 'surfside_kids_print_service_credential';
const SURFSIDE_KIDS_PRINT_HEARTBEAT = 'surfside_kids_print_service_heartbeat';
const SURFSIDE_KIDS_PRINT_ROUTE = '/surfside/v1/kids-print-service/heartbeat';

function surfside_kids_print_service_credential() {
    $record = get_option(SURFSIDE_KIDS_PRINT_CREDENTIAL, false);
    if (!is_array($record) || !isset($record['generation'],$record['digest'],$record['printers']) ||
        !is_string($record['generation']) || !preg_match('/\A[0-9a-f]{32}\z/', $record['generation']) ||
        !is_string($record['digest']) || !preg_match('/\A[0-9a-f]{64}\z/', $record['digest']) ||
        !is_array($record['printers']) || !$record['printers'] || count($record['printers']) > 100) return null;
    foreach ($record['printers'] as $slug) {
        if (!is_string($slug) || strlen($slug) > 64 || !preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug)) return null;
    }
    return $record;
}

/** TLS is required at the WordPress origin. Never trust a client-supplied proxy header. */
function surfside_kids_print_service_authenticate($request) {
    if (!is_ssl()) return new WP_Error('print_https_required', 'HTTPS required.', array('status'=>403));
    if (!surfside_kids_operational()) return new WP_Error('print_unavailable', 'Print service unavailable.', array('status'=>503));
    $header = $request->get_header('authorization');
    if (!is_string($header) || !preg_match('/\ABearer ([0-9a-f]{64})\z/i', $header, $matches)) {
        return new WP_Error('print_unauthorized', 'Invalid print service credential.', array('status'=>401));
    }
    $record = surfside_kids_print_service_credential();
    if (!$record || !hash_equals($record['digest'], hash('sha256', $matches[1]))) {
        return new WP_Error('print_unauthorized', 'Invalid print service credential.', array('status'=>401));
    }
    return $record;
}

function surfside_kids_print_service_permission($request) {
    $record = surfside_kids_print_service_authenticate($request);
    return is_wp_error($record) ? $record : true;
}

/** Scope only to registered logical printers. Never expose network addresses or other Tools data. */
function surfside_kids_print_service_printers($record) {
    global $wpdb;
    $table = surfside_kids_table_names()['printers'];
    $slots = implode(',', array_fill(0,count($record['printers']),'%s'));
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT slug,profile,enabled FROM $table WHERE slug IN ($slots) ORDER BY slug ASC LIMIT 100",
        ...$record['printers']), ARRAY_A);
    if ($wpdb->last_error || !is_array($rows)) return null;
    $result = array();
    foreach ($rows as $row) {
        if (!in_array($row['slug'], $record['printers'], true)) continue;
        $result[] = array(
            'printer_id'=>$row['slug'],
            'profile'=>$row['profile'],
            'enabled'=>(int) $row['enabled'] === 1,
            'dispatch_supported'=>false,
        );
    }
    return $result;
}

function surfside_kids_print_service_heartbeat_record($record) {
    $seen = get_option(SURFSIDE_KIDS_PRINT_HEARTBEAT, false);
    return is_array($seen) && ($seen['generation'] ?? '') === $record['generation'] &&
        isset($seen['received_at']) && is_int($seen['received_at']) ? $seen['received_at'] : null;
}

/** Advisory only: never authorize a print or expose session details. On database
 * failure retain fast discovery. Wake ahead of scheduled openings so the next
 * heartbeat need not coincide with the exact opening second.
 */
function surfside_kids_print_family_poll_seconds($now) {
    global $wpdb;
    $table=surfside_kids_table_names()['sessions'];
    $stamp=gmdate('Y-m-d H:i:s',$now);
    $soon=gmdate('Y-m-d H:i:s',$now+60);
    $active=$wpdb->get_var($wpdb->prepare("SELECT 1 FROM $table
        WHERE opens_at<closes_at AND closes_at>%s
        AND (state='open' OR (state='scheduled' AND opens_at<=%s))
        LIMIT 1",$stamp,$soon));
    // Only a successful empty result permits slow discovery.
    return !$wpdb->last_error && $active===null ? 60 : 2;
}

function surfside_kids_print_service_heartbeat($request) {
    // Recheck inside the callback as well as the REST permission callback.
    $record = surfside_kids_print_service_authenticate($request);
    if (is_wp_error($record)) return $record;
    if (strlen($request->get_body()) > 1024 || !$request->is_json_content_type()) {
        return new WP_Error('print_invalid_request', 'Expected a small JSON request.', array('status'=>400));
    }
    $body = $request->get_json_params();
    $schedule=is_array($body) && count($body)===2 && ($body['protocol_version'] ?? null)===1 && ($body['session_poll_hint'] ?? null)===true;
    if (!$schedule && $body !== array('protocol_version'=>1)) {
        return new WP_Error('print_invalid_request', 'Expected protocol_version 1.', array('status'=>400));
    }
    $printers = surfside_kids_print_service_printers($record);
    if ($printers === null) return new WP_Error('print_unavailable', 'Printer configuration unavailable.', array('status'=>503));
    $now = time();
    $last = surfside_kids_print_service_heartbeat_record($record);
    // Bound normal heartbeat writes; this is connection presence, not printer health.
    if ($last === null || $last > $now || $now - $last >= 15) {
        $seen = array('generation'=>$record['generation'],'received_at'=>$now);
        update_option(SURFSIDE_KIDS_PRINT_HEARTBEAT, $seen, false);
        if (get_option(SURFSIDE_KIDS_PRINT_HEARTBEAT, false) !== $seen) {
            return new WP_Error('print_unavailable', 'Heartbeat could not be recorded.', array('status'=>503));
        }
    }
    $reply=array(
        'protocol_version'=>1,
        'server_time'=>gmdate('Y-m-d\TH:i:s\Z',$now),
        'credential_generation'=>$record['generation'],
        'heartbeat_interval_seconds'=>30,
        'dispatch_enabled'=>false,
        'printers'=>$printers,
    );
    if ($schedule) $reply['family_poll_seconds']=surfside_kids_print_family_poll_seconds($now);
    return rest_ensure_response($reply);
}

function surfside_kids_register_print_service_routes() {
    register_rest_route('surfside/v1','/kids-print-service/heartbeat',array(
        'methods'=>'POST',
        'permission_callback'=>'surfside_kids_print_service_permission',
        'callback'=>'surfside_kids_print_service_heartbeat',
    ));
}
add_action('rest_api_init','surfside_kids_register_print_service_routes');

function surfside_kids_print_service_no_cache($response,$server,$request) {
    if (in_array($request->get_route(), array(SURFSIDE_KIDS_PRINT_ROUTE, SURFSIDE_KIDS_PRINT_HEALTH_ROUTE, SURFSIDE_KIDS_PRINT_CLAIM_ROUTE, SURFSIDE_KIDS_PRINT_RESULT_ROUTE, SURFSIDE_KIDS_LIVE_CLAIM_ROUTE, SURFSIDE_KIDS_LIVE_START_ROUTE, SURFSIDE_KIDS_LIVE_RESULT_ROUTE), true) || in_array($request->get_route(),SURFSIDE_KIDS_FAMILY_PRINT_ROUTES,true)) {
        $response->header('Cache-Control','private, no-store, max-age=0');
        $response->header('Pragma','no-cache');
    }
    return $response;
}
add_filter('rest_post_dispatch','surfside_kids_print_service_no_cache',10,3);

/** Admin credential changes are explicit. The token is generated locally, never stored in plaintext. */
function surfside_kids_set_print_service_credential($token,$slugs) {
    if (!surfside_kids_can_configure_module() || !surfside_kids_operational() || !is_ssl()) return 'denied';
    if (!is_string($token) || !preg_match('/\A[0-9a-f]{64}\z/', $token) ||
        !is_array($slugs) || !$slugs || count($slugs) > 100) return 'service_invalid';
    $rows = surfside_kids_equipment_rows('printers');
    if ($rows === null) return 'service_failed';
    $registered = array_column($rows,'slug');
    foreach ($slugs as $slug) {
        if (!is_string($slug) || !in_array($slug,$registered,true)) return 'service_invalid';
    }
    $slugs = array_values(array_unique($slugs));
    sort($slugs,SORT_STRING);
    $digest = hash('sha256',$token);
    $previous = surfside_kids_print_service_credential();
    if ($previous && hash_equals($previous['digest'],$digest)) return 'service_fresh_token';
    $record = array('generation'=>bin2hex(random_bytes(16)),'digest'=>$digest,'printers'=>$slugs);
    update_option(SURFSIDE_KIDS_PRINT_CREDENTIAL,$record,false);
    return get_option(SURFSIDE_KIDS_PRINT_CREDENTIAL,false) === $record ? 'service_saved' : 'service_failed';
}

function surfside_kids_revoke_print_service_credential() {
    if (!surfside_kids_can_configure_module() || !is_ssl()) return 'denied';
    delete_option(SURFSIDE_KIDS_PRINT_CREDENTIAL);
    if (get_option(SURFSIDE_KIDS_PRINT_CREDENTIAL,false) !== false) return 'service_failed';
    delete_option(SURFSIDE_KIDS_PRINT_HEARTBEAT);
    delete_option(SURFSIDE_KIDS_PRINT_HEALTH);
    return 'service_revoked';
}

function surfside_kids_handle_print_service_action($action) {
    if (!surfside_kids_can_configure_module() || !is_ssl()) wp_die('Tools Admin and HTTPS required.', '',array('response'=>403));
    $nonce = $_POST['surfside_kids_service_nonce'] ?? null;
    if (!is_string($nonce) || !wp_verify_nonce(wp_unslash($nonce),'surfside_kids_'.$action)) {
        wp_die('Invalid or expired request. Reload the page.', '',array('response'=>403));
    }
    if ($action === 'revoke_print_service') return surfside_kids_revoke_print_service_credential();
    if ($action !== 'configure_print_service' || !surfside_kids_operational()) {
        wp_die('Invalid action or module unavailable.', '',array('response'=>403));
    }
    $token = $_POST['print_service_token'] ?? null;
    $slugs = $_POST['print_service_printers'] ?? null;
    return surfside_kids_set_print_service_credential(is_string($token) ? wp_unslash($token) : null,
        is_array($slugs) ? wp_unslash($slugs) : null);
}

function surfside_kids_print_service_panel($notice = '') {
    if (!surfside_kids_can_configure_module()) return;
    $record = surfside_kids_print_service_credential();
    $url = surfside_tools_staff_page_url('surfside-kids');
    ?>
    <section class="surfside-staff-panel" id="surfside-kids-print-service">
        <h2>Print service pairing</h2>
        <p><strong>Credential:</strong> <?php echo $record ? 'Configured' : 'Not configured'; ?></p>
        <p class="surfside-staff-muted">Manage the Mac&rsquo;s access to the configured printers.</p>
        <?php if ($notice !== '') : ?><p role="status"><?php echo esc_html($notice); ?></p><?php endif; ?>
        <?php if ($record) : ?>
            <p>Authorized printer IDs: <?php echo esc_html(implode(', ',$record['printers'])); ?></p>
            <form method="post" action="<?php echo esc_url($url); ?>" onsubmit="return window.confirm('Revoke the print service credential? The Mac will need a new token.');">
                <?php wp_nonce_field('surfside_kids_revoke_print_service','surfside_kids_service_nonce'); ?>
                <input type="hidden" name="surfside_kids_action" value="revoke_print_service">
                <button type="submit" class="surfside-staff-button-secondary">Revoke credential</button>
            </form>
        <?php endif; ?>
        <?php if (surfside_kids_operational() && is_ssl()) :
            $printers = surfside_kids_equipment_rows('printers'); ?>
            <?php if ($printers) : ?>
                <details class="surfside-kids-simulated" <?php if (!$record || $notice !== '') echo 'open'; ?>>
                <summary><?php echo $record ? 'Replace pairing credential' : 'Configure pairing credential'; ?></summary>
                <p>Generate a token on the Mac with <code>openssl rand -hex 32</code>. Store it securely and enter it here once. WordPress stores only its hash.</p>
                <form method="post" action="<?php echo esc_url($url); ?>" autocomplete="off">
                    <?php wp_nonce_field('surfside_kids_configure_print_service','surfside_kids_service_nonce'); ?>
                    <input type="hidden" name="surfside_kids_action" value="configure_print_service">
                    <label>New token <input type="password" name="print_service_token" minlength="64" maxlength="64" pattern="[0-9a-f]{64}" autocomplete="new-password" required></label>
                    <fieldset><legend>Authorized printers</legend>
                        <?php foreach ($printers as $printer) : ?>
                            <label><input type="checkbox" name="print_service_printers[]" value="<?php echo esc_attr($printer['slug']); ?>" <?php checked($record && in_array($printer['slug'],$record['printers'],true)); ?>> <?php echo esc_html($printer['name'].' ('.$printer['slug'].')'); ?></label>
                        <?php endforeach; ?>
                    </fieldset>
                    <p class="surfside-staff-muted">Replacing the credential disconnects the old worker. Resolve active print jobs before replacing it.</p>
                    <button type="submit" class="surfside-staff-button-secondary"><?php echo $record ? 'Replace credential' : 'Configure credential'; ?></button>
                </form>
                </details>
            <?php else : ?><p>Register a printer before configuring the service.</p><?php endif; ?>
        <?php endif; ?>
    </section>
    <?php
}
