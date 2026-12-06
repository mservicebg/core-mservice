<?php
/**
 * Hans (hansbg.com, „ХАНС ЕООД“): импорт от PDF на количката (hansbg.com/cart.html -> Печат -> „Запази като PDF“).
 * Редът е артикул + атрибути (цвят, размер, опаковка). Атрибутите са в отделни прозрачни блокове (форми) в PDF-а,
 * затова се четат от MM_Pdf_Text::runs() в реда на изрисуване: име -> брой -> цена -> сума -> атрибути.
 * Цените в количката на Hans са С ДДС (потвърдено от потребителя; „Сума нето“ е равна на „Общо“). Затова НЯМА
 * надценяване с 20%: сумата на реда е крайната. Ако някога станат без ДДС, сменете PRICES_INCL_VAT на false.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MM_Hans {
	const VAT = 20;
	const PRICES_INCL_VAT = true;

	private static function num( $s ) {
		return (float) str_replace( ',', '', (string) $s );
	}

	private static function money( $s ) {
		return preg_match( '/^\s*€\s*([\d.,]+)\s*$/u', (string) $s, $m ) ? self::num( $m[1] ) : null;
	}

	private static function clean( $s ) {
		return trim( preg_replace( '/\s+/u', ' ', (string) $s ) );
	}

	private static function slug( $s ) {
		return trim( preg_replace( '/[^\p{L}\p{N}]+/u', '-', mb_strtolower( (string) $s ) ), '-' );
	}

	/** „Цвят - СИВ“ -> array( 'Цвят', 'СИВ' ). Без „ - “ целият текст е стойност. */
	public static function split_attr( $text ) {
		$text = self::clean( $text );
		$pos  = strpos( $text, ' - ' );
		return false === $pos ? array( '', $text ) : array( trim( substr( $text, 0, $pos ) ), trim( substr( $text, $pos + 3 ) ) );
	}

	/** Ред: име + атрибути. Опаковка „НА БРОЙ“ е по подразбиране и не влиза в кода/етикета. */
	public static function row( $name, array $attrs, $qty, $net_total ) {
		$name   = self::clean( $name );
		$values = array();
		foreach ( $attrs as $at ) {
			list( $label, $value ) = self::split_attr( $at );
			if ( '' === $value || ( false !== mb_stripos( $label, 'кашон' ) && 'на брой' === mb_strtolower( $value ) ) ) {
				continue;
			}
			$values[] = $value;
		}
		$label = implode( ' / ', $values );
		$code  = mb_strtoupper( self::slug( $name ) . ( $values ? '/' . self::slug( implode( '/', $values ) ) : '' ) );
		if ( mb_strlen( $code ) > 60 ) { // полето е 60 знака: кратко + отпечатък, за да остане уникален
			$code = mb_substr( $code, 0, 51 ) . '~' . substr( md5( $code ), 0, 8 );
		}
		$gross = self::PRICES_INCL_VAT ? round( $net_total, 2 ) : round( $net_total * ( 1 + self::VAT / 100 ), 2 );
		$vat   = round( $gross - $gross / ( 1 + self::VAT / 100 ), 2 );
		$excl  = $gross - $vat;
		return array(
			'model'    => mb_substr( $name, 0, 190 ),
			'code'     => $code,
			'color'    => $label,
			'qty'      => $qty,
			'listed'   => number_format( $excl / $qty, 4, '.', '' ),
			'discount' => '0',
			'vat'      => number_format( $vat, 2, '.', '' ),
			'total'    => $gross,
			'price'    => number_format( $gross / $qty, 6, '.', '' ),
			'cslug'    => self::slug( $label ),
			'title'    => $name,
		);
	}

	/**
	 * @param array[] $runs блокове в ред на изрисуване (MM_Pdf_Text::runs, всички страници слепени): array( text, size, x, y, form )
	 * @param string[] $images base64 снимки по реда на редовете (по желание)
	 */
	public static function parse_runs( array $runs, array $images = array() ) {
		$date = '';
		$mon  = '';
		$net  = null;
		$rows = array();
		$cur  = null; // ред, на който още се събират атрибути
		$name = array();
		$qty  = null;
		$unit = null;
		$on   = false;
		$prev_label = '';
		foreach ( $runs as $r ) {
			$t = self::clean( $r[0] );
			if ( '' === $t ) {
				continue;
			}
			if ( '' === $date && preg_match( '~^(\d{1,2})/(\d{1,2})/(\d{2}),\s*(\d{1,2}):(\d{2})\s*(AM|PM)$~', $t, $d ) ) {
				$h    = ( (int) $d[4] % 12 ) + ( 'PM' === $d[6] ? 12 : 0 );
				$date = sprintf( '%04d-%02d-%02d', 2000 + (int) $d[3], $d[1], $d[2] );
				$mon  = sprintf( '%02d.%02d.%04d %02d:%02d', $d[2], $d[1], 2000 + (int) $d[3], $h, $d[5] );
				continue;
			}
			if ( 'нето:' === mb_strtolower( $t ) ) {
				$prev_label = 'net';
				continue;
			}
			if ( 'net' === $prev_label && null !== self::money( $t ) ) {
				$net        = self::money( $t );
				$prev_label = '';
				continue;
			}
			if ( ! $on ) { // редовете започват след пътечката „Начало > Виж Количка“ (дребен шрифт)
				if ( 'Виж Количка' === $t && (float) $r[1] < 12 ) {
					$on = true;
				}
				continue;
			}
			if ( 'Виж Количка' === $t && (float) $r[1] >= 12 ) {
				$on = false; // голям бутон след таблицата
				continue;
			}
			if ( (int) $r[4] > 0 ) { // атрибут (блок във форма) към последния завършен ред
				if ( null === $cur ) {
					throw new RuntimeException( 'Атрибут без артикул: „' . $t . '“.' );
				}
				$cur['attr_lines'][ (int) $r[4] ][] = $t;
				continue;
			}
			if ( (float) $r[1] < 12 ) { // колонтитули на страницата
				continue;
			}
			if ( null === $qty && preg_match( '/^\d{1,4}$/', $t ) && $name && (float) $r[2] > 200 ) {
				$qty = (int) $t;
				continue;
			}
			if ( null !== $qty && null === $unit && null !== self::money( $t ) ) {
				$unit = self::money( $t );
				continue;
			}
			if ( null !== $qty && null !== $unit && null !== self::money( $t ) ) {
				if ( null !== $cur ) {
					$rows[] = $cur;
				}
				$cur  = array( 'name' => implode( ' ', $name ), 'qty' => $qty, 'unit' => $unit, 'total' => self::money( $t ), 'attr_lines' => array() );
				$name = array();
				$qty  = null;
				$unit = null;
				continue;
			}
			if ( null !== $qty ) {
				throw new RuntimeException( 'Неочакван текст след броя: „' . $t . '“. Запази целия PDF от hansbg.com/cart.html.' );
			}
			if ( null !== $cur ) { // начало на следващ артикул: предишният е готов
				$rows[] = $cur;
				$cur    = null;
			}
			$name[] = $t;
		}
		if ( null !== $cur ) {
			$rows[] = $cur;
		}
		if ( $name || null !== $qty ) {
			throw new RuntimeException( 'Последният артикул е непълен. Запази ВСИЧКИ страници на PDF-а.' );
		}
		if ( ! $rows ) {
			throw new RuntimeException( 'Не са намерени редове с продукти. Нужен е PDF от hansbg.com/cart.html („Виж Количка“).' );
		}
		if ( null === $net ) {
			throw new RuntimeException( 'Не е намерена „Сума нето“ на количката. Запази ВСИЧКИ страници.' );
		}
		if ( count( $rows ) > 300 ) {
			throw new RuntimeException( 'Твърде много редове.' );
		}

		$out   = array();
		$sum   = 0.0;
		$with  = count( $images ) === count( $rows );
		foreach ( $rows as $i => $c ) {
			if ( $c['qty'] < 1 || $c['total'] <= 0 || abs( $c['unit'] * $c['qty'] - $c['total'] ) > 0.05 ) {
				throw new RuntimeException( 'Невалиден ред (цена × брой не дава сумата): ' . $c['name'] );
			}
			$attrs = array();
			foreach ( $c['attr_lines'] as $lines ) {
				$attrs[] = implode( ' ', $lines );
			}
			$sum += $c['total'];
			$row  = self::row( $c['name'], $attrs, $c['qty'], $c['total'] );
			if ( $with ) {
				$row['embedded'] = $images[ $i ];
			}
			$code = $row['code'];
			if ( isset( $out[ $code ] ) ) { // един и същ артикул два пъти: сборува се
				$keep = isset( $out[ $code ]['embedded'] ) ? $out[ $code ]['embedded'] : null;
				$out[ $code ] = MM_Promostars::merge( $out[ $code ], $row );
				if ( null !== $keep ) {
					$out[ $code ]['embedded'] = $keep;
				}
				continue;
			}
			$out[ $code ] = $row;
		}
		if ( abs( $sum - $net ) > 0.01 ) {
			throw new RuntimeException( 'Сумата на редовете (' . number_format( $sum, 2 ) . ') не съвпада с „Сума нето“ на количката (' . number_format( $net, 2 ) . '). Нищо не е импортирано.' );
		}
		$out = array_values( $out );
		return array(
			'order'     => '' !== $mon ? $mon : 'количка',
			'date'      => $date,
			'rows'      => $out,
			'sum'       => round( array_sum( array_column( $out, 'total' ) ), 2 ),
			'grand'     => number_format( self::PRICES_INCL_VAT ? round( $net, 2 ) : round( $net * ( 1 + self::VAT / 100 ), 2 ), 2, '.', '' ),
			'images_ok' => $with,
		);
	}

	public static function runs_of( $file ) {
		$all = array();
		foreach ( MM_Pdf_Text::runs( $file ) as $page ) {
			$all = array_merge( $all, $page );
		}
		return $all;
	}
}

function mm_hans_cart_read( $file ) {
	$images = array();
	try {
		foreach ( MM_Pdf_Text::images( $file, false ) as $pg ) {
			$images = array_merge( $images, $pg );
		}
	} catch ( Throwable $e ) {
		$images = array(); // снимките не са задължителни
	}
	return MM_Hans::parse_runs( MM_Hans::runs_of( $file ), $images );
}

/** Разпознаване по съдържание: количка на hansbg.com. */
function mm_hans_detect( $file ) {
	try {
		$t = implode( ' ', MM_Pdf_Text::pages( $file ) );
	} catch ( Throwable $e ) {
		return false;
	}
	return false !== stripos( $t, 'hansbg.com' ) || false !== mb_stripos( $t, 'ХАНС ЕООД' );
}
