<?php
/**
 * Регистър на модулите. Плъгините се закачат през филтъра `mfd_modules`.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function mfd_reserved_slugs() {
	return array( 'frontdesk', 'app', 'wp-admin', 'wp-json', 'login' );
}

/**
 * Проверява и подрежда суровия списък от плъгините.
 *
 * @param mixed $raw
 * @return array{modules:array,problems:string[]}
 */
function mfd_normalize_modules( $raw ) {
	$modules  = array();
	$problems = array();
	if ( ! is_array( $raw ) ) {
		return array( 'modules' => array(), 'problems' => array( 'Филтърът mfd_modules трябва да връща масив.' ) );
	}
	foreach ( $raw as $key => $m ) {
		if ( ! is_array( $m ) ) {
			$problems[] = 'Модул „' . (string) ( is_scalar( $key ) ? $key : '?' ) . '“ не е масив.';
			continue;
		}
		$slug = sanitize_key( (string) ( $m['slug'] ?? ( is_string( $key ) ? $key : '' ) ) );
		if ( '' === $slug ) {
			$problems[] = 'Модул без валиден slug.';
			continue;
		}
		if ( in_array( $slug, mfd_reserved_slugs(), true ) ) {
			$problems[] = 'Slug „' . $slug . '“ е запазен.';
			continue;
		}
		if ( isset( $modules[ $slug ] ) ) {
			$problems[] = 'Повтарящ се slug „' . $slug . '“: втората регистрация е пропусната.';
			continue;
		}
		$title = trim( wp_strip_all_tags( (string) ( $m['title'] ?? '' ) ) );
		if ( '' === $title ) {
			$problems[] = 'Модул „' . $slug . '“ няма заглавие.';
			continue;
		}
		$icon = trim( wp_strip_all_tags( (string) ( $m['icon'] ?? '' ) ) );
		$icon = '' === $icon ? '•' : ( function_exists( 'mb_substr' ) ? mb_substr( $icon, 0, 2 ) : substr( $icon, 0, 2 ) );

		$screens = array();
		foreach ( (array) ( $m['screens'] ?? array() ) as $skey => $s ) {
			if ( ! is_array( $s ) ) {
				continue;
			}
			$sslug = sanitize_key( (string) ( $s['slug'] ?? ( is_string( $skey ) ? $skey : '' ) ) );
			if ( '' === $sslug || ! isset( $s['callback'] ) || ! is_callable( $s['callback'] ) ) {
				$problems[] = 'Екран в „' . $slug . '“ е пропуснат (липсва slug или callback).';
				continue;
			}
			if ( isset( $screens[ $sslug ] ) ) {
				$problems[] = 'Повтарящ се екран „' . $sslug . '“ в „' . $slug . '“.';
				continue;
			}
			$screens[ $sslug ] = array(
				'slug'       => $sslug,
				'title'      => trim( wp_strip_all_tags( (string) ( $s['title'] ?? $sslug ) ) ),
				'callback'   => $s['callback'],
				'capability' => sanitize_key( (string) ( $s['capability'] ?? '' ) ),
				'menu'       => ! isset( $s['menu'] ) || (bool) $s['menu'],
			);
		}
		if ( ! $screens ) {
			$problems[] = 'Модул „' . $slug . '“ няма нито един валиден екран.';
			continue;
		}
		$modules[ $slug ] = array(
			'slug'       => $slug,
			'title'      => $title,
			'icon'       => $icon,
			'order'      => isset( $m['order'] ) ? (int) $m['order'] : 50,
			'capability' => '' !== sanitize_key( (string) ( $m['capability'] ?? '' ) ) ? sanitize_key( (string) $m['capability'] ) : 'mfd_use',
			'screens'    => $screens,
		);
	}
	uasort( $modules, function ( $a, $b ) {
		return $a['order'] === $b['order'] ? strcasecmp( $a['title'], $b['title'] ) : $a['order'] <=> $b['order'];
	} );
	return array( 'modules' => $modules, 'problems' => $problems );
}

function mfd_get_modules( $with_problems = false, $reset = false ) {
	static $cache = null;
	if ( null === $cache || $reset ) {
		$cache = mfd_normalize_modules( apply_filters( 'mfd_modules', array() ) );
	}
	return $with_problems ? $cache : $cache['modules'];
}

/** Карти за таблото: title, value, note, url, module, capability. */
function mfd_get_cards() {
	$cards = array();
	foreach ( (array) apply_filters( 'mfd_dashboard_cards', array() ) as $c ) {
		if ( ! is_array( $c ) || empty( $c['title'] ) ) {
			continue;
		}
		$cards[] = array(
			'title'      => wp_strip_all_tags( (string) $c['title'] ),
			'value'      => wp_strip_all_tags( (string) ( $c['value'] ?? '' ) ),
			'note'       => wp_strip_all_tags( (string) ( $c['note'] ?? '' ) ),
			'url'        => (string) ( $c['url'] ?? '' ),
			'module'     => sanitize_key( (string) ( $c['module'] ?? '' ) ),
			'capability' => '' !== ( $c['capability'] ?? '' ) ? sanitize_key( (string) $c['capability'] ) : 'mfd_use',
		);
	}
	return $cards;
}
