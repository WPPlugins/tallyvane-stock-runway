<?php
/**
 * Pure stock runway maths, with no WordPress calls, so it can be tested on its own.
 *
 * @package TallyvaneStockRunway
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runway, reorder and dead stock maths for one product.
 */
class TVSR_Math {

	const DAY = 86400;

	/**
	 * Works out the runway figures for one product.
	 *
	 * @param array $p {
	 *     @type float    $stock        Units in stock now.
	 *     @type float    $units        Units sold in the sales window.
	 *     @type int      $window_days  Length of the sales window in days.
	 *     @type int      $lead_days    Supplier lead time in days.
	 *     @type int      $safety_days  Extra days of safety stock.
	 *     @type int      $cover_days   Days of sales each reorder should cover.
	 *     @type int      $soon_days    A reorder date this close counts as "order soon".
	 *     @type int      $dead_days    No sale for this many days means dead stock.
	 *     @type int      $now          Current Unix time.
	 *     @type int|null $last_sale    Unix time of the last paid sale, or null.
	 *     @type int|null $created      Unix time the product was created, or null.
	 *     @type float    $unit_value   Value of one unit (cost if known, else price).
	 * }
	 * @return array
	 */
	public static function analyse( array $p ) {
		$stock  = (float) $p['stock'];
		$units  = max( 0.0, (float) $p['units'] );
		$window = max( 1, (int) $p['window_days'] );
		$now    = (int) $p['now'];
		$daily  = $units / $window;
		$lead   = max( 0, (int) $p['lead_days'] );
		$safety = max( 0, (int) $p['safety_days'] );
		$cover  = max( 1, (int) $p['cover_days'] );
		$soon   = max( 0, (int) $p['soon_days'] );

		$out = array(
			'daily'       => $daily,
			'weekly'      => $daily * 7,
			'days_left'   => null,
			'stockout_ts' => null,
			'reorder_ts'  => null,
			'order_qty'   => 0,
			'status'      => 'ok',
			'dead'        => false,
			'idle_days'   => null,
			'tied_up'     => max( 0.0, $stock ) * max( 0.0, (float) $p['unit_value'] ),
		);

		if ( $stock <= 0 ) {
			$out['status']    = 'out';
			$out['days_left'] = 0.0;
			$out['order_qty'] = $daily > 0 ? (int) ceil( $daily * ( $lead + $safety + $cover ) ) : 0;
			$out['reorder_ts'] = $now;
		} elseif ( $daily <= 0 ) {
			$out['status'] = 'no_sales';
		} else {
			$days_left          = $stock / $daily;
			$out['days_left']   = $days_left;
			$out['stockout_ts'] = $now + (int) round( $days_left * self::DAY );
			$reorder_in         = $days_left - $lead - $safety;
			$out['reorder_ts']  = $now + (int) round( max( 0.0, $reorder_in ) * self::DAY );
			$need               = $daily * ( $lead + $safety + $cover ) - $stock;
			$out['order_qty']   = $need > 0 ? (int) ceil( $need ) : 0;
			if ( $reorder_in <= 0 ) {
				$out['status'] = 'now';
				if ( 0 === $out['order_qty'] ) {
					$out['order_qty'] = (int) ceil( $daily * $cover );
				}
			} elseif ( $reorder_in <= $soon ) {
				$out['status'] = 'soon';
			}
		}

		// Dead stock: units on the shelf and no sale for dead_days (new products get the same grace period).
		$last = isset( $p['last_sale'] ) ? $p['last_sale'] : null;
		if ( null !== $last ) {
			$out['idle_days'] = (int) floor( max( 0, $now - (int) $last ) / self::DAY );
		}
		$since = null !== $last ? (int) $last : ( isset( $p['created'] ) && null !== $p['created'] ? (int) $p['created'] : null );
		if ( $stock > 0 && ( null === $since || ( $now - $since ) >= (int) $p['dead_days'] * self::DAY ) ) {
			$out['dead'] = true;
		}

		return $out;
	}

	/**
	 * Sort order for the runway table: most urgent first.
	 *
	 * @param array $a Row.
	 * @param array $b Row.
	 * @return int
	 */
	public static function compare_urgency( array $a, array $b ) {
		$rank = array(
			'out'      => 0,
			'now'      => 1,
			'soon'     => 2,
			'ok'       => 3,
			'no_sales' => 4,
		);
		$ra   = $rank[ $a['status'] ];
		$rb   = $rank[ $b['status'] ];
		if ( $ra !== $rb ) {
			return $ra - $rb;
		}
		$da = null === $a['days_left'] ? PHP_INT_MAX : $a['days_left'];
		$db = null === $b['days_left'] ? PHP_INT_MAX : $b['days_left'];
		if ( $da === $db ) {
			return $b['weekly'] <=> $a['weekly'];
		}
		return $da <=> $db;
	}
}
