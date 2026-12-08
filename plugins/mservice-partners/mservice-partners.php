<?php
/**
 * Plugin Name: Mservice Partners
 * Description: Партньорска програма за Mservice Frontdesk: партньорите влизат с акаунт, виждат готовите продукти с крайна и партньорска цена (с отстъпка) и подават заявки; ти ги одобряваш и стават продажби. Нужни: Продукция, Продажби (за одобряване).
 * Version: 0.3.1
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: Mservice
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PT_VERSION', '0.3.1' );
define( 'PT_DB_VERSION', '3' );
define( 'PT_DIR', plugin_dir_path( __FILE__ ) );
define( 'PT_URI', plugin_dir_url( __FILE__ ) );

require_once PT_DIR . 'inc/core.php';
require_once PT_DIR . 'inc/handlers.php';
require_once PT_DIR . 'inc/screens.php';

register_activation_hook( __FILE__, 'pt_install' );
add_action( 'plugins_loaded', 'pt_maybe_upgrade' );
add_filter( 'mfd_modules', 'pt_register_modules' );
add_filter( 'mfd_dashboard_cards', 'pt_cards' );
add_action( 'wp_enqueue_scripts', 'pt_enqueue' );

function pt_register_modules( $modules ) {
	$modules[] = array(
		'slug'       => 'partners',
		'title'      => 'Партньори',
		'icon'       => '🤝',
		'order'      => 37,
		'capability' => 'manage_options',
		'screens'    => array(
			array( 'slug' => 'orders', 'title' => 'Заявки', 'callback' => 'pt_screen_orders', 'capability' => 'manage_options' ),
			array( 'slug' => 'list', 'title' => 'Партньори', 'callback' => 'pt_screen_list', 'capability' => 'manage_options' ),
			array( 'slug' => 'products', 'title' => 'Каталог за партньори', 'callback' => 'pt_screen_products', 'capability' => 'manage_options' ),
			array( 'slug' => 'edit', 'title' => 'Партньор', 'callback' => 'pt_screen_edit', 'capability' => 'manage_options', 'menu' => false ),
			array( 'slug' => 'order', 'title' => 'Заявка', 'callback' => 'pt_screen_order', 'capability' => 'manage_options', 'menu' => false ),
		),
	);
	// Страната на партньора: само това виждат (право mfd_partner, без mfd_use).
	$modules[] = array(
		'slug'       => 'partner',
		'title'      => 'Каталог',
		'icon'       => '🛍',
		'order'      => 5,
		'capability' => 'mfd_partner',
		'screens'    => array(
			array( 'slug' => 'catalog', 'title' => 'Продукти и цени', 'callback' => 'pt_screen_catalog', 'capability' => 'mfd_partner' ),
			array( 'slug' => 'my', 'title' => 'Моите заявки', 'callback' => 'pt_screen_my', 'capability' => 'mfd_partner' ),
			array( 'slug' => 'my-order', 'title' => 'Заявка', 'callback' => 'pt_screen_my_order', 'capability' => 'mfd_partner', 'menu' => false ),
		),
	);
	return $modules;
}

function pt_cards( $cards ) {
	$cards[] = array( 'title' => 'Продукти и цени', 'note' => 'Партньорски цени и нова заявка', 'url' => pt_partner_url( 'catalog' ), 'module' => 'partner', 'capability' => 'mfd_partner' );
	$cards[] = array( 'title' => 'Моите заявки', 'value' => '', 'note' => 'Статус на поръчките', 'url' => pt_partner_url( 'my' ), 'module' => 'partner', 'capability' => 'mfd_partner' );
	if ( function_exists( 'pt_new_orders_count' ) && current_user_can( 'manage_options' ) ) {
		$n = pt_new_orders_count();
		if ( $n > 0 ) {
			$cards[] = array( 'title' => 'Партньорски заявки', 'value' => (string) $n, 'note' => 'чакат одобрение', 'url' => pt_url( 'orders' ), 'module' => 'partners', 'capability' => 'manage_options' );
		}
	}
	return $cards;
}

function pt_enqueue() {
	$m = get_query_var( 'mfd_module' );
	if ( 'partners' !== $m && 'partner' !== $m ) {
		return;
	}
	wp_enqueue_style( 'pt-app', PT_URI . 'assets/pt.css', array(), PT_VERSION );
	wp_enqueue_script( 'pt-app', PT_URI . 'assets/pt.js', array(), PT_VERSION, true );
}
