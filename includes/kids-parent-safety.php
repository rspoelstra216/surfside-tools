<?php
/** Parent safety preview: scoped to the currently authorized test children. */
if (!defined('ABSPATH')) { exit; }

function surfside_kids_parent_safety_actions() {
    return array('add_authorized_person','add_restricted_person','edit_pickup','external_pickup',
        'restrict_pickup','request_restriction_removal','sms_consent');
}

/** Internal context only. Never serialize this profile to a client. */
function surfside_kids_parent_safety_context($hash) {
    global $wpdb;
    $t=surfside_kids_family_table_names();
    $account=surfside_kids_parent_account($hash);
    if ($wpdb->last_error || !$account || $account['state']!=='active') return null;
    $parent=surfside_kids_parent_profile($hash);
    if (is_wp_error($parent) || ($parent['status'] ?? '')!=='registered' || $parent['family']['id']!==$account['family_id']) return null;
    $family=$account['family_id'];
    // Restrict the safety repository to authorized children, even if other household members exist.
    $care=array_fill_keys(array_column($parent['children'],'id'),null);
    $safety=surfside_kids_safety_read_internal($family,$care);
    $pickup=surfside_kids_test_family_pickup_internal($family);
    if ($safety===null || $pickup===null || !in_array($account['guardian_id'],$safety['guardians'],true)) return null;
    $guardians=$wpdb->get_results($wpdb->prepare("SELECT g.id,g.first_name,g.last_name FROM {$t['family_guardians']} m
        INNER JOIN {$t['guardians']} g ON g.id=m.guardian_id WHERE m.family_id=%s ORDER BY g.last_name,g.first_name,g.id LIMIT 101",$family),ARRAY_A);
    if ($wpdb->last_error || !is_array($guardians) || count($guardians)>100) return null;
    // Only the signed-in guardian's own contact is needed for consent.
    foreach ($guardians as &$g) {
        $g=array_intersect_key($g,array('id'=>true,'first_name'=>true,'last_name'=>true));
        if ($g['id']===$account['guardian_id']) $g['phone']=$parent['contact']['phone'];
    }
    unset($g);
    $current=surfside_kids_parent_account($hash);
    if ($wpdb->last_error || $current!==$account) return null;
    return array('account'=>$account,'parent'=>$parent,'guardians'=>$guardians,'safety'=>$safety,
        'pickup'=>array_intersect_key($pickup,$care),'care'=>$care);
}

/** Minimal child-specific projection. Never expose restriction notes, other contact details, or actor IDs. */
function surfside_kids_parent_safety_view($ctx) {
    $account=$ctx['account']; $self=$account['guardian_id']; $children=array();
    foreach ($ctx['parent']['children'] as $child) {
        $cid=$child['id']; $people=array();
        foreach ($ctx['guardians'] as $g) {
            if (!in_array($g['id'],$ctx['safety']['guardians'],true)) continue;
            $people[$g['id']]=array('id'=>$g['id'],'name'=>trim($g['first_name'].' '.$g['last_name']),'type'=>'guardian',
                'self'=>$g['id']===$self,'relationship'=>'');
        }
        foreach ($ctx['safety']['events']['person'][$cid] ?? array() as $id=>$person)
            $people[$id]=array('id'=>$id,'name'=>$person['details']['name'],'type'=>'external','self'=>false,
                'relationship'=>$person['details']['relationship'] ?? '');
        foreach ($people as $id=>&$p) {
            $external=$p['type']==='external';
            $grant=$external ? surfside_kids_safety_event($ctx,'external_pickup',$cid,$id) : surfside_kids_pickup_record($ctx,$id,$cid);
            $restriction=surfside_kids_safety_event($ctx,'restriction',$cid,$id);
            $p['restricted']=surfside_kids_safety_restricted($ctx,$cid,$id);
            $p['restriction_state']=$restriction['state'] ?? '';
            $p['authorized']=!$p['restricted'] && ($grant['state'] ?? '')==='granted';
            // Version counters avoid exposing notes while detecting stale permissions.
            $p['grant_revision']=(int)($grant['revision'] ?? 0);
            $p['restriction_revision']=(int)($restriction['revision'] ?? 0);
        }
        unset($p);
        ksort($people);
        $people=array_values($people);
        $children[]=array('id'=>$cid,'people'=>$people,'revision'=>surfside_kids_family_revision($people));
    }
    $sms=surfside_kids_safety_event($ctx,'sms','',$self);
    $phone=$ctx['parent']['contact']['phone'];
    $accepted=($sms['state'] ?? '')==='granted';
    $current=$accepted && ($sms['details']['version'] ?? '')===surfside_kids_sms_version() && ($sms['details']['phone'] ?? '')===$phone;
    $consent=array('state'=>$current?'accepted':($accepted?'update_needed':'not_accepted'),'phone'=>$phone,
        'version'=>surfside_kids_sms_version(),'disclosure'=>surfside_kids_sms_disclosure(),
        'event_revision'=>(int)($sms['revision'] ?? 0));
    $consent['revision']=surfside_kids_family_revision($consent);
    return array('children'=>$children,'consent'=>$consent,'relationships'=>surfside_kids_relationship_options());
}

function surfside_kids_parent_safety_read($hash) {
    $ctx=surfside_kids_parent_safety_context($hash);
    return $ctx===null ? surfside_kids_parent_error('denied',403) : surfside_kids_parent_safety_view($ctx);
}

function surfside_kids_parent_safety_update($hash,$raw) {
    if (!is_array($raw) || !in_array($raw['action'] ?? null,surfside_kids_parent_safety_actions(),true) ||
        !is_string($raw['revision'] ?? null) || !preg_match('/\A[0-9a-f]{64}\z/',$raw['revision']) ||
        !is_array($raw['profile'] ?? null)) return surfside_kids_parent_error('invalid',400);
    $action=$raw['action']; $child=$raw['child_id'] ?? ''; $subject=$raw['subject_id'] ?? ''; $fields=$raw['profile'];
    $sms=$action==='sms_consent'; $add=in_array($action,array('add_authorized_person','add_restricted_person'),true);
    if ($sms ? ($child!=='' || $subject!=='') : (!surfside_kids_family_id_valid($child) ||
        ($add ? $subject!=='' : !surfside_kids_family_id_valid($subject)))) return surfside_kids_parent_error('invalid',400);
    global $wpdb;
    $t=surfside_kids_family_table_names(); $old=$wpdb->suppress_errors(true); $transaction=false;
    try {
        $account=surfside_kids_parent_account($hash);
        if ($wpdb->last_error || !$account || $account['state']!=='active') return surfside_kids_parent_error('denied',403);
        $family=$account['family_id']; $self=$account['guardian_id'];
        if (!surfside_kids_family_id_valid($family) || !surfside_kids_family_id_valid($self)) return surfside_kids_parent_error('denied',403);
        $marker=bin2hex(random_bytes(16));
        if ($wpdb->query($wpdb->prepare('SET @surfside_kids_registration = %s',$marker))===false ||
            $wpdb->query('START TRANSACTION')===false) return surfside_kids_parent_error('failed',503);
        $transaction=true;
        $locked=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['families']} WHERE id=%s AND is_test=1 AND @surfside_kids_registration=%s FOR UPDATE",$family,$marker));
        if ($wpdb->last_error || $locked!==$family) return surfside_kids_parent_error('denied',403);
        $bound=$wpdb->get_row($wpdb->prepare("SELECT uid_hash,family_id,guardian_id,state FROM {$t['parent_accounts']} WHERE uid_hash=%s FOR UPDATE",$hash),ARRAY_A);
        if ($wpdb->last_error || $bound!==$account ||
            !surfside_kids_family_exclusive_member($t['family_guardians'],'guardian_id',$self,$family)) return surfside_kids_parent_error('denied',403);
        $ctx=surfside_kids_parent_safety_context($hash);
        if ($ctx===null || $ctx['account']!==$account) return surfside_kids_parent_error('denied',403);
        $view=surfside_kids_parent_safety_view($ctx);
        if ($sms) {
            $subject=$self;
            $revision=$view['consent']['revision'];
        } else {
            $row=surfside_kids_family_edit_row($view,'children',$child);
            if (!$row || !surfside_kids_family_exclusive_member($t['family_children'],'child_id',$child,$family))
                return surfside_kids_parent_error('denied',403);
            $revision=$row['revision'];
            // Parent cannot alter their own pickup or management status.
            if (!$add && $subject===$self) return surfside_kids_parent_error('denied',403);
        }
        if (!hash_equals($revision,$raw['revision'])) return surfside_kids_parent_error('stale',409);
        if ($add) $subject=bin2hex(random_bytes(16));
        $guardian=in_array($subject,$ctx['safety']['guardians'],true);
        $external=surfside_kids_safety_event($ctx,'person',$child,$subject)!==null;
        if (!$sms && !$add && (!$guardian && !$external)) return surfside_kids_parent_error('denied',403);
        if ($guardian && !surfside_kids_family_exclusive_member($t['family_guardians'],'guardian_id',$subject,$family)) return surfside_kids_parent_error('denied',403);
        $kind=surfside_kids_safety_kind($action);
        if ($action==='edit_pickup') {
            if (!$guardian || !surfside_kids_pickup_state_valid($fields['state'] ?? null) ||
                ($fields['state']==='granted' && surfside_kids_safety_restricted($ctx,$child,$subject))) return surfside_kids_parent_error('invalid',400);
            $current=surfside_kids_pickup_record($ctx,$subject,$child);
            $next=(int)($current['revision'] ?? 0)+1;
            if ($next>2147483647 || !surfside_kids_family_insert($t['pickup_events'],array(
                'child_id'=>$child,'guardian_id'=>$subject,'revision'=>$next,'state'=>$fields['state'],
                'actor_user_id'=>0,'actor_firebase_hash'=>$hash,'recorded_at'=>gmdate('Y-m-d H:i:s')),$marker))
                return surfside_kids_parent_error('failed',503);
        } else {
            if ($action==='external_pickup' && !$external) return surfside_kids_parent_error('invalid',400);
            if ($sms && ($fields['state'] ?? '')==='granted') {
                if (($fields['attest'] ?? null)!==true) return surfside_kids_parent_error('invalid',400);
                $fields['attest']='1'; // existing staff validator expects the form representation
            }
            $current=surfside_kids_safety_event($ctx,$kind,$child,$subject);
            $transition=surfside_kids_safety_transition($ctx,$action,$child,$subject,$fields);
            if ($transition===null) return surfside_kids_parent_error('invalid',400);
            list($state,$details)=$transition;
            if ($sms) $details['source']='parent_self_service';
            if ($action==='restrict_pickup' && !surfside_kids_safety_revoke_grants($ctx,$family,$child,$subject,$external,$marker,$hash))
                return surfside_kids_parent_error('failed',503);
            if (!surfside_kids_safety_append($family,$child,$subject,$kind,$current,$state,$details,$marker,$hash))
                return surfside_kids_parent_error('failed',503);
            if ($action==='add_authorized_person' &&
                !surfside_kids_safety_append($family,$child,$subject,'external_pickup',null,'granted',array(),$marker,$hash))
                return surfside_kids_parent_error('failed',503);
            if ($action==='add_restricted_person' &&
                !surfside_kids_safety_append($family,$child,$subject,'restriction',null,'active',
                    array('note'=>surfside_kids_care_text($fields['note'],1500)),$marker,$hash))
                return surfside_kids_parent_error('failed',503);
        }
        $audit=bin2hex(random_bytes(16));
        if (!surfside_kids_family_insert($t['family_audit'],array('id'=>$audit,'family_id'=>$family,'action'=>'parent_'.$action,
            'subject_id'=>$subject,'child_id'=>$child,'actor_user_id'=>0,'actor_firebase_hash'=>$hash,'recorded_at'=>gmdate('Y-m-d H:i:s')),$marker) ||
            $wpdb->query('COMMIT')===false) return surfside_kids_parent_error('failed',503);
        $transaction=false;
        if (!surfside_kids_family_audit_confirm($family,$audit)) return surfside_kids_parent_error('failed',503);
        return surfside_kids_parent_safety_read($hash);
    } finally {
        if ($transaction) $wpdb->query('ROLLBACK');
        $wpdb->query('SET @surfside_kids_registration = NULL');
        $wpdb->suppress_errors($old);
    }
}

function surfside_kids_parent_safety_route($request) {
    $claims=surfside_kids_parent_identity($request);
    if (is_wp_error($claims)) return $claims;
    $hash=surfside_kids_parent_uid_hash($claims);
    if ($request->get_method()==='GET') return rest_ensure_response(surfside_kids_parent_safety_read($hash));
    if ($request->get_method()!=='PATCH' || strlen($request->get_body())>32768) return surfside_kids_parent_error('invalid',400);
    return rest_ensure_response(surfside_kids_parent_safety_update($hash,$request->get_json_params()));
}
add_action('rest_api_init',function(){
    register_rest_route('surfside/v1','/kids-family/safety',array(
        'methods'=>array('GET','PATCH'),'permission_callback'=>function($request){
            $claims=surfside_kids_parent_identity($request);
            return is_wp_error($claims)?$claims:true;
        },'callback'=>'surfside_kids_parent_safety_route'));
});
