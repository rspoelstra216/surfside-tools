<?php
/** Administrator-only test family repository; no account linkage or authorization grants. */
if (!defined('ABSPATH')) { exit; }

function surfside_kids_family_access() {
    return is_user_logged_in() && is_ssl() && surfside_kids_can_manage() && (int)get_current_user_id() > 0;
}

function surfside_kids_family_id_valid($id) {
    return is_string($id) && preg_match('/\A[0-9a-f]{32}\z/',$id) === 1;
}

function surfside_kids_family_text($value,$limit,$required=false) {
    if (!is_string($value)) return null;
    $text = sanitize_text_field($value);
    $length = function_exists('mb_strlen') ? mb_strlen($text,'UTF-8') : strlen($text);
    return $length > $limit || ($required && $text === '') ? null : $text;
}

/** Shared descriptive choices. These labels do not establish any permission. */
function surfside_kids_relationship_options() {
    return array('Mother','Father','Stepparent','Legal guardian','Grandparent',
        'Sibling','Other relative','Family friend','Other');
}

function surfside_kids_guardian_fields($raw) {
    if (!is_array($raw)) return null;
    $guardian = array();
    foreach (array('first_name'=>100,'last_name'=>100,'phone'=>32,'email'=>254) as $key=>$limit) {
        $value = surfside_kids_family_text($raw[$key] ?? null,$limit,in_array($key,array('first_name','last_name'),true));
        if ($value === null) return null;
        $guardian[$key] = $value;
    }
    if (($guardian['email'] !== '' && !is_email($guardian['email'])) ||
        ($guardian['phone'] !== '' && !preg_match('/\A[0-9+(). xX-]{7,32}\z/',$guardian['phone']))) return null;
    return $guardian;
}

function surfside_kids_child_fields($raw) {
    if (!is_array($raw)) return null;
    $fields = array();
    foreach (array('first_name'=>100,'last_name'=>100,'preferred_name'=>100,'grade'=>32) as $key=>$limit) {
        $value = surfside_kids_family_text($raw[$key] ?? null,$limit,in_array($key,array('first_name','last_name'),true));
        if ($value === null) return null;
        $fields[$key] = $value;
    }
    $birth = $raw['birth_date'] ?? null;
    if (!is_string($birth)) return null;
    if ($birth !== '' && (!preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/',$birth,$parts) ||
        !checkdate((int)$parts[2],(int)$parts[3],(int)$parts[1]) ||
        $birth < '1900-01-01' || $birth > gmdate('Y-m-d'))) return null;
    $group = $raw['preferred_group_id'] ?? null;
    if (!is_string($group)) return null;
    $group_id = $group === '' ? null : surfside_kids_equipment_id($group);
    if ($group !== '' && $group_id === null) return null;
    $fields['birth_date'] = $birth === '' ? null : $birth;
    $fields['preferred_group_id'] = $group_id;
    return $fields;
}

function surfside_kids_relationship_valid($value) {
    return is_string($value) && ($value === '' || in_array($value,surfside_kids_relationship_options(),true));
}

/** Accept one initial guardian and up to eight children, all newly created. */
function surfside_kids_family_registration_fields($raw) {
    if (!is_array($raw) || !isset($raw['name'],$raw['guardian'],$raw['children']) ||
        !is_array($raw['children']) || count($raw['children']) < 1 || count($raw['children']) > 8) return null;
    $name = surfside_kids_family_text($raw['name'],120,true);
    $guardian = surfside_kids_guardian_fields($raw['guardian']);
    if ($name === null || $guardian === null) return null;
    $children = array();
    foreach ($raw['children'] as $child) {
        $fields = surfside_kids_child_fields($child);
        if ($fields === null || !surfside_kids_relationship_valid($child['relationship'] ?? null)) return null;
        $fields['relationship'] = $child['relationship'];
        $children[] = $fields;
    }
    return array('name'=>$name,'guardian'=>$guardian,'children'=>$children);
}

function surfside_kids_family_existing($id) {
    global $wpdb;
    $table = surfside_kids_family_table_names()['families'];
    return $wpdb->get_row($wpdb->prepare("SELECT id,is_test,created_by_user_id FROM $table WHERE id=%s",$id),ARRAY_A);
}

function surfside_kids_family_replay($row,$actor) {
    return is_array($row) && (int)$row['is_test'] === 1 && (int)$row['created_by_user_id'] === $actor;
}

/**
 * Session-bound insert. wpdb may reconnect and retry after a lost connection.
 * A fresh session has no registration marker, so retried writes cannot become
 * autocommitted writes outside the original InnoDB transaction.
 * Table and column identifiers come exclusively from fixed internal call sites.
 */
function surfside_kids_family_insert($table,$fields,$marker) {
    global $wpdb;
    $args = array();
    $values = array();
    foreach ($fields as $value) {
        if ($value === null) $values[] = 'NULL';
        else { $values[] = is_int($value) ? '%d' : '%s'; $args[] = $value; }
    }
    $args[] = $marker;
    $sql = "INSERT INTO $table (".implode(',',array_keys($fields)).") SELECT ".implode(',',$values).
        " WHERE @surfside_kids_registration = %s";
    return $wpdb->query($wpdb->prepare($sql,...$args)) === 1;
}

function surfside_kids_create_test_family($id,$raw) {
    if (!surfside_kids_family_access()) return 'family_denied';
    if (!surfside_kids_family_id_valid($id)) return 'family_invalid';
    $data = surfside_kids_family_registration_fields($raw);
    if ($data === null) return 'family_invalid';
    global $wpdb;
    $actor = (int)get_current_user_id();
    $tables = surfside_kids_family_table_names();
    $old = $wpdb->suppress_errors(true);
    $transaction = false;
    try {
        $existing = surfside_kids_family_existing($id);
        if ($wpdb->last_error) return 'family_failed';
        if ($existing !== null) return surfside_kids_family_replay($existing,$actor) ? 'family_duplicate' : 'family_failed';
        $groups = surfside_kids_groups();
        if ($groups === null) return 'family_failed';
        $allowed = array();
        foreach ($groups as $group) if ((int)$group['enabled'] === 1) $allowed[] = (int)$group['id'];
        foreach ($data['children'] as $child) {
            if ($child['preferred_group_id'] !== null && !in_array($child['preferred_group_id'],$allowed,true)) return 'family_invalid';
        }
        $marker = bin2hex(random_bytes(16));
        if ($wpdb->query($wpdb->prepare('SET @surfside_kids_registration = %s',$marker)) === false ||
            $wpdb->query('START TRANSACTION') === false) return 'family_failed';
        $transaction = true;
        $now = gmdate('Y-m-d H:i:s');
        $times = array('created_at'=>$now,'updated_at'=>$now);
        $gid = bin2hex(random_bytes(16));
        $ok = surfside_kids_family_insert($tables['families'],array('id'=>$id,'name'=>$data['name'],
            'is_test'=>1,'created_by_user_id'=>$actor)+$times,$marker);
        if (!$ok) {
            $wpdb->query('ROLLBACK');
            $transaction = false;
            $existing = surfside_kids_family_existing($id);
            return !$wpdb->last_error && surfside_kids_family_replay($existing,$actor) ? 'family_duplicate' : 'family_failed';
        }
        if (!surfside_kids_family_insert($tables['guardians'],array('id'=>$gid)+$data['guardian']+$times,$marker) ||
            !surfside_kids_family_insert($tables['family_guardians'],array('family_id'=>$id,'guardian_id'=>$gid,'created_at'=>$now),$marker)) return 'family_failed';
        foreach ($data['children'] as $child) {
            $cid = bin2hex(random_bytes(16));
            $relationship = $child['relationship'];
            unset($child['relationship']);
            if (!surfside_kids_family_insert($tables['children'],array('id'=>$cid)+$child+$times,$marker) ||
                !surfside_kids_family_insert($tables['family_children'],array('family_id'=>$id,'child_id'=>$cid,'created_at'=>$now),$marker)) return 'family_failed';
            if ($relationship !== '' && !surfside_kids_family_insert($tables['child_guardians'],array(
                'child_id'=>$cid,'guardian_id'=>$gid,'relationship'=>$relationship)+$times,$marker)) return 'family_failed';
        }
        $audit=surfside_kids_family_audit_append($id,'create_test_family','','',$marker);
        if ($audit===null || $wpdb->query('COMMIT') === false) return 'family_failed';
        $transaction = false;
        // A reconnect during COMMIT may return success without committing the
        // old session. Read back the durable family before reporting success.
        $existing = surfside_kids_family_existing($id);
        return !$wpdb->last_error && surfside_kids_family_replay($existing,$actor) && surfside_kids_family_audit_confirm($id,$audit) ? 'family_created' : 'family_failed';
    } finally {
        if ($transaction) $wpdb->query('ROLLBACK');
        $wpdb->query('SET @surfside_kids_registration = NULL');
        $wpdb->suppress_errors($old);
    }
}

function surfside_kids_handle_family_create() {
    if (!surfside_kids_family_access()) wp_die('Access denied.','',array('response'=>403));
    $id = $_POST['family_request_id'] ?? null;
    $nonce = $_POST['surfside_kids_family_nonce'] ?? null;
    if (!is_string($id) || !surfside_kids_family_id_valid(wp_unslash($id)) || !is_string($nonce) ||
        !wp_verify_nonce(wp_unslash($nonce),'surfside_kids_create_test_family_'.wp_unslash($id))) {
        wp_die('Invalid or expired registration request.','',array('response'=>403));
    }
    $raw = $_POST['family'] ?? null;
    return surfside_kids_create_test_family(wp_unslash($id),is_array($raw) ? wp_unslash($raw) : null);
}

/** Only test families are exposed by this development view. */
function surfside_kids_test_family_list() {
    if (!surfside_kids_family_access()) return null;
    global $wpdb;
    $table = surfside_kids_family_table_names()['families'];
    $rows = $wpdb->get_results("SELECT id,name,created_at FROM $table WHERE is_test=1 ORDER BY created_at DESC,id DESC LIMIT 101",ARRAY_A);
    return $wpdb->last_error || !is_array($rows) ? null : $rows;
}

function surfside_kids_test_family_profile($id) {
    if (!surfside_kids_family_access() || !surfside_kids_family_id_valid($id)) return null;
    global $wpdb;
    $t = surfside_kids_family_table_names();
    $family = $wpdb->get_row($wpdb->prepare("SELECT id,name,created_at FROM {$t['families']} WHERE id=%s AND is_test=1",$id),ARRAY_A);
    if ($wpdb->last_error || !$family) return null;
    $guardians = $wpdb->get_results($wpdb->prepare("SELECT g.id,g.first_name,g.last_name,g.phone,g.email FROM {$t['family_guardians']} m INNER JOIN {$t['guardians']} g ON g.id=m.guardian_id WHERE m.family_id=%s ORDER BY g.last_name,g.first_name,g.id LIMIT 101",$id),ARRAY_A);
    if ($wpdb->last_error || !is_array($guardians) || count($guardians)>100) return null;
    $children = $wpdb->get_results($wpdb->prepare("SELECT c.id,c.first_name,c.last_name,c.preferred_name,c.birth_date,c.grade,c.preferred_group_id FROM {$t['family_children']} m INNER JOIN {$t['children']} c ON c.id=m.child_id WHERE m.family_id=%s ORDER BY c.last_name,c.first_name,c.id LIMIT 101",$id),ARRAY_A);
    if ($wpdb->last_error || !is_array($children) || count($children)>100) return null;
    // Descriptive relationships are limited to adults and children in this household.
    $relationships = $wpdb->get_results($wpdb->prepare("SELECT r.child_id,r.guardian_id,r.relationship FROM {$t['child_guardians']} r INNER JOIN {$t['family_children']} c ON c.child_id=r.child_id INNER JOIN {$t['family_guardians']} g ON g.guardian_id=r.guardian_id AND g.family_id=c.family_id WHERE c.family_id=%s ORDER BY r.child_id,r.guardian_id LIMIT 10001",$id),ARRAY_A);
    if ($wpdb->last_error || !is_array($relationships) || count($relationships)>10000) return null;
    $care=surfside_kids_test_family_care($id);
    if ($care === null) return null;
    $pickup=surfside_kids_test_family_pickup($id);
    if ($pickup === null) return null;
    $safety=surfside_kids_safety_read($id,$care);
    if ($safety === null) return null;
    return array('family'=>$family,'guardians'=>$guardians,'children'=>$children,'relationships'=>$relationships,'care'=>$care,'pickup'=>$pickup,'safety'=>$safety);
}
