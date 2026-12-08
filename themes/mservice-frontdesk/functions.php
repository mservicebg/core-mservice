<?php
/**
 * Mservice Frontdesk: защитена работна среда.
 *
 * @package Mservice_Frontdesk
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MFD_VERSION', '0.3.3' );
define( 'MFD_DIR', get_template_directory() );
define( 'MFD_URI', get_template_directory_uri() );

require_once MFD_DIR . '/inc/security.php';
require_once MFD_DIR . '/inc/modules.php';
require_once MFD_DIR . '/inc/router.php';
require_once MFD_DIR . '/inc/render.php';
require_once MFD_DIR . '/inc/pwa.php';
require_once MFD_DIR . '/inc/nav.php';

add_action( 'after_setup_theme', 'mfd_setup' );
add_action( 'after_switch_theme', 'mfd_on_activate' );
add_action( 'wp_enqueue_scripts', 'mfd_enqueue' );

function mfd_setup() {
	add_theme_support( 'title-tag' );
	add_theme_support( 'html5', array( 'style', 'script' ) );

	// По-чист <head>: нищо от това не трябва на затворена работна среда.
	remove_action( 'wp_head', 'wp_generator' );
	remove_action( 'wp_head', 'rsd_link' );
	remove_action( 'wp_head', 'wlwmanifest_link' );
	remove_action( 'wp_head', 'wp_shortlink_wp_head' );
	remove_action( 'wp_head', 'feed_links', 2 );
	remove_action( 'wp_head', 'feed_links_extra', 3 );
	remove_action( 'wp_head', 'rest_output_link_wp_head' );
	remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
	remove_action( 'wp_print_styles', 'print_emoji_styles' );
}

/** При активиране на темата: права, роля, затворен сайт, адреси. */
function mfd_on_activate() {
	$admin = get_role( 'administrator' );
	if ( $admin ) {
		$admin->add_cap( 'mfd_use' );
	}
	if ( ! get_role( 'mfd_staff' ) ) {
		add_role( 'mfd_staff', 'Служител (Frontdesk)', array( 'read' => true, 'mfd_use' => true ) );
	}
	update_option( 'blog_public', '0' );
	mfd_add_rewrites();
	flush_rewrite_rules( false );
	update_option( 'mfd_rewrite_version', MFD_VERSION, false );
}

function mfd_enqueue() {
	wp_enqueue_style( 'mfd-app', MFD_URI . '/assets/app.css', array(), MFD_VERSION );
	wp_enqueue_script( 'mfd-app', MFD_URI . '/assets/app.js', array(), MFD_VERSION, true );
	wp_add_inline_script( 'mfd-app', 'window.MFD_PWA=' . wp_json_encode( array( 'sw' => home_url( '/mfd-sw.js' ), 'scope' => home_url( '/' ) ) ) . ';', 'before' );
}
