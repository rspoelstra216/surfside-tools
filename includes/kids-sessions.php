<?php
/** Test-only ministry session configuration. No attendance or label dispatch. */
if (!defined('ABSPATH')) { exit; }

function surfside_kids_sessions_access() {
    return is_user_logged_in() && is_ssl() && surfside_kids_can_manage();
}

function surfside_kids_session_utc($value,$zone) {
    if (!is_string($value) || !preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}\z/',$value)) return null;
    $date=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$value,$zone);
    if (!$date || $date->format('Y-m-d\TH:i')!==$value) return null;
    // Reject ambiguous fall-back wall times instead of silently choosing one.
    $stamp=$date->getTimestamp();
    $transitions=$zone->getTransitions($stamp-86400,$stamp+86400);
    if (is_array($transitions)) {
        $previous=null;
        $wall=$stamp+$date->getOffset();
        foreach ($transitions as $transition) {
            $offset=$transition['offset'];
            if ($previous!==null && $offset<$previous && $wall >= $transition['ts']+$offset && $wall < $transition['ts']+$previous) return null;
            $previous=$offset;
        }
    }
    return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}

function surfside_kids_session_fields($raw,$groups,$zone) {
    if (!is_array($raw) || !is_array($groups)) return null;
    $name=surfside_kids_family_text($raw['name'] ?? null,120,true);
    $start=surfside_kids_session_utc($raw['starts_at'] ?? null,$zone);
    $opens=surfside_kids_session_utc($raw['opens_at'] ?? null,$zone);
    $closes=surfside_kids_session_utc($raw['closes_at'] ?? null,$zone);
    if ($name===null || $start===null || $opens===null || $closes===null || $opens>$start || $start>=$closes ||
        strtotime($closes.' UTC')-strtotime($opens.' UTC')>86400) return null;
    $ids=$raw['groups'] ?? null;
    if (!is_array($ids) || !$ids || count($ids)>100) return null;
    $enabled=array();
    foreach ($groups as $g) if ((int)$g['enabled']===1) $enabled[(int)$g['id']]=true;
    $selected=array();
    foreach ($ids as $id) {
        if (!is_string($id) || !preg_match('/\A[1-9][0-9]{0,17}\z/',$id) || !isset($enabled[(int)$id]) || isset($selected[(int)$id])) return null;
        $selected[(int)$id]=true;
    }
    $selected=array_keys($selected); sort($selected,SORT_NUMERIC);
    return array('name'=>$name,'starts_at'=>$start,'opens_at'=>$opens,'closes_at'=>$closes,'group_ids'=>json_encode($selected));
}

/** Availability is derived on demand; never schedule a global runtime job. */
function surfside_kids_session_status($row,$now) {
    if (($row['state'] ?? '')==='closed') return 'closed';
    if (!in_array($row['state'] ?? '',array('scheduled','open'),true) || !is_string($row['opens_at'] ?? null) ||
        !is_string($row['closes_at'] ?? null) || $row['opens_at'] >= $row['closes_at']) return 'closed';
    if ($now >= $row['closes_at']) return 'expired';
    if ($row['state']==='open' || $now >= $row['opens_at']) return 'open';
    return 'scheduled';
}

function surfside_kids_sessions_list() {
    if (!surfside_kids_sessions_access()) return null;
    global $wpdb;
    $table=surfside_kids_table_names()['sessions'];
    $rows=$wpdb->get_results("SELECT * FROM $table ORDER BY starts_at DESC,id DESC LIMIT 100",ARRAY_A);
    return $wpdb->last_error || !is_array($rows) ? null : $rows;
}

function surfside_kids_session_create($id,$raw) {
    if (!surfside_kids_sessions_access()) return 'session_denied';
    if (!surfside_kids_family_id_valid($id)) return 'session_invalid';
    $fields=surfside_kids_session_fields($raw,surfside_kids_groups(),wp_timezone());
    if ($fields===null) return 'session_invalid';
    return surfside_kids_session_persist($id,$fields);
}

/** Internal write helper: only validated session fields from authorized workflows. */
function surfside_kids_session_persist($id,$fields) {
    if (!surfside_kids_sessions_access()) return 'session_denied';
    if (!surfside_kids_family_id_valid($id) || $fields['closes_at']<=gmdate('Y-m-d H:i:s')) return 'session_invalid';
    global $wpdb;
    $table=surfside_kids_table_names()['sessions'];
    $now=gmdate('Y-m-d H:i:s');
    // A single row contains the immutable occurrence and group selection.
    // Unique occurrence key plus nonce-bound ID protects repeat submissions.
    $key=hash('sha256',strtolower($fields['name']).'|'.$fields['starts_at']);
    $data=array('id'=>$id,'occurrence_key'=>$key)+$fields+array('state'=>'scheduled','revision'=>1,
        'created_by_user_id'=>(int)get_current_user_id(),'updated_by_user_id'=>(int)get_current_user_id(),'created_at'=>$now,'updated_at'=>$now);
    $old=$wpdb->suppress_errors(true);
    try {
        $written=$wpdb->insert($table,$data);
        $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id=%s",$id),ARRAY_A);
        if (!$wpdb->last_error && surfside_kids_family_values_match($row,$data)) return $written===1?'session_created':'session_duplicate';
        if ($written===false) {
            $existing=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE occurrence_key=%s",$key),ARRAY_A);
            if (!$wpdb->last_error && $existing) return 'session_duplicate';
        }
        return 'session_failed';
    } finally { $wpdb->suppress_errors($old); }
}

function surfside_kids_session_transition($row,$action,$now) {
    $status=surfside_kids_session_status($row,$now);
    if ($action==='open' && $status==='scheduled') return 'open';
    if ($action==='close' && in_array($status,array('scheduled','open','expired'),true)) return 'closed';
    return null;
}

function surfside_kids_session_change($id,$revision,$action) {
    if (!surfside_kids_sessions_access()) return 'session_denied';
    if (!surfside_kids_family_id_valid($id) || !is_string($revision) || !preg_match('/\A[1-9][0-9]{0,9}\z/',$revision)) return 'session_invalid';
    global $wpdb;
    $table=surfside_kids_table_names()['sessions'];
    $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id=%s",$id),ARRAY_A);
    if ($wpdb->last_error || !$row) return 'session_failed';
    if ((string)$row['revision']!==$revision) return 'session_stale';
    $now=gmdate('Y-m-d H:i:s');
    $state=surfside_kids_session_transition($row,$action,$now);
    if ($state===null) return 'session_invalid';
    $fields=array('state'=>$state,'revision'=>(int)$revision+1,'updated_by_user_id'=>(int)get_current_user_id(),'updated_at'=>$now);
    $result=$wpdb->update($table,$fields,array('id'=>$id,'revision'=>(int)$revision,'state'=>$row['state']));
    if ($result!==1) return $result===0?'session_stale':'session_failed';
    $confirmed=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id=%s",$id),ARRAY_A);
    return !$wpdb->last_error && surfside_kids_family_values_match($confirmed,$fields)?'session_saved':'session_failed';
}

function surfside_kids_handle_session_action($action) {
    if (!surfside_kids_sessions_access()) wp_die('Access denied.','',array('response'=>403));
    if ($action==='calendar_generate') {
        $nonce=$_POST['surfside_kids_session_nonce'] ?? null;
        if (!is_string($nonce) || !wp_verify_nonce(wp_unslash($nonce),'surfside_kids_session_calendar_generate'))
            wp_die('Invalid request.','',array('response'=>403));
        $raw=$_POST['calendar_session'] ?? null;
        return surfside_kids_calendar_session_generate(is_array($raw)?wp_unslash($raw):null);
    }
    $id=$_POST['session_id'] ?? null; $revision=$_POST['session_revision'] ?? '';
    $nonce=$_POST['surfside_kids_session_nonce'] ?? null;
    if (!is_string($id) || !is_string($revision) || !is_string($nonce) ||
        !wp_verify_nonce(wp_unslash($nonce),'surfside_kids_session_'.$action.'_'.$id.'_'.$revision)) wp_die('Invalid request.','',array('response'=>403));
    if ($action==='create') {
        $raw=$_POST['session'] ?? null;
        return surfside_kids_session_create($id,is_array($raw)?wp_unslash($raw):null);
    }
    return surfside_kids_session_change($id,$revision,$action);
}

function surfside_kids_session_local($utc) {
    $date=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$utc,new DateTimeZone('UTC'));
    return $date ? $date->setTimezone(wp_timezone())->format('M j, Y g:i A') : '';
}

function surfside_kids_sessions_panel($result='') {
    if (!surfside_kids_sessions_access()) return;
    $groups=surfside_kids_groups(); $rows=surfside_kids_sessions_list();
    $messages=array('session_created'=>'Service or event created.','session_saved'=>'Service or event updated.','session_duplicate'=>'This occurrence already exists. Review the list.',
        'session_stale'=>'Service or event changed. Refresh before trying again.','session_invalid'=>'Review the dates, check-in window and enabled groups.',
        'session_failed'=>'Could not confirm the operation. Review the service and event list before retrying.',
        'calendar_session_generated'=>'Calendar check-in dates generated. Existing dates retained.',
        'calendar_session_unchanged'=>'Matching check-in dates already exist. Nothing changed.',
        'calendar_session_none'=>'No upcoming timed occurrences in the next 30 days.',
        'calendar_session_review'=>'Generation finished, but some existing check-in dates differ or overlap a manually created one. Review the list. Nothing existing was changed.',
        'calendar_session_invalid'=>'Choose a published timed event, valid check-in offsets and enabled groups. Review calendar dates and times.',
        'calendar_session_failed'=>'Generation could not be fully confirmed. Some check-in dates may have been created. Review the list before retrying.');
    echo '<section class="surfside-staff-panel"><h2>Services &amp; Events</h2><p>Test check-in dates only. Creating a service or event does not record attendance or print labels.</p>';
    if (isset($messages[$result])) echo '<p role="status">'.esc_html($messages[$result]).'</p>';
    if ($groups===null || $rows===null) { echo '<p>Service and event configuration unavailable.</p></section>'; return; }
    $enabled=array_filter($groups,static function($g){return (int)$g['enabled']===1;});
    if ($enabled) {
        surfside_kids_calendar_session_form($enabled);
        $id=bin2hex(random_bytes(16));
        echo '<details><summary>Create service or event</summary><form method="post" action="'.esc_url(surfside_kids_dashboard_url('sessions')).'">';
        echo '<input type="hidden" name="surfside_kids_action" value="session_create"><input type="hidden" name="session_id" value="'.esc_attr($id).'">';
        wp_nonce_field('surfside_kids_session_create_'.$id.'_','surfside_kids_session_nonce');
        echo '<p><label>Service or event name <input name="session[name]" maxlength="120" required placeholder="Sunday worship"></label></p>';
        foreach (array('starts_at'=>'Service or event starts','opens_at'=>'Check-in opens','closes_at'=>'Check-in closes') as $field=>$label)
            echo '<p><label>'.esc_html($label).' <input type="datetime-local" name="session['.esc_attr($field).']" required></label></p>';
        echo '<p>Times use the church website time zone ('.esc_html(wp_timezone()->getName()).').</p><fieldset><legend>Participating ministry groups</legend>';
        foreach ($enabled as $g) echo '<p><label><input type="checkbox" name="session[groups][]" value="'.esc_attr($g['id']).'"> '.esc_html($g['name']).'</label></p>';
        echo '</fieldset><button class="surfside-staff-button" type="submit">Create service or event</button></form></details>';
    } else echo '<p>Enable at least one ministry group in Settings before creating a service or event.</p>';
    $names=array_column($groups,'name','id'); $now=gmdate('Y-m-d H:i:s');
    foreach ($rows as $row) {
        $status=surfside_kids_session_status($row,$now);
        $ids=json_decode($row['group_ids'],true); $labels=array();
        foreach (is_array($ids)?$ids:array() as $id) $labels[]=$names[$id] ?? 'Unavailable group';
        echo '<div class="surfside-kids-setting-summary"><strong>'.esc_html($row['name']).'</strong><span>'.esc_html(ucfirst($status)).'</span></div>';
        echo '<p>'.esc_html(surfside_kids_session_local($row['starts_at'])).' · '.esc_html(implode(', ',$labels)).'</p>';
        echo '<p>Check-in: '.esc_html(surfside_kids_session_local($row['opens_at'])).' – '.esc_html(surfside_kids_session_local($row['closes_at'])).'</p>';
        foreach (array('open'=>'Open check-in now','close'=>'Close check-in') as $action=>$label) {
            if (surfside_kids_session_transition($row,$action,$now)===null) continue;
            echo '<form method="post" action="'.esc_url(surfside_kids_dashboard_url('sessions')).'"><input type="hidden" name="surfside_kids_action" value="session_'.esc_attr($action).'">';
            echo '<input type="hidden" name="session_id" value="'.esc_attr($row['id']).'"><input type="hidden" name="session_revision" value="'.esc_attr($row['revision']).'">';
            wp_nonce_field('surfside_kids_session_'.$action.'_'.$row['id'].'_'.$row['revision'],'surfside_kids_session_nonce');
            echo '<button class="surfside-staff-button-secondary" type="submit">'.esc_html($label).'</button></form>';
        }
    }
    if (!$rows) echo '<p>No test services or events yet.</p>';
    echo '</section>';
}
