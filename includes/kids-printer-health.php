<?php
/** Read-only machine health observations; never authority to dispatch or confirm output. */
if (!defined('ABSPATH')) { exit; }

const SURFSIDE_KIDS_PRINT_HEALTH = 'surfside_kids_print_service_health';
const SURFSIDE_KIDS_PRINT_HEALTH_ROUTE = '/surfside/v1/kids-print-service/health';

function surfside_kids_health_blocker_labels() {
    return array(
        'no_media_error'=>'Load the correct label roll.',
        'cover_open'=>'Close the printer cover.',
        'other_printer_error'=>'Check the printer for an error or jam.',
        'no_media_detected'=>'Load the correct label roll.',
        'unrecognized_media'=>'Check the installed label roll.',
        'media_mismatch'=>'Replace the roll with the configured label stock.',
        'non_normal_status'=>'Check the printer status.',
        'non_idle_phase'=>'Printer is not idle.',
        'unrecognized_model'=>'Printer model not recognized.',
        'model_mismatch'=>'Check the configured physical printer.',
        'snmp_unavailable'=>'Printer status unavailable; check power and network.',
        'ipp_unavailable'=>'IPP status unavailable; check printer connectivity.',
        'ipp_not_ready'=>'Printer is busy, stopped, or has pending jobs.',
    );
}

/** All input is bounded and enum-based. No IP, secrets, free text or child data. */
function surfside_kids_validate_health_report($body,$printers) {
    if (!is_array($body) || count($body) !== 2 || ($body['protocol_version'] ?? null) !== 1 ||
        !isset($body['printers']) || !is_array($body['printers']) ||
        array_values($body['printers']) !== $body['printers'] || count($body['printers']) > 100) return null;
    $allowed = array_column($printers,null,'printer_id');
    $result = array();
    foreach ($body['printers'] as $row) {
        if (!is_array($row) || count($row) !== 4 || !isset($row['printer_id'],$row['profile'],$row['monitoring'],$row['blockers']) ||
            !is_string($row['printer_id']) || !isset($allowed[$row['printer_id']]) || isset($result[$row['printer_id']])) return null;
        $configured = $allowed[$row['printer_id']];
        if (!$configured['enabled'] || $row['profile'] !== $configured['profile'] ||
            !in_array($row['monitoring'],array('responding','unavailable','not_configured','profile_unvalidated'),true) ||
            !is_array($row['blockers']) || array_values($row['blockers']) !== $row['blockers'] ||
            count($row['blockers']) > 12) return null;
        foreach ($row['blockers'] as $blocker) {
            if (!is_string($blocker) || !isset(surfside_kids_health_blocker_labels()[$blocker])) return null;
        }
        $blockers = array_values(array_unique($row['blockers']));
        sort($blockers,SORT_STRING);
        if ($row['monitoring'] === 'responding' && ($row['profile'] !== 'ql1110-dk1247' ||
            array_intersect($blockers,array('snmp_unavailable','ipp_unavailable')))) return null;
        if ($row['monitoring'] === 'unavailable' && ($row['profile'] !== 'ql1110-dk1247' ||
            !array_intersect($blockers,array('snmp_unavailable','ipp_unavailable')))) return null;
        if (in_array($row['monitoring'],array('not_configured','profile_unvalidated'),true) && $blockers) return null;
        $result[$row['printer_id']] = array('profile'=>$row['profile'],'monitoring'=>$row['monitoring'],'blockers'=>$blockers);
    }
    ksort($result,SORT_STRING);
    return $result;
}

function surfside_kids_print_health_receive($request) {
    $record = surfside_kids_print_service_authenticate($request);
    if (is_wp_error($record)) return $record;
    if (!$request->is_json_content_type() || strlen($request->get_body()) > 65536) {
        return new WP_Error('print_invalid_request','Expected a bounded JSON health report.',array('status'=>400));
    }
    $printers = surfside_kids_print_service_printers($record);
    if ($printers === null) return new WP_Error('print_unavailable','Printer configuration unavailable.',array('status'=>503));
    $rows = surfside_kids_validate_health_report($request->get_json_params(),$printers);
    if ($rows === null) return new WP_Error('print_invalid_request','Invalid printer health report or scope.',array('status'=>400));
    $now = time();
    $seen = array('generation'=>$record['generation'],'received_at'=>$now,'printers'=>$rows);
    // Whole snapshots replace earlier observations. Missing printers become unknown.
    // Bound repeated identical reports; changed observations are saved immediately.
    $previous = get_option(SURFSIDE_KIDS_PRINT_HEALTH,false);
    if (!is_array($previous) || ($previous['generation'] ?? '') !== $record['generation'] ||
        ($previous['printers'] ?? null) !== $rows || !is_int($previous['received_at'] ?? null) ||
        $previous['received_at'] > $now || $now-$previous['received_at'] >= 15) {
        update_option(SURFSIDE_KIDS_PRINT_HEALTH,$seen,false);
        if (get_option(SURFSIDE_KIDS_PRINT_HEALTH,false) !== $seen) {
            return new WP_Error('print_unavailable','Health report could not be recorded.',array('status'=>503));
        }
    }
    return rest_ensure_response(array('protocol_version'=>1,'accepted'=>true,'dispatch_enabled'=>false));
}

function surfside_kids_register_print_health_route() {
    register_rest_route('surfside/v1','/kids-print-service/health',array(
        'methods'=>'POST',
        'permission_callback'=>'surfside_kids_print_service_permission',
        'callback'=>'surfside_kids_print_health_receive',
    ));
}
add_action('rest_api_init','surfside_kids_register_print_health_route');

function surfside_kids_recent_observation($stamp,$now) {
    return is_int($stamp) && $stamp <= $now && $now-$stamp <= 120;
}

/** Staff-visible summary, never returns credential or raw diagnostic payload. */
function surfside_kids_print_health_status() {
    if (!surfside_kids_can_manage()) return null;
    $printers = surfside_kids_equipment_rows('printers');
    if ($printers === null) return null;
    $record = surfside_kids_print_service_credential();
    $now = time();
    $last = $record ? surfside_kids_print_service_heartbeat_record($record) : null;
    $connected = surfside_kids_recent_observation($last,$now);
    $health = get_option(SURFSIDE_KIDS_PRINT_HEALTH,false);
    $fresh = $record && is_array($health) && ($health['generation'] ?? '') === $record['generation'] &&
        surfside_kids_recent_observation($health['received_at'] ?? null,$now) &&
        is_array($health['printers'] ?? null);
    $rows = array();
    $labels = surfside_kids_health_blocker_labels();
    foreach ($printers as $printer) {
        $slug = $printer['slug'];
        $state = 'No recent health report';
        $details = array('Wait for the Mac to report this printer.');
        if (!(int)$printer['enabled']) {
            $state = 'Disabled'; $details = array('Disabled in printer configuration.');
        } elseif (!$record || !in_array($slug,$record['printers'],true)) {
            $state = 'Not authorized'; $details = array('Ask a Tools Admin to authorize this printer.');
        } elseif (!$connected) {
            $state = 'Unknown — Mac not connected'; $details = array('Check the Mac print service.');
        } elseif ($fresh && isset($health['printers'][$slug]) &&
            $health['printers'][$slug]['profile'] === $printer['profile']) {
            $observation = $health['printers'][$slug];
            $details = array();
            foreach ($observation['blockers'] as $blocker) {
                if (isset($labels[$blocker])) $details[] = $labels[$blocker];
            }
            switch ($observation['monitoring']) {
                case 'responding':
                    $state = $observation['blockers'] ? 'Not ready' : 'Ready (observed)';
                    if (!$details) $details = array('Expected model and media; printer reported idle.');
                    break;
                case 'unavailable':
                    $state = 'Status unavailable'; break;
                case 'not_configured':
                    $state = 'Not mapped on Mac'; $details = array('Configure the local printer endpoint.'); break;
                case 'profile_unvalidated':
                    $state = 'Profile not validated'; $details = array('Hardware validation is required.'); break;
            }
        }
        $rows[] = array('printer_id'=>$slug,'name'=>$printer['name'],'status'=>$state,'details'=>array_values(array_unique($details)));
    }
    return array(
        'connection'=>!$record ? 'Not paired' : ($connected ? 'Heartbeat received recently' : ($last === null ? 'No heartbeat yet' : 'Heartbeat stale')),
        'last_heartbeat'=>$last === null ? null : gmdate('Y-m-d H:i:s',$last).' UTC',
        'printers'=>$rows,
    );
}

/** Authenticated staff polling, not a public REST endpoint; nonce plus capability. */
function surfside_kids_print_health_ajax() {
    surfside_tools_prevent_cache();
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !is_user_logged_in() || !surfside_kids_can_manage() ||
        !is_ssl() || !check_ajax_referer('surfside_kids_print_health','nonce',false)) {
        wp_send_json_error(array('message'=>'Printer status unavailable.'),403);
    }
    $status = surfside_kids_print_health_status();
    if ($status === null) wp_send_json_error(array('message'=>'Printer status unavailable.'),503);
    wp_send_json_success($status);
}
add_action('wp_ajax_surfside_kids_print_health','surfside_kids_print_health_ajax');

function surfside_kids_print_health_panel() {
    if (!surfside_kids_can_manage()) return;
    $status = surfside_kids_print_health_status();
    ?>
    <section class="surfside-staff-panel" id="surfside-kids-print-health">
        <h2>Printer health</h2>
        <p><strong>Mac connection:</strong> <span data-health-connection><?php echo esc_html($status['connection'] ?? 'Status unavailable'); ?></span></p>
        <p class="surfside-staff-muted" data-health-heartbeat><?php echo esc_html($status['last_heartbeat'] ?? 'No recorded heartbeat'); ?></p>
        <div data-health-printers>
            <?php foreach (($status['printers'] ?? array()) as $row) : ?>
                <p><strong><?php echo esc_html($row['name']); ?></strong> — <?php echo esc_html($row['status']); ?><br>
                    <?php echo esc_html(implode(' ', $row['details'])); ?></p>
            <?php endforeach; ?>
        </div>
        <p class="surfside-staff-muted" data-health-poll>Automatically refreshes every 10 seconds while this page is visible.</p>
        <p class="surfside-staff-muted">Read-only observations. A ready snapshot does not authorize printing or confirm label output. A separate live-test authorization is required to send a label.</p>
    </section>
    <script>
    (function () {
        var panel = document.getElementById('surfside-kids-print-health');
        if (!panel) return;
        var endpoint = <?php echo wp_json_encode(admin_url('admin-ajax.php'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        var nonce = <?php echo wp_json_encode(wp_create_nonce('surfside_kids_print_health')); ?>;
        var connection = panel.querySelector('[data-health-connection]');
        var heartbeat = panel.querySelector('[data-health-heartbeat]');
        var printers = panel.querySelector('[data-health-printers]');
        var note = panel.querySelector('[data-health-poll]');
        var active = false, timer;
        function unavailable() {
            connection.textContent = 'Status unavailable';
            heartbeat.textContent = '';
            printers.replaceChildren();
            note.textContent = 'Unable to refresh printer status. Retrying; reload if your staff session expired.';
        }
        async function poll() {
            clearTimeout(timer);
            if (active || document.hidden) return;
            active = true;
            var controller = new AbortController();
            var timeout = setTimeout(function () { controller.abort(); }, 8000);
            try {
                var response = await fetch(endpoint, {
                    method: 'POST', credentials: 'same-origin', cache: 'no-store',
                    redirect: 'error', signal: controller.signal,
                    body: new URLSearchParams({action:'surfside_kids_print_health',nonce:nonce})
                });
                if (!response.ok) throw new Error('status');
                var result = await response.json();
                if (!result.success || !result.data || !Array.isArray(result.data.printers)) throw new Error('status');
                connection.textContent = result.data.connection;
                heartbeat.textContent = result.data.last_heartbeat || 'No recorded heartbeat';
                printers.replaceChildren();
                result.data.printers.forEach(function (row) {
                    var p = document.createElement('p'), name = document.createElement('strong');
                    name.textContent = row.name;
                    p.append(name, document.createTextNode(' — ' + row.status), document.createElement('br'), document.createTextNode(row.details.join(' ')));
                    printers.appendChild(p);
                });
                note.textContent = 'Automatically refreshes every 10 seconds while this page is visible.';
            } catch (_) { unavailable(); }
            finally {
                clearTimeout(timeout); active = false;
                if (!document.hidden) timer = setTimeout(poll,10000);
            }
        }
        document.addEventListener('visibilitychange', function () {
            if (document.hidden) {
                clearTimeout(timer); unavailable();
            } else poll();
        });
        poll();
    }());
    </script>
    <?php
}
