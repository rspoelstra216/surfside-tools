<?php
/** Staff-only ministry group configuration. No attendance or public publishing. */
if (!defined('ABSPATH')) { exit; }

function surfside_kids_group_defaults() {
    return array(
        'nursery'=>array('name'=>'Nursery','eligibility_guidance'=>'Birth–age 5','requires_label'=>1,'requires_guardian_pickup'=>1,'sort_order'=>10),
        'kids-cove'=>array('name'=>'Kids Cove','eligibility_guidance'=>'Elementary and middle school','requires_label'=>1,'requires_guardian_pickup'=>1,'sort_order'=>20),
        'youth-group'=>array('name'=>'Youth Group','eligibility_guidance'=>'Ages 13–18','requires_label'=>0,'requires_guardian_pickup'=>0,'sort_order'=>30),
    );
}

/** Read the bounded configuration catalog only for authorized administrators. */
function surfside_kids_groups() {
    if (!surfside_kids_can_manage()) return null;
    global $wpdb;
    $table = surfside_kids_table_names()['groups'];
    $rows = $wpdb->get_results("SELECT id, slug, name, eligibility_guidance, location, requires_label, requires_guardian_pickup, enabled, sort_order FROM $table ORDER BY sort_order ASC, id ASC LIMIT 101", ARRAY_A);
    if ($wpdb->last_error || !is_array($rows) || count($rows) > 100) return null;
    return $rows;
}

/** Validate rather than silently truncate or normalize identifiers. */
function surfside_kids_group_fields($input) {
    $data = array();
    foreach (array('name'=>120,'eligibility_guidance'=>255,'location'=>160) as $key=>$limit) {
        if (!isset($input[$key]) || !is_string($input[$key])) return null;
        $text = sanitize_text_field($input[$key]);
        $length = function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
        if ($length > $limit || ($key === 'name' && $text === '')) return null;
        $data[$key] = $text;
    }
    if (!isset($input['sort_order']) || !is_string($input['sort_order'])
        || !preg_match('/\A[0-9]{1,4}\z/', $input['sort_order'])) return null;
    $data['sort_order'] = (int) $input['sort_order'];
    foreach (array('requires_label','requires_guardian_pickup','enabled') as $key) {
        if (!isset($input[$key]) || !is_string($input[$key]) || !in_array($input[$key], array('0','1'), true)) return null;
        $data[$key] = (int) $input[$key];
    }
    return $data;
}

/** Add only absent defaults; never overwrite configuration or reactivate a group. */
function surfside_kids_add_default_groups() {
    if (!surfside_kids_can_manage()) return 'denied';
    $rows = surfside_kids_groups();
    if ($rows === null) return 'groups_failed';
    $existing = array_column($rows, 'slug');
    $defaults = array_diff_key(surfside_kids_group_defaults(), array_fill_keys($existing, true));
    if (count($rows) + count($defaults) > 100) return 'groups_limit';
    if (!$defaults) return 'groups_unchanged';
    global $wpdb;
    $table = surfside_kids_table_names()['groups'];
    foreach ($defaults as $slug=>$fields) {
        // Unique slug prevents duplicate rows if two administrators seed concurrently.
        // No existing row is updated, including on a unique-key collision.
        $query = $wpdb->prepare("INSERT INTO $table (slug,name,eligibility_guidance,location,requires_label,requires_guardian_pickup,enabled,sort_order)
            VALUES (%s,%s,%s,%s,%d,%d,%d,%d) ON DUPLICATE KEY UPDATE slug=slug",
            $slug, $fields['name'], $fields['eligibility_guidance'], '',
            $fields['requires_label'], $fields['requires_guardian_pickup'], 0, $fields['sort_order']);
        if ($wpdb->query($query) === false) return 'groups_failed';
    }
    return 'groups_added';
}

function surfside_kids_save_group($input) {
    if (!surfside_kids_can_manage()) return 'denied';
    if (!is_array($input)) return 'groups_invalid';
    $data = surfside_kids_group_fields($input);
    if ($data === null) return 'groups_invalid';
    $id = $input['id'] ?? '';
    if (!is_string($id) || !preg_match('/\A(?:0|[1-9][0-9]{0,17})\z/', $id)) return 'groups_invalid';
    $id = (int) $id;
    $rows = surfside_kids_groups();
    if ($rows === null) return 'groups_failed';
    global $wpdb;
    $table = surfside_kids_table_names()['groups'];
    $formats = array('%s','%s','%s','%d','%d','%d','%d');
    if ($id === 0) {
        if (count($rows) >= 100) return 'groups_limit';
        $slug = $input['slug'] ?? '';
        if (!is_string($slug) || !preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug) || strlen($slug) > 64) return 'groups_invalid';
        if (in_array($slug, array_column($rows, 'slug'), true)) return 'groups_duplicate';
        $data['slug'] = $slug;
        $formats[] = '%s';
        return $wpdb->insert($table, $data, $formats) === false ? 'groups_failed' : 'groups_saved';
    }
    if (!in_array($id, array_map('intval', array_column($rows, 'id')), true)) return 'groups_invalid';
    // Stable identifiers cannot be renamed or deleted through this interface.
    return $wpdb->update($table, $data, array('id'=>$id), $formats, array('%d')) === false ? 'groups_failed' : 'groups_saved';
}

function surfside_kids_handle_group_action($action) {
    if (!surfside_kids_can_manage()) wp_die('You do not have permission to manage ministry groups.', '', array('response'=>403));
    $nonce = $_POST['surfside_kids_groups_nonce'] ?? '';
    if (!is_string($nonce) || !wp_verify_nonce(wp_unslash($nonce), 'surfside_kids_groups')) {
        wp_die('Invalid or expired request. Please reload the page.', '', array('response'=>403));
    }
    if ($action === 'seed_groups') return surfside_kids_add_default_groups();
    if ($action === 'save_group') {
        $input = isset($_POST['kids_group']) && is_array($_POST['kids_group']) ? wp_unslash($_POST['kids_group']) : array();
        return surfside_kids_save_group($input);
    }
    wp_die('Invalid action.', '', array('response'=>400));
}

function surfside_kids_group_form($row) {
    $id = (int) ($row['id'] ?? 0);
    $prefix = 'kids-group-' . $id;
    ?>
    <form method="post" action="<?php echo esc_url(surfside_tools_staff_page_url('surfside-kids')); ?>" class="surfside-kids-group-form">
        <?php wp_nonce_field('surfside_kids_groups', 'surfside_kids_groups_nonce'); ?>
        <input type="hidden" name="surfside_kids_action" value="save_group">
        <input type="hidden" name="kids_group[id]" value="<?php echo esc_attr($id); ?>">
        <div class="surfside-kids-group-fields">
            <label for="<?php echo esc_attr($prefix); ?>-name">Group name
                <input id="<?php echo esc_attr($prefix); ?>-name" type="text" name="kids_group[name]" maxlength="120" value="<?php echo esc_attr($row['name'] ?? ''); ?>" required>
            </label>
            <?php if (!$id) : ?>
                <label for="<?php echo esc_attr($prefix); ?>-slug">Stable identifier
                    <input id="<?php echo esc_attr($prefix); ?>-slug" type="text" name="kids_group[slug]" maxlength="64" pattern="[a-z0-9]+(-[a-z0-9]+)*" placeholder="example-group" required>
                    <small>Lowercase letters, numbers and hyphens. Cannot be changed later.</small>
                </label>
            <?php else : ?>
                <p><strong>Identifier:</strong> <?php echo esc_html($row['slug']); ?></p>
            <?php endif; ?>
            <label>Age / grade guidance
                <input type="text" name="kids_group[eligibility_guidance]" maxlength="255" value="<?php echo esc_attr($row['eligibility_guidance'] ?? ''); ?>">
            </label>
            <label>Location
                <input type="text" name="kids_group[location]" maxlength="160" value="<?php echo esc_attr($row['location'] ?? ''); ?>">
            </label>
            <label>Display order
                <input type="number" name="kids_group[sort_order]" min="0" max="9999" step="1" value="<?php echo esc_attr($row['sort_order'] ?? 40); ?>" required>
            </label>
            <?php foreach (array('requires_label'=>'Child label required','requires_guardian_pickup'=>'Verified guardian pickup required') as $key=>$label) : ?>
                <label><?php echo esc_html($label); ?>
                    <select name="kids_group[<?php echo esc_attr($key); ?>]">
                        <option value="1" <?php selected((int) ($row[$key] ?? 1), 1); ?>>Yes</option>
                        <option value="0" <?php selected((int) ($row[$key] ?? ($key === 'enabled' ? 0 : 1)), 0); ?>>No</option>
                    </select>
                </label>
            <?php endforeach; ?>
            <fieldset class="surfside-kids-enabled"><legend>Group enabled</legend>
                <label><input type="radio" name="kids_group[enabled]" value="1" <?php checked((int) ($row['enabled'] ?? 0), 1); ?>> Yes</label>
                <label><input type="radio" name="kids_group[enabled]" value="0" <?php checked((int) ($row['enabled'] ?? 0), 0); ?>> No</label>
            </fieldset>
        </div>
        <button class="surfside-staff-button-secondary" type="submit"><?php echo $id ? 'Save group' : 'Add group'; ?></button>
    </form>
    <?php
}

function surfside_kids_groups_panel($notice = '') {
    if (!surfside_kids_can_manage()) return;
    $rows = surfside_kids_groups();
    ?>
    <style>
        .surfside-kids-group-fields{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,220px),1fr));gap:14px;margin:14px 0;align-items:start}
        .surfside-kids-group-fields label{display:flex;flex-direction:column;gap:5px;font-weight:600}
        .surfside-kids-group-fields input,.surfside-kids-group-fields select{width:100%;box-sizing:border-box;padding:9px;border:1px solid #aebbc9;border-radius:7px;background:#fff;color:#071b3a}
        .surfside-kids-group-fields small{font-weight:400}
        .surfside-kids-enabled{border:0;margin:0;padding:0;min-width:0;display:flex;gap:16px}
        .surfside-kids-enabled legend{font-weight:600;margin-bottom:5px}
        .surfside-kids-group-fields .surfside-kids-enabled label{flex-direction:row;align-items:center;min-height:38px}
        .surfside-kids-enabled input[type=radio]{width:auto;margin:0;padding:0;accent-color:#0b4f9c}
        .surfside-kids-group-entry{border-top:1px solid #dce5ed;padding:16px 0}
        .surfside-kids-group-entry summary{cursor:pointer;font-weight:700;padding:5px 0}
    </style>
    <section class="surfside-staff-panel" id="surfside-kids-groups">
        <h2>Ministry groups</h2>
        <?php if ($notice !== '') : ?><p role="status"><?php echo esc_html($notice); ?></p><?php endif; ?>
        <p class="surfside-staff-muted">Configure attendance groups independently of public ministry listings. Age and grade guidance is informational. Changes do not activate live check-in, and service schedules will be managed separately.</p>
        <?php if ($rows === null) : ?>
            <p role="alert">Group configuration could not be loaded. No changes are available.</p>
        <?php else : ?>
            <?php if (array_diff_key(surfside_kids_group_defaults(), array_fill_keys(array_column($rows, 'slug'), true))) : ?>
                <form method="post" action="<?php echo esc_url(surfside_tools_staff_page_url('surfside-kids')); ?>">
                    <?php wp_nonce_field('surfside_kids_groups', 'surfside_kids_groups_nonce'); ?>
                    <input type="hidden" name="surfside_kids_action" value="seed_groups">
                    <p>Add any missing Nursery, Kids Cove and Youth Group defaults. New defaults start disabled; existing groups are unchanged.</p>
                    <button class="surfside-staff-button-secondary" type="submit">Add default groups</button>
                </form>
            <?php endif; ?>
            <?php if (!$rows) : ?><p>No groups configured yet.</p><?php endif; ?>
            <?php foreach ($rows as $row) : ?>
                <details class="surfside-kids-group-entry">
                    <summary><?php echo esc_html($row['name']); ?> — <?php echo (int) $row['enabled'] === 1 ? 'Enabled' : 'Disabled'; ?></summary>
                    <?php surfside_kids_group_form($row); ?>
                </details>
            <?php endforeach; ?>
            <?php if (count($rows) < 100) : ?>
                <details class="surfside-kids-group-entry"><summary>Add another group</summary>
                    <?php surfside_kids_group_form(array()); ?>
                </details>
            <?php endif; ?>
            <p class="surfside-staff-muted">Disable groups rather than deleting them. Labels and pickup policies are configuration only until attendance workflows are implemented.</p>
        <?php endif; ?>
    </section>
    <?php
}
