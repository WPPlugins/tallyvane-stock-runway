<?php
/**
 * Optional Reorder Desk: a seasonal stock forecast, purchase orders per supplier and daily reorder
 * alerts, from the Tallyvane Reorder Desk service. Off until the shop manager connects it on the
 * Reorder Desk tab. Only products, stock, costs, suppliers and weekly units sold are sent; never
 * customer data.
 *
 * @package TallyvaneStockRunway
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reorder Desk client.
 */
class TVSR_Desk {

	const SERVICE = 'https://reorder-desk.nerolabs.workers.dev';
	const OPTION  = 'tvsr_desk';
	const LAST    = 'tvsr_desk_last';
	const HOOK    = 'tvsr_desk_daily';
	const WEEKS   = 104;
	const SHOW    = 200;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'cron' ) );
		add_action( 'admin_init', array( __CLASS__, 'ensure_daily' ) );
		add_action( 'woocommerce_product_options_inventory_product_data', array( __CLASS__, 'product_fields' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save_product_fields' ) );
		add_action( 'admin_post_tvsr_desk_connect', array( __CLASS__, 'connect' ) );
		add_action( 'admin_post_tvsr_desk_run', array( __CLASS__, 'run_now' ) );
		add_action( 'admin_post_tvsr_desk_alerts', array( __CLASS__, 'save_alerts' ) );
		add_action( 'admin_post_tvsr_desk_test', array( __CLASS__, 'test_alert' ) );
		add_action( 'admin_post_tvsr_desk_po_csv', array( __CLASS__, 'po_csv' ) );
		add_action( 'admin_post_tvsr_desk_po_send', array( __CLASS__, 'po_send' ) );
		add_action( 'admin_post_tvsr_desk_disconnect', array( __CLASS__, 'disconnect' ) );
	}

	/**
	 * Stored connection.
	 *
	 * @return array
	 */
	public static function conn() {
		$c = get_option( self::OPTION, array() );
		return is_array( $c ) ? $c : array();
	}

	/**
	 * Whether this shop is connected.
	 *
	 * @return bool
	 */
	public static function connected() {
		$c = self::conn();
		return ! empty( $c['token'] );
	}

	/**
	 * Calls the service.
	 *
	 * @param string     $method  GET or POST.
	 * @param string     $path    Path such as /v1/status.
	 * @param array|null $data    Body.
	 * @param int        $timeout Seconds.
	 * @return array { ok: bool, status: int, body: array, error: string }
	 */
	public static function api( $method, $path, $data = null, $timeout = 20 ) {
		$c    = self::conn();
		$args = array(
			'method'  => $method,
			'timeout' => $timeout,
			'headers' => array( 'content-type' => 'application/json' ),
		);
		if ( ! empty( $c['token'] ) ) {
			$args['headers']['authorization'] = 'Bearer ' . $c['token'];
		}
		if ( null !== $data ) {
			$args['body'] = wp_json_encode( $data );
		}
		$res = wp_remote_request( self::SERVICE . $path, $args );
		if ( is_wp_error( $res ) ) {
			return array(
				'ok'     => false,
				'status' => 0,
				'body'   => array(),
				'error'  => __( 'Could not reach Reorder Desk. Check that your site can make outgoing connections, then try again.', 'tallyvane-stock-runway' ),
			);
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$body = is_array( $body ) ? $body : array();
		return array(
			'ok'     => $code >= 200 && $code < 300,
			'status' => $code,
			'body'   => $body,
			'error'  => isset( $body['error'] ) ? (string) $body['error'] : '',
		);
	}

	/**
	 * Stops the request unless the user may manage the shop.
	 */
	private static function guard() {
		if ( ! current_user_can( TVSR_Admin::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'tallyvane-stock-runway' ) );
		}
	}

	/**
	 * Back to the Reorder Desk tab with a message.
	 *
	 * @param string $msg Message text.
	 * @param bool   $bad Error.
	 */
	private static function back( $msg, $bad = false ) {
		set_transient(
			'tvsr_desk_notice_' . get_current_user_id(),
			array(
				'msg' => $msg,
				'bad' => $bad,
			),
			120
		);
		wp_safe_redirect( admin_url( 'admin.php?page=tvsr&tab=desk' ) );
		exit;
	}

	// ---------- supplier fields on the product's Inventory tab ----------

	/**
	 * Supplier fields.
	 */
	public static function product_fields() {
		echo '<div class="options_group">';
		woocommerce_wp_text_input(
			array(
				'id'          => '_tvsr_supplier',
				'label'       => __( 'Supplier', 'tallyvane-stock-runway' ),
				'desc_tip'    => true,
				'description' => __( 'Used by Stock Runway\'s Reorder Desk to group this product into a purchase order.', 'tallyvane-stock-runway' ),
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'    => '_tvsr_supplier_email',
				'label' => __( 'Supplier email', 'tallyvane-stock-runway' ),
				'type'  => 'email',
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'                => '_tvsr_lead_days',
				'label'             => __( 'Lead time (days)', 'tallyvane-stock-runway' ),
				'type'              => 'number',
				'desc_tip'          => true,
				'description'       => __( 'Days from ordering to stock arriving. Leave empty to use the setting for all products.', 'tallyvane-stock-runway' ),
				'custom_attributes' => array(
					'min'  => '0',
					'step' => '1',
				),
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'                => '_tvsr_pack',
				'label'             => __( 'Order in packs of', 'tallyvane-stock-runway' ),
				'type'              => 'number',
				'custom_attributes' => array(
					'min'  => '1',
					'step' => '1',
				),
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'                => '_tvsr_moq',
				'label'             => __( 'Minimum order', 'tallyvane-stock-runway' ),
				'type'              => 'number',
				'custom_attributes' => array(
					'min'  => '0',
					'step' => '1',
				),
			)
		);
		echo '</div>';
	}

	/**
	 * Saves the supplier fields (WooCommerce has already checked the product form nonce).
	 *
	 * @param WC_Product $product Product.
	 */
	public static function save_product_fields( $product ) {
		if ( ! current_user_can( 'edit_product', $product->get_id() ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce checks the product edit nonce before this hook.
		$text = isset( $_POST['_tvsr_supplier'] ) ? sanitize_text_field( wp_unslash( $_POST['_tvsr_supplier'] ) ) : '';
		$mail = isset( $_POST['_tvsr_supplier_email'] ) ? sanitize_email( wp_unslash( $_POST['_tvsr_supplier_email'] ) ) : '';
		$nums = array();
		foreach ( array( '_tvsr_lead_days', '_tvsr_pack', '_tvsr_moq' ) as $key ) {
			$raw          = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
			$nums[ $key ] = '' === $raw ? '' : (string) max( 0, (int) $raw );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$product->update_meta_data( '_tvsr_supplier', $text );
		$product->update_meta_data( '_tvsr_supplier_email', is_email( $mail ) ? $mail : '' );
		foreach ( $nums as $key => $v ) {
			$product->update_meta_data( $key, $v );
		}
	}

	// ---------- data sent to the service ----------

	/**
	 * Units sold per product or variation ID in each of the last WEEKS complete weeks (Monday to Sunday,
	 * shop time), oldest first. Same counting rules as the Runway report.
	 *
	 * @return array { weeks: array<int, float[]>, monday: int }
	 */
	public static function weekly_sales() {
		$tz     = wp_timezone();
		$monday = ( new DateTimeImmutable( 'now', $tz ) )->modify( 'monday this week' )->setTime( 0, 0 )->getTimestamp();
		$from   = $monday - self::WEEKS * WEEK_IN_SECONDS;
		$weeks  = array();
		$status = array();
		foreach ( wc_get_is_paid_statuses() as $s ) {
			$status[] = 'wc-' . $s;
		}
		$page = 1;
		do {
			$orders = wc_get_orders(
				array(
					'type'         => 'shop_order',
					'status'       => $status,
					'date_created' => $from . '...' . ( $monday - 1 ),
					'limit'        => 200,
					'paged'        => $page,
					'orderby'      => 'date',
					'order'        => 'ASC',
				)
			);
			foreach ( $orders as $order ) {
				$created = $order->get_date_created();
				$ts      = $created ? $created->getTimestamp() : 0;
				$idx     = (int) floor( ( $ts - $from ) / WEEK_IN_SECONDS );
				if ( $idx < 0 || $idx >= self::WEEKS ) {
					continue;
				}
				foreach ( $order->get_items() as $item_id => $item ) {
					if ( ! is_callable( array( $item, 'get_product_id' ) ) ) {
						continue;
					}
					$qty = (float) $item->get_quantity() + (float) $order->get_qty_refunded_for_item( $item_id );
					if ( $qty <= 0 ) {
						continue;
					}
					foreach ( array_filter( array( (int) $item->get_product_id(), (int) $item->get_variation_id() ) ) as $id ) {
						if ( ! isset( $weeks[ $id ] ) ) {
							$weeks[ $id ] = array_fill( 0, self::WEEKS, 0 );
						}
						$weeks[ $id ][ $idx ] += $qty;
					}
				}
			}
			++$page;
		} while ( count( $orders ) === 200 );
		return array(
			'weeks'  => $weeks,
			'monday' => $monday,
		);
	}

	/**
	 * A product's meta, or its parent's for a variation.
	 *
	 * @param WC_Product $product Product.
	 * @param string     $key     Meta key.
	 * @return string
	 */
	private static function meta( $product, $key ) {
		$v = (string) $product->get_meta( $key, true );
		if ( '' === $v && $product->is_type( 'variation' ) ) {
			$parent = wc_get_product( $product->get_parent_id() );
			$v      = $parent ? (string) $parent->get_meta( $key, true ) : '';
		}
		return $v;
	}

	/**
	 * Products as the service expects them.
	 *
	 * @return array
	 */
	public static function payload_products() {
		$report = TVSR_Report::get( true );
		$sales  = self::weekly_sales();
		$empty  = array_fill( 0, self::WEEKS, 0 );
		$out    = array();
		foreach ( $report['rows'] as $r ) {
			$product = wc_get_product( $r['id'] );
			if ( ! $product ) {
				continue;
			}
			$w = isset( $sales['weeks'][ $r['id'] ] ) ? $sales['weeks'][ $r['id'] ] : $empty;
			if ( $product->is_type( 'variable' ) ) {
				// Variations with their own stock have their own row, so take them off the parent.
				foreach ( $product->get_children() as $child_id ) {
					$child = wc_get_product( $child_id );
					if ( $child && true === $child->get_manage_stock() && isset( $sales['weeks'][ $child_id ] ) ) {
						foreach ( $sales['weeks'][ $child_id ] as $i => $q ) {
							$w[ $i ] = max( 0, $w[ $i ] - $q );
						}
					}
				}
			}
			$lead  = self::meta( $product, '_tvsr_lead_days' );
			$out[] = array(
				'id'             => (int) $r['id'],
				'sku'            => (string) $r['sku'],
				'name'           => (string) $r['name'],
				'stock'          => (float) $r['stock'],
				'unit_cost'      => 'cost' === $r['basis'] ? (float) $r['unit_value'] : 0,
				'supplier'       => self::meta( $product, '_tvsr_supplier' ),
				'supplier_email' => self::meta( $product, '_tvsr_supplier_email' ),
				'lead_days'      => '' === $lead ? null : (int) $lead,
				'pack'           => max( 1, (int) self::meta( $product, '_tvsr_pack' ) ),
				'moq'            => (int) self::meta( $product, '_tvsr_moq' ),
				'weeks'          => array_values( $w ),
			);
		}
		return $out;
	}

	/**
	 * Runs a forecast and stores it.
	 *
	 * @param bool $alert Ask the service to send the daily alert (Pro only, once a day).
	 * @return array { ok, message }
	 */
	public static function run( $alert ) {
		$s = TVSR_Report::settings();
		$r = self::api(
			'POST',
			'/v1/forecast',
			array(
				'today'          => wp_date( 'Y-m-d' ),
				'plugin_version' => TVSR_VERSION,
				'alert'          => (bool) $alert,
				'settings'       => array(
					'lead_days'   => (int) $s['lead_days'],
					'safety_days' => (int) $s['safety_days'],
					'cover_days'  => (int) $s['cover_days'],
					'soon_days'   => (int) $s['soon_days'],
				),
				'products'       => self::payload_products(),
			),
			90
		);
		if ( ! $r['ok'] ) {
			return array(
				'ok'      => false,
				'message' => $r['error'] ? $r['error'] : __( 'Reorder Desk did not answer. Try again in a minute.', 'tallyvane-stock-runway' ),
			);
		}
		$keep = array(
			'time'            => time(),
			'plan'            => isset( $r['body']['plan'] ) ? (string) $r['body']['plan'] : 'free',
			'message'         => isset( $r['body']['message'] ) ? (string) $r['body']['message'] : '',
			'rows'            => isset( $r['body']['rows'] ) && is_array( $r['body']['rows'] ) ? $r['body']['rows'] : array(),
			'purchase_orders' => isset( $r['body']['purchase_orders'] ) && is_array( $r['body']['purchase_orders'] ) ? $r['body']['purchase_orders'] : array(),
			'summary'         => isset( $r['body']['summary'] ) && is_array( $r['body']['summary'] ) ? $r['body']['summary'] : array(),
		);
		update_option( self::LAST, $keep, false );
		// An alert that went nowhere counts as a failed daily run.
		$a = isset( $r['body']['alert'] ) && is_array( $r['body']['alert'] ) ? array_filter( $r['body']['alert'], 'is_string' ) : array();
		if ( $a && ! array_intersect( $a, array( 'sent', 'preview' ) ) ) {
			return array(
				'ok'      => false,
				'message' => reset( $a ),
			);
		}
		return array(
			'ok'      => true,
			'message' => __( 'Forecast updated.', 'tallyvane-stock-runway' ) . ( $keep['message'] ? ' ' . $keep['message'] : '' ),
		);
	}

	/**
	 * Switching the plugin off clears the daily run, so put it back when the shop is still connected.
	 */
	public static function ensure_daily() {
		if ( self::connected() && ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		}
	}

	/**
	 * Daily run: keeps the forecast fresh; on Pro the service also sends the reorder alert.
	 * If it fails, or the alert could not be sent, it tries again every 2 hours, 3 times.
	 *
	 * @param int $tried Tries already made today.
	 */
	public static function cron( $tried = 0 ) {
		if ( ! self::connected() ) {
			return;
		}
		$r = self::run( true );
		if ( ! $r['ok'] && (int) $tried < 3 ) {
			wp_schedule_single_event( time() + 2 * HOUR_IN_SECONDS, self::HOOK, array( (int) $tried + 1 ) );
		}
	}

	// ---------- actions ----------

	/**
	 * Connects the shop.
	 */
	public static function connect() {
		self::guard();
		check_admin_referer( 'tvsr_desk_connect' );
		if ( empty( $_POST['agree'] ) ) {
			self::back( __( 'Tick the box to agree that product and sales numbers are sent to Reorder Desk.', 'tallyvane-stock-runway' ), true );
		}
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$r     = self::api(
			'POST',
			'/v1/connect',
			array(
				'site_url'       => home_url( '/' ),
				'site_name'      => get_bloginfo( 'name' ),
				'email'          => $email,
				'plugin_version' => TVSR_VERSION,
				'currency'       => get_woocommerce_currency(),
			)
		);
		if ( ! $r['ok'] || empty( $r['body']['token'] ) ) {
			self::back( $r['error'] ? $r['error'] : __( 'Could not connect. Try again in a minute.', 'tallyvane-stock-runway' ), true );
		}
		update_option(
			self::OPTION,
			array(
				'token'   => sanitize_text_field( $r['body']['token'] ),
				'site_id' => sanitize_text_field( (string) $r['body']['site_id'] ),
			),
			false
		);
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', self::HOOK );
		}
		$out = self::run( false );
		self::back( $out['ok'] ? __( 'Connected. Here is your first forecast.', 'tallyvane-stock-runway' ) . ' ' . $out['message'] : $out['message'], ! $out['ok'] );
	}

	/**
	 * Run forecast button.
	 */
	public static function run_now() {
		self::guard();
		check_admin_referer( 'tvsr_desk_run' );
		$out = self::run( false );
		self::back( $out['message'], ! $out['ok'] );
	}

	/**
	 * Saves alert settings.
	 */
	public static function save_alerts() {
		self::guard();
		check_admin_referer( 'tvsr_desk_alerts' );
		$data  = array( 'alerts_email' => ! empty( $_POST['alerts_email'] ) );
		$slack = isset( $_POST['slack_webhook'] ) ? esc_url_raw( wp_unslash( $_POST['slack_webhook'] ), array( 'https' ) ) : '';
		// The box is always shown empty, so Slack only changes when a new webhook is pasted or removal is ticked.
		if ( '' !== trim( $slack ) ) {
			$data['slack_webhook'] = trim( $slack );
		} elseif ( ! empty( $_POST['slack_remove'] ) ) {
			$data['slack_webhook'] = '';
		}
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		if ( $email ) {
			$data['email'] = $email;
		}
		$r = self::api( 'POST', '/v1/settings', $data );
		self::back( $r['ok'] ? __( 'Saved.', 'tallyvane-stock-runway' ) : ( $r['error'] ? $r['error'] : __( 'Could not save. Try again in a minute.', 'tallyvane-stock-runway' ) ), ! $r['ok'] );
	}

	/**
	 * Test alert button.
	 */
	public static function test_alert() {
		self::guard();
		check_admin_referer( 'tvsr_desk_test' );
		$r = self::api( 'POST', '/v1/test-alert', array() );
		if ( ! $r['ok'] ) {
			self::back( $r['error'] ? $r['error'] : __( 'Reorder Desk did not answer.', 'tallyvane-stock-runway' ), true );
		}
		$parts = array();
		foreach ( array( 'email', 'slack' ) as $k ) {
			if ( isset( $r['body'][ $k ] ) ) {
				$parts[] = ucfirst( $k ) . ': ' . ( 'sent' === $r['body'][ $k ] ? __( 'sent', 'tallyvane-stock-runway' ) : (string) $r['body'][ $k ] );
			}
		}
		self::back( $parts ? implode( '. ', $parts ) . '.' : __( 'Add an email or Slack webhook first.', 'tallyvane-stock-runway' ) );
	}

	/**
	 * The stored purchase order for a supplier key.
	 *
	 * @param string $key Supplier key (index in the stored list).
	 * @return array|null
	 */
	private static function po( $key ) {
		$last = get_option( self::LAST, array() );
		$pos  = isset( $last['purchase_orders'] ) && is_array( $last['purchase_orders'] ) ? $last['purchase_orders'] : array();
		$i    = (int) $key;
		return isset( $pos[ $i ] ) && is_array( $pos[ $i ] ) ? $pos[ $i ] : null;
	}

	/**
	 * Stops spreadsheet formula injection in text cells.
	 *
	 * @param string $v Cell.
	 * @return string
	 */
	private static function csv_safe( $v ) {
		$v = (string) $v;
		return ( '' !== $v && in_array( $v[0], array( '=', '+', '-', '@' ), true ) ) ? "'" . $v : $v;
	}

	/**
	 * Purchase order as CSV (all plans).
	 */
	public static function po_csv() {
		self::guard();
		check_admin_referer( 'tvsr_desk_po_csv' );
		$po = self::po( isset( $_GET['po'] ) ? absint( wp_unslash( $_GET['po'] ) ) : -1 );
		if ( ! $po ) {
			self::back( __( 'That purchase order is no longer there. Run the forecast again.', 'tallyvane-stock-runway' ), true );
		}
		$name = '' !== (string) $po['supplier'] ? sanitize_file_name( (string) $po['supplier'] ) : 'no-supplier';
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=purchase-order-' . $name . '-' . gmdate( 'Y-m-d' ) . '.csv' );
		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, array( 'Supplier', 'SKU', 'Product', 'Quantity', 'Unit cost', 'Line total' ), ',', '"', '\\' );
		foreach ( (array) $po['lines'] as $l ) {
			fputcsv( $out, array( self::csv_safe( $po['supplier'] ), self::csv_safe( $l['sku'] ), self::csv_safe( $l['name'] ), (int) $l['qty'], $l['unit_cost'] ? round( (float) $l['unit_cost'], 2 ) : '', $l['value'] ? round( (float) $l['value'], 2 ) : '' ), ',', '"', '\\' );
		}
		// Writing to php://output, not a file on disk.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $out );
		exit;
	}

	/**
	 * Emails a purchase order to the supplier (Pro).
	 */
	public static function po_send() {
		self::guard();
		check_admin_referer( 'tvsr_desk_po_send' );
		$po_i = isset( $_POST['po'] ) ? absint( wp_unslash( $_POST['po'] ) ) : -1;
		$po   = self::po( $po_i );
		if ( ! $po ) {
			self::back( __( 'That purchase order is no longer there. Run the forecast again.', 'tallyvane-stock-runway' ), true );
		}
		$to       = isset( $_POST['supplier_email'] ) ? sanitize_email( wp_unslash( $_POST['supplier_email'] ) ) : '';
		$note     = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';
		$deliver  = isset( $_POST['deliver_by'] ) ? sanitize_text_field( wp_unslash( $_POST['deliver_by'] ) ) : '';
		$address  = array_filter(
			array(
				get_bloginfo( 'name' ),
				get_option( 'woocommerce_store_address' ),
				get_option( 'woocommerce_store_address_2' ),
				trim( get_option( 'woocommerce_store_city' ) . ' ' . get_option( 'woocommerce_store_postcode' ) ),
			)
		);
		$r = self::api(
			'POST',
			'/v1/po/send',
			array(
				'supplier'       => (string) $po['supplier'],
				'supplier_email' => $to,
				'shop_name'      => get_bloginfo( 'name' ),
				'po_number'      => 'PO-' . wp_date( 'Ymd' ) . '-' . ( $po_i + 1 ),
				'currency'       => get_woocommerce_currency(),
				'show_cost'      => ! empty( $_POST['show_cost'] ),
				'deliver_by'     => $deliver,
				'ship_to'        => implode( "\n", $address ),
				'note'           => $note,
				'lines'          => array_values( (array) $po['lines'] ),
			),
			30
		);
		if ( ! $r['ok'] ) {
			self::back( $r['error'] ? $r['error'] : __( 'The purchase order was not sent. Try again in a minute.', 'tallyvane-stock-runway' ), true );
		}
		/* translators: 1: purchase order number, 2: supplier email, 3: your email. */
		self::back( sprintf( __( 'Purchase order %1$s sent to %2$s, with a copy to %3$s. Replies come to you.', 'tallyvane-stock-runway' ), (string) $r['body']['po_number'], (string) $r['body']['to'], (string) $r['body']['copy_to'] ) );
	}

	/**
	 * Disconnects and deletes the shop from the service.
	 */
	public static function disconnect() {
		self::guard();
		check_admin_referer( 'tvsr_desk_disconnect' );
		$r = self::api( 'POST', '/v1/disconnect', array() );
		// Without an answer the data is still there: stay connected so the shop can try again.
		if ( ! $r['ok'] && 401 !== $r['status'] ) {
			self::back( $r['error'] ? $r['error'] : __( 'Reorder Desk did not answer, so your data there is not deleted yet. Try again in a minute.', 'tallyvane-stock-runway' ), true );
		}
		self::forget();
		if ( ! empty( $r['body']['billing_active'] ) ) {
			/* translators: %s: billing page address. */
			self::back( sprintf( __( 'Disconnected and your data is deleted. Your paid plan is still billing until you cancel it here: %s', 'tallyvane-stock-runway' ), isset( $r['body']['manage_url'] ) ? esc_url_raw( $r['body']['manage_url'] ) : 'founder@neroengine.com' ), true );
		}
		self::back( __( 'Disconnected. Reorder Desk has deleted your settings.', 'tallyvane-stock-runway' ) );
	}

	/**
	 * Local clean-up.
	 */
	public static function forget() {
		delete_option( self::OPTION );
		delete_option( self::LAST );
		wp_clear_scheduled_hook( self::HOOK );
	}

	// ---------- the tab ----------

	/**
	 * Status names.
	 *
	 * @return array
	 */
	private static function labels() {
		return array(
			'out'        => __( 'Out of stock', 'tallyvane-stock-runway' ),
			'order_now'  => __( 'Order now', 'tallyvane-stock-runway' ),
			'order_soon' => __( 'Order soon', 'tallyvane-stock-runway' ),
			'ok'         => __( 'OK', 'tallyvane-stock-runway' ),
			'no_sales'   => __( 'No recent sales', 'tallyvane-stock-runway' ),
		);
	}

	/**
	 * A Y-m-d date in the shop's date format.
	 *
	 * @param string|null $d Date.
	 * @return string
	 */
	private static function day( $d ) {
		if ( ! $d ) {
			return '';
		}
		$ts = strtotime( $d . ' 12:00:00' );
		return $ts ? wp_date( get_option( 'date_format' ), $ts ) : '';
	}

	/**
	 * The Reorder Desk tab.
	 */
	public static function tab() {
		$notice = get_transient( 'tvsr_desk_notice_' . get_current_user_id() );
		if ( $notice ) {
			delete_transient( 'tvsr_desk_notice_' . get_current_user_id() );
			echo '<div class="notice ' . esc_attr( empty( $notice['bad'] ) ? 'notice-success' : 'notice-error' ) . ' is-dismissible"><p>' . esc_html( $notice['msg'] ) . '</p></div>';
		}
		if ( ! self::connected() ) {
			self::connect_form();
			return;
		}
		$s = self::api( 'GET', '/v1/status', null, 10 );
		if ( 401 === $s['status'] ) {
			self::forget();
			echo '<p>' . esc_html__( 'This shop is no longer connected to Reorder Desk. Connect it again below.', 'tallyvane-stock-runway' ) . '</p>';
			self::connect_form();
			return;
		}
		if ( ! $s['ok'] ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html( $s['error'] ? $s['error'] : __( 'Reorder Desk is not answering right now.', 'tallyvane-stock-runway' ) ) . '</p></div>';
			return;
		}
		$st     = $s['body'];
		$pro    = 'pro' === $st['plan'];
		$last   = get_option( self::LAST, array() );
		$labels = self::labels();
		?>
		<h2><?php esc_html_e( 'Reorder Desk', 'tallyvane-stock-runway' ); ?></h2>
		<p>
			<?php if ( $pro ) : ?>
				<strong><?php esc_html_e( 'Plan: Pro', 'tallyvane-stock-runway' ); ?></strong> &middot; <?php esc_html_e( 'every product forecast, purchase orders emailed to suppliers, daily reorder alerts', 'tallyvane-stock-runway' ); ?>
				<?php if ( ! empty( $st['manage_url'] ) ) : ?> &middot; <a href="<?php echo esc_url( $st['manage_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Manage billing', 'tallyvane-stock-runway' ); ?></a><?php endif; ?>
			<?php else : ?>
				<strong><?php esc_html_e( 'Plan: Free', 'tallyvane-stock-runway' ); ?></strong> &middot; <?php esc_html_e( 'forecast for your 25 best-selling products, purchase orders as CSV', 'tallyvane-stock-runway' ); ?>
				<?php if ( ! empty( $st['upgrade_url'] ) ) : ?>
					<br><a class="button button-primary" href="<?php echo esc_url( $st['upgrade_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Upgrade to Pro: $29 a month, first 7 days free', 'tallyvane-stock-runway' ); ?></a>
				<?php elseif ( ! empty( $st['upgrade_email'] ) ) : ?>
					<?php
					/* translators: %s: email address. */
					echo '<br>' . esc_html( sprintf( __( 'Pro ($29 a month: every product, purchase orders emailed to suppliers, daily alerts): email %s to switch it on.', 'tallyvane-stock-runway' ), $st['upgrade_email'] ) );
					?>
				<?php endif; ?>
			<?php endif; ?>
		</p>
		<p>
			<a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tvsr_desk_run' ), 'tvsr_desk_run' ) ); ?>"><?php esc_html_e( 'Run forecast now', 'tallyvane-stock-runway' ); ?></a>
			<?php
			if ( ! empty( $last['time'] ) ) {
				/* translators: %s: time ago. */
				echo ' <span class="tvsr-meta">' . esc_html( sprintf( __( 'Last forecast %s ago. It runs by itself once a day.', 'tallyvane-stock-runway' ), human_time_diff( (int) $last['time'] ) ) ) . '</span>';
			}
			?>
		</p>
		<?php
		if ( empty( $last['rows'] ) ) {
			echo '<p>' . esc_html__( 'No forecast yet. Press Run forecast now.', 'tallyvane-stock-runway' ) . '</p>';
		} else {
			self::forecast_tables( $last, $labels, $pro );
		}
		self::alerts_form( $st, $pro );
		?>
		<p><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tvsr_desk_disconnect' ), 'tvsr_desk_disconnect' ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Disconnect Reorder Desk? The free Runway and Dead stock tabs keep working.', 'tallyvane-stock-runway' ) ); ?>');"><?php esc_html_e( 'Disconnect', 'tallyvane-stock-runway' ); ?></a></p>
		<?php
	}

	/**
	 * Summary, purchase orders and the forecast table.
	 *
	 * @param array $last   Stored forecast.
	 * @param array $labels Status names.
	 * @param bool  $pro    Pro plan.
	 */
	private static function forecast_tables( array $last, array $labels, $pro ) {
		$sum   = $last['summary'];
		$peaks = array_filter(
			$last['rows'],
			function ( $r ) {
				return ! empty( $r['peak'] ) && 'no_sales' !== $r['status'];
			}
		);
		?>
		<div class="tvsr-cards">
			<div class="tvsr-card tvsr-red"><span><?php echo esc_html( (int) ( $sum['out'] ?? 0 ) + (int) ( $sum['order_now'] ?? 0 ) ); ?></span><?php esc_html_e( 'out of stock or order now', 'tallyvane-stock-runway' ); ?></div>
			<div class="tvsr-card tvsr-amber"><span><?php echo esc_html( (int) ( $sum['order_soon'] ?? 0 ) ); ?></span><?php esc_html_e( 'order soon', 'tallyvane-stock-runway' ); ?></div>
			<div class="tvsr-card"><span><?php echo esc_html( (int) ( $sum['seasonal_earlier'] ?? 0 ) ); ?></span><?php esc_html_e( 'run out a week or more earlier than the simple speed shows', 'tallyvane-stock-runway' ); ?></div>
			<div class="tvsr-card"><span><?php echo wp_kses_post( wc_price( (float) ( $sum['order_value'] ?? 0 ) ) ); ?></span><?php esc_html_e( 'to order, at cost price', 'tallyvane-stock-runway' ); ?></div>
		</div>
		<?php if ( ! empty( $last['message'] ) ) : ?>
			<p class="description"><?php echo esc_html( $last['message'] ); ?></p>
		<?php endif; ?>

		<?php if ( $peaks ) : ?>
			<h3><?php esc_html_e( 'Peaks coming', 'tallyvane-stock-runway' ); ?></h3>
			<ul class="ul-disc">
			<?php foreach ( array_slice( $peaks, 0, 10 ) as $r ) : ?>
				<li>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: product, 2: times normal, 3: week start date, 4: Black Friday note. */
							__( '%1$s: about %2$s times normal sales in the week of %3$s%4$s, based on the same week last year.', 'tallyvane-stock-runway' ),
							$r['name'],
							number_format_i18n( (float) $r['peak']['times_normal'], 1 ),
							self::day( $r['peak']['week_start'] ),
							! empty( $r['peak']['black_friday'] ) ? __( ' (Black Friday)', 'tallyvane-stock-runway' ) : ''
						)
					);
					?>
				</li>
			<?php endforeach; ?>
			</ul>
		<?php endif; ?>

		<h3><?php esc_html_e( 'Purchase orders', 'tallyvane-stock-runway' ); ?></h3>
		<?php if ( empty( $last['purchase_orders'] ) ) : ?>
			<p><?php esc_html_e( 'Nothing to order right now.', 'tallyvane-stock-runway' ); ?></p>
		<?php endif; ?>
		<?php foreach ( $last['purchase_orders'] as $i => $po ) : ?>
			<div class="tvsr-po">
				<h4>
					<?php echo esc_html( '' !== (string) $po['supplier'] ? $po['supplier'] : __( 'No supplier set (add one on each product\'s Inventory tab)', 'tallyvane-stock-runway' ) ); ?>
					&middot; <?php echo wp_kses_post( wc_price( (float) $po['total'] ) ); ?>
				</h4>
				<table class="widefat striped tvsr-table">
					<thead><tr><th><?php esc_html_e( 'Product', 'tallyvane-stock-runway' ); ?></th><th><?php esc_html_e( 'SKU', 'tallyvane-stock-runway' ); ?></th><th class="num"><?php esc_html_e( 'Order', 'tallyvane-stock-runway' ); ?></th><th><?php esc_html_e( 'Status', 'tallyvane-stock-runway' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( (array) $po['lines'] as $l ) : ?>
						<tr><td><?php echo esc_html( $l['name'] ); ?></td><td><?php echo esc_html( $l['sku'] ); ?></td><td class="num"><?php echo esc_html( number_format_i18n( (int) $l['qty'] ) ); ?></td><td><?php echo esc_html( isset( $labels[ $l['status'] ] ) ? $labels[ $l['status'] ] : '' ); ?></td></tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<p>
					<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tvsr_desk_po_csv&po=' . (int) $i ), 'tvsr_desk_po_csv' ) ); ?>"><?php esc_html_e( 'Download CSV', 'tallyvane-stock-runway' ); ?></a>
				</p>
				<?php if ( $pro && '' !== (string) $po['supplier'] ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="tvsr-po-form">
						<input type="hidden" name="action" value="tvsr_desk_po_send">
						<input type="hidden" name="po" value="<?php echo esc_attr( (string) (int) $i ); ?>">
						<?php wp_nonce_field( 'tvsr_desk_po_send' ); ?>
						<label><?php esc_html_e( 'Supplier email', 'tallyvane-stock-runway' ); ?> <input type="email" name="supplier_email" value="<?php echo esc_attr( (string) $po['supplier_email'] ); ?>" required></label>
						<label><?php esc_html_e( 'Needed by', 'tallyvane-stock-runway' ); ?> <input type="date" name="deliver_by"></label>
						<label><input type="checkbox" name="show_cost" value="1" checked> <?php esc_html_e( 'Show cost prices', 'tallyvane-stock-runway' ); ?></label><br>
						<textarea name="note" rows="2" cols="60" placeholder="<?php esc_attr_e( 'Note to the supplier (optional)', 'tallyvane-stock-runway' ); ?>"></textarea><br>
						<button class="button button-primary" type="submit"><?php esc_html_e( 'Email purchase order', 'tallyvane-stock-runway' ); ?></button>
						<span class="description"><?php esc_html_e( 'Sent from your shop name with a copy to you. Replies go to you.', 'tallyvane-stock-runway' ); ?></span>
					</form>
				<?php elseif ( ! $pro ) : ?>
					<p class="description"><?php esc_html_e( 'On Pro, this purchase order is emailed to the supplier for you, with a copy to you.', 'tallyvane-stock-runway' ); ?></p>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>

		<h3><?php esc_html_e( 'Forecast by product', 'tallyvane-stock-runway' ); ?></h3>
		<table class="widefat striped tvsr-table">
			<thead><tr>
				<th><?php esc_html_e( 'Product', 'tallyvane-stock-runway' ); ?></th>
				<th class="num"><?php esc_html_e( 'In stock', 'tallyvane-stock-runway' ); ?></th>
				<th class="num"><?php esc_html_e( 'Per week now', 'tallyvane-stock-runway' ); ?></th>
				<th><?php esc_html_e( 'Runs out (forecast)', 'tallyvane-stock-runway' ); ?></th>
				<th><?php esc_html_e( 'Simple speed says', 'tallyvane-stock-runway' ); ?></th>
				<th><?php esc_html_e( 'Order by', 'tallyvane-stock-runway' ); ?></th>
				<th class="num"><?php esc_html_e( 'Order', 'tallyvane-stock-runway' ); ?></th>
				<th><?php esc_html_e( 'Status', 'tallyvane-stock-runway' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( array_slice( $last['rows'], 0, self::SHOW ) as $r ) : ?>
				<tr>
					<td><?php echo esc_html( $r['name'] ); ?><?php echo 'seasonal' === $r['method'] ? ' <span class="tvsr-meta">' . esc_html__( '(seasonal)', 'tallyvane-stock-runway' ) . '</span>' : ''; ?></td>
					<td class="num"><?php echo esc_html( wc_stock_amount( $r['stock'] ) ); ?></td>
					<td class="num"><?php echo esc_html( number_format_i18n( (float) $r['weekly_now'], 1 ) ); ?></td>
					<td><?php echo esc_html( self::day( $r['runout_date'] ) ); ?>
					<?php
					if ( ! empty( $r['earlier_days'] ) && $r['earlier_days'] >= 7 ) {
						/* translators: %d: days. */
						echo '<br><span class="tvsr-red-text">' . esc_html( sprintf( __( '%d days earlier', 'tallyvane-stock-runway' ), (int) $r['earlier_days'] ) ) . '</span>';
					}
					?>
					</td>
					<td><?php echo esc_html( self::day( $r['simple_runout_date'] ) ); ?></td>
					<td><?php echo esc_html( self::day( $r['reorder_by'] ) ); ?></td>
					<td class="num"><?php echo $r['order_qty'] ? esc_html( number_format_i18n( (int) $r['order_qty'] ) ) : ''; ?></td>
					<td><?php echo esc_html( isset( $labels[ $r['status'] ] ) ? $labels[ $r['status'] ] : '' ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( count( $last['rows'] ) > self::SHOW ) : ?>
			<?php /* translators: %d: rows shown. */ ?>
			<p class="description"><?php echo esc_html( sprintf( __( 'Showing the %d most urgent products.', 'tallyvane-stock-runway' ), self::SHOW ) ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Alert settings.
	 *
	 * @param array $st  Status from the service.
	 * @param bool  $pro Pro plan.
	 */
	private static function alerts_form( array $st, $pro ) {
		?>
		<h3><?php esc_html_e( 'Daily reorder alert', 'tallyvane-stock-runway' ); ?></h3>
		<?php if ( ! $pro ) : ?>
			<p class="description"><?php esc_html_e( 'On Pro, a short alert arrives each morning when something has to be ordered that day, by email and in Slack.', 'tallyvane-stock-runway' ); ?></p>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="tvsr_desk_alerts">
			<?php wp_nonce_field( 'tvsr_desk_alerts' ); ?>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><label for="tvsr_desk_email"><?php esc_html_e( 'Your email', 'tallyvane-stock-runway' ); ?></label></th><td>
					<input type="email" class="regular-text" id="tvsr_desk_email" name="email" value="<?php echo esc_attr( (string) $st['email'] ); ?>">
					<p><label><input type="checkbox" name="alerts_email" value="1" <?php checked( ! empty( $st['alerts_email'] ) ); ?>> <?php esc_html_e( 'Email me the daily reorder alert', 'tallyvane-stock-runway' ); ?></label></p>
				</td></tr>
				<tr><th scope="row"><label for="tvsr_desk_slack"><?php esc_html_e( 'Slack webhook', 'tallyvane-stock-runway' ); ?></label></th><td>
					<input type="url" class="regular-text" id="tvsr_desk_slack" name="slack_webhook" placeholder="https://hooks.slack.com/services/..." value="">
					<p class="description">
						<?php if ( ! empty( $st['slack_connected'] ) ) : ?>
							<label><input type="checkbox" name="slack_remove" value="1"> <?php esc_html_e( 'Slack is connected. Tick to remove it, or paste a new webhook to change it.', 'tallyvane-stock-runway' ); ?></label><br>
						<?php endif; ?>
						<?php esc_html_e( 'In Slack: Apps, Incoming Webhooks, Add to Slack, choose a channel, copy the Webhook URL.', 'tallyvane-stock-runway' ); ?>
					</p>
				</td></tr>
			</table>
			<?php submit_button( __( 'Save alerts', 'tallyvane-stock-runway' ), 'secondary' ); ?>
		</form>
		<p><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tvsr_desk_test' ), 'tvsr_desk_test' ) ); ?>"><?php esc_html_e( 'Send a test alert', 'tallyvane-stock-runway' ); ?></a></p>
		<?php
	}

	/**
	 * Connect form.
	 */
	private static function connect_form() {
		?>
		<h2><?php esc_html_e( 'See Black Friday coming in your stock', 'tallyvane-stock-runway' ); ?></h2>
		<p><?php esc_html_e( 'The Runway tab uses your current sales speed. Reorder Desk is an optional service by the makers of this plugin that also looks at the same weeks last year, so products that sell several times their normal amount at Black Friday, Christmas or in summer are flagged weeks before the rush.', 'tallyvane-stock-runway' ); ?></p>
		<ul class="ul-disc">
			<li><?php esc_html_e( 'A 26 week forecast per product, with the date it runs out and how much earlier that is than the simple speed shows.', 'tallyvane-stock-runway' ); ?></li>
			<li><?php esc_html_e( 'What to order and by when, using each product\'s own lead time, pack size and minimum order (set them on the product\'s Inventory tab).', 'tallyvane-stock-runway' ); ?></li>
			<li><?php esc_html_e( 'Purchase orders grouped by supplier, as CSV, or emailed to the supplier for you on Pro.', 'tallyvane-stock-runway' ); ?></li>
			<li><?php esc_html_e( 'Free: your 25 best-selling products. Pro: $29 a month (first 7 days free), every product, purchase orders emailed, daily reorder alerts by email and Slack.', 'tallyvane-stock-runway' ); ?></li>
		</ul>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="tvsr_desk_connect">
			<?php wp_nonce_field( 'tvsr_desk_connect' ); ?>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><label for="tvsr_desk_email_c"><?php esc_html_e( 'Your email', 'tallyvane-stock-runway' ); ?></label></th><td>
					<input type="email" class="regular-text" id="tvsr_desk_email_c" name="email" value="<?php echo esc_attr( (string) get_option( 'admin_email' ) ); ?>" required>
					<p class="description"><?php esc_html_e( 'For alerts, billing and service notices.', 'tallyvane-stock-runway' ); ?></p>
				</td></tr>
				<tr><th scope="row"></th><td>
					<label><input type="checkbox" name="agree" value="1" required>
					<?php esc_html_e( 'I agree that product names, SKUs, stock, cost prices, supplier details and weekly units sold are sent to Tallyvane Reorder Desk. No customer data is sent.', 'tallyvane-stock-runway' ); ?></label>
					<p class="description"><a href="<?php echo esc_url( self::SERVICE . '/terms' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Terms', 'tallyvane-stock-runway' ); ?></a> &middot; <a href="<?php echo esc_url( self::SERVICE . '/privacy' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Privacy', 'tallyvane-stock-runway' ); ?></a></p>
				</td></tr>
			</table>
			<?php submit_button( __( 'Connect and run the first forecast', 'tallyvane-stock-runway' ) ); ?>
		</form>
		<?php
	}
}
