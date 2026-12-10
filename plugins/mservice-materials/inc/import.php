<?php
/**
 * Импорт на доставка от PDF: преглед -> потвърждение -> нов/съществуващ материал -> вход в склада -> разход във Финанси.
 * Общ двигател; всеки доставчик е малък адаптер (виж mm_importers()).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_post_mm_import_upload', 'mm_handle_import_upload' );
add_action( 'admin_post_mm_import_apply', 'mm_handle_import_apply' );

/**
 * Регистър на адаптерите. Нов доставчик = нов запис тук + функция за четене на PDF.
 * parse: callable( string $file ) => array( order, rows[], sum, grand, date, extra )
 */
function mm_importers() {
	return apply_filters(
		'mm_importers',
		array(
			'maxpen' => array(
				'fallback' => true, // при автоматично разпознаване: ако нищо друго не пасне
				'title'    => 'Макс Пен',
				'supplier' => 'Макс Пен',
				'code'     => 'MP',
				'parse'    => 'mm_maxpen_read',
				'catalog'  => true,
				'hint'     => 'Макс Пен: отворете поръчката в сайта им → Печат → „Запази като PDF“ (в евро, всички страници).',
			),
			'hans_cart' => array(
				'title'        => 'Hans - количка',
				'supplier'     => 'Hans',
				'code'         => 'HN',
				'parse'        => 'mm_hans_cart_read',
				'detect'       => 'mm_hans_detect',
				'catalog_only' => true,
				'hint'         => 'Hans: hansbg.com → Количка (cart.html) → Печат → „Запази като PDF“ (всички страници). Създава артикулите със снимките от количката; по желание можете да заприходите бройките. Цените са без ДДС и се превръщат в цена с ДДС.',
			),
			'jumbo_cart' => array(
				'detect'       => 'mm_jumbo_detect',
				'title'        => 'Jumbo - количка',
				'supplier'     => 'Jumbo',
				'code'         => 'JB',
				'parse'        => 'mm_jumbo_cart_read',
				'catalog_only' => true,
				'hint'         => 'Jumbo: e-jumbo.bg → Кошница → Печат → „Запази като PDF“ (ВСИЧКИ редове; ако страницата се отрязва вдясно, намалете мащаба при печат). Цените им са с ДДС. Създава артикулите със снимките от кошницата; бройките се заприходяват само ако отбележите „и бройките“.',
			),
			'kashon' => array(
				'detect'   => 'mm_kashon_detect',
				'title'    => 'КашонБГ',
				'supplier' => 'КашонБГ',
				'code'     => 'KB',
				'parse'    => 'mm_kashon_read',
				'hint'     => 'КашонБГ: kashon.bg → Моят акаунт → Поръчки → страницата на поръчката → Печат → „Запази като PDF“ (ВСИЧКИ страници). Цените им са с ДДС; стоката е на стекове и се записва на БРОЙКИ. Адресът и фактурата от страницата не се четат и не се пазят.',
			),
			'promostars_cart' => array(
				'detect'       => 'mm_promostars_detect_cart',
				'title'        => 'Promostars - количка',
				'supplier'     => 'Promostars',
				'code'         => 'PS',
				'parse'        => 'mm_promostars_cart_read',
				'catalog_only' => true,
				'hint'         => 'Promostars количка (преди поръчката): promostars.bg → Количка → Печат → „Запази като PDF“. Създава артикулите със СНИМКИТЕ от количката, без наличност и без разход. После поръчката се качва като „Promostars“ и само заприходява.',
			),
			'promostars' => array(
				'detect'      => 'mm_promostars_detect_order',
				'title'       => 'Promostars',
				'supplier'    => 'Promostars',
				'code'        => 'PS',
				'parse'       => 'mm_promostars_read',
				'catalog'     => true,
				'no_embedded' => true,
				'image'       => 'mm_promostars_image',
				'hint'        => 'Promostars: promostars.bg → Моят акаунт → Поръчки → Преглед → Печат → „Запази като PDF“ (ВСИЧКИ страници). Цените им са без ДДС: тук се превръщат в цена с ДДС. Снимките се теглят от сайта им.',
			),
		)
	);
}

function mm_maxpen_read( $file ) {
	$text = MM_Maxpen_PDF::extract( $file );
	$d    = MM_Maxpen_PDF::parse( $text );
	$date = '';
	if ( preg_match( '/\((\d{2})\.(\d{2})\.(\d{4})[,\s]/u', $text, $m ) ) {
		$date = $m[3] . '-' . $m[2] . '-' . $m[1];
	}
	if ( '' === $date && function_exists( 'proc_open' ) ) {
		// Датата често е в шрифт без карта: опит с pdftotext, ако го има на сървъра. Иначе се въвежда ръчно в прегледа.
		$p = @proc_open( array( 'pdftotext', '-layout', '-enc', 'UTF-8', $file, '-' ), array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ), 2 => array( 'file', '/dev/null', 'a' ) ), $pipes );
		if ( is_resource( $p ) ) {
			fclose( $pipes[0] );
			$txt = (string) stream_get_contents( $pipes[1], 2000000 );
			fclose( $pipes[1] );
			proc_close( $p );
			if ( preg_match( '/ПОРЪЧКА\s*#\s*\d+\s*\((\d{2})\.(\d{2})\.(\d{4})/u', $txt, $m ) ) {
				$date = $m[3] . '-' . $m[2] . '-' . $m[1];
			}
		}
	}
	$d['date'] = $date;
	$rows      = MM_Maxpen_PDF::links( $file, $d['rows'] );
	$d['rows'] = MM_Maxpen_PDF::embedded_images( $file, $rows );
	return $d;
}

/** Таблици не-InnoDB = транзакциите не работят и импортът може да остави половин запис. */
function mm_engine_problem() {
	global $wpdb;
	$bad = array();
	foreach ( array( 'materials', 'variants', 'movements', 'categories' ) as $n ) {
		$t   = mm_table( $n );
		$eng = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $t ) );
		if ( $eng && 'innodb' !== strtolower( (string) $eng ) ) {
			$bad[] = $t . ' (' . $eng . ')';
		}
	}
	return $bad;
}

function mm_import_state( $token ) {
	$s = get_transient( 'mm_imp_' . sanitize_key( $token ) );
	return ( is_array( $s ) && isset( $s['uid'] ) && (int) $s['uid'] === get_current_user_id() ) ? $s : null;
}

function mm_import_find_supplier( $name ) {
	global $wpdb;
	$t = mm_table( 'suppliers' );
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE name=%s LIMIT 1", $name ) );
}

function mm_import_variant_by_code( $supplier_id, $code ) {
	global $wpdb;
	if ( ! $supplier_id || '' === $code ) {
		return null;
	}
	$v = mm_table( 'variants' );
	$m = mm_table( 'materials' );
	return $wpdb->get_row( $wpdb->prepare( "SELECT v.id, v.material_id, v.sku, v.photo_id, m.name FROM $v v JOIN $m m ON m.id=v.material_id WHERE m.supplier_id=%d AND v.supplier_code=%s LIMIT 1", $supplier_id, $code ) );
}

/** Материал на доставчика по код на производителя (модел), напр. CH-141. */
function mm_import_material_by_model( $supplier_id, $model ) {
	global $wpdb;
	if ( ! $supplier_id || '' === (string) $model ) {
		return null;
	}
	return $wpdb->get_row( $wpdb->prepare( 'SELECT id, name, sku_base FROM ' . mm_table( 'materials' ) . ' WHERE supplier_id=%d AND supplier_sku=%s LIMIT 1', $supplier_id, (string) $model ) );
}

function mm_import_sku_base( $prefix, $model ) {
	return substr( strtoupper( preg_replace( '/[^A-Za-z0-9._-]/', '', $prefix . '-' . $model ) ), 0, 40 );
}

/** Категория по име: връща съществуваща (без значение от регистъра) или създава нова с автоматичен код. */
function mm_import_category( $name ) {
	global $wpdb;
	$name = trim( sanitize_text_field( (string) $name ) );
	if ( '' === $name ) {
		return 0;
	}
	$t  = mm_table( 'categories' );
	$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE LOWER(name)=%s LIMIT 1", mb_strtolower( $name ) ) );
	if ( $id ) {
		return $id;
	}
	$taken = $wpdb->get_col( "SELECT code FROM $t" );
	$ok    = $wpdb->insert( $t, array( 'name' => mb_substr( $name, 0, 190 ), 'parent_id' => 0, 'code' => mm_unique_code( $name, (array) $taken ), 'active' => 1 ) );
	return false === $ok ? 0 : (int) $wpdb->insert_id;
}

/** Има ли вариантът вход от импорт на количка (за предупреждение срещу двойно заприходяване при поръчката). */
function mm_import_cart_done( $variant_id ) {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . mm_table( 'movements' ) . " WHERE variant_id=%d AND source='import' AND doc_ref LIKE %s LIMIT 1", (int) $variant_id, '%количка #%' ) );
}

function mm_import_done( $variant_id, $doc_ref ) {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . mm_table( 'movements' ) . " WHERE variant_id=%d AND source='import' AND doc_ref=%s LIMIT 1", (int) $variant_id, $doc_ref ) );
}

/**
 * Пресмята плана: единична цена с ДДС (ред с ДДС / бройки), дял от доставка, статус на всеки ред.
 *
 * @return array rows[] (допълнени), models[] (група по модел)
 */
function mm_import_plan( array $data, $supplier_id, $doc_ref, $ship, $ship_alloc, $picked = null ) {
	$totals = array();
	foreach ( $data['rows'] as $i => $r ) {
		if ( null === $picked || isset( $picked[ $i ] ) ) {
			$totals[ $i ] = (float) $r['total'];
		}
	}
	$share  = $ship_alloc ? mm_alloc_by_value( $totals, $ship ) : array_fill_keys( array_keys( $totals ), 0.0 );
	foreach ( $data['rows'] as $i => $r ) {
		if ( ! isset( $share[ $i ] ) ) {
			$share[ $i ] = 0.0;
		}
	}
	$models = array();
	foreach ( $data['rows'] as $i => $r ) {
		$line_total = (float) $r['total'] + $share[ $i ];
		$r['cost']  = $r['qty'] > 0 ? $line_total / $r['qty'] : 0;
		$r['share']  = $share[ $i ];
		$r['picked'] = null === $picked || isset( $picked[ $i ] );
		$hit        = mm_import_variant_by_code( $supplier_id, (string) $r['code'] );
		$r['hit']   = $hit;
		$r['done']  = $hit ? mm_import_done( $hit->id, $doc_ref ) : 0;
		$data['rows'][ $i ] = $r;
		$key = (string) $r['model'];
		if ( ! isset( $models[ $key ] ) ) {
			$models[ $key ] = array( 'rows' => array(), 'material_id' => 0 );
		}
		$models[ $key ]['rows'][] = $i;
		if ( $hit && ! $models[ $key ]['material_id'] ) {
			$models[ $key ]['material_id'] = (int) $hit->material_id;
		}
	}
	foreach ( $models as $key => $g ) {
		$models[ $key ]['material_name'] = '';
		if ( ! $g['material_id'] ) {
			$known = mm_import_material_by_model( $supplier_id, (string) $key );
			if ( $known ) {
				$models[ $key ]['material_id'] = (int) $known->id;
			}
		}
		if ( $models[ $key ]['material_id'] ) {
			$mat = mm_get_material( $models[ $key ]['material_id'] );
			$models[ $key ]['material_name'] = $mat ? $mat->name : '';
		}
	}
	$data['models'] = $models;
	return $data;
}

/* ---------------------------------------------------------------- */
/* Снимки                                                           */
/* ---------------------------------------------------------------- */

function mm_import_save_image( $bytes, $title ) {
	$info = @getimagesizefromstring( $bytes );
	$ext  = array( 'image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp' );
	if ( ! $info || empty( $info['mime'] ) || ! isset( $ext[ $info['mime'] ] ) || strlen( $bytes ) > 5 * MB_IN_BYTES ) {
		return 0;
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$name = sanitize_file_name( 'mm-' . $title . '-' . substr( md5( $bytes ), 0, 8 ) . '.' . $ext[ $info['mime'] ] );
	$up   = wp_upload_bits( $name, null, $bytes );
	if ( ! empty( $up['error'] ) || empty( $up['file'] ) ) {
		return 0;
	}
	$id = wp_insert_attachment(
		array(
			'post_mime_type' => $info['mime'],
			'post_title'     => sanitize_text_field( $title ),
			'post_status'    => 'inherit',
		),
		$up['file']
	);
	if ( ! $id || is_wp_error( $id ) ) {
		return 0;
	}
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $up['file'] ) );
	return (int) $id;
}

/** Снимка от каталога на Макс Пен (по-голяма от миниатюрата в PDF). Връща байтове или ''. */
function mm_maxpen_catalog_bytes( $url, $model, $code ) {
	$url = MM_Maxpen_PDF::catalog_url( (string) $url );
	if ( ! $url ) {
		return '';
	}
	$res = wp_safe_remote_get( $url, array( 'timeout' => 6, 'redirection' => 2, 'limit_response_size' => 2500000 ) );
	if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
		return '';
	}
	foreach ( array_slice( MM_Maxpen_PDF::catalog_candidates( wp_remote_retrieve_body( $res ), $model, $code ), 0, 2 ) as $u ) {
		$img = wp_safe_remote_get( $u, array( 'timeout' => 4, 'redirection' => 2, 'limit_response_size' => 5 * MB_IN_BYTES ) );
		if ( ! is_wp_error( $img ) && 200 === (int) wp_remote_retrieve_response_code( $img ) ) {
			return (string) wp_remote_retrieve_body( $img );
		}
	}
	return '';
}

/* ---------------------------------------------------------------- */
/* Обработчици                                                      */
/* ---------------------------------------------------------------- */

if ( ! function_exists( 'mm_is_uploaded_file' ) ) {
	function mm_is_uploaded_file( $p ) {
		return is_uploaded_file( $p );
	}
}

/** Ключ на адаптера, чийто detect() познава файла; иначе резервния (fallback); иначе ''. */
function mm_detect_importer( $file, array $reg ) {
	foreach ( $reg as $k => $i ) {
		if ( ! empty( $i['detect'] ) && is_callable( $i['detect'] ) && call_user_func( $i['detect'], $file ) ) {
			return $k;
		}
	}
	foreach ( $reg as $k => $i ) {
		if ( ! empty( $i['fallback'] ) ) {
			return $k;
		}
	}
	return '';
}

function mm_handle_import_upload() {
	mm_guard( 'mm_import_upload', 'manage_options', 'import' );
	$reg = mm_importers();
	$key = sanitize_key( (string) mm_post( 'importer' ) );
	if ( 'auto' !== $key && ! isset( $reg[ $key ] ) ) {
		mm_back( 'import', 'e_imp_fmt' );
	}
	$f = isset( $_FILES['pdf'] ) ? $_FILES['pdf'] : array();
	if ( empty( $f['tmp_name'] ) || ! empty( $f['error'] ) || (int) $f['size'] > 5 * MB_IN_BYTES || ! mm_is_uploaded_file( $f['tmp_name'] ) || '%PDF-' !== file_get_contents( $f['tmp_name'], false, null, 0, 5 ) ) {
		mm_back( 'import', 'e_imp_file' );
	}
	if ( 'auto' === $key ) { // разпознаване по съдържание; Макс Пен е резервен, ако нищо друго не пасне
		$key = mm_detect_importer( $f['tmp_name'], $reg );
		if ( '' === $key ) {
			set_transient( 'mm_imp_err_' . get_current_user_id(), 'Форматът не е разпознат. Изберете доставчика ръчно или ми изпратете примерен файл за нов доставчик.', 300 );
			mm_back( 'import', 'e_imp_parse' );
		}
	}
	try {
		$data = call_user_func( $reg[ $key ]['parse'], $f['tmp_name'] );
	} catch ( Throwable $e ) {
		set_transient( 'mm_imp_err_' . get_current_user_id(), mb_substr( $e->getMessage(), 0, 400 ), 300 );
		mm_back( 'import', 'e_imp_parse' );
	}
	$token = strtolower( wp_generate_password( 24, false, false ) );
	set_transient( 'mm_imp_' . $token, array( 'uid' => get_current_user_id(), 'importer' => $key, 'data' => $data ), HOUR_IN_SECONDS );
	wp_safe_redirect( mm_url( 'import', array( 'mm_tok' => $token ) ) );
	exit;
}

function mm_handle_import_apply() {
	global $wpdb;
	mm_guard( 'mm_import_apply', 'manage_options', 'import' );
	$token = sanitize_key( (string) mm_post( 'token' ) );
	$st    = mm_import_state( $token );
	$reg   = mm_importers();
	if ( ! $st || ! isset( $reg[ $st['importer'] ] ) ) {
		mm_back( 'import', 'e_imp_gone' );
	}
	$cat_only   = ! empty( $reg[ $st['importer'] ]['catalog_only'] );
	$cart_stock = $cat_only && '1' === (string) mm_post( 'stock', '0' ); // количка + „заприходи и бройките“
	$cat_only   = $cat_only && ! $cart_stock; // оттук: true = само артикули и снимки
	$markup = mm_parse_decimal( (string) mm_post( 'markup', '' ) );
	$markup = ( null !== $markup && $markup > 0 && $markup < 10000 ) ? (float) $markup : 0.0;
	if ( '1' === (string) mm_post( 'create_only', '0' ) && empty( $reg[ $st['importer'] ]['catalog_only'] ) ) {
		$cat_only = true; // поръчка, но „само създай материалите“: без наличност и без разход (преди инвентаризация)
	}
	if ( ! $cat_only && ! function_exists( 'mf_record_entry' ) ) {
		mm_back( 'import', 'e_imp_fin', array( 'mm_tok' => $token ) );
	}
	if ( mm_engine_problem() ) {
		mm_back( 'import', 'e_imp_engine', array( 'mm_tok' => $token ) );
	}
	$imp  = $reg[ $st['importer'] ];
	$data = $st['data'];
	$ref  = $imp['title'] . ' #' . $data['order'];

	$ship_raw = mm_parse_decimal( mm_post( 'ship', '0' ) );
	$ship     = ( null === $ship_raw || $ship_raw < 0 ) ? 0.0 : round( $ship_raw, 2 );
	$alloc    = '1' === (string) mm_post( 'ship_alloc', '1' );

	$sup = mm_import_find_supplier( $imp['supplier'] );
	if ( ! $sup ) {
		$wpdb->insert( mm_table( 'suppliers' ), array( 'name' => $imp['supplier'], 'code' => $imp['code'] ) );
		$sup = (int) $wpdb->insert_id;
	}
	if ( ! $sup ) {
		mm_back( 'import', 'e_db', array( 'mm_tok' => $token ) );
	}
	$pick = array();
	if ( isset( $_POST['pick'] ) && is_array( $_POST['pick'] ) ) {
		foreach ( array_keys( $_POST['pick'] ) as $k ) {
			if ( is_numeric( $k ) && isset( $data['rows'][ (int) $k ] ) ) {
				$pick[ (int) $k ] = true;
			}
		}
	}
	if ( ! $pick ) {
		mm_back( 'import', 'e_imp_none', array( 'mm_tok' => $token ) );
	}
	$partial = count( $pick ) < count( $data['rows'] );
	$plan    = mm_import_plan( $data, $sup, $ref, $ship, $alloc, $pick );
	$names  = isset( $_POST['name'] ) && is_array( $_POST['name'] ) ? wp_unslash( $_POST['name'] ) : array();
	$cats   = isset( $_POST['cat'] ) && is_array( $_POST['cat'] ) ? wp_unslash( $_POST['cat'] ) : array();
	$newcat = isset( $_POST['newcat'] ) && is_array( $_POST['newcat'] ) ? wp_unslash( $_POST['newcat'] ) : array();
	$use_ct = '1' === (string) mm_post( 'catalog', '0' ) && ! empty( $imp['catalog'] );

	// Всички нови модели трябва да имат име и категория, преди да се запише каквото и да е.
	$cat_ok = array();
	foreach ( mm_get_categories() as $c ) {
		$cat_ok[ (int) $c->id ] = true;
	}
	$mi   = 0;
	$miss = array();
	foreach ( $plan['models'] as $model => $g ) {
		$any = false;
		foreach ( $g['rows'] as $ri ) {
			$any = $any || $plan['rows'][ $ri ]['picked'];
		}
		if ( $any && ! $g['material_id'] ) {
			$nm = isset( $names[ $mi ] ) && is_scalar( $names[ $mi ] ) ? trim( sanitize_text_field( (string) $names[ $mi ] ) ) : '';
			$ct = isset( $cats[ $mi ] ) ? (int) $cats[ $mi ] : 0;
			$nc = isset( $newcat[ $mi ] ) && is_scalar( $newcat[ $mi ] ) ? trim( sanitize_text_field( (string) $newcat[ $mi ] ) ) : '';
			$m1 = '' === $nm;
			$m2 = ! isset( $cat_ok[ $ct ] ) && '' === $nc;
			if ( $m1 || $m2 ) {
				$miss[ $mi ] = array( 'model' => (string) $model, 'name' => $m1, 'cat' => $m2 );
			}
		}
		$mi++;
	}
	if ( $miss ) {
		// Запомня попълненото и показва точно кое липсва (преглед: червени полета и списък).
		$keep_names  = array();
		$keep_cats   = array();
		$keep_newcat = array();
		foreach ( $names as $k => $v ) {
			$keep_names[ (int) $k ] = is_scalar( $v ) ? sanitize_text_field( (string) $v ) : '';
		}
		foreach ( $cats as $k => $v ) {
			$keep_cats[ (int) $k ] = is_scalar( $v ) ? (int) $v : 0;
		}
		foreach ( $newcat as $k => $v ) {
			$keep_newcat[ (int) $k ] = is_scalar( $v ) ? sanitize_text_field( (string) $v ) : '';
		}
		set_transient( 'mm_imp_form_' . get_current_user_id(), array(
			'token'       => $token,
			'miss'        => $miss,
			'names'       => $keep_names,
			'cats'        => $keep_cats,
			'newcat'      => $keep_newcat,
			'pick'        => $pick,
			'create_only' => '1' === (string) mm_post( 'create_only', '0' ),
			'markup'      => sanitize_text_field( (string) mm_post( 'markup', '' ) ),
			'date'        => sanitize_text_field( (string) mm_post( 'date', '' ) ),
			'ship'        => sanitize_text_field( (string) mm_post( 'ship', '' ) ),
			'ship_alloc'  => '1' === (string) mm_post( 'ship_alloc', '1' ) ? '1' : '0',
			'catalog'     => '1' === (string) mm_post( 'catalog', '0' ) ? '1' : '0',
		), 900 );
		mm_back( 'import', 'e_imp_new', array( 'mm_tok' => $token ) );
	}

	// Новите категории се създават след като всичко е проверено (по име, без дубликати).
	foreach ( $plan['models'] as $model => $g ) {
		$i = array_search( $model, array_keys( $plan['models'] ), true );
		$nc = isset( $newcat[ $i ] ) && is_scalar( $newcat[ $i ] ) ? trim( sanitize_text_field( (string) $newcat[ $i ] ) ) : '';
		$any = false;
		foreach ( $g['rows'] as $ri ) {
			$any = $any || $plan['rows'][ $ri ]['picked'];
		}
		if ( $any && ! $g['material_id'] && '' !== $nc ) {
			$cid = mm_import_category( $nc );
			if ( ! $cid ) {
				mm_back( 'import', 'e_db', array( 'mm_tok' => $token ) );
			}
			$cats[ $i ] = $cid;
		}
	}
	$stat = array( 'new_mat' => 0, 'new_var' => 0, 'moved' => 0, 'skipped' => 0, 'photos' => 0, 'errors' => array() );
	$mi   = 0;
	$ct_n = 0;
	$by_url = array();
	$GLOBALS['mm_img_notes'] = array();
	// Снимка за ред: от каталога на доставчика (един адрес = едно теглене), иначе вградената от PDF. Връща id на файл или 0.
	$by_emb    = array();
	$get_photo = function ( $r ) use ( &$ct_n, &$by_url, &$by_emb, $use_ct, $imp ) {
		$photo = 0;
		if ( $use_ct && ! empty( $r['product'] ) && isset( $by_url[ $r['product'] ] ) ) {
			return (int) $by_url[ $r['product'] ];
		}
		if ( $use_ct && $ct_n < 8 && ! empty( $r['product'] ) ) {
			$ct_n++;
			$bytes = call_user_func( ! empty( $imp['image'] ) ? $imp['image'] : 'mm_maxpen_catalog_bytes', $r['product'], $r['model'], $r['code'] );
			if ( '' !== $bytes ) {
				$photo = mm_import_save_image( $bytes, $r['model'] . ' ' . $r['color'] );
				if ( $photo ) {
					$by_url[ $r['product'] ] = $photo;
				} else {
					$GLOBALS['mm_img_notes'][] = 'Снимката от каталога не е jpg/png/webp до 5 МБ.';
				}
			}
		} elseif ( $use_ct && ! empty( $r['product'] ) && $ct_n >= 8 ) {
			$GLOBALS['mm_img_notes'][] = 'Над 8 различни артикула/цвята: останалите без снимка (качете същата поръчка пак, за да се опитат отново).';
		} elseif ( $use_ct && empty( $r['product'] ) ) {
			$GLOBALS['mm_img_notes'][] = 'Няма адрес на артикул в PDF-а за ' . $r['model'] . '.';
		}
		if ( ! $photo && ! empty( $r['embedded'] ) ) {
			$h = md5( $r['embedded'] ); // същата снимка на няколко реда (размери) се записва веднъж
			if ( isset( $by_emb[ $h ] ) ) {
				return (int) $by_emb[ $h ];
			}
			$photo = mm_import_save_image( (string) base64_decode( $r['embedded'], true ), $r['model'] . ' ' . $r['color'] );
			if ( $photo ) {
				$by_emb[ $h ] = $photo;
			}
		}
		return (int) $photo;
	};
	foreach ( $plan['models'] as $model => $g ) {
		$mid = (int) $g['material_id'];
		$nm  = isset( $names[ $mi ] ) && is_scalar( $names[ $mi ] ) ? trim( sanitize_text_field( (string) $names[ $mi ] ) ) : '';
		$ct  = isset( $cats[ $mi ] ) ? (int) $cats[ $mi ] : 0;
		$mi++;
		foreach ( $g['rows'] as $ri ) {
			$r   = $plan['rows'][ $ri ];
			if ( ! $r['picked'] ) {
				continue;
			}
			$vid = $r['hit'] ? (int) $r['hit']->id : 0;
			if ( $r['hit'] ) {
				$mid = (int) $r['hit']->material_id;
			}
			if ( ! $vid ) {
				if ( ! $mid ) {
					$p  = mm_prices( $r['cost'], true, 20 );
					$id = mm_create_material(
						array(
							'category_id'    => $ct,
							'supplier_id'    => $sup,
							'name'           => $nm . ' - ' . $model,
							'sku_base'       => mm_import_sku_base( $imp['code'], $model ),
							'kind'           => 'stock',
							'base_unit'      => 'бр',
							'purchase_unit'  => 'бр',
							'purchase_size'  => '1.0000',
							'vat_rate'       => '20.00',
							'price_with_vat' => 1,
							'price_net'      => mm_dec( $p['net'] ),
							'price_vat'      => mm_dec( $p['vat'] ),
							'price_gross'    => mm_dec( $p['gross'] ),
							'supplier_sku'   => (string) $model,
							'note'           => 'Импорт ' . $ref,
							'active'         => 1,
						),
						array( (string) $r['color'] )
					);
					if ( is_wp_error( $id ) ) {
						$stat['errors'][] = $r['model'] . ' ' . $r['code'] . ': ' . $id->get_error_message();
						continue;
					}
					$mid = (int) $id;
					$stat['new_mat']++;
				} else {
					$added = mm_add_variants( $mid, array( (string) $r['color'] ) );
					if ( is_wp_error( $added ) || ! $added ) {
						$stat['errors'][] = $r['model'] . ' ' . $r['code'] . ': вариантът не можа да се добави (повтарящ се цвят?).';
						continue;
					}
				}
				$free = null;
				foreach ( mm_get_variants( $mid ) as $v ) {
					if ( '' === (string) $v->supplier_code && (string) $v->label === (string) $r['color'] ) {
						$free = $v;
					}
				}
				if ( ! $free ) {
					$stat['errors'][] = $r['model'] . ' ' . $r['code'] . ': не е намерен създаденият вариант.';
					continue;
				}
				$vid = (int) $free->id;
				$wpdb->update( mm_table( 'variants' ), array( 'supplier_code' => (string) $r['code'] ), array( 'id' => $vid ), array( '%s' ), array( '%d' ) );
				$stat['new_var']++;
				$photo = $get_photo( $r );
				if ( $photo ) {
					$wpdb->update( mm_table( 'variants' ), array( 'photo_id' => $photo ), array( 'id' => $vid ), array( '%d' ), array( '%d' ) );
					$wpdb->query( $wpdb->prepare( 'UPDATE ' . mm_table( 'materials' ) . ' SET photo_id=%d WHERE id=%d AND photo_id=0', $photo, $mid ) );
					$stat['photos']++;
				}
			} elseif ( $r['hit'] && ! (int) $r['hit']->photo_id && ( $use_ct || ! empty( $r['embedded'] ) ) ) {
				// вариантът съществува без снимка (напр. първото теглене е пропаднало): опит отново
				$photo = $get_photo( $r );
				if ( $photo ) {
					$wpdb->update( mm_table( 'variants' ), array( 'photo_id' => $photo ), array( 'id' => $vid ), array( '%d' ), array( '%d' ) );
					$wpdb->query( $wpdb->prepare( 'UPDATE ' . mm_table( 'materials' ) . ' SET photo_id=%d WHERE id=%d AND photo_id=0', $photo, $mid ) );
					$stat['photos']++;
				}
			}
			if ( $markup > 0 && (float) $r['cost'] > 0 ) { // продажна цена за препродажба: само ако още няма зададена
				$wpdb->query( $wpdb->prepare( 'UPDATE ' . mm_table( 'variants' ) . ' SET sell_price=%f WHERE id=%d AND (sell_price IS NULL OR sell_price<=0)', mm_price_from_markup( (float) $r['cost'], $markup ), $vid ) );
			}
			if ( $cat_only ) {
				continue; // количка: само артикули и снимки, без наличност и разход
			}
			if ( mm_import_done( $vid, $ref ) ) {
				$stat['skipped']++;
				continue;
			}
			$mv = mm_record_movement(
				$vid,
				'in',
				(float) $r['qty'],
				(float) $r['cost'],
				array(
					'source'       => 'import',
					'doc_ref'      => $ref,
					'supplier_sku' => (string) $r['code'],
					'note'         => 'Цена с ДДС' . ( $r['share'] > 0 ? ', вкл. доставка ' . number_format( $r['share'], 2, ',', '' ) . ' €' : '' ),
				)
			);
			if ( is_wp_error( $mv ) ) {
				$stat['errors'][] = $r['model'] . ' ' . $r['code'] . ': ' . $mv->get_error_message();
				continue;
			}
			$stat['moved']++;
			$p = mm_prices( $r['cost'], true, 20 );
			$wpdb->update( mm_table( 'materials' ), array( 'price_with_vat' => 1, 'price_net' => mm_dec( $p['net'] ), 'price_vat' => mm_dec( $p['vat'] ), 'price_gross' => mm_dec( $p['gross'] ) ), array( 'id' => $mid ) );
		}
	}

	$stat['notes'] = array_values( array_unique( isset( $GLOBALS['mm_img_notes'] ) ? (array) $GLOBALS['mm_img_notes'] : array() ) );

	// Разходът се записва само ако всички редове са заприходени (иначе повторно пускане довършва).
	$stat['finance'] = '';
	if ( $cat_only ) {
		if ( ! $stat['errors'] ) {
			delete_transient( 'mm_imp_' . $token );
		}
	} elseif ( ! $stat['errors'] ) {
		$date = sanitize_text_field( (string) mm_post( 'date', '' ) );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			$date = ! empty( $data['date'] ) ? $data['date'] : wp_date( 'Y-m-d' );
		}
		$grand = mm_parse_decimal( (string) ( isset( $data['grand'] ) ? $data['grand'] : '' ) );
		$items = ( null !== $grand && $grand > 0 && abs( $grand - (float) $data['sum'] ) <= 0.5 ) ? $grand : (float) $data['sum'];
		$fref  = (string) $data['order'];
		if ( $partial ) {
			$items = 0.0;
			$codes = array();
			foreach ( array_keys( $pick ) as $k ) {
				$items  += (float) $data['rows'][ $k ]['total'];
				$codes[] = (string) $data['rows'][ $k ]['code'];
			}
			sort( $codes );
			$fref = $data['order'] . '-' . substr( md5( implode( ',', $codes ) ), 0, 8 );
		}
		$e1    = mf_record_entry(
			array(
				'type'       => 'expense',
				'amount'     => $items + ( $alloc ? $ship : 0 ),
				'date'       => $date,
				'category'   => 'Материали',
				'party'      => $imp['supplier'],
				'source'     => 'import-' . $st['importer'],
				'source_ref' => $fref,
				'note'       => 'Доставка на материали' . ( $partial ? ' (избрани позиции)' : '' ) . ( $alloc && $ship > 0 ? ' (вкл. транспорт)' : '' ),
			)
		);
		$stat['finance'] = is_wp_error( $e1 ) ? 'err' : ( 'exists' === $e1 ? 'exists' : 'ok' );
		if ( ! $alloc && $ship > 0 ) {
			mf_record_entry(
				array(
					'type'       => 'expense',
					'amount'     => $ship,
					'date'       => $date,
					'category'   => 'Доставка',
					'party'      => $imp['supplier'],
					'source'     => 'import-' . $st['importer'],
					'source_ref' => $fref . '-ship',
					'note'       => 'Транспорт към ' . $ref,
				)
			);
		}
		if ( 'err' !== $stat['finance'] ) {
			delete_transient( 'mm_imp_' . $token );
		}
	}
	set_transient( 'mm_imp_res_' . get_current_user_id(), array( 'ref' => $ref, 'stat' => $stat, 'catonly' => $cat_only ), 600 );
	wp_safe_redirect( mm_url( 'import', array( 'mm_res' => 1, 'mm_tok' => $stat['errors'] ? $token : '' ) ) );
	exit;
}

/* ---------------------------------------------------------------- */
/* Екран                                                            */
/* ---------------------------------------------------------------- */

function mm_import_messages() {
	return array(
		'e_imp_fmt'    => 'Непознат доставчик.',
		'e_imp_file'   => 'Невалиден файл. Трябва да е PDF до 5 МБ.',
		'e_imp_gone'   => 'Прегледът е изтекъл. Качете PDF отново.',
		'e_imp_fin'    => 'Плъгинът „Финанси“ не е активен. Активирайте го и опитайте пак.',
		'e_imp_engine' => 'Таблиците не са InnoDB: транзакциите не са безопасни. Импортът е спрян.',
		'e_imp_none'   => 'Изберете поне една позиция за импорт.',
		'e_imp_new'    => 'За всеки нов материал попълнете име и изберете категория (или въведете нова).',
	);
}

function mm_screen_import() {
	mm_notice();
	foreach ( mm_import_messages() as $code => $txt ) {
		if ( mm_get( 'mm_err' ) === $code ) {
			echo '<div class="mfd-alert mfd-alert-err" role="status">' . esc_html( $txt ) . '</div>';
		}
	}
	if ( 'e_imp_parse' === mm_get( 'mm_err' ) ) {
		$e = get_transient( 'mm_imp_err_' . get_current_user_id() );
		echo '<div class="mfd-alert mfd-alert-err" role="status">PDF не е разпознат. Нищо не е записано. ' . esc_html( is_string( $e ) ? $e : '' ) . '</div>';
	}
	$bad = mm_engine_problem();
	if ( $bad ) {
		echo '<div class="mfd-alert mfd-alert-err">Тези таблици не са InnoDB: ' . esc_html( implode( ', ', $bad ) ) . '. Поискайте от хостинга да ги превърне в InnoDB, преди да заприхождавате.</div>';
	}
	if ( ! function_exists( 'mf_record_entry' ) ) {
		echo '<div class="mfd-alert mfd-alert-err">Плъгинът „Финанси“ не е активен: без него импортът не може да запише разхода.</div>';
	}
	$res = mm_get( 'mm_res' ) ? get_transient( 'mm_imp_res_' . get_current_user_id() ) : null;
	if ( is_array( $res ) ) {
		$s = $res['stat'];
		if ( ! empty( $res['catonly'] ) ) {
			echo '<div class="mfd-alert mm-ok" role="status"><strong>' . esc_html( $res['ref'] ) . '</strong>: нови материали ' . (int) $s['new_mat'] . ', нови варианти ' . (int) $s['new_var'] . ', снимки ' . (int) $s['photos'] . '. Без наличност и без разход. Бройките ги въведи с „Инвентаризация“ (или „Движение“); ако после качиш същия документ за заприхождаване, ще се добавят като нови бройки.</div>';
		} else
		echo '<div class="mfd-alert mm-ok" role="status"><strong>' . esc_html( $res['ref'] ) . '</strong>: нови материали ' . (int) $s['new_mat'] . ', нови варианти ' . (int) $s['new_var'] . ', заприходени реда ' . (int) $s['moved'] . ', пропуснати (вече заприходени) ' . (int) $s['skipped'] . ', снимки ' . (int) $s['photos'] . '. Разход във Финанси: ' . esc_html( array( 'ok' => 'записан', 'exists' => 'вече съществуваше', 'err' => 'ГРЕШКА', '' => 'не е записан (има грешки)' )[ $s['finance'] ] ) . '.</div>';
		if ( ! empty( $s['notes'] ) ) {
			echo '<div class="mfd-alert mfd-alert-err"><strong>Снимки:</strong> ' . esc_html( implode( ' · ', $s['notes'] ) ) . '</div>';
		}
		foreach ( $s['errors'] as $e ) {
			echo '<div class="mfd-alert mfd-alert-err">' . esc_html( $e ) . '</div>';
		}
		if ( $s['errors'] ) {
			echo '<p class="mm-hint">Нищо не се дублира: можете да натиснете „Заприходи“ отново, за да се довършат останалите редове.</p>';
		}
	}
	$token = sanitize_key( mm_get( 'mm_tok' ) );
	$st    = $token ? mm_import_state( $token ) : null;
	if ( ! $st ) {
		mm_import_upload_form();
		return;
	}
	mm_import_preview( $token, $st );
}

function mm_import_upload_form() {
	mm_form_open( 'mm_import_upload', true );
	echo '<div class="mm-grid"><label>Доставчик<select class="mfd-field" name="importer"><option value="auto">Автоматично разпознаване</option>';
	foreach ( mm_importers() as $k => $i ) {
		echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $i['title'] ) . '</option>';
	}
	echo '</select></label><label>PDF на поръчката (до 5 МБ)<input class="mfd-field" type="file" name="pdf" accept="application/pdf,.pdf" required></label></div>';
	echo '<button class="mfd-btn" type="submit">Прочети и покажи преглед</button></form>';
	echo '<p class="mm-hint">';
	foreach ( mm_importers() as $i ) {
		if ( ! empty( $i['hint'] ) ) {
			echo esc_html( $i['hint'] ) . '<br>';
		}
	}
	echo 'Първо ще видите преглед; нищо не се записва, докато не потвърдите.</p>';
}

function mm_import_preview( $token, array $st ) {
	$reg  = mm_importers();
	$imp  = $reg[ $st['importer'] ];
	$data = $st['data'];
	$cat_only = ! empty( $imp['catalog_only'] );
	$ref  = $imp['title'] . ' #' . $data['order'];
	$sup  = mm_import_find_supplier( $imp['supplier'] );
	$ship = mm_parse_decimal( mm_get( 'ship', isset( $data['ship'] ) ? (string) $data['ship'] : '0' ) );
	$ship = ( null === $ship || $ship < 0 ) ? 0.0 : $ship;
	$plan = mm_import_plan( $data, $sup, $ref, $ship, true );
	$cats = array();
	foreach ( mm_get_categories() as $c ) {
		$cats[ $c->id ] = $c->name;
	}

	echo '<h2 class="mm-h2">Преглед: ' . esc_html( $ref ) . '</h2>';
	$diff = round( (float) mm_parse_decimal( (string) $data['grand'] ) - (float) $data['sum'], 4 );
	echo '<p class="mm-hint">Редове с ДДС: ' . esc_html( mm_money( $data['sum'] ) ) . ' · Общо по документа: ' . esc_html( $data['grand'] ) . ' €' . ( abs( $diff ) > 0 ? ' · разлика ' . esc_html( number_format( $diff, 4, ',', '' ) ) . ' € (закръгляне на доставчика; не се разпределя, разходът се записва по „Общо“)' : '' ) . '. Единична цена = сума на реда с ДДС ÷ бройки (фирмата не е по ДДС, цената е с ДДС).</p>';
	if ( ! $sup ) {
		echo '<p class="mm-hint">Доставчикът „' . esc_html( $imp['supplier'] ) . '“ ще бъде създаден.</p>';
	}
	if ( ! $cat_only && ! function_exists( 'mf_record_entry' ) ) {
		echo '<div class="mfd-alert mfd-alert-err">Активирайте „Финанси“, за да може да се заприходи.</div>';
	}

	$keep = ( 'e_imp_new' === mm_get( 'mm_err' ) ) ? get_transient( 'mm_imp_form_' . get_current_user_id() ) : null;
	if ( ! is_array( $keep ) || ( isset( $keep['token'] ) && $keep['token'] !== $token ) ) {
		$keep = null;
	}
	$miss = $keep ? (array) $keep['miss'] : array();
	if ( $miss ) {
		$parts = array();
		foreach ( $miss as $mm_ ) {
			$what    = ( $mm_['name'] && $mm_['cat'] ) ? 'име и категория' : ( $mm_['name'] ? 'име' : 'категория' );
			$parts[] = $mm_['model'] . ': липсва ' . $what;
		}
		echo '<div class="mfd-alert mfd-alert-err" id="mm-imp-miss" role="alert"><strong>Нищо не е записано.</strong> Допълнете червените полета: ' . esc_html( implode( ' · ', $parts ) ) . '</div>';
	}
	mm_form_open( 'mm_import_apply' );
	if ( ! $cat_only ) {
		echo '<div class="mm-co"><label class="mm-check"><input type="checkbox" name="create_only" value="1"' . ( $keep && ! empty( $keep['create_only'] ) ? ' checked' : '' ) . '> <span><strong>Само създай материалите</strong><br>Без наличност и без разход във Финанси. За стока, която вече имам и ще преброя с инвентаризация.</span></label></div>';
	}
	echo '<div class="mm-co"><label>Надценка за препродажба, % (по избор)<input class="mfd-field mm-narrow" name="markup" inputmode="decimal" placeholder="напр. 80" value="' . esc_attr( $keep && ! empty( $keep['markup'] ) ? $keep['markup'] : '' ) . '"></label><div class="mm-hint">Задава продажна цена на всеки материал от този документ = цена за бройка с ДДС + надценката (напр. 80% върху 0,50 € = 0,90 €). Не променя вече зададени продажни цени. После я поправяш в материала.</div></div>';
	echo '<p class="mm-hint">Махнете отметката на позициите, които не искате (спрени от производство, ненужни). Неотметнатите не се създават, не се заприходяват и не влизат в разхода. Останалите можете да импортирате по-късно от същия PDF.</p>';
	echo '<input type="hidden" name="token" value="' . esc_attr( $token ) . '">';
	echo '<p class="mm-act mm-imp-bar"><button class="mfd-btn mm-alt" type="button" data-imp-all="1">Отметни всички</button> <button class="mfd-btn mm-alt" type="button" data-imp-all="0">Махни всички</button> <strong id="mm-imp-sum" aria-live="polite"></strong></p>';
	$mi = 0;
	foreach ( $plan['models'] as $model => $g ) {
		$em = isset( $miss[ $mi ] ) ? $miss[ $mi ] : null;
		echo '<div class="mm-card' . ( $em ? ' mm-card-err' : '' ) . '"><h3 class="mm-h2">' . esc_html( $model ) . ( $g['material_id'] ? ' → съществуващ материал: ' . $g['material_name'] : ' → нов материал (SKU ' . mm_import_sku_base( $imp['code'], $model ) . ')' ) . '</h3>';
		if ( ! $g['material_id'] ) {
			$v_n  = $keep && isset( $keep['names'][ $mi ] ) ? $keep['names'][ $mi ] : '';
			$v_c  = $keep && isset( $keep['cats'][ $mi ] ) ? (int) $keep['cats'][ $mi ] : 0;
			$v_nc = $keep && isset( $keep['newcat'][ $mi ] ) ? $keep['newcat'][ $mi ] : '';
			echo '<div class="mm-grid"><label' . ( $em && $em['name'] ? ' class="mm-field-err"' : '' ) . '>Име (напр. Химикалка). Към него се добавя „ - ' . esc_attr( $model ) . '“<input class="mfd-field" name="name[' . (int) $mi . ']" value="' . esc_attr( $v_n ) . '" maxlength="150" placeholder="Химикалка" data-need-name="1">' . ( $em && $em['name'] ? '<span class="mm-err-txt">Липсва име</span>' : '' ) . '</label>';
			echo '<label' . ( $em && $em['cat'] ? ' class="mm-field-err"' : '' ) . '>Категория' . mm_select( 'cat[' . (int) $mi . ']', $cats, $v_c, '— изберете —' ) . ( $em && $em['cat'] ? '<span class="mm-err-txt">Изберете категория или въведете нова</span>' : '' ) . '</label>';
			echo '<label' . ( $em && $em['cat'] ? ' class="mm-field-err"' : '' ) . '>…или нова категория<input class="mfd-field" name="newcat[' . (int) $mi . ']" value="' . esc_attr( $v_nc ) . '" maxlength="190" placeholder="напр. Химикалки"></label></div>';
		}
		echo '<p class="mm-act"><button class="mfd-btn mm-alt" type="button" data-imp-grp="1">Отметни тази група</button> <button class="mfd-btn mm-alt" type="button" data-imp-grp="0">Махни тази група</button></p><table class="mfd-table mm-table mm-imp" data-imp-tbl="1"><thead><tr><th>Внеси</th><th></th><th>Артикул</th><th>Цвят</th><th class="num">Бр.</th><th class="num">Ред с ДДС</th><th class="num">Цена/бр.</th><th>Статус</th></tr></thead><tbody>';
		foreach ( $g['rows'] as $ri ) {
			$r   = $plan['rows'][ $ri ];
			$img = ! empty( $r['embedded'] ) ? '<img src="data:image/' . ( 0 === strpos( $r['embedded'], '/9j/' ) ? 'jpeg' : 'png' ) . ';base64,' . esc_attr( $r['embedded'] ) . '" alt="" width="40" height="40">' : '<span class="mm-nophoto">▤</span>';
			if ( $r['hit'] ) {
				$status = $r['done'] ? 'вече заприходено' . ( ! empty( $imp['catalog'] ) && ! (int) $r['hit']->photo_id ? ' · без снимка: ще се опита пак' : '' ) : 'съществува (' . $r['hit']->sku . ') → +' . $r['qty'];
			} else {
				$status = 'нов вариант';
			}
			$cartdone = ( ! $cat_only && $r['hit'] ) ? mm_import_cart_done( $r['hit']->id ) : 0;
			if ( $cartdone ) {
				$status .= ' · ВЕЧЕ заприходено от количка (не отмятай, ако е същата стока)';
			}
			if ( $cat_only ) {
				$status = $r['hit'] ? 'съществува (' . $r['hit']->sku . ')' . ( (int) $r['hit']->photo_id ? '' : ' · ще получи снимка' ) : 'нов вариант';
			}
			if ( $cat_only ) {
				$chk = ( $r['hit'] && (int) $r['hit']->photo_id ) ? '' : ' checked';
			} elseif ( $cartdone ) {
				$chk = '';
			} else {
				$chk = ( $r['done'] && ! ( ! empty( $imp['catalog'] ) && $r['hit'] && ! (int) $r['hit']->photo_id ) ) ? '' : ' checked';
			}
			$ttl = ! empty( $r['title'] ) ? $r['title'] : '';
			if ( $keep ) {
				$chk = isset( $keep['pick'][ $ri ] ) ? ' checked' : '';
			}
			echo '<tr><td><input type="checkbox" name="pick[' . (int) $ri . ']" value="1" data-total="' . esc_attr( number_format( (float) $r['total'], 2, '.', '' ) ) . '"' . $chk . ' aria-label="Внеси"></td><td>' . $img . '</td><td>' . ( '' !== $ttl ? '<div class="mm-title">' . esc_html( $ttl ) . '</div>' : '' ) . '<div class="mm-hint">' . esc_html( $r['code'] ) . '</div></td><td>' . esc_html( $r['color'] ) . '</td><td class="num">' . (int) $r['qty'] . '</td><td class="num">' . esc_html( mm_money( $r['total'] ) ) . '</td><td class="num">' . esc_html( mm_cost_fmt( $r['cost'] ) ) . '</td><td>' . esc_html( $status ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
		$mi++;
	}
	if ( $cat_only ) {
		echo '<input type="hidden" name="ship" value="0"><input type="hidden" name="ship_alloc" value="1">';
		echo '<div class="mm-grid"><label class="mm-check"><input type="checkbox" name="stock" value="1"> Заприходи и бройките (стоката е получена или ще бъде взета) и запиши разхода</label>';
		echo '<label>Дата<input class="mfd-field" type="date" name="date" value="' . esc_attr( ! empty( $data['date'] ) ? $data['date'] : wp_date( 'Y-m-d' ) ) . '"></label></div>';
		echo '<script>'.$GLOBALS['mm_imp_js'].'</script>';
		echo '<button class="mfd-btn" type="submit">Продължи</button><p class="mm-hint">Без отметка: само артикули и снимки (без наличност и разход). С отметка: бройките влизат в склада и се записва разход по цена с ДДС. Не качвай после и PDF-а на самата поръчка за същата стока: бройките ще се удвоят (при поръчката редовете, заприходени от количка, се предупреждават и са неотметнати).</p></form>';
		return;
	}
	echo '<div class="mm-grid"><label>Дата на поръчката' . ( empty( $data['date'] ) ? ' (не е прочетена от PDF, проверете)' : '' ) . '<input class="mfd-field" type="date" name="date" value="' . esc_attr( ! empty( $data['date'] ) ? $data['date'] : wp_date( 'Y-m-d' ) ) . '" required></label><label>Транспорт (€ с ДДС, ако го плащате отделно)<input class="mfd-field" name="ship" inputmode="decimal" value="' . esc_attr( number_format( $ship, 2, '.', '' ) ) . '"></label>';
	echo '<label>Транспорт<select class="mfd-field" name="ship_alloc"><option value="1">Добави към себестойността (по стойност)</option><option value="0">Само като отделен разход</option></select></label>';
	if ( ! empty( $imp['catalog'] ) && ! empty( $imp['no_embedded'] ) ) {
		echo '<input type="hidden" name="catalog" value="1"><p class="mm-hint">Снимките се теглят от сайта на доставчика (до 8 различни цвята наведнъж; останалите без снимка).</p>';
	} elseif ( ! empty( $imp['catalog'] ) ) {
		echo '<label>Снимки<select class="mfd-field" name="catalog"><option value="0">От PDF (бързо, 120 px)</option><option value="1">От каталога, при липса от PDF (по-бавно)</option></select></label>';
	}
	echo '</div><p class="mm-hint">Ако транспортът е различен от 0, цените по-горе ще се променят при записа (разпределят се по стойност, до цент). ' . ( isset( $data['ship'] ) ? 'Доставката е прочетена от поръчката; променете я, ако е друга.' : 'В тази поръчка доставката е „плащане на куриер“ и не е в PDF.' ) . '</p>';
	echo '<script>' . $GLOBALS['mm_imp_js'] . '</script>';
	echo '<button class="mfd-btn" type="submit">Заприходи и запиши разхода</button></form>';
}
