<?php
/** Logical equipment catalog. Hardware addresses and credentials belong to the Mac. */
if (!defined('ABSPATH')) { exit; }

function surfside_kids_printer_profiles() {
    // Stable identifiers match surfside-print-service printer_profiles.py.
    // These are configuration choices, not assertions of live readiness.
    return array(
        'ql1110-dk1247'=>'Brother QL-1110NWB / DK-1247 (development)',
        'ql820nwbc-dk1234'=>'Brother QL-820NWBc / DK-1234 (hardware validation pending)',
    );
}

function surfside_kids_station_modes() {
    return array('qr_only'=>'QR display only', 'interactive'=>'QR display + interactive check-in');
}

function surfside_kids_equipment_rows($kind) {
    if (!surfside_kids_can_manage() || !in_array($kind, array('stations','printers'), true)) return null;
    global $wpdb;
    $table = surfside_kids_table_names()[$kind];
    $columns = $kind === 'stations' ? 'id,slug,name,location,enabled,mode,printer_id' : 'id,slug,name,location,enabled,profile';
    $rows = $wpdb->get_results("SELECT $columns FROM $table ORDER BY name ASC, id ASC LIMIT 101", ARRAY_A);
    return $wpdb->last_error || !is_array($rows) || count($rows) > 100 ? null : $rows;
}

function surfside_kids_equipment_id($value) {
    return is_string($value) && preg_match('/\A(?:0|[1-9][0-9]{0,17})\z/', $value) ? (int) $value : null;
}

function surfside_kids_equipment_fields($input, $kind) {
    if (!is_array($input) || !in_array($kind, array('stations','printers'), true)) return null;
    $data = array();
    foreach (array('name'=>120,'location'=>160) as $key=>$limit) {
        if (!isset($input[$key]) || !is_string($input[$key])) return null;
        $text = sanitize_text_field($input[$key]);
        $length = function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
        if ($length > $limit || ($key === 'name' && $text === '')) return null;
        $data[$key] = $text;
    }
    if (!isset($input['enabled']) || !in_array($input['enabled'], array('0','1'), true)) return null;
    $data['enabled'] = (int) $input['enabled'];
    $choice = $kind === 'stations' ? 'mode' : 'profile';
    $allowed = $kind === 'stations' ? surfside_kids_station_modes() : surfside_kids_printer_profiles();
    if (!isset($input[$choice]) || !is_string($input[$choice]) || !isset($allowed[$input[$choice]])) return null;
    $data[$choice] = $input[$choice];
    return $data;
}

function surfside_kids_save_equipment($kind, $input) {
    if (!surfside_kids_can_manage()) return 'denied';
    $data = surfside_kids_equipment_fields($input, $kind);
    if ($data === null) return 'equipment_invalid';
    $id = surfside_kids_equipment_id($input['id'] ?? null);
    if ($id === null) return 'equipment_invalid';
    $rows = surfside_kids_equipment_rows($kind);
    if ($rows === null) return 'equipment_failed';
    $formats = array('%s','%s','%d','%s');
    if ($kind === 'stations') {
        $printer_id = surfside_kids_equipment_id($input['printer_id'] ?? null);
        if ($printer_id === null) return 'equipment_invalid';
        if ($printer_id) {
            $printers = surfside_kids_equipment_rows('printers');
            if ($printers === null) return 'equipment_failed';
            if (!in_array($printer_id, array_map('intval', array_column($printers, 'id')), true)) return 'equipment_invalid';
            foreach ($rows as $row) {
                if ((int) $row['id'] !== $id && (int) $row['printer_id'] === $printer_id) return 'equipment_duplicate';
            }
        }
        // NULL allows multiple unassigned stations; the unique index prevents double assignment.
        $data['printer_id'] = $printer_id ?: null;
        $formats[] = '%d';
    }
    global $wpdb;
    $table = surfside_kids_table_names()[$kind];
    if ($id === 0) {
        if (count($rows) >= 100) return 'equipment_limit';
        $slug = $input['slug'] ?? '';
        if (!is_string($slug) || strlen($slug) > 64 || !preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug)) return 'equipment_invalid';
        if (in_array($slug, array_column($rows, 'slug'), true)) return 'equipment_duplicate';
        $data['slug'] = $slug;
        $formats[] = '%s';
        return $wpdb->insert($table, $data, $formats) === false ? 'equipment_failed' : 'equipment_saved';
    }
    if (!in_array($id, array_map('intval', array_column($rows, 'id')), true)) return 'equipment_invalid';
    // Existing slugs and records remain stable; no delete action.
    return $wpdb->update($table, $data, array('id'=>$id), $formats, array('%d')) === false ? 'equipment_failed' : 'equipment_saved';
}

function surfside_kids_station_defaults() {
    return array('kids-station-1'=>'Kids Check In Station 1', 'kids-station-2'=>'Kids Check In Station 2');
}

function surfside_kids_seed_stations() {
    if (!surfside_kids_can_manage()) return 'denied';
    $rows = surfside_kids_equipment_rows('stations');
    if ($rows === null) return 'equipment_failed';
    $missing = array_diff_key(surfside_kids_station_defaults(), array_fill_keys(array_column($rows, 'slug'), true));
    if (count($rows) + count($missing) > 100) return 'equipment_limit';
    if (!$missing) return 'equipment_unchanged';
    global $wpdb;
    $table = surfside_kids_table_names()['stations'];
    foreach ($missing as $slug=>$name) {
        $query = $wpdb->prepare("INSERT INTO $table (slug,name,location,enabled,mode,printer_id)
            VALUES (%s,%s,%s,%d,%s,NULL) ON DUPLICATE KEY UPDATE slug=slug", $slug,$name,'',0,'qr_only');
        if ($wpdb->query($query) === false) return 'equipment_failed';
    }
    return 'equipment_added';
}

function surfside_kids_handle_equipment_action($action) {
    if (!surfside_kids_can_manage()) wp_die('You do not have permission to manage stations and printers.', '', array('response'=>403));
    $nonce = $_POST['surfside_kids_equipment_nonce'] ?? '';
    if (!is_string($nonce) || !wp_verify_nonce(wp_unslash($nonce), 'surfside_kids_equipment')) {
        wp_die('Invalid or expired request. Please reload the page.', '', array('response'=>403));
    }
    if ($action === 'seed_stations') return surfside_kids_seed_stations();
    if (in_array($action, array('save_station','save_printer'), true)) {
        $input = isset($_POST['kids_equipment']) && is_array($_POST['kids_equipment']) ? wp_unslash($_POST['kids_equipment']) : array();
        // Unchecked HTML checkboxes are omitted from POST.
        if (!array_key_exists('enabled', $input)) $input['enabled'] = '0';
        return surfside_kids_save_equipment($action === 'save_station' ? 'stations' : 'printers', $input);
    }
    wp_die('Invalid action.', '', array('response'=>400));
}

function surfside_kids_equipment_form($kind, $row, $printers, $stations) {
    $id = (int) ($row['id'] ?? 0);
    $station = $kind === 'stations';
    $noun = $station ? 'station' : 'printer';
    $choice = $station ? 'mode' : 'profile';
    $choices = $station ? surfside_kids_station_modes() : surfside_kids_printer_profiles();
    ?>
    <form method="post" action="<?php echo esc_url(surfside_tools_staff_page_url('surfside-kids')); ?>">
        <?php wp_nonce_field('surfside_kids_equipment', 'surfside_kids_equipment_nonce'); ?>
        <input type="hidden" name="surfside_kids_action" value="<?php echo $station ? 'save_station' : 'save_printer'; ?>">
        <input type="hidden" name="kids_equipment[id]" value="<?php echo esc_attr($id); ?>">
        <div class="surfside-kids-equipment-fields">
            <label>Name <input type="text" name="kids_equipment[name]" maxlength="120" value="<?php echo esc_attr($row['name'] ?? ''); ?>" required></label>
            <?php if (!$id) : ?>
                <label>Stable identifier <input type="text" name="kids_equipment[slug]" maxlength="64" pattern="[a-z0-9]+(-[a-z0-9]+)*" placeholder="<?php echo $station ? 'kids-station-1' : 'kids-printer-1'; ?>" required>
                    <small><?php echo $station ? 'Unique station key.' : 'Choose a unique printer ID now; the Mac print service will use this ID when connected.'; ?> Cannot be changed later.</small></label>
            <?php else : ?>
                <p><strong>Identifier:</strong> <?php echo esc_html($row['slug']); ?></p>
            <?php endif; ?>
            <label>Location <input type="text" name="kids_equipment[location]" maxlength="160" value="<?php echo esc_attr($row['location'] ?? ''); ?>"></label>
            <label><?php echo $station ? 'Station mode' : 'Printer profile'; ?>
                <select name="kids_equipment[<?php echo esc_attr($choice); ?>]">
                    <?php foreach ($choices as $key=>$label) : ?>
                        <option value="<?php echo esc_attr($key); ?>" <?php selected($row[$choice] ?? ($station ? 'qr_only' : 'ql820nwbc-dk1234'), $key); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <?php if ($station) : ?>
                <label>Assigned printer
                    <select name="kids_equipment[printer_id]">
                        <option value="0" <?php selected((int) ($row['printer_id'] ?? 0), 0); ?>>Unassigned</option>
                        <?php foreach ($printers as $printer) :
                            $assigned_elsewhere = false;
                            foreach ($stations as $other) {
                                if ((int) $other['id'] !== $id && (int) $other['printer_id'] === (int) $printer['id']) $assigned_elsewhere = true;
                            }
                            if ($assigned_elsewhere) continue;
                            ?>
                            <option value="<?php echo esc_attr($printer['id']); ?>" <?php selected((int) ($row['printer_id'] ?? 0), (int) $printer['id']); ?>><?php echo esc_html($printer['name'] . ((int) $printer['enabled'] ? '' : ' (disabled)')); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            <?php endif; ?>
            <label class="surfside-kids-equipment-enabled">
                <input type="checkbox" name="kids_equipment[enabled]" value="1" <?php checked((int) ($row['enabled'] ?? 0), 1); ?>> Enabled
            </label>
        </div>
        <button class="surfside-staff-button-secondary" type="submit"><?php echo esc_html(($id ? 'Save ' : 'Add ') . $noun); ?></button>
    </form>
    <?php
}

function surfside_kids_equipment_panel($notice = '') {
    if (!surfside_kids_can_manage()) return;
    $printers = surfside_kids_equipment_rows('printers');
    $stations = surfside_kids_equipment_rows('stations');
    ?>
    <style>
        .surfside-kids-equipment-fields{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,220px),1fr));gap:14px;margin:14px 0;align-items:start}
        .surfside-kids-equipment-fields label{display:flex;flex-direction:column;gap:5px;font-weight:600}
        .surfside-kids-equipment-fields input,.surfside-kids-equipment-fields select{width:100%;box-sizing:border-box;padding:9px;border:1px solid #aebbc9;border-radius:7px;background:#fff;color:#071b3a}
        .surfside-kids-equipment-fields small{font-weight:400}
        .surfside-kids-equipment-fields .surfside-kids-equipment-enabled{flex-direction:row;align-items:center;gap:9px;min-height:38px}
        .surfside-kids-equipment-enabled input[type=checkbox]{width:19px;height:19px;margin:0;padding:0;accent-color:#0b4f9c}
        .surfside-kids-equipment-entry{border-top:1px solid #dce5ed;padding:16px 0}
        .surfside-kids-equipment-entry summary{cursor:pointer;font-weight:700;padding:5px 0}
    </style>
    <section class="surfside-staff-panel" id="surfside-kids-equipment">
        <h2>Stations &amp; Printers</h2>
        <?php if ($notice !== '') : ?><p role="status"><?php echo esc_html($notice); ?></p><?php endif; ?>
        <p class="surfside-staff-muted">Configuration only. Mac connection status is shown separately; printer health reporting and dispatch are not available yet. Enabled does not mean online or ready. Choose logical printer identifiers here now; the Mac will map them to physical printer IP addresses and profiles when we connect it. No macOS printer installation is required.</p>
        <?php if ($printers === null || $stations === null) : ?>
            <p role="alert">Equipment configuration could not be loaded. No changes are available.</p>
        <?php else : ?>
            <?php $by_id = array_column($printers, null, 'id'); ?>
            <h3>Check-in stations</h3>
            <p>Every station is universal for now. Group restrictions, device credentials and rotating QR codes will be added in later milestones.</p>
            <?php if (array_diff_key(surfside_kids_station_defaults(), array_fill_keys(array_column($stations, 'slug'), true))) : ?>
                <form method="post" action="<?php echo esc_url(surfside_tools_staff_page_url('surfside-kids')); ?>">
                    <?php wp_nonce_field('surfside_kids_equipment', 'surfside_kids_equipment_nonce'); ?>
                    <input type="hidden" name="surfside_kids_action" value="seed_stations">
                    <button class="surfside-staff-button-secondary" type="submit">Add default stations</button>
                    <p class="surfside-staff-muted">Kids Check In Station 1 and Kids Check In Station 2 start disabled and unassigned.</p>
                </form>
            <?php endif; ?>
            <?php foreach ($stations as $row) :
                $assigned = $by_id[$row['printer_id'] ?? 0] ?? null; ?>
                <details class="surfside-kids-equipment-entry">
                    <summary><?php echo esc_html($row['name']); ?> — <?php echo (int) $row['enabled'] ? 'Enabled' : 'Disabled'; ?></summary>
                    <p><strong>Printer:</strong> <?php echo esc_html($assigned ? $assigned['name'] . ((int) $assigned['enabled'] ? ' — configured, health unknown' : ' — disabled') : 'Unassigned'); ?></p>
                    <?php surfside_kids_equipment_form('stations', $row, $printers, $stations); ?>
                </details>
            <?php endforeach; ?>
            <?php if (count($stations) < 100) : ?>
                <details class="surfside-kids-equipment-entry"><summary>Add another station</summary>
                    <?php surfside_kids_equipment_form('stations', array(), $printers, $stations); ?>
                </details>
            <?php endif; ?>
            <h3>Printers</h3>
            <p>Register each physical printer once using a unique identifier. Assign one printer to a station; unassign it before moving it to another station.</p>
            <?php foreach ($printers as $row) : ?>
                <details class="surfside-kids-equipment-entry">
                    <summary><?php echo esc_html($row['name']); ?> — <?php echo (int) $row['enabled'] ? 'Enabled; health unknown' : 'Disabled'; ?></summary>
                    <?php surfside_kids_equipment_form('printers', $row, $printers, $stations); ?>
                </details>
            <?php endforeach; ?>
            <?php if (count($printers) < 100) : ?>
                <details class="surfside-kids-equipment-entry"><summary>Add printer</summary>
                    <?php surfside_kids_equipment_form('printers', array(), $printers, $stations); ?>
                </details>
            <?php endif; ?>
        <?php endif; ?>
    </section>
    <?php
}
