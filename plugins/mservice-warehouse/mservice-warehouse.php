<?php
/**
 * Plugin Name: Mservice Warehouse
 * Description: Организация на склада за Mservice Frontdesk: локации (място, стелаж, рафт, кутия) със снимки, какво има във всяка, търсене „къде е“ и QR етикети на локациите. Не води количества по локации: общото количество на материалите е в модул Материали.
 * Version: 0.6.0
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: Mservice
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WH_VERSION', '0.6.0' );
define( 'WH_DB_VERSION', '1' );
define( 'WH_DIR', plugin_dir_path( __FILE__ ) );
define( 'WH_URI', plugin_dir_url( __FILE__ ) );

require_once WH_DIR . 'inc/core.php';
require_once WH_DIR . 'inc/handlers.php';
require_once WH_DIR . 'inc/screens.php';

register_activation_hook( __FILE__, 'wh_install' );
add_action( 'plugins_loaded', 'wh_maybe_upgrade' );
add_filter( 'mfd_modules', 'wh_register_module' );
add_filter( 'mfd_dashboard_cards', 'wh_dashboard_cards' );
add_action( 'wp_enqueue_scripts', 'wh_enqueue' );

function wh_register_module( $modules ) {
	$modules[] = array(
		'slug'    => 'warehouse',
		'title'   => 'Склад',
		'icon'    => '▥',
		'order'   => 20,
		'screens' => array(
			array( 'slug' => 'browse', 'title' => 'Локации', 'callback' => 'wh_screen_browse', 'capability' => 'manage_options' ),
			array( 'slug' => 'place', 'title' => 'Прати в склад', 'callback' => 'wh_screen_place', 'capability' => 'manage_options' ),
			array( 'slug' => 'fill', 'title' => 'Напълни кутия', 'callback' => 'wh_screen_fill', 'capability' => 'manage_options' ),
			array( 'slug' => 'search', 'title' => 'Къде е…', 'callback' => 'wh_screen_search', 'capability' => 'manage_options' ),
			array( 'slug' => 'edit', 'title' => 'Редакция на локация', 'callback' => 'wh_screen_edit', 'capability' => 'manage_options', 'menu' => false ),
			array( 'slug' => 'scan', 'title' => 'Сканирана локация', 'callback' => 'wh_screen_scan', 'capability' => 'manage_options', 'menu' => false ),
		),
	);
	return $modules;
}

function wh_dashboard_cards( $cards ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		return $cards;
	}
	$n       = count( wh_locations_all() );
	$cards[] = array(
		'title'      => 'Локации в склада',
		'value'      => (string) $n,
		'note'       => 'стелажи, рафтове, кутии',
		'url'        => wh_url( 'browse' ),
		'module'     => 'warehouse',
		'capability' => 'manage_options',
	);
	return $cards;
}

function wh_enqueue() {
	if ( 'warehouse' !== get_query_var( 'mfd_module' ) ) {
		return;
	}
	wp_enqueue_style( 'wh-app', WH_URI . 'assets/wh.css', array(), WH_VERSION );
	wp_enqueue_script( 'wh-app', WH_URI . 'assets/wh.js', array(), WH_VERSION, true );
	wp_enqueue_script( 'wh-fill', WH_URI . 'assets/wh-fill.js', array(), WH_VERSION, true );
}
