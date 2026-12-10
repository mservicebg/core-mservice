<?php
/**
 * Plugin Name: Mservice Sales
 * Description: Продажби за Mservice Frontdesk: продажба на готов продукт изписва вложените материали от склада, записва прихода във Финанси и показва печалбата. Нужни: Материали, Продукция, Финанси.
 * Version: 0.3.0
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: Mservice
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SA_VERSION', '0.3.0' );
define( 'SA_DB_VERSION', '1' );
define( 'SA_DIR', plugin_dir_path( __FILE__ ) );
define( 'SA_URI', plugin_dir_url( __FILE__ ) );

require_once SA_DIR . 'inc/core.php';
require_once SA_DIR . 'inc/handlers.php';
require_once SA_DIR . 'inc/screens.php';

register_activation_hook( __FILE__, 'sa_install' );
add_action( 'plugins_loaded', 'sa_maybe_upgrade' );
add_filter( 'mfd_modules', 'sa_register_module' );
add_action( 'wp_enqueue_scripts', 'sa_enqueue' );

function sa_register_module( $modules ) {
	$modules[] = array(
		'slug'    => 'sales',
		'title'   => 'Продажби',
		'icon'    => '€',
		'order'   => 35,
		'screens' => array(
			array( 'slug' => 'list', 'title' => 'Продажби', 'callback' => 'sa_screen_list', 'capability' => 'manage_options' ),
			array( 'slug' => 'sell', 'title' => 'Нова продажба', 'callback' => 'sa_screen_sell', 'capability' => 'manage_options' ),
			array( 'slug' => 'sellmat', 'title' => 'Продай материал', 'callback' => 'sa_screen_sellmat', 'capability' => 'manage_options' ),
			array( 'slug' => 'sale', 'title' => 'Продажба', 'callback' => 'sa_screen_sale', 'capability' => 'manage_options', 'menu' => false ),
		),
	);
	return $modules;
}

function sa_enqueue() {
	if ( 'sales' !== get_query_var( 'mfd_module' ) ) {
		return;
	}
	wp_enqueue_style( 'sa-app', SA_URI . 'assets/sa.css', array(), SA_VERSION );
}
