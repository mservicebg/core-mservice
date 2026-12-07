<?php
/**
 * Връзка Финанси → Материали: при изтриване на разход се изтриват и движенията, които са го породили.
 * Вариант без останали движения (и непотребен в готов продукт) се изтрива; материал без варианти – също.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'mf_entry_delete_preview', 'mm_fin_preview', 10, 2 );
add_filter( 'mf_entry_delete_run', 'mm_fin_run', 10, 2 );

/** Движенията, породени от финансовия запис (масив от обекти) или празен масив. */
function mm_fin_entry_movements( $e ) {
	global $wpdb;
	$mv  = mm_table( 'movements' );
	$src = (string) $e->source;
	$ref = (string) $e->source_ref;
	if ( 'move' === $src && preg_match( '/^mv-(\d+)$/', $ref, $m ) ) {
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $mv WHERE id=%d", (int) $m[1] ) );
	}
	if ( 0 === strpos( $src, 'import-' ) && function_exists( 'mm_importers' ) ) {
		if ( '-ship' === substr( $ref, -5 ) ) {
			return array(); // транспортът няма движения
		}
		$reg = mm_importers();
		$key = substr( $src, 7 );
		if ( ! isset( $reg[ $key ] ) ) {
			return array();
		}
		$order = preg_replace( '/-[0-9a-f]{8}$/', '', $ref );
		$doc   = mb_substr( $reg[ $key ]['title'] . ' #' . $order, 0, 120 );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $mv WHERE source='import' AND doc_ref=%s", $doc ) );
	}
	if ( 'scan' === $src && '' !== $ref ) {
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $mv WHERE source='scan' AND note LIKE %s", '%#' . $wpdb->esc_like( $ref ) ) );
	}
	return array();
}

function mm_fin_variant_in_products( $vid ) {
	global $wpdb;
	if ( ! function_exists( 'pr_table' ) ) {
		return false;
	}
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . pr_table( 'product_lines' ) . " WHERE kind='variant' AND ref_id=%d", (int) $vid ) ) > 0;
}

/** Какво ще се случи: брой движения, варианти и материали. */
function mm_fin_plan( $e ) {
	global $wpdb;
	$rows = mm_fin_entry_movements( $e );
	$plan = array( 'moves' => array(), 'del_var' => array(), 'keep_var' => array(), 'del_mat' => array() );
	if ( ! $rows ) {
		return $plan;
	}
	$mv = mm_table( 'movements' );
	$vt = mm_table( 'variants' );
	$by = array();
	foreach ( $rows as $r ) {
		$plan['moves'][]           = (int) $r->id;
		$by[ (int) $r->variant_id ][] = (int) $r->id;
	}
	$mats = array();
	foreach ( $by as $vid => $ids ) {
		$left = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $mv WHERE variant_id=%d AND id NOT IN (" . implode( ',', array_map( 'intval', $ids ) ) . ')', $vid ) );
		$mid  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT material_id FROM $vt WHERE id=%d", $vid ) );
		if ( 0 === $left && ! mm_fin_variant_in_products( $vid ) ) {
			$plan['del_var'][ $vid ] = $mid;
		} else {
			$plan['keep_var'][ $vid ] = $mid;
		}
		$mats[ $mid ] = true;
	}
	foreach ( array_keys( $mats ) as $mid ) {
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $vt WHERE material_id=%d", $mid ) );
		$gone  = count( array_filter( $plan['del_var'], function ( $m ) use ( $mid ) {
			return (int) $m === (int) $mid;
		} ) );
		if ( $mid && $total > 0 && $gone === $total ) {
			$plan['del_mat'][] = $mid;
		}
	}
	return $plan;
}

function mm_fin_preview( $lines, $e ) {
	$p = mm_fin_plan( $e );
	if ( ! $p['moves'] ) {
		return $lines;
	}
	$lines[] = 'Движения на склад за изтриване: ' . count( $p['moves'] ) . '.';
	if ( $p['del_var'] ) {
		$lines[] = 'Варианти без други движения, които се изтриват: ' . count( $p['del_var'] ) . '.';
	}
	if ( $p['del_mat'] ) {
		$lines[] = 'Материали, които се изтриват изцяло: ' . count( $p['del_mat'] ) . '.';
	}
	if ( $p['keep_var'] ) {
		$lines[] = 'Варианти, които остават (имат други движения или са в готов продукт), с преизчислен остатък: ' . count( $p['keep_var'] ) . '.';
	}
	return $lines;
}

/** Преизчислява остатъка и средната цена на вариант от оставащите му движения. */
function mm_fin_recalc_variant( $vid ) {
	global $wpdb;
	$mv    = mm_table( 'movements' );
	$stock = 0.0;
	$avg   = 0.0;
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $mv WHERE variant_id=%d ORDER BY id ASC", (int) $vid ) ) as $r ) {
		$q = (float) $r->qty;
		if ( 'in' === $r->type ) {
			$x = mm_apply_movement( 'in', $stock, $avg, abs( $q ), (float) $r->unit_cost );
		} elseif ( 'out' === $r->type ) {
			$x = mm_apply_movement( 'out', $stock, $avg, abs( $q ), null );
		} else {
			$x = mm_apply_movement( 'adjust', $stock, $avg, (float) $r->qty_after, (float) $r->unit_cost );
		}
		if ( $x['ok'] ) {
			$stock = $x['stock'];
			$avg   = $x['avg'];
		} else {
			$stock = max( 0.0, round( $stock + $q, 4 ) );
		}
	}
	return false !== $wpdb->update( mm_table( 'variants' ), array( 'stock_qty' => mm_dec( $stock ), 'avg_cost' => mm_dec( $avg, 6 ) ), array( 'id' => (int) $vid ), array( '%s', '%s' ), array( '%d' ) );
}

/** Изпълнение: връща текст за съобщението или WP_Error (нищо не е променено). */
function mm_fin_run( $res, $e ) {
	global $wpdb;
	$p = mm_fin_plan( $e );
	if ( ! $p['moves'] ) {
		return $res;
	}
	$mv = mm_table( 'movements' );
	$vt = mm_table( 'variants' );
	$wpdb->query( 'START TRANSACTION' );
	$ok = false !== $wpdb->query( "DELETE FROM $mv WHERE id IN (" . implode( ',', array_map( 'intval', $p['moves'] ) ) . ')' );
	foreach ( array_keys( $p['del_var'] ) as $vid ) {
		$ok = $ok && false !== $wpdb->delete( $vt, array( 'id' => (int) $vid ), array( '%d' ) );
	}
	foreach ( $p['del_mat'] as $mid ) {
		$ok = $ok && false !== $wpdb->delete( mm_table( 'materials' ), array( 'id' => (int) $mid ), array( '%d' ) );
	}
	foreach ( array_keys( $p['keep_var'] ) as $vid ) {
		$ok = $ok && mm_fin_recalc_variant( $vid );
	}
	if ( ! $ok ) {
		$wpdb->query( 'ROLLBACK' );
		return new WP_Error( 'mm_fx', 'Неуспешно.' );
	}
	$wpdb->query( 'COMMIT' );
	return 'Изтрити движения: ' . count( $p['moves'] ) . ', варианти: ' . count( $p['del_var'] ) . ', материали: ' . count( $p['del_mat'] ) . '.';
}
