<?php
/**
 * Обработка на формите (admin-post.php). Всяка форма: nonce + проверка на права.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

foreach ( array( 'save_material', 'delete_material', 'delete_samples', 'save_print', 'add_variants', 'save_variants', 'move', 'count', 'save_supplier', 'save_category', 'delete_category', 'delete_supplier', 'seed', 'move_supplier_cat' ) as $mm_a ) {
	add_action( 'admin_post_mm_' . $mm_a, 'mm_handle_' . $mm_a );
}
unset( $mm_a );

function mm_url( $screen = 'list', array $args = array() ) {
	$base = function_exists( 'mfd_url' ) ? mfd_url( 'materials', $screen ) : home_url( '/app/materials/' . $screen . '/' );
	return $args ? add_query_arg( $args, $base ) : $base;
}

function mm_messages() {
	return array(
		'saved'    => 'Записано.',
		'cat_moved' => 'Материалите са преместени в категорията.',
		'e_moveto' => 'Изберете доставчик и отделна категория и потвърдете преместването.',
		'moved'    => 'Движението е записано.',
		'moved_exp' => 'Движението е записано и е добавен разход.',
		'e_mv_fin' => 'Плъгинът „Финанси“ не е активен – нищо не е записано. Активирайте го или махнете отметката за разход.',
		'e_mv_amt' => 'За разход е нужна цена на единица (или цена в материала) и количество над 0 – нищо не е записано.',
		'counted'  => 'Инвентаризацията е записана.',
		'scrapped' => 'Бракуването е записано. Наличностите са намалени.',
		'scrapped_exp' => 'Бракуването е записано, наличностите са намалени и е добавен разход.',
		'seeded'   => 'Добавени са примерни материали (с „пример“ в името).',
		'e_perm'   => 'Нямате право за това действие.',
		'e_name'   => 'Попълнете име.',
		'e_cat'    => 'Изберете категория. Първо създайте категория, ако няма.',
		'e_sup'    => 'Доставчикът е задължителен.',
		'e_unit'   => 'Невалидна мерна единица.',
		'e_size'   => 'Размерът на покупката трябва да е над 0.',
		'e_price'  => 'Невалидна цена.',
		'e_vat'    => 'Невалидна ставка на ДДС.',
		'e_photo'  => 'Снимката не е приета (jpg, png или webp, до 5 МБ).',
		'e_code'   => 'Кодът трябва да има поне 2 букви или цифри и да е уникален.',
		'e_db'     => 'Записът не успя. Опитайте отново.',
		'e_none'   => 'Няма какво да се запише.',
		'deleted'  => 'Изтрито.',
		'received' => 'Приемането е записано.',
		'e_cat_used' => 'Категорията има материали или подкатегории. Първо ги изтрий или премести в друга категория.',
		'e_sup_used' => 'Доставчикът има материали. Първо ги изтрий или премести към друг доставчик.',
		'e_history' => 'Материалът има движения. Направи го неактивен (архив) или изтрий и историята с отметката.',
		'e_confirm' => 'Потвърди изтриването с отметката.',
		'e_kind'   => 'Невалиден вид материал.',
		'e_service' => 'Услугите не се водят на склад.',
		'e_stock'  => 'Няма достатъчно количество на склада.',
		'e_qty'    => 'Невалидно количество или цена.',
	);
}

/** Пренасочва с код на съобщение. */
function mm_back( $screen, $code, array $args = array() ) {
	$key = 0 === strpos( $code, 'e_' ) ? 'mm_err' : 'mm_ok';
	wp_safe_redirect( mm_url( $screen, array_merge( $args, array( $key => $code ) ) ) );
	exit;
}

function mm_guard( $action, $cap, $screen ) {
	if ( ! is_user_logged_in() || ! current_user_can( $cap ) ) {
		mm_back( $screen, 'e_perm' );
	}
	check_admin_referer( $action );
}

function mm_post( $key, $default = '' ) {
	return isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : $default;
}

function mm_post_text( $key ) {
	$v = mm_post( $key );
	return is_scalar( $v ) ? trim( sanitize_text_field( (string) $v ) ) : '';
}

/** Качва снимка в библиотеката. Връща id, 0 (няма файл) или null (отказ). */
function mm_upload_photo( $field ) {
	if ( empty( $_FILES[ $field ]['name'] ) ) {
		return 0;
	}
	$f = $_FILES[ $field ];
	if ( ! empty( $f['error'] ) || (int) $f['size'] > 5 * MB_IN_BYTES ) {
		return null;
	}
	$check = wp_check_filetype_and_ext( $f['tmp_name'], $f['name'], array( 'jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp' ) );
	if ( empty( $check['type'] ) ) {
		return null;
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	$id = media_handle_upload( $field, 0, array(), array( 'test_form' => false, 'mimes' => array( 'jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp' ) ) );
	return is_wp_error( $id ) ? null : (int) $id;
}

function mm_labels_from_text( $text ) {
	$out = array();
	foreach ( preg_split( '/\R/u', (string) $text ) as $line ) {
		$line = trim( sanitize_text_field( $line ) );
		if ( '' !== $line ) {
			$out[] = $line;
		}
	}
	return array_slice( $out, 0, 50 );
}

/* ---------------------------------------------------------------- */

function mm_handle_save_material() {
	global $wpdb;
	mm_guard( 'mm_save_material', 'manage_options', 'edit' );
	$id   = (int) mm_post( 'id', 0 );
	$back = $id ? array( 'mm_id' => $id ) : array();

	$name = mm_post_text( 'name' );
	$cat  = (int) mm_post( 'category_id', 0 );
	$sup  = (int) mm_post( 'supplier_id', 0 );
	$unit = mm_post_text( 'base_unit' );
	$size = mm_parse_decimal( mm_post( 'purchase_size' ) );
	$price = mm_parse_decimal( mm_post( 'price' ) );
	$rate = mm_parse_decimal( mm_post( 'vat_rate', '20' ) );
	$with = '1' === (string) mm_post( 'price_with_vat', '1' ) ? 1 : 0;
	$kind = 'service' === mm_post_text( 'kind' ) ? 'service' : 'stock';

	if ( '' === $name ) {
		mm_back( 'edit', 'e_name', $back );
	}
	if ( ! $cat ) {
		mm_back( 'edit', 'e_cat', $back );
	}
	if ( ! $sup ) {
		mm_back( 'edit', 'e_sup', $back );
	}
	if ( ! in_array( $unit, array( 'бр', 'см²', 'см', 'мин' ), true ) ) {
		mm_back( 'edit', 'e_unit', $back );
	}
	if ( null === $size || $size <= 0 ) {
		mm_back( 'edit', 'e_size', $back );
	}
	if ( null === $price || $price < 0 ) {
		mm_back( 'edit', 'e_price', $back );
	}
	if ( null === $rate || ! in_array( (int) $rate, array( 0, 20 ), true ) ) {
		mm_back( 'edit', 'e_vat', $back );
	}
	$st = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . mm_table( 'suppliers' ) . ' WHERE id=%d', $sup ) );
	if ( ! $st ) {
		mm_back( 'edit', 'e_sup', $back );
	}

	$p    = mm_prices( $price, $with, $rate );
	$data = array(
		'category_id'   => $cat,
		'supplier_id'   => $sup,
		'name'          => $name,
		'kind'          => $kind,
		'base_unit'     => $unit,
		'purchase_unit' => mm_post_text( 'purchase_unit' ),
		'purchase_size' => mm_dec( $size ),
		'vat_rate'      => mm_dec( $rate, 2 ),
		'price_with_vat' => $with,
		'price_net'     => mm_dec( $p['net'] ),
		'price_vat'     => mm_dec( $p['vat'] ),
		'price_gross'   => mm_dec( $p['gross'] ),
		'supplier_sku'  => mm_post_text( 'supplier_sku' ),
		'note'          => sanitize_textarea_field( (string) mm_post( 'note' ) ),
		'active'        => mm_post( 'active', '1' ) === '0' ? 0 : 1,
	);

	$photo = mm_upload_photo( 'photo' );
	if ( null === $photo ) {
		mm_back( 'edit', 'e_photo', $back );
	}
	$labels = mm_parse_variant_lines( mm_post( 'variants' ), 'service' === $kind );
	if ( 'service' === $kind && '1' === (string) mm_post( 'std_sizes' ) ) {
		$labels = array_merge( $labels, mm_standard_sizes() );
	}

	if ( $id ) {
		$existing = mm_get_material( $id );
		if ( ! $existing ) {
			mm_back( 'list', 'e_db' );
		}
		if ( $photo ) {
			$data['photo_id'] = $photo;
		}
		$ok = $wpdb->update( mm_table( 'materials' ), $data, array( 'id' => $id ) );
		if ( false === $ok ) {
			mm_back( 'edit', 'e_db', $back );
		}
		if ( '1' === (string) mm_post( 'reset_avg', '0' ) ) {
			// Продуктите и списъците ползват средната цена от входовете, ако има такава; без нея - цената на материала.
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . mm_table( 'variants' ) . ' SET avg_cost=0 WHERE material_id=%d', $id ) );
		}
		if ( $labels ) {
			$r = mm_add_variants( $id, $labels );
			if ( is_wp_error( $r ) ) {
				mm_back( 'edit', 'e_db', $back );
			}
		}
		mm_back( 'edit', 'saved', $back );
	}

	$data['photo_id'] = $photo;
	$min = mm_parse_decimal( mm_post( 'min_qty', '0' ) );
	$new = mm_create_material( $data, $labels, null === $min || $min < 0 ? 0.0 : $min );
	if ( is_wp_error( $new ) ) {
		mm_back( 'edit', 'e_db' );
	}
	mm_back( 'edit', 'saved', array( 'mm_id' => $new ) );
}

function mm_handle_add_variants() {
	mm_guard( 'mm_add_variants', 'manage_options', 'list' );
	$id = (int) mm_post( 'id', 0 );
	$mat = mm_get_material( $id );
	$r   = mm_add_variants( $id, mm_parse_variant_lines( mm_post( 'variants' ), $mat && 'service' === $mat->kind ) );
	if ( is_wp_error( $r ) ) {
		mm_back( 'edit', 'e_db', array( 'mm_id' => $id ) );
	}
	mm_back( 'edit', 'saved', array( 'mm_id' => $id ) );
}

/** Минимум и активност по варианти (масив variants[id][min], variants[id][active]). */
function mm_handle_save_variants() {
	global $wpdb;
	mm_guard( 'mm_save_variants', 'manage_options', 'list' );
	$id   = (int) mm_post( 'id', 0 );
	$rows = mm_post( 'variants', array() );
	$fill = mm_parse_decimal( (string) mm_post( 'markup_fill', '' ) );
	$fill = ( null !== $fill && $fill > 0 && $fill < 10000 ) ? $fill : null;
	foreach ( (array) $rows as $vid => $vals ) {
		$vid = (int) $vid;
		if ( ! $vid || ! is_array( $vals ) ) {
			continue;
		}
		$min = mm_parse_decimal( isset( $vals['min'] ) ? $vals['min'] : '0' );
		$upd = array( 'min_qty' => mm_dec( null === $min || $min < 0 ? 0 : $min ), 'active' => empty( $vals['active'] ) ? 0 : 1 );
		if ( isset( $vals['w'] ) ) {
			$w   = mm_parse_decimal( $vals['w'] );
			$hh  = mm_parse_decimal( isset( $vals['h'] ) ? $vals['h'] : '' );
			$ov  = mm_parse_decimal( isset( $vals['cost'] ) ? $vals['cost'] : '' );
			$upd['width_cm']      = mm_dec( null !== $w && $w > 0 ? $w : 0, 2 );
			$upd['height_cm']     = mm_dec( null !== $hh && $hh > 0 ? $hh : 0, 2 );
			$upd['cost_override'] = ( null !== $ov && $ov >= 0 ) ? mm_dec( $ov, 6 ) : null;
		}
		if ( array_key_exists( 'sell', $vals ) ) {
			$sp = mm_parse_decimal( is_scalar( $vals['sell'] ) ? (string) $vals['sell'] : '' );
			if ( ( null === $sp || $sp <= 0 ) && null !== $fill ) { // празна продажна цена + зададена надценка = от себестойността
				$vr = mm_get_variant_rows( array( 'id' => $vid, 'kind' => 'stock' ), 1 );
				if ( $vr && (int) $vr[0]->material_id === $id && mm_variant_unit_cost( $vr[0] ) > 0 ) {
					$sp = mm_price_from_markup( mm_variant_unit_cost( $vr[0] ), $fill );
				}
			}
			$upd['sell_price'] = ( null !== $sp && $sp > 0 && $sp < 1000000 ) ? mm_dec( $sp, 4 ) : null;
		}
		$wpdb->update( mm_table( 'variants' ), $upd, array( 'id' => $vid, 'material_id' => $id ) );
	}
	mm_back( 'edit', 'saved', array( 'mm_id' => $id ) );
}

function mm_handle_move() {
	mm_guard( 'mm_move', 'manage_options', 'move' ); // служители: добавя се роля, когато има такива
	$vid  = (int) mm_post( 'variant_id', 0 );
	$type = mm_post_text( 'type' );
	if ( ! in_array( $type, array( 'in', 'out', 'adjust' ), true ) ) {
		mm_back( 'move', 'e_none' );
	}
	$chk = mm_get_variant_rows( array( 'id' => $vid, 'kind' => 'stock' ), 1 );
	if ( ! $chk ) {
		mm_back( 'move', 'e_service' );
	}
	$qty  = mm_parse_decimal( mm_post( 'qty' ) );
	$cost = mm_parse_decimal( mm_post( 'cost' ) );
	if ( 'in' === $type && null === $cost ) {
		$rows = mm_get_variant_rows( array( 'id' => $vid ), 1 );
		$cost = $rows ? mm_row_fallback_cost( $rows[0] ) : null;
	}
	if ( 'adjust' === $type && null === $cost ) {
		$rows = mm_get_variant_rows( array( 'id' => $vid ), 1 );
		$cost = $rows ? mm_row_fallback_cost( $rows[0] ) : null;
	}
	$want_exp = ( 'in' === $type && '1' === (string) mm_post( 'expense', '0' ) );
	if ( $want_exp ) {
		if ( ! function_exists( 'mf_record_entry' ) ) {
			mm_back( 'move', 'e_mv_fin', array( 'mm_variant' => $vid ) );
		}
		if ( null === $qty || $qty <= 0 || null === $cost || $cost <= 0 ) {
			mm_back( 'move', 'e_mv_amt', array( 'mm_variant' => $vid ) );
		}
	}
	$r = mm_record_movement( $vid, $type, $qty, $cost, array(
		'doc_ref' => mm_post_text( 'doc_ref' ),
		'note'    => mm_post_text( 'note' ),
	) );
	if ( is_wp_error( $r ) ) {
		$code = false !== strpos( $r->get_error_message(), 'достатъчно' ) ? 'e_stock' : ( 'mm_db' === $r->get_error_code() ? 'e_db' : 'e_qty' );
		mm_back( 'move', $code, array( 'mm_variant' => $vid ) );
	}
	if ( $want_exp ) {
		$d = sanitize_text_field( (string) mm_post( 'exp_date', '' ) );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ) {
			$d = wp_date( 'Y-m-d' );
		}
		$doc = mm_post_text( 'doc_ref' );
		mf_record_entry(
			array(
				'type'       => 'expense',
				'amount'     => round( $qty * $cost, 2 ),
				'date'       => $d,
				'category'   => 'Материали',
				'party'      => mm_post_text( 'exp_party' ),
				'source'     => 'move',
				'source_ref' => 'mv-' . (int) $r,
				'note'       => '' !== $doc ? 'Вход без документ: ' . $doc : 'Вход (ръчно движение)',
			)
		);
		mm_back( 'move', 'moved_exp', array( 'mm_variant' => $vid ) );
	}
	mm_back( 'move', 'moved', array( 'mm_variant' => $vid ) );
}

function mm_handle_count() {
	mm_guard( 'mm_count', 'manage_options', 'count' );
	$rows = mm_post( 'actual', array() );
	$note = 'Инвентаризация ' . wp_date( 'd.m.Y' );
	$n    = 0;
	foreach ( (array) $rows as $vid => $val ) {
		$val = mm_parse_decimal( is_scalar( $val ) ? (string) $val : '' );
		if ( null === $val ) {
			continue; // празно = не се брои
		}
		$vr = mm_get_variant_rows( array( 'id' => (int) $vid, 'kind' => 'stock' ), 1 );
		if ( ! $vr ) {
			continue;
		}
		if ( abs( (float) $vr[0]->stock_qty - $val ) < 0.00005 ) {
			continue;
		}
		$r = mm_record_movement( (int) $vid, 'adjust', $val, mm_row_fallback_cost( $vr[0] ), array( 'note' => $note ) );
		if ( ! is_wp_error( $r ) ) {
			$n++;
		}
	}
	if ( ! $n ) {
		mm_back( 'count', 'e_none' );
	}
	mm_back( 'count', 'counted' );
}

function mm_handle_save_supplier() {
	global $wpdb;
	mm_guard( 'mm_save_supplier', 'manage_options', 'suppliers' );
	$id   = (int) mm_post( 'id', 0 );
	$name = mm_post_text( 'name' );
	if ( '' === $name ) {
		mm_back( 'suppliers', 'e_name' );
	}
	$data = array(
		'name'    => $name,
		'code'    => mm_clean_code( mm_post_text( 'code' ), 20 ),
		'phone'   => mm_post_text( 'phone' ),
		'website' => esc_url_raw( (string) mm_post( 'website' ) ),
		'note'    => sanitize_textarea_field( (string) mm_post( 'note' ) ),
		'active'  => mm_post( 'active', '1' ) === '0' ? 0 : 1,
	);
	$ok = $id ? $wpdb->update( mm_table( 'suppliers' ), $data, array( 'id' => $id ) ) : $wpdb->insert( mm_table( 'suppliers' ), $data );
	if ( false === $ok ) {
		mm_back( 'suppliers', 'e_db' );
	}
	mm_back( 'suppliers', 'saved' );
}

function mm_handle_save_category() {
	global $wpdb;
	mm_guard( 'mm_save_category', 'manage_options', 'categories' );
	$id   = (int) mm_post( 'id', 0 );
	$name = mm_post_text( 'name' );
	if ( '' === $name ) {
		mm_back( 'categories', 'e_name' );
	}
	$parent = (int) mm_post( 'parent_id', 0 );
	if ( $parent ) {
		$pp = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT parent_id FROM ' . mm_table( 'categories' ) . ' WHERE id=%d', $parent ) );
		if ( $pp || $parent === $id ) {
			$parent = 0; // само две нива
		}
	}
	$data = array( 'name' => $name, 'parent_id' => $parent, 'separate' => '1' === (string) mm_post( 'separate', '0' ) ? 1 : 0, 'active' => mm_post( 'active', '1' ) === '0' ? 0 : 1 );
	if ( $id ) {
		// Кодът се дава веднъж и не се променя: SKU на съществуващите материали остават същите.
		$ok = $wpdb->update( mm_table( 'categories' ), $data, array( 'id' => $id ) );
	} else {
		$taken        = $wpdb->get_col( 'SELECT code FROM ' . mm_table( 'categories' ) );
		$data['code'] = mm_unique_code( $name, (array) $taken );
		$ok           = $wpdb->insert( mm_table( 'categories' ), $data );
	}
	if ( false === $ok ) {
		mm_back( 'categories', 'e_db' );
	}
	mm_back( 'categories', 'saved' );
}

/** Примерни данни: за да се види как изглежда, докато се прави новата инвентаризация. */
function mm_handle_seed() {
	global $wpdb;
	mm_guard( 'mm_seed', 'manage_options', 'list' );
	if ( mm_get_variant_rows( array(), 1 ) ) {
		mm_back( 'list', 'e_none' );
	}
	$ct = mm_table( 'categories' );
	$st = mm_table( 'suppliers' );
	$wpdb->insert( $st, array( 'name' => 'Примерен доставчик', 'code' => 'DEMO' ) );
	$sup = (int) $wpdb->insert_id;
	$cats = array();
	foreach ( array( array( 'Химикали', 'ХИМ' ), array( 'Чаши', 'ЧАШ' ), array( 'Печат', 'ПЕЧ' ) ) as $c ) {
		$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $ct WHERE code=%s", $c[1] ) );
		if ( $exists ) {
			$cats[ $c[1] ] = (int) $exists;
			continue;
		}
		$wpdb->insert( $ct, array( 'name' => $c[0], 'code' => $c[1] ) );
		$cats[ $c[1] ] = (int) $wpdb->insert_id;
	}
	$samples = array(
		array( 'ХИМ', 'Химикал метален (пример)', 'бр', 'кутия', 50, 20.00, array( 'Черен', 'Син', 'Червен' ), 20 ),
		array( 'ЧАШ', 'Чаша за сублимация (пример)', 'бр', 'кашон', 36, 54.00, array(), 12 ),
		array( 'ПЕЧ', 'DTF печат (пример)', 'см²', 'м²', 10000, 19.00, array(), 0, 'service' ),
		array( 'ПЕЧ', 'UV DTF печат (пример)', 'см²', 'м²', 10000, 50.00, array(), 0, 'service' ),
		array( 'ПЕЧ', 'Сублимационен печат (пример)', 'см²', 'м²', 10000, 13.00, array(), 0, 'service' ),
	);
	foreach ( $samples as $s ) {
		if ( isset( $s[8] ) && 'service' === $s[8] && 'см²' === $s[2] ) {
			$s[6] = mm_standard_sizes();
		}
		$p = mm_prices( $s[5], 1, 20 );
		$id = mm_create_material( array(
			'category_id' => $cats[ $s[0] ], 'supplier_id' => $sup, 'name' => $s[1], 'base_unit' => $s[2],
			'purchase_unit' => $s[3], 'purchase_size' => mm_dec( $s[4] ), 'vat_rate' => '20.00', 'price_with_vat' => 1,
			'kind' => isset( $s[8] ) ? $s[8] : 'stock',
			'price_net' => mm_dec( $p['net'] ), 'price_vat' => mm_dec( $p['vat'] ), 'price_gross' => mm_dec( $p['gross'] ),
			'photo_id' => 0,
		), $s[6], (float) $s[7] );
		unset( $id );
	}
	mm_back( 'list', 'seeded' );
}

/** Категория „Печат“: взима се съществуваща или се създава с автоматичен код. */
function mm_print_category_id() {
	global $wpdb;
	$ct = mm_table( 'categories' );
	$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $ct WHERE name=%s LIMIT 1", 'Печат' ) );
	if ( $id ) {
		return $id;
	}
	$taken = (array) $wpdb->get_col( "SELECT code FROM $ct" );
	$wpdb->insert( $ct, array( 'name' => 'Печат', 'code' => mm_unique_code( 'Печат', $taken ) ) );
	return (int) $wpdb->insert_id;
}

/** Печатен материал: цена на м² и избрани размери. */
function mm_handle_save_print() {
	global $wpdb;
	mm_guard( 'mm_save_print', 'manage_options', 'print' );
	$name  = mm_post_text( 'name' );
	$sup   = (int) mm_post( 'supplier_id', 0 );
	$price = mm_parse_decimal( mm_post( 'price' ) );
	$rate  = mm_parse_decimal( mm_post( 'vat_rate', '20' ) );
	$with  = '1' === (string) mm_post( 'price_with_vat', '1' ) ? 1 : 0;
	if ( '' === $name ) {
		mm_back( 'print', 'e_name' );
	}
	if ( ! $sup || ! (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . mm_table( 'suppliers' ) . ' WHERE id=%d', $sup ) ) ) {
		mm_back( 'print', 'e_sup' );
	}
	if ( null === $price || $price < 0 ) {
		mm_back( 'print', 'e_price' );
	}
	if ( null === $rate || ! in_array( (int) $rate, array( 0, 20 ), true ) ) {
		mm_back( 'print', 'e_vat' );
	}
	$labels = array();
	$std    = mm_standard_sizes( true );
	foreach ( (array) mm_post( 'sizes', array() ) as $i ) {
		if ( is_scalar( $i ) && isset( $std[ (int) $i ] ) ) {
			$labels[] = $std[ (int) $i ];
		}
	}
	$labels = array_merge( $labels, mm_parse_variant_lines( mm_post( 'custom_sizes' ), true ) );
	if ( ! $labels ) {
		mm_back( 'print', 'e_none' );
	}
	$p = mm_prices( $price, $with, $rate );
	$id = mm_create_material( array(
		'category_id'    => mm_print_category_id(),
		'supplier_id'    => $sup,
		'name'           => $name,
		'kind'           => 'service',
		'base_unit'      => 'см²',
		'purchase_unit'  => 'м²',
		'purchase_size'  => mm_dec( 10000 ),
		'vat_rate'       => mm_dec( $rate, 2 ),
		'price_with_vat' => $with,
		'price_net'      => mm_dec( $p['net'] ),
		'price_vat'      => mm_dec( $p['vat'] ),
		'price_gross'    => mm_dec( $p['gross'] ),
		'photo_id'       => 0,
	), $labels, 0.0 );
	if ( is_wp_error( $id ) ) {
		mm_back( 'print', 'e_db' );
	}
	mm_back( 'edit', 'saved', array( 'mm_id' => $id ) );
}

function mm_handle_delete_material() {
	mm_guard( 'mm_delete_material', 'manage_options', 'list' );
	$id = (int) mm_post( 'id', 0 );
	if ( '1' !== (string) mm_post( 'confirm' ) ) {
		mm_back( 'edit', 'e_confirm', array( 'mm_id' => $id ) );
	}
	$r = mm_delete_material( $id, '1' === (string) mm_post( 'with_history' ) );
	if ( is_wp_error( $r ) ) {
		mm_back( 'edit', 'mm_history' === $r->get_error_code() ? 'e_history' : 'e_db', array( 'mm_id' => $id ) );
	}
	mm_back( 'list', 'deleted' );
}

/** Трие примерните материали (с „(пример)“ в името) и примерния доставчик, ако е останал без материали. */
function mm_handle_delete_samples() {
	global $wpdb;
	mm_guard( 'mm_delete_samples', 'manage_options', 'list' );
	$mt  = mm_table( 'materials' );
	$ids = (array) $wpdb->get_col( "SELECT id FROM $mt WHERE name LIKE '%(пример)%'" );
	foreach ( $ids as $id ) {
		mm_delete_material( (int) $id, true );
	}
	$st = mm_table( 'suppliers' );
	foreach ( (array) $wpdb->get_col( "SELECT id FROM $st WHERE name='Примерен доставчик'" ) as $sid ) {
		if ( ! (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $mt WHERE supplier_id=%d", (int) $sid ) ) ) {
			$wpdb->delete( $st, array( 'id' => (int) $sid ), array( '%d' ) );
		}
	}
	mm_back( 'list', $ids ? 'deleted' : 'e_none' );
}


function mm_handle_delete_category() {
	global $wpdb;
	mm_guard( 'mm_delete_category', 'manage_options', 'categories' );
	$id = (int) mm_post( 'id', 0 );
	if ( '1' !== (string) mm_post( 'confirm' ) ) {
		mm_back( 'categories', 'e_confirm' );
	}
	$mats = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . mm_table( 'materials' ) . ' WHERE category_id=%d', $id ) );
	$kids = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . mm_table( 'categories' ) . ' WHERE parent_id=%d', $id ) );
	if ( $mats || $kids ) {
		mm_back( 'categories', 'e_cat_used' );
	}
	$ok = $wpdb->delete( mm_table( 'categories' ), array( 'id' => $id ), array( '%d' ) );
	mm_back( 'categories', false === $ok ? 'e_db' : 'deleted' );
}

function mm_handle_delete_supplier() {
	global $wpdb;
	mm_guard( 'mm_delete_supplier', 'manage_options', 'suppliers' );
	$id = (int) mm_post( 'id', 0 );
	if ( '1' !== (string) mm_post( 'confirm' ) ) {
		mm_back( 'suppliers', 'e_confirm' );
	}
	if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . mm_table( 'materials' ) . ' WHERE supplier_id=%d', $id ) ) ) {
		mm_back( 'suppliers', 'e_sup_used' );
	}
	$ok = $wpdb->delete( mm_table( 'suppliers' ), array( 'id' => $id ), array( '%d' ) );
	mm_back( 'suppliers', false === $ok ? 'e_db' : 'deleted' );
}


/** Мести всички материали на доставчик (само складови) в отделна категория – напр. всичко от Promostars в „Облекло“. Кодовете (SKU) не се променят. */
function mm_handle_move_supplier_cat() {
	global $wpdb;
	mm_guard( 'mm_move_supplier_cat', 'manage_options', 'clothing' );
	$sup = (int) mm_post( 'supplier_id', 0 );
	$cat = (int) mm_post( 'category_id', 0 );
	$sep = mm_separate_cat_ids();
	if ( ! $sup || ! in_array( $cat, $sep, true ) || '1' !== (string) mm_post( 'confirm', '0' )
		|| ! $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . mm_table( 'suppliers' ) . ' WHERE id=%d', $sup ) ) ) {
		mm_back( 'clothing', 'e_moveto' );
	}
	$wpdb->query( $wpdb->prepare( 'UPDATE ' . mm_table( 'materials' ) . " SET category_id=%d WHERE supplier_id=%d AND kind='stock'", $cat, $sup ) );
	mm_back( 'clothing', 'cat_moved' );
}
