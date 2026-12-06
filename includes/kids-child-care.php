<?php
/** Private test-only child care information. Emergency contacts confer no pickup rights. */
if (!defined('ABSPATH')) { exit; }

function surfside_kids_care_status_options() {
    return array('unknown'=>'Not reviewed','none_reported'=>'No known allergies reported','reported'=>'Allergies reported');
}

function surfside_kids_care_text($value,$limit) {
    if (!is_string($value)) return null;
    $text=sanitize_textarea_field($value);
    $length=function_exists('mb_strlen') ? mb_strlen($text,'UTF-8') : strlen($text);
    return $length <= $limit ? $text : null;
}

function surfside_kids_care_fields($raw) {
    if (!is_array($raw) || !is_string($raw['allergy_status'] ?? null) ||
        !isset(surfside_kids_care_status_options()[$raw['allergy_status']])) return null;
    $fields=array('allergy_status'=>$raw['allergy_status']);
    foreach (array('allergies'=>500,'medical_notes'=>1500,'care_instructions'=>1500) as $key=>$limit) {
        $value=surfside_kids_care_text($raw[$key] ?? null,$limit);
        if ($value === null) return null;
        $fields[$key]=$value;
    }
    // Never turn a reported allergy into an apparent negative by hiding text.
    if (($fields['allergy_status'] === 'reported') !== ($fields['allergies'] !== '')) return null;
    foreach (array('emergency_name'=>160,'emergency_phone'=>32) as $key=>$limit) {
        $value=surfside_kids_family_text($raw[$key] ?? null,$limit);
        if ($value === null) return null;
        $fields[$key]=$value;
    }
    $relationship=$raw['emergency_relationship'] ?? null;
    if (!surfside_kids_relationship_valid($relationship)) return null;
    $fields['emergency_relationship']=$relationship;
    $has_contact=$fields['emergency_name'] !== '' || $fields['emergency_phone'] !== '' || $relationship !== '';
    if ($has_contact && ($fields['emergency_name'] === '' ||
        !preg_match('/\A[0-9+(). xX-]{7,32}\z/',$fields['emergency_phone']) ||
        strlen(preg_replace('/\D/','',$fields['emergency_phone']))<7)) return null;
    return $fields;
}

/**
 * Only exclusive children in the specified test household are eligible.
 * A null care record means not reviewed; a missing map key means unavailable.
 * Never include these fields in a public or volunteer directory.
 */
function surfside_kids_test_family_care($family) {
    if (!surfside_kids_family_access() || !surfside_kids_family_id_valid($family)) return null;
    global $wpdb;
    $t=surfside_kids_family_table_names();
    $sql="SELECT m.child_id,c.child_id AS care_child_id,c.allergy_status,c.allergies,c.medical_notes,c.care_instructions,
        c.emergency_name,c.emergency_phone,c.emergency_relationship,c.updated_by_user_id,c.created_at,c.updated_at
        FROM {$t['family_children']} m
        INNER JOIN {$t['families']} f ON f.id=m.family_id AND f.is_test=1
        INNER JOIN {$t['children']} p ON p.id=m.child_id
        LEFT JOIN {$t['child_care']} c ON c.child_id=m.child_id
        WHERE m.family_id=%s AND NOT EXISTS (SELECT 1 FROM {$t['family_children']} other
            WHERE other.child_id=m.child_id AND other.family_id<>m.family_id)
        ORDER BY m.child_id LIMIT 101";
    $rows=$wpdb->get_results($wpdb->prepare($sql,$family),ARRAY_A);
    if ($wpdb->last_error || !is_array($rows) || count($rows)>100) return null;
    $result=array();
    foreach ($rows as $row) {
        $id=$row['child_id'];
        if ($row['care_child_id'] === null) $result[$id]=null;
        else {
            unset($row['care_child_id']);
            $result[$id]=$row;
        }
    }
    return $result;
}
