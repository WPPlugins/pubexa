<?php
/**
 * PubExa — Transfer (export / import a site's setup)
 *
 * Lets a publisher copy an existing site's PubExa configuration and Local Ads
 * onto another WordPress site, without the two sites talking to each other:
 * one site writes a .json file, the other reads it.
 *
 * Deliberately NEVER travels: pubexa_site_id (the connection identity). Copying
 * it would make the new site report as the old one.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'PUBEXA_TRANSFER_FORMAT', 1 );

/**
 * Every option that may travel, mapped to the sanitizer used on import.
 * Mirrors pubexa_register_settings() plus the few unregistered display options.
 * pubexa_site_id / pubexa_install_id / pubexa_settings_hash / pubexa_db_version
 * are intentionally absent — they are per-install identity or derived state.
 */
function pubexa_transfer_option_map() {
	$map = pubexa_settings_map();
	$out = array();
	foreach ( $map['settings'] as $key => $def ) {
		// 'transfer' => false marks per-install identity that must not travel.
		if ( isset( $def['transfer'] ) && false === $def['transfer'] ) {
			continue;
		}
		$out[ $key ] = $def['sanitize'];
	}
	return $out;
}

// ── MENU ──────────────────────────────────────────────────────────────────────

add_action( 'admin_menu', 'pubexa_transfer_menu', 11 );
function pubexa_transfer_menu() {
	add_submenu_page(
		PUBEXA_SLUG,
		__( 'Transfer', 'pubexa' ),
		__( 'Transfer', 'pubexa' ),
		'manage_options',
		'pubexa-transfer',
		'pubexa_page_transfer'
	);
}

// ── EXPORT ────────────────────────────────────────────────────────────────────

add_action( 'admin_post_pubexa_transfer_export', 'pubexa_transfer_handle_export' );
function pubexa_transfer_handle_export() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to export PubExa settings.', 'pubexa' ) );
	}
	check_admin_referer( 'pubexa_transfer_export' );

	$with_images = ! empty( $_POST['pubexa_with_images'] );

	$settings = array();
	foreach ( array_keys( pubexa_transfer_option_map() ) as $opt ) {
		$val = get_option( $opt, null );
		if ( null !== $val ) {
			$settings[ $opt ] = $val;
		}
	}

	$payload = array(
		'format'      => PUBEXA_TRANSFER_FORMAT,
		'plugin'      => 'pubexa',
		'version'     => PUBEXA_VERSION,
		'exported_at' => gmdate( 'c' ),
		'source_site' => home_url(),
		'settings'    => $settings,
		'local_ads'   => pubexa_transfer_collect_ads( $with_images ),
	);

	$json = wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	if ( false === $json ) {
		wp_die( esc_html__( 'Could not build the export file.', 'pubexa' ) );
	}

	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	$name = 'pubexa-setup-' . sanitize_file_name( (string) $host ) . '-' . gmdate( 'Ymd' ) . '.json';

	nocache_headers();
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . $name . '"' );
	header( 'Content-Length: ' . strlen( $json ) );
	echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON file download, not HTML output.
	exit;
}

/** The ad columns that travel between sites. The primary key and the counters
 *  deliberately stay behind: an imported ad starts fresh on the new site. */
function pubexa_transfer_ad_columns() {
	return array( 'title', 'ad_text', 'ad_text2', 'url', 'ad_type', 'kind', 'sort_order', 'image_url', 'new_tab', 'nofollow', 'status' );
}

/** Read every local ad; optionally inline each image as base64 so the file is self-contained. */
function pubexa_transfer_collect_ads( $with_images ) {
	global $wpdb;
	$table = $wpdb->prefix . 'pubexa_local_ads';
	$cols  = pubexa_transfer_ad_columns();

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off admin export from the plugin's own table; name bound with %i.
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id ASC', $table ), ARRAY_A );
	if ( empty( $rows ) ) {
		return array();
	}

	$out = array();
	foreach ( $rows as $row ) {
		$ad = array();
		foreach ( $cols as $c ) {
			$ad[ $c ] = isset( $row[ $c ] ) ? $row[ $c ] : '';
		}
		if ( $with_images && ! empty( $ad['image_url'] ) ) {
			$blob = pubexa_transfer_inline_image( $ad['image_url'] );
			if ( $blob ) {
				$ad['image_data'] = $blob['data'];
				$ad['image_name'] = $blob['name'];
				$ad['image_mime'] = $blob['mime'];
			}
		}
		$out[] = $ad;
	}
	return $out;
}

/** Fetch one image and return it base64-encoded, or false. Capped so an export cannot balloon. */
function pubexa_transfer_inline_image( $url ) {
	$max = 2 * MB_IN_BYTES;

	$path = pubexa_transfer_local_path( $url );
	if ( $path && file_exists( $path ) && filesize( $path ) <= $max ) {
		$bytes = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading a local uploads file we just resolved.
	} else {
		$res = wp_remote_get( $url, array( 'timeout' => 15 ) );
		if ( is_wp_error( $res ) || 200 !== wp_remote_retrieve_response_code( $res ) ) {
			return false;
		}
		$bytes = wp_remote_retrieve_body( $res );
		if ( strlen( $bytes ) > $max ) {
			return false;
		}
	}
	if ( ! $bytes ) {
		return false;
	}

	$name = sanitize_file_name( basename( wp_parse_url( $url, PHP_URL_PATH ) ) );
	if ( '' === $name ) {
		$name = 'pubexa-image';
	}
	$type = wp_check_filetype( $name );
	$mime = ! empty( $type['type'] ) ? $type['type'] : '';
	if ( ! $mime || 0 !== strpos( $mime, 'image/' ) ) {
		return false;
	}

	return array(
		'data' => base64_encode( $bytes ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- transport encoding for an export file, not obfuscation.
		'name' => $name,
		'mime' => $mime,
	);
}

/** Map an uploads URL back to a filesystem path, or false if it is not ours. */
function pubexa_transfer_local_path( $url ) {
	$up = wp_get_upload_dir();
	if ( empty( $up['baseurl'] ) || empty( $up['basedir'] ) ) {
		return false;
	}
	if ( 0 !== strpos( $url, $up['baseurl'] ) ) {
		return false;
	}
	$rel = ltrim( substr( $url, strlen( $up['baseurl'] ) ), '/' );
	if ( false !== strpos( $rel, '..' ) ) {
		return false;
	}
	return trailingslashit( $up['basedir'] ) . $rel;
}

// ── IMPORT ────────────────────────────────────────────────────────────────────

add_action( 'admin_post_pubexa_transfer_import', 'pubexa_transfer_handle_import' );
function pubexa_transfer_handle_import() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to import PubExa settings.', 'pubexa' ) );
	}
	check_admin_referer( 'pubexa_transfer_import' );

	$back = admin_url( 'admin.php?page=pubexa-transfer' );

	if ( empty( $_FILES['pubexa_file']['tmp_name'] ) || ! is_uploaded_file( sanitize_text_field( wp_unslash( $_FILES['pubexa_file']['tmp_name'] ) ) ) ) {
		wp_safe_redirect( add_query_arg( 'pubexa_msg', 'nofile', $back ) );
		exit;
	}

	$tmp = sanitize_text_field( wp_unslash( $_FILES['pubexa_file']['tmp_name'] ) );
	$raw = file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading the just-uploaded temp file.
	$data = json_decode( (string) $raw, true );

	if ( ! is_array( $data ) || empty( $data['plugin'] ) || 'pubexa' !== $data['plugin'] ) {
		wp_safe_redirect( add_query_arg( 'pubexa_msg', 'badfile', $back ) );
		exit;
	}
	if ( empty( $data['format'] ) || (int) $data['format'] > PUBEXA_TRANSFER_FORMAT ) {
		wp_safe_redirect( add_query_arg( 'pubexa_msg', 'newformat', $back ) );
		exit;
	}

	$mode        = ( isset( $_POST['pubexa_ads_mode'] ) && 'replace' === $_POST['pubexa_ads_mode'] ) ? 'replace' : 'append';
	$do_settings = ! empty( $_POST['pubexa_do_settings'] );
	$do_ads      = ! empty( $_POST['pubexa_do_ads'] );

	$n_set = 0;
	if ( $do_settings && ! empty( $data['settings'] ) && is_array( $data['settings'] ) ) {
		$n_set = pubexa_transfer_apply_settings( $data['settings'] );
	}

	$n_ads = 0;
	if ( $do_ads && ! empty( $data['local_ads'] ) && is_array( $data['local_ads'] ) ) {
		$n_ads = pubexa_transfer_apply_ads( $data['local_ads'], $mode );
	}

	wp_safe_redirect(
		add_query_arg(
			array(
				'pubexa_msg'  => 'done',
				'pubexa_nset' => (int) $n_set,
				'pubexa_nads' => (int) $n_ads,
			),
			$back
		)
	);
	exit;
}


/**
 * A file exported by 1.6.x carries the old option names. Without this the
 * import loop simply would not find them and the target site would silently
 * keep its defaults — the exact failure the single settings map exists to
 * prevent, arriving from outside instead of from the code.
 *
 * @param array $settings Raw settings block from the import file.
 * @return array Settings keyed by current option names.
 */
function pubexa_transfer_upgrade_payload( $settings ) {
	if ( ! is_array( $settings ) ) {
		return array();
	}

	foreach ( pubexa_migration_renames() as $from => $to ) {
		if ( array_key_exists( $from, $settings ) && ! array_key_exists( $to, $settings ) ) {
			$settings[ $to ] = $settings[ $from ];
		}
	}

	// Three old home-page switches, one new one.
	if ( ! array_key_exists( 'pubexa_cards_hide_home', $settings ) && array_key_exists( 'pubexa_desktop_skip_home', $settings ) ) {
		$settings['pubexa_cards_hide_home'] = (int) $settings['pubexa_desktop_skip_home'] ? 1 : 0;
	}

	// Two old exclusion lists, one new one.
	$urls = array();
	foreach ( array( 'pubexa_desktop_exclude_urls', 'pubexa_cards_hide_urls', 'pubexa_cards_exclude_urls' ) as $key ) {
		if ( empty( $settings[ $key ] ) || ! is_string( $settings[ $key ] ) ) {
			continue;
		}
		foreach ( preg_split( '/[\r\n]+/', $settings[ $key ] ) as $line ) {
			$line = trim( $line );
			if ( '' !== $line && ! in_array( $line, $urls, true ) ) {
				$urls[] = $line;
			}
		}
	}
	if ( $urls ) {
		$settings['pubexa_cards_exclude_urls'] = implode( "\n", $urls );
	}

	// The post row's own placement became the fourth automatic position.
	if ( ! array_key_exists( 'pubexa_cards_pos_before_footer', $settings ) ) {
		$on = ! empty( $settings['pubexa_cardrow_enabled'] )
			&& isset( $settings['pubexa_cardrow_placement'] )
			&& 'auto_before_footer' === $settings['pubexa_cardrow_placement'];
		$settings['pubexa_cards_pos_before_footer'] = $on ? 1 : 0;
	}

	// The three-way placement selector became a yes/no for automatic insertion.
	if ( ! array_key_exists( 'pubexa_cards_auto_insert', $settings ) ) {
		$placement = isset( $settings['pubexa_cards_placement'] ) ? (string) $settings['pubexa_cards_placement'] : '';
		if ( '' === $placement && isset( $settings['pubexa_desktop_placement'] ) ) {
			$placement = (string) $settings['pubexa_desktop_placement'];
		}
		if ( '' !== $placement ) {
			$settings['pubexa_cards_auto_insert'] = in_array( $placement, array( 'auto_only', 'shortcode_and_auto' ), true ) ? 1 : 0;
		}
		if ( 'off' === $placement && empty( $settings['pubexa_cardrow_enabled'] ) ) {
			$settings['pubexa_cards_mode'] = 'off';
		}
	}

	return $settings;
}

/** Write imported settings through the SAME sanitizer each option registers. */
function pubexa_transfer_apply_settings( $settings ) {
	$settings = pubexa_transfer_upgrade_payload( $settings );
	$map   = pubexa_transfer_option_map();
	$count = 0;
	foreach ( $map as $opt => $sanitizer ) {
		if ( ! array_key_exists( $opt, $settings ) ) {
			continue;
		}
		$val = $settings[ $opt ];
		if ( is_array( $val ) || is_object( $val ) ) {
			continue; // every exportable option is scalar.
		}
		if ( is_callable( $sanitizer ) ) {
			$val = call_user_func( $sanitizer, $val );
		} else {
			$val = sanitize_text_field( (string) $val );
		}
		update_option( $opt, $val );
		$count++;
	}
	return $count;
}

/** Insert imported ads, sideloading any embedded image into this site's media library. */
function pubexa_transfer_apply_ads( $ads, $mode ) {
	global $wpdb;
	$table = $wpdb->prefix . 'pubexa_local_ads';

	if ( 'replace' === $mode ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- admin-initiated reset of the plugin's own table; name bound with %i.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $table ) );
	}

	// Imported ads go after whatever this site already has, in the source order.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off admin import into the plugin's own table; name bound with %i.
	$base = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(MAX(sort_order),0) FROM %i', $table ) );

	$count = 0;
	$i     = 0;
	foreach ( $ads as $ad ) {
		if ( ! is_array( $ad ) ) {
			continue;
		}
		$i++;

		$image_url = isset( $ad['image_url'] ) ? esc_url_raw( (string) $ad['image_url'] ) : '';
		if ( ! empty( $ad['image_data'] ) && ! empty( $ad['image_name'] ) ) {
			$side = pubexa_transfer_sideload_image( (string) $ad['image_data'], (string) $ad['image_name'] );
			if ( $side ) {
				$image_url = $side;
			}
		}

		$ad_type = ( isset( $ad['ad_type'] ) && 'image' === $ad['ad_type'] ) ? 'image' : 'text';
		$kind    = pubexa_transfer_ad_kind( $ad, $ad_type, $image_url );

		$row = array(
			'title'     => sanitize_text_field( isset( $ad['title'] ) ? (string) $ad['title'] : '' ),
			'ad_text'   => sanitize_text_field( isset( $ad['ad_text'] ) ? (string) $ad['ad_text'] : '' ),
			'ad_text2'  => sanitize_text_field( isset( $ad['ad_text2'] ) ? (string) $ad['ad_text2'] : '' ),
			'url'       => esc_url_raw( isset( $ad['url'] ) ? (string) $ad['url'] : '' ),
			'ad_type'    => $ad_type,
			'kind'       => $kind,
			'sort_order' => $base + $i,
			'image_url'  => $image_url,
			'new_tab'    => ( isset( $ad['new_tab'] ) && ! $ad['new_tab'] ) ? 0 : 1,
			'nofollow'   => ( isset( $ad['nofollow'] ) && ! $ad['nofollow'] ) ? 0 : 1,
			'status'     => ( isset( $ad['status'] ) && 'paused' === $ad['status'] ) ? 'paused' : 'active',
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- admin-initiated insert into the plugin's own table.
		$ok = $wpdb->insert( $table, $row, array( '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%d', '%s' ) );
		if ( $ok ) {
			$count++;
		}
	}
	if ( function_exists( 'pubexa_local_ads_cache_flush' ) ) {
		pubexa_local_ads_cache_flush();
	}
	return $count;
}

/**
 * Decide whether an imported ad is a card or a tab banner.
 *
 * Files exported by 1.7.4 and earlier did not carry the `kind` column, so every
 * card arrived as a tab banner and showed as a big square inside the mobile tabs.
 * When the file says, trust it. When it does not, an image ad is a card if its
 * picture is not tab-shaped: tabs are 3.2:1 (320x100), cards are 16:9 or 1:1.
 * A text ad is always a tab banner — cards are image-only.
 */
function pubexa_transfer_ad_kind( $ad, $ad_type, $image_url ) {
	if ( isset( $ad['kind'] ) && in_array( $ad['kind'], array( 'card', 'banner' ), true ) ) {
		return ( 'card' === $ad['kind'] && 'image' !== $ad_type ) ? 'banner' : $ad['kind'];
	}
	if ( 'image' !== $ad_type || '' === $image_url ) {
		return 'banner';
	}

	$w = 0;
	$h = 0;
	if ( ! empty( $ad['image_data'] ) ) {
		$bytes = base64_decode( (string) $ad['image_data'], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- decoding our own export payload.
		if ( $bytes ) {
			$size = function_exists( 'getimagesizefromstring' ) ? @getimagesizefromstring( $bytes ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- unknown image bytes; a failed read just means "cannot tell".
			if ( $size ) {
				$w = (int) $size[0];
				$h = (int) $size[1];
			}
		}
	}
	if ( ! $w || ! $h ) {
		$path = pubexa_transfer_local_path( $image_url );
		if ( $path && file_exists( $path ) ) {
			$size = @getimagesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- unknown image file; a failed read just means "cannot tell".
			if ( $size ) {
				$w = (int) $size[0];
				$h = (int) $size[1];
			}
		}
	}
	if ( ! $w || ! $h ) {
		return 'banner';
	}
	// Tab banners are 3.2:1; anything narrower than 2.5:1 is a card shape.
	return ( ( $w / $h ) < 2.5 ) ? 'card' : 'banner';
}

/** Write a base64 image into the media library and return its URL, or false. */
function pubexa_transfer_sideload_image( $b64, $name ) {
	$name = sanitize_file_name( $name );
	if ( '' === $name ) {
		return false;
	}
	$type = wp_check_filetype( $name );
	if ( empty( $type['type'] ) || 0 !== strpos( $type['type'], 'image/' ) ) {
		return false;
	}

	$bytes = base64_decode( $b64, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- decoding our own export payload.
	if ( false === $bytes || '' === $bytes ) {
		return false;
	}

	$up = wp_upload_bits( $name, null, $bytes );
	if ( ! empty( $up['error'] ) || empty( $up['file'] ) ) {
		return false;
	}

	$attach_id = wp_insert_attachment(
		array(
			'post_mime_type' => $type['type'],
			'post_title'     => preg_replace( '/\.[^.]+$/', '', $name ),
			'post_content'   => '',
			'post_status'    => 'inherit',
		),
		$up['file']
	);
	if ( is_wp_error( $attach_id ) || ! $attach_id ) {
		return $up['url'];
	}

	require_once ABSPATH . 'wp-admin/includes/image.php';
	wp_update_attachment_metadata( $attach_id, wp_generate_attachment_metadata( $attach_id, $up['file'] ) );

	return $up['url'];
}

// ── PAGE ──────────────────────────────────────────────────────────────────────

function pubexa_page_transfer() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	pubexa_admin_topbar( 'pubexa-transfer' );

	$msg = isset( $_GET['pubexa_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['pubexa_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only status message after a redirect.
	if ( $msg ) {
		$nset = isset( $_GET['pubexa_nset'] ) ? absint( $_GET['pubexa_nset'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$nads = isset( $_GET['pubexa_nads'] ) ? absint( $_GET['pubexa_nads'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$text = '';
		$kind = 'error';
		if ( 'done' === $msg ) {
			$kind = 'success';
			/* translators: 1: number of settings, 2: number of ads */
			$text = sprintf( __( 'Import finished — %1$d settings and %2$d local ads applied.', 'pubexa' ), $nset, $nads );
		} elseif ( 'nofile' === $msg ) {
			$text = __( 'No file was uploaded.', 'pubexa' );
		} elseif ( 'badfile' === $msg ) {
			$text = __( 'That file is not a PubExa export.', 'pubexa' );
		} elseif ( 'newformat' === $msg ) {
			$text = __( 'That file was made by a newer version of PubExa. Update the plugin first.', 'pubexa' );
		}
		if ( $text ) {
			echo '<div class="notice notice-' . esc_attr( $kind ) . ' is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
		}
	}
	$ads_here = pubexa_transfer_count_ads();
	?>
	<div class="ff-section">
		<div class="ff-section-label"><span><?php esc_html_e( 'Export', 'pubexa' ); ?></span></div>
		<div class="ff-section-content">
			<div class="ff-field" style="padding-top:20px;">
				<div class="ff-field-hint" style="font-size:13px;color:#3c434a;line-height:1.6;">
					<?php esc_html_e( 'This writes one file holding your PubExa settings and the ads you created under My Ads. Import it on another site and that site ends up configured the same way. The two sites never have to reach each other.', 'pubexa' ); ?>
				</div>
			</div>
			<hr class="ff-divider">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'pubexa_transfer_export' ); ?>
				<input type="hidden" name="action" value="pubexa_transfer_export">
				<div class="ff-field" style="padding-top:16px;">
					<label>
						<input type="checkbox" name="pubexa_with_images" value="1" checked>
						<?php esc_html_e( 'Include the images of image ads inside the file', 'pubexa' ); ?>
					</label>
					<?php echo wp_kses_post( pubexa_tip( "Leave this on and the new site stands on its own.\nTurn it off for a much smaller file — but those ads keep loading their images from this site." ) ); ?>
					<div class="ff-field-hint">
						<?php
						/* translators: %d: number of local ads on this site */
						printf( esc_html__( 'This site currently has %d local ads.', 'pubexa' ), (int) $ads_here );
						?>
					</div>
				</div>
				<div class="ff-field" style="padding-top:12px;padding-bottom:20px;">
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Download setup file', 'pubexa' ); ?></button>
				</div>
			</form>
		</div>
	</div>

	<div class="ff-section">
		<div class="ff-section-label"><span><?php esc_html_e( 'Import', 'pubexa' ); ?></span></div>
		<div class="ff-section-content">
			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'pubexa_transfer_import' ); ?>
				<input type="hidden" name="action" value="pubexa_transfer_import">
				<div class="ff-field" style="padding-top:20px;">
					<div class="ff-field-label"><?php esc_html_e( 'Setup file', 'pubexa' ); ?></div>
					<input type="file" name="pubexa_file" accept="application/json,.json" required>
				</div>
				<hr class="ff-divider">
				<div class="ff-field" style="padding-top:16px;">
					<div class="ff-field-label"><?php esc_html_e( 'What to bring over', 'pubexa' ); ?></div>
					<label style="display:block;margin-bottom:8px;"><input type="checkbox" name="pubexa_do_settings" value="1" checked> <?php esc_html_e( 'Settings', 'pubexa' ); ?></label>
					<label style="display:block;"><input type="checkbox" name="pubexa_do_ads" value="1" checked> <?php esc_html_e( 'Local ads', 'pubexa' ); ?></label>
				</div>
				<hr class="ff-divider">
				<div class="ff-field" style="padding-top:16px;">
					<div class="ff-field-label"><?php esc_html_e( 'Local ads already on this site', 'pubexa' ); ?></div>
					<label style="display:block;margin-bottom:8px;"><input type="radio" name="pubexa_ads_mode" value="append" checked> <?php esc_html_e( 'Keep them and add the imported ones', 'pubexa' ); ?></label>
					<label style="display:block;"><input type="radio" name="pubexa_ads_mode" value="replace"> <?php esc_html_e( 'Delete them and use only the imported ones', 'pubexa' ); ?></label>
				</div>
				<div class="ff-field" style="padding-top:14px;">
					<div class="ff-notice ff-notice-warn">
						<?php esc_html_e( 'Importing settings overwrites the settings on this site and cannot be undone. If you might want a way back, export this site first.', 'pubexa' ); ?>
					</div>
				</div>
				<div class="ff-field" style="padding-top:12px;padding-bottom:20px;">
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Import file', 'pubexa' ); ?></button>
				</div>
			</form>
		</div>
	</div>

	<div class="ff-section">
		<div class="ff-section-label"><span><?php esc_html_e( 'What never travels', 'pubexa' ); ?></span></div>
		<div class="ff-section-content">
			<div class="ff-field" style="padding-top:20px;padding-bottom:20px;">
				<div class="ff-field-hint" style="font-size:13px;color:#3c434a;line-height:1.6;">
					<?php esc_html_e( 'Your Site ID is never exported. Every site keeps its own connection to PubExa, so earnings always stay with the site that produced them. Statistics stay behind as well — they belong to the site that collected them.', 'pubexa' ); ?>
				</div>
			</div>
		</div>
	</div>
	<?php
	pubexa_admin_close();
}

/** How many local ads this site has, for the export hint. */
function pubexa_transfer_count_ads() {
	global $wpdb;
	$table = $wpdb->prefix . 'pubexa_local_ads';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- admin-screen count of the plugin's own table; name bound with %i.
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
}
