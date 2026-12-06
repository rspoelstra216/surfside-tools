<?php
/** Test-only recorded pickup grants. Never use this as a live release decision. */
if (!defined('ABSPATH')) { exit; }

function surfside_kids_pickup_state_valid($state) {
    return is_string($state) && in_array($state,array('granted','revoked'),true);
}

/**
 * Return the latest explicit event for each eligible child/adult pair.
 * Missing event means no grant; missing scope or query failure must not be
 * interpreted as permission. Restriction and actual release checks are future work.
 */
function surfside_kids_test_family_pickup($family) {
    if (!surfside_kids_family_access()) return null;
    return surfside_kids_test_family_pickup_internal($family);
}

/** Internal repository read; caller must establish household/child scope first. */
function surfside_kids_test_family_pickup_internal($family) {
    if (!surfside_kids_family_id_valid($family)) return null;
    global $wpdb;
    $t=surfside_kids_family_table_names();
    $sql="SELECT e.child_id,e.guardian_id,e.revision,e.state,e.actor_user_id,e.recorded_at
        FROM {$t['pickup_events']} e
        INNER JOIN {$t['family_children']} c ON c.child_id=e.child_id
        INNER JOIN {$t['families']} f ON f.id=c.family_id AND f.is_test=1
        INNER JOIN {$t['family_guardians']} g ON g.guardian_id=e.guardian_id AND g.family_id=c.family_id
        INNER JOIN {$t['children']} cp ON cp.id=e.child_id
        INNER JOIN {$t['guardians']} gp ON gp.id=e.guardian_id
        WHERE c.family_id=%s
        AND NOT EXISTS (SELECT 1 FROM {$t['family_children']} other_c WHERE other_c.child_id=c.child_id AND other_c.family_id<>c.family_id)
        AND NOT EXISTS (SELECT 1 FROM {$t['family_guardians']} other_g WHERE other_g.guardian_id=g.guardian_id AND other_g.family_id<>g.family_id)
        AND NOT EXISTS (SELECT 1 FROM {$t['pickup_events']} newer WHERE newer.child_id=e.child_id AND newer.guardian_id=e.guardian_id AND newer.revision>e.revision)
        ORDER BY e.child_id,e.guardian_id LIMIT 10001";
    $rows=$wpdb->get_results($wpdb->prepare($sql,$family),ARRAY_A);
    if ($wpdb->last_error || !is_array($rows) || count($rows)>10000) return null;
    $result=array();
    foreach ($rows as $row) {
        if (!surfside_kids_pickup_state_valid($row['state'])) return null;
        $result[$row['child_id']][$row['guardian_id']]=$row;
    }
    return $result;
}

function surfside_kids_pickup_record($profile,$guardian,$child) {
    return $profile['pickup'][$child][$guardian] ?? null;
}

function surfside_kids_pickup_label($record) {
    if ($record === null) return 'Not authorized';
    if (($record['state'] ?? null)==='granted') return 'Authorized';
    if (($record['state'] ?? null)==='revoked') return 'Not authorized';
    return 'Unavailable';
}
