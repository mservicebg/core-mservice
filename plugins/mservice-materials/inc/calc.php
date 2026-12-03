<?php
/**
 * Чисти изчисления, без достъп до базата: ДДС, средна цена, движения, SKU, стойност.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** "1,5" или "1 234.50" става число; невалидно е null. */
function mm_parse_decimal( $v ) {
	$v = str_replace( array( ' ', "\xc2\xa0" ), '', trim( (string) $v ) );
	$v = str_replace( ',', '.', $v );
	return is_numeric( $v ) ? (float) $v : null;
}

/** Низ за запис в десетична колона, без научен запис. */
function mm_dec( $v, $decimals = 4 ) {
	return number_format( (float) $v, $decimals, '.', '' );
}

/** @return array{net:float,vat:float,gross:float} */
function mm_prices( $price, $entered_with_vat, $vat_rate ) {
	$k = 1 + ( (float) $vat_rate / 100 );
	if ( $entered_with_vat ) {
		$gross = (float) $price;
		$net   = $gross / $k;
	} else {
		$net   = (float) $price;
		$gross = $net * $k;
	}
	return array(
		'net'   => round( $net, 4 ),
		'vat'   => round( $gross - $net, 4 ),
		'gross' => round( $gross, 4 ),
	);
}

/** Цена на базова единица (брутна), или null при невалиден размер. */
function mm_unit_cost( $purchase_gross, $purchase_size ) {
	return (float) $purchase_size > 0 ? round( (float) $purchase_gross / (float) $purchase_size, 6 ) : null;
}

function mm_avg_cost( $stock, $old_avg, $qty, $cost ) {
	if ( $stock <= 0 ) {
		return round( (float) $cost, 6 );
	}
	return round( ( $stock * $old_avg + $qty * $cost ) / ( $stock + $qty ), 6 );
}

/**
 * Прилага движение върху остатък и средна цена.
 *
 * @param string     $type  in | out | adjust
 * @param float|null $qty   in/out: количество (>0); adjust: нов остатък (>=0)
 * @param float|null $cost  брутна цена на базова единица
 * @return array{ok:bool,error?:string,stock?:float,avg?:float,delta?:float}
 */
function mm_apply_movement( $type, $stock, $avg, $qty, $cost ) {
	if ( null === $qty ) {
		return array( 'ok' => false, 'error' => 'Невалидно количество.' );
	}
	if ( 'in' === $type ) {
		if ( $qty <= 0 ) {
			return array( 'ok' => false, 'error' => 'Количеството трябва да е над 0.' );
		}
		if ( null === $cost || $cost < 0 ) {
			return array( 'ok' => false, 'error' => 'Липсва валидна цена.' );
		}
		return array( 'ok' => true, 'stock' => round( $stock + $qty, 4 ), 'avg' => mm_avg_cost( $stock, $avg, $qty, $cost ), 'delta' => round( $qty, 4 ) );
	}
	if ( 'out' === $type ) {
		if ( $qty <= 0 ) {
			return array( 'ok' => false, 'error' => 'Количеството трябва да е над 0.' );
		}
		if ( $qty > $stock + 0.00005 ) {
			return array( 'ok' => false, 'error' => 'Няма достатъчно количество на склад.' );
		}
		return array( 'ok' => true, 'stock' => round( max( 0, $stock - $qty ), 4 ), 'avg' => $avg, 'delta' => round( -$qty, 4 ) );
	}
	if ( 'adjust' === $type ) {
		if ( $qty < 0 ) {
			return array( 'ok' => false, 'error' => 'Остатъкът не може да е отрицателен.' );
		}
		$new_avg = ( $avg <= 0 && null !== $cost && $cost > 0 ) ? round( $cost, 6 ) : $avg;
		return array( 'ok' => true, 'stock' => round( $qty, 4 ), 'avg' => $new_avg, 'delta' => round( $qty - $stock, 4 ) );
	}
	return array( 'ok' => false, 'error' => 'Непознат вид движение.' );
}

/** Само букви и цифри (всякаква азбука), главни, до $len знака. */
function mm_clean_code( $s, $len = 3 ) {
	$s = preg_replace( '/[^\p{L}\p{N}]/u', '', (string) $s );
	$s = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $s, 'UTF-8' ) : strtoupper( $s );
	return function_exists( 'mb_substr' ) ? mb_substr( $s, 0, $len, 'UTF-8' ) : substr( $s, 0, $len );
}

function mm_sku_base( $category_code, $seq ) {
	return mm_clean_code( $category_code, 6 ) . '-' . sprintf( '%04d', (int) $seq );
}

/** Суфикс от етикета на варианта, уникален сред вече заетите. */
function mm_variant_suffix( $label, array $taken ) {
	$s = mm_clean_code( $label, 3 );
	if ( '' === $s ) {
		$s = 'V';
	}
	$candidate = $s;
	$n         = 2;
	while ( in_array( $candidate, $taken, true ) ) {
		$candidate = $s . $n;
		$n++;
	}
	return $candidate;
}

/**
 * Стойност на склада.
 *
 * @param array $rows всеки с stock, avg, fallback, group
 * @return array{total:float,missing:int,groups:array<string,float>}
 */
function mm_value_rows( array $rows ) {
	$total   = 0.0;
	$missing = 0;
	$groups  = array();
	foreach ( $rows as $r ) {
		$stock = (float) $r['stock'];
		$cost  = (float) $r['avg'] > 0 ? (float) $r['avg'] : (float) $r['fallback'];
		if ( $stock > 0 && $cost <= 0 ) {
			$missing++;
		}
		$val = $stock * $cost;
		$total += $val;
		$g = (string) $r['group'];
		$groups[ $g ] = ( $groups[ $g ] ?? 0.0 ) + $val;
	}
	arsort( $groups );
	return array( 'total' => round( $total, 2 ), 'missing' => $missing, 'groups' => array_map( function ( $v ) {
		return round( $v, 2 );
	}, $groups ) );
}

function mm_money( $v ) {
	return number_format( (float) $v, 2, ',', ' ' ) . ' €';
}

/** Цена на единица: повече знаци за малки стойности (см²). */
function mm_cost_fmt( $v ) {
	$v = (float) $v;
	return number_format( $v, abs( $v ) < 1 ? 4 : 2, ',', ' ' ) . ' €';
}

function mm_qty_fmt( $v ) {
	$s = rtrim( rtrim( number_format( (float) $v, 4, ',', ' ' ), '0' ), ',' );
	return '' === $s ? '0' : $s;
}

/** Автоматичен код на категория от името: 3 букви, при заето се удължава или се слага цифра. */
function mm_unique_code( $name, array $taken ) {
	$clean = preg_replace( '/[^\p{L}\p{N}]/u', '', (string) $name );
	$clean = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $clean, 'UTF-8' ) : strtoupper( $clean );
	$len   = function_exists( 'mb_strlen' ) ? mb_strlen( $clean, 'UTF-8' ) : strlen( $clean );
	$sub   = function ( $n ) use ( $clean ) {
		return function_exists( 'mb_substr' ) ? mb_substr( $clean, 0, $n, 'UTF-8' ) : substr( $clean, 0, $n );
	};
	$taken = array_map( 'strval', $taken );
	$cands = array();
	if ( '' === $clean ) {
		$cands[] = 'КАТ';
	} else {
		for ( $n = min( 3, $len ); $n <= min( 6, $len ); $n++ ) {
			$cands[] = $sub( $n );
		}
	}
	foreach ( $cands as $c ) {
		if ( ! in_array( $c, $taken, true ) ) {
			return $c;
		}
	}
	$base = $cands[0];
	$i = 2;
	while ( in_array( $base . $i, $taken, true ) ) {
		$i++;
	}
	return $base . $i;
}
