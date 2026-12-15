<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

foreach ( array( 'sell', 'sellmat', 'void', 'settings' ) as $sa_a ) {
	add_action( 'admin_post_sa_' . $sa_a, 'sa_handle_' . $sa_a );
}

function sa_messages() {
	return apply_filters( 'sa_messages', array(
		'sold'       => 'Продажбата е записана: материалите са изписани, приходът е във Финанси.',
		'voided'     => 'Продажбата е анулирана: материалите са върнати на склад, във Финанси има сторно запис.',
		'saved'      => 'Настройката е запазена.',
		'e_perm'     => 'Нямате право на това действие.',
		'e_dep'      => 'Липсва някой от плъгините „Материали“, „Продукция“ или „Финанси“ (или е стара версия).',
		'e_product'  => 'Изберете продукт.',
		'e_qty'      => 'Количеството трябва да е над 0.',
		'e_price'    => 'Липсва продажна цена: въведете я или задайте „Крайна цена“ на продукта (при материал – „Продажна цена“ във вариантите му).',
		'e_empty'    => 'Продуктът няма материали или труд – няма какво да се изпише. Попълнете го в „Продукция“.',
		'e_choice'   => 'Избери цвят и размер на продукта (избираем модел).',
		'e_short'    => 'Няма достатъчно количество на склад за някои материали (виж списъка). Нищо не е записано.',
		'e_move'     => 'Изписването от склада не успя – нищо не е записано.',
		'e_fin'      => 'Записът във Финанси не успя – продажбата не е записана.',
		'e_nosale'   => 'Продажбата не е намерена.',
		'e_already'  => 'Продажбата вече е анулирана.',
		'e_receipt'  => 'Избери дали продажбата е със или без касов бон.',
		'e_nopast'   => 'Невалидна дата.',
	) );
}

function sa_back( $screen, $code, array $args = array() ) {
	$key = 0 === strpos( $code, 'e_' ) ? 'sa_err' : 'sa_ok';
	wp_safe_redirect( sa_url( $screen, array_merge( $args, array( $key => $code ) ) ) );
	exit;
}

function sa_guard( $action, $screen = 'list' ) {
	if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
		sa_back( $screen, 'e_perm' );
	}
	check_admin_referer( $action );
	if ( ! sa_ready() ) {
		sa_back( $screen, 'e_dep' );
	}
}

function sa_post( $key, $default = '' ) {
	return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : $default;
}

function sa_num( $v ) {
	$v = str_replace( array( ' ', ',' ), array( '', '.' ), trim( (string) $v ) );
	return '' !== $v && is_numeric( $v ) ? (float) $v : null;
}

/** Връща вече направените изписвания (при грешка по средата), за да не остане частична продажба. */
function sa_rollback_moves( array $done, $sale_id ) {
	foreach ( $done as $d ) {
		mm_record_movement( $d['variant_id'], 'in', $d['qty'], $d['unit_cost'], array( 'source' => 'sale_void', 'doc_ref' => 'ПР-' . (int) $sale_id, 'note' => 'Връщане: продажбата не успя' ) );
	}
}

/**
 * Записва продажба (ползва се от формата и от входящите поръчки). Всичко или нищо.
 *
 * @param array $a product_id, qty, price (0/празно = крайна цена), sold_at, channel, note, allow_short, variant_id (избран цвят/размер за продукт с ред „Модел“)
 * @return array array('ok'=>true,'id'=>int) или array('err'=>код,'args'=>array)
 */
function sa_create_sale( array $a ) {
	global $wpdb;
	if ( ! sa_ready() || ! function_exists( 'pr_table' ) ) {
		return array( 'err' => 'e_dep', 'args' => array() );
	}
	$pid  = (int) ( isset( $a['product_id'] ) ? $a['product_id'] : 0 );
	$svid = (int) ( isset( $a['sell_variant'] ) ? $a['sell_variant'] : 0 ); // директна препродажба на материал (напр. опаковка)
	if ( $svid > 0 ) {
		$info = pr_variant_info( $svid );
		if ( ! $info || 'stock' !== $info['kind'] ) {
			return array( 'err' => 'e_product', 'args' => array() );
		}
		$sp = function_exists( 'mm_variant_sell_price' ) ? mm_variant_sell_price( $svid ) : null;
		$p  = (object) array( 'id' => 0, 'name' => $info['name'], 'brand' => '', 'final_price' => $sp );
		$pid = 0;
	} else {
		$p = $pid ? $wpdb->get_row( $wpdb->prepare( 'SELECT id, name, brand, final_price FROM ' . pr_table( 'products' ) . ' WHERE id=%d', $pid ) ) : null;
	}
	if ( ! $p ) {
		return array( 'err' => 'e_product', 'args' => array() );
	}
	$qty = isset( $a['qty'] ) ? (float) $a['qty'] : 0.0;
	if ( $qty <= 0 ) {
		return array( 'err' => 'e_qty', 'args' => array( 'product' => $pid ) );
	}
	$receipt = isset( $a['receipt'] ) && isset( sa_receipt_types()[ (string) $a['receipt'] ] ) ? (string) $a['receipt'] : 'no'; // автоматичните поръчки (магазини) са „без бон“, докато не се реши друго
	$gift    = 'gift' === $receipt; // подарък: изписва се от склада, но няма приход и няма плащане
	$price   = isset( $a['price'] ) ? (float) $a['price'] : 0.0;
	if ( $gift ) {
		$price = 0.0;
	} elseif ( $price <= 0 ) {
		$price = null !== $p->final_price ? (float) $p->final_price : 0.0; // празна цена -> „Крайна цена“ на продукта
	}
	if ( ! $gift && $price <= 0 ) {
		return array( 'err' => 'e_price', 'args' => array( 'product' => $pid ) );
	}
	$date = isset( $a['sold_at'] ) ? (string) $a['sold_at'] : '';
	if ( '' === $date ) {
		$date = wp_date( 'Y-m-d' );
	}
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
		return array( 'err' => 'e_nopast', 'args' => array( 'product' => $pid ) );
	}
	$allow_short = ! empty( $a['allow_short'] );
	$channel     = mb_substr( sanitize_text_field( isset( $a['channel'] ) ? (string) $a['channel'] : '' ), 0, 60 );
	$note        = mb_substr( sanitize_text_field( isset( $a['note'] ) ? (string) $a['note'] : '' ), 0, 255 );
	$pay         = ! $gift && isset( $a['pay_method'] ) && isset( sa_pay_methods()[ (string) $a['pay_method'] ] ) ? (string) $a['pay_method'] : '';
	$doc_no      = mb_substr( sanitize_text_field( isset( $a['doc_no'] ) ? (string) $a['doc_no'] : '' ), 0, 60 );

	$choice = (int) ( isset( $a['variant_id'] ) ? $a['variant_id'] : 0 );
	$plan   = $svid > 0 ? sa_plan_variant( $svid, $qty ) : sa_plan( $pid, $qty, $choice );
	if ( ! empty( $plan['need_choice'] ) ) {
		return array( 'err' => 'e_choice', 'args' => array( 'product' => $pid ) );
	}
	$pname = (string) $p->name;
	if ( $choice > 0 && function_exists( 'pr_variant_info' ) && function_exists( 'pr_product_model_line' ) && pr_product_model_line( $pid ) ) {
		$vi = pr_variant_info( $choice );
		if ( $vi ) {
			$lbl   = trim( (string) substr( $vi['name'], (int) strrpos( $vi['name'], ' · ' ) + 3 ) );
			$pname = $p->name . ' (' . $lbl . ')';
		}
	}
	if ( ! $plan['items'] ) {
		return array( 'err' => 'e_empty', 'args' => array( 'product' => $pid ) );
	}
	if ( $plan['short'] && ! $allow_short ) {
		$miss = array();
		foreach ( $plan['short'] as $s ) {
			$miss[] = $s['variant_id'];
		}
		return array( 'err' => 'e_short', 'args' => array( 'product' => $pid, 'qty' => sa_qty_fmt( $qty ), 'miss' => implode( ',', $miss ) ) );
	}

	$revenue = round( $price * $qty, 2 );
	$cost    = round( $plan['cost'], 2 );
	$ok      = $wpdb->insert(
		sa_table( 'sales' ),
		array(
			'product_id'     => $pid,
			'product_name'   => mb_substr( $pname, 0, 190 ),
			'brand'          => mb_substr( (string) $p->brand, 0, 60 ),
			'qty'            => number_format( $qty, 4, '.', '' ),
			'unit_price'     => number_format( $price, 4, '.', '' ),
			'revenue'        => number_format( $revenue, 4, '.', '' ),
			'materials_cost' => number_format( $plan['materials_cost'], 4, '.', '' ),
			'labor_cost'     => number_format( $plan['labor_cost'], 4, '.', '' ),
			'cost_total'     => number_format( $cost, 4, '.', '' ),
			'profit'         => number_format( $revenue - $cost, 4, '.', '' ),
			'sold_at'        => $date,
			'channel'        => $channel,
			'receipt'        => $receipt,
			'pay_method'     => $pay,
			'doc_no'         => $doc_no,
			'note'           => $note,
			'status'         => 'ok',
			'cost_booked'    => sa_cost_as_expense() ? 1 : 0,
			'user_id'        => get_current_user_id(),
			'created_at'     => current_time( 'mysql' ),
		)
	);
	$sid = (int) $wpdb->insert_id;
	if ( false === $ok || ! $sid ) {
		return array( 'err' => 'e_move', 'args' => array( 'product' => $pid ) );
	}

	// 1) изписване от склада (всичко или нищо; при липса само наличното, ако е позволено)
	$done = array();
	foreach ( $plan['items'] as $it ) {
		$ded = 0.0;
		if ( 'mat' === $it['kind'] && $it['stocked'] ) {
			$ded = $allow_short ? min( $it['need'], (float) $it['stock'] ) : $it['need'];
			if ( $ded > 0.00005 ) {
				$r = mm_record_movement( $it['variant_id'], 'out', $ded, null, array( 'source' => 'sale', 'doc_ref' => 'ПР-' . $sid, 'note' => mb_substr( $pname . ' × ' . sa_qty_fmt( $qty ), 0, 255 ) ) );
				if ( is_wp_error( $r ) ) {
					sa_rollback_moves( $done, $sid );
					$wpdb->delete( sa_table( 'sale_items' ), array( 'sale_id' => $sid ) );
					$wpdb->delete( sa_table( 'sales' ), array( 'id' => $sid ) );
					return array( 'err' => 'e_move', 'args' => array( 'product' => $pid ) );
				}
				$done[] = array( 'variant_id' => $it['variant_id'], 'qty' => $ded, 'unit_cost' => $it['unit_cost'] );
			} else {
				$ded = 0.0;
			}
		}
		$wpdb->insert(
			sa_table( 'sale_items' ),
			array(
				'sale_id'    => $sid,
				'kind'       => $it['kind'],
				'variant_id' => $it['variant_id'],
				'label'      => mb_substr( $it['label'], 0, 190 ),
				'need'       => number_format( $it['need'], 4, '.', '' ),
				'deducted'   => number_format( $ded, 4, '.', '' ),
				'unit_cost'  => number_format( $it['unit_cost'], 6, '.', '' ),
				'total_cost' => number_format( $it['total_cost'], 4, '.', '' ),
			)
		);
	}

	// 2) приход във Финанси (+ по избор себестойността като разход)
	$label = $pname . ' × ' . sa_qty_fmt( $qty );
	$fin   = $gift ? true : mf_record_entry( array( 'type' => 'income', 'amount' => $revenue, 'date' => $date, 'category' => 'Продажби', 'party' => $channel, 'source' => 'sale', 'source_ref' => 'sale-' . $sid, 'note' => $label ) );
	if ( is_wp_error( $fin ) ) {
		sa_rollback_moves( $done, $sid );
		$wpdb->delete( sa_table( 'sale_items' ), array( 'sale_id' => $sid ) );
		$wpdb->delete( sa_table( 'sales' ), array( 'id' => $sid ) );
		return array( 'err' => 'e_fin', 'args' => array( 'product' => $pid ) );
	}
	if ( sa_cost_as_expense() && $cost > 0 ) {
		mf_record_entry( array( 'type' => 'expense', 'amount' => $cost, 'date' => $date, 'category' => 'Себестойност на продажби', 'source' => 'sale', 'source_ref' => 'salecost-' . $sid, 'note' => $label ) );
	}
	return array( 'ok' => true, 'id' => $sid );
}

function sa_handle_sell() {
	sa_guard( 'sa_sell', 'sell' );
	$qty = sa_num( sa_post( 'qty', '1' ) );
	$pid = (int) sa_post( 'product_id', 0 );
	if ( ! $pid ) {
		sa_back( 'sell', 'e_product' );
	}
	if ( ! isset( sa_receipt_types()[ (string) sa_post( 'receipt', '' ) ] ) ) {
		sa_back( 'sell', 'e_receipt', array( 'product' => $pid ) );
	}
	if ( null === $qty || $qty <= 0 ) {
		sa_back( 'sell', 'e_qty', array( 'product' => $pid ) );
	}
	$r = sa_create_sale(
		array(
			'product_id'  => $pid,
			'qty'         => $qty,
			'price'       => (float) sa_num( sa_post( 'price', '' ) ),
			'sold_at'     => sanitize_text_field( (string) sa_post( 'sold_at', '' ) ),
			'channel'     => (string) sa_post( 'channel', '' ),
			'receipt'     => (string) sa_post( 'receipt', '' ),
			'pay_method'  => (string) sa_post( 'pay_method', '' ),
			'doc_no'      => (string) sa_post( 'doc_no', '' ),
			'note'        => (string) sa_post( 'note', '' ),
			'allow_short' => '1' === (string) sa_post( 'allow_short', '0' ),
			'variant_id'  => (int) ( isset( $_POST['variant'][ $pid ] ) ? $_POST['variant'][ $pid ] : 0 ), // phpcs:ignore WordPress.Security.NonceVerification
		)
	);
	if ( ! empty( $r['err'] ) ) {
		sa_back( 'sell', $r['err'], $r['args'] );
	}
	sa_back( 'list', 'sold' );
}

function sa_handle_sellmat() {
	sa_guard( 'sa_sellmat', 'sellmat' );
	$qty  = sa_num( sa_post( 'qty', '1' ) );
	$vid  = (int) sa_post( 'variant_id', 0 );
	if ( ! $vid ) {
		sa_back( 'sellmat', 'e_product' );
	}
	if ( ! isset( sa_receipt_types()[ (string) sa_post( 'receipt', '' ) ] ) ) {
		sa_back( 'sellmat', 'e_receipt', array( 'v' => $vid ) );
	}
	if ( null === $qty || $qty <= 0 ) {
		sa_back( 'sellmat', 'e_qty', array( 'v' => $vid ) );
	}
	$r = sa_create_sale(
		array(
			'sell_variant' => $vid,
			'qty'          => $qty,
			'price'        => (float) sa_num( sa_post( 'price', '' ) ),
			'sold_at'      => sanitize_text_field( (string) sa_post( 'sold_at', '' ) ),
			'channel'      => (string) sa_post( 'channel', '' ),
			'receipt'      => (string) sa_post( 'receipt', '' ),
			'pay_method'   => (string) sa_post( 'pay_method', '' ),
			'doc_no'       => (string) sa_post( 'doc_no', '' ),
			'note'         => (string) sa_post( 'note', '' ),
			'allow_short'  => '1' === (string) sa_post( 'allow_short', '0' ),
		)
	);
	if ( ! empty( $r['err'] ) ) {
		sa_back( 'sellmat', $r['err'], array( 'v' => $vid, 'qty' => sa_qty_fmt( $qty ) ) );
	}
	sa_back( 'list', 'sold' );
}

function sa_handle_void() {
	global $wpdb;
	sa_guard( 'sa_void', 'list' );
	if ( '1' !== (string) sa_post( 'confirm', '0' ) ) {
		sa_back( 'list', 'e_nosale' );
	}
	$sid = (int) sa_post( 'sale_id', 0 );
	$s   = $sid ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . sa_table( 'sales' ) . ' WHERE id=%d', $sid ) ) : null;
	if ( ! $s ) {
		sa_back( 'list', 'e_nosale' );
	}
	if ( 'ok' !== $s->status ) {
		sa_back( 'list', 'e_already' );
	}
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . sa_table( 'sale_items' ) . ' WHERE sale_id=%d ORDER BY id', $sid ) ) as $it ) {
		if ( (float) $it->deducted > 0.00005 && (int) $it->variant_id ) {
			mm_record_movement( (int) $it->variant_id, 'in', (float) $it->deducted, (float) $it->unit_cost, array( 'source' => 'sale_void', 'doc_ref' => 'ПР-' . $sid, 'note' => 'Анулирана продажба' ) );
		}
	}
	$wpdb->update( sa_table( 'sales' ), array( 'status' => 'void' ), array( 'id' => $sid ) );
	$d = wp_date( 'Y-m-d' );
	if ( (float) $s->revenue > 0 ) { // във Финанси няма изтриване: сторно е обратен запис
		mf_record_entry( array( 'type' => 'expense', 'amount' => (float) $s->revenue, 'date' => $d, 'category' => 'Сторно продажба', 'source' => 'sale', 'source_ref' => 'salevoid-' . $sid, 'note' => 'Анулирана продажба ПР-' . $sid ) );
	}
	if ( (int) $s->cost_booked && (float) $s->cost_total > 0 ) {
		mf_record_entry( array( 'type' => 'income', 'amount' => (float) $s->cost_total, 'date' => $d, 'category' => 'Сторно себестойност', 'source' => 'sale', 'source_ref' => 'salevoidcost-' . $sid, 'note' => 'Анулирана продажба ПР-' . $sid ) );
	}
	sa_back( 'list', 'voided' );
}

function sa_handle_settings() {
	sa_guard( 'sa_settings', 'list' );
	update_option( 'sa_cost_expense', '1' === (string) sa_post( 'cost_expense', '0' ) ? '1' : '0' );
	sa_back( 'list', 'saved' );
}
