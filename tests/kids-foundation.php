<?php
/** Standalone permission and schema-state regression checks. No WordPress DB. */
if (PHP_SAPI !== 'cli') { exit; }
define('ABSPATH', __DIR__ . '/');
$options = array();
$role = 'disabled';
$logged_in = true;
$ssl = true;
function wp_json_encode($data,$flags=0) { return json_encode($data,$flags); }
function get_option($key, $default = false) {
    return $GLOBALS['options'][$key] ?? $default;
}
$preview_transients=array();
function get_transient($key) { return $GLOBALS['preview_transients'][$key]['value'] ?? false; }
function delete_transient($key) { unset($GLOBALS['preview_transients'][$key]); return true; }
function set_transient($key,$value,$ttl) { $GLOBALS['preview_transients'][$key]=array('value'=>$value,'ttl'=>$ttl); return true; }
function is_user_logged_in() { return $GLOBALS['logged_in']; }
function current_user_can($key) { return $GLOBALS['logged_in'] && $key === 'upload_files'; }
function sanitize_key($value) { return preg_replace('/[^a-z0-9_-]/', '', strtolower($value)); }
// WordPress sanitizes custom role labels; this standalone fixture uses plain text.
function sanitize_text_field($value) { return trim(strip_tags((string) $value)); }
function surfside_tools_current_firebase_permission() { return array('role'=>$GLOBALS['role']); }
function add_action(...$args) {}
function add_filter(...$args) {
    if (($args[0] ?? '')==='wp_mail_from_name') $GLOBALS['kids_email_sender_filter']=$args[1];
}
function remove_filter(...$args) {
    if (($args[0] ?? '')==='wp_mail_from_name' && ($GLOBALS['kids_email_sender_filter'] ?? null)===$args[1]) unset($GLOBALS['kids_email_sender_filter']);
}
function add_shortcode(...$args) {}
function surfside_tools_staff_page_url($path) { return '/dashboard/' . $path; }
function add_query_arg($key, $value, $url) { return $url . '?' . $key . '=' . $value; }
require __DIR__ . '/../includes/staff-role-permissions.php';
require __DIR__ . '/../includes/kids-checkin.php';
require __DIR__ . '/../includes/staff-workspace-navigation.php';
function expect($value, $expected, $label) {
    if ($value !== $expected) {
        fwrite(STDERR, "FAIL: $label\n");
        exit(1);
    }
}
expect(surfside_kids_operational(), false, 'default disabled');
expect(surfside_kids_can_view_foundation(), false, 'disabled role denied');
$role = 'staff';
expect(surfside_tools_staff_has_permission('kids_admin'), false, 'legacy staff no admin grant');
expect(surfside_tools_staff_has_permission('kids_volunteer'), false, 'legacy staff no volunteer grant');
expect(surfside_tools_staff_has_permission('kids_landing'), false, 'legacy staff no dashboard');
$role = 'admin';
expect(surfside_kids_can_configure_module(), true, 'Tools admin can configure');
expect(surfside_kids_can_view_foundation(), true, 'Tools admin sees disabled setup');
expect(surfside_kids_can_operate(), false, 'disabled module denies operations even to admin');
$options[SURFSIDE_KIDS_ENABLED_OPTION] = '1';
expect(surfside_kids_operational(), false, 'enable without installed schema fails closed');
$options[SURFSIDE_KIDS_SCHEMA_OPTION] = 1;
expect(surfside_kids_operational(), false, 'prior schema requires explicit upgrade');
$options[SURFSIDE_KIDS_SCHEMA_OPTION] = 2;
expect(surfside_kids_operational(), false, 'schema v2 requires explicit upgrade');
$options[SURFSIDE_KIDS_SCHEMA_OPTION] = 3;
expect(surfside_kids_operational(), false, 'schema v3 requires explicit upgrade');
$options[SURFSIDE_KIDS_SCHEMA_OPTION] = 4;
expect(surfside_kids_operational(), false, 'schema v4 requires explicit upgrade');
$options[SURFSIDE_KIDS_SCHEMA_OPTION] = 5;
expect(surfside_kids_operational(), false, 'schema v5 requires explicit upgrade');
$options[SURFSIDE_KIDS_SCHEMA_OPTION] = 6;
expect(surfside_kids_operational(), false, 'schema v6 requires explicit upgrade');
$options[SURFSIDE_KIDS_SCHEMA_OPTION] = 7;
expect(surfside_kids_operational(), false, 'schema v7 requires explicit upgrade');
$options[SURFSIDE_KIDS_SCHEMA_OPTION] = 8;
expect(surfside_kids_operational(), false, 'schema v8 requires explicit upgrade');
$options[SURFSIDE_KIDS_SCHEMA_OPTION] = 9;
expect(surfside_kids_operational(), false, 'schema v9 requires explicit upgrade');
$options[SURFSIDE_KIDS_SCHEMA_OPTION] = 10;
expect(surfside_kids_operational(), false, 'schema v10 requires explicit upgrade');
$options[SURFSIDE_KIDS_SCHEMA_OPTION] = 11;
expect(surfside_kids_operational(), false, 'schema v11 requires explicit upgrade');
$options[SURFSIDE_KIDS_SCHEMA_OPTION] = 12;
expect(surfside_kids_operational(), false, 'schema v12 requires explicit upgrade');
$options[SURFSIDE_KIDS_SCHEMA_OPTION] = 13;
expect(surfside_kids_operational(), false, 'schema v13 requires explicit upgrade');
$options[SURFSIDE_KIDS_SCHEMA_OPTION] = 14;
expect(surfside_kids_operational(), false, 'schema v14 requires explicit upgrade');
$options[SURFSIDE_KIDS_SCHEMA_OPTION] = 15;
expect(surfside_kids_operational(), false, 'schema v15 requires explicit upgrade');
$options[SURFSIDE_KIDS_SCHEMA_OPTION] = 16;
expect(surfside_kids_operational(), false, 'schema v16 requires explicit upgrade');
$options[SURFSIDE_KIDS_SCHEMA_OPTION] = 17;
expect(surfside_kids_operational(), false, 'schema v17 requires explicit upgrade');
$options[SURFSIDE_KIDS_SCHEMA_OPTION] = 18;
expect(surfside_kids_operational(), false, 'schema v18 requires explicit upgrade');
$options[SURFSIDE_KIDS_SCHEMA_OPTION] = SURFSIDE_KIDS_SCHEMA_VERSION + 1;
expect(surfside_kids_operational(), false, 'unknown schema fails closed');
$options[SURFSIDE_KIDS_SCHEMA_OPTION] = SURFSIDE_KIDS_SCHEMA_VERSION;
expect(surfside_kids_can_operate(), true, 'admin enabled with matching schema');
$options['surfside_tools_custom_roles'] = array('kids-volunteer'=>'Kids Volunteer','kids-manager'=>'Kids Manager');
$options['surfside_tools_role_matrix'] = array(
    'kids-volunteer'=>array('kids_volunteer'=>true),
    'kids-manager'=>array('kids_admin'=>true),
);
$role = 'kids-volunteer';
expect(surfside_tools_staff_has_permission('kids_landing'), true, 'volunteer enabled dashboard');
expect(surfside_kids_can_operate(), true, 'volunteer operations');
expect(surfside_kids_can_manage(), false, 'volunteer no management');
expect(surfside_kids_can_configure_module(), false, 'volunteer cannot toggle');
expect(surfside_kids_dashboard_view('settings'),'attendance','volunteer cannot select settings view');
expect(surfside_kids_dashboard_view('anything'),'attendance','unknown view falls back safely');
$role = 'kids-manager';
expect(surfside_kids_can_manage(), true, 'manager enabled');
expect(surfside_kids_dashboard_view('settings'),'settings','manager can select settings');
expect(surfside_kids_dashboard_view(''),'attendance','enabled workspace defaults to attendance');
expect(surfside_kids_can_operate(), true, 'manager inherits operations');
expect(surfside_kids_can_configure_module(), false, 'manager cannot toggle');
$options[SURFSIDE_KIDS_ENABLED_OPTION] = '0';
expect(surfside_kids_can_manage(), false, 'disabled manager operations denied');
expect(surfside_kids_dashboard_view('printing'),'settings','disabled module shows setup');
expect(surfside_kids_can_view_foundation(), true, 'manager may view setup status');
$role = 'kids-volunteer';
expect(surfside_kids_can_view_foundation(), false, 'disabled volunteer dashboard denied');
$role = 'removed';
expect(surfside_kids_can_view_foundation(), false, 'removed role denied');
$logged_in = false;
$role = 'admin';
expect(surfside_kids_can_configure_module(), false, 'logged-out admin denied');
expect(surfside_tools_staff_permission_for_route('dashboard/surfside-kids'), 'kids_landing', 'route permission');
$logged_in = true;
$role = 'admin';
$catalog = surfside_tools_workspace_catalog();
expect(isset($catalog['kids']), true, 'Kids has a top-level dashboard card');
expect($catalog['kids']['url'], '/dashboard/surfside-kids', 'Kids card links to existing workspace');
expect(count($catalog['kids']['items']), 1, 'One Kids entry at foundation stage');
foreach ($catalog['events']['items'] as $item) {
    expect(($item['permission'] ?? '') === 'kids_landing', false, 'Kids not nested under Events & Serving');
}
$role = 'staff';
expect(isset(surfside_tools_workspace_catalog()['kids']), false, 'Unassigned staff has no Kids card');
$role = 'kids-volunteer';
expect(isset(surfside_tools_workspace_catalog()['kids']), false, 'Disabled module hides volunteer card');
$options[SURFSIDE_KIDS_ENABLED_OPTION] = '1';
expect(isset(surfside_tools_workspace_catalog()['kids']), true, 'Enabled module shows volunteer card');
// Group repository fixture: only synthetic configuration, no actual database.
define('ARRAY_A', 'ARRAY_A');
function wp_unslash($value) { return $value; }
function wp_verify_nonce($nonce, $action) { if (str_starts_with($action, 'surfside_kids_station_') || str_starts_with($action, 'surfside_kids_session_') || str_starts_with($action, 'surfside_kids_family_edit_') || str_starts_with($action, 'surfside_kids_create_test_family_') || str_starts_with($action, 'surfside_kids_queue_family_test_') || str_starts_with($action, 'surfside_kids_queue_live_test_') || str_starts_with($action, 'surfside_kids_cancel_live_test_') || str_starts_with($action, 'surfside_kids_queue_protocol_test_') || str_starts_with($action, 'surfside_kids_queue_test_print_') || str_starts_with($action, 'surfside_kids_cancel_test_print_')) return $nonce === 'valid:' . $action; if (in_array($action, array('surfside_kids_configure_print_service','surfside_kids_revoke_print_service'), true)) return $nonce === 'valid:' . $action; return $nonce === 'valid' && in_array($action, array('surfside_kids_groups','surfside_kids_equipment'), true); }
function wp_die($message, $title='', $args=array()) { throw new RuntimeException((string) ($args['response'] ?? 500)); }
class KidsTestDatabase {
    public $prefix = 'fixture_';
    public $last_error = '';
    public $rows = array();
    public $reads = 0;
    public $writes = 0;
    public $next_id = 1;
    public function get_results($sql, $mode) {
        $this->reads++;
        if (!str_contains($sql, 'fixture_surfside_kids_groups')) throw new RuntimeException('Unexpected table');
        return array_values($this->rows);
    }
    public function prepare($sql, ...$args) {
        if (!str_contains($sql, 'ON DUPLICATE KEY UPDATE slug=slug')) throw new RuntimeException('Unsafe seed');
        return $args;
    }
    public function query($args) {
        $fields = array('slug','name','eligibility_guidance','location','requires_label','requires_guardian_pickup','enabled','sort_order');
        $data = array_combine($fields, $args);
        foreach ($this->rows as $row) if ($row['slug'] === $data['slug']) return 0;
        return $this->insert('fixture_surfside_kids_groups', $data, array());
    }
    public function insert($table, $data, $formats) {
        if ($table !== 'fixture_surfside_kids_groups') throw new RuntimeException('Unexpected table');
        foreach ($this->rows as $row) if ($row['slug'] === $data['slug']) return false;
        $id = $this->next_id++;
        $this->rows[$id] = array('id'=>$id) + $data;
        $this->writes++;
        return 1;
    }
    public function update($table, $data, $where, $formats, $where_formats) {
        if ($table !== 'fixture_surfside_kids_groups' || isset($data['slug'])) throw new RuntimeException('Unexpected update');
        $id = $where['id'];
        if (!isset($this->rows[$id])) return false;
        $this->rows[$id] = array_merge($this->rows[$id], $data);
        $this->writes++;
        return 1;
    }
}
$wpdb = new KidsTestDatabase();
$role = 'kids-volunteer';
expect(surfside_kids_groups(), null, 'volunteer cannot read configuration');
expect(surfside_kids_add_default_groups(), 'denied', 'volunteer cannot seed groups');
expect(surfside_kids_save_group(array()), 'denied', 'volunteer cannot modify groups');
expect($wpdb->reads, 0, 'unauthorized group reads never query database');
expect($wpdb->writes, 0, 'unauthorized group actions never write database');
$role = 'kids-manager';
$_POST = array('surfside_kids_groups_nonce'=>'invalid');
try {
    surfside_kids_handle_group_action('seed_groups');
    throw new LogicException('Invalid nonce accepted');
} catch (RuntimeException $e) {
    expect($e->getMessage(), '403', 'manager action requires valid nonce');
}
expect($wpdb->writes, 0, 'invalid nonce causes no writes');
$_POST = array('surfside_kids_groups_nonce'=>'valid');
expect(surfside_kids_handle_group_action('seed_groups'), 'groups_added', 'manager can add default groups');
expect(count($wpdb->rows), 3, 'three default groups');
expect(array_column($wpdb->rows, 'slug'), array('nursery','kids-cove','youth-group'), 'canonical defaults');
expect(array_column($wpdb->rows, 'enabled'), array(0,0,0), 'defaults are disabled');
expect(array_column($wpdb->rows, 'requires_label'), array(1,1,0), 'default label policy');
expect(array_column($wpdb->rows, 'requires_guardian_pickup'), array(1,1,0), 'default pickup policy');
$input = array('id'=>'1','slug'=>'attempted-rename','name'=>'Nursery updated','eligibility_guidance'=>'Birth–age 5','location'=>'Building A','sort_order'=>'10','requires_label'=>'1','requires_guardian_pickup'=>'1','enabled'=>'1');
$_POST = array('surfside_kids_groups_nonce'=>'valid','kids_group'=>$input);
expect(surfside_kids_handle_group_action('save_group'), 'groups_saved', 'authorized edit');
expect($wpdb->rows[1]['name'], 'Nursery updated', 'name updated');
expect($wpdb->rows[1]['slug'], 'nursery', 'stable identifier unchanged');
expect($wpdb->rows[1]['enabled'], 1, 'group can be enabled');
$writes = $wpdb->writes;
expect(surfside_kids_add_default_groups(), 'groups_unchanged', 'seed is idempotent');
expect($wpdb->writes, $writes, 'seed does not overwrite existing configuration');
expect($wpdb->rows[1]['name'], 'Nursery updated', 'existing edit preserved');
foreach (array('name'=>'','sort_order'=>'-1','enabled'=>'2','id'=>'999','location'=>array('bad')) as $key=>$value) {
    expect(surfside_kids_save_group(array_merge($input,array($key=>$value))), 'groups_invalid', 'invalid group input: '.$key);
}
expect(surfside_kids_save_group(array_merge($input,array('id'=>'0','slug'=>'nursery'))), 'groups_duplicate', 'duplicate identifier rejected');
expect(surfside_kids_save_group(array_merge($input,array('id'=>'0','slug'=>'Bad slug'))), 'groups_invalid', 'invalid identifier rejected');
expect($wpdb->writes, $writes, 'invalid requests never write');
expect(surfside_kids_save_group(array_merge($input,array('id'=>'0','slug'=>'special-event','name'=>'Special event'))), 'groups_saved', 'custom group can be created');
$unchecked = $input;
unset($unchecked['enabled']);
$_POST = array('surfside_kids_groups_nonce'=>'valid','kids_group'=>$unchecked);
expect(surfside_kids_handle_group_action('save_group'), 'groups_saved', 'unchecked checkbox disables group');
expect($wpdb->rows[1]['enabled'], 0, 'disable persists without deletion');
expect(count($wpdb->rows), 4, 'disabled group retained');
$options[SURFSIDE_KIDS_ENABLED_OPTION] = '0';
expect(surfside_kids_save_group($input), 'denied', 'disabled module blocks manager edits');
expect(surfside_kids_groups(), null, 'disabled module blocks group reads');
class KidsEquipmentTestDatabase {
    public $prefix = 'fixture_';
    public $last_error = '';
    public $rows = array('stations'=>array(),'printers'=>array());
    public $reads = 0;
    public $writes = 0;
    private function kind($table) {
        foreach (array('stations','printers') as $kind) if (str_contains($table, 'fixture_surfside_kids_'.$kind)) return $kind;
        throw new RuntimeException('Unexpected table');
    }
    public function get_charset_collate() { return ''; }
    public function get_results($sql,$mode) {
        $this->reads++;
        return array_values($this->rows[$this->kind($sql)]);
    }
    public function prepare($sql,...$args) {
        if ($this->kind($sql) !== 'stations' || !str_contains($sql,'ON DUPLICATE KEY UPDATE slug=slug')) throw new RuntimeException('Unsafe seed');
        return $args;
    }
    public function query($args) {
        $data = array_combine(array('slug','name','location','enabled','mode'),$args) + array('printer_id'=>null);
        foreach ($this->rows['stations'] as $row) if ($row['slug'] === $data['slug']) return 0;
        return $this->insert('fixture_surfside_kids_stations',$data,array());
    }
    public function insert($table,$data,$formats) {
        $kind = $this->kind($table);
        foreach ($this->rows[$kind] as $row) if ($row['slug'] === $data['slug']) return false;
        $id = count($this->rows[$kind])+1;
        $this->rows[$kind][$id] = array('id'=>$id)+$data;
        $this->writes++;
        return 1;
    }
    public function update($table,$data,$where,$formats,$where_formats) {
        $kind = $this->kind($table);
        $id = $where['id'];
        if (!isset($this->rows[$kind][$id]) || isset($data['slug'])) return false;
        $this->rows[$kind][$id] = array_merge($this->rows[$kind][$id],$data);
        $this->writes++;
        return 1;
    }
}
$wpdb = new KidsEquipmentTestDatabase();
$options[SURFSIDE_KIDS_ENABLED_OPTION] = '1';
$role = 'kids-volunteer';
expect(surfside_kids_equipment_rows('printers'), null, 'volunteer denied equipment reads');
expect(surfside_kids_seed_stations(), 'denied', 'volunteer denied station seed');
expect(surfside_kids_save_equipment('printers',array()), 'denied', 'volunteer denied writes');
expect($wpdb->reads+$wpdb->writes,0,'no unauthorized database access');
$role = 'kids-manager';
$sql = implode("\n",surfside_kids_schema_sql());
expect(str_contains($sql,'fixture_surfside_kids_printers'),true,'v2 includes printer table');
expect(str_contains($sql,'UNIQUE KEY printer_id (printer_id)'),true,'assignment uniqueness enforced in database');
expect(str_contains($sql,'printer_id bigint(20) unsigned DEFAULT NULL'),true,'existing stations remain unassigned');
$_POST = array('surfside_kids_equipment_nonce'=>'invalid');
try {
    surfside_kids_handle_equipment_action('seed_stations');
    throw new LogicException('Invalid nonce accepted');
} catch (RuntimeException $e) {
    expect($e->getMessage(),'403','equipment nonce required');
}
expect($wpdb->writes,0,'bad nonce does not write');
$_POST = array('surfside_kids_equipment_nonce'=>'valid');
expect(surfside_kids_handle_equipment_action('seed_stations'),'equipment_added','default stations added');
expect(array_column($wpdb->rows['stations'],'slug'),array('kids-station-1','kids-station-2'),'canonical station identifiers');
expect(array_column($wpdb->rows['stations'],'name'),array('Kids Check In Station 1','Kids Check In Station 2'),'location-neutral station names');
expect(array_column($wpdb->rows['stations'],'enabled'),array(0,0),'default stations disabled');
expect(array_column($wpdb->rows['stations'],'printer_id'),array(null,null),'default stations unassigned');
$printer = array('id'=>'0','slug'=>'kids-printer-1','name'=>'Kids Printer 1','location'=>'Building A','enabled'=>'0','profile'=>'ql820nwbc-dk1234');
expect(surfside_kids_save_equipment('printers',$printer),'equipment_saved','candidate printer record');
expect(surfside_kids_save_equipment('printers',$printer),'equipment_duplicate','duplicate printer identifier denied');
expect(surfside_kids_save_equipment('printers',array_merge($printer,array('profile'=>'unknown'))),'equipment_invalid','unknown profile denied');
$station = array('id'=>'1','slug'=>'ignored','name'=>'Check-in station near entrance','location'=>'Building A','enabled'=>'1','mode'=>'interactive','printer_id'=>'1');
expect(surfside_kids_save_equipment('stations',$station),'equipment_saved','station assignment saved');
expect($wpdb->rows['stations'][1]['slug'],'kids-station-1','station identifier immutable');
expect($wpdb->rows['stations'][1]['printer_id'],1,'printer assigned');
expect(surfside_kids_save_equipment('stations',array_merge($station,array('id'=>'2'))),'equipment_duplicate','second station cannot claim assigned printer');
expect(surfside_kids_save_equipment('stations',array_merge($station,array('printer_id'=>'999'))),'equipment_invalid','unknown printer denied');
expect(surfside_kids_save_equipment('stations',array_merge($station,array('mode'=>'unknown'))),'equipment_invalid','unknown mode denied');
expect(surfside_kids_seed_stations(),'equipment_unchanged','station defaults idempotent');
expect($wpdb->rows['stations'][1]['name'],'Check-in station near entrance','edited station retained');
expect(surfside_kids_save_equipment('stations',array_merge($station,array('printer_id'=>'0'))),'equipment_saved','unassign printer');
expect($wpdb->rows['stations'][1]['printer_id'],null,'assignment cleared');
expect(surfside_kids_save_equipment('stations',array_merge($station,array('id'=>'2'))),'equipment_saved','printer can move after unassignment');
expect(surfside_kids_save_equipment('printers',array_merge($printer,array('id'=>'1','enabled'=>'1'))),'equipment_saved','enable logical printer');
expect($wpdb->rows['printers'][1]['enabled'],1,'enabled preference persisted');
$unchecked_printer = array_merge($printer,array('id'=>'1'));
unset($unchecked_printer['enabled']);
$_POST = array('surfside_kids_equipment_nonce'=>'valid','kids_equipment'=>$unchecked_printer);
expect(surfside_kids_handle_equipment_action('save_printer'),'equipment_saved','unchecked printer checkbox saves disabled');
expect($wpdb->rows['printers'][1]['enabled'],0,'printer disabled persisted');
$unchecked_station = array_merge($station,array('id'=>'2'));
unset($unchecked_station['enabled']);
$_POST = array('surfside_kids_equipment_nonce'=>'valid','kids_equipment'=>$unchecked_station);
expect(surfside_kids_handle_equipment_action('save_station'),'equipment_saved','unchecked station checkbox saves disabled');
expect($wpdb->rows['stations'][2]['enabled'],0,'station disabled persisted');
$_POST['kids_equipment']['enabled'] = '1';
expect(surfside_kids_handle_equipment_action('save_station'),'equipment_saved','checked station checkbox saves enabled');
expect($wpdb->rows['stations'][2]['enabled'],1,'station enabled persisted');
expect($wpdb->rows['stations'][2]['printer_id'],1,'disabled printer retains assignment');
$options[SURFSIDE_KIDS_ENABLED_OPTION] = '0';
expect(surfside_kids_save_equipment('stations',$station),'denied','disabled module denies equipment write');
class KidsPrintQueueTestDatabase extends KidsEquipmentTestDatabase {
    public $jobs = array();
    public function get_results($sql,$mode) {
        if (str_contains($sql,'fixture_surfside_kids_print_intents')) return array();
        if (str_contains($sql,'fixture_surfside_kids_print_jobs')) {
            $this->reads++;
            return array_slice(array_reverse(array_values($this->jobs)),0,150);
        }
        return parent::get_results($sql,$mode);
    }
    public function prepare($sql,...$args) {
        if (str_contains($sql,'fixture_surfside_kids_print_jobs')) return array($sql,$args[0]);
        return parent::prepare($sql,...$args);
    }
    public function get_row($query,$mode) {
        $this->reads++;
        if (str_contains($query[0],'WHERE job_id')) return $this->jobs[$query[1]] ?? null;
        if (str_contains($query[0],'WHERE active_printer_id')) {
            foreach ($this->jobs as $row) if ($row['active_printer_id'] === $query[1]) return array('job_id'=>$row['job_id']);
            return null;
        }
        throw new RuntimeException('Unexpected print query');
    }
    public function insert($table,$data,$formats) {
        if ($table !== 'fixture_surfside_kids_print_jobs') return parent::insert($table,$data,$formats);
        if (isset($this->jobs[$data['job_id']])) return false;
        foreach ($this->jobs as $row) if ($row['active_printer_id'] === $data['active_printer_id']) return false;
        $this->jobs[$data['job_id']] = $data;
        $this->writes++;
        return 1;
    }
    public function update($table,$data,$where,$formats,$where_formats) {
        if ($table !== 'fixture_surfside_kids_print_jobs') return parent::update($table,$data,$where,$formats,$where_formats);
        $id = $where['job_id'];
        if (!isset($this->jobs[$id])) return 0;
        foreach ($where as $key=>$value) if ($this->jobs[$id][$key] !== $value) return 0;
        $this->jobs[$id] = array_merge($this->jobs[$id],$data);
        $this->writes++;
        return 1;
    }
}
$wpdb = new KidsPrintQueueTestDatabase();
$options[SURFSIDE_KIDS_ENABLED_OPTION] = '1';
$role = 'kids-manager';
$sql = implode("\n",surfside_kids_schema_sql());
expect(str_contains($sql,'fixture_surfside_kids_print_jobs'),true,'v5 retains durable print queue');
expect(str_contains($sql,'UNIQUE KEY active_printer_id (active_printer_id)'),true,'database enforces one pending job per printer');
expect(str_contains($sql,'dispatch_eligible tinyint(1) unsigned NOT NULL DEFAULT 0'),true,'dispatch disabled by default');
$wpdb->rows['printers'] = array(
    1=>array('id'=>1,'slug'=>'kids-printer-1','name'=>'Development','profile'=>'ql1110-dk1247','enabled'=>1),
    2=>array('id'=>2,'slug'=>'kids-printer-2','name'=>'Candidate','profile'=>'ql820nwbc-dk1234','enabled'=>1),
    3=>array('id'=>3,'slug'=>'kids-printer-3','name'=>'Disabled','profile'=>'ql1110-dk1247','enabled'=>0),
);
$id = str_repeat('a',32);
$second = str_repeat('b',32);
$role = 'kids-volunteer';
expect(surfside_kids_recent_print_jobs(),null,'volunteer cannot view queue configuration');
expect(surfside_kids_queue_test_print($id,1),'denied','volunteer cannot enqueue');
expect(surfside_kids_cancel_test_print($id),'denied','volunteer cannot cancel');
expect($wpdb->reads+$wpdb->writes,0,'no unauthorized queue database access');
$role = 'kids-manager';
expect(array_column(surfside_kids_test_printers(),'id'),array(1),'only enabled validated development profile offered');
expect(surfside_kids_queue_test_print($id,2),'print_invalid','candidate printer denied');
expect(surfside_kids_queue_test_print($id,3),'print_invalid','disabled printer denied');
expect(surfside_kids_queue_test_print('bad',1),'print_invalid','invalid request identifier denied');
expect(surfside_kids_queue_test_print($id,999),'print_invalid','unknown printer denied');
$_POST = array('print_job_id'=>$id,'print_printer_id'=>'1','surfside_kids_print_nonce'=>'invalid');
try {
    surfside_kids_handle_print_queue_action('queue_test_print');
    throw new LogicException('Invalid print nonce accepted');
} catch (RuntimeException $e) {
    expect($e->getMessage(),'403','queue action requires nonce');
}
expect($wpdb->writes,0,'invalid request does not write');
$_POST['surfside_kids_print_nonce'] = 'valid:surfside_kids_queue_test_print_'.$id;
expect(surfside_kids_handle_print_queue_action('queue_test_print'),'print_queued','queue form stores durable job');
expect($wpdb->jobs[$id]['state'],'queued','initial queued state');
expect($wpdb->jobs[$id]['dispatch_eligible'],0,'development job permanently excluded from live dispatch');
expect($wpdb->jobs[$id]['label_count'],1,'one synthetic label');
expect($wpdb->jobs[$id]['printer_slug'],'kids-printer-1','logical printer snapshot');
expect(surfside_kids_handle_print_queue_action('queue_test_print'),'print_duplicate','same submission idempotent');
expect(surfside_kids_queue_test_print($id,2),'print_invalid','conflicting request identifier denied');
expect(surfside_kids_queue_test_print($second,1),'print_busy','one outstanding test per printer');
expect(count(surfside_kids_recent_print_jobs()),1,'one job persists');
$_POST = array('print_job_id'=>$id,'surfside_kids_print_nonce'=>'valid:surfside_kids_queue_test_print_'.$id);
try {
    surfside_kids_handle_print_queue_action('cancel_test_print');
    throw new LogicException('Wrong action nonce accepted');
} catch (RuntimeException $e) {
    expect($e->getMessage(),'403','cancel nonce bound to action');
}
$_POST['surfside_kids_print_nonce'] = 'valid:surfside_kids_cancel_test_print_'.$id;
expect(surfside_kids_handle_print_queue_action('cancel_test_print'),'print_cancelled','queued test cancelled');
expect($wpdb->jobs[$id]['active_printer_id'],null,'cancel releases printer slot');
expect(surfside_kids_handle_print_queue_action('cancel_test_print'),'print_cancelled','cancel idempotent');
expect(surfside_kids_queue_test_print($id,1),'print_duplicate','cancelled request cannot be replayed');
expect(surfside_kids_queue_test_print($second,1),'print_queued','new request can use printer');
expect(count(surfside_kids_recent_print_jobs()),2,'cancelled history retained');
$wpdb->jobs[$second]['dispatch_eligible'] = 1;
expect(surfside_kids_cancel_test_print($second),'print_invalid','future live job cannot be cancelled by development handler');
$options[SURFSIDE_KIDS_ENABLED_OPTION] = '0';
expect(surfside_kids_queue_test_print(str_repeat('c',32),1),'denied','disabled module denies queue action');
expect(surfside_kids_recent_print_jobs(),null,'disabled module denies queue history');
// Machine authentication is independent of a logged-in WordPress identity.
$ssl = true;
$option_writes = 0;
$routes = array();
function is_ssl() { return $GLOBALS['ssl']; }
function update_option($key,$value,$autoload=null) {
    $GLOBALS['options'][$key] = $value;
    $GLOBALS['option_writes']++;
    return true;
}
function delete_option($key) { unset($GLOBALS['options'][$key]); return true; }
class WP_Error {
    public $code;
    public $data;
    public function __construct($code,$message,$data) { $this->code=$code; $this->data=$data; }
}
function is_wp_error($value) { return $value instanceof WP_Error; }
function rest_ensure_response($value) { return $value; }
function register_rest_route($namespace,$route,$args) { $GLOBALS['routes'][$namespace.$route]=$args; }
class KidsHeartbeatRequest {
    public $header;
    public $body;
    public $json;
    public function __construct($header='',$body='{"protocol_version":1}',$json=true) {
        $this->header=$header; $this->body=$body; $this->json=$json;
    }
    public function get_header($name) { return $name==='authorization' ? $this->header : ''; }
    public function get_body() { return $this->body; }
    public function is_json_content_type() { return $this->json; }
    public function get_json_params() { return json_decode($this->body,true); }
    public function get_route() { return SURFSIDE_KIDS_PRINT_ROUTE; }
}
class KidsHeartbeatResponse {
    public $headers = array();
    public function header($name,$value) { $this->headers[$name]=$value; }
}
class KidsPrintServiceTestDatabase extends KidsPrintQueueTestDatabase {
    public $schedule_rows=array();
    public $schedule_reads=0;
    public $schedule_error=false;
    public function get_var($query) {
        if (!is_array($query) || $query[0]!=='session_poll_hint') throw new LogicException('Unexpected scalar query');
        $this->schedule_reads++;
        $this->last_error=$this->schedule_error?'fixture error':'';
        if ($this->schedule_error) return null;
        foreach ($this->schedule_rows as $row) {
            if ($row['opens_at']<$row['closes_at'] && $row['closes_at']>$query[1][0] &&
                ($row['state']==='open' || ($row['state']==='scheduled' && $row['opens_at']<=$query[1][1]))) return '1';
        }
        return null;
    }
    public function prepare($sql,...$args) {
        if (str_contains($sql,'SELECT 1 FROM') && str_contains($sql,'opens_at<closes_at')) return array('session_poll_hint',$args);
        if (str_contains($sql,'WHERE slug IN')) return array('scoped_printers',$args);
        return parent::prepare($sql,...$args);
    }
    public function get_results($sql,$mode) {
        if (is_array($sql) && $sql[0]==='scoped_printers') {
            $this->reads++;
            return array_values(array_filter($this->rows['printers'],static function($row) use ($sql) {
                return in_array($row['slug'],$sql[1],true);
            }));
        }
        return parent::get_results($sql,$mode);
    }
}
$wpdb = new KidsPrintServiceTestDatabase();
$wpdb->rows['printers'] = array(
    1=>array('id'=>1,'slug'=>'kids-printer-1','name'=>'Development','profile'=>'ql1110-dk1247','enabled'=>1),
    2=>array('id'=>2,'slug'=>'kids-printer-2','name'=>'Candidate','profile'=>'ql820nwbc-dk1234','enabled'=>0),
    3=>array('id'=>3,'slug'=>'kids-printer-3','name'=>'Not scoped','profile'=>'ql1110-dk1247','enabled'=>1),
);
$options[SURFSIDE_KIDS_ENABLED_OPTION]='1';
$token = str_repeat('a',64);
$new_token = str_repeat('b',64);
$request = new KidsHeartbeatRequest('Bearer '.$token);
surfside_kids_register_print_service_routes();
expect(count($routes),1,'only heartbeat route registered');
expect($routes['surfside/v1/kids-print-service/heartbeat']['methods'],'POST','heartbeat requires POST');
expect($routes['surfside/v1/kids-print-service/heartbeat']['permission_callback'],'surfside_kids_print_service_permission','route requires authentication');
$role='kids-manager';
expect(surfside_kids_set_print_service_credential($token,array('kids-printer-1')),'denied','Kids Admin cannot provision machine credential');
expect(surfside_kids_revoke_print_service_credential(),'denied','Kids Admin cannot revoke machine credential');
$role='admin';
expect(surfside_kids_set_print_service_credential('weak',array('kids-printer-1')),'service_invalid','reject malformed token');
expect(surfside_kids_set_print_service_credential($token,array()),'service_invalid','reject empty scope');
expect(surfside_kids_set_print_service_credential($token,array('unknown')),'service_invalid','reject unknown scope');
$_POST=array('surfside_kids_service_nonce'=>'invalid','print_service_token'=>$token,'print_service_printers'=>array('kids-printer-1'));
try {
    surfside_kids_handle_print_service_action('configure_print_service');
    throw new LogicException('Invalid credential nonce accepted');
} catch (RuntimeException $e) {
    expect($e->getMessage(),'403','credential form requires nonce');
}
expect($option_writes,0,'rejected credential requests do not write options');
$_POST['surfside_kids_service_nonce']='valid:surfside_kids_configure_print_service';
$_POST['print_service_printers']=array('kids-printer-2','kids-printer-1','kids-printer-1');
expect(surfside_kids_handle_print_service_action('configure_print_service'),'service_saved','admin saves explicit scope');
$credential = surfside_kids_print_service_credential();
expect($credential['printers'],array('kids-printer-1','kids-printer-2'),'scope sorted and deduplicated');
expect($credential['digest'],hash('sha256',$token),'only digest stored');
expect(str_contains(json_encode($credential),$token),false,'plaintext not persisted');
expect(surfside_kids_set_print_service_credential($token,array('kids-printer-3')),'service_fresh_token','scope change requires new token');
$role='disabled';
$logged_in=false;
$reads=$wpdb->reads;
$writes=$option_writes;
expect(surfside_kids_print_service_permission(new KidsHeartbeatRequest())->data['status'],401,'missing credential rejected');
expect(surfside_kids_print_service_heartbeat(new KidsHeartbeatRequest('Bearer '.$new_token))->data['status'],401,'wrong credential rejected');
$ssl=false;
expect(surfside_kids_print_service_heartbeat($request)->data['status'],403,'insecure transport denied');
$ssl=true;
$options[SURFSIDE_KIDS_ENABLED_OPTION]='0';
expect(surfside_kids_print_service_heartbeat($request)->data['status'],503,'module disabled denies heartbeat');
$options[SURFSIDE_KIDS_ENABLED_OPTION]='1';
expect($wpdb->reads,$reads,'failed authentication performs no equipment reads');
expect($option_writes,$writes,'failed authentication writes no heartbeat');
expect(surfside_kids_print_service_permission($request),true,'machine token independent of staff login');
expect(surfside_kids_print_service_heartbeat(new KidsHeartbeatRequest('Bearer '.$token,'{"protocol_version":2}'))->data['status'],400,'unsupported protocol rejected');
expect(surfside_kids_print_service_heartbeat(new KidsHeartbeatRequest('Bearer '.$token,'{"protocol_version":1,"extra":1}'))->data['status'],400,'extra fields rejected');
expect(surfside_kids_print_service_heartbeat(new KidsHeartbeatRequest('Bearer '.$token,'{}',false))->data['status'],400,'non-JSON request rejected');
expect(surfside_kids_print_service_heartbeat(new KidsHeartbeatRequest('Bearer '.$token,str_repeat(' ',1025)))->data['status'],400,'oversized body rejected');
expect($option_writes,$writes,'invalid bodies write no heartbeat');
$result=surfside_kids_print_service_heartbeat($request);
expect($result['protocol_version'],1,'protocol version');
expect($result['dispatch_enabled'],false,'dispatch remains disabled');
expect(array_column($result['printers'],'printer_id'),array('kids-printer-1','kids-printer-2'),'only authorized printers returned');
expect($result['printers'][1]['enabled'],false,'disabled printer reported as configuration');
expect(array_column($result['printers'],'dispatch_supported'),array(false,false),'no printer dispatch supported');
expect(str_contains(json_encode($result),$token),false,'token absent from API response');
expect(str_contains(json_encode($result),$credential['digest']),false,'digest absent from API response');
expect(isset($result['jobs']),false,'no queue jobs exposed');
expect(isset($result['family_poll_seconds']),false,'legacy heartbeat unchanged');
expect($wpdb->schedule_reads,0,'legacy worker adds no schedule query');
$hint_request=new KidsHeartbeatRequest('Bearer '.$token,'{"protocol_version":1,"session_poll_hint":true}');
expect(surfside_kids_print_service_heartbeat($hint_request)['family_poll_seconds'],60,'empty schedule slows family discovery');
$hint_now=time();
foreach (array(
    array('scheduled',-60,60,2),
    array('scheduled',30,120,2),
    array('scheduled',120,240,60),
    array('open',120,240,2),
    array('closed',-60,60,60),
    array('open',-120,-60,60),
    array('open',120,60,60),
) as $case) {
    $wpdb->schedule_rows=array(array('state'=>$case[0],'opens_at'=>gmdate('Y-m-d H:i:s',$hint_now+$case[1]),'closes_at'=>gmdate('Y-m-d H:i:s',$hint_now+$case[2])));
    expect(surfside_kids_print_family_poll_seconds($hint_now),$case[3],'advisory interval for '.$case[0].' '.$case[1].' '.$case[2]);
}
$wpdb->schedule_error=true;
expect(surfside_kids_print_family_poll_seconds($hint_now),2,'database failure retains fast polling');
$wpdb->schedule_error=false;
$wpdb->last_error='';
$wpdb->schedule_rows=array();
expect(surfside_kids_print_service_heartbeat(new KidsHeartbeatRequest('Bearer '.$token,'{"protocol_version":1,"session_poll_hint":false}'))->data['status'],400,'only explicit opt-in accepted');
expect(surfside_kids_print_service_heartbeat(new KidsHeartbeatRequest('Bearer '.$new_token,'{"protocol_version":1,"session_poll_hint":true}'))->data['status'],401,'schedule hint requires authentication');

expect(is_int(surfside_kids_print_service_heartbeat_record($credential)),true,'heartbeat recorded');
$writes=$option_writes;
surfside_kids_print_service_heartbeat($request);
expect($option_writes,$writes,'rapid heartbeat does not write again');
$response=surfside_kids_print_service_no_cache(new KidsHeartbeatResponse(),null,$request);
expect($response->headers['Cache-Control'],'private, no-store, max-age=0','response not cacheable');
$role='admin';
$logged_in=true;
expect(surfside_kids_set_print_service_credential($new_token,array('kids-printer-3')),'service_saved','credential rotation');
expect(surfside_kids_print_service_heartbeat_record(surfside_kids_print_service_credential()),null,'old generation heartbeat ignored');
expect(surfside_kids_print_service_permission($request)->data['status'],401,'old token revoked by rotation');
expect(surfside_kids_print_service_permission(new KidsHeartbeatRequest('Bearer '.$new_token)),true,'new token accepted');
$options[SURFSIDE_KIDS_ENABLED_OPTION]='0';
expect(surfside_kids_revoke_print_service_credential(),'service_revoked','admin may revoke while disabled');
$options[SURFSIDE_KIDS_ENABLED_OPTION]='1';
expect(surfside_kids_print_service_permission(new KidsHeartbeatRequest('Bearer '.$new_token))->data['status'],401,'revoked token rejected');
expect(get_option(SURFSIDE_KIDS_PRINT_HEARTBEAT,false),false,'revocation clears heartbeat');
// Health reports are authenticated separately and scoped to enabled printers.
$role='admin';
$logged_in=true;
expect(surfside_kids_set_print_service_credential($token,array('kids-printer-1','kids-printer-2')),'service_saved','health pairing');
$credential = surfside_kids_print_service_credential();
surfside_kids_register_print_health_route();
expect($routes['surfside/v1/kids-print-service/health']['permission_callback'],'surfside_kids_print_service_permission','health route authenticated');
expect($routes['surfside/v1/kids-print-service/health']['methods'],'POST','health route requires POST');
$report = array('protocol_version'=>1,'printers'=>array(array(
    'printer_id'=>'kids-printer-1','profile'=>'ql1110-dk1247','monitoring'=>'responding','blockers'=>array()
)));
$health_request = new KidsHeartbeatRequest('Bearer '.$token,json_encode($report));
expect(surfside_kids_print_health_receive(new KidsHeartbeatRequest('',json_encode($report)))->data['status'],401,'health denies unauthenticated request');
$role='disabled';
$logged_in=false;
$reply = surfside_kids_print_health_receive($health_request);
expect($reply,array('protocol_version'=>1,'accepted'=>true,'dispatch_enabled'=>false),'health report does not enable dispatch');
expect(surfside_kids_print_health_status(),null,'machine identity does not grant staff status access');
$previous = get_option(SURFSIDE_KIDS_PRINT_HEALTH);
$writes = $option_writes;
surfside_kids_print_health_receive($health_request);
expect($option_writes,$writes,'identical rapid health report does not write again');
foreach (array('printer_id'=>'kids-printer-3','profile'=>'ql820nwbc-dk1234','monitoring'=>'unknown','blockers'=>array('arbitrary text')) as $key=>$value) {
    $invalid=$report;
    $invalid['printers'][0][$key]=$value;
    expect(surfside_kids_print_health_receive(new KidsHeartbeatRequest('Bearer '.$token,json_encode($invalid)))->data['status'],400,'reject invalid health '.$key);
}
$invalid=$report;
$invalid['printers'][]=$invalid['printers'][0];
expect(surfside_kids_print_health_receive(new KidsHeartbeatRequest('Bearer '.$token,json_encode($invalid)))->data['status'],400,'duplicate report denied');
$invalid=$report;
$invalid['printers'][0]=array('printer_id'=>'kids-printer-2','profile'=>'ql820nwbc-dk1234','monitoring'=>'responding','blockers'=>array());
expect(surfside_kids_print_health_receive(new KidsHeartbeatRequest('Bearer '.$token,json_encode($invalid)))->data['status'],400,'disabled candidate denied');
$invalid=$report;
$invalid['printers'][0]['blockers']=array('snmp_unavailable');
expect(surfside_kids_print_health_receive(new KidsHeartbeatRequest('Bearer '.$token,json_encode($invalid)))->data['status'],400,'responding report cannot claim unavailable probe');
expect(get_option(SURFSIDE_KIDS_PRINT_HEALTH),$previous,'invalid reports do not replace valid health');
$role='kids-manager';
$logged_in=true;
$status=surfside_kids_print_health_status();
expect($status['connection'],'No heartbeat yet','health not a heartbeat');
expect($status['printers'][0]['status'],'Unknown — Mac not connected','health alone cannot assert readiness');
surfside_kids_print_service_heartbeat($request);
$status=surfside_kids_print_health_status();
expect($status['printers'][0]['status'],'Ready (observed)','recent authenticated observation shown');
expect($status['printers'][1]['status'],'Disabled','disabled configuration overrides health');
expect($status['printers'][2]['status'],'Not authorized','unscoped printer not reported ready');
$report['printers'][0]['blockers']=array('cover_open','no_media_detected','ipp_not_ready','non_idle_phase');
expect(surfside_kids_print_health_receive(new KidsHeartbeatRequest('Bearer '.$token,json_encode($report)))['accepted'],true,'changed status immediately accepted');
$status=surfside_kids_print_health_status();
expect($status['printers'][0]['status'],'Not ready','blockers prevent ready');
expect(in_array('Close the printer cover.',$status['printers'][0]['details'],true),true,'actionable cover message');
expect(in_array('Load the correct label roll.',$status['printers'][0]['details'],true),true,'independent media fault remains visible');
expect(in_array('Printer is not idle.',$status['printers'][0]['details'],true),false,'secondary symptom hidden from primary status');
expect(in_array('non_idle_phase',$status['printers'][0]['diagnostics'],true),true,'secondary diagnosis preserved');
expect(in_array('ipp_not_ready',$status['printers'][0]['diagnostics'],true),true,'raw IPP blocker preserved');
$report['printers'][0]['monitoring']='unavailable';
$report['printers'][0]['blockers']=array('snmp_unavailable');
surfside_kids_print_health_receive(new KidsHeartbeatRequest('Bearer '.$token,json_encode($report)));
expect(surfside_kids_print_health_status()['printers'][0]['status'],'Status unavailable','unavailable probe not power-off claim');
$options[SURFSIDE_KIDS_PRINT_HEALTH]['received_at']=time()-121;
expect(surfside_kids_print_health_status()['printers'][0]['status'],'No recent health report','stale health fails closed');
surfside_kids_print_health_receive($health_request);
$options[SURFSIDE_KIDS_PRINT_HEARTBEAT]['received_at']=time()-121;
expect(surfside_kids_print_health_status()['connection'],'Heartbeat stale','stale heartbeat detected server-side');
expect(surfside_kids_print_health_status()['printers'][0]['status'],'Unknown — Mac not connected','old heartbeat overrides fresh health');
surfside_kids_print_service_heartbeat($request);
$empty=array('protocol_version'=>1,'printers'=>array());
surfside_kids_print_health_receive(new KidsHeartbeatRequest('Bearer '.$token,json_encode($empty)));
expect(surfside_kids_print_health_status()['printers'][0]['status'],'No recent health report','omitted printer observation cleared');
$role='kids-volunteer';
expect(surfside_kids_print_health_status(),null,'volunteer health management not yet exposed');
$role='admin';
surfside_kids_print_health_receive($health_request);
expect(surfside_kids_set_print_service_credential($new_token,array('kids-printer-1')),'service_saved','rotate credential');
surfside_kids_print_service_heartbeat(new KidsHeartbeatRequest('Bearer '.$new_token));
expect(surfside_kids_print_health_status()['printers'][0]['status'],'No recent health report','old credential generation cannot assert readiness');
expect(surfside_kids_print_health_receive($health_request)->data['status'],401,'old token cannot report health');
expect(surfside_kids_revoke_print_service_credential(),'service_revoked','revoke health credential');
expect(get_option(SURFSIDE_KIDS_PRINT_HEALTH,false),false,'health removed on revoke');
// Durable no-paper claim/result protocol. Real concurrency requires live SQL validation.
class KidsClaimTestDatabase extends KidsPrintServiceTestDatabase {
    public function get_row($query,$mode) {
        if (str_contains($query[0],'WHERE claim_id')) {
            $this->reads++;
            foreach ($this->jobs as $row) if (($row['claim_id'] ?? null) === $query[1]) return $row;
            return null;
        }
        if (str_contains($query[0],'WHERE printer_slug')) {
            $this->reads++;
            foreach ($this->jobs as $row) if ($row['printer_slug'] === $query[1] && $row['active_printer_id'] !== null) return $row;
            return null;
        }
        return parent::get_row($query,$mode);
    }
    public function update($table,$data,$where,$formats,$where_formats) {
        if ($table === 'fixture_surfside_kids_print_jobs' && !empty($data['claim_id'])) {
            foreach ($this->jobs as $row) {
                if (($row['claim_id'] ?? null) === $data['claim_id'] && $row['job_id'] !== $where['job_id']) return false;
            }
        }
        return parent::update($table,$data,$where,$formats,$where_formats);
    }
}
$wpdb = new KidsClaimTestDatabase();
$wpdb->rows['printers'] = array(
    1=>array('id'=>1,'slug'=>'kids-printer-1','name'=>'Development','profile'=>'ql1110-dk1247','enabled'=>1),
    2=>array('id'=>2,'slug'=>'kids-printer-2','name'=>'Other','profile'=>'ql1110-dk1247','enabled'=>1),
);
$role='admin';
$logged_in=true;
expect(surfside_kids_set_print_service_credential($token,array('kids-printer-1')),'service_saved','claim pairing');
$sql=implode("\n",surfside_kids_schema_sql());
expect(str_contains($sql,'UNIQUE KEY claim_id (claim_id)'),true,'unique durable claim key');
expect(str_contains($sql,'claim_generation char(32) DEFAULT NULL'),true,'additive claim generation');
surfside_kids_register_print_claim_routes();
expect($routes['surfside/v1/kids-print-service/claim']['permission_callback'],'surfside_kids_print_service_permission','claim authenticated');
expect($routes['surfside/v1/kids-print-service/result']['methods'],'POST','result requires POST');
$old_id=str_repeat('c',32);
$job_id=str_repeat('d',32);
$claim_id=str_repeat('e',32);
$other_claim=str_repeat('f',32);
$claim=array('protocol_version'=>1,'printer_id'=>'kids-printer-1','claim_id'=>$claim_id);
$claim_request=new KidsHeartbeatRequest('Bearer '.$token,json_encode($claim));
expect(surfside_kids_queue_test_print($old_id,1),'print_queued','old non-dispatchable test created');
expect(surfside_kids_print_claim_receive($claim_request)['job'],null,'old queue-only test cannot be claimed');
expect(surfside_kids_cancel_test_print($old_id),'print_cancelled','old test can be cancelled');
expect(surfside_kids_queue_test_print($job_id,2,'protocol_test'),'print_invalid','protocol test requires authorized printer');
$_POST=array('print_job_id'=>$job_id,'print_printer_id'=>'1','surfside_kids_print_nonce'=>'valid:surfside_kids_queue_protocol_test_'.$job_id);
expect(surfside_kids_handle_print_queue_action('queue_protocol_test'),'print_protocol_queued','explicit protocol test form');
expect($wpdb->jobs[$job_id]['dispatch_eligible'],0,'protocol test never dispatchable');
expect(surfside_kids_queue_test_print($job_id,1),'print_invalid','same job ID cannot switch kinds');
$role='disabled';
$logged_in=false;
expect(surfside_kids_print_claim_receive(new KidsHeartbeatRequest('',json_encode($claim)))->data['status'],401,'claim denies missing token');
$bad=$claim;
$bad['printer_id']='kids-printer-2';
expect(surfside_kids_print_claim_receive(new KidsHeartbeatRequest('Bearer '.$token,json_encode($bad)))->data['status'],403,'unscoped claim denied');
$reply=surfside_kids_print_claim_receive($claim_request);
expect($reply['job']['job_id'],$job_id,'claimed correct queued test');
expect($reply['job']['state'],'claimed','claim persisted');
expect($reply['dispatch_enabled'],false,'dispatch not enabled');
expect($reply['job']['dispatch_eligible'],false,'claim never authorizes physical print');
$writes=$wpdb->writes;
expect(surfside_kids_print_claim_receive($claim_request),$reply,'same claim replay returns same job');
expect($wpdb->writes,$writes,'claim replay does not mutate');
$bad=$claim;
$bad['claim_id']=$other_claim;
expect(surfside_kids_print_claim_receive(new KidsHeartbeatRequest('Bearer '.$token,json_encode($bad)))->data['status'],409,'different claim cannot acquire pending printer');
$result=array_merge($claim,array('job_id'=>$job_id,'outcome'=>'simulated'));
$bad=$result;
$bad['outcome']='completed';
expect(surfside_kids_print_result_receive(new KidsHeartbeatRequest('Bearer '.$token,json_encode($bad)))->data['status'],400,'physical completion forbidden');
$bad=$result;
$bad['claim_id']=$other_claim;
expect(surfside_kids_print_result_receive(new KidsHeartbeatRequest('Bearer '.$token,json_encode($bad)))->data['status'],409,'wrong claim cannot report');
$result_request=new KidsHeartbeatRequest('Bearer '.$token,json_encode($result));
$done=surfside_kids_print_result_receive($result_request);
expect($done['job']['state'],'simulated','simulated result persisted');
expect($wpdb->jobs[$job_id]['active_printer_id'],null,'terminal simulated result releases printer');
$writes=$wpdb->writes;
expect(surfside_kids_print_result_receive($result_request),$done,'result replay idempotent');
expect(surfside_kids_print_claim_receive($claim_request),$done,'terminal claim replay returns old result');
expect($wpdb->writes,$writes,'terminal replay does not mutate');
$role='admin';
$logged_in=true;
$next_job=str_repeat('1',32);
expect(surfside_kids_queue_test_print($next_job,1,'protocol_test'),'print_protocol_queued','new protocol test after result');
expect(surfside_kids_print_claim_receive($claim_request),$done,'old claim cannot acquire new job');
$next_claim=$claim;
$next_claim['claim_id']=$other_claim;
$next_request=new KidsHeartbeatRequest('Bearer '.$token,json_encode($next_claim));
expect(surfside_kids_print_claim_receive($next_request)['job']['job_id'],$next_job,'new claim acquires new job');
expect(surfside_kids_set_print_service_credential($new_token,array('kids-printer-1')),'service_saved','rotate token during claim');
expect(surfside_kids_print_claim_receive($next_request)->data['status'],401,'old token denied');
expect(surfside_kids_print_claim_receive(new KidsHeartbeatRequest('Bearer '.$new_token,json_encode($next_claim)))->data['status'],409,'new credential generation cannot take over prior claim');
expect(surfside_kids_cancel_test_print($next_job),'print_cancelled','admin can cancel claimed non-printing test');
expect($wpdb->jobs[$next_job]['active_printer_id'],null,'cancel releases simulation slot');
$bad=array_merge($next_claim,array('job_id'=>$next_job,'outcome'=>'simulated'));
expect(surfside_kids_print_result_receive(new KidsHeartbeatRequest('Bearer '.$new_token,json_encode($bad)))->data['status'],409,'cancelled old claim cannot report');
echo "Surfside Kids foundation, groups, equipment, queue, machine authentication, printer health and claim protocol checks passed.\n";

// Live tests use a separate contract and require explicit admin authorization.
surfside_kids_register_live_print_routes();
expect($routes['surfside/v1/kids-print-service/live-start']['permission_callback'],'surfside_kids_print_service_permission','live start authenticated');
expect($routes['surfside/v1/kids-print-service/live-result']['methods'],'POST','live result requires POST');
expect(str_contains(implode("\n",surfside_kids_schema_sql()),'live_evidence text'),true,'v5 evidence field');
$live_id=str_repeat('2',32);
$live_cid=str_repeat('3',32);
$live_claim=array('protocol_version'=>1,'printer_id'=>'kids-printer-1','claim_id'=>$live_cid);
$live_request=new KidsHeartbeatRequest('Bearer '.$new_token,json_encode($live_claim));
$role='kids-manager';
expect(surfside_kids_queue_test_print($live_id,1,'live_test'),'denied','live test requires Tools Admin');
$role='admin';
$_POST=array('print_job_id'=>$live_id,'print_printer_id'=>'1','surfside_kids_print_nonce'=>'valid:surfside_kids_queue_live_test_'.$live_id);
expect(surfside_kids_handle_print_queue_action('queue_live_test'),'print_invalid','live form requires explicit confirmation');
$_POST['confirm_live_test']='1';
expect(surfside_kids_handle_print_queue_action('queue_live_test'),'print_live_queued','confirmed live test queued');
expect($wpdb->jobs[$live_id]['dispatch_eligible'],1,'only fresh live job eligible');
expect(surfside_kids_print_claim_receive($live_request)['job'],null,'v1 protocol worker cannot claim live test');
expect(surfside_kids_cancel_test_print($live_id),'print_invalid','legacy cancellation cannot cancel live work');
expect(surfside_kids_live_claim_receive(new KidsHeartbeatRequest('',json_encode($live_claim)))->data['status'],401,'live claim requires token');
$bad=$live_claim;
$bad['printer_id']='kids-printer-2';
expect(surfside_kids_live_claim_receive(new KidsHeartbeatRequest('Bearer '.$new_token,json_encode($bad)))->data['status'],403,'live claim scoped');
$claimed=surfside_kids_live_claim_receive($live_request);
expect($claimed['job']['state'],'claimed','live claim persisted');
expect($claimed['send_granted'],false,'claim not permission to send');
expect(surfside_kids_live_claim_receive($live_request),$claimed,'live claim replay');
$start=array_merge($live_claim,array('job_id'=>$live_id));
$start_request=new KidsHeartbeatRequest('Bearer '.$new_token,json_encode($start));
expect(surfside_kids_live_start_receive($start_request)->data['status'],409,'no start without fresh health');
surfside_kids_print_service_heartbeat(new KidsHeartbeatRequest('Bearer '.$new_token));
$ready=array('protocol_version'=>1,'printers'=>array(array('printer_id'=>'kids-printer-1','profile'=>'ql1110-dk1247','monitoring'=>'responding','blockers'=>array())));
surfside_kids_print_health_receive(new KidsHeartbeatRequest('Bearer '.$new_token,json_encode($ready)));
$wpdb->jobs[$live_id]['created_at']=gmdate('Y-m-d H:i:s',time()-601);
expect(surfside_kids_live_start_receive($start_request)->data['status'],409,'expired test cannot start');
$wpdb->jobs[$live_id]['created_at']=gmdate('Y-m-d H:i:s');
$wpdb->rows['printers'][1]['enabled']=0;
expect(surfside_kids_live_start_receive($start_request)->data['status'],409,'disabled printer cannot start');
$wpdb->rows['printers'][1]['enabled']=1;
$grant=surfside_kids_live_start_receive($start_request);
expect($grant['send_granted'],true,'one initial send grant');
expect($grant['job']['state'],'sending','sending persisted before grant');
expect(surfside_kids_live_start_receive($start_request)['send_granted'],false,'start replay cannot authorize second send');
expect(surfside_kids_live_claim_receive($live_request)['send_granted'],false,'claim replay cannot authorize send');
expect(surfside_kids_cancel_live_test($live_id),'print_invalid','sending job cannot be casually cancelled');
$evidence=array('printer_uuid'=>'urn:uuid:00000000-0000-4000-8000-000000000001',
    'ipp_job_id'=>42,'ipp_job_uuid'=>'urn:uuid:00000000-0000-4000-8000-000000000002',
    'ipp_job_name'=>'surfside-'.$live_cid,'job_state'=>'processing','job_state_reasons'=>'none','impressions_completed'=>0);
$result=array_merge($start,array('outcome'=>'submitted','evidence'=>$evidence));
$submitted=surfside_kids_live_result_receive(new KidsHeartbeatRequest('Bearer '.$new_token,json_encode($result)));
expect($submitted['job']['state'],'submitted','IPP submission recorded');
expect($wpdb->jobs[$live_id]['active_printer_id'],1,'submitted retains printer slot');
$bad=$result;
$bad['outcome']='completed';
expect(surfside_kids_live_result_receive(new KidsHeartbeatRequest('Bearer '.$new_token,json_encode($bad)))->data['status'],400,'processing is not completion');
$uncertain=array_merge($start,array('outcome'=>'uncertain','evidence'=>null));
expect(surfside_kids_live_result_receive(new KidsHeartbeatRequest('Bearer '.$new_token,json_encode($uncertain)))['job']['state'],'uncertain','ambiguous outcome held');
expect($wpdb->jobs[$live_id]['active_printer_id'],1,'uncertain retains slot');
expect(surfside_kids_queue_test_print(str_repeat('4',32),1,'live_test'),'print_busy','no second job while uncertain');
$evidence['job_state']='completed';
$evidence['job_state_reasons']='job-completed-successfully';
$evidence['impressions_completed']=1;
$complete=array_merge($start,array('outcome'=>'completed','evidence'=>$evidence));
$bad=$complete;
$bad['evidence']['ipp_job_uuid']='urn:uuid:00000000-0000-4000-8000-000000000003';
expect(surfside_kids_live_result_receive(new KidsHeartbeatRequest('Bearer '.$new_token,json_encode($bad)))->data['status'],409,'IPP identity cannot change');
$done=surfside_kids_live_result_receive(new KidsHeartbeatRequest('Bearer '.$new_token,json_encode($complete)));
expect($done['job']['state'],'completed','exact successful one-label evidence accepted');
expect($wpdb->jobs[$live_id]['active_printer_id'],null,'verified completion releases slot');
expect(surfside_kids_live_result_receive(new KidsHeartbeatRequest('Bearer '.$new_token,json_encode($complete))),$done,'completion replay idempotent');
expect(surfside_kids_live_start_receive($start_request)['send_granted'],false,'completed job never grants send');
$next_live=str_repeat('4',32);
expect(surfside_kids_queue_test_print($next_live,1,'live_test'),'print_live_queued','fresh separate physical test allowed');
expect(surfside_kids_cancel_live_test($next_live),'print_cancelled','queued physical test can be cancelled before sending');

// Both live-test printers can have separate active jobs, and profile changes
// cannot authorize transmission of an already claimed job.
$wpdb->rows['printers'][2]['profile']='ql820nwbc-dk1234';
expect(array_column(surfside_kids_test_printers('live_test'),'id'),array(1,2),'both live test profiles offered');
expect(array_column(surfside_kids_test_printers(),'id'),array(1),'legacy tests still development only');
expect(surfside_kids_set_print_service_credential($token,array('kids-printer-1','kids-printer-2')),'service_saved','dual scope');
$dual_a=str_repeat('5',32);
$dual_b=str_repeat('6',32);
$dual_ca=str_repeat('7',32);
$dual_cb=str_repeat('8',32);
expect(surfside_kids_queue_test_print($dual_a,1,'live_test'),'print_live_queued','development printer queued');
expect(surfside_kids_queue_test_print($dual_b,2,'live_test'),'print_live_queued','candidate printer queued independently');
expect(surfside_kids_queue_test_print(str_repeat('9',32),2,'live_test'),'print_busy','candidate printer still exclusive');
$dual_claim_a=array('protocol_version'=>1,'printer_id'=>'kids-printer-1','claim_id'=>$dual_ca);
$dual_claim_b=array('protocol_version'=>1,'printer_id'=>'kids-printer-2','claim_id'=>$dual_cb);
expect(surfside_kids_live_claim_receive(new KidsHeartbeatRequest('Bearer '.$token,json_encode($dual_claim_a)))['job']['job_id'],$dual_a,'first claim routed correctly');
expect(surfside_kids_live_claim_receive(new KidsHeartbeatRequest('Bearer '.$token,json_encode($dual_claim_b)))['job']['profile'],'ql820nwbc-dk1234','candidate claim profile');
surfside_kids_print_service_heartbeat(new KidsHeartbeatRequest('Bearer '.$token));
$dual_ready=array('protocol_version'=>1,'printers'=>array(
    array('printer_id'=>'kids-printer-1','profile'=>'ql1110-dk1247','monitoring'=>'responding','blockers'=>array()),
    array('printer_id'=>'kids-printer-2','profile'=>'ql820nwbc-dk1234','monitoring'=>'responding','blockers'=>array())
));
surfside_kids_print_health_receive(new KidsHeartbeatRequest('Bearer '.$token,json_encode($dual_ready)));
$dual_start_a=array_merge($dual_claim_a,array('job_id'=>$dual_a));
$dual_start_b=array_merge($dual_claim_b,array('job_id'=>$dual_b));
$dual_req_b=new KidsHeartbeatRequest('Bearer '.$token,json_encode($dual_start_b));
$wpdb->rows['printers'][2]['profile']='ql1110-dk1247';
expect(surfside_kids_live_start_receive($dual_req_b)->data['status'],409,'claimed profile change blocks send');
$wpdb->rows['printers'][2]['profile']='ql820nwbc-dk1234';
expect(surfside_kids_live_start_receive($dual_req_b)['send_granted'],true,'candidate receives explicit send grant');
expect(surfside_kids_live_start_receive($dual_req_b)['send_granted'],false,'candidate grant not replayed');
expect(surfside_kids_live_start_receive(new KidsHeartbeatRequest('Bearer '.$token,json_encode($dual_start_a)))['send_granted'],true,'other printer receives independent grant');
foreach (array($dual_start_a,$dual_start_b) as $dual_start) {
    $dual_evidence=$evidence;
    $dual_evidence['ipp_job_name']='surfside-'.$dual_start['claim_id'];
    $dual_result=array_merge($dual_start,array('outcome'=>'completed','evidence'=>$dual_evidence));
    expect(surfside_kids_live_result_receive(new KidsHeartbeatRequest('Bearer '.$token,json_encode($dual_result)))['job']['state'],'completed','each printer completes its own job');
}
// Render the actual dashboard panel with both scoped live profiles.
ob_start();
surfside_kids_print_queue_panel();
$dual_html=ob_get_clean();
expect(str_contains($dual_html,'<option value="1">Development</option>'),true,'dashboard offers development printer');
expect(str_contains($dual_html,'<option value="2">Other</option>'),true,'dashboard offers candidate printer');
expect(str_contains($dual_html,'Two child labels + guardian tag'),true,'family batch option shown');
$batch_id=str_repeat('a',31).'1';
$batch_cid=str_repeat('a',31).'2';
expect(surfside_kids_queue_test_print($batch_id,2,'live_test',4),'print_invalid','unsupported count rejected');
expect(surfside_kids_queue_test_print($batch_id,1,'protocol_test',3),'print_invalid','protocol worker cannot receive batches');
$_POST=array('print_job_id'=>$batch_id,'print_printer_id'=>'2','print_label_count'=>'3',
    'surfside_kids_print_nonce'=>'valid:surfside_kids_queue_live_test_'.$batch_id,'confirm_live_test'=>'1');
expect(surfside_kids_handle_print_queue_action('queue_live_test'),'print_live_queued','explicit family batch queued');
expect(surfside_kids_handle_print_queue_action('queue_live_test'),'print_duplicate','batch replay idempotent');
$_POST['print_label_count']='2';
expect(surfside_kids_handle_print_queue_action('queue_live_test'),'print_invalid','same request cannot change count');
$batch_claim=array('protocol_version'=>1,'printer_id'=>'kids-printer-2','claim_id'=>$batch_cid);
$batch_claim_request=new KidsHeartbeatRequest('Bearer '.$token,json_encode($batch_claim));
expect(surfside_kids_live_claim_receive($batch_claim_request)['job']['label_count'],3,'batch count returned at claim');
$batch_start=array_merge($batch_claim,array('job_id'=>$batch_id));
$batch_start_request=new KidsHeartbeatRequest('Bearer '.$token,json_encode($batch_start));
$batch_grant=surfside_kids_live_start_receive($batch_start_request);
expect($batch_grant['send_granted'],true,'batch granted once');
expect($batch_grant['job']['label_count'],3,'batch start retains count');
expect(surfside_kids_live_start_receive($batch_start_request)['send_granted'],false,'batch replay never grants transmission');
$batch_evidence=$evidence;
$batch_evidence['ipp_job_name']='surfside-'.$batch_cid;
$batch_evidence['impressions_completed']=2;
$batch_result=array_merge($batch_start,array('outcome'=>'completed','evidence'=>$batch_evidence));
expect(surfside_kids_live_result_receive(new KidsHeartbeatRequest('Bearer '.$token,json_encode($batch_result)))->data['status'],400,'partial batch cannot complete');
$batch_result['evidence']['impressions_completed']=4;
expect(surfside_kids_live_result_receive(new KidsHeartbeatRequest('Bearer '.$token,json_encode($batch_result)))->data['status'],400,'excess count rejected');
$batch_result['outcome']='submitted';
$batch_result['evidence']['job_state']='processing';
$batch_result['evidence']['job_state_reasons']='none';
$batch_result['evidence']['impressions_completed']=2;
expect(surfside_kids_live_result_receive(new KidsHeartbeatRequest('Bearer '.$token,json_encode($batch_result)))['job']['state'],'submitted','partial progress remains submitted');
$batch_result['outcome']='completed';
$batch_result['evidence']['job_state']='completed';
$batch_result['evidence']['job_state_reasons']='job-completed-successfully';
$batch_result['evidence']['impressions_completed']=3;
expect(surfside_kids_live_result_receive(new KidsHeartbeatRequest('Bearer '.$token,json_encode($batch_result)))['job']['state'],'completed','exact batch count completes');
expect($wpdb->jobs[$batch_id]['active_printer_id'],null,'complete batch releases printer');
// Restore fixture scope and profile for subsequent unrelated checks.
$wpdb->rows['printers'][2]['profile']='ql1110-dk1247';
expect(surfside_kids_set_print_service_credential($new_token,array('kids-printer-1')),'service_saved','restore fixture pairing');

echo "Live test contract checks passed.\n";

expect(surfside_kids_print_job_display(array('kind'=>'live_test','state'=>'completed')),array('status'=>'Completed','kind'=>'Test print'),'concise live completion');
expect(surfside_kids_print_job_display(array('kind'=>'protocol_test','state'=>'simulated')),array('status'=>'Simulated','kind'=>'Simulated test'),'concise simulation');
expect(surfside_kids_status_tone('Uncertain'),'bad','uncertain status remains prominent');
expect(surfside_kids_status_tone('Ready (observed)'),'good','observed ready status');
$role='kids-volunteer';
expect(surfside_kids_print_history_html(array(),array()),null,'volunteer cannot retrieve print history fragment');
$role='admin';
function esc_html($value) { return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8'); }
function esc_attr($value) { return esc_html($value); }
function esc_url($value) { return esc_html($value); }
function wp_create_nonce($action) { return 'valid:'.$action; }
function wp_date($format,$stamp) { return gmdate($format,$stamp); }
$fixture_job=array('job_id'=>str_repeat('a',32),'printer_slug'=>'kids-printer-1','profile'=>'ql1110-dk1247',
    'kind'=>'live_test','state'=>'completed','dispatch_eligible'=>1,'active_printer_id'=>null,
    'created_at'=>'2026-12-06 02:13:00','updated_at'=>'2026-12-06 02:13:49','reason'=>'ipp_verified_output');
$html=surfside_kids_print_history_html(array($fixture_job),array('kids-printer-1'=>'<script>unsafe</script>'));
expect(str_contains($html,'<script>'),false,'printer names escaped in history fragment');
expect(str_contains($html,'&lt;script&gt;'),true,'printer name shown as text');
expect(str_contains($html,'Completed'),true,'completed job rendered');
expect(str_contains($html,'cancel_live_test'),false,'completed physical job cannot be cancelled');
$fixture_job['state']='queued';
$fixture_job['active_printer_id']=1;
$html=surfside_kids_print_history_html(array($fixture_job),array());
expect(str_contains($html,'cancel_live_test'),true,'queued physical job retains cancellation form');
echo "Dashboard presentation checks passed.\n";

expect(surfside_kids_print_queue_summary(array()),array('label'=>'No pending jobs','tone'=>'neutral'),'empty collapsed queue');
expect(surfside_kids_print_queue_summary(null),array('label'=>'Status unavailable','tone'=>'bad'),'unavailable queue not presented as empty');
expect(surfside_kids_print_queue_summary(array($fixture_job)),array('label'=>'1 active job','tone'=>'pending'),'active job visible when collapsed');
$fixture_job['state']='uncertain';
expect(surfside_kids_print_queue_summary(array($fixture_job)),array('label'=>'1 job needs attention','tone'=>'bad'),'uncertain job visible when collapsed');
$ready_row=array('name'=>'Printer 1','printer_id'=>'kids-printer-1','status'=>'Ready (observed)',
    'details'=>array('Expected model and media; printer reported idle.'),'diagnostics'=>array());
expect(surfside_kids_printer_display($ready_row),array('status'=>'Ready','message'=>'Correct label roll detected. Printer is idle.','tone'=>'good'),'plain-language ready display');
$fault_row=array_merge($ready_row,array('status'=>'Not ready','details'=>array('Close the printer cover.','Load the correct label roll.'),'diagnostics'=>array('cover_open','no_media_detected','ipp_not_ready')));
expect(surfside_kids_printer_display($fault_row)['message'],'Close the printer cover. Load the correct label roll.','independent actionable faults preserved');
$html=surfside_kids_print_health_html(array('connection'=>'Heartbeat received recently','printers'=>array($ready_row,$fault_row)));
expect(str_contains($html,'Print server'),true,'friendly connection label');
expect(str_contains($html,'Mac print service'),false,'platform not shown as server label');
expect(strpos($html,'>Ready</span>') < strpos($html,'Correct label roll detected.'),true,'status precedes explanation');
expect(str_contains($html,'Close the printer cover.'),true,'fault guidance rendered');
ob_start();
surfside_kids_test_print_form(array(array('id'=>1,'name'=>'Printer 1')));
$html=ob_get_clean();
expect(str_contains($html,'type="submit" name="confirm_live_test" value="1"'),true,'clicking test print supplies explicit confirmation');
expect(str_contains($html,'type="checkbox"'),false,'no redundant confirmation checkbox');
expect(str_contains($html,'queue_protocol_test'),false,'no simulated test action');
echo "Simplified printing display checks passed.\n";


// Family storage is additive, transactional and does not establish access rights.
$family_tables=surfside_kids_family_table_names();
expect(count($family_tables),12,'family, care, pickup, safety and parent account tables');
expect(count(surfside_kids_table_names()),21,'retain existing tables and add transactional print intents');
$family_sql=implode("\n",surfside_kids_family_schema_sql());
expect(substr_count($family_sql,'ENGINE=InnoDB'),12,'transactional family storage');
expect(str_contains($family_sql,'PRIMARY KEY  (family_id,child_id)'),true,'children may belong to multiple households without duplicate membership');
expect(str_contains($family_sql,'PRIMARY KEY  (family_id,guardian_id)'),true,'guardians may belong to multiple households');
expect(str_contains($family_sql,'PRIMARY KEY  (child_id,guardian_id)'),true,'child-specific relationship uniqueness');
expect(str_contains($family_sql,'UNIQUE KEY phone'),false,'shared phone numbers not treated as identity');
expect(str_contains($family_sql,'UNIQUE KEY email'),false,'shared emails not treated as identity');
foreach (array('can_pickup','can_checkin','can_manage','firebase_uid','password','restriction_notes') as $field) {
    expect(str_contains($family_sql,$field),false,'membership schema grants no rights or stores credentials: '.$field);
}
expect(array_keys(surfside_kids_family_schema_columns()),array_keys($family_tables),'all family columns covered by schema verification');
expect(array_keys(surfside_kids_family_primary_keys()),array_keys($family_tables),'all family primary keys covered by schema verification');
class KidsFamilySchemaFixture {
    public $prefix='fixture_';
    public $options='fixture_options';
    public $last_error='';
    public $bad_key=false;
    public $bad_engine=false;
    public $missing_column=false;
    public function get_charset_collate() { return ''; }
    public function get_col($sql,$index) {
        foreach (surfside_kids_schema_sql() as $statement) {
            if (!preg_match('/CREATE TABLE (\w+) \(/',$statement,$matches)) continue;
            if ($sql !== 'SHOW COLUMNS FROM '.$matches[1]) continue;
            preg_match_all('/^\s{12}([a-z_]+) (?:bigint|varchar|char|datetime|date|tinyint|smallint|int|text)\b/m',$statement,$columns);
            $result=$columns[1];
            if ($this->missing_column && str_ends_with($matches[1],'_children')) $result=array_values(array_diff($result,array('birth_date')));
            return $result;
        }
        return array();
    }
    public function get_results($sql,$mode) {
        foreach (surfside_kids_schema_sql() as $statement) {
            preg_match('/CREATE TABLE (\w+) \(/',$statement,$matches);
            if ($sql !== 'SHOW INDEX FROM '.$matches[1]) continue;
            preg_match_all('/^\s+(PRIMARY KEY|UNIQUE KEY \w+)\s+\(([^)]+)\)/m',$statement,$keys,PREG_SET_ORDER);
            $result=array();
            foreach ($keys as $key) {
                $name=$key[1]==='PRIMARY KEY' ? 'PRIMARY' : substr($key[1],11);
                $columns=explode(',',$key[2]);
                if ($this->bad_key && str_ends_with($matches[1],'_family_children') && $name==='PRIMARY') $columns=array('family_id');
                foreach ($columns as $i=>$column) $result[]=array('Non_unique'=>0,'Key_name'=>$name,'Seq_in_index'=>$i+1,'Column_name'=>trim($column));
            }
            return $result;
        }
        return array();
    }
    public function prepare($sql,...$args) { return $args[0]; }
    public function get_var($query) { return $this->bad_engine ? 'MyISAM' : 'InnoDB'; }
}
$wpdb=new KidsFamilySchemaFixture();
expect(surfside_kids_verify_schema(),true,'v19 verification accepts complete transactional schema');
$wpdb->bad_key=true;
expect(surfside_kids_verify_schema(),false,'missing composite key fails upgrade');
$wpdb->bad_key=false;
$wpdb->bad_engine=true;
expect(surfside_kids_verify_schema(),false,'nontransactional family storage fails upgrade');
$wpdb->bad_engine=false;
$wpdb->missing_column=true;
expect(surfside_kids_verify_schema(),false,'missing child column fails upgrade');
echo "Family storage checks passed.\n";

// v15 explicit upgrade: dbDelta does not convert existing storage engines.
// Simulate per-table engine metadata and the bounded legacy-table conversion.
class KidsConfigurationEngineFixture extends KidsFamilySchemaFixture {
    public $engines=array();
    public $alters=array();
    public $fail_conversion=false;
    public function get_var($query) {
        return array_key_exists($query,$this->engines)?$this->engines[$query]:'InnoDB';
    }
    public function query($sql) {
        $this->alters[]=$sql;
        if (!preg_match('/\AALTER TABLE (fixture_surfside_kids_(?:groups|stations|printers|print_jobs)) ENGINE=InnoDB\z/',$sql,$parts) || $this->fail_conversion) return false;
        $this->engines[$parts[1]]='InnoDB';
        return 1;
    }
}
$wpdb=new KidsConfigurationEngineFixture();
$failure=null;
$tables=surfside_kids_table_names();
$wpdb->engines[$tables['groups']]='MyISAM';
$wpdb->engines[$tables['stations']]='MyISAM';
$wpdb->engines[$tables['printers']]='MyISAM';
$wpdb->engines[$tables['print_jobs']]='MyISAM';
expect(surfside_kids_verify_schema($failure),false,'legacy group engine fails verification');
expect($failure,'engine_required:groups','diagnostic identifies group storage engine');
expect(surfside_kids_upgrade_configuration_engines($failure),true,'explicit upgrade converts legacy configuration');
expect($wpdb->alters,array('ALTER TABLE '.$tables['groups'].' ENGINE=InnoDB','ALTER TABLE '.$tables['stations'].' ENGINE=InnoDB','ALTER TABLE '.$tables['printers'].' ENGINE=InnoDB','ALTER TABLE '.$tables['print_jobs'].' ENGINE=InnoDB'),'only permitted plugin tables converted');
expect(surfside_kids_verify_schema($failure),true,'v19 verified after conversion');
expect($failure,null,'verification clears previous diagnostic');
expect(surfside_kids_upgrade_configuration_engines($failure),true,'retry is safe');
expect(count($wpdb->alters),4,'no redundant engine conversions');
$wpdb->engines[$wpdb->options]='MyISAM';
expect(surfside_kids_verify_schema($failure),true,'nontransactional WordPress options no longer block upgrade');
expect($failure,null,'no core engine requirement');
$wpdb->engines[$tables['station_credentials']]='MyISAM';
expect(surfside_kids_verify_schema($failure),false,'credential storage must be transactional');
expect($failure,'engine_required:station_credentials','dedicated storage failure identified');
$wpdb->engines[$tables['station_credentials']]='InnoDB';
$wpdb->engines[$tables['print_intents']]='MyISAM';
expect(surfside_kids_verify_schema($failure),false,'print intent storage must be transactional');
expect($failure,'engine_required:print_intents','outbox engine diagnostic');
$wpdb->engines[$tables['print_intents']]='InnoDB';
expect(count($wpdb->alters),4,'core table never altered');
$wpdb->engines[$wpdb->options]='InnoDB';
$wpdb->engines[$tables['stations']]='MyISAM';
$wpdb->fail_conversion=true;
expect(surfside_kids_upgrade_configuration_engines($failure),false,'conversion failure blocks upgrade');
expect($failure,'engine_conversion:stations','conversion diagnostic identifies station table');
$wpdb->fail_conversion=false;
$wpdb->engines[$tables['stations']]=null;
expect(surfside_kids_upgrade_configuration_engines($failure),false,'unknown engine fails closed');
expect($failure,'engine_unreadable:stations','unknown engine diagnostic');
expect(str_contains(surfside_kids_schema_failure_notice('engine_required:options'),'WordPress options table'),true,'bounded administrator message');
expect(surfside_kids_schema_failure_notice('engine_required:unknown_table'),'','unknown diagnostic suppressed');
echo "Schema v15 engine migration and diagnostic checks passed.\n";



// Family registration uses new test-only households with durable creator attribution.
function get_current_user_id() { return $GLOBALS['family_actor'] ?? 0; }
function is_email($value) { return filter_var($value,FILTER_VALIDATE_EMAIL) !== false; }
$family_actor=123;
$ssl=true;
$logged_in=true;
$role='admin';
expect(surfside_kids_dashboard_view('families'),'families','authorized administrator families view');
expect(str_contains($family_sql,'is_test tinyint(1) unsigned NOT NULL DEFAULT 0'),true,'explicit test marker');
expect(str_contains($family_sql,'created_by_user_id bigint(20) unsigned DEFAULT NULL'),true,'creation actor field');
$raw_family=array('name'=>'Example family','guardian'=>array('first_name'=>'Sample','last_name'=>'Guardian','phone'=>'555-0100','email'=>'sample@example.invalid'),
    'children'=>array(array('first_name'=>'Sample','last_name'=>'Child','preferred_name'=>'','grade'=>'2','relationship'=>'Father','birth_date'=>'2019-02-28','preferred_group_id'=>'1')));
expect(surfside_kids_family_registration_fields($raw_family)['children'][0]['preferred_group_id'],1,'valid registration fields');
$bad_family=$raw_family;
$bad_family['children'][0]['birth_date']='2019-02-29';
expect(surfside_kids_family_registration_fields($bad_family),null,'reject impossible birthday');
$bad_family=$raw_family;
$bad_family['children'][0]['preferred_group_id']='1 OR 1=1';
expect(surfside_kids_family_registration_fields($bad_family),null,'reject invalid group identifier');
$bad_family=$raw_family;
$bad_family['guardian']['email']='not-an-email';
expect(surfside_kids_family_registration_fields($bad_family),null,'reject invalid email');
$bad_family=$raw_family;
$bad_family['children']=array_fill(0,9,$raw_family['children'][0]);
expect(surfside_kids_family_registration_fields($bad_family),null,'bounded registration size');

class KidsFamilyRegistrationFixture {
    public $prefix='fixture_';
    public $last_error='';
    public $rows=array();
    public $reads=0;
    public $writes=0;
    public $fail_table='';
    public $reconnect_table='';
    public $marker=null;
    public $snapshot=null;
    public $suppressed=false;
    public function suppress_errors($value) { $old=$this->suppressed; $this->suppressed=$value; return $old; }
    public function prepare($sql,...$args) { return array($sql,$args); }
    public function get_row($query,$mode) {
        $this->reads++;
        if (str_contains($query[0],'fixture_surfside_kids_family_audit')) {
            foreach ($this->rows['fixture_surfside_kids_family_audit'] ?? array() as $row)
                if ($row['family_id']===$query[1][0] && $row['id']===$query[1][1]) return array('id'=>$row['id']);
            return null;
        }
        if (str_contains($query[0],'fixture_surfside_kids_families')) {
            foreach ($this->rows['fixture_surfside_kids_families'] ?? array() as $row) {
                if ($row['id'] === $query[1][0] && (!str_contains($query[0],'AND is_test=1') || $row['is_test']===1)) return $row;
            }
        }
        return null;
    }
    public function get_results($query,$mode) {
        $this->reads++;
        if (is_string($query) && str_contains($query,'fixture_surfside_kids_groups')) return array(
            array('id'=>1,'name'=>'Kids Cove','enabled'=>1),array('id'=>2,'name'=>'Nursery','enabled'=>0));
        if (is_string($query) && str_contains($query,'fixture_surfside_kids_families')) return array_values(array_filter(
            $this->rows['fixture_surfside_kids_families'] ?? array(),static function($row){return $row['is_test']===1;}));
        throw new RuntimeException('Unexpected registration fixture query');
    }
    public function query($query) {
        $this->last_error='';
        if ($query==='START TRANSACTION') { $this->snapshot=$this->rows; return 0; }
        if ($query==='COMMIT') { $this->snapshot=null; return 0; }
        if ($query==='ROLLBACK') { if ($this->snapshot!==null) $this->rows=$this->snapshot; $this->snapshot=null; return 0; }
        if ($query==='SET @surfside_kids_registration = NULL') { $this->marker=null; return 0; }
        if (is_array($query) && $query[0]==='SET @surfside_kids_registration = %s') { $this->marker=$query[1][0]; return 0; }
        if (!is_array($query) || !preg_match('/\AINSERT INTO (\w+) \(([^)]+)\) SELECT (.+) WHERE @surfside_kids_registration = %s\z/',$query[0],$parts)) throw new RuntimeException('Unexpected write');
        $table=$parts[1];
        $args=$query[1];
        $marker=array_pop($args);
        if ($table===$this->reconnect_table) {
            if ($this->snapshot!==null) $this->rows=$this->snapshot;
            $this->snapshot=null; $this->marker=null;
        }
        if ($marker!==$this->marker || $this->snapshot===null) return 0;
        if ($table===$this->fail_table) return false;
        $row=array();
        $columns=explode(',',$parts[2]);
        $values=explode(',',$parts[3]);
        foreach ($columns as $i=>$column) $row[$column]=$values[$i]==='NULL' ? null : array_shift($args);
        if ($table==='fixture_surfside_kids_families') {
            foreach ($this->rows[$table] ?? array() as $old) if ($old['id']===$row['id']) return false;
        }
        $this->rows[$table][]=$row;
        $this->writes++;
        return 1;
    }
}
$wpdb=new KidsFamilyRegistrationFixture();
$req_id=str_repeat('1',32);
$role='kids-volunteer';
expect(surfside_kids_dashboard_view('families'),'attendance','volunteer cannot select families');
expect(surfside_kids_create_test_family($req_id,$raw_family),'family_denied','volunteer registration denied');
expect(surfside_kids_test_family_list(),null,'volunteer family list denied');
expect(surfside_kids_test_family_profile($req_id),null,'volunteer profile denied');
expect($wpdb->reads,0,'unauthorized family actions do not read data');
$role='kids-manager';
$ssl=false;
expect(surfside_kids_create_test_family($req_id,$raw_family),'family_denied','HTTPS required');
$ssl=true;
$family_actor=0;
expect(surfside_kids_create_test_family($req_id,$raw_family),'family_denied','authenticated actor required');
$family_actor=123;
$_POST=array('family_request_id'=>$req_id,'surfside_kids_family_nonce'=>'invalid','family'=>$raw_family);
try {
    surfside_kids_handle_family_create();
    throw new LogicException('Invalid registration nonce accepted');
} catch (RuntimeException $e) { expect($e->getMessage(),'403','registration requires bound nonce'); }
$bad_family=$raw_family;
$bad_family['children'][0]['preferred_group_id']='2';
expect(surfside_kids_create_test_family($req_id,$bad_family),'family_invalid','disabled preferred group rejected');
expect($wpdb->writes,0,'no writes before validation');
$wpdb->fail_table='fixture_surfside_kids_family_children';
expect(surfside_kids_create_test_family($req_id,$raw_family),'family_failed','failed membership fails registration');
expect($wpdb->rows,array(),'rollback removes partial registration');
$wpdb->fail_table='';
$wpdb->reconnect_table='fixture_surfside_kids_children';
expect(surfside_kids_create_test_family($req_id,$raw_family),'family_failed','lost session fails closed');
expect($wpdb->rows,array(),'session marker prevents orphan writes after reconnect');
$wpdb->reconnect_table='';
$raw_family['children'][]=array_merge($raw_family['children'][0],array('first_name'=>'Second','relationship'=>'','preferred_group_id'=>''));
$_POST=array('family_request_id'=>$req_id,'surfside_kids_family_nonce'=>'valid:surfside_kids_create_test_family_'.$req_id,'family'=>$raw_family);
expect(surfside_kids_handle_family_create(),'family_created','authorized registration creates family');
expect(count($wpdb->rows['fixture_surfside_kids_families']),1,'one household');
expect(count($wpdb->rows['fixture_surfside_kids_guardians']),1,'one independent guardian');
expect(count($wpdb->rows['fixture_surfside_kids_children']),2,'two independent children');
expect(count($wpdb->rows['fixture_surfside_kids_family_children']),2,'both household memberships');
expect(count($wpdb->rows['fixture_surfside_kids_child_guardians']),1,'only explicit descriptive relationship stored');
expect($wpdb->rows['fixture_surfside_kids_families'][0]['is_test'],1,'test registration explicitly marked');
expect($wpdb->rows['fixture_surfside_kids_families'][0]['created_by_user_id'],123,'creator attribution persisted');
$writes=$wpdb->writes;
expect(surfside_kids_handle_family_create(),'family_duplicate','replay does not create second family');
expect($wpdb->writes,$writes,'replay does not write');
$family_actor=124;
expect(surfside_kids_handle_family_create(),'family_failed','another actor cannot replay creation request');
expect($wpdb->writes,$writes,'cross-actor replay does not mutate');
expect(count(surfside_kids_test_family_list()),1,'admin can list test family');
echo "Family registration checks passed.\n";

foreach (surfside_kids_relationship_options() as $relationship) {
    $choice=$raw_family;
    $choice['children'][0]['relationship']=$relationship;
    expect(surfside_kids_family_registration_fields($choice)['children'][0]['relationship'],$relationship,'valid descriptive relationship: '.$relationship);
}
$choice=$raw_family;
$choice['children'][0]['relationship']='';
expect(surfside_kids_family_registration_fields($choice)['children'][0]['relationship'],'','optional relationship remains optional');
foreach (array('Parent','Grandmother','Grandfather','Foster parent','Aunt','Uncle','Adoptive parent','Stepmother','Stepfather','Pickup approved','<b>Father</b>','father',array('Father')) as $invalid) {
    $choice=$raw_family;
    $choice['children'][0]['relationship']=$invalid;
    expect(surfside_kids_family_registration_fields($choice),null,'reject unsupported relationship value');
}
ob_start();
surfside_kids_family_child_fields('0',array());
surfside_kids_family_child_fields('__INDEX__',array());
$html=ob_get_clean();
expect(str_contains($html,'<select name="family[children][0][relationship]">'),true,'initial child relationship dropdown');
expect(str_contains($html,'<select name="family[children][__INDEX__][relationship]">'),true,'additional child relationship dropdown');
expect(str_contains($html,'<option value="Father">Father</option>'),true,'father choice available');
expect(str_contains($html,'<option value="Other">Other</option>'),true,'other choice available');
echo "Relationship dropdown checks passed.\n";


class KidsFamilyManagementFixture extends KidsFamilyRegistrationFixture {
    public function get_var($query) {
        if (!str_contains($query[0],'FOR UPDATE') || $query[1][1]!==$this->marker || $this->snapshot===null) return null;
        $row=$this->get_row(array('SELECT id FROM fixture_surfside_kids_families WHERE id=%s AND is_test=1',array($query[1][0])),ARRAY_A);
        return $row['id'] ?? null;
    }
    public function get_col($query,$index=0) {
        if (!preg_match('/SELECT family_id FROM (\w+) WHERE (\w+)=%s FOR UPDATE/',$query[0],$m)) throw new RuntimeException('Unexpected membership lock');
        return array_values(array_map(static function($r){return $r['family_id'];},array_filter($this->rows[$m[1]] ?? array(),
            static function($r) use ($m,$query){return $r[$m[2]]===$query[1][0];})));
    }
    public function get_results($query,$mode) {
        if (is_string($query)) return parent::get_results($query,$mode);
        $sql=$query[0]; $family=$query[1][0];
        $guardians=array_column(array_filter($this->rows['fixture_surfside_kids_family_guardians'] ?? array(),static function($r)use($family){return $r['family_id']===$family;}),'guardian_id');
        $children=array_column(array_filter($this->rows['fixture_surfside_kids_family_children'] ?? array(),static function($r)use($family){return $r['family_id']===$family;}),'child_id');
        if (str_starts_with($sql,'SELECT g.id,')) return array_values(array_filter($this->rows['fixture_surfside_kids_guardians'] ?? array(),static function($r)use($guardians){return in_array($r['id'],$guardians,true);}));
        if (str_starts_with($sql,'SELECT c.id,')) return array_values(array_filter($this->rows['fixture_surfside_kids_children'] ?? array(),static function($r)use($children){return in_array($r['id'],$children,true);}));
        if (str_starts_with($sql,'SELECT g.guardian_id FROM')) {
            $eligible=array();
            foreach ($guardians as $gid) {
                $members=array_filter($this->rows['fixture_surfside_kids_family_guardians'],static function($r)use($gid){return $r['guardian_id']===$gid;});
                if (count($members)===1) $eligible[]=array('guardian_id'=>$gid);
            }
            return $eligible;
        }
        if (str_starts_with($sql,'SELECT e.family_id,e.child_id,e.subject_id')) {
            $latest=array();
            foreach ($this->rows['fixture_surfside_kids_safety_events'] ?? array() as $e) {
                if ($e['family_id']!==$family) continue;
                $key=$e['kind'].':'.$e['child_id'].':'.$e['subject_id'];
                if (!isset($latest[$key]) || $e['revision']>$latest[$key]['revision']) $latest[$key]=$e;
            }
            return array_values($latest);
        }
        if (str_starts_with($sql,'SELECT a.id,a.action,')) return array_values(array_filter($this->rows['fixture_surfside_kids_family_audit'] ?? array(),static function($r)use($family){return $r['family_id']===$family;}));
        if (str_starts_with($sql,'SELECT e.child_id,e.guardian_id,e.revision')) {
            $family_row=$this->get_row(array('SELECT id FROM fixture_surfside_kids_families WHERE id=%s AND is_test=1',array($family)),ARRAY_A);
            if (!$family_row) return array();
            $latest=array();
            foreach ($this->rows['fixture_surfside_kids_pickup_events'] ?? array() as $event) {
                if (!in_array($event['child_id'],$children,true) || !in_array($event['guardian_id'],$guardians,true)) continue;
                $cm=array_filter($this->rows['fixture_surfside_kids_family_children'],static function($r)use($event){return $r['child_id']===$event['child_id'];});
                $gm=array_filter($this->rows['fixture_surfside_kids_family_guardians'],static function($r)use($event){return $r['guardian_id']===$event['guardian_id'];});
                if (count($cm)!==1 || count($gm)!==1) continue;
                $key=$event['child_id'].':'.$event['guardian_id'];
                if (!isset($latest[$key]) || $event['revision']>$latest[$key]['revision']) $latest[$key]=$event;
            }
            return array_values($latest);
        }
        if (str_starts_with($sql,'SELECT m.child_id,c.child_id AS care_child_id')) {
            $family_row=$this->get_row(array('SELECT id FROM fixture_surfside_kids_families WHERE id=%s AND is_test=1',array($family)),ARRAY_A);
            if (!$family_row) return array();
            $result=array();
            foreach ($children as $cid) {
                $members=array_filter($this->rows['fixture_surfside_kids_family_children'] ?? array(),static function($r)use($cid){return $r['child_id']===$cid;});
                if (count($members)!==1) continue;
                $care=array_values(array_filter($this->rows['fixture_surfside_kids_child_care'] ?? array(),static function($r)use($cid){return $r['child_id']===$cid;}));
                $result[]=$care ? array('care_child_id'=>$cid)+$care[0] : array('child_id'=>$cid,'care_child_id'=>null);
            }
            return $result;
        }
        if (str_starts_with($sql,'SELECT r.child_id,')) return array_values(array_filter($this->rows['fixture_surfside_kids_child_guardians'] ?? array(),static function($r)use($guardians,$children){return in_array($r['guardian_id'],$guardians,true)&&in_array($r['child_id'],$children,true);}));
        throw new RuntimeException('Unexpected profile query');
    }
    public function query($query) {
        if (!is_array($query) || !str_starts_with($query[0],'UPDATE ')) return parent::query($query);
        if (!preg_match('/\AUPDATE (\w+) SET (.+) WHERE (.+) AND @surfside_kids_registration=%s\z/',$query[0],$m)) throw new RuntimeException('Unexpected update');
        $args=$query[1]; $marker=array_pop($args);
        if ($marker!==$this->marker || $this->snapshot===null) return 0;
        if ($m[1]===$this->fail_table) return false;
        $fields=array(); $where=array();
        foreach (explode(',',$m[2]) as $part) { list($k,$v)=explode('=',$part); $fields[$k]=$v==='NULL'?null:array_shift($args); }
        foreach (explode(' AND ',$m[3]) as $part) { list($k,$v)=explode('=',$part); $where[$k]=array_shift($args); }
        foreach ($this->rows[$m[1]] as &$row) {
            if (!surfside_kids_family_values_match($row,$where)) continue;
            $row=array_merge($row,$fields); $this->writes++; return 1;
        }
        unset($row);
        return 0;
    }
}
$previous=$wpdb;
$wpdb=new KidsFamilyManagementFixture();
$wpdb->rows=$previous->rows;
$role='kids-manager';
$family=$req_id;
$profile=surfside_kids_test_family_profile($family);
$adult=$profile['guardians'][0];
$kid=$profile['children'][0];
$rev=surfside_kids_family_revision($profile['family']);
$role='kids-volunteer';
expect(surfside_kids_family_manage('rename_family',$family,'','',$rev,array('name'=>'No')),'family_denied','volunteer edit denied');
$role='kids-manager';
expect(surfside_kids_family_manage('rename_family',$family,'','',$rev,array('name'=>'Patterson')),'family_saved','rename family');
expect(surfside_kids_family_manage('rename_family',$family,'','',$rev,array('name'=>'Old')),'family_stale','stale edit rejected');
$guardian_id=str_repeat('2',32);
$guardian_data=array('first_name'=>'Sarah','last_name'=>'Patterson','phone'=>'321-555-0143','email'=>'sarah@example.invalid');
$none=surfside_kids_family_revision(null);
$wpdb->fail_table='fixture_surfside_kids_family_guardians';
$before=$wpdb->rows;
expect(surfside_kids_family_manage('add_guardian',$family,$guardian_id,'',$none,$guardian_data),'family_failed','failed membership rolls back add');
expect($wpdb->rows,$before,'no orphan guardian');
$wpdb->fail_table='';
expect(surfside_kids_family_manage('add_guardian',$family,$guardian_id,'',$none,$guardian_data),'family_person_added','second guardian added');
expect(surfside_kids_family_manage('add_guardian',$family,$guardian_id,'',$none,$guardian_data),'family_duplicate','duplicate add rejected');
expect(surfside_kids_family_manage('edit_relationship',$family,$guardian_id,$kid['id'],$none,array('relationship'=>'Mother')),'family_saved','explicit child-specific relationship');
expect(surfside_kids_family_manage('edit_relationship',$family,$guardian_id,str_repeat('9',32),$none,array('relationship'=>'Mother')),'family_failed','nonmember child rejected');
$profile=surfside_kids_test_family_profile($family);
$sarah=surfside_kids_family_edit_row($profile,'guardians',$guardian_id);
$guardian_data['phone']='321-555-0144';
expect(surfside_kids_family_manage('edit_guardian',$family,$guardian_id,'',surfside_kids_family_revision($sarah),$guardian_data),'family_saved','edit guardian contact');
$child_data=array('first_name'=>'Casey','last_name'=>'Patterson','preferred_name'=>'','birth_date'=>'2022-01-01','grade'=>'Preschool','preferred_group_id'=>'1');
$new_child=str_repeat('3',32);
expect(surfside_kids_family_manage('add_child',$family,$new_child,'',$none,$child_data),'family_person_added','new child added');
$profile=surfside_kids_test_family_profile($family);
$new_row=surfside_kids_family_edit_row($profile,'children',$new_child);
$child_data['preferred_name']='CJ';
expect(surfside_kids_family_manage('edit_child',$family,$new_child,'',surfside_kids_family_revision($new_row),$child_data),'family_saved','child preferred name updated');
$profile=surfside_kids_test_family_profile($family);
$new_row=surfside_kids_family_edit_row($profile,'children',$new_child);
$wpdb->rows['fixture_surfside_kids_family_children'][]=array('family_id'=>str_repeat('8',32),'child_id'=>$new_child,'created_at'=>'2026-12-06 00:00:00');
expect(surfside_kids_family_manage('edit_child',$family,$new_child,'',surfside_kids_family_revision($new_row),$child_data),'family_shared','shared child editing fails closed');
$_POST=array('family_edit_action'=>'rename_family','family_id'=>$family,'person_id'=>'','child_id'=>'','family_revision'=>$rev,'surfside_kids_family_nonce'=>'invalid','profile'=>array('name'=>'No'));
try {
    surfside_kids_handle_family_manage();
    throw new LogicException('Invalid edit nonce accepted');
} catch (RuntimeException $e) { expect($e->getMessage(),'403','edit requires bound nonce'); }
echo "Family management checks passed.\n";

expect(surfside_kids_relationship_options(),array('Mother','Father','Stepparent','Legal guardian','Grandparent','Sibling','Other relative','Family friend','Other'),'compact relationship choices');
$legacy_profile=surfside_kids_test_family_profile($family);
$legacy_guardian=$legacy_profile['guardians'][0]['id'];
$legacy_child=$legacy_profile['children'][0];
$legacy_profile['relationships']=array(array('guardian_id'=>$legacy_guardian,'child_id'=>$legacy_child['id'],'relationship'=>'Parent'));
ob_start();
surfside_kids_profile_relationship_forms($legacy_profile,$legacy_child);
$legacy_html=ob_get_clean();
expect(str_contains($legacy_html,'Parent (previous value)'),true,'legacy relationship preserved for review');
expect(str_contains($legacy_html,'<option value="Parent">'),false,'legacy relationship not selectable for new saves');
echo "Streamlined relationship checks passed.\n";


// Private child care, explicit allergy status and a primary emergency contact.
function sanitize_textarea_field($value) { return trim(strip_tags((string)$value)); }
expect(isset($family_tables['child_care']),true,'private child care table');
expect(surfside_kids_family_primary_keys()['child_care'],array(1=>'child_id'),'one care record per child');
$care=array('allergy_status'=>'reported','allergies'=>'Peanuts','medical_notes'=>'Fictional medical note',
    'care_instructions'=>'Fictional care instruction','emergency_name'=>'Morgan Patterson','emergency_phone'=>'321-555-0150','emergency_relationship'=>'Grandparent');
expect(surfside_kids_care_fields($care),$care,'valid child care fields');
foreach (array(array('allergy_status'=>'none_reported'),array('allergies'=>''),array('emergency_phone'=>'.......'),
    array('emergency_name'=>''),array('emergency_relationship'=>'Pickup approved'),array('medical_notes'=>str_repeat('x',1501))) as $change) {
    expect(surfside_kids_care_fields(array_replace($care,$change)),null,'invalid care combination rejected');
}
$empty_care=array('allergy_status'=>'unknown','allergies'=>'','medical_notes'=>'','care_instructions'=>'',
    'emergency_name'=>'','emergency_phone'=>'','emergency_relationship'=>'');
expect(surfside_kids_care_fields($empty_care),$empty_care,'unknown care is valid, distinct from no known allergies');
$profile=surfside_kids_test_family_profile($family);
expect(array_key_exists($kid['id'],$profile['care']),true,'exclusive child included');
expect($profile['care'][$kid['id']],null,'missing record not treated as no allergies');
expect(array_key_exists($new_child,$profile['care']),false,'shared child care excluded');
$role='kids-volunteer';
expect(surfside_kids_test_family_care($family),null,'volunteer cannot read care');
expect(surfside_kids_family_manage('edit_care',$family,$kid['id'],'',$none,$care),'family_denied','volunteer cannot write care');
$role='kids-manager';
expect(surfside_kids_family_manage('edit_care',$family,str_repeat('9',32),'',$none,$care),'family_failed','nonmember care denied');
expect(surfside_kids_family_manage('edit_care',$family,$new_child,'',$none,$care),'family_shared','shared child care denied');
$wpdb->fail_table='fixture_surfside_kids_child_care';
$before=$wpdb->rows;
expect(surfside_kids_family_manage('edit_care',$family,$kid['id'],'',$none,$care),'family_failed','care write failure');
expect($wpdb->rows,$before,'failed care save rolls back');
$wpdb->fail_table='';
expect(surfside_kids_family_manage('edit_care',$family,$kid['id'],'',$none,$care),'family_saved','create child care record');
$profile=surfside_kids_test_family_profile($family);
$saved=$profile['care'][$kid['id']];
expect(surfside_kids_family_values_match($saved,$care),true,'care fields persisted');
expect((int)$saved['updated_by_user_id'],$family_actor,'care editor recorded');
expect(count($wpdb->rows['fixture_surfside_kids_child_guardians']),count($before['fixture_surfside_kids_child_guardians']),'emergency contact creates no guardian relationship');
$care_rev=surfside_kids_family_revision($saved);
expect(surfside_kids_family_manage('edit_care',$family,$kid['id'],'',$none,$empty_care),'family_stale','stale care submission rejected');
$updated=array_replace($empty_care,array('allergy_status'=>'none_reported'));
expect(surfside_kids_family_manage('edit_care',$family,$kid['id'],'',$care_rev,$updated),'family_saved','explicitly clear allergy details and contact');
$profile=surfside_kids_test_family_profile($family);
expect($profile['care'][$kid['id']]['allergy_status'],'none_reported','explicit no known allergy status retained');
ob_start();
surfside_kids_child_care_panel($profile,$kid);
$care_html=ob_get_clean();
expect(str_contains($care_html,'No known allergies reported'),true,'allergy state displayed');
expect(str_contains($care_html,'Emergency contact status does not authorize pickup'),true,'contact authorization distinction visible');
echo "Child care checks passed.\n";


// Explicit child-specific pickup grants retain their full transition history.
expect(surfside_kids_family_primary_keys()['pickup_events'],array(1=>'child_id',2=>'guardian_id',3=>'revision'),'one ordered pickup history per child and guardian');
$profile=surfside_kids_test_family_profile($family);
expect(surfside_kids_pickup_label(surfside_kids_pickup_record($profile,$guardian_id,$kid['id'])),'Not authorized','Mother relationship does not confer pickup permission');
expect(surfside_kids_pickup_label(surfside_kids_pickup_record($profile,$adult['id'],$kid['id'])),'Not authorized','Father relationship does not confer pickup permission');
$grant=array('state'=>'granted');
$revoke=array('state'=>'revoked');
$role='kids-volunteer';
expect(surfside_kids_test_family_pickup($family),null,'volunteer cannot read development grants');
expect(surfside_kids_family_manage('edit_pickup',$family,$guardian_id,$kid['id'],$none,$grant),'family_denied','volunteer cannot grant');
$role='kids-manager';
expect(surfside_kids_family_manage('edit_pickup',$family,$guardian_id,$kid['id'],$none,array('state'=>'allowed')),'family_invalid','invalid grant rejected');
expect(surfside_kids_family_manage('edit_pickup',$family,str_repeat('9',32),$kid['id'],$none,$grant),'family_failed','nonmember guardian rejected');
expect(surfside_kids_family_manage('edit_pickup',$family,$guardian_id,$new_child,$none,$grant),'family_shared','shared child grant denied');
$wpdb->fail_table='fixture_surfside_kids_pickup_events';
$before=$wpdb->rows;
expect(surfside_kids_family_manage('edit_pickup',$family,$guardian_id,$kid['id'],$none,$grant),'family_failed','failed grant rejected');
expect($wpdb->rows,$before,'failed grant leaves no history');
$wpdb->fail_table='';
expect(surfside_kids_family_manage('edit_pickup',$family,$guardian_id,$kid['id'],$none,$grant),'family_saved','explicit grant recorded');
$profile=surfside_kids_test_family_profile($family);
$record=surfside_kids_pickup_record($profile,$guardian_id,$kid['id']);
expect(surfside_kids_pickup_label($record),'Authorized','saved grant visible');
expect((int)$record['revision'],1,'first grant revision');
expect((int)$record['actor_user_id'],$family_actor,'grant editor recorded');
expect(surfside_kids_pickup_label(surfside_kids_pickup_record($profile,$adult['id'],$kid['id'])),'Not authorized','other guardian unaffected');
foreach ($profile['children'] as $other) {
    if ($other['id']!==$kid['id']) expect(surfside_kids_pickup_label(surfside_kids_pickup_record($profile,$guardian_id,$other['id'])),'Not authorized','other child unaffected');
}
expect(surfside_kids_family_manage('edit_pickup',$family,$guardian_id,$kid['id'],$none,$grant),'family_stale','stale grant replay rejected');
$grant_rev=surfside_kids_family_revision($record);
expect(surfside_kids_family_manage('edit_pickup',$family,$guardian_id,$kid['id'],$grant_rev,$grant),'family_saved','unchanged state accepted without new event');
expect(count($wpdb->rows['fixture_surfside_kids_pickup_events']),1,'unchanged grant creates no event');
expect(surfside_kids_family_manage('edit_pickup',$family,$guardian_id,$kid['id'],$grant_rev,$revoke),'family_saved','revocation recorded');
$profile=surfside_kids_test_family_profile($family);
$record=surfside_kids_pickup_record($profile,$guardian_id,$kid['id']);
expect(surfside_kids_pickup_label($record),'Not authorized','revocation supersedes grant');
expect((int)$record['revision'],2,'revocation increments revision');
expect(count($wpdb->rows['fixture_surfside_kids_pickup_events']),2,'grant and revocation history preserved');
expect($wpdb->rows['fixture_surfside_kids_pickup_events'][0]['state'],'granted','original grant retained');
expect(surfside_kids_family_manage('edit_pickup',$family,$guardian_id,$kid['id'],$grant_rev,$grant),'family_stale','old form cannot restore revoked grant');
ob_start();
surfside_kids_child_pickup_panel($profile,$kid);
$pickup_html=ob_get_clean();
expect(str_contains($pickup_html,'No authorized pickup people.'),true,'empty authorized pickup list shown');
expect(str_contains($pickup_html,'Not authorized'),true,'default denial visible');
expect(surfside_kids_profile_birth_date('2018-04-22'),'04/22/2018','friendly birthday format');
expect(surfside_kids_profile_birth_date('2019-02-29'),'Not provided','invalid date rejected');
$profile['care'][$kid['id']]=null;
ob_start();
surfside_kids_child_care_panel($profile,$kid);
$care_html=ob_get_clean();
expect(str_contains($care_html,'surfside-kids-care-summary'),false,'unreviewed summary hidden');
expect(str_contains($care_html,'surfside-kids-care-heading'),true,'compact emergency contact heading');
echo "Pickup authorization and care presentation checks passed.\n";


// Bundled family safety and audit checks.
expect(surfside_kids_family_primary_keys()['safety_events'],array(1=>'family_id',2=>'child_id',3=>'subject_id',4=>'kind',5=>'revision'),'safety event revision uniqueness');
$profile=surfside_kids_test_family_profile($family);
$cid=$kid['id'];
$gid=$guardian_id;
function kids_fixture_safety_action($action,$family,$subject,$child,$data) {
    $p=surfside_kids_test_family_profile($family);
    $r=surfside_kids_safety_event($p,surfside_kids_safety_kind($action),$child,$subject);
    return surfside_kids_family_manage($action,$family,$subject,$child,surfside_kids_family_revision($r),$data);
}
$external_id=str_repeat('6',32);
$external_data=array('name'=>'Morgan Patterson','phone'=>'321-555-0150','relationship'=>'Grandparent');
$role='kids-volunteer';
expect(surfside_kids_family_manage('add_pickup_person',$family,$external_id,$cid,$none,$external_data),'family_denied','volunteer cannot add external pickup person');
expect(surfside_kids_family_audit_list($family),null,'volunteer cannot read activity');
$role='kids-manager';
expect(kids_fixture_safety_action('add_pickup_person',$family,$external_id,$cid,$external_data),'family_saved','add child-specific external person');
$profile=surfside_kids_test_family_profile($family);
expect(surfside_kids_safety_event($profile,'external_pickup',$cid,$external_id),null,'adding external person confers no permission');
expect(kids_fixture_safety_action('add_pickup_person',$family,str_repeat('7',32),$cid,$external_data),'family_invalid','obvious duplicate identity rejected');
expect(kids_fixture_safety_action('guardian_manage',$family,$external_id,$cid,$grant),'family_failed','external person cannot receive management grant');
expect(kids_fixture_safety_action('external_pickup',$family,$external_id,$cid,$grant),'family_saved','explicit external pickup grant');
expect(kids_fixture_safety_action('guardian_checkin',$family,$gid,$cid,$grant),'family_saved','explicit guardian check-in grant');
expect(kids_fixture_safety_action('guardian_manage',$family,$gid,$cid,$grant),'family_saved','explicit guardian management grant');
$profile=surfside_kids_test_family_profile($family);
$record=surfside_kids_pickup_record($profile,$gid,$cid);
expect(surfside_kids_family_manage('edit_pickup',$family,$gid,$cid,surfside_kids_family_revision($record),$grant),'family_saved','restore explicit guardian pickup grant');
$note=array('note'=>'Fictional restriction reason');
$wpdb->fail_table='fixture_surfside_kids_family_audit';
$before=$wpdb->rows;
expect(kids_fixture_safety_action('restrict_pickup',$family,$gid,$cid,$note),'family_failed','audit failure prevents restriction transaction');
expect($wpdb->rows,$before,'restriction and revoked permissions rolled back together');
$wpdb->fail_table='';
expect(kids_fixture_safety_action('restrict_pickup',$family,$gid,$cid,$note),'family_saved','restriction saved');
$profile=surfside_kids_test_family_profile($family);
expect(surfside_kids_safety_restricted($profile,$cid,$gid),true,'restriction active');
expect(surfside_kids_pickup_label(surfside_kids_pickup_record($profile,$gid,$cid)),'Not authorized','existing pickup grant revoked');
expect(surfside_kids_safety_event($profile,'guardian_checkin',$cid,$gid)['state'],'revoked','check-in grant revoked');
expect(surfside_kids_safety_event($profile,'guardian_manage',$cid,$gid)['state'],'revoked','management grant revoked');
$record=surfside_kids_pickup_record($profile,$gid,$cid);
expect(surfside_kids_family_manage('edit_pickup',$family,$gid,$cid,surfside_kids_family_revision($record),$grant),'family_invalid','restricted guardian cannot be reauthorized');
expect(kids_fixture_safety_action('approve_restriction_removal',$family,$gid,$cid,$note),'family_invalid','cannot approve without request');
expect(kids_fixture_safety_action('request_restriction_removal',$family,$gid,$cid,$note),'family_saved','removal request recorded');
$profile=surfside_kids_test_family_profile($family);
expect(surfside_kids_safety_restricted($profile,$cid,$gid),true,'pending removal remains restricted');
$pending=surfside_kids_safety_event($profile,'restriction',$cid,$gid);
$role='kids-volunteer';
expect(surfside_kids_family_manage('approve_restriction_removal',$family,$gid,$cid,surfside_kids_family_revision($pending),$note),'family_denied','volunteer cannot approve');
$role='kids-manager';
expect(kids_fixture_safety_action('decline_restriction_removal',$family,$gid,$cid,$note),'family_saved','decline removal');
expect(kids_fixture_safety_action('request_restriction_removal',$family,$gid,$cid,$note),'family_saved','new removal request');
expect(kids_fixture_safety_action('approve_restriction_removal',$family,$gid,$cid,$note),'family_saved','approve requested removal');
$profile=surfside_kids_test_family_profile($family);
expect(surfside_kids_safety_restricted($profile,$cid,$gid),false,'approved removal ends restriction');
expect(surfside_kids_pickup_label(surfside_kids_pickup_record($profile,$gid,$cid)),'Not authorized','removal does not restore pickup');
expect(kids_fixture_safety_action('restrict_pickup',$family,$external_id,$cid,$note),'family_saved','external person restricted');
$profile=surfside_kids_test_family_profile($family);
expect(surfside_kids_safety_event($profile,'external_pickup',$cid,$external_id)['state'],'revoked','external grant revoked on restriction');
expect(kids_fixture_safety_action('external_pickup',$family,$external_id,$cid,$grant),'family_invalid','restricted external person cannot regain grant');
$adult=surfside_kids_family_edit_row($profile,'guardians',$gid);
$consent=array('state'=>'granted','phone'=>$adult['phone'],'version'=>surfside_kids_sms_version(),'attest'=>'1');
expect(kids_fixture_safety_action('sms_consent',$family,$gid,'',array_replace($consent,array('attest'=>'0'))),'family_invalid','explicit SMS consent required');
expect(kids_fixture_safety_action('sms_consent',$family,$gid,'',array_replace($consent,array('phone'=>'321-555-0100'))),'family_invalid','SMS consent tied to current phone');
expect(kids_fixture_safety_action('sms_consent',$family,$gid,'',$consent),'family_saved','record test consent');
$profile=surfside_kids_test_family_profile($family);
$adult=surfside_kids_family_edit_row($profile,'guardians',$gid);
$phone_before=$adult['phone'];
$guardian_data['phone']='321-555-0166';
expect(surfside_kids_family_manage('edit_guardian',$family,$gid,'',surfside_kids_family_revision($adult),$guardian_data),'family_saved','change consented guardian phone');
$profile=surfside_kids_test_family_profile($family);
expect(surfside_kids_safety_event($profile,'sms','',$gid)['state'],'revoked','changed phone revokes consent');
$adult=surfside_kids_family_edit_row($profile,'guardians',$gid);
$guardian_data['phone']=$phone_before;
expect(surfside_kids_family_manage('edit_guardian',$family,$gid,'',surfside_kids_family_revision($adult),$guardian_data),'family_saved','change phone back');
$profile=surfside_kids_test_family_profile($family);
expect(surfside_kids_safety_event($profile,'sms','',$gid)['state'],'revoked','old phone does not revive consent');
$activity=surfside_kids_family_audit_list($family);
expect(in_array('create_test_family',array_column($activity,'action'),true),true,'new registrations audited');
expect(in_array('approve_restriction_removal',array_column($activity,'action'),true),true,'approval audited');
expect(in_array('edit_guardian',array_column($activity,'action'),true),true,'profile edits audited');
ob_start();
surfside_kids_child_safety_panel($profile,$kid);
surfside_kids_guardian_sms_panel($profile,surfside_kids_family_edit_row($profile,'guardians',$gid));
$html=ob_get_clean();
expect(str_contains($html,'Pickup restriction active'),true,'restriction warning shown');
expect(str_contains($html,'Text message consent'),true,'consent displayed');
echo "Family safety bundle checks passed.\n";


// Unified profile workflow, atomic additions and existing safety rules.
$direct_id=str_repeat('a',32);
$restricted_id=str_repeat('b',32);
$direct_data=array('name'=>'Taylor Example','phone'=>'321-555-0177','relationship'=>'Family friend');
$restricted_data=array('name'=>'Jordan Example','phone'=>'','relationship'=>'Other','note'=>'Fictional safety note');
$role='kids-volunteer';
expect(surfside_kids_family_manage('add_authorized_person',$family,$direct_id,$cid,$none,$direct_data),'family_denied','volunteer cannot add and authorize');
$role='kids-manager';
expect(kids_fixture_safety_action('add_restricted_person',$family,$restricted_id,$cid,array_replace($restricted_data,array('note'=>''))),'family_invalid','direct restriction requires note');
$wpdb->fail_table='fixture_surfside_kids_family_audit';
$before=$wpdb->rows;
expect(kids_fixture_safety_action('add_authorized_person',$family,$direct_id,$cid,$direct_data),'family_failed','audit failure rolls back direct add');
expect($wpdb->rows,$before,'no orphan person or grant');
$wpdb->fail_table='';
expect(kids_fixture_safety_action('add_authorized_person',$family,$direct_id,$cid,$direct_data),'family_saved','add and authorize in one transaction');
expect(kids_fixture_safety_action('add_restricted_person',$family,$restricted_id,$cid,$restricted_data),'family_saved','add and restrict in one transaction');
$profile=surfside_kids_test_family_profile($family);
expect(surfside_kids_safety_event($profile,'external_pickup',$cid,$direct_id)['state'],'granted','direct grant saved');
expect(surfside_kids_safety_restricted($profile,$cid,$restricted_id),true,'direct restriction active');
expect(surfside_kids_safety_event($profile,'external_pickup',$cid,$restricted_id),null,'direct restricted identity never granted pickup');
expect(kids_fixture_safety_action('external_pickup',$family,$restricted_id,$cid,$grant),'family_invalid','directly restricted person cannot be authorized');
expect(kids_fixture_safety_action('add_authorized_person',$family,str_repeat('c',32),$cid,$restricted_data),'family_invalid','cannot add duplicate restricted person as authorized');
$profile=surfside_kids_test_family_profile($family);
$people=surfside_kids_profile_pickup_people($profile,$kid);
expect($people[$direct_id]['authorized'],true,'external authorization appears in unified roster');
expect($people[$restricted_id]['authorized'],false,'restricted person excluded from authorized roster');
expect(isset($people[$gid]),true,'guardian appears in same roster model');
ob_start();
surfside_kids_child_pickup_panel($profile,$kid);
$pickup_markup=ob_get_clean();
expect(str_contains($pickup_markup,'Authorized pickup'),true,'unified pickup section');
expect(str_contains($pickup_markup,'Taylor Example'),true,'direct external pickup visible');
expect(str_contains($pickup_markup,'Jordan Example'),false,'restricted name not available to authorize');
expect(str_contains($pickup_markup,'Additional pickup people'),false,'no separate external tree');
ob_start();
surfside_kids_child_safety_panel($profile,$kid);
$restrictions_markup=ob_get_clean();
expect(str_contains($restrictions_markup,'Pickup restrictions'),true,'separate restriction section');
expect(str_contains($restrictions_markup,'Jordan Example'),true,'restricted identity visible');
expect(str_contains($restrictions_markup,'add_restricted_person'),true,'direct new restriction form');
ob_start();
surfside_kids_profile_relationship_forms($profile,$kid);
$guardian_markup=ob_get_clean();
expect(str_contains($guardian_markup,'relationship &amp; permissions'),true,'relationship and permissions grouped');
expect(str_contains($guardian_markup,'restrict_pickup'),false,'restriction controls absent from guardian section');
echo "Unified family profile workflow checks passed.\n";


// Compact child profiles and staff-friendly consent presentation.
$profile=surfside_kids_test_family_profile($family);
$_GET=array();
ob_start();
surfside_kids_family_profile_html($profile,surfside_kids_groups());
$compact_html=ob_get_clean();
preg_match_all('/<details id="kids-child-[a-f0-9]{32}"[^>]*>/',$compact_html,$child_tags);
expect(count($child_tags[0]),count($profile['children']),'one collapsible card per child');
foreach ($child_tags[0] as $tag) expect(str_contains($tag,' open'),false,'child cards collapsed initially');
expect(str_contains($compact_html,'Active pickup restrictions'),true,'collapsed card retains restriction warning');
preg_match_all('/<details class="surfside-kids-profile-section"[^>]*>/',$compact_html,$section_tags);
expect(count($section_tags[0]),5*count($profile['children']),'five independently collapsible sections per child');
foreach ($section_tags[0] as $tag) expect(str_contains($tag,' open'),false,'child sections collapsed by default');
expect(str_contains($compact_html,'Family relationships &amp; permissions'),true,'clear family permission heading');
$_GET=array('child_focus'=>$cid);
ob_start();
surfside_kids_family_profile_html($profile,surfside_kids_groups(),'family_saved');
$focused_html=ob_get_clean();
preg_match('/<details id="kids-child-'.preg_quote($cid,'/').'"[^>]*>/',$focused_html,$focused_tag);
expect(str_contains($focused_tag[0] ?? '',' open'),true,'edited child reopens after save');
expect(str_contains($focused_html,'Changes saved.'),true,'save feedback retained');
$_GET=array();
$consent_guardian=surfside_kids_family_edit_row($profile,'guardians',$gid);
ob_start();
surfside_kids_guardian_sms_panel($profile,$consent_guardian);
$consent_markup=ob_get_clean();
expect(str_contains($consent_markup,'Not accepted'),true,'plain consent status');
expect(str_contains($consent_markup,'I agree to receive text messages.'),true,'plain attestation');
expect(str_contains($consent_markup,'Save consent'),true,'plain save label');
expect(str_contains($consent_markup,'name="profile[attest]" value="1" required'),true,'explicit attestation remains required');
expect(str_contains($consent_markup,'Record test consent'),false,'development wording removed from individual form');
$consent=array('state'=>'granted','phone'=>$consent_guardian['phone'],'version'=>surfside_kids_sms_version(),'attest'=>'1');
expect(kids_fixture_safety_action('sms_consent',$family,$gid,'',$consent),'family_saved','consent still saves');
$profile=surfside_kids_test_family_profile($family);
ob_start();
surfside_kids_guardian_sms_panel($profile,surfside_kids_family_edit_row($profile,'guardians',$gid));
$accepted_markup=ob_get_clean();
expect(str_contains($accepted_markup,'Consent accepted for'),true,'accepted state shows consented phone');
expect(str_contains($accepted_markup,'Withdraw consent'),true,'withdrawal available');
expect(str_contains($accepted_markup,'name="profile[attest]"'),false,'accepted state does not repeat acceptance checkbox');
echo "Compact child and consent presentation checks passed.\n";


// Narrowed children's ministry consent requires fresh acceptance.
expect(surfside_kids_sms_version(),'kids-care-v3','revised disclosure version');
foreach (array('Surfside Community Fellowship','Message frequency varies','Message and data rates may apply','STOP','HELP','Consent is optional') as $required_disclosure) {
    expect(str_contains(surfside_kids_sms_disclosure(),$required_disclosure),true,'required SMS disclosure: '.$required_disclosure);
}
expect(str_contains(surfside_kids_sms_disclosure(),'check-in, pickup, and care'),true,'child-specific text scope');
$previous_profile=$profile;
$previous_profile['safety']['events']['sms'][''][$gid]['details']['version']='kids-care-draft-v2';
ob_start();
surfside_kids_guardian_sms_panel($previous_profile,surfside_kids_family_edit_row($previous_profile,'guardians',$gid));
$previous_markup=ob_get_clean();
expect(str_contains($previous_markup,'Update needed'),true,'prior disclosure requires confirmation');
expect(str_contains($previous_markup,'Withdraw consent'),true,'prior consent remains withdrawable');
expect(str_contains($previous_markup,'I agree to receive text messages.'),true,'fresh acceptance required');
expect(str_contains($previous_markup,'/privacy-policy/'),true,'privacy policy link visible before consent');
expect(str_contains($previous_markup,'/sms-terms/'),true,'SMS terms link visible before consent');
echo "Children's ministry consent wording checks passed.\n";


// Make allergies and behavioral/special care easy to locate.
expect(str_contains($compact_html,'<summary>Allergies &amp; special care</summary>'),true,'allergy-specific section heading');
ob_start();
surfside_kids_child_care_panel($profile,$kid);
$special_care_markup=ob_get_clean();
expect(str_contains($special_care_markup,'Edit allergies &amp; special care'),true,'matching edit label');
expect(str_contains($special_care_markup,'Behavioral needs &amp; special care instructions'),true,'behavioral and special care field identified');
echo "Allergy and special care wording checks passed.\n";


// Parent API fixture: exercise transactional writes and modeled scope checks.
expect(surfside_kids_parent_test_allowed(array('sub'=>'parent-a','email_verified'=>true)),false,'parent preview defaults off');
expect(surfside_kids_parent_preview_reason(array('sub'=>'parent-a','email_verified'=>true)),'allowlist_missing','missing allowlist diagnosed');
expect(surfside_kids_parent_diagnostic_config(),array('state'=>'Not configured','count'=>0),'configuration status without identifiers');
define('SURFSIDE_KIDS_PARENT_TEST_UIDS',array('parent-a','parent-b'));
expect(surfside_kids_parent_test_allowed(array('sub'=>'parent-a','email_verified'=>true)),true,'explicitly allowed test identity');
expect(surfside_kids_parent_test_allowed(array('sub'=>'parent-c','email_verified'=>true)),false,'other accounts denied');
expect(surfside_kids_parent_test_allowed(array('sub'=>'parent-a','email_verified'=>false)),false,'unverified email denied');
expect(surfside_kids_parent_uid_hash(array('sub'=>array('parent-a'))),null,'malformed subject rejected');
expect(surfside_kids_parent_preview_reason(array('sub'=>'parent-a','email_verified'=>false)),'email_unverified','unverified email diagnosed');
expect(surfside_kids_parent_preview_reason(array('sub'=>'parent-c','email_verified'=>true)),'uid_not_allowed','UID mismatch diagnosed');
expect(surfside_kids_parent_preview_reason(array('sub'=>array('parent-a'),'email_verified'=>true)),'invalid_subject','malformed UID diagnosed');
expect(surfside_kids_parent_diagnostic_config(),array('state'=>'Loaded','count'=>2),'configured count only');
class KidsPreviewDiagnosticRequest {
    private $route;
    private $method;
    public function __construct($route,$method='GET') { $this->route=$route; $this->method=$method; }
    public function get_route() { return $this->route; }
    public function get_method() { return $this->method; }
}
class KidsPreviewDiagnosticResponse {
    private $status;
    public function __construct($status) { $this->status=$status; }
    public function get_status() { return $this->status; }
}
$diag_profile=new KidsPreviewDiagnosticRequest('/surfside/v1/kids-family');
$diag_safety=new KidsPreviewDiagnosticRequest('/surfside/v1/kids-family/safety');
$diag_members=new KidsPreviewDiagnosticRequest('/surfside/v1/kids-family/members');
$diag_post=new KidsPreviewDiagnosticRequest('/surfside/v1/kids-family','POST');
$diag_other=new KidsPreviewDiagnosticRequest('/surfside/v1/other');
$denied_response=new KidsPreviewDiagnosticResponse(403);
surfside_kids_parent_diagnostic_finish($denied_response,$diag_profile);
expect($preview_transients,array(),'unverified request never logged');
surfside_kids_parent_diagnostic_context($diag_profile,'uid_not_allowed');
surfside_kids_parent_diagnostic_finish($denied_response,$diag_profile);
$diag_key='surfside_kids_preview_diag_profile';
expect(array_keys($preview_transients[$diag_key]['value']),array('reason','status','time'),'only redacted diagnostic fields');
expect($preview_transients[$diag_key]['ttl'],900,'diagnostic expires in fifteen minutes');
expect($preview_transients[$diag_key]['value']['reason'],'uid_not_allowed','identity denial retains specific reason');
foreach (array($diag_post,$diag_other) as $ignored) {
    surfside_kids_parent_diagnostic_context($ignored,'identity_allowed');
    surfside_kids_parent_diagnostic_finish($denied_response,$ignored);
}
expect(count($preview_transients),1,'writes and unrelated routes not logged');
surfside_kids_parent_diagnostic_context($diag_safety,'identity_allowed');
surfside_kids_parent_diagnostic_finish($denied_response,$diag_safety);
expect(get_transient('surfside_kids_preview_diag_safety')['reason'],'family_denied','downstream denial distinct');
surfside_kids_parent_diagnostic_context($diag_members,'identity_allowed');
surfside_kids_parent_diagnostic_finish(new KidsPreviewDiagnosticResponse(200),$diag_members);
expect(get_transient('surfside_kids_preview_diag_members')['reason'],'identity_allowed','successful request distinct');
expect(get_transient($diag_key)['reason'],'uid_not_allowed','other routes do not overwrite profile denial');
surfside_kids_parent_diagnostic_finish(new KidsPreviewDiagnosticResponse(200),$diag_profile);
expect(get_transient($diag_key)['reason'],'uid_not_allowed','consumed context cannot be reused');
$prior_role=$role; $prior_ssl=$ssl; $prior_login=$logged_in;
$role='kids-manager'; $ssl=true; $logged_in=true;
ob_start(); surfside_kids_parent_diagnostics_panel(); $diag_markup=ob_get_clean();
expect($diag_markup,'','Kids manager cannot read authentication diagnostics');
$role='admin';
ob_start(); surfside_kids_parent_diagnostics_panel(); $diag_markup=ob_get_clean();
expect(str_contains($diag_markup,'Signed-in Firebase UID is not on the allowlist'),true,'admin sees useful denial');
expect(str_contains($diag_markup,'parent-a'),false,'no UID displayed');
$ssl=false;
ob_start(); surfside_kids_parent_diagnostics_panel(); $diag_markup=ob_get_clean();
expect($diag_markup,'','diagnostics require HTTPS');
$role=$prior_role; $ssl=$prior_ssl; $logged_in=$prior_login;
// Use an independent one-child sample: the earlier staff fixture was
// expanded with a second child whose relationship is intentionally blank.
$parent_raw=array('name'=>'Example parent family',
    'guardian'=>array('first_name'=>'Sample','last_name'=>'Parent','phone'=>'555-0100','email'=>'parent@example.invalid'),
    'children'=>array(array('first_name'=>'Sample','last_name'=>'Child','preferred_name'=>'','grade'=>'2','relationship'=>'Father','birth_date'=>'2019-02-28','preferred_group_id'=>'1')),
    'confirm_test_data'=>true,'confirm_authority'=>true);
expect(surfside_kids_parent_registration_fields($raw_family),null,'explicit attestations required');
expect(surfside_kids_parent_registration_fields($parent_raw)!==null,true,'valid new family registration');
$bad=$parent_raw;$bad['children'][0]['relationship']='Family friend';
expect(surfside_kids_parent_registration_fields($bad),null,'pickup-only relationship cannot establish new parent account');
$bad=$parent_raw;$bad['children'][]=array_replace($bad['children'][0],array('first_name'=>'Sibling','relationship'=>''));
expect(surfside_kids_parent_registration_fields($bad),null,'every child requires an explicit parental relationship');
class KidsParentFixture extends KidsFamilyManagementFixture {
    public function get_row($query,$mode) {
        $sql=$query[0];$hash=$query[1][0];
        if (str_contains($sql,'fixture_surfside_kids_parent_invites')) {
            foreach ($this->rows['fixture_surfside_kids_parent_invites'] ?? array() as $i)
                if (str_contains($sql,'WHERE token_hash=') ? $i['token_hash']===$hash : $i['guardian_id']===$hash) return $i;
            return null;
        }
        if (str_starts_with($sql,'SELECT g.id,g.first_name,g.last_name,g.email FROM')) {
            foreach ($this->rows['fixture_surfside_kids_guardians'] ?? array() as $g) if ($g['id']===$hash) return $g;
            return null;
        }
        if (str_starts_with($sql,'SELECT revision,state,details FROM')) {
            $current=null;
            foreach ($this->rows['fixture_surfside_kids_safety_events'] ?? array() as $e)
                if ($e['family_id']===$hash && $e['subject_id']===$query[1][1] && $e['kind']==='sms' && $e['child_id']==='' &&
                    (!$current || $e['revision']>$current['revision'])) $current=$e;
            return $current;
        }
        if (str_contains($sql,'fixture_surfside_kids_parent_accounts')) {
            foreach ($this->rows['fixture_surfside_kids_parent_accounts'] ?? array() as $a) {
                if (str_contains($sql,'WHERE guardian_id=') ? $a['guardian_id']!==$hash : $a['uid_hash']!==$hash) continue;
                if (str_starts_with($sql,'SELECT uid_hash')) return array_intersect_key($a,array_flip(array('uid_hash','family_id','guardian_id','state')));
                if ($a['state']!=='active') return null;
                foreach ($this->rows['fixture_surfside_kids_families'] as $f) {
                    if ($f['id']!==$a['family_id'] || $f['is_test']!==1) continue;
                    foreach ($this->rows['fixture_surfside_kids_guardians'] as $g) {
                        if ($g['id']===$a['guardian_id']) return array('id'=>$f['id'],'name'=>$f['name'],'guardian_id'=>$g['id'])+$g;
                    }
                }
            }
            return null;
        }
        return parent::get_row($query,$mode);
    }
    public function get_results($query,$mode) {
        if (is_string($query) && str_starts_with($query,'SELECT id,name,eligibility_guidance')) return array(array('id'=>1,'name'=>'Kids Cove','eligibility_guidance'=>'Elementary'));
        if (is_array($query) && str_starts_with($query[0],'SELECT child_id FROM fixture_surfside_kids_family_children WHERE family_id=')) {
            return array_values(array_map(static function($r){return array('child_id'=>$r['child_id']);},
                array_filter($this->rows['fixture_surfside_kids_family_children'] ?? array(),static function($r)use($query){return $r['family_id']===$query[1][0];})));
        }
        if (is_array($query) && str_starts_with($query[0],'SELECT c.id,c.first_name')) {
            $account=$this->get_row(array('SELECT uid_hash FROM fixture_surfside_kids_parent_accounts',array($query[1][0])),$mode);
            if (!$account || $account['state']!=='active') return array();
            $out=array();
            foreach ($this->rows['fixture_surfside_kids_family_children'] as $m) {
                if ($m['family_id']!==$account['family_id']) continue;
                $cid=$m['child_id'];$latest=array();
                foreach ($this->rows['fixture_surfside_kids_safety_events'] as $e) {
                    if ($e['family_id']!==$account['family_id'] || $e['child_id']!==$cid || $e['subject_id']!==$account['guardian_id']) continue;
                    if (!isset($latest[$e['kind']]) || $e['revision']>$latest[$e['kind']]['revision']) $latest[$e['kind']]=$e;
                }
                if (($latest['guardian_manage']['state'] ?? '')!=='granted' || in_array($latest['restriction']['state'] ?? '',array('active','removal_requested'),true)) continue;
                foreach ($this->rows['fixture_surfside_kids_children'] as $c)
                    if ($c['id']===$cid) {
                        $row=array_intersect_key($c,array_flip(array('id','first_name','last_name','preferred_name','birth_date','grade','preferred_group_id')));
                        foreach ($this->rows['fixture_surfside_kids_child_care'] ?? array() as $care)
                            if ($care['child_id']===$cid) $row+=array('care_child_id'=>$cid)+array_intersect_key($care,array_flip(array('allergy_status','allergies','medical_notes','care_instructions','emergency_name','emergency_phone','emergency_relationship')));
                        $out[]=$row;
                    }
            }
            return $out;
        }
        return parent::get_results($query,$mode);
    }
}
$wpdb=new KidsParentFixture();
$hash_a=hash('sha256','parent-a');$hash_b=hash('sha256','parent-b');
expect(surfside_kids_parent_profile($hash_a)['status'],'unregistered','no account binding yet');
$wpdb->fail_table='fixture_surfside_kids_family_audit';
expect(is_wp_error(surfside_kids_parent_register($hash_a,$parent_raw)),true,'failed audit denies registration');
expect($wpdb->rows,array(),'registration rollback removes all rows');
$wpdb->fail_table='';
$a=surfside_kids_parent_register($hash_a,$parent_raw);
expect($a['status'],'registered','parent registration succeeds');
expect(count($a['children']),1,'initial explicit child management grant');
expect(surfside_kids_parent_profile($hash_b)['status'],'unregistered','other identity cannot access first family');
expect(is_wp_error(surfside_kids_parent_register($hash_a,$parent_raw)),true,'duplicate registration rejected');
$b=surfside_kids_parent_register($hash_b,$parent_raw);
expect($b['status'],'registered','separate account can register');
expect($b['family']['id']!==$a['family']['id'],true,'same submitted names never link existing family');
expect($b['children'][0]['id']!==$a['children'][0]['id'],true,'independent child records');
$account=surfside_kids_parent_account($hash_a);
$wpdb->rows['fixture_surfside_kids_safety_events'][]=array('family_id'=>$account['family_id'],'child_id'=>$a['children'][0]['id'],'subject_id'=>$account['guardian_id'],'kind'=>'restriction','revision'=>1,'state'=>'active');
expect(count(surfside_kids_parent_profile($hash_a)['children']),0,'restricted child hidden');
expect(count(surfside_kids_parent_profile($hash_b)['children']),1,'other family unaffected');
expect($wpdb->rows['fixture_surfside_kids_family_audit'][0]['actor_firebase_hash'],$hash_a,'parent audit identity preserved');
echo "Parent registration and scope fixture checks passed.\n";


// Parent management keeps the same family lock, revisions and restriction scope.
$cid=$b['children'][0]['id'];$account_b=surfside_kids_parent_account($hash_b);
$care=array('allergy_status'=>'reported','allergies'=>'Synthetic allergy','medical_notes'=>'','care_instructions'=>'',
    'emergency_name'=>'','emergency_phone'=>'','emergency_relationship'=>'');
$edit=array('action'=>'edit_care','child_id'=>$cid,'revision'=>$b['children'][0]['care_revision'],'profile'=>$care);
expect(is_wp_error(surfside_kids_parent_update($hash_a,$edit)),true,'other account cannot edit care');
$before=$wpdb->rows;
$wpdb->fail_table='fixture_surfside_kids_family_audit';
expect(is_wp_error(surfside_kids_parent_update($hash_b,$edit)),true,'audit failure aborts care update');
expect($wpdb->rows,$before,'parent update rollback');
$wpdb->fail_table='';
$updated=surfside_kids_parent_update($hash_b,$edit);
expect($updated['children'][0]['care']['allergies'],'Synthetic allergy','parent care saved');
expect(is_wp_error(surfside_kids_parent_update($hash_b,$edit)),true,'stale care update rejected');
$clear=$edit;$clear['revision']=$updated['children'][0]['care_revision'];$clear['profile']['allergy_status']='none_reported';$clear['profile']['allergies']='';
expect(is_wp_error(surfside_kids_parent_update($hash_b,$clear)),true,'explicit allergy clearance required');
$clear['profile']['confirm_clear_allergies']=true;
$updated=surfside_kids_parent_update($hash_b,$clear);
expect($updated['children'][0]['care']['allergy_status'],'none_reported','confirmed allergy clearance');
$child_edit=array('action'=>'edit_child','child_id'=>$cid,'revision'=>$updated['children'][0]['revision'],
    'profile'=>array('first_name'=>'Must not change','preferred_name'=>'Nickname','birth_date'=>'2019-02-28','grade'=>'3','preferred_group_id'=>'1'));
$updated=surfside_kids_parent_update($hash_b,$child_edit);
expect($updated['children'][0]['first_name'],'Sample','legal identity cannot be modified through parent edit');
expect($updated['children'][0]['preferred_name'],'Nickname','parent child profile updated');
$wpdb->rows['fixture_surfside_kids_safety_events'][]=array('family_id'=>$account_b['family_id'],'child_id'=>'','subject_id'=>$account_b['guardian_id'],
    'kind'=>'sms','revision'=>1,'state'=>'granted','details'=>json_encode(array('phone'=>$updated['contact']['phone'],'version'=>surfside_kids_sms_version())));
$contact_edit=array('action'=>'edit_contact','revision'=>$updated['contact_revision'],
    'profile'=>array('phone'=>'555-0101','email'=>'updated@example.invalid'));
$updated=surfside_kids_parent_update($hash_b,$contact_edit);
expect($updated['contact']['phone'],'555-0101','own contact edited');
$last_sms=end($wpdb->rows['fixture_surfside_kids_safety_events']);
expect($last_sms['state'],'revoked','phone change revokes consent');
expect($last_sms['actor_firebase_hash'],$hash_b,'consent revocation attributed to parent');
$wpdb->rows['fixture_surfside_kids_safety_events'][]=array('family_id'=>$account_b['family_id'],'child_id'=>$cid,'subject_id'=>$account_b['guardian_id'],
    'kind'=>'restriction','revision'=>1,'state'=>'active');
$child_edit['revision']=$updated['children'][0]['revision'];
expect(is_wp_error(surfside_kids_parent_update($hash_b,$child_edit)),true,'restricted parent cannot edit child even with fresh revision');
echo "Parent profile management fixture checks passed.\n";


// Parent safety uses fresh synthetic households and the shared safety repository.
$wpdb=new KidsParentFixture();
$two=$parent_raw;$two['children'][]=array_replace($two['children'][0],array('first_name'=>'Sibling'));
$a=surfside_kids_parent_register($hash_a,$two);
$b=surfside_kids_parent_register($hash_b,$parent_raw);
$account=surfside_kids_parent_account($hash_a);
$cid=$a['children'][0]['id'];$sibling=$a['children'][1]['id'];
$view=surfside_kids_parent_safety_read($hash_a);
$child=surfside_kids_family_edit_row($view,'children',$cid);
$other=surfside_kids_family_edit_row($view,'children',$sibling);
expect(count($child['people']),1,'own guardian visible for authorized child');
expect($child['people'][0]['authorized'],true,'initial pickup grant visible');
$add=array('action'=>'add_authorized_person','child_id'=>$cid,'revision'=>$child['revision'],
    'profile'=>array('name'=>'Sample Grandparent','phone'=>'555-0123','relationship'=>'Grandparent'));
expect(is_wp_error(surfside_kids_parent_safety_update($hash_b,$add)),true,'cross-family safety mutation denied');
$before=$wpdb->rows;$wpdb->fail_table='fixture_surfside_kids_family_audit';
expect(is_wp_error(surfside_kids_parent_safety_update($hash_a,$add)),true,'safety audit failure denies save');
expect($wpdb->rows,$before,'safety write rolls back with audit failure');
$wpdb->fail_table='';
$view=surfside_kids_parent_safety_update($hash_a,$add);
$child=surfside_kids_family_edit_row($view,'children',$cid);
$person=null;
foreach ($child['people'] as $p) if ($p['type']==='external') $person=$p;
expect($person['authorized'],true,'new pickup person explicitly authorized');
expect(isset($person['phone']),false,'external contact not exposed');
expect(surfside_kids_family_edit_row($view,'children',$sibling),$other,'sibling pickup unaffected');
expect(is_wp_error(surfside_kids_parent_safety_update($hash_a,$add)),true,'stale child safety revision denied');
$restrict=array('action'=>'restrict_pickup','child_id'=>$cid,'subject_id'=>$person['id'],'revision'=>$child['revision'],
    'profile'=>array('note'=>'Synthetic confidential restriction note'));
$view=surfside_kids_parent_safety_update($hash_a,$restrict);
$child=surfside_kids_family_edit_row($view,'children',$cid);
$person=surfside_kids_family_edit_row($child,'people',$person['id']);
expect($person['restricted'],true,'restriction active immediately');
expect($person['authorized'],false,'restriction revokes pickup');
expect(str_contains(json_encode($view),'Synthetic confidential restriction note'),false,'confidential restriction note not projected');
$grant=array('action'=>'external_pickup','child_id'=>$cid,'subject_id'=>$person['id'],'revision'=>$child['revision'],'profile'=>array('state'=>'granted'));
expect(is_wp_error(surfside_kids_parent_safety_update($hash_a,$grant)),true,'restricted person cannot be reauthorized');
$removal=array_replace($restrict,array('action'=>'request_restriction_removal','revision'=>$child['revision'],'profile'=>array('note'=>'Request review')));
$view=surfside_kids_parent_safety_update($hash_a,$removal);
$child=surfside_kids_family_edit_row($view,'children',$cid);
$person=surfside_kids_family_edit_row($child,'people',$person['id']);
expect($person['restriction_state'],'removal_requested','parent may request removal');
expect($person['restricted'],true,'pending restriction remains active');
$approve=array_replace($removal,array('action'=>'approve_restriction_removal','revision'=>$child['revision']));
expect(is_wp_error(surfside_kids_parent_safety_update($hash_a,$approve)),true,'parent cannot approve removal');
$self=array('action'=>'edit_pickup','child_id'=>$cid,'subject_id'=>$account['guardian_id'],'revision'=>$child['revision'],'profile'=>array('state'=>'granted'));
expect(is_wp_error(surfside_kids_parent_safety_update($hash_a,$self)),true,'parent cannot grant own pickup permission');
$consent=$view['consent'];
$sms=array('action'=>'sms_consent','revision'=>$consent['revision'],'profile'=>array('state'=>'granted','attest'=>false,
    'phone'=>$consent['phone'],'version'=>$consent['version']));
expect(is_wp_error(surfside_kids_parent_safety_update($hash_a,$sms)),true,'consent requires explicit agreement');
$sms['profile']['attest']=true;
$view=surfside_kids_parent_safety_update($hash_a,$sms);
expect($view['consent']['state'],'accepted','parent consent accepted');
$last=end($wpdb->rows['fixture_surfside_kids_safety_events']);
expect($last['actor_firebase_hash'],$hash_a,'parent safety actor attributed');
expect(json_decode($last['details'],true)['source'],'parent_self_service','self-service consent source');
$sms['revision']=$view['consent']['revision'];$sms['profile']=array('state'=>'revoked');
$view=surfside_kids_parent_safety_update($hash_a,$sms);
expect($view['consent']['state'],'not_accepted','parent may withdraw consent');
// Staff revocation of manage access hides the entire child safety projection.
$wpdb->rows['fixture_surfside_kids_safety_events'][]=array('family_id'=>$account['family_id'],'child_id'=>$cid,
    'subject_id'=>$account['guardian_id'],'kind'=>'guardian_manage','revision'=>2,'state'=>'revoked','details'=>'[]');
$view=surfside_kids_parent_safety_read($hash_a);
expect(surfside_kids_family_edit_row($view,'children',$cid),null,'revoked management hides child safety');
expect(is_wp_error(surfside_kids_parent_safety_update($hash_a,$grant)),true,'revoked management blocks safety mutation');
echo "Parent pickup, restriction and consent fixture checks passed.\n";


// Invitation linking is staff-reviewed, one-time, and never creates permissions.
$wpdb=new KidsParentFixture();
$a=surfside_kids_parent_register($hash_a,$parent_raw);
$account=surfside_kids_parent_account($hash_a);$family=$account['family_id'];$cid=$a['children'][0]['id'];
$guardian=str_repeat('9',32);
$wpdb->rows['fixture_surfside_kids_guardians'][]=array('id'=>$guardian,'first_name'=>'Invited','last_name'=>'Guardian','phone'=>'555-0124','email'=>'invite@example.invalid');
$wpdb->rows['fixture_surfside_kids_family_guardians'][]=array('family_id'=>$family,'guardian_id'=>$guardian);
$claims=array('sub'=>'parent-b','email_verified'=>true,'email'=>'invite@example.invalid');
$role='kids-volunteer';
expect(surfside_kids_invite_staff('issue',$family,$guardian,true),null,'volunteer cannot issue invitation');
$role='kids-manager';
expect(surfside_kids_invite_staff('issue',$family,$guardian,false),null,'staff verification acknowledgment required');
$issued=surfside_kids_invite_staff('issue',$family,$guardian,true);
expect(strlen($issued['code']),64,'high entropy invitation code');
expect(str_contains(json_encode($wpdb->rows),$issued['code']),false,'plaintext invitation never stored');
$wrong=$claims;$wrong['email']='wrong@example.invalid';
expect(is_wp_error(surfside_kids_invite_redeem($wrong,array('code'=>$issued['code']))),true,'wrong verified email denied');
$wrong=$claims;$wrong['email_verified']=false;
expect(is_wp_error(surfside_kids_invite_redeem($wrong,array('code'=>$issued['code']))),true,'unverified recipient denied');
$wpdb->rows['fixture_surfside_kids_parent_invites'][0]['expires_at']='2000-01-01 00:00:00';
expect(is_wp_error(surfside_kids_invite_redeem($claims,array('code'=>$issued['code']))),true,'expired invitation denied');
$issued=surfside_kids_invite_staff('issue',$family,$guardian,true);
expect(surfside_kids_invite_staff('cancel',$family,$guardian,true)['action'],'cancel','staff cancellation');
expect(is_wp_error(surfside_kids_invite_redeem($claims,array('code'=>$issued['code']))),true,'cancelled invitation denied');
$issued=surfside_kids_invite_staff('issue',$family,$guardian,true);
$old=$issued['code'];$issued=surfside_kids_invite_staff('issue',$family,$guardian,true);
expect(is_wp_error(surfside_kids_invite_redeem($claims,array('code'=>$old))),true,'reissued invitation invalidates old code');
$before=$wpdb->rows;$wpdb->fail_table='fixture_surfside_kids_family_audit';
expect(is_wp_error(surfside_kids_invite_redeem($claims,array('code'=>$issued['code']))),true,'audit failure denies link');
expect($wpdb->rows,$before,'link and token consumption roll back together');
$wpdb->fail_table='';
$linked=surfside_kids_invite_redeem($claims,array('code'=>$issued['code']));
expect($linked['family']['id'],$family,'invited account joins original family');
expect($linked['children'],array(),'family membership does not grant child access');
expect(count($wpdb->rows['fixture_surfside_kids_families']),1,'no duplicate family created');
expect(is_wp_error(surfside_kids_invite_redeem($claims,array('code'=>$issued['code']))),true,'one-time code cannot be reused');
$wpdb->rows['fixture_surfside_kids_safety_events'][]=array('family_id'=>$family,'child_id'=>$cid,'subject_id'=>$guardian,
    'kind'=>'guardian_manage','revision'=>1,'state'=>'granted','details'=>'[]');
expect(count(surfside_kids_parent_profile($hash_b)['children']),1,'explicit child grant permits linked account access');
$wpdb->rows['fixture_surfside_kids_safety_events'][]=array('family_id'=>$family,'child_id'=>$cid,'subject_id'=>$guardian,
    'kind'=>'restriction','revision'=>1,'state'=>'active','details'=>'[]');
expect(count(surfside_kids_parent_profile($hash_b)['children']),0,'restriction overrides linked account');
expect(surfside_kids_invite_staff('revoke',$family,$guardian,true)['action'],'revoke','staff can revoke account');
expect(is_wp_error(surfside_kids_parent_profile($hash_b)),true,'revoked account denied');
expect(surfside_kids_invite_staff('issue',$family,$guardian,true),null,'revoked account cannot silently relink');
echo "Parent invitation and account revocation fixture checks passed.\n";

// Email linking uses the existing invitation transaction and never grants permissions.
class KidsEmailInviteFixture extends KidsParentFixture {
    public function get_results($query,$mode) {
        if (is_array($query) && str_starts_with($query[0],'SELECT g.id AS guardian_id,fg.family_id,f.is_test')) {
            $out=array();
            foreach ($this->rows['fixture_surfside_kids_guardians'] ?? array() as $g) {
                if (str_contains($query[0],"g.phone")) {
                    if (surfside_kids_web_phone_normalize($g['phone'] ?? null)!==$query[1][0]) continue;
                } elseif (strtolower(trim($g['email'] ?? ''))!==$query[1][0]) continue;
                $members=array_values(array_filter($this->rows['fixture_surfside_kids_family_guardians'] ?? array(),static function($m)use($g){return $m['guardian_id']===$g['id'];}));
                if (!$members) $out[]=array('guardian_id'=>$g['id'],'family_id'=>null,'is_test'=>null);
                foreach ($members as $m) {
                    $test=null;
                    foreach ($this->rows['fixture_surfside_kids_families'] ?? array() as $family) if ($family['id']===$m['family_id']) $test=$family['is_test'];
                    $out[]=array('guardian_id'=>$g['id'],'family_id'=>$m['family_id'],'is_test'=>$test);
                }
            }
            return array_slice($out,0,2);
        }
        return parent::get_results($query,$mode);
    }
    public function get_var($query) {
        if (is_array($query) && str_starts_with($query[0],'SELECT m.child_id FROM fixture_surfside_kids_family_children m')) {
            list($guardian,$family)=$query[1];
            $latest=array();
            foreach ($this->rows['fixture_surfside_kids_safety_events'] ?? array() as $e) {
                if ($e['family_id']!==$family || $e['subject_id']!==$guardian) continue;
                $key=$e['kind'].'|'.$e['child_id'];
                if (!isset($latest[$key]) || $e['revision']>$latest[$key]['revision']) $latest[$key]=$e;
            }
            foreach ($latest as $e) if ($e['kind']==='restriction' && in_array($e['state'],array('active','removal_requested'),true)) return null;
            foreach ($this->rows['fixture_surfside_kids_family_children'] ?? array() as $m) {
                if ($m['family_id']!==$family || ($latest['guardian_checkin|'.$m['child_id']]['state'] ?? '')!=='granted') continue;
                $exclusive=true;
                foreach ($this->rows['fixture_surfside_kids_family_children'] as $other) if ($other['child_id']===$m['child_id'] && $other['family_id']!==$family) $exclusive=false;
                if ($exclusive) return $m['child_id'];
            }
            return null;
        }
        return parent::get_var($query);
    }
}
function wp_mail($to,$subject,$body) {
    $filter=$GLOBALS['kids_email_sender_filter'] ?? null;
    $GLOBALS['kids_email_fixture_mail'][]=array('to'=>$to,'subject'=>$subject,'body'=>$body,'sender_name'=>$filter?$filter('WordPress'):'WordPress');
    return true;
}
$wpdb=new KidsEmailInviteFixture();
$a=surfside_kids_parent_register($hash_a,$parent_raw);
$account=surfside_kids_parent_account($hash_a);$family=$account['family_id'];$cid=$a['children'][0]['id'];
$guardian=str_repeat('9',32);
$wpdb->rows['fixture_surfside_kids_guardians'][]=array('id'=>$guardian,'first_name'=>'Invited','last_name'=>'Guardian','phone'=>'555-0124','email'=>'invite@example.invalid');
$wpdb->rows['fixture_surfside_kids_family_guardians'][]=array('family_id'=>$family,'guardian_id'=>$guardian);
$claims=array('sub'=>'parent-b','email_verified'=>true,'email'=>'invite@example.invalid');
expect(surfside_kids_email_link_issue($claims),null,'guardian without check-in permission cannot self-link');
$wpdb->rows['fixture_surfside_kids_safety_events'][]=array('family_id'=>$family,'child_id'=>$cid,'subject_id'=>$guardian,
    'kind'=>'guardian_checkin','revision'=>1,'state'=>'granted','details'=>'[]');
$wrong=$claims;$wrong['email_verified']=false;
expect(surfside_kids_email_link_issue($wrong),null,'unverified identity cannot request code');
$wrong=$claims;$wrong['email']='missing@example.invalid';
expect(surfside_kids_email_link_issue($wrong),null,'unmatched verified email cannot issue code');
$wpdb->rows['fixture_surfside_kids_guardians'][]=array('id'=>str_repeat('8',32),'email'=>'INVITE@example.invalid');
expect(surfside_kids_email_link_issue($claims),null,'ambiguous email including unassigned guardian denied');
array_pop($wpdb->rows['fixture_surfside_kids_guardians']);
$issued=surfside_kids_invite_staff('issue',$family,$guardian,true);
expect(surfside_kids_email_link_issue($claims),null,'active staff invite preserved');
$wpdb->rows['fixture_surfside_kids_parent_invites'][0]['expires_at']='2000-01-01 00:00:00';
$before=$wpdb->rows;
$wpdb->fail_table='fixture_surfside_kids_family_audit';
expect(surfside_kids_email_link_issue($claims),null,'audit failure prevents email issuance');
expect($wpdb->rows,$before,'failed issue rolls back');
$wpdb->fail_table='';
$GLOBALS['kids_email_fixture_mail']=array();
unset($GLOBALS['preview_transients']['surfside_kids_email_link_'.$hash_b]);
expect(surfside_kids_email_link_request($claims),array('status'=>'requested'),'generic request receipt');
expect(count($GLOBALS['kids_email_fixture_mail']),1,'one code emailed');
$mail=$GLOBALS['kids_email_fixture_mail'][0];
expect($mail['to'],'invite@example.invalid','send only to stored guardian email');
expect($mail['sender_name'],'Surfside','linking email branded as Surfside');
expect(isset($GLOBALS['kids_email_sender_filter']),false,'sender filter removed after delivery');
preg_match('/(?<=\n\n)[0-9]{6}(?=\n\n)/',$mail['body'],$code_match);
$code=$code_match[0];
$invite=$wpdb->rows['fixture_surfside_kids_parent_invites'][0];
expect(strlen($code),6,'six-digit email code including leading zeros');
expect($invite['token_hash']===hash('sha256',$code),false,'short code not stored as easily brute-forced plain hash');
expect($invite['token_hash'],surfside_kids_email_code_hash($code,$hash_b,$guardian,surfside_kids_invite_email_hash($claims['email']),$invite['created_at']),'short code bound to account and guardian');
expect($invite['state'],'email_code_0','email issuance state');
$wrong_code=$code==='000000'?'000001':'000000';
expect(is_wp_error(surfside_kids_invite_redeem($claims,array('code'=>$wrong_code))),true,'incorrect short code rejected');
expect($wpdb->rows['fixture_surfside_kids_parent_invites'][0]['state'],'email_code_1','failed attempt persisted');
$other_identity=$claims;$other_identity['sub']='parent-a';
expect(is_wp_error(surfside_kids_invite_redeem($other_identity,array('code'=>$code))),true,'same email on another UID cannot redeem code');
expect($wpdb->rows['fixture_surfside_kids_parent_invites'][0]['state'],'email_code_2','cross-account guess counted');
for ($attempt=3;$attempt<=5;$attempt++) {
    expect(is_wp_error(surfside_kids_invite_redeem($claims,array('code'=>$wrong_code))),true,'incorrect code denied');
    expect($wpdb->rows['fixture_surfside_kids_parent_invites'][0]['state'],'email_code_'.$attempt,'attempt count advances under lock');
}
expect(is_wp_error(surfside_kids_invite_redeem($claims,array('code'=>$code))),true,'exhausted code cannot be redeemed even if correct');
expect(surfside_kids_email_link_issue($claims),null,'exhaustion cannot reset issuance window');
$wpdb->rows['fixture_surfside_kids_parent_invites'][0]['expires_at']='2000-01-01 00:00:00';
expect(is_wp_error(surfside_kids_invite_redeem($claims,array('code'=>$code))),true,'expired code denied');
$issued=surfside_kids_email_link_issue($claims);
$code=$issued['code'];
expect($wpdb->rows['fixture_surfside_kids_parent_invites'][0]['state'],'email_code_0','new code after expiry resets attempts');
expect(surfside_kids_email_link_request($claims),array('status'=>'requested'),'repeat response remains generic');
expect(count($GLOBALS['kids_email_fixture_mail']),1,'repeat request does not send another email');
$wpdb->rows['fixture_surfside_kids_safety_events'][]=array('family_id'=>$family,'child_id'=>$cid,'subject_id'=>$guardian,
    'kind'=>'restriction','revision'=>1,'state'=>'active','details'=>'[]');
expect(is_wp_error(surfside_kids_invite_redeem($claims,array('code'=>$code))),true,'restriction added after email blocks redemption');
array_pop($wpdb->rows['fixture_surfside_kids_safety_events']);
$wpdb->rows['fixture_surfside_kids_guardians'][]=array('id'=>str_repeat('8',32),'email'=>'invite@example.invalid');
expect(is_wp_error(surfside_kids_invite_redeem($claims,array('code'=>$code))),true,'new email ambiguity blocks redemption');
array_pop($wpdb->rows['fixture_surfside_kids_guardians']);
$before_grants=$wpdb->rows['fixture_surfside_kids_safety_events'];
$linked=surfside_kids_invite_redeem($claims,array('code'=>$code));
expect($linked['family']['id'],$family,'email link uses existing family');
expect($linked['children'],array(),'no implied management access');
expect($wpdb->rows['fixture_surfside_kids_safety_events'],$before_grants,'existing grants preserved unchanged');
expect(count($wpdb->rows['fixture_surfside_kids_families']),1,'no duplicate family created');
expect(is_wp_error(surfside_kids_invite_redeem($claims,array('code'=>$code))),true,'email code single use');
expect(surfside_kids_email_link_issue($claims),null,'already linked account cannot get new code');
echo "Self-service email family-linking fixture checks passed.\n";

// Test the phone-link workflow against synthetic Twilio responses and the real invite transaction.
require_once __DIR__ . '/../includes/twilio-verify-settings.php';
function wp_remote_post($url,$args) {
    parse_str($args['body'],$fields);
    $GLOBALS['kids_phone_requests'][]=array('url'=>$url,'fields'=>$fields);
    $c=surfside_tools_twilio_verify_credentials();
    $start=str_ends_with($url,'/Verifications');
    $approved=!$start && ($fields['Code'] ?? '')==='012345';
    if (!$start && isset($GLOBALS['kids_phone_after_check'])) ($GLOBALS['kids_phone_after_check'])();
    return array('code'=>200,'body'=>json_encode(array('account_sid'=>$c['account_sid'],'service_sid'=>$c['service_sid'],
        'to'=>'+13215550124','channel'=>'sms','sid'=>'VE'.str_repeat('d',32),
        'status'=>$approved?'approved':'pending','valid'=>$approved)));
}
function wp_remote_retrieve_response_code($response) { return $response['code']; }
function wp_remote_retrieve_body($response) { return $response['body']; }
$options[SURFSIDE_TOOLS_TWILIO_VERIFY_OPTION]=array('account_sid'=>'AC'.str_repeat('a',32),'key_sid'=>'SK'.str_repeat('b',32),
    'service_sid'=>'VA'.str_repeat('c',32),'key_secret'=>'synthetic-secret-1234567890');
$wpdb=new KidsEmailInviteFixture();
$a=surfside_kids_parent_register($hash_a,$parent_raw);
$account=surfside_kids_parent_account($hash_a);$family=$account['family_id'];$cid=$a['children'][0]['id'];
$guardian=str_repeat('9',32);
$wpdb->rows['fixture_surfside_kids_guardians'][]=array('id'=>$guardian,'first_name'=>'Phone','last_name'=>'Guardian','phone'=>'(321) 555-0124','email'=>'other@example.invalid');
$wpdb->rows['fixture_surfside_kids_family_guardians'][]=array('family_id'=>$family,'guardian_id'=>$guardian);
$wpdb->rows['fixture_surfside_kids_safety_events'][]=array('family_id'=>$family,'child_id'=>$cid,'subject_id'=>$guardian,
    'kind'=>'guardian_checkin','revision'=>1,'state'=>'granted','details'=>'[]');
$claims=array('sub'=>'parent-b','email_verified'=>true,'email'=>'phone-user@example.invalid');
$raw=array('phone'=>'3215550124','confirm_sms'=>true);
$redeem=array('phone'=>'3215550124','code'=>'012345');
$GLOBALS['kids_phone_requests']=array();
expect(is_wp_error(surfside_kids_phone_link_request($claims,array('phone'=>'3215550124'))),true,'explicit SMS request required');
expect(count($GLOBALS['kids_phone_requests']),0,'no request without attestation');
$wpdb->fail_table='fixture_surfside_kids_family_audit';
expect(surfside_kids_phone_link_request($claims,$raw),array('status'=>'requested'),'audit failure keeps generic receipt');
expect(count($GLOBALS['kids_phone_requests']),0,'audit failure prevents sending');
$wpdb->fail_table='';
delete_transient('surfside_kids_phone_send_'.$hash_b);
expect(surfside_kids_phone_link_request($claims,$raw),array('status'=>'requested'),'phone request receipt');
expect(count($GLOBALS['kids_phone_requests']),1,'one provider start');
$invite=$wpdb->rows['fixture_surfside_kids_parent_invites'][0];
expect($invite['state'],'phone_code_0','reserved phone challenge');
expect($invite['email_hash'],surfside_kids_phone_link_binding($hash_b,'+13215550124',$family,$guardian),'challenge bound to signed-in UID and exact guardian');
expect(surfside_kids_phone_link_request($claims,$raw),array('status'=>'requested'),'repeat receipt generic');
expect(count($GLOBALS['kids_phone_requests']),1,'repeat request does not send');
$wrong_claims=$claims;$wrong_claims['sub']='parent-a';
expect(is_wp_error(surfside_kids_phone_link_redeem($wrong_claims,$redeem)),true,'other account cannot redeem');
expect(count($GLOBALS['kids_phone_requests']),1,'other account never calls provider');
$wrong=$redeem;$wrong['code']='111111';
for ($attempt=1;$attempt<=5;$attempt++) {
    expect(is_wp_error(surfside_kids_phone_link_redeem($claims,$wrong)),true,'wrong code denied');
    expect($wpdb->rows['fixture_surfside_kids_parent_invites'][0]['state'],'phone_code_'.$attempt,'attempt counted');
}
expect(is_wp_error(surfside_kids_phone_link_redeem($claims,$redeem)),true,'exhausted code denied');
expect(count($GLOBALS['kids_phone_requests']),6,'exhausted challenge never calls provider');
$wpdb->rows['fixture_surfside_kids_parent_invites'][0]['expires_at']='2000-01-01 00:00:00';
delete_transient('surfside_kids_phone_send_'.$hash_b);
delete_transient('surfside_kids_phone_dest_'.hash_hmac('sha256','+13215550124',wp_salt('auth')));
expect(surfside_kids_phone_link_request($claims,$raw),array('status'=>'requested'),'fresh challenge after expiry');
$wpdb->rows['fixture_surfside_kids_safety_events'][]=array('family_id'=>$family,'child_id'=>$cid,'subject_id'=>$guardian,'kind'=>'restriction','revision'=>1,'state'=>'active','details'=>'[]');
expect(is_wp_error(surfside_kids_phone_link_redeem($claims,$redeem)),true,'new restriction denies redemption');
array_pop($wpdb->rows['fixture_surfside_kids_safety_events']);
$wpdb->rows['fixture_surfside_kids_guardians'][]=array('id'=>str_repeat('8',32),'phone'=>'3215550124','email'=>'duplicate@example.invalid');
expect(is_wp_error(surfside_kids_phone_link_redeem($claims,$redeem)),true,'new ambiguous number denies redemption');
array_pop($wpdb->rows['fixture_surfside_kids_guardians']);
// Staff cancellation during the provider round trip must win.
$before=$wpdb->rows;
$GLOBALS['kids_phone_after_check']=static function()use($family,$guardian){
    expect(surfside_kids_invite_staff('cancel',$family,$guardian,true)['action'],'cancel','staff can cancel an in-flight phone challenge');
};
expect(is_wp_error(surfside_kids_phone_link_redeem($claims,$redeem)),true,'approval cannot override staff cancellation');
expect(surfside_kids_parent_account($hash_b),null,'cancelled challenge creates no binding');
unset($GLOBALS['kids_phone_after_check']);
// Restore only the synthetic fixture to exercise a separate successful challenge.
$wpdb->rows=$before;
$wpdb->rows['fixture_surfside_kids_parent_invites'][0]['expires_at']='2000-01-01 00:00:00';
delete_transient('surfside_kids_phone_send_'.$hash_b);
delete_transient('surfside_kids_phone_dest_'.hash_hmac('sha256','+13215550124',wp_salt('auth')));
expect(surfside_kids_phone_link_request($claims,$raw),array('status'=>'requested'),'separate fresh challenge');
$before_grants=$wpdb->rows['fixture_surfside_kids_safety_events'];
$linked=surfside_kids_phone_link_redeem($claims,$redeem);
expect($linked['family']['id'],$family,'phone link binds existing family');
expect($linked['children'],array(),'phone link grants no management permission');
expect($wpdb->rows['fixture_surfside_kids_safety_events'],$before_grants,'all original grants unchanged');
expect(count($wpdb->rows['fixture_surfside_kids_families']),1,'no duplicate family');
expect(is_wp_error(surfside_kids_phone_link_redeem($claims,$redeem)),true,'successful code cannot replay');
echo "Phone family-linking transaction checks passed.\n";




// Additional family members: full household scope, explicit attestations, no implicit guardian grants.
$wpdb=new KidsParentFixture();
$a=surfside_kids_parent_register($hash_a,$parent_raw);
expect($a['status'],'registered','member fixture family created');
$account=surfside_kids_parent_account($hash_a);
$family=$account['family_id']; $self=$account['guardian_id']; $original_child=$a['children'][0]['id'];
// Keep capability data separate from the global WordPress option fixture.
$member_options=surfside_kids_parent_member_options($hash_a);
expect($member_options['can_add_child'],true,'full-scope parent can add child');
expect($member_options['can_add_guardian'],true,'full-scope parent can add guardian');
expect(is_wp_error(surfside_kids_parent_member_options($hash_b)),true,'unbound account cannot add members');
$adult=array('action'=>'add_guardian','revision'=>$member_options['revision'],'confirm_test_data'=>true,'confirm_authority'=>true,
    'profile'=>array('first_name'=>'Other','last_name'=>'Parent','phone'=>'555-0101','email'=>'other@example.invalid'));
$before=$wpdb->rows;
expect(is_wp_error(surfside_kids_parent_member_add($hash_a,array_replace($adult,array('confirm_authority'=>false)))),true,'authority required');
expect(is_wp_error(surfside_kids_parent_member_add($hash_b,$adult)),true,'other account denied');
$wpdb->fail_table='fixture_surfside_kids_family_audit';
expect(is_wp_error(surfside_kids_parent_member_add($hash_a,$adult)),true,'audit failure rolls back guardian');
expect($wpdb->rows,$before,'no partial guardian writes');
$wpdb->fail_table='';
expect(surfside_kids_parent_member_add($hash_a,$adult)['status'],'registered','guardian added');
expect(count($wpdb->rows['fixture_surfside_kids_guardians']),2,'second guardian exists');
expect($wpdb->rows['fixture_surfside_kids_parent_accounts'],$before['fixture_surfside_kids_parent_accounts'],'no new account');
expect($wpdb->rows['fixture_surfside_kids_safety_events'],$before['fixture_surfside_kids_safety_events'],'no new guardian safety grants');
expect($wpdb->rows['fixture_surfside_kids_pickup_events'],$before['fixture_surfside_kids_pickup_events'],'no new guardian pickup');
expect($wpdb->rows['fixture_surfside_kids_child_guardians'],$before['fixture_surfside_kids_child_guardians'],'no inferred relationships');
expect(is_wp_error(surfside_kids_parent_member_add($hash_a,$adult)),true,'old revision cannot be replayed');
$adult['revision']=surfside_kids_parent_member_options($hash_a)['revision'];
expect(is_wp_error(surfside_kids_parent_member_add($hash_a,$adult)),true,'duplicate guardian name rejected');
$child=array('action'=>'add_child','revision'=>$adult['revision'],'confirm_test_data'=>true,'confirm_authority'=>true,
    'profile'=>array_replace($parent_raw['children'][0],array('first_name'=>'New')));
$bad=$child; $bad['profile']['preferred_group_id']='999';
expect(is_wp_error(surfside_kids_parent_member_add($hash_a,$bad)),true,'disabled or absent group denied');
$before=$wpdb->rows;
$wpdb->fail_table='fixture_surfside_kids_family_audit';
expect(is_wp_error(surfside_kids_parent_member_add($hash_a,$child)),true,'audit failure rolls back child');
expect($wpdb->rows,$before,'no partial child or grant writes');
$wpdb->fail_table='';
$updated=surfside_kids_parent_member_add($hash_a,$child);
expect(count($updated['children']),2,'new child visible to submitting guardian');
$new_id='';
foreach ($updated['children'] as $row) if ($row['id']!==$original_child) $new_id=$row['id'];
expect(surfside_kids_family_id_valid($new_id),true,'new child has distinct server ID');
$events=array_values(array_filter($wpdb->rows['fixture_surfside_kids_safety_events'],static function($e)use($new_id){return $e['child_id']===$new_id;}));
expect(count($events),2,'only initial manage and checkin grants for new child');
foreach ($events as $e) expect($e['subject_id'],$self,'new child grants only to submitting guardian');
expect(is_wp_error(surfside_kids_parent_member_add($hash_a,$child)),true,'replay rejected');
$child['revision']=surfside_kids_parent_member_options($hash_a)['revision'];
expect(is_wp_error(surfside_kids_parent_member_add($hash_a,$child)),true,'duplicate child name rejected');
$wpdb->rows['fixture_surfside_kids_safety_events'][]=array('family_id'=>$family,'child_id'=>$original_child,'subject_id'=>$self,
    'kind'=>'guardian_manage','revision'=>2,'state'=>'revoked','details'=>'[]','actor_user_id'=>1,'recorded_at'=>'2026-12-06 00:00:00');
expect(is_wp_error(surfside_kids_parent_member_options($hash_a)),true,'partial child management denies additions');
$before=$wpdb->rows;
expect(is_wp_error(surfside_kids_parent_member_add($hash_a,$child)),true,'scope rechecked under lock');
expect($wpdb->rows,$before,'denied request cannot mutate family');
echo "Parent additional member checks passed.\n";


// Session foundation: local-time validation, explicit window, immutable occurrence and revision-bound controls.
$zone=new DateTimeZone('America/New_York');
$groups=array(array('id'=>1,'enabled'=>1),array('id'=>2,'enabled'=>0),array('id'=>3,'enabled'=>1));
$raw=array('name'=>'Sunday worship','starts_at'=>'2027-01-10T09:45','opens_at'=>'2027-01-10T09:15','closes_at'=>'2027-01-10T10:15','groups'=>array('3','1'));
$fields=surfside_kids_session_fields($raw,$groups,$zone);
expect($fields['starts_at'],'2027-01-10 14:45:00','local service time stored in UTC');
expect($fields['group_ids'],'[1,3]','enabled group selection canonicalized');
expect(surfside_kids_session_fields(array_replace($raw,array('groups'=>array('2'))),$groups,$zone),null,'disabled group rejected');
expect(surfside_kids_session_fields(array_replace($raw,array('groups'=>array('1','1'))),$groups,$zone),null,'duplicate group rejected');
expect(surfside_kids_session_fields(array_replace($raw,array('groups'=>array())), $groups,$zone),null,'at least one group required');
expect(surfside_kids_session_fields(array_replace($raw,array('opens_at'=>'2027-01-10T10:00')),$groups,$zone),null,'opening after service rejected');
expect(surfside_kids_session_fields(array_replace($raw,array('closes_at'=>'2027-01-10T09:45')),$groups,$zone),null,'invalid closing rejected');
expect(surfside_kids_session_utc('2027-02-30T09:00',$zone),null,'invalid calendar date rejected');
expect(surfside_kids_session_utc('2027-03-14T02:30',$zone),null,'nonexistent DST time rejected');
expect(surfside_kids_session_utc('2027-11-07T01:30',$zone),null,'ambiguous DST time rejected');
$row=$fields+array('state'=>'scheduled');
expect(surfside_kids_session_status($row,'2027-01-10 14:14:59'),'scheduled','before opening window');
expect(surfside_kids_session_status($row,'2027-01-10 14:15:00'),'open','opens exactly at window start');
expect(surfside_kids_session_status($row,'2027-01-10 15:15:00'),'expired','closes exactly at deadline');
expect(surfside_kids_session_transition($row,'open','2027-01-10 14:00:00'),'open','explicit early open');
expect(surfside_kids_session_transition($row,'open','2027-01-10 15:16:00'),null,'expired session cannot open');
expect(surfside_kids_session_transition($row,'close','2027-01-10 14:30:00'),'closed','explicit close');
expect(surfside_kids_session_status(array_replace($row,array('state'=>'closed')),'2027-01-10 14:30:00'),'closed','manual close overrides window');
expect(surfside_kids_session_status(array_replace($row,array('state'=>'open')),'2027-01-10 15:16:00'),'expired','manual open cannot outlive close time');
$role='kids-volunteer';
expect(surfside_kids_sessions_list(),null,'volunteer cannot access session configuration');
expect(surfside_kids_session_create(str_repeat('a',32),$raw),'session_denied','volunteer cannot create');
expect(surfside_kids_session_change(str_repeat('a',32),'1','close'),'session_denied','volunteer cannot close');
$role='kids-manager';
expect(surfside_kids_operational(),true,'session fixture retains enabled module and current schema');
expect(surfside_kids_sessions_access(),true,'authenticated HTTPS manager can manage sessions');
expect(surfside_kids_dashboard_view('sessions'),'sessions','manager can access sessions');
$ssl=false;
expect(surfside_kids_sessions_access(),false,'HTTP manager cannot manage sessions');
$ssl=true;
$logged_in=false;
expect(surfside_kids_sessions_access(),false,'logged-out manager cannot manage sessions');
$logged_in=true;
echo "Session window and authorization checks passed.\n";


function wp_timezone() { return new DateTimeZone('America/New_York'); }
class KidsSessionFixture {
    public $prefix='fixture_';
    public $last_error='';
    public $rows=array();
    public function suppress_errors($value) { return false; }
    public function prepare($sql,...$args) { return array($sql,$args); }
    public function get_results($sql,$mode) {
        if (str_contains($sql,'_groups')) return array(array('id'=>1,'enabled'=>1));
        return array_values($this->rows);
    }
    public function insert($table,$data) {
        foreach ($this->rows as $row) if ($row['id']===$data['id'] || $row['occurrence_key']===$data['occurrence_key']) return false;
        $this->rows[$data['id']]=$data; return 1;
    }
    public function get_row($query,$mode) {
        $field=str_contains($query[0],'occurrence_key=')?'occurrence_key':'id';
        foreach ($this->rows as $row) if ($row[$field]===$query[1][0]) return $row;
        return null;
    }
    public function update($table,$data,$where) {
        $row=$this->rows[$where['id']] ?? null;
        if (!surfside_kids_family_values_match($row,$where)) return 0;
        $this->rows[$where['id']]=array_replace($row,$data); return 1;
    }
}
$wpdb=new KidsSessionFixture();
$future=(new DateTimeImmutable('now',wp_timezone()))->modify('+2 days')->format('Y-m-d');
$raw=array('name'=>'Test service','starts_at'=>$future.'T09:45','opens_at'=>$future.'T09:15','closes_at'=>$future.'T10:15','groups'=>array('1'));
$id=str_repeat('a',32);
expect(surfside_kids_session_create($id,$raw),'session_created','session persisted');
expect(surfside_kids_session_create($id,$raw),'session_duplicate','same request not duplicated');
expect(surfside_kids_session_create(str_repeat('b',32),$raw),'session_duplicate','same occurrence not duplicated');
expect(count($wpdb->rows),1,'one durable occurrence');
expect(surfside_kids_session_change($id,'1','open'),'session_saved','manual open persisted');
expect(surfside_kids_session_change($id,'1','close'),'session_stale','stale form rejected');
expect(surfside_kids_session_change($id,'2','close'),'session_saved','manual close persisted');
expect(surfside_kids_session_change($id,'3','open'),'session_invalid','closed session not reopened');
expect($wpdb->rows[$id]['state'],'closed','closed state retained');
echo "Session creation and lifecycle fixture checks passed.\n";


// Use the actual shared calendar occurrence engine with synthetic WordPress event metadata.
require_once __DIR__.'/../includes/calendar-manager.php';
function absint($v) { return abs((int)$v); }
function get_post($id) { return $id===77?(object)array('post_type'=>'surfside_event','post_status'=>$GLOBALS['calendar_status'],'post_content'=>''):null; }
function get_post_status($id) { $p=get_post($id); return $p?$p->post_status:false; }
function get_the_title($id) { return $GLOBALS['calendar_title']; }
function get_post_meta($id,$key,$single=true) { return $GLOBALS['calendar_meta'][$key] ?? ''; }
$calendar_status='publish';
$calendar_title='Calendar test service';
$anchor=(new DateTimeImmutable('today',wp_timezone()))->modify('+2 days');
$first=$anchor->format('Y-m-d'); $excluded=$anchor->modify('+7 days')->format('Y-m-d');
$calendar_meta=array('_surfside_event_date'=>$first,'_surfside_event_start_time'=>'09:45',
    '_surfside_event_recurrence_type'=>'weekly','_surfside_event_recurrence_interval'=>1,
    '_surfside_event_recurrence_weekdays'=>array($anchor->format('N')),
    '_surfside_event_recurrence_exceptions'=>array($excluded));
$generate=array('event_id'=>'77','before'=>'30','after'=>'45','groups'=>array('1'));
$wpdb=new KidsSessionFixture();
$role='kids-volunteer';
expect(surfside_kids_calendar_session_generate($generate),'calendar_session_denied','volunteer cannot generate');
$role='kids-manager';
$_POST=array('surfside_kids_session_nonce'=>'invalid','calendar_session'=>$generate);
try {
    surfside_kids_handle_session_action('calendar_generate');
    throw new LogicException('Invalid nonce accepted');
} catch (RuntimeException $e) { expect($e->getMessage(),'403','calendar generation nonce required'); }
expect(count($wpdb->rows),0,'denial creates no sessions');
expect(surfside_kids_calendar_session_generate(array_replace($generate,array('before'=>'181'))),'calendar_session_invalid','bounded window');
expect(surfside_kids_calendar_session_generate(array_replace($generate,array('groups'=>array('2')))),'calendar_session_invalid','disabled group rejected');
$calendar_status='draft';
expect(surfside_kids_calendar_session_generate($generate),'calendar_session_invalid','unpublished event denied');
$calendar_status='publish';
expect(surfside_kids_calendar_session_generate($generate),'calendar_session_generated','calendar weekly occurrences generated');
expect(count($wpdb->rows),3,'weekly dates in bounded horizon exclude exception');
$id=surfside_kids_calendar_session_id(77,$first);
expect(isset($wpdb->rows[$id]),true,'stable source ID');
expect(isset($wpdb->rows[surfside_kids_calendar_session_id(77,$excluded)]),false,'calendar exception honored');
$start=$wpdb->rows[$id]['starts_at'];
expect(strtotime($start.' UTC')-strtotime($wpdb->rows[$id]['opens_at'].' UTC'),1800,'opening offset');
expect(strtotime($wpdb->rows[$id]['closes_at'].' UTC')-strtotime($start.' UTC'),2700,'closing offset');
expect(surfside_kids_calendar_session_generate($generate),'calendar_session_unchanged','repeat generation idempotent');
expect(surfside_kids_session_change($id,'1','close'),'session_saved','manual close retained');
expect(surfside_kids_calendar_session_generate($generate),'calendar_session_unchanged','generation never reopens');
expect($wpdb->rows[$id]['state'],'closed','terminal state retained');
$before=$wpdb->rows;
$calendar_title='Renamed test service';
expect(surfside_kids_calendar_session_generate($generate),'calendar_session_review','edited source needs review');
expect($wpdb->rows,$before,'generation does not overwrite or duplicate on rename');
$calendar_title='Calendar test service';
$calendar_meta['_surfside_event_start_time']='10:00';
expect(surfside_kids_calendar_session_generate($generate),'calendar_session_review','changed time needs review');
expect($wpdb->rows,$before,'generation does not overwrite or duplicate on time change');
$calendar_meta['_surfside_event_start_time']='09:45';
$wpdb=new KidsSessionFixture();
$manual=array('name'=>$calendar_title,'starts_at'=>$first.'T09:45','opens_at'=>$first.'T09:15','closes_at'=>$first.'T10:30','groups'=>array('1'));
expect(surfside_kids_session_create(str_repeat('c',32),$manual),'session_created','manual occurrence exists');
expect(surfside_kids_calendar_session_generate($generate),'calendar_session_review','manual overlap needs review');
expect(count($wpdb->rows),3,'manual overlap not duplicated');
echo "Calendar session generation checks passed.\n";


// Synthetic attendance: no route or printing. Model the internal transaction and durable scope.
class KidsAttendanceFixture extends KidsParentFixture {
    public function get_row($query,$mode) {
        $sql=$query[0]; $args=$query[1];
        foreach (array('sessions','children','attendance','session_claims') as $kind) {
            $table='fixture_surfside_kids_'.$kind;
            if (!str_contains($sql,'FROM '.$table.' WHERE')) continue;
            foreach ($this->rows[$table] ?? array() as $row) {
                if ($kind==='sessions' || $kind==='children') {
                    if ($row['id']!==$args[0]) continue;
                    if ($kind==='sessions' && str_contains($sql,'FOR UPDATE') &&
                        ($this->marker!==($args[1] ?? null) || $this->snapshot===null)) return null;
                } else {
                    if ($row['session_id']!==$args[0]) continue;
                    $key=$kind==='attendance'?'child_id':(str_contains($sql,'security_code=')?'security_code':'family_id');
                    if ($row[$key]!==$args[1]) continue;
                }
                return $row;
            }
            return null;
        }
        return parent::get_row($query,$mode);
    }
    public function get_results($query,$mode) {
        if (is_string($query) && str_starts_with($query,'SELECT id,requires_label,requires_guardian_pickup'))
            return array(array('id'=>1,'requires_label'=>1,'requires_guardian_pickup'=>1),
                array('id'=>3,'requires_label'=>0,'requires_guardian_pickup'=>0));
        return parent::get_results($query,$mode);
    }
}
$wpdb=new KidsAttendanceFixture();
$raw=$parent_raw;
$raw['children'][]=array_replace($raw['children'][0],array('first_name'=>'Sibling'));
$a=surfside_kids_parent_register($hash_a,$raw);
$b=surfside_kids_parent_register($hash_b,$parent_raw);
$account=surfside_kids_parent_account($hash_a);
$family=$account['family_id']; $guardian=$account['guardian_id'];
$first=$a['children'][0]['id']; $second=$a['children'][1]['id']; $other=$b['children'][0]['id'];
$session=str_repeat('e',32); $next=str_repeat('f',32);
$window=array('state'=>'scheduled','opens_at'=>gmdate('Y-m-d H:i:s',time()-3600),
    'closes_at'=>gmdate('Y-m-d H:i:s',time()+3600),'group_ids'=>'[1,3]');
$wpdb->rows['fixture_surfside_kids_sessions']=array(array('id'=>$session)+$window,array('id'=>$next)+$window);
$claims=array('sub'=>'parent-a','email_verified'=>true);
$one=array(array('child_id'=>$first,'group_id'=>'1'));
$two=array(array('child_id'=>$second,'group_id'=>'3'));
expect(surfside_kids_attendance_selection(array_merge($one,$one)),null,'duplicate child selection rejected');
expect(surfside_kids_attendance_selection(array()),null,'empty selection rejected');
expect(is_wp_error(surfside_kids_record_test_attendance(array('sub'=>'not-allowed','email_verified'=>true),$session,$one)),true,'unallowlisted identity denied');
expect(is_wp_error(surfside_kids_record_test_attendance(array_replace($claims,array('email_verified'=>false)),$session,$one)),true,'unverified identity denied');
expect(is_wp_error(surfside_kids_record_test_attendance($claims,$session,array(array('child_id'=>$other,'group_id'=>'1')))),true,'cross-household child denied');
expect(is_wp_error(surfside_kids_record_test_attendance($claims,$session,array(array('child_id'=>$first,'group_id'=>'2')))),true,'unavailable ministry denied');
expect(is_wp_error(surfside_kids_record_test_attendance($claims,str_repeat('d',32),$one)),true,'unknown session denied');
$before=$wpdb->rows;
$wpdb->fail_table='fixture_surfside_kids_attendance';
expect(is_wp_error(surfside_kids_record_test_attendance($claims,$session,$one)),true,'attendance failure rolls back claim');
expect($wpdb->rows,$before,'no partial attendance or orphan code');
$wpdb->fail_table='';
$wpdb->reconnect_table='fixture_surfside_kids_attendance';
expect(is_wp_error(surfside_kids_record_test_attendance($claims,$session,$one)),true,'connection loss denies write');
expect($wpdb->rows,$before,'no autocommitted attendance after connection loss');
$wpdb->reconnect_table='';
$receipt=surfside_kids_record_test_attendance($claims,$session,$one);
expect($receipt['new_count'],1,'first child recorded');
expect(preg_match('/\A[23456789ABCDEFGHJKLMNPQRSTUVWXYZ]{6}\z/',$receipt['security_code']),1,'unambiguous six-character code');
$repeat=surfside_kids_record_test_attendance($claims,$session,$one);
expect($repeat['new_count'],0,'repeat does not duplicate');
expect($repeat['security_code'],$receipt['security_code'],'repeat retains code');
$sibling=surfside_kids_record_test_attendance($claims,$session,$two);
expect($sibling['new_count'],1,'sibling can check in separately');
expect($sibling['security_code'],$receipt['security_code'],'siblings share same session code');
expect(count($wpdb->rows['fixture_surfside_kids_attendance']),2,'one attendance per child');
expect(count($wpdb->rows['fixture_surfside_kids_session_claims']),1,'one family code per session');
expect($wpdb->rows['fixture_surfside_kids_attendance'][1]['requires_label'],0,'youth group policy captured without label');
expect($wpdb->rows['fixture_surfside_kids_attendance'][0]['actor_firebase_hash'],$hash_a,'actor recorded');
expect(is_wp_error(surfside_kids_record_test_attendance($claims,$session,array(array('child_id'=>$first,'group_id'=>'3')))),true,'repeat cannot change group');
$other_receipt=surfside_kids_record_test_attendance(array('sub'=>'parent-b','email_verified'=>true),$session,array(array('child_id'=>$other,'group_id'=>'1')));
expect($other_receipt['security_code']!==$receipt['security_code'],true,'different households have distinct codes within session');
$wpdb->rows['fixture_surfside_kids_sessions'][0]['state']='closed';
expect(is_wp_error(surfside_kids_record_test_attendance($claims,$session,$one)),true,'closed session denies even repeat');
$wpdb->rows['fixture_surfside_kids_safety_events'][]=array('family_id'=>$family,'child_id'=>$first,'subject_id'=>$guardian,
    'kind'=>'guardian_manage','revision'=>2,'state'=>'revoked','details'=>'[]');
$next_receipt=surfside_kids_record_test_attendance($claims,$next,$one);
expect($next_receipt['new_count'],1,'check-in permission independent of profile management');
$wpdb->rows['fixture_surfside_kids_safety_events'][]=array('family_id'=>$family,'child_id'=>$second,'subject_id'=>$guardian,
    'kind'=>'restriction','revision'=>1,'state'=>'removal_requested','details'=>'[]');
$before=$wpdb->rows;
expect(is_wp_error(surfside_kids_record_test_attendance($claims,$next,array_merge($one,$two))),true,'pending restriction denies entire batch');
expect($wpdb->rows,$before,'restricted batch unchanged');
$wpdb->rows['fixture_surfside_kids_safety_events'][]=array('family_id'=>$family,'child_id'=>$first,'subject_id'=>$guardian,
    'kind'=>'guardian_checkin','revision'=>2,'state'=>'revoked','details'=>'[]');
expect(is_wp_error(surfside_kids_record_test_attendance($claims,$next,$one)),true,'revoked check-in grant denied');
expect(isset($wpdb->rows['fixture_surfside_kids_print_jobs']),false,'no printing triggered');
echo "Synthetic attendance and family security code checks passed.\n";

// Test authorized recovery projection independently of check-in availability.
class KidsGuardianClaimFixture extends KidsAttendanceFixture {
    public $claim_rows=array();
    public function get_results($query,$mode) {
        if (is_array($query) && str_starts_with($query[0],'SELECT DISTINCT s.id AS session_id')) {
            expect(str_contains($query[0],"a.guardian_id=p.guardian_id"),true,'claim recovery limited to recording guardian');
            expect(str_contains($query[0],"a.state='checked_in'"),true,'only outstanding attendance');
            expect(str_contains($query[0],'a.requires_guardian_pickup=1'),true,'youth excluded');
            expect(str_contains($query[0],"e.kind='guardian_checkin'"),true,'current checkin grant required');
            expect(str_contains($query[0],"x.state IN ('active','removal_requested')"),true,'restrictions excluded');
            return $this->claim_rows;
        }
        return parent::get_results($query,$mode);
    }
}
$wpdb=new KidsGuardianClaimFixture();
$a=surfside_kids_parent_register($hash_a,$parent_raw);
$family=surfside_kids_parent_account($hash_a)['family_id'];
$now=time();
expect(surfside_kids_parent_guardian_claims($hash_a,$now),array('claims'=>array()),'no outstanding claim');
$row=array('session_id'=>str_repeat('e',32),'session_name'=>'Test service','family_id'=>$family,
    'starts_at'=>gmdate('Y-m-d H:i:s',$now-7200),'checked_in_at'=>gmdate('Y-m-d H:i:s',$now-3600),'security_code'=>'ABC234');
$wpdb->claim_rows=array($row,$row);
$tags=surfside_kids_parent_guardian_claims($hash_a,$now)['claims'];
expect(count($tags),1,'siblings use one digital claim card');
expect($tags[0]['security_code'],'ABC234','recover original printed code');
expect($tags[0]['qr_token'],surfside_kids_guardian_claim_tag($family,$row['session_id'],'ABC234',$row['session_name'],$row['starts_at'],gmdate('Y-m-d H:i:s',$now+82800))['qr_token'],'stable signed claim');
expect(is_wp_error(surfside_kids_parent_guardian_claims($hash_b,$now)),true,'unlinked identity cannot recover tags');
expect(surfside_kids_parent_guardian_claims($hash_a,$now+86400),array('claims'=>array()),'expired display not recovered');
$wpdb->claim_rows[0]['family_id']=str_repeat('9',32);
expect(is_wp_error(surfside_kids_parent_guardian_claims($hash_a,$now)),true,'wrong family row fails closed');
echo "Guardian claim recovery contract checks passed.\n";



// Preparation is a read-only preview; the eventual completion must reauthorize.
class KidsCheckinPreparationFixture extends KidsAttendanceFixture {
    public function get_results($query,$mode) {
        if (is_string($query) && str_starts_with($query,'SELECT id,name,eligibility_guidance,requires_label')) {
            return array(array('id'=>1,'name'=>'Kids Cove','eligibility_guidance'=>'Elementary','requires_label'=>1,'requires_guardian_pickup'=>1),
                array('id'=>3,'name'=>'Youth Group','eligibility_guidance'=>'Teen','requires_label'=>0,'requires_guardian_pickup'=>0));
        }
        if (is_array($query) && str_starts_with($query[0],'SELECT c.id,c.first_name,c.last_name,c.preferred_name,c.preferred_group_id')) {
            expect(str_contains($query[0],"e.kind='guardian_checkin'"),true,'preparation uses explicit checkin grant');
            expect(str_contains($query[0],"x.state IN ('active','removal_requested')"),true,'preparation filters current restrictions');
            $account=$this->get_row(array('SELECT uid_hash FROM fixture_surfside_kids_parent_accounts',array($query[1][0])),$mode);
            if (!$account || $account['state']!=='active') return array();
            $out=array();
            foreach ($this->rows['fixture_surfside_kids_family_children'] ?? array() as $m) {
                if ($m['family_id']!==$account['family_id']) continue;
                $cid=$m['child_id']; $latest=array();
                $members=array_filter($this->rows['fixture_surfside_kids_family_children'],static function($r)use($cid){return $r['child_id']===$cid;});
                if (count($members)!==1) continue;
                foreach ($this->rows['fixture_surfside_kids_safety_events'] ?? array() as $e) {
                    if ($e['family_id']!==$account['family_id'] || $e['child_id']!==$cid || $e['subject_id']!==$account['guardian_id']) continue;
                    if (!isset($latest[$e['kind']]) || $e['revision']>$latest[$e['kind']]['revision']) $latest[$e['kind']]=$e;
                }
                if (($latest['guardian_checkin']['state'] ?? '')!=='granted' || in_array($latest['restriction']['state'] ?? '',array('active','removal_requested'),true)) continue;
                foreach ($this->rows['fixture_surfside_kids_children'] as $child)
                    if ($child['id']===$cid) $out[]=$child;
            }
            return $out;
        }
        if (is_array($query) && str_starts_with($query[0],'SELECT id,name,starts_at,opens_at,closes_at,group_ids,state')) {
            return array_values(array_filter($this->rows['fixture_surfside_kids_sessions'] ?? array(),static function($row)use($query){
                return $row['closes_at']>$query[1][0] && $row['starts_at']<=$query[1][1] && in_array($row['state'],array('scheduled','open'),true);
            }));
        }
        if (is_array($query) && str_starts_with($query[0],'SELECT session_id,child_id FROM fixture_surfside_kids_attendance')) {
            $out=array();
            foreach ($this->rows['fixture_surfside_kids_attendance'] ?? array() as $row)
                if ($row['family_id']===$query[1][0] && $row['is_test']===1 && in_array($row['session_id'],$query[1],true) && in_array($row['child_id'],$query[1],true))
                    $out[]=array('session_id'=>$row['session_id'],'child_id'=>$row['child_id']);
            return $out;
        }
        return parent::get_results($query,$mode);
    }
}
$wpdb=new KidsCheckinPreparationFixture();
$a=surfside_kids_parent_register($hash_a,$raw);
$b=surfside_kids_parent_register($hash_b,$parent_raw);
$account=surfside_kids_parent_account($hash_a);
$family=$account['family_id']; $guardian=$account['guardian_id'];
$first=$a['children'][0]['id']; $second=$a['children'][1]['id']; $other=$b['children'][0]['id'];
$session=str_repeat('e',32); $next=str_repeat('f',32); $closed=str_repeat('c',32);
$window=array('name'=>'Test service','state'=>'scheduled','starts_at'=>gmdate('Y-m-d H:i:s',time()+86400),
    'opens_at'=>gmdate('Y-m-d H:i:s',time()+84600),'closes_at'=>gmdate('Y-m-d H:i:s',time()+88200),'group_ids'=>'[1,3,2]');
$wpdb->rows['fixture_surfside_kids_sessions']=array(array('id'=>$session)+$window,
    array('id'=>$next)+array_replace($window,array('group_ids'=>'[3]')),
    array('id'=>$closed)+array_replace($window,array('state'=>'closed')));
$before=$wpdb->rows; $writes=$wpdb->writes;
$view=surfside_kids_parent_checkin_options($hash_a);
expect(count($view['children']),2,'checkin options contain authorized children only');
expect(in_array($other,array_column($view['children'],'id'),true),false,'other family hidden');
expect(array_keys($view['children'][0]),array('id','first_name','last_name','preferred_name','preferred_group_id'),'minimum child projection');
expect(count($view['sessions']),2,'closed session omitted');
expect($view['sessions'][0]['group_ids'],array('1','3'),'disabled ministry omitted');
expect($view['sessions'][0]['status'],'scheduled','future session available for preparation');
$draft=array('session_id'=>$session,'children'=>array(array('child_id'=>$first,'group_id'=>'1'),array('child_id'=>$second,'group_id'=>'3')),'print_guardian_tag'=>true);
$prepared=surfside_kids_parent_checkin_prepare($hash_a,$draft);
expect($prepared['status'],'prepared','future preparation succeeds');
expect($prepared['print_guardian_tag'],true,'pickup ministry may request guardian tag');
expect(isset($prepared['security_code']),false,'preparation does not return claim code');
expect(count($prepared['children']),2,'multi-child selection retained');
$youth=array_replace($draft,array('session_id'=>$next,'children'=>array(array('child_id'=>$second,'group_id'=>'3'))));
expect(surfside_kids_parent_checkin_prepare($hash_a,$youth)['print_guardian_tag'],false,'youth-only preparation suppresses guardian tag');
expect(is_wp_error(surfside_kids_parent_checkin_prepare($hash_a,array_replace($draft,array('session_id'=>$closed)))),true,'closed session rejected');
expect(is_wp_error(surfside_kids_parent_checkin_prepare($hash_a,array_replace($draft,array('session_id'=>$next)))),true,'nonparticipating group rejected');
expect(is_wp_error(surfside_kids_parent_checkin_prepare($hash_b,$draft)),true,'foreign child selection rejected');
expect(is_wp_error(surfside_kids_parent_checkin_prepare($hash_a,array_replace($draft,array('print_guardian_tag'=>'true')))),true,'boolean tag choice required');
expect($wpdb->rows,$before,'preparation never changes durable records');
expect($wpdb->writes,$writes,'no preparation writes');
$wpdb->rows['fixture_surfside_kids_safety_events'][]=array('family_id'=>$family,'child_id'=>$first,'subject_id'=>$guardian,
    'kind'=>'guardian_manage','revision'=>2,'state'=>'revoked','details'=>'[]');
expect(surfside_kids_parent_checkin_prepare($hash_a,$draft)['status'],'prepared','checkin independent of profile management');
$wpdb->rows['fixture_surfside_kids_safety_events'][]=array('family_id'=>$family,'child_id'=>$second,'subject_id'=>$guardian,
    'kind'=>'restriction','revision'=>1,'state'=>'removal_requested','details'=>'[]');
expect(count(surfside_kids_parent_checkin_options($hash_a)['children']),1,'pending restriction removes child from options');
expect(is_wp_error(surfside_kids_parent_checkin_prepare($hash_a,$draft)),true,'prepare revalidates fresh restrictions');
$single=array_replace($draft,array('children'=>array(array('child_id'=>$first,'group_id'=>'1'))));
$wpdb->rows['fixture_surfside_kids_attendance']=array(array('session_id'=>$session,'child_id'=>$first,'family_id'=>$family,'is_test'=>1));
expect(surfside_kids_parent_checkin_options($hash_a)['sessions'][0]['recorded_child_ids'],array($first),'already recorded child identified');
expect(is_wp_error(surfside_kids_parent_checkin_prepare($hash_a,$single)),true,'already recorded child cannot prepare again');
foreach ($wpdb->rows['fixture_surfside_kids_parent_accounts'] as &$binding) if ($binding['uid_hash']===$hash_a) $binding['state']='revoked';
unset($binding);
expect(is_wp_error(surfside_kids_parent_checkin_options($hash_a)),true,'revoked account denied');
echo "Parent check-in preparation checks passed.\n";


// Station display authorization: independent machine credential, rotating signed tokens.
function wp_salt($scheme='auth') { return 'synthetic-site-signing-key-not-a-production-secret-'.$scheme; }
class KidsStationFixture {
    public $prefix='fixture_';
    public $options='fixture_options';
    public $credentials=array();
    public $fail_migration=false;
    public function get_col($sql) { return array_keys($this->rows); }
    public function get_var($query) {
        if (str_starts_with($query[0],'SELECT option_value FROM fixture_options')) {
            $value=get_option($query[1][0],false);
            return $value===false?null:serialize($value);
        }
        throw new RuntimeException('Unexpected station get_var');
    }
    public function query($query) {
        if (!str_starts_with($query[0],'INSERT INTO fixture_surfside_kids_station_credentials')) throw new RuntimeException('Unexpected station write');
        if ($this->fail_migration) return false;
        $id=$query[1][0];
        if (str_contains($query[0],'UPDATE station_id=station_id') && isset($this->credentials[$id])) return 0;
        $this->credentials[$id]=array('digest'=>$query[1][1] ?? null,'generation'=>$query[1][2] ?? null);
        return 1;
    }
    public $last_error='';
    public $reads=0;
    public $rows=array();
    public function prepare($sql,...$args) { return array($sql,$args); }
    public function get_row($query,$mode) {
        $this->reads++;
        if (str_contains($query[0],'FROM fixture_surfside_kids_station_credentials')) return $this->credentials[$query[1][0]] ?? null;
        return $this->rows[$query[1][0]] ?? null;
    }
}
class KidsStationRequest extends KidsHeartbeatRequest {
    public function get_route() { return SURFSIDE_KIDS_STATION_QR_ROUTE; }
}
$wpdb=new KidsStationFixture();
$wpdb->rows=array(
    1=>array('id'=>1,'slug'=>'test-one','name'=>'Station One','location'=>'Lobby','enabled'=>1,'mode'=>'qr_only','printer_id'=>1),
    2=>array('id'=>2,'slug'=>'test-two','name'=>'Station Two','location'=>'Nursery','enabled'=>1,'mode'=>'interactive','printer_id'=>2));
$secret=str_repeat('a',64); $second=str_repeat('b',64); $replacement=str_repeat('c',64);
$role='kids-volunteer'; $logged_in=true; $ssl=true;
expect(surfside_kids_station_pair(1,$secret),'station_denied','volunteer cannot pair station');
expect($wpdb->reads,0,'denied pairing never reads station');
$role='kids-manager';
$_POST=array('station_id'=>'1','station_secret'=>$secret,'surfside_kids_station_nonce'=>'invalid');
try {
    surfside_kids_handle_station_credential('station_pair');
    throw new LogicException('Invalid nonce accepted');
} catch (RuntimeException $e) { expect($e->getMessage(),'403','station pairing nonce required'); }
expect(surfside_kids_station_pair(99,$secret),'station_invalid','unregistered station denied');
expect(surfside_kids_station_pair(1,'invalid'),'station_invalid','malformed secret denied');
expect(surfside_kids_station_pair(1,$secret),'station_paired','manager pairs station');
expect(surfside_kids_station_pair(2,$second),'station_paired','independent second station');
$credential=surfside_kids_station_credential(1);
expect($credential['digest'],hash('sha256',$secret),'only credential digest stored');
expect(str_contains(json_encode($credential),$secret),false,'no plaintext station secret stored');
expect(surfside_kids_station_pair(1,$secret),'station_fresh','same secret replacement rejected');
$now=1800000000;
$scan=surfside_kids_station_scan_token(1,$credential['generation'],$now);
expect(surfside_kids_station_scan_token(1,$credential['generation'],$now+29),$scan,'same thirty-second slot stable');
expect(surfside_kids_station_scan_token(1,$credential['generation'],$now+30)!==$scan,true,'next slot rotates token');
expect(surfside_kids_station_scan_validate($scan,$now)['id'],1,'valid station token');
expect(surfside_kids_web_referrer_policy($scan),'no-referrer','signed QR URL never sends referrer');
expect(surfside_kids_web_referrer_policy('1'),'same-origin','clean form URL preserves same-origin POST Origin');
expect(surfside_kids_web_referrer_policy(array('1')),'no-referrer','malformed query retains strict referrer policy');
$form_url=surfside_kids_web_fresh_form_url();
expect(preg_match('/^https:\/\/surfsidefellowship\.org\/\?surfside_kids_checkin=1&view=[0-9a-f]{32}$/D',$form_url),1,'clean independent cache-busting form URL');
expect(surfside_kids_web_fresh_form_url()!==$form_url,true,'fresh URL per scan');
$web_session=surfside_kids_web_issue($scan,$now);
expect(is_string($web_session),true,'valid scan issues browser session');
expect((int)surfside_kids_web_context($web_session,$now+120)['station']['id'],1,'browser station survives QR rotation');
expect(surfside_kids_web_context($web_session,$now+899)['expires_at'],$now+900,'browser session lifetime');
expect(surfside_kids_web_context($web_session,$now+900),null,'browser session expires');
expect(surfside_kids_web_issue($scan,$now+60),null,'expired scan cannot issue browser session');
expect(surfside_kids_web_context(substr($web_session,0,-1).(substr($web_session,-1)==='a'?'b':'a'),$now),null,'tampered browser session denied');
expect(surfside_kids_station_scan_validate($scan,$now+59)['id'],1,'bounded previous-slot grace');
expect(is_wp_error(surfside_kids_station_scan_validate($scan,$now+60)),true,'expired token rejected');
expect(is_wp_error(surfside_kids_station_scan_validate($scan,$now-1)),true,'future token rejected');
expect(is_wp_error(surfside_kids_station_scan_validate(str_replace('v1.1.','v1.2.',$scan),$now)),true,'station substitution rejected');
expect(is_wp_error(surfside_kids_station_scan_validate(substr($scan,0,-1).(substr($scan,-1)==='a'?'b':'a'),$now)),true,'tampered signature rejected');
$logged_in=false; $role='disabled';
$req=new KidsStationRequest('Bearer 1.'.$secret);
expect(surfside_kids_station_qr_permission($req),true,'station needs no staff login');
$reply=surfside_kids_station_qr($req);
expect($reply['station_id'],'1','station credential scope');
expect($reply['completion_enabled'],false,'completion unavailable');
expect(surfside_kids_station_scan_validate($reply['scan_token'])['id'],1,'issued token validates');
expect(isset($reply['digest']) || isset($reply['generation']) || isset($reply['printer_id']),false,'no credential or printer metadata exposed');
expect(is_wp_error(surfside_kids_station_qr(new KidsStationRequest('Bearer 2.'.$secret))),true,'secret cannot authorize another station');
expect(is_wp_error(surfside_kids_station_qr(new KidsStationRequest('Bearer '.$secret))),true,'printer token format not accepted');
expect(is_wp_error(surfside_kids_station_qr(new KidsStationRequest('Bearer 1.'.$secret,'{"protocol_version":2}'))),true,'strict protocol version');
$wpdb->rows[1]['enabled']=0;
expect(is_wp_error(surfside_kids_station_qr($req)),true,'disabled station cannot issue QR');
expect(is_wp_error(surfside_kids_station_scan_validate($scan,$now)),true,'disabled station cannot validate QR');
expect(surfside_kids_web_context($web_session,$now),null,'disabled station invalidates browser session');
$wpdb->rows[1]['enabled']=1;
$ssl=false;
expect(is_wp_error(surfside_kids_station_qr($req)),true,'HTTPS required to issue');
expect(is_wp_error(surfside_kids_station_scan_validate($scan,$now)),true,'HTTPS required to validate');
$ssl=true;
$logged_in=true; $role='kids-manager';
expect(surfside_kids_station_pair(1,$replacement),'station_paired','replacement succeeds');
expect(is_wp_error(surfside_kids_station_qr($req)),true,'old station credential revoked by replacement');
expect(is_wp_error(surfside_kids_station_scan_validate($scan,$now)),true,'replacement invalidates earlier code');
expect(surfside_kids_web_context($web_session,$now),null,'station credential replacement invalidates browser session');
expect(surfside_kids_station_qr_permission(new KidsStationRequest('Bearer 2.'.$second)),true,'second station unaffected');
expect(surfside_kids_station_revoke(1),'station_revoked','revoke station pairing');
expect(is_wp_error(surfside_kids_station_qr(new KidsStationRequest('Bearer 1.'.$replacement))),true,'revoked station cannot issue');
surfside_kids_register_station_routes();
expect($routes['surfside/v1/kids-station/qr']['methods'],'POST','station endpoint POST only');
expect($routes['surfside/v1/kids-station/qr']['permission_callback'],'surfside_kids_station_qr_permission','station endpoint authenticated');
$response=surfside_kids_station_no_cache(new KidsHeartbeatResponse(),null,new KidsStationRequest());
expect($response->headers['Cache-Control'],'private, no-store, max-age=0','station QR never cached');
expect($response->headers['Vary'],'Authorization','credential-specific response');
echo "Station pairing and rotating scan token checks passed.\n";


// Persistent browser pairing is separate from the manually entered station secret.
function home_url($path='/') { return ($GLOBALS['fixture_home_origin'] ?? 'https://example.test').$path; }
class KidsStationBrowserRequest extends KidsStationRequest {
    public $origin='https://example.test';
    public function get_header($name) { return $name==='origin'?$this->origin:parent::get_header($name); }
}
$wpdb->printer_rows[1]=array('id'=>1,'slug'=>'kids-printer-1','profile'=>'ql820nwbc-dk1234','enabled'=>1);
$role='kids-manager'; $logged_in=true; $ssl=true;
expect(surfside_kids_station_pair(1,$secret),'station_paired','restore first station for browser tests');
$req=new KidsStationBrowserRequest('Bearer 1.'.$secret);
expect(surfside_kids_browser_pair_permission($req),true,'same-origin browser pairing allowed');
$req->origin='https://other.test';
expect(is_wp_error(surfside_kids_browser_pair_permission($req)),true,'cross-origin pairing denied');
$req->origin='';
expect(is_wp_error(surfside_kids_browser_pair_permission($req)),true,'missing Origin denied');
$req->origin='https://example.test';
$context=surfside_kids_station_authenticate($req);
$browser=surfside_kids_browser_issue($context);
expect(preg_match('/\A1\.[0-9a-f]{64}\z/',$browser),1,'opaque station-scoped browser token');
expect($browser==='1.'.$secret,false,'browser token differs from original secret');
$record=get_option(surfside_kids_browser_credential_key(1),false);
expect($record['digest'],hash('sha256',substr($browser,2)),'only browser digest stored');
expect(str_contains(json_encode($record),substr($browser,2)),false,'no raw browser token stored');
expect(surfside_kids_browser_context($browser)['station']['id'],1,'saved browser can resume station');
$wpdb->last_error='temporary database failure';
expect(surfside_kids_browser_context($browser)->data['status'],503,'database failure does not reject saved pairing');
$wpdb->last_error='';
expect(surfside_kids_browser_context($browser)['station']['id'],1,'saved browser recovers after database failure');
expect(is_wp_error(surfside_kids_browser_context('1.'.$secret)),true,'manual secret cannot authenticate browser');
expect(is_wp_error(surfside_kids_browser_context('2.'.substr($browser,2))),true,'browser token cannot switch stations');
$_COOKIE[SURFSIDE_KIDS_BROWSER_COOKIE]=$browser;
expect(surfside_kids_browser_qr_permission($req),true,'cookie alone authorizes station QR');
$req->origin='https://other.test';
expect(is_wp_error(surfside_kids_browser_qr_permission($req)),true,'cross-origin cookie request rejected');
$req->origin='https://example.test';
$wpdb->rows[1]['enabled']=0;
expect(is_wp_error(surfside_kids_browser_context($browser)),true,'disabled station denies saved browser');
$wpdb->rows[1]['enabled']=1;
$next=surfside_kids_browser_issue($context);
expect($next!==$browser,true,'new pairing generates new browser token');
expect(is_wp_error(surfside_kids_browser_context($browser)),true,'new pairing supersedes old browser');
expect(surfside_kids_browser_context($next)['station']['id'],1,'new browser works');
$fixture_home_origin='https://surfsidefellowship.org';
$_COOKIE[SURFSIDE_KIDS_BROWSER_COOKIE]=$next;
$proof=surfside_kids_kiosk_proof($next);
expect(surfside_kids_kiosk_issue($next,$proof),null,'QR-only station cannot start kiosk');
$wpdb->rows[1]['mode']='interactive';
expect(surfside_kids_kiosk_issue($next,'bad'),null,'kiosk start requires paired form proof');
expect(surfside_kids_kiosk_issue($browser,surfside_kids_kiosk_proof($browser)),null,'superseded pairing cannot start kiosk');
$kiosk_now=time();
$kiosk=surfside_kids_kiosk_issue($next,$proof,$kiosk_now);
expect(is_string($kiosk),true,'paired interactive station issues kiosk token');
expect(str_starts_with($kiosk,'v2.'),true,'separate kiosk token version');
expect((int)surfside_kids_web_context($kiosk,$kiosk_now)['station']['id'],1,'kiosk bound to paired station');
expect(surfside_kids_web_context($kiosk,$kiosk_now+900),null,'kiosk hard expiration enforced');
unset($_COOKIE[SURFSIDE_KIDS_BROWSER_COOKIE]);
expect(surfside_kids_web_context($kiosk,$kiosk_now),null,'kiosk cannot transfer to unpaired browser');
$_COOKIE[SURFSIDE_KIDS_BROWSER_COOKIE]=$next;
$new_kiosk=surfside_kids_kiosk_issue($next,$proof,$kiosk_now);
expect(surfside_kids_web_context($kiosk,$kiosk_now),null,'new family invalidates previous kiosk token');
expect(is_array(surfside_kids_web_context($new_kiosk,$kiosk_now)),true,'new kiosk session valid');
$wpdb->rows[1]['mode']='qr_only';
expect(surfside_kids_web_context($new_kiosk,$kiosk_now),null,'mode change disables kiosk');
$wpdb->rows[1]['mode']='interactive';
surfside_kids_kiosk_forget($next,$new_kiosk);
expect(surfside_kids_web_context($new_kiosk,$kiosk_now),null,'reset invalidates kiosk session');
expect(is_array(surfside_kids_browser_context($next)),true,'reset preserves station pairing');
$wpdb->rows[1]['mode']='qr_only';
unset($fixture_home_origin);
$_COOKIE[SURFSIDE_KIDS_BROWSER_COOKIE]=$browser;
expect(surfside_kids_station_pair(1,$replacement),'station_paired','station administrator rotates secret');
expect(is_wp_error(surfside_kids_browser_context($next)),true,'secret rotation invalidates persistent browser');
expect(surfside_kids_browser_issue($context),null,'stale pairing context cannot issue a new browser credential');
$context=surfside_kids_station_authenticate(new KidsStationBrowserRequest('Bearer 1.'.$replacement));
$next=surfside_kids_browser_issue($context);
expect(surfside_kids_station_revoke(1),'station_revoked','station administrator revokes pairing');
expect(is_wp_error(surfside_kids_browser_context($next)),true,'revocation invalidates persistent browser');
unset($_COOKIE[SURFSIDE_KIDS_BROWSER_COOKIE]);
expect(is_wp_error(surfside_kids_browser_qr_permission($req)),true,'missing browser cookie denied');
surfside_kids_register_browser_routes();
expect($routes['surfside/v1/kids-station/browser-pair']['methods'],'POST','browser pairing is POST-only');
expect($routes['surfside/v1/kids-station/browser-qr']['permission_callback'],'surfside_kids_browser_qr_permission','browser QR authenticated');
echo "Persistent station browser pairing checks passed.\n";


// Upgrade from legacy options storage preserves the browser's existing generation.
$wpdb=new KidsStationFixture();
$wpdb->rows=array(1=>array('id'=>1,'slug'=>'test-one','name'=>'Station One','location'=>'Lobby','enabled'=>1,'mode'=>'qr_only','printer_id'=>1),
    2=>array('id'=>2,'slug'=>'test-two','name'=>'Station Two','location'=>'Nursery','enabled'=>1,'mode'=>'interactive','printer_id'=>2));
$legacy=array('digest'=>hash('sha256',$secret),'generation'=>str_repeat('9',32));
update_option(surfside_kids_station_credential_key(1),$legacy,false);
delete_option(surfside_kids_station_credential_key(2));
$old_browser_token=str_repeat('8',64);
update_option(surfside_kids_browser_credential_key(1),array('digest'=>hash('sha256',$old_browser_token),'generation'=>$legacy['generation']),false);
$failure=null;
$wpdb->fail_migration=true;
expect(surfside_kids_migrate_station_credentials($failure),false,'failed credential copy gates upgrade');
expect($failure,'migration:station_credentials','credential migration diagnostic');
expect(get_option(surfside_kids_station_credential_key(1),false),$legacy,'legacy pairing not lost after failed migration');
$wpdb->fail_migration=false;
expect(surfside_kids_migrate_station_credentials($failure),true,'legacy credential copied successfully');
expect(surfside_kids_station_credential(1),$legacy,'same generation and digest preserved');
expect(surfside_kids_station_credential(2),null,'unpaired station remains unpaired');
expect(surfside_kids_browser_context('1.'.$old_browser_token)['station']['id'],1,'existing browser pairing still works');
expect(surfside_kids_station_revoke(1),'station_revoked','canonical revocation writes tombstone');
expect(surfside_kids_migrate_station_credentials($failure),true,'retry does not restore legacy secret');
expect(surfside_kids_station_credential(1),null,'revoked credential cannot be resurrected');
expect(is_wp_error(surfside_kids_browser_context('1.'.$old_browser_token)),true,'revoked browser denied after retry');
echo "Legacy station credential migration checks passed.\n";



// Station-authorized completion uses current DB configuration rather than cached options.
class KidsCompletionFixture extends KidsAttendanceFixture {
    public $options='fixture_options';
    public $station_credentials=array();
    public $station_rows=array();
    public $printer_rows=array();
    public $station_reads=0;
    public $expire_before_commit=false;
    public function query($query) {
        if (is_array($query) && str_starts_with($query[0],'UPDATE fixture_surfside_kids_print_jobs SET state=')) {
            $args=$query[1];
            if ($this->snapshot===null || $args[6]!==$this->marker) return 0;
            foreach ($this->rows['fixture_surfside_kids_print_jobs'] as &$job) {
                if ($job['job_id']===$args[1] && $job['state']==='claimed' && $job['claim_id']===$args[2] && $job['claim_generation']===$args[3] && $job['active_printer_id']===$args[4] && $job['label_count']===$args[5]) {
                    $job['state']='sending'; $job['reason']='live_send_granted'; $job['updated_at']=$args[0]; return 1;
                }
            }
            return 0;
        }
        if (is_array($query) && str_starts_with($query[0],'INSERT INTO fixture_surfside_kids_station_credentials')) {
            $id=$query[1][0];
            $this->station_credentials[$id]=array('digest'=>$query[1][1] ?? null,'generation'=>$query[1][2] ?? null);
            return 1;
        }
        return parent::query($query);
    }
    public function get_results($query,$mode) {
        if (is_array($query) && str_contains($query[0],"i.state='auto_pending'")) {
            $args=$query[1];
            $jobs=array_column($this->rows['fixture_surfside_kids_print_jobs'] ?? array(),null,'job_id');
            $sessions=array_column($this->rows['fixture_surfside_kids_sessions'] ?? array(),null,'id');
            $found=array_filter($this->rows['fixture_surfside_kids_print_intents'] ?? array(),static function($i) use($args,$jobs,$sessions) {
                $s=$sessions[$i['session_id']] ?? null;
                return $i['state']==='auto_pending' && !isset($jobs[$i['id']]) &&
                    $i['printer_slug']===$args[0] && $i['profile']===$args[1] &&
                    $i['label_count']>=1 && $i['label_count']<=9 &&
                    $i['created_at']>=$args[2] && $i['created_at']<=$args[3] &&
                    $s && $s['state']!=='closed' && $s['closes_at']>=gmdate('Y-m-d H:i:s');
            });
            usort($found,static function($a,$b){ return array($a['created_at'],$a['id']) <=> array($b['created_at'],$b['id']); });
            return array_map(static function($i){return array('id'=>$i['id']);},array_slice($found,0,10));
        }
        if ($query==='SELECT id FROM fixture_surfside_kids_groups ORDER BY id LIMIT 101 FOR UPDATE') return array(array('id'=>1),array('id'=>3));
        if (is_array($query) && str_contains($query[0],'FROM fixture_surfside_kids_printers WHERE slug IN')) return array_values($this->printer_rows);
        return parent::get_results($query,$mode);
    }
    public function update($table,$data,$where,$formats=null,$where_formats=null) {
        if ($table!=='fixture_surfside_kids_print_jobs') return parent::update($table,$data,$where);
        foreach ($this->rows[$table] ?? array() as $i=>$row) {
            if (!surfside_kids_family_values_match($row,$where)) continue;
            $this->rows[$table][$i]=array_replace($row,$data); return 1;
        }
        return 0;
    }
    public function get_row($query,$mode) {
        if (str_contains($query[0],'FROM fixture_surfside_kids_print_intents WHERE id=')) {
            foreach ($this->rows['fixture_surfside_kids_print_intents'] ?? array() as $intent)
                if ($intent['id']===$query[1][0]) return $intent;
            return null;
        }
        if (str_contains($query[0],'FROM fixture_surfside_kids_print_jobs WHERE')) {
            foreach ($this->rows['fixture_surfside_kids_print_jobs'] ?? array() as $job) {
                $key=str_contains($query[0],'WHERE claim_id')?'claim_id':(str_contains($query[0],'WHERE printer_slug')?'printer_slug':'job_id');
                if ($job[$key]===$query[1][0] && ($key!=='printer_slug' || $job['active_printer_id']!==null)) return $job;
            }
            return null;
        }
        if (str_contains($query[0],'FROM fixture_surfside_kids_station_credentials')) {
            if (str_contains($query[0],'FOR UPDATE')) {
                if ($this->snapshot===null || $this->marker!==$query[1][1]) return null;
                $this->station_reads++;
                if ($this->expire_before_commit && $this->station_reads%2===0) return null;
            }
            return $this->station_credentials[$query[1][0]] ?? null;
        }
        if (str_contains($query[0],'FROM fixture_surfside_kids_stations WHERE')) {
            if (str_contains($query[0],'FOR UPDATE') && ($this->snapshot===null || $this->marker!==$query[1][1])) return null;
            return $this->station_rows[$query[1][0]] ?? null;
        }
        if (str_contains($query[0],'FROM fixture_surfside_kids_printers WHERE')) {
            if ($this->snapshot===null || $this->marker!==$query[1][1]) return null;
            return $this->printer_rows[$query[1][0]] ?? null;
        }
        if (str_contains($query[0],'FROM fixture_surfside_kids_groups WHERE id=')) {
            return $query[1][0]===1?array('name'=>'Nursery'):null;
        }
        if (str_contains($query[0],'FROM fixture_surfside_kids_child_care WHERE child_id=')) {
            foreach ($this->rows['fixture_surfside_kids_child_care'] ?? array() as $care)
                if ($care['child_id']===$query[1][0]) return $care;
            return null;
        }
        return parent::get_row($query,$mode);
    }
    public function get_var($query) {
        if ($query==='SELECT @surfside_kids_registration') return $this->marker;
        if (str_starts_with($query[0],'SELECT COUNT(*) FROM fixture_surfside_kids_attendance')) {
            $count=0;
            foreach ($this->rows['fixture_surfside_kids_attendance'] ?? array() as $row)
                if ($row['session_id']===$query[1][0] && $row['family_id']===$query[1][1] &&
                    (int)$row['station_id']===$query[1][2] && (int)$row['guardian_tag_requested']===1 &&
                    (int)$row['requires_guardian_pickup']===1 && (int)$row['is_test']===1 &&
                    $row['state']==='checked_in') $count++;
            return (string)$count;
        }
        return parent::get_var($query);
    }
}
$wpdb=new KidsCompletionFixture();
$raw=$parent_raw;
for ($n=2;$n<=8;$n++) $raw['children'][]=array_replace($raw['children'][0],array('first_name'=>'Sibling '.$n));
$a=surfside_kids_parent_register($hash_a,$raw);
$b=surfside_kids_parent_register($hash_b,$parent_raw);
$account=surfside_kids_parent_account($hash_a);
$family=$account['family_id']; $guardian=$account['guardian_id'];
$first=$a['children'][0]['id']; $second=$a['children'][1]['id']; $other=$b['children'][0]['id'];
$session=str_repeat('e',32);
$wpdb->rows['fixture_surfside_kids_sessions']=array(array('id'=>$session,'state'=>'scheduled',
    'opens_at'=>gmdate('Y-m-d H:i:s',time()-3600),'closes_at'=>gmdate('Y-m-d H:i:s',time()+3600),'group_ids'=>'[1,3]'));
$wpdb->station_rows[1]=array('id'=>1,'slug'=>'test-one','name'=>'Test station','location'=>'Lobby','enabled'=>1,'mode'=>'qr_only','printer_id'=>1);
$wpdb->printer_rows[1]=array('id'=>1,'slug'=>'kids-printer-1','profile'=>'ql820nwbc-dk1234','enabled'=>1);
$role='kids-manager'; $logged_in=true; $ssl=true;
expect(surfside_kids_station_pair(1,str_repeat('d',64)),'station_paired','configure synthetic completion station');
$key=1;
$claims=array('sub'=>'parent-a','email_verified'=>true);
$one=array(array('child_id'=>$first,'group_id'=>'1'));
$two=array(array('child_id'=>$second,'group_id'=>'3'));
$scan=surfside_kids_station_scan_token(1,$wpdb->station_credentials[$key]['generation'],time());
$body=array('session_id'=>$session,'children'=>$one,'print_guardian_tag'=>true,'scan_token'=>$scan);
$before=$wpdb->rows;
expect(is_wp_error(surfside_kids_parent_checkin_complete($claims,array_diff_key($body,array('scan_token'=>true)))),true,'station token required');
expect(is_wp_error(surfside_kids_parent_checkin_complete($claims,array_replace($body,array('scan_token'=>'invalid')))),true,'malformed scan denied');
expect(is_wp_error(surfside_kids_parent_checkin_complete($claims,array_replace($body,array('scan_token'=>surfside_kids_station_scan_token(1,$wpdb->station_credentials[$key]['generation'],time()-120))))),true,'expired scan denied');
expect(is_wp_error(surfside_kids_parent_checkin_complete(array('sub'=>'not-allowed','email_verified'=>true),$body)),true,'non-preview identity denied');
expect(is_wp_error(surfside_kids_parent_checkin_complete($claims,array_replace($body,array('children'=>array(array('child_id'=>$other,'group_id'=>'1')))))),true,'other household denied');
expect($wpdb->rows,$before,'denied attempts have no writes');
$stored=$wpdb->station_credentials[$key];
$wpdb->station_credentials[$key]['generation']=str_repeat('f',32);
expect(is_wp_error(surfside_kids_parent_checkin_complete($claims,$body)),true,'canonical credential rotation invalidates prior scan');
expect($wpdb->rows,$before,'revoked scan leaves no attendance');
$wpdb->station_credentials[$key]=$stored;
$wpdb->station_reads=0; $wpdb->expire_before_commit=true;
expect(is_wp_error(surfside_kids_parent_checkin_complete($claims,$body)),true,'authorization lost before commit aborts');
expect($wpdb->rows,$before,'late station denial rolls back claim and attendance');
$wpdb->expire_before_commit=false;
$wpdb->fail_table='fixture_surfside_kids_attendance';
expect(is_wp_error(surfside_kids_parent_checkin_complete($claims,$body)),true,'failed attendance insert rolls back');
expect($wpdb->rows,$before,'failed completion leaves no claim');
$wpdb->fail_table='fixture_surfside_kids_print_intents';
expect(is_wp_error(surfside_kids_parent_checkin_complete($claims,$body)),true,'failed print intent rolls back attendance');
expect($wpdb->rows,$before,'outbox write failure rolls back entire batch');
$wpdb->fail_table='';
$receipt=surfside_kids_parent_checkin_complete($claims,$body);
expect($receipt['status'],'checked_in','authorized scan completes synthetic attendance');
expect($receipt['test_only'],true,'receipt explicit test mode');
expect($receipt['station_id'],'1','receipt station scoped');
expect($receipt['new_count'],1,'new attendance count');
expect(isset($receipt['security_code']),false,'no claim credential returned yet');
expect($receipt['printing_enabled'],false,'no printer dispatch');
$row=$wpdb->rows['fixture_surfside_kids_attendance'][0];
expect($row['station_id'],1,'record original station');
expect($row['guardian_tag_requested'],1,'store tag request for pickup ministry');
$intent=$wpdb->rows['fixture_surfside_kids_print_intents'][0];
expect($intent['printer_id'],1,'snapshot station printer assignment');
expect($intent['printer_slug'],'kids-printer-1','logical printer snapshot');
expect($intent['profile'],'ql820nwbc-dk1234','printer profile snapshot');
expect(json_decode($intent['child_ids'],true),array($first),'only new label-required child');
expect($intent['label_count'],2,'one child plus one guardian');
expect($intent['guardian_tag'],1,'single guardian tag');
expect($intent['state'],'auto_pending','new intent automatically eligible but not yet dispatched');
expect(isset($intent['security_code']),false,'no claim secret copied into outbox');
$wpdb->rows['fixture_surfside_kids_sessions'][0]['name']='Development Test Service';
$wpdb->rows['fixture_surfside_kids_sessions'][0]['starts_at']='2026-12-07 15:00:00';
$payload=surfside_kids_resolve_test_label_payload($intent);
expect(is_array($payload),true,'automatic intent resolves test payload');
expect($payload['test_only'],true,'test-only label payload');
expect($payload['security_code'],$wpdb->rows['fixture_surfside_kids_session_claims'][0]['security_code'],'original family code retained');
expect(count($payload['children']),1,'one child resolved');
expect($payload['children'][0]['group'],'Nursery','attendance group used');
expect($payload['guardian_qr'],'SURFSIDE-TEST-NOT-VALID','inert QR until pickup contract');
expect(array_keys($payload['children'][0]),array('name','group','allergy','birthday','pickup_alert'),'minimal child label data');
expect(surfside_kids_resolve_test_label_payload(array_replace($intent,array('label_count'=>3))),null,'mismatched count rejected');
expect(surfside_kids_resolve_test_label_payload(array_replace($intent,array('child_ids'=>json_encode(array($other))))),null,'cross-family payload denied');
expect(surfside_kids_resolve_test_label_payload(array_replace($intent,array('state'=>'needs_printer'))),null,'unroutable intent rejected');
expect(surfside_kids_label_birthday('2022-01-03',new DateTimeImmutable('2026-12-29')),true,'birthday window spans year boundary');
expect(surfside_kids_label_birthday('2022-01-06',new DateTimeImmutable('2026-12-29')),false,'outside birthday window');
expect(surfside_kids_label_allergy(null,''),array('status'=>'unknown','text'=>''),'unknown allergy distinct from none');
expect(surfside_kids_label_allergy('reported','Peanuts'),array('status'=>'reported','text'=>'Peanuts'),'preserve allergy warning');
expect(surfside_kids_label_allergy('reported',''),null,'empty reported allergy rejected');

$before=$wpdb->rows;
$receipt=surfside_kids_parent_checkin_complete($claims,array_replace($body,array('print_guardian_tag'=>false)));
expect($receipt['new_count'],0,'repeat scan idempotent');
expect($wpdb->rows,$before,'repeat scan never changes original record or tag choice');
$receipt=surfside_kids_parent_checkin_complete($claims,array_replace($body,array('children'=>$two)));
expect($receipt['new_count'],1,'separate sibling recorded');
expect($wpdb->rows['fixture_surfside_kids_attendance'][1]['guardian_tag_requested'],0,'youth tag suppressed');
expect(count($wpdb->rows['fixture_surfside_kids_session_claims']),1,'one family claim shared');
expect(isset($wpdb->rows['fixture_surfside_kids_print_jobs']),false,'no dispatchable print job generated');
// Treat the earlier request as a historical held record for the existing manual-release regression.
$wpdb->rows['fixture_surfside_kids_print_intents'][0]['state']='held';
$family_intent=$wpdb->rows['fixture_surfside_kids_print_intents'][0];
$family_job_id=$family_intent['id'];
$family_token=str_repeat('c',64); $family_generation=str_repeat('d',32);
$prior_credential=get_option(SURFSIDE_KIDS_PRINT_CREDENTIAL,false);
$prior_heartbeat=get_option(SURFSIDE_KIDS_PRINT_HEARTBEAT,false);
$prior_health=get_option(SURFSIDE_KIDS_PRINT_HEALTH,false);
$options[SURFSIDE_KIDS_PRINT_CREDENTIAL]=array('generation'=>$family_generation,'digest'=>hash('sha256',$family_token),'printers'=>array('kids-printer-1'));
$options[SURFSIDE_KIDS_PRINT_HEARTBEAT]=array('generation'=>$family_generation,'received_at'=>time());
$options[SURFSIDE_KIDS_PRINT_HEALTH]=array('generation'=>$family_generation,'received_at'=>time(),'printers'=>array('kids-printer-1'=>array('profile'=>'ql820nwbc-dk1234','monitoring'=>'responding','blockers'=>array())));
expect(surfside_kids_queue_family_test($family_job_id),'denied','non-admin cannot authorize personalized print');
$role='admin';
expect(surfside_kids_queue_family_test($family_job_id),'print_family_queued','admin explicitly authorizes held request');
expect(surfside_kids_queue_family_test($family_job_id),'print_duplicate','release idempotent');
$family_claim=array('protocol_version'=>1,'printer_id'=>'kids-printer-1','claim_id'=>str_repeat('e',32));
$family_request=new KidsHeartbeatRequest('Bearer '.$family_token,json_encode($family_claim));
expect(surfside_kids_live_claim_receive($family_request)['job'],null,'old synthetic worker cannot claim family job');
expect(surfside_kids_family_claim_receive($family_request)['job']['kind'],'family_test','family worker claims personalized job');
$family_start=array_merge($family_claim,array('job_id'=>$family_job_id));
$family_payload_request=new KidsHeartbeatRequest('Bearer '.$family_token,json_encode($family_start));
expect(is_wp_error(surfside_kids_family_payload_receive(new KidsHeartbeatRequest('Bearer '.str_repeat('f',64),json_encode($family_start)))),true,'invalid credential cannot access payload');
$family_payload=surfside_kids_family_payload_receive($family_payload_request);
expect(is_array($family_payload),true,'owned claim obtains personalized payload');
expect(hash('sha256',$family_payload['payload_json']),$family_payload['payload_sha256'],'payload hash binds exact bytes');
$family_start['payload_sha256']=str_repeat('0',64);
expect(is_wp_error(surfside_kids_family_start_receive(new KidsHeartbeatRequest('Bearer '.$family_token,json_encode($family_start)))),true,'wrong payload hash denies grant');
$family_start['payload_sha256']=$family_payload['payload_sha256'];
$family_start_request=new KidsHeartbeatRequest('Bearer '.$family_token,json_encode($family_start));
expect(surfside_kids_family_start_receive($family_start_request)['send_granted'],true,'exact payload gets one-time grant');
expect(surfside_kids_family_start_receive($family_start_request)['send_granted'],false,'replay cannot grant');
expect(is_wp_error(surfside_kids_family_payload_receive($family_payload_request)),true,'payload denied after grant');
$family_evidence=array('printer_uuid'=>'urn:uuid:11111111-1111-1111-1111-111111111111',
    'ipp_job_id'=>1,'ipp_job_uuid'=>'urn:uuid:22222222-2222-2222-2222-222222222222',
    'ipp_job_name'=>'surfside-'.$family_claim['claim_id'],'job_state'=>'completed',
    'job_state_reasons'=>'job-completed-successfully','impressions_completed'=>2);
$family_result=array_merge($family_claim,array('job_id'=>$family_job_id,'outcome'=>'completed','evidence'=>$family_evidence));
expect(surfside_kids_family_result_receive(new KidsHeartbeatRequest('Bearer '.$family_token,json_encode($family_result)))['job']['state'],'completed','exact personalized count completes');
$auto_snapshot=$wpdb->rows;
$auto_session_a=str_repeat('7',32); $auto_session_b=str_repeat('8',32);
$auto_session_template=$wpdb->rows['fixture_surfside_kids_sessions'][0];
$wpdb->rows['fixture_surfside_kids_sessions'][]=array_replace($auto_session_template,array('id'=>$auto_session_a));
$wpdb->rows['fixture_surfside_kids_sessions'][]=array_replace($auto_session_template,array('id'=>$auto_session_b));
$all_label_children=array_map(static function($child){return array('child_id'=>$child['id'],'group_id'=>'1');},$a['children']);
foreach (array($auto_session_a=>3,$auto_session_b=>8) as $sid=>$child_count) {
    $auto_receipt=surfside_kids_parent_checkin_complete($claims,array_replace($body,array('session_id'=>$sid,'children'=>array_slice($all_label_children,0,$child_count))));
    expect($auto_receipt['new_count'],$child_count,'fresh attendance commits before worker polls');
}
expect($wpdb->rows['fixture_surfside_kids_print_intents'][1]['label_count'],4,'three children plus guardian');
expect($wpdb->rows['fixture_surfside_kids_print_intents'][2]['label_count'],9,'eight children plus guardian');
expect($wpdb->rows['fixture_surfside_kids_print_intents'][1]['state'],'auto_pending','four labels eligible automatically');
expect($wpdb->rows['fixture_surfside_kids_print_intents'][2]['state'],'auto_pending','nine labels eligible automatically');
expect(surfside_kids_live_count_supported(4),false,'synthetic limit unchanged');
expect(surfside_kids_live_count_supported(9,'family_test'),true,'maximum family count supported');
expect(surfside_kids_live_count_supported(10,'family_test'),false,'oversized family batch denied');
$auto_intents=&$wpdb->rows['fixture_surfside_kids_print_intents'];
$auto_intents[1]['created_at']=gmdate('Y-m-d H:i:s',time()-2);
$auto_id_a=$auto_intents[1]['id']; $auto_id_b=$auto_intents[2]['id'];
expect(count($wpdb->rows['fixture_surfside_kids_print_jobs']),1,'pending families do not compete for active slot during check-in');
$auto_claim=array_replace($family_claim,array('claim_id'=>str_repeat('6',32)));
$auto_request=new KidsHeartbeatRequest('Bearer '.$family_token,json_encode($auto_claim));
$options[SURFSIDE_KIDS_PRINT_HEALTH]['printers']['kids-printer-1']['blockers']=array('cover_open');
expect(surfside_kids_family_claim_receive($auto_request)['job'],null,'blocked printer leaves requests pending');
$options[SURFSIDE_KIDS_PRINT_HEALTH]['printers']['kids-printer-1']['blockers']=array();
// A historical held request and an expired automatic request cannot be auto-promoted.
$auto_intents[1]['state']='held';
$auto_intents[2]['created_at']=gmdate('Y-m-d H:i:s',time()-601);
expect(surfside_kids_family_claim_receive($auto_request)['job'],null,'held and expired requests remain untouched');
$auto_intents[1]['state']='auto_pending';
$auto_intents[2]['created_at']=gmdate('Y-m-d H:i:s');
expect(surfside_kids_live_claim_receive($auto_request)['job'],null,'synthetic worker cannot promote pending family');
$auto_job=surfside_kids_family_claim_receive($auto_request)['job'];
expect($auto_job['job_id'],$auto_id_a,'oldest fresh family promoted without admin action');
expect($auto_job['label_count'],4,'claim preserves four labels');
expect(surfside_kids_family_claim_receive($auto_request)['job']['job_id'],$auto_id_a,'claim replay retains same job');
expect(count($wpdb->rows['fixture_surfside_kids_print_jobs']),2,'second request waits while first claimed');
$auto_body=array_merge($auto_claim,array('job_id'=>$auto_id_a));
$auto_payload=surfside_kids_family_payload_receive(new KidsHeartbeatRequest('Bearer '.$family_token,json_encode($auto_body)));
expect(count(json_decode($auto_payload['payload_json'],true)['children']),3,'three personalized child labels resolved');
$auto_body['payload_sha256']=$auto_payload['payload_sha256'];
expect(surfside_kids_family_start_receive(new KidsHeartbeatRequest('Bearer '.$family_token,json_encode($auto_body)))['send_granted'],true,'automatic job uses existing grant');
$auto_evidence=array_replace($family_evidence,array('ipp_job_name'=>'surfside-'.$auto_claim['claim_id'],'impressions_completed'=>4));
$auto_result=array_merge($auto_claim,array('job_id'=>$auto_id_a,'outcome'=>'completed','evidence'=>$auto_evidence));
expect(surfside_kids_family_result_receive(new KidsHeartbeatRequest('Bearer '.$family_token,json_encode($auto_result)))['job']['state'],'completed','automatic job completes');
$auto_claim['claim_id']=str_repeat('5',32);
$nine_job=surfside_kids_family_claim_receive(new KidsHeartbeatRequest('Bearer '.$family_token,json_encode($auto_claim)))['job'];
expect($nine_job['job_id'],$auto_id_b,'next family promoted when printer slot released');
expect($nine_job['label_count'],9,'claim preserves nine labels');
$nine_body=array_merge($auto_claim,array('job_id'=>$auto_id_b));
$nine_payload=surfside_kids_family_payload_receive(new KidsHeartbeatRequest('Bearer '.$family_token,json_encode($nine_body)));
expect(count(json_decode($nine_payload['payload_json'],true)['children']),8,'eight personalized child labels resolved');
$nine_body['payload_sha256']=$nine_payload['payload_sha256'];
expect(surfside_kids_family_start_receive(new KidsHeartbeatRequest('Bearer '.$family_token,json_encode($nine_body)))['send_granted'],true,'nine-label grant');
$nine_evidence=array_replace($family_evidence,array('ipp_job_name'=>'surfside-'.$auto_claim['claim_id'],'impressions_completed'=>8));
$nine_result=array_merge($auto_claim,array('job_id'=>$auto_id_b,'outcome'=>'completed','evidence'=>$nine_evidence));
expect(is_wp_error(surfside_kids_family_result_receive(new KidsHeartbeatRequest('Bearer '.$family_token,json_encode($nine_result)))),true,'partial batch cannot complete');
$nine_result['evidence']['impressions_completed']=9;
expect(surfside_kids_family_result_receive(new KidsHeartbeatRequest('Bearer '.$family_token,json_encode($nine_result)))['job']['state'],'completed','nine exact impressions complete');
unset($auto_intents);
$wpdb->rows=$auto_snapshot;

$options[SURFSIDE_KIDS_PRINT_CREDENTIAL]=$prior_credential;
$options[SURFSIDE_KIDS_PRINT_HEARTBEAT]=$prior_heartbeat;
$options[SURFSIDE_KIDS_PRINT_HEALTH]=$prior_health;
$role='kids-manager';

expect(count($wpdb->rows['fixture_surfside_kids_print_intents']),1,'youth-only completion produces no print intent');
$wpdb->station_rows[1]['printer_id']=null;
$next_session=str_repeat('f',32);
$wpdb->rows['fixture_surfside_kids_sessions'][]=array_replace($wpdb->rows['fixture_surfside_kids_sessions'][0],array('id'=>$next_session));
$unassigned=surfside_kids_parent_checkin_complete($claims,array_replace($body,array('session_id'=>$next_session,'children'=>array_merge($one,$two))));
expect($unassigned['new_count'],2,'unassigned printer does not prevent attendance');
$intent=$wpdb->rows['fixture_surfside_kids_print_intents'][1];
expect($intent['printer_id'],null,'no implicit fallback printer');
expect($intent['state'],'needs_printer','missing printer needs review');
expect($intent['label_count'],2,'mixed youth and pickup batch excludes youth label');
$wpdb->station_rows[1]['printer_id']=1;
$wpdb->rows['fixture_surfside_kids_safety_events'][]=array('family_id'=>$family,'child_id'=>$first,'subject_id'=>$guardian,
    'kind'=>'restriction','revision'=>1,'state'=>'active','details'=>'[]');
expect(is_wp_error(surfside_kids_parent_checkin_complete($claims,$body)),true,'restriction denies even repeat');
$wpdb->station_rows[1]['enabled']=0;
expect(is_wp_error(surfside_kids_parent_checkin_complete($claims,array_replace($body,array('children'=>$two)))),true,'disabled station denied');
$wpdb->station_rows[1]['enabled']=1;
$wpdb->rows['fixture_surfside_kids_sessions'][0]['state']='closed';
expect(is_wp_error(surfside_kids_parent_checkin_complete($claims,array_replace($body,array('children'=>$two)))),true,'closed session denied');
surfside_kids_register_completion_route();
expect($routes['surfside/v1/kids-family/checkin/complete']['methods'],'POST','completion POST only');
echo "Station-authorized completion checks passed.\n";

// Browser completion exercises the same transaction and outbox without a Firebase actor.
class KidsWebCompletionFixture extends KidsCompletionFixture {
    public function get_results($query,$mode) {
        if (is_array($query) && str_starts_with($query[0],'SELECT g.id,g.phone')) {
            $result=array();
            foreach ($this->rows['fixture_surfside_kids_family_guardians'] ?? array() as $m) {
                if ($m['family_id']!==$query[1][0]) continue;
                foreach ($this->rows['fixture_surfside_kids_guardians'] ?? array() as $g)
                    if ($g['id']===$m['guardian_id'] && $g['last_name']===$query[1][1])
                        $result[]=array('id'=>$g['id'],'phone'=>$g['phone']);
            }
            return $result;
        }
        if (is_array($query) && str_starts_with($query[0],'SELECT c.id') && str_contains($query[0],"e.kind='guardian_checkin'")) {
            $result=array();
            foreach ($this->rows['fixture_surfside_kids_safety_events'] ?? array() as $e)
                if ($e['family_id']===$query[1][0] && $e['subject_id']===$query[1][1] &&
                    $e['kind']==='guardian_checkin' && $e['state']==='granted') $result[]=array('id'=>$e['child_id']);
            return array_slice($result,0,1);
        }
        return parent::get_results($query,$mode);
    }
}
$fixture_home_origin='https://surfsidefellowship.org';
$wpdb=new KidsWebCompletionFixture();
$raw=$parent_raw;
$raw['guardian']['phone']='3215550123';
$a=surfside_kids_parent_register($hash_a,$raw);
$b=surfside_kids_parent_register($hash_b,$raw);
$account=surfside_kids_parent_account($hash_a);
$family=$account['family_id']; $guardian=$account['guardian_id'];
$child=$a['children'][0]['id']; $other=$b['children'][0]['id'];
$session=str_repeat('7',32);
$wpdb->rows['fixture_surfside_kids_sessions']=array(array('id'=>$session,'state'=>'open',
    'opens_at'=>gmdate('Y-m-d H:i:s',time()-3600),'closes_at'=>gmdate('Y-m-d H:i:s',time()+3600),'group_ids'=>'[1,3]'));
$wpdb->station_rows[1]=array('id'=>1,'slug'=>'test-one','name'=>'Test station','location'=>'Lobby','enabled'=>1,'mode'=>'qr_only','printer_id'=>1);
$wpdb->printer_rows[1]=array('id'=>1,'slug'=>'kids-printer-1','profile'=>'ql820nwbc-dk1234','enabled'=>1);
$role='kids-manager'; $logged_in=true; $ssl=true;
expect(surfside_kids_station_pair(1,str_repeat('d',64)),'station_paired','web station paired');
$now=time();
$scan=surfside_kids_station_scan_token(1,$wpdb->station_credentials[1]['generation'],$now);
$cookie=surfside_kids_web_issue($scan,$now);
expect(is_string($cookie),true,'browser station issued');
$one=array(array('child_id'=>$child,'group_id'=>'1'));
$before=$wpdb->rows;
expect(is_wp_error(surfside_kids_record_web_test_attendance($cookie,$session,$one)),true,'no confirmed family denied');
$state=array('family'=>$family,'phone_hash'=>surfside_kids_web_returning_phone_hash('3215550123'),
    'expires'=>$now+900,'confirmed_surname'=>$raw['guardian']['last_name'],'confirmed_guardian'=>$guardian);
set_transient(surfside_kids_web_returning_key($cookie),$state,900);
expect(is_wp_error(surfside_kids_record_web_test_attendance($cookie,$session,array(array('child_id'=>$other,'group_id'=>'1')))),true,'browser cannot record another family');
$wpdb->fail_table='fixture_surfside_kids_print_intents';
expect(is_wp_error(surfside_kids_record_web_test_attendance($cookie,$session,$one)),true,'browser outbox failure aborts');
expect($wpdb->rows,$before,'browser failed print intent rolls back all attendance');
$wpdb->fail_table='';
$wpdb->station_reads=0; $wpdb->expire_before_commit=true;
expect(is_wp_error(surfside_kids_record_web_test_attendance($cookie,$session,$one)),true,'browser station lost before commit');
expect($wpdb->rows,$before,'browser late station failure rolls back');
$wpdb->expire_before_commit=false;
$receipt=surfside_kids_record_web_test_attendance($cookie,$session,$one);
expect(is_wp_error($receipt),false,'browser completes test attendance');
expect($receipt['new_count'],1,'one browser attendance');
expect($wpdb->rows['fixture_surfside_kids_attendance'][0]['actor_firebase_hash'],'','browser has no invented Firebase actor');
expect($wpdb->rows['fixture_surfside_kids_attendance'][0]['guardian_id'],$guardian,'browser records matched guardian');
expect($wpdb->rows['fixture_surfside_kids_print_intents'][0]['state'],'auto_pending','browser requests automatic printing');
expect($wpdb->rows['fixture_surfside_kids_print_intents'][0]['label_count'],2,'child and guardian tags');
$before=$wpdb->rows;
expect(surfside_kids_record_web_test_attendance($cookie,$session,$one)['new_count'],0,'browser replay idempotent');
expect($wpdb->rows,$before,'browser replay does not enqueue twice');
$wpdb->station_credentials[1]['generation']=str_repeat('f',32);
expect(is_wp_error(surfside_kids_record_web_test_attendance($cookie,$session,$one)),true,'rotated station denies browser');
unset($fixture_home_origin);
echo "Browser attendance and automatic print intent checks passed.\n";

// Guest registration creates only new test records, then continues into check-in.
function surfside_tools_public_api_rate_limit($bucket,$limit,$window) { return true; }
class KidsGuestFixture extends KidsWebCompletionFixture {
    public $guest_lock=null;
    public function get_var($query) {
        if (is_array($query) && $query[0]==='SELECT GET_LOCK(%s,%d)') {
            $this->guest_lock=$query[1][0]; return '1';
        }
        if (is_array($query) && $query[0]==='SELECT IS_USED_LOCK(%s)=CONNECTION_ID()')
            return $this->guest_lock===$query[1][0]?'1':'0';
        if (is_array($query) && $query[0]==='SELECT RELEASE_LOCK(%s)') {
            $this->guest_lock=null; return '1';
        }
        return parent::get_var($query);
    }
    public function get_col($query,$index=0) {
        if (is_array($query) && str_starts_with($query[0],'SELECT DISTINCT f.id')) {
            $found=array();
            foreach ($this->rows['fixture_surfside_kids_family_guardians'] ?? array() as $m)
                foreach ($this->rows['fixture_surfside_kids_guardians'] ?? array() as $g)
                    if ($g['id']===$m['guardian_id'] && in_array(surfside_kids_web_phone_normalize($g['phone']),$query[1],true))
                        $found[]=$m['family_id'];
            return array_slice(array_values(array_unique($found)),0,2);
        }
        if (is_array($query) && str_starts_with($query[0],'SELECT child_id FROM fixture_surfside_kids_attendance')) {
            return array_column(array_filter($this->rows['fixture_surfside_kids_attendance'] ?? array(),static function($r)use($query){
                return $r['session_id']===$query[1][0] && $r['family_id']===$query[1][1];
            }),'child_id');
        }
        return parent::get_col($query,$index);
    }
    public function get_results($query,$mode) {
        if ($query==='SELECT id FROM fixture_surfside_kids_groups WHERE enabled=1 ORDER BY id LIMIT 101 FOR UPDATE')
            return array(array('id'=>1),array('id'=>3));
        if (is_string($query) && str_starts_with($query,'SELECT id,name FROM fixture_surfside_kids_groups'))
            return array(array('id'=>1,'name'=>'Nursery'),array('id'=>3,'name'=>'Youth'));
        if (is_array($query) && str_starts_with($query[0],'SELECT id,name,starts_at,opens_at,closes_at'))
            return $this->rows['fixture_surfside_kids_sessions'] ?? array();
        if (is_array($query) && str_starts_with($query[0],'SELECT c.id,c.first_name,c.last_name,c.preferred_name,c.preferred_group_id')) {
            $out=array();
            foreach ($this->rows['fixture_surfside_kids_family_children'] ?? array() as $m)
                if ($m['family_id']===$query[1][0])
                    foreach ($this->rows['fixture_surfside_kids_children'] ?? array() as $c)
                        if ($c['id']===$m['child_id']) $out[]=$c;
            return $out;
        }
        return parent::get_results($query,$mode);
    }
}
$fixture_home_origin='https://surfsidefellowship.org';
$wpdb=new KidsGuestFixture();
$session=str_repeat('6',32);
$wpdb->rows['fixture_surfside_kids_sessions']=array(array('id'=>$session,'name'=>'Guest test','state'=>'open',
    'starts_at'=>gmdate('Y-m-d H:i:s'),'opens_at'=>gmdate('Y-m-d H:i:s',time()-3600),
    'closes_at'=>gmdate('Y-m-d H:i:s',time()+3600),'group_ids'=>'[1,3]'));
$wpdb->station_rows[1]=array('id'=>1,'slug'=>'test-one','name'=>'Test station','location'=>'Lobby','enabled'=>1,'mode'=>'qr_only','printer_id'=>1);
$wpdb->printer_rows[1]=array('id'=>1,'slug'=>'kids-printer-1','profile'=>'ql820nwbc-dk1234','enabled'=>1);
$role='kids-manager'; $logged_in=true; $ssl=true;
expect(surfside_kids_station_pair(1,str_repeat('d',64)),'station_paired','guest station paired');
$now=time(); $phone='3215550149'; $origin='https://surfsidefellowship.org';
$scan=surfside_kids_station_scan_token(1,$wpdb->station_credentials[1]['generation'],$now);
$cookie=surfside_kids_web_issue($scan,$now);
$csrf=surfside_kids_web_phone_csrf($cookie);
$child=array('first_name'=>'Sample','last_name'=>'Guest','birth_date'=>'2020-01-01','preferred_group_id'=>'1',
    'relationship'=>'Mother','allergy_status'=>'reported','allergies'=>'Synthetic allergy');
$guest=array('surfside_kids_web_csrf'=>$csrf,'guest_proof'=>surfside_kids_web_guest_proof($cookie,$phone),
    'confirm_authority'=>'1','guardian'=>array('first_name'=>'Test','last_name'=>'Guest','email'=>''),
    'children'=>array($child,array_replace($child,array('first_name'=>'Sibling','allergy_status'=>'none_reported','allergies'=>'')),array()));
$before=$wpdb->rows;
expect(surfside_kids_web_guest_submit($cookie,$guest,$origin,'same-origin')['status'],409,'guest needs unmatched phone lookup');
expect(surfside_kids_web_returning_begin($cookie,$phone,array(str_repeat('a',32),str_repeat('b',32)),$now+900,$now),true,'ambiguous lookup recorded');
expect(surfside_kids_web_guest_submit($cookie,$guest,$origin,'same-origin')['status'],409,'ambiguous lookup cannot register');
expect(surfside_kids_web_returning_begin($cookie,$phone,array(),$now+900,$now),true,'unmatched phone retained');
$state=surfside_kids_web_returning_state($cookie,$now);
expect(surfside_kids_web_guest_phone($state),$phone,'phone retained only for new guest');
$bad=$guest; $bad['guest_proof']='bad';
expect(surfside_kids_web_guest_submit($cookie,$bad,$origin,'same-origin')['status'],409,'stale form denied');
$bad=$guest; $bad['confirm_authority']='0';
expect(surfside_kids_web_guest_fields($bad,$phone),null,'authority attestation required');
$bad=$guest; $bad['children'][0]['birth_date']='2020-02-30';
expect(surfside_kids_web_guest_fields($bad,$phone),null,'invalid birthday denied');
$bad=$guest; $bad['children'][0]['allergies']='';
expect(surfside_kids_web_guest_fields($bad,$phone),null,'reported allergy requires detail');
$data=surfside_kids_web_guest_fields($guest,$phone);
expect(count($data['children']),2,'blank optional child ignored');
expect($data['guardian']['phone'],$phone,'server lookup number used');
$wpdb->fail_table='fixture_surfside_kids_child_care';
expect(surfside_kids_web_guest_create($cookie,$state,$data)['status'],503,'care write failure rolls back family');
expect($wpdb->rows,$before,'no partial registration');
$wpdb->fail_table='';
expect(surfside_kids_web_guest_submit($cookie,$guest,$origin,'same-origin')['status'],200,'guest registration and selection succeeds');
expect(count($wpdb->rows['fixture_surfside_kids_families']),1,'one new household');
expect(count($wpdb->rows['fixture_surfside_kids_children']),2,'two children saved');
expect($wpdb->rows['fixture_surfside_kids_child_care'][0]['allergies'],'Synthetic allergy','allergy persisted');
expect($wpdb->rows['fixture_surfside_kids_child_care'][1]['allergy_status'],'none_reported','explicit none preserved');
expect(isset($wpdb->rows['fixture_surfside_kids_parent_accounts']),false,'no app identity fabricated');
expect(isset($wpdb->rows['fixture_surfside_kids_pickup_events']),false,'no pickup grant issued');
expect(isset($wpdb->rows['fixture_surfside_kids_attendance']),false,'registration alone does not check in');
$state=surfside_kids_web_returning_state($cookie,time());
expect(surfside_kids_web_guest_phone($state),null,'raw guest phone removed after registration');
$before=$wpdb->rows;
expect(surfside_kids_web_guest_submit($cookie,$guest,$origin,'same-origin')['status'],409,'repeated registration does not create family');
expect($wpdb->rows,$before,'repeated submission unchanged');
$children=array_column($wpdb->rows['fixture_surfside_kids_children'],'id');
$select=array('surfside_kids_web_csrf'=>$csrf,'session_id'=>$session,'selected'=>$children,
    'group'=>array_fill_keys($children,'1'));
$reply=surfside_kids_web_selection_submit($cookie,$select,$origin,'same-origin',null,true);
expect($reply['completed'],true,'guest uses existing final check-in');
$tag=$reply['guardian_claim'];
expect($tag['security_code'],$wpdb->rows['fixture_surfside_kids_session_claims'][0]['security_code'],'phone receipt matches printed claim code');
expect(str_starts_with($tag['qr_token'],'skc1.'.$session.'.'.$tag['security_code'].'.'),true,'QR scoped to session and claim');
expect(str_contains($tag['qr_token'],$state['family']),false,'QR does not expose family identifier');
expect(surfside_kids_guardian_claim_tag($state['family'],$session,'INVALID','Guest test',gmdate('Y-m-d H:i:s'),gmdate('Y-m-d H:i:s',time()+86400)),null,'invalid claim rejected');

expect($wpdb->rows['fixture_surfside_kids_print_intents'][0]['label_count'],3,'two children and one guardian label');
expect(surfside_kids_web_phone_candidates($phone),array($state['family']),'next visit finds registered family');
unset($fixture_home_origin);
echo "Guest registration and existing check-in integration checks passed.\n";

// Health reporting is scoped, read-only and independent of dispatch.
$health_printers=array(
    array('printer_id'=>'kids-printer-1','profile'=>'ql1110-dk1247','enabled'=>true),
    array('printer_id'=>'kids-printer-2','profile'=>'ql820nwbc-dk1234','enabled'=>true),
);
$health_row=array('printer_id'=>'kids-printer-2','profile'=>'ql820nwbc-dk1234',
    'monitoring'=>'responding','blockers'=>array());
$health_report=array('protocol_version'=>1,'printers'=>array($health_row));
expect(surfside_kids_validate_health_report($health_report,$health_printers),
    array('kids-printer-2'=>array('profile'=>'ql820nwbc-dk1234','monitoring'=>'responding','blockers'=>array())),
    'candidate health accepted');
$health_report['printers'][0]['monitoring']='unavailable';
expect(surfside_kids_validate_health_report($health_report,$health_printers),null,'unavailable needs blocker');
$health_report['printers'][0]['blockers']=array('ipp_unavailable');
expect(surfside_kids_validate_health_report($health_report,$health_printers)['kids-printer-2']['monitoring'],
    'unavailable','candidate unavailable accepted');
expect(surfside_kids_validate_health_report($health_report,array($health_printers[0])),null,'unscoped candidate denied');
$health_report['printers'][0]['profile']='ql1110-dk1247';
expect(surfside_kids_validate_health_report($health_report,$health_printers),null,'profile mismatch denied');
echo "Two-model health checks passed.\n";


// Operational roster is separate from family management and release authority.
class KidsRosterFixture {
    public $prefix='fixture_';
    public $last_error='';
    public $sessions=array();
    public $rows=array();
    public $calls=0;
    public $writes=0;
    public $arrival=null;
    public $fail_write=false;
    public function suppress_errors($value) { return false; }
    public function query($query) {
        $this->writes++;
        expect(str_contains($query[0],"a.state='checked_in' AND a.arrived_at IS NULL AND a.arrived_by_user_id IS NULL"),true,'first arrival wins, outstanding only');
        expect(str_contains($query[0],"f.is_test=1"),true,'arrival only synthetic family');
        expect(str_contains($query[0],"a.group_id=%d AND a.is_test=1"),true,'class and test scoped arrival');
        expect(str_contains($query[0],"other.family_id<>a.family_id"),true,'arrival exclusive membership');
        expect(str_contains($query[0],"SET a.arrived_at=%s,a.arrived_by_user_id=%d"),true,'arrival only changes time and actor');
        if ($this->fail_write) return false;
        if ($this->arrival!==null || $query[1][4]!==1) return 0;
        $this->arrival=$query[1];
        return 1;
    }
    public function prepare($query,...$args) { return array($query,$args); }
    public function get_results($query,$mode) {
        $this->calls++;
        if (is_array($query) && str_starts_with($query[0],'SELECT id,name,starts_at,opens_at,closes_at,state,group_ids'))
            return $this->sessions;
        if (is_string($query) && str_starts_with($query,'SELECT id,name FROM fixture_surfside_kids_groups'))
            return array(array('id'=>1,'name'=>'Nursery'),array('id'=>3,'name'=>'Youth'));
        if (is_array($query) && str_starts_with($query[0],'SELECT a.group_id,a.checked_in_at')) {
            expect(str_contains($query[0],"a.is_test=1 AND a.state='checked_in'"),true,'roster limits to outstanding test attendance');
            expect(str_contains($query[0],'f.is_test=1'),true,'roster excludes real households');
            expect(str_contains($query[0],"e.state IN ('active','removal_requested')"),true,'pending restriction removal remains an alert');
            expect(str_contains($query[0],'n.revision>e.revision'),true,'roster uses current restriction');
            expect(str_contains($query[0],'other.family_id<>a.family_id'),true,'exclusive membership before showing care');
            expect(str_contains($query[0],'security_code'),false,'no pickup secrets selected');
            return $this->rows;
        }
        return null;
    }
}
$wpdb=new KidsRosterFixture();
$role='kids-volunteer'; $logged_in=true; $ssl=true;
$options[SURFSIDE_KIDS_ENABLED_OPTION]='1';
$options[SURFSIDE_KIDS_SCHEMA_OPTION]=SURFSIDE_KIDS_SCHEMA_VERSION;
$now=time(); $sid=str_repeat('a',32); $other_session=str_repeat('b',32);
$window=array('name'=>'Test service','starts_at'=>gmdate('Y-m-d H:i:s',$now-3600),'opens_at'=>gmdate('Y-m-d H:i:s',$now-7200),'closes_at'=>gmdate('Y-m-d H:i:s',$now+3600),'state'=>'open','group_ids'=>'[1,3]');
$wpdb->sessions=array(array('id'=>$sid)+$window,array('id'=>$other_session)+array_replace($window,array('state'=>'closed')));
expect(surfside_kids_roster_default_session($wpdb->sessions,gmdate('Y-m-d H:i:s',$now)),$sid,'open session preferred');
expect(surfside_kids_roster_access(),true,'volunteer roster access');
expect(surfside_kids_can_manage(),false,'roster grants no admin permission');
$row=array('group_id'=>1,'checked_in_at'=>gmdate('Y-m-d H:i:s',$now-600),'requires_guardian_pickup'=>1,
    'verified_child'=>str_repeat('c',32),'first_name'=>'Example','preferred_name'=>'Sam','last_name'=>'Child',
    'allergy_status'=>'reported','allergies'=>'Peanuts','medical_notes'=>'Care note','care_instructions'=>'Instruction','pickup_alert'=>1);
$wpdb->rows=array($row,array_replace($row,array('group_id'=>3,'verified_child'=>str_repeat('d',32),'first_name'=>'Other','preferred_name'=>'','allergy_status'=>null,'allergies'=>null,'medical_notes'=>'','care_instructions'=>'','pickup_alert'=>0,'requires_guardian_pickup'=>0)),
    array_replace($row,array('verified_child'=>null,'first_name'=>'Private','preferred_name'=>'','allergies'=>'Private','medical_notes'=>'Private')));
$roster=surfside_kids_roster_read($sid,$now);
expect($roster['total'],3,'counts each outstanding attendance row');
expect($roster['arrived'],0,'check-in does not imply classroom arrival');
expect($roster['waiting'],3,'all initially waiting');
expect($roster['classes'][1]['children'][1]['arrival_available'],false,'invalid child cannot be marked arrived');
$family_actor=123;
expect(surfside_kids_roster_confirm_arrival($sid,$row['verified_child'],'3',$now),'unchanged','wrong class cannot be confirmed');
$wpdb->fail_write=true;
expect(surfside_kids_roster_confirm_arrival($sid,$row['verified_child'],'1',$now),'failed','write failure reported');
$wpdb->fail_write=false;
expect(surfside_kids_roster_confirm_arrival($sid,$row['verified_child'],'1',$now),'arrived','volunteer confirms arrival');
expect($wpdb->arrival[0],gmdate('Y-m-d H:i:s',$now),'arrival timestamp retained');
expect($wpdb->arrival[1],123,'authenticated actor retained');
$family_actor=124;
expect(surfside_kids_roster_confirm_arrival($sid,$row['verified_child'],'1',$now+1),'unchanged','duplicate does not overwrite first actor or time');
expect($wpdb->arrival[1],123,'first actor preserved');
$wpdb->rows[0]['arrived_at']=$wpdb->arrival[0];
$wpdb->rows[0]['arrived_by_user_id']=$wpdb->arrival[1];
$roster=surfside_kids_roster_read($sid,$now);
expect($roster['arrived'],1,'arrived count after confirmation');
expect($roster['waiting'],2,'waiting count decreases');
expect($roster['total'],3,'arrival does not alter check-in count');
expect($roster['classes'][1]['children'][0]['arrival_available'],false,'arrived row has no action');
expect(count($roster['classes'][1]['children']),2,'class-specific count');
expect($roster['classes'][1]['children'][0]['name'],'Sam Child','preferred name used');
expect($roster['classes'][1]['children'][0]['allergy']['text'],'Peanuts','full allergy text');
expect($roster['classes'][1]['children'][0]['pickup_alert'],true,'active restriction flag');
expect($roster['classes'][3]['children'][0]['allergy']['status'],'unknown','missing allergy not none');
expect($roster['classes'][1]['children'][1]['name'],'Child record unavailable','invalid membership anonymous');
expect($roster['classes'][1]['children'][1]['medical_notes'],'','invalid membership care hidden');
expect(is_array(surfside_kids_roster_read($other_session,$now)),true,'closed checkin service remains visible');
expect(surfside_kids_roster_read(str_repeat('f',32),$now),null,'arbitrary session denied');
$role='staff'; $before=$wpdb->calls;
$writes=$wpdb->writes;
expect(surfside_kids_roster_confirm_arrival($sid,$row['verified_child'],'1',$now),'denied','unauthorized arrival denied');
expect($wpdb->writes,$writes,'unauthorized arrival never writes');
expect(surfside_kids_roster_read($sid,$now),null,'unassigned staff denied before DB read');
expect($wpdb->calls,$before,'unauthorized read never queried');
$role='kids-volunteer'; $ssl=false;
expect(surfside_kids_roster_read($sid,$now),null,'insecure roster denied');
$ssl=true; $logged_in=false;
expect(surfside_kids_roster_read($sid,$now),null,'logged-out roster denied');
$logged_in=true; $options[SURFSIDE_KIDS_ENABLED_OPTION]='0';
expect(surfside_kids_roster_read($sid,$now),null,'disabled roster denied');
expect(surfside_kids_roster_confirm_arrival($sid,$row['verified_child'],'1',$now),'denied','disabled arrival denied');
echo "Volunteer attendance roster checks passed.\n";
