<?php
/**
 * Re-allow a coupon for a customer: lists who used a coupon and releases their uses.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Promo_Controller_Coupon_Usage {
	const ACTION     = 'promoctl_reallow_coupon';
	const NONCE      = 'promoctl_reallow_coupon';
	const NOTICE_ARG = 'promoctl_reallow';
	const MAX_ROWS   = 200;

	/** @var string[] Forms printed after the coupon form; the coupon screen is already inside a form. */
	private static $forms = array();

	public static function init() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		add_action( 'add_meta_boxes_shop_coupon', array( __CLASS__, 'add_meta_box' ) );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_footer', array( __CLASS__, 'print_forms' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
	}

	public static function add_meta_box( $post ) {
		if ( ! $post || 'auto-draft' === $post->post_status ) {
			return;
		}

		add_meta_box(
			'promoctl_coupon_usage',
			__( 'Usage by customer', 'promo-controller' ),
			array( __CLASS__, 'render' ),
			'shop_coupon',
			'normal',
			'default'
		);
	}

	/** @return int[] Uses per customer (user id or email), most uses first. */
	private static function usage( $coupon ) {
		$counts = array_count_values( array_map( 'strval', (array) $coupon->get_used_by() ) );
		arsort( $counts );

		return $counts;
	}

	/** Forms are printed outside the coupon form (see print_forms); buttons and fields point to them. */
	private static function action_form( $coupon_id, $customer, $mode, $label, $class = 'button' ) {
		$id = 'promoctl-reallow-' . count( self::$forms );

		self::$forms[] = '<form id="' . esc_attr( $id ) . '" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">'
			. '<input type="hidden" name="coupon_id" value="' . esc_attr( $coupon_id ) . '">'
			. '<input type="hidden" name="customer" value="' . esc_attr( $customer ) . '">'
			. '<input type="hidden" name="mode" value="' . esc_attr( $mode ) . '">'
			. '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( self::NONCE . '_' . $coupon_id ) ) . '">'
			. '</form>';

		return '<button type="submit" form="' . esc_attr( $id ) . '" class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button>';
	}

	public static function print_forms() {
		echo implode( '', self::$forms ); // phpcs:ignore WordPress.Security.EscapeOutput
	}

	public static function render( $post ) {
		$coupon = new WC_Coupon( $post->ID );
		$usage  = self::usage( $coupon );

		if ( ! $usage ) {
			echo '<p>' . esc_html__( 'This coupon has not been used by anyone yet.', 'promo-controller' ) . '</p>';
			return;
		}

		$shown = array_slice( $usage, 0, self::MAX_ROWS, true );
		$ids   = array_filter( array_map( 'strval', array_keys( $shown ) ), 'ctype_digit' );
		$users = array();

		if ( $ids ) {
			foreach ( get_users( array( 'include' => array_map( 'intval', $ids ), 'fields' => array( 'ID', 'display_name', 'user_email' ) ) ) as $user ) {
				$users[ (string) $user->ID ] = $user;
			}
		}

		echo '<p>' . esc_html__( 'Re-allowing a customer removes their uses from the list of users of this coupon, so they can use it again. The coupon total usage count is not changed.', 'promo-controller' ) . '</p>';
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Customer', 'promo-controller' ) . '</th><th>' . esc_html__( 'Uses', 'promo-controller' ) . '</th><th></th></tr></thead><tbody>';

		foreach ( $shown as $customer => $count ) {
			$customer = (string) $customer;

			if ( isset( $users[ $customer ] ) ) {
				$link = get_edit_user_link( (int) $customer );
				$name = '<a href="' . esc_url( $link ) . '">' . esc_html( $users[ $customer ]->display_name ) . '</a> <span class="description">' . esc_html( $users[ $customer ]->user_email ) . '</span>';
			} elseif ( ctype_digit( $customer ) ) {
				/* translators: %s: user ID. */
				$name = esc_html( sprintf( __( 'Deleted user #%s', 'promo-controller' ), $customer ) );
			} else {
				$name = esc_html( $customer ) . ' <span class="description">' . esc_html__( '(guest)', 'promo-controller' ) . '</span>';
			}

			echo '<tr><td>' . $name . '</td><td>' . esc_html( number_format_i18n( $count ) ) . '</td><td>'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo self::action_form( $post->ID, $customer, 'one', __( 'Re-allow one use', 'promo-controller' ) ); // phpcs:ignore WordPress.Security.EscapeOutput

			if ( $count > 1 ) {
				echo ' ' . self::action_form( $post->ID, $customer, 'all', __( 'Re-allow all uses', 'promo-controller' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
			}

			echo '</td></tr>';
		}

		echo '</tbody></table>';

		if ( count( $usage ) > self::MAX_ROWS ) {
			/* translators: 1: number of customers shown, 2: total customers. */
			echo '<p class="description">' . esc_html( sprintf( __( 'Showing %1$s of %2$s customers.', 'promo-controller' ), number_format_i18n( self::MAX_ROWS ), number_format_i18n( count( $usage ) ) ) ) . '</p>';
		}

		// Release a customer by user ID or email, including ones beyond the list.
		self::$forms[] = '<form id="promoctl-reallow-manual" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">'
			. '<input type="hidden" name="coupon_id" value="' . esc_attr( $post->ID ) . '">'
			. '<input type="hidden" name="mode" value="all">'
			. '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( self::NONCE . '_' . $post->ID ) ) . '">'
			. '</form>';

		echo '<p style="margin-top:12px;"><label for="promoctl_reallow_customer"><strong>' . esc_html__( 'Re-allow by user ID or email', 'promo-controller' ) . '</strong></label> '
			. '<input type="text" id="promoctl_reallow_customer" name="customer" form="promoctl-reallow-manual" class="regular-text" required> '
			. '<button type="submit" form="promoctl-reallow-manual" class="button">' . esc_html__( 'Re-allow all uses', 'promo-controller' ) . '</button></p>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	public static function handle() {
		$coupon_id = isset( $_POST['coupon_id'] ) ? absint( $_POST['coupon_id'] ) : 0;

		check_admin_referer( self::NONCE . '_' . $coupon_id );

		if ( ! $coupon_id || 'shop_coupon' !== get_post_type( $coupon_id ) || ! current_user_can( 'edit_post', $coupon_id ) ) {
			wp_die( esc_html__( 'You are not allowed to edit this coupon.', 'promo-controller' ), '', array( 'response' => 403 ) );
		}

		$customer = isset( $_POST['customer'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['customer'] ) ) ) : '';
		$all      = isset( $_POST['mode'] ) && 'all' === $_POST['mode'];
		$released = 0;
		$coupon   = new WC_Coupon( $coupon_id );

		if ( '' !== $customer ) {
			if ( is_email( $customer ) ) {
				$customer = strtolower( $customer );
			}

			$usage = self::usage( $coupon );
			$count = 0;

			// Customers with an account are stored by user ID, so an email also matches the account that owns it.
			$account = is_email( $customer ) ? get_user_by( 'email', $customer ) : false;
			$account = $account ? (string) $account->ID : '';

			// Emails are stored as typed at checkout, so match them regardless of case.
			foreach ( $usage as $stored => $uses ) {
				if ( (string) $stored === $customer || ( '' !== $account && (string) $stored === $account ) || ( is_email( $customer ) && strtolower( (string) $stored ) === $customer ) ) {
					$count = $all ? $uses : 1;
					$key   = (string) $stored;
					break;
				}
			}

			if ( $count ) {
				global $wpdb;

				// One meta row per use; delete only the requested number of them.
				$meta_ids = $wpdb->get_col( $wpdb->prepare(
					"SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = '_used_by' AND meta_value = %s ORDER BY meta_id LIMIT %d",
					$coupon_id,
					$key,
					$count
				) );

				foreach ( $meta_ids as $meta_id ) {
					if ( delete_metadata_by_mid( 'post', (int) $meta_id ) ) {
						++$released;
					}
				}

				clean_post_cache( $coupon_id );
			}
		}

		wp_safe_redirect( add_query_arg( self::NOTICE_ARG, $released, get_edit_post_link( $coupon_id, 'url' ) ) );
		exit;
	}

	public static function notice() {
		if ( ! isset( $_GET[ self::NOTICE_ARG ] ) || 'shop_coupon' !== get_current_screen()->post_type ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}

		$released = absint( $_GET[ self::NOTICE_ARG ] ); // phpcs:ignore WordPress.Security.NonceVerification

		if ( $released ) {
			/* translators: %s: number of uses released. */
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( _n( '%s use of this coupon was re-allowed.', '%s uses of this coupon were re-allowed.', $released, 'promo-controller' ), number_format_i18n( $released ) ) ) . '</p></div>';
		} else {
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'No matching customer was found for this coupon.', 'promo-controller' ) . '</p></div>';
		}
	}
}

add_action( 'plugins_loaded', array( 'Promo_Controller_Coupon_Usage', 'init' ), 20 );
