<?php
/**
 * Екрани на продукцията.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function pr_get( $key, $default = '' ) {
	return isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : $default;
}

function pr_notice() {
	if ( ! pr_ready() ) {
		echo '<div class="mfd-alert mfd-alert-err">Плъгинът „Материали“ (версия 0.4.1 или по-нова) не е активен. Без него не може да се смята себестойност.</div>';
	}
	$msgs = pr_messages();
	foreach ( array( 'pr_ok' => 'ok', 'pr_err' => 'err' ) as $key => $kind ) {
		$code = sanitize_key( pr_get( $key ) );
		if ( $code && isset( $msgs[ $code ] ) ) {
			echo '<div class="mfd-alert ' . ( 'err' === $kind ? 'mfd-alert-err' : 'mm-ok' ) . '" role="status">' . esc_html( $msgs[ $code ] ) . '</div>';
		}
	}
}

function pr_form_open( $action ) {
	echo '<form method="post" class="mm-form" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
	wp_nonce_field( $action );
}

function pr_money( $v ) {
	return function_exists( 'mm_money' ) ? mm_money( $v ) : number_format( (float) $v, 2, ',', ' ' ) . ' €';
}

function pr_cost_fmt( $v ) {
	return function_exists( 'mm_cost_fmt' ) ? mm_cost_fmt( $v ) : number_format( (float) $v, 2, ',', ' ' ) . ' €';
}

function pr_qty_fmt( $v ) {
	return rtrim( rtrim( number_format( (float) $v, 4, '.', '' ), '0' ), '.' );
}

function pr_sku_datalist() {
	if ( ! pr_ready() ) {
		return '';
	}
	$h = '<datalist id="pr-skus">';
	// Услуги, които вече са част от персонализация, се скриват от подсказката: избира се персонализацията,
	// иначе печатът се брои два пъти. Съществуващи редове с такъв SKU продължават да работят.
	global $wpdb;
	$in_pers = array();
	foreach ( (array) $wpdb->get_col( 'SELECT DISTINCT variant_id FROM ' . pr_table( 'pers_lines' ) ) as $vid ) {
		$in_pers[ (int) $vid ] = true;
	}
	foreach ( mm_get_variant_rows( array(), 3000 ) as $v ) {
		if ( 'service' === $v->kind && isset( $in_pers[ (int) $v->id ] ) ) {
			continue;
		}
		$h .= '<option value="' . esc_attr( $v->sku ) . '">' . esc_html( $v->mname . ( '' !== (string) $v->label ? ' · ' . $v->label : '' ) . ( 'service' === $v->kind ? ' (услуга)' : '' ) ) . '</option>';
	}
	return $h . '</datalist>';
}

/**
 * Единични цени за живото изчисление на формата: sku:… / pers:id / prod:id => [цена, мерна единица, без цена (1/0)].
 * Материалите минават през един общ списък (без заявка на ред). Само за четене; нищо не записва.
 */
function pr_cost_map( $exclude_product = 0 ) {
	global $wpdb;
	$map = array();
	if ( pr_ready() ) {
		foreach ( mm_get_variant_rows( array(), 3000 ) as $v ) {
			$c = (float) mm_variant_unit_cost( $v );
			$map[ 'sku:' . mb_strtoupper( (string) $v->sku ) ] = array( $c, (string) $v->base_unit, $c > 0 ? 0 : 1 );
		}
	}
	foreach ( pr_models_list() as $mo ) {
		$mc                           = pr_model_cost( $mo['id'] );
		$map[ 'model:' . $mo['id'] ] = array( (float) $mc[0], 'бр', $mc[2] ? 1 : 0 );
	}
	foreach ( (array) $wpdb->get_results( 'SELECT id FROM ' . pr_table( 'pers' ) ) as $pe ) {
		$c                         = pr_pers_cost( $pe->id );
		$map[ 'pers:' . (int) $pe->id ] = array( (float) $c[0], 'бр', ( $c[1] > 0 || $c[0] <= 0 ) ? 1 : 0 );
	}
	foreach ( (array) $wpdb->get_results( 'SELECT id FROM ' . pr_table( 'products' ) ) as $pp ) {
		if ( (int) $pp->id === (int) $exclude_product || pr_product_contains( $pp->id, (int) $exclude_product ) ) {
			continue; // не се предлага продукт, който би направил цикъл
		}
		$bd                        = pr_product_breakdown( $pp->id );
		$c                         = pr_ceil( $bd[1] );
		$map[ 'prod:' . (int) $pp->id ] = array( $c, 'бр', ( $bd[2] > 0 || $c <= 0 ) ? 1 : 0 );
	}
	return $map;
}

/** Модели за избор: материали с поне 2 варианта (цвят/размер). */
function pr_models_list() {
	global $wpdb;
	$out = array();
	if ( ! pr_ready() || ! function_exists( 'mm_table' ) ) {
		return $out;
	}
	foreach ( (array) $wpdb->get_results( 'SELECT m.id, m.name FROM ' . mm_table( 'materials' ) . " m WHERE m.active=1 AND m.kind='stock' ORDER BY m.name" ) as $m ) {
		$n = count( pr_model_variants( $m->id ) );
		if ( $n >= 2 ) {
			$out[] = array( 'id' => (int) $m->id, 'name' => (string) $m->name, 'n' => $n );
		}
	}
	return $out;
}

/** Списък за избор: материали по SKU, персонализации и продукти (без самия продукт). */
function pr_ref_datalist( $exclude_product = 0 ) {
	global $wpdb;
	$h = pr_sku_datalist();
	$h = '' === $h ? '<datalist id="pr-skus">' : substr( $h, 0, -strlen( '</datalist>' ) );
	foreach ( (array) $wpdb->get_results( 'SELECT id, name FROM ' . pr_table( 'pers' ) . ' ORDER BY name' ) as $pe ) {
		$h .= '<option value="' . esc_attr( 'П#' . (int) $pe->id . ' · ' . $pe->name ) . '">персонализация</option>';
	}
	foreach ( pr_models_list() as $mo ) {
		$h .= '<option value="' . esc_attr( 'Модел#' . (int) $mo['id'] . ' · ' . $mo['name'] ) . '">модел с избор на цвят и размер (' . (int) $mo['n'] . ' варианта)</option>';
	}
	foreach ( (array) $wpdb->get_results( 'SELECT id, name, brand FROM ' . pr_table( 'products' ) . ' ORDER BY name' ) as $pp ) {
		if ( (int) $pp->id !== (int) $exclude_product && ! pr_product_has_model( $pp->id ) ) {
			$h .= '<option value="' . esc_attr( 'Продукт#' . (int) $pp->id . ' · ' . $pp->name ) . '">готов продукт' . ( '' !== (string) $pp->brand ? ' · ' . esc_html( $pp->brand ) : '' ) . '</option>';
		}
	}
	return $h . '</datalist>';
}

function pr_screen_products() {
	global $wpdb;
	pr_notice();
	echo '<p class="mm-act"><a class="mfd-btn" href="' . esc_url( pr_url( 'product' ) ) . '">Нов продукт</a> <a class="mfd-btn mm-alt" href="' . esc_url( pr_url( 'pers' ) ) . '">Персонализации</a></p>';
	$rows   = (array) $wpdb->get_results( 'SELECT * FROM ' . pr_table( 'products' ) . ' ORDER BY name' );
	$brands = pr_brands();
	$fb     = trim( (string) pr_get( 'brand' ) );
	foreach ( $rows as $p ) {
		if ( '' !== (string) $p->brand && ! in_array( $p->brand, $brands, true ) ) {
			$brands[] = $p->brand;
		}
	}
	echo '<form method="get" class="mm-filter" action="' . esc_url( pr_url( 'products' ) ) . '"><label>Бранд<select class="mfd-field" name="brand"><option value="">Всички</option>';
	foreach ( $brands as $b ) {
		echo '<option value="' . esc_attr( $b ) . '"' . selected( $fb, $b, false ) . '>' . esc_html( $b ) . '</option>';
	}
	echo '<option value="__none"' . selected( $fb, '__none', false ) . '>— без бранд —</option></select></label><button class="mfd-btn" type="submit">Покажи</button></form>';
	if ( '' !== $fb ) {
		$rows = array_values( array_filter( $rows, function ( $p ) use ( $fb ) {
			return '__none' === $fb ? '' === (string) $p->brand : (string) $p->brand === $fb;
		} ) );
	}
	if ( ! $rows ) {
		echo '<div class="mfd-empty"><p>Още няма продукти. Първо направете персонализация (напр. „Лазерно гравиране“), после продукт.</p></div>';
		return;
	}
	echo '<table class="mfd-table mm-table"><thead><tr><th></th><th>Продукт</th><th>Бранд</th><th class="num">Себестойност</th><th class="num">Надценка</th><th class="num">Препоръчана</th><th class="num">Крайна цена</th><th class="num">Печалба</th><th></th></tr></thead><tbody>';
	$imgs = function_exists( 'pr_main_image_ids' ) ? pr_main_image_ids() : array();
	foreach ( $rows as $p ) {
		$bd   = pr_product_breakdown( $p->id );
		$cost = pr_ceil( $bd[1] );
		$fin  = null !== $p->final_price ? (float) $p->final_price : null;
		$pf   = null !== $fin ? pr_profit( $cost, $fin ) : null;
		$kit = false;
		foreach ( $bd[0] as $br ) {
			if ( 'product' === $br['kind'] ) {
				$kit = true;
			}
		}
		echo '<tr><td>' . pr_thumb_html( isset( $imgs[ (int) $p->id ] ) ? $imgs[ (int) $p->id ] : 0, $p->name ) . '</td><td><a href="' . esc_url( pr_url( 'product', array( 'pr' => (int) $p->id ) ) ) . '">' . esc_html( $p->name ) . '</a>' . ( $kit ? ' <span class="mfd-badge">комплект</span>' : '' ) . ( $bd[2] ? ' <span class="mfd-badge">непълна цена</span>' : '' ) . '</td><td>' . ( '' !== (string) $p->brand ? '<span class="mfd-badge">' . esc_html( $p->brand ) . '</span>' : '–' ) . '</td>';
		echo '<td class="num">' . esc_html( pr_money( $cost ) ) . '</td><td class="num">' . esc_html( pr_qty_fmt( $p->markup_pct ) ) . ' %</td>';
		echo '<td class="num">' . esc_html( pr_money( pr_suggest( $cost, $p->markup_pct ) ) ) . '</td>';
		echo '<td class="num">' . ( null !== $fin ? esc_html( pr_money( $fin ) ) : '–' ) . '</td>';
		echo '<td class="num">' . ( $pf ? esc_html( pr_money( $pf[0] ) . ' (' . number_format( $pf[1], 0 ) . ' %)' ) : '–' ) . '</td>';
		echo '<td class="mm-act"><a href="' . esc_url( pr_url( 'product', array( 'pr' => (int) $p->id ) ) ) . '">Редакция</a></td></tr>';
	}
	echo '</tbody></table>';
	echo '<details class="mfd-details"><summary>Брандове (списък)</summary>';
	pr_form_open( 'pr_save_brands' );
	echo '<label>По един бранд на ред<textarea class="mfd-field" name="brands" rows="5" maxlength="800">' . esc_textarea( implode( "\n", pr_brands() ) ) . '</textarea></label><button class="mfd-btn" type="submit">Запази брандовете</button></form>';
	echo '<p class="mm-hint">Премахването на бранд от списъка не променя продуктите, на които е записан.</p></details>';
	echo '<p class="mm-hint">Себестойност = материали + персонализации, по текущите цени в „Материали“ (с ДДС, закръглена нагоре до цент). Печалба = крайна цена − себестойност; в скобите е процент от крайната цена.</p>';
}

function pr_screen_product() {
	global $wpdb;
	pr_notice();
	$id = (int) pr_get( 'pr', 0 );
	$p  = $id ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . pr_table( 'products' ) . ' WHERE id=%d', $id ) ) : null;
	if ( $id && ! $p ) {
		echo '<div class="mfd-empty"><p>Продуктът не е намерен. <a href="' . esc_url( pr_url( 'products' ) ) . '">Към продуктите</a></p></div>';
		return;
	}
	echo '<p><a href="' . esc_url( pr_url( 'products' ) ) . '">← Продукти</a>' . ( $p ? ' · <a class="mfd-btn mm-alt" href="' . esc_url( pr_url( 'images', array( 'pr' => $id ) ) ) . '">Снимки (' . count( pr_product_images( $id ) ) . ')</a>' : '' ) . '</p>';
	echo pr_ref_datalist( $id );
	pr_form_open( 'pr_save_product' );
	echo '<input type="hidden" name="id" value="' . $id . '"><div class="mm-grid">';
	echo '<label>Име на продукта<input class="mfd-field" name="name" required maxlength="190" value="' . esc_attr( $p ? $p->name : '' ) . '" placeholder="напр. Химикалка с гравиране"></label>';
	$brands = pr_brands();
	$cur_b  = $p ? (string) $p->brand : '';
	if ( '' !== $cur_b && ! in_array( $cur_b, $brands, true ) ) {
		$brands[] = $cur_b;
	}
	echo '<label>Бранд<select class="mfd-field" name="brand"><option value="">— без бранд —</option>';
	foreach ( $brands as $b ) {
		echo '<option value="' . esc_attr( $b ) . '"' . selected( $cur_b, $b, false ) . '>' . esc_html( $b ) . '</option>';
	}
	echo '</select></label>';
	echo '<label class="mm-wide">Бележка<input class="mfd-field" name="note" maxlength="500" value="' . esc_attr( $p ? (string) $p->note : '' ) . '"></label></div>';

	$cost = 0.0;
	if ( $p ) {
		$bd   = pr_product_breakdown( $id );
		$cost = pr_ceil( $bd[1] );
		echo '<h2 class="mm-h2">Състав</h2>';
		if ( $bd[0] ) {
			echo '<table class="mfd-table mm-table"><thead><tr><th>Какво</th><th class="num">Количество</th><th class="num">Цена/ед.</th><th class="num">Сума</th><th>Махни</th></tr></thead><tbody>';
			foreach ( $bd[0] as $r ) {
				$l = $r['line'];
				echo '<tr><td>' . esc_html( $r['name'] ) . ( 'pers' === $r['kind'] ? ' <span class="mfd-badge">персонализация</span>' : ( 'labor' === $r['kind'] ? ' <span class="mfd-badge">труд</span>' : ( 'model' === $r['kind'] ? ' <span class="mfd-badge">избираем цвят и размер</span>' : ( 'product' === $r['kind'] ? ' <span class="mfd-badge">готов продукт</span>' : ( '' !== $r['sku'] ? ' <span class="mfd-badge">' . esc_html( $r['sku'] ) . '</span>' : '' ) ) ) ) ) . ( $r['bad'] ? ' <span class="mfd-badge">няма цена</span>' : '' ) . '</td>';
				echo '<td class="num"><input class="mfd-field pr-qty" data-cost="' . esc_attr( (string) $r['unit_cost'] ) . '" data-bad="' . ( $r['bad'] ? '1' : '0' ) . '" name="qty[' . (int) $l->id . ']" value="' . esc_attr( pr_qty_fmt( $l->qty ) ) . '" inputmode="decimal"> ' . esc_html( $r['unit'] ) . '</td>';
				if ( 'labor' === $r['kind'] ) {
					echo '<td class="num"><input class="mfd-field pr-qty" name="lab_rate[' . (int) $l->id . ']" value="' . esc_attr( pr_qty_fmt( $l->rate ) ) . '" inputmode="decimal" aria-label="Ставка на час"> €/час</td><td class="num">' . esc_html( pr_cost_fmt( $r['total'] ) ) . '</td>';
				} else {
					echo '<td class="num">' . esc_html( pr_cost_fmt( $r['unit_cost'] ) ) . '</td><td class="num">' . esc_html( pr_cost_fmt( $r['total'] ) ) . '</td>';
				}
				echo '<td><input type="checkbox" name="del[' . (int) $l->id . ']" value="1" data-line="' . (int) $l->id . '" aria-label="Махни реда"></td></tr>';
			}
			echo '</tbody></table>';
		} else {
			echo '<div class="mfd-empty"><p>Още няма съдържание. Добавете материал от склада и персонализации по-долу.</p></div>';
		}
	}
	echo '<h2 class="mm-h2">Добави към състава</h2>';
	echo '<p class="mm-hint">Почни да пишеш SKU или име и избери от списъка: материал или услуга (по SKU), персонализация (П#…) или друг готов продукт (Продукт#…) за комплект. За тениска/суичър с много цветове и размери избери „Модел#…“: цветът и размерът се избират при продажба или заявка и се изписва точно този вариант (в себестойността влиза средната цена на вариантите). Редовете се добавят заедно; празните се пропускат.</p>';
	$rows_n = ( $p && ! empty( $bd[0] ) ) ? 3 : 5;
	echo '<div class="pr-addrows">';
	for ( $i = 0; $i < $rows_n; $i++ ) {
		echo '<div class="pr-addrow"><label>Какво<input class="mfd-field" name="add_ref[' . $i . ']" list="pr-skus" maxlength="120" autocomplete="off"></label><label>Количество<input class="mfd-field pr-qty" name="add_qty[' . $i . ']" value="1" inputmode="decimal"></label></div>';
	}
	echo '</div>';

	$lr = (float) get_option( 'pr_last_rate', 0 );
	echo '<h2 class="mm-h2">Добави труд</h2><p class="mm-hint">Труд = минути × ставка на час. Описание по избор (напр. „Монтаж“, „Опаковане“). Ставката се помни за следващия път.</p><div class="pr-addrows">';
	for ( $i = 0; $i < 2; $i++ ) {
		echo '<div class="pr-addrow pr-labrow"><label>Описание<input class="mfd-field" name="labor_label[' . $i . ']" maxlength="190" placeholder="Труд"></label><label>Минути<input class="mfd-field pr-qty" name="labor_min[' . $i . ']" inputmode="decimal"></label><label>Ставка €/час<input class="mfd-field pr-qty" name="labor_rate[' . $i . ']" value="' . esc_attr( $lr > 0 ? pr_qty_fmt( $lr ) : '' ) . '" inputmode="decimal"></label></div>';
	}
	echo '</div>';

	echo '<script type="application/json" id="pr-costs">' . wp_json_encode( pr_cost_map( $id ) ) . '</script>';
	echo '<h2 class="mm-h2">Цена</h2>';
	echo '<div class="pr-live" id="pr-live"><label>Себестойност (изчислена от състава)<input class="mfd-field" id="pr-live-cost" readonly value="0,00 €"></label>';
	echo '<label>Препоръчана цена<input class="mfd-field" id="pr-live-sug" readonly value="0,00 €"></label>';
	echo '<button type="button" class="mfd-btn mm-alt" id="pr-use-sug">Постави като крайна цена</button><p class="mm-hint" id="pr-live-note"></p></div>';
	echo '<div class="mm-grid">';
	$markup = $p ? (float) $p->markup_pct : 0.0;
	echo '<label>Надценка (%)<input class="mfd-field" name="markup" value="' . esc_attr( pr_qty_fmt( $markup ) ) . '" inputmode="decimal"></label>';
	echo '<label>Крайна цена за клиента (€)<input class="mfd-field" name="final" value="' . esc_attr( $p && null !== $p->final_price ? pr_qty_fmt( $p->final_price ) : '' ) . '" inputmode="decimal"></label>';
	if ( $p ) {
		echo '<label class="mm-check"><input type="checkbox" name="use_suggested" value="1"> Постави препоръчаната цена като крайна</label>';
	}
	echo '</div>';
	if ( $p ) {
		$sug = pr_suggest( $cost, $markup );
		echo '<table class="mfd-table"><tbody><tr><td>Себестойност</td><td class="num"><strong>' . esc_html( pr_money( $cost ) ) . '</strong>' . ( $bd[2] ? ' <span class="mfd-badge">непълна: ' . (int) $bd[2] . ' реда без цена</span>' : '' ) . '</td></tr>';
		echo '<tr><td>Препоръчана цена (при ' . esc_html( pr_qty_fmt( $markup ) ) . ' % надценка)</td><td class="num">' . esc_html( pr_money( $sug ) ) . '</td></tr>';
		if ( null !== $p->final_price ) {
			$pf = pr_profit( $cost, (float) $p->final_price );
			echo '<tr><td>Крайна цена</td><td class="num"><strong>' . esc_html( pr_money( $p->final_price ) ) . '</strong></td></tr>';
			echo '<tr><td>Печалба</td><td class="num">' . esc_html( pr_money( $pf[0] ) . ' · ' . number_format( $pf[1], 1, ',', '' ) . ' % от цената' ) . '</td></tr>';
			if ( $pf[0] < 0 ) {
				echo '<tr><td colspan="2"><span class="mfd-badge">Цената е под себестойността</span></td></tr>';
			}
		}
		echo '</tbody></table>';
	}
	echo '<button class="mfd-btn" type="submit">Запази</button></form>';
	if ( $p ) {
		echo '<h2 class="mm-h2">Изтриване</h2>';
		pr_form_open( 'pr_delete_product' );
		echo '<input type="hidden" name="id" value="' . $id . '"><label class="mm-check"><input type="checkbox" name="confirm" value="1"> Потвърждавам изтриването</label> <button class="mfd-btn mm-danger" type="submit">Изтрий продукта</button></form>';
		echo '<p class="mm-hint">Цените са живи: ако цената на материал се промени, себестойността се променя и тук. Този модул още не изписва материали от склада.</p>';
	}
}

function pr_screen_pers_list() {
	global $wpdb;
	pr_notice();
	echo '<p class="mm-act"><a class="mfd-btn" href="' . esc_url( pr_url( 'persedit' ) ) . '">Нова персонализация</a> <a class="mfd-btn mm-alt" href="' . esc_url( pr_url( 'products' ) ) . '">Продукти</a></p>';
	$rows = (array) $wpdb->get_results( 'SELECT * FROM ' . pr_table( 'pers' ) . ' ORDER BY name' );
	if ( ! $rows ) {
		echo '<div class="mfd-empty"><p>Персонализация е нещо, което се прави с продукта: гравиране, печат, опаковане. Състои се от материали и услуги (минути лазер, DTF размер, кутия).</p></div>';
		return;
	}
	echo '<table class="mfd-table mm-table"><thead><tr><th>Персонализация</th><th class="num">Себестойност</th><th></th></tr></thead><tbody>';
	foreach ( $rows as $p ) {
		$c = pr_pers_cost( $p->id );
		echo '<tr><td><a href="' . esc_url( pr_url( 'persedit', array( 'pe' => (int) $p->id ) ) ) . '">' . esc_html( $p->name ) . '</a>' . ( $c[1] ? ' <span class="mfd-badge">непълна цена</span>' : '' ) . '</td><td class="num">' . esc_html( pr_money( pr_ceil( $c[0] ) ) ) . '</td><td class="mm-act"><a href="' . esc_url( pr_url( 'persedit', array( 'pe' => (int) $p->id ) ) ) . '">Редакция</a></td></tr>';
	}
	echo '</tbody></table>';
}

function pr_screen_pers() {
	global $wpdb;
	pr_notice();
	$id = (int) pr_get( 'pe', 0 );
	$p  = $id ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . pr_table( 'pers' ) . ' WHERE id=%d', $id ) ) : null;
	if ( $id && ! $p ) {
		echo '<div class="mfd-empty"><p>Персонализацията не е намерена.</p></div>';
		return;
	}
	echo '<p><a href="' . esc_url( pr_url( 'pers' ) ) . '">← Персонализации</a></p>';
	echo pr_sku_datalist();
	pr_form_open( 'pr_save_pers' );
	echo '<input type="hidden" name="id" value="' . $id . '"><div class="mm-grid">';
	echo '<label>Име<input class="mfd-field" name="name" required maxlength="190" value="' . esc_attr( $p ? $p->name : '' ) . '" placeholder="напр. Лазерно гравиране на химикалка"></label>';
	echo '<label class="mm-wide">Бележка<input class="mfd-field" name="note" maxlength="500" value="' . esc_attr( $p ? (string) $p->note : '' ) . '"></label></div>';
	if ( $p ) {
		echo '<h2 class="mm-h2">Състав</h2>';
		$lines = pr_pers_lines( $id );
		if ( $lines ) {
			$sum = 0.0;
			echo '<table class="mfd-table mm-table"><thead><tr><th>Какво</th><th class="num">Количество</th><th class="num">Цена/ед.</th><th class="num">Сума</th><th>Махни</th></tr></thead><tbody>';
			foreach ( $lines as $l ) {
				$v = pr_variant_info( $l->variant_id );
				$t = $v && ! $v['missing'] ? (float) $l->qty * $v['cost'] : 0.0;
				$sum += $t;
				echo '<tr><td>' . esc_html( $v ? $v['name'] : '(изтрит материал)' ) . ( $v ? ' <span class="mfd-badge">' . esc_html( $v['sku'] ) . '</span>' : '' ) . ( ! $v || $v['missing'] ? ' <span class="mfd-badge">няма цена</span>' : '' ) . '</td>';
				echo '<td class="num"><input class="mfd-field pr-qty" name="qty[' . (int) $l->id . ']" value="' . esc_attr( pr_qty_fmt( $l->qty ) ) . '" inputmode="decimal"> ' . esc_html( $v ? $v['unit'] : '' ) . '</td><td class="num">' . esc_html( $v ? pr_cost_fmt( $v['cost'] ) : '–' ) . '</td><td class="num">' . esc_html( pr_cost_fmt( $t ) ) . '</td>';
				echo '<td><input type="checkbox" name="del[' . (int) $l->id . ']" value="1" aria-label="Махни реда"></td></tr>';
			}
			echo '<tr><td colspan="3"><strong>Себестойност</strong></td><td class="num"><strong>' . esc_html( pr_money( pr_ceil( $sum ) ) ) . '</strong></td><td></td></tr></tbody></table>';
		} else {
			echo '<div class="mfd-empty"><p>Още няма съдържание.</p></div>';
		}
	}
	echo '<h2 class="mm-h2">Добави</h2><div class="mm-grid"><label>SKU на материал или услуга<input class="mfd-field" name="add_sku" list="pr-skus" maxlength="60"></label><label>Количество<input class="mfd-field" name="add_qty" value="1" inputmode="decimal"></label></div>';
	echo '<p class="mm-hint">Примери: услуга „Лазерно гравиране“ (мярка мин) × 3; печат „DTF A6“ × 1; опаковка (кутия) × 1. Минутата се въвежда като услуга в „Материали“.</p>';
	echo '<button class="mfd-btn" type="submit">Запази</button></form>';
	if ( $p ) {
		echo '<h2 class="mm-h2">Изтриване</h2>';
		pr_form_open( 'pr_delete_pers' );
		echo '<input type="hidden" name="id" value="' . $id . '"><label class="mm-check"><input type="checkbox" name="confirm" value="1"> Потвърждавам изтриването</label> <button class="mfd-btn mm-danger" type="submit">Изтрий персонализацията</button></form>';
	}
}
