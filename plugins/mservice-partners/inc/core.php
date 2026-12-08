<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function pt_table( $name ) {
	global $wpdb;
	return $wpdb->prefix . 'pt_' . $name;
}

function pt_ensure_role() {
	if ( ! get_role( 'mfd_partner' ) ) {
		add_role( 'mfd_partner', 'Партньор', array( 'read' => true, 'mfd_partner' => true ) );
	}
	$admin = get_role( 'administrator' );
	if ( $admin && ! $admin->has_cap( 'mfd_partner' ) ) {
		$admin->add_cap( 'mfd_partner' ); // за преглед на каталога от името на партньор
	}
}

function pt_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$c = $wpdb->get_charset_collate();
	dbDelta( 'CREATE TABLE ' . pt_table( 'partners' ) . " (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		company VARCHAR(190) NOT NULL DEFAULT '',
		contact VARCHAR(190) NOT NULL DEFAULT '',
		phone VARCHAR(60) NOT NULL DEFAULT '',
		discount_pct DECIMAL(5,2) NOT NULL DEFAULT 0,
		active TINYINT(1) NOT NULL DEFAULT 1,
		note TEXT NULL,
		created_at DATETIME NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY user_id (user_id)
	) ENGINE=InnoDB $c;" );
	dbDelta( 'CREATE TABLE ' . pt_table( 'visible' ) . " (
		product_id BIGINT UNSIGNED NOT NULL,
		price DECIMAL(12,2) NOT NULL DEFAULT 0,
		PRIMARY KEY  (product_id)
	) ENGINE=InnoDB $c;" );
	dbDelta( 'CREATE TABLE ' . pt_table( 'orders' ) . " (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		partner_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		status VARCHAR(12) NOT NULL DEFAULT 'new',
		partner_note VARCHAR(500) NOT NULL DEFAULT '',
		admin_note VARCHAR(500) NOT NULL DEFAULT '',
		total DECIMAL(14,2) NOT NULL DEFAULT 0,
		created_at DATETIME NOT NULL,
		decided_at DATETIME NULL DEFAULT NULL,
		PRIMARY KEY  (id),
		KEY partner_id (partner_id),
		KEY status (status)
	) ENGINE=InnoDB $c;" );
	dbDelta( 'CREATE TABLE ' . pt_table( 'items' ) . " (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		order_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		product_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		variant_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		name VARCHAR(190) NOT NULL DEFAULT '',
		qty DECIMAL(12,4) NOT NULL DEFAULT 1,
		list_price DECIMAL(14,4) NOT NULL DEFAULT 0,
		unit_price DECIMAL(14,4) NOT NULL DEFAULT 0,
		sale_id BIGINT UNSIGNED NULL DEFAULT NULL,
		PRIMARY KEY  (id),
		KEY order_id (order_id)
	) ENGINE=InnoDB $c;" );
	pt_ensure_role();
	update_option( 'pt_db_version', PT_DB_VERSION, false );
}

function pt_maybe_upgrade() {
	if ( get_option( 'pt_db_version' ) !== PT_DB_VERSION ) {
		pt_install();
	} else {
		pt_ensure_role();
	}
}

function pt_url( $screen = 'orders', array $args = array() ) {
	$base = function_exists( 'mfd_url' ) ? mfd_url( 'partners', $screen ) : home_url( '/app/partners/' . $screen . '/' );
	return $args ? add_query_arg( $args, $base ) : $base;
}

function pt_partner_url( $screen = 'catalog', array $args = array() ) {
	$base = function_exists( 'mfd_url' ) ? mfd_url( 'partner', $screen ) : home_url( '/app/partner/' . $screen . '/' );
	return $args ? add_query_arg( $args, $base ) : $base;
}

function pt_money( $v ) {
	return number_format( (float) $v, 2, ',', ' ' ) . ' €';
}

function pt_ready() {
	return function_exists( 'pr_table' );
}

function pt_get_partner_by_user( $user_id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . pt_table( 'partners' ) . ' WHERE user_id=%d', (int) $user_id ) );
}

function pt_get_partner( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . pt_table( 'partners' ) . ' WHERE id=%d', (int) $id ) );
}

/** Продукти, видими за партньори: активни, с крайна цена, отметнати в „Каталог за партньори“ и с ръчно зададена партньорска цена (не над крайната). */
function pt_visible_products() {
	global $wpdb;
	if ( ! pt_ready() ) {
		return array();
	}
	return (array) $wpdb->get_results( 'SELECT p.id, p.name, p.final_price, p.brand, v.price AS partner_price FROM ' . pr_table( 'products' ) . ' p JOIN ' . pt_table( 'visible' ) . ' v ON v.product_id=p.id WHERE p.active=1 AND p.final_price>0 AND v.price>0 AND v.price<=p.final_price ORDER BY p.name ASC' );
}

function pt_new_orders_count() {
	global $wpdb;
	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM " . pt_table( 'orders' ) . " WHERE status='new'" );
}

function pt_order_items( $order_id ) {
	global $wpdb;
	return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . pt_table( 'items' ) . ' WHERE order_id=%d ORDER BY id ASC', (int) $order_id ) );
}

function pt_status_label( $s ) {
	$m = array( 'new' => 'Чака одобрение', 'approved' => 'Одобрена', 'declined' => 'Отказана', 'cancelled' => 'Отменена' );
	return isset( $m[ $s ] ) ? $m[ $s ] : $s;
}

/**
 * Създава заявка от избраните количества. Цените се смятат САМО на сървъра от ръчно зададената партньорска цена на продукта.
 *
 * @param object $partner
 * @param array  $qty  product_id => количество (за обикновени продукти)
 * @param array  $vq   product_id => array( variant_id => количество ) за продукти с избираем модел (цвят и размер)
 * @return int|WP_Error id на заявката
 */
function pt_create_order( $partner, array $qty, $note = '', array $vq = array() ) {
	global $wpdb;
	$vis = array();
	foreach ( pt_visible_products() as $p ) {
		$vis[ (int) $p->id ] = $p;
	}
	$items = array();
	$total = 0.0;
	foreach ( $vq as $pid => $by_variant ) {
		$pid = (int) $pid;
		$ml  = ( isset( $vis[ $pid ] ) && function_exists( 'pr_product_model_line' ) ) ? pr_product_model_line( $pid ) : null;
		if ( ! $ml || ! is_array( $by_variant ) ) {
			continue;
		}
		$allowed = array();
		foreach ( pr_model_variants( (int) $ml->ref_id ) as $v ) {
			$allowed[ (int) $v->id ] = trim( (string) $v->label );
		}
		foreach ( $by_variant as $vid => $q ) {
			$vid = (int) $vid;
			$q   = is_scalar( $q ) ? floor( (float) str_replace( ',', '.', (string) $q ) ) : 0.0;
			if ( $q < 1 || ! isset( $allowed[ $vid ] ) ) {
				continue;
			}
			$q      = min( 99999.0, $q );
			$list   = (float) $vis[ $pid ]->final_price;
			$price  = round( (float) $vis[ $pid ]->partner_price, 2 );
			$items[] = array( $pid, $vis[ $pid ]->name . ( '' !== $allowed[ $vid ] ? ' (' . $allowed[ $vid ] . ')' : '' ), $q, $list, $price, $vid );
			$total  += $q * $price;
		}
	}
	foreach ( $qty as $pid => $q ) {
		$pid = (int) $pid;
		$q   = (float) $q;
		if ( $q <= 0 || ! isset( $vis[ $pid ] ) ) {
			continue;
		}
		if ( function_exists( 'pr_product_model_line' ) && pr_product_model_line( $pid ) ) {
			continue; // продукт с избираем модел се поръчва само с цвят и размер
		}
		$q     = min( 99999.0, floor( $q ) );
		if ( $q < 1 ) {
			continue;
		}
		$list  = (float) $vis[ $pid ]->final_price;
		$price = round( (float) $vis[ $pid ]->partner_price, 2 );
		$items[] = array( $pid, $vis[ $pid ]->name, $q, $list, $price, 0 );
		$total  += $q * $price;
	}
	if ( ! $items ) {
		return new WP_Error( 'pt_empty', 'Няма избрани продукти.' );
	}
	$now = current_time( 'mysql' );
	$wpdb->query( 'START TRANSACTION' );
	$ok = $wpdb->insert( pt_table( 'orders' ), array( 'partner_id' => (int) $partner->id, 'status' => 'new', 'partner_note' => mb_substr( $note, 0, 500 ), 'total' => round( $total, 2 ), 'created_at' => $now ), array( '%d', '%s', '%s', '%f', '%s' ) );
	$oid = (int) $wpdb->insert_id;
	foreach ( $items as $it ) {
		$ok = $ok && false !== $wpdb->insert( pt_table( 'items' ), array( 'order_id' => $oid, 'product_id' => $it[0], 'variant_id' => $it[5], 'name' => mb_substr( $it[1], 0, 190 ), 'qty' => $it[2], 'list_price' => $it[3], 'unit_price' => $it[4] ), array( '%d', '%d', '%d', '%s', '%f', '%f', '%f' ) );
	}
	if ( ! $ok || ! $oid ) {
		$wpdb->query( 'ROLLBACK' );
		return new WP_Error( 'pt_db', 'Записът не успя.' );
	}
	$wpdb->query( 'COMMIT' );
	return $oid;
}

/**
 * Одобрява заявка: за всеки ред без продажба прави продажба по партньорската цена. Идемпотентно (sale_id по реда).
 *
 * @return array array('ok'=>true) или array('err'=>код,'lines'=>array(имена))
 */
function pt_approve_order( $order, $allow_short = false ) {
	global $wpdb;
	if ( ! function_exists( 'sa_create_sale' ) || ! function_exists( 'sa_ready' ) || ! sa_ready() ) {
		return array( 'err' => 'e_dep', 'lines' => array() );
	}
	if ( 'new' !== $order->status ) {
		return array( 'err' => 'e_status', 'lines' => array() );
	}
	$partner = pt_get_partner( $order->partner_id );
	$bad     = array();
	foreach ( pt_order_items( $order->id ) as $it ) {
		if ( null !== $it->sale_id && (int) $it->sale_id > 0 ) {
			continue;
		}
		$r = sa_create_sale( array(
			'product_id'  => (int) $it->product_id,
			'variant_id'  => (int) $it->variant_id,
			'qty'         => (float) $it->qty,
			'price'       => (float) $it->unit_price,
			'sold_at'     => wp_date( 'Y-m-d' ),
			'channel'     => 'Партньор: ' . ( $partner ? $partner->company : '#' . $order->partner_id ),
			'note'        => 'Заявка №' . (int) $order->id,
			'allow_short' => $allow_short,
		) );
		if ( ! empty( $r['err'] ) ) {
			$bad[] = $it->name . ' (' . $r['err'] . ')';
			continue;
		}
		$wpdb->update( pt_table( 'items' ), array( 'sale_id' => (int) $r['id'] ), array( 'id' => (int) $it->id ), array( '%d' ), array( '%d' ) );
	}
	if ( $bad ) {
		return array( 'err' => 'e_partial', 'lines' => $bad );
	}
	$wpdb->update( pt_table( 'orders' ), array( 'status' => 'approved', 'decided_at' => current_time( 'mysql' ) ), array( 'id' => (int) $order->id ), array( '%s', '%s' ), array( '%d' ) );
	return array( 'ok' => true );
}
