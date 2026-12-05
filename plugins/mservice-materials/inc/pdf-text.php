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

	/** @return string[] страници; всяка е текст, като думите са разделени с интервал, а текстовите блокове - с нов ред. */
	public static function pages( $file ) {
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
			$maps = array();
			preg_match_all( '/\/(F\d+)\s+(\d+) 0 R/', $f[1], $fs, PREG_SET_ORDER );
			foreach ( $fs as $r ) {
				$fo = isset( $objs[ (int) $r[2] ] ) ? $objs[ (int) $r[2] ] : '';
				if ( preg_match( '/\/ToUnicode\s+(\d+) 0 R/', $fo, $u ) && isset( $objs[ (int) $u[1] ] ) ) {
					$w = preg_match( '/\/Subtype\s*\/Type3\b/', $fo ) ? 2 : 4;
					$maps[ $r[1] ] = array( $w, self::cmap( MM_Maxpen_Native::stream( $objs[ (int) $u[1] ] ), $w ) );
				}
			}
			$s    = MM_Maxpen_Native::stream( isset( $objs[ (int) $c[1] ] ) ? $objs[ (int) $c[1] ] : '' );
			$text = '';
			preg_match_all( '/\bBT\s+(.*?)\bET\b/s', $s, $bs );
			foreach ( $bs[1] as $b ) {
				if ( ! preg_match( '/\/(F\d+)\s+[\d.]+\s+Tf/', $b, $font ) || ! isset( $maps[ $font[1] ] ) ) {
					continue;
				}
				list( $w, $map ) = $maps[ $font[1] ];
				preg_match_all( '/<([0-9A-Fa-f]+)>\s*Tj\b/', $b, $hs );
				$t = '';
				foreach ( $hs[1] as $h ) {
					foreach ( str_split( $h, $w ) as $ch ) {
						$t .= isset( $map[ hexdec( $ch ) ] ) ? $map[ hexdec( $ch ) ] : '';
					}
				}
				$text .= $t . "\n";
			}
			$out[] = $text;
		}
		if ( ! $out ) {
			throw new RuntimeException( 'PDF не е разпознат.' );
		}
		return $out;
	}

	/**
	 * JPEG снимки (DCTDecode, квадратни, най-малко 80 px) по реда на изрисуване, като base64. Лога и икони се пропускат.
	 * Връща масив от страници; всяка е масив от base64 низове (една и съща снимка се повтаря, ако е изрисувана няколко пъти).
	 */
	public static function images( $file ) {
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
					$jpeg[ $id ] = self::jpeg_of( isset( $objs[ $id ] ) ? $objs[ $id ] : '' );
				}
				if ( null !== $jpeg[ $id ] ) {
					$list[] = $jpeg[ $id ];
				}
			}
			$out[] = $list;
		}
		return $out;
	}

	private static function jpeg_of( $obj ) {
		if ( ! preg_match( '/\A(.*?)\bstream\r?\n/s', $obj, $m ) ) {
			return null;
		}
		$h = $m[1];
		if ( ! preg_match( '/\/Subtype\s*\/Image\b/', $h ) || ! preg_match( '/\/Filter\s*(?:\[\s*)?\/DCTDecode\b/', $h ) || ! preg_match( '/\/Width\s+(\d+)/', $h, $w ) || ! preg_match( '/\/Height\s+(\d+)/', $h, $ht ) || ! preg_match( '/\/Length\s+(\d+)\b(?!\s+\d+\s+R)/', $h, $n ) ) {
			return null;
		}
		if ( (int) $w[1] !== (int) $ht[1] || (int) $w[1] < 80 || (int) $n[1] > 2 * MB_IN_BYTES ) {
			return null;
		}
		$bytes = substr( $obj, strlen( $m[0] ), (int) $n[1] );
		return ( strlen( $bytes ) === (int) $n[1] && 0 === strpos( $bytes, "\xFF\xD8" ) ) ? base64_encode( $bytes ) : null;
	}
}
