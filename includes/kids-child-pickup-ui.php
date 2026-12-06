<?php
/** Unified pickup roster; configuration only, not an operational release screen. */
if (!defined('ABSPATH')) { exit; }

/** Build one presentation model from the existing guardian and external-person records. */
function surfside_kids_profile_pickup_people($profile,$child) {
    $cid=$child['id'];
    $people=array();
    foreach ($profile['guardians'] as $guardian) {
        $id=$guardian['id'];
        $relationship=surfside_kids_family_relationship_row($profile,$id,$cid);
        $people[$id]=array('name'=>$guardian['first_name'].' '.$guardian['last_name'],
            'relationship'=>$relationship['relationship'] ?? 'Guardian','phone'=>$guardian['phone'],
            'action'=>'edit_pickup','record'=>surfside_kids_pickup_record($profile,$id,$cid),
            'eligible'=>in_array($id,$profile['safety']['guardians'],true));
    }
    foreach ($profile['safety']['events']['person'][$cid] ?? array() as $id=>$person) {
        $people[$id]=array('name'=>$person['details']['name'],'relationship'=>$person['details']['relationship'],
            'phone'=>$person['details']['phone'],'action'=>'external_pickup',
            'record'=>surfside_kids_safety_event($profile,'external_pickup',$cid,$id),'eligible'=>true);
    }
    foreach ($people as $id=>&$p) {
        $p['restricted']=surfside_kids_safety_restricted($profile,$cid,$id);
        $p['authorized']=$p['eligible'] && !$p['restricted'] && ($p['record']['state'] ?? '')==='granted';
    }
    unset($p);
    uasort($people,static function($a,$b){return strcasecmp($a['name'],$b['name']);});
    return $people;
}

function surfside_kids_pickup_person_identity($person) {
    ?>
    <strong><?php echo esc_html($person['name']); ?></strong>
    <?php $description=implode(' · ',array_filter(array($person['relationship'],$person['phone']))); ?>
    <?php if ($description!=='') : ?><div class="surfside-kids-meta"><?php echo esc_html($description); ?></div><?php endif; ?>
    <?php
}

function surfside_kids_pickup_permission_row($profile,$cid,$id,$person) {
    ?>
    <div class="surfside-kids-pickup-person">
        <div>
            <?php surfside_kids_pickup_person_identity($person); ?>
            <div class="surfside-kids-meta"><?php echo $person['authorized']?'Authorized':'Not authorized'; ?></div>
        </div>
        <?php surfside_kids_family_edit_form_start($person['action'],$profile['family']['id'],$id,$cid,$person['record']); ?>
        <input type="hidden" name="profile[state]" value="<?php echo $person['authorized']?'revoked':'granted'; ?>">
        <button type="submit" class="<?php echo $person['authorized']?'surfside-staff-button-secondary':'surfside-staff-button'; ?>"><?php echo $person['authorized']?'Revoke':'Authorize'; ?></button>
        </form>
    </div>
    <?php
}

function surfside_kids_child_pickup_panel($profile,$child) {
    if (!surfside_kids_family_access()) return;
    $cid=$child['id'];
    ?>
    <details class="surfside-kids-profile-section">
        <summary>Authorized pickup</summary>
        <?php if (!array_key_exists($cid,$profile['care'])) : ?>
            <p class="surfside-kids-meta">Pickup settings unavailable for a shared household profile.</p>
        <?php else :
            $people=surfside_kids_profile_pickup_people($profile,$child);
            $authorized=array_filter($people,static function($p){return $p['authorized'];});
            $available=array_filter($people,static function($p){return $p['eligible'] && !$p['restricted'] && !$p['authorized'];});
            if (!$authorized) : ?><p class="surfside-kids-meta">No authorized pickup people.</p><?php endif;
            foreach ($authorized as $id=>$person) surfside_kids_pickup_permission_row($profile,$cid,$id,$person);
            ?>
            <details class="surfside-kids-profile-edit">
                <summary>+ Add authorized person</summary>
                <?php if ($available) : ?>
                    <p class="surfside-kids-section-label">Choose an existing person</p>
                    <?php foreach ($available as $id=>$person) surfside_kids_pickup_permission_row($profile,$cid,$id,$person); ?>
                <?php endif; ?>
                <p class="surfside-kids-section-label">Or add someone new</p>
                <?php surfside_kids_safety_new_person_form($profile,$cid,'add_authorized_person'); ?>
            </details>
        <?php endif; ?>
    </details>
    <?php
}
