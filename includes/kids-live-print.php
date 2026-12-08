<?php
/** Explicit synthetic hardware tests. Separate from protocol-only claims. */
if (!defined('ABSPATH')) { exit; }

const SURFSIDE_KIDS_LIVE_CLAIM_ROUTE = '/surfside/v1/kids-print-service/live-claim';
const SURFSIDE_KIDS_LIVE_START_ROUTE = '/surfside/v1/kids-print-service/live-start';
const SURFSIDE_KIDS_LIVE_RESULT_ROUTE = '/surfside/v1/kids-print-service/live-result';

function surfside_kids_live_profile_supported($profile) {
    return in_array($profile,array('ql1110-dk1247','ql820nwbc-dk1234'),true);
}

function surfside_kids_live_count_supported($count,$kind='live_test') {
    return is_int($count) && in_array($kind,array('live_test','family_test'),true) &&
        $count >= 1 && $count <= ($kind==='family_test'?9:3);
}

function surfside_kids_live_test_status($row) {
    $labels = array('queued'=>'Queued — physical test','claimed'=>'Claimed — awaiting preflight',
        'sending'=>'Sending authorized — output not verified','submitted'=>'Submitted — awaiting IPP verification',
        'uncertain'=>'Uncertain — inspect printer; do not retry','completed'=>'Completed — IPP verified requested labels',
        'cancelled'=>'Cancelled before sending');
    return $labels[$row['state']] ?? 'Unknown physical test state';
}

function surfside_kids_cancel_live_test($id) {
    if (!surfside_kids_can_manage() || !surfside_kids_can_configure_module() || !is_ssl()) return 'denied';
    global $wpdb;
    $row = surfside_kids_print_job($id);
    if ($wpdb->last_error) return 'print_failed';
    if (!$row || !in_array($row['kind'],array('live_test','family_test'),true) || (int)$row['dispatch_eligible'] !== 1) return 'print_invalid';
    if ($row['state'] === 'cancelled') return 'print_cancelled';
    if (!in_array($row['state'],array('queued','claimed'),true)) return 'print_invalid';
    $changed = $wpdb->update(surfside_kids_table_names()['print_jobs'],array(
        'state'=>'cancelled','active_printer_id'=>null,'reason'=>'operator_cancelled_before_send',
        'updated_at'=>gmdate('Y-m-d H:i:s'),
    ),array('job_id'=>$id,'kind'=>$row['kind'],'dispatch_eligible'=>1,'state'=>$row['state']),
    array('%s','%d','%s','%s'),array('%s','%s','%d','%s'));
    return $changed === 1 ? 'print_cancelled' : 'print_failed';
}

function surfside_kids_live_owned($row,$body,$record,$kind='live_test') {
    return is_array($row) && $row['kind'] === $kind && (int)$row['dispatch_eligible'] === 1 &&
        surfside_kids_live_count_supported((int)$row['label_count'],$kind) && surfside_kids_live_profile_supported($row['profile']) &&
        $row['printer_slug'] === $body['printer_id'] && ($row['claim_id'] ?? null) === $body['claim_id'] &&
        ($row['claim_generation'] ?? null) === $record['generation'];
}

function surfside_kids_live_response($row=null,$send_granted=false) {
    $job = $row === null ? null : array(
        'job_id'=>$row['job_id'],'claim_id'=>$row['claim_id'],'printer_id'=>$row['printer_slug'],
        'profile'=>$row['profile'],'kind'=>$row['kind'],'label_count'=>(int)$row['label_count'],'state'=>$row['state'],
        'dispatch_eligible'=>true,
        'evidence'=>isset($row['live_evidence']) ? json_decode($row['live_evidence'],true) : null,
    );
    return rest_ensure_response(array('protocol_version'=>1,'live_test_only'=>true,
        'send_granted'=>$send_granted,'job'=>$job));
}

function surfside_kids_live_printer($record,$slug) {
    $printers = surfside_kids_print_service_printers($record);
    if ($printers === null) return surfside_kids_claim_error(503,'Printer configuration unavailable.');
    $printer = array_column($printers,null,'printer_id')[$slug] ?? null;
    if (!$printer || !$printer['enabled'] || !surfside_kids_live_profile_supported($printer['profile'])) {
        return surfside_kids_claim_error(409,'Printer is not eligible for a live test.');
    }
    return $printer;
}

function surfside_kids_live_claim_receive($request,$kind='live_test') {
    global $wpdb;
    $record = surfside_kids_print_service_authenticate($request);
    if (is_wp_error($record)) return $record;
    $body = surfside_kids_claim_body($request,array('protocol_version','printer_id','claim_id'));
    if (!$body) return surfside_kids_claim_error(400,'Invalid live claim request.');
    if (!in_array($body['printer_id'],$record['printers'],true)) return surfside_kids_claim_error(403,'Printer outside credential scope.');
    $prior = surfside_kids_claim_read('claim_id',$body['claim_id']);
    if ($wpdb->last_error) return surfside_kids_claim_error(503,'Claim lookup unavailable.');
    if ($prior) return surfside_kids_live_owned($prior,$body,$record,$kind) ?
        surfside_kids_live_response($prior) : surfside_kids_claim_error(409,'Claim identity conflict.');
    $printer = surfside_kids_live_printer($record,$body['printer_id']);
    if (is_wp_error($printer)) return $printer;
    $row = surfside_kids_claim_read('printer_slug',$body['printer_id']);
    if ($wpdb->last_error) return surfside_kids_claim_error(503,'Queue lookup unavailable.');
    if (!$row || $row['kind'] !== $kind || (int)$row['dispatch_eligible'] !== 1) return surfside_kids_live_response();
    if ($row['state'] !== 'queued' || ($row['claim_id'] ?? null) !== null ||
        $row['profile'] !== $printer['profile'] || !surfside_kids_live_count_supported((int)$row['label_count'],$kind)) {
        return surfside_kids_live_owned($row,$body,$record,$kind) ?
            surfside_kids_live_response($row) : surfside_kids_claim_error(409,'Pending physical claim or configuration conflict.');
    }
    $changed = $wpdb->update(surfside_kids_table_names()['print_jobs'],array(
        'state'=>'claimed','claim_id'=>$body['claim_id'],'claim_generation'=>$record['generation'],
        'reason'=>'live_claimed','updated_at'=>gmdate('Y-m-d H:i:s'),
    ),array('job_id'=>$row['job_id'],'state'=>'queued','kind'=>$kind,'dispatch_eligible'=>1,
        'claim_id'=>null,'active_printer_id'=>(int)$row['printer_id'],'profile'=>$printer['profile'],'label_count'=>(int)$row['label_count']),
    array('%s','%s','%s','%s','%s'),array('%s','%s','%s','%d','%s','%d','%s','%d'));
    $prior = surfside_kids_claim_read('claim_id',$body['claim_id']);
    if ($wpdb->last_error) return surfside_kids_claim_error(503,'Claim verification unavailable.');
    if (surfside_kids_live_owned($prior,$body,$record,$kind)) return surfside_kids_live_response($prior);
    return surfside_kids_claim_error($changed === false ? 503 : 409,'Live claim could not be confirmed.');
}

/** Fresh health is supplementary; the Mac must independently preflight immediately before sending. */
function surfside_kids_live_recent_ready($record,$slug,$profile='ql1110-dk1247') {
    $now = time();
    $health = get_option(SURFSIDE_KIDS_PRINT_HEALTH,false);
    return surfside_kids_recent_observation(surfside_kids_print_service_heartbeat_record($record),$now) &&
        is_array($health) && ($health['generation'] ?? '') === $record['generation'] &&
        surfside_kids_recent_observation($health['received_at'] ?? null,$now) &&
        ($health['printers'][$slug] ?? null) === array(
            'profile'=>$profile,'monitoring'=>'responding','blockers'=>array());
}

/** Only the original successful transition grants transmission. Replay NEVER grants again. */
function surfside_kids_live_start_receive($request) {
    global $wpdb;
    $record = surfside_kids_print_service_authenticate($request);
    if (is_wp_error($record)) return $record;
    $body = surfside_kids_claim_body($request,array('protocol_version','printer_id','claim_id','job_id'));
    if (!$body || !surfside_kids_print_job_id_valid($body['job_id'])) return surfside_kids_claim_error(400,'Invalid start request.');
    if (!in_array($body['printer_id'],$record['printers'],true)) return surfside_kids_claim_error(403,'Printer outside credential scope.');
    $row = surfside_kids_claim_read('job_id',$body['job_id']);
    if ($wpdb->last_error) return surfside_kids_claim_error(503,'Job lookup unavailable.');
    if (!surfside_kids_live_owned($row,$body,$record)) return surfside_kids_claim_error(409,'Claim identity conflict.');
    if ($row['state'] !== 'claimed') return surfside_kids_live_response($row);
    $printer = surfside_kids_live_printer($record,$body['printer_id']);
    if (is_wp_error($printer)) return $printer;
    if ($row['profile'] !== $printer['profile']) {
        return surfside_kids_claim_error(409,'Printer profile changed; cancel before sending.');
    }
    // Do not print a forgotten test hours or days after someone authorized it.
    $created = strtotime($row['created_at'].' UTC');
    if ($created === false || $created > time() || time()-$created > 600) {
        return surfside_kids_claim_error(409,'Physical test authorization expired; cancel before sending and create a fresh test.');
    }
    if (!surfside_kids_live_recent_ready($record,$body['printer_id'],$printer['profile'])) {
        return surfside_kids_claim_error(409,'Recent ready observation required before sending.');
    }
    $changed = $wpdb->update(surfside_kids_table_names()['print_jobs'],array(
        'state'=>'sending','reason'=>'live_send_granted','updated_at'=>gmdate('Y-m-d H:i:s'),
    ),array('job_id'=>$body['job_id'],'state'=>'claimed','kind'=>'live_test','dispatch_eligible'=>1,
        'claim_id'=>$body['claim_id'],'claim_generation'=>$record['generation'],'active_printer_id'=>(int)$row['printer_id'],'profile'=>$printer['profile'],'label_count'=>(int)$row['label_count']),
    array('%s','%s','%s'),array('%s','%s','%s','%d','%s','%s','%d','%s','%d'));
    $row = surfside_kids_claim_read('job_id',$body['job_id']);
    if ($wpdb->last_error || $changed === false) return surfside_kids_claim_error(503,'Start authorization could not be confirmed; do not send.');
    if (!surfside_kids_live_owned($row,$body,$record)) return surfside_kids_claim_error(409,'Claim changed; do not send.');
    return surfside_kids_live_response($row,$changed === 1 && $row['state'] === 'sending');
}

function surfside_kids_live_uuid($value) {
    return is_string($value) && preg_match('/\Aurn:uuid:[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i',$value) === 1;
}

/** Structured authenticated agent evidence, not an independent printer query by WordPress. */
function surfside_kids_live_evidence($evidence,$claim_id,$outcome,$label_count=1,$kind='live_test') {
    if (!surfside_kids_live_count_supported($label_count,$kind)) return null;
    if ($outcome === 'uncertain') return $evidence === null ? array() : null;
    $keys = array('printer_uuid','ipp_job_id','ipp_job_uuid','ipp_job_name','job_state','job_state_reasons','impressions_completed');
    if (!is_array($evidence) || count($evidence) !== count($keys) || array_diff($keys,array_keys($evidence)) ||
        !surfside_kids_live_uuid($evidence['printer_uuid']) || !surfside_kids_live_uuid($evidence['ipp_job_uuid']) ||
        !is_int($evidence['ipp_job_id']) || $evidence['ipp_job_id'] < 1 || $evidence['ipp_job_id'] > 2147483647 ||
        $evidence['ipp_job_name'] !== 'surfside-'.$claim_id) return null;
    if ($outcome === 'completed') {
        if ($evidence['job_state'] !== 'completed' || $evidence['job_state_reasons'] !== 'job-completed-successfully' ||
            $evidence['impressions_completed'] !== $label_count) return null;
    } elseif ($outcome === 'submitted') {
        if (!in_array($evidence['job_state'],array('pending','pending-held','processing','processing-stopped'),true) ||
            !is_string($evidence['job_state_reasons']) || !preg_match('/\A[a-z0-9-]+(?:,[a-z0-9-]+)*\z/',$evidence['job_state_reasons']) ||
            strlen($evidence['job_state_reasons']) > 255 ||
            ($evidence['impressions_completed'] !== null && (!is_int($evidence['impressions_completed']) || $evidence['impressions_completed'] < 0 || $evidence['impressions_completed'] > $label_count))) return null;
    } else return null;
    $ordered = array();
    foreach ($keys as $key) $ordered[$key] = $evidence[$key];
    return $ordered;
}

function surfside_kids_live_result_receive($request,$kind='live_test') {
    global $wpdb;
    $record = surfside_kids_print_service_authenticate($request);
    if (is_wp_error($record)) return $record;
    $body = surfside_kids_claim_body($request,array('protocol_version','printer_id','claim_id','job_id','outcome','evidence'));
    if (!$body || !surfside_kids_print_job_id_valid($body['job_id']) ||
        !in_array($body['outcome'],array('submitted','completed','uncertain'),true)) return surfside_kids_claim_error(400,'Invalid live result.');
    if (!in_array($body['printer_id'],$record['printers'],true)) return surfside_kids_claim_error(403,'Printer outside credential scope.');
    $row = surfside_kids_claim_read('job_id',$body['job_id']);
    if ($wpdb->last_error) return surfside_kids_claim_error(503,'Result lookup unavailable.');
    if (!surfside_kids_live_owned($row,$body,$record,$kind)) return surfside_kids_claim_error(409,'Claim identity conflict.');
    $evidence = surfside_kids_live_evidence($body['evidence'],$body['claim_id'],$body['outcome'],(int)$row['label_count'],$kind);
    if ($evidence === null) return surfside_kids_claim_error(400,'Invalid IPP evidence.');
    $target = $body['outcome'];
    $previous = isset($row['live_evidence']) ? json_decode($row['live_evidence'],true) : null;
    if ($target !== 'uncertain' && is_array($previous)) {
        foreach (array('printer_uuid','ipp_job_id','ipp_job_uuid','ipp_job_name') as $key) {
            if (($previous[$key] ?? null) !== $evidence[$key]) return surfside_kids_claim_error(409,'IPP identity conflict.');
        }
        if (is_int($previous['impressions_completed'] ?? null) &&
            (!is_int($evidence['impressions_completed']) || $evidence['impressions_completed'] < $previous['impressions_completed'])) {
            return surfside_kids_claim_error(409,'IPP count conflict.');
        }
    }
    if ($target === 'uncertain') $evidence = $previous;
    if ($row['state'] === $target && $previous === $evidence) return surfside_kids_live_response($row);
    $allowed = array('sending'=>array('submitted','uncertain','completed'),
        'submitted'=>array('submitted','uncertain','completed'),'uncertain'=>array('completed'));
    if (!in_array($target,$allowed[$row['state']] ?? array(),true)) return surfside_kids_claim_error(409,'Invalid live result transition.');
    $encoded = $evidence === null ? null : wp_json_encode($evidence);
    if ($evidence !== null && !is_string($encoded)) return surfside_kids_claim_error(503,'Evidence encoding failed.');
    $changed = $wpdb->update(surfside_kids_table_names()['print_jobs'],array(
        'state'=>$target,'active_printer_id'=>$target === 'completed' ? null : (int)$row['printer_id'],
        'live_evidence'=>$encoded,'reason'=>$target === 'completed' ? 'ipp_verified_output' : 'live_'.$target,
        'updated_at'=>gmdate('Y-m-d H:i:s'),
    ),array('job_id'=>$body['job_id'],'state'=>$row['state'],'kind'=>$kind,'dispatch_eligible'=>1,
        'claim_id'=>$body['claim_id'],'claim_generation'=>$record['generation'],'live_evidence'=>$row['live_evidence'] ?? null,'label_count'=>(int)$row['label_count']),
    array('%s','%d','%s','%s','%s'),array('%s','%s','%s','%d','%s','%s','%s','%d'));
    $row = surfside_kids_claim_read('job_id',$body['job_id']);
    if ($wpdb->last_error || $changed === false) return surfside_kids_claim_error(503,'Result verification unavailable.');
    if (surfside_kids_live_owned($row,$body,$record,$kind) && $row['state'] === $target &&
        ($row['live_evidence'] ?? null) === $encoded) return surfside_kids_live_response($row);
    return surfside_kids_claim_error(409,'Result changed; reconcile without resending.');
}

function surfside_kids_register_live_print_routes() {
    foreach (array('live-claim'=>'surfside_kids_live_claim_receive','live-start'=>'surfside_kids_live_start_receive',
        'live-result'=>'surfside_kids_live_result_receive') as $route=>$callback) {
        register_rest_route('surfside/v1','/kids-print-service/'.$route,array(
            'methods'=>'POST','permission_callback'=>'surfside_kids_print_service_permission','callback'=>$callback,
        ));
    }
}
add_action('rest_api_init','surfside_kids_register_live_print_routes');
