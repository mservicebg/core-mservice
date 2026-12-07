<?php
/**
 * Jumbo (e-jumbo.bg): импорт от PDF на КОЛИЧКАТА (e-jumbo.bg → Кошница → Печат → „Запази като PDF“).
 * Цените в кошницата са С ДДС (потвърдено от потребителя): сумата на реда е крайната, без надценка.
 * Ред: [име на 1-2 реда] → „[Код. 1257367]“ → „ЕДИНИЧНА ЦЕНА: 3,99 €“ → („+40 Точки“) → брой → сума на реда.
 * Страницата често се отрязва вдясно: „Резюме на поръчката“ може да няма стойности. Тогава общата сума е сборът от
 * редовете (не може да се сравни с „Общо“), а доставката е 0. Ако стойностите са видими, се сверяват.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MM_Jumbo {
	const VAT = 20;

	/** „1 234,56 €“ / „47.88 €“ -> float или null, ако текстът не е цяла сума с евро. */
	public static function money( $t ) {
		if ( ! preg_match( '/^\s*(\d[\d\s.,]*)\s*€\s*$/u', (string) $t, $m ) ) {
			return null;
		}
		$s = str_replace( array( ' ', "\xc2\xa0" ), '', $m[1] );
		if ( false !== strpos( $s, ',' ) ) {
			$s = str_replace( '.', '', $s );
			$s = str_replace( ',', '.', $s );
		}
		return is_numeric( $s ) ? (float) $s : null;
	}

	private static function clean( $t ) {
		return trim( preg_replace( '/\s+/u', ' ', (string) $t ) );
	}

	/**
	 * @param array[] $runs блокове по ред на изрисуване: array( text, size, x, y, form )
	 * @param string[] $images base64 снимки по реда на редовете (по желание)
	 */
	public static function parse_runs( array $runs, array $images = array() ) {
		$n    = count( $runs );
		$txt  = array();
		foreach ( $runs as $i => $r ) {
			$txt[ $i ] = self::clean( $r[0] );
		}
		$date = '';
		foreach ( $txt as $t ) {
			if ( preg_match( '~^(\d{1,2})/(\d{1,2})/(\d{2,4}),~', $t, $d ) ) { // колонтитулът на браузъра: 12/7/26, 6:11 PM
				$y    = (int) $d[3] < 100 ? 2000 + (int) $d[3] : (int) $d[3];
				$date = sprintf( '%04d-%02d-%02d', $y, $d[1], $d[2] );
				break;
			}
		}
		$items = array();
		for ( $i = 0; $i < $n; $i++ ) {
			if ( ! preg_match( '/^\[\s*Код\.?\s*([0-9A-Za-z\-_.]+)\s*\]$/u', $txt[ $i ], $cm ) ) {
				continue;
			}
			$cx   = (float) $runs[ $i ][2];
			$name = array();
			for ( $k = $i - 1; $k >= 0; $k-- ) { // име: редовете точно над кода, с същото x
				if ( ! preg_match( '/[\p{L}\p{N}]/u', $txt[ $k ] ) ) {
					continue; // икони/празни блокове
				}
				if ( abs( (float) $runs[ $k ][2] - $cx ) > 3 || (float) $runs[ $k ][1] < 12.5 ) {
					break;
				}
				array_unshift( $name, $txt[ $k ] );
			}
			$money = array();
			$qty   = null;
			$total = null;
			$skip  = false;
			for ( $j = $i + 1; $j < $n; $j++ ) {
				$t = $txt[ $j ];
				if ( preg_match( '/^\[\s*Код/u', $t ) || 0 === strpos( $t, 'СТОЙНОСТ НА ПРОДУКТА' ) || 0 === strpos( $t, 'РЕЗЮМЕ' ) ) {
					break;
				}
				if ( '+' === $t ) {
					$skip = true; // „+40 Точки“: числото след плюса е точки, не брой
					continue;
				}
				if ( null === $qty && preg_match( '/^\d{1,4}$/', $t ) ) {
					if ( $skip ) {
						$skip = false;
						continue;
					}
					$qty = (int) $t;
					continue;
				}
				$mv = self::money( $t );
				if ( null !== $mv ) {
					if ( null === $qty ) {
						$money[] = $mv; // единична цена (и евентуална стара цена)
					} else {
						$total = $mv;
						break;
					}
				}
			}
			$items[] = array( 'code' => $cm[1], 'name' => implode( ' ', $name ), 'money' => $money, 'qty' => $qty, 'total' => $total );
		}
		if ( ! $items ) {
			throw new RuntimeException( 'Не са намерени продукти. Нужен е PDF на кошницата от e-jumbo.bg (с „[Код. …]“ и „ЕДИНИЧНА ЦЕНА“).' );
		}
		$with = count( $images ) === count( $items );
		$rows = array();
		$sum  = 0.0;
		foreach ( $items as $idx => $it ) {
			if ( '' === $it['name'] ) {
				throw new RuntimeException( 'Не успях да прочета името на артикул с код ' . $it['code'] . '.' );
			}
			if ( null === $it['qty'] || $it['qty'] < 1 || null === $it['total'] ) {
				throw new RuntimeException( 'Няма брой или сума на реда за „' . $it['name'] . '“. Запази цялата страница на кошницата.' );
			}
			$unit = null;
			foreach ( $it['money'] as $m ) {
				if ( abs( $m * $it['qty'] - $it['total'] ) <= 0.011 ) {
					$unit = $m;
					break;
				}
			}
			if ( null === $unit ) {
				throw new RuntimeException( 'Невалиден ред (цена × брой не дава сумата): ' . $it['name'] );
			}
			$total = round( $it['total'], 2 );
			$vat   = round( $total - $total / ( 1 + self::VAT / 100 ), 2 );
			$net   = $total - $vat;
			$sum  += $total;
			$row   = array(
				'model'    => mb_substr( $it['name'], 0, 190 ),
				'code'     => mb_substr( $it['code'], 0, 60 ),
				'color'    => '',
				'qty'      => $it['qty'],
				'listed'   => number_format( $net / $it['qty'], 4, '.', '' ),
				'discount' => '0',
				'vat'      => number_format( $vat, 2, '.', '' ),
				'total'    => $total,
				'price'    => number_format( $total / $it['qty'], 6, '.', '' ),
				'cslug'    => '',
				'title'    => $it['name'],
			);
			if ( $with ) {
				$row['embedded'] = $images[ $idx ];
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
		// „Резюме“: сверява се само ако стойностите са пълни (често са отрязани вдясно)
		$grand = null;
		$ship  = 0.0;
		foreach ( $txt as $i => $t ) {
			foreach ( array( 'СТОЙНОСТ НА ПРОДУКТА:' => 'val', 'ТРАНСПОРТ:' => 'ship', 'ОБЩО:' => 'grand' ) as $label => $what ) {
				if ( 0 !== strpos( $t, $label ) ) {
					continue;
				}
				$v = self::money( trim( substr( $t, strlen( $label ) ) ) );
				for ( $j = $i + 1; null === $v && $j < min( $n, $i + 3 ); $j++ ) {
					$v = self::money( $txt[ $j ] );
				}
				if ( null !== $v ) {
					if ( 'val' === $what && abs( $v - $sum ) > 0.011 ) {
						throw new RuntimeException( 'Сумата на редовете (' . number_format( $sum, 2 ) . ') не съвпада със „Стойност на продукта“ (' . number_format( $v, 2 ) . '). Нищо не е импортирано.' );
					}
					if ( 'ship' === $what ) {
						$ship = $v;
					}
					if ( 'grand' === $what ) {
						$grand = $v;
					}
				}
			}
		}
		if ( null !== $grand && abs( $sum + $ship - $grand ) > 0.011 ) {
			throw new RuntimeException( 'Сумата на редовете + транспорт (' . number_format( $sum + $ship, 2 ) . ') не е равна на „Общо“ (' . number_format( $grand, 2 ) . '). Нищо не е импортирано.' );
		}
		$out = array(
			'order'     => '' !== $date ? 'Jumbo ' . $date : 'Jumbo кошница',
			'date'      => $date,
			'rows'      => array_values( $rows ),
			'sum'       => round( array_sum( array_column( $rows, 'total' ) ), 2 ),
			'grand'     => number_format( $sum, 2, '.', '' ),
			'images_ok' => $with,
		);
		if ( $ship > 0 ) {
			$out['ship'] = number_format( $ship, 2, '.', '' );
		}
		return $out;
	}
}

function mm_jumbo_cart_read( $file ) {
	$runs = array();
	foreach ( MM_Pdf_Text::runs( $file ) as $page ) {
		$runs = array_merge( $runs, $page );
	}
	$images = array();
	try {
		foreach ( MM_Pdf_Text::images( $file, false, array( 'flate' => true, 'max_side' => 400 ) ) as $pg ) {
			$images = array_merge( $images, $pg );
		}
	} catch ( Throwable $e ) {
		$images = array(); // снимките не са задължителни
	}
	return MM_Jumbo::parse_runs( $runs, $images );
}

/** Разпознаване по съдържание: кошница от e-jumbo.bg. */
function mm_jumbo_detect( $file ) {
	try {
		$t = implode( ' ', MM_Pdf_Text::pages( $file ) );
	} catch ( Throwable $e ) {
		return false;
	}
	return false !== stripos( $t, 'e-jumbo.bg' ) && false !== mb_stripos( $t, 'ЕДИНИЧНА ЦЕНА' );
}
