<?php
/**
 * Plugin Name: Mservice Finance
 * Description: Прост регистър на разходи и приходи за Mservice Frontdesk. Другите модули записват в него през mf_record_entry(). Не е счетоводство и не издава фактури.
 * Version: 0.1.1
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: Mservice
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MF_VERSION', '0.1.1' );
define( 'MF_DB_VERSION', '1' );

register_activation_hook( __FILE__, 'mf_install' );
add_action( 'plugins_loaded', 'mf_maybe_upgrade' );
add_filter( 'mfd_modules', 'mf_register_module' );
add_filter( 'mfd_dashboard_cards', 'mf_dashboard_cards' );
add_action( 'admin_post_mf_add', 'mf_handle_add' );

function mf_table() {
	global $wpdb;
	return $wpdb->prefix . 'mf_entries';
}

function mf_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$t  = mf_table();
	$cc = $wpdb->get_charset_collate();
	dbDelta( "CREATE TABLE $t (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  entry_date date NOT NULL,
  type varchar(10) NOT NULL,
  category varchar(80) NOT NULL DEFAULT '',
  amount decimal(18,4) NOT NULL,
  party varchar(190) NOT NULL DEFAULT '',
  source varchar(30) NOT NULL DEFAULT 'manual',
  source_ref varchar(120) NOT NULL DEFAULT '',
  note varchar(255) NOT NULL DEFAULT '',
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY src (source,source_ref),
  KEY entry_date (entry_date)
) ENGINE=InnoDB $cc;" );
	update_option( 'mf_db_version', MF_DB_VERSION, false );
}

function mf_maybe_upgrade() {
	if ( get_option( 'mf_db_version' ) !== MF_DB_VERSION ) {
		mf_install();
	}
}

function mf_url( $screen = 'list', array $args = array() ) {
	$base = function_exists( 'mfd_url' ) ? mfd_url( 'finance', $screen ) : home_url( '/app/finance/' . $screen . '/' );
	return $args ? add_query_arg( $args, $base ) : $base;
}

function mf_money( $v ) {
	return number_format( (float) $v, 2, ',', ' ' ) . ' €';
}

/**
 * Записва разход или приход. Идемпотентно: същият (source, source_ref) не се записва втори път.
 *
 * @param array $a type(expense|income), amount (с ДДС, > 0), date (Y-m-d), category, party, source, source_ref, note
 * @return int|string|WP_Error id на новия запис, 'exists' ако вече го има, или грешка
 */
function mf_record_entry( array $a ) {
	global $wpdb;
	$type   = isset( $a['type'] ) ? $a['type'] : '';
	$amount = isset( $a['amount'] ) ? round( (float) $a['amount'], 4 ) : 0.0;
	$source = isset( $a['source'] ) ? substr( preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $a['source'] ) ), 0, 30 ) : 'manual';
	$ref    = isset( $a['source_ref'] ) ? mb_substr( (string) $a['source_ref'], 0, 120 ) : '';
	$date   = isset( $a['date'] ) ? (string) $a['date'] : '';
	if ( ! in_array( $type, array( 'expense', 'income' ), true ) || $amount <= 0 || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
		return new WP_Error( 'mf_bad', 'Невалиден запис във Финанси.' );
	}
	$t = mf_table();
	if ( '' === $ref ) {
		$ref = 'm-' . str_replace( '.', '', uniqid( '', true ) );
	} else {
		$have = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE source=%s AND source_ref=%s", $source, $ref ) );
		if ( $have ) {
			return 'exists';
		}
	}
	$ok = $wpdb->insert(
		$t,
		array(
			'entry_date' => $date,
			'type'       => $type,
			'category'   => isset( $a['category'] ) ? mb_substr( (string) $a['category'], 0, 80 ) : '',
			'amount'     => number_format( $amount, 4, '.', '' ),
			'party'      => isset( $a['party'] ) ? mb_substr( (string) $a['party'], 0, 190 ) : '',
			'source'     => $source,
			'source_ref' => $ref,
			'note'       => isset( $a['note'] ) ? mb_substr( (string) $a['note'], 0, 255 ) : '',
			'user_id'    => get_current_user_id(),
			'created_at' => current_time( 'mysql' ),
		)
	);
	if ( false === $ok ) {
		return new WP_Error( 'mf_db', 'Записът във Финанси не успя.' );
	}
	return (int) $wpdb->insert_id;
}

function mf_month_totals( $ym ) {
	global $wpdb;
	$t   = mf_table();
	$out = array( 'income' => 0.0, 'expense' => 0.0 );
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT type, SUM(amount) AS s FROM $t WHERE entry_date >= %s AND entry_date < DATE_ADD(%s, INTERVAL 1 MONTH) GROUP BY type", $ym . '-01', $ym . '-01' ) );
	foreach ( $rows as $r ) {
		if ( isset( $out[ $r->type ] ) ) {
			$out[ $r->type ] = (float) $r->s;
		}
	}
	return $out;
}

function mf_register_module( $modules ) {
	$modules[] = array(
		'slug'    => 'finance',
		'title'   => 'Финанси',
		'icon'    => '€',
		'order'   => 40,
		'screens' => array(
			array( 'slug' => 'list', 'title' => 'Приходи и разходи', 'callback' => 'mf_screen_list', 'capability' => 'manage_options' ),
			array( 'slug' => 'add', 'title' => 'Нов запис', 'callback' => 'mf_screen_add', 'capability' => 'manage_options' ),
		),
	);
	return $modules;
}

function mf_dashboard_cards( $cards ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		return $cards;
	}
	$m       = mf_month_totals( wp_date( 'Y-m' ) );
	$cards[] = array(
		'title'      => 'Разходи този месец',
		'value'      => mf_money( $m['expense'] ),
		'note'       => 'приходи: ' . mf_money( $m['income'] ),
		'url'        => mf_url( 'list' ),
		'module'     => 'finance',
		'capability' => 'manage_options',
	);
	return $cards;
}

function mf_screen_list() {
	global $wpdb;
	$t = mf_table();
	if ( ! empty( $_GET['mf_ok'] ) ) {
		echo '<div class="mfd-alert" role="status">Записано.</div>';
	}
	if ( ! empty( $_GET['mf_err'] ) ) {
		echo '<div class="mfd-alert mfd-alert-err" role="status">Невалидни данни: проверете сума и дата.</div>';
	}
	$months = (array) $wpdb->get_results( "SELECT DATE_FORMAT(entry_date,'%Y-%m') AS ym, type, SUM(amount) AS s FROM $t GROUP BY ym, type ORDER BY ym DESC LIMIT 36" );
	$by     = array();
	foreach ( $months as $r ) {
		$by[ $r->ym ][ $r->type ] = (float) $r->s;
	}
	if ( ! $by ) {
		echo '<div class="mfd-empty"><p>Още няма записи. Разходите от импортите на доставки се появяват тук автоматично.</p></div>';
		return;
	}
	echo '<h2 class="mm-h2">По месеци (суми с ДДС)</h2><table class="mfd-table"><thead><tr><th>Месец</th><th class="num">Приходи</th><th class="num">Разходи</th><th class="num">Резултат</th></tr></thead><tbody>';
	foreach ( array_slice( $by, 0, 12, true ) as $ym => $x ) {
		$i = isset( $x['income'] ) ? $x['income'] : 0.0;
		$e = isset( $x['expense'] ) ? $x['expense'] : 0.0;
		echo '<tr><td>' . esc_html( $ym ) . '</td><td class="num">' . esc_html( mf_money( $i ) ) . '</td><td class="num">' . esc_html( mf_money( $e ) ) . '</td><td class="num">' . esc_html( mf_money( $i - $e ) ) . '</td></tr>';
	}
	echo '</tbody></table>';
	$rows  = (array) $wpdb->get_results( "SELECT * FROM $t ORDER BY entry_date DESC, id DESC LIMIT 200" );
	$types = array( 'income' => 'Приход', 'expense' => 'Разход' );
	echo '<h2 class="mm-h2">Последни записи</h2><table class="mfd-table"><thead><tr><th>Дата</th><th>Вид</th><th>Категория</th><th>Контрагент</th><th>Документ / бележка</th><th class="num">Сума</th></tr></thead><tbody>';
	foreach ( $rows as $r ) {
		echo '<tr><td>' . esc_html( mysql2date( 'd.m.Y', $r->entry_date ) ) . '</td><td>' . esc_html( $types[ $r->type ] ?? $r->type ) . '</td><td>' . esc_html( $r->category ) . '</td><td>' . esc_html( $r->party ) . '</td><td>' . esc_html( trim( $r->source_ref . ' ' . $r->note ) ) . '</td><td class="num">' . esc_html( mf_money( $r->amount ) ) . '</td></tr>';
	}
	echo '</tbody></table>';
}

function mf_screen_add() {
	echo '<form method="post" class="mm-form" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="mf_add">';
	wp_nonce_field( 'mf_add' );
	echo '<div class="mm-grid">';
	echo '<label>Вид<select class="mfd-field" name="type"><option value="expense">Разход</option><option value="income">Приход</option></select></label>';
	echo '<label>Сума с ДДС (€)<input class="mfd-field" name="amount" inputmode="decimal" required></label>';
	echo '<label>Дата<input class="mfd-field" type="date" name="date" value="' . esc_attr( wp_date( 'Y-m-d' ) ) . '" required></label>';
	echo '<label>Категория<input class="mfd-field" name="category" maxlength="80"></label>';
	echo '<label>Контрагент<input class="mfd-field" name="party" maxlength="190"></label>';
	echo '<label>Бележка<input class="mfd-field" name="note" maxlength="255"></label>';
	echo '</div><button class="mfd-btn" type="submit">Запиши</button></form>';
	echo '<p class="mm-hint">Ръчните записи не се редактират. Разходите от доставки се записват автоматично от импортите.</p>';
}

function mf_handle_add() {
	if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Нямате право.', '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'mf_add' );
	$amount = isset( $_POST['amount'] ) ? str_replace( array( ' ', ',' ), array( '', '.' ), wp_unslash( $_POST['amount'] ) ) : '';
	$r      = is_numeric( $amount ) ? mf_record_entry(
		array(
			'type'     => isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : '',
			'amount'   => (float) $amount,
			'date'     => isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '',
			'category' => isset( $_POST['category'] ) ? sanitize_text_field( wp_unslash( $_POST['category'] ) ) : '',
			'party'    => isset( $_POST['party'] ) ? sanitize_text_field( wp_unslash( $_POST['party'] ) ) : '',
			'note'     => isset( $_POST['note'] ) ? sanitize_text_field( wp_unslash( $_POST['note'] ) ) : '',
			'source'   => 'manual',
		)
	) : new WP_Error( 'x' );
	wp_safe_redirect( mf_url( 'list', array( is_wp_error( $r ) ? 'mf_err' : 'mf_ok' => 1 ) ) );
	exit;
}
