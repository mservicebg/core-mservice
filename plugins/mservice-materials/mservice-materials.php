<?php
/**
 * Plugin Name: Mservice Materials
 * Description: Материали и склад за Mservice Frontdesk: категории, доставчици, варианти, SKU, движения, инвентаризация.
 * Version: 0.12.0
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: Mservice
 * Text Domain: mservice-materials
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MM_VERSION', '0.12.0' );
define( 'MM_DB_VERSION', '7' );
define( 'MM_DIR', plugin_dir_path( __FILE__ ) );
define( 'MM_URI', plugin_dir_url( __FILE__ ) );

require_once MM_DIR . 'inc/calc.php';
require_once MM_DIR . 'inc/db.php';
require_once MM_DIR . 'inc/handlers.php';
require_once MM_DIR . 'inc/screens.php';
require_once MM_DIR . 'inc/import-maxpen.php';
require_once MM_DIR . 'inc/pdf-text.php';
require_once MM_DIR . 'inc/import-promostars.php';
require_once MM_DIR . 'inc/import-hans.php';
require_once MM_DIR . 'inc/import-kashon.php';
require_once MM_DIR . 'inc/import-jumbo.php';
require_once MM_DIR . 'inc/import-js.php';
require_once MM_DIR . 'inc/import.php';
require_once MM_DIR . 'inc/receive.php';
require_once MM_DIR . 'inc/finance-link.php';
require_once MM_DIR . 'inc/scrap.php';
require_once MM_DIR . 'inc/scancount.php';

register_activation_hook( __FILE__, 'mm_install' );
add_action( 'plugins_loaded', 'mm_maybe_upgrade' );
add_filter( 'mfd_modules', 'mm_register_module' );
add_filter( 'mfd_dashboard_cards', 'mm_dashboard_cards' );
add_action( 'wp_enqueue_scripts', 'mm_enqueue' );

function mm_register_module( $modules ) {
	$modules[] = array(
		'slug'    => 'materials',
		'title'   => 'Материали',
		'icon'    => '▤',
		'order'   => 10,
		'screens' => array(
			array( 'slug' => 'list', 'title' => 'Списък', 'callback' => 'mm_screen_list' ),
			array( 'slug' => 'clothing', 'title' => 'Облекло', 'callback' => 'mm_screen_clothing' ),
			array( 'slug' => 'services', 'title' => 'Печат и услуги', 'callback' => 'mm_screen_services' ),
			array( 'slug' => 'receive', 'title' => 'Приемане със сканиране', 'callback' => 'mm_screen_receive', 'capability' => 'manage_options' ),
			array( 'slug' => 'import', 'title' => 'Импорт на доставка', 'callback' => 'mm_screen_import', 'capability' => 'manage_options' ),
			array( 'slug' => 'move', 'title' => 'Движение', 'callback' => 'mm_screen_move', 'capability' => 'manage_options' ),
			array( 'slug' => 'history', 'title' => 'История', 'callback' => 'mm_screen_history' ),
			array( 'slug' => 'print', 'title' => 'Печатен материал', 'callback' => 'mm_screen_print', 'capability' => 'manage_options' ),
			array( 'slug' => 'edit', 'title' => 'Материал', 'callback' => 'mm_screen_edit', 'capability' => 'manage_options' ),
			array( 'slug' => 'scrap', 'title' => 'Бракувай', 'callback' => 'mm_screen_scrap', 'capability' => 'manage_options' ),
			array( 'slug' => 'scancount', 'title' => 'Инвентаризация със сканиране', 'callback' => 'mm_screen_scancount', 'capability' => 'manage_options' ),
			array( 'slug' => 'count', 'title' => 'Инвентаризация', 'callback' => 'mm_screen_count', 'capability' => 'manage_options' ),
			array( 'slug' => 'value', 'title' => 'Стойност на склада', 'callback' => 'mm_screen_value', 'capability' => 'manage_options' ),
			array( 'slug' => 'suppliers', 'title' => 'Доставчици', 'callback' => 'mm_screen_suppliers', 'capability' => 'manage_options' ),
			array( 'slug' => 'categories', 'title' => 'Категории', 'callback' => 'mm_screen_categories', 'capability' => 'manage_options' ),
		),
	);
	return $modules;
}

function mm_dashboard_cards( $cards ) {
	if ( ! function_exists( 'mm_count_low' ) ) {
		return $cards;
	}
	$low     = mm_count_low();
	$cards[] = array(
		'title'  => 'Под минимума',
		'value'  => (string) $low,
		'note'   => $low ? 'варианта са под минимума' : 'всичко е над минимума',
		'url'    => mm_url( 'list', array( 'low' => 1 ) ),
		'module' => 'materials',
	);
	if ( current_user_can( 'manage_options' ) ) {
		$v       = mm_stock_value();
		$cards[] = array(
			'title'      => 'Пари в материали',
			'value'      => mm_money( $v['total'] ),
			'note'       => $v['missing'] ? $v['missing'] . ' варианта са без цена' : 'по средна цена с ДДС',
			'url'        => mm_url( 'value' ),
			'module'     => 'materials',
			'capability' => 'manage_options',
		);
	}
	return $cards;
}

function mm_enqueue() {
	if ( 'materials' !== get_query_var( 'mfd_module' ) ) {
		return;
	}
	wp_enqueue_style( 'mm-app', MM_URI . 'assets/mm.css', array(), MM_VERSION );
	if ( file_exists( MM_DIR . 'assets/jsQR.min.js' ) ) {
		wp_enqueue_script( 'mm-jsqr', MM_URI . 'assets/jsQR.min.js', array(), MM_VERSION, true );
	}
	wp_enqueue_script( 'mm-app', MM_URI . 'assets/mm.js', array(), MM_VERSION, true );
	wp_enqueue_script( 'mm-scan', MM_URI . 'assets/mm-scan.js', array( 'mm-app' ), MM_VERSION, true );
}
