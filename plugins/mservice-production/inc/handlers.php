<?php
/**
 * Формите на продукцията (admin-post.php): nonce + права + кодове на съобщения.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

foreach ( array( 'save_product', 'delete_product', 'save_pers', 'delete_pers' ) as $pr_a ) {
	add_action( 'admin_post_pr_' . $pr_a, 'pr_handle_' . $pr_a );
}
unset( $pr_a );

function pr_messages() {
	return array(
		'saved'     => 'Записано.',
		'deleted'   => 'Изтрито.',
		'e_perm'    => 'Нямате право за това действие.',
		'e_name'    => 'Попълнете име.',
		'e_sku'     => 'Няма материал с такъв SKU.',
		'e_pers'    => 'Персонализацията не е намерена.',
		'e_qty'     => 'Количеството трябва да е над 0.',
		'e_price'   => 'Невалидна цена или надценка.',
		'e_confirm' => 'Потвърдете изтриването с отметката.',
		'e_used'    => 'Персонализацията се ползва в продукти. Първо я махнете от тях.',
		'e_dep'     => 'Липсва плъгинът „Материали“.',
		'e_db'      => 'Записът не успя. Опитайте отново.',
	);
}

function pr_back( $screen, $code, array $args = array() ) {
	$key = 0 === strpos( $code, 'e_' ) ? 'pr_err' : 'pr_ok';
	wp_safe_redirect( pr_url( $screen, array_merge( $args, array( $key => $code ) ) ) );
	exit;
}

function pr_guard( $action, $screen = 'products' ) {
	if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
		pr_back( $screen, 'e_perm' );
	}
	check_admin_referer( $action );
	if ( ! pr_ready() ) {
		pr_back( $screen, 'e_dep' );
	}
}

function pr_post( $key, $default = '' ) {
	return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : $default;
}

function pr_post_array( $key ) {
	return isset( $_POST[ $key ] ) && is_array( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : array();
}

function pr_num( $v ) {
	$v = str_replace( array( ' ', ',' ), array( '', '.' ), trim( (string) $v ) );
	return '' !== $v && is_numeric( $v ) ? (float) $v : null;
}

function pr_dec( $v, $d = 4 ) {
	return number_format( (float) $v, $d, '.', '' );
}

/** Общи за двата вида редове: променя количества, маха редове. Връща false при невалидно количество. */
function pr_apply_line_edits( $table, $owner_col, $owner_id ) {
	global $wpdb;
	$qtys = pr_post_array( 'qty' );
	$dels = pr_post_array( 'del' );
	$upd  = array();
	foreach ( $qtys as $lid => $q ) {
		$q = pr_num( is_scalar( $q ) ? $q : '' );
		if ( ! is_numeric( $lid ) || null === $q || $q <= 0 ) {
			return false;
		}
		$upd[ (int) $lid ] = $q;
	}
	foreach ( $upd as $lid => $q ) {
		if ( isset( $dels[ $lid ] ) ) {
			$wpdb->delete( $table, array( 'id' => $lid, $owner_col => $owner_id ), array( '%d', '%d' ) );
		} else {
			$wpdb->update( $table, array( 'qty' => pr_dec( $q ) ), array( 'id' => $lid, $owner_col => $owner_id ), array( '%s' ), array( '%d', '%d' ) );
		}
	}
	return true;
}

function pr_handle_save_product() {
	global $wpdb;
	pr_guard( 'pr_save_product' );
	$id   = (int) pr_post( 'id', 0 );
	$name = trim( sanitize_text_field( (string) pr_post( 'name' ) ) );
	$args = $id ? array( 'pr' => $id ) : array();
	$scr  = 'product';
	if ( '' === $name ) {
		pr_back( $scr, 'e_name', $args );
	}
	$markup = pr_num( pr_post( 'markup', '0' ) );
	$markup = null === $markup ? 0.0 : $markup;
	if ( $markup < 0 || $markup > 1000 ) {
		pr_back( $scr, 'e_price', $args );
	}
	$final_raw = trim( (string) pr_post( 'final' ) );
	$final     = '' === $final_raw ? null : pr_num( $final_raw );
	if ( '' !== $final_raw && ( null === $final || $final <= 0 ) ) {
		pr_back( $scr, 'e_price', $args );
	}
	// Нов ред: проверка преди какъвто и да е запис.
	$add_kind = 'pers' === pr_post( 'add_kind' ) ? 'pers' : 'variant';
	$add      = null;
	$add_qty  = pr_num( pr_post( 'add_qty', '1' ) );
	if ( 'variant' === $add_kind && '' !== trim( (string) pr_post( 'add_sku' ) ) ) {
		$v = pr_variant_by_sku( trim( sanitize_text_field( (string) pr_post( 'add_sku' ) ) ) );
		if ( ! $v ) {
			pr_back( $scr, 'e_sku', $args );
		}
		$add = array( 'variant', (int) $v['id'] );
	} elseif ( 'pers' === $add_kind && (int) pr_post( 'add_pers', 0 ) > 0 ) {
		$p = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . pr_table( 'pers' ) . ' WHERE id=%d', (int) pr_post( 'add_pers', 0 ) ) );
		if ( ! $p ) {
			pr_back( $scr, 'e_pers', $args );
		}
		$add = array( 'pers', (int) $p );
	}
	if ( $add && ( null === $add_qty || $add_qty <= 0 ) ) {
		pr_back( $scr, 'e_qty', $args );
	}
	$data = array(
		'name'        => mb_substr( $name, 0, 190 ),
		'note'        => sanitize_textarea_field( (string) pr_post( 'note' ) ),
		'markup_pct'  => pr_dec( $markup, 2 ),
		'final_price' => null === $final ? null : pr_dec( $final ),
	);
	$t = pr_table( 'products' );
	if ( $id ) {
		if ( ! pr_apply_line_edits( pr_table( 'product_lines' ), 'product_id', $id ) ) {
			pr_back( $scr, 'e_qty', $args );
		}
		if ( false === $wpdb->update( $t, $data, array( 'id' => $id ) ) ) {
			pr_back( $scr, 'e_db', $args );
		}
	} else {
		$data['created_at'] = current_time( 'mysql' );
		if ( false === $wpdb->insert( $t, $data ) ) {
			pr_back( $scr, 'e_db' );
		}
		$id = (int) $wpdb->insert_id;
	}
	if ( $add ) {
		$wpdb->insert( pr_table( 'product_lines' ), array( 'product_id' => $id, 'kind' => $add[0], 'ref_id' => $add[1], 'qty' => pr_dec( $add_qty ) ) );
	}
	if ( '1' === (string) pr_post( 'use_suggested' ) ) {
		$bd = pr_product_breakdown( $id );
		$wpdb->update( $t, array( 'final_price' => pr_dec( pr_suggest( pr_ceil( $bd[1] ), $markup ) ) ), array( 'id' => $id ) );
	}
	pr_back( $scr, 'saved', array( 'pr' => $id ) );
}

function pr_handle_delete_product() {
	global $wpdb;
	pr_guard( 'pr_delete_product' );
	$id = (int) pr_post( 'id', 0 );
	if ( '1' !== (string) pr_post( 'confirm' ) ) {
		pr_back( 'product', 'e_confirm', array( 'pr' => $id ) );
	}
	$wpdb->delete( pr_table( 'product_lines' ), array( 'product_id' => $id ), array( '%d' ) );
	$ok = $wpdb->delete( pr_table( 'products' ), array( 'id' => $id ), array( '%d' ) );
	pr_back( 'products', false === $ok ? 'e_db' : 'deleted' );
}

function pr_handle_save_pers() {
	global $wpdb;
	pr_guard( 'pr_save_pers' );
	$id   = (int) pr_post( 'id', 0 );
	$name = trim( sanitize_text_field( (string) pr_post( 'name' ) ) );
	$args = $id ? array( 'pe' => $id ) : array();
	if ( '' === $name ) {
		pr_back( 'persedit', 'e_name', $args );
	}
	$add     = null;
	$add_qty = pr_num( pr_post( 'add_qty', '1' ) );
	if ( '' !== trim( (string) pr_post( 'add_sku' ) ) ) {
		$v = pr_variant_by_sku( trim( sanitize_text_field( (string) pr_post( 'add_sku' ) ) ) );
		if ( ! $v ) {
			pr_back( 'persedit', 'e_sku', $args );
		}
		if ( null === $add_qty || $add_qty <= 0 ) {
			pr_back( 'persedit', 'e_qty', $args );
		}
		$add = (int) $v['id'];
	}
	$data = array( 'name' => mb_substr( $name, 0, 190 ), 'note' => sanitize_textarea_field( (string) pr_post( 'note' ) ) );
	$t    = pr_table( 'pers' );
	if ( $id ) {
		if ( ! pr_apply_line_edits( pr_table( 'pers_lines' ), 'pers_id', $id ) ) {
			pr_back( 'persedit', 'e_qty', $args );
		}
		if ( false === $wpdb->update( $t, $data, array( 'id' => $id ) ) ) {
			pr_back( 'persedit', 'e_db', $args );
		}
	} else {
		$data['created_at'] = current_time( 'mysql' );
		if ( false === $wpdb->insert( $t, $data ) ) {
			pr_back( 'persedit', 'e_db' );
		}
		$id = (int) $wpdb->insert_id;
	}
	if ( $add ) {
		$wpdb->insert( pr_table( 'pers_lines' ), array( 'pers_id' => $id, 'variant_id' => $add, 'qty' => pr_dec( $add_qty ) ) );
	}
	pr_back( 'persedit', 'saved', array( 'pe' => $id ) );
}

function pr_handle_delete_pers() {
	global $wpdb;
	pr_guard( 'pr_delete_pers' );
	$id = (int) pr_post( 'id', 0 );
	if ( '1' !== (string) pr_post( 'confirm' ) ) {
		pr_back( 'persedit', 'e_confirm', array( 'pe' => $id ) );
	}
	if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . pr_table( 'product_lines' ) . " WHERE kind='pers' AND ref_id=%d", $id ) ) ) {
		pr_back( 'persedit', 'e_used', array( 'pe' => $id ) );
	}
	$wpdb->delete( pr_table( 'pers_lines' ), array( 'pers_id' => $id ), array( '%d' ) );
	$ok = $wpdb->delete( pr_table( 'pers' ), array( 'id' => $id ), array( '%d' ) );
	pr_back( 'pers', false === $ok ? 'e_db' : 'deleted' );
}
