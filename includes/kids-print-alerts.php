<?php
/** Opt-in operational email alerts, independent of congregation push notifications. */
if (!defined('ABSPATH')) { exit; }

const SURFSIDE_KIDS_PRINT_ALERT_CONFIG = 'surfside_kids_print_alert_config';
const SURFSIDE_KIDS_PRINT_ALERT_STATE = 'surfside_kids_print_alert_state';
const SURFSIDE_KIDS_PRINT_ALERT_CRON = 'surfside_kids_print_alert_tick';
const SURFSIDE_KIDS_PRINT_ALERT_INTERVAL = 'surfside_kids_print_alert_minute';

function surfside_kids_print_alert_config() {
    $config=get_option(SURFSIDE_KIDS_PRINT_ALERT_CONFIG,array());
    return is_array($config) ? array(
        'enabled'=>($config['enabled'] ?? false)===true,
        'email'=>is_string($config['email'] ?? null) ? $config['email'] : '',
    ) : array('enabled'=>false,'email'=>'');
}

function surfside_kids_print_alert_schedules($schedules) {
    $schedules[SURFSIDE_KIDS_PRINT_ALERT_INTERVAL]=array('interval'=>60,'display'=>'Surfside Kids print monitoring (one minute)');
    return $schedules;
}
add_filter('cron_schedules','surfside_kids_print_alert_schedules');

function surfside_kids_print_alert_schedule() {
    $config=surfside_kids_print_alert_config();
    if (!$config['enabled'] || !is_email($config['email'])) return;
    if (!wp_next_scheduled(SURFSIDE_KIDS_PRINT_ALERT_CRON)) {
        wp_schedule_event(time()+60,SURFSIDE_KIDS_PRINT_ALERT_INTERVAL,SURFSIDE_KIDS_PRINT_ALERT_CRON);
    }
}
add_action('init','surfside_kids_print_alert_schedule');

function surfside_kids_print_alert_deactivate() {
    wp_clear_scheduled_hook(SURFSIDE_KIDS_PRINT_ALERT_CRON);
    delete_option(SURFSIDE_KIDS_PRINT_ALERT_STATE);
}

/** Serialize settings changes and cron delivery across requests. A failed lock
 * skips the check; never send mail if ownership is uncertain. MySQL releases
 * the advisory lock on connection close, including after a fatal error.
 */
function surfside_kids_print_alert_lock($work,$wait=0) {
    global $wpdb;
    $key=hash('sha256',DB_NAME.':'.$wpdb->options.':surfside-kids-print-alert');
    $locked=$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,%d)',$key,$wait));
    if ($wpdb->last_error || (string)$locked!=='1') return false;
    try {
        // These options are non-autoloaded. Read the current state after lock acquisition.
        foreach (array(SURFSIDE_KIDS_PRINT_ALERT_CONFIG,SURFSIDE_KIDS_PRINT_ALERT_STATE,
                       SURFSIDE_KIDS_PRINT_CREDENTIAL,SURFSIDE_KIDS_PRINT_HEARTBEAT) as $option) {
            wp_cache_delete($option,'options');
        }
        wp_cache_delete('notoptions','options');
        return $work();
    } finally {
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$key));
    }
}

/** Pure transition: a five-minute grace period after enabling or changing
 * credentials; one offline transition; recovery only from a fresh heartbeat.
 * No inference of individual printer readiness from connection presence.
 */
function surfside_kids_print_alert_transition($state,$generation,$last,$now) {
    if (!is_array($state) || ($state['generation'] ?? null)!==$generation ||
        !is_int($state['since'] ?? null) || $state['since']>$now ||
        !is_bool($state['offline'] ?? null)) {
        $state=array('generation'=>$generation,'since'=>$now,'offline'=>false,
                     'offline_at'=>null,'delivery'=>'none');
    }
    if (!is_int($last) || $last>$now || $last<0) $last=null;
    $event=null;
    if (!$state['offline'] && $now-max($state['since'],$last ?? 0)>=300) {
        $state['offline']=true;
        $state['offline_at']=$now;
        $event='offline';
    } elseif ($state['offline'] && is_int($state['offline_at'] ?? null) &&
              $last!==null && $last>=$state['offline_at'] && $now-$last<=120) {
        $state['offline']=false;
        $state['offline_at']=null;
        $event='recovered';
    }
    if ($event!==null) {
        $state['delivery']='pending';
        $state['last_event']=$event;
        $state['last_event_at']=$now;
    }
    return array($state,$event);
}

function surfside_kids_print_alert_tick() {
    surfside_kids_print_alert_lock(function() {
        $config=surfside_kids_print_alert_config();
        $record=surfside_kids_print_service_credential();
        if (!$config['enabled'] || !is_email($config['email']) ||
            !surfside_kids_operational() || !$record) {
            delete_option(SURFSIDE_KIDS_PRINT_ALERT_STATE);
            return true;
        }
        $now=time();
        $last=surfside_kids_print_service_heartbeat_record($record);
        $previous=get_option(SURFSIDE_KIDS_PRINT_ALERT_STATE,false);
        list($state,$event)=surfside_kids_print_alert_transition($previous,$record['generation'],$last,$now);
        if ($state!==$previous) {
            update_option(SURFSIDE_KIDS_PRINT_ALERT_STATE,$state,false);
            if (get_option(SURFSIDE_KIDS_PRINT_ALERT_STATE,false)!==$state) return false;
        }
        if ($event===null) return true;
        // Persist the transition before attempting mail. Never retry an ambiguous
        // delivery; recovery is a distinct transition, not a repeat outage.
        $subject=$event==='offline' ? 'Surfside Kids: print service offline' : 'Surfside Kids: print service reconnected';
        $body=$event==='offline'
            ? "No authenticated print service heartbeat for at least five minutes. Check the print server and its internet connection."
            : "An authenticated print service heartbeat has resumed. Check individual printer readiness before relying on printing.";
        $body.="\n\nObserved (UTC): ".gmdate('Y-m-d H:i:s',$now)."\n".
            "Kids dashboard: ".surfside_tools_staff_page_url('surfside-kids')."\n".
            "This alert monitors the WordPress heartbeat, not individual printer health.";
        $state['delivery']=wp_mail($config['email'],$subject,$body)?'accepted':'failed';
        update_option(SURFSIDE_KIDS_PRINT_ALERT_STATE,$state,false);
        return true;
    });
}
add_action(SURFSIDE_KIDS_PRINT_ALERT_CRON,'surfside_kids_print_alert_tick');

function surfside_kids_print_alert_save() {
    if (!surfside_kids_can_configure_module() || !is_ssl()) wp_die('Tools Admin and HTTPS required.','',array('response'=>403));
    $nonce=$_POST['surfside_kids_alert_nonce'] ?? null;
    if (!is_string($nonce) || !wp_verify_nonce(wp_unslash($nonce),'surfside_kids_print_alerts')) {
        wp_die('Invalid or expired request. Reload the page.','',array('response'=>403));
    }
    $enabled=($_POST['print_alert_enabled'] ?? '')==='1';
    $raw=$_POST['print_alert_email'] ?? '';
    if (!is_string($raw)) return 'alert_invalid';
    $email=trim(wp_unslash($raw));
    if (($enabled || $email!=='') && (strlen($email)>254 || !is_email($email))) return 'alert_invalid';
    if ($enabled && (!surfside_kids_operational() || !surfside_kids_print_service_credential())) return 'alert_unavailable';
    $saved=surfside_kids_print_alert_lock(function() use ($enabled,$email) {
        $previous=surfside_kids_print_alert_config();
        $config=array('enabled'=>$enabled,'email'=>$email);
        if ($config!==$previous) {
            update_option(SURFSIDE_KIDS_PRINT_ALERT_CONFIG,$config,false);
            if (surfside_kids_print_alert_config()!==$config) return false;
            delete_option(SURFSIDE_KIDS_PRINT_ALERT_STATE);
        }
        if (!$enabled) {
            wp_clear_scheduled_hook(SURFSIDE_KIDS_PRINT_ALERT_CRON);
            return true;
        }
        surfside_kids_print_alert_schedule();
        return (bool)wp_next_scheduled(SURFSIDE_KIDS_PRINT_ALERT_CRON);
    },2);
    return $saved ? 'alert_saved' : 'alert_failed';
}

function surfside_kids_print_alert_panel($notice='') {
    if (!surfside_kids_can_configure_module()) return;
    $config=surfside_kids_print_alert_config();
    $state=get_option(SURFSIDE_KIDS_PRINT_ALERT_STATE,false);
    $record=surfside_kids_print_service_credential();
    if (!$record || !is_array($state) || ($state['generation'] ?? '')!==$record['generation']) $state=array();
    ?>
    <section class="surfside-staff-panel" id="surfside-kids-print-alerts">
        <h2>Print service alerts</h2>
        <?php if ($notice!=='') : ?><p role="status"><?php echo esc_html($notice); ?></p><?php endif; ?>
        <p>Send one offline email after at least five minutes without a heartbeat, and one recovery email when the service reconnects. Disable alerts during planned maintenance.</p>
        <p><strong>Monitoring:</strong> <?php echo esc_html(!$config['enabled']?'Disabled':(!surfside_kids_operational() || !$record?'Waiting for module and pairing':(!wp_next_scheduled(SURFSIDE_KIDS_PRINT_ALERT_CRON)?'Scheduler unavailable':(!isset($state['since'])?'Waiting for first check':(!empty($state['offline'])?'Offline incident':'Monitoring'))))); ?></p>
        <?php if (isset($state['last_event_at'],$state['last_event'],$state['delivery'])) : ?>
            <p>Last alert: <?php echo esc_html($state['last_event'].' — '.gmdate('Y-m-d H:i:s',(int)$state['last_event_at']).' UTC — mail '.$state['delivery']); ?></p>
        <?php endif; ?>
        <?php if (is_ssl()) : ?>
            <form method="post" action="<?php echo esc_url(surfside_tools_staff_page_url('surfside-kids')); ?>">
                <?php wp_nonce_field('surfside_kids_print_alerts','surfside_kids_alert_nonce'); ?>
                <input type="hidden" name="surfside_kids_action" value="save_print_alerts">
                <label><input type="checkbox" name="print_alert_enabled" value="1" <?php checked($config['enabled']); ?>> Enable print service email alerts</label>
                <label>Operations email <input type="email" name="print_alert_email" maxlength="254" value="<?php echo esc_attr($config['email']); ?>"></label>
                <button type="submit" class="surfside-staff-button-secondary">Save alert settings</button>
            </form>
        <?php endif; ?>
        <p class="surfside-staff-muted">Alerts require working WordPress scheduled tasks and mail delivery. They cannot independently detect a website outage or an offline individual printer. Mail accepted does not confirm inbox delivery.</p>
    </section>
    <?php
}
