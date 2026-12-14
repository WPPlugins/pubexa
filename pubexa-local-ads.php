<?php
/**
 * PubExa — Local Ads Module
 * טבלאות DB, ממשק ניהול, analytics
 */

if ( ! defined('ABSPATH') ) { exit; }

/* ==========================================================================
   DB TABLES
   ========================================================================== */


/* ── מוצא את שם טבלת ה-stats הנכון (עובד גם עם prefix כפול) ── */
function pubexa_stats_table() {
	global $wpdb;
	static $table = null;
	if ( $table !== null ) return $table;
	// נסה קודם את השם הרגיל
	$normal = $wpdb->prefix . 'pubexa_local_stats';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one SHOW TABLES probe per request, memoised in a static below; resolves the plugin's own table name. A custom table has no core API and nothing further to cache.
	$exists = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $normal ) );
	if ( $exists ) { $table = $normal; return $table; }
	// נסה prefix כפול (כשה-prefix כבר מכיל את שם הפלאגין)
	$double = $wpdb->prefix . $wpdb->prefix . 'local_stats';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- fallback SHOW TABLES probe for the double-prefix case, memoised in the same static.
	$exists2 = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $double ) );
	if ( $exists2 ) { $table = $double; return $table; }
	// ברירת מחדל
	$table = $normal;
	return $table;
}

function pubexa_ads_table() {
	global $wpdb;
	static $table = null;
	if ( $table !== null ) return $table;
	$normal = $wpdb->prefix . 'pubexa_local_ads';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one SHOW TABLES probe per request, memoised in a static below; resolves the plugin's own table name. A custom table has no core API and nothing further to cache.
	$exists = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $normal ) );
	if ( $exists ) { $table = $normal; return $table; }
	$double = $wpdb->prefix . $wpdb->prefix . 'local_ads';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- fallback SHOW TABLES probe for the double-prefix case, memoised in the same static.
	$exists2 = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $double ) );
	if ( $exists2 ) { $table = $double; return $table; }
	$table = $normal;
	return $table;
}

function pubexa_local_ads_create_tables() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$charset = $wpdb->get_charset_collate();
	$ads   = $wpdb->prefix . 'pubexa_local_ads';
	$stats = $wpdb->prefix . 'pubexa_local_stats';

	// Ads table. dbDelta() is the WordPress-sanctioned way to create/upgrade
	// custom tables; it diffs the schema and issues the needed statements.
	dbDelta( "CREATE TABLE $ads (
		id INT UNSIGNED AUTO_INCREMENT,
		title VARCHAR(100) NOT NULL DEFAULT '',
		ad_text VARCHAR(200) NOT NULL DEFAULT '',
		ad_text2 VARCHAR(50) NOT NULL DEFAULT '',
		url VARCHAR(500) NOT NULL DEFAULT '',
		ad_type VARCHAR(10) NOT NULL DEFAULT 'text',
		image_url VARCHAR(500) NOT NULL DEFAULT '',
		new_tab TINYINT(1) NOT NULL DEFAULT 1,
		nofollow TINYINT(1) NOT NULL DEFAULT 1,
		status VARCHAR(10) NOT NULL DEFAULT 'active',
		created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
		updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
		PRIMARY KEY  (id)
	) $charset;" );

	// Analytics table.
	dbDelta( "CREATE TABLE $stats (
		id BIGINT UNSIGNED AUTO_INCREMENT,
		ad_id INT UNSIGNED NOT NULL,
		event VARCHAR(12) NOT NULL DEFAULT '',
		page_url VARCHAR(500) NOT NULL DEFAULT '',
		country VARCHAR(4) NOT NULL DEFAULT '',
		ym CHAR(7) NOT NULL DEFAULT '',
		created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
		PRIMARY KEY  (id),
		KEY idx_ad_event (ad_id, event),
		KEY idx_ym (ym),
		KEY idx_created (created_at)
	) $charset;" );
}

// בדיקה וייצור טבלאות בכל טעינה
add_action('plugins_loaded', function(){
	global $wpdb;
	$wpdb->suppress_errors( true );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- activation-time existence check on the plugin's own table. Schema work cannot be cached and has no core API.
	$ads_exists   = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $wpdb->prefix . 'pubexa_local_ads' ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- activation-time existence check on the plugin's own table. Schema work cannot be cached and has no core API.
	$stats_exists = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $wpdb->prefix . 'pubexa_local_stats' ) );
	// צור/עדכן טבלאות אם צריך
	if ( !$ads_exists || !$stats_exists || get_option('pubexa_db_version','') !== PUBEXA_VERSION ) {
		pubexa_local_ads_create_tables();
		pubexa_local_ads_migrate();
		update_option('pubexa_db_version', PUBEXA_VERSION);
	} else {
		// תמיד בדוק `ym` — גם אם הגרסה זהה
		$ts = pubexa_stats_table();
		if ( $ts ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- activation-time column check on the plugin's own table, before a one-time ALTER.
			$has_ym = $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM %i LIKE %s", $ts, 'ym' ) );
			if ( !$has_ym ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time DDL on the plugin's own table; the table name is bound with the %i identifier placeholder
				$wpdb->query( $wpdb->prepare( "ALTER TABLE %i ADD COLUMN `ym` CHAR(7) NOT NULL DEFAULT '' AFTER `country`", $ts ) );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time DDL on the plugin's own table; the table name is bound with the %i identifier placeholder
				$wpdb->query( $wpdb->prepare( "ALTER TABLE %i ADD INDEX `idx_ym` (`ym`)", $ts ) );
				$wpdb->query( $wpdb->prepare( "UPDATE %i SET `ym` = DATE_FORMAT(created_at, %s) WHERE `ym` = '' OR `ym` IS NULL", $ts, '%Y-%m' ) );
			} else {
				// מלא שורות ישנות ללא `ym`
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- one-time backfill of the ym column on the plugin's own stats table.
				$wpdb->query( $wpdb->prepare( "UPDATE %i SET `ym` = DATE_FORMAT(created_at, %s) WHERE `ym` = '' OR `ym` IS NULL", $ts, '%Y-%m' ) );
			}
		}
	}
});

function pubexa_local_ads_migrate() {
	global $wpdb;
	$t  = pubexa_ads_table();
	$ts = pubexa_stats_table();

	// עמודת ad_text2
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- one-time column check on the plugin's own table, before a migration ALTER.
	$c2 = $wpdb->get_col( $wpdb->prepare( "SHOW COLUMNS FROM %i LIKE %s", $t, 'ad_text2' ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time DDL on the plugin's own table; the table name is bound with the %i identifier placeholder
	if ( empty($c2) ) $wpdb->query( $wpdb->prepare( "ALTER TABLE %i ADD COLUMN ad_text2 VARCHAR(50) NOT NULL DEFAULT '' AFTER ad_text", $t ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time DDL on the plugin's own table; the table name is bound with the %i identifier placeholder
	$wpdb->query( $wpdb->prepare( "ALTER TABLE %i MODIFY COLUMN title VARCHAR(100) NOT NULL DEFAULT ''", $t ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time DDL on the plugin's own table; the table name is bound with the %i identifier placeholder
	$wpdb->query( $wpdb->prepare( "ALTER TABLE %i MODIFY COLUMN ad_text VARCHAR(200) NOT NULL DEFAULT ''", $t ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time DDL on the plugin's own table; the table name is bound with the %i identifier placeholder
	$cAt=$wpdb->get_col( $wpdb->prepare( "SHOW COLUMNS FROM %i LIKE %s", $t, 'ad_type' ) );   if(empty($cAt)) $wpdb->query( $wpdb->prepare( "ALTER TABLE %i ADD COLUMN ad_type VARCHAR(10) NOT NULL DEFAULT 'text' AFTER url", $t ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time DDL on the plugin's own table; the table name is bound with the %i identifier placeholder
	$cIu=$wpdb->get_col( $wpdb->prepare( "SHOW COLUMNS FROM %i LIKE %s", $t, 'image_url' ) ); if(empty($cIu)) $wpdb->query( $wpdb->prepare( "ALTER TABLE %i ADD COLUMN image_url VARCHAR(500) NOT NULL DEFAULT '' AFTER ad_type", $t ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time DDL on the plugin's own table; the table name is bound with the %i identifier placeholder
	$cKd=$wpdb->get_col( $wpdb->prepare( "SHOW COLUMNS FROM %i LIKE %s", $t, 'kind' ) );      if(empty($cKd)) $wpdb->query( $wpdb->prepare( "ALTER TABLE %i ADD COLUMN kind VARCHAR(10) NOT NULL DEFAULT 'banner' AFTER ad_type", $t ) );
	$cSo=$wpdb->get_col( $wpdb->prepare( "SHOW COLUMNS FROM %i LIKE %s", $t, 'sort_order' ) ); if(empty($cSo)){ $wpdb->query( $wpdb->prepare( "ALTER TABLE %i ADD COLUMN sort_order INT NOT NULL DEFAULT 0", $t ) ); $wpdb->query( $wpdb->prepare( "UPDATE %i SET sort_order = id WHERE sort_order = 0", $t ) ); } // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- ALTER TABLE is DDL: identifier placeholders are invalid in schema statements; $t is the plugin's own table name, not user input

	// עמודת `ym` — בדוק ב-$ts (השם המלא עם prefix)
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- one-time column check on the plugin's own stats table, before a migration ALTER.
	$has_ym = $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM %i LIKE %s", $ts, 'ym' ) );
	if ( ! $has_ym ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time DDL on the plugin's own table; the table name is bound with the %i identifier placeholder
		$wpdb->query( $wpdb->prepare( "ALTER TABLE %i ADD COLUMN `ym` CHAR(7) NOT NULL DEFAULT '' AFTER `country`", $ts ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time DDL on the plugin's own table; the table name is bound with the %i identifier placeholder
		$wpdb->query( $wpdb->prepare( "ALTER TABLE %i ADD INDEX `idx_ym` (`ym`)", $ts ) );
	}
	// מלא `ym` לכל שורה שחסרה לה
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- one-time backfill of the ym column on the plugin's own stats table.
	$wpdb->query( $wpdb->prepare( "UPDATE %i SET `ym` = DATE_FORMAT(created_at, %s) WHERE `ym` = '' OR `ym` IS NULL", $ts, '%Y-%m' ) );
}

/* מחיקת רשומות ישנות מעל שנה */
add_action('pubexa_daily_cleanup','pubexa_cleanup_old_stats');
function pubexa_cleanup_old_stats(){
	global $wpdb;
	$ts  = pubexa_stats_table();
	$old = gmdate('Y-m', strtotime('-13 months'));
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- scheduled pruning of the plugin's own stats table. A DELETE cannot be cached.
	$wpdb->query($wpdb->prepare("DELETE FROM %i WHERE `ym` != '' AND `ym` < %s", $ts, $old));
}
add_action('plugins_loaded',function(){
	if(!wp_next_scheduled('pubexa_daily_cleanup'))
		wp_schedule_event(strtotime('tomorrow midnight'),'daily','pubexa_daily_cleanup');
});

/* ==========================================================================
   IP → COUNTRY (קל, ללא ספריות חיצוניות)
   ========================================================================== */

function pubexa_ip_to_country( $ip = '' ) {
	// Country is read from the site's own Cloudflare edge header when present
	// (Cloudflare adds HTTP_CF_IPCOUNTRY for sites behind its network). No
	// external service is contacted. Sites not behind Cloudflare simply record
	// no country for their local-ad impressions.
	if ( empty( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ) return '';
	$cc = strtoupper( sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ) );
	// Cloudflare uses "XX"/"T1" for unknown/Tor; treat those as no data.
	if ( ! preg_match('/^[A-Z]{2}$/', $cc) || in_array( $cc, ['XX','T1'], true ) ) return '';
	return $cc;
}

/* ==========================================================================
   AJAX TRACKING — מודעות לוקאליות
   ========================================================================== */


add_action('wp_ajax_nopriv_pubexa_local_track', 'pubexa_handle_local_track');
add_action('wp_ajax_pubexa_local_track',        'pubexa_handle_local_track');

function pubexa_handle_local_track() {
	global $wpdb;

	// ── הגנה 1: בדיקת referer — מגיע מאותו domain ──
	$referer = wp_get_referer();
	if ( $referer ) {
		$ref_host  = wp_parse_url( $referer, PHP_URL_HOST );
		$home_host = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( $ref_host && $home_host && $ref_host !== $home_host ) {
			wp_die( '', '', [ 'response' => 403 ] );
		}
	}

	// ── הגנה 2: rate limiting — מקסימום 120 בקשות לדקה לכל IP ──
	// The key is derived from REMOTE_ADDR ONLY. REMOTE_ADDR is set by the web server
	// from the TCP connection and cannot be forged by the client. Proxy headers
	// (X-Forwarded-For, CF-Connecting-IP, X-Real-IP) are deliberately NOT used here:
	// a client can set them freely, so keying on them would let an attacker mint a
	// fresh bucket per request and both bypass the limit and spam the options table.
	// (pubexa_get_visitor_ip(), which does read those headers, is still used for the
	// reporting IP sent to the ad server, where forging one only distorts that
	// visitor's own record and the server applies its own fraud checks.)
	$remote_ip = ! empty( $_SERVER['REMOTE_ADDR'] )
		? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) )
		: '';
	if ( ! filter_var( $remote_ip, FILTER_VALIDATE_IP ) ) $remote_ip = 'unknown';
	$rate_key = 'pubexa_rate_' . md5( $remote_ip );
	$hits     = (int) get_transient( $rate_key );
	if ( $hits > 120 ) {
		wp_die( '', '', [ 'response' => 429 ] );
	}
	set_transient( $rate_key, $hits + 1, 60 );

	// ── sanitize input ──
	$ad_id    = absint( str_replace( 'local_', '', sanitize_text_field( wp_unslash( $_POST['ad_id'] ?? '' ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- public cross-origin tracking endpoint; authenticity enforced by ad_id existence check, event whitelist and server-side fraud gates
	$event    = sanitize_key( wp_unslash( $_POST['event'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- public cross-origin tracking endpoint; authenticity enforced by ad_id existence check, event whitelist and server-side fraud gates
	$page_url = esc_url_raw( wp_unslash( $_POST['page_url'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- public cross-origin tracking endpoint; authenticity enforced by ad_id existence check, event whitelist and server-side fraud gates

	if ( ! $ad_id || ! in_array( $event, ['impression','click','dismiss'], true ) ) {
		wp_die( '', '', [ 'response' => 400 ] );
	}

	// ── הגנה 3: וודא שה-ad_id קיים ופעיל ──
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- existence check for the ad being tracked, on a public tracking request. It must read the live row, so it is deliberately uncached.
	$ad_ok = $wpdb->get_var( $wpdb->prepare(
		"SELECT COUNT(*) FROM %i WHERE `id` = %d AND `status` = 'active'",
		pubexa_ads_table(),
		$ad_id
	) );
	if ( ! $ad_ok ) {
		wp_die( '', '', [ 'response' => 404 ] );
	}

	// country lookup — רק ל-impression וגם כך timeout=2s
	$country = ($event === 'impression') ? pubexa_ip_to_country() : '';

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- impression/click row written to the plugin's own stats table. Every hit must be recorded, so caching would defeat the purpose.
	$wpdb->insert(
		pubexa_stats_table(),
		[
			'ad_id'      => $ad_id,
			'event'      => $event,
			'page_url'   => $page_url,
			'country'    => $country,
			'ym' => gmdate('Y-m'),
		],
		['%d','%s','%s','%s','%s']
	);

	wp_send_json_success(['ad_id'=>$ad_id,'event'=>$event,'ym'=>gmdate('Y-m')]);
}

/* ==========================================================================
   GET LOCAL ADS FOR DISPLAY

   These two functions run on front-end page loads, so their rows are held in
   the object cache. On a site with a persistent backend (Redis, Memcached)
   the query is skipped entirely between writes; with the default
   non-persistent cache the saving is within the request. Every write to the
   ads table calls pubexa_local_ads_cache_flush() below, so a publisher never
   sees a stale list after saving, reordering, pausing or deleting an ad.
   ========================================================================== */

if ( ! defined( 'PUBEXA_ADS_CACHE_GROUP' ) ) { define( 'PUBEXA_ADS_CACHE_GROUP', 'pubexa_local_ads' ); }

/* Drop both cached display lists. Called after every write to the ads table. */
function pubexa_local_ads_cache_flush() {
	wp_cache_delete( 'display_banners', PUBEXA_ADS_CACHE_GROUP );
	wp_cache_delete( 'display_cards',   PUBEXA_ADS_CACHE_GROUP );
}

function pubexa_get_local_ads_for_display() {
	global $wpdb;
	$cached = wp_cache_get( 'display_banners', PUBEXA_ADS_CACHE_GROUP );
	if ( is_array( $cached ) ) return $cached;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own custom table; the result is cached above and invalidated on every write.
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT id, title, ad_text, ad_text2, ad_type, image_url, url, new_tab, nofollow FROM %i WHERE status='active' AND kind != 'card' ORDER BY sort_order ASC, id ASC",
			pubexa_ads_table()
		),
		ARRAY_A
	);
	if ( ! $rows ) { wp_cache_set( 'display_banners', [], PUBEXA_ADS_CACHE_GROUP, 300 ); return []; }

	$out = array_map(function($row){
		return [
			'id'          => 'local_' . $row['id'],
			'type'        => ((($row['ad_type'] ?? 'text') === 'image') ? 'image' : 'text'),
			'title'       => $row['title'],
			'description'  => $row['ad_text'],
			'description2' => $row['ad_text2'] ?? '',
			'image_url'   => $row['image_url'] ?? '',
			'url'         => $row['url'],
			'new_tab'     => (bool)$row['new_tab'],
			'nofollow'    => (bool)$row['nofollow'],
			'is_local'    => true,
		];
	}, $rows);
	wp_cache_set( 'display_banners', $out, PUBEXA_ADS_CACHE_GROUP, 300 );
	return $out;
}

/* The publisher's own CARDS (kind='card', image format) — for the post row + column. */
function pubexa_get_card_ads_for_display() {
	global $wpdb;
	$cached = wp_cache_get( 'display_cards', PUBEXA_ADS_CACHE_GROUP );
	if ( is_array( $cached ) ) return $cached;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own custom table; the result is cached above and invalidated on every write.
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT id, title, ad_text, image_url, url, new_tab, nofollow FROM %i WHERE status='active' AND kind='card' AND ad_type='image' AND image_url <> '' ORDER BY sort_order ASC, id ASC",
			pubexa_ads_table()
		),
		ARRAY_A
	);
	if ( ! $rows ) { wp_cache_set( 'display_cards', [], PUBEXA_ADS_CACHE_GROUP, 300 ); return []; }

	$out = array_map(function($row){
		return [
			'id'          => 'local_' . $row['id'],
			'type'        => 'image',
			'title'       => $row['title'],
			'description' => $row['ad_text'],
			'image_url'   => $row['image_url'],
			'url'         => $row['url'],
			'new_tab'     => (bool)$row['new_tab'],
			'nofollow'    => (bool)$row['nofollow'],
			'is_local'    => true,
		];
	}, $rows);
	wp_cache_set( 'display_cards', $out, PUBEXA_ADS_CACHE_GROUP, 300 );
	return $out;
}

/* ==========================================================================
   ADMIN — LOCAL ADS PAGE
   ========================================================================== */

add_action('admin_enqueue_scripts', function($hook){
	$page = sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request used only for display routing

	// Cards page behaviour (preview, bulk actions, media picker, OG fetch).
	// Both creative managers share the My Ads screen, so both script bundles load.
	if ( $page === 'pubexa-my-ads' ) {
		wp_enqueue_script('pubexa-admin-cards', pubexa_asset('js/admin/pubexa-admin-cards.js'), [], PUBEXA_VERSION, true);
		wp_add_inline_script('pubexa-admin-cards', 'window.PubExaCardsAdmin=' . wp_json_encode([
			'your_card_title'       => __('Your card title','pubexa'),
			'pick_action'           => __('Choose a bulk action first.','pubexa'),
			'pick_one_item'         => __('Select at least one item first.','pubexa'),
			'confirm_delete_items'  => __('Delete the selected items? This cannot be undone. (Images are never deleted.)','pubexa'),
			'og_nonce'              => wp_create_nonce('pubexa_cards_og'),
			'paste_link'            => __('Paste a link first.','pubexa'),
			'fetching'              => __('Fetching…','pubexa'),
			'fetch_failed'          => __('Could not fetch that page.','pubexa'),
			'loaded_saved'          => __('Loaded — image saved to your site. Review and save.','pubexa'),
			'loaded'                => __('Loaded — review and save.','pubexa'),
			'net_error'             => __('Network error.','pubexa'),
		]) . ';', 'before');
	}

	if ( $page !== 'pubexa-my-ads' ) return;

	// Local Ads page behaviour (tab preview, type toggle, media picker, bulk actions).
	wp_enqueue_script('pubexa-admin-local-ads', pubexa_asset('js/admin/pubexa-admin-local-ads.js'), [], PUBEXA_VERSION, true);
	wp_add_inline_script('pubexa-admin-local-ads', 'window.PubExaLocalAds=' . wp_json_encode([
		'your_headline'       => __('Your headline','pubexa'),
		'pick_action'         => __('Choose a bulk action first.','pubexa'),
		'pick_one_ad'         => __('Select at least one ad first.','pubexa'),
		'confirm_delete_ads'  => __('Delete the selected ads? This cannot be undone.','pubexa'),
	]) . ';', 'before');

	wp_enqueue_script('jquery-ui-sortable');
	$nonce = wp_create_nonce('pubexa_reorder');
	wp_add_inline_script('jquery-ui-sortable', 'jQuery(function($){var tb=$("#pubexa-ads-tbody");if(!tb.length||!$.fn.sortable)return;tb.sortable({items:"> tr",cancel:"a,button,input,select,textarea",axis:"y",helper:function(e,tr){var o=tr.children();var h=tr.clone();h.children().each(function(i){$(this).width(o.eq(i).width());});return h;},update:function(){var order=tb.find("tr").map(function(){return $(this).data("id");}).get();$.post(ajaxurl,{action:"pubexa_reorder",_ajax_nonce:"'.$nonce.'",order:order});}});});');
});

add_action('wp_ajax_pubexa_reorder', function(){
	if ( ! current_user_can('manage_options') ) wp_send_json_error('forbidden', 403);
	check_ajax_referer('pubexa_reorder');
	global $wpdb;
	$table = pubexa_ads_table();
	$ids = ( isset($_POST['order']) && is_array($_POST['order']) ) ? array_map('absint', wp_unslash($_POST['order'])) : [];
	$i = 1;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- admin-initiated reorder of the plugin's own ads table; the display caches are flushed immediately afterwards.
	foreach ($ids as $id) { if ($id) { $wpdb->update($table, ['sort_order'=>$i], ['id'=>$id], ['%d'], ['%d']); $i++; } }
	pubexa_local_ads_cache_flush();
	wp_send_json_success();
});

/* Delete an image ONLY if PubExa created it (a self-hosted copy of an external
   image) and no other ad still uses it. Internal/own images are never tagged,
   so they are never deleted. */
function pubexa_delete_owned_image( $image_url ) {
	if ( empty($image_url) ) return;
	$att = attachment_url_to_postid( $image_url );
	if ( ! $att ) {
		$orig = preg_replace( '#-\d+x\d+(\.[A-Za-z0-9]+)$#', '$1', $image_url ); // strip a size suffix, just in case
		if ( $orig !== $image_url ) $att = attachment_url_to_postid( $orig );
	}
	if ( ! $att ) return;
	if ( ! get_post_meta( $att, '_pubexa_card_image', true ) ) return; // not ours → keep
	global $wpdb;
	$table = pubexa_ads_table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- reference count in the plugin's own ads table, run only while an admin deletes an ad.
	$still = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE image_url = %s", $table, $image_url ) );
	if ( $still > 0 ) return; // another ad still references it → keep
	wp_delete_attachment( $att, true );
}

/* Shared bulk action for the Cards list and the Local Ads (banner) list.
   $kind: 'card' or 'banner'. Delete removes the record + its stats, and also
   removes images we self-hosted from another site — but never an internal
   article's own image. */
function pubexa_cards_bulk_apply( $ids, $action, $kind ) {
	global $wpdb;
	$table = pubexa_ads_table();
	$stats = $wpdb->prefix . 'pubexa_local_stats';
	$ids   = array_values( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) );
	if ( empty($ids) ) return 0;
	// One %d placeholder per id, with the ids bound as prepare() arguments.
	// Nothing is interpolated into the SQL string.
	$ph      = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
	$is_card = ( $kind === 'card' );

	if ( $action === 'delete' ) {
		// image_url list, then delete rows, then delete their stats. The kind
		// clause is a fixed literal per branch (no variable in the SQL string).
		if ( $is_card ) {
			$imgs = $wpdb->get_col( $wpdb->prepare( "SELECT image_url FROM %i WHERE id IN ($ph) AND kind = 'card'", array_merge( [ $table ], $ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $ph holds only generated %d placeholders (never values); values are bound via the args array, per the wpdb::prepare() IN() pattern in the WordPress docs. The placeholder count is dynamic, so the sniff cannot count it statically.
			$n    = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id IN ($ph) AND kind = 'card'", array_merge( [ $table ], $ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $ph holds only generated %d placeholders (never values); values are bound via the args array, per the wpdb::prepare() IN() pattern in the WordPress docs. The placeholder count is dynamic, so the sniff cannot count it statically.
		} else {
			$imgs = $wpdb->get_col( $wpdb->prepare( "SELECT image_url FROM %i WHERE id IN ($ph) AND kind <> 'card'", array_merge( [ $table ], $ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $ph holds only generated %d placeholders (never values); values are bound via the args array, per the wpdb::prepare() IN() pattern in the WordPress docs. The placeholder count is dynamic, so the sniff cannot count it statically.
			$n    = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id IN ($ph) AND kind <> 'card'", array_merge( [ $table ], $ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $ph holds only generated %d placeholders (never values); values are bound via the args array, per the wpdb::prepare() IN() pattern in the WordPress docs. The placeholder count is dynamic, so the sniff cannot count it statically.
		}
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE ad_id IN ($ph)", array_merge( [ $stats ], $ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $ph holds only generated %d placeholders (never values); values are bound via the args array, per the wpdb::prepare() IN() pattern in the WordPress docs. The placeholder count is dynamic, so the sniff cannot count it statically.
		foreach ( (array) $imgs as $u ) pubexa_delete_owned_image( $u );
		pubexa_local_ads_cache_flush();
		return $n;
	}
	if ( $action === 'active' || $action === 'paused' ) {
		if ( $is_card ) {
			$n = (int) $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = %s WHERE id IN ($ph) AND kind = 'card'", array_merge( [ $table, $action ], $ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $ph holds only generated %d placeholders (never values); values are bound via the args array, per the wpdb::prepare() IN() pattern in the WordPress docs. The placeholder count is dynamic, so the sniff cannot count it statically.
		} else {
			$n = (int) $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = %s WHERE id IN ($ph) AND kind <> 'card'", array_merge( [ $table, $action ], $ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $ph holds only generated %d placeholders (never values); values are bound via the args array, per the wpdb::prepare() IN() pattern in the WordPress docs. The placeholder count is dynamic, so the sniff cannot count it statically.
		}
		pubexa_local_ads_cache_flush();
		return $n;
	}
	return 0;
}

function pubexa_local_ads_page() {
	if ( ! current_user_can('manage_options') ) wp_die();
	wp_enqueue_media();
	global $wpdb;
	$table = pubexa_ads_table();

	$msg = '';

	// ── שמירה / עריכה ──
	if ( isset($_POST['pubexa_local_save']) && check_admin_referer('pubexa_local_ads') ) {
		$id      = absint($_POST['ad_id'] ?? 0);
		$ad_type = ( sanitize_key( wp_unslash( $_POST['ad_type'] ?? 'text' ) ) === 'image' ) ? 'image' : 'text';
		$data    = [
			'title'    => mb_substr(sanitize_text_field(wp_unslash($_POST['title'] ?? '')), 0, 30),
			'ad_text'  => mb_substr(sanitize_text_field(wp_unslash($_POST['ad_text'] ?? '')), 0, 160),
			'ad_text2' => '',
			'ad_type'  => $ad_type,
			'image_url'=> esc_url_raw(wp_unslash($_POST['image_url'] ?? '')),
			'url'     => esc_url_raw(wp_unslash($_POST['url'] ?? '')),
			'new_tab' => isset($_POST['new_tab']) ? 1 : 0,
			'nofollow'=> isset($_POST['nofollow']) ? 1 : 0,
			'status'  => sanitize_key(wp_unslash($_POST['status'] ?? 'active')),
		];
		$fmt = ['%s','%s','%s','%s','%s','%s','%d','%d','%s'];

		if ( $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- admin saves an ad in the plugin's own table; the display caches are flushed at the end of this block.
			$wpdb->update($table, $data, ['id'=>$id], $fmt, ['%d']);
			$msg = '<div class="notice notice-success is-dismissible"><p>'.__('Ad updated.','pubexa').'</p></div>';
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- next sort position, read while an admin creates an ad. It must see the live maximum.
			$data['sort_order'] = (int)$wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(MAX(sort_order),0)+1 FROM %i", $table ) );
			$fmt2 = $fmt; $fmt2[] = '%d';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- admin creates an ad in the plugin's own table; the display caches are flushed at the end of this block.
			$wpdb->insert($table, $data, $fmt2);
			$msg = '<div class="notice notice-success is-dismissible"><p>'.__('Ad created.','pubexa').'</p></div>';
		}
		pubexa_local_ads_cache_flush();
	}

	// ── מחיקה ──
	if ( isset($_GET['delete_ad']) && check_admin_referer('pubexa_delete_' . absint($_GET['delete_ad'])) ) {
		$aid  = absint($_GET['delete_ad']);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- reads the image path of the ad being deleted, so the file can be removed with it.
		$aimg = $wpdb->get_var($wpdb->prepare("SELECT image_url FROM %i WHERE id=%d", $table, $aid));
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- admin deletes an ad from the plugin's own table; the display caches are flushed just below.
		$wpdb->delete($table, ['id' => $aid], ['%d']);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- removes that ad's rows from the plugin's own stats table.
		$wpdb->delete($wpdb->prefix.'pubexa_local_stats', ['ad_id' => $aid], ['%d']);
		pubexa_delete_owned_image($aimg);
		pubexa_local_ads_cache_flush();
		$msg = '<div class="notice notice-warning is-dismissible"><p>'.__('Ad deleted.','pubexa').'</p></div>';
	}

	// Bulk actions (activate / pause / delete selected banners)
	if ( isset($_POST['pubexa_banners_bulk']) && check_admin_referer('pubexa_local_ads') ) {
		$act = sanitize_key($_POST['bulk_action'] ?? '');
		if ( in_array($act, ['delete','active','paused'], true) ) {
			$n = pubexa_cards_bulk_apply(array_map('absint',(array)wp_unslash($_POST['bulk_ids'] ?? [])), $act, 'banner');
			$done = ['delete'=>__('deleted','pubexa'), 'active'=>__('set to active','pubexa'), 'paused'=>__('paused','pubexa')];
			$msg = '<div class="notice notice-success is-dismissible"><p>'.sprintf( /* translators: 1: number of ads, 2: action performed (deleted, set to active, or paused) */ esc_html__('%1$d ad(s) %2$s.','pubexa'), (int)$n, esc_html($done[$act]) ).'</p></div>';
		}
	}

	// עריכה?
	$edit_ad = null;
	if ( isset($_GET['edit_ad']) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- loads one ad into the edit form. It must show the row as just saved, so it is deliberately uncached.
		$edit_ad = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d", $table, absint($_GET['edit_ad'])), ARRAY_A);
	}

	// רשימת מודעות
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the admin ad list from the plugin's own table. It must reflect a save or delete made a moment earlier.
	$ads = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE kind != 'card' ORDER BY sort_order ASC, id ASC", $table ), ARRAY_A );

	echo wp_kses_post($msg);

	// ── טופס יצירה/עריכה ──
	?>
	<div class="pubexa-split" id="pubexa-banners">
	<div class="pubexa-split-form">
	<h2 style="margin-top:0;"><?php echo $edit_ad ? esc_html__('Edit tab banner','pubexa') : esc_html__('Create a new tab banner','pubexa'); ?></h2>
	<p class="description" style="max-width:600px;margin:0 0 14px;"><?php esc_html_e('Tab banners are the mobile format: a single image, 320x100, with the text already baked into it. Cards are separate and are managed further down this page.','pubexa'); ?></p>
	<form method="post" action="<?php echo esc_url(admin_url('admin.php?page=pubexa-my-ads').'#pubexa-banners'); ?>" style="background:#fff;border:1px solid #ddd;padding:20px;border-radius:6px;max-width:600px;margin-bottom:30px;">
		<?php wp_nonce_field('pubexa_local_ads'); ?>
		<input type="hidden" name="ad_id" value="<?php echo $edit_ad ? esc_attr($edit_ad['id']) : 0; ?>" />

		<table class="form-table" role="presentation">
			<tr>
				<th><?php esc_html_e('Ad Type','pubexa'); ?></th>
				<td>
					<?php $cur_type = $edit_ad['ad_type'] ?? 'text'; ?>
					<label style="margin-left:16px;"><input type="radio" name="ad_type" value="text" <?php checked($cur_type,'text'); ?> onclick="pubexaToggleType('text')"/> <?php esc_html_e('Text','pubexa'); ?></label>
					<label><input type="radio" name="ad_type" value="image" <?php checked($cur_type,'image'); ?> onclick="pubexaToggleType('image')"/> <?php esc_html_e('Image banner','pubexa'); ?></label>
					<p class="description"><?php esc_html_e('Text shows a title + 2 lines. Image shows a 320x100 banner. The link applies to both.','pubexa'); ?></p>
				</td>
			</tr>
			<tr class="pubexa-row-image">
				<th><label for="la_image"><?php esc_html_e('Banner Image','pubexa'); ?></label></th>
				<td>
					<input type="url" id="la_image" name="image_url" class="regular-text" dir="ltr" value="<?php echo esc_attr($edit_ad['image_url'] ?? ''); ?>" placeholder="https://... .png" style="max-width:420px;" />
					<button type="button" class="button" id="la_image_btn"><?php esc_html_e('Choose / Upload','pubexa'); ?></button>
					<p class="description"><?php esc_html_e('Recommended size 320x100. JPG, PNG, GIF or WEBP.','pubexa'); ?></p>
					<div id="la_image_prev" style="margin-top:8px;"><?php if(!empty($edit_ad['image_url'])): ?><img src="<?php echo esc_url($edit_ad['image_url']); ?>" style="max-width:320px;height:auto;border:1px solid #ddd;border-radius:6px;"/><?php endif; ?></div>
				</td>
			</tr>
			<tr class="pubexa-row-text">
				<th><label for="la_title"><?php esc_html_e('Ad Title','pubexa'); ?></label></th>
				<td>
					<input type="text" id="la_title" name="title" class="regular-text"
						value="<?php echo esc_attr($edit_ad['title'] ?? ''); ?>"
						maxlength="30" required
						oninput="document.getElementById('la_tc').textContent=this.value.length;pubexaTabPreview();"/>
					<span style="font-size:12px;color:#888;margin-right:6px;"><span id="la_tc"><?php echo (int) mb_strlen($edit_ad['title'] ?? ''); ?></span>/30</span>
					<p class="description"><?php esc_html_e('Max 30 characters — the bold headline on the tab.','pubexa'); ?></p>
				</td>
			</tr>
			<tr class="pubexa-row-text">
				<th style="vertical-align:top;padding-top:10px;"><?php esc_html_e('Description','pubexa'); ?></th>
				<td>
					<textarea id="la_text" name="ad_text" class="large-text" rows="3" style="max-width:440px;"
						maxlength="160" placeholder="<?php esc_attr_e('Up to 160 characters','pubexa'); ?>"
						oninput="document.getElementById('la_d1c').textContent=this.value.length;pubexaTabPreview();"><?php echo esc_textarea($edit_ad['ad_text'] ?? ''); ?></textarea>
					<span style="font-size:12px;color:#888;margin-right:4px;"><span id="la_d1c"><?php echo (int) mb_strlen($edit_ad['ad_text'] ?? ''); ?></span>/160</span>
					<p class="description"><?php esc_html_e('Up to 160 characters (Google\'s description length). It wraps onto a second line on the tab; the preview below shows where it breaks.','pubexa'); ?></p>
				</td>
			</tr>
			<tr class="pubexa-row-text">
				<th style="vertical-align:top;padding-top:10px;"><?php esc_html_e('Tab preview','pubexa'); ?></th>
				<td>
					<div style="width:360px;max-width:100%;border:1px solid rgba(0,0,0,.12);border-radius:0 0 16px 16px;padding:12px 16px;box-shadow:0 4px 16px rgba(0,0,0,.08),0 1px 3px rgba(0,0,0,.05);background:#fff;box-sizing:border-box;">
						<div id="la_pv_title" style="font-family:-apple-system,Arial,sans-serif;font-size:22px;font-weight:700;color:#111;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;line-height:1.2;"></div>
						<div id="la_pv_desc" style="font-family:-apple-system,Arial,sans-serif;font-size:16px;color:rgba(0,0,0,.72);white-space:normal;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;line-height:1.3;margin-top:3px;"></div>
					</div>
					<p class="description"><?php esc_html_e('How the text appears on a phone tab. Anything past two lines is trimmed there; a card shows it in full.','pubexa'); ?></p>
				</td>
			</tr>
			<tr>
				<th><label for="la_url"><?php esc_html_e('Destination URL','pubexa'); ?></label></th>
				<td><input type="url" id="la_url" name="url" class="regular-text" dir="ltr"
					value="<?php echo esc_attr($edit_ad['url'] ?? ''); ?>" required
					placeholder="https://example.com" /></td>
			</tr>
			<tr>
				<th><?php esc_html_e('Options','pubexa'); ?></th>
				<td>
					<label style="display:inline-block;white-space:nowrap;margin:0 16px 6px 0;">
						<input type="checkbox" name="new_tab" value="1" <?php checked(!$edit_ad || $edit_ad['new_tab']); ?> />
						<?php esc_html_e('Open in new tab','pubexa'); ?>
					</label>
					<label style="display:inline-block;white-space:nowrap;margin:0 0 6px 0;">
						<input type="checkbox" name="nofollow" value="1" <?php checked(!$edit_ad || $edit_ad['nofollow']); ?> />
						<?php esc_html_e('Add rel="nofollow sponsored"','pubexa'); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th><?php esc_html_e('Status','pubexa'); ?></th>
				<td>
					<select name="status">
						<option value="active" <?php selected($edit_ad['status'] ?? 'active','active'); ?>><?php esc_html_e('Active','pubexa'); ?></option>
						<option value="paused" <?php selected($edit_ad['status'] ?? '','paused'); ?>><?php esc_html_e('Paused','pubexa'); ?></option>
					</select>
				</td>
			</tr>
		</table>

		<p>
			<button type="submit" name="pubexa_local_save" class="button button-primary">
				<?php echo $edit_ad ? esc_html__('Update Ad','pubexa') : esc_html__('Create Ad','pubexa'); ?>
			</button>
			<?php if ($edit_ad): ?>
			<a href="<?php echo esc_url(admin_url('admin.php?page=pubexa-my-ads').'#pubexa-banners'); ?>" class="button" style="margin-right:8px;"><?php esc_html_e('Cancel','pubexa'); ?></a>
			<?php endif; ?>
		</p>
	</form>

	</div>
	<div class="pubexa-split-list">
	<h2 style="margin-top:0;"><?php esc_html_e('Your tab banners','pubexa'); ?></h2>
	<?php if ( empty($ads) ) : ?>
		<p style="color:#888;"><?php esc_html_e('No local ads yet. Create your first ad above.','pubexa'); ?></p>
	<?php else : ?>
	<form method="post" id="lb_bulk_form" action="<?php echo esc_url(admin_url('admin.php?page=pubexa-my-ads').'#pubexa-banners'); ?>">
	<?php wp_nonce_field('pubexa_local_ads'); ?>
	<div style="display:flex;align-items:center;gap:10px;margin-bottom:12px;flex-wrap:wrap;">
		<select name="bulk_action">
			<option value=""><?php esc_html_e('Bulk actions','pubexa'); ?></option>
			<option value="active"><?php esc_html_e('Set active','pubexa'); ?></option>
			<option value="paused"><?php esc_html_e('Pause','pubexa'); ?></option>
			<option value="delete"><?php esc_html_e('Delete','pubexa'); ?></option>
		</select>
		<button type="submit" name="pubexa_banners_bulk" value="1" class="button" onclick="return pubexaBulkConfirmLB(this.form);"><?php esc_html_e('Apply','pubexa'); ?></button>
	</div>
	<table class="wp-list-table widefat fixed striped" style="max-width:900px;">
		<thead>
			<tr>
				<th style="width:28px;"><input type="checkbox" id="lb_select_all" /></th>
				<th style="width:30px;">#</th>
				<th><?php esc_html_e('Title','pubexa'); ?></th>
				<th><?php esc_html_e('Text','pubexa'); ?></th>
				<th style="width:80px;"><?php esc_html_e('Status','pubexa'); ?></th>
				<th style="width:100px;"><?php esc_html_e('Impressions','pubexa'); ?></th>
				<th style="width:80px;"><?php esc_html_e('Clicks','pubexa'); ?></th>
				<th style="width:120px;"><?php esc_html_e('Actions','pubexa'); ?></th>
			</tr>
		</thead>
		<tbody id="pubexa-ads-tbody">
		<?php foreach ($ads as $ad):
			$stats_table = pubexa_stats_table();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- per-ad impression count for the admin list, read from the plugin's own stats table.
			$imps   = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE ad_id=%d AND event='impression'", $stats_table, $ad['id']));
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- per-ad click count for the admin list, read from the plugin's own stats table.
			$clicks = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE ad_id=%d AND event='click'",      $stats_table, $ad['id']));
			$edit_url   = admin_url('admin.php?page=pubexa-my-ads&edit_ad='.$ad['id'].'#pubexa-banners');
			$delete_url = wp_nonce_url(admin_url('admin.php?page=pubexa-my-ads&delete_ad='.$ad['id'].'#pubexa-banners'), 'pubexa_delete_'.$ad['id']);
		?>
		<tr data-id="<?php echo (int)$ad['id']; ?>" style="cursor:move;">
			<td><input type="checkbox" class="lb_bulk_cb" name="bulk_ids[]" value="<?php echo (int)$ad['id']; ?>" /></td>
			<td><span class="pubexa-grip" title="<?php esc_attr_e('Drag to reorder','pubexa'); ?>" style="color:#bbb;margin-right:6px;">&#9776;</span><?php echo esc_html($ad['id']); ?></td>
			<td><strong><?php echo esc_html($ad['title']); ?></strong><br><small style="color:#888;direction:ltr;"><?php echo esc_html(pubexa_trunc($ad['url'],40)); ?></small></td>
			<td><?php if(($ad['ad_type']??'text')==='image' && !empty($ad['image_url'])){ echo '<img src="'.esc_url($ad['image_url']).'" style="max-height:34px;width:auto;border:1px solid #eee;border-radius:4px;vertical-align:middle;"/>'; } else { echo '<div style="max-width:260px;font-size:12px;color:#444;line-height:1.3;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;">'.esc_html($ad['ad_text']).'</div>'; } ?></td>
			<td>
				<span style="display:inline-block;padding:2px 8px;border-radius:10px;font-size:11px;
					<?php echo $ad['status']==='active' ? 'background:#e7f3e7;color:#3a7a3a;' : 'background:#f3f3f3;color:#888;'; ?>">
					<?php echo esc_html(ucfirst($ad['status'])); ?>
				</span>
			</td>
			<td style="text-align:center;"><?php echo number_format($imps); ?></td>
			<td style="text-align:center;">
				<?php echo number_format($clicks); ?>
				<?php if ($imps>0): ?>
				<small style="color:#888;display:block;"><?php echo esc_html( round($clicks/$imps*100,1) ); ?>% CTR</small>
				<?php endif; ?>
			</td>
			<td>
				<a href="<?php echo esc_url($edit_url); ?>" class="button button-small"><?php esc_html_e('Edit','pubexa'); ?></a>
				<a href="<?php echo esc_url($delete_url); ?>" class="button button-small"
					onclick="return confirm('<?php esc_attr_e('Delete this ad?','pubexa'); ?>')"
					style="color:#a00;border-color:#a00;"><?php esc_html_e('Delete','pubexa'); ?></a>
			</td>
		</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	</form>
	<?php endif; ?>
	</div>
	</div>
	<?php
}

function pubexa_trunc($str,$len){ return mb_strlen($str)>$len ? mb_substr($str,0,$len).'…' : $str; }

/* ==========================================================================
   ADMIN — ANALYTICS PAGE
   ========================================================================== */

function pubexa_local_analytics_page() {
	if ( ! current_user_can('manage_options') ) wp_die();
	global $wpdb;

	// מצא את הטבלה הנכונה
	$ts = pubexa_stats_table();
	$ta = pubexa_ads_table();

	// חודש נבחר
	$current_ym  = gmdate('Y-m');
	$selected_ym = sanitize_text_field( wp_unslash( $_GET['ym'] ?? $current_ym ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request used only for display routing

	// רשימת חודשים עם נתונים
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- month list for the reports screen, from the plugin's own stats table. Figures must be current whenever the screen is opened.
	$months = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT `ym` FROM %i WHERE `ym` != '' ORDER BY `ym` DESC LIMIT 13", $ts ) );

	// סיכומים לחודש הנבחר
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- monthly impression total for the reports screen, from the plugin's own stats table.
	$total_imps   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE `ym`=%s AND `event`='impression'", $ts, $selected_ym ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- monthly click total for the reports screen, from the plugin's own stats table.
	$total_clicks = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE `ym`=%s AND `event`='click'", $ts, $selected_ym ) );
	$total_ctr    = $total_imps > 0 ? round( $total_clicks / $total_imps * 100, 1 ) : 0;

	// נתונים לפי מודעה
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- per-ad breakdown for the reports screen, from the plugin's own stats table.
	$ads = $wpdb->get_results( $wpdb->prepare(
	"
		SELECT a.id, a.title, a.status, a.kind,
			SUM(CASE WHEN s.`event`='impression' THEN 1 ELSE 0 END) AS imps,
			SUM(CASE WHEN s.`event`='click'      THEN 1 ELSE 0 END) AS clicks,
			SUM(CASE WHEN s.`event`='dismiss'    THEN 1 ELSE 0 END) AS dismisses
		FROM %i a
		LEFT JOIN %i s ON a.id = s.ad_id AND s.`ym` = %s
		GROUP BY a.id
		ORDER BY (a.kind='card') DESC, imps DESC
	", $ta, $ts, $selected_ym ), ARRAY_A );

	// מדינות
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- per-country breakdown for the reports screen, from the plugin's own stats table.
	$countries = $wpdb->get_results( $wpdb->prepare( "
		SELECT `country`, COUNT(*) AS cnt
		FROM %i
		WHERE `event`='impression' AND `country` != '' AND `ym`=%s
		GROUP BY `country` ORDER BY cnt DESC LIMIT 15
	", $ts, $selected_ym ), ARRAY_A );

	// עמודים
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- per-page breakdown for the reports screen, from the plugin's own stats table.
	$pages = $wpdb->get_results( $wpdb->prepare( "
		SELECT `page_url`, COUNT(*) AS cnt
		FROM %i
		WHERE `event`='impression' AND `page_url` != '' AND `ym`=%s
		GROUP BY `page_url` ORDER BY cnt DESC LIMIT 10
	", $ts, $selected_ym ), ARRAY_A );

	?>
	<h2 style="margin-top:0;"><?php esc_html_e('How your own ads are doing','pubexa'); ?></h2>

	<!-- dropdown חודש -->
	<div style="display:flex;align-items:center;gap:12px;margin-bottom:24px;">
		<label style="font-size:13px;font-weight:600;color:#333;"><?php esc_html_e('Month:','pubexa'); ?></label>
		<select onchange="location.href=this.value" style="padding:7px 12px;border:1px solid #ddd;border-radius:6px;font-size:13px;min-width:160px;">
		<?php for ( $i = 0; $i < 13; $i++ ) :
			$ym    = gmdate( 'Y-m', strtotime( "-{$i} months" ) );
			$label = gmdate( 'F Y', strtotime( "-{$i} months" ) );
			$url   = admin_url( 'admin.php?page=pubexa-reports&ym=' . urlencode($ym) );
			$dot   = in_array( $ym, $months ?: [], true ) ? ' ●' : ' (no data)';
		?>
		<option value="<?php echo esc_url($url); ?>" <?php selected( $selected_ym, $ym ); ?>>
			<?php echo esc_html( $label . $dot ); ?>
		</option>
		<?php endfor; ?>
		</select>
	</div>

	<!-- כרטיסי סיכום -->
	<div style="display:flex;gap:16px;flex-wrap:wrap;margin-bottom:28px;">
		<?php foreach ([
			[ __('Total Impressions','pubexa'), number_format($total_imps),  '#e8f4fd' ],
			[ __('Total Clicks','pubexa'),      number_format($total_clicks), '#e8fde8' ],
			[ __('Overall CTR','pubexa'),        $total_ctr . '%',            '#fdf5e8' ],
		] as $card ) : ?>
		<div style="background:<?php echo esc_attr($card[2]); ?>;border:1px solid rgba(0,0,0,.08);border-radius:10px;padding:16px 24px;min-width:160px;">
			<div style="font-size:11px;color:#888;text-transform:uppercase;letter-spacing:.5px;"><?php echo esc_html($card[0]); ?></div>
			<div style="font-size:28px;font-weight:700;color:#1e1e1e;margin-top:4px;"><?php echo esc_html($card[1]); ?></div>
		</div>
		<?php endforeach; ?>
	</div>

	<!-- טבלה לפי מודעה -->
	<h3><?php esc_html_e('Performance by Ad','pubexa'); ?></h3>
	<?php if ( empty($ads) ) : ?>
		<p style="color:#888;"><?php esc_html_e('No analytics data yet.','pubexa'); ?></p>
	<?php else : ?>
	<table class="wp-list-table widefat fixed striped" style="max-width:820px;margin-bottom:30px;">
		<thead><tr>
			<th><?php esc_html_e('Ad','pubexa'); ?></th>
			<th style="width:110px;"><?php esc_html_e('Type','pubexa'); ?></th>
			<th style="width:110px;text-align:center;"><?php esc_html_e('Impressions','pubexa'); ?></th>
			<th style="width:90px;text-align:center;"><?php esc_html_e('Clicks','pubexa'); ?></th>
			<th style="width:80px;text-align:center;"><?php esc_html_e('CTR','pubexa'); ?></th>
			<th style="width:90px;text-align:center;"><?php esc_html_e('Dismisses','pubexa'); ?></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $ads as $ad ) :
			$ctr = $ad['imps'] > 0 ? round( $ad['clicks'] / $ad['imps'] * 100, 1 ) : 0;
		?>
		<tr>
			<td><strong><?php echo esc_html($ad['title']); ?></strong>
				<span style="font-size:11px;color:<?php echo $ad['status']==='active' ? '#3a7a3a' : '#aaa'; ?>;">(<?php echo esc_html($ad['status']); ?>)</span>
			</td>
			<td><?php $isc = (($ad['kind'] ?? 'banner') === 'card');
				echo '<span style="display:inline-block;padding:2px 9px;border-radius:10px;font-size:11px;font-weight:600;'
				   . ($isc ? 'background:#e8f0ff;color:#2451b3;' : 'background:#f1eef7;color:#6b5ca5;')
				   . '">' . ($isc ? esc_html__('Card','pubexa') : esc_html__('Mobile banner','pubexa')) . '</span>'; ?></td>
			<td style="text-align:center;"><?php echo number_format($ad['imps']); ?></td>
			<td style="text-align:center;"><?php echo number_format($ad['clicks']); ?></td>
			<td style="text-align:center;font-weight:600;color:<?php echo esc_attr($ctr>2?'#2a7a2a':($ctr>0?'#555':'#aaa')); ?>;"><?php echo esc_html( $ctr ); ?>%</td>
			<td style="text-align:center;"><?php echo esc_html( number_format($ad['dismisses']) ); ?></td>
		</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php endif; ?>

	<!-- מדינות -->
	<h3><?php esc_html_e('Top Countries (impressions)','pubexa'); ?></h3>
	<?php if ( empty($countries) ) : ?>
		<p style="color:#888;"><?php esc_html_e('No geographic data yet.','pubexa'); ?></p>
	<?php else :
		$max_c = (int) $countries[0]['cnt']; ?>
		<table class="wp-list-table widefat fixed striped" style="max-width:500px;margin-bottom:30px;">
			<thead><tr>
				<th><?php esc_html_e('Country','pubexa'); ?></th>
				<th style="width:120px;"><?php esc_html_e('Impressions','pubexa'); ?></th>
				<th style="width:120px;"><?php esc_html_e('Share','pubexa'); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $countries as $gc ) :
				$pct = $max_c > 0 ? round($gc['cnt']/$max_c*100) : 0; ?>
			<tr>
				<td><strong><?php echo esc_html($gc['country']); ?></strong></td>
				<td><?php echo number_format($gc['cnt']); ?></td>
				<td><div style="background:#e8f4fd;border-radius:4px;height:12px;width:<?php echo esc_attr($pct); ?>%;min-width:4px;"></div></td>
			</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>

	<!-- עמודים -->
	<h3><?php esc_html_e('Top Pages','pubexa'); ?></h3>
	<?php if ( empty($pages) ) : ?>
		<p style="color:#888;"><?php esc_html_e('No page data yet.','pubexa'); ?></p>
	<?php else : ?>
		<table class="wp-list-table widefat fixed striped" style="max-width:700px;">
			<thead><tr>
				<th><?php esc_html_e('Page','pubexa'); ?></th>
				<th style="width:100px;"><?php esc_html_e('Impressions','pubexa'); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $pages as $pg ) : ?>
			<tr>
				<td style="direction:ltr;text-align:left;"><?php echo esc_html( mb_substr($pg['page_url'],0,70) . (mb_strlen($pg['page_url'])>70?'…':'') ); ?></td>
				<td><?php echo number_format($pg['cnt']); ?></td>
			</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
	<?php
}


/* ==========================================================================
   ADMIN — CARDS PAGE
   The publisher's own post-style cards (image + title + text + link).
   Stored in the same table with kind='card', ad_type='image'. Shown in the
   post row and the sidebar column, blended with PubExa network ads.
   ========================================================================== */
function pubexa_cards_page() {
	if ( ! current_user_can('manage_options') ) wp_die();
	wp_enqueue_media();
	global $wpdb;
	$table = pubexa_ads_table();
	$stats = $wpdb->prefix . 'pubexa_local_stats';
	$msg   = '';

	// Save / edit
	if ( isset($_POST['pubexa_card_save']) && check_admin_referer('pubexa_cards') ) {
		$id   = absint($_POST['card_id'] ?? 0);
		$data = [
			'title'     => mb_substr(sanitize_text_field(wp_unslash($_POST['title'] ?? '')), 0, 90),
			'ad_text'   => mb_substr(sanitize_text_field(wp_unslash($_POST['ad_text'] ?? '')), 0, 160),
			'ad_type'   => 'image',
			'kind'      => 'card',
			'image_url' => esc_url_raw(wp_unslash($_POST['image_url'] ?? '')),
			'url'       => esc_url_raw(wp_unslash($_POST['url'] ?? '')),
			'new_tab'   => isset($_POST['new_tab']) ? 1 : 0,
			'nofollow'  => isset($_POST['nofollow']) ? 1 : 0,
			'status'    => ( sanitize_key( wp_unslash( $_POST['status'] ?? 'active' ) ) === 'paused' ) ? 'paused' : 'active',
		];
		$fmt = ['%s','%s','%s','%s','%s','%s','%d','%d','%s'];
		if ( $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- admin saves a card in the plugin's own table; the display caches are flushed at the end of this block.
			$wpdb->update($table, $data, ['id'=>$id], $fmt, ['%d']);
			$msg = '<div class="notice notice-success is-dismissible"><p>'.esc_html__('Card updated.','pubexa').'</p></div>';
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- next sort position, read while an admin creates a card. It must see the live maximum.
			$data['sort_order'] = (int)$wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(MAX(sort_order),0)+1 FROM %i", $table ) );
			$fmt2 = $fmt; $fmt2[] = '%d';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- admin creates a card in the plugin's own table; the display caches are flushed at the end of this block.
			$wpdb->insert($table, $data, $fmt2);
			$msg = '<div class="notice notice-success is-dismissible"><p>'.esc_html__('Card created.','pubexa').'</p></div>';
		}
		pubexa_local_ads_cache_flush();
	}

	// Delete
	if ( isset($_GET['delete_card']) && check_admin_referer('pubexa_delcard_' . absint($_GET['delete_card'])) ) {
		$cid  = absint($_GET['delete_card']);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- reads the image path of the card being deleted, so the file can be removed with it.
		$cimg = $wpdb->get_var($wpdb->prepare("SELECT image_url FROM %i WHERE id=%d AND kind='card'", $table, $cid));
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- admin deletes a card from the plugin's own table; the display caches are flushed just below.
		$wpdb->delete($table, ['id'=>$cid, 'kind'=>'card'], ['%d','%s']);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- removes that card's rows from the plugin's own stats table.
		$wpdb->delete($stats, ['ad_id'=>$cid], ['%d']);
		pubexa_delete_owned_image($cimg);
		pubexa_local_ads_cache_flush();
		$msg = '<div class="notice notice-warning is-dismissible"><p>'.esc_html__('Card deleted.','pubexa').'</p></div>';
	}

	// Bulk actions (activate / pause / delete selected cards)
	if ( isset($_POST['pubexa_cards_bulk']) && check_admin_referer('pubexa_cards') ) {
		$act = sanitize_key($_POST['bulk_action'] ?? '');
		if ( in_array($act, ['delete','active','paused'], true) ) {
			$n = pubexa_cards_bulk_apply(array_map('absint',(array)wp_unslash($_POST['bulk_ids'] ?? [])), $act, 'card');
			$done = ['delete'=>__('deleted','pubexa'), 'active'=>__('set to active','pubexa'), 'paused'=>__('paused','pubexa')];
			$msg = '<div class="notice notice-success is-dismissible"><p>'.sprintf( /* translators: 1: number of cards, 2: action performed (deleted, set to active, or paused) */ esc_html__('%1$d card(s) %2$s.','pubexa'), (int)$n, esc_html($done[$act]) ).'</p></div>';
		}
	}

	// Edit target
	$edit = null;
	if ( isset($_GET['edit_card']) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- loads one card into the edit form. It must show the row as just saved, so it is deliberately uncached.
		$edit = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d AND kind='card'", $table, absint($_GET['edit_card'])), ARRAY_A);
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the admin card list from the plugin's own table. It must reflect a save or delete made a moment earlier.
	$cards = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE kind='card' ORDER BY sort_order ASC, id ASC", $table ), ARRAY_A );

	echo wp_kses_post($msg);

	?>
	<hr style="margin:34px 0 26px;border:0;border-top:1px solid #dcdcde;">
	<div class="pubexa-split" id="pubexa-cards">
	<div class="pubexa-split-form">
	<h2 style="margin-top:0;"><?php echo $edit ? esc_html__('Edit card','pubexa') : esc_html__('Add a card','pubexa'); ?></h2>
	<p class="description" style="max-width:660px;margin-bottom:14px;"><?php esc_html_e('These are your own cards. They appear inside the post row and the sidebar column, blended with PubExa network ads. Each card is an image with a title, a short line of text and a link — perfect for promoting your own articles or your affiliate links.','pubexa'); ?></p>

	<div class="pubexa-promote-box" style="background:#fff;border:1px solid #ddd;padding:20px;border-radius:8px;max-width:660px;margin-bottom:18px;">
		<div style="font-weight:600;font-size:14px;margin-bottom:6px;"><?php esc_html_e('Promote an article','pubexa'); ?></div>
		<div style="font-size:12px;color:#555;margin-bottom:8px;"><?php esc_html_e('Paste a link to an article and we will pull its image, title and summary into the card form below — then review and save. Images already on your own site are referenced directly; images from another site are saved to your Media Library.','pubexa'); ?></div>
		<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
			<input type="url" id="pc_fetch_url" class="regular-text" dir="ltr" placeholder="https://yoursite.com/your-article" style="max-width:420px;flex:1;" />
			<button type="button" class="button" id="pc_fetch_btn"><?php esc_html_e('Fetch details','pubexa'); ?></button>
			<span id="pc_fetch_status" style="font-size:12px;color:#666;"></span>
		</div>
	</div>

	<form method="post" action="<?php echo esc_url(admin_url('admin.php?page=pubexa-my-ads').'#pubexa-cards'); ?>" style="background:#fff;border:1px solid #ddd;padding:20px;border-radius:8px;max-width:660px;margin-bottom:30px;">
		<?php wp_nonce_field('pubexa_cards'); ?>
		<input type="hidden" name="card_id" value="<?php echo $edit ? esc_attr($edit['id']) : 0; ?>" />
		<table class="form-table" role="presentation">
			<tr>
				<th><label for="pc_image"><?php esc_html_e('Card image','pubexa'); ?></label></th>
				<td>
					<input type="url" id="pc_image" name="image_url" class="regular-text" dir="ltr" value="<?php echo esc_attr($edit['image_url'] ?? ''); ?>" placeholder="https://... .jpg" style="max-width:440px;" oninput="pubexaCardPreview()" />
					<button type="button" class="button" id="pc_image_btn"><?php esc_html_e('Choose / Upload','pubexa'); ?></button>
					<p class="description"><?php esc_html_e('A wide image works best, 16:9 (e.g. 640x360). JPG, PNG or WEBP.','pubexa'); ?></p>
				</td>
			</tr>
			<tr>
				<th><label for="pc_title"><?php esc_html_e('Title','pubexa'); ?></label></th>
				<td><input type="text" id="pc_title" name="title" class="regular-text" maxlength="90" required oninput="pubexaCardPreview()" value="<?php echo esc_attr($edit['title'] ?? ''); ?>" />
					<p class="description"><?php esc_html_e('The headline on the card (up to 90 characters).','pubexa'); ?></p></td>
			</tr>
			<tr>
				<th><label for="pc_text"><?php esc_html_e('Text','pubexa'); ?></label></th>
				<td><textarea id="pc_text" name="ad_text" class="large-text" rows="3" style="max-width:440px;" maxlength="160" oninput="document.getElementById('pc_text_c').textContent=this.value.length;pubexaCardPreview()"><?php echo esc_textarea($edit['ad_text'] ?? ''); ?></textarea>
					<span style="font-size:12px;color:#888;margin-left:6px;vertical-align:top;"><span id="pc_text_c"><?php echo (int) mb_strlen($edit['ad_text'] ?? ''); ?></span>/160</span>
					<p class="description"><?php esc_html_e('A line under the title (optional, up to 160 characters — it wraps on the card).','pubexa'); ?></p></td>
			</tr>
			<tr>
				<th style="vertical-align:top;padding-top:10px;"><?php esc_html_e('Card preview','pubexa'); ?></th>
				<td>
					<div style="width:260px;border:1px solid #e2e4e7;border-radius:12px;overflow:hidden;background:#fff;">
						<div style="aspect-ratio:16/9;background:#f1f1f1;"><img id="pc_pv_img" alt="" style="width:100%;height:100%;object-fit:cover;display:none;" /></div>
						<div style="padding:12px 14px;">
							<div id="pc_pv_title" style="font-weight:600;font-size:16px;line-height:1.3;color:#111;"></div>
							<div id="pc_pv_text" style="font-size:13px;color:rgba(0,0,0,.72);line-height:1.45;margin-top:6px;"></div>
						</div>
					</div>
					<p class="description"><?php esc_html_e('How the card appears in the post row and sidebar column. The text wraps as shown.','pubexa'); ?></p>
				</td>
			</tr>
			<tr>
				<th><label for="pc_url"><?php esc_html_e('Link','pubexa'); ?></label></th>
				<td><input type="url" id="pc_url" name="url" class="regular-text" dir="ltr" required value="<?php echo esc_attr($edit['url'] ?? ''); ?>" placeholder="https://example.com/your-article" /></td>
			</tr>
			<tr>
				<th><?php esc_html_e('Options','pubexa'); ?></th>
				<td>
					<label style="display:inline-block;white-space:nowrap;margin:0 16px 6px 0;"><input type="checkbox" name="new_tab" value="1" <?php checked(!$edit || $edit['new_tab']); ?> /> <?php esc_html_e('Open in new tab','pubexa'); ?></label>
					<label style="display:inline-block;white-space:nowrap;margin:0 0 6px 0;"><input type="checkbox" name="nofollow" value="1" <?php checked($edit && !empty($edit['nofollow'])); ?> /> <?php esc_html_e('Add rel="nofollow sponsored"','pubexa'); ?></label>
				</td>
			</tr>
			<tr>
				<th><?php esc_html_e('Status','pubexa'); ?></th>
				<td><select name="status">
					<option value="active" <?php selected($edit['status'] ?? 'active','active'); ?>><?php esc_html_e('Active','pubexa'); ?></option>
					<option value="paused" <?php selected($edit['status'] ?? '','paused'); ?>><?php esc_html_e('Paused','pubexa'); ?></option>
				</select></td>
			</tr>
		</table>
		<p>
			<button type="submit" name="pubexa_card_save" value="1" class="button button-primary"><?php echo $edit ? esc_html__('Save card','pubexa') : esc_html__('Add card','pubexa'); ?></button>
			<?php if($edit): ?><a href="<?php echo esc_url(admin_url('admin.php?page=pubexa-my-ads').'#pubexa-cards'); ?>" class="button"><?php esc_html_e('Cancel','pubexa'); ?></a><?php endif; ?>
		</p>
	</form>

	</div>
	<div class="pubexa-split-list">
	<h2 style="margin-top:0;"><?php esc_html_e('Your cards','pubexa'); ?></h2>
	<?php if ( empty($cards) ): ?>
		<p class="description"><?php esc_html_e('No cards yet. Add one above and it will start appearing in your post row and sidebar column.','pubexa'); ?></p>
	<?php else: ?>
		<form method="post" id="pc_bulk_form" action="<?php echo esc_url(admin_url('admin.php?page=pubexa-my-ads').'#pubexa-cards'); ?>">
		<?php wp_nonce_field('pubexa_cards'); ?>
		<div style="display:flex;align-items:center;gap:10px;margin-bottom:14px;flex-wrap:wrap;">
			<label style="font-size:13px;"><input type="checkbox" id="pc_select_all" /> <?php esc_html_e('Select all','pubexa'); ?></label>
			<select name="bulk_action">
				<option value=""><?php esc_html_e('Bulk actions','pubexa'); ?></option>
				<option value="active"><?php esc_html_e('Set active','pubexa'); ?></option>
				<option value="paused"><?php esc_html_e('Pause','pubexa'); ?></option>
				<option value="delete"><?php esc_html_e('Delete','pubexa'); ?></option>
			</select>
			<button type="submit" name="pubexa_cards_bulk" value="1" class="button" onclick="return pubexaBulkConfirm(this.form,'<?php echo esc_js(__('card','pubexa')); ?>');"><?php esc_html_e('Apply','pubexa'); ?></button>
		</div>
		<div style="display:flex;flex-wrap:wrap;gap:16px;align-items:flex-start;">
		<?php foreach ($cards as $c):
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- per-card impression count for the admin list, read from the plugin's own stats table.
			$imps   = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE ad_id=%d AND event='impression'", $stats, $c['id']));
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- per-card click count for the admin list, read from the plugin's own stats table.
			$clicks = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE ad_id=%d AND event='click'", $stats, $c['id']));
			$del    = wp_nonce_url(admin_url('admin.php?page=pubexa-my-ads&delete_card='.$c['id'].'#pubexa-cards'), 'pubexa_delcard_'.$c['id']);
			$edt    = admin_url('admin.php?page=pubexa-my-ads&edit_card='.$c['id'].'#pubexa-cards');
			$paused = ($c['status'] === 'paused');
		?>
			<div style="width:260px;border:1px solid #e2e4e7;border-radius:12px;overflow:hidden;background:#fff;<?php echo $paused?'opacity:.6;':''; ?>">
				<label style="display:block;padding:8px 12px;border-bottom:1px solid #eef0f2;font-size:12px;color:#555;background:#fafbfc;"><input type="checkbox" class="pc_bulk_cb" name="bulk_ids[]" value="<?php echo (int)$c['id']; ?>" /> <?php esc_html_e('Select','pubexa'); ?></label>
				<div style="aspect-ratio:16/9;background:#f1f1f1;">
					<?php if(!empty($c['image_url'])): ?><img src="<?php echo esc_url($c['image_url']); ?>" style="width:100%;height:100%;object-fit:cover;display:block;" /><?php endif; ?>
				</div>
				<div style="padding:12px 14px;">
					<div style="font-weight:600;font-size:14px;line-height:1.3;"><?php echo esc_html($c['title']); ?></div>
					<?php if(!empty($c['ad_text'])): ?><div style="font-size:12px;color:#666;margin-top:4px;"><?php echo esc_html($c['ad_text']); ?></div><?php endif; ?>
					<div style="font-size:11px;color:#999;margin-top:8px;direction:ltr;"><?php echo esc_html(wp_parse_url($c['url'], PHP_URL_HOST) ?: $c['url']); ?></div>
					<div style="font-size:12px;color:#444;margin-top:10px;"><?php echo esc_html( number_format_i18n($imps) ); ?> <?php esc_html_e('views','pubexa'); ?> &middot; <?php echo esc_html( number_format_i18n($clicks) ); ?> <?php esc_html_e('clicks','pubexa'); ?><?php echo $paused?' &middot; '.esc_html__('paused','pubexa'):''; ?></div>
					<div style="margin-top:10px;">
						<a href="<?php echo esc_url($edt); ?>" class="button button-small"><?php esc_html_e('Edit','pubexa'); ?></a>
						<a href="<?php echo esc_url($del); ?>" class="button button-small" onclick="return confirm('<?php echo esc_js(__('Delete this card?','pubexa')); ?>');" style="color:#b32d2e;"><?php esc_html_e('Delete','pubexa'); ?></a>
					</div>
				</div>
			</div>
		<?php endforeach; ?>
		</div>
		</form>
	<?php endif; ?>
	</div>
	</div>
	<?php
}

/* ==========================================================================
   CARDS — "promote an article": fetch a URL server-side, read its og: tags,
   self-host the image, and return values to pre-fill the card form.
   ========================================================================== */
function pubexa_og_meta($html, $prop) {
	$q = '["\']';
	$p = preg_quote($prop, '#');
	if ( preg_match('#<meta[^>]+(?:property|name)=' . $q . $p . $q . '[^>]+content=' . $q . '([^"\']*)' . $q . '#i', $html, $m) ) return $m[1];
	if ( preg_match('#<meta[^>]+content=' . $q . '([^"\']*)' . $q . '[^>]+(?:property|name)=' . $q . $p . $q . '#i', $html, $m) ) return $m[1];
	return '';
}

add_action('wp_ajax_pubexa_card_fetch_og', 'pubexa_card_fetch_og');
function pubexa_card_fetch_og() {
	if ( ! current_user_can('manage_options') ) wp_send_json_error( ['message' => __('Not allowed.','pubexa')], 403 );
	check_ajax_referer('pubexa_cards_og', 'nonce');

	$url = esc_url_raw( wp_unslash($_POST['url'] ?? '') );
	if ( ! $url || ! preg_match('#^https?://#i', $url) ) {
		wp_send_json_error( ['message' => __('Please paste a valid http(s) link.','pubexa')] );
	}

	$res = wp_safe_remote_get( $url, [
		'timeout'     => 10,
		'redirection' => 3,
		'user-agent'  => 'PubExa/1.0 (article preview)',
	] );
	if ( is_wp_error($res) ) wp_send_json_error( ['message' => $res->get_error_message()] );
	$code = (int) wp_remote_retrieve_response_code($res);
	if ( $code < 200 || $code >= 400 ) wp_send_json_error( ['message' => sprintf( /* translators: %d: HTTP status code returned by the page */ __('The page returned HTTP %d.','pubexa'), $code)] );
	$html = (string) wp_remote_retrieve_body($res);
	if ( $html === '' ) wp_send_json_error( ['message' => __('The page returned no content.','pubexa')] );
	$html = substr($html, 0, 400000);

	$title = pubexa_og_meta($html, 'og:title');
	$desc  = pubexa_og_meta($html, 'og:description');
	$image = pubexa_og_meta($html, 'og:image');

	if ( $title === '' && preg_match('#<title[^>]*>(.*?)</title>#is', $html, $m) ) {
		$title = trim( wp_strip_all_tags($m[1]) );
	}
	if ( $desc === '' && preg_match('#<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']*)["\']#i', $html, $m) ) {
		$desc = $m[1];
	}

	$title = html_entity_decode($title, ENT_QUOTES);
	$desc  = html_entity_decode($desc,  ENT_QUOTES);
	$image = html_entity_decode($image, ENT_QUOTES);

	// resolve a relative og:image against the page origin
	if ( $image !== '' && ! preg_match('#^https?://#i', $image) ) {
		$pp   = wp_parse_url($url);
		$base = ($pp['scheme'] ?? 'https') . '://' . ($pp['host'] ?? '');
		$image = ( strpos($image, '/') === 0 ) ? $base . $image : $base . '/' . ltrim($image, '/');
	}

	// Only self-host the image if it lives on ANOTHER site. If it is already on
	// this site (e.g. promoting your own article), reference it directly.
	$local_image = '';
	if ( $image !== '' ) {
		$site_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$img_host  = strtolower( (string) wp_parse_url( $image, PHP_URL_HOST ) );
		$is_external = ( $img_host !== '' && $site_host !== '' && $img_host !== $site_host );
		if ( $is_external ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			$att_id = media_sideload_image( $image, 0, ($title !== '' ? $title : 'PubExa card image'), 'id' );
			if ( ! is_wp_error($att_id) && $att_id ) {
				// Mark this attachment as a PubExa-created copy of an external image,
				// so deleting the card may also remove it (internal/own images are never tagged).
				update_post_meta( (int) $att_id, '_pubexa_card_image', 1 );
				$local_image = (string) wp_get_attachment_url( (int) $att_id );
			}
		}
	}

	wp_send_json_success( [
		'title'       => mb_substr( sanitize_text_field($title), 0, 90 ),
		'description' => mb_substr( sanitize_text_field($desc),  0, 160 ),
		'image_url'   => $local_image !== '' ? $local_image : ( $image !== '' ? esc_url_raw($image) : '' ),
		'url'         => $url,
		'self_hosted' => ( $local_image !== '' ),
	] );
}
