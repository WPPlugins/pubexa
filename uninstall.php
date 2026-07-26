<?php
if(!defined('WP_UNINSTALL_PLUGIN')){exit;}
if(!current_user_can('activate_plugins')){exit;}

function pubexa_run_uninstall(){
	global $wpdb;

	$delete_data=get_option('pubexa_delete_data_on_uninstall','no');

	// תמיד: נקה flags ו-transients
	delete_option('pubexa_delete_data_on_uninstall');
	delete_option('pubexa_uninstall_intent');
	delete_option('pubexa_pending_feedback');
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time uninstall cleanup of the plugin's own transients on the core options table; patterns bound via %s
	$wpdb->query($wpdb->prepare(
	    "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
	    '_transient_pubexa_%','_transient_timeout_pubexa_%'
	));

	// מחק data מלא רק אם המשתמש בחר remove_delete
	if($delete_data==='yes'){
	    foreach(['pubexa_ad_source','pubexa_preview','pubexa_server_url',
	             'pubexa_site_id','pubexa_scroll_gap','pubexa_tab_height',
	             'pubexa_animation','pubexa_animation_bottom','pubexa_bg_opacity',
	             'pubexa_colors','pubexa_blocked_categories','pubexa_custom_blocked',
	             'pubexa_settings_hash','pubexa_db_version','pubexa_header_offset',
	             'pubexa_hide_attribution','pubexa_install_id','pubexa_hide_on_home',
	             'pubexa_cookie_mode','pubexa_cookie_text','pubexa_cookie_url','pubexa_privacy_url',
	             'pubexa_desktop_enabled','pubexa_desktop_placement',
	             'pubexa_desktop_auto_pos_before_content','pubexa_desktop_auto_pos_after_paragraph_2',
	             'pubexa_desktop_auto_pos_after_content','pubexa_desktop_pos_before_count',
	             'pubexa_desktop_pos_para2_count','pubexa_desktop_pos_after_count',
	             'pubexa_desktop_skip_home','pubexa_desktop_skip_posts','pubexa_desktop_skip_pages',
	             'pubexa_desktop_skip_archives','pubexa_desktop_prefer_shortcode',
	             'pubexa_desktop_exclude_urls',
	             'pubexa_cardrow_enabled','pubexa_cardrow_count','pubexa_cardrow_maxwidth',
	             'pubexa_cardrow_shadow','pubexa_cardrow_placement',
	             'pubexa_cards_mode','pubexa_cards_hide_home','pubexa_cards_hide_urls'] as $o){
	        delete_option($o);
	        if(is_multisite())delete_site_option($o);
	    }
	    foreach([
	        $wpdb->prefix.'pubexa_local_ads',
	        $wpdb->prefix.'pubexa_local_stats',
	        $wpdb->prefix.$wpdb->prefix.'local_ads',
	        $wpdb->prefix.$wpdb->prefix.'local_stats',
	    ] as $t){
	        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall DDL on the plugin's own tables; the name is bound with the %i identifier placeholder
	        $wpdb->query( $wpdb->prepare( "DROP TABLE IF EXISTS %i", $t ) );
	    }
	    if(is_multisite()){
	        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- reads blog ids from the core wp_blogs table during uninstall; identifier bound with the %i placeholder
	        foreach($wpdb->get_col( $wpdb->prepare( "SELECT blog_id FROM %i", $wpdb->blogs ) ) as $bid){
	            switch_to_blog((int)$bid);
	            foreach(['pubexa_local_ads','pubexa_local_stats'] as $s)
	                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall DDL on the plugin's own tables; the name is bound with the %i identifier placeholder
	                $wpdb->query( $wpdb->prepare( "DROP TABLE IF EXISTS %i", $wpdb->prefix . $s ) );
	            restore_current_blog();
	        }
	    }
	}

}
pubexa_run_uninstall();
