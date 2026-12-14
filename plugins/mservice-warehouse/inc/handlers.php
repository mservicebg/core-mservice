<?php
/**
 * Формите на склада (admin-post.php): nonce + права + кодове на съобщения.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

foreach ( array( 'save_location', 'bulk_locations', 'delete_location', 'save_item', 'quick_photo', 'place', 'fill', 'move_item', 'delete_item' ) as $wh_a ) {
	add_action( 'admin_post_wh_' . $wh_a, 'wh_handle_' . $wh_a );
}
unset( $wh_a );

function wh_messages() {
	return array(
		'saved'    => 'Записано.',
		'deleted'  => 'Изтрито.',
		'moved'    => 'Преместено.',
		'e_perm'   => 'Нямате право за това действие.',
		'e_name'   => 'Попълнете име.',
		'e_bulk'   => 'Невалидни данни: префикс, начален номер (0–9999) и брой (1–100).',
		'e_parent' => 'Невалидна родителска локация.',
		'e_photo'  => 'Снимката не е приета (jpg, png или webp, до 10 МБ).',
		'e_used'   => 'Локацията има под-локации или съдържание. Първо ги преместете или изтрийте.',
		'e_confirm' => 'Потвърдете изтриването с отметката.',
		'e_sku'    => 'Няма материал с такъв SKU.',
		'e_loc'    => 'Локацията не е намерена.',
		'e_place'  => 'Избери материал, локация и количество над 0.',
		'placed'   => 'Материалът е сложен в склада.',
		'e_fill'   => 'Няма нищо за слагане (избери кутия, сканирай артикули с количество над 0).',
		'filled'   => 'Сложено в кутията.',
		'e_nophoto' => 'Не е получена снимка. Опитайте пак.',
		'e_db'     => 'Записът не успя. Опитайте отново.',
	);
}

function wh_back( $screen, $code, array $args = array() ) {
	$key = 0 === strpos( $code, 'e_' ) ? 'wh_err' : 'wh_ok';
	wp_safe_redirect( wh_url( $screen, array_merge( $args, array( $key => $code ) ) ) );
	exit;
}

function wh_guard( $action, $screen = 'browse' ) {
	if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
		wh_back( $screen, 'e_perm' );
	}
	check_admin_referer( $action );
}

function wh_post( $key, $default = '' ) {
	return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : $default;
}

function wh_post_text( $key ) {
	return trim( sanitize_text_field( (string) wh_post( $key ) ) );
}

function wh_decimal( $v ) {
	$v = str_replace( array( ' ', ',' ), array( '', '.' ), trim( (string) $v ) );
	return '' !== $v && is_numeric( $v ) ? (float) $v : null;
}

function wh_handle_save_location() {
	global $wpdb;
	wh_guard( 'wh_save_location' );
	$id     = (int) wh_post( 'id', 0 );
	$parent = (int) wh_post( 'parent_id', 0 );
	$name   = wh_post_text( 'name' );
	$kind   = wh_post_text( 'kind' );
	$back   = $parent ? array( 'wh' => $parent ) : array();
	if ( '' === $name ) {
		wh_back( $id ? 'edit' : 'browse', 'e_name', $id ? array( 'wh' => $id ) : $back );
	}
	$kinds = wh_kinds();
	if ( ! isset( $kinds[ $kind ] ) ) {
		$kind = 'other';
	}
	$all = wh_locations_all( true );
	if ( $parent && ! isset( $all[ $parent ] ) ) {
		wh_back( 'browse', 'e_parent' );
	}
	if ( $id && ( ! isset( $all[ $id ] ) || $parent === $id || in_array( $parent, wh_descendants( $id, $all ), true ) ) ) {
		wh_back( 'edit', 'e_parent', array( 'wh' => $id ) );
	}
	$photo = wh_upload_photo( 'photo' );
	if ( null === $photo ) {
		wh_back( $id ? 'edit' : 'browse', 'e_photo', $id ? array( 'wh' => $id ) : $back );
	}
	$data = array(
		'parent_id' => $parent,
		'kind'      => $kind,
		'name'      => mb_substr( $name, 0, 190 ),
		'note'      => sanitize_textarea_field( (string) wh_post( 'note' ) ),
		'active'    => '0' === (string) wh_post( 'active', '1' ) ? 0 : 1,
	);
	if ( $photo ) {
		$data['photo_id'] = $photo;
	}
	$t = wh_table( 'locations' );
	if ( $id ) {
		$ok = $wpdb->update( $t, $data, array( 'id' => $id ) );
		wh_back( false === $ok ? 'edit' : 'browse', false === $ok ? 'e_db' : 'saved', false === $ok ? array( 'wh' => $id ) : array( 'wh' => $id ) );
	}
	$data['created_at'] = current_time( 'mysql' );
	$ok                 = $wpdb->insert( $t, $data );
	if ( false === $ok ) {
		wh_back( 'browse', 'e_db', $back );
	}
	wh_back( 'browse', 'saved', array( 'wh' => (int) $wpdb->insert_id ) );
}

function wh_handle_delete_location() {
	global $wpdb;
	wh_guard( 'wh_delete_location' );
	$id = (int) wh_post( 'id', 0 );
	if ( '1' !== (string) wh_post( 'confirm' ) ) {
		wh_back( 'edit', 'e_confirm', array( 'wh' => $id ) );
	}
	$all = wh_locations_all( true );
	if ( ! isset( $all[ $id ] ) ) {
		wh_back( 'browse', 'e_loc' );
	}
	$kids  = count( wh_descendants( $id, $all ) );
	$items = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . wh_table( 'items' ) . ' WHERE location_id=%d', $id ) );
	if ( $kids || $items ) {
		wh_back( 'edit', 'e_used', array( 'wh' => $id ) );
	}
	$parent = (int) $all[ $id ]->parent_id;
	$ok     = $wpdb->delete( wh_table( 'locations' ), array( 'id' => $id ), array( '%d' ) );
	wh_back( 'browse', false === $ok ? 'e_db' : 'deleted', $parent ? array( 'wh' => $parent ) : array() );
}

function wh_handle_save_item() {
	global $wpdb;
	wh_guard( 'wh_save_item' );
	$loc = (int) wh_post( 'location_id', 0 );
	$all = wh_locations_all( true );
	if ( ! isset( $all[ $loc ] ) ) {
		wh_back( 'browse', 'e_loc' );
	}
	$back = array( 'wh' => $loc );
	$sku  = wh_post_text( 'sku' );
	$name = wh_post_text( 'name' );
	$var  = null;
	if ( '' !== $sku ) {
		$var = wh_variant_by_sku( $sku );
		if ( ! $var ) {
			wh_back( 'browse', 'e_sku', $back );
		}
	}
	if ( ! $var && '' === $name ) {
		wh_back( 'browse', 'e_name', $back );
	}
	$qty = wh_decimal( wh_post( 'qty' ) );
	if ( null !== $qty && $qty < 0 ) {
		$qty = null;
	}
	$photo = wh_upload_photo( 'photo' );
	if ( null === $photo ) {
		wh_back( 'browse', 'e_photo', $back );
	}
	$unit = wh_post_text( 'unit' );
	if ( '' === $unit && $var ) {
		$unit = (string) $var->base_unit;
	}
	$ok = $wpdb->insert(
		wh_table( 'items' ),
		array(
			'location_id' => $loc,
			'variant_id'  => $var ? (int) $var->id : 0,
			'name'        => $var ? '' : mb_substr( $name, 0, 190 ),
			'qty'         => null === $qty ? null : number_format( $qty, 4, '.', '' ),
			'unit'        => mb_substr( $unit, 0, 20 ),
			'note'        => sanitize_textarea_field( (string) wh_post( 'note' ) ),
			'photo_id'    => (int) $photo,
			'created_at'  => current_time( 'mysql' ),
		)
	);
	wh_back( 'browse', false === $ok ? 'e_db' : 'saved', $back );
}

function wh_handle_move_item() {
	global $wpdb;
	wh_guard( 'wh_move_item' );
	$id  = (int) wh_post( 'id', 0 );
	$to  = (int) wh_post( 'location_id', 0 );
	$all = wh_locations_all( true );
	if ( ! isset( $all[ $to ] ) ) {
		wh_back( 'browse', 'e_loc' );
	}
	$from = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT location_id FROM ' . wh_table( 'items' ) . ' WHERE id=%d', $id ) );
	$ok   = $wpdb->update( wh_table( 'items' ), array( 'location_id' => $to ), array( 'id' => $id ), array( '%d' ), array( '%d' ) );
	wh_back( 'browse', false === $ok ? 'e_db' : 'moved', array( 'wh' => $from ? $from : $to ) );
}

function wh_handle_delete_item() {
	global $wpdb;
	wh_guard( 'wh_delete_item' );
	$id   = (int) wh_post( 'id', 0 );
	$from = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT location_id FROM ' . wh_table( 'items' ) . ' WHERE id=%d', $id ) );
	$ok   = $wpdb->delete( wh_table( 'items' ), array( 'id' => $id ), array( '%d' ) );
	wh_back( 'browse', false === $ok ? 'e_db' : 'deleted', $from ? array( 'wh' => $from ) : array() );
}


/** Няколко локации наведнъж с автоматични имена: префикс + номер (А1, А2, А3…). Съществуващите имена в същото място се пропускат. */
function wh_bulk_names( $prefix, $start, $count ) {
	$out = array();
	for ( $i = 0; $i < $count; $i++ ) {
		$out[] = $prefix . ( $start + $i );
	}
	return $out;
}

function wh_handle_bulk_locations() {
	global $wpdb;
	wh_guard( 'wh_bulk_locations' );
	$parent = (int) wh_post( 'parent_id', 0 );
	$back   = $parent ? array( 'wh' => $parent ) : array();
	$all    = wh_locations_all( true );
	if ( $parent && ! isset( $all[ $parent ] ) ) {
		wh_back( 'browse', 'e_parent' );
	}
	$prefix = mb_substr( wh_post_text( 'prefix' ), 0, 40 );
	$start  = wh_post( 'start', '1' );
	$count  = wh_post( 'count', '' );
	if ( '' === $prefix || ! ctype_digit( (string) $start ) || ! ctype_digit( (string) $count ) || (int) $start > 9999 || (int) $count < 1 || (int) $count > 100 ) {
		wh_back( 'browse', 'e_bulk', $back );
	}
	$kind  = wh_post_text( 'kind' );
	$kinds = wh_kinds();
	if ( ! isset( $kinds[ $kind ] ) ) {
		$kind = 'box';
	}
	$have = array();
	foreach ( $all as $r ) {
		if ( (int) $r->parent_id === $parent ) {
			$have[ mb_strtolower( $r->name ) ] = true;
		}
	}
	$added   = 0;
	$skipped = 0;
	foreach ( wh_bulk_names( $prefix, (int) $start, (int) $count ) as $name ) {
		if ( isset( $have[ mb_strtolower( $name ) ] ) ) {
			$skipped++;
			continue;
		}
		$ok = $wpdb->insert( wh_table( 'locations' ), array( 'parent_id' => $parent, 'kind' => $kind, 'name' => mb_substr( $name, 0, 190 ), 'note' => '', 'active' => 1, 'created_at' => current_time( 'mysql' ) ) );
		if ( false === $ok ) {
			wh_back( 'browse', 'e_db', $back );
		}
		$added++;
	}
	wh_back( 'browse', 'bulk', array_merge( $back, array( 'wh_n' => $added, 'wh_s' => $skipped ) ) );
}


/** Бърза снимка от камерата на телефона: нов запис в локацията със снимката (име по желание). */
function wh_handle_quick_photo() {
	global $wpdb;
	wh_guard( 'wh_quick_photo' );
	$loc = (int) wh_post( 'location_id', 0 );
	$all = wh_locations_all( true );
	if ( ! isset( $all[ $loc ] ) ) {
		wh_back( 'browse', 'e_loc' );
	}
	$photo = wh_upload_photo( 'photo' );
	if ( null === $photo ) {
		wh_back( 'scan', 'e_photo', array( 'wh' => $loc ) );
	}
	if ( ! $photo ) {
		wh_back( 'scan', 'e_nophoto', array( 'wh' => $loc ) );
	}
	$name = wh_post_text( 'name' );
	if ( '' === $name ) {
		$name = 'Снимка ' . wp_date( 'd.m H:i' );
	}
	$ok = $wpdb->insert(
		wh_table( 'items' ),
		array(
			'location_id' => $loc,
			'variant_id'  => 0,
			'name'        => mb_substr( $name, 0, 190 ),
			'qty'         => null,
			'unit'        => '',
			'note'        => '',
			'photo_id'    => (int) $photo,
			'created_at'  => current_time( 'mysql' ),
		)
	);
	wh_back( 'browse', false === $ok ? 'e_db' : 'saved', array( 'wh' => $loc ) );
}


/** „Прати в склад“: записва къде е материал (не променя общата наличност в Материали). */
function wh_handle_place() {
	wh_guard( 'wh_place' );
	if ( ! wh_has_materials() ) {
		wh_back( 'browse', 'e_place' );
	}
	$vid = (int) wh_post( 'variant_id', 0 );
	$loc = (int) wh_post( 'location_id', 0 );
	$qty = wh_decimal( wh_post( 'qty' ) );
	$all = wh_locations_all( true );
	$row = $vid ? mm_get_variant_rows( array( 'id' => $vid, 'kind' => 'stock' ), 1 ) : array();
	if ( ! $row || ! isset( $all[ $loc ] ) || null === $qty || $qty <= 0 ) {
		wh_back( 'place', 'e_place', array( 'mm_variant' => $vid, 'loc' => $loc ) );
	}
	$ok = wh_place_variant( $vid, $loc, $qty, $row[0]->base_unit );
	wh_back( 'place', $ok ? 'placed' : 'e_db', array( 'mm_variant' => $vid, 'loc' => $loc ) );
}


/** „Напълни кутия“: пакетно слага сканираните материали в избраната локация (не променя наличността в Материали). */
function wh_handle_fill() {
	wh_guard( 'wh_fill' );
	$loc = (int) wh_post( 'location_id', 0 );
	$all = wh_locations_all( true );
	$q   = isset( $_POST['q'] ) && is_array( $_POST['q'] ) ? wp_unslash( $_POST['q'] ) : array();
	if ( ! wh_has_materials() || ! isset( $all[ $loc ] ) || ! $q ) {
		wh_back( 'fill', 'e_fill', array( 'wh' => $loc ) );
	}
	$todo = array();
	foreach ( $q as $vid => $val ) {
		$vid = (int) $vid;
		$qty = is_scalar( $val ) ? wh_decimal( $val ) : null;
		if ( $vid > 0 && null !== $qty && $qty > 0 ) {
			$todo[ $vid ] = $qty;
		}
	}
	if ( ! $todo ) {
		wh_back( 'fill', 'e_fill', array( 'wh' => $loc ) );
	}
	$n = 0;
	foreach ( $todo as $vid => $qty ) {
		$row = mm_get_variant_rows( array( 'id' => $vid, 'kind' => 'stock' ), 1 );
		if ( ! $row ) {
			continue;
		}
		if ( ! wh_place_variant( $vid, $loc, $qty, $row[0]->base_unit ) ) {
			wh_back( 'fill', 'e_db', array( 'wh' => $loc ) );
		}
		$n++;
	}
	wh_back( 'fill', $n ? 'filled' : 'e_fill', array( 'wh' => $loc, 'wh_n' => $n ) );
}
