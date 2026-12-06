<?php
/** Family identity and membership storage only. Membership never grants authorization. */
if (!defined('ABSPATH')) { exit; }

function surfside_kids_family_table_names() {
    global $wpdb;
    $prefix = $wpdb->prefix . 'surfside_kids_';
    return array(
        'families'=>$prefix.'families',
        'guardians'=>$prefix.'guardians',
        'children'=>$prefix.'children',
        'family_guardians'=>$prefix.'family_guardians',
        'family_children'=>$prefix.'family_children',
        'child_guardians'=>$prefix.'child_guardians',
        'child_care'=>$prefix.'child_care',
        'pickup_events'=>$prefix.'pickup_events',
        'safety_events'=>$prefix.'safety_events',
        'family_audit'=>$prefix.'family_audit',
        'parent_accounts'=>$prefix.'parent_accounts',
        'parent_invites'=>$prefix.'parent_invites',
    );
}

function surfside_kids_family_schema_sql() {
    global $wpdb;
    $t = surfside_kids_family_table_names();
    $collate = $wpdb->get_charset_collate();
    // Independent people and household membership; no inferred pickup or account permissions.
    // InnoDB permits future atomic registration and authorization/audit operations.
    return array(
        "CREATE TABLE {$t['families']} (
            id char(32) NOT NULL,
            name varchar(120) NOT NULL,
            is_test tinyint(1) unsigned NOT NULL DEFAULT 0,
            created_by_user_id bigint(20) unsigned DEFAULT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY name (name),
            KEY is_test (is_test)
        ) ENGINE=InnoDB $collate;",
        "CREATE TABLE {$t['guardians']} (
            id char(32) NOT NULL,
            first_name varchar(100) NOT NULL,
            last_name varchar(100) NOT NULL,
            phone varchar(32) NOT NULL DEFAULT '',
            email varchar(254) NOT NULL DEFAULT '',
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY last_name (last_name)
        ) ENGINE=InnoDB $collate;",
        "CREATE TABLE {$t['children']} (
            id char(32) NOT NULL,
            first_name varchar(100) NOT NULL,
            last_name varchar(100) NOT NULL,
            preferred_name varchar(100) NOT NULL DEFAULT '',
            birth_date date DEFAULT NULL,
            grade varchar(32) NOT NULL DEFAULT '',
            preferred_group_id bigint(20) unsigned DEFAULT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY last_name (last_name),
            KEY preferred_group_id (preferred_group_id)
        ) ENGINE=InnoDB $collate;",
        "CREATE TABLE {$t['family_guardians']} (
            family_id char(32) NOT NULL,
            guardian_id char(32) NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (family_id,guardian_id),
            KEY guardian_id (guardian_id)
        ) ENGINE=InnoDB $collate;",
        "CREATE TABLE {$t['family_children']} (
            family_id char(32) NOT NULL,
            child_id char(32) NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (family_id,child_id),
            KEY child_id (child_id)
        ) ENGINE=InnoDB $collate;",
        "CREATE TABLE {$t['child_guardians']} (
            child_id char(32) NOT NULL,
            guardian_id char(32) NOT NULL,
            relationship varchar(64) NOT NULL DEFAULT '',
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (child_id,guardian_id),
            KEY guardian_id (guardian_id)
        ) ENGINE=InnoDB $collate;",
        "CREATE TABLE {$t['child_care']} (
            child_id char(32) NOT NULL,
            allergy_status varchar(24) NOT NULL DEFAULT 'unknown',
            allergies text NOT NULL,
            medical_notes text NOT NULL,
            care_instructions text NOT NULL,
            emergency_name varchar(160) NOT NULL DEFAULT '',
            emergency_phone varchar(32) NOT NULL DEFAULT '',
            emergency_relationship varchar(64) NOT NULL DEFAULT '',
            updated_by_user_id bigint(20) unsigned NOT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (child_id)
        ) ENGINE=InnoDB $collate;",
        "CREATE TABLE {$t['pickup_events']} (
            child_id char(32) NOT NULL,
            guardian_id char(32) NOT NULL,
            revision bigint(20) unsigned NOT NULL,
            state varchar(16) NOT NULL,
            actor_user_id bigint(20) unsigned NOT NULL,
            actor_firebase_hash char(64) DEFAULT NULL,
            recorded_at datetime NOT NULL,
            PRIMARY KEY  (child_id,guardian_id,revision),
            KEY guardian_id (guardian_id)
        ) ENGINE=InnoDB $collate;",
        "CREATE TABLE {$t['safety_events']} (
            family_id char(32) NOT NULL,
            child_id char(32) NOT NULL DEFAULT '',
            subject_id char(32) NOT NULL,
            kind varchar(24) NOT NULL,
            revision bigint(20) unsigned NOT NULL,
            state varchar(24) NOT NULL,
            details text NOT NULL,
            actor_user_id bigint(20) unsigned NOT NULL,
            actor_firebase_hash char(64) DEFAULT NULL,
            recorded_at datetime NOT NULL,
            PRIMARY KEY  (family_id,child_id,subject_id,kind,revision),
            KEY subject_id (subject_id)
        ) ENGINE=InnoDB $collate;",
        "CREATE TABLE {$t['family_audit']} (
            id char(32) NOT NULL,
            family_id char(32) NOT NULL,
            action varchar(40) NOT NULL,
            subject_id char(32) NOT NULL DEFAULT '',
            child_id char(32) NOT NULL DEFAULT '',
            actor_user_id bigint(20) unsigned NOT NULL,
            actor_firebase_hash char(64) DEFAULT NULL,
            recorded_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY family_id (family_id,recorded_at)
        ) ENGINE=InnoDB $collate;",
        "CREATE TABLE {$t['parent_accounts']} (
            uid_hash char(64) NOT NULL,
            family_id char(32) NOT NULL,
            guardian_id char(32) NOT NULL,
            state varchar(16) NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (uid_hash),
            UNIQUE KEY guardian_id (guardian_id),
            KEY family_id (family_id)
        ) ENGINE=InnoDB $collate;",
        "CREATE TABLE {$t['parent_invites']} (
            guardian_id char(32) NOT NULL,
            family_id char(32) NOT NULL,
            token_hash char(64) NOT NULL,
            email_hash char(64) NOT NULL,
            expires_at datetime NOT NULL,
            state varchar(16) NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (guardian_id),
            UNIQUE KEY token_hash (token_hash),
            KEY family_id (family_id)
        ) ENGINE=InnoDB $collate;",
    );
}

/** Explicit schema expectations used by the existing upgrade verifier. */
function surfside_kids_family_schema_columns() {
    return array(
        'families'=>array('id','name','is_test','created_by_user_id','created_at','updated_at'),
        'guardians'=>array('id','first_name','last_name','phone','email','created_at','updated_at'),
        'children'=>array('id','first_name','last_name','preferred_name','birth_date','grade','preferred_group_id','created_at','updated_at'),
        'family_guardians'=>array('family_id','guardian_id','created_at'),
        'family_children'=>array('family_id','child_id','created_at'),
        'child_guardians'=>array('child_id','guardian_id','relationship','created_at','updated_at'),
        'child_care'=>array('child_id','allergy_status','allergies','medical_notes','care_instructions','emergency_name','emergency_phone','emergency_relationship','updated_by_user_id','created_at','updated_at'),
        'pickup_events'=>array('child_id','guardian_id','revision','state','actor_user_id','actor_firebase_hash','recorded_at'),
        'safety_events'=>array('family_id','child_id','subject_id','kind','revision','state','details','actor_user_id','actor_firebase_hash','recorded_at'),
        'family_audit'=>array('id','family_id','action','subject_id','child_id','actor_user_id','actor_firebase_hash','recorded_at'),
        'parent_accounts'=>array('uid_hash','family_id','guardian_id','state','created_at'),
        'parent_invites'=>array('guardian_id','family_id','token_hash','email_hash','expires_at','state','created_at'),
    );
}

function surfside_kids_family_primary_keys() {
    return array(
        'families'=>array(1=>'id'),
        'guardians'=>array(1=>'id'),
        'children'=>array(1=>'id'),
        'family_guardians'=>array(1=>'family_id',2=>'guardian_id'),
        'family_children'=>array(1=>'family_id',2=>'child_id'),
        'child_guardians'=>array(1=>'child_id',2=>'guardian_id'),
        'child_care'=>array(1=>'child_id'),
        'pickup_events'=>array(1=>'child_id',2=>'guardian_id',3=>'revision'),
        'safety_events'=>array(1=>'family_id',2=>'child_id',3=>'subject_id',4=>'kind',5=>'revision'),
        'family_audit'=>array(1=>'id'),
        'parent_accounts'=>array(1=>'uid_hash'),
        'parent_invites'=>array(1=>'guardian_id'),
    );
}
