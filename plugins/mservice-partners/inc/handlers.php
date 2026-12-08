<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_post_pt_save_partner', 'pt_handle_save_partner' );
add_action( 'admin_post_pt_reset_pw', 'pt_handle_reset_pw' );
add_action( 'admin_post_pt_save_visible', 'pt_handle_save_visible' );
add_action( 'admin_post_pt_order_send', 'pt_handle_order_send' );
add_action( 'admin_post_pt_order_cancel', 'pt_handle_order_cancel' );
add_action( 'admin_post_pt_approve', 'pt_handle_approve' );
add_action( 'admin_post_pt_decline', 'pt_handle_decline' );

function pt_messages() {
	return array(
		'saved'       => 'Записано.',
		'created'     => 'Партньорът е създаден. Паролата се показва само сега.',
		'pw'          => 'Нова парола е зададена. Показва се само сега.',
		'visible'     => 'Каталогът за партньори е обновен.',
		'sent'        => 'Заявката е изпратена. Ще получиш отговор след одобрение.',
		'cancelled'   => 'Заявката е отменена.',
		'approved'    => 'Заявката е одобрена: направени са продажби, наличностите са изписани.',
		'declined'    => 'Заявката е отказана.',
		'e_perm'      => 'Нямате право.',
		'e_form'      => 'Попълни фирма и имейл (за нов партньор).',
		'e_price'     => 'Не е записано: за всеки отметнат продукт въведи партньорска цена над 0 и не по-голяма от крайната.',
		'e_user'      => 'Вече има потребител с този имейл.',
		'e_gone'      => 'Записът не е намерен.',
		'e_empty'     => 'Не си избрал нито един продукт.',
		'e_inactive'  => 'Акаунтът е спрян. Свържи се с нас.',
		'e_status'    => 'Заявката вече е обработена.',
		'e_dep'       => 'Одобряването изисква активни плъгини „Продажби“ и „Продукция“.',
		'e_partial'   => 'Някои редове не станаха продажби (виж по-долу). Поправи причината и натисни „Одобри“ пак: вече направените не се повтарят.',
		'e_db'        => 'Записът не успя. Опитай пак.',
	);
}

function pt_back( $screen, $code, array $args = array(), $partner_side = false ) {
	$key = 0 === strpos( $code, 'e_' ) ? 'pt_err' : 'pt_ok';
	$url = $partner_side ? pt_partner_url( $screen, array_merge( $args, array( $key => $code ) ) ) : pt_url( $screen, array_merge( $args, array( $key => $code ) ) );
	wp_safe_redirect( $url );
	exit;
}

function pt_post( $key, $default = '' ) {
	return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : $default;
}

function pt_guard_admin( $action, $screen ) {
	if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
		pt_back( $screen, 'e_perm' );
	}
	check_admin_referer( $action );
}

/** Партньорска заявка: само влязъл партньор с активен профил. */
function pt_guard_partner( $action, $screen ) {
	if ( ! is_user_logged_in() || ! current_user_can( 'mfd_partner' ) || current_user_can( 'manage_options' ) ) {
		pt_back( $screen, 'e_perm', array(), true );
	}
	check_admin_referer( $action );
	$p = pt_get_partner_by_user( get_current_user_id() );
	if ( ! $p || ! (int) $p->active ) {
		pt_back( $screen, 'e_inactive', array(), true );
	}
	return $p;
}

function pt_handle_save_partner() {
	global $wpdb;
	pt_guard_admin( 'pt_save_partner', 'list' );
	$id      = (int) pt_post( 'id', 0 );
	$company = mb_substr( sanitize_text_field( (string) pt_post( 'company', '' ) ), 0, 190 );
	$contact = mb_substr( sanitize_text_field( (string) pt_post( 'contact', '' ) ), 0, 190 );
	$phone   = mb_substr( sanitize_text_field( (string) pt_post( 'phone', '' ) ), 0, 60 );
	$note    = sanitize_textarea_field( (string) pt_post( 'note', '' ) );
	$active  = '1' === (string) pt_post( 'active', '0' ) ? 1 : 0;
	if ( '' === $company ) {
		pt_back( $id ? 'edit' : 'list', 'e_form', $id ? array( 'id' => $id ) : array() );
	}
	if ( $id ) {
		$p = pt_get_partner( $id );
		if ( ! $p ) {
			pt_back( 'list', 'e_gone' );
		}
		$wpdb->update( pt_table( 'partners' ), array( 'company' => $company, 'contact' => $contact, 'phone' => $phone, 'note' => $note, 'active' => $active ), array( 'id' => $id ), array( '%s', '%s', '%s', '%s', '%d' ), array( '%d' ) );
		pt_back( 'edit', 'saved', array( 'id' => $id ) );
	}
	$email = sanitize_email( (string) pt_post( 'email', '' ) );
	if ( '' === $email || ! is_email( $email ) ) {
		pt_back( 'edit', 'e_form' );
	}
	if ( email_exists( $email ) || username_exists( $email ) ) {
		pt_back( 'edit', 'e_user' );
	}
	$pw  = wp_generate_password( 14, false, false );
	$uid = wp_insert_user( array( 'user_login' => $email, 'user_pass' => $pw, 'user_email' => $email, 'display_name' => $company, 'role' => 'mfd_partner' ) );
	if ( is_wp_error( $uid ) ) {
		pt_back( 'edit', 'e_user' );
	}
	$wpdb->insert( pt_table( 'partners' ), array( 'user_id' => (int) $uid, 'company' => $company, 'contact' => $contact, 'phone' => $phone, 'active' => 1, 'note' => $note, 'created_at' => current_time( 'mysql' ) ), array( '%d', '%s', '%s', '%s', '%d', '%s', '%s' ) );
	$pid = (int) $wpdb->insert_id;
	set_transient( 'pt_pw_' . $pid, array( 'login' => $email, 'pw' => $pw ), 300 );
	pt_back( 'edit', 'created', array( 'id' => $pid ) );
}

function pt_handle_reset_pw() {
	pt_guard_admin( 'pt_reset_pw', 'list' );
	$id = (int) pt_post( 'id', 0 );
	$p  = pt_get_partner( $id );
	if ( ! $p ) {
		pt_back( 'list', 'e_gone' );
	}
	$u = get_userdata( (int) $p->user_id );
	if ( ! $u ) {
		pt_back( 'list', 'e_gone' );
	}
	$pw = wp_generate_password( 14, false, false );
	wp_set_password( $pw, (int) $p->user_id );
	set_transient( 'pt_pw_' . $id, array( 'login' => $u->user_login, 'pw' => $pw ), 300 );
	pt_back( 'edit', 'pw', array( 'id' => $id ) );
}

function pt_parse_price( $s ) {
	$s = str_replace( array( ' ', ',' ), array( '', '.' ), trim( (string) $s ) );
	if ( '' === $s || ! is_numeric( $s ) ) {
		return null;
	}
	$v = round( (float) $s, 2 );
	return ( $v > 0 && $v < 1000000 ) ? $v : null;
}

function pt_handle_save_visible() {
	global $wpdb;
	pt_guard_admin( 'pt_save_visible', 'products' );
	if ( ! pt_ready() ) {
		pt_back( 'products', 'e_dep' );
	}
	$prices = (array) ( isset( $_POST['pp'] ) ? wp_unslash( $_POST['pp'] ) : array() );
	$set    = array();
	foreach ( (array) ( isset( $_POST['vis'] ) ? wp_unslash( $_POST['vis'] ) : array() ) as $pid => $on ) {
		$pid = (int) $pid;
		if ( $pid < 1 ) {
			continue;
		}
		$prod = $wpdb->get_row( $wpdb->prepare( 'SELECT id, final_price FROM ' . pr_table( 'products' ) . ' WHERE id=%d', $pid ) );
		if ( ! $prod ) {
			continue; // несъществуващ продукт се пренебрегва
		}
		$final = $prod->final_price;
		$price = pt_parse_price( isset( $prices[ $pid ] ) && is_scalar( $prices[ $pid ] ) ? $prices[ $pid ] : '' );
		if ( null === $price || (float) $final <= 0 || $price > (float) $final ) {
			pt_back( 'products', 'e_price' ); // всичко или нищо
		}
		$set[ $pid ] = $price;
	}
	$wpdb->query( 'DELETE FROM ' . pt_table( 'visible' ) );
	foreach ( $set as $pid => $price ) {
		$wpdb->insert( pt_table( 'visible' ), array( 'product_id' => $pid, 'price' => $price ), array( '%d', '%f' ) );
	}
	pt_back( 'products', 'visible' );
}

function pt_handle_order_send() {
	$p = pt_guard_partner( 'pt_order_send', 'catalog' );
	$q = array();
	foreach ( (array) ( isset( $_POST['qty'] ) ? wp_unslash( $_POST['qty'] ) : array() ) as $pid => $v ) {
		$v = is_scalar( $v ) ? (float) str_replace( ',', '.', (string) $v ) : 0.0;
		if ( $v > 0 ) {
			$q[ (int) $pid ] = $v;
		}
	}
	$vq = array();
	foreach ( (array) ( isset( $_POST['vq'] ) ? wp_unslash( $_POST['vq'] ) : array() ) as $pid => $row ) {
		if ( is_array( $row ) ) {
			$vq[ (int) $pid ] = $row;
		}
	}
	$note = sanitize_textarea_field( (string) pt_post( 'note', '' ) );
	$oid  = pt_create_order( $p, $q, $note, $vq );
	if ( is_wp_error( $oid ) ) {
		pt_back( 'catalog', 'pt_empty' === $oid->get_error_code() ? 'e_empty' : 'e_db', array(), true );
	}
	if ( function_exists( 'wp_mail' ) ) {
		wp_mail( get_option( 'admin_email' ), 'Нова партньорска заявка №' . $oid, $p->company . ' изпрати заявка №' . $oid . '. Одобри я в ' . pt_url( 'order', array( 'id' => $oid ) ) );
	}
	pt_back( 'my-order', 'sent', array( 'id' => $oid ), true );
}

function pt_handle_order_cancel() {
	global $wpdb;
	$p   = pt_guard_partner( 'pt_order_cancel', 'my' );
	$oid = (int) pt_post( 'id', 0 );
	$o   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . pt_table( 'orders' ) . ' WHERE id=%d AND partner_id=%d', $oid, (int) $p->id ) );
	if ( ! $o ) {
		pt_back( 'my', 'e_gone', array(), true );
	}
	if ( 'new' !== $o->status ) {
		pt_back( 'my-order', 'e_status', array( 'id' => $oid ), true );
	}
	$wpdb->update( pt_table( 'orders' ), array( 'status' => 'cancelled', 'decided_at' => current_time( 'mysql' ) ), array( 'id' => $oid ), array( '%s', '%s' ), array( '%d' ) );
	pt_back( 'my', 'cancelled', array(), true );
}

function pt_load_order( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . pt_table( 'orders' ) . ' WHERE id=%d', (int) $id ) );
}

function pt_handle_approve() {
	pt_guard_admin( 'pt_approve', 'orders' );
	$id = (int) pt_post( 'id', 0 );
	$o  = pt_load_order( $id );
	if ( ! $o ) {
		pt_back( 'orders', 'e_gone' );
	}
	$r = pt_approve_order( $o, '1' === (string) pt_post( 'allow_short', '0' ) );
	if ( ! empty( $r['err'] ) ) {
		if ( ! empty( $r['lines'] ) ) {
			set_transient( 'pt_bad_' . $id, $r['lines'], 300 );
		}
		pt_back( 'order', $r['err'], array( 'id' => $id ) );
	}
	pt_back( 'order', 'approved', array( 'id' => $id ) );
}

function pt_handle_decline() {
	global $wpdb;
	pt_guard_admin( 'pt_decline', 'orders' );
	$id = (int) pt_post( 'id', 0 );
	$o  = pt_load_order( $id );
	if ( ! $o ) {
		pt_back( 'orders', 'e_gone' );
	}
	if ( 'new' !== $o->status ) {
		pt_back( 'order', 'e_status', array( 'id' => $id ) );
	}
	$wpdb->update( pt_table( 'orders' ), array( 'status' => 'declined', 'admin_note' => mb_substr( sanitize_text_field( (string) pt_post( 'admin_note', '' ) ), 0, 500 ), 'decided_at' => current_time( 'mysql' ) ), array( 'id' => $id ), array( '%s', '%s', '%s' ), array( '%d' ) );
	pt_back( 'order', 'declined', array( 'id' => $id ) );
}
