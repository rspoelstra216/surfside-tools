<?php
/**
 * Surfside Kids: staff-only foundation. Family storage is not exposed to clients.
 * Installation and module state changes are explicit, authorized staff actions.
 */
if (!defined('ABSPATH')) { exit; }

const SURFSIDE_KIDS_SCHEMA_VERSION = 19;
const SURFSIDE_KIDS_SCHEMA_OPTION = 'surfside_kids_schema_version';
const SURFSIDE_KIDS_ENABLED_OPTION = 'surfside_kids_enabled';

function surfside_kids_schema_ready() {
    return (int) get_option(SURFSIDE_KIDS_SCHEMA_OPTION, 0) === SURFSIDE_KIDS_SCHEMA_VERSION;
}

function surfside_kids_enabled() {
    return (string) get_option(SURFSIDE_KIDS_ENABLED_OPTION, '0') === '1';
}

function surfside_kids_operational() {
    return surfside_kids_enabled() && surfside_kids_schema_ready();
}

function surfside_kids_can_configure_module() {
    return surfside_tools_current_tools_role() === 'admin';
}

function surfside_kids_can_manage() {
    return surfside_kids_operational() && surfside_tools_staff_has_permission('kids_admin');
}

function surfside_kids_can_operate() {
    return surfside_kids_operational() && (
        surfside_tools_staff_has_permission('kids_admin') ||
        surfside_tools_staff_has_permission('kids_volunteer')
    );
}

function surfside_kids_can_view_foundation() {
    return surfside_kids_can_configure_module() ||
        surfside_tools_staff_has_permission('kids_admin') || surfside_kids_can_operate();
}

/** Stable site-local tables. Attendance groups are not public ministry content. */
function surfside_kids_table_names() {
    global $wpdb;
    return array_merge(array(
        'groups' => $wpdb->prefix . 'surfside_kids_groups',
        'stations' => $wpdb->prefix . 'surfside_kids_stations',
        'station_credentials' => $wpdb->prefix . 'surfside_kids_station_credentials',
        'printers' => $wpdb->prefix . 'surfside_kids_printers',
        'print_jobs' => $wpdb->prefix . 'surfside_kids_print_jobs',
        'print_intents' => $wpdb->prefix . 'surfside_kids_print_intents',
        'sessions' => $wpdb->prefix . 'surfside_kids_sessions',
        'session_claims' => $wpdb->prefix . 'surfside_kids_session_claims',
        'attendance' => $wpdb->prefix . 'surfside_kids_attendance',
    ), surfside_kids_family_table_names());
}

/** Additive configuration, family and synthetic attendance storage schema. */
function surfside_kids_schema_sql() {
    global $wpdb;
    $tables = surfside_kids_table_names();
    $collate = $wpdb->get_charset_collate();
    return array_merge(array(
        "CREATE TABLE {$tables['groups']} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            slug varchar(64) NOT NULL,
            name varchar(120) NOT NULL,
            eligibility_guidance varchar(255) NOT NULL DEFAULT '',
            location varchar(160) NOT NULL DEFAULT '',
            requires_label tinyint(1) unsigned NOT NULL DEFAULT 1,
            requires_guardian_pickup tinyint(1) unsigned NOT NULL DEFAULT 1,
            enabled tinyint(1) unsigned NOT NULL DEFAULT 0,
            sort_order int(11) NOT NULL DEFAULT 0,
            PRIMARY KEY  (id),
            UNIQUE KEY slug (slug)
        ) ENGINE=InnoDB $collate;",
        "CREATE TABLE {$tables['stations']} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            slug varchar(64) NOT NULL,
            name varchar(120) NOT NULL,
            location varchar(160) NOT NULL DEFAULT '',
            enabled tinyint(1) unsigned NOT NULL DEFAULT 0,
            mode varchar(24) NOT NULL DEFAULT 'qr_only',
            printer_id bigint(20) unsigned DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY slug (slug),
            UNIQUE KEY printer_id (printer_id)
        ) ENGINE=InnoDB $collate;",
        "CREATE TABLE {$tables['station_credentials']} (
            station_id bigint(20) unsigned NOT NULL,
            digest char(64) DEFAULT NULL,
            generation char(32) DEFAULT NULL,
            PRIMARY KEY  (station_id)
        ) ENGINE=InnoDB $collate;",
        "CREATE TABLE {$tables['printers']} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            slug varchar(64) NOT NULL,
            name varchar(120) NOT NULL,
            location varchar(160) NOT NULL DEFAULT '',
            profile varchar(64) NOT NULL,
            enabled tinyint(1) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY  (id),
            UNIQUE KEY slug (slug)
        ) ENGINE=InnoDB $collate;",
        "CREATE TABLE {$tables['sessions']} (
            id char(32) NOT NULL,
            occurrence_key char(64) NOT NULL,
            name varchar(120) NOT NULL,
            starts_at datetime NOT NULL,
            opens_at datetime NOT NULL,
            closes_at datetime NOT NULL,
            group_ids text NOT NULL,
            state varchar(16) NOT NULL,
            revision bigint(20) unsigned NOT NULL,
            created_by_user_id bigint(20) unsigned NOT NULL,
            updated_by_user_id bigint(20) unsigned NOT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY occurrence_key (occurrence_key),
            KEY starts_at (starts_at)
        ) ENGINE=InnoDB $collate;",
        "CREATE TABLE {$tables['session_claims']} (
            session_id char(32) NOT NULL,
            family_id char(32) NOT NULL,
            security_code char(6) NOT NULL,
            is_test tinyint(1) unsigned NOT NULL DEFAULT 1,
            created_at datetime NOT NULL,
            PRIMARY KEY  (session_id,family_id),
            UNIQUE KEY session_code (session_id,security_code)
        ) ENGINE=InnoDB $collate;",
        "CREATE TABLE {$tables['attendance']} (
            session_id char(32) NOT NULL,
            child_id char(32) NOT NULL,
            family_id char(32) NOT NULL,
            group_id bigint(20) unsigned NOT NULL,
            guardian_id char(32) NOT NULL,
            actor_firebase_hash char(64) NOT NULL,
            station_id bigint(20) unsigned DEFAULT NULL,
            guardian_tag_requested tinyint(1) unsigned NOT NULL DEFAULT 0,
            is_test tinyint(1) unsigned NOT NULL DEFAULT 1,
            requires_label tinyint(1) unsigned NOT NULL,
            requires_guardian_pickup tinyint(1) unsigned NOT NULL,
            state varchar(24) NOT NULL,
            checked_in_at datetime NOT NULL,
            arrived_at datetime DEFAULT NULL,
            arrived_by_user_id bigint(20) unsigned DEFAULT NULL,
            PRIMARY KEY  (session_id,child_id),
            KEY family_session (family_id,session_id),
            KEY session_group (session_id,group_id)
        ) ENGINE=InnoDB $collate;",
        "CREATE TABLE {$tables['print_intents']} (
            id char(32) NOT NULL,
            session_id char(32) NOT NULL,
            family_id char(32) NOT NULL,
            station_id bigint(20) unsigned NOT NULL,
            printer_id bigint(20) unsigned DEFAULT NULL,
            printer_slug varchar(64) DEFAULT NULL,
            profile varchar(64) DEFAULT NULL,
            child_ids text NOT NULL,
            guardian_tag tinyint(1) unsigned NOT NULL,
            label_count smallint(5) unsigned NOT NULL,
            state varchar(24) NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY session_family (session_id,family_id),
            KEY printer_state (printer_id,state)
        ) ENGINE=InnoDB $collate;",
        "CREATE TABLE {$tables['print_jobs']} (
            job_id char(32) NOT NULL,
            printer_id bigint(20) unsigned NOT NULL,
            printer_slug varchar(64) NOT NULL,
            profile varchar(64) NOT NULL,
            kind varchar(24) NOT NULL DEFAULT 'synthetic_test',
            label_count smallint(5) unsigned NOT NULL DEFAULT 1,
            state varchar(24) NOT NULL DEFAULT 'queued',
            dispatch_eligible tinyint(1) unsigned NOT NULL DEFAULT 0,
            active_printer_id bigint(20) unsigned DEFAULT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            reason varchar(64) NOT NULL,
            claim_id char(32) DEFAULT NULL,
            claim_generation char(32) DEFAULT NULL,
            live_evidence text DEFAULT NULL,
            PRIMARY KEY  (job_id),
            UNIQUE KEY claim_id (claim_id),
            UNIQUE KEY active_printer_id (active_printer_id),
            KEY created_at (created_at)
        ) ENGINE=InnoDB $collate;",
    ), surfside_kids_family_schema_sql());
}

/** Bounded, administrator-facing diagnostic codes; never expose raw SQL or DB errors. */
function surfside_kids_schema_failure(&$failure,$table,$reason) {
    $failure=$reason.':'.$table;
    return false;
}

function surfside_kids_schema_failure_notice($failure) {
    $parts=explode(':',$failure);
    if (count($parts)!==2) return '';
    list($reason,$key)=$parts;
    $tables=surfside_kids_table_names();
    if (!isset($tables[$key]) && !in_array($key,array('options','version'),true)) return '';
    $label=$key==='options'?'WordPress options table':($key==='version'?'schema version': 'Kids '.str_replace('_',' ',$key).' table');
    $messages=array(
        'engine_unreadable'=>'Could not verify the storage engine of the %s. Ask the database administrator to check it.',
        'engine_required'=>'The %s must use InnoDB for safe transactional locking. No WordPress core table is converted automatically.',
        'engine_conversion'=>'Could not convert the %s to InnoDB. Check database permissions and table health.',
        'columns'=>'Required columns could not be verified in the %s.',
        'indexes'=>'Required indexes could not be verified in the %s.',
        'write'=>'Could not confirm the updated %s.',
        'migration'=>'Could not safely migrate the %s. Existing pairing information was not removed.',
    );
    return isset($messages[$reason])?sprintf($messages[$reason],$label):'';
}

function surfside_kids_schema_engine($table) {
    global $wpdb;
    $engine=$wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',$table));
    return !$wpdb->last_error && is_string($engine) && $engine!=='' ? $engine : null;
}

/** Explicit upgrade only. Convert the legacy plugin-owned configuration tables
 * required for transactional locking, never WordPress core tables or unrelated plugin tables.
 */
function surfside_kids_upgrade_configuration_engines(&$failure) {
    global $wpdb;
    $tables=surfside_kids_table_names();
    foreach (array('groups','stations','printers','print_jobs') as $key) {
        $table=$tables[$key];
        $engine=surfside_kids_schema_engine($table);
        if ($engine===null) return surfside_kids_schema_failure($failure,$key,'engine_unreadable');
        if (strcasecmp($engine,'InnoDB')===0) continue;
        if ($wpdb->query("ALTER TABLE $table ENGINE=InnoDB")===false ||
            strcasecmp(surfside_kids_schema_engine($table) ?? '','InnoDB')!==0)
            return surfside_kids_schema_failure($failure,$key,'engine_conversion');
    }
    return true;
}

/** Verify the installed columns, indexes and transactional engines before recording success. */
function surfside_kids_verify_schema(&$failure=null) {
    global $wpdb;
    $expected = array_merge(array(
        'groups' => array('id','slug','name','eligibility_guidance','location',
            'requires_label','requires_guardian_pickup','enabled','sort_order'),
        'stations' => array('id','slug','name','location','enabled','mode','printer_id'),
        'station_credentials' => array('station_id','digest','generation'),
        'printers' => array('id','slug','name','location','profile','enabled'),
        'sessions' => array('id','occurrence_key','name','starts_at','opens_at','closes_at','group_ids','state','revision','created_by_user_id','updated_by_user_id','created_at','updated_at'),
        'session_claims' => array('session_id','family_id','security_code','is_test','created_at'),
        'attendance' => array('session_id','child_id','family_id','group_id','guardian_id','actor_firebase_hash','station_id','guardian_tag_requested','is_test','requires_label','requires_guardian_pickup','state','checked_in_at','arrived_at','arrived_by_user_id'),
        'print_intents' => array('id','session_id','family_id','station_id','printer_id','printer_slug','profile','child_ids','guardian_tag','label_count','state','created_at'),
        'print_jobs' => array('job_id','printer_id','printer_slug','profile','kind','label_count','state','dispatch_eligible','active_printer_id','created_at','updated_at','reason','claim_id','claim_generation','live_evidence'),
    ), surfside_kids_family_schema_columns());
    $family_keys = surfside_kids_family_primary_keys();
    $failure=null;
    foreach (surfside_kids_table_names() as $key => $table) {
        // Table names are constructed exclusively from WordPress's trusted prefix.
        $columns = $wpdb->get_col("SHOW COLUMNS FROM $table", 0);
        if ($wpdb->last_error || !is_array($columns) || array_diff($expected[$key], $columns)) {
            return surfside_kids_schema_failure($failure,$key,'columns');
        }
        $indexes = $wpdb->get_results("SHOW INDEX FROM $table", ARRAY_A);
        if ($wpdb->last_error || !is_array($indexes)) return surfside_kids_schema_failure($failure,$key,'indexes');
        $unique = array();
        foreach ($indexes as $index) {
            if ((int) $index['Non_unique'] === 0) {
                $unique[$index['Key_name']][(int) $index['Seq_in_index']] = $index['Column_name'];
            }
        }
        if (isset($family_keys[$key])) {
            if (($unique['PRIMARY'] ?? array()) !== $family_keys[$key]) return surfside_kids_schema_failure($failure,$key,'indexes');
            if ($key === 'parent_accounts' && ($unique['guardian_id'] ?? array()) !== array(1=>'guardian_id')) return surfside_kids_schema_failure($failure,$key,'indexes');
            if ($key === 'parent_invites' && ($unique['token_hash'] ?? array()) !== array(1=>'token_hash')) return surfside_kids_schema_failure($failure,$key,'indexes');
            // Check transactional storage before registration writers are introduced.
            $engine=surfside_kids_schema_engine($table);

            if ($engine===null) return surfside_kids_schema_failure($failure,$key,'engine_unreadable');

            if (strcasecmp($engine,'InnoDB')!==0) return surfside_kids_schema_failure($failure,$key,'engine_required');
            continue;
        }
        if (in_array($key,array('sessions','session_claims','attendance','station_credentials','print_intents'),true)) {
            $primary=array('sessions'=>array(1=>'id'),'session_claims'=>array(1=>'session_id',2=>'family_id'),
                'attendance'=>array(1=>'session_id',2=>'child_id'),'station_credentials'=>array(1=>'station_id'),
                'print_intents'=>array(1=>'id'));
            if (($unique['PRIMARY'] ?? array()) !== $primary[$key]) return surfside_kids_schema_failure($failure,$key,'indexes');
            if ($key==='sessions' && ($unique['occurrence_key'] ?? array()) !== array(1=>'occurrence_key')) return surfside_kids_schema_failure($failure,$key,'indexes');
            if ($key==='session_claims' && ($unique['session_code'] ?? array()) !== array(1=>'session_id',2=>'security_code')) return surfside_kids_schema_failure($failure,$key,'indexes');
            $engine=surfside_kids_schema_engine($table);

            if ($engine===null) return surfside_kids_schema_failure($failure,$key,'engine_unreadable');

            if (strcasecmp($engine,'InnoDB')!==0) return surfside_kids_schema_failure($failure,$key,'engine_required');
            continue;
        }
        if ($key === 'print_jobs') {
            if (($unique['PRIMARY'] ?? array()) !== array(1 => 'job_id') ||
                ($unique['active_printer_id'] ?? array()) !== array(1 => 'active_printer_id') ||
                ($unique['claim_id'] ?? array()) !== array(1 => 'claim_id')) return surfside_kids_schema_failure($failure,$key,'indexes');
            $engine=surfside_kids_schema_engine($table);
            if ($engine===null) return surfside_kids_schema_failure($failure,$key,'engine_unreadable');
            if (strcasecmp($engine,'InnoDB')!==0) return surfside_kids_schema_failure($failure,$key,'engine_required');
            continue;
        }
        if (in_array($key,array('groups','stations','printers'),true)) {
            $engine=surfside_kids_schema_engine($table);

            if ($engine===null) return surfside_kids_schema_failure($failure,$key,'engine_unreadable');

            if (strcasecmp($engine,'InnoDB')!==0) return surfside_kids_schema_failure($failure,$key,'engine_required');
        }
        if (($unique['PRIMARY'] ?? array()) !== array(1 => 'id') ||
            ($unique['slug'] ?? array()) !== array(1 => 'slug') ||
            ($key === 'stations' && ($unique['printer_id'] ?? array()) !== array(1 => 'printer_id'))) {
            return surfside_kids_schema_failure($failure,$key,'indexes');
        }
    }
    return true;
}

/** Only the explicit setup action calls this; never run migrations on page views. */
function surfside_kids_install_schema(&$failure=null) {
    $failure=null;
    if (!surfside_kids_can_configure_module()) return false;
    $installed = (int) get_option(SURFSIDE_KIDS_SCHEMA_OPTION, 0);
    if ($installed > SURFSIDE_KIDS_SCHEMA_VERSION) return false;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    foreach (surfside_kids_schema_sql() as $sql) {
        dbDelta($sql);
    }
    if (!surfside_kids_upgrade_configuration_engines($failure) || !surfside_kids_verify_schema($failure)) return false;
    if ($installed<16 && !surfside_kids_migrate_station_credentials($failure)) return false;
    update_option(SURFSIDE_KIDS_SCHEMA_OPTION, SURFSIDE_KIDS_SCHEMA_VERSION, false);
    return surfside_kids_schema_ready() || surfside_kids_schema_failure($failure,'version','write');
}

/** The existing dashboard route is the only mutation entry point. */
function surfside_kids_handle_foundation_action() {
    if (is_admin() || !is_page()) return;
    $id = (int) get_queried_object_id();
    if (!$id || trim((string) get_page_uri($id), '/') !== 'dashboard/surfside-kids') return;
    surfside_tools_prevent_cache();
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !isset($_POST['surfside_kids_action'])) return;
    $action = $_POST['surfside_kids_action'];
    if (!is_string($action)) wp_die('Invalid action.', '', array('response'=>400));
    $action = wp_unslash($action);
    if ($action==='confirm_arrival') {
        surfside_kids_roster_handle_arrival();
        exit;
    }
    if (in_array($action,array('station_pair','station_revoke'),true)) {
        $result=surfside_kids_handle_station_credential($action);
        wp_safe_redirect(add_query_arg('kids_result',$result,surfside_kids_dashboard_url('settings')).'#surfside-kids-equipment',303);
        exit;
    }
    if (in_array($action,array('session_create','session_open','session_close','session_calendar_generate'),true)) {
        $result=surfside_kids_handle_session_action(substr($action,8));
        wp_safe_redirect(add_query_arg('kids_result',$result,surfside_kids_dashboard_url('sessions')),303);
        exit;
    }
    if (in_array($action,array('parent_account_issue','parent_account_cancel','parent_account_revoke'),true)) {
        surfside_kids_handle_invite_action(substr($action,15));
        exit;
    }
    if ($action === 'manage_test_family') {
        $result = surfside_kids_handle_family_manage();
        $url = add_query_arg('family_id',$result['family_id'],surfside_kids_dashboard_url('families'));
        $url=add_query_arg('kids_result',$result['result'],$url);
        if ($result['child_focus']!=='') $url=add_query_arg('child_focus',$result['child_focus'],$url).'#kids-child-'.$result['child_focus'];
        wp_safe_redirect($url,303);
        exit;
    }
    if ($action === 'create_test_family') {
        $result = surfside_kids_handle_family_create();
        wp_safe_redirect(add_query_arg('kids_result',$result,surfside_kids_dashboard_url('families')),303);
        exit;
    }
    if ($action === 'save_print_alerts') {
        $result=surfside_kids_print_alert_save();
        wp_safe_redirect(add_query_arg('kids_result',$result,surfside_kids_dashboard_url('settings')).'#surfside-kids-print-alerts',303);
        exit;
    }
    if (in_array($action, array('configure_print_service','revoke_print_service'), true)) {
        $result = surfside_kids_handle_print_service_action($action);
        wp_safe_redirect(add_query_arg('kids_result', $result,
            surfside_kids_dashboard_url('settings')) . '#surfside-kids-print-service', 303);
        exit;
    }
    if (in_array($action, array('queue_test_print','queue_protocol_test','queue_live_test','queue_family_test','cancel_live_test','cancel_test_print'), true)) {
        $result = surfside_kids_handle_print_queue_action($action);
        wp_safe_redirect(add_query_arg('kids_result', $result,
            surfside_kids_dashboard_url('printing')) . '#surfside-kids-print-queue', 303);
        exit;
    }
    if (in_array($action, array('save_station','save_printer','seed_stations'), true)) {
        $result = surfside_kids_handle_equipment_action($action);
        wp_safe_redirect(add_query_arg('kids_result', $result,
            surfside_kids_dashboard_url('settings')) . '#surfside-kids-equipment', 303);
        exit;
    }
    if (in_array($action, array('seed_groups','save_group'), true)) {
        $result = surfside_kids_handle_group_action($action);
        wp_safe_redirect(add_query_arg('kids_result', $result,
            surfside_kids_dashboard_url('settings')) . '#surfside-kids-groups', 303);
        exit;
    }
    if (!surfside_kids_can_configure_module()) {
        wp_die('You do not have permission to configure Surfside Kids.', '', array('response'=>403));
    }
    $nonce = $_POST['surfside_kids_nonce'] ?? '';
    if (!is_string($nonce) || !wp_verify_nonce(wp_unslash($nonce), 'surfside_kids_foundation')) {
        wp_die('Invalid or expired request. Please reload the page.', '', array('response'=>403));
    }
    $result = 'failed'; $schema_failure=null;
    if ($action === 'install') {
        $result = surfside_kids_install_schema($schema_failure) ? 'installed' : 'failed';
    } elseif ($action === 'enable') {
        if (surfside_kids_schema_ready()) {
            update_option(SURFSIDE_KIDS_ENABLED_OPTION, '1', false);
            $result = surfside_kids_enabled() ? 'enabled' : 'failed';
        }
    } elseif ($action === 'disable') {
        update_option(SURFSIDE_KIDS_ENABLED_OPTION, '0', false);
        $result = !surfside_kids_enabled() ? 'disabled' : 'failed';
    } else {
        wp_die('Invalid action.', '', array('response'=>400));
    }
    $url=add_query_arg('kids_result',$result,surfside_kids_dashboard_url('settings'));
    if ($schema_failure!==null) $url=add_query_arg('kids_schema_failure',$schema_failure,$url);
    wp_safe_redirect($url.'#surfside-kids-setup',303);
    exit;
}
add_action('template_redirect', 'surfside_kids_handle_foundation_action', 20);

function surfside_kids_foundation_button($action, $label, $primary = false) {
    ?>
    <form method="post" action="<?php echo esc_url(surfside_tools_staff_page_url('surfside-kids')); ?>">
        <?php wp_nonce_field('surfside_kids_foundation', 'surfside_kids_nonce'); ?>
        <input type="hidden" name="surfside_kids_action" value="<?php echo esc_attr($action); ?>">
        <button type="submit" class="<?php echo $primary ? 'surfside-staff-button' : 'surfside-staff-button-secondary'; ?>"><?php echo esc_html($label); ?></button>
    </form>
    <?php
}

function surfside_kids_dashboard_url($view = 'attendance') {
    $url = surfside_tools_staff_page_url('surfside-kids');
    return in_array($view,array('settings','families','sessions','printing'),true) ? add_query_arg('kids_view',$view,$url) : $url;
}

function surfside_kids_dashboard_view($requested) {
    if (!surfside_kids_operational()) return 'settings';
    if ($requested === 'sessions' && surfside_kids_sessions_access()) return 'sessions';
    if ($requested === 'families' && surfside_kids_can_manage() && is_ssl()) return 'families';
    if ($requested === 'settings' && (surfside_kids_can_manage() || surfside_kids_can_configure_module())) return 'settings';
    if ($requested === 'printing' && surfside_kids_can_manage()) return 'printing';
    return surfside_kids_roster_access() ? 'attendance' : 'printing';
}

function surfside_kids_foundation_shortcode() {
    surfside_tools_prevent_cache();
    surfside_tools_staff_enqueue_styles();
    if (!is_user_logged_in()) {
        return surfside_tools_staff_login_box('Please log in to access Surfside Kids.');
    }
    if (!surfside_kids_can_view_foundation()) {
        return '<p>You do not have permission to access Surfside Kids.</p>';
    }
    $ready = surfside_kids_schema_ready();
    $installed = (int) get_option(SURFSIDE_KIDS_SCHEMA_OPTION, 0);
    $enabled = surfside_kids_enabled();
    $operational = surfside_kids_operational();
    $configure = surfside_kids_can_configure_module();
    $result = isset($_GET['kids_result']) && is_string($_GET['kids_result'])
        ? sanitize_key(wp_unslash($_GET['kids_result'])) : '';
    $schema_notice='';
    if ($configure && $result==='failed' && isset($_GET['kids_schema_failure']) && is_string($_GET['kids_schema_failure'])) {
        $schema_notice=surfside_kids_schema_failure_notice(wp_unslash($_GET['kids_schema_failure']));
    }
    $requested = isset($_GET['kids_view']) && is_string($_GET['kids_view']) ? wp_unslash($_GET['kids_view']) : '';
    $view = surfside_kids_dashboard_view($requested);
    $notices = array(
        'installed'=>'Database foundation is up to date. Existing configuration is retained.',
        'enabled'=>'Development module enabled. Live check-in is not implemented.',
        'disabled'=>'Module disabled. Existing records have been retained.',
        'failed'=>'Setup or state change could not be confirmed. Review the database and try again if appropriate.',
        'groups_added'=>'Missing default groups added.',
        'groups_unchanged'=>'Default groups already exist. No changes made.',
        'groups_saved'=>'Ministry group saved.',
        'groups_invalid'=>'Invalid group fields. Review the form and try again.',
        'groups_duplicate'=>'That group identifier already exists.',
        'groups_limit'=>'The maximum of 100 groups has been reached.',
        'groups_failed'=>'Group configuration could not be saved or loaded. Review the database before retrying.',
        'station_paired'=>'Station display credential saved.',
        'station_revoked'=>'Station display credential revoked.',
        'station_invalid'=>'Choose a registered station and valid fresh secret.',
        'station_fresh'=>'Generate a fresh secret before replacing the credential.',
        'station_failed'=>'Could not confirm the station credential change.',
        'equipment_saved'=>'Configuration saved.',
        'equipment_added'=>'Missing default stations added.',
        'equipment_unchanged'=>'Default stations already exist.',
        'equipment_invalid'=>'Invalid configuration. Review the fields and try again.',
        'equipment_duplicate'=>'That identifier already exists or the printer is assigned to another station.',
        'equipment_limit'=>'The configuration limit has been reached.',
        'equipment_failed'=>'Configuration could not be saved or loaded. Review the database before retrying.',
        'print_queued'=>'Development test queued.',
        'print_live_queued'=>'Test print queued.',
        'print_family_queued'=>'Family test print authorized.',
        'print_protocol_queued'=>'Simulated test queued.',
        'print_duplicate'=>'This request already exists; no duplicate job was created.',
        'print_cancelled'=>'Test cancelled.',
        'print_busy'=>'A pending job already exists for this printer. Resolve it before creating another.',
        'print_invalid'=>'Invalid job or unavailable test printer.',
        'print_failed'=>'The queue operation could not be confirmed. Review job history before retrying.',
        'service_saved'=>'Print service credential configured. Connect the Mac to test the heartbeat.',
        'service_revoked'=>'Print service credential revoked.',
        'service_invalid'=>'Choose a fresh 64-character hexadecimal token and at least one registered printer.',
        'service_fresh_token'=>'Generate a fresh token before replacing the credential.',
        'service_failed'=>'Credential operation could not be confirmed. Review connection settings.',
        'alert_saved'=>'Print service alert settings saved.',
        'alert_invalid'=>'Enter a valid operations email address.',
        'alert_unavailable'=>'Enable Kids and configure a print service credential before enabling alerts.',
        'alert_failed'=>'Alert settings or scheduling could not be confirmed. Review the monitoring status and try again.',
    );
    ob_start(); ?>
    <div class="surfside-staff-shell surfside-kids-workspace">
        <?php surfside_kids_dashboard_styles(); ?>
        <section class="surfside-staff-hero">
            <p class="surfside-staff-eyebrow">Children’s Ministry</p>
            <h1>Surfside Kids</h1>
            <p class="surfside-staff-muted">Check-in and attendance management</p>
        </section>
        <?php if ($operational && (surfside_kids_can_manage() || $configure || surfside_kids_roster_access())) : ?>
            <nav class="surfside-kids-nav" aria-label="Surfside Kids">
                <?php $views = surfside_kids_roster_access()?array('attendance'=>'Attendance'):array(); if (surfside_kids_can_manage() && is_ssl()) $views += array('families'=>'Families','sessions'=>'Services & Events'); if (surfside_kids_can_manage()) $views['printing']='Printing'; if (surfside_kids_can_manage() || $configure) $views['settings']='Settings'; foreach ($views as $key=>$label) : ?>
                    <a href="<?php echo esc_url(surfside_kids_dashboard_url($key)); ?>" <?php if ($view === $key) echo 'aria-current="page"'; ?>><?php echo esc_html($label); ?></a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>
        <?php if ($view === 'attendance' && surfside_kids_roster_access()) : ?>
            <?php surfside_kids_roster_panel(); ?>
        <?php elseif ($view === 'families' && surfside_kids_can_manage() && is_ssl()) : ?>
            <?php surfside_kids_families_panel($result); ?>
        <?php elseif ($view === 'sessions' && surfside_kids_sessions_access()) : ?>
            <?php surfside_kids_sessions_panel($result); ?>
        <?php elseif ($view === 'printing' && surfside_kids_can_manage()) : ?>
            <?php surfside_kids_print_health_panel(); ?>
            <?php surfside_kids_print_queue_panel(strpos($result, 'print_') === 0 ? ($notices[$result] ?? '') : ''); ?>
        <?php elseif ($view === 'settings') : ?>
            <section class="surfside-staff-panel" id="surfside-kids-setup">
                <h2>Module settings</h2>
                <div class="surfside-kids-setting-summary">
                    <span>Module <strong><?php echo esc_html($operational ? 'Enabled' : ($enabled ? 'Setup required' : 'Disabled')); ?></strong></span>
                    <span>Database schema <?php echo esc_html((string)$installed); ?> / <?php echo esc_html((string)SURFSIDE_KIDS_SCHEMA_VERSION); ?> <strong><?php echo esc_html($ready ? 'Up to date' : ($installed > SURFSIDE_KIDS_SCHEMA_VERSION ? 'Plugin update required' : ($installed > 0 ? 'Upgrade required' : 'Setup required'))); ?></strong></span>
                </div>
                <?php if (!$operational) : ?><p>Complete module setup before using Surfside Kids.</p><?php endif; ?>
                <?php if ($configure && isset($notices[$result]) && !preg_match('/^(groups|equipment|print|service|station)_/',$result)) : ?>
                    <p role="status"><?php echo esc_html($notices[$result]); ?></p>
                    <?php if ($schema_notice!=='') : ?><p role="alert"><?php echo esc_html($schema_notice); ?></p><?php endif; ?>
                <?php endif; ?>
                <?php if ($configure) : ?>
                    <div class="surfside-kids-actions">
                        <?php if (!$ready && $installed < SURFSIDE_KIDS_SCHEMA_VERSION && $installed>0) : ?>
                            <p class="surfside-staff-muted">The explicit upgrade may convert Kids configuration and print job tables to InnoDB and migrates station credentials into Kids-owned storage. It will not alter WordPress core tables. Back up the database before upgrading.</p>
                        <?php endif; ?>
                        <?php if (!$ready && $installed < SURFSIDE_KIDS_SCHEMA_VERSION) surfside_kids_foundation_button('install', $installed > 0 ? 'Upgrade database foundation' : 'Install database foundation', true); ?>
                        <?php if ($ready && !$enabled) surfside_kids_foundation_button('enable', 'Enable development module', true); ?>
                        <?php if ($enabled) surfside_kids_foundation_button('disable', 'Disable module'); ?>
                    </div>
                <?php endif; ?>
                <p class="surfside-staff-muted">Development environment. Continue using KidCheck for attendance.</p>
            </section>
            <?php if ($configure) surfside_kids_parent_diagnostics_panel(); ?>
            <?php if (surfside_kids_can_manage()) surfside_kids_groups_panel(strpos($result, 'groups_') === 0 ? ($notices[$result] ?? '') : ''); ?>
            <?php if (surfside_kids_can_manage()) surfside_kids_equipment_panel(preg_match('/^(equipment|station)_/',$result) ? ($notices[$result] ?? '') : ''); ?>
            <?php if ($configure) surfside_kids_print_service_panel(strpos($result, 'service_') === 0 ? ($notices[$result] ?? '') : ''); ?>
            <?php if ($configure) surfside_kids_print_alert_panel(strpos($result, 'alert_') === 0 ? ($notices[$result] ?? '') : ''); ?>
        <?php else : ?>
            <section class="surfside-staff-panel">
                <h2>Check-in</h2>
                <p>Check-in and roster tools are not available yet. Continue using KidCheck for attendance.</p>
            </section>
        <?php endif; ?>
    </div>
    <?php
    return ob_get_clean();
}
add_shortcode('surfside_staff_kids', 'surfside_kids_foundation_shortcode');
require_once __DIR__ . '/kids-groups.php';
require_once __DIR__ . '/kids-equipment.php';
require_once __DIR__ . '/kids-print-queue.php';
require_once __DIR__ . '/kids-print-service.php';
require_once __DIR__ . '/kids-print-alerts.php';
require_once __DIR__ . '/kids-printer-health.php';
require_once __DIR__ . '/kids-print-claims.php';
require_once __DIR__ . '/kids-live-print.php';
require_once __DIR__ . '/kids-dashboard-ui.php';
require_once __DIR__ . '/kids-family-schema.php';
require_once __DIR__ . '/kids-family-registration.php';
require_once __DIR__ . '/kids-child-care.php';
require_once __DIR__ . '/kids-child-pickup.php';
require_once __DIR__ . '/kids-family-safety.php';
require_once __DIR__ . '/kids-family-management.php';
require_once __DIR__ . '/kids-families-ui.php';
require_once __DIR__ . '/kids-family-management-ui.php';
require_once __DIR__ . '/kids-child-care-ui.php';
require_once __DIR__ . '/kids-child-pickup-ui.php';
require_once __DIR__ . '/kids-family-safety-ui.php';

require_once __DIR__ . '/kids-parent-diagnostics.php';
require_once __DIR__ . '/kids-parent-api.php';

require_once __DIR__ . '/kids-parent-management.php';

require_once __DIR__ . '/kids-parent-safety.php';

require_once __DIR__ . '/kids-parent-invites.php';
require_once __DIR__ . '/kids-sessions.php';
require_once __DIR__ . '/kids-calendar-sessions.php';
require_once __DIR__ . '/kids-attendance.php';
require_once __DIR__ . '/kids-parent-checkin.php';
require_once __DIR__ . '/kids-guardian-claims.php';
require_once __DIR__ . '/kids-station-auth.php';
require_once __DIR__ . '/kids-station-browser.php';
require_once __DIR__ . '/kids-web-entry.php';
require_once __DIR__ . '/kids-phone-verify.php';
require_once __DIR__ . '/kids-parent-phone-link.php';
require_once __DIR__ . '/kids-station-display.php';
require_once __DIR__ . '/kids-checkin-completion.php';

require_once __DIR__ . '/kids-label-payload.php';

require_once __DIR__ . '/kids-family-print.php';

require_once __DIR__ . '/kids-roster.php';
