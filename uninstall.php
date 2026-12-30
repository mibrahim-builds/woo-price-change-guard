<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
delete_option( 'wpcg_settings' );
global $wpdb;
$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'wpcg_changes' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- internal table.
