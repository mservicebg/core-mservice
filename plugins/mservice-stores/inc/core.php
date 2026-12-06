<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function st_table( $name ) {
	global $wpdb;
	return $wpdb->prefix . 'st_' . $name;
}

function st_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$c = $wpdb->get_charset_collate();
	dbDelta( 'CREATE TABLE ' . st_table( 'stores' ) . " (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		name VARCHAR(80) NOT NULL DEFAULT '',
		brand VARCHAR(60) NOT NULL DEFAULT '',
		url VARCHAR(190) NOT NULL DEFAULT '',
		ck VARCHAR(100) NOT NULL DEFAULT '',
		cs VARCHAR(100) NOT NULL DEFAULT '',
		secret VARCHAR(64) NOT NULL DEFAULT '',
		connected TINYINT(1) NOT NULL DEFAULT 0,
		last_pull DATETIME NULL,
		last_hook DATETIME NULL,
		last_hook_note VARCHAR(60) NOT NULL DEFAULT '',
		created_at DATETIME NOT NULL,
		PRIMARY KEY  (id)
	) $c;" );
	dbDelta( 'CREATE TABLE ' . st_table( 'orders' ) . " (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		store_id BIGINT UNSIGNED NOT NULL,
		remote_id BIGINT UNSIGNED NOT NULL,
		number VARCHAR(40) NOT NULL DEFAULT '',
		status VARCHAR(30) NOT NULL DEFAULT '',
		customer VARCHAR(120) NOT NULL DEFAULT '',
		total DECIMAL(14,4) NOT NULL DEFAULT 0,
		ordered_at DATETIME NULL,
		payload LONGTEXT NULL,
		state VARCHAR(10) NOT NULL DEFAULT 'new',
		done TEXT NULL,
		updated_at DATETIME NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY store_remote (store_id,remote_id),
		KEY state (state)
	) $c;" );
	dbDelta( 'CREATE TABLE ' . st_table( 'map' ) . " (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		store_id BIGINT UNSIGNED NOT NULL,
		remote_product_id BIGINT UNSIGNED NOT NULL,
		product_id BIGINT UNSIGNED NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY store_prod (store_id,remote_product_id)
	) $c;" );
	update_option( 'st_db_version', ST_DB_VERSION );
}

function st_maybe_upgrade() {
	if ( get_option( 'st_db_version' ) !== ST_DB_VERSION ) {
		st_install();
	}
}

function st_url( $screen = 'inbox', array $args = array() ) {
	$base = function_exists( 'mfd_url' ) ? mfd_url( 'stores', $screen ) : home_url( '/app/stores/' . $screen . '/' );
	return $args ? add_query_arg( $args, $base ) : $base;
}

function st_ready() {
	return function_exists( 'sa_create_sale' ) && function_exists( 'pr_table' );
}

function st_money( $v ) {
	return function_exists( 'mm_money' ) ? mm_money( $v ) : number_format( (float) $v, 2, ',', ' ' ) . ' €';
}

function st_get_store( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . st_table( 'stores' ) . ' WHERE id=%d', (int) $id ) );
}

function st_stores() {
	global $wpdb;
	return (array) $wpdb->get_results( 'SELECT * FROM ' . st_table( 'stores' ) . ' ORDER BY name' );
}

function st_hook_url( $store_id ) {
	return rest_url( 'mservice-stores/v1/hook/' . (int) $store_id );
}

/**
 * Заявка към WooCommerce REST API на магазина (Basic auth през HTTPS).
 *
 * @return array|WP_Error array( 'code' => int, 'data' => mixed )
 */
function st_api( $store, $method, $path, $body = null ) {
	$args = array(
		'method'  => $method,
		'timeout' => 25,
		'headers' => array( 'Authorization' => 'Basic ' . base64_encode( $store->ck . ':' . $store->cs ), 'Accept' => 'application/json' ),
	);
	if ( null !== $body ) {
		$args['headers']['Content-Type'] = 'application/json';
		$args['body']                    = wp_json_encode( $body );
	}
	$r = wp_remote_request( rtrim( $store->url, '/' ) . '/wp-json/wc/v3/' . ltrim( $path, '/' ), $args );
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	$code = (int) wp_remote_retrieve_response_code( $r );
	$data = json_decode( (string) wp_remote_retrieve_body( $r ), true );
	return array( 'code' => $code, 'data' => $data );
}

/**
 * Запазва/обновява поръчка от магазин. Личните данни (адрес, имейл, телефон) НЕ се пазят - само име, редове и суми.
 * Продадена/игнорирана поръчка не се връща в „нова“, но статусът ѝ се обновява.
 */
function st_upsert_order( $store, array $o ) {
	global $wpdb;
	$rid = isset( $o['id'] ) ? (int) $o['id'] : 0;
	if ( ! $rid ) {
		return false;
	}
	$lines = array();
	foreach ( (array) ( isset( $o['line_items'] ) ? $o['line_items'] : array() ) as $li ) {
		$meta = array();
		foreach ( (array) ( isset( $li['meta_data'] ) ? $li['meta_data'] : array() ) as $m ) {
			if ( isset( $m['key'], $m['value'] ) && is_scalar( $m['value'] ) && 0 !== strpos( (string) $m['key'], '_' ) ) {
				$meta[] = array( 'k' => (string) ( $m['display_key'] ?? $m['key'] ), 'v' => (string) $m['value'] );
			}
		}
		$qty     = isset( $li['quantity'] ) ? (float) $li['quantity'] : 1.0;
		$lines[] = array(
			'id'    => (int) ( $li['id'] ?? 0 ),
			'name'  => (string) ( $li['name'] ?? '' ),
			'sku'   => (string) ( $li['sku'] ?? '' ),
			'pid'   => (int) ( $li['variation_id'] ?? 0 ) ? (int) $li['variation_id'] : (int) ( $li['product_id'] ?? 0 ),
			'qty'   => $qty > 0 ? $qty : 1.0,
			'total' => round( (float) ( $li['total'] ?? 0 ) + (float) ( $li['total_tax'] ?? 0 ), 2 ),
			'meta'  => $meta,
		);
	}
	$b       = isset( $o['billing'] ) && is_array( $o['billing'] ) ? $o['billing'] : array();
	$name    = trim( ( $b['first_name'] ?? '' ) . ' ' . ( $b['last_name'] ?? '' ) );
	$payload = array(
		'lines'    => $lines,
		'shipping' => round( (float) ( $o['shipping_total'] ?? 0 ) + (float) ( $o['shipping_tax'] ?? 0 ), 2 ),
		'discount' => round( (float) ( $o['discount_total'] ?? 0 ), 2 ),
		'pay'      => (string) ( $o['payment_method_title'] ?? '' ),
		'note'     => (string) ( $o['customer_note'] ?? '' ),
		'currency' => (string) ( $o['currency'] ?? '' ),
	);
	$date    = isset( $o['date_created'] ) ? str_replace( 'T', ' ', substr( (string) $o['date_created'], 0, 19 ) ) : current_time( 'mysql' );
	$row     = array(
		'number'     => mb_substr( (string) ( $o['number'] ?? $rid ), 0, 40 ),
		'status'     => mb_substr( (string) ( $o['status'] ?? '' ), 0, 30 ),
		'customer'   => mb_substr( $name, 0, 120 ),
		'total'      => number_format( (float) ( $o['total'] ?? 0 ), 4, '.', '' ),
		'ordered_at' => $date,
		'payload'    => wp_json_encode( $payload ),
		'updated_at' => current_time( 'mysql' ),
	);
	$cur = $wpdb->get_row( $wpdb->prepare( 'SELECT id FROM ' . st_table( 'orders' ) . ' WHERE store_id=%d AND remote_id=%d', (int) $store->id, $rid ) );
	if ( $cur ) {
		$wpdb->update( st_table( 'orders' ), $row, array( 'id' => (int) $cur->id ) );
		return (int) $cur->id;
	}
	$wpdb->insert( st_table( 'orders' ), $row + array( 'store_id' => (int) $store->id, 'remote_id' => $rid, 'state' => 'new', 'done' => '{}' ) );
	return (int) $wpdb->insert_id;
}

function st_order_payload( $row ) {
	$p = json_decode( (string) $row->payload, true );
	return is_array( $p ) ? $p : array( 'lines' => array(), 'shipping' => 0, 'discount' => 0, 'pay' => '', 'note' => '', 'currency' => '' );
}

function st_order_done( $row ) {
	$d = json_decode( (string) $row->done, true );
	return is_array( $d ) ? $d : array();
}

/** Продукт от хъба за ред от поръчка: запомнено съответствие, иначе съвпадение по име. */
function st_guess_product( $store_id, array $line ) {
	global $wpdb;
	if ( $line['pid'] ) {
		$m = $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM ' . st_table( 'map' ) . ' WHERE store_id=%d AND remote_product_id=%d', (int) $store_id, (int) $line['pid'] ) );
		if ( $m ) {
			return (int) $m;
		}
	}
	foreach ( (array) $wpdb->get_results( 'SELECT id, name FROM ' . pr_table( 'products' ) . ' ORDER BY name' ) as $p ) {
		if ( 0 === strcasecmp( trim( (string) $p->name ), trim( $line['name'] ) ) ) {
			return (int) $p->id;
		}
	}
	return 0;
}

/** Статуси, при които поръчката може да стане продажба. */
function st_sellable_statuses() {
	return array( 'processing', 'completed', 'on-hold' );
}
