<?php
/** Synthetic development queue. No transport, credentials, public endpoints or child data. */
if (!defined('ABSPATH')) { exit; }

function surfside_kids_print_job_id_valid($value) {
    return is_string($value) && preg_match('/\A[0-9a-f]{32}\z/', $value) === 1;
}

/** Legacy protocol/simulation stays development-only; live tests support both measured profiles. */
function surfside_kids_test_printers($kind = 'synthetic_test') {
    if (!surfside_kids_can_manage()) return null;
    $rows = surfside_kids_equipment_rows('printers');
    if ($rows === null) return null;
    return array_values(array_filter($rows, static function ($row) use ($kind) {
        return (int) $row['enabled'] === 1 && ($kind === 'live_test' ?
            surfside_kids_live_profile_supported($row['profile']) : $row['profile'] === 'ql1110-dk1247');
    }));
}

function surfside_kids_print_job($job_id) {
    if (!surfside_kids_can_manage() || !surfside_kids_print_job_id_valid($job_id)) return null;
    global $wpdb;
    $table = surfside_kids_table_names()['print_jobs'];
    return $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE job_id = %s", $job_id), ARRAY_A);
}

function surfside_kids_recent_print_jobs() {
    if (!surfside_kids_can_manage()) return null;
    global $wpdb;
    $table = surfside_kids_table_names()['print_jobs'];
    $rows = $wpdb->get_results("SELECT * FROM $table ORDER BY (active_printer_id IS NOT NULL) DESC, created_at DESC, job_id DESC LIMIT 150", ARRAY_A);
    return $wpdb->last_error || !is_array($rows) ? null : $rows;
}

function surfside_kids_pending_print_job($printer_id) {
    if (!surfside_kids_can_manage()) return null;
    global $wpdb;
    $table = surfside_kids_table_names()['print_jobs'];
    return $wpdb->get_row($wpdb->prepare("SELECT job_id FROM $table WHERE active_printer_id = %d", $printer_id), ARRAY_A);
}

/** Form request ID doubles as the durable, opaque idempotency key. */
function surfside_kids_queue_test_print($job_id, $printer_id, $kind = 'synthetic_test', $label_count = 1) {
    if (!surfside_kids_can_manage()) return 'denied';
    if (!in_array($kind, array('synthetic_test','protocol_test','live_test'), true) || !surfside_kids_print_job_id_valid($job_id) || !is_int($printer_id) || $printer_id < 1) return 'print_invalid';
    if ($kind === 'live_test' && (!surfside_kids_can_configure_module() || !is_ssl())) return 'denied';
    if (!surfside_kids_live_count_supported($label_count) || ($kind !== 'live_test' && $label_count !== 1)) return 'print_invalid';
    global $wpdb;
    $prior = surfside_kids_print_job($job_id);
    if ($wpdb->last_error) return 'print_failed';
    if ($prior !== null) {
        return (int) $prior['printer_id'] === $printer_id && $prior['kind'] === $kind && (int)$prior['label_count'] === $label_count ? 'print_duplicate' : 'print_invalid';
    }
    $printers = surfside_kids_test_printers($kind);
    if ($printers === null) return 'print_failed';
    $printer = null;
    foreach ($printers as $row) {
        if ((int) $row['id'] === $printer_id) { $printer = $row; break; }
    }
    if ($printer === null) return 'print_invalid';
    if ($kind !== 'synthetic_test') {
        $credential = surfside_kids_print_service_credential();
        if (!$credential || !in_array($printer['slug'],$credential['printers'],true)) return 'print_invalid';
    }
    $pending = surfside_kids_pending_print_job($printer_id);
    if ($wpdb->last_error) return 'print_failed';
    if ($pending !== null) return 'print_busy';
    $now = gmdate('Y-m-d H:i:s');
    $table = surfside_kids_table_names()['print_jobs'];
    // Legacy and protocol-only rows remain non-dispatchable. Only a fresh
    // explicit live_test request is eligible for the separate live contract.
    $data = array(
        'job_id'=>$job_id, 'printer_id'=>$printer_id, 'printer_slug'=>$printer['slug'],
        'profile'=>$printer['profile'], 'kind'=>$kind, 'label_count'=>$label_count,
        'state'=>'queued', 'dispatch_eligible'=>$kind === 'live_test' ? 1 : 0, 'active_printer_id'=>$printer_id,
        'created_at'=>$now, 'updated_at'=>$now, 'reason'=>$kind === 'live_test' ? 'live_test_requested' : ($kind === 'protocol_test' ? 'protocol_only' : 'development_only'),
        'claim_id'=>null, 'claim_generation'=>null, 'live_evidence'=>null,
    );
    $result = $wpdb->insert($table, $data, array('%s','%d','%s','%s','%s','%d','%s','%d','%d','%s','%s','%s','%s','%s','%s'));
    if ($result === 1) return $kind === 'live_test' ? 'print_live_queued' : ($kind === 'protocol_test' ? 'print_protocol_queued' : 'print_queued');
    // Unique job and active-printer keys make concurrent duplicate submissions safe.
    $prior = surfside_kids_print_job($job_id);
    if ($wpdb->last_error) return 'print_failed';
    if ($prior !== null) return (int) $prior['printer_id'] === $printer_id && $prior['kind'] === $kind && (int)$prior['label_count'] === $label_count ? 'print_duplicate' : 'print_invalid';
    $pending = surfside_kids_pending_print_job($printer_id);
    if ($wpdb->last_error) return 'print_failed';
    return $pending !== null ? 'print_busy' : 'print_failed';
}

/** No cancellation of submitted, uncertain, or future dispatchable jobs here. */
function surfside_kids_cancel_test_print($job_id) {
    if (!surfside_kids_can_manage()) return 'denied';
    if (!surfside_kids_print_job_id_valid($job_id)) return 'print_invalid';
    global $wpdb;
    $row = surfside_kids_print_job($job_id);
    if ($wpdb->last_error) return 'print_failed';
    if (!$row || !in_array($row['kind'],array('synthetic_test','protocol_test'),true) || (int) $row['dispatch_eligible'] !== 0) return 'print_invalid';
    if ($row['state'] === 'cancelled') return 'print_cancelled';
    if ($row['state'] !== 'queued' && !($row['kind'] === 'protocol_test' && $row['state'] === 'claimed')) return 'print_invalid';
    $table = surfside_kids_table_names()['print_jobs'];
    $result = $wpdb->update($table,
        array('state'=>'cancelled','active_printer_id'=>null,'updated_at'=>gmdate('Y-m-d H:i:s'),'reason'=>'operator_cancelled'),
        array('job_id'=>$job_id,'state'=>$row['state'],'dispatch_eligible'=>0,'kind'=>$row['kind']),
        array('%s','%d','%s','%s'), array('%s','%s','%d','%s'));
    if ($result === 1) return 'print_cancelled';
    if ($result === false) return 'print_failed';
    $row = surfside_kids_print_job($job_id);
    return !$wpdb->last_error && $row && $row['state'] === 'cancelled' && (int) $row['dispatch_eligible'] === 0 ? 'print_cancelled' : 'print_failed';
}

function surfside_kids_handle_print_queue_action($action) {
    if (!surfside_kids_can_manage()) wp_die('You do not have permission to manage test print jobs.', '', array('response'=>403));
    $id = $_POST['print_job_id'] ?? null;
    $nonce = $_POST['surfside_kids_print_nonce'] ?? null;
    if (!is_string($id) || !surfside_kids_print_job_id_valid(wp_unslash($id)) || !is_string($nonce)) {
        wp_die('Invalid print request.', '', array('response'=>400));
    }
    $id = wp_unslash($id);
    if (!in_array($action, array('queue_test_print','queue_protocol_test','queue_live_test','queue_family_test','cancel_live_test','cancel_test_print'), true) ||
        !wp_verify_nonce(wp_unslash($nonce), 'surfside_kids_' . $action . '_' . $id)) {
        wp_die('Invalid or expired print request. Reload the page.', '', array('response'=>403));
    }
    if ($action === 'cancel_test_print') return surfside_kids_cancel_test_print($id);
    if ($action === 'cancel_live_test') return surfside_kids_cancel_live_test($id);
    if ($action === 'queue_family_test') return ($_POST['confirm_live_test'] ?? '') === '1' ? surfside_kids_queue_family_test($id) : 'print_invalid';
    if ($action === 'queue_live_test' && (!surfside_kids_can_configure_module() || !is_ssl() || ($_POST['confirm_live_test'] ?? '') !== '1')) return 'print_invalid';
    $raw = $_POST['print_printer_id'] ?? null;
    $printer_id = surfside_kids_equipment_id(is_string($raw) ? wp_unslash($raw) : null);
    $count = $_POST['print_label_count'] ?? '1';
    if (!is_string($count) || !in_array($count,array('1','2','3'),true)) return 'print_invalid';
    return $printer_id === null ? 'print_invalid' : surfside_kids_queue_test_print($id, $printer_id, $action === 'queue_live_test' ? 'live_test' : ($action === 'queue_protocol_test' ? 'protocol_test' : 'synthetic_test'), (int)$count);
}

function surfside_kids_print_queue_form_fields($action, $id) {
    ?>
    <input type="hidden" name="surfside_kids_action" value="<?php echo esc_attr($action); ?>">
    <input type="hidden" name="print_job_id" value="<?php echo esc_attr($id); ?>">
    <input type="hidden" name="surfside_kids_print_nonce" value="<?php echo esc_attr(wp_create_nonce('surfside_kids_' . $action . '_' . $id)); ?>">
    <?php
}

/** Compact status labels; raw state and identifiers remain available in details. */
function surfside_kids_print_job_display($job) {
    $labels = array('queued'=>'Queued','claimed'=>'Claimed','sending'=>'Sending',
        'submitted'=>'Submitted','completed'=>'Completed','simulated'=>'Simulated',
        'uncertain'=>'Uncertain','cancelled'=>'Cancelled');
    $kind = array('live_test'=>'Test print','family_test'=>'Family test print','protocol_test'=>'Simulated test','synthetic_test'=>'Development test');
    return array('status'=>$labels[$job['state']] ?? 'Unknown',
        'kind'=>$kind[$job['kind']] ?? 'Print job');
}

function surfside_kids_print_job_row($job,$names,$url) {
    $display = surfside_kids_print_job_display($job);
    $id = $job['job_id'];
    $name = $names[$job['printer_slug']] ?? $job['printer_slug'];
    ?>
    <div class="surfside-kids-job">
        <div class="surfside-kids-job-main">
            <div>
                <strong><?php echo esc_html($name); ?></strong>
                <div class="surfside-kids-meta"><?php echo esc_html($display['kind'].' · '.(int)($job['label_count'] ?? 1).' label(s) · '.surfside_kids_local_timestamp($job['created_at'])); ?></div>
            </div>
            <span class="surfside-kids-status" data-tone="<?php echo esc_attr(surfside_kids_status_tone($display['status'])); ?>"><?php echo esc_html($display['status']); ?></span>
        </div>
        <?php if ($job['state'] === 'uncertain') : ?>
            <p role="alert">Inspect the printer and reconcile this job before creating another.</p>
        <?php endif; ?>
        <?php if (in_array($job['kind'],array('live_test','family_test'),true) && surfside_kids_can_configure_module() && is_ssl() && in_array($job['state'],array('queued','claimed'),true)) : ?>
            <form method="post" action="<?php echo esc_url($url); ?>">
                <?php surfside_kids_print_queue_form_fields('cancel_live_test',$id); ?>
                <button type="submit" class="surfside-staff-button-secondary">Cancel</button>
            </form>
        <?php elseif ((int)$job['dispatch_eligible'] === 0 && (($job['state'] === 'queued' && in_array($job['kind'],array('synthetic_test','protocol_test'),true)) || ($job['kind'] === 'protocol_test' && $job['state'] === 'claimed'))) : ?>
            <form method="post" action="<?php echo esc_url($url); ?>">
                <?php surfside_kids_print_queue_form_fields('cancel_test_print',$id); ?>
                <button type="submit" class="surfside-staff-button-secondary">Cancel</button>
            </form>
        <?php endif; ?>
        <details data-kids-disclosure="<?php echo esc_attr($id); ?>">
            <summary>Details</summary>
            <p>Job ID: <?php echo esc_html($id); ?></p>
            <p>Printer ID: <?php echo esc_html($job['printer_slug']); ?></p>
            <p>Profile: <?php echo esc_html($job['profile']); ?></p>
            <p>Updated: <?php echo esc_html(surfside_kids_local_timestamp($job['updated_at'])); ?></p>
            <p>Reason: <?php echo esc_html($job['reason']); ?></p>
            <?php if ($job['state'] === 'completed' && in_array($job['kind'],array('live_test','family_test'),true)) : ?><p>Output verified by IPP: <?php echo esc_html((string)(int)($job['label_count'] ?? 1)); ?> label(s).</p><?php endif; ?>
        </details>
    </div>
    <?php
}

/** Render the same bounded history for the initial page and authenticated refresh. */
function surfside_kids_print_history_html($jobs,$names) {
    if (!surfside_kids_can_manage() || !is_array($jobs)) return null;
    $url = surfside_kids_dashboard_url();
    $active = array(); $history = array();
    foreach ($jobs as $job) {
        if ($job['active_printer_id'] !== null) $active[] = $job;
        else $history[] = $job;
    }
    ob_start();
    ?>
    <h3>Active jobs</h3>
    <?php if (!$active) : ?><p class="surfside-staff-muted">No pending print jobs.</p><?php endif; ?>
    <?php foreach ($active as $job) surfside_kids_print_job_row($job,$names,$url); ?>
    <h3>Recent history</h3>
    <?php if (!$history) : ?><p class="surfside-staff-muted">No completed or cancelled tests yet.</p><?php endif; ?>
    <?php foreach (array_slice($history,0,5) as $job) surfside_kids_print_job_row($job,$names,$url); ?>
    <?php if (count($history) > 5) : ?>
        <details class="surfside-kids-job-history" data-kids-disclosure="older-history">
            <summary>Older jobs (<?php echo esc_html((string)(count($history)-5)); ?>)</summary>
            <?php foreach (array_slice($history,5) as $job) surfside_kids_print_job_row($job,$names,$url); ?>
        </details>
    <?php endif; ?>
    <?php
    return ob_get_clean();
}

/** The collapsed queue still communicates active work and unresolved results. */
function surfside_kids_print_queue_summary($jobs) {
    if (!is_array($jobs)) return array('label'=>'Status unavailable','tone'=>'bad');
    $active = 0; $uncertain = 0;
    foreach ($jobs as $job) {
        if ($job['active_printer_id'] === null) continue;
        $active++;
        if ($job['state'] === 'uncertain') $uncertain++;
    }
    if ($uncertain) return array('label'=>$uncertain === 1 ? '1 job needs attention' : $uncertain.' jobs need attention','tone'=>'bad');
    if ($active) return array('label'=>$active === 1 ? '1 active job' : $active.' active jobs','tone'=>'pending');
    return array('label'=>'No pending jobs','tone'=>'neutral');
}

function surfside_kids_test_print_form($printers) {
    ?>
    <form method="post" class="surfside-kids-test-form" action="<?php echo esc_url(surfside_kids_dashboard_url()); ?>">
        <?php surfside_kids_print_queue_form_fields('queue_live_test',bin2hex(random_bytes(16))); ?>
        <label>Printer
            <select name="print_printer_id" required>
                <?php foreach ($printers as $printer) : ?>
                    <option value="<?php echo esc_attr($printer['id']); ?>"><?php echo esc_html($printer['name']); ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Test labels
            <select name="print_label_count" required>
                <option value="1">Single child label</option>
                <option value="2">Two child labels</option>
                <option value="3">Two child labels + guardian tag</option>
            </select>
        </label>
        <button type="submit" name="confirm_live_test" value="1" class="surfside-staff-button">Test print</button>
    </form>
    <?php
}

function surfside_kids_print_queue_panel($notice = '') {
    if (!surfside_kids_can_manage()) return;
    $printers = surfside_kids_test_printers('live_test');
    $jobs = surfside_kids_recent_print_jobs();
    $all = surfside_kids_equipment_rows('printers');
    $record = surfside_kids_print_service_credential();
    $authorized = $record['printers'] ?? array();
    $choices = array_values(array_filter($printers ?? array(),static function($row) use ($authorized) {
        return in_array($row['slug'],$authorized,true);
    }));
    $summary = surfside_kids_print_queue_summary($jobs);
    ?>
    <section class="surfside-staff-panel" id="surfside-kids-print-queue">
        <?php if ($notice !== '') : ?><p role="status"><?php echo esc_html($notice); ?></p><?php endif; ?>
        <details class="surfside-kids-queue-disclosure">
            <summary>
                <span class="surfside-kids-queue-heading">Print queue</span>
                <span data-queue-summary class="surfside-kids-status" data-tone="<?php echo esc_attr($summary['tone']); ?>"><?php echo esc_html($summary['label']); ?></span>
            </summary>
            <?php if ($printers === null || $jobs === null || $all === null) : ?>
                <p role="alert">Print queue could not be loaded. Reload this page before submitting a test.</p>
            <?php elseif (surfside_kids_can_configure_module() && is_ssl()) : ?>
                <?php if ($choices) : ?>
                    <?php surfside_kids_test_print_form($choices); ?>
                    <?php surfside_kids_family_print_requests_panel(); ?>
                <?php else : ?>
                    <p class="surfside-staff-muted">No test printer available. <a href="<?php echo esc_url(surfside_kids_dashboard_url('settings')); ?>">Review settings</a>.</p>
                <?php endif; ?>
            <?php endif; ?>
            <p class="surfside-kids-meta" data-queue-poll>Print history updates automatically.</p>
            <div data-job-history>
                <?php
                if ($jobs !== null && $all !== null) {
                    echo surfside_kids_print_history_html($jobs,array_column($all,'name','slug'));
                } else { ?><p role="alert">Print history unavailable.</p><?php }
                ?>
            </div>
        </details>
    </section>
    <?php
}
