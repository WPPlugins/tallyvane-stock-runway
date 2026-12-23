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

// Reorder Desk: local settings and the last forecast. The service deletes the shop on disconnect.
$tvsr_desk = get_option( 'tvsr_desk', array() );
if ( is_array( $tvsr_desk ) && ! empty( $tvsr_desk['token'] ) ) {
	wp_remote_post(
		'https://reorder-desk.nerolabs.workers.dev/v1/disconnect',
		array(
			'timeout'  => 5,
			'blocking' => false,
			'headers'  => array(
				'authorization' => 'Bearer ' . $tvsr_desk['token'],
				'content-type'  => 'application/json',
			),
			'body'     => '{}',
		)
	);
}
delete_option( 'tvsr_desk' );
delete_option( 'tvsr_desk_last' );
wp_clear_scheduled_hook( 'tvsr_desk_daily' );
