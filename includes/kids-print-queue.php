<?php
/** Synthetic development queue. No transport, credentials, public endpoints or child data. */
if (!defined('ABSPATH')) { exit; }

function surfside_kids_print_job_id_valid($value) {
    return is_string($value) && preg_match('/\A[0-9a-f]{32}\z/', $value) === 1;
}

/** Only the hardware-tested development profile is selectable in this phase. */
function surfside_kids_test_printers() {
    if (!surfside_kids_can_manage()) return null;
    $rows = surfside_kids_equipment_rows('printers');
    if ($rows === null) return null;
    return array_values(array_filter($rows, static function ($row) {
        return (int) $row['enabled'] === 1 && $row['profile'] === 'ql1110-dk1247';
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
function surfside_kids_queue_test_print($job_id, $printer_id, $kind = 'synthetic_test') {
    if (!surfside_kids_can_manage()) return 'denied';
    if (!in_array($kind, array('synthetic_test','protocol_test','live_test'), true) || !surfside_kids_print_job_id_valid($job_id) || !is_int($printer_id) || $printer_id < 1) return 'print_invalid';
    if ($kind === 'live_test' && (!surfside_kids_can_configure_module() || !is_ssl())) return 'denied';
    global $wpdb;
    $prior = surfside_kids_print_job($job_id);
    if ($wpdb->last_error) return 'print_failed';
    if ($prior !== null) {
        return (int) $prior['printer_id'] === $printer_id && $prior['kind'] === $kind ? 'print_duplicate' : 'print_invalid';
    }
    $printers = surfside_kids_test_printers();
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
        'profile'=>$printer['profile'], 'kind'=>$kind, 'label_count'=>1,
        'state'=>'queued', 'dispatch_eligible'=>$kind === 'live_test' ? 1 : 0, 'active_printer_id'=>$printer_id,
        'created_at'=>$now, 'updated_at'=>$now, 'reason'=>$kind === 'live_test' ? 'live_test_requested' : ($kind === 'protocol_test' ? 'protocol_only' : 'development_only'),
        'claim_id'=>null, 'claim_generation'=>null, 'live_evidence'=>null,
    );
    $result = $wpdb->insert($table, $data, array('%s','%d','%s','%s','%s','%d','%s','%d','%d','%s','%s','%s','%s','%s','%s'));
    if ($result === 1) return $kind === 'live_test' ? 'print_live_queued' : ($kind === 'protocol_test' ? 'print_protocol_queued' : 'print_queued');
    // Unique job and active-printer keys make concurrent duplicate submissions safe.
    $prior = surfside_kids_print_job($job_id);
    if ($wpdb->last_error) return 'print_failed';
    if ($prior !== null) return (int) $prior['printer_id'] === $printer_id && $prior['kind'] === $kind ? 'print_duplicate' : 'print_invalid';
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
    if (!in_array($action, array('queue_test_print','queue_protocol_test','queue_live_test','cancel_live_test','cancel_test_print'), true) ||
        !wp_verify_nonce(wp_unslash($nonce), 'surfside_kids_' . $action . '_' . $id)) {
        wp_die('Invalid or expired print request. Reload the page.', '', array('response'=>403));
    }
    if ($action === 'cancel_test_print') return surfside_kids_cancel_test_print($id);
    if ($action === 'cancel_live_test') return surfside_kids_cancel_live_test($id);
    if ($action === 'queue_live_test' && (!surfside_kids_can_configure_module() || !is_ssl() || ($_POST['confirm_live_test'] ?? '') !== '1')) return 'print_invalid';
    $raw = $_POST['print_printer_id'] ?? null;
    $printer_id = surfside_kids_equipment_id(is_string($raw) ? wp_unslash($raw) : null);
    return $printer_id === null ? 'print_invalid' : surfside_kids_queue_test_print($id, $printer_id, $action === 'queue_live_test' ? 'live_test' : ($action === 'queue_protocol_test' ? 'protocol_test' : 'synthetic_test'));
}

function surfside_kids_print_queue_form_fields($action, $id) {
    ?>
    <input type="hidden" name="surfside_kids_action" value="<?php echo esc_attr($action); ?>">
    <input type="hidden" name="print_job_id" value="<?php echo esc_attr($id); ?>">
    <input type="hidden" name="surfside_kids_print_nonce" value="<?php echo esc_attr(wp_create_nonce('surfside_kids_' . $action . '_' . $id)); ?>">
    <?php
}

function surfside_kids_print_queue_panel($notice = '') {
    if (!surfside_kids_can_manage()) return;
    $printers = surfside_kids_test_printers();
    $jobs = surfside_kids_recent_print_jobs();
    $url = surfside_tools_staff_page_url('surfside-kids');
    ?>
    <section class="surfside-staff-panel" id="surfside-kids-print-queue">
        <h2>Print queue</h2>
        <p>Protocol tests never consume paper. Physical test requests are separate and limited to a single synthetic label on the validated development printer. A compatible opt-in Mac worker is required; old workers cannot claim or print them.</p>
        <?php if ($notice !== '') : ?><p role="status"><?php echo esc_html($notice); ?></p><?php endif; ?>
        <?php if ($printers === null || $jobs === null) : ?>
            <p role="alert">Print queue could not be loaded. No changes are available.</p>
        <?php else : ?>
            <?php if (!$printers) : ?>
                <p class="surfside-staff-muted">Enable a printer with the QL-1110NWB development profile to create a synthetic test request.</p>
            <?php else : ?>
                <form method="post" action="<?php echo esc_url($url); ?>">
                    <?php surfside_kids_print_queue_form_fields('queue_protocol_test', bin2hex(random_bytes(16))); ?>
                    <label>Test printer
                        <select name="print_printer_id" required>
                            <?php foreach ($printers as $printer) : ?>
                                <option value="<?php echo esc_attr($printer['id']); ?>"><?php echo esc_html($printer['name'].' ('.$printer['slug'].')'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <button type="submit" class="surfside-staff-button-secondary">Queue protocol test (no paper)</button>
                </form>
            <?php endif; ?>
            <?php if ($printers && surfside_kids_can_configure_module() && is_ssl()) : ?>
                <h3>Physical test — one label</h3>
                <form method="post" action="<?php echo esc_url($url); ?>">
                    <?php surfside_kids_print_queue_form_fields('queue_live_test', bin2hex(random_bytes(16))); ?>
                    <label>Test printer <select name="print_printer_id" required>
                        <?php foreach ($printers as $printer) : ?>
                            <option value="<?php echo esc_attr($printer['id']); ?>"><?php echo esc_html($printer['name'].' ('.$printer['slug'].')'); ?></option>
                        <?php endforeach; ?>
                    </select></label>
                    <label><input type="checkbox" name="confirm_live_test" value="1" required> I authorize printing one synthetic test label (uses paper).</label>
                    <button type="submit" class="surfside-staff-button-secondary">Queue physical test</button>
                </form>
            <?php endif; ?>
            <h3>Recent jobs</h3>
            <p class="surfside-staff-muted">Pending requests first, followed by recent history (up to 150 requests). Timestamps are UTC. One pending test per printer. Physical jobs that may have reached the printer must be reconciled, not retried.</p>
            <?php if (!$jobs) : ?><p>No print requests yet.</p><?php endif; ?>
            <?php foreach ($jobs as $job) : ?>
                <div style="border-top:1px solid #dce5ed;padding:12px 0">
                    <p><strong><?php echo esc_html($job['printer_slug']); ?></strong> — <?php echo esc_html($job['kind'] === 'live_test' ? surfside_kids_live_test_status($job) : ($job['kind'] === 'protocol_test' ? ($job['state'] === 'simulated' ? 'Simulated result — no labels printed' : ucfirst($job['state']).' (protocol test)') : ($job['state'] === 'queued' && (int) $job['dispatch_eligible'] === 0 ? 'Queued (development only)' : ucfirst($job['state'])))); ?></p>
                    <p class="surfside-staff-muted"><?php echo esc_html($job['created_at'].' UTC · '.$job['label_count'].' test label · ID '.$job['job_id']); ?></p>
                    <?php if ($job['kind'] === 'live_test' && surfside_kids_can_configure_module() && is_ssl() && in_array($job['state'],array('queued','claimed'),true)) : ?>
                        <form method="post" action="<?php echo esc_url($url); ?>">
                            <?php surfside_kids_print_queue_form_fields('cancel_live_test', $job['job_id']); ?>
                            <button type="submit" class="surfside-staff-button-secondary">Cancel before sending</button>
                        </form>
                    <?php endif; ?>
                    <?php if ((int) $job['dispatch_eligible'] === 0 && (($job['state'] === 'queued' && in_array($job['kind'],array('synthetic_test','protocol_test'),true)) || ($job['kind'] === 'protocol_test' && $job['state'] === 'claimed'))) : ?>
                        <form method="post" action="<?php echo esc_url($url); ?>">
                            <?php surfside_kids_print_queue_form_fields('cancel_test_print', $job['job_id']); ?>
                            <button type="submit" class="surfside-staff-button-secondary">Cancel non-printing test</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>
    <?php
}
