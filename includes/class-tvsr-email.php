<?php
/**
 * Optional weekly reorder email, sent by the shop's own WordPress mail.
 *
 * @package TallyvaneStockRunway
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Weekly email.
 */
class TVSR_Email {

	const HOOK = 'tvsr_weekly_email';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'send' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
	}

	/**
	 * Keeps the weekly event in step with the setting.
	 */
	public static function schedule() {
		$s    = TVSR_Report::settings();
		$next = wp_next_scheduled( self::HOOK );
		if ( ! empty( $s['email_on'] ) && ! $next ) {
			wp_schedule_event( strtotime( 'next monday 08:00' ), 'weekly', self::HOOK );
		} elseif ( empty( $s['email_on'] ) && $next ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	/**
	 * Builds the email text.
	 *
	 * @param array $report Report.
	 * @return string
	 */
	public static function body( array $report ) {
		$t     = $report['totals'];
		$lines = array();
		/* translators: 1: products to reorder now, 2: out of stock, 3: reorder soon. */
		$lines[] = sprintf( __( 'Reorder now: %1$d. Out of stock: %2$d. Reorder soon: %3$d.', 'tallyvane-stock-runway' ), $t['now'], $t['out'], $t['soon'] );
		/* translators: 1: dead stock product count, 2: money tied up. */
		$lines[] = sprintf( __( 'Dead stock: %1$d products holding %2$s.', 'tallyvane-stock-runway' ), $t['dead'], html_entity_decode( wp_strip_all_tags( wc_price( $t['dead_value'] ) ), ENT_QUOTES, 'UTF-8' ) );
		$lines[] = '';
		$listed  = 0;
		foreach ( $report['rows'] as $r ) {
			if ( ! in_array( $r['status'], array( 'out', 'now', 'soon' ), true ) || $listed >= 40 ) {
				continue;
			}
			++$listed;
			$when = 'soon' === $r['status'] ? wp_date( get_option( 'date_format' ), $r['reorder_ts'] ) : __( 'now', 'tallyvane-stock-runway' );
			/* translators: 1: product name, 2: SKU, 3: units in stock, 4: order by, 5: units to order. */
			$lines[] = sprintf( __( '- %1$s %2$s: %3$s left, order %4$s, about %5$d units', 'tallyvane-stock-runway' ), $r['name'], $r['sku'] ? '(' . $r['sku'] . ')' : '', wc_stock_amount( $r['stock'] ), $when, $r['order_qty'] );
		}
		if ( 0 === $listed ) {
			$lines[] = __( 'Nothing needs reordering in the next two weeks.', 'tallyvane-stock-runway' );
		}
		$lines[] = '';
		$lines[] = __( 'Full report:', 'tallyvane-stock-runway' ) . ' ' . admin_url( 'admin.php?page=tvsr' );
		return implode( "\n", $lines );
	}

	/**
	 * Sends the weekly email.
	 *
	 * @return bool
	 */
	public static function send() {
		$s  = TVSR_Report::settings();
		$to = sanitize_email( $s['email_to'] );
		if ( ! is_email( $to ) ) {
			return false;
		}
		$report = TVSR_Report::get( true );
		/* translators: %s: shop name. */
		$subject = sprintf( __( 'Stock runway for %s this week', 'tallyvane-stock-runway' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		return wp_mail( $to, $subject, self::body( $report ) );
	}
}
