<?php
/**
 * PubExa — one-time migration to the 1.7.0 option layout.
 *
 * Guiding rule, applied to every branch below: NOTHING THAT WAS INVISIBLE
 * BEFORE THE UPGRADE MAY BECOME VISIBLE AFTER IT. Where the old layout had two
 * switches that could each hide a unit, the migration keeps the hidden state.
 *
 * The conversion leaves no record of its own: it either lands correctly or the
 * settings screens show it plainly, and a log nobody reads is just another row
 * in the options table.
 *
 * @package PubExa
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PUBEXA_SCHEMA_VERSION', 3 );

add_action( 'admin_init', 'pubexa_maybe_migrate', 1 );

/**
 * Runs the migration once, then never again.
 */
function pubexa_maybe_migrate() {
	if ( (int) get_option( 'pubexa_schema_version', 0 ) >= PUBEXA_SCHEMA_VERSION ) {
		return;
	}
	$from = (int) get_option( 'pubexa_schema_version', 0 );
	if ( $from < 2 ) {
		pubexa_migrate_to_2();
	}
	if ( $from < 3 ) {
		pubexa_migrate_to_3();
	}
	update_option( 'pubexa_schema_version', PUBEXA_SCHEMA_VERSION );
}

/**
 * Straight renames: old option name => new option name.
 *
 * @return array
 */
function pubexa_migration_renames() {
	return array(
		'pubexa_hide_on_home'                       => 'pubexa_tabs_hide_home',
		'pubexa_desktop_auto_pos_before_content'    => 'pubexa_cards_pos_before_content',
		'pubexa_desktop_auto_pos_after_paragraph_2' => 'pubexa_cards_pos_after_para2',
		'pubexa_desktop_auto_pos_after_content'     => 'pubexa_cards_pos_after_content',
		'pubexa_desktop_pos_before_count'           => 'pubexa_cards_count_before_content',
		'pubexa_desktop_pos_para2_count'            => 'pubexa_cards_count_after_para2',
		'pubexa_desktop_pos_after_count'            => 'pubexa_cards_count_after_content',
		'pubexa_desktop_skip_posts'                 => 'pubexa_cards_skip_posts',
		'pubexa_desktop_skip_pages'                 => 'pubexa_cards_skip_pages',
		'pubexa_desktop_skip_archives'              => 'pubexa_cards_skip_archives',
		'pubexa_desktop_prefer_shortcode'           => 'pubexa_cards_prefer_shortcode',
		'pubexa_cardrow_count'                      => 'pubexa_cards_count_before_footer',
		'pubexa_cardrow_maxwidth'                   => 'pubexa_cards_maxwidth',
		'pubexa_cardrow_shadow'                     => 'pubexa_cards_shadow',
	);
}

/**
 * Performs the conversion.
 */
function pubexa_migrate_to_2() {
	$sentinel = '__pubexa_absent__';

	$old = function ( $key ) use ( $sentinel ) {
		return get_option( $key, $sentinel );
	};
	$had = function ( $value ) use ( $sentinel ) {
		return $value !== $sentinel;
	};


	// ── 1. straight renames ──────────────────────────────────────────────────
	foreach ( pubexa_migration_renames() as $from => $to ) {
		$value = $old( $from );
		if ( ! $had( $value ) ) {
			continue;
		}
		update_option( $to, $value );
	}

	// ── 2. "do not show on the home page" — three old switches, one new ──────
	$home = 0;
	foreach ( array( 'pubexa_cards_hide_home', 'pubexa_desktop_skip_home' ) as $key ) {
		$value = $old( $key );
		if ( $had( $value ) && (int) $value === 1 ) {
			$home = 1;
		}
	}
	update_option( 'pubexa_cards_hide_home', $home );

	// ── 3. two exclusion lists become one ────────────────────────────────────
	$urls = array();
	foreach ( array( 'pubexa_desktop_exclude_urls', 'pubexa_cards_hide_urls' ) as $key ) {
		$value = $old( $key );
		if ( ! $had( $value ) || '' === trim( (string) $value ) ) {
			continue;
		}
		foreach ( preg_split( '/[\r\n]+/', (string) $value ) as $line ) {
			$line = trim( $line );
			if ( '' !== $line && ! in_array( $line, $urls, true ) ) {
				$urls[] = $line;
			}
		}
	}
	update_option( 'pubexa_cards_exclude_urls', implode( "\n", $urls ) );

	// ── 4. the post row's own placement becomes the fourth position ──────────
	$row_enabled   = (int) ( $had( $old( 'pubexa_cardrow_enabled' ) ) ? $old( 'pubexa_cardrow_enabled' ) : 0 );
	$row_placement = (string) ( $had( $old( 'pubexa_cardrow_placement' ) ) ? $old( 'pubexa_cardrow_placement' ) : 'shortcode_only' );
	$before_footer = ( $row_enabled && 'auto_before_footer' === $row_placement ) ? 1 : 0;
	update_option( 'pubexa_cards_pos_before_footer', $before_footer );

	// ── 5. placement, and the two ways the cards used to be silenced ─────────
	$desktop_placement = (string) ( $had( $old( 'pubexa_desktop_placement' ) ) ? $old( 'pubexa_desktop_placement' ) : 'auto_only' );
	$cards_mode        = (string) ( $had( $old( 'pubexa_cards_mode' ) ) ? $old( 'pubexa_cards_mode' ) : 'hybrid' );
	$ad_source         = (string) ( $had( $old( 'pubexa_ad_source' ) ) ? $old( 'pubexa_ad_source' ) : 'preview' );

	if ( 'off' === $desktop_placement ) {
		// The desktop unit was off. If the post row was off too, every card unit
		// was silent and the new single switch says so.
		if ( ! $row_enabled ) {
			update_option( 'pubexa_cards_mode', 'off' );
		} else {
			// Only the post row was alive: keep it, silence the three in-article
			// positions so nothing new appears.
			update_option( 'pubexa_cards_placement', 'auto_only' );
			foreach ( array( 'pubexa_cards_pos_before_content', 'pubexa_cards_pos_after_para2', 'pubexa_cards_pos_after_content' ) as $key ) {
				update_option( $key, 0 );
			}
		}
	} else {
		update_option( 'pubexa_cards_placement', $desktop_placement );
	}

	// The auto-inserted rows used to require a network ad source. They no longer
	// do, so a site serving its own ads would suddenly gain in-article rows.
	if ( ! in_array( $ad_source, array( 'remote', 'hybrid' ), true ) && 'off' !== get_option( 'pubexa_cards_mode', 'hybrid' ) ) {
		foreach ( array( 'pubexa_cards_pos_before_content', 'pubexa_cards_pos_after_para2', 'pubexa_cards_pos_after_content' ) as $key ) {
			update_option( $key, 0 );
		}
	}

	if ( 'off' === $cards_mode ) {
		update_option( 'pubexa_cards_mode', 'off' );
	}

	// ── 6. per-page opt-outs were named after devices, now after units ───────
	global $wpdb;
	$meta_renames = array(
		'_pubexa_hide_mobile_ads'  => '_pubexa_hide_tabs',
		'_pubexa_hide_desktop_ads' => '_pubexa_hide_cards',
	);
	foreach ( $meta_renames as $from => $to ) {
		$wpdb->update( $wpdb->postmeta, array( 'meta_key' => $to ), array( 'meta_key' => $from ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
	}
	wp_cache_flush();

	// ── 7. drop every legacy row ─────────────────────────────────────────────
	$map     = require __DIR__ . '/pubexa-settings-map.php';
	foreach ( $map['legacy'] as $key ) {
		if ( $had( $old( $key ) ) ) {
			delete_option( $key );
		}
	}

}

/**
 * 3: the three-way placement selector becomes a single yes/no for automatic
 * insertion. Shortcodes are no longer governed by a setting at all — a pasted
 * shortcode is its own decision — so 'shortcode only' simply means automatic
 * insertion is off.
 */
function pubexa_migrate_to_3() {
	$placement = (string) get_option( 'pubexa_cards_placement', 'auto_only' );
	$auto      = in_array( $placement, array( 'auto_only', 'shortcode_and_auto' ), true ) ? 1 : 0;
	update_option( 'pubexa_cards_auto_insert', $auto );
	delete_option( 'pubexa_cards_placement' );
}
