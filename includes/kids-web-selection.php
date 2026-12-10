<?php
/** Test-only browser selection and completion through shared attendance transaction. */
if (!defined('ABSPATH')) { exit; }

function surfside_kids_web_selection_options($state,$fields,$guardian,$now) {
    global $wpdb;
    $t=surfside_kids_table_names();
    // The surname confirms the household, not just children sharing that
    // surname. Every returned sibling must independently have an active grant.
    $family=$state['family'];
    $phone=$guardian['phone'];
    $clean="REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(g.phone,' ',''),'(',''),')',''),'.',''),'-','')";
    $children=$wpdb->get_results($wpdb->prepare("SELECT c.id,c.first_name,c.last_name,c.preferred_name,c.preferred_group_id
        FROM {$t['families']} f
        INNER JOIN {$t['family_guardians']} fg ON fg.family_id=f.id
        INNER JOIN {$t['guardians']} g ON g.id=fg.guardian_id
        INNER JOIN {$t['family_children']} fc ON fc.family_id=f.id
        INNER JOIN {$t['children']} c ON c.id=fc.child_id
        INNER JOIN {$t['safety_events']} e ON e.family_id=f.id AND e.child_id=c.id
            AND e.subject_id=g.id AND e.kind='guardian_checkin' AND e.state='granted'
        WHERE f.id=%s AND f.is_test=1 AND g.id=%s AND $clean IN (%s,%s,%s)
            AND NOT EXISTS (SELECT 1 FROM {$t['family_guardians']} og WHERE og.guardian_id=g.id AND og.family_id<>f.id)
            AND NOT EXISTS (SELECT 1 FROM {$t['family_children']} oc WHERE oc.child_id=c.id AND oc.family_id<>f.id)
            AND NOT EXISTS (SELECT 1 FROM {$t['safety_events']} n WHERE n.family_id=e.family_id AND n.child_id=e.child_id AND n.subject_id=e.subject_id AND n.kind=e.kind AND n.revision>e.revision)
            AND NOT EXISTS (SELECT 1 FROM {$t['safety_events']} x WHERE x.family_id=f.id AND x.child_id=c.id AND x.subject_id=g.id AND x.kind='restriction' AND x.state IN ('active','removal_requested')
                AND NOT EXISTS (SELECT 1 FROM {$t['safety_events']} y WHERE y.family_id=x.family_id AND y.child_id=x.child_id AND y.subject_id=x.subject_id AND y.kind=x.kind AND y.revision>x.revision))
        ORDER BY c.last_name,c.first_name,c.id LIMIT 101",$family,$guardian['id'],$phone,'1'.$phone,'+1'.$phone),ARRAY_A);
    if ($wpdb->last_error || !is_array($children) || count($children)>100) return null;
    $groups=$wpdb->get_results("SELECT id,name FROM {$t['groups']} WHERE enabled=1 ORDER BY sort_order,id LIMIT 101",ARRAY_A);
    if ($wpdb->last_error || !is_array($groups) || count($groups)>100) return null;
    $groups=array_column($groups,'name','id');
    $utc=gmdate('Y-m-d H:i:s',$now);
    $sessions=$wpdb->get_results($wpdb->prepare("SELECT id,name,starts_at,opens_at,closes_at,group_ids,state FROM {$t['sessions']}
        WHERE closes_at>%s AND state IN ('scheduled','open') AND (state='open' OR opens_at<=%s)
        ORDER BY starts_at,id LIMIT 101",$utc,$utc),ARRAY_A);
    if ($wpdb->last_error || !is_array($sessions) || count($sessions)>100) return null;
    $options=array();
    foreach ($sessions as $session) {
        if (surfside_kids_session_status($session,$utc)!=='open') continue;
        $ids=json_decode($session['group_ids'],true);
        if (!is_array($ids) || count($ids)>100) return null;
        $allowed=array();
        foreach ($ids as $id) {
            if (!is_int($id) || $id<1) return null;
            if (isset($groups[$id])) $allowed[$id]=$groups[$id];
        }
        if (!$allowed) continue;
        $recorded=$wpdb->get_col($wpdb->prepare("SELECT child_id FROM {$t['attendance']} WHERE session_id=%s AND family_id=%s AND is_test=1 LIMIT 101",$session['id'],$family));
        if ($wpdb->last_error || !is_array($recorded) || count($recorded)>100) return null;
        $rows=array();
        foreach ($children as $child) {
            if (!surfside_kids_family_id_valid($child['id'] ?? null)) return null;
            $name=$child['preferred_name']!==''?$child['preferred_name']:$child['first_name'];
            $rows[]=array('id'=>$child['id'],'name'=>trim($name.' '.$child['last_name']),
                'group'=>isset($allowed[$child['preferred_group_id']])?(string)$child['preferred_group_id']:'',
                'recorded'=>in_array($child['id'],$recorded,true));
        }
        $options[]=array('id'=>$session['id'],'name'=>$session['name'],'groups'=>$allowed,'children'=>$rows);
    }
    // Do not present a roster if the confirmation changed while reading it.
    if (surfside_kids_web_returning_match($state,$fields,$current)!==true || $current!==$guardian) return null;
    return $options;
}

/** Only accept selected children with available groups in the current session. */
function surfside_kids_web_selection_validate($options,$raw,$allow_recorded=false,&$validated=null) {
    $validated=null;
    if (!surfside_kids_family_id_valid($raw['session_id'] ?? null) ||
        !is_array($raw['selected'] ?? null) || !is_array($raw['group'] ?? null) ||
        count($raw['group'])>100) return false;
    $session=null;
    foreach ($options as $candidate) if ($candidate['id']===$raw['session_id']) $session=$candidate;
    if (!$session) return false;
    $rows=array_column($session['children'],null,'id');
    $selection=array();
    foreach ($raw['selected'] as $id) {
        if (!surfside_kids_family_id_valid($id) || !isset($rows[$id]) || (!$allow_recorded && $rows[$id]['recorded']) ||
            !is_string($raw['group'][$id] ?? null) || !isset($session['groups'][$raw['group'][$id]])) return false;
        $selection[]=array('child_id'=>$id,'group_id'=>$raw['group'][$id]);
    }
    if (surfside_kids_attendance_selection($selection)===null) return false;
    $validated=$selection;
    return true;
}

function surfside_kids_web_selection_submit($cookie,$raw,$origin,$fetch_site,$now=null,$complete=false) {
    $now=$now ?? time();
    if (!surfside_kids_web_qr_enabled() ||
        !in_array($origin,array('https://surfsidefellowship.org','','null'),true) ||
        !in_array($fetch_site,array('','same-origin'),true)) return array('status'=>403);
    $context=surfside_kids_web_context($cookie,$now);
    if (!$context) return array('status'=>401);
    if (!is_array($raw) || !is_string($raw['surfside_kids_web_csrf'] ?? null) ||
        !hash_equals(surfside_kids_web_phone_csrf($cookie),$raw['surfside_kids_web_csrf'])) return array('status'=>403);
    $state=surfside_kids_web_returning_state($cookie,$now);
    if (!$state || !is_string($state['confirmed_surname'] ?? null) ||
        !surfside_kids_family_id_valid($state['confirmed_guardian'] ?? null)) return array('status'=>409);
    if (!surfside_kids_web_phone_rate_limit($cookie,$context['expires_at'],$now)) return array('status'=>429);
    $fields=array('guardian_last'=>$state['confirmed_surname']);
    $match=surfside_kids_web_returning_match($state,$fields,$guardian);
    if ($match===null) return array('status'=>503);
    if (!$match || $guardian['id']!==$state['confirmed_guardian']) return array('status'=>409);
    $options=surfside_kids_web_selection_options($state,$fields,$guardian,$now);
    if ($options===null) return array('status'=>503);
    $valid=surfside_kids_web_selection_validate($options,$raw,$complete,$validated);
    if (!$complete || !$valid) return array('status'=>200,'confirmed'=>true,'options'=>$options,'prepared'=>$valid);
    // Repeated submissions are resolved in the shared transaction. No separate
    // label enqueue and no second parent action; existing attendance is idempotent.
    $receipt=surfside_kids_record_web_test_attendance($cookie,$raw['session_id'],$validated);
    if (is_wp_error($receipt)) {
        $data=$receipt->get_error_data();
        $status=(int)($data['status'] ?? 503);
        return array('status'=>in_array($status,array(400,403,409,503),true)?$status:503);
    }
    return array('status'=>200,'completed'=>true,'new_count'=>$receipt['new_count'],'guardian_claim'=>$receipt['guardian_claim'] ?? null);
}

function surfside_kids_web_selection_form($options,$cookie) {
    if (!$options) {
        echo '<p>Check-in is not open right now. Please try again when check-in opens.</p>';
        return;
    }
    foreach ($options as $session) : ?>
        <form method="post" <?php if (surfside_kids_kiosk_requested()) echo 'autocomplete="off"'; ?> action="<?php echo esc_url(surfside_kids_web_form_action()); ?>" class="kids-web-selection">
            <h3><?php echo esc_html($session['name']); ?></h3>
            <input type="hidden" name="step" value="selection">
            <input type="hidden" name="session_id" value="<?php echo esc_attr($session['id']); ?>">
            <input type="hidden" name="surfside_kids_web_csrf" value="<?php echo esc_attr(surfside_kids_web_phone_csrf($cookie)); ?>">
            <?php $available=false; foreach ($session['children'] as $child) : ?>
                <div class="kids-web-child">
                    <?php if ($child['recorded']) : ?>
                        <p><strong><?php echo esc_html($child['name']); ?></strong> — Already checked in</p>
                    <?php else : $available=true; ?>
                        <label class="kids-web-child-toggle">
                            <input type="checkbox" name="selected[]" value="<?php echo esc_attr($child['id']); ?>">
                            <span><?php echo esc_html($child['name']); ?></span>
                        </label>
                        <label class="kids-web-ministry">Class
                            <select name="group[<?php echo esc_attr($child['id']); ?>]">
                                <option value="">Select class</option>
                                <?php foreach ($session['groups'] as $id=>$name) : ?>
                                    <option value="<?php echo esc_attr($id); ?>" <?php selected($child['group'],(string)$id); ?>><?php echo esc_html($name); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
            <?php if ($available) : ?><button type="submit">Check In</button>
            <?php else : ?><p>No children are available for check-in for this service or event.</p><?php endif; ?>
        </form>
    <?php endforeach;
}
