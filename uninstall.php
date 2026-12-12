<?php
/**
 * Deleting the plugin removes its settings, schedule and saved sitemap files.
 *
 * @package Optimax_Sitemap
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'optimax_sitemap_settings' );
delete_option( 'optimax_sitemap_state' );
delete_option( 'optimax_sitemap_account' );
wp_clear_scheduled_hook( 'optimax_sitemap_scheduled' );
wp_clear_scheduled_hook( 'optimax_sitemap_poll' );

$optimax_uploads = wp_upload_dir( null, false );
$optimax_dir     = trailingslashit( $optimax_uploads['basedir'] ) . 'optimax-sitemap/';

if ( is_dir( $optimax_dir ) ) {
	foreach ( (array) glob( $optimax_dir . '*' ) as $optimax_file ) {
		wp_delete_file( $optimax_file );
	}
	rmdir( $optimax_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
}
