<?php
/** Admin-only Twilio Verify configuration. No verification sends or messaging in this module. */
if (!defined('ABSPATH')) { exit; }

const SURFSIDE_TOOLS_TWILIO_VERIFY_OPTION = 'surfside_tools_twilio_verify_credentials';

function surfside_tools_twilio_verify_admin() {
    return is_ssl() && is_user_logged_in() && current_user_can('manage_options');
}

function surfside_tools_twilio_verify_valid($config) {
    if (!is_array($config)) return false;
    foreach (array('account_sid'=>'AC','key_sid'=>'SK','service_sid'=>'VA') as $field=>$prefix) {
        if (!is_string($config[$field] ?? null) || !preg_match('/\A'.$prefix.'[0-9a-fA-F]{32}\z/',$config[$field])) return false;
    }
    $secret=$config['key_secret'] ?? null;
    return is_string($secret) && preg_match('/\A[A-Za-z0-9_-]{16,128}\z/',$secret)===1;
}

function surfside_tools_twilio_verify_credentials() {
    $config=get_option(SURFSIDE_TOOLS_TWILIO_VERIFY_OPTION,array());
    return surfside_tools_twilio_verify_valid($config) ? $config : null;
}

/** Explicit read-only test; never expose provider response, credentials, or send a code. */
function surfside_tools_twilio_verify_test() {
    if (!surfside_tools_twilio_verify_admin()) return false;
    $config=surfside_tools_twilio_verify_credentials();
    if ($config===null) return false;
    $response=wp_remote_get('https://verify.twilio.com/v2/Services/'.rawurlencode($config['service_sid']),array(
        'timeout'=>10,'redirection'=>0,
        'headers'=>array('Authorization'=>'Basic '.base64_encode($config['key_sid'].':'.$config['key_secret']),'Accept'=>'application/json'),
    ));
    if (is_wp_error($response) || (int)wp_remote_retrieve_response_code($response)!==200) return false;
    $body=json_decode(wp_remote_retrieve_body($response),true);
    return is_array($body) && ($body['sid'] ?? null)===$config['service_sid'] && ($body['account_sid'] ?? null)===$config['account_sid'];
}

function surfside_tools_twilio_verify_handle_post() {
    if (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST' || !isset($_POST['surfside_twilio_verify_action'])) return '';
    if (!surfside_tools_twilio_verify_admin()) return surfside_tools_frontend_settings_notice('Administrator HTTPS access is required.','error');
    $action=$_POST['surfside_twilio_verify_action'];
    $nonce=$_POST['surfside_twilio_verify_nonce'] ?? '';
    if (!is_string($action) || !is_string($nonce) || !wp_verify_nonce(wp_unslash($nonce),'surfside_twilio_verify')) return surfside_tools_frontend_settings_notice('Security check failed. Refresh and try again.','error');
    $action=wp_unslash($action);
    if ($action==='test') {
        return surfside_tools_twilio_verify_test()
            ? surfside_tools_frontend_settings_notice('Twilio Verify service and account confirmed. No text message was sent.')
            : surfside_tools_frontend_settings_notice('Twilio Verify connection could not be confirmed. Check the saved credentials, account and service, then try again.','error');
    }
    if ($action==='remove') {
        delete_option(SURFSIDE_TOOLS_TWILIO_VERIFY_OPTION);
        return surfside_tools_twilio_verify_credentials()===null
            ? surfside_tools_frontend_settings_notice('Saved Twilio Verify credentials removed.')
            : surfside_tools_frontend_settings_notice('Credential removal could not be confirmed.','error');
    }
    if ($action!=='save') return '';
    $config=array();
    foreach (array('account_sid','key_sid','service_sid','key_secret') as $field) {
        $value=$_POST['surfside_twilio_'.$field] ?? '';
        if (!is_string($value)) return surfside_tools_frontend_settings_notice('Invalid Twilio configuration.','error');
        $config[$field]=trim(wp_unslash($value));
    }
    $existing=surfside_tools_twilio_verify_credentials();
    if ($config['key_secret']==='' && $existing!==null && $config['key_sid']===$existing['key_sid'] && $config['account_sid']===$existing['account_sid']) {
        $config['key_secret']=$existing['key_secret'];
    }
    if (!surfside_tools_twilio_verify_valid($config)) return surfside_tools_frontend_settings_notice('Enter valid Account, API Key and Verify Service SIDs and the corresponding API Key Secret.','error');
    update_option(SURFSIDE_TOOLS_TWILIO_VERIFY_OPTION,$config,false);
    return surfside_tools_twilio_verify_credentials()===$config
        ? surfside_tools_frontend_settings_notice('Twilio Verify configuration saved. Use Test Connection to verify access.')
        : surfside_tools_frontend_settings_notice('Twilio Verify configuration could not be saved.','error');
}

function surfside_tools_twilio_verify_panel() {
    if (!surfside_tools_twilio_verify_admin()) return '';
    $config=surfside_tools_twilio_verify_credentials();
    ob_start(); ?>
    <details id="surfside-twilio-verify" class="surfside-front-settings-card surfside-integration-card">
        <summary><span>Twilio — Surfside Kids Verify</span><span class="surfside-integration-status <?php echo $config!==null?'is-configured':''; ?>"><?php echo $config!==null?'Configured':'Not configured'; ?></span></summary>
        <div class="surfside-integration-body">
            <p class="surfside-staff-muted">Prepare phone verification for existing-family linking. This configuration does not enable SMS delivery or alter check-in or account permissions.</p>
            <form method="post" autocomplete="off">
                <?php wp_nonce_field('surfside_twilio_verify','surfside_twilio_verify_nonce'); ?>
                <input type="hidden" name="surfside_twilio_verify_action" value="save">
                <?php foreach (array('account_sid'=>'Account SID (AC…)','key_sid'=>'API Key SID (SK…)','service_sid'=>'Verify Service SID (VA…)') as $field=>$label) : ?>
                    <label for="surfside-twilio-<?php echo esc_attr($field); ?>"><strong><?php echo esc_html($label); ?></strong></label>
                    <input id="surfside-twilio-<?php echo esc_attr($field); ?>" type="text" name="surfside_twilio_<?php echo esc_attr($field); ?>" value="<?php echo esc_attr($config[$field] ?? ''); ?>" maxlength="34" required autocomplete="off" spellcheck="false">
                <?php endforeach; ?>
                <label for="surfside-twilio-key-secret"><strong>API Key Secret</strong></label>
                <input id="surfside-twilio-key-secret" name="surfside_twilio_key_secret" type="password" value="" maxlength="128" autocomplete="new-password" placeholder="<?php echo $config!==null?'Saved — leave blank to keep the same key':'Paste API Key Secret'; ?>">
                <p class="surfside-front-description">Use a dedicated API key, not the account Auth Token. Credentials are stored server-side in a non-autoloaded WordPress database option. The secret is never displayed again; protect database backups.</p>
                <p><button type="submit" class="surfside-front-primary-button">Save Twilio Verify Settings</button></p>
            </form>
            <?php if ($config!==null) : ?>
                <div class="surfside-integration-actions">
                <form method="post">
                    <?php wp_nonce_field('surfside_twilio_verify','surfside_twilio_verify_nonce'); ?>
                    <input type="hidden" name="surfside_twilio_verify_action" value="test">
                    <p><button type="submit" class="surfside-front-secondary-button">Test Connection</button></p>
                </form>
                <form method="post" onsubmit="return confirm('Remove the saved Twilio Verify credentials? Phone verification will be unavailable until configured again.');">
                    <?php wp_nonce_field('surfside_twilio_verify','surfside_twilio_verify_nonce'); ?>
                    <input type="hidden" name="surfside_twilio_verify_action" value="remove">
                    <p><button type="submit" class="surfside-front-delete-button">Remove saved credentials</button></p>
                </form>
                </div>
            <?php endif; ?>
            <p><a href="https://console.twilio.com/" target="_blank" rel="noopener noreferrer">Open Twilio Console</a></p>
        </div>
    </details>
    <?php return ob_get_clean();
}
