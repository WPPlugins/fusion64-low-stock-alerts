<?php
/**
 * A dismissible admin notice asking for a WordPress.org review,
 * shown only after the plugin has done real work for the store.
 *
 * @package Fusion64_Low_Stock_Alerts
 */

defined( 'ABSPATH' ) || exit;

/**
 * Review request notice.
 */
final class F64LSA_Review_Notice {

	const SLUG        = 'fusion64-low-stock-alerts';
	const PREFIX      = 'f64lsa';
	const MIN_DAYS    = 3;
	const SNOOZE_DAYS = 14;

	/**
	 * Boot hooks.
	 */
	public static function init() {
		add_action( 'admin_notices', array( __CLASS__, 'render' ) );
		add_action( 'admin_post_' . self::PREFIX . '_review', array( __CLASS__, 'handle' ) );
	}

	/**
	 * Plugin stats (installed time, usage counter).
	 *
	 * @return array
	 */
	public static function stats() {
		$stats = get_option( self::PREFIX . '_stats', array() );
		$stats = is_array( $stats ) ? $stats : array();
		if ( empty( $stats['installed'] ) ) {
			$stats['installed'] = time();
			update_option( self::PREFIX . '_stats', $stats, false );
		}
		return wp_parse_args( $stats, array( 'count' => 0 ) );
	}

	/**
	 * Add one to the usage counter.
	 */
	public static function increment() {
		$stats          = self::stats();
		$stats['count'] = (int) $stats['count'] + 1;
		update_option( self::PREFIX . '_stats', $stats, false );
	}

	/**
	 * Usage count needed before asking.
	 *
	 * @return int
	 */
	public static function threshold() {
		return 1;
	}

	/**
	 * Notice text.
	 *
	 * @param int $count Usage count.
	 * @return string
	 */
	public static function message( $count ) {
		return sprintf(
			/* translators: %d: number of daily emails sent */
			_n( 'Fusion64 Low Stock Alerts has sent you %d low-stock email.', 'Fusion64 Low Stock Alerts has sent you %d low-stock emails.', $count, 'fusion64-low-stock-alerts' ) . ' ' . __( 'If it is useful to you, would you leave a quick review on WordPress.org? It helps other store owners find it.', 'fusion64-low-stock-alerts' ),
			$count
		);
	}

	/**
	 * Whether to show the notice to the current user on the current screen.
	 *
	 * @return bool
	 */
	public static function should_show() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return false;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins', 'woocommerce_page_f64lsa' ), true ) ) {
			return false;
		}
		$stats = self::stats();
		if ( (int) $stats['count'] < self::threshold() || time() - (int) $stats['installed'] < self::MIN_DAYS * DAY_IN_SECONDS ) {
			return false;
		}
		$state = get_user_meta( get_current_user_id(), self::PREFIX . '_review', true );
		if ( 'done' === $state ) {
			return false;
		}
		return ! ( is_numeric( $state ) && time() < (int) $state );
	}

	/**
	 * Action URL.
	 *
	 * @param string $choice review|later|never.
	 * @return string
	 */
	private static function url( $choice ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::PREFIX . '_review&choice=' . $choice ), self::PREFIX . '_review' );
	}

	/**
	 * Output the notice.
	 */
	public static function render() {
		if ( ! self::should_show() ) {
			return;
		}
		$stats = self::stats();
		?>
		<div class="notice notice-info">
			<p><?php echo esc_html( self::message( (int) $stats['count'] ) ); ?></p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( self::url( 'review' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Leave a review', 'fusion64-low-stock-alerts' ); ?></a>
				<a class="button" href="<?php echo esc_url( self::url( 'later' ) ); ?>"><?php esc_html_e( 'Maybe later', 'fusion64-low-stock-alerts' ); ?></a>
				<a class="button-link" style="margin-left:8px" href="<?php echo esc_url( self::url( 'never' ) ); ?>"><?php esc_html_e( "Don't ask again", 'fusion64-low-stock-alerts' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Handle a button click.
	 */
	public static function handle() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'fusion64-low-stock-alerts' ) );
		}
		check_admin_referer( self::PREFIX . '_review' );
		$choice = isset( $_GET['choice'] ) ? sanitize_key( wp_unslash( $_GET['choice'] ) ) : '';
		$user   = get_current_user_id();

		if ( 'later' === $choice ) {
			update_user_meta( $user, self::PREFIX . '_review', time() + self::SNOOZE_DAYS * DAY_IN_SECONDS );
		} else {
			update_user_meta( $user, self::PREFIX . '_review', 'done' );
		}

		if ( 'review' === $choice ) {
			// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- fixed wordpress.org URL.
			wp_redirect( 'https://wordpress.org/support/plugin/' . self::SLUG . '/reviews/#new-post' );
			exit;
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}
}
