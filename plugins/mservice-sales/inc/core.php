<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function sa_table( $name ) {
	global $wpdb;
	return $wpdb->prefix . 'sa_' . $name;
}

function sa_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$c = $wpdb->get_charset_collate();
	dbDelta( 'CREATE TABLE ' . sa_table( 'sales' ) . " (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		product_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		product_name VARCHAR(190) NOT NULL DEFAULT '',
		brand VARCHAR(60) NOT NULL DEFAULT '',
		qty DECIMAL(12,4) NOT NULL DEFAULT 1,
		unit_price DECIMAL(14,4) NOT NULL DEFAULT 0,
		revenue DECIMAL(14,4) NOT NULL DEFAULT 0,
		materials_cost DECIMAL(14,4) NOT NULL DEFAULT 0,
		labor_cost DECIMAL(14,4) NOT NULL DEFAULT 0,
		cost_total DECIMAL(14,4) NOT NULL DEFAULT 0,
		profit DECIMAL(14,4) NOT NULL DEFAULT 0,
		sold_at DATE NOT NULL,
		channel VARCHAR(60) NOT NULL DEFAULT '',
		receipt VARCHAR(10) NOT NULL DEFAULT '',
		pay_method VARCHAR(10) NOT NULL DEFAULT '',
		doc_no VARCHAR(60) NOT NULL DEFAULT '',
		note VARCHAR(255) NOT NULL DEFAULT '',
		status VARCHAR(10) NOT NULL DEFAULT 'ok',
		cost_booked TINYINT(1) NOT NULL DEFAULT 0,
		user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		created_at DATETIME NOT NULL,
		PRIMARY KEY  (id),
		KEY sold_at (sold_at),
		KEY receipt (receipt),
		KEY product_id (product_id)
	) $c;" );
	dbDelta( 'CREATE TABLE ' . sa_table( 'sale_items' ) . " (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		sale_id BIGINT UNSIGNED NOT NULL,
		kind VARCHAR(10) NOT NULL DEFAULT 'mat',
		variant_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		label VARCHAR(190) NOT NULL DEFAULT '',
		need DECIMAL(14,4) NOT NULL DEFAULT 0,
		deducted DECIMAL(14,4) NOT NULL DEFAULT 0,
		unit_cost DECIMAL(14,6) NOT NULL DEFAULT 0,
		total_cost DECIMAL(14,4) NOT NULL DEFAULT 0,
		PRIMARY KEY  (id),
		KEY sale_id (sale_id)
	) $c;" );
	update_option( 'sa_db_version', SA_DB_VERSION );
}

function sa_maybe_upgrade() {
	if ( get_option( 'sa_db_version' ) !== SA_DB_VERSION ) {
		sa_install();
	}
}

/** Вид документ към продажбата. Пази се като код; по-късно тук се добавя „invoice“ (фактура). */
function sa_receipt_types() {
	return array(
		'yes' => 'Със касов бон',
		'no'  => 'Без касов бон',
		'gift' => 'Подарък (без плащане)',
	);
}

function sa_pay_methods() {
	return array(
		'cash' => 'В брой',
		'card' => 'Карта',
		'bank' => 'Банков превод',
		'cod'  => 'Наложен платеж',
	);
}

function sa_url( $screen = 'list', array $args = array() ) {
	$base = function_exists( 'mfd_url' ) ? mfd_url( 'sales', $screen ) : home_url( '/app/sales/' . $screen . '/' );
	return $args ? add_query_arg( $args, $base ) : $base;
}

/** Нужни ли функции от другите плъгини са налични (Материали, Продукция, Финанси). */
function sa_ready() {
	return function_exists( 'pr_product_lines' ) && function_exists( 'pr_variant_info' ) && function_exists( 'mm_record_movement' ) && function_exists( 'mm_get_variant_rows' ) && function_exists( 'mf_record_entry' );
}

function sa_money( $v ) {
	return function_exists( 'mm_money' ) ? mm_money( $v ) : number_format( (float) $v, 2, ',', ' ' ) . ' €';
}

function sa_qty_fmt( $v ) {
	return rtrim( rtrim( number_format( (float) $v, 4, '.', '' ), '0' ), '.' );
}

function sa_cost_as_expense() {
	return '1' === (string) get_option( 'sa_cost_expense', '0' );
}

/**
 * Какво се влага в 1 бройка от продукта: материали по варианти (в базова единица) и труд (разход в евро).
 * Влагат се: директни материали, материали от персонализациите, вложени готови продукти (рекурсивно), труд.
 *
 * @return array{mat:array<int,float>,labor:array<int,array{label:string,cost:float}>,missing:int}
 */
function sa_consumption( $product_id, $mult = 1.0, $depth = 0, array $trail = array(), ?array $acc = null, $choice = 0 ) {
	if ( null === $acc ) {
		$acc = array( 'mat' => array(), 'labor' => array(), 'missing' => 0, 'need_choice' => false );
	}
	$trail[] = (int) $product_id;
	foreach ( pr_product_lines( $product_id ) as $l ) {
		$q = (float) $l->qty * $mult;
		if ( 'variant' === $l->kind ) {
			$acc['mat'][ (int) $l->ref_id ] = ( isset( $acc['mat'][ (int) $l->ref_id ] ) ? $acc['mat'][ (int) $l->ref_id ] : 0.0 ) + $q;
		} elseif ( 'model' === $l->kind ) {
			// Избираем цвят и размер: само за самостоятелен продукт (depth 0) и само вариант на същия модел.
			if ( 0 === $depth && sa_choice_valid( $l, $choice ) ) {
				$acc['mat'][ (int) $choice ] = ( isset( $acc['mat'][ (int) $choice ] ) ? $acc['mat'][ (int) $choice ] : 0.0 ) + $q;
			} else {
				$acc['need_choice'] = true;
				$acc['missing']++;
			}
		} elseif ( 'pers' === $l->kind ) {
			foreach ( pr_pers_lines( (int) $l->ref_id ) as $pl ) {
				$vid                = (int) $pl->variant_id;
				$acc['mat'][ $vid ] = ( isset( $acc['mat'][ $vid ] ) ? $acc['mat'][ $vid ] : 0.0 ) + (float) $pl->qty * $q;
			}
		} elseif ( 'labor' === $l->kind ) {
			$acc['labor'][] = array( 'label' => '' !== (string) $l->label ? (string) $l->label : 'Труд', 'cost' => $q / 60 * (float) $l->rate );
		} elseif ( 'product' === $l->kind ) {
			if ( $depth < 6 && ! in_array( (int) $l->ref_id, $trail, true ) ) {
				$acc = sa_consumption( (int) $l->ref_id, $q, $depth + 1, $trail, $acc );
			} else {
				$acc['missing']++;
			}
		}
	}
	return $acc;
}

/** Принадлежи ли изборът (вариант) на модела от реда? */
function sa_choice_valid( $line, $variant_id ) {
	$variant_id = (int) $variant_id;
	if ( $variant_id < 1 || ! function_exists( 'pr_model_variants' ) ) {
		return false;
	}
	foreach ( pr_model_variants( (int) $line->ref_id ) as $v ) {
		if ( (int) $v->id === $variant_id ) {
			return true;
		}
	}
	return false;
}

function sa_variant_stock( $vid ) {
	$rows = mm_get_variant_rows( array( 'id' => (int) $vid ), 1 );
	return $rows ? (float) $rows[0]->stock_qty : 0.0;
}

/**
 * Пълен план на продажба: редове, себестойност, липси.
 *
 * @return array{items:array,materials_cost:float,labor_cost:float,cost:float,short:array,missing:int}
 */
/** План за директна продажба на вариант от Материали (без продукт): един ред материал. */
function sa_plan_variant( $vid, $qty ) {
	$out  = array( 'items' => array(), 'materials_cost' => 0.0, 'labor_cost' => 0.0, 'cost' => 0.0, 'short' => array(), 'missing' => 0, 'need_choice' => false );
	$info = pr_variant_info( $vid );
	if ( ! $info ) {
		$out['missing']++;
		return $out;
	}
	$qty   = (float) $qty;
	$stock = sa_variant_stock( $vid );
	$line  = round( $qty * $info['cost'], 4 );
	if ( $info['missing'] ) {
		$out['missing']++;
	}
	if ( null !== $stock && $qty > $stock + 0.00005 ) {
		$out['short'][] = array( 'variant_id' => (int) $vid, 'label' => $info['name'], 'need' => $qty, 'stock' => $stock );
	}
	$out['items'][]         = array( 'kind' => 'mat', 'variant_id' => (int) $vid, 'label' => $info['name'], 'need' => $qty, 'stock' => $stock, 'unit_cost' => $info['cost'], 'total_cost' => $line, 'stocked' => null !== $stock );
	$out['materials_cost'] = $line;
	$out['cost']           = $line;
	return $out;
}

function sa_plan( $product_id, $qty, $choice = 0 ) {
	$c    = sa_consumption( $product_id, (float) $qty, 0, array(), null, (int) $choice );
	$out  = array( 'items' => array(), 'materials_cost' => 0.0, 'labor_cost' => 0.0, 'cost' => 0.0, 'short' => array(), 'missing' => (int) $c['missing'], 'need_choice' => ! empty( $c['need_choice'] ) );
	foreach ( $c['mat'] as $vid => $need ) {
		$info = pr_variant_info( $vid );
		if ( ! $info ) {
			$out['missing']++;
			continue;
		}
		$stock = 'service' === $info['kind'] ? null : sa_variant_stock( $vid );
		$line  = round( $need * $info['cost'], 4 );
		if ( $info['missing'] ) {
			$out['missing']++;
		}
		if ( null !== $stock && $need > $stock + 0.00005 ) {
			$out['short'][] = array( 'variant_id' => (int) $vid, 'label' => $info['name'], 'need' => $need, 'stock' => $stock );
		}
		$out['items'][]          = array( 'kind' => 'mat', 'variant_id' => (int) $vid, 'label' => $info['name'], 'need' => $need, 'stock' => $stock, 'unit_cost' => $info['cost'], 'total_cost' => $line, 'stocked' => null !== $stock );
		$out['materials_cost']  += $line;
	}
	foreach ( $c['labor'] as $lb ) {
		$cost                  = round( $lb['cost'], 4 );
		$out['items'][]        = array( 'kind' => 'labor', 'variant_id' => 0, 'label' => $lb['label'], 'need' => 0.0, 'stock' => null, 'unit_cost' => 0.0, 'total_cost' => $cost, 'stocked' => false );
		$out['labor_cost']    += $cost;
	}
	$out['cost'] = round( $out['materials_cost'] + $out['labor_cost'], 4 );
	return $out;
}
