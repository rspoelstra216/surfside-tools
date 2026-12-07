<?php
/** Explicit, bounded generation from the authoritative published Surfside calendar. */
if (!defined('ABSPATH')) { exit; }

function surfside_kids_calendar_session_offsets($raw) {
    if (!is_array($raw)) return null;
    $before=$raw['before'] ?? null; $after=$raw['after'] ?? null;
    if (!is_string($before) || !is_string($after) ||
        !preg_match('/\A(?:0|[1-9][0-9]{0,2})\z/',$before) ||
        !preg_match('/\A[1-9][0-9]{0,2}\z/',$after) ||
        (int)$before>180 || (int)$after>360) return null;
    return array((int)$before,(int)$after);
}

/** Stable source occurrence ID, unaffected by title or time edits on the same date. */
function surfside_kids_calendar_session_id($event_id,$date) {
    return substr(hash('sha256','surfside-kids-calendar-v1|'.$event_id.'|'.$date),0,32);
}

function surfside_kids_calendar_session_raw($occurrence,$raw,$zone) {
    $offsets=surfside_kids_calendar_session_offsets($raw);
    $date=$occurrence['occurrence_date'] ?? null;
    $time=$occurrence['start_time'] ?? null;
    if ($offsets===null || !empty($occurrence['all_day']) || !is_string($date) || !is_string($time)) return null;
    $start=surfside_kids_session_utc($date.'T'.$time,$zone);
    if ($start===null) return null;
    $stamp=new DateTimeImmutable($start,new DateTimeZone('UTC'));
    $opens=$stamp->modify('-'.$offsets[0].' minutes')->setTimezone($zone)->format('Y-m-d\TH:i');
    $closes=$stamp->modify('+'.$offsets[1].' minutes')->setTimezone($zone)->format('Y-m-d\TH:i');
    return array('name'=>$occurrence['title'] ?? null,'starts_at'=>$date.'T'.$time,'opens_at'=>$opens,
        'closes_at'=>$closes,'groups'=>$raw['groups'] ?? null);
}

function surfside_kids_calendar_session_generate($raw) {
    if (!surfside_kids_sessions_access()) return 'calendar_session_denied';
    $event_id=is_array($raw)?($raw['event_id'] ?? null):null;
    if (!is_string($event_id) || !preg_match('/\A[1-9][0-9]{0,17}\z/',$event_id) ||
        surfside_kids_calendar_session_offsets($raw)===null) return 'calendar_session_invalid';
    if (!function_exists('surfside_tools_calendar_get_event') || !function_exists('surfside_tools_calendar_event_occurrences'))
        return 'calendar_session_failed';
    $event_id=(int)$event_id;
    if (get_post_status($event_id)!=='publish') return 'calendar_session_invalid';
    $event=surfside_tools_calendar_get_event($event_id);
    if (!$event || !empty($event['all_day']) || empty($event['start_time'])) return 'calendar_session_invalid';
    $zone=wp_timezone(); $today=new DateTimeImmutable('today',$zone);
    $from=$today->format('Y-m-d'); $to=$today->modify('+29 days')->format('Y-m-d');
    $groups=surfside_kids_groups();
    if ($groups===null) return 'calendar_session_failed';
    try { $occurrences=surfside_tools_calendar_event_occurrences($event,$from,$to); }
    catch (Exception $e) { return 'calendar_session_invalid'; }
    if (!is_array($occurrences) || count($occurrences)>30) return 'calendar_session_invalid';
    // Validate all candidates before creating anything. Past closing windows are omitted.
    $candidates=array(); $now=gmdate('Y-m-d H:i:s');
    foreach ($occurrences as $occurrence) {
        $date=$occurrence['occurrence_date'] ?? '';
        if (!is_string($date) || $date<$from || $date>$to || (int)($occurrence['id'] ?? 0)!==$event_id)
            return 'calendar_session_invalid';
        $candidate=surfside_kids_calendar_session_raw($occurrence,$raw,$zone);
        $fields=surfside_kids_session_fields($candidate,$groups,$zone);
        if ($fields===null) return 'calendar_session_invalid';
        if ($fields['closes_at']<=$now) continue;
        $id=surfside_kids_calendar_session_id($event_id,$date);
        if (isset($candidates[$id])) return 'calendar_session_invalid';
        $candidates[$id]=array($candidate,$fields);
    }
    if (!$candidates) return 'calendar_session_none';
    global $wpdb;
    $table=surfside_kids_table_names()['sessions'];
    $created=0; $review=false;
    foreach ($candidates as $id=>$pair) {
        list($candidate,$fields)=$pair;
        $existing=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id=%s",$id),ARRAY_A);
        if ($wpdb->last_error) return 'calendar_session_failed';
        if ($existing) {
            // Never overwrite a persisted occurrence, especially a closed session.
            if (!surfside_kids_family_values_match($existing,$fields)) $review=true;
            continue;
        }
        $result=surfside_kids_session_create($id,$candidate);
        if ($result==='session_created') $created++;
        elseif ($result==='session_duplicate') {
            $existing=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id=%s",$id),ARRAY_A);
            if ($wpdb->last_error) return 'calendar_session_failed';
            // A matching manual occurrence is not silently adopted as a calendar occurrence.
            if (!$existing || !surfside_kids_family_values_match($existing,$fields)) $review=true;
        } else return 'calendar_session_failed';
    }
    if ($review) return 'calendar_session_review';
    return $created?'calendar_session_generated':'calendar_session_unchanged';
}

function surfside_kids_calendar_session_form($groups) {
    if (!surfside_kids_sessions_access() || !$groups || !function_exists('surfside_tools_calendar_get_all_events')) return;
    $events=surfside_tools_calendar_get_all_events();
    $events=array_filter($events,static function($event){return empty($event['all_day']) && !empty($event['start_time']);});
    echo '<details><summary>Generate sessions from church calendar</summary>';
    if (!$events) { echo '<p>No published timed calendar events are available.</p></details>'; return; }
    echo '<p>Create occurrences for the next 30 days, including today. Existing sessions are retained. Run again when more dates are needed.</p>';
    echo '<form method="post" action="'.esc_url(surfside_kids_dashboard_url('sessions')).'">';
    echo '<input type="hidden" name="surfside_kids_action" value="session_calendar_generate">';
    wp_nonce_field('surfside_kids_session_calendar_generate','surfside_kids_session_nonce');
    echo '<p><label>Calendar event <select name="calendar_session[event_id]" required><option value="">Select an event</option>';
    foreach ($events as $event) {
        $label=$event['title'].' · '.$event['date'].' '.$event['start_time'];
        if (($event['recurrence_type'] ?? 'none')!=='none') $label.=' · '.$event['recurrence_type'];
        echo '<option value="'.esc_attr($event['id']).'">'.esc_html($label).'</option>';
    }
    echo '</select></label></p>';
    echo '<p><label>Minutes before service <input type="number" name="calendar_session[before]" min="0" max="180" value="30" required></label></p>';
    echo '<p><label>Minutes after service starts <input type="number" name="calendar_session[after]" min="1" max="360" value="30" required></label></p>';
    echo '<fieldset><legend>Participating ministry groups</legend>';
    foreach ($groups as $group) echo '<p><label><input type="checkbox" name="calendar_session[groups][]" value="'.esc_attr($group['id']).'"> '.esc_html($group['name']).'</label></p>';
    echo '</fieldset><button class="surfside-staff-button" type="submit">Generate sessions</button></form></details>';
}
