<?php
/** Church Settings information-architecture and shared integration support. */
if (!defined('ABSPATH')) { exit; }

function surfside_tools_church_settings_shared_save() {
    if (
        ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' ||
        empty($_POST['surfside_church_integrations_action'])
    ) {
        return '';
    }
    $can_giving = function_exists('surfside_tools_staff_has_permission')
        ? surfside_tools_staff_has_permission('giving') : current_user_can('manage_options');
    $can_turnstile = function_exists('surfside_tools_staff_has_permission')
        ? surfside_tools_staff_has_permission('turnstile') : current_user_can('manage_options');
    if (!$can_giving && !$can_turnstile) {
        return '<div class="surfside-front-settings-notice surfside-front-settings-error">You do not have permission to change integration settings.</div>';
    }
    $nonce = isset($_POST['surfside_church_integrations_nonce']) ? sanitize_text_field(wp_unslash($_POST['surfside_church_integrations_nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'surfside_church_integrations_save')) {
        return '<div class="surfside-front-settings-notice surfside-front-settings-error">Security check failed. Please refresh and try again.</div>';
    }

    // Explicit individual actions cannot change another integration. Legacy
    // combined forms still work, but only for fields actually submitted.
    $action = is_string($_POST['surfside_church_integrations_action']) ? $_POST['surfside_church_integrations_action'] : '';
    if (!in_array($action, array('save_giving','save_turnstile','save_shared_integrations'), true)) return '';
    $save_giving = $action === 'save_giving' || ($action === 'save_shared_integrations' && array_key_exists('giving_url', $_POST));
    $save_turnstile = $action === 'save_turnstile' || ($action === 'save_shared_integrations' && array_key_exists('turnstile_site_key', $_POST));
    if (($action === 'save_giving' && !$can_giving) || ($action === 'save_turnstile' && !$can_turnstile)) {
        return '<div class="surfside-front-settings-notice surfside-front-settings-error">You do not have permission to change these settings.</div>';
    }
    if ($save_giving && $can_giving && isset($_POST['giving_url']) && is_string($_POST['giving_url'])) {
        $app = function_exists('surfside_tools_app_settings') ? surfside_tools_app_settings() : array();
        $app['giving_url'] = esc_url_raw(trim((string) wp_unslash($_POST['giving_url'] ?? '')));
        update_option('surfside_tools_app_settings', $app);
    }
    if ($save_turnstile && $can_turnstile && isset($_POST['turnstile_site_key']) && is_string($_POST['turnstile_site_key'])) {
        $contact = get_option('surfside_tools_contact_settings', array());
        $contact = is_array($contact) ? $contact : array();
        $contact['recipients'] = is_array($contact['recipients'] ?? null) ? $contact['recipients'] : array();
        $contact['turnstile_site_key'] = sanitize_text_field(wp_unslash($_POST['turnstile_site_key'] ?? ''));
        $secret = isset($_POST['turnstile_secret_key']) && is_string($_POST['turnstile_secret_key']) ? sanitize_text_field(wp_unslash($_POST['turnstile_secret_key'])) : '';
        if ($secret !== '') $contact['turnstile_secret_key'] = $secret;
        update_option('surfside_tools_contact_settings', $contact);
    }

    $label = $action === 'save_giving' ? 'Giving settings saved.' : ($action === 'save_turnstile' ? 'Turnstile settings saved.' : 'Integration settings saved.');
    return '<div class="surfside-front-settings-notice surfside-front-settings-success">' . esc_html($label) . '</div>';
}

function surfside_tools_church_settings_shared_integrations_panel() {
    $can_giving = function_exists('surfside_tools_staff_has_permission')
        ? surfside_tools_staff_has_permission('giving') : current_user_can('manage_options');
    $can_turnstile = function_exists('surfside_tools_staff_has_permission')
        ? surfside_tools_staff_has_permission('turnstile') : current_user_can('manage_options');
    if (!$can_giving && !$can_turnstile) return '';
    $app = function_exists('surfside_tools_app_settings') ? surfside_tools_app_settings() : array();
    $giving_url = esc_url($app['giving_url'] ?? '');
    $contact = function_exists('surfside_tools_contact_settings') ? surfside_tools_contact_settings() : array();
    $site_key = sanitize_text_field($contact['turnstile_site_key'] ?? '');
    $has_secret = !empty($contact['turnstile_secret_key']);
    $giving_status = $giving_url ? 'Configured' : 'Not configured';
    $turnstile_status = ($site_key && $has_secret) ? 'Configured' : 'Not configured';

    ob_start();
    ?>
    <?php if ($can_giving) : ?>
    <form method="post" class="surfside-shared-integrations-form">
        <?php wp_nonce_field('surfside_church_integrations_save', 'surfside_church_integrations_nonce'); ?>
        <input type="hidden" name="surfside_church_integrations_action" value="save_giving">
        <details id="surfside-giving" class="surfside-front-settings-card surfside-integration-card">
            <summary><span>Giving</span><span class="surfside-integration-status <?php echo $giving_url ? 'is-configured' : ''; ?>"><?php echo esc_html($giving_status); ?></span></summary>
            <div class="surfside-integration-body">
                <p class="surfside-staff-muted">Secure giving destination used by the website and mobile app.</p>
                <label for="surfside-integrations-giving"><strong>Giving Form URL</strong></label>
                <input id="surfside-integrations-giving" name="giving_url" type="url" value="<?php echo esc_attr($giving_url); ?>" placeholder="https://give.tithe.ly/?formId=...">
                <p class="surfside-front-description">Use the direct Tithely Giving Form URL, not the kiosk URL or embed code.</p>
                <div class="surfside-integration-actions"><button type="submit" class="surfside-front-primary-button">Save Giving Settings</button></div>
            </div>
        </details>
    </form>
    <?php endif; ?>
    <?php if ($can_turnstile) : ?>
    <form method="post" class="surfside-shared-integrations-form">
        <?php wp_nonce_field('surfside_church_integrations_save', 'surfside_church_integrations_nonce'); ?>
        <input type="hidden" name="surfside_church_integrations_action" value="save_turnstile">
        <details id="surfside-turnstile" class="surfside-front-settings-card surfside-integration-card">
            <summary><span>Cloudflare Turnstile</span><span class="surfside-integration-status <?php echo ($site_key && $has_secret) ? 'is-configured' : ''; ?>"><?php echo esc_html($turnstile_status); ?></span></summary>
            <div class="surfside-integration-body">
                <p class="surfside-staff-muted">Bot protection for public Surfside contact forms.</p>
                <label for="surfside-integrations-turnstile-site"><strong>Site key</strong></label>
                <input id="surfside-integrations-turnstile-site" name="turnstile_site_key" type="text" value="<?php echo esc_attr($site_key); ?>" autocomplete="off">
                <label for="surfside-integrations-turnstile-secret"><strong>Secret key</strong></label>
                <input id="surfside-integrations-turnstile-secret" name="turnstile_secret_key" type="password" value="" autocomplete="new-password" placeholder="<?php echo $has_secret ? 'Saved — leave blank to keep current secret' : 'Enter Turnstile secret key'; ?>">
                <p class="surfside-front-description">The secret remains server-side and is never exposed in the public form or mobile app.</p>
                <div class="surfside-integration-actions"><button type="submit" class="surfside-front-primary-button">Save Turnstile Settings</button></div>
            </div>
        </details>
    </form>
    <?php endif; ?>
    <?php
    return ob_get_clean();
}

