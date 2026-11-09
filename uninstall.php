<?php
/**
 * Remove plugin data on uninstall.
 *
 * @package Fusion64_Low_Stock_Alerts
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'f64lsa_settings' );
wp_clear_scheduled_hook( 'f64lsa_daily_digest' );
delete_option( 'f64lsa_stats' );
delete_metadata( 'user', 0, 'f64lsa_review', '', true );
