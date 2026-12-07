<?php
/** Short-lived, administrator-only diagnostics for verified preview requests. */
if (!defined('ABSPATH')) { exit; }

function surfside_kids_parent_preview_reason($claims) {
    if (surfside_kids_parent_uid_hash($claims)===null) return 'invalid_subject';
    if (($claims['email_verified'] ?? false)!==true) return 'email_unverified';
    if (!defined('SURFSIDE_KIDS_PARENT_TEST_UIDS')) return 'allowlist_missing';
    if (!is_array(SURFSIDE_KIDS_PARENT_TEST_UIDS)) return 'allowlist_invalid';
    if (!in_array($claims['sub'],SURFSIDE_KIDS_PARENT_TEST_UIDS,true)) return 'uid_not_allowed';
    return 'identity_allowed';
}

function surfside_kids_parent_diagnostic_routes() {
    return array(
        '/surfside/v1/kids-family'=>'profile',
        '/surfside/v1/kids-family/safety'=>'safety',
        '/surfside/v1/kids-family/members'=>'members',
        '/surfside/v1/kids-family/checkin'=>'checkin',
    );
}

function surfside_kids_parent_diagnostic_labels() {
    return array(
        'invalid_subject'=>'Firebase subject is invalid',
        'email_unverified'=>'Firebase email is not verified',
        'allowlist_missing'=>'Test UID allowlist is not defined',
        'allowlist_invalid'=>'Test UID allowlist is not an array',
        'uid_not_allowed'=>'Signed-in Firebase UID is not on the allowlist',
        'identity_allowed'=>'Firebase identity accepted; request successful',
        'family_denied'=>'Firebase identity accepted; downstream family authorization denied',
        'request_failed'=>'Firebase identity accepted; request returned an error',
    );
}

/** Only verified Firebase requests are tracked. No raw claims, tokens or identifiers. */
function surfside_kids_parent_diagnostic_context($request,$reason=null) {
    static $pending=null;
    if ($pending===null) $pending=new SplObjectStorage();
    $routes=surfside_kids_parent_diagnostic_routes();
    if ($request->get_method()!=='GET' || !isset($routes[$request->get_route()])) return null;
    if ($reason!==null) {
        if (isset(surfside_kids_parent_diagnostic_labels()[$reason])) $pending[$request]=$reason;
        return null;
    }
    if (!$pending->contains($request)) return null;
    $reason=$pending[$request];
    $pending->detach($request);
    return $reason;
}

function surfside_kids_parent_diagnostic_finish($response,$request) {
    $reason=surfside_kids_parent_diagnostic_context($request);
    if ($reason===null) return;
    $status=$response->get_status();
    if ($reason==='identity_allowed') {
        if ($status===403) $reason='family_denied';
        elseif ($status<200 || $status>=300) $reason='request_failed';
    }
    $route=surfside_kids_parent_diagnostic_routes()[$request->get_route()];
    $key='surfside_kids_preview_diag_'.$route;
    $now=time();
    $old=get_transient($key);
    // Limit repeated identical writes; retain only the latest result per route.
    if (is_array($old) && ($old['reason'] ?? null)===$reason &&
        ($old['status'] ?? null)===$status && ($old['time'] ?? 0)>$now-15) return;
    set_transient($key,array('reason'=>$reason,'status'=>$status,'time'=>$now),900);
}

function surfside_kids_parent_diagnostic_config() {
    if (!defined('SURFSIDE_KIDS_PARENT_TEST_UIDS')) return array('state'=>'Not configured','count'=>0);
    if (!is_array(SURFSIDE_KIDS_PARENT_TEST_UIDS)) return array('state'=>'Invalid configuration (expected an array)','count'=>0);
    $valid=array();
    foreach (SURFSIDE_KIDS_PARENT_TEST_UIDS as $uid) {
        if (surfside_kids_parent_uid_hash(array('sub'=>$uid))!==null) $valid[$uid]=true;
    }
    return array('state'=>'Loaded','count'=>count($valid));
}

function surfside_kids_parent_diagnostics_panel() {
    if (!is_ssl() || !is_user_logged_in() || !surfside_kids_can_configure_module()) return;
    $config=surfside_kids_parent_diagnostic_config();
    $labels=surfside_kids_parent_diagnostic_labels();
    $routes=array('profile'=>'My Family profile','safety'=>'Family safety','members'=>'Family enrollment permissions','checkin'=>'Check-in options');
    ?>
    <section class="surfside-staff-panel">
        <h2>Parent preview authentication</h2>
        <div class="surfside-kids-setting-summary">
            <span>Test UID allowlist <strong><?php echo esc_html($config['state']); ?></strong></span>
            <span>Authorized test UIDs <strong><?php echo esc_html((string)$config['count']); ?></strong></span>
        </div>
        <p>Open My Family or Children’s Check-In on the test phone, then refresh this page. Only the latest verified request per screen is shown (expires after 15 minutes).</p>
        <?php foreach ($routes as $route=>$name) :
            $entry=get_transient('surfside_kids_preview_diag_'.$route);
            $reason=is_array($entry) ? ($entry['reason'] ?? '') : '';
            $known=is_string($reason) && isset($labels[$reason]) && is_int($entry['status'] ?? null) &&
                is_int($entry['time'] ?? null) && $entry['time']>time()-900 && $entry['time']<=time();
            ?>
            <p><strong><?php echo esc_html($name); ?>:</strong>
                <?php echo esc_html($known ? $labels[$reason].' (HTTP '.$entry['status'].', '.gmdate('Y-m-d H:i:s',$entry['time']).' UTC)' : 'No recent verified request'); ?>
            </p>
        <?php endforeach; ?>
        <p class="surfside-staff-muted">No account identifiers, emails, tokens or family details are stored here. If no verified request appears after retrying, check whether the request is reaching WordPress and passing Firebase token verification. Enrollment-permission denial can be normal for an otherwise authorized account.</p>
    </section>
    <?php
}
