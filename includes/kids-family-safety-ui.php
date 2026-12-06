<?php
/** Staff-only test safety configuration, not a release screen. */
if (!defined('ABSPATH')) { exit; }

function surfside_kids_safety_toggle($profile,$action,$child,$subject,$label) {
    $row=surfside_kids_safety_event($profile,$action,$child,$subject);
    $granted=($row['state'] ?? '')==='granted';
    ?>
    <div class="surfside-kids-pickup-person">
        <div><strong><?php echo esc_html($label); ?></strong><div class="surfside-kids-meta"><?php echo $granted?'Granted':'Not granted'; ?></div></div>
        <?php if (!surfside_kids_safety_restricted($profile,$child,$subject) || $granted) :
            surfside_kids_family_edit_form_start($action,$profile['family']['id'],$subject,$child,$row); ?>
            <input type="hidden" name="profile[state]" value="<?php echo $granted?'revoked':'granted'; ?>">
            <button type="submit" class="surfside-staff-button-secondary"><?php echo $granted?'Revoke':'Grant'; ?></button>
            </form>
        <?php endif; ?>
    </div>
    <?php
}

function surfside_kids_safety_restriction_form($profile,$action,$child,$subject,$row,$label,$note_label) {
    surfside_kids_family_edit_form_start($action,$profile['family']['id'],$subject,$child,$row);
    ?>
    <div class="surfside-kids-family-fields">
        <label><?php echo esc_html($note_label); ?>
            <textarea name="profile[note]" maxlength="1500" rows="3" required></textarea>
        </label>
    </div>
    <?php surfside_kids_profile_save_button($label); ?>
    <?php
}

function surfside_kids_safety_restriction_panel($profile,$child,$subject) {
    $row=surfside_kids_safety_event($profile,'restriction',$child,$subject);
    $state=$row['state'] ?? '';
    $active=surfside_kids_safety_restricted($profile,$child,$subject);
    ?>
    <details class="surfside-kids-profile-edit">
        <summary><?php echo $active?'Pickup restriction — active':'Pickup restriction'; ?></summary>
        <?php if ($active) : ?>
            <p role="alert"><strong>Restricted — do not release.</strong></p>
            <p><?php echo esc_html($row['details']['note'] ?? ''); ?></p>
            <?php if ($state==='removal_requested') : ?>
                <p><strong>Removal requested:</strong> <?php echo esc_html($row['details']['request'] ?? ''); ?></p>
                <?php surfside_kids_safety_restriction_form($profile,'approve_restriction_removal',$child,$subject,$row,'Approve removal','Approval reason'); ?>
                <?php surfside_kids_safety_restriction_form($profile,'decline_restriction_removal',$child,$subject,$row,'Decline removal','Decline reason'); ?>
            <?php else : ?>
                <?php if (!empty($row['details']['decision'])) : ?><p>Last decision: <?php echo esc_html($row['details']['decision']); ?></p><?php endif; ?>
                <?php surfside_kids_safety_restriction_form($profile,'request_restriction_removal',$child,$subject,$row,'Request removal','Reason for request'); ?>
            <?php endif; ?>
        <?php else : ?>
            <?php if ($state==='removed') : ?><p>Restriction removed. Permissions must be granted again if appropriate.</p><?php endif; ?>
            <?php surfside_kids_safety_restriction_form($profile,'restrict_pickup',$child,$subject,$row,'Add restriction','Confidential safety notes'); ?>
        <?php endif; ?>
    </details>
    <?php
}

function surfside_kids_child_safety_panel($profile,$child) {
    if (!surfside_kids_family_access() || !array_key_exists($child['id'],$profile['care'])) return;
    $id=$child['id'];
    $external=$profile['safety']['events']['person'][$id] ?? array();
    $restricted=0;
    foreach ($profile['safety']['events']['restriction'][$id] ?? array() as $row)
        if (in_array($row['state'],array('active','removal_requested'),true)) $restricted++;
    ?>
    <?php if ($restricted) : ?><p role="alert"><strong>Pickup restriction active (<?php echo esc_html((string)$restricted); ?>)</strong></p><?php endif; ?>
    <details class="surfside-kids-profile-edit">
        <summary>Guardian permissions &amp; safety</summary>
        <?php foreach ($profile['guardians'] as $g) :
            if (!in_array($g['id'],$profile['safety']['guardians'],true)) continue; ?>
            <div class="surfside-kids-person-card">
                <strong><?php echo esc_html($g['first_name'].' '.$g['last_name']); ?></strong>
                <?php surfside_kids_safety_toggle($profile,'guardian_checkin',$id,$g['id'],'Check-in permission'); ?>
                <?php surfside_kids_safety_toggle($profile,'guardian_manage',$id,$g['id'],'Manage child profile'); ?>
                <?php surfside_kids_safety_restriction_panel($profile,$id,$g['id']); ?>
            </div>
        <?php endforeach; ?>
    </details>
    <details class="surfside-kids-profile-edit">
        <summary>Additional pickup people (<?php echo esc_html((string)count($external)); ?>)</summary>
        <?php foreach ($external as $subject=>$p) : ?>
            <div class="surfside-kids-person-card">
                <strong><?php echo esc_html($p['details']['name']); ?></strong>
                <p><?php echo esc_html($p['details']['relationship']); ?> <?php echo esc_html($p['details']['phone']); ?></p>
                <?php surfside_kids_safety_toggle($profile,'external_pickup',$id,$subject,'Pickup permission'); ?>
                <?php surfside_kids_safety_restriction_panel($profile,$id,$subject); ?>
            </div>
        <?php endforeach; ?>
        <details class="surfside-kids-profile-edit">
            <summary>Add pickup or restricted person</summary>
            <?php surfside_kids_family_edit_form_start('add_pickup_person',$profile['family']['id'],bin2hex(random_bytes(16)),$id,null); ?>
            <div class="surfside-kids-family-fields">
                <?php surfside_kids_profile_input('name','Full name',null,160,true); ?>
                <?php surfside_kids_profile_input('phone','Phone',null,32,false,'tel'); ?>
                <label>Relationship
                    <select name="profile[relationship]">
                        <option value="">Select relationship</option>
                        <?php foreach (surfside_kids_relationship_options() as $choice) : ?>
                            <option value="<?php echo esc_attr($choice); ?>"><?php echo esc_html($choice); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
            <?php surfside_kids_profile_save_button('Add person'); ?>
        </details>
        <p class="surfside-kids-meta">Adding a person does not grant permission. Use the existing record rather than creating duplicates.</p>
    </details>
    <?php
}

function surfside_kids_guardian_sms_panel($profile,$guardian) {
    if (!surfside_kids_family_access() || !in_array($guardian['id'],$profile['safety']['guardians'],true)) return;
    $row=surfside_kids_safety_event($profile,'sms','',$guardian['id']);
    $granted=($row['state'] ?? '')==='granted' && ($row['details']['phone'] ?? null)===$guardian['phone'] &&
        ($row['details']['version'] ?? null)===surfside_kids_sms_version();
    ?>
    <details class="surfside-kids-profile-edit">
        <summary>Text message consent — <?php echo $granted?'Recorded':'Not recorded'; ?></summary>
        <?php if ($guardian['phone']==='') : ?><p>Add a phone number before recording consent.</p><?php endif; ?>
        <?php surfside_kids_family_edit_form_start('sms_consent',$profile['family']['id'],$guardian['id'],'',$row); ?>
        <input type="hidden" name="profile[state]" value="<?php echo $granted?'revoked':'granted'; ?>">
        <?php if (!$granted) : ?>
            <input type="hidden" name="profile[phone]" value="<?php echo esc_attr($guardian['phone']); ?>">
            <input type="hidden" name="profile[version]" value="<?php echo esc_attr(surfside_kids_sms_version()); ?>">
            <p><?php echo esc_html(surfside_kids_sms_disclosure()); ?></p>
            <label><input type="checkbox" name="profile[attest]" value="1" required> Guardian explicitly agreed to the above disclosure.</label>
        <?php endif; ?>
        <?php surfside_kids_profile_save_button($granted?'Withdraw consent':'Record test consent'); ?>
        <p class="surfside-kids-meta">Test consent only. Text messaging is not enabled.</p>
    </details>
    <?php
}

function surfside_kids_family_audit_panel($profile) {
    if (!surfside_kids_family_access()) return;
    $rows=surfside_kids_family_audit_list($profile['family']['id']);
    $names=array();
    foreach (array_merge($profile['guardians'],$profile['children']) as $p) $names[$p['id']]=$p['first_name'].' '.$p['last_name'];
    foreach ($profile['safety']['events']['person'] ?? array() as $people)
        foreach ($people as $id=>$p) $names[$id]=$p['details']['name'];
    ?>
    <details class="surfside-kids-profile-edit">
        <summary>Recent activity</summary>
        <?php if ($rows===null) : ?><p>Activity unavailable.</p><?php elseif (!$rows) : ?><p>No activity recorded yet.</p><?php endif; ?>
        <?php foreach ($rows ?? array() as $row) : ?>
            <div class="surfside-kids-job">
                <strong><?php echo esc_html(ucfirst(str_replace('_',' ',$row['action']))); ?></strong>
                <p><?php echo esc_html(implode(' · ',array_filter(array($names[$row['subject_id']] ?? '',$names[$row['child_id']] ?? '')))); ?></p>
                <div class="surfside-kids-meta"><?php echo esc_html(surfside_kids_local_timestamp($row['recorded_at']).' · Staff user #'.$row['actor_user_id']); ?></div>
            </div>
        <?php endforeach; ?>
        <p class="surfside-kids-meta">Latest 50 changes recorded since this activity log was introduced.</p>
    </details>
    <?php
}
