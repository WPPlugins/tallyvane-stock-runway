<?php
/**
 * Removes the plugin's settings and cached report.
 *
 * @package TallyvaneStockRunway
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'tvsr_settings' );
delete_transient( 'tvsr_report' );
wp_clear_scheduled_hook( 'tvsr_weekly_email' );
