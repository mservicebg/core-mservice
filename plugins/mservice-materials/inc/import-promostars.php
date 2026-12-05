<?php
/**
 * Promostars (promostars.bg): импорт от PDF на поръчка, отпечатана от „Моят акаунт > Поръчка“.
 * Редът е артикул + цвят + размер. Цените в сайта са БЕЗ ДДС: тук се превръщат в цена с ДДС (фирмата не е по ДДС).
 * Снимките се теглят от страницата на артикула (цвят по параметъра attribute_pa_color), защото PDF-ът няма снимки.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MM_Promostars {
	const VAT = 20;

	private static function num( $s ) {
		return (float) str_replace( ',', '.', (string) $s );
	}

	/** „Тениски Промостарс модел Heavy 170“ -> „Heavy 170“; „Сlassic“ (кирилско С) -> „Classic“. */
	public static function model_of( $title ) {
		$t = trim( (string) $title );
		if ( preg_match( '/модел\s+(.+)$/iu', $t, $m ) ) {
			$t = $m[1];
		}
		return trim( preg_replace( '/\s+/u', ' ', $t ) );
	}

	/** Цветът е след последното „ - “ в заглавието: „… Heavy 170 - 26 Black“. */
	public static function split_title( $full ) {
		$full = trim( (string) $full );
		$pos  = strrpos( $full, ' - ' );
		if ( false === $pos ) {
			return array( $full, '' );
		}
		return array( trim( substr( $full, 0, $pos ) ), trim( substr( $full, $pos + 3 ) ) );
	}

	public static function color_slug( $color ) {
		return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( $color ) ), '-' );
	}

	public static function text( $file ) {
		$t = implode( "\n", MM_Pdf_Text::pages( $file ) );
		$t = preg_replace( '/\bС\s?(?=[a-z])/u', 'C', $t ); // кирилско С пред латински текст
		return trim( preg_replace( '/\s+/u', ' ', $t ) );
	}

	/** @return array order, date, rows[], sum, grand, vat */
	public static function parse( $text ) {
		if ( ! preg_match( '/Поръчка\s*#\s*(\d+)/u', $text, $o ) ) {
			throw new RuntimeException( 'Не е намерен номер на поръчка. Нужен е PDF от „Моят акаунт → Поръчки → Преглед“ в promostars.bg.' );
		}
		$order = $o[1];
		$date  = '';
		$mon   = array( 'януари' => 1, 'февруари' => 2, 'март' => 3, 'април' => 4, 'май' => 5, 'юни' => 6, 'юли' => 7, 'август' => 8, 'септември' => 9, 'октомври' => 10, 'ноември' => 11, 'декември' => 12 );
		if ( preg_match( '/извършена\s+на\s+(\p{L}+)\s+(\d{1,2}),\s*(\d{4})/u', $text, $d ) && isset( $mon[ mb_strtolower( $d[1] ) ] ) ) {
			$date = sprintf( '%04d-%02d-%02d', $d[3], $mon[ mb_strtolower( $d[1] ) ], $d[2] );
		}
		if ( ! preg_match( '/Междинна\s+сума\s*:?\s*([\d.,]+)\s*€/u', $text, $sub ) || ! preg_match( '/ДДС\s*(\d+)%\s*:?\s*([\d.,]+)\s*€/u', $text, $vat ) || ! preg_match( '/\bОбщо\s*:?\s*([\d.,]+)\s*€/u', $text, $grand ) ) {
			throw new RuntimeException( 'Липсват междинна сума, ДДС или общо. Запази ВСИЧКИ страници на поръчката.' );
		}
		if ( (int) $vat[1] !== self::VAT ) {
			throw new RuntimeException( 'ДДС ставката в поръчката е ' . (int) $vat[1] . '%, очаквана е 20%. Нищо не е импортирано.' );
		}
		// Таблицата: от „Продукт Общо“ до първата „Междинна сума“; продължението на страница 2 носи само размера на последния ред.
		$parts = preg_split( '/Продукт\s+Общо/u', $text );
		if ( count( $parts ) < 2 ) {
			throw new RuntimeException( 'Не е намерена таблицата с продукти.' );
		}
		$tbl  = preg_split( '/Междинна\s+сума/u', $parts[1], 2 )[0];
		$cont = isset( $parts[2] ) ? preg_split( '/Междинна\s+сума/u', $parts[2], 2 )[0] : '';
		preg_match_all( '/(.+?)\s×\s(\d+)\s+(?:(\S+)\s+България\s+)?([\d.,]+)\s*€/u', $tbl, $m, PREG_SET_ORDER );
		if ( ! $m || count( $m ) > 300 ) {
			throw new RuntimeException( 'Не са разпознати редове с продукти.' );
		}
		$pending = null;
		if ( preg_match( '/^\s*(\S+)\s+България/u', $cont, $c ) ) {
			$pending = $c[1];
		}
		$rows = array();
		$net  = 0.0;
		foreach ( $m as $i => $r ) {
			$qty = (int) $r[2];
			$tot = self::num( $r[4] );
			$siz = $r[3];
			if ( '' === $siz && null !== $pending && $i === count( $m ) - 1 ) {
				$siz = $pending; // размерът на последния ред е на следващата страница
			}
			if ( $qty < 1 || $tot <= 0 ) {
				throw new RuntimeException( 'Невалиден ред: ' . trim( $r[1] ) );
			}
			list( $name, $color ) = self::split_title( $r[1] );
			$model = self::model_of( $name );
			$label = trim( $color . ( '' !== $siz ? ' / ' . $siz : '' ) );
			$code  = strtoupper( self::color_slug( $model ) . '/' . self::color_slug( $color ) . ( '' !== $siz ? '/' . $siz : '' ) );
			if ( strlen( $code ) > 60 ) { // полето е 60 знака: кратко име + отпечатък, за да остане уникален
				$code = substr( $code, 0, 51 ) . '~' . substr( md5( $code ), 0, 8 );
			}
			$net  += $tot;
			$gross = round( $tot * ( 1 + self::VAT / 100 ), 2 );
			$row   = array( 'model' => $model, 'code' => $code, 'color' => $label, 'qty' => $qty, 'listed' => number_format( $tot / $qty, 4, '.', '' ), 'discount' => '0', 'vat' => number_format( $gross - $tot, 2, '.', '' ), 'total' => $gross, 'price' => number_format( $gross / $qty, 6, '.', '' ), 'cslug' => self::color_slug( $color ), 'title' => trim( $name ) );
			if ( isset( $rows[ $code ] ) ) { // същият артикул два пъти: събира се
				$rows[ $code ]['qty']  += $qty;
				$rows[ $code ]['total'] = round( $rows[ $code ]['total'] + $gross, 2 );
				$rows[ $code ]['vat']   = number_format( (float) $rows[ $code ]['vat'] + $gross - $tot, 2, '.', '' );
				$rows[ $code ]['price'] = number_format( $rows[ $code ]['total'] / $rows[ $code ]['qty'], 6, '.', '' );
				continue;
			}
			$rows[ $code ] = $row;
		}
		if ( abs( $net - self::num( $sub[1] ) ) > 0.01 ) {
			throw new RuntimeException( 'Сумата на редовете (' . number_format( $net, 2 ) . ') не съвпада с междинната сума (' . $sub[1] . '). Може да липсва ред или страница. Нищо не е импортирано.' );
		}
		$rows = array_values( $rows );
		return array( 'order' => $order, 'date' => $date, 'rows' => $rows, 'sum' => round( array_sum( array_column( $rows, 'total' ) ), 2 ), 'grand' => $grand[1] );
	}

	/** Адреси на артикулите от препратките в PDF-а, по реда на различните артикул+цвят (както в таблицата). */
	public static function product_urls( $file ) {
		$pdf = (string) file_get_contents( $file, false, null, 0, 5242881 );
		preg_match_all( '~/URI\s*\((https://promostars\.bg/product/[^()\s]+)\)~', $pdf, $a );
		return array_values( array_unique( $a[1] ) );
	}

	/** Свързва адресите с редовете: само ако броят на различните артикул+цвят съвпада и цветът в адреса е същият. */
	public static function attach_urls( array $rows, array $urls ) {
		$keys = array();
		foreach ( $rows as $i => $r ) {
			$keys[ $r['model'] . '|' . $r['cslug'] ][] = $i;
		}
		if ( ! $urls || count( $keys ) !== count( $urls ) ) {
			return $rows;
		}
		$n = 0;
		foreach ( $keys as $key => $idx ) {
			$u    = $urls[ $n++ ];
			$cs   = explode( '|', $key )[1];
			$attr = (string) ( wp_parse_url( $u, PHP_URL_QUERY ) );
			parse_str( $attr, $q );
			if ( '' !== $cs && ( ! isset( $q['attribute_pa_color'] ) || strtolower( $q['attribute_pa_color'] ) !== $cs ) ) {
				continue;
			}
			foreach ( $idx as $i ) {
				$rows[ $i ]['product'] = $u;
			}
		}
		return $rows;
	}

	/** Кандидати от WooCommerce Store API (JSON масив с продукти): images[].src. */
	public static function api_candidates( $json ) {
		$d   = json_decode( (string) $json, true );
		$out = array();
		if ( is_array( $d ) ) {
			foreach ( $d as $p ) {
				foreach ( isset( $p['images'] ) && is_array( $p['images'] ) ? $p['images'] : array() as $im ) {
					if ( ! empty( $im['src'] ) && preg_match( '~^https://[^\s"\'<>]+\.(?:jpe?g|png|webp)(?:\?[^\s"\'<>]*)?$~i', $im['src'] ) ) {
						$out[] = $im['src'];
					}
				}
				break;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/** Кандидати за снимка от HTML на артикул (WooCommerce): вариация по цвят, после og:image, после основната снимка. */
	public static function image_candidates( $html, $color_slug ) {
		$out = array();
		if ( '' !== $color_slug && preg_match( '/data-product_variations=(["\'])(.*?)\1/s', $html, $m ) ) {
			$vars = json_decode( html_entity_decode( $m[2], ENT_QUOTES, 'UTF-8' ), true );
			if ( is_array( $vars ) ) {
				foreach ( $vars as $v ) {
					$at = isset( $v['attributes']['attribute_pa_color'] ) ? strtolower( (string) $v['attributes']['attribute_pa_color'] ) : '';
					if ( $at === $color_slug && ! empty( $v['image'] ) ) {
						foreach ( array( 'full_src', 'src' ) as $k ) {
							if ( ! empty( $v['image'][ $k ] ) ) {
								$out[] = $v['image'][ $k ];
							}
						}
						break;
					}
				}
			}
		}
		foreach ( array( '/<meta[^>]+property=["\']og:image(?::secure_url)?["\'][^>]+content=["\']([^"\']+)["\']/i', '/<meta[^>]+content=["\']([^"\']+)["\'][^>]+property=["\']og:image(?::secure_url)?["\']/i' ) as $re ) {
			if ( preg_match( $re, $html, $m ) ) {
				$out[] = html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' );
			}
		}
		if ( preg_match( '/<img[^>]+class=["\'][^"\']*wp-post-image[^"\']*["\'][^>]*>/i', $html, $m ) ) {
			foreach ( array( 'data-large_image', 'data-src', 'src' ) as $k ) {
				if ( preg_match( '/\s' . $k . '=["\']([^"\']+)["\']/i', $m[0], $mm ) ) {
					$out[] = html_entity_decode( $mm[1], ENT_QUOTES, 'UTF-8' );
				}
			}
		}
		$ok = array();
		foreach ( $out as $u ) {
			if ( preg_match( '~^https://[^\s"\'<>]+\.(?:jpe?g|png|webp)(?:\?[^\s"\'<>]*)?$~i', $u ) && ! in_array( $u, $ok, true ) ) {
				$ok[] = $u;
			}
		}
		return $ok;
	}
}

function mm_promostars_read( $file ) {
	$d         = MM_Promostars::parse( MM_Promostars::text( $file ) );
	$d['rows'] = MM_Promostars::attach_urls( $d['rows'], MM_Promostars::product_urls( $file ) );
	return $d;
}

/** Бележка за причина, показвана след импорта (само уникални). */
function mm_img_note( $text ) {
	$GLOBALS['mm_img_notes'][] = $text;
}

/** HTTP заявка към promostars.bg с ясен User-Agent; връща [код, тяло] или [0, причина]. */
function mm_promostars_get( $url, $limit = 2500000, $timeout = 8 ) {
	$res = wp_safe_remote_get(
		$url,
		array(
			'timeout'             => $timeout,
			'redirection'         => 3,
			'limit_response_size' => $limit,
			'user-agent'          => 'Mozilla/5.0 (compatible; MserviceERP; +https://core.mservice.bg)',
			'headers'             => array( 'Accept-Language' => 'bg,en;q=0.8', 'Referer' => 'https://promostars.bg/' ),
		)
	);
	if ( is_wp_error( $res ) ) {
		return array( 0, $res->get_error_message() );
	}
	return array( (int) wp_remote_retrieve_response_code( $res ), (string) wp_remote_retrieve_body( $res ) );
}

/** Снимка за артикул: 1) страницата му, 2) WooCommerce Store API. Връща байтове или ''. Един адрес = едно теглене. */
function mm_promostars_image( $url, $model, $code ) {
	static $cache = array();
	$u = (string) $url;
	if ( ! preg_match( '~^https://promostars\.bg/product/([^/?#]+)~', $u, $sm ) ) {
		return '';
	}
	if ( isset( $cache[ $u ] ) ) {
		return $cache[ $u ];
	}
	$cache[ $u ] = '';
	parse_str( (string) wp_parse_url( $u, PHP_URL_QUERY ), $q );
	$cs   = isset( $q['attribute_pa_color'] ) ? strtolower( (string) $q['attribute_pa_color'] ) : '';
	$cand = array();
	list( $code1, $body ) = mm_promostars_get( $u );
	if ( 200 === $code1 ) {
		$cand = MM_Promostars::image_candidates( $body, $cs );
		if ( ! $cand ) {
			mm_img_note( 'Страницата ' . $sm[1] . ' се чете, но не е намерена снимка в нея.' );
		}
	} else {
		mm_img_note( 'Страница на артикул: ' . ( $code1 ? 'HTTP ' . $code1 : $body ) . ' (' . $sm[1] . ').' );
	}
	if ( ! $cand ) {
		list( $code2, $json ) = mm_promostars_get( 'https://promostars.bg/wp-json/wc/store/v1/products?slug=' . rawurlencode( $sm[1] ), 1500000, 8 );
		if ( 200 === $code2 ) {
			$cand = MM_Promostars::api_candidates( $json );
		} elseif ( $code2 ) {
			mm_img_note( 'Store API: HTTP ' . $code2 . '.' );
		}
	}
	foreach ( array_slice( $cand, 0, 3 ) as $iu ) {
		list( $ic, $ib ) = mm_promostars_get( $iu, 5 * MB_IN_BYTES, 8 );
		if ( 200 === $ic && '' !== $ib ) {
			$cache[ $u ] = $ib;
			return $ib;
		}
		mm_img_note( 'Снимка: ' . ( $ic ? 'HTTP ' . $ic : $ib ) . '.' );
	}
	return '';
}
