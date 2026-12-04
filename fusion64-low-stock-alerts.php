<?php
/**
 * Plugin Name:       Low Stock Alerts & Reorder List for WooCommerce – Zeejay Studio
 * Plugin URI:        https://wordpress.org/plugins/fusion64-low-stock-alerts/
 * Description:       One daily email listing every WooCommerce product and variation that is low or out of stock, plus a reorder list with suggested quantities and CSV export.
 * Version:           1.0.2
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Zeejay Studio
 * Author URI:        https://profiles.wordpress.org/zeejay90/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       fusion64-low-stock-alerts
 * WC requires at least: 8.0
 * WC tested up to:   10.2
 *
 * @package Fusion64_Low_Stock_Alerts
 */

defined( 'ABSPATH' ) || exit;

define( 'F64LSA_VERSION', '1.0.2' );
define( 'F64LSA_OPTION', 'f64lsa_settings' );
define( 'F64LSA_CRON', 'f64lsa_daily_digest' );

add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

register_activation_hook( __FILE__, array( 'F64LSA_Plugin', 'schedule' ) );
register_deactivation_hook( __FILE__, array( 'F64LSA_Plugin', 'unschedule' ) );

/**
 * Main plugin class.
 */
final class F64LSA_Plugin {

	/**
	 * Boot hooks.
	 */
	public static function init() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_post_f64lsa_save', array( __CLASS__, 'save_settings' ) );
		add_action( 'admin_post_f64lsa_csv', array( __CLASS__, 'export_csv' ) );
		add_action( 'admin_post_f64lsa_send_now', array( __CLASS__, 'send_now' ) );
		add_action( F64LSA_CRON, array( __CLASS__, 'send_digest' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( __CLASS__, 'action_links' ) );

		if ( ! wp_next_scheduled( F64LSA_CRON ) ) {
			self::schedule();
		}

		require_once __DIR__ . '/includes/class-f64lsa-review-notice.php';
		F64LSA_Review_Notice::init();
	}

	/**
	 * Defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'      => 'yes',
			'recipients'   => get_option( 'admin_email' ),
			'threshold'    => '',
			'target_stock' => 20,
			'send_hour'    => 8,
			'skip_empty'   => 'yes',
		);
	}

	/**
	 * Settings merged with defaults.
	 *
	 * @return array
	 */
	public static function settings() {
		$saved = get_option( F64LSA_OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/**
	 * Schedule the daily digest at the configured hour (site time).
	 */
	public static function schedule() {
		self::unschedule();
		$s    = self::settings();
		$hour = min( 23, max( 0, (int) $s['send_hour'] ) );
		$next = new DateTime( 'today ' . sprintf( '%02d:00', $hour ), wp_timezone() );
		if ( $next->getTimestamp() <= time() ) {
			$next->modify( '+1 day' );
		}
		wp_schedule_event( $next->getTimestamp(), 'daily', F64LSA_CRON );
	}

	/**
	 * Remove the scheduled digest.
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( F64LSA_CRON );
	}

	/**
	 * Admin menu under WooCommerce.
	 */
	public static function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Low Stock', 'fusion64-low-stock-alerts' ),
			__( 'Low Stock', 'fusion64-low-stock-alerts' ),
			'manage_woocommerce',
			'f64lsa',
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Plugins screen link.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=f64lsa' ) ) . '">' . esc_html__( 'Low stock list', 'fusion64-low-stock-alerts' ) . '</a>' );
		return $links;
	}

	/**
	 * Low stock threshold for one product (product setting > plugin setting > store setting).
	 *
	 * @param WC_Product $product Product.
	 * @return int
	 */
	public static function threshold_for( $product ) {
		$own = $product->get_low_stock_amount();
		if ( '' !== $own && null !== $own ) {
			$threshold = (int) $own;
		} else {
			$s         = self::settings();
			$threshold = '' !== $s['threshold'] ? (int) $s['threshold'] : (int) get_option( 'woocommerce_notify_low_stock_amount', 2 );
		}
		/**
		 * Filter the low stock threshold for a product.
		 *
		 * @param int        $threshold Threshold.
		 * @param WC_Product $product   Product.
		 */
		return (int) apply_filters( 'f64lsa_threshold', $threshold, $product );
	}

	/**
	 * Columns shown in the list, the email and the CSV.
	 *
	 * @return array key => label
	 */
	public static function columns() {
		$columns = array(
			'name'      => __( 'Product', 'fusion64-low-stock-alerts' ),
			'sku'       => __( 'SKU', 'fusion64-low-stock-alerts' ),
			'stock'     => __( 'In stock', 'fusion64-low-stock-alerts' ),
			'threshold' => __( 'Low stock at', 'fusion64-low-stock-alerts' ),
			'reorder'   => __( 'Suggested reorder', 'fusion64-low-stock-alerts' ),
		);
		/**
		 * Filter the reorder list columns. Values are read from each item by key.
		 *
		 * @param array $columns key => label.
		 */
		return (array) apply_filters( 'f64lsa_columns', $columns );
	}

	/**
	 * Products and variations at or below their threshold.
	 *
	 * @return array[] rows: id, name, sku, stock, threshold, reorder, edit
	 */
	public static function get_low_stock_items() {
		$s      = self::settings();
		$target = max( 0, (int) $s['target_stock'] );
		$ids    = wc_get_products(
			array(
				'type'         => array( 'simple', 'variation' ),
				'manage_stock' => true,
				'status'       => array( 'publish', 'private' ),
				'limit'        => -1,
				'return'       => 'ids',
			)
		);
		$rows   = array();
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product || ! $product->managing_stock() ) {
				continue;
			}
			$stock     = (int) $product->get_stock_quantity();
			$threshold = self::threshold_for( $product );
			if ( $stock > $threshold ) {
				continue;
			}
			$parent_id = $product->get_parent_id();
			$rows[]    = array(
				'id'        => $id,
				'name'      => wp_strip_all_tags( $product->get_formatted_name() ),
				'sku'       => $product->get_sku(),
				'stock'     => $stock,
				'threshold' => $threshold,
				'reorder'   => max( 0, $target - $stock ),
				'edit'      => get_edit_post_link( $parent_id ? $parent_id : $id, 'raw' ),
			);
		}
		/**
		 * Filter the low stock items before they are sorted and shown.
		 *
		 * @param array[] $rows Items.
		 */
		$rows = (array) apply_filters( 'f64lsa_low_stock_items', $rows );
		usort(
			$rows,
			function ( $a, $b ) {
				return $a['stock'] <=> $b['stock'];
			}
		);
		return $rows;
	}

	/**
	 * Admin page: reorder list + settings.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$s     = self::settings();
		$rows  = self::get_low_stock_items();
		$next  = wp_next_scheduled( F64LSA_CRON );
		$notes = array(
			'saved' => __( 'Settings saved.', 'fusion64-low-stock-alerts' ),
			'sent'  => __( 'Digest email sent.', 'fusion64-low-stock-alerts' ),
			'none'  => __( 'Nothing is low on stock, so no email was sent.', 'fusion64-low-stock-alerts' ),
			'fail'  => __( 'The email could not be sent. Check that your site can send email (an SMTP plugin usually fixes this) and that a valid address is set below.', 'fusion64-low-stock-alerts' ),
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$notice = isset( $_GET['f64lsa'] ) ? sanitize_key( wp_unslash( $_GET['f64lsa'] ) ) : '';
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Low Stock', 'fusion64-low-stock-alerts' ); ?></h1>
			<?php if ( isset( $notes[ $notice ] ) ) : ?>
				<div class="notice <?php echo 'fail' === $notice ? 'notice-error' : 'notice-success'; ?> is-dismissible"><p><?php echo esc_html( $notes[ $notice ] ); ?></p></div>
			<?php endif; ?>

			<h2><?php echo esc_html( sprintf( /* translators: %d: number of items */ _n( '%d item to reorder', '%d items to reorder', count( $rows ), 'fusion64-low-stock-alerts' ), count( $rows ) ) ); ?></h2>
			<p>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=f64lsa_csv' ), 'f64lsa_csv' ) ); ?>"><?php esc_html_e( 'Download CSV', 'fusion64-low-stock-alerts' ); ?></a>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=f64lsa_send_now' ), 'f64lsa_send_now' ) ); ?>"><?php esc_html_e( 'Send digest now', 'fusion64-low-stock-alerts' ); ?></a>
			</p>
			<?php $columns = self::columns(); ?>
			<table class="widefat striped">
				<thead><tr>
				<?php foreach ( $columns as $label ) : ?>
					<th><?php echo esc_html( $label ); ?></th>
				<?php endforeach; ?>
				</tr></thead>
				<tbody>
				<?php if ( ! $rows ) : ?>
					<tr><td colspan="<?php echo esc_attr( count( $columns ) ); ?>"><?php esc_html_e( 'Nothing is low on stock.', 'fusion64-low-stock-alerts' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $rows as $r ) : ?>
					<tr>
					<?php foreach ( array_keys( $columns ) as $key ) : ?>
						<?php $value = isset( $r[ $key ] ) ? $r[ $key ] : ''; ?>
						<td>
						<?php if ( 'name' === $key ) : ?>
							<a href="<?php echo esc_url( $r['edit'] ); ?>"><?php echo esc_html( $value ); ?></a>
						<?php elseif ( 'stock' === $key && (int) $value <= 0 ) : ?>
							<strong style="color:#b32d2e"><?php echo esc_html( $value ); ?></strong>
						<?php else : ?>
							<?php echo esc_html( $value ); ?>
						<?php endif; ?>
						</td>
					<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php
			/**
			 * Fires after the reorder list table.
			 *
			 * @param array[] $rows Items.
			 */
			do_action( 'f64lsa_after_table', $rows );
			?>

			<h2 style="margin-top:2em"><?php esc_html_e( 'Daily email settings', 'fusion64-low-stock-alerts' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="f64lsa_save" />
				<?php wp_nonce_field( 'f64lsa_save' ); ?>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><?php esc_html_e( 'Daily email', 'fusion64-low-stock-alerts' ); ?></th>
						<td><label><input type="checkbox" name="enabled" value="yes" <?php checked( 'yes', $s['enabled'] ); ?> /> <?php esc_html_e( 'Send one email a day with everything that is low or out of stock', 'fusion64-low-stock-alerts' ); ?></label>
						<p class="description"><?php echo $next ? esc_html( sprintf( /* translators: %s: date */ __( 'Next email: %s', 'fusion64-low-stock-alerts' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $next ) ) ) : ''; ?></p></td></tr>
					<tr><th scope="row"><label for="f64lsa_recipients"><?php esc_html_e( 'Send to', 'fusion64-low-stock-alerts' ); ?></label></th>
						<td><input type="text" id="f64lsa_recipients" name="recipients" value="<?php echo esc_attr( $s['recipients'] ); ?>" class="regular-text" />
						<p class="description"><?php esc_html_e( 'Separate several addresses with commas.', 'fusion64-low-stock-alerts' ); ?></p></td></tr>
					<tr><th scope="row"><label for="f64lsa_hour"><?php esc_html_e( 'Send at', 'fusion64-low-stock-alerts' ); ?></label></th>
						<td><select id="f64lsa_hour" name="send_hour">
						<?php for ( $h = 0; $h < 24; $h++ ) : ?>
							<option value="<?php echo esc_attr( $h ); ?>" <?php selected( (int) $s['send_hour'], $h ); ?>><?php echo esc_html( sprintf( '%02d:00', $h ) ); ?></option>
						<?php endfor; ?>
						</select> <?php esc_html_e( '(site time)', 'fusion64-low-stock-alerts' ); ?></td></tr>
					<tr><th scope="row"><label for="f64lsa_threshold"><?php esc_html_e( 'Low stock threshold', 'fusion64-low-stock-alerts' ); ?></label></th>
						<td><input type="number" min="0" id="f64lsa_threshold" name="threshold" value="<?php echo esc_attr( $s['threshold'] ); ?>" class="small-text" />
						<p class="description"><?php esc_html_e( 'Leave empty to use the WooCommerce setting. A threshold set on a product always wins.', 'fusion64-low-stock-alerts' ); ?></p></td></tr>
					<tr><th scope="row"><label for="f64lsa_target"><?php esc_html_e( 'Reorder up to', 'fusion64-low-stock-alerts' ); ?></label></th>
						<td><input type="number" min="0" id="f64lsa_target" name="target_stock" value="<?php echo esc_attr( $s['target_stock'] ); ?>" class="small-text" />
						<p class="description"><?php esc_html_e( 'Suggested reorder = this number minus current stock.', 'fusion64-low-stock-alerts' ); ?></p></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Quiet days', 'fusion64-low-stock-alerts' ); ?></th>
						<td><label><input type="checkbox" name="skip_empty" value="yes" <?php checked( 'yes', $s['skip_empty'] ); ?> /> <?php esc_html_e( "Don't send an email when nothing is low", 'fusion64-low-stock-alerts' ); ?></label></td></tr>
					<?php
					/**
					 * Fires inside the settings table so extensions can add rows.
					 */
					do_action( 'f64lsa_settings_rows' );
					?>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Save settings (admin-post).
	 */
	public static function save_settings() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'fusion64-low-stock-alerts' ) );
		}
		check_admin_referer( 'f64lsa_save' );
		$emails = array();
		$raw    = isset( $_POST['recipients'] ) ? sanitize_text_field( wp_unslash( $_POST['recipients'] ) ) : '';
		foreach ( explode( ',', $raw ) as $email ) {
			$email = sanitize_email( trim( $email ) );
			if ( is_email( $email ) ) {
				$emails[] = $email;
			}
		}
		$threshold = isset( $_POST['threshold'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['threshold'] ) ) ) : '';
		update_option(
			F64LSA_OPTION,
			array(
				'enabled'      => empty( $_POST['enabled'] ) ? 'no' : 'yes',
				'recipients'   => implode( ', ', $emails ),
				'threshold'    => '' === $threshold ? '' : (string) absint( $threshold ),
				'target_stock' => isset( $_POST['target_stock'] ) ? absint( wp_unslash( $_POST['target_stock'] ) ) : 20,
				'send_hour'    => isset( $_POST['send_hour'] ) ? min( 23, absint( wp_unslash( $_POST['send_hour'] ) ) ) : 8,
				'skip_empty'   => empty( $_POST['skip_empty'] ) ? 'no' : 'yes',
			)
		);
		/**
		 * Fires after settings are saved (nonce and capability already checked).
		 */
		do_action( 'f64lsa_save_settings' );
		self::schedule();
		wp_safe_redirect( admin_url( 'admin.php?page=f64lsa&f64lsa=saved' ) );
		exit;
	}

	/**
	 * Send the digest now (admin-post).
	 */
	public static function send_now() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'fusion64-low-stock-alerts' ) );
		}
		check_admin_referer( 'f64lsa_send_now' );
		$result = self::send_digest( true );
		wp_safe_redirect( admin_url( 'admin.php?page=f64lsa&f64lsa=' . $result ) );
		exit;
	}

	/**
	 * Build and send the digest email.
	 *
	 * @param bool $manual Triggered by the button.
	 * @return string sent|none|fail|off
	 */
	public static function send_digest( $manual = false ) {
		$s = self::settings();
		if ( ! $manual && 'yes' !== $s['enabled'] ) {
			return 'off';
		}
		$rows = self::get_low_stock_items();
		if ( ! $rows && ( $manual || 'yes' === $s['skip_empty'] ) ) {
			return 'none';
		}
		$to = array_filter( array_map( 'trim', explode( ',', (string) $s['recipients'] ) ), 'is_email' );
		if ( ! $to ) {
			return 'fail';
		}
		$subject = sprintf(
			/* translators: 1: site name, 2: number of items */
			__( '[%1$s] %2$d products are low on stock', 'fusion64-low-stock-alerts' ),
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			count( $rows )
		);
		$html  = '<h2>' . esc_html__( 'Low stock today', 'fusion64-low-stock-alerts' ) . '</h2>';
		$html .= '<table cellpadding="6" cellspacing="0" border="1" style="border-collapse:collapse;border-color:#ddd">';
		$columns = self::columns();
		$html   .= '<tr>';
		foreach ( $columns as $label ) {
			$html .= '<th align="left">' . esc_html( $label ) . '</th>';
		}
		$html .= '</tr>';
		foreach ( $rows as $r ) {
			$html .= '<tr>';
			foreach ( array_keys( $columns ) as $key ) {
				$value = isset( $r[ $key ] ) ? $r[ $key ] : '';
				$html .= 'name' === $key
					? '<td><a href="' . esc_url( $r['edit'] ) . '">' . esc_html( $value ) . '</a></td>'
					: '<td>' . esc_html( $value ) . '</td>';
			}
			$html .= '</tr>';
		}
		$html .= '</table><p><a href="' . esc_url( admin_url( 'admin.php?page=f64lsa' ) ) . '">' . esc_html__( 'Open the full reorder list', 'fusion64-low-stock-alerts' ) . '</a></p>';

		if ( ! wp_mail( $to, $subject, $html, array( 'Content-Type: text/html; charset=UTF-8' ) ) ) {
			return 'fail';
		}
		F64LSA_Review_Notice::increment();
		return 'sent';
	}

	/**
	 * CSV export (admin-post).
	 */
	public static function export_csv() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'fusion64-low-stock-alerts' ) );
		}
		check_admin_referer( 'f64lsa_csv' );
		$rows = self::get_low_stock_items();
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=low-stock-' . gmdate( 'Y-m-d' ) . '.csv' );
		$columns = self::columns();
		$lines   = array( array_merge( array( 'Product ID' ), array_values( $columns ) ) );
		foreach ( $rows as $r ) {
			$line = array( $r['id'] );
			foreach ( array_keys( $columns ) as $key ) {
				$line[] = isset( $r[ $key ] ) ? $r[ $key ] : '';
			}
			$lines[] = $line;
		}
		foreach ( $lines as $line ) {
			$cells = array_map(
				function ( $cell ) {
					$cell = (string) $cell;
					if ( preg_match( '/^[=+\-@]/', $cell ) ) {
						$cell = "'" . $cell; // Prevent formula injection in spreadsheets.
					}
					return '"' . str_replace( '"', '""', $cell ) . '"';
				},
				$line
			);
			echo implode( ',', $cells ) . "\r\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV output, cells quoted above.
		}
		exit;
	}
}

add_action( 'plugins_loaded', array( 'F64LSA_Plugin', 'init' ) );
