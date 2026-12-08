<?php
/**
 * Данни и изчисления на продукцията. Цените идват от плъгина Материали (mm_*).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function pr_table( $name ) {
	global $wpdb;
	return $wpdb->prefix . 'pr_' . $name;
}

function pr_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$cc = $wpdb->get_charset_collate();
	dbDelta( 'CREATE TABLE ' . pr_table( 'pers' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(190) NOT NULL,
  note text NULL,
  active tinyint(1) NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id)
) ENGINE=InnoDB $cc;" );
	dbDelta( 'CREATE TABLE ' . pr_table( 'pers_lines' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  pers_id bigint(20) unsigned NOT NULL,
  variant_id bigint(20) unsigned NOT NULL,
  qty decimal(18,4) NOT NULL DEFAULT 1,
  PRIMARY KEY  (id),
  KEY pers_id (pers_id)
) ENGINE=InnoDB $cc;" );
	dbDelta( 'CREATE TABLE ' . pr_table( 'products' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(190) NOT NULL,
  note text NULL,
  markup_pct decimal(8,2) NOT NULL DEFAULT 0,
  final_price decimal(18,4) NULL DEFAULT NULL,
  brand varchar(60) NOT NULL DEFAULT '',
  active tinyint(1) NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY brand (brand)
) ENGINE=InnoDB $cc;" );
	dbDelta( 'CREATE TABLE ' . pr_table( 'product_images' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  product_id bigint(20) unsigned NOT NULL,
  attachment_id bigint(20) unsigned NOT NULL,
  is_main tinyint(1) NOT NULL DEFAULT 0,
  prompt varchar(600) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY product_id (product_id)
) ENGINE=InnoDB $cc;" );
	dbDelta( 'CREATE TABLE ' . pr_table( 'product_lines' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  product_id bigint(20) unsigned NOT NULL,
  kind varchar(8) NOT NULL DEFAULT 'variant',
  ref_id bigint(20) unsigned NOT NULL,
  qty decimal(18,4) NOT NULL DEFAULT 1,
  label varchar(190) NOT NULL DEFAULT '',
  rate decimal(18,4) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY product_id (product_id)
) ENGINE=InnoDB $cc;" );
	update_option( 'pr_db_version', PR_DB_VERSION, false );
}

function pr_maybe_upgrade() {
	if ( get_option( 'pr_db_version' ) !== PR_DB_VERSION ) {
		pr_install();
	}
}

/** Брандове (за разделяне на готовите продукти). Редактират се от списъка с продукти. */
function pr_brands() {
	$b = get_option( 'pr_brands', null );
	if ( ! is_array( $b ) ) {
		$b = array( 'Мсервиз', 'Euforia', 'Brandero' );
	}
	return array_values( array_filter( array_map( 'strval', $b ), 'strlen' ) );
}

function pr_url( $screen = 'products', array $args = array() ) {
	$base = function_exists( 'mfd_url' ) ? mfd_url( 'production', $screen ) : home_url( '/app/production/' . $screen . '/' );
	return $args ? add_query_arg( $args, $base ) : $base;
}

function pr_ready() {
	return function_exists( 'mm_get_variant_rows' ) && function_exists( 'mm_variant_unit_cost' );
}

/** Информация за вариант: име, SKU, мярка, цена на единица. Кеш за заявката. */
function pr_variant_info( $vid ) {
	static $cache = array();
	$vid = (int) $vid;
	if ( ! array_key_exists( $vid, $cache ) ) {
		$cache[ $vid ] = null;
		if ( pr_ready() ) {
			$rows = mm_get_variant_rows( array( 'id' => $vid ), 1 );
			if ( $rows ) {
				$r             = $rows[0];
				$cost          = (float) mm_variant_unit_cost( $r );
				$cache[ $vid ] = array(
					'id'      => $vid,
					'name'    => $r->mname . ( '' !== (string) $r->label ? ' · ' . $r->label : '' ),
					'sku'     => (string) $r->sku,
					'unit'    => (string) $r->base_unit,
					'kind'    => (string) $r->kind,
					'cost'    => $cost,
					'missing' => $cost <= 0,
				);
			}
		}
	}
	return $cache[ $vid ];
}

function pr_variant_by_sku( $sku ) {
	global $wpdb;
	if ( ! pr_ready() || '' === $sku ) {
		return null;
	}
	$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . mm_table( 'variants' ) . ' WHERE sku=%s LIMIT 1', $sku ) );
	return $id ? pr_variant_info( $id ) : null;
}

function pr_pers_lines( $pid ) {
	global $wpdb;
	return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . pr_table( 'pers_lines' ) . ' WHERE pers_id=%d ORDER BY id', (int) $pid ) );
}

function pr_product_lines( $id ) {
	global $wpdb;
	return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . pr_table( 'product_lines' ) . ' WHERE product_id=%d ORDER BY id', (int) $id ) );
}

/** Себестойност на персонализация: [сума, брой редове без цена]. */
function pr_pers_cost( $pid ) {
	$sum     = 0.0;
	$missing = 0;
	foreach ( pr_pers_lines( $pid ) as $l ) {
		$v = pr_variant_info( $l->variant_id );
		if ( ! $v || $v['missing'] ) {
			$missing++;
			continue;
		}
		$sum += (float) $l->qty * $v['cost'];
	}
	return array( $sum, $missing );
}

/** Цвят и размер от етикета на вариант („Бял / L“): последната част след „ / “ е размерът. */
function pr_split_label( $label ) {
	$label = trim( (string) $label );
	$pos   = strrpos( $label, ' / ' );
	if ( false === $pos ) {
		return array( $label, '' );
	}
	return array( trim( substr( $label, 0, $pos ) ), trim( substr( $label, $pos + 3 ) ) );
}

/** Всички активни варианти (редове от Материали) на материал/модел, по етикет. Кеш за заявката. */
function pr_model_variants( $material_id ) {
	static $by = null;
	if ( null === $by ) {
		$by = array();
		if ( pr_ready() ) {
			foreach ( mm_get_variant_rows( array(), 5000 ) as $v ) {
				$by[ (int) $v->material_id ][] = $v;
			}
		}
	}
	return isset( $by[ (int) $material_id ] ) ? $by[ (int) $material_id ] : array();
}

/** Редът „Модел“ на продукта (избираем при продажба): само един на продукт. */
function pr_product_model_line( $product_id ) {
	foreach ( pr_product_lines( $product_id ) as $l ) {
		if ( 'model' === $l->kind ) {
			return $l;
		}
	}
	return null;
}

/** Има ли продуктът (пряко или през вложени продукти) ред „Модел“? */
function pr_product_has_model( $product_id, $depth = 0 ) {
	if ( $depth > 10 ) {
		return false;
	}
	foreach ( pr_product_lines( $product_id ) as $l ) {
		if ( 'model' === $l->kind || ( 'product' === $l->kind && pr_product_has_model( (int) $l->ref_id, $depth + 1 ) ) ) {
			return true;
		}
	}
	return false;
}

/** Ориентировъчна цена на модел = средна цена на вариантите с цена: [цена, брой варианти, без цена (bool)]. */
function pr_model_cost( $material_id ) {
	$vars = pr_model_variants( $material_id );
	$sum  = 0.0;
	$n    = 0;
	foreach ( $vars as $v ) {
		$c = (float) mm_variant_unit_cost( $v );
		if ( $c > 0 ) {
			$sum += $c;
			$n++;
		}
	}
	return array( $n ? $sum / $n : 0.0, count( $vars ), 0 === $n );
}

/** Редове на продукт с изчислена сума: [редове, сума, брой редове без цена]. */
function pr_product_breakdown( $id, $depth = 0, array $trail = array() ) {
	global $wpdb;
	$trail[] = (int) $id;
	$out     = array();
	$sum     = 0.0;
	$missing = 0;
	foreach ( pr_product_lines( $id ) as $l ) {
		$row = array( 'line' => $l, 'name' => '', 'sku' => '', 'unit' => '', 'unit_cost' => 0.0, 'total' => 0.0, 'bad' => false, 'kind' => $l->kind );
		if ( 'pers' === $l->kind ) {
			$p           = $wpdb->get_row( $wpdb->prepare( 'SELECT id, name FROM ' . pr_table( 'pers' ) . ' WHERE id=%d', (int) $l->ref_id ) );
			$c           = $p ? pr_pers_cost( $p->id ) : array( 0.0, 1 );
			$row['name'] = $p ? $p->name : '(изтрита персонализация)';
			$row['unit_cost'] = $c[0];
			$row['bad']  = ! $p || $c[1] > 0 || $c[0] <= 0;
			$row['unit'] = 'бр';
		} elseif ( 'model' === $l->kind ) {
			// Модел: цвят и размер се избират при продажба. В себестойността влиза средната цена на вариантите.
			$mc          = pr_model_cost( $l->ref_id );
			$mat         = function_exists( 'mm_table' ) ? $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM ' . mm_table( 'materials' ) . ' WHERE id=%d', (int) $l->ref_id ) ) : null;
			$row['name'] = $mat ? 'Модел: ' . $mat . ' (' . $mc[1] . ' варианта)' : '(изтрит модел)';
			$row['unit'] = 'бр';
			$row['unit_cost'] = $mc[0];
			$row['bad']  = ! $mat || $mc[2];
		} elseif ( 'labor' === $l->kind ) {
			// Труд: количество = минути, ставка = €/час. Цена на минута = ставка / 60.
			$row['name']      = '' !== (string) $l->label ? (string) $l->label : 'Труд';
			$row['unit']      = 'мин';
			$row['unit_cost'] = (float) $l->rate / 60;
			$row['bad']       = (float) $l->rate <= 0;
		} elseif ( 'product' === $l->kind ) {
			// Комплект: готов продукт вътре в друг. Цената е себестойността на вложения продукт.
			$cp          = $wpdb->get_row( $wpdb->prepare( 'SELECT id, name FROM ' . pr_table( 'products' ) . ' WHERE id=%d', (int) $l->ref_id ) );
			$row['name'] = $cp ? $cp->name : '(изтрит продукт)';
			$row['unit'] = 'бр';
			if ( $cp && $depth < 6 && ! in_array( (int) $cp->id, $trail, true ) ) {
				$c                = pr_product_breakdown( $cp->id, $depth + 1, $trail );
				$row['unit_cost'] = pr_ceil( $c[1] );
				$row['bad']       = $c[2] > 0 || $row['unit_cost'] <= 0;
			} else {
				$row['bad'] = true;
			}
		} else {
			$v = pr_variant_info( $l->ref_id );
			if ( $v ) {
				$row['name']      = $v['name'];
				$row['sku']       = $v['sku'];
				$row['unit']      = $v['unit'];
				$row['unit_cost'] = $v['cost'];
				$row['bad']       = $v['missing'];
			} else {
				$row['name'] = '(изтрит или неактивен материал)';
				$row['bad']  = true;
			}
		}
		$row['total'] = (float) $l->qty * $row['unit_cost'];
		if ( $row['bad'] ) {
			$missing++;
		}
		$sum  += $row['total'];
		$out[] = $row;
	}
	return array( $out, $sum, $missing );
}

function pr_ceil( $v ) {
	return function_exists( 'mm_ceil_cents' ) ? mm_ceil_cents( $v ) : ceil( round( (float) $v * 100, 6 ) ) / 100;
}

/** Препоръчана цена: себестойност + надценка %, закръглена нагоре до цент. */
function pr_suggest( $cost, $markup_pct ) {
	return pr_ceil( (float) $cost * ( 1 + max( 0.0, (float) $markup_pct ) / 100 ) );
}

/** Печалба в евро и марж към цената (%). */
function pr_profit( $cost, $price ) {
	$profit = (float) $price - (float) $cost;
	return array( $profit, (float) $price > 0 ? $profit / (float) $price * 100 : 0.0 );
}


/** Съдържа ли продукт $pid (пряко или през други продукти) продукта $target? Пази от цикли. */
function pr_product_contains( $pid, $target, $depth = 0 ) {
	if ( $depth > 10 ) {
		return true;
	}
	foreach ( pr_product_lines( $pid ) as $l ) {
		if ( 'product' !== $l->kind ) {
			continue;
		}
		if ( (int) $l->ref_id === (int) $target || pr_product_contains( (int) $l->ref_id, $target, $depth + 1 ) ) {
			return true;
		}
	}
	return false;
}

/** Разпознава въведено от потребителя: „П#3 · име“ = персонализация, „Продукт#5 · име“ = продукт, друго = SKU. */
function pr_parse_ref( $raw ) {
	$raw = trim( (string) $raw );
	if ( preg_match( '/^П#(\d+)/u', $raw, $m ) ) {
		return array( 'pers', (int) $m[1] );
	}
	if ( preg_match( '/^Модел#(\d+)/u', $raw, $m ) ) {
		return array( 'model', (int) $m[1] );
	}
	if ( preg_match( '/^Продукт#(\d+)/u', $raw, $m ) ) {
		return array( 'product', (int) $m[1] );
	}
	return array( 'sku', $raw );
}
