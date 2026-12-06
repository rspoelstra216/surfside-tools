<?php
/** Protected family registration and review views. */
if (!defined('ABSPATH')) { exit; }

function surfside_kids_family_child_fields($index,$groups) {
    $prefix = 'family[children]['.$index.']';
    ?>
    <fieldset class="surfside-kids-person" data-family-child>
        <legend>Child <span data-child-number><?php echo esc_html($index === '__INDEX__' ? '' : (string)((int)$index+1)); ?></span></legend>
        <div class="surfside-kids-family-fields">
            <label>First name <input name="<?php echo esc_attr($prefix.'[first_name]'); ?>" maxlength="100" required></label>
            <label>Last name <input name="<?php echo esc_attr($prefix.'[last_name]'); ?>" maxlength="100" required></label>
            <label>Preferred name <input name="<?php echo esc_attr($prefix.'[preferred_name]'); ?>" maxlength="100"></label>
            <label>Date of birth <input type="date" name="<?php echo esc_attr($prefix.'[birth_date]'); ?>" min="1900-01-01" max="<?php echo esc_attr(gmdate('Y-m-d')); ?>"></label>
            <label>Grade <input name="<?php echo esc_attr($prefix.'[grade]'); ?>" maxlength="32"></label>
            <label>Preferred ministry
                <select name="<?php echo esc_attr($prefix.'[preferred_group_id]'); ?>">
                    <option value="">Not assigned</option>
                    <?php foreach ($groups as $group) : if ((int)$group['enabled'] !== 1) continue; ?>
                        <option value="<?php echo esc_attr($group['id']); ?>"><?php echo esc_html($group['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Guardian's relationship to child
                <select name="<?php echo esc_attr($prefix.'[relationship]'); ?>">
                    <option value="">Select relationship</option>
                    <?php foreach (surfside_kids_relationship_options() as $relationship) : ?>
                        <option value="<?php echo esc_attr($relationship); ?>"><?php echo esc_html($relationship); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
        <?php if ($index !== '0') : ?><button type="button" class="surfside-staff-button-secondary" data-remove-child>Remove child</button><?php endif; ?>
    </fieldset>
    <?php
}

function surfside_kids_family_registration_form($groups) {
    $request_id = bin2hex(random_bytes(16));
    ?>
    <form method="post" action="<?php echo esc_url(surfside_kids_dashboard_url('families')); ?>" autocomplete="off" id="surfside-kids-family-form">
        <input type="hidden" name="surfside_kids_action" value="create_test_family">
        <input type="hidden" name="family_request_id" value="<?php echo esc_attr($request_id); ?>">
        <input type="hidden" name="surfside_kids_family_nonce" value="<?php echo esc_attr(wp_create_nonce('surfside_kids_create_test_family_'.$request_id)); ?>">
        <label class="surfside-kids-family-name">Family name <input name="family[name]" maxlength="120" required></label>
        <fieldset class="surfside-kids-person">
            <legend>Guardian</legend>
            <div class="surfside-kids-family-fields">
                <label>First name <input name="family[guardian][first_name]" maxlength="100" required></label>
                <label>Last name <input name="family[guardian][last_name]" maxlength="100" required></label>
                <label>Phone <input type="tel" name="family[guardian][phone]" maxlength="32"></label>
                <label>Email <input type="email" name="family[guardian][email]" maxlength="254"></label>
            </div>
        </fieldset>
        <div data-family-children><?php surfside_kids_family_child_fields('0',$groups); ?></div>
        <template data-child-template><?php surfside_kids_family_child_fields('__INDEX__',$groups); ?></template>
        <div class="surfside-kids-actions">
            <button type="button" class="surfside-staff-button-secondary" data-add-child hidden>Add child</button>
            <button type="submit" class="surfside-staff-button">Create family</button>
        </div>
    </form>
    <script>
    (function(){
        var form=document.getElementById('surfside-kids-family-form');
        if(!form)return;
        var children=form.querySelector('[data-family-children]');
        var add=form.querySelector('[data-add-child]');
        var template=form.querySelector('[data-child-template]');
        var next=1;
        function refresh(){
            var rows=children.querySelectorAll('[data-family-child]');
            rows.forEach(function(row,i){row.querySelector('[data-child-number]').textContent=String(i+1);});
            add.disabled=rows.length>=8;
        }
        add.hidden=false;
        add.addEventListener('click',function(){
            if(children.querySelectorAll('[data-family-child]').length>=8)return;
            var clone=template.content.cloneNode(true);
            clone.querySelectorAll('[name]').forEach(function(input){input.name=input.name.replace('__INDEX__',String(next));});
            next++;
            children.appendChild(clone);
            refresh();
            var rows=children.querySelectorAll('[data-family-child]');
            rows[rows.length-1].querySelector('input').focus();
        });
        children.addEventListener('click',function(event){
            var button=event.target.closest('[data-remove-child]');
            if(!button)return;
            button.closest('[data-family-child]').remove();
            refresh();
            add.focus();
        });
    }());
    </script>
    <?php
}

function surfside_kids_profile_birth_date($value) {
    if (!is_string($value) || !preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/',$value,$parts) ||
        !checkdate((int)$parts[2],(int)$parts[3],(int)$parts[1])) return 'Not provided';
    return $parts[2].'/'.$parts[3].'/'.$parts[1];
}

function surfside_kids_family_profile_html($profile,$groups,$result='') {
    if (!surfside_kids_family_access() || !is_array($profile)) return;
    $group_names = array_column($groups,'name','id');
    $focus=isset($_GET['child_focus']) && is_string($_GET['child_focus']) ? wp_unslash($_GET['child_focus']) : '';
    if (!in_array($focus,array_column($profile['children'],'id'),true)) $focus='';
    ?>
    <section class="surfside-staff-panel">
        <p><a href="<?php echo esc_url(surfside_kids_dashboard_url('families')); ?>">All families</a></p>
        <h2><?php echo esc_html($profile['family']['name']); ?></h2>
        <p class="surfside-kids-meta">Test family · Created <?php echo esc_html(surfside_kids_local_timestamp($profile['family']['created_at'])); ?></p>
        <?php if ($focus==='') surfside_kids_family_management_notice($result); ?>
        <details class="surfside-kids-profile-edit">
            <summary>Edit family name</summary>
            <?php surfside_kids_family_edit_form_start('rename_family',$profile['family']['id'],'','',$profile['family']); ?>
            <div class="surfside-kids-family-fields"><?php surfside_kids_profile_input('name','Family name',$profile['family'],120,true); ?></div>
            <?php surfside_kids_profile_save_button(); ?>
        </details>
        <h3>Parents &amp; guardians</h3>
        <div class="surfside-kids-family-grid">
            <?php foreach ($profile['guardians'] as $g) : ?>
                <div class="surfside-kids-person-card">
                    <strong><?php echo esc_html($g['first_name'].' '.$g['last_name']); ?></strong>
                    <?php if ($g['phone'] !== '') : ?><p><?php echo esc_html($g['phone']); ?></p><?php endif; ?>
                    <?php if ($g['email'] !== '') : ?><p><?php echo esc_html($g['email']); ?></p><?php endif; ?>
                    <details class="surfside-kids-profile-edit"><summary>Edit contact information</summary><?php surfside_kids_profile_person_form($profile['family']['id'],'guardian',$g,$groups); ?></details>
                    <?php surfside_kids_guardian_sms_panel($profile,$g); ?>
                    <?php surfside_kids_invite_panel($profile,$g); ?>
                </div>
            <?php endforeach; ?>
        </div>
        <details class="surfside-kids-profile-edit"><summary>Add parent or guardian</summary><?php surfside_kids_profile_person_form($profile['family']['id'],'guardian',null,$groups); ?></details>
        <h3>Children</h3>
        <div class="surfside-kids-children-list">
            <?php foreach ($profile['children'] as $c) : ?>
                <?php
                $active=array_filter($profile['safety']['events']['restriction'][$c['id']] ?? array(),static function($r){return in_array($r['state'],array('active','removal_requested'),true);});
                $summary=array_filter(array(
                    $c['preferred_name']!=='' && $c['preferred_name']!==$c['first_name']?$c['preferred_name']:'',
                    $group_names[$c['preferred_group_id']] ?? '',
                    $c['grade']
                ));
                $care_available=array_key_exists($c['id'],$profile['care']);
                $has_allergy=$care_available && ($profile['care'][$c['id']]['allergy_status'] ?? '')==='reported';
                ?>
                <details id="kids-child-<?php echo esc_attr($c['id']); ?>" class="surfside-kids-person-card surfside-kids-child-profile" <?php if ($focus===$c['id']) echo 'open'; ?>>
                    <summary class="surfside-kids-child-summary">
                        <span class="surfside-kids-child-summary-info">
                            <strong class="surfside-kids-child-name"><?php echo esc_html($c['first_name'].' '.$c['last_name']); ?></strong>
                            <?php if ($summary) : ?><span class="surfside-kids-meta"><?php echo esc_html(implode(' · ',$summary)); ?></span><?php endif; ?>
                            <?php if ($active) : ?><span class="surfside-kids-restriction-status"><strong>Active pickup restrictions</strong></span><?php endif; ?>
                            <?php if ($has_allergy) : ?><span class="surfside-kids-restriction-status"><strong>Allergies reported</strong></span><?php endif; ?>
                            <?php if (!$care_available) : ?><span class="surfside-kids-meta">Shared profile — safety information unavailable</span><?php endif; ?>
                        </span>
                        <span class="surfside-kids-child-chevron" aria-hidden="true"></span>
                    </summary>
                    <div class="surfside-kids-child-content">
                    <?php if ($focus===$c['id']) surfside_kids_family_management_notice($result); ?>
                    <details class="surfside-kids-profile-section">
                    <summary>Child information</summary>
                    <?php if ($c['preferred_name'] !== '') : ?><p>Preferred name: <?php echo esc_html($c['preferred_name']); ?></p><?php endif; ?>
                    <p>Birthday: <?php echo esc_html(surfside_kids_profile_birth_date($c['birth_date'] ?? null)); ?></p>
                    <p>Grade: <?php echo esc_html($c['grade'] !== '' ? $c['grade'] : 'Not provided'); ?></p>
                    <p>Ministry: <?php echo esc_html($group_names[$c['preferred_group_id']] ?? 'Not assigned'); ?></p>
                    <details class="surfside-kids-profile-edit"><summary>Edit child</summary><?php surfside_kids_profile_person_form($profile['family']['id'],'child',$c,$groups); ?></details>
                    </details>
                    <details class="surfside-kids-profile-section">
                    <summary>Allergies &amp; special care</summary>
                    <?php surfside_kids_child_care_panel($profile,$c); ?>
                    </details>
                    <?php surfside_kids_profile_relationship_forms($profile,$c); ?>
                    <?php surfside_kids_child_pickup_panel($profile,$c); ?>
                    <?php surfside_kids_child_safety_panel($profile,$c); ?>
                    </div>
                </details>
            <?php endforeach; ?>
        </div>
        <details class="surfside-kids-profile-edit"><summary>Add child</summary><?php surfside_kids_profile_person_form($profile['family']['id'],'child',null,$groups); ?></details>
        <?php surfside_kids_family_audit_panel($profile); ?>
    </section>
    <?php
}

function surfside_kids_families_panel($result='') {
    if (!surfside_kids_family_access()) return;
    $groups=surfside_kids_groups();
    ?>
    <style>
        .surfside-kids-family-fields,.surfside-kids-family-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,220px),1fr));gap:14px;margin:10px 0}
        .surfside-kids-family-fields label,.surfside-kids-family-name{display:flex;flex-direction:column;gap:5px;font-weight:600}
        .surfside-kids-family-fields input,.surfside-kids-family-fields select,.surfside-kids-family-fields textarea,.surfside-kids-family-name input{width:100%;box-sizing:border-box;border:1px solid #aebbc9;border-radius:6px;padding:9px;color:#071b3a;background:#fff;min-height:42px}
        .surfside-kids-family-name{max-width:440px;margin:14px 0}
        .surfside-kids-person{border:1px solid #dce5ed;border-radius:8px;padding:12px 16px;margin:18px 0;min-width:0}
        .surfside-kids-person legend{font-weight:700;padding:0 6px}
        .surfside-kids-profile-edit{margin:12px 0;padding:10px 0;border-top:1px solid #dce5ed}
        .surfside-kids-profile-edit summary{font-weight:600;color:#0b4f9c;cursor:pointer}
        .surfside-kids-profile-edit form{margin:10px 0 14px}
        .surfside-kids-care-heading{font-size:1.05rem;font-weight:650;line-height:1.4;margin:16px 0 8px}
        .surfside-kids-pickup-person{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;border-bottom:1px solid #dce5ed;padding:8px 0}
        .surfside-kids-pickup-person form{margin:0}
        .surfside-kids-person-card{border:1px solid #dce5ed;border-radius:8px;padding:14px;overflow-wrap:anywhere}
        .surfside-kids-children-list{display:grid;gap:10px;margin:14px 0}
        .surfside-kids-child-profile{padding:0;scroll-margin-top:100px}
        .surfside-kids-child-summary{display:flex;align-items:center;justify-content:space-between;gap:12px;cursor:pointer;list-style:none;padding:14px 16px}
        .surfside-kids-child-summary::-webkit-details-marker{display:none}
        .surfside-kids-child-summary::marker{content:''}
        .surfside-kids-child-summary-info{display:grid;gap:4px;min-width:0}
        .surfside-kids-child-chevron{flex:none;width:9px;height:9px;border-right:2px solid #0b4f9c;border-bottom:2px solid #0b4f9c;transform:rotate(45deg);margin:0 4px 4px}
        .surfside-kids-child-profile[open]>.surfside-kids-child-summary .surfside-kids-child-chevron{transform:rotate(225deg);margin-bottom:0}
        .surfside-kids-child-profile[open]>.surfside-kids-child-summary{border-bottom:1px solid #dce5ed}
        .surfside-kids-child-content{padding:0 clamp(14px,3vw,24px) 14px}
        .surfside-kids-child-content>.surfside-kids-profile-section:first-of-type{border-top:0;margin-top:0}
        .surfside-kids-child-profile .surfside-kids-profile-edit{border-top:0;margin:6px 0;padding:4px 0}
        .surfside-kids-child-profile .surfside-kids-profile-row{padding:8px 0}
        .surfside-kids-consent-check{display:flex;align-items:flex-start;gap:8px;margin:12px 0;font-weight:500}
        .surfside-kids-consent-check input{flex:none;margin-top:4px}
        .surfside-kids-consent-form .surfside-staff-button{display:block;margin:12px 0 0}
        .surfside-kids-child-profile .surfside-kids-child-name{font-size:1.1rem;line-height:1.4;margin:0}
        .surfside-kids-child-profile .surfside-kids-profile-section{border-top:1px solid #dce5ed;padding:12px 0 6px;margin:8px 0 0}
        .surfside-kids-child-profile .surfside-kids-profile-section>summary{font-size:1rem;line-height:1.4;font-weight:650;cursor:pointer;color:#0b4f9c;padding:4px 0}
        .surfside-kids-child-profile .surfside-kids-profile-section[open]>summary{margin-bottom:10px}
        .surfside-kids-child-profile .surfside-kids-profile-section p{margin:6px 0}
        .surfside-kids-profile-row{padding:10px 0;border-bottom:1px solid #dce5ed}
        .surfside-kids-section-label{font-weight:600;display:block;margin:12px 0 8px}
        .surfside-kids-restriction-select{display:block;max-width:100%;width:320px;padding:9px;border:1px solid #aebbc9;border-radius:6px;background:#fff;color:#071b3a}
        .surfside-kids-restricted-person{padding:12px;border:1px solid #e9b9b9;border-left:4px solid #a42828;border-radius:6px;margin:10px 0}
        .surfside-kids-restriction-status{color:#9d2424}
        .surfside-kids-child-profile [hidden]{display:none!important}
        .surfside-kids-family-list a{display:flex;align-items:center;justify-content:space-between;gap:12px;text-decoration:none;padding:12px 0;border-top:1px solid #dce5ed;color:#0b4f9c}
    </style>
    <?php
    if ($groups === null) { echo '<section class="surfside-staff-panel"><p role="alert">Family management unavailable.</p></section>'; return; }
    $id = isset($_GET['family_id']) && is_string($_GET['family_id']) ? wp_unslash($_GET['family_id']) : '';
    if ($id !== '') {
        $profile=surfside_kids_test_family_profile($id);
        if ($profile === null) {
            ?><section class="surfside-staff-panel"><p>Family unavailable.</p><a href="<?php echo esc_url(surfside_kids_dashboard_url('families')); ?>">All families</a></section><?php
            return;
        }
        surfside_kids_family_profile_html($profile,$groups,$result);
        return;
    }
    $rows=surfside_kids_test_family_list();
    $notices=array('family_created'=>'Family created.','family_duplicate'=>'This registration already exists.','family_invalid'=>'Review the family details and try again.',
        'family_failed'=>'Registration could not be confirmed. Review the family list before retrying.','family_denied'=>'Access denied.');
    ?>
    <section class="surfside-staff-panel">
        <h2>Families</h2>
        <p class="surfside-staff-muted">Development registration — use fictional names and contact details only.</p>
        <?php if (isset($notices[$result])) : ?><p role="status"><?php echo esc_html($notices[$result]); ?></p><?php endif; ?>
        <?php if ($rows === null) : ?><p role="alert">Family list unavailable. Reload before registering.</p>
        <?php else : ?>
            <details class="surfside-kids-simulated" <?php if (!$rows || $result === 'family_invalid') echo 'open'; ?>>
                <summary><strong>New family</strong></summary>
                <?php surfside_kids_family_registration_form($groups); ?>
            </details>
            <h3>Registered families</h3>
            <?php if (!$rows) : ?><p>No families registered yet.</p><?php endif; ?>
            <div class="surfside-kids-family-list">
                <?php foreach (array_slice($rows,0,100) as $family) : ?>
                    <a href="<?php echo esc_url(add_query_arg('family_id',$family['id'],surfside_kids_dashboard_url('families'))); ?>">
                        <strong><?php echo esc_html($family['name']); ?></strong>
                        <span class="surfside-kids-meta"><?php echo esc_html(surfside_kids_local_timestamp($family['created_at'])); ?> ›</span>
                    </a>
                <?php endforeach; ?>
            </div>
            <?php if (count($rows)>100) : ?><p class="surfside-kids-meta">Showing the most recent 100 test families.</p><?php endif; ?>
        <?php endif; ?>
    </section>
    <?php
}
