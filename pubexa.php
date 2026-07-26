<?php
/**
 * Plugin Name:       PubExa
 * Plugin URI:        https://info.pubexa.com/
 * Description:       Mobile-first contextual ad tabs on scroll, plus a separate desktop ad unit via the [pubexa_ad] shortcode, automatic insertion, or an Elementor widget. Page-level opt-outs via Elementor Page Settings when Elementor is active. Connects only to the PubExa Ad server.
 * Version:           1.6.2
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            PubExa LLC
 * Author URI:        https://pubexa.com/
 * License:           GPL v2 or later
 * Text Domain:       pubexa
 */
if(!defined('ABSPATH')){exit;}
define('PUBEXA_VERSION','1.6.2');
define('PUBEXA_FILE',__FILE__);
define('PUBEXA_DIR',plugin_dir_path(__FILE__));
define('PUBEXA_SLUG','pubexa');
// The plugin connects only to the PubExa Ad server. The URL is fixed here
// and is not editable from the dashboard.
if(!defined('PUBEXA_SERVER_URL')){define('PUBEXA_SERVER_URL','https://pub.pubexa.com/api/plugin/serve');}
require_once PUBEXA_DIR.'pubexa-local-ads.php';
require_once PUBEXA_DIR.'pubexa-transfer.php';

// Elementor integration — loads only when Elementor (>=3.5) is active.
// On any WP install without Elementor, nothing below is parsed or executed.
//
// Load-order note: Elementor fires the 'elementor/loaded' action the moment
// its main plugin file finishes loading. If Elementor is listed before
// PubExa in WP's active-plugins order (e.g. alphabetically), the action
// has already fired by the time this code runs and add_action() alone would
// miss it. The did_action() fallback calls the boot immediately in that
// case. require_once inside the boot makes double-invocation safe.
function pubexa_elementor_boot(){
    if (!defined('ELEMENTOR_VERSION')) return;
    if (version_compare(ELEMENTOR_VERSION, '3.5.0', '<')) return;
    require_once PUBEXA_DIR . 'pubexa-elementor.php';
}
add_action('elementor/loaded', 'pubexa_elementor_boot');
if (did_action('elementor/loaded')) {
    pubexa_elementor_boot();
}

// ── HELPERS ──────────────────────────────────────────────────────────────────
function pubexa_is_rtl(){return is_rtl();}
function pubexa_default_animation(){return pubexa_is_rtl()?'slide_right':'slide_left';}
function pubexa_default_colors(){return['#fde8e8','#e8f4fd','#e8fde8','#fdf5e8','#f0e8fd'];}

// ── SANITIZERS ────────────────────────────────────────────────────────────────
function pubexa_sanitize_source($v){return in_array($v,['remote','local','hybrid','preview','nohome','off'],true)?$v:'preview';}
function pubexa_sanitize_cookie_mode($v){return in_array($v,['off','on','have_own'],true)?$v:'off';}
function pubexa_sanitize_scroll_gap($v){return max(100,min(2000,absint($v)));}
function pubexa_sanitize_tab_height($v){return max(6,min(25,absint($v)));}
function pubexa_sanitize_opacity($v){return max(20,min(100,absint($v)));}
function pubexa_sanitize_anim_bottom($v){
    $ok=['none','slide_up','slide_left','slide_right','diagonal_left','diagonal_right','diagonal_up_left','diagonal_up_right'];
    return in_array($v,$ok,true)?$v:'none';
}
function pubexa_sanitize_animation($v){
    $ok=['none','slide_down','slide_left','slide_right','diagonal_left','diagonal_right','diagonal_up_left','diagonal_up_right'];
    return in_array($v,$ok,true)?$v:'';
}
function pubexa_sanitize_colors($v){
    $arr=json_decode(stripslashes($v),true);
    if(!is_array($arr))return'';
    return wp_json_encode(array_values(array_filter(array_map('sanitize_hex_color',array_map('trim',$arr)))));
}
function pubexa_sanitize_desktop_placement($v){
    return in_array($v, ['off','shortcode_only','auto_only','shortcode_and_auto'], true) ? $v : 'auto_only';
}
function pubexa_sanitize_desktop_exclude_urls($v){
    // One URL or path per line. Keep text as-is (just trimmed lines); no HTML.
    $v = (string) $v;
    $lines = preg_split('/\r\n|\r|\n/', $v);
    $clean = [];
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '') continue;
        // Strip tags; 500-char cap per line is defensive.
        $line = wp_strip_all_tags($line);
        if ($line !== '') $clean[] = substr($line, 0, 500);
    }
    return implode("\n", $clean);
}
// True when the install is connected (Site ID set).
function pubexa_is_connected(){
    return trim((string) get_option('pubexa_site_id','')) !== '';
}
// ── SETTINGS HASH ─────────────────────────────────────────────────────────────
function pubexa_get_settings_hash(){$h=get_option('pubexa_settings_hash','');return $h?:pubexa_update_settings_hash();}
function pubexa_update_settings_hash(){
    $h=substr(md5(implode('|',[get_option('pubexa_ad_source','preview'),get_option('pubexa_site_id','')])),0,12);
    update_option('pubexa_settings_hash',$h);return $h;
}

// ── REGISTER SETTINGS (קבוצה נפרדת לכל טאב) ─────────────────────────────────
function pubexa_sanitize_cardrow_count($v){$v=absint($v);if($v<1)$v=1;if($v>12)$v=12;return $v;}
function pubexa_shortcode_width_att($v){
    $v = trim((string) $v);
    if ($v === '') return null;                       // not supplied -> use the global setting
    if (in_array(strtolower($v), array('full','100%','auto'), true)) return 0;  // fill the container
    return pubexa_sanitize_cardrow_maxwidth($v);
}
function pubexa_sanitize_cardrow_shadow($v){$v=strtolower(trim((string)$v));return in_array($v,array('none','soft','medium','strong'),true)?$v:'none';}
function pubexa_sanitize_cardrow_maxwidth($v){$v=absint($v);if($v===0)return 0;if($v<200)$v=200;if($v>3000)$v=3000;return $v;}
function pubexa_sanitize_cardrow_placement($v){return in_array($v,array('shortcode_only','auto_before_footer'),true)?$v:'shortcode_only';}
add_action('admin_init','pubexa_register_settings');
function pubexa_register_settings(){
    // General — connection + attribution only
    foreach([
        'pubexa_site_id'         =>['string', 'sanitize_text_field', ''],
        'pubexa_cookie_mode'     =>['string', 'pubexa_sanitize_cookie_mode', 'off'],
        'pubexa_cookie_text'     =>['string', 'sanitize_text_field', 'This site uses cookies for advertising and measurement.'],
        'pubexa_privacy_url'     =>['string', 'esc_url_raw', 'https://info.pubexa.com/privacy-policy/'],
        'pubexa_cookie_url'      =>['string', 'esc_url_raw', 'https://info.pubexa.com/cookie-notice/'],
    ] as $k=>$c)
        register_setting('pubexa_general',$k,['type'=>$c[0],'sanitize_callback'=>$c[1],'default'=>$c[2],'show_in_rest'=>false]);
    // Mobile (group name kept as pubexa_display for backward compat) — ad source + visuals
    foreach([
        'pubexa_ad_source'         =>['string', 'pubexa_sanitize_source',      'preview'],
        'pubexa_hide_on_home'      =>['integer','absint',                      0],
        'pubexa_header_offset'     =>['integer','absint',                          0],
        'pubexa_scroll_gap'        =>['integer','pubexa_sanitize_scroll_gap',  300],
        'pubexa_tab_height'        =>['integer','pubexa_sanitize_tab_height',   15],
        'pubexa_animation'         =>['string', 'pubexa_sanitize_animation',   ''],
        'pubexa_animation_bottom'  =>['string', 'pubexa_sanitize_anim_bottom', 'none'],
        'pubexa_bg_opacity'        =>['integer','pubexa_sanitize_opacity',      88],
        'pubexa_colors'            =>['string', 'pubexa_sanitize_colors',      ''],
    ] as $k=>$c)
        register_setting('pubexa_display',$k,['type'=>$c[0],'sanitize_callback'=>$c[1],'default'=>$c[2],'show_in_rest'=>false]);
    // Desktop — master toggle + placement + auto-insertion + exclusions
    foreach([
        'pubexa_desktop_enabled'                  =>['integer','absint',                                 0],
        'pubexa_desktop_placement'                =>['string', 'pubexa_sanitize_desktop_placement',  'auto_only'],
        'pubexa_desktop_auto_pos_before_content'  =>['integer','absint',                                 0],
        'pubexa_desktop_auto_pos_after_paragraph_2'=>['integer','absint',                                 1],
        'pubexa_desktop_auto_pos_after_content'   =>['integer','absint',                                 0],
        'pubexa_desktop_pos_before_count' =>['integer','pubexa_sanitize_cardrow_count', 1],
        'pubexa_desktop_pos_para2_count'  =>['integer','pubexa_sanitize_cardrow_count', 1],
        'pubexa_desktop_pos_after_count'  =>['integer','pubexa_sanitize_cardrow_count', 1],
        'pubexa_desktop_skip_home'       =>['integer','absint',                                 0],
        'pubexa_desktop_skip_posts'      =>['integer','absint',                                 0],
        'pubexa_desktop_skip_pages'      =>['integer','absint',                                 0],
        'pubexa_desktop_skip_archives'   =>['integer','absint',                                 0],
        'pubexa_desktop_prefer_shortcode'=>['integer','absint',                                 1],
        'pubexa_desktop_exclude_urls'    =>['string', 'pubexa_sanitize_desktop_exclude_urls',''],
    ] as $k=>$c)
        register_setting('pubexa_desktop',$k,['type'=>$c[0],'sanitize_callback'=>$c[1],'default'=>$c[2],'show_in_rest'=>false]);
    // Post row — native card row (own page)
    foreach([
        'pubexa_cardrow_enabled'   =>['integer','absint',                                 0],
        'pubexa_cardrow_count'     =>['integer','pubexa_sanitize_cardrow_count',          3],
        'pubexa_cardrow_maxwidth'  =>['integer','pubexa_sanitize_cardrow_maxwidth',         0],
        'pubexa_cardrow_shadow'    =>['string', 'pubexa_sanitize_cardrow_shadow',      'none'],
        'pubexa_cardrow_placement' =>['string', 'pubexa_sanitize_cardrow_placement','shortcode_only'],
    ] as $k=>$c)
        register_setting('pubexa_postrow',$k,['type'=>$c[0],'sanitize_callback'=>$c[1],'default'=>$c[2],'show_in_rest'=>false]);
}

// ── ASSETS ────────────────────────────────────────────────────────────────────
// All CSS/JS lives in real files under assets/ and is registered here, then
// enqueued by whichever component actually renders. Dynamic values (settings,
// ads, nonces, i18n) are passed with wp_add_inline_script(), never printed as
// inline script or style tags.

function pubexa_asset($rel){ return plugin_dir_url(__FILE__).'assets/'.ltrim($rel,'/'); }

add_action('wp_enqueue_scripts','pubexa_register_assets',5);
function pubexa_register_assets(){
    $v = PUBEXA_VERSION;

    // Styles
    wp_register_style('pubexa-tabs',        pubexa_asset('css/pubexa-tabs.css'),        [],               $v);
    wp_register_style('pubexa-tabs-top',    pubexa_asset('css/pubexa-tabs-top.css'),    ['pubexa-tabs'],  $v);
    wp_register_style('pubexa-tabs-bottom', pubexa_asset('css/pubexa-tabs-bottom.css'), ['pubexa-tabs'],  $v);
    wp_register_style('pubexa-leader',      pubexa_asset('css/pubexa-leader.css'),      [],               $v);
    wp_register_style('pubexa-cards',       pubexa_asset('css/pubexa-cards.css'),       [],               $v);

    // Scripts (all in the footer except the visitor-id helper, which other
    // scripts read from and which must define window.pubexaVid early).
    wp_register_script('pubexa-vid',          pubexa_asset('js/pubexa-vid.js'),          [],             $v, false);
    wp_register_script('pubexa-consent',      pubexa_asset('js/pubexa-consent.js'),      [],             $v, true);
    // The tab strips declare pubexa-tabs-serve as a hard dependency so WordPress
    // guarantees it is printed first. In local/preview mode the module still loads
    // but stays inert — it only defines window.__pubexaTabs and issues no request
    // unless serve() is called, which happens only when serve_client is true.
    wp_register_script('pubexa-tabs-serve',   pubexa_asset('js/pubexa-tabs-serve.js'),   ['pubexa-vid'], $v, true);
    wp_register_script('pubexa-tabs',         pubexa_asset('js/pubexa-tabs.js'),         ['pubexa-vid','pubexa-tabs-serve'], $v, true);
    wp_register_script('pubexa-tabs-bottom',  pubexa_asset('js/pubexa-tabs-bottom.js'),  ['pubexa-vid','pubexa-tabs-serve'], $v, true);
    wp_register_script('pubexa-leader',       pubexa_asset('js/pubexa-leader.js'),       ['pubexa-vid'], $v, true);
    wp_register_script('pubexa-cards',        pubexa_asset('js/pubexa-cards.js'),        ['pubexa-vid'], $v, true);
    wp_register_script('pubexa-desktop-auto', pubexa_asset('js/pubexa-desktop-auto.js'), [],             $v, true);
}

// ── ENQUEUE ADMIN CSS ──────────────────────────────────────────────────────────
add_action('admin_enqueue_scripts','pubexa_admin_enqueue');
function pubexa_admin_enqueue($hook){
    if(strpos($hook,'pubexa')===false && strpos($hook,'toplevel_page_pubexa')===false)return;
    wp_enqueue_style('pubexa-admin',plugin_dir_url(__FILE__).'pubexa-admin.css',[],PUBEXA_VERSION);

    // Shared admin behaviour (help tooltips) on every PubExa settings page.
    wp_enqueue_script('pubexa-admin-common', pubexa_asset('js/admin/pubexa-admin-common.js'), [], PUBEXA_VERSION, true);

    // Page-specific admin scripts.
    if(strpos($hook,'pubexa-display')!==false){                       // Mobile page
        wp_enqueue_script('pubexa-admin-mobile', pubexa_asset('js/admin/pubexa-admin-mobile.js'), [], PUBEXA_VERSION, true);
        wp_enqueue_script('pubexa-admin-colors', pubexa_asset('js/admin/pubexa-admin-colors.js'), [], PUBEXA_VERSION, true);
    }
    if(strpos($hook,'pubexa-desktop')!==false){                       // Desktop page
        wp_enqueue_script('pubexa-admin-desktop', pubexa_asset('js/admin/pubexa-admin-desktop.js'), [], PUBEXA_VERSION, true);
    }
}



/* ──────────────────────────────────────────────────────────────
   PubExa Deactivate Flow — minimal patch on 4.6.0
   קבצים שנגעו: pubexa.php (כאן), uninstall.php
   CSS:          נוסף בסוף pubexa-admin.css עם selectors מבודדים
   ────────────────────────────────────────────────────────────── */

// א. Enqueue CSS בדף plugins.php בלבד
add_action('admin_enqueue_scripts', 'pubexa_deactivate_enqueue');
function pubexa_deactivate_enqueue($hook) {
    if ($hook !== 'plugins.php') return;
    wp_enqueue_style(
        'pubexa-admin',
        plugin_dir_url(__FILE__) . 'pubexa-admin.css',
        [],
        PUBEXA_VERSION
    );
    wp_enqueue_script(
        'pubexa-admin-deactivate',
        pubexa_asset('js/admin/pubexa-admin-deactivate.js'),
        [],
        PUBEXA_VERSION,
        true
    );
    wp_add_inline_script(
        'pubexa-admin-deactivate',
        'window.PubExaDeactivate=' . wp_json_encode([
            'nonce' => wp_create_nonce('ffd_choice_v1'),
            'ajax'  => admin_url('admin-ajax.php'),
        ]) . ';',
        'before'
    );
}

// ב. רינדר modal בפוטר של plugins.php בלבד
add_action('admin_footer-plugins.php', 'pubexa_deactivate_modal');
function pubexa_deactivate_modal() {
    $nonce = wp_create_nonce('ffd_choice_v1');
    $ajax  = admin_url('admin-ajax.php');
    ?>
    <div id="ffd-overlay" role="dialog" aria-modal="true" aria-labelledby="ffd-t">
      <div id="ffd-box" tabindex="-1">

        <!-- STEP 1 -->
        <div id="ffd-s1">
          <div class="ffd-head">
            <h2 class="ffd-htitle" id="ffd-t">
              <span style="font-family:'Segoe Print','Patrick Hand',cursive;font-style:italic;letter-spacing:-1px">
                <span style="color:#111">Pub</span><span style="color:#2563EB">E</span><span style="color:#16A34A">x</span><span style="color:#F97316">a</span>
              </span>
              &nbsp;&mdash;&nbsp;<?php esc_html_e('Before Deactivating','pubexa');?>
            </h2>
            <button class="ffd-x" id="ffd-close" aria-label="<?php esc_attr_e('Cancel','pubexa');?>">&#x2715;</button>
          </div>
          <div class="ffd-body">
            <p class="ffd-desc"><?php esc_html_e('Please tell us your intention so we can handle your data correctly:','pubexa');?></p>

            <label class="ffd-opt" id="ffd-l1">
              <input type="radio" name="ffd_c" value="temp" id="ffd-r1">
              <div class="ffd-opt-cnt">
                <div class="ffd-opt-title"><?php esc_html_e('Just temporarily disabling','pubexa');?></div>
                <div class="ffd-opt-desc"><?php esc_html_e("I'll reactivate soon. Keep all data intact.",'pubexa');?></div>
              </div>
            </label>

            <label class="ffd-opt" id="ffd-l2">
              <input type="radio" name="ffd_c" value="remove_keep" id="ffd-r2">
              <div class="ffd-opt-cnt">
                <div class="ffd-opt-title"><?php esc_html_e('Removing the plugin, keeping all data','pubexa');?></div>
                <div class="ffd-opt-desc"><?php esc_html_e('Ads, analytics and settings stay in the database. Reinstall anytime to restore.','pubexa');?></div>
              </div>
            </label>

            <label class="ffd-opt ffd-opt-danger" id="ffd-l3">
              <input type="radio" name="ffd_c" value="remove_delete" id="ffd-r3">
              <div class="ffd-opt-cnt">
                <div class="ffd-opt-title" style="color:#dc2626"><?php esc_html_e('Removing the plugin and deleting all data','pubexa');?></div>
                <div class="ffd-opt-desc"><?php esc_html_e('All ads, analytics, settings and DB tables will be permanently erased on deletion.','pubexa');?></div>
              </div>
            </label>

            <div class="ffd-warn" id="ffd-warn">&#9888; <?php esc_html_e('This cannot be undone. All PubExa data will be permanently deleted.','pubexa');?></div>
          </div>
          <div class="ffd-foot">
            <button class="ffd-btn-c" id="ffd-cancel"><?php esc_html_e('Cancel','pubexa');?></button>
            <button class="ffd-btn-p" id="ffd-next" disabled><?php esc_html_e('Continue →','pubexa');?></button>
          </div>
        </div><!-- /s1 -->

        <!-- STEP 2 — בחירת סיבה + שדה דינמי -->
        <div id="ffd-s2" style="display:none">
          <div class="ffd-head">
            <h2 class="ffd-htitle">
              <span style="font-family:'Segoe Print','Patrick Hand',cursive;font-style:italic;letter-spacing:-1px">
                <span style="color:#111">Pub</span><span style="color:#2563EB">E</span><span style="color:#16A34A">x</span><span style="color:#F97316">a</span>
              </span>
              &nbsp;&mdash;&nbsp;<?php esc_html_e('Before you remove PubExa','pubexa');?>
            </h2>
          </div>
          <div class="ffd-body">
            <p class="ffd-desc">
              <?php esc_html_e("Before you go, we'd appreciate knowing why you're removing PubExa. Your feedback is anonymous and optional, and helps us improve the plugin.",'pubexa');?>
            </p>

            <!-- 4 אפשרויות סיבה — textarea inline מתחת לאפשרות הפעילה -->
            <div class="ffd-cats" id="ffd-cats">

              <div class="ffd-cat-wrap" id="ffd-cw-1">
                <label class="ffd-cat" id="ffd-cat-1">
                  <input type="radio" name="ffd_cat" value="unmet_expectations" id="ffd-rc1">
                  <span><?php esc_html_e('The plugin does not meet my expectations or requirements','pubexa');?></span>
                </label>
                <div class="ffd-inline-txt" id="ffd-it-1" style="display:none">
                  <div class="ffd-inline-q"><?php esc_html_e('What did you expect, and what could we improve to better meet your needs?','pubexa');?></div>
                  <textarea class="ffd-ta ffd-cat-ta" data-cat="unmet_expectations" placeholder="<?php esc_attr_e('Tell us what was missing, what you expected to find, or how we could improve the plugin to better suit your needs…','pubexa');?>"></textarea>
                </div>
              </div>

              <div class="ffd-cat-wrap" id="ffd-cw-2">
                <label class="ffd-cat" id="ffd-cat-2">
                  <input type="radio" name="ffd_cat" value="found_better_plugin" id="ffd-rc2">
                  <span><?php esc_html_e('I found another plugin that suits me better','pubexa');?></span>
                </label>
                <div class="ffd-inline-txt" id="ffd-it-2" style="display:none">
                  <div class="ffd-inline-q"><?php esc_html_e('Which plugin did you choose instead, and what made it a better fit for you?','pubexa');?></div>
                  <textarea class="ffd-ta ffd-cat-ta" data-cat="found_better_plugin" placeholder="<?php esc_attr_e('If you\'d like, tell us which plugin you chose and why it suited you better…','pubexa');?>"></textarea>
                </div>
              </div>

              <div class="ffd-cat-wrap" id="ffd-cw-3">
                <label class="ffd-cat" id="ffd-cat-3">
                  <input type="radio" name="ffd_cat" value="bug_or_conflict" id="ffd-rc3">
                  <span><?php esc_html_e('The plugin caused an issue or conflicts with another plugin','pubexa');?></span>
                </label>
                <div class="ffd-inline-txt" id="ffd-it-3" style="display:none">
                  <div class="ffd-inline-q"><?php esc_html_e('If you saw an error message or can describe the issue, please paste it here so we can fix it in a future version.','pubexa');?></div>
                  <textarea class="ffd-ta ffd-cat-ta" data-cat="bug_or_conflict" placeholder="<?php esc_attr_e('Paste the error message here, or briefly describe the issue or plugin conflict…','pubexa');?>"></textarea>
                </div>
              </div>

              <div class="ffd-cat-wrap" id="ffd-cw-4">
                <label class="ffd-cat" id="ffd-cat-4">
                  <input type="radio" name="ffd_cat" value="other" id="ffd-rc4">
                  <span><?php esc_html_e('Other reason','pubexa');?></span>
                </label>
                <div class="ffd-inline-txt" id="ffd-it-4" style="display:none">
                  <div class="ffd-inline-q"><?php esc_html_e('Please tell us briefly why you are removing the plugin.','pubexa');?></div>
                  <textarea class="ffd-ta ffd-cat-ta" data-cat="other" placeholder="<?php esc_attr_e('Write your reason here…','pubexa');?>"></textarea>
                </div>
              </div>

            </div>
          </div>
          <div class="ffd-foot">
            <button class="ffd-btn-skip" id="ffd-skip"><?php esc_html_e('Skip and continue','pubexa');?></button>
            <button class="ffd-btn-d" id="ffd-confirm" disabled><?php esc_html_e('Save & Deactivate','pubexa');?></button>
          </div>
        </div><!-- /s2 -->

        <!-- Spinner -->
        <div id="ffd-spin" style="display:none;text-align:center;padding:36px 22px;">
          <div class="ffd-spinner"></div>
          <div style="margin-top:12px;font-size:14px;color:#555;font-weight:500;"><?php esc_html_e('Deactivating Plugin…','pubexa');?></div>
        </div>

      </div>
    </div>
    <?php
}

// ג. AJAX handler
add_action('wp_ajax_pubexa_deact_save','pubexa_deact_save');
function pubexa_deact_save(){
    if(!check_ajax_referer('ffd_choice_v1','nonce',false))wp_send_json_error('nonce');
    if(!current_user_can('activate_plugins'))wp_send_json_error('cap');

    $c=sanitize_key($_POST['choice']??'temp');
    $cat=sanitize_key($_POST['reason_category']??'');
    $r=sanitize_textarea_field(wp_unslash($_POST['reason']??''));
    if(!in_array($c,['temp','remove_keep','remove_delete'],true))$c='temp';
    $valid_cats=['unmet_expectations','found_better_plugin','bug_or_conflict','other',''];
    if(!in_array($cat,$valid_cats,true))$cat='other';

    // שמור flags
    update_option('pubexa_delete_data_on_uninstall',$c==='remove_delete'?'yes':'no',false);
    update_option('pubexa_uninstall_intent',$c,false);

    // שלח פידבק אם remove_delete + יש סיבה
    if($c==='remove_delete')pubexa_deact_feedback($r,$c,$cat);

    wp_send_json_success();
}

/**
 * Stable, anonymous per-install identifier.
 *
 * Generated once with random_bytes() and stored in an option. It is NOT
 * derived from any WordPress authentication salt/key, so it can never leak
 * secret material. Used only as an opaque identifier in anonymous feedback.
 */
function pubexa_install_id(): string {
    $id = get_option('pubexa_install_id', '');
    if ( ! $id ) {
        $id = bin2hex( random_bytes(8) ); // 16 hex chars
        update_option('pubexa_install_id', $id, false);
    }
    return $id;
}

function pubexa_deact_feedback(string $reason, string $choice, string $category = ''): void {

    // ── payload אנונימי ─────────────────────────────────────────
    $payload = [
        'reason_category'   => sanitize_key( $category ),
        'reason_text'       => sanitize_textarea_field( $reason ),
        'plugin_version'    => PUBEXA_VERSION,
        'wordpress_version' => get_bloginfo('version'),
        'php_version'       => PHP_VERSION,
        'multisite'         => (bool) is_multisite(),
        'deactivate_mode'   => sanitize_key( $choice ),
        'site_hash'         => pubexa_install_id(),
        'timestamp'         => gmdate('Y-m-d\TH:i:s\Z'),
    ];

    // ── שלח ל-Lightsail — fire and forget ──────────────────────
    // אם נכשל: לא שומרים, לא מציגים שגיאה, ה-Deactivate ממשיך
    //
    // NOTE: no auth header. This plugin ships to third-party sites, so any
    // key embedded here is readable by anyone who installs it — it is NOT a
    // secret. The endpoint must be treated as public and protected on the
    // server side (per-IP rate limiting + payload validation). The anonymous
    // site_hash in the payload is the only identifier sent.
    wp_remote_post(
        'https://pubexa.com/api/plugin-feedback',
        [
            'timeout'   => 7,
            'blocking'  => false,   // non-blocking — לא עוצר את ה-flow
            'headers'   => [
                'Content-Type'  => 'application/json',
            ],
            'body'      => wp_json_encode( $payload ),
            'sslverify' => true,
        ]
    );
    // אין fallback מקומי — אם נכשל, מקובל
}

// Notice אחרי deactivation
add_action('admin_notices','pubexa_deact_notice');
function pubexa_deact_notice(){
    global $pagenow;
    if($pagenow!=='plugins.php'||!current_user_can('activate_plugins'))return;
    if(is_plugin_active('pubexa/pubexa.php'))return;
    $intent=get_option('pubexa_uninstall_intent','');
    if(!$intent||$intent==='temp')return;
    $msg=$intent==='remove_keep'
        ?esc_html__('PubExa has been deactivated. Your data will be preserved if you delete the plugin.','pubexa')
        :esc_html__('PubExa has been deactivated and marked for full removal. All data will be deleted when you remove the plugin.','pubexa');
    $type=$intent==='remove_keep'?'notice-info':'notice-warning';
    echo '<div class="notice '.esc_attr($type).' is-dismissible"><p><strong>PubExa:</strong> '.$msg.'</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $msg is built from esc_html__()
}

// ── ADMIN MENU ────────────────────────────────────────────────────────────────
add_action('admin_menu','pubexa_admin_menu');
function pubexa_admin_menu(){
    add_menu_page('PubExa','<span style="color:#fff">Pub</span><span style="color:#2563EB">E</span><span style="color:#16A34A">x</span><span style="color:#F97316">a</span>','manage_options',PUBEXA_SLUG,'pubexa_page_general','dashicons-megaphone',58);
    add_submenu_page(PUBEXA_SLUG,__('General','pubexa'),   __('General','pubexa'),   'manage_options',PUBEXA_SLUG,           'pubexa_page_general');
    add_submenu_page(PUBEXA_SLUG,__('Mobile','pubexa'),    __('Mobile','pubexa'),    'manage_options','pubexa-display',      'pubexa_page_mobile');
    add_submenu_page(PUBEXA_SLUG,__('Local Ads','pubexa'), __('Local Ads','pubexa'), 'manage_options','pubexa-local-ads',    'pubexa_page_local_ads');
    add_submenu_page(PUBEXA_SLUG,__('Desktop','pubexa'),   __('Desktop','pubexa'),   'manage_options','pubexa-desktop',      'pubexa_page_desktop');
    add_submenu_page(PUBEXA_SLUG,__('Post row','pubexa'),  __('Post row','pubexa'),  'manage_options','pubexa-postrow',      'pubexa_page_postrow');
    add_submenu_page(PUBEXA_SLUG,__('Cards','pubexa'),     __('Cards','pubexa'),     'manage_options','pubexa-cards',        'pubexa_page_cards');
    add_submenu_page(PUBEXA_SLUG,__('Analytics','pubexa'), __('Analytics','pubexa'), 'manage_options','pubexa-analytics',    'pubexa_page_analytics');
}
add_action('plugin_action_links','pubexa_action_links',10,2);
function pubexa_action_links($links,$file){
    if(strpos($file,'/pubexa.php')===false)return $links;
    array_unshift($links,'<a href="'.esc_url(admin_url('admin.php?page='.PUBEXA_SLUG)).'">'.__('Settings','pubexa').'</a>');
    return $links;
}

// ── ADMIN UI HELPERS ──────────────────────────────────────────────────────────

function pubexa_admin_topbar($active){
    $tabs=[
        PUBEXA_SLUG        =>__('General','pubexa'),
        'pubexa-display'   =>__('Mobile','pubexa'),
        'pubexa-local-ads' =>__('Local Ads','pubexa'),
        'pubexa-desktop'   =>__('Desktop','pubexa'),
        'pubexa-postrow'   =>__('Post row','pubexa'),
        'pubexa-cards'     =>__('Cards','pubexa'),
        'pubexa-analytics' =>__('Analytics','pubexa'),
        'pubexa-transfer'  =>__('Transfer','pubexa'),
    ];
    ?>
    <div class="ff-admin-wrap">
    <div class="ff-topbar">
        <a href="<?php echo esc_url(admin_url('admin.php?page='.PUBEXA_SLUG));?>" class="ff-topbar-logo">
            <span class="ff-k">Pub</span><span style="color:#2563EB">E</span><span style="color:#16A34A">x</span><span style="color:#F97316">a</span>
        </a>
        <div class="ff-topbar-tabs">
            <?php
            $items = [];
            foreach ($tabs as $slug => $label) {
                $url = admin_url('admin.php?page=' . $slug);
                $cls = ($active === $slug) ? 'ff-active' : '';
                $items[] = '<a href="' . esc_url($url) . '" class="' . esc_attr($cls) . '">' . esc_html($label) . '</a>';
            }
            echo implode('<span class="ff-topbar-sep" aria-hidden="true" style="color:rgba(0,0,0,.22);font-size:13px;user-select:none;padding:0 2px;">|</span>', $items); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each item is built with esc_url/esc_attr/esc_html
            ?>
        </div>
        <div class="ff-topbar-right">
            <span class="ff-version">v<?php echo esc_html(PUBEXA_VERSION);?></span>
            <button type="submit" form="ff-form" class="ff-btn-save"><?php esc_html_e('Save Settings','pubexa');?></button>
        </div>
    </div>
    <div class="ff-body">
    <?php
}

function pubexa_admin_close(){
    ?>
    </div><!-- .ff-body -->
    <!-- Status bar -->
    <div class="ff-statusbar">
        <div class="ff-status-indicator"><span class="ff-status-dot"></span><?php esc_html_e('SYSTEM READY','pubexa');?></div>
        <a href="<?php echo esc_url(remove_query_arg('settings-updated'));?>" class="ff-btn-discard"><?php esc_html_e('Discard Changes','pubexa');?></a>
        <button type="submit" form="ff-form" class="ff-btn-save"><?php esc_html_e('Save Settings','pubexa');?></button>
    </div>    </div><!-- .ff-admin-wrap -->
    <?php
}

/**
 * Render a small "?" help tooltip next to a label.
 * Pass plain text; use \n for separate lines and **word** for emphasis.
 * Kept intentionally short and plain — for quick scanning.
 */
function pubexa_tip($text, $cls=''){
    $rows = preg_split('/\n/', (string) $text);
    $html = '';
    foreach($rows as $r){
        $r = trim($r);
        if($r === '') continue;
        $safe = esc_html($r);
        $safe = preg_replace('/\*\*(.+?)\*\*/', '<b>$1</b>', $safe);
        $html .= '<span class="ff-tip-row">'.$safe.'</span>';
    }
    $extra = $cls ? ' '.esc_attr($cls) : '';
    return '<span class="ff-tip'.$extra.'" tabindex="0" role="button" aria-label="'.esc_attr__('Help','pubexa').'">?'
         . '<span class="ff-tip-pop">'.$html.'</span></span>';
}

function pubexa_page_postrow(){
    if(!current_user_can('manage_options'))wp_die();
    pubexa_admin_topbar('pubexa-postrow');
    pubexa_notice();
    $cr_count = (int) get_option('pubexa_cardrow_count', 3);
    $cr_maxw  = (int) get_option('pubexa_cardrow_maxwidth', 0);
    $cr_shadow = pubexa_sanitize_cardrow_shadow(get_option('pubexa_cardrow_shadow','none'));
    $cr_shadows = array(
        'none'   => __('None','pubexa'),
        'soft'   => __('Soft','pubexa'),
        'medium' => __('Medium','pubexa'),
        'strong' => __('Strong','pubexa'),
    );
    $cr_place = get_option('pubexa_cardrow_placement','shortcode_only');
    $cr_places = array(
        'shortcode_only'     => array(__('Manual (shortcode)','pubexa'),           __('The row appears only where you place [pubexa_row].','pubexa')),
        'auto_before_footer' => array(__('Automatic (before the footer)','pubexa'), __('The row is inserted near the bottom of every page, before the footer.','pubexa')),
    );
    ?>
    <form method="post" action="options.php" id="ff-form"><?php settings_fields('pubexa_postrow');?>

    <!-- POST ROW -->
    <div class="ff-section">
        <div class="ff-section-label"><span><?php esc_html_e('Post row','pubexa');?></span></div>
        <div class="ff-section-content">
            <div class="ff-field" style="padding-top:16px;padding-bottom:4px;">
                <div class="ff-field-hint"><?php esc_html_e('A row of post-style ad cards (image + caption) that blends into your content like extra posts. It appears at the bottom of the page before the footer, or wherever you place the shortcode, on both desktop and mobile. This is separate from the single Desktop ad.','pubexa');?></div>
            </div>
            <div class="ff-checkbox-row">
                <input type="checkbox" id="ff_cardrow" name="pubexa_cardrow_enabled" value="1" <?php checked(1, get_option('pubexa_cardrow_enabled', 0));?>>
                <div>
                    <div class="ff-checkbox-label"><?php esc_html_e('Enable the post row','pubexa');?></div>
                    <div class="ff-checkbox-desc"><?php esc_html_e('Turn the post-style card row on or off for your site.','pubexa');?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- NUMBER OF CARDS -->
    <div class="ff-section">
        <div class="ff-section-label"><span><?php esc_html_e('Number of cards','pubexa');?></span></div>
        <div class="ff-section-content">
            <div class="ff-field" style="padding-top:16px;padding-bottom:16px;">
                <input type="number" name="pubexa_cardrow_count" class="ff-input" style="max-width:140px;" min="1" max="12" value="<?php echo esc_attr($cr_count);?>">
                <div class="ff-field-hint" style="margin-top:8px;"><?php esc_html_e('How many cards in total. They lay out in even rows that fit the width (e.g. 6 becomes 2 rows of 3). Only complete rows are shown — if there are not yet enough ads to fill the last row, it is hidden until there are.','pubexa');?></div>
            </div>
        </div>
    </div>

    <!-- ROW WIDTH -->
    <div class="ff-section">
        <div class="ff-section-label"><span><?php esc_html_e('Row width','pubexa');?></span></div>
        <div class="ff-section-content">
            <div class="ff-field" style="padding-top:16px;padding-bottom:16px;">
                <input type="number" name="pubexa_cardrow_maxwidth" class="ff-input" style="max-width:140px;" min="0" max="3000" step="10" value="<?php echo esc_attr($cr_maxw);?>" placeholder="0">
                <div class="ff-field-hint" style="margin-top:8px;"><?php esc_html_e('Maximum width of the card row, in pixels. Leave 0 (the default) and the row simply fills whatever container you place it in — the usual choice with a page builder. Set a number to cap it, which is useful on themes where the content area has no width limit of its own.','pubexa');?></div>
            </div>
        </div>
    </div>

    <!-- CARD SHADOW -->
    <div class="ff-section">
        <div class="ff-section-label"><span><?php esc_html_e('Card shadow','pubexa');?></span></div>
        <div class="ff-section-content">
            <div class="ff-field" style="padding-top:16px;padding-bottom:16px;">
                <select name="pubexa_cardrow_shadow" class="ff-input" style="max-width:200px;">
                    <?php foreach($cr_shadows as $val=>$lab): ?>
                    <option value="<?php echo esc_attr($val);?>" <?php selected($cr_shadow,$val);?>><?php echo esc_html($lab);?></option>
                    <?php endforeach; ?>
                </select>
                <div class="ff-field-hint" style="margin-top:8px;"><?php esc_html_e('Adds a drop shadow behind each individual card, so the cards lift off the page. In Elementor you can instead use the widget\'s own Cards shadow control, which gives you full colour and blur settings.','pubexa');?></div>
            </div>
        </div>
    </div>

    <!-- PLACEMENT -->
    <div class="ff-section">
        <div class="ff-section-label"><span><?php esc_html_e('Placement','pubexa');?></span></div>
        <div class="ff-section-content">
            <div class="ff-radio-grid" style="padding-top:8px;">
                <?php foreach($cr_places as $val=>$pair):
                    $sel=($cr_place===$val)?'ff-selected':''; ?>
                <label class="ff-radio-card <?php echo esc_attr($sel);?>">
                    <input type="radio" name="pubexa_cardrow_placement" value="<?php echo esc_attr($val);?>" <?php checked($cr_place,$val);?>>
                    <div>
                        <div class="ff-card-title"><?php echo esc_html($pair[0]);?></div>
                        <div class="ff-card-desc"><?php echo esc_html($pair[1]);?></div>
                    </div>
                </label>
                <?php endforeach;?>
            </div>
            <div class="ff-field" style="padding:14px 0 16px;">
                <div class="ff-field-hint" style="margin-bottom:8px;"><?php esc_html_e('Shortcode for manual placement:','pubexa');?></div>
                <code style="display:inline-block;padding:6px 10px;background:#f6f7f7;border:1px solid #e5e5e5;border-radius:6px;font-size:13px;direction:ltr;">[pubexa_row]</code>
                <div class="ff-field-hint" style="margin-top:8px;"><?php esc_html_e('You can override the settings for a single placement, for example [pubexa_row count="4" width="900"], or width="full" to fill the container.','pubexa');?></div>
            </div>
        </div>
    </div>

    </form>
    <?php
    pubexa_shortcode_reference(array('row','column'), __('Shortcodes for this unit','pubexa'));
    pubexa_admin_close();
}

/**
 * Reference block listing the shortcodes a publisher can paste into a page.
 * Only the four public shortcodes are listed — internal render helpers are
 * deliberately left out, so nothing here is copied by mistake.
 */
function pubexa_shortcode_reference($keys, $heading = '') {
    $all = array(
        'row' => array(
            'code' => '[pubexa_row]',
            'desc' => __('The post card row, using the number of cards and the width set on this page.', 'pubexa'),
            'opts' => '[pubexa_row count="4" width="900"]',
        ),
        'ad' => array(
            'code' => '[pubexa_ad]',
            'desc' => __('A standalone card unit you can place anywhere. It ignores the Post row settings, so it always shows where you put it.', 'pubexa'),
            'opts' => '[pubexa_ad count="3" width="full"]',
        ),
        'leader' => array(
            'code' => '[pubexa_leader]',
            'desc' => __('A wide 970x90 image banner. Desktop only — it is hidden on phones and tablets.', 'pubexa'),
            'opts' => '',
        ),
        'column' => array(
            'code' => '[pubexa_column]',
            'desc' => __('A vertical column of cards, for a sidebar or any narrow container.', 'pubexa'),
            'opts' => '[pubexa_column count="4" width="300" hide_mobile="0"]',
        ),
    );
    if ($heading === '') $heading = __('Shortcodes', 'pubexa');
    echo '<div class="ff-section">';
    echo '<div class="ff-section-label"><span>' . esc_html($heading) . '</span></div>';
    // One readable size and colour throughout — the default hint style is 12px #aaa,
    // which is too faint for text a publisher actually has to read and copy.
    $txt  = 'font-size:13px;line-height:1.6;color:#3c434a;';
    $code = 'display:inline-block;padding:7px 11px;background:#f6f7f7;border:1px solid #e5e5e5;border-radius:6px;font-size:13px;direction:ltr;color:#1d2327;';
    $btn  = 'cursor:pointer;padding:6px 12px;font-size:12px;line-height:1.4;background:#f6f7f7;border:1px solid #c3c4c7;border-radius:6px;color:#2c3338;';
    echo '<div class="ff-section-content"><div class="ff-field" style="padding:20px 24px 22px;">';
    foreach ((array) $keys as $k) {
        if (!isset($all[$k])) continue;
        $it = $all[$k];
        echo '<div style="margin-bottom:22px;">';
        echo '<div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">'
           . '<code style="' . esc_attr($code) . '">' . esc_html($it['code']) . '</code>'
           . '<button type="button" class="pubexa-sc-copy" style="' . esc_attr($btn) . '" data-sc="' . esc_attr($it['code']) . '">' . esc_html__('Copy', 'pubexa') . '</button>'
           . '</div>';
        echo '<div style="' . esc_attr($txt) . 'margin-top:8px;">' . esc_html($it['desc']) . '</div>';
        if ($it['opts'] !== '') {
            echo '<div style="' . esc_attr($txt) . 'margin-top:8px;">' . esc_html__('Options:', 'pubexa') . '</div>'
               . '<div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-top:5px;">'
               . '<code style="' . esc_attr($code) . '">' . esc_html($it['opts']) . '</code>'
               . '<button type="button" class="pubexa-sc-copy" style="' . esc_attr($btn) . '" data-sc="' . esc_attr($it['opts']) . '">' . esc_html__('Copy', 'pubexa') . '</button>'
               . '</div>';
        }
        echo '</div>';
    }
    echo '<div style="' . esc_attr($txt) . 'padding-top:4px;">' . esc_html__('Paste a shortcode into any post, page, widget or page-builder text block. Use width="full" to fill the container it sits in.', 'pubexa') . '</div>';
    echo '</div></div></div>';
}

function pubexa_notice(){
    if( /* phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of WordPress core settings-updated redirect flag */ isset($_GET['settings-updated'])):?>
    <div class="ff-notice">&#10003; <?php esc_html_e('Settings saved successfully.','pubexa');?></div>
    <?php endif;
}

// ── PAGE 1 — GENERAL ──────────────────────────────────────────────────────────
function pubexa_page_general(){
    if(!current_user_can('manage_options'))wp_die();
    if(isset($_GET['settings-updated'])){pubexa_update_settings_hash();} // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of WordPress core settings-updated redirect flag
    pubexa_admin_topbar(PUBEXA_SLUG);
    pubexa_notice();
    $sid        = get_option('pubexa_site_id','');
    $connected  = ($sid !== '');
    ?>
    <form method="post" action="options.php" id="ff-form"><?php settings_fields('pubexa_general');?>

    <!-- CONNECTIVITY -->
    <div class="ff-section">
        <div class="ff-section-label"><span><?php esc_html_e('Connectivity','pubexa');?></span></div>
        <div class="ff-section-content">
            <div class="ff-field" style="padding-top:20px;">
                <div class="ff-field-label"><?php esc_html_e('Site ID','pubexa');?> <span class="ff-icon">&#128273;</span></div>
                <input type="text" name="pubexa_site_id" value="<?php echo esc_attr($sid);?>" class="ff-input" placeholder="FL-XXXX-XXXX-XXXX" dir="ltr">
                <div class="ff-field-hint"><?php printf( /* translators: %s: link to the PubExa dashboard */ esc_html__('Unique identifier for this site. Found in your %s.','pubexa'), '<a href="' . esc_url('https://pub.pubexa.com/') . '" target="_blank" rel="noopener noreferrer">' . esc_html__('PubExa dashboard','pubexa') . '</a>' ); ?></div>
            </div>
            <hr class="ff-divider">
            <div class="ff-field" style="padding-top:16px;padding-bottom:20px;">
                <div class="ff-field-label"><?php esc_html_e('Connection status','pubexa');?></div>
                <?php if ($connected) : ?>
                    <div class="ff-field-hint" style="color:#0b8a0b;">&#10003; <?php esc_html_e('Connected to PubExa.','pubexa');?></div>
                <?php else : ?>
                    <div class="ff-field-hint"><?php esc_html_e('Not connected. Enter your Site ID above to connect this site to PubExa.','pubexa');?></div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- COOKIE NOTICE -->
    <?php
      $cookie_mode = get_option('pubexa_cookie_mode','off');
      $cookie_text = get_option('pubexa_cookie_text','This site uses cookies for advertising and measurement.');
      $privacy_url = get_option('pubexa_privacy_url','https://info.pubexa.com/privacy-policy/');
      $cookie_url  = get_option('pubexa_cookie_url','https://info.pubexa.com/cookie-notice/');
    ?>
    <div class="ff-section">
        <div class="ff-section-label"><span><?php esc_html_e('Cookie notice','pubexa');?></span></div>
        <div class="ff-section-content">
            <?php if ($cookie_mode === 'off') : ?>
            <div style="margin:16px 0 4px;padding:14px 16px;border:2px solid #d97706;background:#fff7ed;border-radius:8px;">
                <div style="font-weight:700;color:#9a3412;margin-bottom:4px;">&#9888; <?php esc_html_e('Action needed: this site must show a cookie notice','pubexa');?></div>
                <div style="font-size:13px;color:#7c2d12;line-height:1.55;"><?php esc_html_e('PubExa sets a first-party visitor identifier and serves ads, so by law (GDPR / ePrivacy) your visitors have to be informed. Turn ON our banner below — unless you already run your own consent tool, in which case pick that option so the two banners don\'t clash.','pubexa');?></div>
            </div>
            <?php endif; ?>
            <div class="ff-field" style="padding-top:14px;">
                <label style="display:block;margin-bottom:10px;"><input type="radio" name="pubexa_cookie_mode" value="on" <?php checked('on',$cookie_mode);?>> <strong><?php esc_html_e('Show the PubExa cookie banner','pubexa');?></strong> — <?php esc_html_e('a small consent bar appears on your site.','pubexa');?></label>
                <label style="display:block;margin-bottom:10px;"><input type="radio" name="pubexa_cookie_mode" value="have_own" <?php checked('have_own',$cookie_mode);?>> <strong><?php esc_html_e('I already have my own cookie notice','pubexa');?></strong> — <?php esc_html_e('don\'t show PubExa\'s (avoids a double banner).','pubexa');?></label>
            </div>
            <hr class="ff-divider">
            <div class="ff-field" style="padding-top:12px;padding-bottom:20px;">
                <div class="ff-field-label"><?php esc_html_e('Banner text','pubexa');?></div>
                <input type="text" name="pubexa_cookie_text" value="<?php echo esc_attr($cookie_text);?>" class="ff-input" maxlength="200">
                <div class="ff-field-label" style="margin-top:14px;"><?php esc_html_e('Privacy Policy link','pubexa');?></div>
                <input type="url" name="pubexa_privacy_url" value="<?php echo esc_attr($privacy_url);?>" class="ff-input" dir="ltr" placeholder="https://...">
                <div class="ff-field-label" style="margin-top:14px;"><?php esc_html_e('Cookie Notice link','pubexa');?></div>
                <input type="url" name="pubexa_cookie_url" value="<?php echo esc_attr($cookie_url);?>" class="ff-input" dir="ltr" placeholder="https://...">
                <div class="ff-field-hint"><?php esc_html_e('The banner links to these two pages. Point them at your own privacy / cookie pages, or leave the PubExa ones.','pubexa');?></div>
            </div>
        </div>
    </div>

    <!-- HELP & IDEAS -->
    <div class="ff-section">
        <div class="ff-section-label"><span><?php esc_html_e('Help & ideas','pubexa');?></span></div>
        <div class="ff-section-content">
            <div class="ff-field" style="padding:18px 0;display:flex;gap:14px;flex-wrap:wrap;">
                <a href="https://pubexa.com/help.html" target="_blank" rel="noopener" style="flex:1;min-width:220px;text-decoration:none;border:1px solid #d8dde6;border-radius:10px;padding:16px 18px;background:#fff;">
                    <div style="font-weight:600;color:#111;font-size:15px;">&#10067; <?php esc_html_e('Help me','pubexa');?></div>
                    <div style="color:#555;font-size:13px;margin-top:4px;"><?php esc_html_e('Installation guide, a short video, and what the plugin does — or send a help request.','pubexa');?></div>
                </a>
                <a href="https://pubexa.com/contact.html" target="_blank" rel="noopener" style="flex:1;min-width:220px;text-decoration:none;border:1px solid #d8dde6;border-radius:10px;padding:16px 18px;background:#fff;">
                    <div style="font-weight:600;color:#111;font-size:15px;">&#128161; <?php esc_html_e('I have an idea to improve the plugin','pubexa');?></div>
                    <div style="color:#555;font-size:13px;margin-top:4px;"><?php esc_html_e('Tell us what would make PubExa better for you.','pubexa');?></div>
                </a>
            </div>
        </div>
    </div>

    <!-- EARN FROM YOUR SITE -->
    <div class="ff-section">
        <div class="ff-section-label"><span><?php esc_html_e('Earn from your site (optional)','pubexa');?></span></div>
        <div class="ff-section-content">
            <div class="ff-field" style="padding-top:16px;padding-bottom:20px;">
                <div class="ff-field-hint">
                    <?php printf(
                        /* translators: %s = link to pub.pubexa.com */
                        esc_html__('Want to earn from ads on your site? Sign up as a publisher at %s to get a Site ID, and paste it into the Connectivity section above.','pubexa'),
                        '<a href="' . esc_url('https://pub.pubexa.com/') . '" target="_blank" rel="noopener noreferrer">pub.pubexa.com</a>'
                    ); ?>
                </div>
            </div>
        </div>
    </div>

    </form>
    <?php
    pubexa_shortcode_reference(array('row','ad','leader','column'), __('All shortcodes','pubexa'));
    pubexa_admin_close();
}

// ── PAGE 2 — MOBILE (Ad Source + Display & Animation) ────────────────────────
function pubexa_page_mobile(){
    if(!current_user_can('manage_options'))wp_die();
    if(isset($_GET['settings-updated'])){pubexa_update_settings_hash();} // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of WordPress core settings-updated redirect flag
    pubexa_admin_topbar('pubexa-display');
    pubexa_notice();
    $src    = get_option('pubexa_ad_source','preview');
    $gap    = get_option('pubexa_scroll_gap',300);
    $vh     = get_option('pubexa_tab_height',12);
    $op     = get_option('pubexa_bg_opacity',88);
    $anim   = get_option('pubexa_animation','')?:pubexa_default_animation();
    $banim  = get_option('pubexa_animation_bottom','none');
    $def    = pubexa_default_animation();
    $colors = json_decode(get_option('pubexa_colors',''),true)?:pubexa_default_colors();
    $sources = [
        'remote' =>[__('Remote only','pubexa'),  __('Fetch ads exclusively from your remote ad server API.','pubexa')],
        'hybrid' =>[__('Hybrid','pubexa'),        __('Local ads first, then fill from the remote server.','pubexa')],
        'local'  =>[__('Local only','pubexa'),    __('Use only the ads you create in the Local Ads tab.','pubexa')],
        'preview'=>[__('Preview Mode','pubexa'),  __('Show demo ads when no real ads are available. Good for testing animation and colors.','pubexa')],
        'off'    =>[__('Off','pubexa'),           __('Disable all mobile ad delivery completely.','pubexa')],
    ];
    $anim_opts=[
        'none'             =>__('None (disabled)','pubexa'),
        'slide_down'       =>__('Slide down from top','pubexa'),
        'slide_left'       =>__('Slide in from left &#8594; right','pubexa'),
        'slide_right'      =>__('Slide in from right &#8594; left','pubexa'),
        'diagonal_left'    =>__('Diagonal: from left + top (&#8600;)','pubexa'),
        'diagonal_right'   =>__('Diagonal: from right + top (&#8601;)','pubexa'),
        'diagonal_up_left' =>__('Stack up from left — rises from below (&#8599;)','pubexa'),
        'diagonal_up_right'=>__('Stack up from right — rises from below (&#8598;)','pubexa'),
    ];
    $banim_opts=[
        'none'             =>__('None (disabled)','pubexa'),
        'slide_up'         =>__('Slide up from bottom','pubexa'),
        'slide_left'       =>__('Slide in from left &#8594; right','pubexa'),
        'slide_right'      =>__('Slide in from right &#8594; left','pubexa'),
        'diagonal_left'    =>__('Diagonal: from left + bottom (&#8598;)','pubexa'),
        'diagonal_right'   =>__('Diagonal: from right + bottom (&#8599;)','pubexa'),
        'diagonal_up_left' =>__('Stack down from left (&#8601;)','pubexa'),
        'diagonal_up_right'=>__('Stack down from right (&#8600;)','pubexa'),
    ];
    ?>
    <form method="post" action="options.php" id="ff-form"><?php settings_fields('pubexa_display');?>

    <!-- AD SOURCE -->
    <div class="ff-section">
        <div class="ff-section-label"><span><?php esc_html_e('Ad Source','pubexa');?></span></div>
        <div class="ff-section-content">
            <?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pubexa_tip() returns markup built with esc_html()/esc_attr() */ echo pubexa_tip("Where your ads come from.\n**Remote** — real ads from the PubExa network.\n**Hybrid** — your Local ads first, network fills the rest.\n**Local** — only ads you made yourself. No network.\n**Preview** — demo ads for testing the look. Earns nothing.\n**Off** — no mobile ads at all.", 'ff-tip-corner'); ?>
            <div class="ff-radio-grid">
                <?php foreach($sources as $val=>[$title,$desc]):
                    $sel = ($src===$val)?'ff-selected':'';?>
                <label class="ff-radio-card <?php echo esc_attr($sel);?>">
                    <input type="radio" name="pubexa_ad_source" value="<?php echo esc_attr($val);?>" <?php checked($src,$val);?>>
                    <div>
                        <div class="ff-card-title"><?php echo esc_html($title);?></div>
                        <div class="ff-card-desc"><?php echo esc_html($desc);?></div>
                    </div>
                </label>
                <?php endforeach;?>
            </div>
        </div>
    </div>

    <!-- HOMEPAGE -->
    <div class="ff-section">
        <div class="ff-section-label"><span><?php esc_html_e('Homepage','pubexa');?></span></div>
        <div class="ff-section-content">
            <div class="ff-checkbox-row">
                <input type="hidden" name="pubexa_hide_on_home" value="0">
                <input type="checkbox" id="ff_nohome" name="pubexa_hide_on_home" value="1" <?php checked(1, (int)get_option('pubexa_hide_on_home',0)); ?>>
                <div>
                    <div class="ff-checkbox-label"><?php esc_html_e('Do not display on the homepage','pubexa');?></div>
                    <div class="ff-checkbox-desc"><?php esc_html_e('When on, mobile tabs are hidden on the front page and the blog home, regardless of the ad source above.','pubexa');?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- SCROLL & SIZE -->
    <div class="ff-section">
        <div class="ff-section-label"><span><?php esc_html_e('Scroll & Size','pubexa');?></span></div>
        <div class="ff-section-content">
            <div class="ff-field" style="padding-top:20px;">
                <div class="ff-field-label"><?php esc_html_e('Header height offset','pubexa');?></div>
                <div class="ff-range-row">
                    <input type="range" name="pubexa_header_offset" min="0" max="200" step="1" value="<?php echo esc_attr(get_option('pubexa_header_offset',0));?>" oninput="document.getElementById('ff_ho_v').textContent=this.value">
                    <span class="ff-range-val" id="ff_ho_v"><?php echo esc_html(get_option('pubexa_header_offset',0));?></span>
                    <span style="font-size:12px;color:#aaa;">px</span>
                </div>
                <div class="ff-field-hint"><?php esc_html_e('Push tabs below your fixed header. Set to 0 if you have no fixed header. Default: 60px.','pubexa');?></div>
            </div>
            <hr class="ff-divider">
            <div class="ff-field" style="padding-top:16px;">
                <div class="ff-field-label"><?php esc_html_e('Scroll distance between tabs','pubexa');?><?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pubexa_tip() returns markup built with esc_html()/esc_attr() */ echo pubexa_tip("How far a visitor scrolls before the next ad tab slides in.\nBigger number = ads appear less often."); ?></div>
                <div class="ff-range-row">
                    <input type="range" name="pubexa_scroll_gap" min="100" max="2000" step="50" value="<?php echo esc_attr($gap);?>" oninput="document.getElementById('ff_gap_v').textContent=this.value">
                    <span class="ff-range-val" id="ff_gap_v"><?php echo esc_html($gap);?></span>
                    <span style="font-size:12px;color:#aaa;">px</span>
                </div>
            </div>
            <hr class="ff-divider">
            <div class="ff-field" style="padding-top:16px;padding-bottom:20px;">
                <div class="ff-field-label"><?php esc_html_e('Background opacity','pubexa');?></div>
                <div class="ff-range-row">
                    <input type="range" name="pubexa_bg_opacity" min="20" max="100" step="1" value="<?php echo esc_attr($op);?>" oninput="document.getElementById('ff_op_v').textContent=this.value">
                    <span class="ff-range-val" id="ff_op_v"><?php echo esc_html($op);?></span>
                    <span style="font-size:12px;color:#aaa;">%</span>
                </div>
            </div>
        </div>
    </div>

    <!-- COLORS -->
    <div class="ff-section">
        <div class="ff-section-label"><span><?php esc_html_e('Colors','pubexa');?></span></div>
        <div class="ff-section-content">
            <div class="ff-field" style="padding-top:20px;padding-bottom:20px;">
                <div class="ff-field-label"><?php esc_html_e('Tab pastel colors (cycle through ads)','pubexa');?></div>
                <div class="ff-color-row">
                    <?php foreach(array_slice($colors,0,5) as $i=>$col):?>
                    <div class="ff-color-item">
                        <div class="ff-color-num"><?php echo (int) ( $i + 1 );?></div>
                        <input type="color" class="ff-color-input fl-ci" value="<?php echo esc_attr($col);?>">
                        <div class="ff-color-preview fl-cp" style="background:<?php echo esc_attr($col);?>;"></div>
                    </div>
                    <?php endforeach;?>
                </div>
                <input type="hidden" id="fl_cj" name="pubexa_colors" value="<?php echo esc_attr(wp_json_encode(array_slice($colors,0,5)));?>">            </div>
        </div>
    </div>

    <!-- TOP ANIMATION -->
    <div class="ff-section">
        <div class="ff-section-label"><span><?php esc_html_e('Top Tabs','pubexa');?></span></div>
        <div class="ff-section-content">
            <div class="ff-field" style="padding-top:16px;padding-bottom:16px;">
                <div class="ff-field-label" style="margin-bottom:10px;"><?php esc_html_e('Animation style — top of screen','pubexa');?><?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pubexa_tip() returns markup built with esc_html()/esc_attr() */ echo pubexa_tip("Ad tabs that slide in at the **top** of the screen as visitors scroll. This is the main placement.\n**Bottom Tabs** (below) are a separate, optional second set."); ?></div>
                <div class="ff-anim-grid">
                <?php foreach($anim_opts as $v=>$l):?>
                <label class="ff-anim-opt">
                    <input type="radio" name="pubexa_animation" value="<?php echo esc_attr($v);?>" <?php checked($anim,$v);?>>
                    <span class="ff-anim-text"><?php echo wp_kses_post($l);?></span>
                    <?php if($v===$def):?><span class="ff-anim-default"><?php esc_html_e('default','pubexa');?></span><?php endif;?>
                </label>
                <?php endforeach;?>
                </div>
            </div>
        </div>
    </div>

    <!-- BOTTOM ANIMATION -->
    <div class="ff-section">
        <div class="ff-section-label"><span><?php esc_html_e('Bottom Tabs','pubexa');?></span></div>
        <div class="ff-section-content">
            <div class="ff-field" style="padding-top:16px;padding-bottom:16px;">
                <div class="ff-field-label" style="margin-bottom:4px;"><?php esc_html_e('Animation style — bottom of screen','pubexa');?></div>
                <div class="ff-field-hint" style="margin-bottom:10px;"><?php esc_html_e('Optional: show a second set of tabs at the bottom. Default is none.','pubexa');?></div>
                <div class="ff-anim-grid">
                <?php foreach($banim_opts as $v=>$l):?>
                <label class="ff-anim-opt">
                    <input type="radio" name="pubexa_animation_bottom" value="<?php echo esc_attr($v);?>" <?php checked($banim,$v);?>>
                    <span class="ff-anim-text"><?php echo wp_kses_post($l);?></span>
                </label>
                <?php endforeach;?>
                </div>
            </div>
        </div>
    </div>

    </form>    <?php
    pubexa_admin_close();
}

// ── PAGE 4/5 ──────────────────────────────────────────────────────────────────
function pubexa_page_local_ads(){
    if(!current_user_can('manage_options'))wp_die();
    pubexa_admin_topbar('pubexa-local-ads');
    pubexa_notice();
    pubexa_local_ads_page();
    echo '</div></div>';
}
function pubexa_page_cards(){
    if(!current_user_can('manage_options'))wp_die();
    pubexa_admin_topbar('pubexa-cards');
    pubexa_notice();
    pubexa_cards_page();
    echo '</div></div>';
}
function pubexa_page_analytics(){
    if(!current_user_can('manage_options'))wp_die();
    pubexa_admin_topbar('pubexa-analytics');
    pubexa_local_analytics_page();
    echo '</div></div>';
}

// ── PAGE 6 — DESKTOP ──────────────────────────────────────────────────────────
function pubexa_page_desktop(){
    if(!current_user_can('manage_options'))wp_die();
    pubexa_admin_topbar('pubexa-desktop');
    pubexa_notice();
    $connected      = pubexa_is_connected();
    $sid_present    = $connected;
    $placement      = get_option('pubexa_desktop_placement', 'auto_only');
    $de_enabled     = ($placement !== 'off');
    $pos_before     = (int) get_option('pubexa_desktop_auto_pos_before_content',    0);
    $pos_para2      = (int) get_option('pubexa_desktop_auto_pos_after_paragraph_2', 1);
    $pos_after      = (int) get_option('pubexa_desktop_auto_pos_after_content',     0);
    $cnt_before     = max(1, min(12, (int) get_option('pubexa_desktop_pos_before_count', 1)));
    $cnt_para2      = max(1, min(12, (int) get_option('pubexa_desktop_pos_para2_count',  1)));
    $cnt_after      = max(1, min(12, (int) get_option('pubexa_desktop_pos_after_count',  1)));
    $any_pos        = ($pos_before || $pos_para2 || $pos_after);
    $skip_home      = (int) get_option('pubexa_desktop_skip_home', 0);
    $skip_posts     = (int) get_option('pubexa_desktop_skip_posts', 0);
    $skip_pages     = (int) get_option('pubexa_desktop_skip_pages', 0);
    $skip_archives  = (int) get_option('pubexa_desktop_skip_archives', 0);
    $prefer_sc      = (int) get_option('pubexa_desktop_prefer_shortcode', 1);
    $exclude_urls   = (string) get_option('pubexa_desktop_exclude_urls', '');
    $auto_active    = in_array($placement, ['auto_only','shortcode_and_auto'], true) && $any_pos;
    $auto_disabled_attr = in_array($placement, ['shortcode_only','off'], true) ? 'disabled' : '';
    $excl_lines = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $exclude_urls))));
    $excl_count = count($excl_lines);
    $skipped_types = [];
    if ($skip_home)     $skipped_types[] = __('Homepage','pubexa');
    if ($skip_posts)    $skipped_types[] = __('Posts','pubexa');
    if ($skip_pages)    $skipped_types[] = __('Pages','pubexa');
    if ($skip_archives) $skipped_types[] = __('Archives','pubexa');
    $skipped_types_str = empty($skipped_types) ? __('None','pubexa') : implode(', ', $skipped_types);
    $placements = [
        'off'                => [ __('Off','pubexa'),                       __('Desktop ads are turned off on this site.','pubexa') ],
        'shortcode_only'     => [ __('Shortcode only','pubexa'),            __('Desktop ads appear only where you place [pubexa_ad].','pubexa') ],
        'auto_only'          => [ __('Automatic insertion','pubexa'),        __('Desktop ads are inserted automatically at the position below.','pubexa') ],
        'shortcode_and_auto' => [ __('Shortcode + Automatic insertion','pubexa'), __('Both the shortcode and automatic insertion are active.','pubexa') ],
    ];
    ?>
    <form method="post" action="options.php" id="ff-form"><?php settings_fields('pubexa_desktop');?>

    <!-- DESKTOP PLACEMENT -->
    <div class="ff-section">
        <div class="ff-section-label"><span><?php esc_html_e('Desktop ads','pubexa');?></span></div>
        <div class="ff-section-content">
            <div class="ff-field" style="padding-top:16px;padding-bottom:4px;">
                <div class="ff-field-hint"><?php esc_html_e('A single desktop ad unit (image or text) shown inside your content. Choose how it is placed — or turn it off. This is separate from the post card row.','pubexa');?></div>
            </div>
            <?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pubexa_tip() returns markup built with esc_html()/esc_attr() */ echo pubexa_tip("**Off** — no desktop ad.\n**Shortcode only** — the ad shows only where you paste [pubexa_ad].\n**Automatic** — the plugin places it for you at the position below.\n**Both** — does both at once.", 'ff-tip-corner'); ?>
            <div class="ff-radio-grid">
                <?php foreach($placements as $val=>[$title,$desc]):
                    $sel = ($placement===$val)?'ff-selected':''; ?>
                <label class="ff-radio-card <?php echo esc_attr($sel);?>">
                    <input type="radio" name="pubexa_desktop_placement" value="<?php echo esc_attr($val);?>" <?php checked($placement,$val);?>>
                    <div>
                        <div class="ff-card-title"><?php echo esc_html($title);?></div>
                        <div class="ff-card-desc"><?php echo esc_html($desc);?></div>
                    </div>
                </label>
                <?php endforeach;?>
            </div>
        </div>
    </div>


    <!-- DESKTOP STATUS -->
    <div class="ff-section">
        <div class="ff-section-label"><span><?php esc_html_e('Desktop status','pubexa');?></span></div>
        <div class="ff-section-content">
            <div class="ff-field" style="padding-top:20px;padding-bottom:20px;">
                <div class="ff-field-label"><?php esc_html_e('Connection status','pubexa');?></div>
                <?php if ($connected) : ?>
                    <div class="ff-field-hint" style="color:#0b8a0b;">&#10003; <?php esc_html_e('Connected','pubexa');?></div>
                <?php else : ?>
                    <div class="ff-field-hint"><?php esc_html_e('Not connected','pubexa');?></div>
                <?php endif; ?>
                <div class="ff-field-hint" style="margin-top:10px;"><?php esc_html_e('Desktop ads can appear only when your site is connected and the placement above is not Off.','pubexa');?></div>
            </div>
        </div>
    </div>

    <!-- AUTOMATIC INSERTION POSITION -->
    <div class="ff-section">
        <div class="ff-section-label"><span><?php esc_html_e('Automatic insertion position','pubexa');?></span></div>
        <div class="ff-section-content">
            <div class="ff-field" style="padding-top:16px;padding-bottom:16px;">
                <div style="display:flex;flex-direction:column;gap:10px;max-width:520px;">
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:16px;">
                        <label style="display:flex;align-items:center;gap:8px;font-size:13px;">
                            <input type="checkbox" name="pubexa_desktop_auto_pos_before_content" value="1" <?php checked(1, $pos_before);?> <?php echo esc_attr($auto_disabled_attr);?>>
                            <?php esc_html_e('Before content','pubexa');?>
                        </label>
                        <label style="display:flex;align-items:center;gap:6px;font-size:12px;color:#555;">
                            <?php esc_html_e('Cards','pubexa');?>
                            <input type="number" name="pubexa_desktop_pos_before_count" min="1" max="12" value="<?php echo esc_attr($cnt_before);?>" style="width:64px;" <?php echo esc_attr($auto_disabled_attr);?>>
                        </label>
                    </div>
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:16px;">
                        <label style="display:flex;align-items:center;gap:8px;font-size:13px;">
                            <input type="checkbox" name="pubexa_desktop_auto_pos_after_paragraph_2" value="1" <?php checked(1, $pos_para2);?> <?php echo esc_attr($auto_disabled_attr);?>>
                            <?php esc_html_e('After paragraph 2','pubexa');?>
                        </label>
                        <label style="display:flex;align-items:center;gap:6px;font-size:12px;color:#555;">
                            <?php esc_html_e('Cards','pubexa');?>
                            <input type="number" name="pubexa_desktop_pos_para2_count" min="1" max="12" value="<?php echo esc_attr($cnt_para2);?>" style="width:64px;" <?php echo esc_attr($auto_disabled_attr);?>>
                        </label>
                    </div>
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:16px;">
                        <label style="display:flex;align-items:center;gap:8px;font-size:13px;">
                            <input type="checkbox" name="pubexa_desktop_auto_pos_after_content" value="1" <?php checked(1, $pos_after);?> <?php echo esc_attr($auto_disabled_attr);?>>
                            <?php esc_html_e('After content','pubexa');?>
                        </label>
                        <label style="display:flex;align-items:center;gap:6px;font-size:12px;color:#555;">
                            <?php esc_html_e('Cards','pubexa');?>
                            <input type="number" name="pubexa_desktop_pos_after_count" min="1" max="12" value="<?php echo esc_attr($cnt_after);?>" style="width:64px;" <?php echo esc_attr($auto_disabled_attr);?>>
                        </label>
                    </div>
                </div>
                <div class="ff-field-hint" style="margin-top:12px;"><?php esc_html_e('Choose where ads are inserted automatically, and how many cards appear at each position. Cards use the same layout as the post row.','pubexa');?></div>
                <div id="ff-auto-pos-disabled-hint" class="ff-field-hint" style="margin-top:6px;<?php if ($placement !== 'shortcode_only') echo 'display:none;'; ?>"><?php esc_html_e('Available when placement is set to Automatic insertion or Shortcode + Automatic insertion.','pubexa');?></div>
            </div>
        </div>
    </div>

    <!-- DO NOT AUTO-INSERT ON -->
    <div class="ff-section">
        <div class="ff-section-label"><span><?php esc_html_e('Do not auto-insert on','pubexa');?></span></div>
        <div class="ff-section-content">
            <div class="ff-field" style="padding-top:16px;padding-bottom:16px;">
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px 24px;max-width:500px;">
                    <label style="display:flex;align-items:center;gap:8px;font-size:13px;padding:6px 0;">
                        <input type="checkbox" name="pubexa_desktop_skip_home" value="1" <?php checked(1, $skip_home);?>>
                        <?php esc_html_e('Homepage','pubexa');?>
                    </label>
                    <label style="display:flex;align-items:center;gap:8px;font-size:13px;padding:6px 0;">
                        <input type="checkbox" name="pubexa_desktop_skip_posts" value="1" <?php checked(1, $skip_posts);?>>
                        <?php esc_html_e('Posts','pubexa');?>
                    </label>
                    <label style="display:flex;align-items:center;gap:8px;font-size:13px;padding:6px 0;">
                        <input type="checkbox" name="pubexa_desktop_skip_pages" value="1" <?php checked(1, $skip_pages);?>>
                        <?php esc_html_e('Pages','pubexa');?>
                    </label>
                    <label style="display:flex;align-items:center;gap:8px;font-size:13px;padding:6px 0;">
                        <input type="checkbox" name="pubexa_desktop_skip_archives" value="1" <?php checked(1, $skip_archives);?>>
                        <?php esc_html_e('Archives','pubexa');?>
                    </label>
                </div>
                <div class="ff-field-hint" style="margin-top:10px;"><?php esc_html_e('Automatic insertion will be skipped on selected page types.','pubexa');?></div>
            </div>
        </div>
    </div>

    <!-- SHORTCODE PRIORITY -->
    <div class="ff-section">
        <div class="ff-section-label"><span><?php esc_html_e('Shortcode priority','pubexa');?></span></div>
        <div class="ff-section-content">
            <div class="ff-checkbox-row">
                <input type="checkbox" id="ff_prefer_sc" name="pubexa_desktop_prefer_shortcode" value="1" <?php checked(1, $prefer_sc);?>>
                <div>
                    <div class="ff-checkbox-label"><?php esc_html_e('Prefer shortcode over automatic insertion','pubexa');?></div>
                    <div class="ff-checkbox-desc"><?php esc_html_e('If a page already contains the desktop shortcode, automatic insertion will not add another desktop ad.','pubexa');?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- URL EXCLUSIONS -->
    <div class="ff-section">
        <div class="ff-section-label"><span><?php esc_html_e('URL exclusions','pubexa');?></span></div>
        <div class="ff-section-content">
            <div class="ff-field" style="padding-top:16px;padding-bottom:16px;">
                <div class="ff-field-label"><?php esc_html_e('Exclude specific URLs','pubexa');?></div>
                <textarea name="pubexa_desktop_exclude_urls" rows="4" class="ff-input" style="resize:vertical;font-family:monospace;" placeholder="/blog/private/&#10;https://example.com/landing/" dir="ltr"><?php echo esc_textarea($exclude_urls);?></textarea>
                <div class="ff-field-hint" style="margin-top:8px;"><?php esc_html_e('Enter one URL or path per line to skip automatic insertion on matching pages.','pubexa');?></div>
            </div>
        </div>
    </div>

    <!-- HOW TO USE THE SHORTCODE -->
    <div class="ff-section">
        <div class="ff-section-label"><span><?php esc_html_e('How to use the shortcode','pubexa');?></span></div>
        <div class="ff-section-content">
            <div class="ff-field" style="padding-top:16px;padding-bottom:16px;">
                <div class="ff-field-hint" style="margin-bottom:8px;"><?php esc_html_e('Paste this shortcode where you want ads to appear. Add count to choose how many cards (1-12):','pubexa');?></div>
                <code style="display:inline-block;padding:6px 10px;background:#f6f7f7;border:1px solid #e5e5e5;border-radius:6px;font-size:13px;direction:ltr;">[pubexa_ad count="4"]</code>
                <div class="ff-field-hint" style="margin-top:10px;"><?php esc_html_e('Cards use the same layout as the post row. There is also an "PubExa Ad" widget for Elementor with the same option.','pubexa');?></div>
                <div style="margin-top:18px;padding-top:16px;border-top:1px solid #eee;">
                    <div class="ff-field-hint" style="margin-bottom:8px;"><?php esc_html_e('Wide leaderboard banner (970×90). Paste this where you want a full-width banner to appear:','pubexa');?></div>
                    <code style="display:inline-block;padding:6px 10px;background:#f6f7f7;border:1px solid #e5e5e5;border-radius:6px;font-size:13px;direction:ltr;">[pubexa_leader]</code>
                    <div class="ff-field-hint" style="margin-top:10px;"><?php esc_html_e('Shows a 970×90 image banner on desktop only. It reserves its space and fades in smoothly; if no banner is available the space collapses gently. Requires Desktop ads enabled and a connected Site ID.','pubexa');?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- DESKTOP DELIVERY STATUS -->
    <div class="ff-section">
        <div class="ff-section-label"><span><?php esc_html_e('Desktop delivery status','pubexa');?></span></div>
        <div class="ff-section-content">
            <div class="ff-field" style="padding-top:16px;padding-bottom:16px;">
                <div class="ff-field-hint" style="margin-bottom:12px;"><?php esc_html_e('Use this section to understand why a desktop ad may not appear on the current page.','pubexa');?></div>
                <table style="width:100%;max-width:640px;border-collapse:collapse;font-size:13px;">
                    <tbody>
                        <tr><td style="padding:6px 0;color:#555;width:50%;"><?php esc_html_e('Connection status','pubexa');?></td>
                            <td style="padding:6px 0;color:#111;"><?php echo $connected ? esc_html__('Connected','pubexa') : esc_html__('Not connected','pubexa'); ?></td></tr>
                        <tr><td style="padding:6px 0;color:#555;"><?php esc_html_e('Site ID present','pubexa');?></td>
                            <td style="padding:6px 0;color:#111;"><?php echo $sid_present ? esc_html__('Yes','pubexa') : esc_html__('No','pubexa'); ?></td></tr>
                        <tr><td style="padding:6px 0;color:#555;"><?php esc_html_e('Desktop ads enabled','pubexa');?></td>
                            <td style="padding:6px 0;color:#111;"><?php echo $de_enabled ? esc_html__('Yes','pubexa') : esc_html__('No','pubexa'); ?></td></tr>
                        <tr><td style="padding:6px 0;color:#555;"><?php esc_html_e('Placement mode','pubexa');?></td>
                            <td style="padding:6px 0;color:#111;"><?php echo esc_html($placements[$placement][0] ?? $placement); ?></td></tr>
                        <tr><td style="padding:6px 0;color:#555;"><?php esc_html_e('Automatic insertion active','pubexa');?></td>
                            <td style="padding:6px 0;color:#111;"><?php echo $auto_active ? esc_html__('Yes','pubexa') : esc_html__('No','pubexa'); ?></td></tr>
                        <tr><td style="padding:6px 0;color:#555;"><?php esc_html_e('Shortcode detected on current page','pubexa');?></td>
                            <td style="padding:6px 0;color:#777;font-style:italic;"><?php esc_html_e('Not applicable in admin','pubexa');?></td></tr>
                        <tr><td style="padding:6px 0;color:#555;"><?php esc_html_e('Automatic insertion blocked by shortcode rule','pubexa');?></td>
                            <td style="padding:6px 0;color:#111;"><?php echo $prefer_sc ? esc_html__('Yes, when a page contains [pubexa_ad]','pubexa') : esc_html__('No','pubexa'); ?></td></tr>
                        <tr><td style="padding:6px 0;color:#555;"><?php esc_html_e('Current page excluded by page type rule','pubexa');?></td>
                            <td style="padding:6px 0;color:#111;">
                                <?php echo esc_html( sprintf( /* translators: %s: comma-separated list of skipped page types */ __('Skipped page types: %s','pubexa'), $skipped_types_str ) ); ?>
                                <span style="color:#777;font-style:italic;"> &mdash; <?php esc_html_e('evaluated on the front-end page, not in admin','pubexa');?></span>
                            </td></tr>
                        <tr><td style="padding:6px 0;color:#555;"><?php esc_html_e('Current page excluded by URL rule','pubexa');?></td>
                            <td style="padding:6px 0;color:#111;">
                                <?php echo esc_html( sprintf( /* translators: %d: number of URL rules configured */ _n('%d URL rule configured', '%d URL rules configured', $excl_count, 'pubexa'), $excl_count ) ); ?>
                                <span style="color:#777;font-style:italic;"> &mdash; <?php esc_html_e('evaluated on the front-end page, not in admin','pubexa');?></span>
                            </td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    </form>
    <?php
    pubexa_shortcode_reference(array('ad','leader'), __('Shortcodes for desktop','pubexa'));
    pubexa_admin_close();
}

// PAGE CONTEXT
function pubexa_get_page_context(){
    global $post;
    $ctx=['page_url'=>get_permalink()?:home_url(sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI']??'/'))),'page_title'=>wp_title('|',false,'right')?:get_bloginfo('name'),'page_language'=>get_locale(),'visitor_ip'=>pubexa_get_visitor_ip(),'visitor_ua'=>sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT']??'')),'visitor_id'=>preg_replace('/[^A-Za-z0-9._-]/','',sanitize_text_field(wp_unslash($_COOKIE['pubexa_vid']??'')))];
    if(is_singular()&&$post instanceof WP_Post){$cats=get_the_category($post->ID);$tags=get_the_tags($post->ID);$ctx['page_categories']=$cats?array_values(array_map(fn($c)=>$c->name,$cats)):[];$ctx['page_tags']=$tags?array_values(array_map(fn($t)=>$t->name,$tags)):[];}
    return $ctx;
}
function pubexa_get_visitor_ip(){
    foreach(['HTTP_CF_CONNECTING_IP','HTTP_X_FORWARDED_FOR','HTTP_X_REAL_IP','REMOTE_ADDR'] as $h){if(!empty($_SERVER[$h])){$ip=trim(explode(',',sanitize_text_field(wp_unslash($_SERVER[$h])))[0]);if(filter_var($ip,FILTER_VALIDATE_IP))return $ip;}}
    return'';
}


// FRONTEND INJECT
// The visitor-id helper is enqueued (not printed inline) and runs in the head, so
// window.pubexaVid / pubexaHeadings exist before any ad script needs them.
add_action('wp_enqueue_scripts','pubexa_enqueue_vid',10);
function pubexa_enqueue_vid(){
    if(is_admin())return;
    $source=get_option('pubexa_ad_source','preview');
    $cookie_mode=get_option('pubexa_cookie_mode','off');
    if($source==='off' && $cookie_mode!=='on')return;
    $is_owner = (is_user_logged_in() && current_user_can('manage_options')) ? 1 : 0;
    wp_enqueue_script('pubexa-vid');
    wp_add_inline_script('pubexa-vid','window.PubExaVid='.wp_json_encode([
        'owner' => (int) $is_owner,
        'host'  => (string) wp_parse_url(home_url(), PHP_URL_HOST),
    ]).';','before');
}
add_action('wp_enqueue_scripts','pubexa_enqueue_consent',10);
function pubexa_enqueue_consent(){
    if(is_admin())return;
    if(get_option('pubexa_cookie_mode','off')!=='on')return;
    wp_enqueue_script('pubexa-consent');
}

add_action('wp_footer','pubexa_inject_consent',5);
function pubexa_inject_consent(){
    if(is_admin())return;
    $cookie_mode=get_option('pubexa_cookie_mode','off');
    if($cookie_mode!=='on')return;
    $txt =get_option('pubexa_cookie_text','This site uses cookies for advertising and measurement.');
    $purl=get_option('pubexa_privacy_url','https://info.pubexa.com/privacy-policy/');
    $curl=get_option('pubexa_cookie_url','https://info.pubexa.com/cookie-notice/');
    ?>
    <div id="pubexa-cookie-bar" style="display:none;position:fixed;left:0;right:0;bottom:0;z-index:2147483600;background:#0f3a3a;color:#fff;padding:14px 18px;font:14px/1.5 -apple-system,Arial,sans-serif;box-shadow:0 -2px 12px rgba(0,0,0,.18);">
      <div style="max-width:1100px;margin:0 auto;display:flex;flex-wrap:wrap;align-items:center;gap:12px;justify-content:center;">
        <span style="flex:1 1 320px;min-width:240px;"><?php echo esc_html($txt); ?><?php if($purl): ?> <a href="<?php echo esc_url($purl); ?>" target="_blank" rel="noopener" style="color:#9fd0d0;text-decoration:underline;"><?php esc_html_e('Privacy Policy','pubexa'); ?></a><?php endif; ?><?php if($curl): ?> · <a href="<?php echo esc_url($curl); ?>" target="_blank" rel="noopener" style="color:#9fd0d0;text-decoration:underline;"><?php esc_html_e('Cookie Notice','pubexa'); ?></a><?php endif; ?></span>
        <button type="button" id="pubexa-cookie-ok" style="background:#41884A;color:#fff;border:0;border-radius:6px;padding:9px 22px;font-weight:600;cursor:pointer;white-space:nowrap;"><?php esc_html_e('Got it','pubexa'); ?></button>
      </div>
    </div>
    <?php
}

// FRONTEND INJECT
add_action('wp_enqueue_scripts','pubexa_inject',10);
function pubexa_inject(){
    if(is_admin())return;
    $source=get_option('pubexa_ad_source','preview');
    if($source==='off')return;
    if((int)get_option('pubexa_hide_on_home',0)===1 && (is_front_page()||is_home()))return;
    // Page-level opt-out: Elementor Page Settings → PubExa → "Hide mobile ads on this page".
    if (is_singular()) {
        $ff_pid = get_queried_object_id();
        if ($ff_pid && (int) get_post_meta($ff_pid, '_pubexa_hide_mobile_ads', true) === 1) return;
    }
    // nohome: אל תציג לשוניות בדף הבית
    if($source==='nohome'){
        if(is_front_page()||is_home())return;
        // בדף אחר — פעל כ-preview
        $source='preview';
    }
    // אם אנימציה עליונה היא none — דלג על לשוניות עליונות
    $top_anim_raw = get_option('pubexa_animation','');
    $top_anim_is_none = ($top_anim_raw === 'none');
    $context=pubexa_get_page_context();
    $ads=[];
    // 'remote' and 'hybrid' acquire NETWORK ads client-side so the browser can read
    // DOM headings (built by Elementor etc.) for topic relevance. The server only
    // prepares the non-remote portion: preview demo ads, or local ads (which are also
    // the local half of hybrid). The remote half + interleave happen in the browser.
    $client_serve = in_array($source,['remote','hybrid'],true);
    if($source==='preview'){
        $ads=[
            ['id'=>'demo_1','title'=>'Boost Performance',  'description'=>'AI-powered ad campaigns',    'url'=>'#','nofollow'=>true,'new_tab'=>false,'is_local'=>false],
            ['id'=>'demo_2','title'=>'Shop the Sale',       'description'=>'Up to 60% off today only',   'url'=>'#','nofollow'=>true,'new_tab'=>false,'is_local'=>false],
            ['id'=>'demo_3','title'=>'Limited Offer',       'description'=>'Get 3 months free',           'url'=>'#','nofollow'=>true,'new_tab'=>false,'is_local'=>false],
        ];
    } elseif($source==='local'){
        $ads=pubexa_get_local_ads_for_display();
    } elseif($source==='hybrid'){
        // Local half only; the network half is fetched and interleaved client-side.
        $ads=pubexa_get_local_ads_for_display();
    }
    // 'remote' leaves $ads empty here on purpose — the client fetch fills it.
    if(!$client_serve && empty($ads))return;
    $safe=[];
    foreach($ads as $a){
        $atype   = ((($a['type']??'')==='image')?'image':'text');
        $islocal = !empty($a['is_local']);
        $afmt    = (string)($a['format'] ?? '');
        // Tabs are a mobile placement. Allowed images here: local 320x100 banners, and
        // network images explicitly marked format='mobile_tab' by the ad server. Network
        // 'card' / unmarked (wide 16:9) images are skipped — they belong in the card row.
        if($atype==='image' && !$islocal && $afmt!=='mobile_tab') continue;
        $safe[]=['id'=>sanitize_text_field($a['id']??''),'title'=>sanitize_text_field($a['title']??''),'description'=>sanitize_text_field($a['description']??''),'description2'=>sanitize_text_field($a['description2']??''),'type'=>$atype,'image_url'=>($atype==='image'?esc_url_raw($a['image_url']??''):''),'width'=>absint($a['width']??0),'height'=>absint($a['height']??0),'url'=>esc_url_raw($a['url']??'#'),'nofollow'=>!empty($a['nofollow']),'new_tab'=>!empty($a['new_tab']),'is_local'=>$islocal];
    }
    if(!$client_serve && empty($safe))return;
    $gap=absint(get_option('pubexa_scroll_gap',300));
    $header_offset=absint(get_option('pubexa_header_offset',0));
    $vh=absint(get_option('pubexa_tab_height',12));
    $anim=pubexa_sanitize_animation(get_option('pubexa_animation','')?:pubexa_default_animation());
    $alpha=round(absint(get_option('pubexa_bg_opacity',88))/100,2);
    $carr=json_decode(get_option('pubexa_colors',''),true)?:pubexa_default_colors();
    $crgba=array_map(function($hex)use($alpha){$h=ltrim($hex,'#');return sprintf('rgba(%d,%d,%d,%s)',hexdec(substr($h,0,2)),hexdec(substr($h,2,2)),hexdec(substr($h,4,2)),$alpha);},array_filter(array_map('sanitize_hex_color',$carr)));
    $surl=PUBEXA_SERVER_URL;
    $turl=esc_url(preg_replace('#/serve(\?.*)?$#','/track',$surl));
    $sid=sanitize_text_field(get_option('pubexa_site_id',''));
    $purl=esc_url($context['page_url']??'');
    $vip=sanitize_text_field($context['visitor_ip']??'');
    $ajax=admin_url('admin-ajax.php');
    $nonce=wp_create_nonce('pubexa_track');
    $dir=pubexa_is_rtl()?'rtl':'ltr';
    $serve_page = [
        'url'        => (string)($context['page_url']      ?? ''),
        'title'      => (string)($context['page_title']    ?? ''),
        'language'   => (string)($context['page_language'] ?? ''),
        'categories' => (isset($context['page_categories']) && is_array($context['page_categories'])) ? array_values($context['page_categories']) : [],
        'tags'       => (isset($context['page_tags'])       && is_array($context['page_tags']))       ? array_values($context['page_tags'])       : [],
    ];

    // Bottom tabs — same ads, mirrored animation, anchored to bottom.
    $banim = pubexa_sanitize_anim_bottom(get_option('pubexa_animation_bottom','none'));
    // לשוניות תחתון — מודעות בסדר הפוך כדי שלא יהיה זהה לעליון
    $safe_bottom = array_reverse($safe);
    // אם זוגי — ערבב קצת
    if(count($safe_bottom) > 2){
        $mid = array_splice($safe_bottom, 1, 1);
        array_push($safe_bottom, $mid[0]);
    }
    $want_top    = !$top_anim_is_none;
    $want_bottom = ($banim !== 'none' && (!empty($safe_bottom) || $client_serve));
    if(!$want_top && !$want_bottom) return;

    // The client-side serve module is shared by both tab strips.
    if($client_serve){
        wp_enqueue_script('pubexa-tabs-serve');
        wp_add_inline_script('pubexa-tabs-serve','window.PubExaServe='.wp_json_encode([
            'url'  => $surl,
            'sid'  => $sid,
            'page' => $serve_page,
        ]).';','before');
    }

    // Config shared by the top and bottom strips.
    $common = [
        'serve_client'  => (bool) $client_serve,
        'is_hybrid'     => ($source === 'hybrid'),
        'gap'           => (int) $gap,
        'vh'            => (int) $vh,
        'dir'           => $dir,
        'colors'        => array_values($crgba),
        'track'         => $turl,
        'ajax'          => $ajax,
        'nonce'         => $nonce,
        'sid'           => $sid,
        'purl'          => $purl,
        'vip'           => $vip,
    ];

    if($want_top){
        wp_enqueue_style('pubexa-tabs-top');   // pulls in the shared pubexa-tabs styles
        wp_enqueue_script('pubexa-tabs');
        wp_add_inline_script('pubexa-tabs','window.PubExaTabs='.wp_json_encode(array_merge($common,[
            'ads'           => array_values($safe),
            'anim'          => $anim,
            'header_offset' => (int) $header_offset,
        ])).';','before');
    }

    if($want_bottom){
        wp_enqueue_style('pubexa-tabs-bottom');
        wp_enqueue_script('pubexa-tabs-bottom');
        wp_add_inline_script('pubexa-tabs-bottom','window.PubExaTabsBottom='.wp_json_encode(array_merge($common,[
            'ads'            => array_values($safe_bottom),
            'embedded_local' => array_values($safe),
            'anim'           => $banim,
        ])).';','before');
    }
}

// ── DESKTOP SHORTCODE [pubexa_ad] ───────────────────────────────────────────
// Policy enforced here:
//   * Desktop ads show only on desktop screens. Never on mobile screens.
//   * Master on/off = pubexa_desktop_enabled.
//   * Only fires when Ad Source = Remote or Hybrid, and Server URL + Site ID are set.
//   * If those conditions fail or the page has no shortcode, nothing is rendered
//     and no request is sent to the PubExa Ad server.
add_shortcode('pubexa_ad', 'pubexa_shortcode_ad');
function pubexa_shortcode_ad($atts = []) {
    if (is_admin()) return '';
    // Page-level opt-out: Elementor Page Settings -> PubExa -> "Hide desktop ads on this page".
    $ff_pid = is_singular() ? get_queried_object_id() : 0;
    if ($ff_pid && (int) get_post_meta($ff_pid, '_pubexa_hide_desktop_ads', true) === 1) return '';
    // A manually placed [pubexa_ad] renders a card row (same layout as the post row),
    // with a chosen number of cards. Like [pubexa_column], it follows the card settings
    // and is independent of the automatic-insertion placement.
    $a = shortcode_atts(['count' => 1, 'width' => '', 'shadow' => ''], is_array($atts) ? $atts : [], 'pubexa_ad');
    $count = max(1, min(12, (int) $a['count']));
    $shadow = ($a['shadow'] !== '') ? $a['shadow'] : null;
    return pubexa_render_cardrow('row', $count, false, pubexa_shortcode_width_att($a['width']), $shadow);
}

// ── LEADERBOARD SHORTCODE [pubexa_leader] ───────────────────────────────────
// A wide 970x90 image banner, placed manually by the publisher. Desktop-only.
//   * Sends mode 'desktop_leaderboard'; the ad server returns only leaderboard
//     (970x90) creatives for this mode.
//   * Reserves its 90px height up front to avoid layout shift (CLS); the banner
//     fades in gently. If no banner is available, the reserved space collapses
//     slowly rather than jumping.
//   * Same gating as the desktop unit: Desktop ads enabled, source Remote/Hybrid,
//     Site ID set. Renders nothing (no request) when those fail.
add_shortcode('pubexa_leader', 'pubexa_shortcode_leader');
function pubexa_shortcode_leader($atts = []) {
    if (is_admin()) return '';
    // Page-level opt-out shares the desktop flag: Elementor → "Hide desktop ads on this page".
    $ff_pid = is_singular() ? get_queried_object_id() : 0;
    if ($ff_pid && (int) get_post_meta($ff_pid, '_pubexa_hide_desktop_ads', true) === 1) return '';
    if (get_option('pubexa_desktop_placement', 'auto_only') === 'off') return '';
    $source = get_option('pubexa_ad_source', 'preview');
    if (!in_array($source, ['remote', 'hybrid'], true)) return '';
    $surl = PUBEXA_SERVER_URL;
    $sid  = trim((string) get_option('pubexa_site_id', ''));
    if ($sid === '') return '';

    $turl = preg_replace('#/serve(\?.*)?$#', '/track', $surl);

    // Styles and behaviour come from the registered assets. The config is attached
    // once; the script then initialises every .pubexa-leader element on the page.
    wp_enqueue_style('pubexa-leader');
    wp_enqueue_script('pubexa-leader');
    static $cfg_done = false;
    if (!$cfg_done) {
        $cfg_done = true;
        wp_add_inline_script('pubexa-leader', 'window.PubExaLeader=' . wp_json_encode([
            'server' => $surl,
            'track'  => $turl,
            'sid'    => $sid,
        ]) . ';', 'before');
    }

    return '<div class="pubexa-leader"></div>';
}

// __ POST ROW (NATIVE CARD ROW) ________________________________________________
function pubexa_cards_mode() {
    $m = get_option('pubexa_cards_mode', 'hybrid');
    return in_array($m, ['external','internal','hybrid','off'], true) ? $m : 'hybrid';
}
function pubexa_cards_visible_here() {
    if (pubexa_cards_mode() === 'off') return false;
    if ((int) get_option('pubexa_cards_hide_home', 0) === 1 && (is_front_page() || is_home())) return false;
    $list = trim((string) get_option('pubexa_cards_hide_urls', ''));
    if ($list !== '') {
        $cur = (is_ssl() ? 'https://' : 'http://') . sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST'] ?? '')) . sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'] ?? ''));
        foreach (preg_split('/[\r\n]+/', $list) as $line) {
            $line = trim($line);
            if ($line !== '' && stripos($cur, $line) !== false) return false;
        }
    }
    return true;
}

add_shortcode('pubexa_row', 'pubexa_shortcode_row');
function pubexa_shortcode_row($atts = []) {
    if (is_admin()) return '';
    if (!(int) get_option('pubexa_cardrow_enabled', 0)) return '';
    if (!pubexa_cards_visible_here()) return '';
    if (get_option('pubexa_cardrow_placement', 'shortcode_only') === 'auto_before_footer') return '';
    $a = shortcode_atts(['count' => '', 'width' => '', 'shadow' => ''], is_array($atts) ? $atts : [], 'pubexa_row');
    $count = ($a['count'] !== '') ? max(1, min(12, (int) $a['count'])) : null;
    $shadow = ($a['shadow'] !== '') ? $a['shadow'] : null;
    return pubexa_render_cardrow('row', $count, false, pubexa_shortcode_width_att($a['width']), $shadow);
}

add_action('get_footer', 'pubexa_cardrow_auto_footer');
function pubexa_cardrow_auto_footer() {
    if (is_admin() || is_feed()) return;
    static $done = false; if ($done) return;
    if (!(int) get_option('pubexa_cardrow_enabled', 0)) return;
    if (!pubexa_cards_visible_here()) return;
    if (get_option('pubexa_cardrow_placement', 'shortcode_only') !== 'auto_before_footer') return;
    $done = true;
    echo pubexa_render_cardrow(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- returns markup built with esc_attr/wp_json_encode
}

function pubexa_render_cardrow($mode = 'row', $count_override = null, $hide_mobile = false, $width_override = null, $shadow_override = null) {
    if (!pubexa_cards_visible_here()) return '';
    $cards_mode = pubexa_cards_mode();   // external | internal | hybrid
    $surl = PUBEXA_SERVER_URL;
    $sid  = trim((string) get_option('pubexa_site_id', ''));
    if ($cards_mode !== 'internal' && $sid === '') return '';
    $turl  = preg_replace('#/serve(\?.*)?$#', '/track', $surl);
    $count = ($count_override !== null) ? (int) $count_override : (int) get_option('pubexa_cardrow_count', 3);
    if ($count < 1) $count = 1; if ($count > 12) $count = 12;
    $mode = ($mode === 'column') ? 'column' : 'row';

    // Styles and behaviour come from the registered assets. Per-instance settings
    // (how many cards, row vs column) ride on data- attributes; the shared config
    // is attached once and the script initialises every .pubexa-row on the page.
    wp_enqueue_style('pubexa-cards');
    wp_enqueue_script('pubexa-cards');

    static $cfg_done = false;
    if (!$cfg_done) {
        $cfg_done = true;

        // The publisher's own image cards (from the Cards page) to mix into this unit.
        $local_cards = [];
        if (function_exists('pubexa_get_card_ads_for_display')) {
            foreach (pubexa_get_card_ads_for_display() as $la) {
                if (($la['type'] ?? '') === 'image' && !empty($la['image_url'])) {
                    $local_cards[] = [
                        'is_local'    => true,
                        'local_id'    => $la['id'],            // 'local_<N>'
                        'type'        => 'image',
                        'image_url'   => $la['image_url'],
                        'title'       => $la['title'] ?? '',
                        'description' => $la['description'] ?? '',
                        'url'         => $la['url'] ?? '#',
                        'new_tab'     => !empty($la['new_tab']),
                        'nofollow'    => !empty($la['nofollow']),
                    ];
                }
            }
        }

        wp_add_inline_script('pubexa-cards', 'window.PubExaCards=' . wp_json_encode([
            'server'     => $surl,
            'track'      => $turl,
            'sid'        => $sid,
            'ajax'       => admin_url('admin-ajax.php'),
            'cards_mode' => $cards_mode,
            'local'      => array_values($local_cards),
        ]) . ';', 'before');
    }

    $classes = 'pubexa-row';
    if ($mode === 'column' && $hide_mobile) $classes .= ' pubexa-row--hide-mobile';

    // Width: 0 (the default) means "fill the container you were placed in".
    // A positive value caps the row and keeps it centred, for themes whose
    // content area has no width limit of its own.
    $maxw = ($width_override !== null)
        ? pubexa_sanitize_cardrow_maxwidth($width_override)
        : (int) get_option('pubexa_cardrow_maxwidth', 0);
    $style = ($maxw > 0) ? ' style="--pubexa-row-maxw:' . (int) $maxw . 'px;"' : '';

    // Per-card drop shadow. Elementor placements pass 'none' and use the
    // widget's own shadow control instead, which is far more expressive.
    $shadow = ($shadow_override !== null)
        ? pubexa_sanitize_cardrow_shadow($shadow_override)
        : pubexa_sanitize_cardrow_shadow(get_option('pubexa_cardrow_shadow', 'none'));
    if ($shadow !== 'none') $classes .= ' pubexa-row--shadow-' . $shadow;

    return '<div class="' . esc_attr($classes) . '"'
         . ' data-count="' . esc_attr((string) $count) . '"'
         . ' data-mode="'  . esc_attr($mode) . '"' . $style . '></div>';
}

// __ POST COLUMN (sidebar / Elementor) ________________________________________
add_shortcode('pubexa_column', 'pubexa_shortcode_column');
function pubexa_shortcode_column($atts = []) {
    if (is_admin()) return '';
    if (!pubexa_cards_visible_here()) return '';
    $a = shortcode_atts(['count' => '', 'hide_mobile' => '1', 'width' => '', 'shadow' => ''], $atts, 'pubexa_column');
    $count = ($a['count'] !== '') ? (int) $a['count'] : null;
    $hide_mobile = ((string) $a['hide_mobile'] !== '0');
    $shadow = ($a['shadow'] !== '') ? $a['shadow'] : null;
    return pubexa_render_cardrow('column', $count, $hide_mobile, pubexa_shortcode_width_att($a['width']), $shadow);
}

add_action('widgets_init', 'pubexa_register_column_widget');
function pubexa_register_column_widget() { register_widget('PubExa_Column_Widget'); }
class PubExa_Column_Widget extends WP_Widget {
    public function __construct() {
        parent::__construct('pubexa_column_widget', __('PubExa post column', 'pubexa'),
            array('description' => __('A vertical column of post-style ad cards (image + caption) for your sidebar.', 'pubexa')));
    }
    public function widget($args, $instance) {
        if (is_admin()) return;
        $count = isset($instance['count']) ? max(1, min(12, (int) $instance['count'])) : 4;
        $hide_mobile = empty($instance['show_mobile']);
        echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core widget wrapper provided by the theme
        if (!empty($instance['title'])) echo $args['before_title'] . esc_html($instance['title']) . $args['after_title']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core widget title wrappers; title value is esc_html()
        echo pubexa_render_cardrow('column', $count, $hide_mobile); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- returns markup built with esc_attr/wp_json_encode
        echo $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core widget wrapper provided by the theme
    }
    public function form($instance) {
        $title = isset($instance['title']) ? $instance['title'] : '';
        $count = isset($instance['count']) ? (int) $instance['count'] : 4;
        $show_mobile = !empty($instance['show_mobile']);
        ?>
        <p><label for="<?php echo esc_attr($this->get_field_id('title')); ?>"><?php esc_html_e('Title (optional):', 'pubexa'); ?></label>
        <input class="widefat" id="<?php echo esc_attr($this->get_field_id('title')); ?>" name="<?php echo esc_attr($this->get_field_name('title')); ?>" type="text" value="<?php echo esc_attr($title); ?>"></p>
        <p><label for="<?php echo esc_attr($this->get_field_id('count')); ?>"><?php esc_html_e('Number of cards:', 'pubexa'); ?></label>
        <input class="tiny-text" id="<?php echo esc_attr($this->get_field_id('count')); ?>" name="<?php echo esc_attr($this->get_field_name('count')); ?>" type="number" min="1" max="12" value="<?php echo esc_attr($count); ?>"></p>
        <p><input type="checkbox" id="<?php echo esc_attr($this->get_field_id('show_mobile')); ?>" name="<?php echo esc_attr($this->get_field_name('show_mobile')); ?>" value="1" <?php checked($show_mobile); ?>>
        <label for="<?php echo esc_attr($this->get_field_id('show_mobile')); ?>"><?php esc_html_e('Show on mobile (hidden on phones by default)', 'pubexa'); ?></label></p>
        <?php
    }
    public function update($new, $old) {
        return array('title' => sanitize_text_field(isset($new['title']) ? $new['title'] : ''),
                     'count' => max(1, min(12, (int) (isset($new['count']) ? $new['count'] : 4))),
                     'show_mobile' => !empty($new['show_mobile']) ? 1 : 0);
    }
}

// ── DESKTOP AUTO-INSERTION ────────────────────────────────────────────────────
// Auto-insert [pubexa_ad] into the_content when placement = auto_only or
// shortcode_and_auto. Runs at priority 9 so WP's do_shortcode() (priority 11)
// still expands the injected shortcode. Every gate is checked explicitly —
// pages that don't qualify are returned unchanged, with no side effects.
// Automatic desktop insertion is handled by pubexa_desktop_auto_js() (card rows placed
// client-side), which works on classic content and page builders alike.

function pubexa_desktop_auto_insert($content) {
    if (!is_string($content) || $content === '')                 return $content;
    if (is_admin() || is_feed())                                  return $content;
    if (!function_exists('in_the_loop') || !in_the_loop())        return $content;
    if (!function_exists('is_main_query') || !is_main_query())    return $content;
    // Page-level opt-out: Elementor Page Settings → PubExa → "Hide desktop ads on this page".
    $ff_pid = get_the_ID();
    if ($ff_pid && (int) get_post_meta($ff_pid, '_pubexa_hide_desktop_ads', true) === 1) return $content;
    if (get_option('pubexa_desktop_placement', 'auto_only') === 'off') return $content;
    if (!pubexa_is_connected())                                return $content;
    $source = get_option('pubexa_ad_source', 'preview');
    if (!in_array($source, ['remote', 'hybrid'], true))           return $content;
    $placement = get_option('pubexa_desktop_placement', 'auto_only');
    if (!in_array($placement, ['auto_only', 'shortcode_and_auto'], true)) return $content;
    if (pubexa_desktop_page_type_excluded())                   return $content;
    if (pubexa_desktop_url_excluded())                         return $content;
    // Shortcode-priority: if page already has [pubexa_ad], don't auto-add another.
    if ((int) get_option('pubexa_desktop_prefer_shortcode', 1) === 1
        && has_shortcode($content, 'pubexa_ad'))               return $content;

    $pos_before = (int) get_option('pubexa_desktop_auto_pos_before_content',    0) === 1;
    $pos_para2  = (int) get_option('pubexa_desktop_auto_pos_after_paragraph_2', 1) === 1;
    $pos_after  = (int) get_option('pubexa_desktop_auto_pos_after_content',     0) === 1;
    if (!$pos_before && !$pos_para2 && !$pos_after) return $content;

    // Apply insertions in a fixed order that preserves offsets:
    //   1. mid-content first (after paragraph 2), into the core content only.
    //   2. then prepend / append around the (possibly modified) core.
    // Each selected position adds ONE [pubexa_ad] shortcode; the existing
    // pubexa_shortcode_ad() is invoked once per occurrence by WP's
    // do_shortcode at priority 11 (this filter runs at 9).
    $shortcode = '[pubexa_ad]';
    $core = $pos_para2 ? pubexa_desktop_inject_after_paragraph_2($content, $shortcode) : $content;
    $out  = ($pos_before ? $shortcode . "\n" : '') . $core . ($pos_after ? "\n" . $shortcode : '');
    return $out;
}

// Inserts $shortcode after the second </p> in $content. Falls back to
// appending it at the end when the content has fewer than two paragraphs.
function pubexa_desktop_inject_after_paragraph_2($content, $shortcode) {
    $parts = preg_split('#(</p>)#i', $content, -1, PREG_SPLIT_DELIM_CAPTURE);
    if (!is_array($parts)) {
        return $content . "\n" . $shortcode;
    }
    $closes = 0;
    $count  = count($parts);
    for ($i = 0; $i < $count; $i++) {
        if (strcasecmp($parts[$i], '</p>') === 0) {
            $closes++;
            if ($closes === 2) {
                $before = implode('', array_slice($parts, 0, $i + 1));
                $after  = implode('', array_slice($parts, $i + 1));
                return $before . "\n" . $shortcode . "\n" . $after;
            }
        }
    }
    return $content . "\n" . $shortcode;
}

function pubexa_desktop_page_type_excluded() {
    if ((int) get_option('pubexa_desktop_skip_home', 0)     === 1 && (is_front_page() || is_home())) return true;
    if ((int) get_option('pubexa_desktop_skip_posts', 0)    === 1 && is_singular('post'))            return true;
    if ((int) get_option('pubexa_desktop_skip_pages', 0)    === 1 && is_singular('page'))            return true;
    if ((int) get_option('pubexa_desktop_skip_archives', 0) === 1 && is_archive())                   return true;
    return false;
}

function pubexa_desktop_url_excluded() {
    $raw = (string) get_option('pubexa_desktop_exclude_urls', '');
    if ($raw === '') return false;
    $req_uri  = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '/';
    $full_url = home_url($req_uri);
    $path     = wp_parse_url($full_url, PHP_URL_PATH) ?: '/';
    foreach (preg_split('/\r\n|\r|\n/', $raw) as $pat) {
        $pat = trim($pat);
        if ($pat === '') continue;
        if (preg_match('#^https?://#i', $pat)) {
            if (stripos($full_url, $pat) === 0) return true;
        } else {
            $p = '/' . ltrim($pat, '/');
            if (stripos($path, $p) === 0) return true;
        }
    }
    return false;
}

// ── CLIENT-SIDE AUTOMATIC INSERTION (builder-agnostic) ──────────────────────────
// the_content injection only fires on classic/Gutenberg content. Page builders like
// Elementor render outside the_content, so nothing gets injected there. This footer
// hook renders one card row per selected position (same layout as the post row, with a
// per-position card count), hidden, then a small script relocates each into the content
// at the chosen spot by anchoring to the real paragraphs in the rendered DOM — so it
// works on any builder.
// Priority 5: core prints footer scripts on wp_footer at priority 20, so any asset
// enqueued by the card rows below must be registered before that runs.
add_action('wp_footer', 'pubexa_desktop_auto_js', 5);
function pubexa_desktop_auto_js() {
    if (is_admin() || is_feed() || !is_singular()) return;
    static $done = false; if ($done) return;
    $placement = get_option('pubexa_desktop_placement', 'auto_only');
    if (!in_array($placement, ['auto_only', 'shortcode_and_auto'], true)) return;
    if (!pubexa_is_connected()) return;
    $source = get_option('pubexa_ad_source', 'preview');
    if (!in_array($source, ['remote', 'hybrid'], true)) return;
    $pid = get_queried_object_id();
    if ($pid && (int) get_post_meta($pid, '_pubexa_hide_desktop_ads', true) === 1) return;
    if (pubexa_desktop_page_type_excluded()) return;
    if (pubexa_desktop_url_excluded()) return;
    $pos_before = (int) get_option('pubexa_desktop_auto_pos_before_content',    0) === 1;
    $pos_para2  = (int) get_option('pubexa_desktop_auto_pos_after_paragraph_2', 1) === 1;
    $pos_after  = (int) get_option('pubexa_desktop_auto_pos_after_content',     0) === 1;
    if (!$pos_before && !$pos_para2 && !$pos_after) return;
    if (trim((string) get_option('pubexa_site_id', '')) === '') return;
    $prefer_sc = (int) get_option('pubexa_desktop_prefer_shortcode', 1) === 1;
    $done = true;

    $slots = '';
    if ($pos_before) { $r = pubexa_render_cardrow('row', max(1,min(12,(int)get_option('pubexa_desktop_pos_before_count',1)))); if ($r !== '') $slots .= '<div class="pubexa-di-slot" data-pos="before" style="display:none">'.$r.'</div>'; }
    if ($pos_para2)  { $r = pubexa_render_cardrow('row', max(1,min(12,(int)get_option('pubexa_desktop_pos_para2_count',1))));  if ($r !== '') $slots .= '<div class="pubexa-di-slot" data-pos="para2" style="display:none">'.$r.'</div>'; }
    if ($pos_after)  { $r = pubexa_render_cardrow('row', max(1,min(12,(int)get_option('pubexa_desktop_pos_after_count',1))));  if ($r !== '') $slots .= '<div class="pubexa-di-slot" data-pos="after" style="display:none">'.$r.'</div>'; }
    if ($slots === '') return;
    echo $slots; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup from pubexa_render_cardrow(), built with esc_attr()

    wp_enqueue_script('pubexa-desktop-auto');
    wp_add_inline_script('pubexa-desktop-auto','window.PubExaDesktopAuto='.wp_json_encode([
        'prefer_sc' => (bool) $prefer_sc,
    ]).';','before');
}

// ACTIVATION
register_activation_hook(__FILE__,'pubexa_activate');
function pubexa_activate(){
    // The server URL is no longer publisher-editable. Drop stale values saved by
    // pre-4.11 installs so get_option() can't shadow the PUBEXA_SERVER_URL constant.
    delete_option('pubexa_server_url');
    add_option('pubexa_ad_source','preview');
    add_option('pubexa_header_offset',0);
    add_option('pubexa_site_id','');add_option('pubexa_scroll_gap',300);
    add_option('pubexa_tab_height',15);add_option('pubexa_animation','');add_option('pubexa_animation_bottom','none');add_option('pubexa_bg_opacity',88);
    add_option('pubexa_colors','');add_option('pubexa_settings_hash','');
    add_option('pubexa_desktop_enabled',0);
    add_option('pubexa_desktop_placement','auto_only');
    // Remove the single-value predecessor that existed in a 4.13.0 dev build.
    delete_option('pubexa_desktop_auto_position');
    add_option('pubexa_desktop_auto_pos_before_content',0);
    add_option('pubexa_desktop_auto_pos_after_paragraph_2',1);
    add_option('pubexa_desktop_auto_pos_after_content',0);
    add_option('pubexa_desktop_pos_before_count',1);
    add_option('pubexa_desktop_pos_para2_count',1);
    add_option('pubexa_desktop_pos_after_count',1);
    add_option('pubexa_desktop_skip_home',0);
    add_option('pubexa_desktop_skip_posts',0);
    add_option('pubexa_desktop_skip_pages',0);
    add_option('pubexa_desktop_skip_archives',0);
    add_option('pubexa_desktop_prefer_shortcode',1);
    add_option('pubexa_desktop_exclude_urls','');
    pubexa_local_ads_create_tables();
}
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- deactivation cleanup of the plugin's own transients on the core options table; patterns bound via %s
register_deactivation_hook(__FILE__,function(){global $wpdb;$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",'_transient_pubexa_%','_transient_timeout_pubexa_%'));});
