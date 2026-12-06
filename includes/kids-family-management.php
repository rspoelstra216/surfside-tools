<?php
/** Test-only profile management. No account linking, deletion or merging. */
if (!defined('ABSPATH')) { exit; }

function surfside_kids_family_edit_actions() {
    return array_merge(array('rename_family','edit_guardian','edit_child','add_guardian','add_child','edit_relationship','edit_care','edit_pickup'),surfside_kids_safety_actions());
}

function surfside_kids_family_edit_nonce_action($action,$family,$person,$child,$revision) {
    return 'surfside_kids_family_edit_'.$action.'_'.$family.'_'.$person.'_'.$child.'_'.$revision;
}

/** Stable optimistic revision for a single displayed profile or relationship. */
function surfside_kids_family_revision($row) {
    return hash('sha256',json_encode($row,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
}

function surfside_kids_family_edit_row($profile,$kind,$id) {
    foreach ($profile[$kind] as $row) if ($row['id'] === $id) return $row;
    return null;
}

function surfside_kids_family_relationship_row($profile,$guardian,$child) {
    foreach ($profile['relationships'] as $row) {
        if ($row['guardian_id'] === $guardian && $row['child_id'] === $child) return $row;
    }
    return null;
}

/** A child or adult shared with another household needs a separate reviewed workflow. */
function surfside_kids_family_exclusive_member($table,$column,$id,$family) {
    global $wpdb;
    $rows = $wpdb->get_col($wpdb->prepare("SELECT family_id FROM $table WHERE $column=%s FOR UPDATE",$id));
    return !$wpdb->last_error && is_array($rows) && $rows === array($family);
}

/** Session marker prevents wpdb's reconnect retry from writing outside the transaction. */
function surfside_kids_family_edit_update($table,$fields,$where,$marker) {
    global $wpdb;
    $args=array(); $sets=array(); $conditions=array();
    foreach ($fields as $key=>$value) {
        if ($value === null) $sets[]="$key=NULL";
        else { $sets[]="$key=".(is_int($value)?'%d':'%s'); $args[]=$value; }
    }
    foreach ($where as $key=>$value) { $conditions[]="$key=%s"; $args[]=$value; }
    $args[]=$marker;
    $sql="UPDATE $table SET ".implode(',',$sets)." WHERE ".implode(' AND ',$conditions)." AND @surfside_kids_registration=%s";
    $result=$wpdb->query($wpdb->prepare($sql,...$args));
    return $result === 0 || $result === 1;
}

/** Compare DB strings/integers consistently without treating NULL as an empty string. */
function surfside_kids_family_values_match($row,$fields) {
    if (!is_array($row)) return false;
    foreach ($fields as $key=>$value) {
        if (!array_key_exists($key,$row)) return false;
        if ($value === null || $row[$key] === null) {
            if ($value !== $row[$key]) return false;
        } elseif ((string)$value !== (string)$row[$key]) return false;
    }
    return true;
}

function surfside_kids_family_edit_target($profile,$action,$person,$child) {
    if ($action === 'rename_family') return $profile['family'];
    if ($action === 'edit_care') return $profile['care'][$person] ?? null;
    if ($action === 'edit_pickup') return surfside_kids_pickup_record($profile,$person,$child);
    if (in_array($action,array('edit_guardian','add_guardian'),true)) return surfside_kids_family_edit_row($profile,'guardians',$person);
    if (in_array($action,array('edit_child','add_child'),true)) return surfside_kids_family_edit_row($profile,'children',$person);
    return surfside_kids_family_relationship_row($profile,$person,$child);
}

function surfside_kids_family_manage($action,$family,$person,$child,$revision,$raw) {
    if (!surfside_kids_family_access()) return 'family_denied';
    if (in_array($action,surfside_kids_safety_actions(),true)) return surfside_kids_safety_manage($action,$family,$person,$child,$revision,$raw);
    if (!in_array($action,surfside_kids_family_edit_actions(),true) || !surfside_kids_family_id_valid($family) ||
        !is_string($revision) || !preg_match('/\A[0-9a-f]{64}\z/',$revision) || !is_array($raw)) return 'family_invalid';
    if (($action === 'rename_family' ? $person !== '' : !surfside_kids_family_id_valid($person)) ||
        (in_array($action,array('edit_relationship','edit_pickup'),true) ? !surfside_kids_family_id_valid($child) : $child !== '')) return 'family_invalid';
    if ($action === 'rename_family') {
        $name=surfside_kids_family_text($raw['name'] ?? null,120,true);
        $fields=$name === null ? null : array('name'=>$name);
    } elseif (in_array($action,array('edit_guardian','add_guardian'),true)) $fields=surfside_kids_guardian_fields($raw);
    elseif (in_array($action,array('edit_child','add_child'),true)) $fields=surfside_kids_child_fields($raw);
    elseif ($action === 'edit_care') $fields=surfside_kids_care_fields($raw);
    elseif ($action === 'edit_pickup') $fields=surfside_kids_pickup_state_valid($raw['state'] ?? null) ? array('state'=>$raw['state']) : null;
    else {
        $relationship=$raw['relationship'] ?? null;
        // Blank means no new relationship, not an implicit unlink. Existing
        // descriptive relationships may be changed but not deleted here.
        $fields=surfside_kids_relationship_valid($relationship) && $relationship !== '' ? array('relationship'=>$relationship) : null;
    }
    if ($fields === null) return 'family_invalid';

    global $wpdb;
    $t=surfside_kids_family_table_names();
    $old=$wpdb->suppress_errors(true);
    $transaction=false;
    $add=in_array($action,array('add_guardian','add_child'),true);
    $guardian=in_array($action,array('add_guardian','edit_guardian'),true);
    $kind=$guardian ? 'guardians' : 'children';
    $members=$guardian ? 'family_guardians' : 'family_children';
    $column=$guardian ? 'guardian_id' : 'child_id';
    try {
        $marker=bin2hex(random_bytes(16));
        if ($wpdb->query($wpdb->prepare('SET @surfside_kids_registration = %s',$marker)) === false ||
            $wpdb->query('START TRANSACTION') === false) return 'family_failed';
        $transaction=true;
        // Serialize all management operations in this household. Test scope
        // checked before any people or relationships are read or written.
        $locked=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['families']} WHERE id=%s AND is_test=1 AND @surfside_kids_registration=%s FOR UPDATE",$family,$marker));
        if ($wpdb->last_error || $locked !== $family) return 'family_failed';
        $profile=surfside_kids_test_family_profile($family);
        if ($profile === null) return 'family_failed';
        $current=surfside_kids_family_edit_target($profile,$action,$person,$child);
        if ($add && $current !== null) return 'family_duplicate';
        if (!hash_equals(surfside_kids_family_revision($current),$revision)) return 'family_stale';
        if (!$add && !in_array($action,array('edit_relationship','edit_care','edit_pickup'),true) && $current === null) return 'family_failed';
        if ($action === 'edit_care') {
            if (surfside_kids_family_edit_row($profile,'children',$person) === null) return 'family_failed';
            if (!array_key_exists($person,$profile['care']) || !surfside_kids_family_exclusive_member($t['family_children'],'child_id',$person,$family)) return 'family_shared';
        }
        if (in_array($action,array('edit_guardian','edit_child'),true) &&
            !surfside_kids_family_exclusive_member($t[$members],$column,$person,$family)) return 'family_shared';
        if (in_array($action,array('edit_relationship','edit_pickup'),true)) {
            if (surfside_kids_family_edit_row($profile,'guardians',$person) === null ||
                surfside_kids_family_edit_row($profile,'children',$child) === null) return 'family_failed';
            if (!surfside_kids_family_exclusive_member($t['family_guardians'],'guardian_id',$person,$family) ||
                !surfside_kids_family_exclusive_member($t['family_children'],'child_id',$child,$family)) return 'family_shared';
        }
        if (in_array($action,array('edit_child','add_child'),true) && $fields['preferred_group_id'] !== null) {
            $groups=surfside_kids_groups();
            if ($groups === null) return 'family_failed';
            $allowed=false;
            foreach ($groups as $group) if ((int)$group['id'] === $fields['preferred_group_id'] &&
                ((int)$group['enabled'] === 1 || (!$add && (string)$current['preferred_group_id'] === (string)$fields['preferred_group_id']))) $allowed=true;
            if (!$allowed) return 'family_invalid';
        }
        if ($action === 'edit_pickup' && $fields['state']==='granted' && surfside_kids_safety_restricted($profile,$child,$person)) return 'family_invalid';
        if (in_array($action,array('add_guardian','edit_guardian'),true) &&
            !surfside_kids_safety_guardian_name_available($profile,$person,$fields)) return 'family_invalid';
        if ($action === 'edit_guardian' && !surfside_kids_sms_phone_change($profile,$family,$person,$fields['phone'],$marker)) return 'family_failed';
        if ($action === 'edit_pickup' && ($current['state'] ?? 'revoked') === $fields['state']) return 'family_saved';
        $now=gmdate('Y-m-d H:i:s');
        if ($add) {
            if (count($profile[$kind]) >= 100) return 'family_limit';
            if (!surfside_kids_family_insert($t[$kind],array('id'=>$person)+$fields+array('created_at'=>$now,'updated_at'=>$now),$marker) ||
                !surfside_kids_family_insert($t[$members],array('family_id'=>$family,$column=>$person,'created_at'=>$now),$marker)) return 'family_failed';
        } elseif ($action === 'edit_pickup') {
            // Append only. The household lock serializes revisions for eligible
            // pairs; the composite primary key prevents duplicate revisions.
            $next=(int)($current['revision'] ?? 0)+1;
            if ($next < 1 || $next > 2147483647) return 'family_failed';
            $fields+=array('revision'=>$next,'actor_user_id'=>(int)get_current_user_id(),'recorded_at'=>$now);
            if (!surfside_kids_family_insert($t['pickup_events'],array('child_id'=>$child,'guardian_id'=>$person)+$fields,$marker)) return 'family_failed';
        } elseif ($action === 'edit_care') {
            $key=array('child_id'=>$person);
            $fields['updated_by_user_id']=(int)get_current_user_id();
            $fields['updated_at']=$now;
            if ($current === null) {
                if (!surfside_kids_family_insert($t['child_care'],$key+$fields+array('created_at'=>$now),$marker)) return 'family_failed';
            } elseif (!surfside_kids_family_edit_update($t['child_care'],$fields,$key,$marker)) return 'family_failed';
        } elseif ($action === 'edit_relationship') {
            $key=array('guardian_id'=>$person,'child_id'=>$child);
            if ($current === null) {
                if (!surfside_kids_family_insert($t['child_guardians'],$key+$fields+array('created_at'=>$now,'updated_at'=>$now),$marker)) return 'family_failed';
            } elseif (!surfside_kids_family_edit_update($t['child_guardians'],$fields+array('updated_at'=>$now),$key,$marker)) return 'family_failed';
        } else {
            $table=$action === 'rename_family' ? $t['families'] : $t[$kind];
            $key=array('id'=>$action === 'rename_family' ? $family : $person);
            if (!surfside_kids_family_edit_update($table,$fields+array('updated_at'=>$now),$key,$marker)) return 'family_failed';
        }
        $audit=surfside_kids_family_audit_append($family,$action,$person,$child,$marker);
        if ($audit===null || $wpdb->query('COMMIT') === false) return 'family_failed';
        $transaction=false;
        $confirmed=surfside_kids_test_family_profile($family);
        if (!surfside_kids_family_audit_confirm($family,$audit) || $confirmed === null || !surfside_kids_family_values_match(surfside_kids_family_edit_target($confirmed,$action,$person,$child),$fields)) return 'family_failed';
        return $add ? 'family_person_added' : 'family_saved';
    } finally {
        if ($transaction) $wpdb->query('ROLLBACK');
        $wpdb->query('SET @surfside_kids_registration = NULL');
        $wpdb->suppress_errors($old);
    }
}

function surfside_kids_handle_family_manage() {
    if (!surfside_kids_family_access()) wp_die('Access denied.','',array('response'=>403));
    $values=array();
    foreach (array('family_edit_action','family_id','person_id','child_id','family_revision','surfside_kids_family_nonce') as $key) {
        if (!isset($_POST[$key]) || !is_string($_POST[$key])) wp_die('Invalid request.','',array('response'=>400));
        $values[]=wp_unslash($_POST[$key]);
    }
    list($action,$family,$person,$child,$revision,$nonce)=$values;
    if (!in_array($action,surfside_kids_family_edit_actions(),true) || !surfside_kids_family_id_valid($family) ||
        !wp_verify_nonce($nonce,surfside_kids_family_edit_nonce_action($action,$family,$person,$child,$revision))) {
        wp_die('Invalid or expired profile request.','',array('response'=>403));
    }
    $raw=$_POST['profile'] ?? null;
    $focus=surfside_kids_family_id_valid($child) ? $child : (in_array($action,array('edit_child','add_child','edit_care'),true) && surfside_kids_family_id_valid($person) ? $person : '');
    return array('family_id'=>$family,'child_focus'=>$focus,'result'=>surfside_kids_family_manage($action,$family,$person,$child,$revision,is_array($raw)?wp_unslash($raw):null));
}
