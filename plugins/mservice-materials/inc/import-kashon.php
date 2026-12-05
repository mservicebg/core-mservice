<?php
/**
 * КашонБГ (kashon.bg): импорт от PDF на поръчка („Моят акаунт“ → Поръчки → страница на поръчката → Печат → „Запази като PDF“).
 * Цените в поръчката са С ДДС. Стоката е на пакети/стекове („20 броя в стек“): тук редът се превръща в БРОЙКИ
 * (бр. = пакети × размер на пакета; цена на бройка = цена на пакет / размер), защото така се влага в продукт.
 * Кодът на варианта е баркодът на сайта (BF-…). Адресът, фактурата и проследяването от страницата се игнорират и не се пазят.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MM_Kashon {
	const VAT = 20;

	/** „1 234,56“ / „1.234,56“ / „56,16“ / „56.16“ -> float. */
	public static function num( $s ) {
		$s = str_replace( array( ' ', "\xc2\xa0" ), '', (string) $s );
		if ( false !== strpos( $s, ',' ) ) {
			$s = str_replace( '.', '', $s );
			$s = str_replace( ',', '.', $s );
		}
		return (float) $s;
	}

	/** Брой в пакет: атрибут „Пакет / стек“ / „Количество“, после „(N броя в стек)“ в името, после „N бр“ в SKU. */
	public static function pack_size( $name, $sku, $attr ) {
		if ( preg_match( '/(?:Пакет\s*\/\s*стек|Количество)\s*:\s*(\d{1,4})\s*(?:броя|бр)/u', $attr, $m ) ) {
			return (int) $m[1];
		}
		if ( preg_match( '/\(\s*(\d{1,4})\s*(?:броя|бр)\.?\s*в\s*стек/u', $name, $m ) ) {
			return (int) $m[1];
		}
		if ( preg_match_all( '/(\d{1,4})\s*(?:броя|бр)\b/u', $sku, $m ) ) {
			return (int) end( $m[1] );
		}
		return 1;
	}

	/**
	 * @param array[] $runs блокове по ред (MM_Pdf_Text::runs, всички страници слепени): array( text, size, x, y, form )
	 * @param string[] $images base64 снимки по реда на редовете (по желание)
	 */
	public static function parse_runs( array $runs, array $images = array() ) {
		$head  = array();
		$items = array();
		$cur   = null;
		$on    = false;
		foreach ( $runs as $r ) {
			$t = trim( preg_replace( '/\s+/u', ' ', (string) $r[0] ) );
			if ( ! preg_match( '/[\p{L}\p{N}]/u', $t ) || (float) $r[1] < 12.5 ) { // празни/икони и колонтитули на страницата
				continue;
			}
			if ( 'Повтори поръчката' === $t || ( $on && 0 === strpos( $t, 'гр. ' ) ) ) {
				break; // след това е долната част на сайта
			}
			$is_name = abs( (float) $r[1] - 13.3 ) < 0.6 && ! preg_match( '/^(Sku|Баркод):/u', $t );
			if ( $is_name ) {
				if ( null !== $cur && '' === $cur['body'] ) {
					$cur['name'] .= ' ' . $t; // име на няколко реда
				} else {
					if ( null !== $cur ) {
						$items[] = $cur;
					}
					$cur = array( 'name' => $t, 'body' => '' );
				}
				$on = true;
				continue;
			}
			if ( null === $cur ) {
				$head[] = $t;
			} else {
				$cur['body'] .= ' ' . $t;
			}
		}
		if ( null !== $cur ) {
			$items[] = $cur;
		}
		$h = implode( ' ', $head );
		if ( ! $items ) {
			throw new RuntimeException( 'Не са намерени продукти. Нужен е PDF на страницата на поръчката от kashon.bg (с „Sku“ и „Баркод“).' );
		}
		if ( ! preg_match( '/Междинна\s+сума\s+([\d.,\s]+?)\s*€/u', $h, $sub ) ) {
			throw new RuntimeException( 'Не е намерена „Междинна сума“. Запази ВСИЧКИ страници на поръчката.' );
		}
		$subtotal = self::num( $sub[1] );
		$ship     = 0.0;
		if ( preg_match( '/Доставка:\s*.*?([\d.,]+)\s*€/u', $h, $sh ) ) {
			$ship = self::num( $sh[1] );
		}
		$grand = null;
		if ( preg_match( '/Общо\s+([\d.,\s]+?)\s*€/u', $h, $gr ) ) {
			$grand = self::num( $gr[1] );
		}
		$date = '';
		if ( preg_match( '/(\d{2})\.(\d{2})\.(\d{4})/', $h, $d ) ) {
			$date = $d[3] . '-' . $d[2] . '-' . $d[1];
		}
		$order = '';
		foreach ( $runs as $r ) {
			if ( preg_match( '~/order-view/(\d+)~', (string) $r[0], $o ) ) {
				$order = $o[1];
				break;
			}
		}

		$rows = array();
		$sum  = 0.0;
		$with = count( $images ) === count( $items );
		foreach ( $items as $i => $it ) {
			$b = $it['body'];
			if ( ! preg_match( '/Баркод:\s*(\S+)/u', $b, $bc ) ) {
				throw new RuntimeException( 'Няма баркод за „' . $it['name'] . '“.' );
			}
			$sku = preg_match( '/Sku:\s*(.*?)\s*Баркод:/u', $b, $sk ) ? trim( $sk[1] ) : '';
			if ( ! preg_match( '/(\d{1,5})\s*x\s*([\d.,]+)\s*€/u', $b, $qp ) ) {
				throw new RuntimeException( 'Няма брой и цена за „' . $it['name'] . '“.' );
			}
			$stacks = (int) $qp[1];
			$unit   = self::num( $qp[2] );
			preg_match_all( '/([\d.,]+)\s*€\s*(?:\/\s*)?[\d.,]+\s*лв/u', $b, $mm );
			if ( count( $mm[1] ) < 2 ) {
				throw new RuntimeException( 'Няма сума на реда за „' . $it['name'] . '“. Запази ВСИЧКИ страници.' );
			}
			$total = self::num( end( $mm[1] ) );
			if ( $stacks < 1 || $unit <= 0 || abs( $unit * $stacks - $total ) > 0.011 ) {
				throw new RuntimeException( 'Невалиден ред (цена × брой не дава сумата): ' . $it['name'] );
			}
			$color = preg_match( '/Цвят:\s*(.*?)\s*(?:Пакет\s*\/\s*стек:|Количество:|Файл\s*\d*:|\d{1,5}\s*x\s|Тегло:|$)/u', $b, $cm ) ? trim( $cm[1] ) : '';
			$pack  = self::pack_size( $it['name'], $sku, $b );
			$pcs   = $stacks * $pack;
			$vat   = round( $total - $total / ( 1 + self::VAT / 100 ), 2 );
			$net   = $total - $vat;
			$label = trim( $color . ( $pack > 1 ? ( '' !== $color ? ' · ' : '' ) . $pack . ' бр/стек' : '' ) );
			$sum  += $total;
			$row   = array(
				'model'    => mb_substr( $it['name'], 0, 190 ),
				'code'     => mb_substr( $bc[1], 0, 60 ),
				'color'    => $label,
				'qty'      => $pcs,
				'listed'   => number_format( $net / $pcs, 4, '.', '' ),
				'discount' => '0',
				'vat'      => number_format( $vat, 2, '.', '' ),
				'total'    => $total,
				'price'    => number_format( $total / $pcs, 6, '.', '' ),
				'cslug'    => '',
				'title'    => $it['name'],
				'pack'     => $pack,
			);
			if ( $with ) {
				$row['embedded'] = $images[ $i ];
			}
			if ( isset( $rows[ $row['code'] ] ) ) {
				$keep = isset( $rows[ $row['code'] ]['embedded'] ) ? $rows[ $row['code'] ]['embedded'] : null;
				$rows[ $row['code'] ] = MM_Promostars::merge( $rows[ $row['code'] ], $row );
				if ( null !== $keep ) {
					$rows[ $row['code'] ]['embedded'] = $keep;
				}
				continue;
			}
			$rows[ $row['code'] ] = $row;
		}
		if ( abs( $sum - $subtotal ) > 0.011 ) {
			throw new RuntimeException( 'Сумата на редовете (' . number_format( $sum, 2 ) . ') не съвпада с „Междинна сума“ (' . number_format( $subtotal, 2 ) . '). Нищо не е импортирано.' );
		}
		if ( null !== $grand && abs( $subtotal + $ship - $grand ) > 0.011 ) {
			throw new RuntimeException( 'Междинна сума + доставка (' . number_format( $subtotal + $ship, 2 ) . ') не е равно на „Общо“ (' . number_format( $grand, 2 ) . '). Нищо не е импортирано.' );
		}
		return array(
			'order'     => '' !== $order ? $order : ( '' !== $date ? $date : 'поръчка' ),
			'date'      => $date,
			'rows'      => array_values( $rows ),
			'sum'       => round( array_sum( array_column( $rows, 'total' ) ), 2 ),
			'grand'     => number_format( $subtotal, 2, '.', '' ),
			'ship'      => number_format( $ship, 2, '.', '' ),
			'images_ok' => $with,
		);
	}
}

function mm_kashon_read( $file ) {
	$runs = array();
	foreach ( MM_Pdf_Text::runs( $file ) as $page ) {
		$runs = array_merge( $runs, $page );
	}
	$images = array();
	try {
		foreach ( MM_Pdf_Text::images( $file, false, array( 'flate' => true, 'max_side' => 200 ) ) as $pg ) {
			$images = array_merge( $images, $pg );
		}
	} catch ( Throwable $e ) {
		$images = array(); // снимките не са задължителни
	}
	return MM_Kashon::parse_runs( $runs, $images );
}

/** Разпознаване по съдържание: страница на поръчка от kashon.bg. */
function mm_kashon_detect( $file ) {
	try {
		$t = implode( ' ', MM_Pdf_Text::pages( $file ) );
	} catch ( Throwable $e ) {
		return false;
	}
	return false !== stripos( $t, 'kashon.bg' ) && false !== mb_stripos( $t, 'Баркод' );
}
