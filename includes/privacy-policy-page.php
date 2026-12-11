<?php
/** Public privacy policy for Surfside's website, mobile apps and television apps. */
if (!defined('ABSPATH')) { exit; }

const SURFSIDE_TOOLS_PRIVACY_POLICY_SCHEMA_VERSION = 2;
const SURFSIDE_TOOLS_PRIVACY_POLICY_SCHEMA_OPTION = 'surfside_tools_privacy_policy_schema';

function surfside_tools_privacy_policy_shortcode(){
    $support_email='support@surfsidefellowship.org';
    $deletion_url=home_url('/account-deletion/');
    ob_start(); ?>
    <section class="surfside-privacy-policy alignwide" lang="en" aria-label="Surfside privacy policy">
      <p class="surfside-privacy-policy__eyebrow">Surfside Community Fellowship</p>
      <h1>Privacy Policy</h1>
      <p class="surfside-privacy-policy__languages"><a href="<?php echo esc_url(home_url('/privacy-policy-ko/')); ?>" hreflang="ko" lang="ko">한국어 개인정보 처리방침</a></p>
      <p class="surfside-privacy-policy__lead">This Privacy Policy explains how Surfside Community Fellowship collects, uses, shares, protects, retains, and deletes information through our website (surfsidefellowship.org), mobile apps, and television apps.</p>
      <p class="surfside-privacy-policy__date"><strong>Effective date:</strong> December 10, 2026</p>

      <h2>Information we collect</h2>
      <h3>Account and profile information</h3>
      <p>If you create or use a Surfside account, we collect your name, email address, account identifier, authentication information, account role, and account creation or update timestamps. You may sign in with an email and password or with Google. Surfside does not receive your Google password.</p>

      <h3>Content you choose to save</h3>
      <p>Signed-in users may save Scripture, message notes, annotations, and a private history of prayer requests. This content is associated with the user's Surfside account so it can be synchronized across devices.</p>

      <h3>Contact and prayer submissions</h3>
      <p>When you contact the church through the app or website, we collect the information you provide, which may include your name, email address, phone number, preferred contact method, message, and prayer request. For a Church Prayer List submission, we also collect your selected name display, requested active period, and review or lifecycle status.</p>

      <h3>Notifications and device information</h3>
      <p>If you enable notifications, we collect an Expo push token, device platform, notification preferences, and registration timestamps. The app also stores preferences locally on your device, such as Bible-version and notification choices. Surfside does not collect precise location, contacts, photos, microphone recordings, advertising identifiers, or payment-card information through the app.</p>

      <h3>Website security and technical information</h3>
      <p>Our website and service providers may process limited technical information such as IP address, browser or device information, request timestamps, security events, and essential cookies. The website contact form uses Cloudflare Turnstile to prevent automated abuse.</p>

      <h3>Television apps and video streaming</h3>
      <p>Surfside offers television apps on supported platforms, including Samsung Tizen, Roku, Amazon Fire TV, Apple TV, and Google TV. Our TV apps do not require an account or sign-in, and do not ask viewers to enter a name, email address, phone number, payment information, or other personal details. We do not use these apps to create individualized viewer profiles or for targeted advertising.</p>
      <p>The TV apps request public church information, events, livestreams, recorded full worship services, and archived sermons from our WordPress services and video delivery providers, including Cloudflare Stream and Cloudflare R2. These services may process technical request information such as IP addresses, device or application details, requested content, request times, and diagnostic or security events. Surfside does not intentionally collect TV viewers' names or contact details through these apps.</p>

      <h3>Surfside Kids and children's ministry</h3>
      <p>Parents and guardians may provide family and guardian names, contact details, family relationships, children's names, birth dates, grades and ministry groups, authorized pickup information, emergency contacts, and voluntarily supplied allergy, medical and care instructions. We may also collect attendance, check-in and check-out records, security claim identifiers, phone verification status, SMS preferences, consent history and messaging activity.</p>

      <h2>How we use information</h2>
      <ul>
        <li>Provide authentication, account synchronization, saved content, prayer history, and staff-authorized features.</li>
        <li>Deliver church information, events, Bible content, livestreams, recorded worship services, archived sermons, and notifications selected by the user.</li>
        <li>Route contact and prayer messages to the appropriate church staff or prayer team.</li>
        <li>Review and publish Church Prayer List submissions according to the submitter's choices.</li>
        <li>Administer children's ministry, support children's safety and care, facilitate secure check-in and pickup, maintain attendance records, and communicate with parents and guardians.</li>
        <li>Protect the app, website, accounts, and forms from abuse; diagnose failures; and maintain reliable service.</li>
        <li>Respond to support, privacy, and deletion requests and comply with applicable legal obligations.</li>
      </ul>

      <h2>When information is shared</h2>
      <p>Surfside does not sell personal information and does not share it for targeted advertising. We disclose information only as needed for the purposes described in this policy:</p>
      <ul>
        <li><strong>Church recipients:</strong> Contact and prayer messages are shared with the staff, pastoral staff, or prayer team appropriate to the category and audience you select.</li>
        <li><strong>Church Prayer List:</strong> If you request publication, approved prayer text and either your name or an anonymous label may be shown to app users for the period you select.</li>
        <li><strong>Service providers:</strong> Google Firebase provides authentication and cloud data storage; Google supports optional Google Sign-In; Expo supports push-notification delivery; our WordPress, hosting, and email providers operate the website and route messages; and Cloudflare protects website forms and provides video streaming and media delivery (including Turnstile, Stream, and R2).</li>
        <li><strong>Children's ministry:</strong> Family and care information is available only to authorized staff and volunteers as needed for their responsibilities. Twilio supports phone verification and text message delivery.</li>
        <li><strong>Legal and safety needs:</strong> We may disclose information when reasonably necessary to comply with law, protect people, investigate abuse, or protect Surfside's rights and services.</li>
      </ul>
      <p>Mobile information will not be sold or shared with third parties or affiliates for marketing or promotional purposes. All the above categories exclude text messaging originator opt-in data and consent; this information won’t be shared with any third parties.</p>
      <p>The website and apps may link to services such as YouTube, Twitch, Facebook, Google Maps, YouVersion, and third-party giving pages. Information you provide directly to those services is governed by their own privacy policies. Television platform operators may independently process device or app information under their own privacy policies; Surfside does not control those independent practices.</p>

      <h2>Data security</h2>
      <p>We use HTTPS for data in transit, authenticated access and role-based restrictions for protected functions, and access controls provided by our service providers. Access to personal information is limited to people and providers who need it for the purposes described above. No security method is perfect, but we take reasonable steps to protect information against unauthorized access, alteration, disclosure, or destruction.</p>

      <h2>Retention and deletion</h2>
      <ul>
        <li>Account profiles and synchronized account content are retained while the account exists and are deleted when the account is deleted. Separately maintained children's ministry records are handled as described below.</li>
        <li>Surfside Kids family, care, attendance and pickup records are retained as reasonably necessary for ministry administration, safety and applicable obligations. Parents and guardians may request access, correction or deletion of their family's information. Limited records may be retained as needed for safety, consent documentation, honoring opt-outs or legal obligations.</li>
        <li>Push-notification registrations are retained while active and are removed when the associated account is deleted, the token is reported invalid, or deletion is otherwise requested.</li>
        <li>Private contact-form and prayer-request emails are retained for up to 12 months, then deleted.</li>
        <li>Church Prayer List submissions remain active for the selected 7-, 14-, or 30-day period. Completed records are deleted after 90 days.</li>
        <li>Verified privacy and deletion requests are fulfilled within 30 days.</li>
        <li>Local app preferences remain on the device until changed, cleared, or the app is uninstalled.</li>
      </ul>
      <p>Service providers may retain limited security, backup, and transaction logs according to their own retention schedules or legal obligations.</p>

      <h2>Your choices and requests</h2>
      <p>You may change notification categories in the app, choose whether a Church Prayer List submission displays your name, and choose the requested active period for that submission. You may delete your Surfside account from the app or request help without the app.</p>
      <p><a class="surfside-privacy-policy__button" href="<?php echo esc_url($deletion_url); ?>">View account and data deletion instructions</a></p>
      <p>For access, correction, deletion, or other privacy questions, email <a href="mailto:<?php echo esc_attr($support_email); ?>"><?php echo esc_html($support_email); ?></a>. We may need to verify your identity before acting on a request.</p>

      <h2>Surfside Kids SMS communications</h2>
      <p>Parents and guardians may voluntarily enroll in non-promotional text message notifications concerning children's ministry check-in, pickup, digital pickup claim tags, requests to contact or return to children's ministry staff, and children's care. One-time verification codes may also be sent when requested to verify a mobile number.</p>
      <p>Message frequency varies. Message and data rates may apply. Reply STOP to unsubscribe or HELP for assistance. You may also manage your SMS preferences in My Family. SMS consent is optional and is not required for routine children's ministry check-in or participation.</p>
      <p>See our <a href="<?php echo esc_url(home_url('/sms-terms/')); ?>">SMS Terms and Conditions</a> for more information.</p>

      <h2>Children's privacy</h2>
      <p>The Surfside website and apps are intended for a general church audience and are not designed to collect personal information directly from children. Surfside Kids enables parents and legal guardians to provide and manage their children's information for ministry participation, safety, care, check-in and secure pickup. We do not use children's information for advertising, marketing or commercial profiling. Parents and legal guardians may request access, correction or deletion by contacting us. If a child submits personal information directly without appropriate parental authorization, we will review it and take appropriate action.</p>

      <h2>Changes to this policy</h2>
      <p>We may update this policy as the app, website, or legal requirements change. We will post the revised policy on this page and update the effective date.</p>

      <h2>Contact us</h2>
      <p>Surfside Community Fellowship<br>Email: <a href="mailto:<?php echo esc_attr($support_email); ?>"><?php echo esc_html($support_email); ?></a><br>Phone: <a href="tel:+13216072111">(321) 607-2111</a></p>
    </section>
    <?php echo surfside_tools_privacy_policy_styles(); ?>
    <?php return ob_get_clean();
}
/** Both language editions use the same layout and colors. */
function surfside_tools_privacy_policy_styles(){
    ob_start(); ?>
    <style>
      .surfside-privacy-policy{width:100%;max-width:var(--wp--style--global--wide-size,80rem);margin-left:auto!important;margin-right:auto!important;padding:clamp(28px,5vw,64px);box-sizing:border-box;border:1px solid #dbe5ea;border-radius:18px;background:#fff;box-shadow:0 12px 35px rgba(24,33,43,.07);color:#293743}.surfside-privacy-policy__eyebrow{margin:0 0 10px;color:#176a9a;font-size:.85rem;font-weight:800;letter-spacing:.1em;text-transform:uppercase}.surfside-privacy-policy h1{margin:0 0 18px;color:#18212b;font-size:clamp(2.4rem,5vw,4rem);line-height:1.05;letter-spacing:-.035em}.surfside-privacy-policy__languages{margin:0 0 8px;font-size:.96rem;font-weight:700}.surfside-privacy-policy__lead{max-width:62rem;margin-bottom:14px;color:#4c5c68;font-size:clamp(1.05rem,2vw,1.2rem);line-height:1.7}.surfside-privacy-policy__date{display:inline-block;margin:0 0 14px;padding:7px 12px;border-radius:999px;background:#edf6fa;color:#28556e;font-size:.92rem}.surfside-privacy-policy h2{margin:44px 0 20px;padding-bottom:10px;border-bottom:2px solid #dbeaf1;color:#18384b;font-size:clamp(1.65rem,3vw,2.15rem);line-height:1.2}.surfside-privacy-policy h3{margin:26px 0 10px;color:#18212b;font-size:1.25rem;line-height:1.3}.surfside-privacy-policy p,.surfside-privacy-policy li{line-height:1.7}.surfside-privacy-policy ul{padding-left:1.35rem}.surfside-privacy-policy li+li{margin-top:10px}.surfside-privacy-policy a:not(.surfside-privacy-policy__button){color:#176a9a;text-underline-offset:3px}.surfside-privacy-policy__button{display:inline-block;padding:13px 19px;border-radius:9px;background:#176a9a;color:#fff!important;font-weight:700;text-decoration:none;box-shadow:0 5px 14px rgba(23,106,154,.2)}.surfside-privacy-policy__button:hover,.surfside-privacy-policy__button:focus{background:#0f577f;color:#fff!important}@media(max-width:600px){.surfside-privacy-policy{padding:26px 20px;border-radius:12px}.surfside-privacy-policy h2{margin-top:36px}}
    </style>
    <?php return ob_get_clean();
}
add_shortcode('surfside_privacy_policy','surfside_tools_privacy_policy_shortcode');

/** Public SMS program terms; the site administrator publishes the page. */
function surfside_tools_sms_terms_shortcode(){
    $support_email='support@surfsidefellowship.org';
    ob_start(); ?>
    <section class="surfside-privacy-policy alignwide" lang="en" aria-label="Surfside SMS Terms and Conditions">
      <p class="surfside-privacy-policy__eyebrow">Surfside Community Fellowship</p>
      <h1>SMS Terms and Conditions</h1>
      <p class="surfside-privacy-policy__lead">Optional text messaging for Surfside Kids parents and guardians.</p>

      <h2>Program description</h2>
      <p>Surfside Community Fellowship offers recurring automated, non-promotional text messages related to children's ministry participation, communication and safety. Messages may include check-in and pickup notifications, digital pickup claim tags, requests to contact or return to children's ministry staff, and notifications related to children's care. One-time phone verification codes may also be sent when requested.</p>

      <h2>Consent</h2>
      <p>By voluntarily enrolling in Surfside Kids SMS notifications, you authorize Surfside Community Fellowship to send these messages to the mobile number you provide. Consent is not a condition of church attendance, children's ministry participation, or standard check-in and pickup. Provide a number you own or are authorized to use and update it if it changes.</p>

      <h2>Message frequency and charges</h2>
      <p>Message frequency varies. Message and data rates may apply. Surfside Community Fellowship does not charge a subscription fee for this service; your wireless provider may impose charges.</p>

      <h2>Opting out</h2>
      <p>Reply STOP at any time to cancel text message notifications. You may receive a final confirmation message. You may also withdraw consent through My Family. Opting out does not affect standard check-in, pickup or ministry participation. If you wish to receive messages again, follow the available re-enrollment instructions in My Family.</p>

      <h2>Help and support</h2>
      <p>Reply HELP for assistance, or contact Surfside Community Fellowship at <a href="mailto:<?php echo esc_attr($support_email); ?>"><?php echo esc_html($support_email); ?></a> or <a href="tel:+13216072111">(321) 607-2111</a>.</p>

      <h2>Message delivery</h2>
      <p>Wireless carriers are not liable for delayed or undelivered messages. Text messaging is a convenience and should not be relied upon as the sole means of emergency communication.</p>

      <h2>Privacy</h2>
      <p>Mobile information will not be sold or shared with third parties or affiliates for marketing or promotional purposes. Text messaging originator opt-in data and consent will not be shared with any third parties. Read our <a href="<?php echo esc_url(home_url('/privacy-policy/')); ?>">Privacy Policy</a> for details.</p>

      <h2>Changes to these terms</h2>
      <p>We may update these terms as our services or applicable requirements change. Revised terms will be published on this page.</p>
    </section>
    <?php echo surfside_tools_privacy_policy_styles(); ?>
    <?php return ob_get_clean();
}
add_shortcode('surfside_sms_terms','surfside_tools_sms_terms_shortcode');

/** Create and register the public Privacy Policy once after this schema version is deployed. */
function surfside_tools_provision_privacy_policy_page(){
    if(!is_admin())return;
    $installed=(int)get_option(SURFSIDE_TOOLS_PRIVACY_POLICY_SCHEMA_OPTION,0);
    if($installed>=SURFSIDE_TOOLS_PRIVACY_POLICY_SCHEMA_VERSION)return;

    $page=get_page_by_path('privacy-policy',OBJECT,'page');
    $changed=false;
    $page_id=0;
    if($page instanceof WP_Post){
        $page_id=(int)$page->ID;
        $content=(string)$page->post_content;
        $wordpress_placeholder=strpos($content,'Suggested text:')!==false;
        $managed=trim($content)===''||has_shortcode($content,'surfside_privacy_policy')||$wordpress_placeholder;
        if($managed&&((string)$page->post_title!=='Privacy Policy'||trim((string)$page->post_content)!=='[surfside_privacy_policy]'||(string)$page->post_status!=='publish')){
            $result=wp_update_post(array('ID'=>$page_id,'post_title'=>'Privacy Policy','post_content'=>'[surfside_privacy_policy]','post_status'=>'publish'),true);
            if(is_wp_error($result))return;
            $changed=true;
        }
    }else{
        $result=wp_insert_post(array('post_title'=>'Privacy Policy','post_name'=>'privacy-policy','post_content'=>'[surfside_privacy_policy]','post_status'=>'publish','post_type'=>'page'),true);
        if(is_wp_error($result)||!$result)return;
        $page_id=(int)$result;
        $changed=true;
    }

    if($page_id)update_option('wp_page_for_privacy_policy',$page_id);
    update_option(SURFSIDE_TOOLS_PRIVACY_POLICY_SCHEMA_OPTION,SURFSIDE_TOOLS_PRIVACY_POLICY_SCHEMA_VERSION,false);
    if($changed)flush_rewrite_rules(false);
}
add_action('admin_init','surfside_tools_provision_privacy_policy_page',7);
