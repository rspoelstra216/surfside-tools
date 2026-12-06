<?php
/** Recorded pickup grants, not an operational release screen. */
if (!defined('ABSPATH')) { exit; }

function surfside_kids_child_pickup_panel($profile,$child) {
    if (!surfside_kids_family_access()) return;
    $id=$child['id'];
    if (!array_key_exists($id,$profile['care'])) {
        ?><p class="surfside-kids-meta">Pickup settings unavailable for a shared household profile.</p><?php
        return;
    }
    $authorized=array();
    foreach ($profile['guardians'] as $guardian) {
        if (in_array($guardian['id'],$profile['safety']['guardians'],true) && !surfside_kids_safety_restricted($profile,$id,$guardian['id']) &&
            surfside_kids_pickup_label(surfside_kids_pickup_record($profile,$guardian['id'],$id))==='Authorized') {
            $authorized[]=$guardian['first_name'].' '.$guardian['last_name'];
        }
    }
    ?>
    <details class="surfside-kids-profile-edit">
        <summary>Pickup authorization (<?php echo esc_html((string)count($authorized)); ?>)</summary>
        <?php if (!$profile['guardians']) : ?><p>No guardians listed.</p><?php endif; ?>
        <?php foreach ($profile['guardians'] as $guardian) :
            $record=surfside_kids_pickup_record($profile,$guardian['id'],$id);
            $eligible=in_array($guardian['id'],$profile['safety']['guardians'],true);
            $restricted=surfside_kids_safety_restricted($profile,$id,$guardian['id']);
            $granted=surfside_kids_pickup_label($record)==='Authorized';
            ?>
            <div class="surfside-kids-pickup-person">
                <div>
                    <strong><?php echo esc_html($guardian['first_name'].' '.$guardian['last_name']); ?></strong>
                    <div class="surfside-kids-meta"><?php echo esc_html(!$eligible?'Unavailable':($restricted?'Restricted':surfside_kids_pickup_label($record))); ?></div>
                </div>
                <?php if ($eligible && !$restricted) : surfside_kids_family_edit_form_start('edit_pickup',$profile['family']['id'],$guardian['id'],$id,$record); ?>
                    <input type="hidden" name="profile[state]" value="<?php echo $granted?'revoked':'granted'; ?>">
                    <button type="submit" class="<?php echo $granted?'surfside-staff-button-secondary':'surfside-staff-button'; ?>"><?php echo $granted?'Revoke':'Authorize'; ?></button>
                </form>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
        <p class="surfside-kids-meta">Test records only. Live release verification is not active yet.</p>
    </details>
    <?php
}
