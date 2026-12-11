<?php
/**
 * Front-end Integrations UI for YouVersion.
 */
if (!defined('ABSPATH')) { exit; }

function surfside_tools_youversion_test_transient_key() {
    return 'surfside_youversion_test_' . get_current_user_id();
}

function surfside_tools_youversion_format_error($result) {
    $data = $result->get_error_data();
    $status = is_array($data) ? absint($data['status'] ?? 0) : 0;
    $message = $result->get_error_message();
    return $status ? 'HTTP ' . $status . ' — ' . $message : $message;
}

function surfside_tools_youversion_settings_handle_post() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['surfside_youversion_settings_action'])) return;
    if (!(function_exists('surfside_tools_staff_has_permission') ? surfside_tools_staff_has_permission('youversion_integration') : current_user_can('manage_options'))) return;
    if (empty($_POST['surfside_youversion_settings_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['surfside_youversion_settings_nonce'])), 'surfside_youversion_settings')) return;

    $action = sanitize_key(wp_unslash($_POST['surfside_youversion_settings_action']));
    $referer = wp_get_referer() ?: home_url('/dashboard/settings/');

    if ($action === 'test' || $action === 'passage_test') {
        $previous = get_transient(surfside_tools_youversion_test_transient_key());
        $previous = is_array($previous) ? $previous : array();

        if ($action === 'passage_test') {
            $passage = function_exists('surfside_tools_youversion_request') ? surfside_tools_youversion_request('bibles/3034/passages/JHN.3.16') : new WP_Error('surfside_youversion_client_missing', 'YouVersion client is unavailable.');
            $version = function_exists('surfside_tools_youversion_request') ? surfside_tools_youversion_request('bibles/3034') : new WP_Error('surfside_youversion_client_missing', 'YouVersion client is unavailable.');
            if (is_wp_error($passage)) {
                $test = array_merge($previous, array('success' => false, 'message' => surfside_tools_youversion_format_error($passage)));
            } elseif (is_wp_error($version)) {
                $test = array_merge($previous, array('success' => false, 'message' => surfside_tools_youversion_format_error($version)));
            } else {
                $test = array_merge($previous, array(
                    'success' => true,
                    'message' => 'YouVersion passage proof successful.',
                    'proof' => array(
                        'reference' => trim((string)($passage['reference'] ?? 'John 3:16')),
                        'content' => trim(wp_strip_all_tags((string)($passage['content'] ?? ''))),
                        'version' => trim((string)($version['localized_abbreviation'] ?? $version['abbreviation'] ?? 'BSB')),
                        'title' => trim((string)($version['localized_title'] ?? $version['title'] ?? 'Berean Standard Bible')),
                        'copyright' => trim(wp_strip_all_tags((string)($version['copyright'] ?? $version['promotional_content'] ?? ''))),
                        'deep_link' => esc_url_raw((string)($version['youversion_deep_link'] ?? '')),
                    ),
                ));
            }
        } else {
            $result = function_exists('surfside_tools_youversion_request') ? surfside_tools_youversion_request('bibles', array('language_ranges[]' => 'en')) : new WP_Error('surfside_youversion_client_missing', 'YouVersion client is unavailable.');
            if (is_wp_error($result)) {
                $test = array_merge($previous, array('success' => false, 'message' => surfside_tools_youversion_format_error($result)));
            } else {
                $bibles = isset($result['data']) && is_array($result['data']) ? $result['data'] : array();
                $versions = array();
                foreach ($bibles as $bible) {
                    if (!is_array($bible)) continue;
                    $abbr = trim((string)($bible['abbreviation'] ?? $bible['localized_abbreviation'] ?? ''));
                    $title = trim((string)($bible['title'] ?? $bible['localized_title'] ?? ''));
                    if ($abbr === '' && $title === '') continue;
                    $versions[] = array('abbreviation' => $abbr, 'title' => $title);
                }
                $test = array_merge($previous, array(
                    'success' => true,
                    'message' => 'YouVersion connection successful.',
                    'count' => isset($result['total_size']) ? absint($result['total_size']) : count($versions),
                    'versions' => array_slice($versions, 0, 20),
                ));
            }
        }
        set_transient(surfside_tools_youversion_test_transient_key(), $test, 5 * MINUTE_IN_SECONDS);
        wp_safe_redirect(add_query_arg('youversion_tested', '1', $referer) . '#surfside-youversion');
        exit;
    }

    if ($action !== 'save') return;
    $current = trim((string)get_option('surfside_tools_youversion_app_key', ''));
    $incoming = trim((string)wp_unslash($_POST['youversion_app_key'] ?? ''));
    $clear = !empty($_POST['clear_youversion_app_key']);
    if ($clear) delete_option('surfside_tools_youversion_app_key');
    elseif ($incoming !== '') update_option('surfside_tools_youversion_app_key', sanitize_text_field($incoming), false);
    elseif ($current === '') {
        $legacy = function_exists('surfside_tools_app_settings') ? surfside_tools_app_settings() : array();
        $legacy_key = trim((string)($legacy['youversion_app_key'] ?? ''));
        if ($legacy_key !== '') update_option('surfside_tools_youversion_app_key', sanitize_text_field($legacy_key), false);
    }
    $legacy = function_exists('surfside_tools_app_settings') ? surfside_tools_app_settings() : array();
    if (is_array($legacy) && array_key_exists('youversion_app_key', $legacy)) {
        $legacy['youversion_app_key'] = '';
        update_option('surfside_tools_app_settings', $legacy, false);
    }
    wp_safe_redirect(add_query_arg('youversion_saved', '1', $referer) . '#surfside-youversion');
    exit;
}
add_action('template_redirect', 'surfside_tools_youversion_settings_handle_post', 5);

function surfside_tools_youversion_settings_panel() {
    if (!is_user_logged_in() || !(function_exists('surfside_tools_staff_has_permission') ? surfside_tools_staff_has_permission('youversion_integration') : current_user_can('manage_options'))) return '';

    $configured = function_exists('surfside_tools_youversion_is_configured') && surfside_tools_youversion_is_configured();
    $test = get_transient(surfside_tools_youversion_test_transient_key());
    ob_start(); ?>
    <details id="surfside-youversion" class="surfside-front-settings-card surfside-integration-card surfside-youversion-settings-card">
        <summary><span>YouVersion</span><span class="surfside-integration-status <?php echo $configured ? 'is-configured' : ''; ?>"><?php echo $configured ? 'Configured' : 'Not configured'; ?></span></summary>
        <div class="surfside-integration-body">
            <p class="surfside-front-description">Scripture API credential and connection status.</p>
            <?php if (isset($_GET['youversion_saved'])) : ?><div class="surfside-front-settings-notice surfside-front-settings-success surfside-youversion-notice">YouVersion settings saved.</div><?php endif; ?>
            <?php if (is_array($test)) : ?>
                <div class="surfside-front-settings-notice <?php echo !empty($test['success']) ? 'surfside-front-settings-success' : 'surfside-front-settings-error'; ?> surfside-youversion-notice"><?php echo esc_html($test['message'] ?? 'YouVersion test completed.'); ?><?php if (!empty($test['success']) && !empty($test['count'])) : ?> Accessible Bible versions: <?php echo esc_html(number_format_i18n(absint($test['count']))); ?>.<?php endif; ?></div>
                <?php if (!empty($test['versions']) && is_array($test['versions'])) : ?>
                    <details class="surfside-youversion-diagnostic surfside-youversion-versions"><summary>Available versions <span><?php echo esc_html(number_format_i18n(count($test['versions']))); ?></span></summary><div class="surfside-youversion-diagnostic-body"><ul><?php foreach ($test['versions'] as $version) : ?><li><?php echo esc_html(trim(($version['abbreviation'] ?? '') . (($version['abbreviation'] ?? '') && ($version['title'] ?? '') ? ' — ' : '') . ($version['title'] ?? ''))); ?></li><?php endforeach; ?></ul></div></details>
                <?php endif; ?>
                <?php if (!empty($test['proof']) && is_array($test['proof'])) : $proof = $test['proof']; ?>
                    <details class="surfside-youversion-diagnostic surfside-youversion-proof"><summary>Verse proof <span><?php echo esc_html(($proof['reference'] ?? 'John 3:16') . ' · ' . ($proof['version'] ?? 'BSB')); ?></span></summary><div class="surfside-youversion-diagnostic-body"><p><?php echo esc_html($proof['content'] ?? ''); ?></p><?php if (!empty($proof['copyright'])) : ?><small><?php echo esc_html($proof['copyright']); ?></small><?php endif; ?><?php if (!empty($proof['deep_link'])) : ?><a href="<?php echo esc_url($proof['deep_link']); ?>" target="_blank" rel="noopener">Open version in YouVersion ↗</a><?php endif; ?></div></details>
                <?php endif; ?>
            <?php endif; ?>
            <form method="post" class="surfside-youversion-form"><?php wp_nonce_field('surfside_youversion_settings', 'surfside_youversion_settings_nonce'); ?><label class="screen-reader-text" for="surfside-youversion-app-key">YouVersion App Key</label><div class="surfside-youversion-row"><input id="surfside-youversion-app-key" type="password" autocomplete="new-password" name="youversion_app_key" value="" placeholder="<?php echo $configured ? 'App Key saved — enter a new key to replace' : 'Paste YouVersion App Key'; ?>"><button type="submit" name="surfside_youversion_settings_action" value="save" class="surfside-front-primary-button surfside-youversion-button">Save YouVersion Settings</button><?php if ($configured) : ?><button type="submit" name="surfside_youversion_settings_action" value="test" class="surfside-front-secondary-button surfside-youversion-button">Test Connection</button><button type="submit" name="surfside_youversion_settings_action" value="passage_test" class="surfside-front-secondary-button surfside-youversion-button">Test Verse</button><?php endif; ?></div><div class="surfside-youversion-meta"><span>Test checks licensed versions; Verse verifies John 3:16 text + attribution. The saved key is never displayed.</span><?php if ($configured) : ?><label><input type="checkbox" name="clear_youversion_app_key" value="1"> Remove key on Save</label><?php endif; ?></div></form>
        </div>
    </details>
    <style>#surfside-youversion{scroll-margin-top:24px}.surfside-youversion-notice{margin:12px 0 0!important;padding:9px 11px!important;font-size:.92rem}.surfside-youversion-form{margin-top:14px}.surfside-youversion-row{display:grid;grid-template-columns:minmax(220px,1fr) auto auto auto;gap:8px;align-items:center}.surfside-youversion-row input{width:100%;box-sizing:border-box;padding:9px 11px;border:1px solid #9aa9b8;border-radius:7px;font:inherit}.surfside-youversion-button{width:auto!important;min-width:0!important;margin:0!important;padding:9px 14px!important;white-space:nowrap}.surfside-youversion-meta{display:flex;justify-content:space-between;gap:16px;flex-wrap:wrap;margin-top:7px;color:#65758a;font-size:.82rem}.surfside-youversion-meta label{white-space:nowrap}.surfside-youversion-diagnostic{margin-top:8px;border:1px solid #d8e0e7;border-radius:8px;background:#f8fafc;overflow:hidden;font-size:.9rem}.surfside-youversion-diagnostic summary{display:flex;align-items:center;gap:8px;padding:9px 11px;cursor:pointer;font-weight:650;color:#334155;list-style:none}.surfside-youversion-diagnostic summary::-webkit-details-marker{display:none}.surfside-youversion-diagnostic summary:before{content:'›';display:inline-block;font-size:1.15rem;line-height:1;color:#64748b;transition:transform .15s ease}.surfside-youversion-diagnostic[open] summary:before{transform:rotate(90deg)}.surfside-youversion-diagnostic summary span{margin-left:auto;font-size:.8rem;font-weight:600;color:#64748b}.surfside-youversion-diagnostic[open] summary{border-bottom:1px solid #e2e8f0}.surfside-youversion-diagnostic-body{padding:10px 12px;background:#fff}.surfside-youversion-versions ul{columns:2;column-gap:28px;margin:0;padding-left:20px}.surfside-youversion-proof p{margin:0 0 8px}.surfside-youversion-proof small{display:block;color:#65758a;line-height:1.35}.surfside-youversion-proof a{display:inline-block;margin-top:7px;font-size:.88rem}@media(max-width:680px){.surfside-youversion-row{grid-template-columns:1fr auto auto auto}.surfside-youversion-row input{grid-column:1/-1}.surfside-youversion-meta{display:block}.surfside-youversion-meta label{display:block;margin-top:5px}.surfside-youversion-versions ul{columns:1}.surfside-youversion-diagnostic summary span{margin-left:0}.surfside-youversion-diagnostic summary{flex-wrap:wrap}}</style>
    <?php
    return ob_get_clean();
}
