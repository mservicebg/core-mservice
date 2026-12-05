<?php
/**
 * Общ четец на текст от PDF, отпечатан от браузър (Chrome/Skia): директни обекти, FlateDecode и ToUnicode карти.
 * Поддържа 2-байтови (Identity-H) и 1-байтови (Type3) шрифтове. Нищо не записва. Не е общ PDF четец:
 * при непознат формат хвърля изключение, а адаптерът показва ясна грешка.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MM_Pdf_Text {
	/** Карта на шрифт: код => Unicode. Ключовете са 1- или 2-байтови според $width (в шестнадесетични знаци). */
	private static function cmap( $s, $width ) {
		$map = array();
		$h   = '[0-9A-Fa-f]';
		if ( preg_match_all( '/beginbfchar(.*?)endbfchar/s', $s, $blocks ) ) {
			foreach ( $blocks[1] as $b ) {
				preg_match_all( '/<(' . $h . '{' . $width . '})>\s*<(' . $h . '{4,8})>/', $b, $a, PREG_SET_ORDER );
				foreach ( $a as $r ) {
					$map[ hexdec( $r[1] ) ] = self::uni( $r[2] );
				}
			}
		}
		if ( preg_match_all( '/beginbfrange(.*?)endbfrange/s', $s, $blocks ) ) {
			foreach ( $blocks[1] as $b ) {
				preg_match_all( '/<(' . $h . '{' . $width . '})>\s*<(' . $h . '{' . $width . '})>\s*<(' . $h . '{4})>/', $b, $a, PREG_SET_ORDER );
				foreach ( $a as $r ) {
					$st = hexdec( $r[1] );
					$en = hexdec( $r[2] );
					if ( $en - $st > 4096 ) {
						throw new RuntimeException( 'Неподдържана карта на шрифт.' );
					}
					for ( $i = $st; $i <= $en; $i++ ) {
						$map[ $i ] = self::uni( sprintf( '%04X', hexdec( $r[3] ) + $i - $st ) );
					}
				}
			}
		}
		return $map;
	}

	private static function uni( $hex ) {
		$u = @iconv( 'UTF-16BE', 'UTF-8', (string) hex2bin( $hex ) );
		return false === $u ? '?' : $u;
	}

	/** Шрифтове от речника /Font на страница или форма: име => array( ширина в шестнадесетични знаци, карта ). */
	private static function font_maps( $dict, array $objs ) {
		$maps = array();
		preg_match_all( '/\/(F\d+)\s+(\d+) 0 R/', $dict, $fs, PREG_SET_ORDER );
		foreach ( $fs as $r ) {
			$fo = isset( $objs[ (int) $r[2] ] ) ? $objs[ (int) $r[2] ] : '';
			if ( preg_match( '/\/ToUnicode\s+(\d+) 0 R/', $fo, $u ) && isset( $objs[ (int) $u[1] ] ) ) {
				$w             = preg_match( '/\/Subtype\s*\/Type3\b/', $fo ) ? 2 : 4;
				$maps[ $r[1] ] = array( $w, self::cmap( MM_Maxpen_Native::stream( $objs[ (int) $u[1] ] ), $w ) );
			}
		}
		return $maps;
	}

	/** Текстови блокове (BT..ET) от един поток: array( text, size, x, y, form ). Шрифтът се следи и ВЪТРЕ в блока (Tf между Tj). */
	private static function stream_runs( $s, array $maps, $form ) {
		$page = array();
		preg_match_all( '/\bBT\s+(.*?)\bET\b/s', $s, $bs );
		foreach ( $bs[1] as $b ) {
			$x = 0.0;
			$y = 0.0;
			if ( preg_match( '/(-?[\d.]+)\s+(-?[\d.]+)\s+(-?[\d.]+)\s+(-?[\d.]+)\s+(-?[\d.]+)\s+(-?[\d.]+)\s+Tm/', $b, $tm ) ) {
				$x = (float) $tm[5];
				$y = (float) $tm[6];
			}
			$cur  = null;
			$size = 0.0;
			$t    = '';
			preg_match_all( '/\/(F\d+)\s+([\d.]+)\s+Tf|<([0-9A-Fa-f]+)>\s*Tj\b/', $b, $ops, PREG_SET_ORDER );
			foreach ( $ops as $op ) {
				if ( '' !== $op[1] ) {
					$cur = $op[1];
					if ( 0.0 === $size ) {
						$size = (float) $op[2];
					}
					continue;
				}
				if ( null === $cur || ! isset( $maps[ $cur ] ) ) {
					continue;
				}
				list( $w, $map ) = $maps[ $cur ];
				foreach ( str_split( $op[3], $w ) as $ch ) {
					$t .= isset( $map[ hexdec( $ch ) ] ) ? $map[ hexdec( $ch ) ] : '';
				}
			}
			$page[] = array( $t, $size, $x, $y, $form );
		}
		return $page;
	}

	/**
	 * Текстови блокове по страници, В РЕДА НА ИЗРИСУВАНЕ: array( text, size, x, y, form ). Текст, който браузърът е
	 * сложил във форма (прозрачност), се вмъква на мястото на извикването /Xn Do; form е номерът на формата (иначе 0),
	 * така че адаптерът да знае кои редове са от един и същ блок. Ординатата е по PDF; при форми е вътрешна за формата.
	 * @return array[] страници => блокове
	 */
	public static function runs( $file ) {
		if ( ! function_exists( 'gzuncompress' ) || ! function_exists( 'iconv' ) ) {
			throw new RuntimeException( 'Необходими са PHP zlib и iconv.' );
		}
		$pdf = (string) file_get_contents( $file, false, null, 0, 5242881 );
		if ( '' === $pdf || strlen( $pdf ) > 5242880 || 0 !== strpos( $pdf, '%PDF-' ) ) {
			throw new RuntimeException( 'Невалиден PDF.' );
		}
		if ( preg_match( '/\/Encrypt\s+\d+\s+\d+\s+R/', $pdf ) ) {
			throw new RuntimeException( 'Криптиран PDF.' );
		}
		preg_match_all( '/(?:^|\r?\n)(\d+) 0 obj\s*\r?\n(.*?)\r?\nendobj\b/s', $pdf, $a, PREG_SET_ORDER );
		$objs = array();
		foreach ( $a as $r ) {
			$objs[ (int) $r[1] ] = $r[2];
		}
		$out = array();
		foreach ( $objs as $o ) {
			if ( ! preg_match( '/\/Type\s*\/Page\b/', $o ) || ! preg_match( '/\/Contents\s+(\d+) 0 R/', $o, $c ) || ! preg_match( '/\/Font\s*<<(.*?)>>/s', $o, $f ) ) {
				continue;
			}
			if ( count( $out ) >= 30 ) {
				throw new RuntimeException( 'Твърде много страници.' );
			}
			$maps  = self::font_maps( $f[1], $objs );
			$names = array();
			if ( preg_match( '/\/XObject\s*<<(.*?)>>/s', $o, $xo ) ) {
				preg_match_all( '/\/(X\d+)\s+(\d+) 0 R/', $xo[1], $xs, PREG_SET_ORDER );
				foreach ( $xs as $r ) {
					$names[ $r[1] ] = (int) $r[2];
				}
			}
			$s    = MM_Maxpen_Native::stream( isset( $objs[ (int) $c[1] ] ) ? $objs[ (int) $c[1] ] : '' );
			$page = array();
			// Блоковете и извикванията на форми по ред на поява в потока.
			preg_match_all( '/\bBT\s+.*?\bET\b|\/(X\d+)\s+Do\b/s', $s, $parts, PREG_SET_ORDER );
			foreach ( $parts as $pt ) {
				if ( empty( $pt[1] ) ) {
					$page = array_merge( $page, self::stream_runs( $pt[0], $maps, 0 ) );
					continue;
				}
				$id = isset( $names[ $pt[1] ] ) ? $names[ $pt[1] ] : 0;
				$fo = $id && isset( $objs[ $id ] ) ? $objs[ $id ] : '';
				if ( '' === $fo || ! preg_match( '/\/Subtype\s*\/Form\b/', $fo ) ) {
					continue;
				}
				$fm = $maps;
				if ( preg_match( '/\/Font\s*<<(.*?)>>/s', $fo, $ff ) ) {
					$fm = self::font_maps( $ff[1], $objs ) + $maps;
				}
				$page = array_merge( $page, self::stream_runs( MM_Maxpen_Native::stream( $fo ), $fm, $id ) );
			}
			$out[] = $page;
		}
		if ( ! $out ) {
			throw new RuntimeException( 'PDF не е разпознат.' );
		}
		return $out;
	}

	/** @return string[] страници; всяка е текст, като думите са разделени с интервал, а текстовите блокове - с нов ред. */
	public static function pages( $file ) {
		$out = array();
		foreach ( self::runs( $file ) as $page ) {
			$text = '';
			foreach ( $page as $r ) {
				$text .= $r[0] . "\n";
			}
			$out[] = $text;
		}
		return $out;
	}

	/**
	 * JPEG снимки (DCTDecode, квадратни, най-малко 80 px) по реда на изрисуване, като base64. Лога и икони се пропускат.
	 * Връща масив от страници; всяка е масив от base64 низове (една и съща снимка се повтаря, ако е изрисувана няколко пъти).
	 */
	/**
	 * Снимки по реда на изрисуване. $opts: 'max_side' (най-голяма страна, за да отпаднат банери/колонтитули),
	 * 'flate' (приема и Flate RGB снимки - превръщат се в PNG; сайтове като kashon.bg ги дават така).
	 */
	public static function images( $file, $square_only = true, array $opts = array() ) {
		$pdf = (string) file_get_contents( $file, false, null, 0, 5242881 );
		if ( '' === $pdf || strlen( $pdf ) > 5242880 || 0 !== strpos( $pdf, '%PDF-' ) ) {
			throw new RuntimeException( 'Невалиден PDF.' );
		}
		preg_match_all( '/(?:^|\r?\n)(\d+) 0 obj\s*\r?\n(.*?)\r?\nendobj\b/s', $pdf, $a, PREG_SET_ORDER );
		$objs = array();
		foreach ( $a as $r ) {
			$objs[ (int) $r[1] ] = $r[2];
		}
		$jpeg = array();
		$out  = array();
		foreach ( $objs as $o ) {
			if ( ! preg_match( '/\/Type\s*\/Page\b/', $o ) || ! preg_match( '/\/Contents\s+(\d+) 0 R/', $o, $c ) || ! preg_match( '/\/XObject\s*<<(.*?)>>/s', $o, $xo ) ) {
				continue;
			}
			$names = array();
			preg_match_all( '/\/(X\d+)\s+(\d+) 0 R/', $xo[1], $xs, PREG_SET_ORDER );
			foreach ( $xs as $r ) {
				$names[ $r[1] ] = (int) $r[2];
			}
			$s    = MM_Maxpen_Native::stream( isset( $objs[ (int) $c[1] ] ) ? $objs[ (int) $c[1] ] : '' );
			$list = array();
			preg_match_all( '/\/(X\d+)\s+Do\b/', $s, $ds );
			foreach ( $ds[1] as $nm ) {
				if ( ! isset( $names[ $nm ] ) ) {
					continue;
				}
				$id = $names[ $nm ];
				if ( ! array_key_exists( $id, $jpeg ) ) {
					$jpeg[ $id ] = self::jpeg_of( isset( $objs[ $id ] ) ? $objs[ $id ] : '', $square_only, $opts );
				}
				if ( null !== $jpeg[ $id ] ) {
					$list[] = $jpeg[ $id ];
				}
			}
			$out[] = $list;
		}
		return $out;
	}

	private static function png_chunk( $type, $data ) {
		return pack( 'N', strlen( $data ) ) . $type . $data . pack( 'N', crc32( $type . $data ) );
	}

	/** Flate RGB (8 бита) -> PNG; null, ако не е такава снимка. */
	private static function flate_png( $obj, $h, $w, $ht ) {
		if ( ! preg_match( '/\/Filter\s*\/FlateDecode\b/', $h ) || ! preg_match( '/\/BitsPerComponent\s+8\b/', $h ) || ! preg_match( '/\/ColorSpace\s*(?:\/DeviceRGB\b|\[\s*\/ICCBased\b)/', $h ) || preg_match( '/\/SMask\b/', $h ) ) {
			return null;
		}
		try {
			$raw = MM_Maxpen_Native::stream( $obj );
		} catch ( Throwable $e ) {
			return null;
		}
		$w   = (int) $w;
		$ht  = (int) $ht;
		$len = strlen( $raw );
		if ( $len === $w * $ht * 3 ) { // чисти пиксели: добавя се байт за филтър 0 пред всеки ред
			$rows = '';
			for ( $y = 0; $y < $ht; $y++ ) {
				$rows .= "\0" . substr( $raw, $y * $w * 3, $w * 3 );
			}
			$raw = $rows;
		} elseif ( $len !== $ht * ( $w * 3 + 1 ) ) { // PNG-предиктор: редовете вече имат филтър; друго не поддържаме
			return null;
		}
		$png = "\x89PNG\r\n\x1a\n" . self::png_chunk( 'IHDR', pack( 'NNCCCCC', $w, $ht, 8, 2, 0, 0, 0 ) ) . self::png_chunk( 'IDAT', gzcompress( $raw, 6 ) ) . self::png_chunk( 'IEND', '' );
		return strlen( $png ) > 2 * MB_IN_BYTES ? null : base64_encode( $png );
	}

	private static function jpeg_of( $obj, $square_only = true, array $opts = array() ) {
		if ( ! preg_match( '/\A(.*?)\bstream\r?\n/s', $obj, $m ) ) {
			return null;
		}
		$h = $m[1];
		if ( ! empty( $opts['flate'] ) && preg_match( '/\/Subtype\s*\/Image\b/', $h ) && preg_match( '/\/Width\s+(\d+)/', $h, $fw ) && preg_match( '/\/Height\s+(\d+)/', $h, $fh ) ) {
			$mx = isset( $opts['max_side'] ) ? (int) $opts['max_side'] : 0;
			if ( min( (int) $fw[1], (int) $fh[1] ) >= 80 && ( ! $mx || max( (int) $fw[1], (int) $fh[1] ) <= $mx ) ) {
				$png = self::flate_png( $obj, $h, $fw[1], $fh[1] );
				if ( null !== $png ) {
					return $png;
				}
			}
		}
		if ( ! preg_match( '/\/Subtype\s*\/Image\b/', $h ) || ! preg_match( '/\/Filter\s*(?:\[\s*)?\/DCTDecode\b/', $h ) || ! preg_match( '/\/Width\s+(\d+)/', $h, $w ) || ! preg_match( '/\/Height\s+(\d+)/', $h, $ht ) || ! preg_match( '/\/Length\s+(\d+)\b(?!\s+\d+\s+R)/', $h, $n ) ) {
			return null;
		}
		$square = (int) $w[1] === (int) $ht[1];
		// Не-квадратни снимки (продуктови) само по желание и само цветни: сивите са маски на прозрачност.
		if ( ( ! $square && ( $square_only || preg_match( '/\/ColorSpace\s*\/DeviceGray\b/', $h ) ) ) || min( (int) $w[1], (int) $ht[1] ) < 80 || ( ! empty( $opts['max_side'] ) && max( (int) $w[1], (int) $ht[1] ) > (int) $opts['max_side'] ) || (int) $n[1] > 2 * MB_IN_BYTES ) {
			return null;
		}
		$bytes = substr( $obj, strlen( $m[0] ), (int) $n[1] );
		return ( strlen( $bytes ) === (int) $n[1] && 0 === strpos( $bytes, "\xFF\xD8" ) ) ? base64_encode( $bytes ) : null;
	}
}
