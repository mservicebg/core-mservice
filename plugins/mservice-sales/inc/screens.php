<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function sa_get( $key, $default = '' ) {
	return isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : $default;
}

function sa_notice() {
	if ( ! sa_ready() ) {
		echo '<div class="mfd-alert mfd-alert-err">Продажбите изискват активни плъгини „Материали“, „Продукция“ и „Финанси“ (Материали 0.9.1+, Продукция 0.6.1+).</div>';
	}
	$msgs = sa_messages();
	foreach ( array( 'sa_ok' => 'ok', 'sa_err' => 'err' ) as $key => $kind ) {
		$code = sanitize_key( sa_get( $key ) );
		if ( $code && isset( $msgs[ $code ] ) ) {
			echo '<div class="mfd-alert ' . ( 'err' === $kind ? 'mfd-alert-err' : 'mm-ok' ) . '" role="status">' . esc_html( $msgs[ $code ] ) . '</div>';
		}
	}
}

function sa_form_open( $action ) {
	echo '<form method="post" class="mm-form" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
	wp_nonce_field( $action );
}

/** „Със/Без бон“ + начин на плащане + номер. */
function sa_doc_html( $r ) {
	$t = sa_receipt_types();
	$p = sa_pay_methods();
	$h = isset( $t[ (string) $r->receipt ] ) ? '<span class="mfd-badge">' . esc_html( $t[ $r->receipt ] ) . '</span>' : '–';
	if ( isset( $p[ (string) $r->pay_method ] ) ) {
		$h .= ' ' . esc_html( $p[ $r->pay_method ] );
	}
	if ( '' !== (string) $r->doc_no ) {
		$h .= ' №' . esc_html( $r->doc_no );
	}
	return $h;
}

function sa_profit_html( $profit ) {
	return '<span class="' . ( (float) $profit < 0 ? 'sa-neg' : '' ) . '">' . esc_html( sa_money( $profit ) ) . '</span>';
}

function sa_screen_list() {
	global $wpdb;
	sa_notice();
	echo '<p class="mm-act"><a class="mfd-btn" href="' . esc_url( sa_url( 'sell' ) ) . '">Нова продажба</a></p>';
	$ym = sa_get( 'm', wp_date( 'Y-m' ) );
	if ( ! preg_match( '/^\d{4}-\d{2}$/', $ym ) ) {
		$ym = wp_date( 'Y-m' );
	}
	$from = $ym . '-01';
	$to   = gmdate( 'Y-m-d', strtotime( $from . ' +1 month' ) );
	$rcf = sa_get( 'rc', '' );
	echo '<form method="get" class="mm-filter" action="' . esc_url( sa_url( 'list' ) ) . '"><label>Месец<input class="mfd-field" type="month" name="m" value="' . esc_attr( $ym ) . '"></label><label>Документ<select class="mfd-field" name="rc"><option value="">Всички</option>' . implode( '', array_map( function ( $k, $l ) use ( $rcf ) { return '<option value="' . esc_attr( $k ) . '"' . selected( $rcf, $k, false ) . '>' . esc_html( $l ) . '</option>'; }, array_keys( sa_receipt_types() ), sa_receipt_types() ) ) . '<option value="none"' . selected( $rcf, 'none', false ) . '>Неопределен</option></select></label><button class="mfd-btn" type="submit">Покажи</button></form>';
	$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . sa_table( 'sales' ) . ' WHERE sold_at >= %s AND sold_at < %s ORDER BY sold_at DESC, id DESC', $from, $to ) );
	if ( '' !== $rcf ) {
		$rows = array_values( array_filter( $rows, function ( $r ) use ( $rcf ) {
			return 'none' === $rcf ? '' === (string) $r->receipt : (string) $r->receipt === $rcf;
		} ) );
	}
	$rev  = 0.0;
	$cost = 0.0;
	$n    = 0;
	$by   = array( 'yes' => 0.0, 'no' => 0.0, '' => 0.0 );
	$gift = 0.0;
	foreach ( $rows as $r ) {
		if ( 'ok' === $r->status ) {
			if ( 'gift' === (string) $r->receipt ) {
				$gift += (float) $r->cost_total;
			} else {
				$by[ isset( $by[ (string) $r->receipt ] ) ? (string) $r->receipt : '' ] += (float) $r->revenue;
			}
			$rev  += (float) $r->revenue;
			$cost += (float) $r->cost_total;
			$n++;
		}
	}
	$profit = $rev - $cost;
	echo '<div class="sa-sum"><div>Продажби<b>' . (int) $n . '</b></div><div>Приход<b>' . esc_html( sa_money( $rev ) ) . '</b></div><div>Себестойност<b>' . esc_html( sa_money( $cost ) ) . '</b></div><div>Печалба<b>' . sa_profit_html( $profit ) . '</b></div><div>Марж<b>' . ( $rev > 0 ? esc_html( number_format( $profit / $rev * 100, 0 ) ) . ' %' : '–' ) . '</b></div></div>';
	echo '<p class="mm-hint">Приход по документ: със касов бон <b>' . esc_html( sa_money( $by['yes'] ) ) . '</b> · без касов бон <b>' . esc_html( sa_money( $by['no'] ) ) . '</b>' . ( $gift > 0 ? ' · подаръци (себестойност) <b>' . esc_html( sa_money( $gift ) ) . '</b>' : '' ) . ( $by[''] > 0 ? ' · неопределени (стари) <b>' . esc_html( sa_money( $by[''] ) ) . '</b>' : '' ) . '</p>';
	if ( ! $rows ) {
		echo '<div class="mfd-empty"><p>Няма продажби през този месец.</p></div>';
	} else {
		echo '<table class="mfd-table mm-table"><thead><tr><th>Дата</th><th>Продукт</th><th>Бранд</th><th class="num">Бр.</th><th class="num">Приход</th><th class="num">Себестойност</th><th class="num">Печалба</th><th>Канал</th><th>Документ</th><th></th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$void = 'ok' !== $r->status;
			echo '<tr' . ( $void ? ' class="sa-void"' : '' ) . '><td>' . esc_html( mysql2date( 'd.m.Y', $r->sold_at ) ) . '</td><td>' . esc_html( $r->product_name ) . ( $void ? ' <span class="mfd-badge">анулирана</span>' : '' ) . '</td><td>' . esc_html( $r->brand ) . '</td>';
			echo '<td class="num">' . esc_html( sa_qty_fmt( $r->qty ) ) . '</td><td class="num">' . esc_html( sa_money( $r->revenue ) ) . '</td><td class="num">' . esc_html( sa_money( $r->cost_total ) ) . '</td><td class="num">' . sa_profit_html( $r->profit ) . '</td><td>' . esc_html( $r->channel ) . '</td><td>' . sa_doc_html( $r ) . '</td>';
			echo '<td class="mm-act"><a href="' . esc_url( sa_url( 'sale', array( 'id' => (int) $r->id ) ) ) . '">Детайли</a></td></tr>';
		}
		echo '</tbody></table>';
	}
	echo '<details class="mfd-details"><summary>Настройки</summary>';
	sa_form_open( 'sa_settings' );
	echo '<label class="mm-check"><input type="checkbox" name="cost_expense" value="1"' . checked( sa_cost_as_expense(), true, false ) . '> Записвай и себестойността като РАЗХОД във Финанси при продажба</label>';
	echo '<p class="mm-hint">ВНИМАНИЕ: материалите вече са записани като разход при покупката (импорт, „Приемане“, „Движение“ с разход). Ако включите това, всяка стойност се брои ДВА пъти в разходите на Финанси и общата печалба там ще е занижена. Печалбата по продажба се вижда тук и без тази отметка. Включете я само ако не записвате покупките като разход.</p>';
	echo '<button class="mfd-btn" type="submit">Запази</button></form></details>';
	echo '<p class="mm-hint">Себестойност = вложените материали по средна цена от склада в момента на продажбата + труд. Всички суми са с ДДС (фирмата не е по ДДС).</p>';
}

function sa_screen_sell() {
	global $wpdb;
	sa_notice();
	if ( ! sa_ready() || ! function_exists( 'pr_table' ) ) {
		return;
	}
	$products = (array) $wpdb->get_results( 'SELECT id, name, brand, final_price FROM ' . pr_table( 'products' ) . ' ORDER BY name' );
	if ( ! $products ) {
		echo '<div class="mfd-empty"><p>Още няма готови продукти. Направете ги в „Продукция“.</p></div>';
		return;
	}
	$sel = (int) sa_get( 'product', 0 );
	$qty = sa_get( 'qty', '1' );
	if ( 'e_short' === sanitize_key( sa_get( 'sa_err' ) ) && $sel ) {
		$plan = sa_plan( $sel, (float) str_replace( ',', '.', $qty ) );
		echo '<div class="mfd-alert mfd-alert-err"><b>Липсват на склад:</b><ul>';
		foreach ( $plan['short'] as $s ) {
			echo '<li>' . esc_html( $s['label'] ) . ': нужни ' . esc_html( sa_qty_fmt( $s['need'] ) ) . ', налични ' . esc_html( sa_qty_fmt( $s['stock'] ) ) . '</li>';
		}
		echo '</ul>Заприходете ги или маркирайте „Продай и при липса“ (изписва се само наличното).</div>';
	}
	sa_form_open( 'sa_sell' );
	echo '<div class="mm-grid"><label class="mm-wide">Продукт<select class="mfd-field" name="product_id" required><option value="">— изберете —</option>';
	foreach ( $products as $p ) {
		$cost = '';
		if ( function_exists( 'pr_product_breakdown' ) ) {
			$bd   = pr_product_breakdown( $p->id );
			$cost = ' · себестойност ' . sa_money( function_exists( 'pr_ceil' ) ? pr_ceil( $bd[1] ) : $bd[1] );
		}
		echo '<option value="' . (int) $p->id . '"' . selected( $sel, (int) $p->id, false ) . '>' . esc_html( $p->name . ( '' !== (string) $p->brand ? ' [' . $p->brand . ']' : '' ) . ( null !== $p->final_price ? ' · цена ' . sa_money( $p->final_price ) : '' ) . $cost ) . '</option>';
	}
	echo '</select></label>';
	// Продукти с избираем модел (цвят и размер): избор на вариант, видим само за избрания продукт.
	if ( function_exists( 'pr_product_model_line' ) ) {
		foreach ( $products as $p ) {
			$ml = pr_product_model_line( $p->id );
			if ( ! $ml ) {
				continue;
			}
			echo '<label class="mm-wide sa-var" data-pid="' . (int) $p->id . '" style="display:none">Цвят / размер<select class="mfd-field" name="variant[' . (int) $p->id . ']" disabled><option value="">— избери —</option>';
			foreach ( pr_model_variants( (int) $ml->ref_id ) as $v ) {
				echo '<option value="' . (int) $v->id . '">' . esc_html( ( '' !== (string) $v->label ? $v->label : $v->sku ) . ' · налични ' . sa_qty_fmt( $v->stock_qty ) ) . '</option>';
			}
			echo '</select></label>';
		}
		echo '<script>(function(){var s=document.querySelector("select[name=product_id]");if(!s)return;function u(){var v=s.value;document.querySelectorAll(".sa-var").forEach(function(l){var on=l.getAttribute("data-pid")===v;l.style.display=on?"":"none";var x=l.querySelector("select");x.disabled=!on;x.required=on;});}s.addEventListener("change",u);u();})();</script>';
	}
	echo '<label>Количество<input class="mfd-field" name="qty" inputmode="decimal" value="' . esc_attr( $qty ) . '" required></label>';
	echo '<label>Цена за бройка (с ДДС)<input class="mfd-field" name="price" inputmode="decimal" placeholder="празно = крайна цена на продукта"></label>';
	echo '<label>Дата<input class="mfd-field" type="date" name="sold_at" value="' . esc_attr( wp_date( 'Y-m-d' ) ) . '"></label>';
	echo '<label>Канал / клиент<input class="mfd-field" name="channel" maxlength="60" placeholder="напр. Euforia магазин, фирма X"></label>';
	echo '<label>Документ<select class="mfd-field" name="receipt" required><option value="">— избери —</option>';
	foreach ( sa_receipt_types() as $k => $l ) {
		echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $l ) . '</option>';
	}
	echo '</select></label>';
	echo '<label>Начин на плащане (не за подарък)<select class="mfd-field" name="pay_method"><option value="">—</option>';
	foreach ( sa_pay_methods() as $k => $l ) {
		echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $l ) . '</option>';
	}
	echo '</select></label>';
	echo '<label>№ на бон / фактура (по желание)<input class="mfd-field" name="doc_no" maxlength="60"></label>';
	echo '<label class="mm-wide">Бележка<input class="mfd-field" name="note" maxlength="255"></label></div>';
	echo '<label class="mm-check"><input type="checkbox" name="allow_short" value="1"> Продай и при липса на склад (изписва се само наличното)</label><br>';
	echo '<button class="mfd-btn" type="submit">Запиши продажбата</button></form>';
	echo '<p class="mm-hint">Записът: изписва материалите на продукта от склада (включително от персонализациите и вложените продукти), добавя приход във Финанси и пази себестойността и печалбата към момента на продажбата.</p>';
}

/** Директна препродажба на материал (напр. опаковки от кашон): избор на вариант с продажна цена. */
function sa_screen_sellmat() {
	sa_notice();
	if ( ! sa_ready() || ! function_exists( 'pr_variant_info' ) || ! function_exists( 'mm_row_sell_price' ) ) {
		return;
	}
	$sel  = (int) sa_get( 'v', 0 );
	$qty  = sa_get( 'qty', '1' );
	$rows = array();
	foreach ( mm_get_variant_rows( array( 'kind' => 'stock' ), 5000 ) as $r ) {
		if ( null !== mm_row_sell_price( $r ) ) {
			$rows[] = $r;
		}
	}
	if ( ! $rows ) {
		echo '<div class="mfd-empty"><p>Още няма материали с продажна цена. Задай я във вариантите на материала („Продажна цена“) или при импорт (надценка %).</p></div>';
		return;
	}
	if ( 'e_short' === sanitize_key( sa_get( 'sa_err' ) ) && $sel ) {
		$plan = sa_plan_variant( $sel, (float) str_replace( ',', '.', $qty ) );
		echo '<div class="mfd-alert mfd-alert-err"><b>Липсва на склад:</b><ul>';
		foreach ( $plan['short'] as $sh ) {
			echo '<li>' . esc_html( $sh['label'] ) . ': нужни ' . esc_html( sa_qty_fmt( $sh['need'] ) ) . ', налични ' . esc_html( sa_qty_fmt( $sh['stock'] ) ) . '</li>';
		}
		echo '</ul></div>';
	}
	sa_form_open( 'sa_sellmat' );
	echo '<div class="mm-grid"><label class="mm-wide">Материал<select class="mfd-field" name="variant_id" required><option value="">— изберете —</option>';
	foreach ( $rows as $r ) {
		$sp = mm_row_sell_price( $r );
		echo '<option value="' . (int) $r->id . '" data-price="' . esc_attr( number_format( $sp, 2, '.', '' ) ) . '"' . selected( $sel, (int) $r->id, false ) . '>' . esc_html( $r->mname . ( '' !== (string) $r->label ? ' · ' . $r->label : '' ) . ' · ' . sa_money( $sp ) . ' · налични ' . sa_qty_fmt( $r->stock_qty ) ) . '</option>';
	}
	echo '</select></label>';
	echo '<label>Количество<input class="mfd-field" name="qty" inputmode="decimal" value="' . esc_attr( $qty ) . '" required></label>';
	echo '<label>Цена за бройка (с ДДС)<input class="mfd-field" name="price" inputmode="decimal" placeholder="празно = продажната цена на материала"></label>';
	echo '<label>Дата<input class="mfd-field" type="date" name="sold_at" value="' . esc_attr( wp_date( 'Y-m-d' ) ) . '"></label>';
	echo '<label>Канал / клиент<input class="mfd-field" name="channel" maxlength="60"></label>';
	echo '<label>Документ<select class="mfd-field" name="receipt" required><option value="">— избери —</option>';
	foreach ( sa_receipt_types() as $k => $l ) {
		echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $l ) . '</option>';
	}
	echo '</select></label>';
	echo '<label>Начин на плащане (не за подарък)<select class="mfd-field" name="pay_method"><option value="">—</option>';
	foreach ( sa_pay_methods() as $k => $l ) {
		echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $l ) . '</option>';
	}
	echo '</select></label>';
	echo '<label>№ на бон / фактура (по желание)<input class="mfd-field" name="doc_no" maxlength="60"></label>';
	echo '<label class="mm-wide">Бележка<input class="mfd-field" name="note" maxlength="255"></label></div>';
	echo '<label class="mm-check"><input type="checkbox" name="allow_short" value="1"> Продай и при липса на склад (изписва се само наличното)</label><br>';
	echo '<button class="mfd-btn" type="submit">Запиши продажбата</button></form>';
	echo '<p class="mm-hint">Изписва материала от склада, записва прихода във Финанси и печалбата (цена минус себестойност), както при продукт. Показват се само материали със зададена продажна цена.</p>';
}

function sa_screen_sale() {
	global $wpdb;
	sa_notice();
	$id = (int) sa_get( 'id', 0 );
	$s  = $id ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . sa_table( 'sales' ) . ' WHERE id=%d', $id ) ) : null;
	if ( ! $s ) {
		echo '<div class="mfd-empty"><p>Продажбата не е намерена.</p></div>';
		return;
	}
	echo '<p><a href="' . esc_url( sa_url( 'list' ) ) . '">← Продажби</a></p>';
	echo '<h2 class="mm-h2">ПР-' . (int) $s->id . ' · ' . esc_html( $s->product_name ) . ' × ' . esc_html( sa_qty_fmt( $s->qty ) ) . ( 'ok' !== $s->status ? ' <span class="mfd-badge">анулирана</span>' : '' ) . '</h2>';
	echo '<div class="sa-sum"><div>Дата<b>' . esc_html( mysql2date( 'd.m.Y', $s->sold_at ) ) . '</b></div><div>Приход<b>' . esc_html( sa_money( $s->revenue ) ) . '</b></div><div>Материали<b>' . esc_html( sa_money( $s->materials_cost ) ) . '</b></div><div>Труд<b>' . esc_html( sa_money( $s->labor_cost ) ) . '</b></div><div>Печалба<b>' . sa_profit_html( $s->profit ) . '</b></div></div>';
	$items = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . sa_table( 'sale_items' ) . ' WHERE sale_id=%d ORDER BY id', $id ) );
	echo '<table class="mfd-table mm-table"><thead><tr><th>Ред</th><th class="num">Нужно</th><th class="num">Изписано</th><th class="num">Цена/ед.</th><th class="num">Сума</th></tr></thead><tbody>';
	foreach ( $items as $it ) {
		$mat = 'mat' === $it->kind;
		echo '<tr><td>' . esc_html( $it->label ) . ( $mat ? '' : ' <span class="mfd-badge">труд</span>' ) . '</td><td class="num">' . ( $mat ? esc_html( sa_qty_fmt( $it->need ) ) : '–' ) . '</td><td class="num">' . ( $mat ? esc_html( sa_qty_fmt( $it->deducted ) ) : '–' ) . '</td><td class="num">' . ( $mat ? esc_html( number_format( (float) $it->unit_cost, 4, ',', ' ' ) ) : '–' ) . '</td><td class="num">' . esc_html( sa_money( $it->total_cost ) ) . '</td></tr>';
	}
	echo '</tbody></table>';
	echo '<p class="mm-hint">Документ: ' . sa_doc_html( $s ) . '</p>';
	if ( '' !== (string) $s->channel || '' !== (string) $s->note ) {
		echo '<p class="mm-hint">' . esc_html( trim( $s->channel . ' · ' . $s->note, ' ·' ) ) . '</p>';
	}
	if ( 'ok' === $s->status ) {
		sa_form_open( 'sa_void' );
		echo '<input type="hidden" name="sale_id" value="' . (int) $s->id . '"><label class="mm-check"><input type="checkbox" name="confirm" value="1" required> Потвърждавам анулирането</label><br><button class="mfd-btn mm-danger" type="submit">Анулирай продажбата</button> <span class="mm-hint">Връща изписаните материали на склад и записва сторно във Финанси.</span></form>';
	}
}
