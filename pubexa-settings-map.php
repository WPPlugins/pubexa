<?php
/**
 * PubExa — the single source of truth for every option the plugin owns.
 *
 * This file is deliberately dependency-free: it defines no functions, calls
 * nothing, and returns a plain array. uninstall.php runs after WordPress has
 * already torn the plugin down and cannot call plugin functions, so a bare
 * `require` of this file is the only way all three consumers can read one list:
 *
 *   1. pubexa.php            — registers the settings
 *   2. pubexa-transfer.php   — exports and imports them between sites
 *   3. uninstall.php         — deletes them when the plugin is removed
 *
 * Rename or add an option HERE and nowhere else. Anything missing from this
 * list is silently skipped by all three, which is exactly the failure mode
 * this file exists to prevent.
 *
 * Keys:
 *   group     settings group / admin screen the option belongs to
 *   type      register_setting type
 *   sanitize  sanitize_callback name (must exist when the plugin is loaded)
 *   default   value used when the option is absent
 *   transfer  false to exclude from export/import (site-specific values)
 *
 * @package PubExa
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'PUBEXA_UNINSTALL' ) ) {
	// Allow the file to be required by uninstall.php, block direct web access.
	if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
		exit;
	}
}

return array(

	'settings' => array(

		// ── General ──────────────────────────────────────────────────────────
		'pubexa_site_id'      => array( 'group' => 'general', 'type' => 'string', 'sanitize' => 'sanitize_text_field',        'default' => '',    'transfer' => false ),
		'pubexa_cookie_mode'  => array( 'group' => 'general', 'type' => 'string', 'sanitize' => 'pubexa_sanitize_cookie_mode', 'default' => 'off' ),
		'pubexa_cookie_text'  => array( 'group' => 'general', 'type' => 'string', 'sanitize' => 'sanitize_text_field',        'default' => 'This site uses cookies for advertising and measurement.' ),
		'pubexa_privacy_url'  => array( 'group' => 'general', 'type' => 'string', 'sanitize' => 'esc_url_raw',                'default' => 'https://info.pubexa.com/privacy-policy/' ),
		'pubexa_cookie_url'   => array( 'group' => 'general', 'type' => 'string', 'sanitize' => 'esc_url_raw',                'default' => 'https://info.pubexa.com/cookie-notice/' ),

		// ── Tabs (mobile) ────────────────────────────────────────────────────
		// pubexa_ad_source governs the TABS only. 'off' is its own off state —
		// there is no separate enable switch by design.
		'pubexa_ad_source'          => array( 'group' => 'tabs', 'type' => 'string',  'sanitize' => 'pubexa_sanitize_source',      'default' => 'preview' ),
		'pubexa_tabs_hide_home'     => array( 'group' => 'tabs', 'type' => 'integer', 'sanitize' => 'absint',                      'default' => 0 ),
		'pubexa_tabs_skip_posts'    => array( 'group' => 'tabs', 'type' => 'integer', 'sanitize' => 'absint',                      'default' => 0 ),
		'pubexa_tabs_skip_pages'    => array( 'group' => 'tabs', 'type' => 'integer', 'sanitize' => 'absint',                      'default' => 0 ),
		'pubexa_tabs_skip_archives' => array( 'group' => 'tabs', 'type' => 'integer', 'sanitize' => 'absint',                      'default' => 0 ),
		'pubexa_tabs_exclude_urls'  => array( 'group' => 'tabs', 'type' => 'string',  'sanitize' => 'pubexa_sanitize_exclude_urls','default' => '' ),
		'pubexa_animation'          => array( 'group' => 'tabs', 'type' => 'string',  'sanitize' => 'pubexa_sanitize_animation',   'default' => '' ),
		'pubexa_animation_bottom'   => array( 'group' => 'tabs', 'type' => 'string',  'sanitize' => 'pubexa_sanitize_anim_bottom', 'default' => 'none' ),
		'pubexa_header_offset'      => array( 'group' => 'tabs', 'type' => 'integer', 'sanitize' => 'absint',                      'default' => 0 ),
		'pubexa_scroll_gap'         => array( 'group' => 'tabs', 'type' => 'integer', 'sanitize' => 'pubexa_sanitize_scroll_gap',  'default' => 300 ),
		'pubexa_bg_opacity'         => array( 'group' => 'tabs', 'type' => 'integer', 'sanitize' => 'pubexa_sanitize_opacity',     'default' => 88 ),
		'pubexa_colors'             => array( 'group' => 'tabs', 'type' => 'string',  'sanitize' => 'pubexa_sanitize_colors',      'default' => '' ),

		// ── Cards ────────────────────────────────────────────────────────────
		// pubexa_cards_mode governs every card unit — the row, the column, the
		// single card and the auto-inserted rows. 'off' is its own off state.
		'pubexa_cards_mode'      => array( 'group' => 'cards', 'type' => 'string', 'sanitize' => 'pubexa_sanitize_cards_mode',      'default' => 'hybrid' ),
		// Automatic insertion is a yes/no. Shortcodes are never governed here:
		// pasting one IS the decision to show a unit there.
		'pubexa_cards_auto_insert' => array( 'group' => 'cards', 'type' => 'integer', 'sanitize' => 'absint', 'default' => 1 ),

		'pubexa_cards_pos_before_content' => array( 'group' => 'cards', 'type' => 'integer', 'sanitize' => 'absint', 'default' => 0 ),
		'pubexa_cards_pos_after_para2'    => array( 'group' => 'cards', 'type' => 'integer', 'sanitize' => 'absint', 'default' => 1 ),
		'pubexa_cards_pos_after_content'  => array( 'group' => 'cards', 'type' => 'integer', 'sanitize' => 'absint', 'default' => 0 ),
		'pubexa_cards_pos_before_footer'  => array( 'group' => 'cards', 'type' => 'integer', 'sanitize' => 'absint', 'default' => 0 ),

		'pubexa_cards_count_before_content' => array( 'group' => 'cards', 'type' => 'integer', 'sanitize' => 'pubexa_sanitize_cardrow_count', 'default' => 1 ),
		'pubexa_cards_count_after_para2'    => array( 'group' => 'cards', 'type' => 'integer', 'sanitize' => 'pubexa_sanitize_cardrow_count', 'default' => 1 ),
		'pubexa_cards_count_after_content'  => array( 'group' => 'cards', 'type' => 'integer', 'sanitize' => 'pubexa_sanitize_cardrow_count', 'default' => 1 ),
		'pubexa_cards_count_before_footer'  => array( 'group' => 'cards', 'type' => 'integer', 'sanitize' => 'pubexa_sanitize_cardrow_count', 'default' => 3 ),

		'pubexa_cards_hide_home'       => array( 'group' => 'cards', 'type' => 'integer', 'sanitize' => 'absint',                          'default' => 0 ),
		'pubexa_cards_skip_posts'      => array( 'group' => 'cards', 'type' => 'integer', 'sanitize' => 'absint',                          'default' => 0 ),
		'pubexa_cards_skip_pages'      => array( 'group' => 'cards', 'type' => 'integer', 'sanitize' => 'absint',                          'default' => 0 ),
		'pubexa_cards_skip_archives'   => array( 'group' => 'cards', 'type' => 'integer', 'sanitize' => 'absint',                          'default' => 0 ),
		'pubexa_cards_exclude_urls'    => array( 'group' => 'cards', 'type' => 'string',  'sanitize' => 'pubexa_sanitize_exclude_urls',    'default' => '' ),
		'pubexa_cards_prefer_shortcode'=> array( 'group' => 'cards', 'type' => 'integer', 'sanitize' => 'absint',                          'default' => 1 ),
		'pubexa_cards_maxwidth'        => array( 'group' => 'cards', 'type' => 'integer', 'sanitize' => 'pubexa_sanitize_cardrow_maxwidth','default' => 0 ),
		'pubexa_cards_shadow'          => array( 'group' => 'cards', 'type' => 'string',  'sanitize' => 'pubexa_sanitize_cardrow_shadow',  'default' => 'none' ),
	),

	/**
	 * Options the plugin owns but does not expose as settings. Never exported,
	 * always removed on uninstall.
	 */
	'internal' => array(
		'pubexa_migration_log',
		'pubexa_settings_hash',
		'pubexa_db_version',
		'pubexa_schema_version',
		'pubexa_install_id',
		'pubexa_delete_data_on_uninstall',
		'pubexa_uninstall_intent',
		'pubexa_pending_feedback',
	),

	/**
	 * Options from earlier versions. They are read once by the migration, then
	 * deleted; they are also removed on uninstall so a site that skipped the
	 * upgrade path never leaves rows behind. Anything listed here MUST NOT
	 * appear in 'settings'.
	 */
	'legacy' => array(
		// renamed in 1.7.0
		'pubexa_hide_on_home',
		'pubexa_desktop_placement',
		'pubexa_desktop_auto_pos_before_content',
		'pubexa_desktop_auto_pos_after_paragraph_2',
		'pubexa_desktop_auto_pos_after_content',
		'pubexa_desktop_pos_before_count',
		'pubexa_desktop_pos_para2_count',
		'pubexa_desktop_pos_after_count',
		'pubexa_desktop_skip_home',
		'pubexa_desktop_skip_posts',
		'pubexa_desktop_skip_pages',
		'pubexa_desktop_skip_archives',
		'pubexa_desktop_prefer_shortcode',
		'pubexa_desktop_exclude_urls',
		'pubexa_cardrow_enabled',
		'pubexa_cardrow_count',
		'pubexa_cardrow_maxwidth',
		'pubexa_cardrow_shadow',
		'pubexa_cardrow_placement',
		'pubexa_cards_hide_urls',
		'pubexa_cards_placement',
		// removed in 1.7.0 — the tab height was fixed at 100px in both the CSS
		// and the script, so the setting never did anything
		'pubexa_tab_height',
		'pubexa_desktop_enabled',
		// dropped well before 1.7.0, still listed so old rows get cleaned up
		'pubexa_preview',
		'pubexa_server_url',
		'pubexa_blocked_categories',
		'pubexa_custom_blocked',
		'pubexa_hide_attribution',
	),
);
