<?php
/**
 * Admin page: Runway, Dead stock, Reorder Desk and Settings tabs, CSV export.
 *
 * @package TallyvaneStockRunway
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin screens.
 */
class TVSR_Admin {

	const CAP = 'manage_woocommerce';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_tvsr_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_tvsr_recalc', array( __CLASS__, 'recalc' ) );
		add_action( 'admin_post_tvsr_csv', array( __CLASS__, 'csv' ) );
		add_action( 'admin_post_tvsr_test_email', array( __CLASS__, 'test_email' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( TVSR_FILE ), array( __CLASS__, 'links' ) );
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=tvsr' ) ) . '">' . esc_html__( 'Open report', 'tallyvane-stock-runway' ) . '</a>' );
		return $links;
	}

	/**
	 * Menu item under WooCommerce.
	 */
	public static function menu() {
		add_submenu_page( 'woocommerce', __( 'Stock Runway', 'tallyvane-stock-runway' ), __( 'Stock Runway', 'tallyvane-stock-runway' ), self::CAP, 'tvsr', array( __CLASS__, 'page' ) );
	}

	/**
	 * Styles on our page only.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, 'tvsr' ) ) {
			return;
		}
		wp_enqueue_style( 'tvsr-admin', TVSR_URL . 'assets/css/admin.css', array(), TVSR_VERSION );
	}

	/**
	 * Stops the request unless the user may manage the shop.
	 */
	private static function guard() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'tallyvane-stock-runway' ) );
		}
	}

	/**
	 * Back to a tab with a notice.
	 *
	 * @param string $tab Tab.
	 * @param string $msg Notice key.
	 */
	private static function back( $tab, $msg ) {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'     => 'tvsr',
					'tab'      => $tab,
					'tvsr_msg' => $msg,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Reads a whole number from the posted form, within limits.
	 *
	 * @param array  $post Posted fields (nonce already checked).
	 * @param string $key Field.
	 * @param int    $min Lowest.
	 * @param int    $max Highest.
	 * @param int    $def Default.
	 * @return int
	 */
	private static function posted_int( array $post, $key, $min, $max, $def ) {
		$v = isset( $post[ $key ] ) ? absint( $post[ $key ] ) : $def;
		return min( $max, max( $min, $v ) );
	}

	/**
	 * Saves settings.
	 */
	public static function save() {
		self::guard();
		check_admin_referer( 'tvsr_save' );
		$d        = TVSR_Report::defaults();
		$post     = array();
		foreach ( array( 'window_days', 'lead_days', 'safety_days', 'cover_days', 'soon_days', 'dead_days' ) as $key ) {
			if ( isset( $_POST[ $key ] ) ) {
				$post[ $key ] = absint( wp_unslash( $_POST[ $key ] ) );
			}
		}
		$email_to = isset( $_POST['email_to'] ) ? sanitize_email( wp_unslash( $_POST['email_to'] ) ) : '';
		$settings = array(
			'window_days' => self::posted_int( $post, 'window_days', 7, 365, $d['window_days'] ),
			'lead_days'   => self::posted_int( $post, 'lead_days', 0, 365, $d['lead_days'] ),
			'safety_days' => self::posted_int( $post, 'safety_days', 0, 180, $d['safety_days'] ),
			'cover_days'  => self::posted_int( $post, 'cover_days', 1, 365, $d['cover_days'] ),
			'soon_days'   => self::posted_int( $post, 'soon_days', 0, 90, $d['soon_days'] ),
			'dead_days'   => self::posted_int( $post, 'dead_days', 14, 730, $d['dead_days'] ),
			'email_on'    => empty( $_POST['email_on'] ) ? 0 : 1,
			'email_to'    => is_email( $email_to ) ? $email_to : $d['email_to'],
		);
		update_option( TVSR_Report::OPTION, $settings, false );
		TVSR_Report::clear_cache();
		TVSR_Email::schedule();
		self::back( 'settings', 'saved' );
	}

	/**
	 * Rebuilds the report now.
	 */
	public static function recalc() {
		self::guard();
		check_admin_referer( 'tvsr_recalc' );
		TVSR_Report::get( true );
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'runway';
		self::back( $tab, 'recalc' );
	}

	/**
	 * Sends the weekly email now, to check it arrives.
	 */
	public static function test_email() {
		self::guard();
		check_admin_referer( 'tvsr_test_email' );
		self::back( 'settings', TVSR_Email::send() ? 'mail_ok' : 'mail_fail' );
	}

	/**
	 * CSV download of the whole report.
	 */
	public static function csv() {
		self::guard();
		check_admin_referer( 'tvsr_csv' );
		$report = TVSR_Report::get();
		$labels = self::status_labels();
		$df     = 'Y-m-d';
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=stock-runway-' . gmdate( 'Y-m-d' ) . '.csv' );
		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, array( 'Product', 'SKU', 'Product ID', 'In stock', 'Sold in window', 'Per week', 'Days left', 'Runs out', 'Reorder by', 'Order qty', 'Status', 'Dead stock', 'Days since last sale', 'Unit value', 'Value basis', 'Money tied up' ), ',', '"', '\\' );
		foreach ( $report['rows'] as $r ) {
			fputcsv(
				$out,
				array(
					self::csv_safe( $r['name'] ),
					self::csv_safe( $r['sku'] ),
					$r['id'],
					wc_stock_amount( $r['stock'] ),
					$r['units'],
					round( $r['weekly'], 2 ),
					null === $r['days_left'] ? '' : round( $r['days_left'], 1 ),
					$r['stockout_ts'] ? wp_date( $df, $r['stockout_ts'] ) : '',
					$r['reorder_ts'] ? wp_date( $df, $r['reorder_ts'] ) : '',
					$r['order_qty'],
					$labels[ $r['status'] ],
					$r['dead'] ? 'yes' : 'no',
					null === $r['idle_days'] ? '' : $r['idle_days'],
					round( $r['unit_value'], 2 ),
					$r['basis'],
					round( $r['tied_up'], 2 ),
				),
				',',
				'"',
				'\\'
			);
		}
		// Writing to php://output, not a file on disk.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $out );
		exit;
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
	 * Plain-words status names.
	 *
	 * @return array
	 */
	private static function status_labels() {
		return array(
			'out'      => __( 'Out of stock', 'tallyvane-stock-runway' ),
			'now'      => __( 'Reorder now', 'tallyvane-stock-runway' ),
			'soon'     => __( 'Reorder soon', 'tallyvane-stock-runway' ),
			'ok'       => __( 'OK', 'tallyvane-stock-runway' ),
			'no_sales' => __( 'No sales in window', 'tallyvane-stock-runway' ),
		);
	}

	/**
	 * Admin action URL with a nonce.
	 *
	 * @param string $action Action.
	 * @param array  $extra  Extra query args.
	 * @return string
	 */
	private static function action_url( $action, $extra = array() ) {
		return wp_nonce_url( add_query_arg( array_merge( array( 'action' => $action ), $extra ), admin_url( 'admin-post.php' ) ), $action );
	}

	/**
	 * The page.
	 */
	public static function page() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		// Read-only tab switch and notice key; no data is changed here.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'runway';
		$msg = isset( $_GET['tvsr_msg'] ) ? sanitize_key( wp_unslash( $_GET['tvsr_msg'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $tab, array( 'runway', 'dead', 'desk', 'settings' ), true ) ) {
			$tab = 'runway';
		}
		$report = TVSR_Report::get();
		$t      = $report['totals'];
		$tabs   = array(
			'runway'   => __( 'Runway', 'tallyvane-stock-runway' ),
			'dead'     => __( 'Dead stock', 'tallyvane-stock-runway' ),
			'desk'     => __( 'Reorder Desk', 'tallyvane-stock-runway' ),
			'settings' => __( 'Settings', 'tallyvane-stock-runway' ),
		);
		$notices = array(
			'saved'     => __( 'Settings saved. The report has been rebuilt with them.', 'tallyvane-stock-runway' ),
			'recalc'    => __( 'Report rebuilt from your latest orders and stock.', 'tallyvane-stock-runway' ),
			'mail_ok'   => __( 'Email sent. If it does not arrive, check your site can send email (an SMTP plugin usually fixes this).', 'tallyvane-stock-runway' ),
			'mail_fail' => __( 'WordPress could not send the email. Check the address, and that your site can send email.', 'tallyvane-stock-runway' ),
		);
		?>
		<div class="wrap tvsr">
			<h1><?php esc_html_e( 'Stock Runway', 'tallyvane-stock-runway' ); ?></h1>
			<?php if ( isset( $notices[ $msg ] ) ) : ?>
				<div class="notice <?php echo esc_attr( 'mail_fail' === $msg ? 'notice-error' : 'notice-success' ); ?> is-dismissible"><p><?php echo esc_html( $notices[ $msg ] ); ?></p></div>
			<?php endif; ?>
			<nav class="nav-tab-wrapper">
				<?php foreach ( $tabs as $key => $label ) : ?>
					<a class="nav-tab <?php echo esc_attr( $key === $tab ? 'nav-tab-active' : '' ); ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=tvsr&tab=' . $key ) ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>

			<?php if ( 'settings' !== $tab && 'desk' !== $tab ) : ?>
				<div class="tvsr-cards">
					<div class="tvsr-card tvsr-red"><span><?php echo esc_html( $t['now'] + $t['out'] ); ?></span><?php esc_html_e( 'reorder now or out of stock', 'tallyvane-stock-runway' ); ?></div>
					<div class="tvsr-card tvsr-amber"><span><?php echo esc_html( $t['soon'] ); ?></span>
						<?php
						/* translators: %d: days. */
						echo esc_html( sprintf( __( 'reorder within %d days', 'tallyvane-stock-runway' ), (int) $report['settings']['soon_days'] ) );
						?>
					</div>
					<div class="tvsr-card"><span><?php echo wp_kses_post( wc_price( $t['dead_value'] ) ); ?></span>
						<?php
						/* translators: %d: number of dead stock products. */
						echo esc_html( sprintf( _n( 'tied up in %d dead stock product', 'tied up in %d dead stock products', $t['dead'], 'tallyvane-stock-runway' ), $t['dead'] ) );
						?>
					</div>
					<div class="tvsr-card"><span><?php echo esc_html( $t['products'] ); ?></span><?php esc_html_e( 'products with stock tracking', 'tallyvane-stock-runway' ); ?></div>
				</div>
				<p class="tvsr-meta">
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: days in the sales window, 2: time since the report was built. */
							__( 'Based on paid orders from the last %1$d days. Updated %2$s ago.', 'tallyvane-stock-runway' ),
							(int) $report['window'],
							human_time_diff( (int) $report['generated'] )
						)
					);
					?>
					<a class="button" href="<?php echo esc_url( self::action_url( 'tvsr_recalc', array( 'tab' => $tab ) ) ); ?>"><?php esc_html_e( 'Recalculate now', 'tallyvane-stock-runway' ); ?></a>
					<a class="button" href="<?php echo esc_url( self::action_url( 'tvsr_csv' ) ); ?>"><?php esc_html_e( 'Download CSV', 'tallyvane-stock-runway' ); ?></a>
				</p>
			<?php endif; ?>

			<?php
			if ( 'runway' === $tab ) {
				self::runway_table( $report );
			} elseif ( 'dead' === $tab ) {
				self::dead_table( $report );
			} elseif ( 'desk' === $tab ) {
				TVSR_Desk::tab();
			} else {
				self::settings_form( $report['settings'] );
			}
			?>
		</div>
		<?php
	}

	/**
	 * Product name cell.
	 *
	 * @param array $r Row.
	 */
	private static function name_cell( array $r ) {
		echo '<td><a href="' . esc_url( (string) $r['edit_url'] ) . '">' . esc_html( $r['name'] ) . '</a>';
		if ( '' !== $r['sku'] ) {
			echo ' <span class="tvsr-sku">' . esc_html( $r['sku'] ) . '</span>';
		}
		echo '</td>';
	}

	/**
	 * Runway table.
	 *
	 * @param array $report Report.
	 */
	private static function runway_table( array $report ) {
		$labels = self::status_labels();
		$df     = get_option( 'date_format' );
		if ( empty( $report['rows'] ) ) {
			echo '<p>' . esc_html__( 'No products track stock yet. Turn on "Track stock quantity" in a product\'s Inventory tab and it will appear here.', 'tallyvane-stock-runway' ) . '</p>';
			return;
		}
		?>
		<table class="widefat striped tvsr-table">
			<thead><tr>
				<th><?php esc_html_e( 'Product', 'tallyvane-stock-runway' ); ?></th>
				<th><?php esc_html_e( 'Status', 'tallyvane-stock-runway' ); ?></th>
				<th class="num"><?php esc_html_e( 'In stock', 'tallyvane-stock-runway' ); ?></th>
				<th class="num"><?php esc_html_e( 'Sold per week', 'tallyvane-stock-runway' ); ?></th>
				<th class="num"><?php esc_html_e( 'Days left', 'tallyvane-stock-runway' ); ?></th>
				<th><?php esc_html_e( 'Runs out', 'tallyvane-stock-runway' ); ?></th>
				<th><?php esc_html_e( 'Reorder by', 'tallyvane-stock-runway' ); ?></th>
				<th class="num"><?php esc_html_e( 'Order about', 'tallyvane-stock-runway' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $report['rows'] as $r ) : ?>
				<tr>
					<?php self::name_cell( $r ); ?>
					<td><span class="tvsr-badge tvsr-<?php echo esc_attr( $r['status'] ); ?>"><?php echo esc_html( $labels[ $r['status'] ] ); ?></span></td>
					<td class="num"><?php echo esc_html( wc_stock_amount( $r['stock'] ) ); ?></td>
					<td class="num"><?php echo esc_html( number_format_i18n( $r['weekly'], 1 ) ); ?></td>
					<td class="num"><?php echo esc_html( null === $r['days_left'] ? '-' : number_format_i18n( $r['days_left'], 0 ) ); ?></td>
					<td><?php echo esc_html( $r['stockout_ts'] ? wp_date( $df, $r['stockout_ts'] ) : '-' ); ?></td>
					<td><?php echo esc_html( $r['reorder_ts'] ? wp_date( $df, $r['reorder_ts'] ) : '-' ); ?></td>
					<td class="num"><?php echo esc_html( $r['order_qty'] > 0 ? number_format_i18n( $r['order_qty'] ) : '-' ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description">
			<?php
			$s = $report['settings'];
			echo esc_html(
				sprintf(
					/* translators: 1: lead time days, 2: safety days, 3: cover days. */
					__( 'Reorder by = the day stock runs out, minus your %1$d day supplier lead time and %2$d days of safety stock. Order about = enough for the lead time, safety stock and %3$d days of sales. Change these on the Settings tab.', 'tallyvane-stock-runway' ),
					(int) $s['lead_days'],
					(int) $s['safety_days'],
					(int) $s['cover_days']
				)
			);
			?>
		</p>
		<?php
	}

	/**
	 * Dead stock table.
	 *
	 * @param array $report Report.
	 */
	private static function dead_table( array $report ) {
		$rows = array_values(
			array_filter(
				$report['rows'],
				function ( $r ) {
					return $r['dead'];
				}
			)
		);
		usort(
			$rows,
			function ( $a, $b ) {
				return $b['tied_up'] <=> $a['tied_up'];
			}
		);
		$days = (int) $report['settings']['dead_days'];
		if ( empty( $rows ) ) {
			/* translators: %d: days. */
			echo '<p>' . esc_html( sprintf( __( 'No dead stock: every product with stock has sold in the last %d days.', 'tallyvane-stock-runway' ), $days ) ) . '</p>';
			return;
		}
		?>
		<p>
			<?php
			/* translators: %d: days. */
			echo esc_html( sprintf( __( 'Products with stock on the shelf and no paid sale in the last %d days, biggest money first. Ideas: a sale, a bundle, or stop reordering.', 'tallyvane-stock-runway' ), $days ) );
			?>
		</p>
		<table class="widefat striped tvsr-table">
			<thead><tr>
				<th><?php esc_html_e( 'Product', 'tallyvane-stock-runway' ); ?></th>
				<th class="num"><?php esc_html_e( 'In stock', 'tallyvane-stock-runway' ); ?></th>
				<th><?php esc_html_e( 'Last sale', 'tallyvane-stock-runway' ); ?></th>
				<th class="num"><?php esc_html_e( 'Unit value', 'tallyvane-stock-runway' ); ?></th>
				<th class="num"><?php esc_html_e( 'Money tied up', 'tallyvane-stock-runway' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $rows as $r ) : ?>
				<tr>
					<?php self::name_cell( $r ); ?>
					<td class="num"><?php echo esc_html( wc_stock_amount( $r['stock'] ) ); ?></td>
					<td>
						<?php
						if ( null === $r['idle_days'] ) {
							/* translators: %d: days. */
							echo esc_html( sprintf( __( 'None in %d days', 'tallyvane-stock-runway' ), $days ) );
						} else {
							/* translators: %d: days. */
							echo esc_html( sprintf( _n( '%d day ago', '%d days ago', $r['idle_days'], 'tallyvane-stock-runway' ), $r['idle_days'] ) );
						}
						?>
					</td>
					<td class="num"><?php echo wp_kses_post( wc_price( $r['unit_value'] ) ); ?><?php echo 'price' === $r['basis'] ? ' <span class="tvsr-sku">' . esc_html__( 'price', 'tallyvane-stock-runway' ) . '</span>' : ''; ?></td>
					<td class="num"><strong><?php echo wp_kses_post( wc_price( $r['tied_up'] ) ); ?></strong></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( $report['totals']['any_price'] ) : ?>
			<p class="description"><?php esc_html_e( 'Products marked "price" have no cost price saved, so their value uses the selling price. Turn on Cost of Goods in WooCommerce (or the Cost of Goods plugin) to see what you actually paid.', 'tallyvane-stock-runway' ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Number field row.
	 *
	 * @param string $key   Field.
	 * @param string $label Label.
	 * @param string $help  Help text.
	 * @param array  $s     Settings.
	 */
	private static function number_row( $key, $label, $help, array $s ) {
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( 'tvsr_' . $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td><input type="number" min="0" class="small-text" id="<?php echo esc_attr( 'tvsr_' . $key ); ?>" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( (string) (int) $s[ $key ] ); ?>"> <?php esc_html_e( 'days', 'tallyvane-stock-runway' ); ?>
				<p class="description"><?php echo esc_html( $help ); ?></p></td>
		</tr>
		<?php
	}

	/**
	 * Settings form.
	 *
	 * @param array $s Settings.
	 */
	private static function settings_form( array $s ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="tvsr_save">
			<?php wp_nonce_field( 'tvsr_save' ); ?>
			<table class="form-table" role="presentation">
				<?php
				self::number_row( 'window_days', __( 'Sales window', 'tallyvane-stock-runway' ), __( 'How many days of paid orders to average. 60 suits most shops; use 28 if sales change fast.', 'tallyvane-stock-runway' ), $s );
				self::number_row( 'lead_days', __( 'Supplier lead time', 'tallyvane-stock-runway' ), __( 'Days from placing an order with your supplier to having the stock.', 'tallyvane-stock-runway' ), $s );
				self::number_row( 'safety_days', __( 'Safety stock', 'tallyvane-stock-runway' ), __( 'Extra days of stock to keep in case of a busy week or a late delivery.', 'tallyvane-stock-runway' ), $s );
				self::number_row( 'cover_days', __( 'Each order covers', 'tallyvane-stock-runway' ), __( 'Days of sales each reorder should last once it arrives.', 'tallyvane-stock-runway' ), $s );
				self::number_row( 'soon_days', __( '"Reorder soon" warning', 'tallyvane-stock-runway' ), __( 'Flag products whose reorder date is this close.', 'tallyvane-stock-runway' ), $s );
				self::number_row( 'dead_days', __( 'Dead stock after', 'tallyvane-stock-runway' ), __( 'A product with stock and no sale for this long counts as dead stock.', 'tallyvane-stock-runway' ), $s );
				?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Weekly email', 'tallyvane-stock-runway' ); ?></th>
					<td>
						<label><input type="checkbox" name="email_on" value="1" <?php checked( ! empty( $s['email_on'] ) ); ?>> <?php esc_html_e( 'Every Monday, email the products to reorder and the dead stock total', 'tallyvane-stock-runway' ); ?></label>
						<p><input type="email" class="regular-text" name="email_to" value="<?php echo esc_attr( $s['email_to'] ); ?>" aria-label="<?php esc_attr_e( 'Email address', 'tallyvane-stock-runway' ); ?>"></p>
						<p class="description"><?php esc_html_e( 'Sent by your own site with WordPress mail. Nothing leaves your shop for any other service.', 'tallyvane-stock-runway' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button( __( 'Save settings', 'tallyvane-stock-runway' ) ); ?>
		</form>
		<p><a class="button" href="<?php echo esc_url( self::action_url( 'tvsr_test_email' ) ); ?>"><?php esc_html_e( 'Send the email now', 'tallyvane-stock-runway' ); ?></a></p>
		<?php
	}
}
