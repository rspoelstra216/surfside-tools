<?php
/** New, self-attested test households only. Never link or edit an existing family. */
if (!defined('ABSPATH')) { exit; }

function surfside_kids_web_guest_phone($state) {
    $phone=$state['guest_phone'] ?? null;
    return is_string($phone) && surfside_kids_web_phone_normalize($phone)===$phone &&
        ($state['family'] ?? null)===null &&
        hash_equals($state['phone_hash'] ?? '',surfside_kids_web_returning_phone_hash($phone)) ? $phone : null;
}

function surfside_kids_web_guest_proof($cookie,$phone) {
    return hash_hmac('sha256','surfside-kids-guest-form|'.$cookie.'|'.$phone,wp_salt('auth'));
}

function surfside_kids_web_guest_fields($raw,$phone) {
    if (!is_array($raw) || ($raw['confirm_authority'] ?? null)!=='1' ||
        !is_array($raw['guardian'] ?? null) || !is_array($raw['children'] ?? null) ||
        count($raw['children'])<1 || count($raw['children'])>8) return null;
    $g=$raw['guardian'];
    $guardian=surfside_kids_guardian_fields(array('first_name'=>$g['first_name'] ?? null,
        'last_name'=>$g['last_name'] ?? null,'phone'=>$phone,'email'=>$g['email'] ?? ''));
    if ($guardian===null) return null;
    $children=array();
    foreach ($raw['children'] as $child) {
        if (!is_array($child)) return null;
        // Unused optional child sections contain only empty/default fields.
        $blank=true;
        foreach (array('first_name','last_name','preferred_name','birth_date','preferred_group_id','relationship','allergies','medical_notes') as $key) {
            if (($child[$key] ?? '')!=='') $blank=false;
        }
        if ($blank && ($child['allergy_status'] ?? 'unknown')==='unknown') continue;
        $fields=surfside_kids_child_fields(array('first_name'=>$child['first_name'] ?? null,
            'last_name'=>$child['last_name'] ?? null,'preferred_name'=>$child['preferred_name'] ?? '',
            'birth_date'=>$child['birth_date'] ?? null,'grade'=>'','preferred_group_id'=>$child['preferred_group_id'] ?? null));
        $relationship=$child['relationship'] ?? null;
        if ($fields===null || $fields['birth_date']===null || $fields['preferred_group_id']===null ||
            !in_array($relationship,array('Mother','Father','Legal guardian'),true)) return null;
        $care=surfside_kids_care_fields(array('allergy_status'=>$child['allergy_status'] ?? null,
            'allergies'=>$child['allergies'] ?? '', 'medical_notes'=>$child['medical_notes'] ?? '',
            'care_instructions'=>'','emergency_name'=>'','emergency_phone'=>'','emergency_relationship'=>''));
        if ($care===null) return null;
        $children[]=array('child'=>$fields,'relationship'=>$relationship,'care'=>$care);
    }
    if (!$children) return null;
    $name=surfside_kids_family_text($guardian['last_name'].' Family',120,true);
    if ($name===null) return null;
    return array('name'=>$name,'guardian'=>$guardian,'children'=>$children);
}

/** Serialize guest submissions for the same number and use existing transaction
 * markers for all writes. A repeat never attaches to an existing household.
 */
function surfside_kids_web_guest_create($cookie,$state,$data) {
    global $wpdb;
    $t=surfside_kids_table_names();
    $phone=surfside_kids_web_guest_phone($state);
    if ($phone===null || $data['guardian']['phone']!==$phone) return array('status'=>409);
    $lock=hash_hmac('sha256','surfside-kids-guest|'.$wpdb->prefix.'|'.$phone,wp_salt('auth'));
    $family=substr(hash_hmac('sha256','surfside-kids-guest-family|'.$cookie.'|'.$phone,wp_salt('auth')),0,32);
    $guardian=bin2hex(random_bytes(16));
    $old=$wpdb->suppress_errors(true); $transaction=false; $locked=false;
    try {
        $got=$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,%d)',$lock,3));
        if ($wpdb->last_error || (string)$got!=='1') return array('status'=>503);
        $locked=true;
        if (surfside_kids_web_returning_state($cookie,time())!==$state) return array('status'=>409);
        $ids=surfside_kids_web_phone_candidates($phone);
        if ($ids===null) return array('status'=>503);
        if ($ids) return array('status'=>409);
        $marker=bin2hex(random_bytes(16));
        if ($wpdb->query($wpdb->prepare('SET @surfside_kids_registration = %s',$marker))===false ||
            $wpdb->query('START TRANSACTION')===false) return array('status'=>503);
        $transaction=true;
        $groups=$wpdb->get_results("SELECT id FROM {$t['groups']} WHERE enabled=1 ORDER BY id LIMIT 101 FOR UPDATE",ARRAY_A);
        if ($wpdb->last_error || !is_array($groups) || count($groups)>100) return array('status'=>503);
        $allowed=array_map('intval',array_column($groups,'id'));
        foreach ($data['children'] as $row)
            if (!in_array($row['child']['preferred_group_id'],$allowed,true)) return array('status'=>400);
        $now=gmdate('Y-m-d H:i:s'); $times=array('created_at'=>$now,'updated_at'=>$now);
        if (!surfside_kids_family_insert($t['families'],array('id'=>$family,'name'=>$data['name'],'is_test'=>1,'created_by_user_id'=>null)+$times,$marker) ||
            !surfside_kids_family_insert($t['guardians'],array('id'=>$guardian)+$data['guardian']+$times,$marker) ||
            !surfside_kids_family_insert($t['family_guardians'],array('family_id'=>$family,'guardian_id'=>$guardian,'created_at'=>$now),$marker)) return array('status'=>503);
        $actor=array('actor_user_id'=>0,'actor_firebase_hash'=>null,'recorded_at'=>$now);
        foreach ($data['children'] as $row) {
            $child=bin2hex(random_bytes(16));
            if (!surfside_kids_family_insert($t['children'],array('id'=>$child)+$row['child']+$times,$marker) ||
                !surfside_kids_family_insert($t['family_children'],array('family_id'=>$family,'child_id'=>$child,'created_at'=>$now),$marker) ||
                !surfside_kids_family_insert($t['child_guardians'],array('child_id'=>$child,'guardian_id'=>$guardian,'relationship'=>$row['relationship'])+$times,$marker) ||
                !surfside_kids_family_insert($t['child_care'],array('child_id'=>$child,'updated_by_user_id'=>0)+$row['care']+$times,$marker) ||
                !surfside_kids_family_insert($t['safety_events'],array('family_id'=>$family,'child_id'=>$child,'subject_id'=>$guardian,
                    'kind'=>'guardian_checkin','revision'=>1,'state'=>'granted','details'=>'[]')+$actor,$marker)) return array('status'=>503);
            // No browser profile-management or pickup authorization is created.
        }
        $audit=bin2hex(random_bytes(16));
        if (!surfside_kids_family_insert($t['family_audit'],array('id'=>$audit,'family_id'=>$family,'action'=>'web_test_registration',
            'subject_id'=>$guardian,'child_id'=>'')+$actor,$marker)) return array('status'=>503);
        // Guard against station revocation, expiration, changed state or DB reconnect.
        if (surfside_kids_web_returning_state($cookie,time())!==$state ||
            surfside_kids_completion_web_station($cookie,$marker)===null) return array('status'=>409);
        $owns=$wpdb->get_var($wpdb->prepare('SELECT IS_USED_LOCK(%s)=CONNECTION_ID()',$lock));
        if ($wpdb->last_error || (string)$owns!=='1' || $wpdb->query('COMMIT')===false) return array('status'=>503);
        $transaction=false;
        if (!surfside_kids_family_audit_confirm($family,$audit)) return array('status'=>503);
        return array('status'=>200,'family'=>$family,'guardian'=>$guardian);
    } finally {
        if ($transaction) $wpdb->query('ROLLBACK');
        $wpdb->query('SET @surfside_kids_registration = NULL');
        if ($locked) $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));
        $wpdb->suppress_errors($old);
    }
}

function surfside_kids_web_guest_submit($cookie,$raw,$origin,$fetch_site,$now=null) {
    $now=$now ?? time();
    if (!surfside_kids_web_qr_enabled() ||
        !in_array($origin,array('https://surfsidefellowship.org','','null'),true) ||
        !in_array($fetch_site,array('','same-origin'),true)) return array('status'=>403);
    $context=surfside_kids_web_context($cookie,$now);
    if (!$context) return array('status'=>401);
    if (!is_array($raw) || !is_string($raw['surfside_kids_web_csrf'] ?? null) ||
        !hash_equals(surfside_kids_web_phone_csrf($cookie),$raw['surfside_kids_web_csrf'])) return array('status'=>403);
    $state=surfside_kids_web_returning_state($cookie,$now);
    $phone=surfside_kids_web_guest_phone($state);
    if ($phone===null || !is_string($raw['guest_proof'] ?? null) ||
        !hash_equals(surfside_kids_web_guest_proof($cookie,$phone),$raw['guest_proof'])) return array('status'=>409);
    if (!surfside_kids_web_phone_rate_limit($cookie,$context['expires_at'],$now)) return array('status'=>429);
    $data=surfside_kids_web_guest_fields($raw,$phone);
    if ($data===null) return array('status'=>400);
    $created=surfside_kids_web_guest_create($cookie,$state,$data);
    if ($created['status']!==200) return $created;
    // Reuse returning-family confirmation, selection and subsequent printing.
    // No registration credential or family identifier is sent to the browser.
    $next=array('family'=>$created['family'],'phone_hash'=>$state['phone_hash'],'expires'=>$state['expires'],
        'confirmed_surname'=>$data['guardian']['last_name'],'confirmed_guardian'=>$created['guardian']);
    $fields=array('guardian_last'=>$next['confirmed_surname']);
    if (surfside_kids_web_returning_match($next,$fields,$guardian)!==true ||
        $guardian['id']!==$next['confirmed_guardian']) return array('status'=>409);
    if (surfside_kids_web_returning_state($cookie,time())!==$state) return array('status'=>409);
    $remaining=$next['expires']-time();
    if ($remaining<=0 || !set_transient(surfside_kids_web_returning_key($cookie),$next,$remaining)) return array('status'=>409);
    $options=surfside_kids_web_selection_options($next,$fields,$guardian,time());
    if ($options===null) return array('status'=>503);
    return array('status'=>200,'registered'=>true,'options'=>$options);
}

function surfside_kids_web_guest_value($raw,$key,$limit=500) {
    $value=is_array($raw)?($raw[$key] ?? ''):'';
    return is_string($value) && strlen($value)<=$limit*4 ? $value : '';
}

function surfside_kids_web_guest_form($cookie,$phone,$groups,$raw=array()) {
    $g=$raw['guardian'] ?? array();
    $raw_children=is_array($raw['children'] ?? null)?$raw['children']:array();
    ?>
    <form method="post" <?php if (surfside_kids_kiosk_requested()) echo 'autocomplete="off"'; ?> action="<?php echo esc_url(surfside_kids_web_form_action()); ?>" class="kids-web-guest">
        <input type="hidden" name="step" value="guest">
        <input type="hidden" name="guest_proof" value="<?php echo esc_attr(surfside_kids_web_guest_proof($cookie,$phone)); ?>">
        <input type="hidden" name="surfside_kids_web_csrf" value="<?php echo esc_attr(surfside_kids_web_phone_csrf($cookie)); ?>">
        <h3>Parent / guardian</h3>
        <label>First name<input name="guardian[first_name]" autocomplete="<?php echo surfside_kids_kiosk_requested()?'off':'given-name'; ?>" maxlength="100" value="<?php echo esc_attr(surfside_kids_web_guest_value($g,'first_name',100)); ?>" required></label>
        <label>Last name<input name="guardian[last_name]" autocomplete="<?php echo surfside_kids_kiosk_requested()?'off':'family-name'; ?>" maxlength="100" value="<?php echo esc_attr(surfside_kids_web_guest_value($g,'last_name',100)); ?>" required></label>
        <label>Phone number<input type="tel" value="<?php echo esc_attr($phone); ?>" readonly></label>
        <label>Email (optional)<input type="email" name="guardian[email]" autocomplete="<?php echo surfside_kids_kiosk_requested()?'off':'email'; ?>" maxlength="254" value="<?php echo esc_attr(surfside_kids_web_guest_value($g,'email',254)); ?>"></label>
        <h3>Children</h3>
        <?php for ($i=0;$i<8;$i++):
            $child=$raw_children[$i] ?? array();
            $prefix='children['.$i.']';
            $open=$i===0 || surfside_kids_web_guest_value($child,'first_name',100)!=='' || surfside_kids_web_guest_value($child,'last_name',100)!=='';
        ?>
            <details class="kids-web-guest-child" <?php if ($open) echo 'open'; ?>>
                <summary>Child <?php echo (int)($i+1); ?><?php if ($i>0) echo ' (optional)'; ?></summary>
                <div class="kids-web-guest-fields">
                    <label>First name<input name="<?php echo esc_attr($prefix.'[first_name]'); ?>" maxlength="100" value="<?php echo esc_attr(surfside_kids_web_guest_value($child,'first_name',100)); ?>" <?php if ($i===0) echo 'required'; ?>></label>
                    <label>Last name<input name="<?php echo esc_attr($prefix.'[last_name]'); ?>" maxlength="100" value="<?php echo esc_attr(surfside_kids_web_guest_value($child,'last_name',100)); ?>" <?php if ($i===0) echo 'required'; ?>></label>
                    <label>Preferred name (optional)<input name="<?php echo esc_attr($prefix.'[preferred_name]'); ?>" maxlength="100" value="<?php echo esc_attr(surfside_kids_web_guest_value($child,'preferred_name',100)); ?>"></label>
                    <label>Birth date<input type="date" name="<?php echo esc_attr($prefix.'[birth_date]'); ?>" max="<?php echo esc_attr(gmdate('Y-m-d')); ?>" value="<?php echo esc_attr(surfside_kids_web_guest_value($child,'birth_date',10)); ?>" <?php if ($i===0) echo 'required'; ?>></label>
                    <label>My relationship to this child
                        <select name="<?php echo esc_attr($prefix.'[relationship]'); ?>" <?php if ($i===0) echo 'required'; ?>>
                            <option value="">Select relationship</option>
                            <?php foreach (array('Mother','Father','Legal guardian') as $choice): ?>
                                <option value="<?php echo esc_attr($choice); ?>" <?php selected(surfside_kids_web_guest_value($child,'relationship'),$choice); ?>><?php echo esc_html($choice); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Class
                        <select name="<?php echo esc_attr($prefix.'[preferred_group_id]'); ?>" <?php if ($i===0) echo 'required'; ?>>
                            <option value="">Select class</option>
                            <?php foreach ($groups as $group): ?>
                                <option value="<?php echo esc_attr($group['id']); ?>" <?php selected(surfside_kids_web_guest_value($child,'preferred_group_id'),(string)$group['id']); ?>><?php echo esc_html($group['name'].(!empty($group['eligibility_guidance'])?' — '.$group['eligibility_guidance']:'')); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Allergies
                        <select class="kids-web-allergy-status" name="<?php echo esc_attr($prefix.'[allergy_status]'); ?>">
                            <?php foreach (array('unknown'=>'Not provided','none_reported'=>'None','reported'=>'Has allergies') as $id=>$label): ?>
                                <option value="<?php echo esc_attr($id); ?>" <?php selected(surfside_kids_web_guest_value($child,'allergy_status') ?: 'unknown',$id); ?>><?php echo esc_html($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="kids-web-allergy-details">Allergy details (if reported)<textarea name="<?php echo esc_attr($prefix.'[allergies]'); ?>" maxlength="500" rows="2"><?php echo esc_textarea(surfside_kids_web_guest_value($child,'allergies')); ?></textarea></label>
                    <label>Other medical notes (optional)<textarea name="<?php echo esc_attr($prefix.'[medical_notes]'); ?>" maxlength="1500" rows="2"><?php echo esc_textarea(surfside_kids_web_guest_value($child,'medical_notes',1500)); ?></textarea></label>
                </div>
            </details>
        <?php endfor; ?>
        <button type="button" class="kids-web-add-child" hidden>Add another child</button>
        <label class="kids-web-child-toggle"><input type="checkbox" name="confirm_authority" value="1" required <?php checked($raw['confirm_authority'] ?? '', '1'); ?>> <span>I am the parent or legal guardian of these children and authorized to check them in.</span></label>
        <button type="submit">Register family</button>
    </form>
    <?php
}
