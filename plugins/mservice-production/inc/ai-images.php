<?php
/**
 * AI снимки на готови продукти (OpenAI gpt-image, /v1/images/edits).
 * Качваш снимка на артикула (+ по избор дизайн) -> AI прави мокъп -> записва се в Медия и към продукта.
 * Ключът е само за админ: по-добре като константа PR_OPENAI_KEY в wp-config.php, иначе настройка (не се показва обратно).
 * ВНИМАНИЕ: качените снимки се изпращат към OpenAI. Заявката е синхронна (чака се до ~2 мин.).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

foreach ( array( 'gen_image', 'main_image', 'delete_image', 'save_ai' ) as $pr_a ) {
	add_action( 'admin_post_pr_' . $pr_a, 'pr_handle_' . $pr_a );
}
unset( $pr_a );

add_filter( 'pr_messages', 'pr_ai_messages' );
function pr_ai_messages( $m ) {
	$m['e_aitext'] = 'За „Само със свой текст“ напиши указанията в полето.';
	return $m + array(
		'e_aikey'   => 'Няма записан OpenAI ключ. Добавете го в „Настройки на AI“ по-долу.',
		'e_aiimg'   => 'Качете снимка на артикула (JPG, PNG или WebP, до 8 MB).',
		'e_aidesign' => 'Снимката на дизайна не е валидна (JPG, PNG или WebP, до 8 MB).',
		'e_ailimit' => 'Достигнат е дневният лимит на генерирания (пази от неочаквани разходи).',
		'e_aifail'  => 'Генерирането не успя.',
		'e_aistore' => 'Снимката е генерирана, но не успя да се запише в Медия. Опитайте отново.',
		'e_aiimgid' => 'Снимката не е намерена.',
	);
}

const PR_AI_MAX_BYTES = 8388608;

function pr_ai_key() {
	if ( defined( 'PR_OPENAI_KEY' ) && '' !== (string) PR_OPENAI_KEY ) {
		return (string) PR_OPENAI_KEY;
	}
	return trim( (string) get_option( 'pr_ai_key', '' ) );
}

function pr_ai_settings() {
	$q = (string) get_option( 'pr_ai_quality', 'medium' );
	$s = (string) get_option( 'pr_ai_size', '1024x1024' );
	$m = trim( (string) get_option( 'pr_ai_model', '' ) );
	return array(
		'model'   => '' !== $m ? $m : 'gpt-image-2.5-flare',
		'quality' => in_array( $q, array( 'low', 'medium', 'high' ), true ) ? $q : 'medium',
		'size'    => in_array( $s, array( '1024x1024', '1536x1024', '1024x1536' ), true ) ? $s : '1024x1024',
	);
}

function pr_ai_daily_limit() {
	return (int) apply_filters( 'pr_ai_daily_limit', 40 );
}

function pr_ai_used_today() {
	$d = get_option( 'pr_ai_day', array() );
	return is_array( $d ) && isset( $d['d'], $d['n'] ) && gmdate( 'Y-m-d' ) === $d['d'] ? (int) $d['n'] : 0;
}

function pr_ai_count_use() {
	update_option( 'pr_ai_day', array( 'd' => gmdate( 'Y-m-d' ), 'n' => pr_ai_used_today() + 1 ), false );
}

/** Запазени текстове към снимките (най-новите първи, до 30): array( array( t, pid ) ). */
function pr_ai_texts() {
	$v = get_option( 'pr_ai_texts', array() );
	return is_array( $v ) ? $v : array();
}

function pr_ai_text_save( $text, $pid ) {
	$text = trim( (string) $text );
	if ( '' === $text ) {
		return;
	}
	$out = array( array( 't' => mb_substr( $text, 0, 600 ), 'pid' => (int) $pid ) );
	foreach ( pr_ai_texts() as $x ) {
		if ( isset( $x['t'] ) && $x['t'] !== $text && count( $out ) < 30 ) {
			$out[] = $x;
		}
	}
	update_option( 'pr_ai_texts', $out, false );
}

function pr_ai_default_prompt( $has_design ) {
	if ( $has_design ) {
		return 'Create a realistic, high-quality product photo for an online shop. Image 1 is the blank product, image 2 is the artwork/design. '
			. 'Apply the artwork onto the product exactly as it would physically appear (print or engraving), keeping the product\'s shape, colour, material and proportions unchanged '
			. 'and the artwork\'s colours and proportions undistorted.';
	}
	return 'Create a realistic, high-quality product photo for an online shop of the product in the image. '
		. 'Keep the product itself completely unchanged (shape, colour, material, any print or engraving).';
}

function pr_ai_scene_labels() {
	return array( 1 => 'Студио', 2 => 'Живот (UGC)', 3 => 'Детайл / подарък' );
}

/** Подразбиращи се стил и 3 сцени за бранд (разпознава се по името). Английски – моделът го разбира най-добре. */
function pr_ai_brand_defaults( $brand ) {
	$b = mb_strtolower( (string) $brand );
	if ( false !== strpos( $b, 'euforia' ) || false !== strpos( $b, 'еуфория' ) ) {
		return array(
			'style'  => 'Brand: Euforia, a gift shop for personalised gifts. Mood: warm, cozy, family-oriented and personal - gifts for loved ones, birthdays, anniversaries and family moments. Soft natural daylight, warm tones, natural textures (wood, linen, ribbon, kraft paper), gentle and emotional, handmade feel.',
			'scenes' => array(
				1 => 'Studio shot: the product centered on a soft warm cream background with a subtle wooden or linen surface, front-facing, gentle soft shadow.',
				2 => 'Lifestyle, user-generated-content style (looks like a real customer\'s phone photo, natural and slightly candid): the product being given or enjoyed in a cozy home moment with family - hands of different ages, kitchen table or living room, warm light. No faces shown.',
				3 => 'Gift scene: the product presented as a beautiful personalised gift with kraft or gift wrap, ribbon and a small blank tag, close and intimate framing.',
			),
		);
	}
	if ( false !== strpos( $b, 'brandero' ) || false !== strpos( $b, 'брандеро' ) ) {
		return array(
			'style'  => 'Brand: Brandero, corporate branded gifts. Mood: professional, corporate, tight and polished - a premium business gift. Clean composition, restrained palette (white, grey, navy), crisp lighting, minimal props, strong focus on the product and its branding.',
			'scenes' => array(
				1 => 'Studio shot: the product centered on a clean light-grey seamless background, crisp lighting, sharp edges, subtle reflection.',
				2 => 'Lifestyle, user-generated-content style (looks like a real photo from a business client): the product on a tidy modern office desk next to a laptop and notebook, natural window light. No faces.',
				3 => 'Detail shot: tight close-up on the printed or engraved branding of the product, shallow depth of field, premium corporate feel.',
			),
		);
	}
	return array(
		'style'  => 'Clean, bright, professional e-commerce look with natural, true-to-life colours.',
		'scenes' => array(
			1 => 'Studio shot: the product centered on a clean light neutral background, soft studio lighting, gentle shadow.',
			2 => 'Lifestyle, user-generated-content style (looks like a real customer\'s phone photo, natural and slightly candid): the product in everyday use in a realistic setting. No faces.',
			3 => 'Detail shot: close-up of the product and its print or engraving, shallow depth of field.',
		),
	);
}

/** Стил и сцени за бранд: записаните настройки имат предимство; празно поле = подразбиращото се. */
function pr_ai_brand_config( $brand ) {
	$cfg = pr_ai_brand_defaults( $brand );
	$all = get_option( 'pr_ai_styles', array() );
	$o   = is_array( $all ) && isset( $all[ $brand ] ) && is_array( $all[ $brand ] ) ? $all[ $brand ] : array();
	if ( ! empty( $o['style'] ) && is_string( $o['style'] ) ) {
		$cfg['style'] = $o['style'];
	}
	for ( $n = 1; $n <= 3; $n++ ) {
		if ( ! empty( $o['scenes'][ $n ] ) && is_string( $o['scenes'][ $n ] ) ) {
			$cfg['scenes'][ $n ] = $o['scenes'][ $n ];
		}
	}
	return $cfg;
}

function pr_ai_build_prompt( $product_name, $brand, $scene, $has_design, $extra ) {
	if ( 0 === (int) $scene ) { // само със свой текст: без автоматичния стил и сцена на бранда
		return pr_ai_default_prompt( $has_design )
			. ' Product: ' . $product_name . '.'
			. ' Instructions from the shop owner, follow them exactly and they take priority over anything above: ' . mb_substr( $extra, 0, 600 )
			. ' No watermark and no added text or logos other than those already on the product or in the supplied artwork.';
	}
	$cfg = pr_ai_brand_config( $brand );
	$scene = isset( $cfg['scenes'][ $scene ] ) ? (int) $scene : 1;
	return pr_ai_default_prompt( $has_design )
		. ' Product: ' . $product_name . '.'
		. ' Style: ' . $cfg['style']
		. ' Scene: ' . $cfg['scenes'][ $scene ]
		. ' No watermark and no added text or logos other than those already on the product.'
		. ( '' !== $extra ? ' Additional instructions from the shop owner (they take priority over the style and scene above): ' . mb_substr( $extra, 0, 600 ) : '' );
}

/** multipart/form-data: WordPress няма помощник за това. Връща [body, boundary]. */
function pr_ai_multipart( array $fields, array $files ) {
	$b    = 'prai' . md5( uniqid( '', true ) );
	$body = '';
	foreach ( $fields as $k => $v ) {
		$body .= '--' . $b . "\r\nContent-Disposition: form-data; name=\"" . $k . "\"\r\n\r\n" . $v . "\r\n";
	}
	foreach ( $files as $f ) {
		$body .= '--' . $b . "\r\nContent-Disposition: form-data; name=\"" . $f['field'] . '"; filename="' . $f['name'] . "\"\r\nContent-Type: " . $f['mime'] . "\r\n\r\n" . $f['bytes'] . "\r\n";
	}
	return array( $body . '--' . $b . "--\r\n", $b );
}

/** Връща array( 'ok' => bool, 'bytes' => PNG|null, 'err' => string ). */
function pr_ai_request( array $files, $prompt, $size = '' ) {
	$key = pr_ai_key();
	if ( '' === $key ) {
		return array( 'ok' => false, 'bytes' => null, 'err' => 'Няма ключ.' );
	}
	$st = pr_ai_settings();
	if ( in_array( $size, array( '1024x1024', '1536x1024', '1024x1536' ), true ) ) {
		$st['size'] = $size; // формат само за тази снимка
	}
	list( $body, $boundary ) = pr_ai_multipart(
		array( 'model' => $st['model'], 'prompt' => $prompt, 'size' => $st['size'], 'quality' => $st['quality'], 'n' => '1' ),
		$files
	);
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 180 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}
	$r = wp_remote_post( 'https://api.openai.com/v1/images/edits', array(
		'timeout' => 170,
		'headers' => array( 'Authorization' => 'Bearer ' . $key, 'Content-Type' => 'multipart/form-data; boundary=' . $boundary ),
		'body'    => $body,
	) );
	if ( is_wp_error( $r ) ) {
		return array( 'ok' => false, 'bytes' => null, 'err' => 'Връзката с OpenAI не успя: ' . $r->get_error_message() );
	}
	$code = (int) wp_remote_retrieve_response_code( $r );
	$j    = json_decode( (string) wp_remote_retrieve_body( $r ), true );
	if ( 200 !== $code || ! is_array( $j ) ) {
		$msg = is_array( $j ) && isset( $j['error']['message'] ) ? (string) $j['error']['message'] : 'HTTP ' . $code;
		$msg = preg_replace( '/sk-[A-Za-z0-9_\-\*\.]+/', 'sk-…', $msg );
		return array( 'ok' => false, 'bytes' => null, 'err' => mb_substr( $msg, 0, 300 ) );
	}
	$b64 = isset( $j['data'][0]['b64_json'] ) ? (string) $j['data'][0]['b64_json'] : '';
	$img = '' !== $b64 ? base64_decode( $b64, true ) : false;
	if ( false === $img || '' === $img || ! @getimagesizefromstring( $img ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
		return array( 'ok' => false, 'bytes' => null, 'err' => 'OpenAI не върна снимка (възможно е да е отказано по съдържание).' );
	}
	return array( 'ok' => true, 'bytes' => $img, 'err' => '' );
}

/** Качен файл -> array( field, name, mime, bytes ) или null. */
function pr_ai_read_upload( $field, $out_field ) {
	if ( empty( $_FILES[ $field ] ) || ! is_array( $_FILES[ $field ] ) || ! isset( $_FILES[ $field ]['tmp_name'], $_FILES[ $field ]['error'], $_FILES[ $field ]['size'] ) ) {
		return null;
	}
	$f = $_FILES[ $field ];
	if ( UPLOAD_ERR_NO_FILE === (int) $f['error'] ) {
		return null; // празно поле за файл (браузърът го изпраща като error=4) = няма качен файл, не грешка
	}
	if ( UPLOAD_ERR_OK !== (int) $f['error'] || (int) $f['size'] <= 0 || (int) $f['size'] > PR_AI_MAX_BYTES ) {
		return false;
	}
	$tmp = (string) $f['tmp_name'];
	if ( ! apply_filters( 'pr_ai_is_uploaded', is_uploaded_file( $tmp ), $tmp ) ) {
		return false;
	}
	return pr_ai_file_part( file_get_contents( $tmp ), $field, $out_field );
}

/** Байтове на снимка -> част за заявката (само JPG/PNG/WebP, до 8 MB) или false. */
function pr_ai_file_part( $bytes, $name, $out_field ) {
	$info = ( false === $bytes || '' === $bytes || strlen( $bytes ) > PR_AI_MAX_BYTES ) ? false : @getimagesizefromstring( $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	$ext  = array( 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp' );
	if ( ! $info || ! isset( $ext[ $info['mime'] ] ) ) {
		return false;
	}
	return array( 'field' => $out_field, 'name' => $name . '.' . $ext[ $info['mime'] ], 'mime' => $info['mime'], 'bytes' => $bytes );
}

/**
 * Снимките на материалите, вложени в продукта: attachment id => име. Само от директните редове
 * с материал (вариантът има предимство пред снимката на материала).
 */
function pr_product_source_photos( $product_id ) {
	$out = array();
	if ( ! function_exists( 'mm_get_variant_rows' ) ) {
		return $out;
	}
	foreach ( pr_product_lines( $product_id ) as $l ) {
		if ( 'model' === $l->kind ) { // избираем модел (тениска): снимките на неговите варианти (по цвят)
			foreach ( pr_model_variants( (int) $l->ref_id ) as $r ) {
				$own = isset( $r->photo_id ) ? (int) $r->photo_id : 0;
				$att = $own > 0 ? $own : ( isset( $r->mphoto ) ? (int) $r->mphoto : 0 );
				if ( $att > 0 && ! isset( $out[ $att ] ) && count( $out ) < 40 ) {
					$out[ $att ] = $r->mname . ( '' !== (string) $r->label ? ' · ' . $r->label : '' );
				}
			}
			continue;
		}
		if ( 'variant' !== $l->kind ) {
			continue;
		}
		$rows = mm_get_variant_rows( array( 'id' => (int) $l->ref_id ), 1 );
		if ( ! $rows ) {
			continue;
		}
		$r   = $rows[0];
		$own = isset( $r->photo_id ) ? (int) $r->photo_id : 0;
		$att = $own > 0 ? $own : ( isset( $r->mphoto ) ? (int) $r->mphoto : 0 );
		if ( $att > 0 && ! isset( $out[ $att ] ) ) {
			$out[ $att ] = $r->mname . ( '' !== (string) $r->label ? ' · ' . $r->label : '' );
		}
	}
	return $out;
}

/** Записва в Медия. Връща attachment id или 0. */
function pr_ai_store( $bytes, $product_id ) {
	$up = wp_upload_bits( 'pr-' . (int) $product_id . '-' . time() . '.png', null, $bytes );
	if ( ! is_array( $up ) || ! empty( $up['error'] ) || empty( $up['file'] ) ) {
		return 0;
	}
	$att = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => 'AI снимка · продукт ' . (int) $product_id, 'post_content' => '', 'post_status' => 'inherit' ), $up['file'] );
	if ( ! $att || is_wp_error( $att ) ) {
		return 0;
	}
	if ( defined( 'ABSPATH' ) && file_exists( ABSPATH . 'wp-admin/includes/image.php' ) ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';
	}
	if ( function_exists( 'wp_generate_attachment_metadata' ) ) {
		wp_update_attachment_metadata( $att, wp_generate_attachment_metadata( $att, $up['file'] ) );
	}
	return (int) $att;
}

function pr_product_images( $product_id ) {
	global $wpdb;
	return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . pr_table( 'product_images' ) . ' WHERE product_id=%d ORDER BY is_main DESC, id DESC', (int) $product_id ) );
}

/** Снимка от материала за продукт без собствена: product_id => attachment_id (първият ред материал/модел със снимка). Една заявка + кеш на вариантите. */
function pr_material_fallback_photos() {
	global $wpdb;
	$out = array();
	if ( ! function_exists( 'mm_get_variant_rows' ) ) {
		return $out;
	}
	$by_id  = array();
	$by_mat = array();
	foreach ( mm_get_variant_rows( array(), 5000 ) as $v ) {
		$own = isset( $v->photo_id ) ? (int) $v->photo_id : 0;
		$att = $own > 0 ? $own : ( isset( $v->mphoto ) ? (int) $v->mphoto : 0 );
		if ( $att > 0 ) {
			$by_id[ (int) $v->id ] = $att;
			if ( ! isset( $by_mat[ (int) $v->material_id ] ) ) {
				$by_mat[ (int) $v->material_id ] = $att;
			}
		}
	}
	foreach ( (array) $wpdb->get_results( "SELECT product_id, kind, ref_id FROM " . pr_table( 'product_lines' ) . " WHERE kind IN ('variant','model') ORDER BY id" ) as $l ) {
		$pid = (int) $l->product_id;
		if ( isset( $out[ $pid ] ) ) {
			continue;
		}
		$att = 'model' === $l->kind ? ( isset( $by_mat[ (int) $l->ref_id ] ) ? $by_mat[ (int) $l->ref_id ] : 0 ) : ( isset( $by_id[ (int) $l->ref_id ] ) ? $by_id[ (int) $l->ref_id ] : 0 );
		if ( $att > 0 ) {
			$out[ $pid ] = $att;
		}
	}
	return $out;
}

/** Основни снимки за списък: product_id => attachment_id (основната, иначе най-новата; ако няма - снимката на материала). Една заявка за всички. */
function pr_main_image_ids() {
	global $wpdb;
	$out = array();
	foreach ( (array) $wpdb->get_results( 'SELECT product_id, attachment_id FROM ' . pr_table( 'product_images' ) . ' ORDER BY is_main ASC, id ASC' ) as $r ) {
		$out[ (int) $r->product_id ] = (int) $r->attachment_id; // по-късните редове (основна/най-нова) презаписват
	}
	foreach ( pr_material_fallback_photos() as $pid => $att ) {
		if ( empty( $out[ $pid ] ) ) {
			$out[ $pid ] = $att;
		}
	}
	return $out;
}

/** Миниатюра 48x48, която се увеличава при посочване (мишка) и при щракване (цял екран). */
function pr_thumb_html( $attachment_id, $alt = '' ) {
	if ( ! $attachment_id || ! function_exists( 'wp_get_attachment_image_url' ) ) {
		return '<span class="mm-nophoto" title="Няма снимка">–</span>';
	}
	$thumb = wp_get_attachment_image_url( (int) $attachment_id, 'thumbnail' );
	$full  = wp_get_attachment_url( (int) $attachment_id );
	if ( ! $thumb || ! $full ) {
		return '<span class="mm-nophoto" title="Файлът липсва">–</span>';
	}
	return '<a href="' . esc_url( $full ) . '" class="mm-zoom" aria-label="Увеличи снимката"><img src="' . esc_url( $thumb ) . '" alt="' . esc_attr( $alt ) . '" loading="lazy" width="48" height="48"></a>';
}

/** Изтрива снимките на продукта (редове + файловете в Медия, които сме генерирали ние). */
function pr_delete_product_images( $product_id ) {
	global $wpdb;
	foreach ( pr_product_images( $product_id ) as $im ) {
		if ( function_exists( 'wp_delete_attachment' ) ) {
			wp_delete_attachment( (int) $im->attachment_id, true );
		}
	}
	$wpdb->delete( pr_table( 'product_images' ), array( 'product_id' => (int) $product_id ), array( '%d' ) );
}

/** Край на заявка: при AJAX (трите сцени подред) се връща JSON, иначе пренасочване със съобщение. */
function pr_ai_finish( $code, array $args = array(), $screen = 'images' ) {
	if ( '1' === (string) pr_post( 'pr_ajax' ) ) {
		$msgs = pr_messages();
		$msg  = isset( $msgs[ $code ] ) ? $msgs[ $code ] : $code;
		if ( 'e_aifail' === $code ) {
			$why = get_transient( 'pr_ai_err_' . get_current_user_id() );
			$msg .= $why ? ' ' . $why : '';
		}
		wp_send_json( array( 'ok' => 0 !== strpos( $code, 'e_' ), 'code' => $code, 'msg' => $msg ) );
	}
	pr_back( $screen, $code, $args );
}

function pr_handle_gen_image() {
	global $wpdb;
	$pid = (int) pr_post( 'pr', 0 );
	pr_guard( 'pr_gen_image', 'images' );
	$args = array( 'pr' => $pid );
	$prod = $pid ? $wpdb->get_row( $wpdb->prepare( 'SELECT id, name, brand FROM ' . pr_table( 'products' ) . ' WHERE id=%d', $pid ) ) : null;
	if ( ! $prod ) {
		pr_ai_finish( 'e_prod', array(), 'products' );
	}
	if ( '' === pr_ai_key() ) {
		pr_ai_finish( 'e_aikey', $args );
	}
	if ( pr_ai_used_today() >= pr_ai_daily_limit() ) {
		pr_ai_finish( 'e_ailimit', $args );
	}
	$ref = pr_ai_read_upload( 'ref_image', 'image[]' );
	if ( null === $ref ) { // не е качена снимка -> снимката на вложения материал (само от този продукт)
		$src  = (int) pr_post( 'src_att', 0 );
		$srcs = pr_product_source_photos( $pid );
		$path = $src > 0 && isset( $srcs[ $src ] ) ? get_attached_file( $src ) : '';
		$ref  = $path && is_readable( $path ) ? pr_ai_file_part( file_get_contents( $path ), 'ref_image', 'image[]' ) : false;
		if ( ! $ref && $src > 0 && isset( $srcs[ $src ] ) && function_exists( 'image_get_intermediate_size' ) && $path ) { // оригиналът е твърде голям/неподходящ: пробвай „large“
			$im = image_get_intermediate_size( $src, 'large' );
			$p2 = is_array( $im ) && ! empty( $im['file'] ) ? dirname( $path ) . '/' . $im['file'] : '';
			$ref = $p2 && is_readable( $p2 ) ? pr_ai_file_part( file_get_contents( $p2 ), 'ref_image', 'image[]' ) : false;
		}
	}
	if ( ! $ref ) {
		pr_ai_finish( 'e_aiimg', $args );
	}
	$design = pr_ai_read_upload( 'design_image', 'image[]' );
	if ( false === $design ) {
		pr_ai_finish( 'e_aidesign', $args );
	}
	$files  = $design ? array( $ref, $design ) : array( $ref );
	$extra  = trim( sanitize_textarea_field( (string) pr_post( 'extra' ) ) );
	$scene  = max( 0, min( 3, (int) pr_post( 'scene', 1 ) ) );
	if ( 0 === $scene && '' === $extra ) {
		pr_ai_finish( 'e_aitext', $args );
	}
	$prompt = pr_ai_build_prompt( (string) $prod->name, (string) $prod->brand, $scene, (bool) $design, $extra );

	pr_ai_text_save( $extra, (int) $prod->id ); // текстът се пази преди заявката, за да не се губи при грешка
	pr_ai_count_use(); // броим и неуспешните опити: заявката може да е таксувана
	$res = pr_ai_request( $files, $prompt, trim( (string) pr_post( 'size_once', '' ) ) );
	if ( ! $res['ok'] ) {
		set_transient( 'pr_ai_err_' . get_current_user_id(), $res['err'], 300 );
		pr_ai_finish( 'e_aifail', $args );
	}
	$att = pr_ai_store( $res['bytes'], $pid );
	if ( ! $att ) {
		pr_ai_finish( 'e_aistore', $args );
	}
	$has_main = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . pr_table( 'product_images' ) . ' WHERE product_id=%d AND is_main=1', $pid ) );
	$labels   = pr_ai_scene_labels();
	$wpdb->insert( pr_table( 'product_images' ), array(
		'product_id'    => $pid,
		'attachment_id' => $att,
		'is_main'       => $has_main ? 0 : 1,
		'prompt'        => mb_substr( ( 0 === $scene ? 'Свой текст' : $labels[ $scene ] ) . ( '' !== $extra ? ': ' . $extra : '' ), 0, 600 ),
		'created_at'    => current_time( 'mysql' ),
	) );
	pr_ai_finish( 'saved', $args );
}

function pr_handle_main_image() {
	global $wpdb;
	$pid = (int) pr_post( 'pr', 0 );
	pr_guard( 'pr_main_image', 'images' );
	$iid = (int) pr_post( 'image_id', 0 );
	if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . pr_table( 'product_images' ) . ' WHERE id=%d AND product_id=%d', $iid, $pid ) ) ) {
		pr_back( 'images', 'e_aiimgid', array( 'pr' => $pid ) );
	}
	$wpdb->update( pr_table( 'product_images' ), array( 'is_main' => 0 ), array( 'product_id' => $pid ), array( '%d' ), array( '%d' ) );
	$wpdb->update( pr_table( 'product_images' ), array( 'is_main' => 1 ), array( 'id' => $iid, 'product_id' => $pid ), array( '%d' ), array( '%d', '%d' ) );
	pr_back( 'images', 'saved', array( 'pr' => $pid ) );
}

function pr_handle_delete_image() {
	global $wpdb;
	$pid = (int) pr_post( 'pr', 0 );
	pr_guard( 'pr_delete_image', 'images' );
	$iid = (int) pr_post( 'image_id', 0 );
	$im  = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . pr_table( 'product_images' ) . ' WHERE id=%d AND product_id=%d', $iid, $pid ) );
	if ( ! $im ) {
		pr_back( 'images', 'e_aiimgid', array( 'pr' => $pid ) );
	}
	if ( '1' !== (string) pr_post( 'confirm' ) ) {
		pr_back( 'images', 'e_confirm', array( 'pr' => $pid ) );
	}
	wp_delete_attachment( (int) $im->attachment_id, true );
	$wpdb->delete( pr_table( 'product_images' ), array( 'id' => $iid ), array( '%d' ) );
	if ( (int) $im->is_main ) { // най-новата останала става основна
		$next = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . pr_table( 'product_images' ) . ' WHERE product_id=%d ORDER BY id DESC LIMIT 1', $pid ) );
		if ( $next ) {
			$wpdb->update( pr_table( 'product_images' ), array( 'is_main' => 1 ), array( 'id' => $next ), array( '%d' ), array( '%d' ) );
		}
	}
	pr_back( 'images', 'deleted', array( 'pr' => $pid ) );
}

/** Бранд ключове за стиловете: '' (без бранд) + брандовете от списъка. */
function pr_ai_style_brands() {
	return array_merge( array( '' ), pr_brands() );
}

function pr_handle_save_ai() {
	pr_guard( 'pr_save_ai', 'images' );
	$pid = (int) pr_post( 'pr', 0 );
	$key = trim( sanitize_text_field( (string) pr_post( 'ai_key' ) ) );
	if ( '' !== $key ) { // празно поле = не пипай записания ключ
		update_option( 'pr_ai_key', $key, false );
	}
	if ( '1' === (string) pr_post( 'clear_key' ) ) {
		delete_option( 'pr_ai_key' );
	}
	update_option( 'pr_ai_model', mb_substr( trim( sanitize_text_field( (string) pr_post( 'ai_model' ) ) ), 0, 80 ), false );
	update_option( 'pr_ai_quality', sanitize_key( (string) pr_post( 'ai_quality' ) ), false );
	update_option( 'pr_ai_size', sanitize_text_field( (string) pr_post( 'ai_size' ) ), false );
	$styles = array();
	foreach ( pr_post_array( 'ai_style' ) as $bn => $v ) {
		$bn = '__none' === (string) $bn ? '' : (string) $bn;
		if ( ! is_array( $v ) || ( '' !== $bn && ! in_array( $bn, pr_ai_style_brands(), true ) ) ) {
			continue;
		}
		$one = array( 'style' => mb_substr( trim( sanitize_textarea_field( (string) ( $v['style'] ?? '' ) ) ), 0, 700 ), 'scenes' => array() );
		for ( $n = 1; $n <= 3; $n++ ) {
			$one['scenes'][ $n ] = mb_substr( trim( sanitize_textarea_field( (string) ( $v['scene'][ $n ] ?? '' ) ) ), 0, 700 );
		}
		$styles[ $bn ] = $one;
	}
	update_option( 'pr_ai_styles', $styles, false );
	pr_back( 'images', 'saved', $pid ? array( 'pr' => $pid ) : array() );
}

function pr_screen_images() {
	global $wpdb;
	pr_notice();
	$pid = (int) pr_get( 'pr', 0 );
	$p   = $pid ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . pr_table( 'products' ) . ' WHERE id=%d', $pid ) ) : null;
	if ( ! $p ) {
		echo '<div class="mfd-empty"><p>Продуктът не е намерен. <a href="' . esc_url( pr_url( 'products' ) ) . '">Към продуктите</a></p></div>';
		return;
	}
	if ( 'e_aifail' === sanitize_key( pr_get( 'pr_err' ) ) ) {
		$why = get_transient( 'pr_ai_err_' . get_current_user_id() );
		if ( $why ) {
			echo '<div class="mfd-alert mfd-alert-err" role="status">Причина: ' . esc_html( (string) $why ) . '</div>';
		}
	}
	echo '<p><a href="' . esc_url( pr_url( 'product', array( 'pr' => $pid ) ) ) . '">← ' . esc_html( $p->name ) . '</a></p>';
	echo '<h2 class="mm-h2">Снимки на продукта</h2>';

	$imgs = pr_product_images( $pid );
	if ( ! $imgs ) {
		echo '<p class="mm-hint">Още няма снимки.</p>';
	} else {
		echo '<div class="pr-gallery">';
		foreach ( $imgs as $im ) {
			$url = function_exists( 'wp_get_attachment_image_url' ) ? wp_get_attachment_image_url( (int) $im->attachment_id, 'medium' ) : '';
			echo '<figure class="pr-shot">' . ( $url ? '<a class="mm-zoom" href="' . esc_url( (string) wp_get_attachment_url( (int) $im->attachment_id ) ) . '"><img src="' . esc_url( $url ) . '" alt="" loading="lazy"></a>' : '<div class="pr-noimg">файлът липсва</div>' );
			echo '<figcaption>' . ( (int) $im->is_main ? '<span class="mfd-badge">основна</span> ' : '' ) . esc_html( mysql2date( 'd.m.Y H:i', $im->created_at ) ) . '</figcaption><div class="pr-shot-act">';
			if ( ! (int) $im->is_main ) {
				pr_form_open( 'pr_main_image' );
				echo '<input type="hidden" name="pr" value="' . $pid . '"><input type="hidden" name="image_id" value="' . (int) $im->id . '"><button class="mfd-btn mm-alt" type="submit">Направи основна</button></form>';
			}
			pr_form_open( 'pr_delete_image' );
			echo '<input type="hidden" name="pr" value="' . $pid . '"><input type="hidden" name="image_id" value="' . (int) $im->id . '"><label class="mm-chk"><input type="checkbox" name="confirm" value="1"> изтрий</label> <button class="mfd-btn mm-danger" type="submit">Изтрий</button></form>';
			echo '</div></figure>';
		}
		echo '</div>';
	}

	echo '<h2 class="mm-h2">Генерирай нова снимка</h2>';
	if ( '' === pr_ai_key() ) {
		echo '<div class="mfd-alert mfd-alert-err">Първо запишете OpenAI ключ в „Настройки на AI“ по-долу.</div>';
	}
	echo '<p class="mm-hint">Качените снимки се изпращат към OpenAI. Генерирането трае от около 20 секунди до 2 минути – не затваряйте страницата. Днес: ' . (int) pr_ai_used_today() . ' от ' . (int) pr_ai_daily_limit() . ' опита.</p>';
	echo '<form method="post" class="mm-form" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="pr_gen_image">';
	wp_nonce_field( 'pr_gen_image' );
	echo '<input type="hidden" name="pr" value="' . $pid . '"><div class="mm-grid">';
	$srcs = pr_product_source_photos( $pid );
	if ( $srcs ) {
		echo '<div class="mm-wide"><span class="mm-hint">Снимка на артикула – от вложените материали (или качете своя по-долу):</span><div class="pr-gallery pr-src">';
		$first = true;
		foreach ( $srcs as $att => $nm ) {
			$u = function_exists( 'wp_get_attachment_image_url' ) ? wp_get_attachment_image_url( $att, 'thumbnail' ) : '';
			echo '<label class="pr-shot"><input type="radio" name="src_att" value="' . (int) $att . '"' . ( $first ? ' checked' : '' ) . '>' . ( $u ? '<img src="' . esc_url( $u ) . '" alt="" loading="lazy">' : '' ) . '<figcaption>' . esc_html( $nm ) . '</figcaption></label>';
			$first = false;
		}
		echo '</div></div>';
	}
	echo '<label>' . ( $srcs ? 'Или качете друга снимка на артикула' : 'Снимка на артикула (празния)' ) . '<input class="mfd-field" type="file" name="ref_image" accept="image/jpeg,image/png,image/webp"' . ( $srcs ? '' : ' required' ) . '></label>';
	echo '<label>Дизайн / лого (по избор)<input class="mfd-field" type="file" name="design_image" accept="image/jpeg,image/png,image/webp"></label>';
	$pr_texts = pr_ai_texts();
	$pr_last  = '';
	foreach ( $pr_texts as $x ) {
		if ( isset( $x['pid'], $x['t'] ) && (int) $x['pid'] === (int) $pid ) {
			$pr_last = (string) $x['t']; // последният текст за този продукт се връща в полето
			break;
		}
	}
	echo '<label class="mm-wide">Твой текст към снимката (по избор; може и на български, но на английски излиза по-точно)<textarea class="mfd-field" name="extra" id="pr-extra" rows="3" maxlength="600" placeholder="напр. Studio photo of the t-shirt, the uploaded artwork printed large on the chest (A4 size), plain light background">' . esc_textarea( $pr_last ) . '</textarea></label>';
	if ( $pr_texts ) {
		echo '<div class="mm-wide pr-texts"><span class="mm-hint">Запазени текстове (клик = връща в полето, за да го поправиш):</span><br>';
		foreach ( $pr_texts as $x ) {
			if ( isset( $x['t'] ) ) {
				echo '<button type="button" class="mm-pill pr-txt" data-t="' . esc_attr( $x['t'] ) . '" title="' . esc_attr( $x['t'] ) . '">' . esc_html( mb_strimwidth( $x['t'], 0, 60, '…' ) ) . '</button> ';
			}
		}
		echo '</div><script>(function(){var a=document.getElementById("pr-extra");document.querySelectorAll(".pr-txt").forEach(function(b){b.addEventListener("click",function(){if(a){a.value=b.getAttribute("data-t");a.focus();}});});})();</script>';
	}
	echo '<label>Формат само на тази снимка<select class="mfd-field" name="size_once"><option value="">както в настройките</option><option value="1024x1536">портрет (подходящ за тениска и А4)</option><option value="1536x1024">пейзаж</option><option value="1024x1024">квадрат</option></select></label></div>';
	$bname = '' !== (string) $p->brand ? (string) $p->brand : 'без бранд';
	echo '<p class="mm-hint">Стил по бранд: <strong>' . esc_html( $bname ) . '</strong> – фонът, настроението и сцените се взимат автоматично (променят се в „Настройки на AI“). Всяка сцена е отделно генериране и се таксува отделно.</p>';
	echo '<div class="pr-scenes">';
	foreach ( pr_ai_scene_labels() as $n => $lb ) {
		echo '<button class="mfd-btn mm-alt pr-gen-one" type="submit" name="scene" value="' . (int) $n . '">' . esc_html( $lb ) . '</button>';
	}
	echo '<button class="mfd-btn pr-gen-one" type="submit" name="scene" value="0" title="Само твоят текст, без автоматичния стил на бранда">Само със свой текст</button>';
	echo '<button class="mfd-btn pr-gen-all" type="button" hidden>И трите (по ред)</button></div><div class="pr-gen-status" aria-live="polite"></div></form>';

	$st = pr_ai_settings();
	$kc = defined( 'PR_OPENAI_KEY' ) && '' !== (string) PR_OPENAI_KEY;
	$ks = pr_ai_key();
	echo '<details class="mfd-details"><summary>Настройки на AI</summary>';
	pr_form_open( 'pr_save_ai' );
	echo '<input type="hidden" name="pr" value="' . $pid . '"><div class="mm-grid">';
	echo '<label>OpenAI ключ' . ( $kc ? ' (зададен в wp-config.php)' : ( '' !== $ks ? ' (записан …' . esc_html( substr( $ks, -4 ) ) . ')' : '' ) ) . '<input class="mfd-field" type="password" name="ai_key" autocomplete="off" placeholder="' . ( '' !== $ks ? 'оставете празно, за да не се променя' : 'sk-…' ) . '"' . ( $kc ? ' disabled' : '' ) . '></label>';
	echo '<label>Модел<input class="mfd-field" name="ai_model" maxlength="80" value="' . esc_attr( $st['model'] ) . '"></label>';
	echo '<label>Качество<select class="mfd-field" name="ai_quality">';
	foreach ( array( 'low' => 'ниско (бързо, евтино)', 'medium' => 'средно', 'high' => 'високо (бавно, скъпо)' ) as $k => $l ) {
		echo '<option value="' . esc_attr( $k ) . '"' . selected( $st['quality'], $k, false ) . '>' . esc_html( $l ) . '</option>';
	}
	echo '</select></label><label>Размер<select class="mfd-field" name="ai_size">';
	foreach ( array( '1024x1024' => 'квадрат 1024×1024', '1536x1024' => 'хоризонтално 1536×1024', '1024x1536' => 'вертикално 1024×1536' ) as $k => $l ) {
		echo '<option value="' . esc_attr( $k ) . '"' . selected( $st['size'], $k, false ) . '>' . esc_html( $l ) . '</option>';
	}
	echo '</select></label></div>';
	echo '<h3 class="mm-h2">Стил по бранд</h3><p class="mm-hint">Празно поле = подразбиращият се текст. Пишете на английски за най-добър резултат. „Стил“ е общото настроение и фон, а сцените са трите вида снимка.</p>';
	foreach ( pr_ai_style_brands() as $bn ) {
		$cfg = pr_ai_brand_config( $bn );
		$all = get_option( 'pr_ai_styles', array() );
		$o   = is_array( $all ) && isset( $all[ $bn ] ) && is_array( $all[ $bn ] ) ? $all[ $bn ] : array();
		$fk = '' === $bn ? '__none' : $bn;
		echo '<fieldset class="pr-style"><legend>' . esc_html( '' === $bn ? 'Без бранд' : $bn ) . '</legend>';
		echo '<label>Стил<textarea class="mfd-field" rows="3" maxlength="700" name="ai_style[' . esc_attr( $fk ) . '][style]" placeholder="' . esc_attr( pr_ai_brand_defaults( $bn )['style'] ) . '">' . esc_textarea( (string) ( $o['style'] ?? '' ) ) . '</textarea></label>';
		foreach ( pr_ai_scene_labels() as $n => $lb ) {
			echo '<label>' . esc_html( $lb ) . '<textarea class="mfd-field" rows="2" maxlength="700" name="ai_style[' . esc_attr( $fk ) . '][scene][' . (int) $n . ']" placeholder="' . esc_attr( pr_ai_brand_defaults( $bn )['scenes'][ $n ] ) . '">' . esc_textarea( (string) ( $o['scenes'][ $n ] ?? '' ) ) . '</textarea></label>';
		}
		echo '</fieldset>';
	}
	if ( ! $kc && '' !== $ks ) {
		echo '<label class="mm-chk"><input type="checkbox" name="clear_key" value="1"> Изтрий записания ключ</label> ';
	}
	echo '<button class="mfd-btn" type="submit">Запази</button></form>';
	echo '<p class="mm-hint">По-безопасно е ключът да е в wp-config.php: <code>define( \'PR_OPENAI_KEY\', \'sk-…\' );</code> Името на модела се сменя тук, ако OpenAI го смени.</p></details>';
}
