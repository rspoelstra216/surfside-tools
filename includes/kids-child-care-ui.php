<?php
/** Administrator-only care profile. Keep detailed medical information off general views. */
if (!defined('ABSPATH')) { exit; }

function surfside_kids_care_textarea($key,$label,$row,$max) {
    ?>
    <label><?php echo esc_html($label); ?>
        <textarea name="<?php echo esc_attr('profile['.$key.']'); ?>" maxlength="<?php echo esc_attr((string)$max); ?>" rows="3"><?php echo esc_html($row[$key] ?? ''); ?></textarea>
    </label>
    <?php
}

function surfside_kids_child_care_panel($profile,$child) {
    if (!surfside_kids_family_access()) return;
    $id=$child['id'];
    if (!array_key_exists($id,$profile['care'])) {
        ?><p class="surfside-kids-meta">Care information unavailable for a shared household profile.</p><?php
        return;
    }
    $row=$profile['care'][$id];
    $status=$row['allergy_status'] ?? 'unknown';
    $statuses=surfside_kids_care_status_options();
    ?>
    <div class="surfside-kids-care-summary">
        <strong>Allergies:</strong>
        <span><?php echo esc_html($statuses[$status] ?? 'Not reviewed'); ?></span>
        <?php if ($status==='reported') : ?><p><?php echo esc_html($row['allergies']); ?></p><?php endif; ?>
    </div>
    <details class="surfside-kids-profile-edit">
        <summary>Care &amp; emergency contact</summary>
        <?php surfside_kids_family_edit_form_start('edit_care',$profile['family']['id'],$id,'',$row); ?>
        <div class="surfside-kids-family-fields">
            <label>Allergy status
                <select name="profile[allergy_status]" required>
                    <?php foreach ($statuses as $value=>$label) : ?>
                        <option value="<?php echo esc_attr($value); ?>" <?php if ($value===$status) echo 'selected'; ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <?php surfside_kids_care_textarea('allergies','Allergy details',$row,500); ?>
            <?php surfside_kids_care_textarea('medical_notes','Medical considerations',$row,1500); ?>
            <?php surfside_kids_care_textarea('care_instructions','Special care instructions',$row,1500); ?>
        </div>
        <p class="surfside-kids-meta">Enter allergy details when allergies are reported. Clear the details explicitly before changing the status to not reviewed or no known allergies.</p>
        <h4>Primary emergency contact</h4>
        <div class="surfside-kids-family-fields">
            <?php surfside_kids_profile_input('emergency_name','Contact name',$row,160); ?>
            <?php surfside_kids_profile_input('emergency_phone','Phone',$row,32,false,'tel'); ?>
            <label>Relationship to child
                <select name="profile[emergency_relationship]">
                    <option value="">Select relationship</option>
                    <?php foreach (surfside_kids_relationship_options() as $choice) : ?>
                        <option value="<?php echo esc_attr($choice); ?>" <?php if ($choice===($row['emergency_relationship'] ?? '')) echo 'selected'; ?>><?php echo esc_html($choice); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
        <p class="surfside-kids-meta">Emergency contact status does not authorize pickup. Leave all contact fields blank if not provided.</p>
        <?php if ($row !== null) : ?><p class="surfside-kids-meta">Last updated <?php echo esc_html(surfside_kids_local_timestamp($row['updated_at'])); ?></p><?php endif; ?>
        <?php surfside_kids_profile_save_button('Save care information'); ?>
    </details>
    <?php
}
