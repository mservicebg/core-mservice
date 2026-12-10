<?php
/**
 * Таблици и достъп до данните. Само този плъгин пише в mm_*.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function mm_table( $name ) {
	global $wpdb;
	return $wpdb->prefix . 'mm_' . $name;
}

function mm_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$cc = $wpdb->get_charset_collate();
	$s  = mm_table( 'suppliers' );
	$c  = mm_table( 'categories' );
	$m  = mm_table( 'materials' );
	$v  = mm_table( 'variants' );
	$mv = mm_table( 'movements' );

	dbDelta( "CREATE TABLE $s (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(190) NOT NULL,
  code varchar(20) NOT NULL DEFAULT '',
  phone varchar(60) NOT NULL DEFAULT '',
  website varchar(190) NOT NULL DEFAULT '',
  note text NULL,
  active tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY  (id)
) ENGINE=InnoDB $cc;" );

	dbDelta( "CREATE TABLE $c (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
  name varchar(190) NOT NULL,
  code varchar(12) NOT NULL,
  next_seq int(10) unsigned NOT NULL DEFAULT 1,
  separate tinyint(1) NOT NULL DEFAULT 0,
  active tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY  (id),
  UNIQUE KEY code (code)
) ENGINE=InnoDB $cc;" );

	dbDelta( "CREATE TABLE $m (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  category_id bigint(20) unsigned NOT NULL,
  supplier_id bigint(20) unsigned NOT NULL,
  name varchar(190) NOT NULL,
  kind varchar(10) NOT NULL DEFAULT 'stock',
  sku_base varchar(40) NOT NULL,
  base_unit varchar(8) NOT NULL DEFAULT 'бр',
  purchase_unit varchar(60) NOT NULL DEFAULT '',
  purchase_size decimal(18,4) NOT NULL DEFAULT 1,
  vat_rate decimal(5,2) NOT NULL DEFAULT 20,
  price_with_vat tinyint(1) NOT NULL DEFAULT 1,
  price_net decimal(18,4) NOT NULL DEFAULT 0,
  price_vat decimal(18,4) NOT NULL DEFAULT 0,
  price_gross decimal(18,4) NOT NULL DEFAULT 0,
  supplier_sku varchar(80) NOT NULL DEFAULT '',
  photo_id bigint(20) unsigned NOT NULL DEFAULT 0,
  note text NULL,
  active tinyint(1) NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY sku_base (sku_base),
  KEY category_id (category_id),
  KEY supplier_id (supplier_id)
) ENGINE=InnoDB $cc;" );

	dbDelta( "CREATE TABLE $v (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  material_id bigint(20) unsigned NOT NULL,
  label varchar(120) NOT NULL DEFAULT '',
  sku varchar(60) NOT NULL,
  supplier_code varchar(60) NOT NULL DEFAULT '',
  photo_id bigint(20) unsigned NOT NULL DEFAULT 0,
  width_cm decimal(10,2) NOT NULL DEFAULT 0,
  height_cm decimal(10,2) NOT NULL DEFAULT 0,
  cost_override decimal(18,6) NULL DEFAULT NULL,
  min_qty decimal(18,4) NOT NULL DEFAULT 0,
  stock_qty decimal(18,4) NOT NULL DEFAULT 0,
  avg_cost decimal(18,6) NOT NULL DEFAULT 0,
  sell_price decimal(18,4) NULL DEFAULT NULL,
  active tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY  (id),
  UNIQUE KEY sku (sku),
  KEY material_id (material_id),
  KEY supplier_code (supplier_code)
) ENGINE=InnoDB $cc;" );

	dbDelta( "CREATE TABLE $mv (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  variant_id bigint(20) unsigned NOT NULL,
  type varchar(10) NOT NULL,
  qty decimal(18,4) NOT NULL,
  qty_after decimal(18,4) NOT NULL,
  unit_cost decimal(18,6) NOT NULL DEFAULT 0,
  source varchar(10) NOT NULL DEFAULT 'manual',
  doc_ref varchar(120) NOT NULL DEFAULT '',
  supplier_sku varchar(80) NOT NULL DEFAULT '',
  note varchar(255) NOT NULL DEFAULT '',
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY variant_id (variant_id),
  KEY created_at (created_at)
) ENGINE=InnoDB $cc;" );

	mm_migrate_separate( (string) get_option( 'mm_db_version', '' ) );
	update_option( 'mm_db_version', MM_DB_VERSION, false );
}

/** Еднократно (DB версия < 6): съществуваща категория „Облекло“ става отделна, за да излезе от общия списък. */
function mm_migrate_separate( $from_version ) {
	global $wpdb;
	if ( version_compare( $from_version, '6', '<' ) ) {
		$wpdb->query( 'UPDATE ' . mm_table( 'categories' ) . " SET separate=1 WHERE LOWER(name) IN ('облекло','clothing','clothes')" );
	}
}

function mm_maybe_upgrade() {
	if ( get_option( 'mm_db_version' ) !== MM_DB_VERSION ) {
		mm_install();
	}
}

/* ---------------------------------------------------------------- */
/* Четене                                                           */
/* ---------------------------------------------------------------- */

function mm_get_suppliers( $only_active = true ) {
	global $wpdb;
	$t = mm_table( 'suppliers' );
	return (array) $wpdb->get_results( "SELECT * FROM $t" . ( $only_active ? ' WHERE active=1' : '' ) . ' ORDER BY name' );
}

function mm_get_categories( $only_active = true ) {
	global $wpdb;
	$t = mm_table( 'categories' );
	return (array) $wpdb->get_results( "SELECT * FROM $t" . ( $only_active ? ' WHERE active=1' : '' ) . ' ORDER BY name' );
}

/** Категории с отделно меню (напр. „Облекло“) + подкатегориите им. Материалите им не са в общия списък. */
function mm_separate_cat_ids() {
	global $wpdb;
	$t   = mm_table( 'categories' );
	$top = array_map( 'intval', (array) $wpdb->get_col( "SELECT id FROM $t WHERE separate=1" ) );
	if ( ! $top ) {
		return array();
	}
	$kids = array_map( 'intval', (array) $wpdb->get_col( "SELECT id FROM $t WHERE parent_id IN (" . implode( ',', $top ) . ')' ) );
	return array_values( array_unique( array_merge( $top, $kids ) ) );
}

/** Колко активни варианта са скрити от общия списък (за връзката „Облекло“). */
function mm_count_separate_variants() {
	global $wpdb;
	$ids = mm_separate_cat_ids();
	if ( ! $ids ) {
		return 0;
	}
	return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . mm_table( 'variants' ) . ' v JOIN ' . mm_table( 'materials' ) . " m ON m.id=v.material_id WHERE m.active=1 AND v.active=1 AND m.kind='stock' AND m.category_id IN (" . implode( ',', $ids ) . ')' );
}

function mm_get_material( $id ) {
	global $wpdb;
	$t = mm_table( 'materials' );
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id=%d", (int) $id ) );
}

function mm_get_variants( $material_id ) {
	global $wpdb;
	$t = mm_table( 'variants' );
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE material_id=%d ORDER BY id", (int) $material_id ) );
}

/** Активни варианти със запис на материала, за списъци и падащи менюта. */
function mm_get_variant_rows( array $filters = array(), $limit = 500 ) {
	global $wpdb;
	$v = mm_table( 'variants' );
	$m = mm_table( 'materials' );
	$c = mm_table( 'categories' );
	$s = mm_table( 'suppliers' );

	$where = array( 'm.active=1', 'v.active=1' );
	$args  = array();
	if ( ! empty( $filters['q'] ) ) {
		$like    = '%' . $wpdb->esc_like( $filters['q'] ) . '%';
		$where[] = '(m.name LIKE %s OR v.sku LIKE %s OR m.supplier_sku LIKE %s OR v.label LIKE %s)';
		array_push( $args, $like, $like, $like, $like );
	}
	if ( ! empty( $filters['cat'] ) ) {
		$where[] = 'm.category_id=%d';
		$args[]  = (int) $filters['cat'];
	}
	if ( ! empty( $filters['sup'] ) ) {
		$where[] = 'm.supplier_id=%d';
		$args[]  = (int) $filters['sup'];
	}
	if ( ! empty( $filters['low'] ) ) {
		$where[] = '(v.min_qty>0 AND v.stock_qty<v.min_qty)';
	}
	if ( ! empty( $filters['kind'] ) ) {
		$where[] = 'm.kind=%s';
		$args[]  = $filters['kind'];
	}
	if ( ! empty( $filters['only_separate'] ) || ! empty( $filters['hide_separate'] ) ) {
		$sep = mm_separate_cat_ids();
		if ( ! empty( $filters['only_separate'] ) ) {
			$where[] = $sep ? 'm.category_id IN (' . implode( ',', $sep ) . ')' : '1=0';
		} elseif ( $sep ) {
			$where[] = 'm.category_id NOT IN (' . implode( ',', $sep ) . ')';
		}
	}
	if ( ! empty( $filters['id'] ) ) {
		$where[] = 'v.id=%d';
		$args[]  = (int) $filters['id'];
	}
	$sql = "SELECT v.*, m.name AS mname, m.kind, m.base_unit, m.photo_id AS mphoto, m.price_gross, m.purchase_size,
	  m.purchase_unit, m.supplier_sku, c.name AS cname, s.name AS sname
	  FROM $v v JOIN $m m ON m.id=v.material_id
	  LEFT JOIN $c c ON c.id=m.category_id
	  LEFT JOIN $s s ON s.id=m.supplier_id
	  WHERE " . implode( ' AND ', $where ) . ' ORDER BY m.name, v.label LIMIT ' . (int) $limit . ( ! empty( $filters['offset'] ) ? ' OFFSET ' . (int) $filters['offset'] : '' );
	return (array) ( $args ? $wpdb->get_results( $wpdb->prepare( $sql, $args ) ) : $wpdb->get_results( $sql ) );
}

/** Брутна цена на базова единица за ред от mm_get_variant_rows. */
function mm_row_fallback_cost( $row ) {
	$c = mm_unit_cost( $row->price_gross, $row->purchase_size );
	$c = null === $c ? 0.0 : $c;
	if ( isset( $row->kind ) && 'service' === $row->kind ) {
		$c = mm_variant_cost( $c, isset( $row->width_cm ) ? $row->width_cm : 0, isset( $row->height_cm ) ? $row->height_cm : 0, isset( $row->cost_override ) ? $row->cost_override : null );
	}
	return $c;
}

/** Цена на базова единица за ред от mm_get_variant_rows: средна цена от входовете, иначе от материала; закръглена нагоре за бройки. */
function mm_variant_unit_cost( $row ) {
	$cost = (float) $row->avg_cost > 0 ? (float) $row->avg_cost : mm_row_fallback_cost( $row );
	return mm_billable_cost( $cost, $row->base_unit );
}

/** Продажна цена (с ДДС, за базова единица) на ред от mm_get_variant_rows: число или null, ако не е зададена. */
function mm_row_sell_price( $row ) {
	return ( isset( $row->sell_price ) && null !== $row->sell_price && (float) $row->sell_price > 0 ) ? (float) $row->sell_price : null;
}

/** Продажна цена на вариант по id (или null). Ползва се от „Продажби“ за препродажба на материали. */
function mm_variant_sell_price( $vid ) {
	$rows = mm_get_variant_rows( array( 'id' => (int) $vid ), 1 );
	return $rows ? mm_row_sell_price( $rows[0] ) : null;
}

/** Печалба спрямо себестойността в проценти (надценка), или null без себестойност. */
function mm_markup_pct( $sell, $cost ) {
	return ( (float) $cost > 0 && (float) $sell > 0 ) ? ( (float) $sell - (float) $cost ) / (float) $cost * 100 : null;
}

/** Продажна цена от себестойност и надценка в %: закръглена до цент. */
function mm_price_from_markup( $cost, $pct ) {
	return round( (float) $cost * ( 1 + (float) $pct / 100 ), 2 );
}

function mm_count_low() {
	global $wpdb;
	$v = mm_table( 'variants' );
	$m = mm_table( 'materials' );
	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM $v v JOIN $m m ON m.id=v.material_id WHERE m.active=1 AND m.kind='stock' AND v.active=1 AND v.min_qty>0 AND v.stock_qty<v.min_qty" );
}

/** @return array{total:float,missing:int,groups:array} */
function mm_stock_value() {
	$rows = array();
	foreach ( mm_get_variant_rows( array( 'kind' => 'stock' ), 5000 ) as $r ) {
		$rows[] = array(
			'stock'    => $r->stock_qty,
			'avg'      => $r->avg_cost,
			'fallback' => mm_row_fallback_cost( $r ),
			'group'    => $r->cname ? $r->cname : 'Без категория',
		);
	}
	return mm_value_rows( $rows );
}

function mm_get_movements( $variant_id = 0, $limit = 200 ) {
	global $wpdb;
	$mv = mm_table( 'movements' );
	$v  = mm_table( 'variants' );
	$m  = mm_table( 'materials' );
	$sql = "SELECT x.*, v.sku, v.label, m.name AS mname, m.base_unit, u.display_name AS uname
	  FROM $mv x JOIN $v v ON v.id=x.variant_id JOIN $m m ON m.id=v.material_id
	  LEFT JOIN {$wpdb->users} u ON u.ID=x.user_id";
	if ( $variant_id ) {
		$sql  .= ' WHERE x.variant_id=%d';
		$sql   = $wpdb->prepare( $sql, (int) $variant_id );
	}
	$sql .= ' ORDER BY x.id DESC LIMIT ' . (int) $limit;
	return (array) $wpdb->get_results( $sql );
}

/* ---------------------------------------------------------------- */
/* Писане                                                           */
/* ---------------------------------------------------------------- */

/** Добавя варианти към материал; връща броя добавени или WP_Error. */
function mm_add_variants( $material_id, array $labels, $min_qty = 0.0 ) {
	global $wpdb;
	$m  = mm_get_material( $material_id );
	if ( ! $m ) {
		return new WP_Error( 'mm_nomat', 'Материалът не е намерен.' );
	}
	$vt     = mm_table( 'variants' );
	$taken  = array();
	$exists = mm_get_variants( $material_id );
	foreach ( $exists as $e ) {
		$taken[] = (string) substr( (string) $e->sku, strlen( $m->sku_base ) + 1 );
	}
	$added = 0;
	foreach ( $labels as $item ) {
		if ( ! is_array( $item ) ) {
			$item = array( 'label' => (string) $item, 'w' => 0.0, 'h' => 0.0 );
		}
		$label = trim( wp_strip_all_tags( (string) $item['label'] ) );
		if ( '' === $label && ( $exists || $added ) ) {
			continue;
		}
		if ( '' === $label ) {
			$sku = $m->sku_base;
		} else {
			$suffix  = mm_variant_suffix( $label, $taken );
			$taken[] = $suffix;
			$sku     = $m->sku_base . '-' . $suffix;
		}
		$ok = $wpdb->insert(
			$vt,
			array(
				'material_id' => (int) $material_id,
				'label'       => $label,
				'sku'         => $sku,
				'width_cm'    => mm_dec( isset( $item['w'] ) ? $item['w'] : 0, 2 ),
				'height_cm'   => mm_dec( isset( $item['h'] ) ? $item['h'] : 0, 2 ),
				'min_qty'     => mm_dec( $min_qty ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s' )
		);
		if ( false === $ok ) {
			return new WP_Error( 'mm_db', 'Вариантът не можа да се запише.' );
		}
		$added++;
	}
	return $added;
}

/**
 * Създава материал с автоматичен SKU и поне един вариант.
 *
 * @param array $d       полета на материала (вече проверени)
 * @param array $labels  етикети на варианти (може празен)
 * @return int|WP_Error  id на материала
 */
function mm_create_material( array $d, array $labels, $min_qty = 0.0 ) {
	global $wpdb;
	$c = mm_table( 'categories' );
	$m = mm_table( 'materials' );
	$wpdb->query( 'START TRANSACTION' );
	$cat = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $c WHERE id=%d FOR UPDATE", (int) $d['category_id'] ) );
	if ( ! $cat ) {
		$wpdb->query( 'ROLLBACK' );
		return new WP_Error( 'mm_nocat', 'Категорията не е намерена.' );
	}
	$preset = ! empty( $d['sku_base'] ) && ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $m WHERE sku_base=%s", $d['sku_base'] ) );
	if ( $preset ) {
		$ok1 = true;
	} else {
		$d['sku_base'] = mm_sku_base( $cat->code, $cat->next_seq );
		$ok1           = $wpdb->update( $c, array( 'next_seq' => (int) $cat->next_seq + 1 ), array( 'id' => (int) $cat->id ), array( '%d' ), array( '%d' ) );
	}
	$d['created_at'] = current_time( 'mysql' );
	$ok2 = $wpdb->insert( $m, $d );
	$id  = (int) $wpdb->insert_id;
	if ( false === $ok1 || false === $ok2 || ! $id ) {
		$wpdb->query( 'ROLLBACK' );
		return new WP_Error( 'mm_db', 'Материалът не можа да се запише.' );
	}
	$wpdb->query( 'COMMIT' );
	$labels = $labels ? $labels : array( '' );
	$r      = mm_add_variants( $id, $labels, $min_qty );
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	return $id;
}

/**
 * Записва движение и обновява остатъка и средната цена. Всичко в една транзакция.
 *
 * @return int|WP_Error id на движението
 */
function mm_record_movement( $variant_id, $type, $qty, $cost, array $meta = array() ) {
	global $wpdb;
	$vt = mm_table( 'variants' );
	$mv = mm_table( 'movements' );
	$wpdb->query( 'START TRANSACTION' );
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $vt WHERE id=%d FOR UPDATE", (int) $variant_id ) );
	if ( ! $row ) {
		$wpdb->query( 'ROLLBACK' );
		return new WP_Error( 'mm_novariant', 'Вариантът не е намерен.' );
	}
	$kind = $wpdb->get_var( $wpdb->prepare( 'SELECT kind FROM ' . mm_table( 'materials' ) . ' WHERE id=%d', (int) $row->material_id ) );
	if ( 'service' === $kind ) {
		$wpdb->query( 'ROLLBACK' );
		return new WP_Error( 'mm_service', 'Услугите не се водят на склад.' );
	}
	$res = mm_apply_movement( $type, (float) $row->stock_qty, (float) $row->avg_cost, $qty, $cost );
	if ( ! $res['ok'] ) {
		$wpdb->query( 'ROLLBACK' );
		return new WP_Error( 'mm_move', $res['error'] );
	}
	$ok1 = $wpdb->update(
		$vt,
		array( 'stock_qty' => mm_dec( $res['stock'] ), 'avg_cost' => mm_dec( $res['avg'], 6 ) ),
		array( 'id' => (int) $variant_id ),
		array( '%s', '%s' ),
		array( '%d' )
	);
	$ok2 = $wpdb->insert(
		$mv,
		array(
			'variant_id'   => (int) $variant_id,
			'type'         => $type,
			'qty'          => mm_dec( $res['delta'] ),
			'qty_after'    => mm_dec( $res['stock'] ),
			'unit_cost'    => mm_dec( null === $cost ? 0 : $cost, 6 ),
			'source'       => isset( $meta['source'] ) ? $meta['source'] : 'manual',
			'doc_ref'      => isset( $meta['doc_ref'] ) ? mb_substr( (string) $meta['doc_ref'], 0, 120 ) : '',
			'supplier_sku' => isset( $meta['supplier_sku'] ) ? mb_substr( (string) $meta['supplier_sku'], 0, 80 ) : '',
			'note'         => isset( $meta['note'] ) ? mb_substr( (string) $meta['note'], 0, 255 ) : '',
			'user_id'      => get_current_user_id(),
			'created_at'   => current_time( 'mysql' ),
		)
	);
	$id = (int) $wpdb->insert_id;
	if ( false === $ok1 || false === $ok2 || ! $id ) {
		$wpdb->query( 'ROLLBACK' );
		return new WP_Error( 'mm_db', 'Движението не можа да се запише.' );
	}
	$wpdb->query( 'COMMIT' );
	return $id;
}

function mm_count_movements( $material_id ) {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare(
		'SELECT COUNT(*) FROM ' . mm_table( 'movements' ) . ' x JOIN ' . mm_table( 'variants' ) . ' v ON v.id=x.variant_id WHERE v.material_id=%d',
		(int) $material_id
	) );
}

/**
 * Изтрива материал с вариантите му. Ако има движения, изисква изрично $with_history.
 *
 * @return true|WP_Error
 */
function mm_delete_material( $material_id, $with_history = false ) {
	global $wpdb;
	$material_id = (int) $material_id;
	if ( ! mm_get_material( $material_id ) ) {
		return new WP_Error( 'mm_nomat', 'Материалът не е намерен.' );
	}
	if ( mm_count_movements( $material_id ) > 0 && ! $with_history ) {
		return new WP_Error( 'mm_history', 'Материалът има движения.' );
	}
	$vt = mm_table( 'variants' );
	$wpdb->query( 'START TRANSACTION' );
	$r1 = $wpdb->query( $wpdb->prepare( 'DELETE x FROM ' . mm_table( 'movements' ) . " x JOIN $vt v ON v.id=x.variant_id WHERE v.material_id=%d", $material_id ) );
	$r2 = $wpdb->delete( $vt, array( 'material_id' => $material_id ), array( '%d' ) );
	$r3 = $wpdb->delete( mm_table( 'materials' ), array( 'id' => $material_id ), array( '%d' ) );
	if ( false === $r1 || false === $r2 || false === $r3 ) {
		$wpdb->query( 'ROLLBACK' );
		return new WP_Error( 'mm_db', 'Изтриването не успя.' );
	}
	$wpdb->query( 'COMMIT' );
	return true;
}
