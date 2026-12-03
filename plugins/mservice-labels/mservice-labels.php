<?php
/**
 * Plugin Name: Mservice Labels
 * Description: Етикети за Mservice Frontdesk: шаблони (размер, QR или баркод, полета) и общ прозорец за печат. Другите модули добавят бутон „Етикет“ през ml_button().
 * Version: 0.1.0
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: Mservice
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ML_VERSION', '0.1.0' );
define( 'ML_DIR', plugin_dir_path( __FILE__ ) );
define( 'ML_URI', plugin_dir_url( __FILE__ ) );

add_filter( 'mfd_modules', 'ml_register_module' );
add_action( 'wp_enqueue_scripts', 'ml_enqueue' );
add_action( 'wp_footer', 'ml_footer_data' );
add_action( 'admin_post_ml_save', 'ml_handle_save' );
add_action( 'admin_post_ml_delete', 'ml_handle_delete' );

function ml_url( $screen = 'templates', array $args = array() ) {
	$base = function_exists( 'mfd_url' ) ? mfd_url( 'labels', $screen ) : home_url( '/app/labels/' . $screen . '/' );
	return $args ? add_query_arg( $args, $base ) : $base;
}

function ml_default_templates() {
	return array(
		array( 'id' => 'std-qr', 'name' => 'QR, текст вляво', 'w' => 50, 'h' => 30, 'code' => 'qr', 'layout' => 'row', 'sub' => 1, 'text' => 1, 'title_mm' => 3.6 ),
		array( 'id' => 'std-bar', 'name' => 'Баркод отдолу', 'w' => 50, 'h' => 30, 'code' => 'bar', 'layout' => 'col', 'sub' => 1, 'text' => 1, 'title_mm' => 3.6 ),
	);
}

function ml_clean_template( array $t ) {
	$id = isset( $t['id'] ) ? preg_replace( '/[^a-z0-9\-]/', '', strtolower( (string) $t['id'] ) ) : '';
	return array(
		'id'       => '' !== $id ? substr( $id, 0, 20 ) : 't' . substr( md5( uniqid( '', true ) ), 0, 6 ),
		'name'     => mb_substr( trim( wp_strip_all_tags( isset( $t['name'] ) ? (string) $t['name'] : '' ) ), 0, 60 ),
		'w'        => min( 110, max( 20, (float) ( isset( $t['w'] ) ? $t['w'] : 50 ) ) ),
		'h'        => min( 200, max( 15, (float) ( isset( $t['h'] ) ? $t['h'] : 30 ) ) ),
		'code'     => isset( $t['code'] ) && in_array( $t['code'], array( 'qr', 'bar', 'none' ), true ) ? $t['code'] : 'qr',
		'layout'   => isset( $t['layout'] ) && 'col' === $t['layout'] ? 'col' : 'row',
		'sub'      => empty( $t['sub'] ) ? 0 : 1,
		'text'     => empty( $t['text'] ) ? 0 : 1,
		'title_mm' => min( 6, max( 2.5, (float) ( isset( $t['title_mm'] ) ? $t['title_mm'] : 3.6 ) ) ),
	);
}

function ml_templates() {
	$saved = get_option( 'ml_templates', null );
	if ( ! is_array( $saved ) || ! $saved ) {
		return ml_default_templates();
	}
	$out = array();
	foreach ( $saved as $t ) {
		if ( is_array( $t ) ) {
			$c = ml_clean_template( $t );
			if ( '' !== $c['name'] ) {
				$out[] = $c;
			}
		}
	}
	return $out ? $out : ml_default_templates();
}

/**
 * Бутон „Етикет“ за други модули. $d: title, sub, text, code. Връща '' ако потребителят няма право.
 */
function ml_button( array $d, $label = 'Етикет' ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		return '';
	}
	$clean = array();
	foreach ( array( 'title', 'sub', 'text', 'code' ) as $k ) {
		$clean[ $k ] = isset( $d[ $k ] ) ? mb_substr( (string) $d[ $k ], 0, 300 ) : '';
	}
	return '<a href="#" class="ml-open" data-ml="' . esc_attr( wp_json_encode( $clean ) ) . '">' . esc_html( $label ) . '</a>';
}

function ml_register_module( $modules ) {
	$modules[] = array(
		'slug'    => 'labels',
		'title'   => 'Етикети',
		'icon'    => '▦',
		'order'   => 60,
		'screens' => array(
			array( 'slug' => 'templates', 'title' => 'Шаблони', 'callback' => 'ml_screen_templates', 'capability' => 'manage_options' ),
		),
	);
	return $modules;
}

function ml_in_app() {
	return (bool) get_query_var( 'mfd_module' ) && current_user_can( 'manage_options' );
}

function ml_enqueue() {
	if ( ! ml_in_app() ) {
		return;
	}
	wp_enqueue_style( 'ml-app', ML_URI . 'assets/labels.css', array(), ML_VERSION );
	wp_enqueue_script( 'mm-qr', ML_URI . 'assets/qr.js', array(), ML_VERSION, true );
	wp_enqueue_script( 'ml-app', ML_URI . 'assets/labels.js', array( 'mm-qr' ), ML_VERSION, true );
}

function ml_footer_data() {
	if ( ! ml_in_app() ) {
		return;
	}
	echo '<script type="application/json" id="ml-templates">' . wp_json_encode( ml_templates(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '</script>';
}

function ml_screen_templates() {
	if ( 'saved' === ( isset( $_GET['ml_ok'] ) ? sanitize_key( wp_unslash( $_GET['ml_ok'] ) ) : '' ) ) {
		echo '<div class="mfd-alert mm-ok" role="status">Записано.</div>';
	}
	if ( 'last' === ( isset( $_GET['ml_err'] ) ? sanitize_key( wp_unslash( $_GET['ml_err'] ) ) : '' ) ) {
		echo '<div class="mfd-alert mfd-alert-err" role="status">Трябва да остане поне един шаблон.</div>';
	}
	if ( 'bad' === ( isset( $_GET['ml_err'] ) ? sanitize_key( wp_unslash( $_GET['ml_err'] ) ) : '' ) ) {
		echo '<div class="mfd-alert mfd-alert-err" role="status">Попълнете име на шаблона.</div>';
	}
	echo '<p class="mm-hint">Шаблонът определя размера на етикета, вида на кода (QR или баркод), подредбата и кои редове се печатат. Модулите подават данните: заглавие, подзаглавие, текст и код. Размерът в прозореца за печат на браузъра трябва да съвпада с етикета.</p>';
	echo '<h2 class="mm-h2">Нов шаблон</h2>';
	ml_template_form( null );
	echo '<h2 class="mm-h2">Шаблони</h2>';
	$sample = array( 'title' => 'Химикалка - BLOP-013', 'sub' => 'БЯЛ', 'text' => 'MP-BLOP-013-БЯЛ', 'code' => 'MM000123' );
	foreach ( ml_templates() as $t ) {
		echo '<details class="mfd-details"><summary>' . esc_html( $t['name'] ) . ' <span class="mfd-badge">' . esc_html( $t['w'] . '×' . $t['h'] . ' мм' ) . '</span></summary>';
		ml_template_form( $t );
		echo '<p>' . ml_button( $sample, 'Тестов етикет' ) . '</p></details>';
	}
}

function ml_template_form( $t ) {
	$t = $t ? $t : array( 'id' => '', 'name' => '', 'w' => 50, 'h' => 30, 'code' => 'qr', 'layout' => 'row', 'sub' => 1, 'text' => 1, 'title_mm' => 3.6 );
	echo '<form method="post" class="mm-form" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ml_save">';
	wp_nonce_field( 'ml_save' );
	echo '<input type="hidden" name="id" value="' . esc_attr( $t['id'] ) . '"><div class="mm-grid">';
	echo '<label>Име<input class="mfd-field" name="name" required maxlength="60" value="' . esc_attr( $t['name'] ) . '"></label>';
	echo '<label>Ширина (мм)<input class="mfd-field" name="w" type="number" min="20" max="110" step="1" value="' . esc_attr( $t['w'] ) . '"></label>';
	echo '<label>Височина (мм)<input class="mfd-field" name="h" type="number" min="15" max="200" step="1" value="' . esc_attr( $t['h'] ) . '"></label>';
	echo '<label>Код<select class="mfd-field" name="code">';
	foreach ( array( 'qr' => 'QR код', 'bar' => 'Баркод (Code128)', 'none' => 'Без код' ) as $k => $l ) {
		echo '<option value="' . esc_attr( $k ) . '"' . selected( $t['code'], $k, false ) . '>' . esc_html( $l ) . '</option>';
	}
	echo '</select></label><label>Подредба<select class="mfd-field" name="layout"><option value="row"' . selected( $t['layout'], 'row', false ) . '>Текст вляво, код вдясно</option><option value="col"' . selected( $t['layout'], 'col', false ) . '>Текст горе, код долу</option></select></label>';
	echo '<label>Размер на заглавието (мм)<input class="mfd-field" name="title_mm" type="number" min="2.5" max="6" step="0.1" value="' . esc_attr( $t['title_mm'] ) . '"></label>';
	echo '<label class="mm-check"><input type="checkbox" name="sub" value="1"' . checked( 1, $t['sub'], false ) . '> Подзаглавие (вариант)</label>';
	echo '<label class="mm-check"><input type="checkbox" name="text" value="1"' . checked( 1, $t['text'], false ) . '> Текст (SKU, път)</label>';
	echo '</div><button class="mfd-btn" type="submit">Запази</button></form>';
	if ( $t['id'] ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ml_delete">';
		wp_nonce_field( 'ml_delete' );
		echo '<input type="hidden" name="id" value="' . esc_attr( $t['id'] ) . '"><button class="mfd-btn mm-danger" type="submit">Изтрий шаблона</button></form>';
	}
}

function ml_guard( $action ) {
	if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Нямате право.', '', array( 'response' => 403 ) );
	}
	check_admin_referer( $action );
}

function ml_handle_save() {
	ml_guard( 'ml_save' );
	$in  = array();
	foreach ( array( 'id', 'name', 'w', 'h', 'code', 'layout', 'sub', 'text', 'title_mm' ) as $k ) {
		$in[ $k ] = isset( $_POST[ $k ] ) && is_scalar( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) : '';
	}
	$c = ml_clean_template( $in );
	if ( '' === $c['name'] ) {
		wp_safe_redirect( ml_url( 'templates', array( 'ml_err' => 'bad' ) ) );
		exit;
	}
	$all   = ml_templates();
	$found = false;
	foreach ( $all as $i => $t ) {
		if ( '' !== $in['id'] && $t['id'] === $c['id'] ) {
			$all[ $i ] = $c;
			$found     = true;
		}
	}
	if ( ! $found ) {
		$all[] = $c;
	}
	update_option( 'ml_templates', array_values( $all ), false );
	wp_safe_redirect( ml_url( 'templates', array( 'ml_ok' => 'saved' ) ) );
	exit;
}

function ml_handle_delete() {
	ml_guard( 'ml_delete' );
	$id  = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
	$all = array();
	foreach ( ml_templates() as $t ) {
		if ( $t['id'] !== $id ) {
			$all[] = $t;
		}
	}
	if ( ! $all ) {
		wp_safe_redirect( ml_url( 'templates', array( 'ml_err' => 'last' ) ) );
		exit;
	}
	update_option( 'ml_templates', $all, false );
	wp_safe_redirect( ml_url( 'templates', array( 'ml_ok' => 'saved' ) ) );
	exit;
}
