<?php
/**
 * Plugin Name: Mservice Labels
 * Description: Етикети за Mservice Frontdesk: шаблони (размер, QR или баркод, полета) и общ прозорец за печат. Другите модули добавят бутон „Етикет“ през ml_button().
 * Version: 0.3.0
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: Mservice
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ML_VERSION', '0.3.0' );
define( 'ML_DIR', plugin_dir_path( __FILE__ ) );
define( 'ML_URI', plugin_dir_url( __FILE__ ) );

add_filter( 'mfd_modules', 'ml_register_module' );
add_action( 'wp_enqueue_scripts', 'ml_enqueue' );
add_action( 'wp_footer', 'ml_footer_data' );
add_action( 'admin_post_ml_save', 'ml_handle_save' );
add_action( 'admin_post_ml_delete', 'ml_handle_delete' );
add_action( 'admin_post_ml_save_printer', 'ml_handle_save_printer' );
add_action( 'admin_post_ml_add_preset', 'ml_handle_add_preset' );
add_action( 'admin_post_ml_qz_cert', 'ml_handle_qz_cert' );
add_action( 'admin_post_ml_qz_sign', 'ml_handle_qz_sign' );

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
	if ( is_array( $saved ) && ! get_option( 'ml_mig_021', false ) ) {
		// 0.2.1: готовите шаблони 40×30 вече не печатат SKU (може да се върне от шаблона).
		foreach ( $saved as $i => $t ) {
			if ( is_array( $t ) && isset( $t['id'] ) && 'q4030' === $t['id'] ) {
				$saved[ $i ]['text'] = 0;
			}
		}
		update_option( 'ml_templates', $saved, false );
		update_option( 'ml_mig_021', 1, false );
	}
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

/** Отметка до ред за серия етикети (същите данни като ml_button). */
function ml_pick( array $d, $group ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		return '';
	}
	$clean = array();
	foreach ( array( 'title', 'sub', 'text', 'code' ) as $k ) {
		$clean[ $k ] = isset( $d[ $k ] ) ? mb_substr( (string) $d[ $k ], 0, 300 ) : '';
	}
	return '<input type="checkbox" class="ml-pick" data-group="' . esc_attr( sanitize_key( $group ) ) . '" data-ml="' . esc_attr( wp_json_encode( $clean ) ) . '" aria-label="Избери за печат на етикет">';
}

function ml_pick_all( $group ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		return '';
	}
	return '<input type="checkbox" class="ml-pickall" data-group="' . esc_attr( sanitize_key( $group ) ) . '" aria-label="Избери всички">';
}

function ml_batch_button( $group, $label = 'Печат на избраните етикети' ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		return '';
	}
	return '<button type="button" class="mfd-btn mm-alt ml-batch" data-group="' . esc_attr( sanitize_key( $group ) ) . '" data-label="' . esc_attr( $label ) . '">' . esc_html( $label ) . '</button>';
}

function ml_register_module( $modules ) {
	$modules[] = array(
		'slug'    => 'labels',
		'title'   => 'Етикети',
		'icon'    => '▦',
		'order'   => 60,
		'screens' => array(
			array( 'slug' => 'templates', 'title' => 'Шаблони', 'callback' => 'ml_screen_templates', 'capability' => 'manage_options' ),
			array( 'slug' => 'printer', 'title' => 'Принтер', 'callback' => 'ml_screen_printer', 'capability' => 'manage_options' ),
		),
	);
	return $modules;
}

function ml_in_app() {
	return (bool) get_query_var( 'mfd_module' ) && current_user_can( 'manage_options' );
}

function ml_printer_defaults() {
	return array( 'mode' => 'browser', 'lang' => 'epl', 'printer' => '', 'dpi' => 203, 'dark' => 8, 'speed' => 2, 'gap' => 3.0, 'invert' => 0, 'ox' => 0, 'oy' => 0, 'margin' => 3.0, 'ly' => 0, 'qmode' => 'none' );
}

function ml_clean_printer( array $in ) {
	$d = ml_printer_defaults();
	$g = function ( $k ) use ( $in, $d ) {
		return isset( $in[ $k ] ) && is_scalar( $in[ $k ] ) ? (string) $in[ $k ] : (string) $d[ $k ];
	};
	return array(
		'mode'    => 'qz' === $g( 'mode' ) ? 'qz' : 'browser',
		'lang'    => 'zpl' === $g( 'lang' ) ? 'zpl' : 'epl',
		'printer' => mb_substr( trim( wp_strip_all_tags( $g( 'printer' ) ) ), 0, 120 ),
		'dpi'     => in_array( (int) $g( 'dpi' ), array( 203, 300 ), true ) ? (int) $g( 'dpi' ) : 203,
		'dark'    => min( 15, max( 0, (int) $g( 'dark' ) ) ),
		'speed'   => min( 6, max( 1, (int) $g( 'speed' ) ) ),
		'gap'     => min( 10, max( 0, round( (float) str_replace( ',', '.', $g( 'gap' ) ), 1 ) ) ),
		'invert'  => '1' === $g( 'invert' ) ? 1 : 0,
		'ox'      => min( 100, max( -100, (int) $g( 'ox' ) ) ),
		'oy'      => min( 100, max( -100, (int) $g( 'oy' ) ) ),
		'margin'  => min( 8, max( 0.5, round( (float) str_replace( ',', '.', $g( 'margin' ) ), 1 ) ) ),
		'ly'      => min( 60, max( -60, (int) $g( 'ly' ) ) ),
		'qmode'   => in_array( $g( 'qmode' ), array( 'q', 'none', 'cont' ), true ) ? $g( 'qmode' ) : 'none',
	);
}

function ml_printer() {
	$saved = get_option( 'ml_printer', null );
	return ml_clean_printer( is_array( $saved ) ? $saved : array() );
}

function ml_qz_src() {
	if ( file_exists( ML_DIR . 'assets/qz-tray.js' ) ) {
		return ML_URI . 'assets/qz-tray.js';
	}
	return 'https://cdn.jsdelivr.net/npm/qz-tray@2.2.4/qz-tray.js';
}

function ml_enqueue() {
	if ( ! ml_in_app() ) {
		return;
	}
	$deps = array( 'mm-qr' );
	$pr   = ml_printer();
	if ( 'qz' === $pr['mode'] || ml_is_printer_screen() ) {
		wp_enqueue_script( 'qz-tray', ml_qz_src(), array(), null, true );
		$deps[] = 'qz-tray';
	}
	wp_enqueue_style( 'ml-app', ML_URI . 'assets/labels.css', array(), ML_VERSION );
	wp_enqueue_script( 'mm-qr', ML_URI . 'assets/qr.js', array(), ML_VERSION, true );
	wp_enqueue_script( 'ml-app', ML_URI . 'assets/labels.js', $deps, ML_VERSION, true );
}

function ml_is_printer_screen() {
	$sc = get_query_var( 'mfd_screen' );
	return is_string( $sc ) && 'printer' === $sc;
}

function ml_footer_data() {
	if ( ! ml_in_app() ) {
		return;
	}
	$pcfg = ml_printer();
	if ( 'qz' === $pcfg['mode'] || ml_is_printer_screen() ) {
		$keys = ml_qz_keys();
		if ( $keys ) {
			$pcfg['sign'] = array(
				'cert'  => admin_url( 'admin-post.php?action=ml_qz_cert' ),
				'url'   => admin_url( 'admin-post.php?action=ml_qz_sign' ),
				'nonce' => wp_create_nonce( 'ml_qz_sign' ),
			);
		}
	}
	echo '<script type="application/json" id="ml-printer">' . wp_json_encode( $pcfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '</script>';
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


function ml_screen_printer() {
	$ok  = isset( $_GET['ml_ok'] ) ? sanitize_key( wp_unslash( $_GET['ml_ok'] ) ) : '';
	$pr  = ml_printer();
	if ( 'saved' === $ok ) {
		echo '<div class="mfd-alert mm-ok" role="status">Записано.</div>';
	}
	if ( 'preset' === $ok ) {
		echo '<div class="mfd-alert mm-ok" role="status">Добавени са шаблони 40×30 мм.</div>';
	}
	echo '<p class="mm-hint">Директният печат праща команда към Zebra LP 2844 през безплатната програма QZ Tray, инсталирана на компютъра с принтера (Windows). Без нея печатът остава през диалога на браузъра.</p>';
	echo '<details class="mfd-details"><summary>Как се настройва (еднократно)</summary><ol class="mm-hint">';
	echo '<li>На компютъра с принтера инсталирай QZ Tray от qz.io/download и го стартирай (иконка до часовника).</li>';
	echo '<li>Принтерът трябва да е инсталиран в Windows (драйвер ZDesigner) — името му ще се покаже в списъка по-долу.</li>';
	echo '<li>Натисни „Намери принтери“. QZ Tray ще попита дали да разреши този сайт — маркирай „Remember this decision“ и „Allow“.</li>';
	echo '<li>Избери принтера, пусни „Тестов етикет“. Ако е отпечатан с обърнати цветове — включи „Обърни цветовете“. Ако излязат безсмислени символи — смени езика (EPL2 ↔ ZPL).</li>';
	echo '<li>Калибрирай принтера за етикетите веднъж (Zebra Setup Utilities → Calibrate, или задръж Feed при включване), за да знае размера и процепа.</li>';
	echo '</ol></details>';
	echo '<h2 class="mm-h2">Без постоянни съобщения от QZ Tray</h2>';
	echo '<p class="mm-hint">Заявките са подписани със сертификат на този сайт, но QZ Tray го приема за надежден само ако му го дадеш веднъж (иначе „Remember“ изключва „Allow“):</p>';
	echo '<ol class="mm-hint"><li><a href="' . esc_url( admin_url( 'admin-post.php?action=ml_qz_cert&dl=1' ) ) . '">Свали сертификата (override.crt)</a></li><li>Копирай файла в папката на QZ Tray на компютъра с принтера (Windows: <code>C:\\Program Files\\QZ Tray\\</code>), с име точно <code>override.crt</code>.</li><li>Изключи QZ Tray (иконката до часовника → Exit) и го стартирай пак.</li><li>Печатай етикет: съобщението вече е без „Untrusted“ и можеш да маркираш „Remember this decision“ и да натиснеш Allow.</li></ol>';
	echo '<form method="post" id="ml-pform" class="mm-form" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ml_save_printer">';
	wp_nonce_field( 'ml_save_printer' );
	echo '<div class="mm-grid">';
	echo '<label>Печат<select class="mfd-field" name="mode"><option value="browser"' . selected( $pr['mode'], 'browser', false ) . '>През браузъра (диалог)</option><option value="qz"' . selected( $pr['mode'], 'qz', false ) . '>Директно през QZ Tray</option></select></label>';
	echo '<label>Език на принтера<select class="mfd-field" name="lang"><option value="epl"' . selected( $pr['lang'], 'epl', false ) . '>EPL2 (LP 2844)</option><option value="zpl"' . selected( $pr['lang'], 'zpl', false ) . '>ZPL (LP 2844-Z)</option></select></label>';
	echo '<label>Име на принтера<input class="mfd-field" name="printer" id="ml-pname" maxlength="120" list="ml-plist" value="' . esc_attr( $pr['printer'] ) . '" placeholder="напр. ZDesigner LP 2844"><datalist id="ml-plist"></datalist></label>';
	echo '<label>Резолюция (dpi)<select class="mfd-field" name="dpi"><option value="203"' . selected( $pr['dpi'], 203, false ) . '>203</option><option value="300"' . selected( $pr['dpi'], 300, false ) . '>300</option></select></label>';
	echo '<label>Тъмнина (0–15)<input class="mfd-field" name="dark" type="number" min="0" max="15" value="' . esc_attr( $pr['dark'] ) . '"></label>';
	echo '<label>Скорост (1–6)<input class="mfd-field" name="speed" type="number" min="1" max="6" value="' . esc_attr( $pr['speed'] ) . '"></label>';
	echo '<label>Процеп между етикетите (мм)<input class="mfd-field" name="gap" type="number" min="0" max="10" step="0.1" value="' . esc_attr( $pr['gap'] ) . '"></label>';
	echo '<label>Отместване X (точки)<input class="mfd-field" name="ox" type="number" min="-100" max="100" value="' . esc_attr( $pr['ox'] ) . '"></label>';
	echo '<label>Отместване Y (точки)<input class="mfd-field" name="oy" type="number" min="-100" max="100" value="' . esc_attr( $pr['oy'] ) . '"></label>';
	echo '<label>Поле от ръба (мм)<input class="mfd-field" name="margin" type="number" min="0.5" max="8" step="0.5" value="' . esc_attr( $pr['margin'] ) . '"></label>';
	echo '<label>Дължина на етикета към принтера<select class="mfd-field" name="qmode"><option value="q"' . selected( $pr['qmode'], 'q', false ) . '>Размер + процеп (стандарт)</option><option value="none"' . selected( $pr['qmode'], 'none', false ) . '>Не пращай — ползвай калибрацията на принтера</option><option value="cont"' . selected( $pr['qmode'], 'cont', false ) . '>Без процеп (непрекъснат режим)</option></select></label>';
	echo '<label>Корекция на дължината (точки)<input class="mfd-field" name="ly" type="number" min="-60" max="60" value="' . esc_attr( $pr['ly'] ) . '"></label>';
	echo '<label class="mm-check"><input type="checkbox" name="invert" value="1"' . checked( 1, $pr['invert'], false ) . '> Обърни цветовете (ако тестът е негатив)</label>';
	echo '</div><div class="ml-act"><button class="mfd-btn" type="submit">Запази</button> <button class="mfd-btn mm-alt" type="button" id="ml-find">Намери принтери</button> <button class="mfd-btn mm-alt" type="button" id="ml-test">Тестов етикет</button></div>';
	echo '<div class="ml-act"><button class="mfd-btn mm-alt" type="button" id="ml-cal">Калибрирай принтера</button> <button class="mfd-btn mm-alt" type="button" id="ml-txt">Тест само с текст</button></div>';
	echo '<p class="mm-hint">„Калибрирай“ праща команда AutoSense: принтерът изкарва 2–3 етикета и запомня размера и процепа. EPL2 пази последно пратената дължина (Q) в паметта си, затова при проблем с празен етикет първо калибрирай, после ползвай „Не пращай дължина“. „Тест само с текст“ праща най-простия етикет без картинка — ако и той изкара празен, проблемът е в принтера/ролката, не в етикета.</p>';
	echo '<p class="mm-hint" id="ml-pstat" role="status"></p></form>';
	echo '<h2 class="mm-h2">Етикети 40×30 мм</h2><p class="mm-hint">Добавя два готови шаблона за размер 40×30 мм (QR вдясно и баркод отдолу). Старите шаблони остават.</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ml_add_preset">';
	wp_nonce_field( 'ml_add_preset' );
	echo '<button class="mfd-btn mm-alt" type="submit">Добави шаблони 40×30</button></form>';
}

function ml_handle_save_printer() {
	ml_guard( 'ml_save_printer' );
	$in = array();
	foreach ( array_keys( ml_printer_defaults() ) as $k ) {
		$in[ $k ] = isset( $_POST[ $k ] ) && is_scalar( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) : '';
	}
	update_option( 'ml_printer', ml_clean_printer( $in ), false );
	wp_safe_redirect( ml_url( 'printer', array( 'ml_ok' => 'saved' ) ) );
	exit;
}

function ml_handle_add_preset() {
	ml_guard( 'ml_add_preset' );
	$all = ml_templates();
	$have = array();
	foreach ( $all as $t ) {
		$have[ $t['id'] ] = true;
	}
	$new = array(
		array( 'id' => 'q4030', 'name' => 'QR 40×30', 'w' => 40, 'h' => 30, 'code' => 'qr', 'layout' => 'row', 'sub' => 1, 'text' => 0, 'title_mm' => 3.0 ),
		array( 'id' => 'b4030', 'name' => 'Баркод 40×30', 'w' => 40, 'h' => 30, 'code' => 'bar', 'layout' => 'col', 'sub' => 1, 'text' => 0, 'title_mm' => 3.0 ),
	);
	foreach ( $new as $t ) {
		if ( empty( $have[ $t['id'] ] ) ) {
			$all[] = ml_clean_template( $t );
		}
	}
	update_option( 'ml_templates', array_values( $all ), false );
	wp_safe_redirect( ml_url( 'printer', array( 'ml_ok' => 'preset' ) ) );
	exit;
}


/**
 * Подписване на заявките към QZ Tray: плъгинът има собствен ключ и самоподписан сертификат (създават се при първо ползване).
 * Със сертификат QZ Tray позволява „Remember this decision“. Ключът остава само в базата и се ползва само от администратор.
 */
function ml_qz_keys() {
	$k = get_option( 'ml_qz', null );
	if ( is_array( $k ) && ! empty( $k['key'] ) && ! empty( $k['cert'] ) ) {
		return $k;
	}
	if ( ! function_exists( 'openssl_pkey_new' ) ) {
		return null;
	}
	$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	$res  = openssl_pkey_new( array( 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA ) );
	if ( ! $res ) {
		return null;
	}
	$csr = openssl_csr_new( array( 'commonName' => '' !== $host ? $host : 'mservice-core', 'organizationName' => 'Mservice' ), $res, array( 'digest_alg' => 'sha256' ) );
	if ( ! $csr ) {
		return null;
	}
	$x509 = openssl_csr_sign( $csr, null, $res, 3650, array( 'digest_alg' => 'sha256' ) );
	if ( ! $x509 ) {
		return null;
	}
	$key  = '';
	$cert = '';
	if ( ! openssl_pkey_export( $res, $key ) || ! openssl_x509_export( $x509, $cert ) ) {
		return null;
	}
	$k = array( 'key' => $key, 'cert' => $cert );
	update_option( 'ml_qz', $k, false );
	return $k;
}

function ml_qz_sign_data( $data ) {
	$k = ml_qz_keys();
	if ( ! $k ) {
		return null;
	}
	$sig = '';
	if ( ! openssl_sign( (string) $data, $sig, $k['key'], OPENSSL_ALGO_SHA512 ) ) {
		return null;
	}
	return base64_encode( $sig );
}

function ml_handle_qz_cert() {
	if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Нямате право.', '', array( 'response' => 403 ) );
	}
	$k = ml_qz_keys();
	if ( ! $k ) {
		status_header( 500 );
		exit;
	}
	nocache_headers();
	header( 'Content-Type: text/plain; charset=utf-8' );
	if ( ! empty( $_GET['dl'] ) ) {
		header( 'Content-Disposition: attachment; filename="override.crt"' );
	}
	echo $k['cert']; // phpcs:ignore WordPress.Security.EscapeOutput
	exit;
}

function ml_handle_qz_sign() {
	if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Нямате право.', '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'ml_qz_sign' );
	$data = isset( $_POST['request'] ) && is_string( $_POST['request'] ) ? wp_unslash( $_POST['request'] ) : '';
	if ( '' === $data || strlen( $data ) > 200000 ) {
		status_header( 400 );
		exit;
	}
	$sig = ml_qz_sign_data( $data );
	if ( null === $sig ) {
		status_header( 500 );
		exit;
	}
	nocache_headers();
	header( 'Content-Type: text/plain; charset=utf-8' );
	echo $sig; // phpcs:ignore WordPress.Security.EscapeOutput
	exit;
}
