<?php
/** Non-printing claim/result protocol. Live dispatch is deliberately absent. */
if (!defined('ABSPATH')) { exit; }

const SURFSIDE_KIDS_PRINT_CLAIM_ROUTE = '/surfside/v1/kids-print-service/claim';
const SURFSIDE_KIDS_PRINT_RESULT_ROUTE = '/surfside/v1/kids-print-service/result';

function surfside_kids_claim_error($status,$message) {
    return new WP_Error('print_claim_error',$message,array('status'=>$status));
}

function surfside_kids_claim_read($column,$value) {
    global $wpdb;
    // No caller-controlled SQL identifiers.
    if (!in_array($column,array('job_id','claim_id','printer_slug'),true)) return null;
    $table = surfside_kids_table_names()['print_jobs'];
    $extra = $column === 'printer_slug' ? ' AND active_printer_id IS NOT NULL' : '';
    return $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE $column = %s$extra LIMIT 1",$value),ARRAY_A);
}

function surfside_kids_claim_body($request,$keys) {
    if (!$request->is_json_content_type() || strlen($request->get_body()) > 2048) return null;
    $body = $request->get_json_params();
    if (!is_array($body) || count($body) !== count($keys) || array_diff($keys,array_keys($body)) ||
        ($body['protocol_version'] ?? null) !== 1 ||
        !is_string($body['printer_id'] ?? null) || strlen($body['printer_id']) > 64 ||
        !preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/',$body['printer_id']) ||
        !surfside_kids_print_job_id_valid($body['claim_id'] ?? null)) return null;
    return $body;
}

function surfside_kids_claim_owned($row,$body,$record) {
    return is_array($row) && $row['kind'] === 'protocol_test' && (int)$row['dispatch_eligible'] === 0 &&
        $row['printer_slug'] === $body['printer_id'] && ($row['claim_id'] ?? null) === $body['claim_id'] &&
        ($row['claim_generation'] ?? null) === $record['generation'];
}

function surfside_kids_claim_response($row=null) {
    $job = $row === null ? null : array(
        'job_id'=>$row['job_id'],'claim_id'=>$row['claim_id'],'printer_id'=>$row['printer_slug'],
        'profile'=>$row['profile'],'kind'=>'protocol_test','label_count'=>(int)$row['label_count'],
        'state'=>$row['state'],'dispatch_eligible'=>false,
    );
    return rest_ensure_response(array('protocol_version'=>1,'dispatch_enabled'=>false,'job'=>$job));
}

function surfside_kids_print_claim_receive($request) {
    global $wpdb;
    $record = surfside_kids_print_service_authenticate($request);
    if (is_wp_error($record)) return $record;
    $body = surfside_kids_claim_body($request,array('protocol_version','printer_id','claim_id'));
    if (!$body) return surfside_kids_claim_error(400,'Invalid claim request.');
    if (!in_array($body['printer_id'],$record['printers'],true)) return surfside_kids_claim_error(403,'Printer outside credential scope.');

    // A retry after a lost response returns the same claim, even after terminal result.
    $prior = surfside_kids_claim_read('claim_id',$body['claim_id']);
    if ($wpdb->last_error) return surfside_kids_claim_error(503,'Claim lookup unavailable.');
    if ($prior) {
        return surfside_kids_claim_owned($prior,$body,$record) ?
            surfside_kids_claim_response($prior) : surfside_kids_claim_error(409,'Claim identity conflict.');
    }
    $printers = surfside_kids_print_service_printers($record);
    if ($printers === null) return surfside_kids_claim_error(503,'Printer configuration unavailable.');
    $printer = array_column($printers,null,'printer_id')[$body['printer_id']] ?? null;
    if (!$printer || !$printer['enabled'] || $printer['profile'] !== 'ql1110-dk1247') {
        return surfside_kids_claim_error(409,'Printer not eligible for a protocol test.');
    }
    $row = surfside_kids_claim_read('printer_slug',$body['printer_id']);
    if ($wpdb->last_error) return surfside_kids_claim_error(503,'Queue lookup unavailable.');
    if (!$row || $row['kind'] !== 'protocol_test' || (int)$row['dispatch_eligible'] !== 0) {
        return surfside_kids_claim_response();
    }
    if ($row['state'] !== 'queued' || ($row['claim_id'] ?? null) !== null ||
        $row['profile'] !== $printer['profile'] || (int)$row['label_count'] !== 1) {
        // Same claim may have raced the lookup above; resolve below without mutation.
        if (surfside_kids_claim_owned($row,$body,$record)) return surfside_kids_claim_response($row);
        return surfside_kids_claim_error(409,'Pending claim or configuration conflict.');
    }
    $table = surfside_kids_table_names()['print_jobs'];
    // Atomic compare-and-set: a different claimant or cancellation cannot win twice.
    $changed = $wpdb->update($table,array(
        'state'=>'claimed','claim_id'=>$body['claim_id'],'claim_generation'=>$record['generation'],
        'reason'=>'protocol_claimed','updated_at'=>gmdate('Y-m-d H:i:s'),
    ),array(
        'job_id'=>$row['job_id'],'state'=>'queued','kind'=>'protocol_test','dispatch_eligible'=>0,
        'claim_id'=>null,'active_printer_id'=>(int)$row['printer_id'],'profile'=>$printer['profile'],
    ),array('%s','%s','%s','%s','%s'),array('%s','%s','%s','%d','%s','%d','%s'));
    // Re-read by unique claim ID to resolve duplicate requests and lost races.
    $prior = surfside_kids_claim_read('claim_id',$body['claim_id']);
    if ($wpdb->last_error) return surfside_kids_claim_error(503,'Claim verification unavailable.');
    if (surfside_kids_claim_owned($prior,$body,$record)) return surfside_kids_claim_response($prior);
    return $changed === false ? surfside_kids_claim_error(503,'Claim could not be confirmed.') :
        surfside_kids_claim_error(409,'Claim changed; review queue.');
}

function surfside_kids_print_result_receive($request) {
    global $wpdb;
    $record = surfside_kids_print_service_authenticate($request);
    if (is_wp_error($record)) return $record;
    $body = surfside_kids_claim_body($request,array('protocol_version','printer_id','claim_id','job_id','outcome'));
    if (!$body || !surfside_kids_print_job_id_valid($body['job_id']) || $body['outcome'] !== 'simulated') {
        return surfside_kids_claim_error(400,'Only simulated results are supported.');
    }
    if (!in_array($body['printer_id'],$record['printers'],true)) return surfside_kids_claim_error(403,'Printer outside credential scope.');
    $row = surfside_kids_claim_read('job_id',$body['job_id']);
    if ($wpdb->last_error) return surfside_kids_claim_error(503,'Result lookup unavailable.');
    if (!surfside_kids_claim_owned($row,$body,$record)) return surfside_kids_claim_error(409,'Claim identity conflict.');
    if ($row['state'] === 'simulated') return surfside_kids_claim_response($row);
    if ($row['state'] !== 'claimed') return surfside_kids_claim_error(409,'Claim is no longer active.');
    $table = surfside_kids_table_names()['print_jobs'];
    $changed = $wpdb->update($table,array(
        'state'=>'simulated','active_printer_id'=>null,'reason'=>'protocol_simulated','updated_at'=>gmdate('Y-m-d H:i:s'),
    ),array(
        'job_id'=>$body['job_id'],'state'=>'claimed','kind'=>'protocol_test','dispatch_eligible'=>0,
        'claim_id'=>$body['claim_id'],'claim_generation'=>$record['generation'],
    ),array('%s','%d','%s','%s'),array('%s','%s','%s','%d','%s','%s'));
    $row = surfside_kids_claim_read('job_id',$body['job_id']);
    if ($wpdb->last_error) return surfside_kids_claim_error(503,'Result verification unavailable.');
    if (surfside_kids_claim_owned($row,$body,$record) && $row['state'] === 'simulated') return surfside_kids_claim_response($row);
    return $changed === false ? surfside_kids_claim_error(503,'Result could not be confirmed.') :
        surfside_kids_claim_error(409,'Claim changed; review queue.');
}

function surfside_kids_register_print_claim_routes() {
    foreach (array('claim'=>'surfside_kids_print_claim_receive','result'=>'surfside_kids_print_result_receive') as $route=>$callback) {
        register_rest_route('surfside/v1','/kids-print-service/'.$route,array(
            'methods'=>'POST','permission_callback'=>'surfside_kids_print_service_permission','callback'=>$callback,
        ));
    }
}
add_action('rest_api_init','surfside_kids_register_print_claim_routes');
