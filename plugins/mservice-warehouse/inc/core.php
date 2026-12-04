<?php
/**
 * Данни и помощни функции на склада.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function wh_table( $name ) {
	global $wpdb;
	return $wpdb->prefix . 'wh_' . $name;
}

function wh_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$cc = $wpdb->get_charset_collate();
	$l  = wh_table( 'locations' );
	$i  = wh_table( 'items' );
	dbDelta( "CREATE TABLE $l (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
  kind varchar(10) NOT NULL DEFAULT 'other',
  name varchar(190) NOT NULL,
  note text NULL,
  photo_id bigint(20) unsigned NOT NULL DEFAULT 0,
  active tinyint(1) NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY parent_id (parent_id)
) ENGINE=InnoDB $cc;" );
	dbDelta( "CREATE TABLE $i (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  location_id bigint(20) unsigned NOT NULL,
  variant_id bigint(20) unsigned NOT NULL DEFAULT 0,
  name varchar(190) NOT NULL DEFAULT '',
  qty decimal(18,4) NULL DEFAULT NULL,
  unit varchar(20) NOT NULL DEFAULT '',
  note text NULL,
  photo_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY location_id (location_id),
  KEY variant_id (variant_id)
) ENGINE=InnoDB $cc;" );
	update_option( 'wh_db_version', WH_DB_VERSION, false );
}

function wh_maybe_upgrade() {
	if ( get_option( 'wh_db_version' ) !== WH_DB_VERSION ) {
		wh_install();
	}
}

function wh_kinds() {
	return array(
		'place' => 'Място (помещение)',
		'rack'  => 'Стелаж',
		'shelf' => 'Рафт',
		'box'   => 'Кутия',
		'other' => 'Друго',
	);
}

function wh_url( $screen = 'browse', array $args = array() ) {
	$base = function_exists( 'mfd_url' ) ? mfd_url( 'warehouse', $screen ) : home_url( '/app/warehouse/' . $screen . '/' );
	return $args ? add_query_arg( $args, $base ) : $base;
}

/** Адрес, който е в QR кода на етикета: екран с избор „Виж / Добави / Камера“. */
function wh_scan_url( $id ) {
	return wh_url( 'scan', array( 'wh' => (int) $id ) );
}

function wh_loc_code( $id ) {
	return 'WH' . str_pad( (string) (int) $id, 6, '0', STR_PAD_LEFT );
}

/** Всички локации (малък брой): id => ред. Кеш за заявката. */
function wh_locations_all( $refresh = false ) {
	global $wpdb;
	static $cache = null;
	if ( null === $cache || $refresh ) {
		$cache = array();
		foreach ( (array) $wpdb->get_results( 'SELECT * FROM ' . wh_table( 'locations' ) . ' ORDER BY name' ) as $r ) {
			$cache[ (int) $r->id ] = $r;
		}
		// Естествена подредба: А1, А2, … А10 (не А1, А10, А2).
		uasort( $cache, function ( $a, $b ) {
			return strnatcasecmp( $a->name, $b->name );
		} );
	}
	return $cache;
}

/** Път от корена до локацията (масив от редове). Защитено срещу цикли. */
function wh_path( $id, $all = null ) {
	$all  = null === $all ? wh_locations_all() : $all;
	$out  = array();
	$seen = array();
	$id   = (int) $id;
	while ( $id && isset( $all[ $id ] ) && ! isset( $seen[ $id ] ) && count( $out ) < 12 ) {
		$seen[ $id ] = true;
		array_unshift( $out, $all[ $id ] );
		$id = (int) $all[ $id ]->parent_id;
	}
	return $out;
}

function wh_path_text( $id, $all = null ) {
	return implode( ' › ', array_map( function ( $r ) {
		return $r->name;
	}, wh_path( $id, $all ) ) );
}

/** Път само на родителите (без самата локация): за етикета, където името вече е заглавие. */
function wh_parent_path_text( $id, $all = null ) {
	$path = wh_path( $id, $all );
	array_pop( $path );
	return implode( ' › ', array_map( function ( $r ) {
		return $r->name;
	}, $path ) );
}

/** Всички наследници на локация (за да не се премества в собствен клон). */
function wh_descendants( $id, $all = null ) {
	$all = null === $all ? wh_locations_all() : $all;
	$out = array();
	$q   = array( (int) $id );
	while ( $q ) {
		$cur = array_shift( $q );
		foreach ( $all as $r ) {
			if ( (int) $r->parent_id === $cur && ! isset( $out[ (int) $r->id ] ) ) {
				$out[ (int) $r->id ] = true;
				$q[]                 = (int) $r->id;
			}
		}
	}
	return array_keys( $out );
}

function wh_has_materials() {
	return function_exists( 'mm_table' );
}

/** Връзка към материал по SKU (само ако плъгинът Материали е активен). */
function wh_variant_by_sku( $sku ) {
	global $wpdb;
	if ( ! wh_has_materials() || '' === $sku ) {
		return null;
	}
	return $wpdb->get_row( $wpdb->prepare( 'SELECT v.id, v.label, v.sku, m.name, m.base_unit FROM ' . mm_table( 'variants' ) . ' v JOIN ' . mm_table( 'materials' ) . ' m ON m.id=v.material_id WHERE v.sku=%s LIMIT 1', $sku ) );
}

function wh_items_in( $location_id ) {
	global $wpdb;
	$i = wh_table( 'items' );
	if ( wh_has_materials() ) {
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT i.*, v.sku AS v_sku, v.label AS v_label, m.name AS m_name, m.base_unit AS m_unit FROM ' . $i . ' i LEFT JOIN ' . mm_table( 'variants' ) . ' v ON v.id=i.variant_id LEFT JOIN ' . mm_table( 'materials' ) . ' m ON m.id=v.material_id WHERE i.location_id=%d ORDER BY i.id DESC', (int) $location_id ) );
	}
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT i.* FROM $i i WHERE i.location_id=%d ORDER BY i.id DESC", (int) $location_id ) );
}

/** Къде стоят вариантите (variant_id => [[location_id, qty, unit], ...]); една заявка. */
function wh_places_map( array $variant_ids ) {
	global $wpdb;
	$ids = array_values( array_filter( array_map( 'intval', $variant_ids ) ) );
	if ( ! $ids ) {
		return array();
	}
	$rows = (array) $wpdb->get_results( 'SELECT variant_id, location_id, qty, unit FROM ' . wh_table( 'items' ) . ' WHERE variant_id IN (' . implode( ',', $ids ) . ') ORDER BY id' );
	$out  = array();
	foreach ( $rows as $r ) {
		$out[ (int) $r->variant_id ][] = array( (int) $r->location_id, null === $r->qty ? null : (float) $r->qty, (string) $r->unit );
	}
	return $out;
}

/** Слага (добавя към) материал в локация. Връща false при грешка в базата. */
function wh_place_variant( $variant_id, $location_id, $qty, $unit = '' ) {
	global $wpdb;
	$t   = wh_table( 'items' );
	$ex  = $wpdb->get_row( $wpdb->prepare( "SELECT id, qty FROM $t WHERE location_id=%d AND variant_id=%d LIMIT 1", (int) $location_id, (int) $variant_id ) );
	if ( $ex ) {
		$new = (float) $ex->qty + (float) $qty;
		return false !== $wpdb->update( $t, array( 'qty' => number_format( $new, 4, '.', '' ) ), array( 'id' => (int) $ex->id ) );
	}
	return false !== $wpdb->insert( $t, array(
		'location_id' => (int) $location_id,
		'variant_id'  => (int) $variant_id,
		'name'        => '',
		'qty'         => number_format( (float) $qty, 4, '.', '' ),
		'unit'        => mb_substr( (string) $unit, 0, 20 ),
		'note'        => '',
		'photo_id'    => 0,
		'created_at'  => current_time( 'mysql' ),
	) );
}

function wh_upload_photo( $field ) {
	if ( empty( $_FILES[ $field ]['name'] ) ) {
		return 0;
	}
	$f = $_FILES[ $field ];
	if ( ! empty( $f['error'] ) || (int) $f['size'] > 10 * MB_IN_BYTES ) {
		return null;
	}
	$mimes = array( 'jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp' );
	$check = wp_check_filetype_and_ext( $f['tmp_name'], $f['name'], $mimes );
	if ( empty( $check['type'] ) ) {
		return null;
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	$id = media_handle_upload( $field, 0, array(), array( 'test_form' => false, 'mimes' => $mimes ) );
	return is_wp_error( $id ) ? null : (int) $id;
}

function wh_thumb( $photo_id, $alt = '' ) {
	$photo_id = (int) $photo_id;
	$thumb    = $photo_id ? wp_get_attachment_image_url( $photo_id, 'thumbnail' ) : '';
	$full     = $photo_id ? wp_get_attachment_image_url( $photo_id, 'large' ) : '';
	if ( ! $thumb || ! $full ) {
		return '<span class="mm-nophoto" aria-hidden="true">▤</span>';
	}
	return '<a href="' . esc_url( $full ) . '" class="mm-zoom" aria-label="Увеличи снимката"><img src="' . esc_url( $thumb ) . '" alt="' . esc_attr( $alt ) . '" loading="lazy" width="48" height="48"></a>';
}
