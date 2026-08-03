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
	    // One list, three consumers — see pubexa-settings-map.php.
	    $map = require __DIR__.'/pubexa-settings-map.php';
	    $all = array_merge(
	        array_keys($map['settings']),
	        $map['internal'],
	        $map['legacy']
	    );
	    foreach($all as $o){
	        delete_option($o);
	    }
	    // Per-page opt-outs, current and legacy names.
	    foreach(['_pubexa_hide_tabs','_pubexa_hide_cards','_pubexa_hide_mobile_ads','_pubexa_hide_desktop_ads'] as $mk){
	        delete_post_meta_by_key($mk);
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
