<?php
/**
 * Plugin Name: Mservice Stores
 * Description: Връзка на хъба с WooCommerce магазините (Euforia, Brandero): входящи поръчки чрез webhook и бутон „Направи продажби“. Нужни: Продажби, Продукция, Материали, Финанси.
 * Version: 0.1.4
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: Mservice
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ST_VERSION', '0.1.4' );
define( 'ST_DB_VERSION', '2' );
define( 'ST_DIR', plugin_dir_path( __FILE__ ) );
define( 'ST_URI', plugin_dir_url( __FILE__ ) );

require_once ST_DIR . 'inc/core.php';
require_once ST_DIR . 'inc/handlers.php';
require_once ST_DIR . 'inc/screens.php';

register_activation_hook( __FILE__, 'st_install' );
add_action( 'plugins_loaded', 'st_maybe_upgrade' );
add_filter( 'mfd_modules', 'st_register_module' );
add_action( 'wp_enqueue_scripts', 'st_enqueue' );
add_action( 'rest_api_init', 'st_register_rest' );

function st_register_module( $modules ) {
	$modules[] = array(
		'slug'    => 'stores',
		'title'   => 'Магазини',
		'icon'    => '🛒',
		'order'   => 36,
		'screens' => array(
			array( 'slug' => 'inbox', 'title' => 'Входящи поръчки', 'callback' => 'st_screen_inbox', 'capability' => 'manage_options' ),
			array( 'slug' => 'stores', 'title' => 'Магазини', 'callback' => 'st_screen_stores', 'capability' => 'manage_options' ),
			array( 'slug' => 'order', 'title' => 'Поръчка', 'callback' => 'st_screen_order', 'capability' => 'manage_options', 'menu' => false ),
		),
	);
	return $modules;
}

function st_enqueue() {
	if ( 'stores' !== get_query_var( 'mfd_module' ) ) {
		return;
	}
	wp_enqueue_style( 'st-app', ST_URI . 'assets/st.css', array(), ST_VERSION );
}
