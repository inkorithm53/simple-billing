<?php
/**
 * Plugin Name: Simple Billing
 * Plugin URI: https://github.com/inkorithm53/simple-billing
 * Description: Lightweight GST invoicing with customer management, configurable GST rates, PDF generation and email delivery.
 * Version: 1.1.0
 * Requires PHP: 7.4
 * Author: Sourabh Singh
 * Author URI: https://github.com/inkorithm53
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: simple-billing
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/pdf.php';

final class SB_Billing {

	const VER = '1.1.0';

	const FIELDS = array(
		'sb_customer' => array(
			'email'    => array( 'Email', 'email' ),
			'phone'    => array( 'Phone', 'text' ),
			'gstin'    => array( 'GSTIN', 'text' ),
			'state'    => array( 'State', 'text' ),
			'billing'  => array( 'Billing address', 'textarea' ),
			'shipping' => array( 'Shipping address', 'textarea' ),
		),
		'sb_item'     => array(
			'type'  => array( 'Type', 'type' ),
			'price' => array( 'Rate', 'number' ),
			'tax'   => array( 'GST %', 'gst' ),
			'desc'  => array( 'Description', 'textarea' ),
		),
	);

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'settings' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'boxes' ) );
		add_action( 'save_post', array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_sb_send', array( __CLASS__, 'send' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'template_redirect', array( __CLASS__, 'front' ) );
		add_filter( 'manage_sb_invoice_posts_columns', array( __CLASS__, 'cols' ) );
		add_action( 'manage_sb_invoice_posts_custom_column', array( __CLASS__, 'col' ), 10, 2 );
		add_filter( 'manage_sb_item_posts_columns', array( __CLASS__, 'item_cols' ) );
		add_action( 'manage_sb_item_posts_custom_column', array( __CLASS__, 'item_col' ), 10, 2 );
	}

	/* ---------- Helpers ---------- */

	public static function opt() {
		return wp_parse_args(
			get_option( 'sb_settings', array() ),
			array(
				'name'         => get_bloginfo( 'name' ),
				'address'      => '',
				'gstin'        => '',
				'logo'         => '',
				'sign'         => '',
				'prefix_product' => 'PRD-',
				'next_product'   => 1,
				'prefix_service' => 'SRV-',
				'next_service'   => 1,
				'symbol'       => '₹',
				'days'         => 30,
				'rates'        => '0, 5, 12, 18, 28',
				'tax'          => 18,
				'notes'        => 'Thank you for your business.',
				'terms'        => '',
			)
		);
	}

	/** GST rates list (full rate, e.g. 18 = 9% CGST + 9% SGST). */
	public static function rates() {
		$r = array_map( 'floatval', preg_split( '/[\s,]+/', (string) self::opt()['rates'], -1, PREG_SPLIT_NO_EMPTY ) );
		$r = array_values( array_unique( $r ) );
		sort( $r );
		return $r ? $r : array( 0.0 );
	}

	private static function gst_options( $sel ) {
		$r = self::rates();
		if ( '' !== $sel && ! in_array( (float) $sel, $r, true ) ) {
			$r[] = (float) $sel;
			sort( $r );
		}
		$h = '';
		foreach ( $r as $v ) {
			$h .= '<option value="' . esc_attr( $v ) . '"' . selected( (float) $sel === $v, true, false ) . '>' . esc_html( $v ) . '%</option>';
		}
		return $h;
	}

	private static function type_options( $sel ) {
		$h = '';
		foreach ( array( 'product' => 'Product', 'service' => 'Service' ) as $k => $l ) {
			$h .= '<option value="' . esc_attr( $k ) . '"' . selected( $sel, $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		return $h;
	}

	/** GST is always split equally into CGST and SGST. */
	public static function calc( $items, $disc ) {
		$sub = 0;
		$tax = 0;
		foreach ( $items as $it ) {
			$a    = $it['qty'] * $it['rate'];
			$sub += $a;
			$tax += $a * $it['tax'] / 100;
		}
		$disc = min( max( 0, $disc ), $sub );
		if ( $sub > 0 ) {
			$tax *= ( $sub - $disc ) / $sub;
		}
		$sub  = round( $sub, 2 );
		$tax  = round( $tax, 2 );
		$half = round( $tax / 2, 2 );
		return array(
			'sub'   => $sub,
			'disc'  => round( $disc, 2 ),
			'tax'   => $tax,
			'cgst'  => $half,
			'sgst'  => round( $tax - $half, 2 ),
			'total' => round( $sub - $disc + $tax, 2 ),
		);
	}

	private static function money( $v, $pdf = false ) {
		$s = self::opt()['symbol'];
		if ( $pdf ) {
			$s = str_replace( '₹', 'Rs. ', $s );
		}
		return $s . number_format( (float) $v, 2 );
	}

	private static function fmt_date( $d ) {
		$o = $d ? DateTime::createFromFormat( 'Y-m-d', $d ) : false;
		return $o ? $o->format( 'd M Y' ) : '';
	}

	/** Next number from the Product or Service series. */
	private static function next_number( $type ) {
		$o  = self::opt();
		$pk = 'service' === $type ? 'prefix_service' : 'prefix_product';
		$nk = 'service' === $type ? 'next_service' : 'next_product';
		$n  = max( 1, (int) $o[ $nk ] );
		$o[ $nk ] = $n + 1;
		update_option( 'sb_settings', $o );
		return $o[ $pk ] . str_pad( (string) $n, 4, '0', STR_PAD_LEFT );
	}

	public static function link( $id ) {
		return add_query_arg( 'k', get_post_meta( $id, '_sb_key', true ), get_permalink( $id ) );
	}

	public static function pdf_link( $id ) {
		return add_query_arg( 'pdf', 1, self::link( $id ) );
	}

	/* ---------- Post types ---------- */

	public static function register() {
		register_post_type( 'sb_invoice', array(
			'labels'              => array(
				'name' => 'Billing', 'singular_name' => 'Invoice', 'menu_name' => 'Billing',
				'all_items' => 'Invoices', 'add_new' => 'New Invoice', 'add_new_item' => 'New Invoice',
				'edit_item' => 'Edit Invoice', 'search_items' => 'Search Invoices',
			),
			'public'              => true,
			'exclude_from_search' => true,
			'has_archive'         => false,
			'show_in_rest'        => false,
			'menu_icon'           => 'dashicons-media-spreadsheet',
			'menu_position'       => 26,
			'capability_type'     => 'page',
			'map_meta_cap'        => true,
			'supports'            => array( 'title' ),
			'rewrite'             => array( 'slug' => 'invoice', 'with_front' => false ),
		) );
		foreach ( array(
			'sb_customer' => array( 'Customers', 'Customer' ),
			'sb_item'     => array( 'Items', 'Item' ),
		) as $type => $l ) {
			register_post_type( $type, array(
				'labels'          => array(
					'name' => $l[0], 'singular_name' => $l[1], 'add_new' => 'Add ' . $l[1],
					'add_new_item' => 'Add ' . $l[1], 'edit_item' => 'Edit ' . $l[1],
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => 'edit.php?post_type=sb_invoice',
				'show_in_rest'    => false,
				'capability_type' => 'page',
				'map_meta_cap'    => true,
				'supports'        => array( 'title' ),
			) );
		}
	}

	public static function activate() {
		self::register();
		flush_rewrite_rules();
	}

	/* ---------- Settings ---------- */

	public static function menu() {
		add_submenu_page( 'edit.php?post_type=sb_invoice', 'Billing Settings', 'Settings', 'manage_options', 'sb-settings', array( __CLASS__, 'settings_page' ) );
	}

	public static function settings() {
		register_setting( 'sb_group', 'sb_settings', array( 'sanitize_callback' => array( __CLASS__, 'sanitize' ) ) );
	}

	public static function sanitize( $in ) {
		$o     = self::opt();
		$rates = array_filter(
			array_map( 'floatval', preg_split( '/[\s,]+/', (string) ( $in['rates'] ?? '' ), -1, PREG_SPLIT_NO_EMPTY ) ),
			function ( $v ) {
				return $v >= 0 && $v <= 100;
			}
		);
		$rates = array_values( array_unique( $rates ) );
		sort( $rates );
		return array(
			'name'           => sanitize_text_field( $in['name'] ?? '' ),
			'address'        => sanitize_textarea_field( $in['address'] ?? '' ),
			'gstin'          => sanitize_text_field( $in['gstin'] ?? '' ),
			'logo'           => esc_url_raw( $in['logo'] ?? '' ),
			'sign'           => esc_url_raw( $in['sign'] ?? '' ),
			'prefix_product' => sanitize_text_field( $in['prefix_product'] ?? 'PRD-' ),
			'next_product'   => max( 1, absint( $in['next_product'] ?? $o['next_product'] ) ),
			'prefix_service' => sanitize_text_field( $in['prefix_service'] ?? 'SRV-' ),
			'next_service'   => max( 1, absint( $in['next_service'] ?? $o['next_service'] ) ),
			'symbol'         => sanitize_text_field( $in['symbol'] ?? '₹' ),
			'days'           => absint( $in['days'] ?? 30 ),
			'rates'          => $rates ? implode( ', ', $rates ) : '0',
			'tax'            => max( 0, (float) ( $in['tax'] ?? 18 ) ),
			'notes'          => sanitize_textarea_field( $in['notes'] ?? '' ),
			'terms'          => sanitize_textarea_field( $in['terms'] ?? '' ),
		);
	}

	public static function settings_page() {
		$o = self::opt();
		$f = function ( $k, $label, $type = 'text', $hint = '' ) use ( $o ) {
			echo '<tr><th><label>' . esc_html( $label ) . '</label></th><td>';
			$n = 'sb_settings[' . $k . ']';
			if ( 'textarea' === $type ) {
				echo '<textarea class="large-text" rows="3" name="' . esc_attr( $n ) . '">' . esc_textarea( $o[ $k ] ) . '</textarea>';
			} elseif ( 'media' === $type ) {
				echo '<input type="url" class="regular-text" id="sb-m-' . esc_attr( $k ) . '" name="' . esc_attr( $n ) . '" value="' . esc_attr( $o[ $k ] ) . '"> <button class="button sb-media" data-target="#sb-m-' . esc_attr( $k ) . '">Select</button>';
			} else {
				echo '<input type="' . esc_attr( $type ) . '" class="regular-text" name="' . esc_attr( $n ) . '" value="' . esc_attr( $o[ $k ] ) . '">';
			}
			if ( $hint ) {
				echo '<p class="description">' . esc_html( $hint ) . '</p>';
			}
			echo '</td></tr>';
		};
		echo '<div class="wrap"><h1>Billing Settings</h1><form method="post" action="options.php">';
		settings_fields( 'sb_group' );
		echo '<table class="form-table">';
		$f( 'name', 'Business name' );
		$f( 'address', 'Business address', 'textarea' );
		$f( 'gstin', 'GSTIN' );
		$f( 'logo', 'Logo', 'media', 'Use a PNG or JPG from your Media Library (it is embedded in the PDF).' );
		$f( 'sign', 'Signature image', 'media' );
		$f( 'prefix_product', 'Product invoice prefix' );
		$f( 'next_product', 'Next product invoice number', 'number' );
		$f( 'prefix_service', 'Service invoice prefix' );
		$f( 'next_service', 'Next service invoice number', 'number' );
		$f( 'rates', 'GST rates', 'text', 'Comma separated, add or remove as needed. 18 means 9% CGST + 9% SGST.' );
		$f( 'tax', 'Default GST % for new rows', 'number' );
		$f( 'symbol', 'Currency symbol' );
		$f( 'days', 'Default due days', 'number' );
		$f( 'notes', 'Default notes', 'textarea' );
		$f( 'terms', 'Default terms & conditions', 'textarea' );
		echo '</table>';
		submit_button();
		echo '</form></div>';
	}

	/* ---------- Assets ---------- */

	public static function assets( $hook ) {
		$s      = get_current_screen();
		$is_inv = $s && 'sb_invoice' === $s->post_type && 'post' === $s->base;
		$is_set = false !== strpos( $hook, 'sb-settings' );
		if ( ! $is_inv && ! $is_set ) {
			return;
		}
		$u = plugin_dir_url( __FILE__ ) . 'assets/';
		wp_enqueue_style( 'sb-admin', $u . 'admin.css', array(), self::VER );
		wp_enqueue_script( 'sb-admin', $u . 'admin.js', array( 'jquery' ), self::VER, true );
		if ( $is_set ) {
			wp_enqueue_media();
		}
	}

	/* ---------- Meta boxes ---------- */

	public static function boxes() {
		add_meta_box( 'sb_inv', 'Invoice details', array( __CLASS__, 'inv_box' ), 'sb_invoice', 'normal', 'high' );
		add_meta_box( 'sb_simple', 'Details', array( __CLASS__, 'simple_box' ), array( 'sb_customer', 'sb_item' ), 'normal', 'high' );
	}

	public static function simple_box( $post ) {
		wp_nonce_field( 'sb_save', 'sb_nonce' );
		echo '<table class="form-table">';
		foreach ( self::FIELDS[ $post->post_type ] as $k => $f ) {
			$v = get_post_meta( $post->ID, '_sb_' . $k, true );
			$n = 'sb_f[' . $k . ']';
			echo '<tr><th>' . esc_html( $f[0] ) . '</th><td>';
			if ( 'textarea' === $f[1] ) {
				echo '<textarea class="large-text" rows="3" name="' . esc_attr( $n ) . '">' . esc_textarea( $v ) . '</textarea>';
			} elseif ( 'type' === $f[1] ) {
				echo '<select name="' . esc_attr( $n ) . '">' . self::type_options( $v ? $v : 'product' ) . '</select>'; // phpcs:ignore WordPress.Security.EscapeOutput
			} elseif ( 'gst' === $f[1] ) {
				echo '<select name="' . esc_attr( $n ) . '">' . self::gst_options( '' === $v ? self::opt()['tax'] : $v ) . '</select> <span class="description">9% CGST + 9% SGST for 18%</span>'; // phpcs:ignore WordPress.Security.EscapeOutput
			} else {
				echo '<input class="regular-text" type="' . esc_attr( $f[1] ) . '"' . ( 'number' === $f[1] ? ' step="0.01" min="0"' : '' ) . ' name="' . esc_attr( $n ) . '" value="' . esc_attr( $v ) . '">';
			}
			echo '</td></tr>';
		}
		echo '</table>';
	}

	private static function row( $i, $r, $items ) {
		ob_start();
		?>
		<tr class="sb-row">
			<td>
				<select class="sb-pick" name="sb_items[<?php echo esc_attr( $i ); ?>][item]">
					<option value="">— Pick item —</option>
					<?php foreach ( $items as $d ) : ?>
						<option value="<?php echo (int) $d['id']; ?>" data-type="<?php echo esc_attr( $d['type'] ); ?>" data-name="<?php echo esc_attr( $d['title'] ); ?>" data-desc="<?php echo esc_attr( $d['desc'] ); ?>" data-rate="<?php echo esc_attr( $d['price'] ); ?>" data-tax="<?php echo esc_attr( $d['tax'] ); ?>" <?php selected( (int) $r['item'], $d['id'] ); ?>><?php echo esc_html( $d['title'] ); ?></option>
					<?php endforeach; ?>
				</select>
				<input type="text" class="n" placeholder="Item name" name="sb_items[<?php echo esc_attr( $i ); ?>][name]" value="<?php echo esc_attr( $r['name'] ); ?>">
				<textarea class="d" rows="1" placeholder="Description" name="sb_items[<?php echo esc_attr( $i ); ?>][desc]"><?php echo esc_textarea( $r['desc'] ); ?></textarea>
			</td>
			<td><input type="number" step="0.01" min="0" class="r" name="sb_items[<?php echo esc_attr( $i ); ?>][rate]" value="<?php echo esc_attr( $r['rate'] ); ?>"></td>
			<td><select class="t" name="sb_items[<?php echo esc_attr( $i ); ?>][tax]"><?php echo self::gst_options( $r['tax'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></select></td>
			<td><input type="number" step="0.01" min="0" class="q" name="sb_items[<?php echo esc_attr( $i ); ?>][qty]" value="<?php echo esc_attr( $r['qty'] ); ?>"></td>
			<td class="amt"><span class="a">0.00</span></td>
			<td><a href="#" class="sb-del" title="Remove">&times;</a></td>
		</tr>
		<?php
		return ob_get_clean();
	}

	public static function inv_box( $post ) {
		wp_nonce_field( 'sb_save', 'sb_nonce' );
		$o = self::opt();
		$g = function ( $k, $d = '' ) use ( $post ) {
			$v = get_post_meta( $post->ID, $k, true );
			return ( '' === $v || array() === $v ) ? $d : $v;
		};
		$q    = array( 'post_type' => 'sb_customer', 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC', 'no_found_rows' => true );
		$cust = get_posts( $q );
		$q['post_type'] = 'sb_item';
		$prod = array();
		foreach ( get_posts( $q ) as $p ) {
			$prod[] = array(
				'id'    => $p->ID,
				'title' => $p->post_title,
				'type'  => get_post_meta( $p->ID, '_sb_type', true ) ? get_post_meta( $p->ID, '_sb_type', true ) : 'product',
				'price' => get_post_meta( $p->ID, '_sb_price', true ),
				'tax'   => get_post_meta( $p->ID, '_sb_tax', true ),
				'desc'  => get_post_meta( $p->ID, '_sb_desc', true ),
			);
		}
		$blank = array( 'item' => 0, 'name' => '', 'desc' => '', 'rate' => '', 'tax' => $o['tax'], 'qty' => 1 );
		$rows  = $g( '_sb_items', array() );
		if ( ! is_array( $rows ) || ! $rows ) {
			$rows = array( $blank );
		}
		$cid    = (int) $g( '_sb_customer', 0 );
		$status = $g( '_sb_status', 'draft' );
		$num    = $g( '_sb_number' );
		$type   = $g( '_sb_type', 'product' );
		?>
		<div id="sb-box">
			<div class="sb-grid">
				<div>
					<label>Invoice type</label>
					<?php if ( $num ) : ?>
						<input type="text" id="sb-type" value="<?php echo esc_attr( $type ); ?>" readonly style="text-transform:capitalize">
					<?php else : ?>
						<select name="sb_type" id="sb-type"><?php echo self::type_options( $type ); // phpcs:ignore WordPress.Security.EscapeOutput ?></select>
					<?php endif; ?>
				</div>
				<div>
					<label>Invoice #</label>
					<input type="text" value="<?php echo esc_attr( $num ? $num : 'Auto-assigned on save' ); ?>" readonly>
				</div>
				<div>
					<label>Issue date</label>
					<input type="date" name="sb_issue" value="<?php echo esc_attr( $g( '_sb_issue', wp_date( 'Y-m-d' ) ) ); ?>">
				</div>
				<div>
					<label>Due date</label>
					<input type="date" name="sb_due" value="<?php echo esc_attr( $g( '_sb_due', wp_date( 'Y-m-d', time() + DAY_IN_SECONDS * (int) $o['days'] ) ) ); ?>">
				</div>
			</div>

			<div class="sb-grid">
				<div>
					<label>Billed to (customer)</label>
					<select name="sb_customer" id="sb-customer">
						<option value="">— Select customer —</option>
						<?php foreach ( $cust as $c ) : ?>
							<option value="<?php echo (int) $c->ID; ?>"
								data-billing="<?php echo esc_attr( get_post_meta( $c->ID, '_sb_billing', true ) ); ?>"
								data-shipping="<?php echo esc_attr( get_post_meta( $c->ID, '_sb_shipping', true ) ); ?>"
								data-state="<?php echo esc_attr( get_post_meta( $c->ID, '_sb_state', true ) ); ?>"
								<?php selected( $cid, $c->ID ); ?>><?php echo esc_html( $c->post_title ); ?></option>
						<?php endforeach; ?>
					</select>
					<p><a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=sb_customer' ) ); ?>" target="_blank">+ Add new customer</a></p>
				</div>
				<div>
					<label>Place of supply</label>
					<input type="text" id="sb-pos" name="sb_pos" value="<?php echo esc_attr( $g( '_sb_pos' ) ); ?>">
				</div>
				<div>
					<label>Status</label>
					<select name="sb_status">
						<?php foreach ( array( 'draft' => 'Draft', 'sent' => 'Sent', 'paid' => 'Paid' ) as $k => $l ) : ?>
							<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $status, $k ); ?>><?php echo esc_html( $l ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
			</div>

			<div class="sb-grid">
				<div><label>Billing address</label><textarea rows="4" id="sb-billing" name="sb_billing"><?php echo esc_textarea( $g( '_sb_billing' ) ); ?></textarea></div>
				<div><label>Shipping address</label><textarea rows="4" id="sb-shipping" name="sb_shipping"><?php echo esc_textarea( $g( '_sb_shipping' ) ); ?></textarea></div>
			</div>

			<table class="widefat sb-items">
				<thead><tr><th>Item</th><th>Rate</th><th>GST %</th><th>Qty</th><th>Amount</th><th></th></tr></thead>
				<tbody id="sb-rows">
					<?php
					foreach ( array_values( $rows ) as $i => $r ) {
						echo self::row( $i, $r, $prod ); // phpcs:ignore WordPress.Security.EscapeOutput
					}
					?>
				</tbody>
			</table>
			<script type="text/template" id="sb-tpl"><?php echo self::row( '__i__', $blank, $prod ); // phpcs:ignore WordPress.Security.EscapeOutput ?></script>
			<p><button type="button" class="button" id="sb-add">+ Add item</button>
			<a class="button" target="_blank" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=sb_item' ) ); ?>">+ Create new item</a></p>

			<div class="sb-totals">
				<p>Subtotal <b id="sb-sub">0.00</b></p>
				<p>Discount <input type="number" step="0.01" min="0" id="sb-discount" name="sb_discount" value="<?php echo esc_attr( $g( '_sb_discount', 0 ) ); ?>"></p>
				<p>CGST <b id="sb-cgst">0.00</b></p>
				<p>SGST <b id="sb-sgst">0.00</b></p>
				<p class="sb-grand">Total (<?php echo esc_html( $o['symbol'] ); ?>) <b id="sb-total">0.00</b></p>
			</div>

			<div class="sb-grid">
				<div><label>Notes</label><textarea rows="3" name="sb_notes"><?php echo esc_textarea( $g( '_sb_notes', $o['notes'] ) ); ?></textarea></div>
				<div><label>Terms and conditions</label><textarea rows="3" name="sb_terms"><?php echo esc_textarea( $g( '_sb_terms', $o['terms'] ) ); ?></textarea></div>
			</div>

			<?php if ( $num && 'auto-draft' !== $post->post_status ) : ?>
				<p class="sb-actions">
					<a class="button button-primary" href="<?php echo esc_url( self::pdf_link( $post->ID ) ); ?>">Download PDF</a>
					<a class="button" target="_blank" href="<?php echo esc_url( self::link( $post->ID ) ); ?>">View / Print</a>
					<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=sb_send&id=' . $post->ID ), 'sb_send_' . $post->ID ) ); ?>">Email to customer (with PDF)</a>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/* ---------- Saving ---------- */

	public static function save( $id, $post ) {
		if ( ! isset( $_POST['sb_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['sb_nonce'] ) ), 'sb_save' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $id ) || 'auto-draft' === $post->post_status ) {
			return;
		}
		$t = $post->post_type;
		if ( 'sb_invoice' === $t ) {
			self::save_invoice( $id );
		} elseif ( isset( self::FIELDS[ $t ] ) ) {
			$p = isset( $_POST['sb_f'] ) ? (array) wp_unslash( $_POST['sb_f'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			foreach ( self::FIELDS[ $t ] as $k => $f ) {
				$v = $p[ $k ] ?? '';
				switch ( $f[1] ) {
					case 'email':
						$v = sanitize_email( $v );
						break;
					case 'textarea':
						$v = sanitize_textarea_field( $v );
						break;
					case 'number':
						$v = '' === $v ? '' : max( 0, (float) $v );
						break;
					case 'gst':
						$v = max( 0, (float) $v );
						break;
					case 'type':
						$v = 'service' === $v ? 'service' : 'product';
						break;
					default:
						$v = sanitize_text_field( $v );
				}
				update_post_meta( $id, '_sb_' . $k, $v );
			}
		}
	}

	private static function save_invoice( $id ) {
		$p     = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$items = array();
		foreach ( (array) ( $p['sb_items'] ?? array() ) as $r ) {
			$name = sanitize_text_field( $r['name'] ?? '' );
			$rate = max( 0, (float) ( $r['rate'] ?? 0 ) );
			if ( '' === $name && ! $rate ) {
				continue;
			}
			$items[] = array(
				'item' => absint( $r['item'] ?? 0 ),
				'name' => $name,
				'desc' => sanitize_textarea_field( $r['desc'] ?? '' ),
				'rate' => $rate,
				'tax'  => max( 0, (float) ( $r['tax'] ?? 0 ) ),
				'qty'  => ( isset( $r['qty'] ) && '' !== $r['qty'] ) ? max( 0, (float) $r['qty'] ) : 1,
			);
		}
		$date = function ( $v ) {
			$v = sanitize_text_field( $v );
			return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) ? $v : '';
		};
		$status = in_array( $p['sb_status'] ?? '', array( 'draft', 'sent', 'paid' ), true ) ? $p['sb_status'] : 'draft';
		$t      = self::calc( $items, (float) ( $p['sb_discount'] ?? 0 ) );

		// Type is fixed once a number exists.
		$number = get_post_meta( $id, '_sb_number', true );
		$type   = $number ? get_post_meta( $id, '_sb_type', true ) : ( ( $p['sb_type'] ?? '' ) === 'service' ? 'service' : 'product' );
		if ( ! $type ) {
			$type = 'product';
		}

		$meta = array(
			'_sb_type'     => $type,
			'_sb_customer' => absint( $p['sb_customer'] ?? 0 ),
			'_sb_issue'    => $date( $p['sb_issue'] ?? '' ),
			'_sb_due'      => $date( $p['sb_due'] ?? '' ),
			'_sb_pos'      => sanitize_text_field( $p['sb_pos'] ?? '' ),
			'_sb_billing'  => sanitize_textarea_field( $p['sb_billing'] ?? '' ),
			'_sb_shipping' => sanitize_textarea_field( $p['sb_shipping'] ?? '' ),
			'_sb_items'    => $items,
			'_sb_discount' => $t['disc'],
			'_sb_notes'    => sanitize_textarea_field( $p['sb_notes'] ?? '' ),
			'_sb_terms'    => sanitize_textarea_field( $p['sb_terms'] ?? '' ),
			'_sb_status'   => $status,
			'_sb_total'    => $t['total'],
		);
		foreach ( $meta as $k => $v ) {
			update_post_meta( $id, $k, $v );
		}
		if ( ! $number ) {
			update_post_meta( $id, '_sb_number', self::next_number( $type ) );
		}
		if ( ! get_post_meta( $id, '_sb_key', true ) ) {
			update_post_meta( $id, '_sb_key', wp_generate_password( 20, false ) );
		}
	}

	/* ---------- List tables ---------- */

	public static function cols( $c ) {
		return array(
			'cb'       => $c['cb'],
			'sb_num'   => 'Invoice #',
			'title'    => 'Title',
			'sb_type'  => 'Type',
			'sb_cust'  => 'Customer',
			'sb_due'   => 'Due',
			'sb_total' => 'Total',
			'sb_stat'  => 'Status',
		);
	}

	public static function col( $c, $id ) {
		switch ( $c ) {
			case 'sb_num':
				echo '<a href="' . esc_url( get_edit_post_link( $id ) ) . '"><b>' . esc_html( get_post_meta( $id, '_sb_number', true ) ) . '</b></a>';
				break;
			case 'sb_type':
				echo esc_html( ucfirst( get_post_meta( $id, '_sb_type', true ) ? get_post_meta( $id, '_sb_type', true ) : 'product' ) );
				break;
			case 'sb_cust':
				echo esc_html( get_post_field( 'post_title', (int) get_post_meta( $id, '_sb_customer', true ) ) );
				break;
			case 'sb_due':
				echo esc_html( self::fmt_date( get_post_meta( $id, '_sb_due', true ) ) );
				break;
			case 'sb_total':
				echo esc_html( self::money( get_post_meta( $id, '_sb_total', true ) ) );
				break;
			case 'sb_stat':
				$s   = get_post_meta( $id, '_sb_status', true );
				$due = get_post_meta( $id, '_sb_due', true );
				if ( 'paid' !== $s && $due && $due < wp_date( 'Y-m-d' ) ) {
					echo '<span style="color:#b32d2e">Overdue</span>';
				} else {
					echo esc_html( ucfirst( $s ? $s : 'draft' ) );
				}
		}
	}

	public static function item_cols( $c ) {
		return array(
			'cb'      => $c['cb'],
			'title'   => 'Name',
			'sb_type' => 'Type',
			'sb_rate' => 'Rate',
			'sb_gst'  => 'GST %',
		);
	}

	public static function item_col( $c, $id ) {
		if ( 'sb_type' === $c ) {
			echo esc_html( ucfirst( get_post_meta( $id, '_sb_type', true ) ? get_post_meta( $id, '_sb_type', true ) : 'product' ) );
		} elseif ( 'sb_rate' === $c ) {
			echo esc_html( self::money( get_post_meta( $id, '_sb_price', true ) ) );
		} elseif ( 'sb_gst' === $c ) {
			echo esc_html( (float) get_post_meta( $id, '_sb_tax', true ) . '%' );
		}
	}

	/* ---------- Invoice data (shared by page and PDF) ---------- */

	private static function data( $id ) {
		$g     = function ( $k, $d = '' ) use ( $id ) {
			$v = get_post_meta( $id, $k, true );
			return '' === $v ? $d : $v;
		};
		$cid   = (int) $g( '_sb_customer', 0 );
		$items = (array) $g( '_sb_items', array() );
		return array(
			'o'        => self::opt(),
			'num'      => $g( '_sb_number' ),
			'title'    => get_post_field( 'post_title', $id ),
			'issue'    => self::fmt_date( $g( '_sb_issue' ) ),
			'due'      => self::fmt_date( $g( '_sb_due' ) ),
			'pos'      => $g( '_sb_pos' ),
			'billing'  => $g( '_sb_billing' ),
			'shipping' => $g( '_sb_shipping' ),
			'notes'    => $g( '_sb_notes' ),
			'terms'    => $g( '_sb_terms' ),
			'items'    => $items,
			't'        => self::calc( $items, (float) $g( '_sb_discount', 0 ) ),
			'cust'     => $cid ? get_post_field( 'post_title', $cid ) : '',
			'gstin'    => $cid ? get_post_meta( $cid, '_sb_gstin', true ) : '',
		);
	}

	/* ---------- Email ---------- */

	public static function send() {
		$id = absint( $_GET['id'] ?? 0 );
		check_admin_referer( 'sb_send_' . $id );
		if ( 'sb_invoice' !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			wp_die( 'Not allowed.' );
		}
		$to = get_post_meta( (int) get_post_meta( $id, '_sb_customer', true ), '_sb_email', true );
		$ok = 0;
		if ( is_email( $to ) ) {
			$o    = self::opt();
			$num  = get_post_meta( $id, '_sb_number', true );
			$body = sprintf(
				"Hello,\n\nPlease find invoice %s for %s attached (due %s).\nYou can also view it online:\n%s\n\nRegards,\n%s",
				$num,
				self::money( get_post_meta( $id, '_sb_total', true ), true ),
				self::fmt_date( get_post_meta( $id, '_sb_due', true ) ),
				self::link( $id ),
				$o['name']
			);
			$dir  = trailingslashit( get_temp_dir() ) . 'sb-' . wp_generate_password( 8, false );
			$file = '';
			$att  = array();
			if ( wp_mkdir_p( $dir ) ) {
				$file = $dir . '/' . sanitize_file_name( 'Invoice-' . $num . '.pdf' );
				if ( false !== file_put_contents( $file, self::build_pdf( $id ) ) ) {
					$att[] = $file;
				}
			}
			$ok = wp_mail( $to, sprintf( 'Invoice %s from %s', $num, $o['name'] ), $body, '', $att ) ? 1 : 0;
			if ( $file && file_exists( $file ) ) {
				unlink( $file );
			}
			if ( is_dir( $dir ) ) {
				rmdir( $dir );
			}
			if ( $ok && 'paid' !== get_post_meta( $id, '_sb_status', true ) ) {
				update_post_meta( $id, '_sb_status', 'sent' );
			}
		}
		wp_safe_redirect( add_query_arg( 'sb_sent', $ok ? 1 : 2, get_edit_post_link( $id, 'url' ) ) );
		exit;
	}

	public static function notices() {
		if ( ! isset( $_GET['sb_sent'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		if ( '1' === $_GET['sb_sent'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice notice-success is-dismissible"><p>Invoice emailed to the customer with the PDF attached.</p></div>';
		} else {
			echo '<div class="notice notice-error is-dismissible"><p>Could not send: the customer has no valid email, or the mail failed.</p></div>';
		}
	}

	/* ---------- PDF ---------- */

	private static function load_img( $url ) {
		if ( ! $url || ! function_exists( 'imagecreatefromstring' ) ) {
			return null;
		}
		$u    = wp_upload_dir();
		$base = set_url_scheme( $u['baseurl'] );
		$url  = set_url_scheme( $url );
		if ( 0 !== strpos( $url, $base ) ) {
			return null;
		}
		$path = realpath( $u['basedir'] . urldecode( substr( $url, strlen( $base ) ) ) );
		$root = realpath( $u['basedir'] );
		if ( ! $path || ! $root || 0 !== strpos( $path, $root ) || ! is_readable( $path ) ) {
			return null;
		}
		$im = @imagecreatefromstring( (string) file_get_contents( $path ) );
		if ( ! $im ) {
			return null;
		}
		$w   = imagesx( $im );
		$h   = imagesy( $im );
		$nw  = min( $w, 600 );
		$nh  = max( 1, (int) round( $h * $nw / $w ) );
		$dst = imagecreatetruecolor( $nw, $nh );
		imagefill( $dst, 0, 0, imagecolorallocate( $dst, 255, 255, 255 ) );
		imagecopyresampled( $dst, $im, 0, 0, 0, 0, $nw, $nh, $w, $h );
		ob_start();
		imagejpeg( $dst, null, 85 );
		$d = ob_get_clean();
		return $d ? array( 'd' => $d, 'w' => $nw, 'h' => $nh ) : null;
	}

	public static function build_pdf( $id ) {
		$d = self::data( $id );
		$o = $d['o'];
		$t = $d['t'];
		$m = function ( $v ) {
			return self::money( $v, true );
		};
		$p = new SB_PDF();
		$L = 40;
		$R = 555;

		// Header.
		$y    = 40;
		$logo = self::load_img( $o['logo'] );
		if ( $logo ) {
			$h = 50;
			$w = $h * $logo['w'] / $logo['h'];
			if ( $w > 170 ) {
				$w = 170;
				$h = $w * $logo['h'] / $logo['w'];
			}
			$p->img( $logo, $L, $y, $w, $h );
			$ly = $y + $h + 8;
		} else {
			$p->text( $L, $y + 14, $o['name'], 16, true );
			$ly = $y + 32;
		}
		foreach ( $p->wrap( $o['address'], 240, 9 ) as $ln ) {
			$p->text( $L, $ly, $ln, 9, false, 'L', 0.35 );
			$ly += 12;
		}
		if ( $o['gstin'] ) {
			$p->text( $L, $ly, 'GSTIN: ' . $o['gstin'], 9, false, 'L', 0.35 );
			$ly += 12;
		}
		$p->text( $R, $y + 18, 'INVOICE', 22, true, 'R' );
		$ry = $y + 40;
		if ( $d['title'] ) {
			$tl = $p->wrap( $d['title'], 240, 10, true );
			$p->text( $R, $ry, $tl[0], 10, true, 'R' );
			$ry += 14;
		}
		foreach ( array( array( 'Invoice #', $d['num'] ), array( 'Issue date', $d['issue'] ), array( 'Due date', $d['due'] ) ) as $r ) {
			$p->text( $R - 110, $ry, $r[0], 9, false, 'R', 0.4 );
			$p->text( $R, $ry, $r[1], 10, true, 'R' );
			$ry += 14;
		}
		$y = max( $ly, $ry ) + 14;

		// Customer block.
		$end = $y;
		foreach ( array( 'BILLED TO', 'BILLING ADDRESS', 'SHIPPING ADDRESS' ) as $i => $label ) {
			$x = $L + $i * 178;
			$p->text( $x, $y, $label, 7.5, true, 'L', 0.45 );
			$cy = $y + 14;
			if ( 0 === $i ) {
				foreach ( $p->wrap( $d['cust'], 165, 10, true ) as $ln ) {
					$p->text( $x, $cy, $ln, 10, true );
					$cy += 13;
				}
				if ( $d['gstin'] ) {
					$p->text( $x, $cy, 'GSTIN: ' . $d['gstin'], 9, false, 'L', 0.35 );
					$cy += 12;
				}
			} else {
				foreach ( $p->wrap( 1 === $i ? $d['billing'] : $d['shipping'], 165, 9.5 ) as $ln ) {
					$p->text( $x, $cy, $ln, 9.5 );
					$cy += 12;
				}
			}
			$end = max( $end, $cy );
		}
		$y = $end + 4;
		if ( $d['pos'] ) {
			$p->text( $L, $y + 8, 'Place of supply: ' . $d['pos'], 9, false, 'L', 0.35 );
			$y += 20;
		}
		$p->y = $y + 6;

		// Items table.
		$th = function () use ( $p, $L, $R ) {
			$y = $p->y;
			$p->rect( $L, $y, $R - $L, 20, 0.94 );
			$p->text( $L + 6, $y + 14, 'Description', 9, true );
			$p->text( 385, $y + 14, 'Rate', 9, true, 'R' );
			$p->text( 435, $y + 14, 'Qty', 9, true, 'R' );
			$p->text( $R - 6, $y + 14, 'Amount', 9, true, 'R' );
			$p->y = $y + 20;
		};
		$th();
		foreach ( $d['items'] as $it ) {
			$nl = $p->wrap( $it['name'], 260, 10, true );
			$dl = '' !== $it['desc'] ? $p->wrap( $it['desc'], 260, 8.5 ) : array();
			$h  = count( $nl ) * 13 + count( $dl ) * 11 + ( $it['tax'] ? 11 : 0 ) + 12;
			if ( $p->need( $h + 30 ) ) {
				$th();
			}
			$top = $p->y;
			$y   = $top + 14;
			foreach ( $nl as $ln ) {
				$p->text( $L + 6, $y, $ln, 10, true );
				$y += 13;
			}
			foreach ( $dl as $ln ) {
				$p->text( $L + 6, $y, $ln, 8.5, false, 'L', 0.4 );
				$y += 11;
			}
			if ( $it['tax'] ) {
				$half = $it['tax'] / 2;
				$p->text( $L + 6, $y, 'CGST ' . $half . '% + SGST ' . $half . '%', 8, false, 'L', 0.4 );
				$y += 11;
			}
			$p->text( 385, $top + 14, $m( $it['rate'] ), 10, false, 'R' );
			$p->text( 435, $top + 14, (string) ( $it['qty'] + 0 ), 10, false, 'R' );
			$p->text( $R - 6, $top + 14, $m( $it['rate'] * $it['qty'] ), 10, false, 'R' );
			$y += 1;
			$p->line( $L, $y, $R, $y, 0.85 );
			$p->y = $y + 1;
		}

		// Totals.
		$p->need( 110 );
		$y    = $p->y + 18;
		$rows = array( array( 'Subtotal', $t['sub'] ) );
		if ( $t['disc'] ) {
			$rows[] = array( 'Discount', -$t['disc'] );
		}
		$rows[] = array( 'CGST', $t['cgst'] );
		$rows[] = array( 'SGST', $t['sgst'] );
		foreach ( $rows as $r ) {
			$p->text( 360, $y, $r[0], 10 );
			$p->text( $R - 6, $y, ( $r[1] < 0 ? '-' : '' ) . $m( abs( $r[1] ) ), 10, false, 'R' );
			$y += 15;
		}
		$p->line( 360, $y - 6, $R, $y - 6, 0.2, 0.8 );
		$p->text( 360, $y + 10, 'Total', 12, true );
		$p->text( $R - 6, $y + 10, $m( $t['total'] ), 12, true, 'R' );
		$p->y = $y + 30;

		// Notes and terms.
		foreach ( array( array( 'NOTES', $d['notes'] ), array( 'TERMS AND CONDITIONS', $d['terms'] ) ) as $b ) {
			if ( '' === trim( (string) $b[1] ) ) {
				continue;
			}
			$lines = $p->wrap( $b[1], 330, 9 );
			$p->need( 26 + count( $lines ) * 12 );
			$p->text( $L, $p->y + 10, $b[0], 7.5, true, 'L', 0.45 );
			$y = $p->y + 24;
			foreach ( $lines as $ln ) {
				$p->text( $L, $y, $ln, 9, false, 'L', 0.3 );
				$y += 12;
			}
			$p->y = $y + 6;
		}

		// Signature.
		$p->need( 90 );
		$y  = $p->y + 10;
		$sg = self::load_img( $o['sign'] );
		$cx = $R - 70;
		if ( $sg ) {
			$h = 45;
			$w = $h * $sg['w'] / $sg['h'];
			if ( $w > 130 ) {
				$w = 130;
				$h = $w * $sg['h'] / $sg['w'];
			}
			$p->img( $sg, $cx - $w / 2, $y, $w, $h );
			$y += $h;
		} else {
			$y += 40;
		}
		$p->text( $cx, $y + 14, 'AUTHORIZED SIGNATORY', 8, true, 'C', 0.35 );

		return $p->output();
	}

	/* ---------- Front-end: invoice page and PDF download ---------- */

	public static function front() {
		if ( ! is_singular( 'sb_invoice' ) ) {
			return;
		}
		$id = get_queried_object_id();
		$k  = isset( $_GET['k'] ) ? sanitize_text_field( wp_unslash( $_GET['k'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$ok = current_user_can( 'edit_post', $id ) || ( $k && hash_equals( (string) get_post_meta( $id, '_sb_key', true ), $k ) );
		if ( ! $ok ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
			return;
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		if ( isset( $_GET['pdf'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$name = sanitize_file_name( 'Invoice-' . get_post_meta( $id, '_sb_number', true ) . '.pdf' );
			header( 'Content-Type: application/pdf' );
			header( 'Content-Disposition: attachment; filename="' . $name . '"' );
			echo self::build_pdf( $id ); // phpcs:ignore WordPress.Security.EscapeOutput
			exit;
		}
		self::render( $id );
		exit;
	}

	private static function render( $id ) {
		$d = self::data( $id );
		$o = $d['o'];
		$t = $d['t'];
		?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Invoice <?php echo esc_html( $d['num'] ); ?></title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f3f4f6;font:14px/1.5 system-ui,-apple-system,Segoe UI,Roboto,sans-serif;color:#1f2937}
.inv{max-width:820px;margin:16px auto;background:#fff;padding:36px;box-shadow:0 1px 6px rgba(0,0,0,.08)}
.top{display:flex;justify-content:space-between;align-items:flex-start;gap:20px}
.top img{max-height:70px;max-width:220px}.top h1{margin:0;font-size:26px;letter-spacing:1px;text-align:right}
.meta{text-align:right;color:#4b5563}.meta b{color:#111}
.cols{display:flex;gap:30px;margin:26px 0;flex-wrap:wrap}.cols>div{flex:1;min-width:200px}
.lbl{font-size:11px;text-transform:uppercase;letter-spacing:.6px;color:#6b7280;margin-bottom:4px}
pre{font:inherit;margin:0;white-space:pre-wrap}
table{width:100%;border-collapse:collapse;margin-top:10px}th{background:#f3f4f6;text-align:left;font-size:12px}
th,td{padding:9px 8px;border-bottom:1px solid #e5e7eb;vertical-align:top}.r{text-align:right}.sm{font-size:12px;color:#6b7280}
.tot{width:300px;margin:18px 0 0 auto}.tot div{display:flex;justify-content:space-between;padding:4px 0}
.grand{border-top:2px solid #111;margin-top:6px;padding-top:8px!important;font-size:17px;font-weight:700}
.foot{display:flex;justify-content:space-between;align-items:flex-end;gap:20px;margin-top:34px}
.foot img{max-height:80px;display:block;margin:0 auto}.sig{text-align:center;font-size:12px;color:#4b5563}
.bar{max-width:820px;margin:16px auto 0;text-align:right}.bar a,.bar button{display:inline-block;background:#10b981;color:#fff;border:0;padding:10px 18px;border-radius:6px;font-size:14px;cursor:pointer;text-decoration:none;margin-left:6px}
.bar button{background:#6b7280}
@media print{body{background:#fff}.inv{box-shadow:none;margin:0;max-width:none}.bar{display:none}}
</style></head><body>
<div class="bar"><a href="<?php echo esc_url( self::pdf_link( $id ) ); ?>">Download PDF</a><button onclick="window.print()">Print</button></div>
<div class="inv">
	<div class="top">
		<div>
			<?php if ( $o['logo'] ) : ?><img src="<?php echo esc_url( $o['logo'] ); ?>" alt=""><?php else : ?><h2 style="margin:0"><?php echo esc_html( $o['name'] ); ?></h2><?php endif; ?>
			<div class="sm"><pre><?php echo esc_html( $o['address'] ); ?></pre><?php echo $o['gstin'] ? 'GSTIN: ' . esc_html( $o['gstin'] ) : ''; ?></div>
		</div>
		<div>
			<h1>INVOICE</h1>
			<div class="meta">
				<?php echo $d['title'] ? '<div><b>' . esc_html( $d['title'] ) . '</b></div>' : ''; ?>
				<div>Invoice # <b><?php echo esc_html( $d['num'] ); ?></b></div>
				<div>Issue date <b><?php echo esc_html( $d['issue'] ); ?></b></div>
				<div>Due date <b><?php echo esc_html( $d['due'] ); ?></b></div>
			</div>
		</div>
	</div>
	<div class="cols">
		<div><div class="lbl">Billed to</div><b><?php echo esc_html( $d['cust'] ); ?></b><?php echo $d['gstin'] ? '<div class="sm">GSTIN: ' . esc_html( $d['gstin'] ) . '</div>' : ''; ?></div>
		<div><div class="lbl">Billing address</div><pre><?php echo esc_html( $d['billing'] ); ?></pre></div>
		<div><div class="lbl">Shipping address</div><pre><?php echo esc_html( $d['shipping'] ); ?></pre></div>
	</div>
	<?php echo $d['pos'] ? '<div class="sm">Place of supply: <b>' . esc_html( $d['pos'] ) . '</b></div>' : ''; ?>
	<table>
		<thead><tr><th>Description</th><th class="r">Rate</th><th class="r">Qty</th><th class="r">Amount</th></tr></thead>
		<tbody>
		<?php foreach ( $d['items'] as $it ) : ?>
			<tr>
				<td><b><?php echo esc_html( $it['name'] ); ?></b>
					<?php echo $it['desc'] ? '<div class="sm">' . nl2br( esc_html( $it['desc'] ) ) . '</div>' : ''; ?>
					<?php if ( $it['tax'] ) : ?>
						<div class="sm">CGST <?php echo esc_html( $it['tax'] / 2 ); ?>% + SGST <?php echo esc_html( $it['tax'] / 2 ); ?>%</div>
					<?php endif; ?></td>
				<td class="r"><?php echo esc_html( self::money( $it['rate'] ) ); ?></td>
				<td class="r"><?php echo esc_html( $it['qty'] + 0 ); ?></td>
				<td class="r"><?php echo esc_html( self::money( $it['rate'] * $it['qty'] ) ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<div class="tot">
		<div><span>Subtotal</span><span><?php echo esc_html( self::money( $t['sub'] ) ); ?></span></div>
		<?php if ( $t['disc'] ) : ?><div><span>Discount</span><span>-<?php echo esc_html( self::money( $t['disc'] ) ); ?></span></div><?php endif; ?>
		<div><span>CGST</span><span><?php echo esc_html( self::money( $t['cgst'] ) ); ?></span></div>
		<div><span>SGST</span><span><?php echo esc_html( self::money( $t['sgst'] ) ); ?></span></div>
		<div class="grand"><span>Total</span><span><?php echo esc_html( self::money( $t['total'] ) ); ?></span></div>
	</div>
	<div class="foot">
		<div style="max-width:60%">
			<?php if ( $d['notes'] ) : ?><div class="lbl">Notes</div><pre><?php echo esc_html( $d['notes'] ); ?></pre><?php endif; ?>
			<?php if ( $d['terms'] ) : ?><div class="lbl" style="margin-top:12px">Terms and conditions</div><pre class="sm"><?php echo esc_html( $d['terms'] ); ?></pre><?php endif; ?>
		</div>
		<div class="sig"><?php echo $o['sign'] ? '<img src="' . esc_url( $o['sign'] ) . '" alt="">' : ''; ?>AUTHORIZED SIGNATORY</div>
	</div>
</div>
</body></html>
		<?php
	}
}

register_activation_hook( __FILE__, array( 'SB_Billing', 'activate' ) );
register_deactivation_hook( __FILE__, 'flush_rewrite_rules' );
SB_Billing::init();
