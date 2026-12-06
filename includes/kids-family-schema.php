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
    );
}
