<?php
/**
 * Приложение за телефон (PWA): манифест и service worker.
 * Адресите /mfd-manifest.json и /mfd-sw.js се връщат и без вход: в тях няма данни, а браузърът ги иска без бисквитки.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'init', 'mfd_pwa_serve', 1 );

/** @return string 'manifest' | 'sw' | '' */
function mfd_pwa_route( $request_uri, $base_path ) {
	$path = (string) wp_parse_url( (string) $request_uri, PHP_URL_PATH );
	$base = '/' . trim( (string) $base_path, '/' );
	$base = '/' === $base ? '' : $base;
	if ( $path === $base . '/mfd-manifest.json' ) {
		return 'manifest';
	}
	if ( $path === $base . '/mfd-sw.js' ) {
		return 'sw';
	}
	return '';
}

function mfd_pwa_manifest( $home, $theme_uri ) {
	$home = trailingslashit( $home );
	$icon = function ( $file, $size, $purpose ) use ( $theme_uri ) {
		return array( 'src' => $theme_uri . '/assets/' . $file, 'sizes' => $size . 'x' . $size, 'type' => 'image/png', 'purpose' => $purpose );
	};
	return array(
		'id'               => $home,
		'name'             => 'Mservice Frontdesk',
		'short_name'       => 'Mservice',
		'description'      => 'Работна среда на Mservice',
		'lang'             => 'bg',
		'start_url'        => $home,
		'scope'            => $home,
		'display'          => 'standalone',
		'background_color' => '#12141a',
		'theme_color'      => '#12141a',
		'icons'            => array(
			$icon( 'icon-192.png', 192, 'any' ),
			$icon( 'icon-512.png', 512, 'any' ),
			$icon( 'icon-maskable-512.png', 512, 'maskable' ),
		),
	);
}

/** Service worker без кеш на данни: нищо лично не се пази на телефона. Само съобщение, когато няма връзка. */
function mfd_pwa_sw_js() {
	$offline = '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Няма връзка</title><body style="font:16px system-ui;background:#12141a;color:#e8eaee;display:grid;place-items:center;min-height:100vh;margin:0;text-align:center;padding:24px"><div><h1 style="font-size:20px">Няма връзка с интернет</h1><p>Приложението работи само онлайн. Опитай пак, когато имаш връзка.</p></div>';
	return "self.addEventListener('install',function(){self.skipWaiting();});\n" .
		"self.addEventListener('activate',function(e){e.waitUntil(self.clients.claim());});\n" .
		'var OFFLINE=' . wp_json_encode( $offline, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . ";\n" .
		"self.addEventListener('fetch',function(e){if(e.request.mode==='navigate'){e.respondWith(fetch(e.request).catch(function(){return new Response(OFFLINE,{status:503,headers:{'Content-Type':'text/html; charset=utf-8'}});}));}});\n";
}

function mfd_pwa_serve() {
	$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
	$r   = mfd_pwa_route( $uri, (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
	if ( '' === $r ) {
		return;
	}
	nocache_headers();
	header( 'X-Robots-Tag: noindex' );
	if ( 'manifest' === $r ) {
		header( 'Content-Type: application/manifest+json; charset=utf-8' );
		echo wp_json_encode( mfd_pwa_manifest( home_url( '/' ), get_template_directory_uri() ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}
	header( 'Content-Type: application/javascript; charset=utf-8' );
	header( 'Service-Worker-Allowed: ' . ( wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ?: '/' ) );
	echo mfd_pwa_sw_js(); // phpcs:ignore WordPress.Security.EscapeOutput
	exit;
}

/** Етикети в <head>. */
function mfd_pwa_head() {
	echo '<link rel="manifest" href="' . esc_url( home_url( '/mfd-manifest.json' ) ) . '">' . "\n";
	echo '<meta name="theme-color" content="#f5f6f8" media="(prefers-color-scheme: light)">' . "\n";
	echo '<meta name="theme-color" content="#12141a" media="(prefers-color-scheme: dark)">' . "\n";
	echo '<meta name="mobile-web-app-capable" content="yes">' . "\n";
	echo '<meta name="apple-mobile-web-app-capable" content="yes">' . "\n";
	echo '<link rel="icon" type="image/png" sizes="192x192" href="' . esc_url( get_template_directory_uri() . '/assets/icon-192.png' ) . '">' . "\n";
	echo '<link rel="apple-touch-icon" href="' . esc_url( get_template_directory_uri() . '/assets/icon-180.png' ) . '">' . "\n";
}
