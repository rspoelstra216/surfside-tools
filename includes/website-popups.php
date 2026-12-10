<?php
/** Scheduled, dismissible website announcements. Staff-only edits; public read of active campaigns. */
if (!defined('ABSPATH')) { exit; }

const SURFSIDE_POPUPS_OPTION = 'surfside_tools_website_popups';
const SURFSIDE_POPUPS_LIMIT = 30;

function surfside_tools_popups_get() {
    $items = get_option(SURFSIDE_POPUPS_OPTION, array());
    return is_array($items) ? array_slice($items, 0, SURFSIDE_POPUPS_LIMIT, true) : array();
}

function surfside_tools_popup_defaults() {
    return array('headline'=>'', 'message'=>'', 'image_id'=>0, 'image_alt'=>'',
        'button_label'=>'', 'button_url'=>'', 'state'=>'draft', 'starts_at'=>'', 'ends_at'=>'',
        'placement'=>'home', 'pages'=>array(), 'frequency'=>'campaign');
}

function surfside_tools_popup_date($value, $zone) {
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D', $value)) return null;
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, $zone);
    return $date && $date->format('Y-m-d\TH:i') === $value ? $date : null;
}

function surfside_tools_popup_status($item, $now) {
    if (($item['state'] ?? '') !== 'published') return ($item['state'] ?? '') === 'disabled' ? 'Disabled' : 'Draft';
    $start = surfside_tools_popup_date($item['starts_at'] ?? '', $now->getTimezone());
    $end = surfside_tools_popup_date($item['ends_at'] ?? '', $now->getTimezone());
    if (!$end || (!empty($item['starts_at']) && !$start) || ($start && $start >= $end)) return 'Invalid schedule';
    if ($now >= $end) return 'Expired';
    if ($start && $now < $start) return 'Scheduled';
    return 'Active';
}

function surfside_tools_popup_page_allowed($id) {
    if (!$id || get_post_type($id) !== 'page' || get_post_status($id) !== 'publish' || get_post_field('post_password', $id) !== '') return false;
    $path = trim((string) get_page_uri($id), '/');
    $root = explode('/', $path)[0];
    return !in_array($root, array('dashboard','portal','church-portal','account-deletion','delete-account','privacy-policy','staff'), true);
}

function surfside_tools_popup_url($value) {
    if (!is_string($value)) return '';
    $value = trim($value);
    if (preg_match('~^/(?![/\\\\])~', $value) && !preg_match('/[\x00-\x20\\\\]/', $value)) return esc_url_raw($value);
    $parts = wp_parse_url($value);
    if (!is_array($parts) || !in_array(strtolower($parts['scheme'] ?? ''), array('http','https'), true) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) return '';
    return esc_url_raw($value, array('http','https'));
}

function surfside_tools_popup_sanitize($raw, $zone) {
    $item = surfside_tools_popup_defaults();
    foreach (array('headline'=>120,'image_alt'=>250,'button_label'=>60) as $key=>$max) {
        $item[$key] = wp_html_excerpt(sanitize_text_field(is_string($raw[$key] ?? null) ? $raw[$key] : ''), $max, '');
    }
    $item['message'] = wp_html_excerpt(sanitize_textarea_field(is_string($raw['message'] ?? null) ? $raw['message'] : ''), 1200, '');
    foreach (array('state'=>array('draft','published','disabled'), 'placement'=>array('home','all','selected'), 'frequency'=>array('session','day','campaign')) as $key=>$values) {
        if (in_array($raw[$key] ?? '', $values, true)) $item[$key] = $raw[$key];
    }
    foreach (array('starts_at','ends_at') as $key) {
        $value = $raw[$key] ?? '';
        if ($value !== '' && !surfside_tools_popup_date($value, $zone)) return new WP_Error('popup_date','Enter valid start and end dates.');
        $item[$key] = $value;
    }
    if ($item['starts_at'] && $item['ends_at'] && $item['starts_at'] >= $item['ends_at']) return new WP_Error('popup_date','End must be after start.');
    if ($item['state'] === 'published' && (!$item['ends_at'] || !$item['headline'])) return new WP_Error('popup_required','A headline and expiration date are required to publish.');
    $item['image_id'] = absint(is_scalar($raw['image_id'] ?? null) ? $raw['image_id'] : 0);
    if ($item['image_id'] && !wp_attachment_is_image($item['image_id'])) return new WP_Error('popup_image','Choose a valid image.');
    if ($item['image_id'] && !$item['image_alt']) return new WP_Error('popup_image','Enter image alternative text for accessibility.');
    $item['button_url'] = surfside_tools_popup_url($raw['button_url'] ?? '');
    if ((!empty($raw['button_url']) && !$item['button_url']) || (bool)$item['button_label'] !== (bool)$item['button_url']) return new WP_Error('popup_link','Enter both a button label and a valid HTTP(S) or site-relative link, or leave both blank.');
    foreach (array_slice((array)($raw['pages'] ?? array()),0,100) as $id) {
        $id = absint(is_scalar($id) ? $id : 0);
        if (surfside_tools_popup_page_allowed($id)) $item['pages'][] = $id;
    }
    $item['pages'] = array_values(array_unique($item['pages']));
    if ($item['placement'] === 'selected' && !$item['pages']) return new WP_Error('popup_pages','Choose at least one public page.');
    return $item;
}

/** One bounded option read; only active public data is returned, never drafts or future copy. */
function surfside_tools_popups_public_data($now = null) {
    $now = $now ?? current_datetime();
    $active = array();
    foreach (surfside_tools_popups_get() as $id=>$item) {
        if (!is_array($item) || surfside_tools_popup_status($item,$now) !== 'Active') continue;
        $active[] = array('id'=>(string)$id,'headline'=>$item['headline'],'message'=>$item['message'],
            'image_url'=>$item['image_id'] ? (wp_get_attachment_image_url($item['image_id'],'large') ?: '') : '',
            'image_alt'=>$item['image_alt'],'button_label'=>$item['button_label'],'button_url'=>$item['button_url'],
            'placement'=>$item['placement'],'pages'=>$item['pages'],'frequency'=>$item['frequency'],
            'starts_at'=>$item['starts_at'],'ends_at'=>surfside_tools_popup_date($item['ends_at'],$now->getTimezone())->getTimestamp());
    }
    usort($active, static function($a,$b) { return strcmp($b['starts_at'],$a['starts_at']) ?: strcmp($b['id'],$a['id']); });
    return array('day'=>$now->format('Y-m-d'),'campaigns'=>$active);
}

function surfside_tools_popups_rest() {
    $response = rest_ensure_response(surfside_tools_popups_public_data());
    $response->header('Cache-Control','no-store, no-cache, must-revalidate, max-age=0');
    return $response;
}
add_action('rest_api_init', static function() {
    register_rest_route('surfside/v1','/website-popups',array('methods'=>'GET','callback'=>'surfside_tools_popups_rest','permission_callback'=>'__return_true'));
});

function surfside_tools_popups_assets() {
    $css='assets/css/website-popups.css'; $js='assets/js/website-popups.js';
    wp_enqueue_style('surfside-website-popups',SURFSIDE_TOOLS_URL.$css,array(),surfside_tools_workspace_asset_version($css));
    wp_enqueue_script('surfside-website-popups',SURFSIDE_TOOLS_URL.$js,array(),surfside_tools_workspace_asset_version($js),true);
}

function surfside_tools_popups_public_assets() {
    if (is_admin() || is_preview() || (!is_front_page() && !is_page())) return;
    $id = (int)get_queried_object_id();
    if (!surfside_tools_popup_page_allowed($id)) return;
    surfside_tools_popups_assets();
    wp_add_inline_script('surfside-website-popups','window.surfsidePopupConfig = '.wp_json_encode(array(
        'endpoint'=>rest_url('surfside/v1/website-popups'),'page'=>$id,'home'=>is_front_page()
    ), JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).';','before');
}
add_action('wp_enqueue_scripts','surfside_tools_popups_public_assets');

function surfside_tools_popups_can_manage() {
    return is_user_logged_in() && current_user_can('upload_files') && surfside_tools_staff_has_permission('website_popups');
}

/** Mutations are limited to the explicit staff form; errors never overwrite the saved campaign. */
function surfside_tools_popups_handle_post() {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !isset($_POST['surfside_popup_action'])) return null;
    if (!surfside_tools_popups_can_manage() || !is_string($_POST['surfside_popup_nonce'] ?? null) ||
        !wp_verify_nonce(wp_unslash($_POST['surfside_popup_nonce']),'surfside_popup_save')) return new WP_Error('popup_denied','Permission or security check failed.');
    $action = $_POST['surfside_popup_action'];
    if (!in_array($action,array('save','delete'),true)) return new WP_Error('popup_action','Invalid action.');
    $id = sanitize_key(is_string($_POST['popup_id'] ?? null) ? wp_unslash($_POST['popup_id']) : '');
    $items = surfside_tools_popups_get();
    if ($id && !isset($items[$id])) return new WP_Error('popup_missing','That campaign no longer exists.');
    if ($action === 'delete') {
        if (!$id) return new WP_Error('popup_missing','Choose a campaign.');
        unset($items[$id]);
    } else {
        if (!$id && count($items) >= SURFSIDE_POPUPS_LIMIT) return new WP_Error('popup_limit','Delete an old campaign before creating another.');
        $raw = isset($_POST['popup']) && is_array($_POST['popup']) ? wp_unslash($_POST['popup']) : array();
        $item = surfside_tools_popup_sanitize($raw,wp_timezone());
        if (is_wp_error($item)) return $item;
        $id = $id ?: wp_generate_uuid4();
        $items[$id] = $item;
    }
    update_option(SURFSIDE_POPUPS_OPTION,$items,false);
    if (function_exists('surfside_tools_purge_cache')) surfside_tools_purge_cache();
    return array('id'=>$action === 'delete' ? '' : $id,'message'=>$action === 'delete' ? 'Campaign deleted.' : 'Campaign saved.');
}

function surfside_tools_staff_website_popups_shortcode() {
    if (function_exists('surfside_tools_prevent_cache')) surfside_tools_prevent_cache();
    if (!surfside_tools_popups_can_manage()) return '<p>You do not have permission to manage website popups.</p>';
    surfside_tools_staff_enqueue_styles();
    surfside_tools_popups_assets();
    wp_enqueue_media();
    $result = surfside_tools_popups_handle_post();
    $items = surfside_tools_popups_get();
    $url = surfside_tools_staff_page_url('website-popups');
    $id = sanitize_key(is_string($_GET['popup'] ?? null) ? wp_unslash($_GET['popup']) : '');
    if (is_array($result)) $id = $result['id'];
    if (is_wp_error($result) && is_string($_POST['popup_id'] ?? null)) $id = sanitize_key(wp_unslash($_POST['popup_id']));
    $item = array_merge(surfside_tools_popup_defaults(),$items[$id] ?? array());
    if (!isset($items[$id])) $id = '';
    // Preserve entered fields after validation errors, without using them for public display.
    if (is_wp_error($result) && is_array($_POST['popup'] ?? null)) {
        foreach (wp_unslash($_POST['popup']) as $key=>$value) {
            if (array_key_exists($key,$item) && is_scalar($value) && $key !== 'pages') $item[$key] = (string)$value;
        }
        $item['pages'] = array_map('absint',(array)($_POST['popup']['pages'] ?? array()));
    }
    $image = absint($item['image_id']) ? wp_get_attachment_image_url(absint($item['image_id']),'large') : '';
    $pages = get_pages(array('post_status'=>'publish','sort_column'=>'post_title','sort_order'=>'ASC','number'=>200));
    $now = current_datetime();
    ob_start(); ?>
    <div class="surfside-staff-shell ss-popup-manager">
        <section class="surfside-staff-hero"><p class="surfside-staff-eyebrow">Community &amp; Communications</p><h1>Website Popups</h1><p class="surfside-staff-muted">Schedule temporary public announcements without changing your website pages.</p></section>
        <?php if ($result !== null) : ?><p class="ss-popup-notice <?php echo is_wp_error($result) ? 'is-error' : ''; ?>" role="status"><?php echo esc_html(is_wp_error($result) ? $result->get_error_message() : $result['message']); ?></p><?php endif; ?>
        <div class="ss-popup-manager-grid">
            <section class="surfside-staff-panel ss-popup-list">
                <div class="ss-popup-list-heading"><h2>Campaigns</h2><a class="surfside-staff-button-secondary" href="<?php echo esc_url($url); ?>">+ New popup</a></div>
                <?php if (!$items) : ?><p>No campaigns yet. Create your first popup.</p><?php endif; ?>
                <?php foreach ($items as $key=>$row) : ?>
                    <a class="ss-popup-list-item <?php echo $id===$key ? 'is-selected' : ''; ?>" href="<?php echo esc_url(add_query_arg('popup',$key,$url)); ?>" <?php if($id===$key) echo 'aria-current="page"'; ?>>
                        <strong><?php echo esc_html($row['headline'] ?: 'Untitled draft'); ?></strong>
                        <span><?php echo esc_html(surfside_tools_popup_status($row,$now)); ?> · <?php echo esc_html(array('home'=>'Homepage','all'=>'All eligible pages','selected'=>'Selected pages')[$row['placement']] ?? 'Homepage'); ?></span>
                    </a>
                <?php endforeach; ?>
                <p class="ss-popup-help">Only one popup displays per page visit. When campaigns overlap, the most recent start date wins.</p>
            </section>
            <section class="surfside-staff-panel">
                <h2><?php echo $id ? 'Edit popup' : 'Create popup'; ?></h2>
                <form method="post" action="<?php echo esc_url($id ? add_query_arg('popup',$id,$url) : $url); ?>" data-ss-popup-editor>
                    <?php wp_nonce_field('surfside_popup_save','surfside_popup_nonce'); ?>
                    <input type="hidden" name="popup_id" value="<?php echo esc_attr($id); ?>">
                    <input type="hidden" name="surfside_popup_action" value="save">
                    <div class="ss-popup-fields">
                        <label>Headline<input name="popup[headline]" maxlength="120" value="<?php echo esc_attr($item['headline']); ?>"></label>
                        <label>Message <span class="ss-popup-help">(optional)</span><textarea name="popup[message]" rows="4" maxlength="1200"><?php echo esc_textarea($item['message']); ?></textarea></label>
                        <div><strong>Image (optional)</strong>
                            <input type="hidden" name="popup[image_id]" value="<?php echo esc_attr($item['image_id']); ?>">
                            <img class="ss-popup-image-preview" data-ss-popup-image src="<?php echo esc_url($image ?: ''); ?>" alt="" <?php if (!$image) echo 'hidden'; ?>>
                            <div class="ss-popup-actions"><button type="button" class="surfside-staff-button-secondary" data-ss-popup-select>Select or upload image</button><button type="button" class="surfside-staff-button-secondary" data-ss-popup-remove>Remove image</button></div>
                        </div>
                        <label>Image alternative text<input name="popup[image_alt]" maxlength="250" value="<?php echo esc_attr($item['image_alt']); ?>" placeholder="Describe the image and any important text"></label>
                        <div class="ss-popup-two"><label>Button label<input name="popup[button_label]" maxlength="60" value="<?php echo esc_attr($item['button_label']); ?>"></label><label>Button link<input name="popup[button_url]" value="<?php echo esc_attr($item['button_url']); ?>" placeholder="/events/"></label></div>
                        <div class="ss-popup-two"><label>Start (optional)<input type="datetime-local" name="popup[starts_at]" value="<?php echo esc_attr($item['starts_at']); ?>"></label><label>End (required to publish)<input type="datetime-local" name="popup[ends_at]" value="<?php echo esc_attr($item['ends_at']); ?>"></label></div>
                        <p class="ss-popup-help">Times use the church's WordPress timezone: <?php echo esc_html(wp_timezone_string()); ?>. A blank start means immediately after publishing.</p>
                        <div class="ss-popup-two"><label>Show on<select name="popup[placement]"><?php foreach(array('home'=>'Homepage only','all'=>'All eligible public pages','selected'=>'Selected pages') as $value=>$label): ?><option value="<?php echo esc_attr($value); ?>" <?php selected($item['placement'],$value); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?></select></label>
                        <label>Display frequency<select name="popup[frequency]"><?php foreach(array('campaign'=>'Once per campaign','day'=>'Once per day','session'=>'Once per browser session') as $value=>$label): ?><option value="<?php echo esc_attr($value); ?>" <?php selected($item['frequency'],$value); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?></select></label></div>
                        <label data-ss-popup-pages>Selected pages<select name="popup[pages][]" multiple size="5"><?php foreach($pages as $page): if(!surfside_tools_popup_page_allowed($page->ID)) continue; ?><option value="<?php echo esc_attr($page->ID); ?>" <?php selected(in_array((int)$page->ID,array_map('intval',$item['pages']),true)); ?>><?php echo esc_html($page->post_title); ?></option><?php endforeach; ?></select><span class="ss-popup-help">Hold Ctrl or Command to select multiple pages.</span></label>
                        <label>Status<select name="popup[state]"><?php foreach(array('draft'=>'Draft','published'=>'Published / scheduled','disabled'=>'Disabled') as $value=>$label): ?><option value="<?php echo esc_attr($value); ?>" <?php selected($item['state'],$value); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?></select></label>
                        <div class="ss-popup-actions"><button type="button" class="surfside-staff-button-secondary" data-ss-popup-preview>Preview popup</button><button type="submit" class="surfside-staff-button">Save popup</button></div>
                    </div>
                </form>
                <?php if($id): ?><form method="post" action="<?php echo esc_url($url); ?>" data-ss-popup-delete><?php wp_nonce_field('surfside_popup_save','surfside_popup_nonce'); ?><input type="hidden" name="popup_id" value="<?php echo esc_attr($id); ?>"><input type="hidden" name="surfside_popup_action" value="delete"><button type="submit" class="ss-popup-delete">Delete campaign</button></form><?php endif; ?>
            </section>
        </div>
    </div>
    <?php return ob_get_clean();
}
add_shortcode('surfside_staff_website_popups','surfside_tools_staff_website_popups_shortcode');
