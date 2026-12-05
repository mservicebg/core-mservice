<?php
/**
 * Plugin Name: Mservice Production
 * Description: Продукция за Mservice Frontdesk: персонализации (лазерно гравиране, печат, опаковка) и готови продукти. Продуктът = материал от склада + персонализации + надценка + крайна цена. Смята себестойност от цените в Материали. Не изписва стока от склада.
 * Version: 0.6.1
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: Mservice
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PR_VERSION', '0.6.1' );
define( 'PR_DB_VERSION', '3' );
define( 'PR_DIR', plugin_dir_path( __FILE__ ) );
define( 'PR_URI', plugin_dir_url( __FILE__ ) );

require_once PR_DIR . 'inc/core.php';
require_once PR_DIR . 'inc/handlers.php';
require_once PR_DIR . 'inc/screens.php';
require_once PR_DIR . 'inc/ai-images.php';

register_activation_hook( __FILE__, 'pr_install' );
add_action( 'plugins_loaded', 'pr_maybe_upgrade' );
add_filter( 'mfd_modules', 'pr_register_module' );
add_action( 'wp_enqueue_scripts', 'pr_enqueue' );

function pr_register_module( $modules ) {
	$modules[] = array(
		'slug'    => 'production',
		'title'   => 'Продукция',
		'icon'    => '✦',
		'order'   => 30,
		'screens' => array(
			array( 'slug' => 'products', 'title' => 'Продукти', 'callback' => 'pr_screen_products', 'capability' => 'manage_options' ),
			array( 'slug' => 'product', 'title' => 'Продукт', 'callback' => 'pr_screen_product', 'capability' => 'manage_options' ),
			array( 'slug' => 'images', 'title' => 'Снимки на продукт', 'callback' => 'pr_screen_images', 'capability' => 'manage_options', 'menu' => false ),
			array( 'slug' => 'pers', 'title' => 'Персонализации', 'callback' => 'pr_screen_pers_list', 'capability' => 'manage_options' ),
			array( 'slug' => 'persedit', 'title' => 'Персонализация', 'callback' => 'pr_screen_pers', 'capability' => 'manage_options' ),
		),
	);
	return $modules;
}

function pr_enqueue() {
	if ( 'production' !== get_query_var( 'mfd_module' ) ) {
		return;
	}
	wp_enqueue_style( 'pr-app', PR_URI . 'assets/pr.css', array(), PR_VERSION );
	wp_enqueue_script( 'pr-app', PR_URI . 'assets/pr.js', array(), PR_VERSION, true );
}
