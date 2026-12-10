<?php
/** Presentation helpers for the Kids workspace. No authorization or print-state mutations. */
if (!defined('ABSPATH')) { exit; }

function surfside_kids_status_tone($status) {
    if (in_array($status,array('Ready (observed)','Heartbeat received recently','Completed','Simulated'),true)) return 'good';
    if (in_array($status,array('Not ready','Status unavailable','Heartbeat stale','Uncertain','Unknown — Mac not connected'),true)) return 'bad';
    if (in_array($status,array('Queued','Claimed','Sending','Submitted'),true)) return 'pending';
    return 'neutral';
}

function surfside_kids_local_timestamp($utc) {
    if (!is_string($utc) || $utc === '') return '';
    $stamp = strtotime($utc . (str_ends_with($utc,' UTC') ? '' : ' UTC'));
    return $stamp === false ? '' : wp_date('M j, Y · g:i A T',$stamp);
}

function surfside_kids_dashboard_styles() {
    ?>
    <style>
    .surfside-kids-workspace .surfside-staff-panel{padding:clamp(16px,3vw,24px)}
    .surfside-kids-workspace h2{font-size:1.3rem;margin:0 0 14px;line-height:1.35}
    .surfside-kids-workspace h3{font-size:1.08rem;margin:18px 0 10px}
    .surfside-kids-workspace p{margin:8px 0}
    .surfside-kids-nav{display:flex;flex-wrap:wrap;gap:6px;margin:16px 0;border-bottom:1px solid #d4dde7}
    .surfside-kids-nav a{display:inline-flex;align-items:center;padding:12px 20px;color:#34475f;text-decoration:none;font-weight:650;border-bottom:3px solid transparent}
    .surfside-kids-nav a[aria-current=page]{color:#0b4f9c;border-bottom-color:#0b4f9c}
    .surfside-kids-nav a:focus-visible,.surfside-kids-workspace summary:focus-visible{outline:2px solid #0b4f9c;outline-offset:3px}
    .surfside-kids-status{display:inline-flex;align-items:center;gap:6px;font-size:.85rem;font-weight:650;line-height:1.3;border-radius:5px;padding:4px 8px;background:#edf1f5;color:#34475f;max-width:100%;overflow-wrap:anywhere}
    .surfside-kids-status::before{content:"";width:7px;height:7px;border-radius:50%;background:currentColor;flex:none}
    .surfside-kids-status[data-tone=good]{background:#e5f4eb;color:#17603a}
    .surfside-kids-status[data-tone=bad]{background:#fce8e8;color:#9a2525}
    .surfside-kids-status[data-tone=pending]{background:#fff1d9;color:#825100}
    .surfside-kids-setting-summary,.surfside-kids-actions{display:flex;align-items:center;gap:12px 24px;flex-wrap:wrap}
    .surfside-kids-setting-summary span{display:flex;flex-direction:column;gap:3px;color:#506176;font-size:.88rem}
    .surfside-kids-setting-summary strong{color:#071b3a;font-size:1rem}
    .surfside-kids-actions form{margin:0}
    .surfside-kids-workspace .surfside-staff-button,.surfside-kids-workspace .surfside-staff-button-secondary{width:auto;min-height:40px;padding:8px 14px;font-size:.9rem;line-height:1.35;display:inline-flex;align-items:center;justify-content:center;max-width:100%;white-space:normal}
    .surfside-kids-health-top,.surfside-kids-job-main{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px 16px}
    .surfside-kids-health-top{padding-bottom:12px;border-bottom:1px solid #dce5ed}
    .surfside-kids-health-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,230px),1fr));gap:12px;margin:14px 0}
    .surfside-kids-health-card{border:1px solid #dce5ed;border-radius:8px;padding:12px;min-width:0}
    .surfside-kids-health-card strong{overflow-wrap:anywhere}
    .surfside-kids-health-card[data-tone=bad]{border-color:#e6b7b7}
    .surfside-kids-printer-heading,.surfside-kids-server-status{display:flex;align-items:center;flex-wrap:wrap;gap:8px 12px}
    .surfside-kids-printer-heading{justify-content:space-between}
    .surfside-kids-workspace .surfside-kids-printer-message{font-size:.95rem;line-height:1.45;margin:10px 0 8px}
    .surfside-kids-health-card[data-tone=bad] .surfside-kids-printer-message{color:#9a2525;font-weight:600}
    .surfside-kids-server-details{font-size:.82rem;color:#52647a}
    .surfside-kids-queue-disclosure>summary{display:flex;align-items:center;flex-wrap:wrap;gap:8px 14px;list-style:none}
    .surfside-kids-queue-disclosure>summary::-webkit-details-marker{display:none}
    .surfside-kids-queue-disclosure>summary::before{content:"";display:inline-block;width:8px;height:8px;border-right:2px solid currentColor;border-bottom:2px solid currentColor;transform:rotate(-45deg);margin-right:4px;flex:none}
    .surfside-kids-queue-disclosure[open]>summary::before{transform:rotate(45deg)}
    .surfside-kids-queue-heading{font-size:1.3rem;line-height:1.35;font-weight:700;flex:1}
    .surfside-kids-queue-disclosure[open]>summary{margin-bottom:16px}
    .surfside-kids-workspace .surfside-kids-meta{color:#52647a;font-size:.83rem;line-height:1.45}
    .surfside-kids-health-card details,.surfside-kids-job details{margin-top:8px;font-size:.82rem;color:#52647a;overflow-wrap:anywhere}
    .surfside-kids-workspace summary{cursor:pointer}
    .surfside-kids-workspace details p{overflow-wrap:anywhere}
    .surfside-kids-test-form{display:flex;flex-wrap:wrap;align-items:flex-end;gap:10px 16px;margin:10px 0}
    .surfside-kids-test-form label{display:flex;flex-direction:column;gap:4px;font-size:.9rem}
    .surfside-kids-test-form select{min-height:40px;max-width:100%;box-sizing:border-box;padding:7px 9px;border:1px solid #aebbc9;border-radius:6px;background:white;color:#071b3a}
    .surfside-kids-simulated{border-top:1px solid #dce5ed;padding-top:10px;margin-top:12px}
    .surfside-kids-job{padding:11px 0;border-top:1px solid #dce5ed}
    .surfside-kids-job-main>div{min-width:0}
    .surfside-kids-job-main strong{overflow-wrap:anywhere}
    .surfside-kids-job form{margin:8px 0 0}
    .surfside-kids-job-history>summary{padding:10px 0;font-weight:600}
    .kids-roster-counts{padding:14px 0;border-bottom:1px solid #dce5ed}
    .kids-roster-counts strong{font-size:1.45rem}
    .kids-roster-class{margin-top:20px}
    .kids-roster-class h3{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap}
    .kids-roster-child{padding:12px;border:1px solid #dce5ed;border-radius:9px;margin:8px 0;overflow-wrap:anywhere}
    .kids-roster-badges{display:flex;gap:6px;flex-wrap:wrap;margin-top:8px}
    .kids-roster-allergy{color:#9a2525;white-space:pre-wrap}
    .kids-roster-child p{white-space:pre-wrap}
    .surfside-kids-workspace [hidden]{display:none!important}
    @media(max-width:600px){.surfside-kids-test-form{align-items:stretch;flex-direction:column}.surfside-kids-test-form select{width:100%}.surfside-kids-test-form button{align-self:flex-start}.surfside-kids-nav a{padding:11px 15px}}
    </style>
    <?php
}
