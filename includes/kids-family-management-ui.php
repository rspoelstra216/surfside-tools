<?php
/** Compact profile management forms; server revalidates every action and target. */
if (!defined('ABSPATH')) { exit; }

function surfside_kids_family_edit_form_start($action,$family,$person,$child,$row,$class='') {
    $revision=surfside_kids_family_revision($row);
    ?>
    <form method="post" action="<?php echo esc_url(surfside_kids_dashboard_url('families')); ?>" autocomplete="off"<?php if ($class!=='') : ?> class="<?php echo esc_attr($class); ?>"<?php endif; ?>>
        <?php foreach (array('surfside_kids_action'=>'manage_test_family','family_edit_action'=>$action,
            'family_id'=>$family,'person_id'=>$person,'child_id'=>$child,'family_revision'=>$revision,
            'surfside_kids_family_nonce'=>wp_create_nonce(surfside_kids_family_edit_nonce_action($action,$family,$person,$child,$revision))) as $key=>$value) : ?>
            <input type="hidden" name="<?php echo esc_attr($key); ?>" value="<?php echo esc_attr($value); ?>">
        <?php endforeach; ?>
    <?php
}

function surfside_kids_profile_input($key,$label,$row,$max,$required=false,$type='text') {
    ?>
    <label><?php echo esc_html($label); ?>
        <input type="<?php echo esc_attr($type); ?>" name="<?php echo esc_attr('profile['.$key.']'); ?>" value="<?php echo esc_attr($row[$key] ?? ''); ?>" maxlength="<?php echo esc_attr((string)$max); ?>" <?php if ($required) echo 'required'; ?>>
    </label>
    <?php
}

function surfside_kids_profile_save_button($label='Save changes') {
    ?><button type="submit" class="surfside-staff-button"><?php echo esc_html($label); ?></button></form><?php
}

function surfside_kids_profile_person_form($family,$kind,$row,$groups) {
    $guardian=$kind === 'guardian';
    $adding=$row === null;
    $action=($adding?'add_':'edit_').$kind;
    $person=$adding?bin2hex(random_bytes(16)):$row['id'];
    surfside_kids_family_edit_form_start($action,$family,$person,'',$row);
    ?>
    <div class="surfside-kids-family-fields">
        <?php surfside_kids_profile_input('first_name','First name',$row,100,true); ?>
        <?php surfside_kids_profile_input('last_name','Last name',$row,100,true); ?>
        <?php if ($guardian) : ?>
            <?php surfside_kids_profile_input('phone','Phone',$row,32,false,'tel'); ?>
            <?php surfside_kids_profile_input('email','Email',$row,254,false,'email'); ?>
        <?php else : ?>
            <?php surfside_kids_profile_input('preferred_name','Preferred name',$row,100); ?>
            <label>Date of birth <input type="date" name="profile[birth_date]" value="<?php echo esc_attr($row['birth_date'] ?? ''); ?>" min="1900-01-01" max="<?php echo esc_attr(gmdate('Y-m-d')); ?>"></label>
            <?php surfside_kids_profile_input('grade','Grade',$row,32); ?>
            <label>Preferred ministry
                <select name="profile[preferred_group_id]">
                    <option value="">Not assigned</option>
                    <?php foreach ($groups as $group) :
                        $selected=(string)$group['id'] === (string)($row['preferred_group_id'] ?? '');
                        if ((int)$group['enabled'] !== 1 && !$selected) continue; ?>
                        <option value="<?php echo esc_attr((string)$group['id']); ?>" <?php if ($selected) echo 'selected'; ?>><?php echo esc_html($group['name'].((int)$group['enabled'] !== 1?' (disabled)':'')); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        <?php endif; ?>
    </div>
    <?php surfside_kids_profile_save_button($adding?'Add '.$kind:'Save changes'); ?>
    <?php
}

function surfside_kids_profile_relationship_form($profile,$child,$guardian) {
    $current=surfside_kids_family_relationship_row($profile,$guardian['id'],$child['id']);
    $value=$current['relationship'] ?? '';
    surfside_kids_family_edit_form_start('edit_relationship',$profile['family']['id'],$guardian['id'],$child['id'],$current); ?>
    <div class="surfside-kids-family-fields">
        <label>Relationship
            <select name="profile[relationship]" required>
                <option value="" <?php if ($value==='') echo 'selected'; ?>>Select relationship</option>
                <?php if ($value !== '' && !in_array($value,surfside_kids_relationship_options(),true)) : ?>
                    <option selected disabled><?php echo esc_html($value.' (previous value)'); ?></option>
                <?php endif; ?>
                <?php foreach (surfside_kids_relationship_options() as $choice) : ?>
                    <option value="<?php echo esc_attr($choice); ?>" <?php if ($choice===$value) echo 'selected'; ?>><?php echo esc_html($choice); ?></option>
                <?php endforeach; ?>
            </select>
        </label>
    </div>
    <?php surfside_kids_profile_save_button('Save relationship'); ?>
    <?php
}

function surfside_kids_profile_relationship_forms($profile,$child) {
    if (!surfside_kids_family_access()) return;
    ?>
    <details class="surfside-kids-profile-section">
        <summary>Family relationships &amp; permissions</summary>
        <?php if (!$profile['guardians']) : ?><p>No parents or guardians listed.</p><?php endif; ?>
        <?php foreach ($profile['guardians'] as $guardian) :
            $id=$guardian['id']; $cid=$child['id'];
            $current=surfside_kids_family_relationship_row($profile,$id,$cid);
            $eligible=array_key_exists($cid,$profile['care']) && in_array($id,$profile['safety']['guardians'],true);
            $restricted=$eligible && surfside_kids_safety_restricted($profile,$cid,$id);
            $name=$guardian['first_name'].' '.$guardian['last_name'];
            ?>
            <div class="surfside-kids-profile-row">
                <strong><?php echo esc_html($name); ?></strong>
                <div class="surfside-kids-meta"><?php echo esc_html($current['relationship'] ?? 'Relationship not set'); ?></div>
                <?php if (!$eligible) : ?><p class="surfside-kids-meta">Shared profile — editing unavailable.</p>
                <?php else : ?>
                    <p class="surfside-kids-meta"><?php
                        $can_checkin=!$restricted && (surfside_kids_safety_event($profile,'guardian_checkin',$cid,$id)['state'] ?? '')==='granted';
                        $can_manage=!$restricted && (surfside_kids_safety_event($profile,'guardian_manage',$cid,$id)['state'] ?? '')==='granted';
                        echo esc_html(($can_checkin?'Can check in':'Cannot check in').' · '.($can_manage?'Can manage profile':'Cannot manage profile'));
                    ?></p>
                    <details class="surfside-kids-profile-edit">
                        <summary>Edit <?php echo esc_html($guardian['first_name']); ?>’s relationship &amp; permissions</summary>
                        <?php surfside_kids_profile_relationship_form($profile,$child,$guardian); ?>
                        <?php surfside_kids_safety_toggle($profile,'guardian_checkin',$cid,$id,'Check-in permission'); ?>
                        <?php surfside_kids_safety_toggle($profile,'guardian_manage',$cid,$id,'Manage child profile'); ?>
                    </details>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </details>
    <?php
}

function surfside_kids_family_management_notice($result) {
    $messages=array('family_saved'=>'Changes saved.','family_person_added'=>'Family member added.',
        'family_duplicate'=>'This member has already been added.','family_stale'=>'This profile changed. Review the current information and try again.',
        'family_invalid'=>'Review the fields and try again.','family_shared'=>'This person belongs to multiple households. Shared-profile editing is not available yet.',
        'family_limit'=>'The family member limit has been reached.','family_failed'=>'The change could not be confirmed. Review the profile before retrying.');
    if (isset($messages[$result])) { ?><p role="status"><?php echo esc_html($messages[$result]); ?></p><?php }
}
