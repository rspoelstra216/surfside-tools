<?php
/** Station-bound test phone lookup. A phone match is not an identity grant. */
if (!defined('ABSPATH')) { exit; }

function surfside_kids_web_phone_normalize($value) {
    if (!is_string($value) || strlen($value)>32 ||
        !preg_match('/\\A[+0-9(). -]+\\z/',$value)) return null;
    $digits=str_replace(array(' ','(',')','.','-'),'',$value);
    if (preg_match('/\\A\\+?1([0-9]{10})\\z/',$digits,$parts)) return $parts[1];
    return preg_match('/\\A[0-9]{10}\\z/',$digits) ? $digits : null;
}

function surfside_kids_web_phone_csrf($cookie) {
    return hash_hmac('sha256','surfside-kids-web-phone-v1|'.$cookie,wp_salt('auth'));
}

/** The result is server-side classification only, never family identifiers. */
function surfside_kids_web_phone_candidates($phone) {
    if (surfside_kids_web_phone_normalize($phone)!==$phone || $phone===null) return null;
    global $wpdb;
    $t=surfside_kids_family_table_names();
    // Existing guardian phone fields may use formatted US numbers. Only test
    // families participate; no schema or existing contact changes in this preview.
    $clean="REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(g.phone,' ',''),'(',''),')',''),'.',''),'-','')";
    $rows=$wpdb->get_col($wpdb->prepare("SELECT DISTINCT f.id FROM {$t['families']} f
        INNER JOIN {$t['family_guardians']} m ON m.family_id=f.id
        INNER JOIN {$t['guardians']} g ON g.id=m.guardian_id
        WHERE f.is_test=1 AND $clean IN (%s,%s,%s) LIMIT 2",
        $phone,'1'.$phone,'+1'.$phone));
    if ($wpdb->last_error || !is_array($rows)) return null;
    return $rows;
}

function surfside_kids_web_phone_rate_limit($cookie,$expires,$now) {
    // Shared direct-client limiter plus a separate station-session bucket.
    $ip=surfside_tools_public_api_rate_limit('kids_web_phone',60,900);
    if (is_wp_error($ip)) return false;
    $key='surfside_kids_web_phone_'.hash_hmac('sha256',$cookie,wp_salt('auth'));
    $count=get_transient($key);
    if ($count===false) $count=0;
    // WordPress database-backed transients return scalar integers as strings
    // on subsequent requests; object caches may preserve the integer type.
    // Accept only canonical bounded counter representations, not arbitrary casts.
    if (is_string($count) && preg_match('/\\A(?:[0-9]|10)\\z/',$count)) $count=(int)$count;
    if (!is_int($count) || $count<0 || $count>=10 || $expires<=$now) return false;
    return set_transient($key,$count+1,$expires-$now);
}

/** Return a test-only continuation route, never submitted phone or matching IDs. */
function surfside_kids_web_phone_submit($cookie,$raw,$origin,$now=null,$fetch_site='') {
    $now=$now ?? time();
    if (!surfside_kids_web_qr_enabled()) return array('status'=>403,'reference'=>'W01');
    // A browser or privacy intermediary may suppress Origin or serialize it as
    // null. Treat this as absent, never as proof of origin. Explicit foreign
    // origins and cross-origin Fetch Metadata still fail closed. In all cases
    // the signed station cookie and its secret-bound form token are mandatory.
    if (!in_array($origin,array('https://surfsidefellowship.org','','null'),true) ||
        !in_array($fetch_site,array('','same-origin'),true)) {
        return array('status'=>403,'reference'=>'W02');
    }
    $context=surfside_kids_web_context($cookie,$now);
    if (!$context) return array('status'=>401);
    // Process only our two named fields. Ignore incidental fields added by
    // middleware; the document handler already bounds the entire POST body.
    if (!is_array($raw) || !is_string($raw['phone'] ?? null) ||
        !is_string($raw['surfside_kids_web_csrf'] ?? null)) {
        return array('status'=>403,'reference'=>'W03');
    }
    if (!preg_match('/\A[0-9a-f]{64}\z/',$raw['surfside_kids_web_csrf'])) {
        return array('status'=>403,'reference'=>'W04A');
    }
    if (!hash_equals(surfside_kids_web_phone_csrf($cookie),$raw['surfside_kids_web_csrf'])) {
        return array('status'=>403,'reference'=>'W04B');
    }
    if (!surfside_kids_web_phone_rate_limit($cookie,$context['expires_at'],$now)) return array('status'=>429);
    $phone=surfside_kids_web_phone_normalize($raw['phone']);
    if ($phone===null) return array('status'=>400);
    $ids=surfside_kids_web_phone_candidates($phone);
    if ($ids===null || !surfside_kids_web_returning_begin($cookie,$phone,$ids,$context['expires_at'],$now)) return array('status'=>503);
    $match=count($ids)===0?'none':(count($ids)===1?'matched':'ambiguous');
    // Route the test-only preview automatically. Ambiguous numbers must not
    // be treated as new families. No names, IDs or authorization are issued.
    $routes=array('none'=>'guest','matched'=>'returning','ambiguous'=>'ambiguous');
    $result=array('status'=>200,'next'=>$routes[$match]);
    if (is_user_logged_in() && surfside_kids_can_configure_module()) $result['preview_match']=$match;
    return $result;
}
