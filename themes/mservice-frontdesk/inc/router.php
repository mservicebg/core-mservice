<?php
/**
 * Адреси: /app/{модул}/{екран}
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'init', 'mfd_add_rewrites' );
function mfd_add_rewrites() {
	add_rewrite_rule( '^app/([a-z0-9_\-]+)/?([a-z0-9_\-]*)/?$', 'index.php?mfd_module=$matches[1]&mfd_screen=$matches[2]', 'top' );
}

add_filter( 'query_vars', 'mfd_query_vars' );
function mfd_query_vars( $vars ) {
	$vars[] = 'mfd_module';
	$vars[] = 'mfd_screen';
	return $vars;
}

/** Ако версията на адресите се е сменила (нова версия на темата), обновява ги веднъж. */
add_action( 'init', 'mfd_maybe_flush', 20 );
function mfd_maybe_flush() {
	if ( get_option( 'mfd_rewrite_version' ) !== MFD_VERSION ) {
		flush_rewrite_rules( false );
		update_option( 'mfd_rewrite_version', MFD_VERSION, false );
	}
}

function mfd_url( $module = '', $screen = '' ) {
	$path = 'app/' . ( '' === $module ? 'frontdesk' : $module ) . ( '' !== $screen ? '/' . $screen : '' ) . '/';
	return '' === $module && '' === $screen ? home_url( '/' ) : home_url( '/' . $path );
}

/**
 * Решава какво да се покаже.
 *
 * @param callable $can function(string $cap): bool
 * @return array{view:string,module?:array,screen?:array}
 */
function mfd_resolve_route( $module, $screen, array $modules, $can, $request = '' ) {
	if ( '' === $module ) {
		return '' !== trim( (string) $request, '/' ) ? array( 'view' => 'notfound' ) : array( 'view' => 'dashboard' );
	}
	if ( 'frontdesk' === $module ) {
		return 'modules' === $screen ? array( 'view' => 'modules' ) : array( 'view' => 'notfound' );
	}
	if ( ! isset( $modules[ $module ] ) ) {
		return array( 'view' => 'notfound' );
	}
	$m = $modules[ $module ];
	if ( ! $can( $m['capability'] ) ) {
		return array( 'view' => 'forbidden' );
	}
	if ( '' === $screen ) {
		$screen = (string) key( $m['screens'] );
	}
	if ( ! isset( $m['screens'][ $screen ] ) ) {
		return array( 'view' => 'notfound' );
	}
	$s = $m['screens'][ $screen ];
	if ( '' !== $s['capability'] && ! $can( $s['capability'] ) ) {
		return array( 'view' => 'forbidden' );
	}
	return array( 'view' => 'screen', 'module' => $m, 'screen' => $s );
}
