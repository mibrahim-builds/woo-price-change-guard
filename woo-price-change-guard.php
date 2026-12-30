<?php
/**
 * Plugin Name:       Woo Price Change Guard
 * Description:       Logs and alerts when product prices or stock change unexpectedly, before it costs the store money.
 * Version:           1.0.0
 * Author:            Muhammad Ibrahim
 * Author URI:        https://github.com/mibrahim-builds
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       woo-price-change-guard
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * WC requires at least: 7.0
 * WC tested up to:   9.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WPCG_OPTION', 'wpcg_settings' );

add_action( 'before_woocommerce_init', function () {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
} );

function wpcg_table() {
	global $wpdb;
	return $wpdb->prefix . 'wpcg_changes';
}

register_activation_hook( __FILE__, function () {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table   = wpcg_table();
	$charset = $wpdb->get_charset_collate();
	dbDelta( "CREATE TABLE $table (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		product_id bigint(20) unsigned NOT NULL,
		field varchar(50) NOT NULL,
		old_value varchar(100) NOT NULL DEFAULT '',
		new_value varchar(100) NOT NULL DEFAULT '',
		change_pct decimal(8,2) NOT NULL DEFAULT 0,
		user_id bigint(20) unsigned NOT NULL DEFAULT 0,
		created_at datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY product_id (product_id),
		KEY created_at (created_at)
	) $charset;" );
	if ( false === get_option( WPCG_OPTION ) ) {
		add_option( WPCG_OPTION, wpcg_defaults() );
	}
} );

function wpcg_defaults() {
	return array( 'enabled' => 1, 'threshold_pct' => 20, 'alert_email' => '', 'watch_stock' => 1 );
}

function wpcg_settings() {
	return wp_parse_args( (array) get_option( WPCG_OPTION, array() ), wpcg_defaults() );
}

function wpcg_sanitize( $input ) {
	return array(
		'enabled'       => empty( $input['enabled'] ) ? 0 : 1,
		'threshold_pct' => max( 1, min( 500, absint( $input['threshold_pct'] ?? 20 ) ) ),
		'alert_email'   => sanitize_email( $input['alert_email'] ?? '' ),
		'watch_stock'   => empty( $input['watch_stock'] ) ? 0 : 1,
	);
}

add_action( 'admin_init', function () {
	register_setting( 'wpcg_group', WPCG_OPTION, array( 'sanitize_callback' => 'wpcg_sanitize' ) );
} );

function wpcg_change_pct( $old, $new ) {
	$old = (float) $old;
	$new = (float) $new;
	if ( 0.0 === $old ) {
		return $new > 0 ? 100.0 : 0.0;
	}
	return round( abs( $new - $old ) / abs( $old ) * 100, 2 );
}

function wpcg_record( $product_id, $field, $old, $new ) {
	global $wpdb;
	$s = wpcg_settings();
	if ( ! $s['enabled'] || (string) $old === (string) $new ) {
		return false;
	}
	$pct = wpcg_change_pct( $old, $new );
	$wpdb->insert( wpcg_table(), array(
		'product_id' => absint( $product_id ),
		'field'      => sanitize_key( $field ),
		'old_value'  => sanitize_text_field( (string) $old ),
		'new_value'  => sanitize_text_field( (string) $new ),
		'change_pct' => $pct,
		'user_id'    => get_current_user_id(),
		'created_at' => current_time( 'mysql', true ),
	), array( '%d', '%s', '%s', '%s', '%f', '%d', '%s' ) );

	if ( $pct >= (float) $s['threshold_pct'] ) {
		$email = $s['alert_email'] ? $s['alert_email'] : get_option( 'admin_email' );
		$name  = get_the_title( $product_id );
		wp_mail(
			$email,
			sprintf( '[%s] Large %s change: %s', get_bloginfo( 'name' ), $field, $name ),
			sprintf( "Product #%d (%s)\nField: %s\nOld: %s\nNew: %s\nChange: %s%%\nChanged by user ID: %d\nCheck this was intended.", $product_id, $name, $field, $old, $new, $pct, get_current_user_id() )
		);
	}
	return true;
}

// Catch price and stock meta changes from admin, imports and code.
add_action( 'update_post_meta', function ( $meta_id, $post_id, $meta_key, $meta_value ) {
	if ( 'product' !== get_post_type( $post_id ) && 'product_variation' !== get_post_type( $post_id ) ) {
		return;
	}
	$watched = array( '_regular_price' => 'regular_price', '_sale_price' => 'sale_price' );
	if ( wpcg_settings()['watch_stock'] ) {
		$watched['_stock'] = 'stock';
	}
	if ( ! isset( $watched[ $meta_key ] ) ) {
		return;
	}
	$old = get_post_meta( $post_id, $meta_key, true );
	// update_post_meta fires before the new value is written, so $old is previous.
	wpcg_record( $post_id, $watched[ $meta_key ], $old, $meta_value );
}, 10, 4 );

add_action( 'admin_menu', function () {
	add_submenu_page( 'woocommerce', __( 'Price Change Guard', 'woo-price-change-guard' ), __( 'Price Change Guard', 'woo-price-change-guard' ), 'manage_woocommerce', 'woo-price-change-guard', 'wpcg_admin_page' );
} );

function wpcg_admin_page() {
	global $wpdb;
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}
	if ( isset( $_POST['wpcg_clear'] ) && check_admin_referer( 'wpcg_clear' ) ) {
		$wpdb->query( 'TRUNCATE TABLE ' . wpcg_table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- internal table.
		echo '<div class="notice notice-success"><p>' . esc_html__( 'Log cleared.', 'woo-price-change-guard' ) . '</p></div>';
	}
	$s    = wpcg_settings();
	$rows = $wpdb->get_results( 'SELECT * FROM ' . wpcg_table() . ' ORDER BY id DESC LIMIT 100' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- internal table, no input.
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Woo Price Change Guard', 'woo-price-change-guard' ); ?></h1>
		<p><?php esc_html_e( 'A wrong price, a bad import, or a staff mistake can sell products at a loss for days. This logs price and stock changes and emails you when a change passes your threshold.', 'woo-price-change-guard' ); ?></p>
		<form method="post" action="options.php">
			<?php settings_fields( 'wpcg_group' ); ?>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><?php esc_html_e( 'Enabled', 'woo-price-change-guard' ); ?></th>
					<td><label><input type="checkbox" name="<?php echo esc_attr( WPCG_OPTION ); ?>[enabled]" value="1" <?php checked( $s['enabled'] ); ?>> <?php esc_html_e( 'Watch changes', 'woo-price-change-guard' ); ?></label></td></tr>
				<tr><th scope="row"><label for="wpcg-threshold"><?php esc_html_e( 'Alert threshold %', 'woo-price-change-guard' ); ?></label></th>
					<td><input id="wpcg-threshold" type="number" min="1" max="500" name="<?php echo esc_attr( WPCG_OPTION ); ?>[threshold_pct]" value="<?php echo esc_attr( $s['threshold_pct'] ); ?>"></td></tr>
				<tr><th scope="row"><label for="wpcg-email"><?php esc_html_e( 'Alert email', 'woo-price-change-guard' ); ?></label></th>
					<td><input id="wpcg-email" type="email" class="regular-text" name="<?php echo esc_attr( WPCG_OPTION ); ?>[alert_email]" value="<?php echo esc_attr( $s['alert_email'] ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>"></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Watch stock', 'woo-price-change-guard' ); ?></th>
					<td><label><input type="checkbox" name="<?php echo esc_attr( WPCG_OPTION ); ?>[watch_stock]" value="1" <?php checked( $s['watch_stock'] ); ?>> <?php esc_html_e( 'Also log stock changes', 'woo-price-change-guard' ); ?></label></td></tr>
			</table>
			<?php submit_button(); ?>
		</form>
		<table class="widefat striped">
			<thead><tr><th><?php esc_html_e( 'Time (UTC)', 'woo-price-change-guard' ); ?></th><th><?php esc_html_e( 'Product', 'woo-price-change-guard' ); ?></th><th><?php esc_html_e( 'Field', 'woo-price-change-guard' ); ?></th><th><?php esc_html_e( 'Old', 'woo-price-change-guard' ); ?></th><th><?php esc_html_e( 'New', 'woo-price-change-guard' ); ?></th><th><?php esc_html_e( 'Change %', 'woo-price-change-guard' ); ?></th><th><?php esc_html_e( 'User', 'woo-price-change-guard' ); ?></th></tr></thead>
			<tbody>
			<?php if ( ! $rows ) : ?><tr><td colspan="7"><?php esc_html_e( 'No changes logged yet.', 'woo-price-change-guard' ); ?></td></tr><?php endif; ?>
			<?php foreach ( (array) $rows as $row ) : ?>
				<tr><td><?php echo esc_html( $row->created_at ); ?></td><td><?php echo esc_html( get_the_title( $row->product_id ) . ' (#' . $row->product_id . ')' ); ?></td><td><?php echo esc_html( $row->field ); ?></td><td><?php echo esc_html( $row->old_value ); ?></td><td><?php echo esc_html( $row->new_value ); ?></td><td><?php echo esc_html( $row->change_pct ); ?></td><td><?php echo esc_html( $row->user_id ); ?></td></tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<form method="post" style="margin-top:1em">
			<?php wp_nonce_field( 'wpcg_clear' ); ?>
			<button class="button" name="wpcg_clear" value="1"><?php esc_html_e( 'Clear log', 'woo-price-change-guard' ); ?></button>
		</form>
	</div>
	<?php
}
