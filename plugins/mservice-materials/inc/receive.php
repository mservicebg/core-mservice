<?php
/**
 * Приемане на доставка със сканиране (камера на телефона или баркод/QR четец) -> входове в склада + разход във Финанси.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_post_mm_receive', 'mm_handle_receive' );

function mm_receive_messages() {
	return array(
		'e_rcv_gone'  => 'Приемането вече е записано или е изтекло. Започнете ново.',
		'e_rcv_empty' => 'Няма сканирани артикули.',
		'e_rcv_bad'   => 'Всеки ред трябва да има количество и цена над 0. Нищо не е записано.',
		'e_rcv_fin'   => 'Плъгинът „Финанси“ не е активен. Активирайте го или махнете отметката за разход.',
	);
}

/** Карта код -> вариант за екрана (MM000123, SKU и код на доставчика сочат към един и същ вариант). */
function mm_receive_catalog() {
	$out = array();
	foreach ( mm_get_variant_rows( array( 'kind' => 'stock' ), 5000 ) as $r ) {
		$cost = (float) $r->avg_cost > 0 ? (float) $r->avg_cost : mm_row_fallback_cost( $r );
		$item = array(
			'id'      => (int) $r->id,
			'name'    => (string) $r->mname,
			'variant' => (string) $r->label,
			'sku'     => (string) $r->sku,
			'unit'    => (string) $r->base_unit,
			'cost'    => $cost > 0 ? mm_cost_fmt_plain( $cost ) : '',
		);
		$keys = array( 'MM' . str_pad( (string) (int) $r->id, 6, '0', STR_PAD_LEFT ), (string) $r->sku, (string) $r->supplier_code );
		foreach ( $keys as $k ) {
			$k = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( trim( $k ), 'UTF-8' ) : strtoupper( trim( $k ) );
			if ( '' !== $k && ! isset( $out[ $k ] ) ) {
				$out[ $k ] = $item;
			}
		}
	}
	return $out;
}

function mm_cost_fmt_plain( $v ) {
	return rtrim( rtrim( number_format( (float) $v, 4, '.', '' ), '0' ), '.' );
}

function mm_screen_receive() {
	mm_notice();
	foreach ( mm_receive_messages() as $code => $txt ) {
		if ( mm_get( 'mm_err' ) === $code ) {
			echo '<div class="mfd-alert mfd-alert-err" role="status">' . esc_html( $txt ) . '</div>';
		}
	}
	if ( 'received' === mm_get( 'mm_ok' ) ) {
		$n = (int) mm_get( 'mm_n', 0 );
		$b = (int) mm_get( 'mm_bad', 0 );
		echo '<div class="mfd-alert mm-ok" role="status">Заприходени позиции: ' . $n . '.' . ( $b ? ' Неуспешни: ' . $b . ' (проверете историята; не повтаряйте цялото приемане).' : '' ) . '</div>';
	}
	$token = strtolower( wp_generate_password( 20, false, false ) );
	set_transient( 'mm_rcv_' . $token, get_current_user_id(), 6 * HOUR_IN_SECONDS );
	$data = wp_json_encode( mm_receive_catalog(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );

	echo '<p class="mm-hint">Сканирайте QR кода или баркода на етикета: с четец (курсорът е в полето) или с камерата на телефона. Всяко сканиране добавя 1 бройка; количеството и цената се поправят в таблицата. Цената е с ДДС на базова единица.</p>';
	echo '<script type="application/json" id="mm-rcv-data">' . $data . '</script>';
	echo '<div class="mm-scanbar"><input class="mfd-field" id="mm-scan-in" type="text" inputmode="none" autocomplete="off" autofocus placeholder="Сканирайте или въведете код / SKU и Enter">';
	echo '<button class="mfd-btn" type="button" id="mm-cam-btn">Камера</button></div>';
	echo '<div class="mm-scan-msg" id="mm-scan-msg" role="status" aria-live="polite"></div>';
	mm_form_open( 'mm_receive' );
	echo '<input type="hidden" name="token" value="' . esc_attr( $token ) . '">';
	echo '<table class="mfd-table mm-table" id="mm-rcv-table"><thead><tr><th>Материал</th><th>SKU</th><th class="num">Количество</th><th class="num">Цена/ед. с ДДС (€)</th><th></th></tr></thead><tbody></tbody></table>';
	echo '<p class="mm-hint" id="mm-rcv-empty">Още няма сканирани артикули.</p>';
	echo '<div class="mm-grid"><label>Документ (фактура, поръчка)<input class="mfd-field" name="doc_ref" maxlength="100"></label>';
	if ( function_exists( 'mf_record_entry' ) ) {
		echo '<label class="mm-check"><input type="checkbox" name="expense" value="1" checked> Запиши разхода във Финанси</label>';
	}
	echo '</div><button class="mfd-btn" type="submit" id="mm-rcv-submit">Заприходи</button></form>';
}

function mm_handle_receive() {
	global $wpdb;
	mm_guard( 'mm_receive', 'manage_options', 'receive' );
	$token = sanitize_key( (string) mm_post( 'token' ) );
	$owner = get_transient( 'mm_rcv_' . $token );
	if ( ! $token || (int) $owner !== get_current_user_id() ) {
		mm_back( 'receive', 'e_rcv_gone' );
	}
	$qtys  = isset( $_POST['qty'] ) && is_array( $_POST['qty'] ) ? wp_unslash( $_POST['qty'] ) : array();
	$costs = isset( $_POST['cost'] ) && is_array( $_POST['cost'] ) ? wp_unslash( $_POST['cost'] ) : array();
	if ( ! $qtys ) {
		mm_back( 'receive', 'e_rcv_empty' );
	}
	$lines = array();
	foreach ( $qtys as $vid => $q ) {
		$q = mm_parse_decimal( is_scalar( $q ) ? (string) $q : '' );
		$c = mm_parse_decimal( isset( $costs[ $vid ] ) && is_scalar( $costs[ $vid ] ) ? (string) $costs[ $vid ] : '' );
		if ( ! is_numeric( $vid ) || null === $q || null === $c || $q <= 0 || $c <= 0 ) {
			mm_back( 'receive', 'e_rcv_bad' );
		}
		$lines[ (int) $vid ] = array( $q, $c );
	}
	$want_exp = '1' === (string) mm_post( 'expense', '0' );
	if ( $want_exp && ! function_exists( 'mf_record_entry' ) ) {
		mm_back( 'receive', 'e_rcv_fin' );
	}
	delete_transient( 'mm_rcv_' . $token ); // еднократно: двойно натискане не удвоява количествата
	$doc  = sanitize_text_field( (string) mm_post( 'doc_ref' ) );
	$ok   = 0;
	$bad  = 0;
	$sum  = 0.0;
	foreach ( $lines as $vid => $qc ) {
		$r = mm_record_movement( $vid, 'in', $qc[0], $qc[1], array( 'source' => 'scan', 'doc_ref' => $doc, 'note' => 'Приемане със сканиране #' . $token ) );
		if ( is_wp_error( $r ) ) {
			$bad++;
			continue;
		}
		$ok++;
		$sum += round( $qc[0] * $qc[1], 2 );
	}
	if ( $want_exp && $sum > 0 ) {
		mf_record_entry(
			array(
				'type'       => 'expense',
				'amount'     => $sum,
				'date'       => wp_date( 'Y-m-d' ),
				'category'   => 'Материали',
				'party'      => '',
				'source'     => 'scan',
				'source_ref' => $token,
				'note'       => '' !== $doc ? 'Приемане: ' . $doc : 'Приемане със сканиране',
			)
		);
	}
	mm_back( 'receive', 'received', array( 'mm_n' => $ok, 'mm_bad' => $bad ) );
}
