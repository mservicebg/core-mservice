<?php
/**
 * Екрани във Frontdesk. Всичко, което идва от базата или от адреса, се екранира при извеждане.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function mm_unit_label( $u ) {
	return esc_html( $u );
}

function mm_notice() {
	$msgs = mm_messages();
	foreach ( array( 'mm_ok' => 'ok', 'mm_err' => 'err' ) as $key => $kind ) {
		if ( ! empty( $_GET[ $key ] ) ) {
			$code = sanitize_key( wp_unslash( $_GET[ $key ] ) );
			if ( isset( $msgs[ $code ] ) ) {
				echo '<div class="mfd-alert ' . ( 'err' === $kind ? 'mfd-alert-err' : 'mm-ok' ) . '" role="status">' . esc_html( $msgs[ $code ] ) . '</div>';
			}
		}
	}
}

function mm_form_open( $action, $multipart = false ) {
	echo '<form method="post" class="mm-form" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $multipart ? ' enctype="multipart/form-data"' : '' ) . '>';
	echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
	wp_nonce_field( $action );
}

function mm_has_samples() {
	global $wpdb;
	return (bool) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . mm_table( 'materials' ) . " WHERE name LIKE '%(пример)%'" );
}

function mm_get( $key, $default = '' ) {
	return isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : $default;
}

function mm_thumb( $photo_id, $alt = '' ) {
	$photo_id = (int) $photo_id;
	if ( ! $photo_id ) {
		return '<span class="mm-nophoto" aria-hidden="true">▤</span>';
	}
	$thumb = wp_get_attachment_image_url( $photo_id, 'thumbnail' );
	$full  = wp_get_attachment_image_url( $photo_id, 'large' );
	if ( ! $thumb || ! $full ) {
		return '<span class="mm-nophoto" aria-hidden="true">▤</span>';
	}
	return '<a href="' . esc_url( $full ) . '" class="mm-zoom" aria-label="Увеличи снимката"><img src="' . esc_url( $thumb ) . '" alt="' . esc_attr( $alt ) . '" loading="lazy" width="48" height="48"></a>';
}

function mm_select( $name, array $options, $selected, $empty_label = '' ) {
	$h = '<select class="mfd-field" name="' . esc_attr( $name ) . '">';
	if ( '' !== $empty_label ) {
		$h .= '<option value="0">' . esc_html( $empty_label ) . '</option>';
	}
	foreach ( $options as $val => $label ) {
		$h .= '<option value="' . esc_attr( $val ) . '"' . selected( (string) $selected, (string) $val, false ) . '>' . esc_html( $label ) . '</option>';
	}
	return $h . '</select>';
}

function mm_options( array $objs ) {
	$o = array();
	foreach ( $objs as $x ) {
		$o[ $x->id ] = $x->name;
	}
	return $o;
}

/* ---------------------------------------------------------------- */

function mm_screen_list() {
	mm_render_list( 'stock' );
}

function mm_screen_services() {
	mm_render_list( 'service' );
}

function mm_screen_clothing() {
	mm_render_list( 'clothing' );
}

function mm_render_list( $kind ) {
	mm_notice();
	$svc_list = 'service' === $kind;
	$cloth    = 'clothing' === $kind;
	$f = array( 'q' => mm_get( 'q' ), 'cat' => (int) mm_get( 'cat', 0 ), 'sup' => (int) mm_get( 'sup', 0 ), 'low' => mm_get( 'low' ) && ! $svc_list ? 1 : 0 );
	$pg   = max( 1, (int) mm_get( 'pg', 1 ) );
	$per  = 100;
	$qf   = array_merge( $f, array( 'kind' => $cloth ? 'stock' : $kind ) );
	if ( $cloth ) { // „Облекло“ е с постраничен изглед: артикулите са много
		$qf['only_separate'] = 1;
		$qf['offset']        = ( $pg - 1 ) * $per;
		$rows                = mm_get_variant_rows( $qf, $per + 1 );
		$more                = count( $rows ) > $per;
		$rows                = array_slice( $rows, 0, $per );
	} else {
		if ( 'stock' === $kind && ! $f['cat'] ) {
			$qf['hide_separate'] = 1; // отделните категории не са в общия списък
		}
		$rows = mm_get_variant_rows( $qf );
	}
	$admin = current_user_can( 'manage_options' );

	echo '<form method="get" class="mm-filter" action="' . esc_url( mm_url( $svc_list ? 'services' : ( $cloth ? 'clothing' : 'list' ) ) ) . '">';
	echo '<input class="mfd-field" type="search" name="q" placeholder="Име, SKU или код на доставчика" value="' . esc_attr( $f['q'] ) . '">';
	$cat_list = mm_get_categories();
	if ( $cloth ) {
		$sepids   = mm_separate_cat_ids();
		$cat_list = array_values( array_filter( $cat_list, function ( $c ) use ( $sepids ) {
			return in_array( (int) $c->id, $sepids, true );
		} ) );
	}
	echo mm_select( 'cat', mm_options( $cat_list ), $f['cat'], 'Всички категории' );
	echo mm_select( 'sup', mm_options( mm_get_suppliers() ), $f['sup'], 'Всички доставчици' );
	if ( ! $svc_list ) {
		echo '<label class="mm-check"><input type="checkbox" name="low" value="1"' . checked( 1, $f['low'], false ) . '> Под минимума</label>';
	}
	echo '<button class="mfd-btn" type="submit">Търси</button>';
	if ( $admin ) {
		echo '<a class="mfd-btn mm-alt" href="' . esc_url( mm_url( $svc_list ? 'print' : 'edit' ) ) . '">' . ( $svc_list ? 'Нов печатен материал' : 'Нов материал' ) . '</a>';
	}
	echo '</form>';

	if ( 'stock' === $kind && ! $f['cat'] ) {
		$hid = mm_count_separate_variants();
		if ( $hid ) {
			echo '<p class="mm-hint">Скрити от този списък: ' . (int) $hid . ' варианта от отделни категории (напр. Облекло). <a href="' . esc_url( mm_url( 'clothing' ) ) . '">Покажи →</a></p>';
		}
	}
	if ( $cloth && current_user_can( 'manage_options' ) ) {
		mm_clothing_tools();
	}

	if ( ! $rows ) {
		if ( $cloth ) {
			echo '<div class="mfd-empty"><p>' . ( array_filter( $f ) ? 'Няма облекло по този филтър.' : 'Още няма отделни категории. В „Категории“ създайте (или отворете) категория, напр. „Облекло“, и отметнете „Отделно от общия списък“. След това я изберете при импорт или преместете материалите на доставчик по-горе.' ) . '</p></div>';
			return;
		}
		echo '<div class="mfd-empty"><p>' . ( $svc_list ? 'Няма печатни услуги' : 'Няма материали' ) . ( array_filter( $f ) ? ' по този филтър.' : '.' ) . '</p>';
		if ( $admin && ! $svc_list && ! array_filter( $f ) ) {
			echo '<p>Започни с категории и доставчици, после добави материал. Или виж как изглежда с примерни данни:</p>';
			mm_form_open( 'mm_seed' );
			echo '<button class="mfd-btn" type="submit">Примерни материали</button></form>';
		}
		echo '</div>';
		return;
	}

	if ( $admin && ! $svc_list && ! array_filter( $f ) && mm_has_samples() ) {
		mm_form_open( 'mm_delete_samples' );
		echo '<button class="mfd-btn mm-alt" type="submit" onclick="return confirm(\'Да се изтрият ли примерните материали със записите им?\')">Изтрий примерните материали</button></form>';
	}
	if ( $admin && ! $svc_list && function_exists( 'ml_batch_button' ) ) {
		echo '<p class="mm-act">' . ml_batch_button( 'mm' ) . '</p>';
	}
	$where = ( ! $svc_list && function_exists( 'wh_places_text_map' ) ) ? wh_places_text_map( wp_list_pluck( $rows, 'id' ) ) : array();
	echo '<table class="mfd-table mm-table mm-list"><thead><tr><th class="mm-c-pick">' . ( function_exists( 'ml_pick_all' ) ? ml_pick_all( 'mm' ) : '' ) . '</th><th class="mm-c-ph"></th><th>Материал</th><th class="num">Остатък</th><th class="num">Цена/ед.</th><th>Действия</th></tr></thead><tbody>';
	foreach ( $rows as $r ) {
		$low  = 'stock' === $r->kind && (float) $r->min_qty > 0 && (float) $r->stock_qty < (float) $r->min_qty;
		$cost = mm_variant_unit_cost( $r );
		$name = $r->mname . ( '' !== $r->label ? ' · ' . $r->label : '' );
		$svc  = 'service' === $r->kind;
		$lbl  = array( 'title' => $r->mname, 'sub' => $r->label, 'text' => '', 'code' => 'MM' . str_pad( (string) (int) $r->id, 6, '0', STR_PAD_LEFT ) );
		echo '<tr' . ( $low ? ' class="mm-low"' : '' ) . '>';
		echo '<td class="mm-c-pick">' . ( $admin && ! $svc && function_exists( 'ml_pick' ) ? ml_pick( $lbl, 'mm' ) : '' ) . '</td>';
		echo '<td class="mm-c-ph">' . mm_thumb( $r->photo_id ? $r->photo_id : $r->mphoto, $name ) . '</td>';
		echo '<td class="mm-c-name"><div class="mm-title">' . esc_html( $r->mname ) . ( '' !== $r->label ? ' <span class="mm-var">' . esc_html( $r->label ) . '</span>' : '' ) . '</div>';
		echo '<div class="mm-meta"><span class="mfd-badge">' . esc_html( $r->sku ) . '</span>';
		if ( '' !== (string) $r->cname ) {
			echo '<span>' . esc_html( (string) $r->cname ) . '</span>';
		}
		if ( '' !== (string) $r->sname ) {
			echo '<span>' . esc_html( (string) $r->sname ) . '</span>';
		}
		echo '</div>';
		if ( ! $svc_list && function_exists( 'wh_places_text_map' ) ) {
			echo '<div class="mm-hint">' . ( isset( $where[ (int) $r->id ] ) ? 'В склад: ' . esc_html( implode( '; ', $where[ (int) $r->id ] ) ) : 'Не е разположен в склад' ) . '</div>';
		}
		echo '</td>';
		if ( $svc ) {
			echo '<td class="num"><span class="mfd-badge">услуга</span></td>';
		} else {
			echo '<td class="num mm-c-qty"><strong>' . esc_html( mm_qty_fmt( $r->stock_qty ) ) . '</strong> <span class="mm-unit">' . esc_html( $r->base_unit ) . '</span>';
			if ( (float) $r->min_qty > 0 ) {
				echo '<div class="mm-hint">' . ( $low ? '<span class="mm-lowtag">под минимума</span> ' : '' ) . 'мин. ' . esc_html( mm_qty_fmt( $r->min_qty ) ) . '</div>';
			}
			echo '</td>';
		}
		$sell = $svc ? null : mm_row_sell_price( $r );
		echo '<td class="num">' . ( $cost > 0 ? esc_html( mm_cost_fmt( $cost ) ) : '–' );
		if ( null !== $sell ) {
			$mk = mm_markup_pct( $sell, $cost );
			echo '<div class="mm-hint" title="Продажна цена с ДДС">продажба <strong>' . esc_html( mm_money( $sell ) ) . '</strong>' . ( null !== $mk ? ' (+' . esc_html( number_format( $mk, 0, ',', '' ) ) . '%)' : '' ) . '</div>';
		}
		echo '</td>';
		echo '<td class="mm-act mm-c-act">';
		if ( $admin && ! $svc ) {
			echo '<a class="mm-pill mm-pill-main" href="' . esc_url( mm_url( 'move', array( 'mm_variant' => $r->id ) ) ) . '">Движение</a>';
		}
		if ( ! $svc ) {
			echo '<a class="mm-pill" href="' . esc_url( mm_url( 'history', array( 'mm_variant' => $r->id ) ) ) . '">История</a>';
		}
		if ( $admin ) {
			echo '<a class="mm-pill" href="' . esc_url( mm_url( 'edit', array( 'mm_id' => $r->material_id ) ) ) . '">Редакция</a>';
		}
		if ( $admin && ! $svc && function_exists( 'wh_url' ) ) {
			echo '<a class="mm-pill" href="' . esc_url( wh_url( 'place', array( 'mm_variant' => $r->id ) ) ) . '">В склад</a>';
		}
		if ( $admin && ! $svc && function_exists( 'ml_button' ) ) {
			echo ml_button( $lbl );
		}
		echo '</td></tr>';
	}
	echo '</tbody></table>';
	if ( $cloth && ( $pg > 1 || $more ) ) {
		$base = array_filter( array( 'q' => $f['q'], 'cat' => $f['cat'], 'sup' => $f['sup'], 'low' => $f['low'] ) );
		echo '<p class="mm-act">' . ( $pg > 1 ? '<a class="mfd-btn mm-alt" href="' . esc_url( mm_url( 'clothing', $base + array( 'pg' => $pg - 1 ) ) ) . '">← Предишна</a> ' : '' ) . 'Страница ' . (int) $pg . ( $more ? ' <a class="mfd-btn mm-alt" href="' . esc_url( mm_url( 'clothing', $base + array( 'pg' => $pg + 1 ) ) ) . '">Следваща →</a>' : '' ) . '</p>';
	}
}

/* ---------------------------------------------------------------- */

function mm_screen_edit() {
	mm_notice();
	$id  = (int) mm_get( 'mm_id', 0 );
	$m   = $id ? mm_get_material( $id ) : null;
	if ( $id && ! $m ) {
		echo '<div class="mfd-alert mfd-alert-err">Материалът не е намерен.</div>';
		return;
	}
	$cats = mm_get_categories();
	$sups = mm_get_suppliers();
	if ( ! $cats || ! $sups ) {
		echo '<div class="mfd-alert mfd-alert-err">Преди материал са нужни поне една <a href="' . esc_url( mm_url( 'categories' ) ) . '">категория</a> и един <a href="' . esc_url( mm_url( 'suppliers' ) ) . '">доставчик</a>.</div>';
		return;
	}
	$val = function ( $k, $d = '' ) use ( $m ) {
		return $m && isset( $m->$k ) ? $m->$k : $d;
	};
	$price_shown = $m ? ( (int) $m->price_with_vat ? $m->price_gross : $m->price_net ) : '';

	if ( $m ) {
		echo '<p><span class="mfd-badge">SKU ' . esc_html( $m->sku_base ) . '</span> ' . mm_thumb( $m->photo_id, $m->name ) . '</p>';
		if ( 'service' === $m->kind && 'см²' === $m->base_unit && (float) $m->purchase_size > 0 ) {
			echo '<p class="mm-hint">Цена на м²: <strong>' . esc_html( mm_money( (float) $m->price_gross / (float) $m->purchase_size * 10000 ) ) . '</strong> с ДДС (нето ' . esc_html( mm_money( (float) $m->price_net / (float) $m->purchase_size * 10000 ) ) . '). Размерите са във вариантите по-долу.</p>';
		}
	}
	mm_form_open( 'mm_save_material', true );
	echo '<input type="hidden" name="id" value="' . (int) $id . '">';
	echo '<div class="mm-grid">';
	echo '<label>Име<input class="mfd-field" name="name" required maxlength="190" value="' . esc_attr( $val( 'name' ) ) . '"></label>';
	echo '<label>Вид' . mm_select( 'kind', array( 'stock' => 'Материал на склад', 'service' => 'Услуга (разход, без склад)' ), (string) $val( 'kind', 'stock' ) ) . '</label>';
	echo '<label>Категория' . mm_select( 'category_id', mm_options( $cats ), $val( 'category_id' ) ) . '</label>';
	echo '<label>Доставчик (задължителен)' . mm_select( 'supplier_id', mm_options( $sups ), $val( 'supplier_id' ) ) . '</label>';
	echo '<label>Код на доставчика<input class="mfd-field" name="supplier_sku" maxlength="80" value="' . esc_attr( $val( 'supplier_sku' ) ) . '"></label>';
	echo '<label>Базова единица' . mm_select( 'base_unit', array( 'бр' => 'бр', 'см²' => 'см²', 'см' => 'см', 'мин' => 'мин' ), $val( 'base_unit', 'бр' ) ) . '</label>';
	echo '<label>Единица на покупка<input class="mfd-field" name="purchase_unit" placeholder="кутия, ролка, лист" value="' . esc_attr( $val( 'purchase_unit' ) ) . '"></label>';
	echo '<label>Размер на покупката (в базови единици; за услуга: колко базови единици е една мерна единица на цената)<input class="mfd-field" name="purchase_size" inputmode="decimal" required value="' . esc_attr( $m ? mm_qty_fmt( $m->purchase_size ) : '' ) . '"></label>';
	echo '<label>Цена на покупка<input class="mfd-field" name="price" inputmode="decimal" required value="' . esc_attr( '' === $price_shown ? '' : mm_qty_fmt( $price_shown ) ) . '"></label>';
	echo '<label>Цената е въведена' . mm_select( 'price_with_vat', array( '1' => 'с ДДС', '0' => 'без ДДС' ), (string) $val( 'price_with_vat', 1 ) ) . '</label>';
	echo '<label>Ставка ДДС' . mm_select( 'vat_rate', array( '20' => '20%', '0' => '0% (без ДДС)' ), (string) (int) $val( 'vat_rate', 20 ) ) . '</label>';
	echo '<label>Снимка (jpg, png, webp)<input class="mfd-field" type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label>';
	if ( $m ) {
		echo '<label class="mm-check mm-wide"><input type="checkbox" name="reset_avg" value="1"> Ползвай тази цена вместо средната от склада (нулира „средната цена“ на вариантите; бройките не се променят)</label>';
	}
	if ( ! $m ) {
		echo '<label>Минимум за всеки вариант<input class="mfd-field" name="min_qty" inputmode="decimal" value="0"></label>';
	}
	if ( $m ) {
		echo '<label>Състояние' . mm_select( 'active', array( '1' => 'Активен', '0' => 'Неактивен' ), (string) (int) $m->active ) . '</label>';
	}
	echo '<label class="mm-wide">Варианти: по един на ред (например цветове). Празно = един вариант. За печат по площ: <em>име | ширина | височина</em> в см, например „A4 | 21 | 29,7“.<textarea class="mfd-field" name="variants" rows="3"></textarea></label>';
	echo '<label class="mm-check mm-wide"><input type="checkbox" name="std_sizes" value="1"> Добави стандартните размери за печат (10×10, A6, A5, A4, A3+). Само за вид „Услуга“.</label>';
	echo '<label class="mm-wide">Бележка<textarea class="mfd-field" name="note" rows="2">' . esc_textarea( (string) $val( 'note' ) ) . '</textarea></label>';
	echo '</div>';
	if ( $m ) {
		echo '<p class="mm-hint">Нето ' . esc_html( mm_money( $m->price_net ) ) . ' · ДДС ' . esc_html( mm_money( $m->price_vat ) ) . ' · Бруто ' . esc_html( mm_money( $m->price_gross ) ) . ' за покупка. Себестойността се смята от бруто (фирмата не е по ДДС).</p>';
	}
	echo '<button class="mfd-btn" type="submit">' . ( $m ? 'Запази' : 'Създай материал' ) . '</button></form>';

	if ( $m ) {
		$vars = mm_get_variants( $id );
		echo '<h2 class="mm-h2">Варианти</h2>';
		mm_form_open( 'mm_save_variants' );
		echo '<input type="hidden" name="id" value="' . (int) $id . '">';
		$svc  = 'service' === $m->kind;
		$unit = mm_unit_cost( $m->price_gross, $m->purchase_size );
		$unit = null === $unit ? 0.0 : $unit;
		if ( $svc ) {
			echo '<p class="mm-hint">Разход на бройка = площ × цена на единица (' . esc_html( mm_cost_fmt( $unit ) ) . ' за ' . esc_html( $m->base_unit ) . '), освен ако е зададена фиксирана цена.</p>';
			echo '<table class="mfd-table"><thead><tr><th>Вариант</th><th>SKU</th><th>Ширина см</th><th>Височина см</th><th class="num">Площ</th><th class="num">Разход</th><th>Фиксирана цена</th><th>Активен</th></tr></thead><tbody>';
			foreach ( $vars as $v ) {
				$k = (int) $v->id;
				echo '<tr><td>' . esc_html( '' === $v->label ? '(основен)' : $v->label ) . '</td><td><span class="mfd-badge">' . esc_html( $v->sku ) . '</span></td>';
				echo '<td><input class="mfd-field mm-narrow" name="variants[' . $k . '][w]" inputmode="decimal" value="' . esc_attr( (float) $v->width_cm > 0 ? mm_trim_num( $v->width_cm ) : '' ) . '"></td>';
				echo '<td><input class="mfd-field mm-narrow" name="variants[' . $k . '][h]" inputmode="decimal" value="' . esc_attr( (float) $v->height_cm > 0 ? mm_trim_num( $v->height_cm ) : '' ) . '"></td>';
				echo '<td class="num">' . ( (float) $v->width_cm > 0 && (float) $v->height_cm > 0 ? esc_html( mm_qty_fmt( $v->width_cm * $v->height_cm ) . ' см²' ) : '–' ) . '</td>';
				echo '<td class="num">' . esc_html( mm_cost_fmt( mm_variant_cost( $unit, $v->width_cm, $v->height_cm, $v->cost_override ) ) ) . '</td>';
				echo '<td><input class="mfd-field mm-narrow" name="variants[' . $k . '][cost]" inputmode="decimal" value="' . esc_attr( null === $v->cost_override ? '' : mm_qty_fmt( $v->cost_override ) ) . '"></td>';
				echo '<td><input type="checkbox" name="variants[' . $k . '][active]" value="1"' . checked( 1, (int) $v->active, false ) . '></td></tr>';
			}
		} else {
			echo '<p class="mm-hint">Продажна цена: по какво продаваш бройка от този материал (с ДДС), когато го препродаваш директно, напр. опаковки. Попълва се и автоматично при импорт (надценка %). Празно = не се продава директно.</p>';
			echo '<label class="mm-wide">Надценка % върху себестойността за вариантите без продажна цена <input class="mfd-field mm-narrow" name="markup_fill" inputmode="decimal" placeholder="напр. 80"></label>';
			echo '<table class="mfd-table"><thead><tr><th>Вариант</th><th>SKU</th><th class="num">Остатък</th><th class="num">Себестойност</th><th>Продажна цена (€, с ДДС)</th><th>Минимум</th><th>Активен</th></tr></thead><tbody>';
			$vrows = mm_get_variant_rows( array( 'kind' => 'stock' ), 5000 );
			$vcost = array();
			foreach ( $vrows as $vr ) {
				$vcost[ (int) $vr->id ] = mm_variant_unit_cost( $vr );
			}
			foreach ( $vars as $v ) {
				$vc = isset( $vcost[ (int) $v->id ] ) ? (float) $vcost[ (int) $v->id ] : 0.0;
				$sp = mm_row_sell_price( $v );
				$mk = null !== $sp ? mm_markup_pct( $sp, $vc ) : null;
				echo '<tr><td>' . esc_html( '' === $v->label ? '(основен)' : $v->label ) . '</td><td><span class="mfd-badge">' . esc_html( $v->sku ) . '</span></td>';
				echo '<td class="num">' . esc_html( mm_qty_fmt( $v->stock_qty ) . ' ' . $m->base_unit ) . '</td>';
				echo '<td class="num">' . ( $vc > 0 ? esc_html( mm_cost_fmt( $vc ) ) : '–' ) . '</td>';
				echo '<td><input class="mfd-field mm-narrow" name="variants[' . (int) $v->id . '][sell]" inputmode="decimal" value="' . esc_attr( null === $sp ? '' : number_format( $sp, 2, '.', '' ) ) . '">' . ( null !== $mk ? ' <span class="mm-hint">' . ( $mk < 0 ? '<strong>под себестойността</strong>' : '+' . esc_html( number_format( $mk, 0, ',', '' ) ) . '%' ) . '</span>' : '' ) . '</td>';
				echo '<td><input class="mfd-field mm-narrow" name="variants[' . (int) $v->id . '][min]" inputmode="decimal" value="' . esc_attr( mm_qty_fmt( $v->min_qty ) ) . '"></td>';
				echo '<td><input type="checkbox" name="variants[' . (int) $v->id . '][active]" value="1"' . checked( 1, (int) $v->active, false ) . '></td></tr>';
			}
		}
		echo '</tbody></table><button class="mfd-btn" type="submit">Запази вариантите</button></form>';

		$moves = mm_count_movements( $id );
		echo '<h2 class="mm-h2">Изтриване</h2>';
		if ( $moves ) {
			echo '<p class="mm-hint">Материалът има ' . (int) $moves . ' движения. По-добре го направи <strong>неактивен</strong> (по-горе, „Състояние“): скрива се от списъците, а историята остава за счетоводството. Пълно изтриване маха и движенията и не се връща.</p>';
		} else {
			echo '<p class="mm-hint">Материалът няма движения и може да се изтрие.</p>';
		}
		mm_form_open( 'mm_delete_material' );
		echo '<input type="hidden" name="id" value="' . (int) $id . '">';
		echo '<label class="mm-check"><input type="checkbox" name="confirm" value="1"> Потвърждавам изтриването на „' . esc_html( $m->name ) . '“</label>';
		if ( $moves ) {
			echo '<label class="mm-check"><input type="checkbox" name="with_history" value="1"> Изтрий и историята на движенията (необратимо)</label>';
		}
		echo '<button class="mfd-btn mm-danger" type="submit">Изтрий материала</button></form>';
	}
}

/* ---------------------------------------------------------------- */

function mm_screen_move() {
	mm_notice();
	$rows = mm_get_variant_rows( array( 'kind' => 'stock' ), 1000 );
	if ( ! $rows ) {
		echo '<div class="mfd-empty"><p>Няма материали на склад.</p></div>';
		return;
	}
	$sel = (int) mm_get( 'mm_variant', 0 );
	$opts = array();
	foreach ( $rows as $r ) {
		$opts[ $r->id ] = $r->sku . ' · ' . $r->mname . ( '' !== $r->label ? ' · ' . $r->label : '' ) . ' (' . mm_qty_fmt( $r->stock_qty ) . ' ' . $r->base_unit . ')';
	}
	mm_form_open( 'mm_move' );
	echo '<div class="mm-grid">';
	echo '<label class="mm-wide">Вариант' . mm_select( 'variant_id', $opts, $sel ) . '</label>';
	echo '<label>Вид' . mm_select( 'type', array( 'in' => 'Вход (доставка)', 'out' => 'Изход (изразходване)', 'adjust' => 'Корекция (нов остатък)' ), 'in' ) . '</label>';
	echo '<label>Количество (при корекция: новият остатък)<input class="mfd-field" name="qty" inputmode="decimal" required></label>';
	echo '<label>Цена на базова единица с ДДС (само за вход; празно = от материала)<input class="mfd-field" name="cost" inputmode="decimal"></label>';
	echo '<label>Документ (фактура, поръчка)<input class="mfd-field" name="doc_ref" maxlength="120"></label>';
	echo '<label class="mm-wide">Бележка (при корекция: причина)<input class="mfd-field" name="note" maxlength="255"></label>';
	echo '</div>';
	if ( function_exists( 'mf_record_entry' ) ) {
		echo '<fieldset class="mm-exp"><label class="mm-check"><input type="checkbox" name="expense" value="1"> Запиши и като РАЗХОД (само за вход: купено без документ или документът идва по-късно) – сума = количество × цена с ДДС</label>';
		echo '<div class="mm-grid"><label>Дата на разхода<input class="mfd-field" type="date" name="exp_date" value="' . esc_attr( wp_date( 'Y-m-d' ) ) . '"></label><label>Доставчик (по желание)<input class="mfd-field" name="exp_party" maxlength="120" placeholder="напр. Hans"></label></div>';
		echo '<p class="mm-hint">Когато документът дойде, НЕ го импортирай за същата стока – бройките и разходът ще се удвоят. Ако трябва, импортирай само артикулите без бройки.</p></fieldset>';
	}
	echo '<button class="mfd-btn" type="submit">Запиши движението</button></form>';
	echo '<p class="mm-hint">Количествата са в базова единица (бр, см² или см). Движенията не се редактират; грешка се поправя с обратно движение.</p>';
}

function mm_screen_history() {
	mm_notice();
	$vid  = (int) mm_get( 'mm_variant', 0 );
	$rows = mm_get_movements( $vid, 300 );
	if ( ! $rows ) {
		echo '<div class="mfd-empty"><p>Още няма движения.</p></div>';
		return;
	}
	$types = array( 'in' => 'Вход', 'out' => 'Изход', 'adjust' => 'Корекция', 'scrap' => 'Бракуване' );
	echo '<table class="mfd-table mm-table"><thead><tr><th>Дата</th><th>Материал</th><th>SKU</th><th>Вид</th><th class="num">Промяна</th><th class="num">Остатък след</th><th>Документ / бележка</th><th>Потребител</th></tr></thead><tbody>';
	foreach ( $rows as $r ) {
		$name = $r->mname . ( '' !== $r->label ? ' · ' . $r->label : '' );
		$d    = (float) $r->qty;
		echo '<tr><td>' . esc_html( mysql2date( 'd.m.Y H:i', $r->created_at ) ) . '</td><td>' . esc_html( $name ) . '</td>';
		echo '<td><span class="mfd-badge">' . esc_html( $r->sku ) . '</span></td><td>' . esc_html( ( 'out' === $r->type && 'scrap' === $r->source ) ? $types['scrap'] : ( isset( $types[ $r->type ] ) ? $types[ $r->type ] : $r->type ) ) . '</td>';
		echo '<td class="num">' . ( $d > 0 ? '+' : '' ) . esc_html( mm_qty_fmt( $d ) . ' ' . $r->base_unit ) . '</td>';
		echo '<td class="num">' . esc_html( mm_qty_fmt( $r->qty_after ) ) . '</td>';
		echo '<td>' . esc_html( trim( $r->doc_ref . ' ' . $r->note ) ) . '</td><td>' . esc_html( (string) $r->uname ) . '</td></tr>';
	}
	echo '</tbody></table>';
}

/* ---------------------------------------------------------------- */

function mm_screen_count() {
	mm_notice();
	$rows = mm_get_variant_rows( array( 'kind' => 'stock' ), 2000 );
	if ( ! $rows ) {
		echo '<div class="mfd-empty"><p>Няма материали за броене.</p></div>';
		return;
	}
	echo '<p class="mm-hint">Въведи реалния брой там, където си преброил. Празните редове не се пипат. Разликите се записват като корекции с бележка „Инвентаризация“. Ако материалът още няма средна цена, за начална се взема цената от материала.</p>';
	mm_form_open( 'mm_count' );
	echo '<table class="mfd-table mm-table"><thead><tr><th>Материал</th><th>SKU</th><th>Категория</th><th class="num">В системата</th><th>Реален брой</th></tr></thead><tbody>';
	foreach ( $rows as $r ) {
		$name = $r->mname . ( '' !== $r->label ? ' · ' . $r->label : '' );
		echo '<tr><td>' . esc_html( $name ) . '</td><td><span class="mfd-badge">' . esc_html( $r->sku ) . '</span></td><td>' . esc_html( (string) $r->cname ) . '</td>';
		echo '<td class="num">' . esc_html( mm_qty_fmt( $r->stock_qty ) . ' ' . $r->base_unit ) . '</td>';
		echo '<td><input class="mfd-field mm-narrow" name="actual[' . (int) $r->id . ']" inputmode="decimal" aria-label="Реален брой ' . esc_attr( $name ) . '"></td></tr>';
	}
	echo '</tbody></table><button class="mfd-btn" type="submit">Запиши инвентаризацията</button></form>';
}

function mm_screen_value() {
	$v = mm_stock_value();
	echo '<div class="mfd-grid"><div class="mfd-card"><span class="mfd-card-t">Пари в материали</span><span class="mfd-card-v">' . esc_html( mm_money( $v['total'] ) ) . '</span><span class="mfd-card-n">количество × средна цена с ДДС</span></div>';
	if ( $v['missing'] ) {
		echo '<div class="mfd-card"><span class="mfd-card-t">Без цена</span><span class="mfd-card-v">' . (int) $v['missing'] . '</span><span class="mfd-card-n">варианта имат количество, но нямат цена и не са в сумата</span></div>';
	}
	echo '</div>';
	if ( $v['groups'] ) {
		echo '<h2 class="mm-h2">По категории</h2><table class="mfd-table"><thead><tr><th>Категория</th><th class="num">Стойност</th></tr></thead><tbody>';
		foreach ( $v['groups'] as $g => $val ) {
			echo '<tr><td>' . esc_html( $g ) . '</td><td class="num">' . esc_html( mm_money( $val ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
}

/* ---------------------------------------------------------------- */

function mm_screen_suppliers() {
	mm_notice();
	echo '<h2 class="mm-h2">Нов доставчик</h2>';
	mm_supplier_form( null );
	echo '<h2 class="mm-h2">Доставчици</h2>';
	foreach ( mm_get_suppliers( false ) as $s ) {
		echo '<details class="mfd-details"><summary>' . esc_html( $s->name ) . ( (int) $s->active ? '' : ' (неактивен)' ) . '</summary>';
		mm_supplier_form( $s );
		mm_delete_form( 'mm_delete_supplier', (int) $s->id );
		echo '</details>';
	}
}

function mm_supplier_form( $s ) {
	mm_form_open( 'mm_save_supplier' );
	echo '<input type="hidden" name="id" value="' . ( $s ? (int) $s->id : 0 ) . '"><div class="mm-grid">';
	echo '<label>Име<input class="mfd-field" name="name" required maxlength="190" value="' . esc_attr( $s ? $s->name : '' ) . '"></label>';
	echo '<label>Код (за SKU при импорт)<input class="mfd-field" name="code" maxlength="20" value="' . esc_attr( $s ? $s->code : '' ) . '"></label>';
	echo '<label>Телефон<input class="mfd-field" name="phone" value="' . esc_attr( $s ? $s->phone : '' ) . '"></label>';
	echo '<label>Сайт<input class="mfd-field" name="website" value="' . esc_attr( $s ? $s->website : '' ) . '"></label>';
	echo '<label class="mm-wide">Бележка<input class="mfd-field" name="note" value="' . esc_attr( $s ? (string) $s->note : '' ) . '"></label>';
	if ( $s ) {
		echo '<label>Състояние' . mm_select( 'active', array( '1' => 'Активен', '0' => 'Неактивен' ), (string) (int) $s->active ) . '</label>';
	}
	echo '</div><button class="mfd-btn" type="submit">Запази</button></form>';
}

function mm_screen_categories() {
	mm_notice();
	$all = mm_get_categories( false );
	$tops = array();
	foreach ( $all as $c ) {
		if ( ! (int) $c->parent_id ) {
			$tops[ $c->id ] = $c->name;
		}
	}
	echo '<h2 class="mm-h2">Нова категория</h2>';
	mm_category_form( null, $tops );
	echo '<h2 class="mm-h2">Категории</h2>';
	foreach ( $all as $c ) {
		echo '<details class="mfd-details"><summary>' . esc_html( ( (int) $c->parent_id && isset( $tops[ $c->parent_id ] ) ? $tops[ $c->parent_id ] . ' → ' : '' ) . $c->name ) . ' <span class="mfd-badge">' . esc_html( $c->code ) . '</span>' . ( (int) $c->active ? '' : ' (неактивна)' ) . '</summary>';
		mm_category_form( $c, $tops );
		mm_delete_form( 'mm_delete_category', (int) $c->id );
		echo '</details>';
	}
}

/** Инструмент в „Облекло“: премества всички материали на доставчик в отделна категория (кодовете не се променят). */
function mm_clothing_tools() {
	$sepids = mm_separate_cat_ids();
	$cats   = array();
	foreach ( mm_get_categories() as $c ) {
		if ( in_array( (int) $c->id, $sepids, true ) ) {
			$cats[ $c->id ] = $c->name;
		}
	}
	if ( ! $cats ) {
		return;
	}
	echo '<details class="mfd-details"><summary>Премести материалите на доставчик тук</summary>';
	mm_form_open( 'mm_move_supplier_cat' );
	echo '<div class="mm-grid"><label>Доставчик' . mm_select( 'supplier_id', mm_options( mm_get_suppliers() ), 0, '— изберете —' ) . '</label>';
	echo '<label>Категория' . mm_select( 'category_id', $cats, 0, '— изберете —' ) . '</label></div>';
	echo '<label class="mm-check"><input type="checkbox" name="confirm" value="1"> Потвърждавам: всички складови материали на този доставчик отиват в избраната категория</label> <button class="mfd-btn" type="submit">Премести</button></form>';
	echo '<p class="mm-hint">Само категорията се сменя. Кодовете (SKU), наличностите и цените не се променят. Върнете ги обратно от формата на материала или с този инструмент към друга категория.</p></details>';
}

function mm_delete_form( $action, $id ) {
	mm_form_open( $action );
	echo '<input type="hidden" name="id" value="' . (int) $id . '"><label class="mm-check"><input type="checkbox" name="confirm" value="1"> Потвърждавам изтриването</label> <button class="mfd-btn mm-danger" type="submit">Изтрий</button></form>';
	echo '<p class="mm-hint">Може само ако няма материали към нея.</p>';
}

function mm_category_form( $c, array $tops ) {
	mm_form_open( 'mm_save_category' );
	echo '<input type="hidden" name="id" value="' . ( $c ? (int) $c->id : 0 ) . '"><div class="mm-grid">';
	echo '<label>Име<input class="mfd-field" name="name" required maxlength="190" value="' . esc_attr( $c ? $c->name : '' ) . '"></label>';
	if ( $c ) {
		echo '<p class="mm-hint">Код: <span class="mfd-badge">' . esc_html( $c->code ) . '</span> (даден автоматично, не се променя)</p>';
	} else {
		echo '<p class="mm-hint">Кодът за SKU се създава автоматично от името.</p>';
	}
	unset( $tops[ $c ? $c->id : 0 ] );
	echo '<label>Родителска категория' . mm_select( 'parent_id', $tops, $c ? $c->parent_id : 0, '(основна)' ) . '</label>';
	echo '<label class="mm-check"><input type="checkbox" name="separate" value="1"' . checked( 1, $c ? (int) $c->separate : 0, false ) . '> Отделно от общия списък (виждат се само в своето меню, напр. „Облекло“)</label>';
	if ( $c ) {
		echo '<label>Състояние' . mm_select( 'active', array( '1' => 'Активна', '0' => 'Неактивна' ), (string) (int) $c->active ) . '</label>';
	}
	echo '</div><button class="mfd-btn" type="submit">Запази</button></form>';
}

/** Бърза форма за печатен материал: цена на м² и размери от списък. */
function mm_screen_print() {
	mm_notice();
	$sups = mm_get_suppliers();
	if ( ! $sups ) {
		echo '<div class="mfd-alert mfd-alert-err">Първо добави <a href="' . esc_url( mm_url( 'suppliers' ) ) . '">доставчик</a>.</div>';
		return;
	}
	echo '<p class="mm-hint">Един печатен материал (DTF, UV DTF, сублимация) = една цена на м² и избрани размери. Разходът на всеки размер = площ × цена на м². Фиксирана цена за размер се задава после в „Материал“.</p>';
	mm_form_open( 'mm_save_print' );
	echo '<div class="mm-grid">';
	echo '<label>Име<input class="mfd-field" name="name" required maxlength="190" placeholder="DTF печат"></label>';
	echo '<label>Доставчик' . mm_select( 'supplier_id', mm_options( $sups ), 0 ) . '</label>';
	echo '<label>Цена на м²<input class="mfd-field" name="price" inputmode="decimal" required placeholder="19"></label>';
	echo '<label>Цената е въведена' . mm_select( 'price_with_vat', array( '1' => 'с ДДС', '0' => 'без ДДС' ), '1' ) . '</label>';
	echo '<label>Ставка ДДС' . mm_select( 'vat_rate', array( '20' => '20%', '0' => '0% (без ДДС)' ), '20' ) . '</label>';
	echo '</div>';
	echo '<fieldset class="mm-sizes"><legend>Размери</legend>';
	foreach ( mm_standard_sizes( true ) as $i => $sz ) {
		$area = $sz['w'] * $sz['h'];
		echo '<label class="mm-check"><input type="checkbox" name="sizes[]" value="' . (int) $i . '"' . ( $i < 5 ? ' checked' : '' ) . '> ' . esc_html( $sz['label'] ) . ' <span class="mm-hint">' . esc_html( mm_trim_num( $sz['w'] ) . '×' . mm_trim_num( $sz['h'] ) . ' см · ' . mm_qty_fmt( $area ) . ' см²' ) . '</span></label>';
	}
	echo '</fieldset>';
	echo '<label class="mm-wide">Свои размери (по един на ред: име | ширина | височина в см)<textarea class="mfd-field" name="custom_sizes" rows="3" placeholder="Кръг 15 | 15 | 15"></textarea></label>';
	echo '<button class="mfd-btn" type="submit">Създай печатен материал</button></form>';
}
