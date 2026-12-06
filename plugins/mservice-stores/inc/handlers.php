<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

foreach ( array( 'save_store', 'delete_store', 'test', 'connect', 'pull', 'convert', 'ignore' ) as $st_a ) {
	add_action( 'admin_post_st_' . $st_a, 'st_handle_' . $st_a );
}

function st_register_rest() {
	register_rest_route(
		'mservice-stores/v1',
		'/hook/(?P<store>\d+)',
		array(
			'methods'             => 'POST',
			'callback'            => 'st_rest_hook',
			'permission_callback' => '__return_true', // защитата е подписът (HMAC) вътре
		)
	);
}

function st_messages() {
	return apply_filters( 'st_messages', array(
		'saved'     => 'Магазинът е записан.',
		'deleted'   => 'Магазинът е изтрит (поръчките му остават).',
		't_ok'      => 'Връзката работи: ключът е верен и магазинът отговаря.',
		'connected' => 'Свързано: магазинът ще праща новите и променените поръчки автоматично.',
		'pulled'    => 'Поръчките са изтеглени.',
		'sold'      => 'Продажбите са записани.',
		'ignored'   => 'Поръчката е игнорирана.',
		'e_perm'    => 'Нямате право на това действие.',
		'e_dep'     => 'Липсва плъгинът „Продажби“ (0.1.0+) или „Продукция“.',
		'e_store'   => 'Магазинът не е намерен.',
		'e_url'     => 'Адресът трябва да е https://… (напр. https://euforiabg.com).',
		'e_keys'    => 'Ключовете са невалидни: Consumer key започва с ck_, Consumer secret – с cs_.',
		'e_name'    => 'Въведете име и бранд.',
		'e_t_net'   => 'Магазинът не отговаря (адрес, защитна стена или сертификат).',
		't_auth'    => 'Магазинът отговори „няма достъп“: ключът е грешен или е само за четене (нужен е Read/Write).',
		'e_t_auth'  => 'Магазинът отговори „няма достъп“: ключът е грешен или е само за четене (нужен е Read/Write).',
		'e_t_http'  => 'Магазинът отговори неочаквано (провери дали са включени „Постоянни връзки“ и WooCommerce).',
		'e_hook'    => 'Не успях да създам webhook-ите в магазина (нужен е Read/Write ключ).',
		'e_order'   => 'Поръчката не е намерена.',
		'e_status'  => 'Поръчката още не е платена/потвърдена (статус извън „в обработка/завършена/на изчакване“). Изчакайте или я игнорирайте.',
		'e_partial' => 'Част от редовете не са записани (виж забележките в поръчката). Записаните няма да се повторят.',
		'e_nomap'   => 'Нито един ред няма избран продукт от хъба.',
	) );
}

function st_back( $screen, $code, array $args = array() ) {
	$key = ( 0 === strpos( $code, 'e_' ) || 't_auth' === $code ) ? 'st_err' : 'st_ok';
	wp_safe_redirect( st_url( $screen, array_merge( $args, array( $key => $code ) ) ) );
	exit;
}

function st_guard( $action, $screen = 'inbox' ) {
	if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
		st_back( $screen, 'e_perm' );
	}
	check_admin_referer( $action );
}

function st_post( $key, $default = '' ) {
	return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : $default;
}

function st_handle_save_store() {
	global $wpdb;
	st_guard( 'st_save_store', 'stores' );
	$id   = (int) st_post( 'id', 0 );
	$name = mb_substr( sanitize_text_field( (string) st_post( 'name' ) ), 0, 80 );
	$brand = mb_substr( sanitize_text_field( (string) st_post( 'brand' ) ), 0, 60 );
	$url  = esc_url_raw( trim( (string) st_post( 'url' ) ) );
	$ck   = trim( (string) st_post( 'ck' ) );
	$cs   = trim( (string) st_post( 'cs' ) );
	if ( '' === $name || '' === $brand ) {
		st_back( 'stores', 'e_name' );
	}
	if ( 0 !== strpos( $url, 'https://' ) ) {
		st_back( 'stores', 'e_url' );
	}
	$cur = $id ? st_get_store( $id ) : null;
	if ( $id && ! $cur ) {
		st_back( 'stores', 'e_store' );
	}
	if ( '' === $ck && $cur ) {
		$ck = $cur->ck; // празно при редакция = без промяна
	}
	if ( '' === $cs && $cur ) {
		$cs = $cur->cs;
	}
	if ( 0 !== strpos( $ck, 'ck_' ) || 0 !== strpos( $cs, 'cs_' ) ) {
		st_back( 'stores', 'e_keys' );
	}
	$data = array( 'name' => $name, 'brand' => $brand, 'url' => rtrim( $url, '/' ), 'ck' => $ck, 'cs' => $cs );
	if ( $cur ) {
		if ( rtrim( $url, '/' ) !== $cur->url ) {
			$data['connected'] = 0; // друг адрес -> нужно е ново свързване
		}
		$wpdb->update( st_table( 'stores' ), $data, array( 'id' => $id ) );
	} else {
		$wpdb->insert( st_table( 'stores' ), $data + array( 'secret' => wp_generate_password( 32, false ), 'connected' => 0, 'created_at' => current_time( 'mysql' ) ) );
	}
	st_back( 'stores', 'saved' );
}

function st_handle_delete_store() {
	global $wpdb;
	st_guard( 'st_delete_store', 'stores' );
	$id = (int) st_post( 'id', 0 );
	if ( $id && '1' === (string) st_post( 'confirm', '0' ) ) {
		$wpdb->delete( st_table( 'stores' ), array( 'id' => $id ) );
	}
	st_back( 'stores', 'deleted' );
}

function st_handle_test() {
	st_guard( 'st_test', 'stores' );
	$s = st_get_store( (int) st_post( 'id', 0 ) );
	if ( ! $s ) {
		st_back( 'stores', 'e_store' );
	}
	$r = st_api( $s, 'GET', 'orders?per_page=1' );
	if ( is_wp_error( $r ) ) {
		st_back( 'stores', 'e_t_net' );
	}
	if ( 401 === $r['code'] || 403 === $r['code'] ) {
		st_back( 'stores', 'e_t_auth' );
	}
	if ( 200 !== $r['code'] || ! is_array( $r['data'] ) ) {
		st_back( 'stores', 'e_t_http' );
	}
	st_back( 'stores', 't_ok' );
}

function st_handle_connect() {
	global $wpdb;
	st_guard( 'st_connect', 'stores' );
	$s = st_get_store( (int) st_post( 'id', 0 ) );
	if ( ! $s ) {
		st_back( 'stores', 'e_store' );
	}
	if ( '' === (string) $s->secret ) { // липсваща тайна -> 404 при всяко известие; създава се нова
		$s->secret = wp_generate_password( 32, false );
		$wpdb->update( st_table( 'stores' ), array( 'secret' => $s->secret ), array( 'id' => (int) $s->id ) );
	}
	$url   = st_hook_url( $s->id );
	$have  = st_api( $s, 'GET', 'webhooks?per_page=100' );
	if ( is_wp_error( $have ) || 200 !== $have['code'] || ! is_array( $have['data'] ) ) {
		st_back( 'stores', 401 === ( is_wp_error( $have ) ? 0 : $have['code'] ) ? 'e_t_auth' : 'e_hook' );
	}
	$by = array();
	foreach ( $have['data'] as $w ) {
		// наши са: същият адрес, СТАР номер на магазин в адреса или създадени от хъба (име) - всички се пренасочват към текущия адрес
		$ours = isset( $w['delivery_url'] ) && ( $w['delivery_url'] === $url || false !== strpos( (string) $w['delivery_url'], '/mservice-stores/v1/hook/' ) || 0 === strpos( (string) ( $w['name'] ?? '' ), 'Mservice хъб' ) );
		if ( $ours && isset( $w['topic'], $w['id'] ) && ! isset( $by[ $w['topic'] ] ) ) {
			$by[ $w['topic'] ] = (int) $w['id'];
		}
	}
	foreach ( array( 'order.created', 'order.updated' ) as $topic ) {
		$body = array( 'name' => 'Mservice хъб: ' . $topic, 'topic' => $topic, 'delivery_url' => $url, 'secret' => $s->secret, 'status' => 'active' );
		$r    = isset( $by[ $topic ] ) ? st_api( $s, 'PUT', 'webhooks/' . $by[ $topic ], $body ) : st_api( $s, 'POST', 'webhooks', $body );
		if ( is_wp_error( $r ) || $r['code'] < 200 || $r['code'] >= 300 ) {
			st_back( 'stores', 'e_hook' );
		}
	}
	$wpdb->update( st_table( 'stores' ), array( 'connected' => 1 ), array( 'id' => (int) $s->id ) );
	delete_option( 'st_unknown_hook' );
	st_back( 'stores', 'connected' );
}

/** Изтегля последните поръчки (начално попълване и резерва, ако webhook-ът е пропуснал нещо). */
function st_pull_store( $s ) {
	global $wpdb;
	$after = gmdate( 'Y-m-d\TH:i:s', strtotime( '-60 days' ) );
	$n     = 0;
	for ( $page = 1; $page <= 3; $page++ ) {
		$r = st_api( $s, 'GET', 'orders?per_page=50&orderby=date&order=desc&page=' . $page . '&after=' . rawurlencode( $after ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		if ( 200 !== $r['code'] || ! is_array( $r['data'] ) ) {
			return new WP_Error( 'http', (string) $r['code'] );
		}
		foreach ( $r['data'] as $o ) {
			if ( is_array( $o ) && st_upsert_order( $s, $o ) ) {
				$n++;
			}
		}
		if ( count( $r['data'] ) < 50 ) {
			break;
		}
	}
	$wpdb->update( st_table( 'stores' ), array( 'last_pull' => current_time( 'mysql' ) ), array( 'id' => (int) $s->id ) );
	return $n;
}

function st_handle_pull() {
	st_guard( 'st_pull', 'inbox' );
	$s = st_get_store( (int) st_post( 'id', 0 ) );
	if ( ! $s ) {
		st_back( 'inbox', 'e_store' );
	}
	$r = st_pull_store( $s );
	if ( is_wp_error( $r ) ) {
		st_back( 'inbox', in_array( $r->get_error_message(), array( '401', '403' ), true ) ? 'e_t_auth' : 'e_t_net' );
	}
	st_back( 'inbox', 'pulled' );
}

/** Webhook от WooCommerce: подпис = base64(HMAC-SHA256(тяло, тайна на магазина)). */
function st_hook_log( $s, $note ) {
	global $wpdb;
	$wpdb->update( st_table( 'stores' ), array( 'last_hook' => current_time( 'mysql' ), 'last_hook_note' => $note ), array( 'id' => (int) $s->id ) );
}

function st_rest_hook( $req ) {
	// Номерът на магазина е ОТ АДРЕСА: $req['id'] би взел полето „id“ от JSON тялото (номера на поръчката), защото тялото има предимство.
	$up  = $req->get_url_params();
	$sid = isset( $up['store'] ) ? (int) $up['store'] : 0;
	$s   = st_get_store( $sid );
	if ( ! $s || '' === $s->secret ) {
		update_option( 'st_unknown_hook', array( 'id' => $sid, 'at' => current_time( 'mysql' ), 'why' => $s ? 'празна тайна' : 'няма магазин с този номер' ), false );
		return new WP_REST_Response( array( 'ok' => false ), 404 );
	}
	$body = (string) $req->get_body();
	if ( preg_match( '/^webhook_id=\d+$/', $body ) ) { // тестово съобщение (ping) на WooCommerce при създаване/промяна на webhook: идва без подпис
		st_hook_log( $s, 'тестово съобщение' );
		return new WP_REST_Response( array( 'ok' => true, 'ping' => true ), 200 );
	}
	$sig  = (string) $req->get_header( 'x_wc_webhook_signature' );
	if ( '' === $sig || ! hash_equals( base64_encode( hash_hmac( 'sha256', $body, $s->secret, true ) ), $sig ) ) {
		st_hook_log( $s, '' === $sig ? 'без подпис' : 'грешен подпис' );
		return new WP_REST_Response( array( 'ok' => false ), 401 );
	}
	$o = json_decode( $body, true );
	if ( ! is_array( $o ) || empty( $o['id'] ) || ! isset( $o['line_items'] ) ) {
		st_hook_log( $s, 'тестово съобщение' );
		return new WP_REST_Response( array( 'ok' => true, 'ping' => true ), 200 ); // тестово съобщение при създаване на webhook
	}
	st_upsert_order( $s, $o );
	st_hook_log( $s, 'поръчка №' . ( isset( $o['number'] ) ? $o['number'] : $o['id'] ) );
	return new WP_REST_Response( array( 'ok' => true ), 200 );
}

function st_handle_ignore() {
	global $wpdb;
	st_guard( 'st_ignore', 'inbox' );
	$id = (int) st_post( 'id', 0 );
	$wpdb->update( st_table( 'orders' ), array( 'state' => 'ignored' ), array( 'id' => $id ) );
	st_back( 'inbox', 'ignored' );
}

function st_handle_convert() {
	global $wpdb;
	st_guard( 'st_convert', 'inbox' );
	if ( ! st_ready() ) {
		st_back( 'inbox', 'e_dep' );
	}
	$id  = (int) st_post( 'id', 0 );
	$row = $id ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . st_table( 'orders' ) . ' WHERE id=%d', $id ) ) : null;
	if ( ! $row ) {
		st_back( 'inbox', 'e_order' );
	}
	$store = st_get_store( $row->store_id );
	if ( ! in_array( $row->status, st_sellable_statuses(), true ) ) {
		st_back( 'order', 'e_status', array( 'id' => $id ) );
	}
	$p      = st_order_payload( $row );
	$done   = st_order_done( $row );
	$map    = isset( $_POST['map'] ) && is_array( $_POST['map'] ) ? wp_unslash( $_POST['map'] ) : array();
	$short  = '1' === (string) st_post( 'allow_short', '0' );
	$date   = substr( (string) $row->ordered_at, 0, 10 );
	$errors = 0;
	$made   = 0;
	$picked = 0;
	foreach ( $p['lines'] as $ln ) {
		$lid = (string) $ln['id'];
		if ( isset( $done[ $lid ] ) ) {
			continue;
		}
		$sel = isset( $map[ $lid ] ) ? (string) $map[ $lid ] : '';
		if ( 'skip' === $sel ) {
			$done[ $lid ] = 0; // ред без продукт (напр. доставка/такса): не е продажба
			$picked++;
			continue;
		}
		$pid = (int) $sel;
		if ( ! $pid ) {
			$errors++;
			continue;
		}
		$picked++;
		if ( $ln['pid'] ) {
			$wpdb->query( $wpdb->prepare( 'REPLACE INTO ' . st_table( 'map' ) . ' (store_id, remote_product_id, product_id) VALUES (%d,%d,%d)', (int) $row->store_id, (int) $ln['pid'], $pid ) );
		}
		$r = sa_create_sale(
			array(
				'product_id'  => $pid,
				'qty'         => $ln['qty'],
				'price'       => $ln['qty'] > 0 ? $ln['total'] / $ln['qty'] : 0,
				'sold_at'     => $date,
				'channel'     => $store ? $store->name : '',
				'note'        => 'Поръчка №' . $row->number,
				'allow_short' => $short,
			)
		);
		if ( ! empty( $r['err'] ) ) {
			$errors++;
			$done[ 'err' . $lid ] = $r['err'];
			continue;
		}
		unset( $done[ 'err' . $lid ] );
		$done[ $lid ] = (int) $r['id'];
		$made++;
	}
	if ( ! $picked ) {
		st_back( 'order', 'e_nomap', array( 'id' => $id ) );
	}
	$left = 0;
	foreach ( $p['lines'] as $ln ) {
		if ( ! isset( $done[ (string) $ln['id'] ] ) ) {
			$left++;
		}
	}
	$wpdb->update( st_table( 'orders' ), array( 'done' => wp_json_encode( $done ), 'state' => $left ? 'new' : 'sold' ), array( 'id' => $id ) );
	st_back( $left ? 'order' : 'inbox', $left ? 'e_partial' : 'sold', $left ? array( 'id' => $id ) : array() );
}
