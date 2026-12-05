<?php
/** Standalone permission and schema-state regression checks. No WordPress DB. */
if (PHP_SAPI !== 'cli') { exit; }
define('ABSPATH', __DIR__ . '/');
$options = array();
$role = 'disabled';
$logged_in = true;
function get_option($key, $default = false) {
    return $GLOBALS['options'][$key] ?? $default;
}
function is_user_logged_in() { return $GLOBALS['logged_in']; }
function current_user_can($key) { return $GLOBALS['logged_in'] && $key === 'upload_files'; }
function sanitize_key($value) { return preg_replace('/[^a-z0-9_-]/', '', strtolower($value)); }
// WordPress sanitizes custom role labels; this standalone fixture uses plain text.
function sanitize_text_field($value) { return trim(strip_tags((string) $value)); }
function surfside_tools_current_firebase_permission() { return array('role'=>$GLOBALS['role']); }
function add_action(...$args) {}
function add_filter(...$args) {}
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
$options[SURFSIDE_KIDS_SCHEMA_OPTION] = 4;
expect(surfside_kids_operational(), false, 'unknown schema fails closed');
$options[SURFSIDE_KIDS_SCHEMA_OPTION] = 3;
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
$role = 'kids-manager';
expect(surfside_kids_can_manage(), true, 'manager enabled');
expect(surfside_kids_can_operate(), true, 'manager inherits operations');
expect(surfside_kids_can_configure_module(), false, 'manager cannot toggle');
$options[SURFSIDE_KIDS_ENABLED_OPTION] = '0';
expect(surfside_kids_can_manage(), false, 'disabled manager operations denied');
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
function wp_verify_nonce($nonce, $action) { if (str_starts_with($action, 'surfside_kids_queue_test_print_') || str_starts_with($action, 'surfside_kids_cancel_test_print_')) return $nonce === 'valid:' . $action; return $nonce === 'valid' && in_array($action, array('surfside_kids_groups','surfside_kids_equipment'), true); }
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
expect(str_contains($sql,'fixture_surfside_kids_print_jobs'),true,'v3 includes durable print queue');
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
echo "Surfside Kids foundation, groups, equipment and print queue checks passed.\n";
