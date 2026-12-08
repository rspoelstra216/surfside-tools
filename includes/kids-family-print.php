<?php
/** Explicit administrator release and machine-scoped personalized test printing. */
if (!defined('ABSPATH')) { exit; }

const SURFSIDE_KIDS_FAMILY_PRINT_ROUTES = array(
    '/surfside/v1/kids-print-service/family-claim',
    '/surfside/v1/kids-print-service/family-payload',
    '/surfside/v1/kids-print-service/family-start',
    '/surfside/v1/kids-print-service/family-result',
);

/** Lock in the same order as attendance. No payload is persisted or logged. */
function surfside_kids_with_family_print_context($id,$record,$callback) {
    global $wpdb;
    $t=surfside_kids_table_names();
    $old=$wpdb->suppress_errors(true); $transaction=false;
    $error=static function(){ return surfside_kids_claim_error(409,'Family test request is unavailable or changed.'); };
    try {
        if (!surfside_kids_print_job_id_valid($id)) return $error();
        $intent=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['print_intents']} WHERE id=%s",$id),ARRAY_A);
        if ($wpdb->last_error || !$intent || !in_array($intent['state'],array('held','auto_pending'),true) ||
            !surfside_kids_live_count_supported((int)$intent['label_count'],'family_test') ||
            !in_array($intent['printer_slug'],$record['printers'],true)) return $error();
        $marker=bin2hex(random_bytes(16));
        if ($wpdb->query($wpdb->prepare('SET @surfside_kids_registration = %s',$marker))===false ||
            $wpdb->query('START TRANSACTION')===false) return $error();
        $transaction=true;
        $family=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['families']} WHERE id=%s AND is_test=1
            AND @surfside_kids_registration=%s FOR UPDATE",$intent['family_id'],$marker));
        if ($wpdb->last_error || $family!==$intent['family_id']) return $error();
        $session=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['sessions']} WHERE id=%s
            AND @surfside_kids_registration=%s FOR UPDATE",$intent['session_id'],$marker),ARRAY_A);
        if ($wpdb->last_error || !$session || surfside_kids_session_status($session,gmdate('Y-m-d H:i:s'))!=='open') return $error();
        $station=$wpdb->get_row($wpdb->prepare("SELECT id,enabled,printer_id FROM {$t['stations']} WHERE id=%d
            AND @surfside_kids_registration=%s FOR UPDATE",(int)$intent['station_id'],$marker),ARRAY_A);
        if ($wpdb->last_error || !$station || (int)$station['enabled']!==1 ||
            (int)$station['printer_id']!==(int)$intent['printer_id']) return $error();
        // Group configuration can affect the label name; lock it before printer configuration.
        $groups=$wpdb->get_results("SELECT id FROM {$t['groups']} ORDER BY id LIMIT 101 FOR UPDATE",ARRAY_A);
        if ($wpdb->last_error || !is_array($groups) || count($groups)>100) return $error();
        $printer=$wpdb->get_row($wpdb->prepare("SELECT id,slug,profile,enabled FROM {$t['printers']} WHERE id=%d
            AND @surfside_kids_registration=%s FOR UPDATE",(int)$intent['printer_id'],$marker),ARRAY_A);
        if ($wpdb->last_error || !$printer || (int)$printer['enabled']!==1 ||
            $printer['slug']!==$intent['printer_slug'] || $printer['profile']!==$intent['profile']) return $error();
        $locked=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['print_intents']} WHERE id=%s
            AND @surfside_kids_registration=%s FOR UPDATE",$id,$marker),ARRAY_A);
        if ($wpdb->last_error || $locked!==$intent) return $error();
        $job=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['print_jobs']} WHERE job_id=%s FOR UPDATE",$id),ARRAY_A);
        if ($wpdb->last_error) return $error();
        $payload=surfside_kids_resolve_test_label_payload($intent);
        if ($payload===null) return $error();
        $json=wp_json_encode($payload);
        if (!is_string($json) || strlen($json)>32768) return $error();
        $result=$callback($intent,$job,$json,$marker,$t);
        if (is_wp_error($result)) return $result;
        if ($wpdb->query('COMMIT')===false) return $error();
        $transaction=false;
        // wpdb may reconnect and replay COMMIT. Only the original connection
        // may confirm a grant; a lost connection is ambiguous, never send.
        $confirmed=$wpdb->get_var('SELECT @surfside_kids_registration');
        if ($wpdb->last_error || $confirmed!==$marker) return $error();
        return $result;
    } finally {
        if ($transaction) $wpdb->query('ROLLBACK');
        $wpdb->query('SET @surfside_kids_registration = NULL');
        $wpdb->suppress_errors($old);
    }
}

function surfside_kids_family_print_job_matches($job,$intent) {
    return is_array($job) && $job['job_id']===$intent['id'] && $job['kind']==='family_test' &&
        (int)$job['dispatch_eligible']===1 && (int)$job['printer_id']===(int)$intent['printer_id'] &&
        $job['printer_slug']===$intent['printer_slug'] && $job['profile']===$intent['profile'] &&
        (int)$job['label_count']===(int)$intent['label_count'];
}

/** A held intent is released once, with its ID as the durable job ID. */
function surfside_kids_queue_family_test($id) {
    if (!surfside_kids_can_manage() || !surfside_kids_can_configure_module() || !is_ssl()) return 'denied';
    $record=surfside_kids_print_service_credential();
    if (!$record) return 'print_invalid';
    $result=surfside_kids_promote_family_test($id,$record,false);
    return is_wp_error($result)?'print_invalid':$result;
}

/** Automatic promotion is only for newly created eligible intents, never old held rows. */
function surfside_kids_promote_family_test($id,$record,$automatic,$slug=null) {
    return surfside_kids_with_family_print_context($id,$record,static function($intent,$job,$json,$marker,$t) use($automatic,$slug) {
        global $wpdb;
        if ($automatic && ($intent['state']!=='auto_pending' || $intent['printer_slug']!==$slug ||
            !surfside_kids_auto_intent_fresh($intent))) return surfside_kids_claim_error(409,'Automatic request expired or changed.');
        if (!$automatic && $intent['state']!=='held') return 'print_invalid';
        if ($job) return surfside_kids_family_print_job_matches($job,$intent)?'print_duplicate':'print_invalid';
        $now=gmdate('Y-m-d H:i:s');
        $ok=surfside_kids_family_insert($t['print_jobs'],array(
            'job_id'=>$intent['id'],'printer_id'=>(int)$intent['printer_id'],'printer_slug'=>$intent['printer_slug'],
            'profile'=>$intent['profile'],'kind'=>'family_test','label_count'=>(int)$intent['label_count'],
            'state'=>'queued','dispatch_eligible'=>1,'active_printer_id'=>(int)$intent['printer_id'],
            'created_at'=>$automatic?$intent['created_at']:$now,'updated_at'=>$now,
            'reason'=>$automatic?'family_test_auto_queued':'family_test_authorized',
            'claim_id'=>null,'claim_generation'=>null,'live_evidence'=>null),$marker);
        // Unique active_printer_id excludes concurrent synthetic or family jobs.
        return $ok?'print_family_queued':surfside_kids_claim_error(409,'Printer busy or request changed.');
    });
}

function surfside_kids_auto_intent_fresh($intent) {
    $created=strtotime(($intent['created_at'] ?? '').' UTC');
    return $created!==false && $created<=time() && time()-$created<=600;
}

/** Only the scoped family worker promotes new intents, oldest first, when its printer slot is free. */
function surfside_kids_family_claim_receive($request) {
    global $wpdb;
    $record=surfside_kids_print_service_authenticate($request);
    if (is_wp_error($record)) return $record;
    $body=surfside_kids_claim_body($request,array('protocol_version','printer_id','claim_id'));
    if (!$body) return surfside_kids_claim_error(400,'Invalid family claim request.');
    $slug=$body['printer_id'];
    if (!in_array($slug,$record['printers'],true)) return surfside_kids_claim_error(403,'Printer outside credential scope.');
    $prior=surfside_kids_claim_read('claim_id',$body['claim_id']);
    if ($wpdb->last_error) return surfside_kids_claim_error(503,'Claim lookup unavailable.');
    if ($prior) return surfside_kids_live_claim_receive($request,'family_test');
    $active=surfside_kids_claim_read('printer_slug',$slug);
    if ($wpdb->last_error) return surfside_kids_claim_error(503,'Queue lookup unavailable.');
    if ($active) return surfside_kids_live_claim_receive($request,'family_test');
    $printer=surfside_kids_live_printer($record,$slug);
    if (is_wp_error($printer)) return $printer;
    // Do not consume an active slot while the printer is offline or blocked.
    if (!surfside_kids_live_recent_ready($record,$slug,$printer['profile'])) return surfside_kids_live_response();
    $t=surfside_kids_table_names();
    $rows=$wpdb->get_results($wpdb->prepare("SELECT i.id FROM {$t['print_intents']} i
        INNER JOIN {$t['sessions']} s ON s.id=i.session_id
        LEFT JOIN {$t['print_jobs']} j ON j.job_id=i.id
        WHERE i.printer_slug=%s AND i.profile=%s AND i.state='auto_pending' AND j.job_id IS NULL
        AND i.label_count BETWEEN 1 AND 9 AND i.created_at BETWEEN %s AND %s
        AND s.state<>'closed' AND s.closes_at>=UTC_TIMESTAMP()
        ORDER BY i.created_at ASC,i.id ASC LIMIT 10",$slug,$printer['profile'],gmdate('Y-m-d H:i:s',time()-600),gmdate('Y-m-d H:i:s')),ARRAY_A);
    if ($wpdb->last_error || !is_array($rows)) return surfside_kids_claim_error(503,'Family queue unavailable.');
    foreach ($rows as $candidate) {
        $promoted=surfside_kids_promote_family_test($candidate['id'],$record,true,$slug);
        // A failed validation leaves attendance and intent intact for staff review.
        // A concurrent promotion or synthetic job is resolved by the existing claim path.
        $active=surfside_kids_claim_read('printer_slug',$slug);
        if ($wpdb->last_error) return surfside_kids_claim_error(503,'Queue lookup unavailable.');
        if ($active) break;
    }
    return surfside_kids_live_claim_receive($request,'family_test');
}
function surfside_kids_family_result_receive($request) {
    return surfside_kids_live_result_receive($request,'family_test');
}

/** The scoped worker prepares raster bytes BEFORE asking for the one-time grant.
 * Exact JSON bytes bind the rendered payload to current locked source records.
 */
function surfside_kids_family_payload_receive($request) {
    return surfside_kids_family_payload_or_start($request,false);
}
function surfside_kids_family_start_receive($request) {
    return surfside_kids_family_payload_or_start($request,true);
}
function surfside_kids_family_payload_or_start($request,$start) {
    $record=surfside_kids_print_service_authenticate($request);
    if (is_wp_error($record)) return $record;
    $keys=array('protocol_version','printer_id','claim_id','job_id');
    if ($start) $keys[]='payload_sha256';
    $body=surfside_kids_claim_body($request,$keys);
    if (!$body || !surfside_kids_print_job_id_valid($body['job_id']) ||
        ($start && (!is_string($body['payload_sha256']) || !preg_match('/\A[0-9a-f]{64}\z/',$body['payload_sha256']))))
        return surfside_kids_claim_error(400,'Invalid family print request.');
    if (!in_array($body['printer_id'],$record['printers'],true)) return surfside_kids_claim_error(403,'Printer outside credential scope.');
    // Resolve ownership before reading any family records.
    global $wpdb;
    $row=surfside_kids_claim_read('job_id',$body['job_id']);
    if ($wpdb->last_error || !surfside_kids_live_owned($row,$body,$record,'family_test'))
        return surfside_kids_claim_error(409,'Claim identity conflict.');
    if ($start && $row['state']!=='claimed') return surfside_kids_live_response($row);
    if ($row['state']!=='claimed') return surfside_kids_claim_error(409,'Payload is not available.');
    return surfside_kids_with_family_print_context($body['job_id'],$record,
        static function($intent,$job,$json,$marker,$t) use($body,$record,$start) {
            global $wpdb;
            if (!surfside_kids_family_print_job_matches($job,$intent) ||
                !surfside_kids_live_owned($job,$body,$record,'family_test'))
                return surfside_kids_claim_error(409,'Claim identity conflict.');
            if ($job['state']!=='claimed') return $start?surfside_kids_live_response($job):
                surfside_kids_claim_error(409,'Payload is not available.');
            $created=strtotime($job['created_at'].' UTC');
            if ($created===false || $created>time() || time()-$created>600)
                return surfside_kids_claim_error(409,'Family test authorization expired. Cancel and review.');
            if (!$start) return rest_ensure_response(array('protocol_version'=>1,'job_id'=>$job['job_id'],
                'claim_id'=>$job['claim_id'],'payload_json'=>$json,'payload_sha256'=>hash('sha256',$json)));
            if (!hash_equals(hash('sha256',$json),$body['payload_sha256']) ||
                !surfside_kids_live_recent_ready($record,$job['printer_slug'],$job['profile']))
                return surfside_kids_claim_error(409,'Label data or printer readiness changed; do not send.');
            $changed=$wpdb->query($wpdb->prepare("UPDATE {$t['print_jobs']} SET state='sending',
                reason='live_send_granted',updated_at=%s WHERE job_id=%s AND state='claimed' AND kind='family_test'
                AND claim_id=%s AND claim_generation=%s AND dispatch_eligible=1 AND active_printer_id=%d
                AND label_count=%d AND @surfside_kids_registration=%s",
                gmdate('Y-m-d H:i:s'),$job['job_id'],$job['claim_id'],$record['generation'],
                (int)$job['printer_id'],(int)$job['label_count'],$marker));
            if ($changed!==1) return surfside_kids_claim_error(409,'Start authorization not confirmed; do not send.');
            $job['state']='sending';
            return surfside_kids_live_response($job,true);
        });
}

function surfside_kids_register_family_print_routes() {
    foreach (array('family-claim'=>'surfside_kids_family_claim_receive','family-payload'=>'surfside_kids_family_payload_receive',
        'family-start'=>'surfside_kids_family_start_receive','family-result'=>'surfside_kids_family_result_receive') as $route=>$callback) {
        register_rest_route('surfside/v1','/kids-print-service/'.$route,array(
            'methods'=>'POST','permission_callback'=>'surfside_kids_print_service_permission','callback'=>$callback));
    }
}
add_action('rest_api_init','surfside_kids_register_family_print_routes');

/** No names or claim codes in queue UI. Only explicit admin release of an unqueued request. */
function surfside_kids_family_print_requests_panel() {
    if (!surfside_kids_can_manage() || !surfside_kids_can_configure_module() || !is_ssl()) return;
    global $wpdb;
    $t=surfside_kids_table_names();
    $rows=$wpdb->get_results("SELECT i.id,i.printer_slug,i.label_count,i.created_at,i.state FROM {$t['print_intents']} i
        INNER JOIN {$t['sessions']} s ON s.id=i.session_id
        LEFT JOIN {$t['print_jobs']} j ON j.job_id=i.id
        WHERE i.state IN ('held','auto_pending','needs_printer') AND j.job_id IS NULL
        AND s.state<>'closed' AND s.closes_at>=UTC_TIMESTAMP()
        ORDER BY i.created_at DESC LIMIT 20",ARRAY_A);
    if ($wpdb->last_error || !is_array($rows) || !$rows) return;
    echo '<h3>Pending family test requests</h3>';
    foreach ($rows as $row) {
        if ($row['state']!=='held' || !surfside_kids_live_count_supported((int)$row['label_count'],'family_test')) {
            $status=$row['state']==='auto_pending' && surfside_kids_auto_intent_fresh($row)?'Waiting for printer':'Needs review';
            echo '<p>'.esc_html(($row['printer_slug'] ?? 'Unassigned printer').' · '.(int)$row['label_count'].' labels · '.$status.' · '.surfside_kids_local_timestamp($row['created_at'])).'</p>';
            continue;
        }
        echo '<form method="post" action="'.esc_url(surfside_kids_dashboard_url()).'">';
        surfside_kids_print_queue_form_fields('queue_family_test',$row['id']);
        echo '<p>'.esc_html($row['printer_slug'].' · '.(int)$row['label_count'].' labels · '.surfside_kids_local_timestamp($row['created_at'])).'</p>';
        echo '<button type="submit" name="confirm_live_test" value="1" class="surfside-staff-button">Authorize family test print</button></form>';
    }
}
