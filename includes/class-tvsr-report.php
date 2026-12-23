<?php
/**
 * Builds the stock runway report from the shop's own products and paid orders.
 *
 * @package TallyvaneStockRunway
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Report builder, settings and cache.
 */
class TVSR_Report {

	const OPTION    = 'tvsr_settings';
	const TRANSIENT = 'tvsr_report';
	const CACHE_TTL = 6 * HOUR_IN_SECONDS;
	const MAX_ROWS  = 10000;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'clear_cache' ) );
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'window_days' => 60,
			'lead_days'   => 14,
			'safety_days' => 7,
			'cover_days'  => 30,
			'soon_days'   => 14,
			'dead_days'   => 90,
			'email_on'    => 0,
			'email_to'    => get_option( 'admin_email' ),
		);
	}

	/**
	 * Saved settings merged over the defaults.
	 *
	 * @return array
	 */
	public static function settings() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/**
	 * Drops the cached report.
	 */
	public static function clear_cache() {
		delete_transient( self::TRANSIENT );
	}

	/**
	 * The report, from cache when fresh.
	 *
	 * @param bool $fresh Rebuild even if a cached copy exists.
	 * @return array
	 */
	public static function get( $fresh = false ) {
		if ( ! $fresh ) {
			$cached = get_transient( self::TRANSIENT );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}
		$report = self::build();
		set_transient( self::TRANSIENT, $report, self::CACHE_TTL );
		return $report;
	}

	/**
	 * Units sold per product or variation ID, and the last sale time, from paid orders.
	 *
	 * @param int $window_from Start of the sales window (Unix time).
	 * @param int $lookback_from Earliest order to read for last-sale dates (Unix time).
	 * @return array { units: array<int,float>, last: array<int,int> }
	 */
	private static function sales( $window_from, $lookback_from ) {
		$units    = array();
		$last     = array();
		$statuses = array();
		foreach ( wc_get_is_paid_statuses() as $status ) {
			$statuses[] = 'wc-' . $status;
		}
		$page = 1;
		do {
			$orders = wc_get_orders(
				array(
					'type'         => 'shop_order',
					'status'       => $statuses,
					'date_created' => '>=' . $lookback_from,
					'limit'        => 200,
					'paged'        => $page,
					'orderby'      => 'date',
					'order'        => 'DESC',
				)
			);
			foreach ( $orders as $order ) {
				$created = $order->get_date_created();
				$ts      = $created ? $created->getTimestamp() : 0;
				foreach ( $order->get_items() as $item_id => $item ) {
					if ( ! is_callable( array( $item, 'get_product_id' ) ) ) {
						continue;
					}
					$qty = (float) $item->get_quantity() + (float) $order->get_qty_refunded_for_item( $item_id );
					if ( $qty <= 0 ) {
						continue;
					}
					$ids = array_filter( array( (int) $item->get_product_id(), (int) $item->get_variation_id() ) );
					foreach ( $ids as $id ) {
						if ( $ts >= $window_from ) {
							$units[ $id ] = ( isset( $units[ $id ] ) ? $units[ $id ] : 0 ) + $qty;
						}
						if ( ! isset( $last[ $id ] ) || $ts > $last[ $id ] ) {
							$last[ $id ] = $ts;
						}
					}
				}
			}
			++$page;
		} while ( count( $orders ) === 200 );

		return array(
			'units' => $units,
			'last'  => $last,
		);
	}

	/**
	 * Value of one unit: the cost price when the shop records one, otherwise the selling price.
	 *
	 * @param WC_Product $product Product.
	 * @return array { value: float, basis: string }
	 */
	private static function unit_value( $product ) {
		$cost = 0.0;
		// WooCommerce's own Cost of Goods field, only when that feature is switched on.
		if ( 'yes' === get_option( 'woocommerce_feature_cost_of_goods_sold_enabled' ) && is_callable( array( $product, 'get_cogs_value' ) ) ) {
			$cost = (float) $product->get_cogs_value();
		}
		if ( $cost <= 0 ) {
			$cost = (float) $product->get_meta( '_wc_cog_cost', true );
		}
		if ( $cost > 0 ) {
			return array(
				'value' => $cost,
				'basis' => 'cost',
			);
		}
		return array(
			'value' => (float) $product->get_price(),
			'basis' => 'price',
		);
	}

	/**
	 * Builds the full report.
	 *
	 * @return array
	 */
	public static function build() {
		$s        = self::settings();
		$now      = time();
		$window   = max( 7, (int) $s['window_days'] );
		$lookback = max( $window, (int) $s['dead_days'] );
		$sales    = self::sales( $now - $window * DAY_IN_SECONDS, $now - $lookback * DAY_IN_SECONDS );

		$ids = wc_get_products(
			array(
				'type'   => array( 'simple', 'variable', 'variation' ),
				'status' => array( 'publish', 'private' ),
				'limit'  => self::MAX_ROWS,
				'return' => 'ids',
			)
		);

		// Variations that share their parent's stock have no row of their own: order lines
		// carry the parent ID too, so their sales already count on the parent's row.
		$products = array();
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product ) {
				continue;
			}
			if ( $product->is_type( 'variation' ) && 'parent' === $product->get_manage_stock() ) {
				continue;
			}
			$products[] = $product;
		}

		$rows = array();
		foreach ( $products as $product ) {
			if ( true !== $product->get_manage_stock() ) {
				continue;
			}
			$id = $product->get_id();
			if ( $product->is_type( 'variable' ) ) {
				// The parent's own order lines are the variations, already counted on the parent ID.
				$units = isset( $sales['units'][ $id ] ) ? $sales['units'][ $id ] : 0;
				// Subtract variations that keep their own stock, as they have their own row.
				foreach ( $product->get_children() as $child_id ) {
					$child = wc_get_product( $child_id );
					if ( $child && true === $child->get_manage_stock() && isset( $sales['units'][ $child_id ] ) ) {
						$units -= $sales['units'][ $child_id ];
					}
				}
				$units = max( 0, $units );
			} else {
				$units = isset( $sales['units'][ $id ] ) ? $sales['units'][ $id ] : 0;
			}
			$last    = isset( $sales['last'][ $id ] ) ? $sales['last'][ $id ] : null;
			$created = $product->get_date_created();
			$value   = self::unit_value( $product );

			$a = TVSR_Math::analyse(
				array(
					'stock'       => (float) $product->get_stock_quantity(),
					'units'       => $units,
					'window_days' => $window,
					'lead_days'   => (int) $s['lead_days'],
					'safety_days' => (int) $s['safety_days'],
					'cover_days'  => (int) $s['cover_days'],
					'soon_days'   => (int) $s['soon_days'],
					'dead_days'   => (int) $s['dead_days'],
					'now'         => $now,
					'last_sale'   => $last,
					'created'     => $created ? $created->getTimestamp() : null,
					'unit_value'  => $value['value'],
				)
			);

			$edit_id = $product->is_type( 'variation' ) ? $product->get_parent_id() : $id;
			$rows[]  = array_merge(
				$a,
				array(
					'id'         => $id,
					'name'       => wp_strip_all_tags( $product->get_name() ),
					'sku'        => (string) $product->get_sku(),
					'stock'      => (float) $product->get_stock_quantity(),
					'units'      => $units,
					'last_sale'  => $last,
					'unit_value' => $value['value'],
					'basis'      => $value['basis'],
					'edit_url'   => get_edit_post_link( $edit_id, 'raw' ),
				)
			);
		}

		usort( $rows, array( 'TVSR_Math', 'compare_urgency' ) );

		$totals = array(
			'products'   => count( $rows ),
			'out'        => 0,
			'now'        => 0,
			'soon'       => 0,
			'dead'       => 0,
			'dead_value' => 0.0,
			'any_price'  => false,
		);
		foreach ( $rows as $r ) {
			if ( isset( $totals[ $r['status'] ] ) ) {
				++$totals[ $r['status'] ];
			}
			if ( $r['dead'] ) {
				++$totals['dead'];
				$totals['dead_value'] += $r['tied_up'];
				if ( 'price' === $r['basis'] ) {
					$totals['any_price'] = true;
				}
			}
		}

		return array(
			'generated' => $now,
			'settings'  => $s,
			'window'    => $window,
			'rows'      => $rows,
			'totals'    => $totals,
		);
	}
}
