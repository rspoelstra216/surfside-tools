<?php
/** Operational roster and classroom arrival for synthetic attendance. No release writes. */
if (!defined('ABSPATH')) { exit; }

function surfside_kids_roster_access() {
    return is_user_logged_in() && is_ssl() && surfside_kids_can_operate();
}

/** Include recent closed services: closing check-in does not mean children left. */
function surfside_kids_roster_sessions($now=null) {
    if (!surfside_kids_roster_access()) return null;
    $now=$now ?? time();
    global $wpdb;
    $t=surfside_kids_table_names();
    $rows=$wpdb->get_results($wpdb->prepare("SELECT id,name,starts_at,opens_at,closes_at,state,group_ids
        FROM {$t['sessions']} WHERE starts_at>=%s AND starts_at<=%s
        ORDER BY starts_at DESC,id DESC LIMIT 101",gmdate('Y-m-d H:i:s',$now-172800),gmdate('Y-m-d H:i:s',$now+86400)),ARRAY_A);
    return $wpdb->last_error || !is_array($rows) || count($rows)>100 ? null : $rows;
}

function surfside_kids_roster_default_session($sessions,$now) {
    foreach ($sessions as $s) if (surfside_kids_session_status($s,$now)==='open') return $s['id'];
    foreach ($sessions as $s) if ($s['starts_at']<=$now) return $s['id'];
    return $sessions ? $sessions[count($sessions)-1]['id'] : '';
}

/** Project minimum current care facts. Never select contact data, birth dates,
 * claim codes, restricted person identities or confidential restriction notes.
 * Include a safety warning if the original family membership cannot be verified.
 */
function surfside_kids_roster_read($session_id,$now=null) {
    if (!surfside_kids_roster_access() || !surfside_kids_family_id_valid($session_id)) return null;
    $now=$now ?? time();
    $sessions=surfside_kids_roster_sessions($now);
    if ($sessions===null) return null;
    $session=null;
    foreach ($sessions as $candidate) if ($candidate['id']===$session_id) { $session=$candidate; break; }
    if (!$session) return null;
    $group_ids=json_decode($session['group_ids'],true);
    if (!is_array($group_ids) || !array_is_list($group_ids) || count($group_ids)>100) return null;
    foreach ($group_ids as $id) if (!is_int($id) || $id<1) return null;
    global $wpdb;
    $t=surfside_kids_table_names();
    $groups=$wpdb->get_results("SELECT id,name FROM {$t['groups']} ORDER BY sort_order,id LIMIT 101",ARRAY_A);
    if ($wpdb->last_error || !is_array($groups) || count($groups)>100) return null;
    $group_names=array_column($groups,'name','id');
    // Join through exclusive test-family membership before revealing any child details.
    // Missing or inconsistent records stay visible as anonymous exceptions.
    $rows=$wpdb->get_results($wpdb->prepare("SELECT a.group_id,a.checked_in_at,a.requires_guardian_pickup,a.arrived_at,a.arrived_by_user_id,
        c.first_name,c.last_name,c.preferred_name,c.id AS verified_child,
        care.allergy_status,care.allergies,care.medical_notes,care.care_instructions,
        CASE WHEN c.id IS NULL THEN 1 ELSE EXISTS (
            SELECT 1 FROM {$t['safety_events']} e WHERE e.family_id=a.family_id AND e.child_id=a.child_id
            AND e.kind='restriction' AND e.state IN ('active','removal_requested')
            AND NOT EXISTS (SELECT 1 FROM {$t['safety_events']} n WHERE n.family_id=e.family_id AND n.child_id=e.child_id
                AND n.subject_id=e.subject_id AND n.kind=e.kind AND n.revision>e.revision)
        ) END AS pickup_alert
        FROM {$t['attendance']} a
        INNER JOIN {$t['families']} f ON f.id=a.family_id AND f.is_test=1
        LEFT JOIN {$t['family_children']} m ON m.family_id=a.family_id AND m.child_id=a.child_id
            AND NOT EXISTS (SELECT 1 FROM {$t['family_children']} other WHERE other.child_id=a.child_id AND other.family_id<>a.family_id)
        LEFT JOIN {$t['children']} c ON c.id=m.child_id
        LEFT JOIN {$t['child_care']} care ON care.child_id=c.id
        WHERE a.session_id=%s AND a.is_test=1 AND a.state='checked_in'
        ORDER BY a.group_id,c.last_name,c.first_name,a.checked_in_at LIMIT 1001",$session_id),ARRAY_A);
    if ($wpdb->last_error || !is_array($rows) || count($rows)>1000 || !surfside_kids_roster_access()) return null;
    $classes=array();
    foreach ($group_ids as $id) $classes[$id]=array('name'=>$group_names[$id] ?? 'Class unavailable','children'=>array());
    $alerts=0; $arrived=0;
    foreach ($rows as $row) {
        $id=(int)$row['group_id'];
        if (!isset($classes[$id])) $classes[$id]=array('name'=>$group_names[$id] ?? 'Class unavailable','children'=>array());
        $valid=surfside_kids_family_id_valid($row['verified_child'] ?? null);
        $status=$row['allergy_status'] ?? 'unknown';
        $text=$valid?(string)($row['allergies'] ?? ''):'';
        // Preserve complete care text even if a stored status is inconsistent.
        $allergy=array('status'=>'unavailable','text'=>$text);
        if ($valid && in_array($status,array('unknown','none_reported'),true) && $text==='') $allergy['status']=$status;
        elseif ($valid && $status==='reported' && trim($text)!=='') $allergy['status']='reported';
        $pickup=!$valid || (int)$row['pickup_alert']!==0;
        $alerts+=(int)($pickup || $allergy['status']!=='none_reported' || !empty($row['medical_notes']) || !empty($row['care_instructions']));
        $confirmed=$valid && !empty($row['arrived_at']) && (int)($row['arrived_by_user_id'] ?? 0)>0;
        $arrived+=(int)$confirmed;
        $classes[$id]['children'][]=array(
            'child_id'=>$valid?$row['verified_child']:null,
            'arrived_at'=>$confirmed?$row['arrived_at']:null,
            'arrival_available'=>$valid && isset($group_names[$id]) && empty($row['arrived_at']) && empty($row['arrived_by_user_id']),
            'name'=>$valid?trim(($row['preferred_name']!==''?$row['preferred_name']:$row['first_name']).' '.$row['last_name']):'Child record unavailable',
            'checked_in_at'=>$row['checked_in_at'],
            'pickup_required'=>(int)$row['requires_guardian_pickup']===1,
            'pickup_alert'=>$pickup,'allergy'=>$allergy,
            'medical_notes'=>$valid?(string)($row['medical_notes'] ?? ''):'',
            'care_instructions'=>$valid?(string)($row['care_instructions'] ?? ''):'',
        );
    }
    return array('session'=>$session,'classes'=>$classes,'total'=>count($rows),'arrived'=>$arrived,'waiting'=>count($rows)-$arrived,'alerts'=>$alerts,'updated_at'=>gmdate('Y-m-d H:i:s',$now));
}

/** First arrival wins; do not alter check-in, pickup or print state.
 * A single conditional update records the timestamp and authenticated staff actor
 * together, scoped to the current outstanding test row and its actual class.
 */
function surfside_kids_roster_confirm_arrival($session,$child,$group,$now=null) {
    if (!surfside_kids_roster_access()) return 'denied';
    $actor=(int)get_current_user_id();
    if ($actor<1 || !surfside_kids_family_id_valid($session) || !surfside_kids_family_id_valid($child) ||
        !is_string($group) || !preg_match('/\A[1-9][0-9]{0,17}\z/',$group)) return 'invalid';
    $now=$now ?? time();
    global $wpdb;
    $t=surfside_kids_table_names();
    $stamp=gmdate('Y-m-d H:i:s',$now);
    $old=$wpdb->suppress_errors(true);
    try {
        $changed=$wpdb->query($wpdb->prepare("UPDATE {$t['attendance']} a
            INNER JOIN {$t['sessions']} s ON s.id=a.session_id
            INNER JOIN {$t['groups']} g ON g.id=a.group_id
            INNER JOIN {$t['families']} f ON f.id=a.family_id AND f.is_test=1
            INNER JOIN {$t['family_children']} m ON m.family_id=a.family_id AND m.child_id=a.child_id
            INNER JOIN {$t['children']} c ON c.id=m.child_id
            SET a.arrived_at=%s,a.arrived_by_user_id=%d
            WHERE a.session_id=%s AND a.child_id=%s AND a.group_id=%d AND a.is_test=1
            AND a.state='checked_in' AND a.arrived_at IS NULL AND a.arrived_by_user_id IS NULL
            AND a.checked_in_at<=%s AND s.starts_at>=%s AND s.starts_at<=%s
            AND NOT EXISTS (SELECT 1 FROM {$t['family_children']} other WHERE other.child_id=a.child_id AND other.family_id<>a.family_id)",
            $stamp,$actor,$session,$child,(int)$group,$stamp,gmdate('Y-m-d H:i:s',$now-172800),gmdate('Y-m-d H:i:s',$now+86400)));
        if ($wpdb->last_error || $changed===false) return 'failed';
        return $changed===1?'arrived':'unchanged';
    } finally { $wpdb->suppress_errors($old); }
}

function surfside_kids_roster_handle_arrival() {
    if (!surfside_kids_roster_access()) wp_die('You do not have permission to confirm classroom arrival.','',array('response'=>403));
    $values=array();
    foreach (array('session_id','child_id','group_id','class_id','arrival_nonce') as $key)
        $values[$key]=isset($_POST[$key]) && is_string($_POST[$key])?wp_unslash($_POST[$key]):'';
    $session=$values['session_id']; $child=$values['child_id']; $group=$values['group_id'];
    if (!surfside_kids_family_id_valid($session) || !surfside_kids_family_id_valid($child) ||
        !preg_match('/\A[1-9][0-9]{0,17}\z/',$group) ||
        !wp_verify_nonce($values['arrival_nonce'],'surfside_kids_arrival_'.$session.'_'.$child.'_'.$group))
        wp_die('Invalid or expired arrival request. Reload attendance.','',array('response'=>403));
    $result=surfside_kids_roster_confirm_arrival($session,$child,$group);
    $url=add_query_arg(array('session_id'=>$session,'class_id'=>$values['class_id']===$group?$group:'all',
        'arrival_result'=>$result),add_query_arg('kids_view','attendance',surfside_tools_staff_page_url('surfside-kids')));
    wp_safe_redirect($url,303);
    exit;
}

function surfside_kids_roster_render($data,$class='all') {
    if (!surfside_kids_roster_access() || !is_array($data)) return '<p role="alert">Attendance unavailable. Ask a Kids administrator for assistance.</p>';
    ob_start(); ?>
    <div class="surfside-kids-setting-summary kids-roster-counts">
        <span>Checked in <strong><?php echo esc_html((string)$data['total']); ?></strong></span>
        <span>In classroom <strong><?php echo esc_html((string)$data['arrived']); ?></strong></span>
        <span>Awaiting arrival <strong><?php echo esc_html((string)$data['waiting']); ?></strong></span>
        <span>Children with flagged care / pickup issues <strong><?php echo esc_html((string)$data['alerts']); ?></strong></span>
        <span>Updated <strong><?php echo esc_html(surfside_kids_local_timestamp($data['updated_at'])); ?></strong></span>
    </div>
    <p class="surfside-staff-muted">Mark a child arrived only when physically received in class. Closing check-in does not release a child.</p>
    <?php if (!$data['classes']) : ?><p>No classes configured for this service.</p><?php endif; ?>
    <?php foreach ($data['classes'] as $id=>$group) : if ($class!=='all' && $class!==(string)$id) continue; ?>
        <section class="kids-roster-class">
            <h3><?php echo esc_html($group['name']); ?> <span class="surfside-kids-status"><?php echo esc_html((string)count(array_filter($group['children'],function($c){return $c['arrived_at']!==null;}))); ?> / <?php echo esc_html((string)count($group['children'])); ?> arrived</span></h3>
            <?php if (!$group['children']) : ?><p class="surfside-staff-muted">No children checked in.</p><?php endif; ?>
            <?php foreach ($group['children'] as $child) : ?>
                <article class="kids-roster-child">
                    <div class="surfside-kids-job-main"><strong><?php echo esc_html($child['name']); ?></strong><span class="surfside-kids-meta"><?php echo esc_html(surfside_kids_local_timestamp($child['checked_in_at'])); ?></span></div>
                    <div class="kids-roster-badges">
                        <?php if ($child['arrived_at']!==null) : ?><span class="surfside-kids-status" data-tone="good">In classroom · <?php echo esc_html(surfside_kids_local_timestamp($child['arrived_at'])); ?></span>
                        <?php elseif ($child['arrival_available']) : ?><span class="surfside-kids-status" data-tone="pending">Awaiting arrival</span>
                        <?php else : ?><span class="surfside-kids-status" data-tone="bad">Arrival not confirmed — consult administrator</span><?php endif; ?>
                        <?php if ($child['pickup_alert']) : ?><span class="surfside-kids-status" data-tone="bad">Pickup alert — consult Kids administrator</span><?php endif; ?>
                        <?php if ($child['allergy']['status']==='reported') : ?><span class="surfside-kids-status" data-tone="bad">Allergy</span>
                        <?php elseif ($child['allergy']['status']==='none_reported') : ?><span class="surfside-kids-status">No allergies reported</span>
                        <?php else : ?><span class="surfside-kids-status" data-tone="pending">Allergy information <?php echo $child['allergy']['status']==='unknown'?'not provided':'unavailable'; ?></span><?php endif; ?>
                        <span class="surfside-kids-status"><?php echo $child['pickup_required']?'Guardian pickup required':'Guardian pickup not required by class'; ?></span>
                    </div>
                    <?php if ($child['allergy']['text']!=='') : ?><p class="kids-roster-allergy"><strong>Allergies:</strong> <?php echo esc_html($child['allergy']['text']); ?></p><?php endif; ?>
                    <?php if ($child['medical_notes']!=='') : ?><p><strong>Medical notes:</strong> <?php echo esc_html($child['medical_notes']); ?></p><?php endif; ?>
                    <?php if ($child['care_instructions']!=='') : ?><p><strong>Care instructions:</strong> <?php echo esc_html($child['care_instructions']); ?></p><?php endif; ?>
                    <?php if ($child['arrival_available']) : ?>
                        <form method="post" action="<?php echo esc_url(surfside_tools_staff_page_url('surfside-kids')); ?>" class="kids-roster-arrival">
                            <input type="hidden" name="surfside_kids_action" value="confirm_arrival">
                            <input type="hidden" name="session_id" value="<?php echo esc_attr($data['session']['id']); ?>">
                            <input type="hidden" name="child_id" value="<?php echo esc_attr($child['child_id']); ?>">
                            <input type="hidden" name="group_id" value="<?php echo esc_attr((string)$id); ?>">
                            <input type="hidden" name="class_id" value="<?php echo esc_attr($class); ?>">
                            <?php wp_nonce_field('surfside_kids_arrival_'.$data['session']['id'].'_'.$child['child_id'].'_'.$id,'arrival_nonce',false); ?>
                            <button type="submit" class="surfside-staff-button" aria-label="<?php echo esc_attr('Mark '.$child['name'].' arrived'); ?>">Mark arrived</button>
                        </form>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </section>
    <?php endforeach; ?>
    <?php return ob_get_clean();
}

function surfside_kids_roster_ajax() {
    nocache_headers();
    if (!surfside_kids_roster_access() || !check_ajax_referer('surfside_kids_roster','nonce',false)) wp_send_json_error(null,403);
    $id=isset($_POST['session_id']) && is_string($_POST['session_id'])?wp_unslash($_POST['session_id']):'';
    $class=isset($_POST['class_id']) && is_string($_POST['class_id'])?wp_unslash($_POST['class_id']):'all';
    $data=surfside_kids_roster_read($id);
    if (!$data || ($class!=='all' && !isset($data['classes'][$class]))) wp_send_json_error(null,409);
    wp_send_json_success(array('html'=>surfside_kids_roster_render($data,$class)));
}
add_action('wp_ajax_surfside_kids_roster','surfside_kids_roster_ajax');

function surfside_kids_roster_panel() {
    if (!surfside_kids_roster_access()) return;
    $sessions=surfside_kids_roster_sessions();
    $now=gmdate('Y-m-d H:i:s');
    $id=isset($_GET['session_id']) && is_string($_GET['session_id'])?wp_unslash($_GET['session_id']):'';
    $class=isset($_GET['class_id']) && is_string($_GET['class_id'])?wp_unslash($_GET['class_id']):'all';
    ?>
    <section class="surfside-staff-panel">
        <h2>Attendance</h2>
        <?php $result=isset($_GET['arrival_result']) && is_string($_GET['arrival_result'])?wp_unslash($_GET['arrival_result']):'';
        $notices=array('arrived'=>'Classroom arrival recorded.','unchanged'=>'No new arrival recorded. Check the current roster; this may already be confirmed.','failed'=>'Arrival could not be confirmed. Check the current roster before retrying.','invalid'=>'Invalid arrival request.','denied'=>'Arrival permission denied.');
        if (isset($notices[$result])) : ?><p role="status"><?php echo esc_html($notices[$result]); ?></p><?php endif; ?>
        <p class="surfside-staff-muted">Development preview · fictional test records only</p>
        <?php if ($sessions===null) : ?><p role="alert">Services could not be loaded. Refresh to try again.</p>
        <?php elseif (!$sessions) : ?><p>No services in the current attendance window. Ask a Kids administrator to set up a service.</p>
        <?php else :
            if (!in_array($id,array_column($sessions,'id'),true)) { $id=surfside_kids_roster_default_session($sessions,$now); $class='all'; }
            $data=surfside_kids_roster_read($id);
            if (!$data || ($class!=='all' && !isset($data['classes'][$class]))) $class='all';
            ?>
            <form method="get" action="<?php echo esc_url(surfside_tools_staff_page_url('surfside-kids')); ?>" class="surfside-kids-test-form">
                <input type="hidden" name="kids_view" value="attendance">
                <label>Service or event <select name="session_id" id="kids-roster-session">
                    <?php foreach ($sessions as $session) : ?>
                        <option value="<?php echo esc_attr($session['id']); ?>" <?php selected($session['id'],$id); ?>><?php echo esc_html($session['name'].' · '.surfside_kids_local_timestamp($session['starts_at']).' · '.ucfirst(surfside_kids_session_status($session,$now))); ?></option>
                    <?php endforeach; ?>
                </select></label>
                <label>Class <select name="class_id" id="kids-roster-class">
                    <option value="all">All classes</option>
                    <?php foreach ($data['classes'] ?? array() as $key=>$group) : ?>
                        <option value="<?php echo esc_attr((string)$key); ?>" <?php selected((string)$key,$class); ?>><?php echo esc_html($group['name']); ?></option>
                    <?php endforeach; ?>
                </select></label>
                <button class="surfside-staff-button" type="submit">View attendance</button>
            </form>
            <div id="kids-roster-live" data-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce('surfside_kids_roster')); ?>" data-session="<?php echo esc_attr($id); ?>" data-class="<?php echo esc_attr($class); ?>">
                <div class="surfside-kids-actions"><button type="button" class="surfside-staff-button-secondary" id="kids-roster-refresh">Refresh now</button><span id="kids-roster-status" role="status">Refreshes every 15 seconds while visible.</span></div>
                <div id="kids-roster-content"><?php echo surfside_kids_roster_render($data,$class); ?></div>
            </div>
            <noscript><p>Automatic refresh requires JavaScript. Use View attendance to refresh.</p></noscript>
            <?php
            $script=dirname(__DIR__).'/assets/js/kids-roster.js';
            if (is_readable($script)) wp_enqueue_script('surfside-kids-roster',plugins_url('assets/js/kids-roster.js',dirname(__DIR__).'/surfside-tools.php'),array(),substr(hash_file('sha256',$script),0,16),true);
        endif; ?>
    </section>
    <?php
}
