<?php
/**
 * Меню: модулите са акордеон (отворен е един), любимите са най-отгоре. Любимите се пазят за всеки потребител.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_post_mfd_fav', 'mfd_handle_fav' );

/** @return string[] */
function mfd_fav_get( $user_id ) {
	$v = get_user_meta( (int) $user_id, 'mfd_fav_modules', true );
	return is_array( $v ) ? array_values( array_unique( array_map( 'strval', $v ) ) ) : array();
}

function mfd_fav_toggle( array $favs, $slug, $on ) {
	$favs = array_values( array_diff( $favs, array( $slug ) ) );
	if ( $on ) {
		$favs[] = $slug;
	}
	return $favs;
}

/** Разделя модулите на любими и останали (редът вътре е като в регистъра). */
function mfd_nav_split( array $modules, array $favs ) {
	$fav  = array();
	$rest = array();
	foreach ( $modules as $m ) {
		if ( in_array( $m['slug'], $favs, true ) ) {
			$fav[] = $m;
		} else {
			$rest[] = $m;
		}
	}
	return array( $fav, $rest );
}

function mfd_nav_module( array $m, $active, $is_fav, $order, array $favs = array() ) {
	$open = 0 === strpos( (string) $active, $m['slug'] . '/' );
	$out  = '<details class="mfd-mod" name="mfd-acc" data-mod="' . esc_attr( $m['slug'] ) . '" data-order="' . (int) $order . '"' . ( $open ? ' open' : '' ) . '>';
	$out .= '<summary class="mfd-group"><i>' . esc_html( $m['icon'] ) . '</i><span class="mfd-gt">' . esc_html( $m['title'] ) . '</span>';
	$out .= '<button type="button" class="mfd-star' . ( $is_fav ? ' is-fav' : '' ) . '" aria-pressed="' . ( $is_fav ? 'true' : 'false' ) . '" aria-label="Любим модул" title="Покажи модула най-отгоре">' . ( $is_fav ? '★' : '☆' ) . '</button>';
	$out .= '<span class="mfd-chev" aria-hidden="true">▾</span></summary><div class="mfd-subs">';
	foreach ( $m['screens'] as $s ) {
		if ( ( '' !== $s['capability'] && ! current_user_can( $s['capability'] ) ) || ( isset( $s['menu'] ) && ! $s['menu'] ) ) {
			continue;
		}
		$key  = $m['slug'] . '/' . $s['slug'];
		$sfav = in_array( $key, $favs, true );
		$out .= '<div class="mfd-subrow" data-key="' . esc_attr( $key ) . '" data-label="' . esc_attr( $m['title'] . ' › ' . $s['title'] ) . '" data-href="' . esc_url( mfd_url( $m['slug'], $s['slug'] ) ) . '" data-order="' . (int) $order . '">';
		$out .= '<a class="sub ' . ( $active === $key ? 'is-on' : '' ) . '" href="' . esc_url( mfd_url( $m['slug'], $s['slug'] ) ) . '">' . esc_html( $s['title'] ) . '</a>';
		$out .= '<button type="button" class="mfd-star' . ( $sfav ? ' is-fav' : '' ) . '" aria-pressed="' . ( $sfav ? 'true' : 'false' ) . '" aria-label="Любим екран" title="Покажи екрана най-отгоре">' . ( $sfav ? '★' : '☆' ) . '</button></div>';
	}
	return $out . '</div></details>';
}

/** Частта от менюто с модулите (акордеон + любими модули и екрани). */
function mfd_nav_modules_html( array $modules, $active, array $favs ) {
	$visible = array();
	$order   = array();
	$i       = 0;
	foreach ( $modules as $m ) {
		if ( current_user_can( $m['capability'] ) ) {
			$visible[]            = $m;
			$order[ $m['slug'] ] = $i++;
		}
	}
	$fav_mods = array_values( array_filter( $favs, function ( $f ) {
		return false === strpos( $f, '/' );
	} ) );
	list( $fav, $rest ) = mfd_nav_split( $visible, $fav_mods );
	// Любими екрани: плоски връзки (само ако имаш право да ги виждаш).
	$screens = '';
	foreach ( $visible as $m ) {
		foreach ( $m['screens'] as $s ) {
			$key = $m['slug'] . '/' . $s['slug'];
			if ( in_array( $key, $favs, true ) && ( '' === $s['capability'] || current_user_can( $s['capability'] ) ) ) {
				$screens .= '<a class="sub mfd-favscreen ' . ( $active === $key ? 'is-on' : '' ) . '" data-key="' . esc_attr( $key ) . '" data-order="' . (int) $order[ $m['slug'] ] . '" href="' . esc_url( mfd_url( $m['slug'], $s['slug'] ) ) . '">' . esc_html( $m['title'] . ' › ' . $s['title'] ) . '</a>';
			}
		}
	}
	$any  = $fav || '' !== $screens;
	$out  = '<div class="mfd-sec" id="mfd-fav-h"' . ( $any ? '' : ' hidden' ) . '>Любими</div><div id="mfd-fav-s">' . $screens . '</div><div id="mfd-fav">';
	foreach ( $fav as $m ) {
		$out .= mfd_nav_module( $m, $active, true, $order[ $m['slug'] ], $favs );
	}
	$out .= '</div><div class="mfd-sec" id="mfd-rest-h"' . ( $any && $rest ? '' : ' hidden' ) . '>Останали</div><div id="mfd-rest">';
	foreach ( $rest as $m ) {
		$out .= mfd_nav_module( $m, $active, false, $order[ $m['slug'] ], $favs );
	}
	return $out . '</div>';
}

function mfd_handle_fav() {
	if ( ! is_user_logged_in() || ! current_user_can( 'mfd_use' ) ) {
		wp_die( 'Нямате право.', '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'mfd_fav' );
	$raw  = isset( $_POST['module'] ) && is_scalar( $_POST['module'] ) ? (string) wp_unslash( $_POST['module'] ) : '';
	$part = explode( '/', $raw, 2 );
	$slug = sanitize_key( $part[0] );
	$scr  = isset( $part[1] ) ? sanitize_key( $part[1] ) : '';
	$mods = mfd_get_modules();
	if ( '' === $slug || ! isset( $mods[ $slug ] ) || ( isset( $part[1] ) && ( '' === $scr || ! isset( $mods[ $slug ]['screens'][ $scr ] ) ) ) ) {
		status_header( 400 );
		exit;
	}
	$slug = isset( $part[1] ) ? $slug . '/' . $scr : $slug;
	$uid = get_current_user_id();
	update_user_meta( $uid, 'mfd_fav_modules', mfd_fav_toggle( mfd_fav_get( $uid ), $slug, ! empty( $_POST['on'] ) ) );
	status_header( 204 );
	exit;
}
