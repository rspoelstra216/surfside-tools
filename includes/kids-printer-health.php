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
        if ($row['monitoring'] === 'responding' && (!in_array($row['profile'],array('ql1110-dk1247','ql820nwbc-dk1234'),true) ||
            array_intersect($blockers,array('snmp_unavailable','ipp_unavailable')))) return null;
        if ($row['monitoring'] === 'unavailable' && (!in_array($row['profile'],array('ql1110-dk1247','ql820nwbc-dk1234'),true) ||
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
        $diagnostics = array();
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
            $diagnostics = array_values($observation['blockers']);
            $secondary = array('non_normal_status','non_idle_phase','ipp_not_ready');
            $specific = array_diff($diagnostics,$secondary);
            // Generic state/phase reports often follow a concrete fault.
            // Preserve all raw codes in diagnostics; never suppress an independent fault.
            $primary = $specific ? $specific : $diagnostics;
            foreach ($primary as $blocker) {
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
        $rows[] = array('printer_id'=>$slug,'name'=>$printer['name'],'status'=>$state,'details'=>array_values(array_unique($details)),'diagnostics'=>$diagnostics);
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
    $status['health_html'] = surfside_kids_print_health_html($status);
    $jobs = surfside_kids_recent_print_jobs();
    $status['queue_html'] = surfside_kids_print_history_html($jobs,array_column($status['printers'],'name','printer_id'));
    $status['queue_summary'] = surfside_kids_print_queue_summary($jobs);
    wp_send_json_success($status);
}
add_action('wp_ajax_surfside_kids_print_health','surfside_kids_print_health_ajax');

/** Translate internal observation states into concise operator-facing text. */
function surfside_kids_printer_display($row) {
    $status = $row['status'];
    $labels = array(
        'Ready (observed)'=>array('Ready','Correct label roll detected. Printer is idle.'),
        'Disabled'=>array('Disabled','Disabled in printer settings.'),
        'Unknown — Mac not connected'=>array('Unavailable','Check the print server connection.'),
        'Not authorized'=>array('Not connected','Review printer access in settings.'),
        'No recent health report'=>array('Status unavailable','Waiting for a current printer status.'),
        'Not mapped on Mac'=>array('Not configured','Ask an administrator to configure this printer.'),
        'Profile not validated'=>array('Setup required','Printer setup is incomplete.'),
    );
    $display = $labels[$status] ?? array($status,implode(' ',$row['details']));
    return array('status'=>$display[0],'message'=>$display[1],
        'tone'=>surfside_kids_status_tone($status));
}

function surfside_kids_print_health_html($status) {
    ob_start();
    $connection = $status['connection'] ?? 'Status unavailable';
    $connection_labels = array('Heartbeat received recently'=>'Connected','Heartbeat stale'=>'Connection unavailable',
        'No heartbeat yet'=>'Waiting for connection','Not paired'=>'Not configured');
    ?>
    <div class="surfside-kids-health-top">
        <div class="surfside-kids-server-status">
            <strong>Print server</strong>
            <span class="surfside-kids-status" data-tone="<?php echo esc_attr(surfside_kids_status_tone($connection)); ?>"><?php echo esc_html($connection_labels[$connection] ?? $connection); ?></span>
        </div>
        <?php if (!empty($status['last_heartbeat'])) : ?>
            <details class="surfside-kids-server-details" data-kids-disclosure="server">
                <summary>Connection details</summary>
                <p>Last seen: <?php echo esc_html(surfside_kids_local_timestamp($status['last_heartbeat'])); ?></p>
            </details>
        <?php endif; ?>
    </div>
    <div class="surfside-kids-health-grid">
        <?php foreach (($status['printers'] ?? array()) as $row) :
            $display = surfside_kids_printer_display($row); ?>
            <div class="surfside-kids-health-card" data-tone="<?php echo esc_attr($display['tone']); ?>">
                <div class="surfside-kids-printer-heading">
                    <strong><?php echo esc_html($row['name']); ?></strong>
                    <span class="surfside-kids-status" data-tone="<?php echo esc_attr($display['tone']); ?>"><?php echo esc_html($display['status']); ?></span>
                </div>
                <p class="surfside-kids-printer-message"><?php echo esc_html($display['message']); ?></p>
                <details data-kids-disclosure="<?php echo esc_attr('printer-'.$row['printer_id']); ?>">
                    <summary>Diagnostics</summary>
                    <p>Printer ID: <?php echo esc_html($row['printer_id']); ?></p>
                    <?php if (!empty($row['diagnostics'])) : ?>
                        <?php foreach ($row['diagnostics'] as $code) : ?>
                            <p><?php echo esc_html($code . ' — ' . (surfside_kids_health_blocker_labels()[$code] ?? 'Unknown status')); ?></p>
                        <?php endforeach; ?>
                    <?php else : ?>
                        <p><?php echo esc_html(implode(' ', $row['details'])); ?></p>
                    <?php endif; ?>
                </details>
            </div>
        <?php endforeach; ?>
        <?php if (empty($status['printers'])) : ?><p class="surfside-staff-muted">No printer status available.</p><?php endif; ?>
    </div>
    <?php
    return ob_get_clean();
}

function surfside_kids_print_health_panel() {
    if (!surfside_kids_can_manage()) return;
    $status = surfside_kids_print_health_status();
    ?>
    <section class="surfside-staff-panel" id="surfside-kids-print-health">
        <h2>Printer status</h2>
        <div data-health-body><?php echo surfside_kids_print_health_html($status); ?></div>
        <p class="surfside-kids-meta" data-health-poll>Updates automatically while this page is open.</p>
    </section>
    <script>
    (function () {
        var panel = document.getElementById('surfside-kids-print-health');
        if (!panel) return;
        var endpoint = <?php echo wp_json_encode(admin_url('admin-ajax.php'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        var nonce = <?php echo wp_json_encode(wp_create_nonce('surfside_kids_print_health')); ?>;
        var health = panel.querySelector('[data-health-body]');
        var note = panel.querySelector('[data-health-poll]');
        var active = false, timer, controller;
        var refreshInterval = 3000;
        var last = new WeakMap();
        function queue() { return document.querySelector('#surfside-kids-print-queue [data-job-history]'); }
        function queueNote() { return document.querySelector('#surfside-kids-print-queue [data-queue-poll]'); }
        function queueSummary(summary) {
            var node = document.querySelector('#surfside-kids-print-queue [data-queue-summary]');
            if (!node) return;
            node.textContent = summary && typeof summary.label === 'string' ? summary.label : 'Status unavailable';
            node.dataset.tone = summary && ['good','bad','pending','neutral'].includes(summary.tone) ? summary.tone : 'bad';
        }
        // Only escaped, same-origin, server-rendered fragments are inserted.
        // Never rebuild forms outside the history or interrupt focused controls.
        function replaceFragment(node, html) {
            if (!node || typeof html !== 'string' || last.get(node) === html) return true;
            var focused = node.contains(document.activeElement) ? document.activeElement : null;
            if (focused && focused.closest('form')) return false;
            var focusedDetail = focused && focused.closest('details[data-kids-disclosure]');
            var focusKey = focusedDetail ? focusedDetail.dataset.kidsDisclosure : null;
            var opened = new Set(Array.from(node.querySelectorAll('details[open][data-kids-disclosure]')).map(function (d) { return d.dataset.kidsDisclosure; }));
            var template = document.createElement('template');
            template.innerHTML = html;
            template.content.querySelectorAll('details[data-kids-disclosure]').forEach(function (d) {
                d.open = opened.has(d.dataset.kidsDisclosure);
            });
            node.replaceChildren(template.content);
            last.set(node,html);
            if (focusKey) {
                var replacement = Array.from(node.querySelectorAll('details[data-kids-disclosure]')).find(function(d){ return d.dataset.kidsDisclosure === focusKey; });
                if (replacement) replacement.querySelector('summary').focus({preventScroll:true});
            }
            return true;
        }
        function unavailable(message) {
            last.delete(health);
            health.textContent = 'Printer status unavailable.';
            note.textContent = message;
            var qn = queueNote();
            if (qn) qn.textContent = 'Print history may be out of date.';
            queueSummary(null);
        }
        async function poll() {
            clearTimeout(timer);
            if (active || document.hidden) return;
            active = true;
            controller = new AbortController();
            var timeout = setTimeout(function () { controller.abort(); },8000);
            try {
                var response = await fetch(endpoint,{
                    method:'POST',credentials:'same-origin',cache:'no-store',
                    redirect:'error',signal:controller.signal,
                    body:new URLSearchParams({action:'surfside_kids_print_health',nonce:nonce})
                });
                if (!response.ok) throw new Error('status');
                var result = await response.json();
                if (document.hidden) return;
                if (!result.success || !result.data || typeof result.data.health_html !== 'string') throw new Error('status');
                replaceFragment(health,result.data.health_html);
                note.textContent = 'Updates automatically while this page is open.';
                var qn = queueNote();
                queueSummary(result.data.queue_summary);
                if (typeof result.data.queue_html === 'string') {
                    var updated = replaceFragment(queue(),result.data.queue_html);
                    if (qn) qn.textContent = updated ? 'Print history updates automatically.' : 'History changed; refresh resumes after leaving the selected control.';
                } else if (qn) qn.textContent = 'Unable to refresh print history.';
            } catch (_) {
                if (!document.hidden) unavailable('Unable to refresh. Reload if your staff session expired.');
            } finally {
                clearTimeout(timeout); active = false; controller = null;
                if (!document.hidden) timer = setTimeout(poll,refreshInterval);
            }
        }
        document.addEventListener('visibilitychange',function () {
            if (document.hidden) {
                clearTimeout(timer);
                if (controller) controller.abort();
                unavailable('Updates paused while this page is hidden.');
            } else poll();
        });
        // The next panel must exist before the first queue update.
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded',poll,{once:true});
        else poll();
    }());
    </script>
    <?php
}
