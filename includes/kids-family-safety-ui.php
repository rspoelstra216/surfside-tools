<?php
/** Staff-only test safety configuration, not a release screen. */
if (!defined('ABSPATH')) { exit; }

function surfside_kids_safety_toggle($profile,$action,$child,$subject,$label) {
    $row=surfside_kids_safety_event($profile,$action,$child,$subject);
    $granted=($row['state'] ?? '')==='granted';
    ?>
    <div class="surfside-kids-pickup-person">
        <div><strong><?php echo esc_html($label); ?></strong><div class="surfside-kids-meta"><?php echo surfside_kids_safety_restricted($profile,$child,$subject)?'Restricted':($granted?'Granted':'Not granted'); ?></div></div>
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

function surfside_kids_safety_new_person_form($profile,$child,$action) {
    $restrict=$action==='add_restricted_person';
    surfside_kids_family_edit_form_start($action,$profile['family']['id'],bin2hex(random_bytes(16)),$child,null); ?>
    <div class="surfside-kids-family-fields">
        <?php surfside_kids_profile_input('name','Full name',null,160,true); ?>
        <?php surfside_kids_profile_input('phone','Phone (optional)',null,32,false,'tel'); ?>
        <label>Relationship
            <select name="profile[relationship]">
                <option value="">Select relationship</option>
                <?php foreach (surfside_kids_relationship_options() as $choice) : ?>
                    <option value="<?php echo esc_attr($choice); ?>"><?php echo esc_html($choice); ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <?php if ($restrict) : ?>
            <label>Confidential safety notes <textarea name="profile[note]" maxlength="1500" rows="3" required></textarea></label>
        <?php endif; ?>
    </div>
    <?php surfside_kids_profile_save_button($restrict?'Add restriction':'Add and authorize'); ?>
    <?php
}

function surfside_kids_safety_restriction_panel($profile,$child,$subject,$person) {
    $row=surfside_kids_safety_event($profile,'restriction',$child,$subject);
    if (!surfside_kids_safety_restricted($profile,$child,$subject)) return;
    $pending=$row['state']==='removal_requested';
    ?>
    <div class="surfside-kids-restricted-person">
        <?php surfside_kids_pickup_person_identity($person); ?>
        <p class="surfside-kids-restriction-status"><strong><?php echo $pending?'Removal pending — still restricted':'Restricted — do not release'; ?></strong></p>
        <details class="surfside-kids-profile-edit">
            <summary>Safety notes &amp; <?php echo $pending?'review removal':'request removal'; ?></summary>
            <p><?php echo esc_html($row['details']['note'] ?? ''); ?></p>
            <?php if ($pending) : ?>
                <p><strong>Removal requested:</strong> <?php echo esc_html($row['details']['request'] ?? ''); ?></p>
                <?php surfside_kids_safety_restriction_form($profile,'approve_restriction_removal',$child,$subject,$row,'Approve removal','Approval reason'); ?>
                <?php surfside_kids_safety_restriction_form($profile,'decline_restriction_removal',$child,$subject,$row,'Decline removal','Decline reason'); ?>
            <?php else : ?>
                <?php if (!empty($row['details']['decision'])) : ?><p>Last decision: <?php echo esc_html($row['details']['decision']); ?></p><?php endif; ?>
                <?php surfside_kids_safety_restriction_form($profile,'request_restriction_removal',$child,$subject,$row,'Request removal','Reason for request'); ?>
            <?php endif; ?>
        </details>
    </div>
    <?php
}

function surfside_kids_child_safety_panel($profile,$child) {
    if (!surfside_kids_family_access()) return;
    $id=$child['id'];
    ?>
    <details class="surfside-kids-profile-section">
        <summary>Pickup restrictions</summary>
        <?php if (!array_key_exists($id,$profile['care'])) : ?>
            <p class="surfside-kids-meta">Restriction settings unavailable for a shared household profile.</p>
        <?php else :
            $people=surfside_kids_profile_pickup_people($profile,$child);
            $restricted=array_filter($people,static function($p){return $p['eligible'] && $p['restricted'];});
            $available=array_filter($people,static function($p){return $p['eligible'] && !$p['restricted'];});
            if ($restricted) : ?>
                <p class="surfside-kids-restriction-status" role="alert"><strong>Pickup restriction active (<?php echo esc_html((string)count($restricted)); ?>)</strong></p>
                <?php foreach ($restricted as $subject=>$person) surfside_kids_safety_restriction_panel($profile,$id,$subject,$person); ?>
            <?php else : ?><p class="surfside-kids-meta">No active restrictions.</p><?php endif; ?>
            <details class="surfside-kids-profile-edit">
                <summary>+ Add restriction</summary>
                <?php if ($available) : ?>
                    <div class="surfside-kids-restriction-choice">
                        <label class="surfside-kids-section-label">Choose an existing person
                            <select class="surfside-kids-restriction-select">
                                <option value="">Select person</option>
                                <?php foreach ($available as $subject=>$person) : ?>
                                    <option value="<?php echo esc_attr($subject); ?>"><?php echo esc_html($person['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <?php foreach ($available as $subject=>$person) : ?>
                            <div class="surfside-kids-restriction-candidate" data-subject="<?php echo esc_attr($subject); ?>">
                                <p><strong><?php echo esc_html($person['name']); ?></strong></p>
                                <?php surfside_kids_safety_restriction_form($profile,'restrict_pickup',$id,$subject,surfside_kids_safety_event($profile,'restriction',$id,$subject),'Restrict this person','Confidential safety notes'); ?>
                            </div>
                        <?php endforeach; ?>
                        <script>
                        (function(){
                            var root=document.currentScript.parentElement;
                            var select=root.querySelector('select');
                            var candidates=root.querySelectorAll('[data-subject]');
                            function refresh(){
                                candidates.forEach(function(p){p.hidden=p.dataset.subject!==select.value;});
                            }
                            select.addEventListener('change',refresh);
                            refresh();
                        }());
                        </script>
                    </div>
                <?php endif; ?>
                <p class="surfside-kids-section-label">Or add someone new</p>
                <?php surfside_kids_safety_new_person_form($profile,$id,'add_restricted_person'); ?>
            </details>
        <?php endif; ?>
    </details>
    <?php
}

function surfside_kids_guardian_sms_panel($profile,$guardian) {
    if (!surfside_kids_family_access() || !in_array($guardian['id'],$profile['safety']['guardians'],true)) return;
    $row=surfside_kids_safety_event($profile,'sms','',$guardian['id']);
    $granted=($row['state'] ?? '')==='granted' && ($row['details']['phone'] ?? null)===$guardian['phone'] &&
        ($row['details']['version'] ?? null)===surfside_kids_sms_version();
    $previous=($row['state'] ?? '')==='granted' && !$granted;
    ?>
    <details class="surfside-kids-profile-edit">
        <summary>Text message consent — <?php echo $granted?'Accepted':($previous?'Update needed':'Not accepted'); ?></summary>
        <?php if (!$granted && $guardian['phone']==='') : ?>
            <p>Add a phone number before recording consent.</p>
        <?php else :
            if ($previous) : ?><p class="surfside-kids-meta">The consent wording has changed. Please confirm the updated wording.</p><?php endif;
            surfside_kids_family_edit_form_start('sms_consent',$profile['family']['id'],$guardian['id'],'',$row,'surfside-kids-consent-form'); ?>
            <input type="hidden" name="profile[state]" value="<?php echo $granted?'revoked':'granted'; ?>">
            <?php if ($granted) : ?>
                <p>Consent accepted for <?php echo esc_html($guardian['phone']); ?>.</p>
                <p class="surfside-kids-meta"><?php echo esc_html(surfside_kids_local_timestamp($row['recorded_at'])); ?></p>
            <?php else : ?>
                <input type="hidden" name="profile[phone]" value="<?php echo esc_attr($guardian['phone']); ?>">
                <input type="hidden" name="profile[version]" value="<?php echo esc_attr(surfside_kids_sms_version()); ?>">
                <p class="surfside-kids-meta">Record consent only with <?php echo esc_html($guardian['first_name']); ?>’s agreement.</p>
                <p>Phone number: <?php echo esc_html($guardian['phone']); ?></p>
                <p><?php echo esc_html(surfside_kids_sms_disclosure()); ?></p>
                <p><a href="<?php echo esc_url(home_url('/privacy-policy/')); ?>" target="_blank" rel="noopener noreferrer">Privacy Policy</a> &middot; <a href="<?php echo esc_url(home_url('/sms-terms/')); ?>" target="_blank" rel="noopener noreferrer">SMS Terms and Conditions</a></p>
                <label class="surfside-kids-consent-check"><input type="checkbox" name="profile[attest]" value="1" required><span>I agree to receive text messages.</span></label>
            <?php endif; ?>
            <?php surfside_kids_profile_save_button($granted?'Withdraw consent':'Save consent'); ?>
        <?php endif; ?>
        <?php if ($previous) :
            surfside_kids_family_edit_form_start('sms_consent',$profile['family']['id'],$guardian['id'],'',$row,'surfside-kids-consent-form'); ?>
            <input type="hidden" name="profile[state]" value="revoked">
            <?php surfside_kids_profile_save_button('Withdraw consent'); ?>
        <?php endif; ?>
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
                <div class="surfside-kids-meta"><?php echo esc_html(surfside_kids_local_timestamp($row['recorded_at']).' · '.(!empty($row['actor_firebase_hash'])?'My Surfside account':'Staff user #'.$row['actor_user_id'])); ?></div>
            </div>
        <?php endforeach; ?>
        <p class="surfside-kids-meta">Latest 50 changes recorded since this activity log was introduced.</p>
    </details>
    <?php
}
