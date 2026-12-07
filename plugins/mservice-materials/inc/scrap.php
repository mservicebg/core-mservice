<?php
/**
 * Бракуване: изписване на материали, използвани за мостри, тестове и настройка на машини.
 * Записва движение „Изход“ с източник scrap и причина; по избор – и разход във Финанси (по подразбиране не).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_post_mm_scrap', 'mm_handle_scrap' );

function mm_scrap_reasons() {
	return array(
		'Мостра'                 => 'Мостра',
		'Настройка на машина'    => 'Тест / настройка на машина',
		'Тестов продукт'         => 'Тестов продукт',
		'Повредено'              => 'Повредено',
		'Загубено'               => 'Загубено',
		'Друго'                  => 'Друго',
	);
}

function mm_screen_scrap() {
	global $wpdb;
	mm_notice();
	$err = get_transient( 'mm_scrap_err_' . get_current_user_id() );
	if ( $err && 'e_scrap' === mm_get( 'mm_err' ) ) {
		echo '<div class="mfd-alert mfd-alert-err" role="alert"><strong>Нищо не е записано.</strong> ' . esc_html( implode( ' · ', (array) $err ) ) . '</div>';
	}
	$all  = mm_get_variant_rows( array( 'kind' => 'stock' ), 2000 );
	$rows = array();
	foreach ( (array) $all as $r ) {
		if ( (float) $r->stock_qty > 0 ) {
			$rows[] = $r;
		}
	}
	echo '<p class="mm-hint">Избери колко от всеки материал отива за брак (мостри, тестове, настройка на машини). Количеството се изписва от склада по средна цена. Преди инвентаризация бракувай първо, за да е точна бройката.</p>';
	if ( ! $rows ) {
		echo '<div class="mfd-empty"><p>Няма материали с наличност.</p></div>';
	} else {
		mm_form_open( 'mm_scrap' );
		echo '<div class="mm-co"><div class="mm-grid"><label>Причина' . mm_select( 'reason', mm_scrap_reasons(), 'Мостра', '' ) . '</label><label>Бележка (по желание)<input class="mfd-field" name="note" maxlength="160" placeholder="напр. настройка на сублимационна преса"></label></div>';
		echo '<label class="mm-check"><input type="checkbox" name="expense" value="1"> <span>Запиши и като РАЗХОД във Финанси (категория „Бракуване“)<br><small>По подразбиране не: разходът за стоката вече е записан при заприхождаването. Включи само ако стоката никога не е минавала като разход.</small></span></label></div>';
		echo '<p><input class="mfd-field" type="search" id="mm-scrap-q" placeholder="Търси материал…" aria-label="Търси материал"></p>';
		echo '<table class="mfd-table mm-table mm-list" id="mm-scrap-tbl"><thead><tr><th class="mm-c-ph"></th><th>Материал</th><th class="num">В склада</th><th>Бракувай</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$name = $r->mname . ( '' !== $r->label ? ' · ' . $r->label : '' );
			echo '<tr data-q="' . esc_attr( mb_strtolower( $name . ' ' . $r->sku ) ) . '"><td class="mm-c-ph">' . mm_thumb( $r->photo_id ? $r->photo_id : $r->mphoto, $name ) . '</td>';
			echo '<td class="mm-c-name"><div class="mm-title">' . esc_html( $r->mname ) . ( '' !== $r->label ? ' <span class="mm-var">' . esc_html( $r->label ) . '</span>' : '' ) . '</div><div class="mm-meta"><span class="mfd-badge">' . esc_html( $r->sku ) . '</span></div></td>';
			echo '<td class="num"><strong>' . esc_html( mm_qty_fmt( $r->stock_qty ) ) . '</strong> <span class="mm-unit">' . esc_html( $r->base_unit ) . '</span></td>';
			echo '<td><input class="mfd-field mm-narrow" name="qty[' . (int) $r->id . ']" inputmode="decimal" aria-label="Бракувай ' . esc_attr( $name ) . '"></td></tr>';
		}
		echo '</tbody></table><button class="mfd-btn" type="submit">Бракувай</button></form>';
		echo '<script>(function(){var q=document.getElementById("mm-scrap-q"),t=document.getElementById("mm-scrap-tbl");if(!q||!t)return;q.addEventListener("input",function(){var v=q.value.toLowerCase().trim(),r=t.tBodies[0].rows,i;for(i=0;i<r.length;i++){r[i].style.display=(!v||(r[i].getAttribute("data-q")||"").indexOf(v)>-1)?"":"none";}});})();</script>';
	}
	// Отчет за месеца по причини
	$mv  = mm_table( 'movements' );
	$from = wp_date( 'Y-m-01 00:00:00' );
	$rep = (array) $wpdb->get_results( $wpdb->prepare( "SELECT doc_ref, COUNT(*) AS n, SUM(ABS(qty)*unit_cost) AS val FROM $mv WHERE source='scrap' AND created_at>=%s GROUP BY doc_ref ORDER BY val DESC", $from ) );
	if ( $rep ) {
		echo '<h2 class="mm-h2">Бракувано този месец</h2><table class="mfd-table"><thead><tr><th>Причина</th><th class="num">Движения</th><th class="num">Стойност</th></tr></thead><tbody>';
		$tot = 0.0;
		foreach ( $rep as $x ) {
			$tot += (float) $x->val;
			echo '<tr><td>' . esc_html( preg_replace( '/^Бракуване:\s*/u', '', (string) $x->doc_ref ) ) . '</td><td class="num">' . (int) $x->n . '</td><td class="num">' . esc_html( mm_money( (float) $x->val ) ) . '</td></tr>';
		}
		echo '<tr><th>Общо</th><th></th><th class="num">' . esc_html( mm_money( $tot ) ) . '</th></tr></tbody></table>';
	}
}

function mm_handle_scrap() {
	mm_guard( 'mm_scrap', 'manage_options', 'scrap' );
	$reasons = mm_scrap_reasons();
	$reason  = mm_post_text( 'reason' );
	if ( ! isset( $reasons[ $reason ] ) ) {
		$reason = 'Друго';
	}
	$note  = mm_post_text( 'note' );
	$want  = array();
	$bad   = array();
	foreach ( (array) mm_post( 'qty', array() ) as $vid => $val ) {
		$q = mm_parse_decimal( is_scalar( $val ) ? (string) $val : '' );
		if ( null === $q && '' !== trim( is_scalar( $val ) ? (string) $val : '' ) ) {
			$bad[] = 'Невалидно количество (ред ' . (int) $vid . ').';
			continue;
		}
		if ( null === $q || $q <= 0 ) {
			continue;
		}
		$vr = mm_get_variant_rows( array( 'id' => (int) $vid, 'kind' => 'stock' ), 1 );
		if ( ! $vr ) {
			continue;
		}
		$name = $vr[0]->mname . ( '' !== $vr[0]->label ? ' · ' . $vr[0]->label : '' );
		if ( $q > (float) $vr[0]->stock_qty + 0.00005 ) {
			$bad[] = $name . ': искаш ' . mm_qty_fmt( $q ) . ', има само ' . mm_qty_fmt( $vr[0]->stock_qty ) . '.';
			continue;
		}
		$want[] = array( (int) $vid, $q, mm_variant_unit_cost( $vr[0] ) );
	}
	if ( $bad ) { // всичко или нищо: няма частично записване
		set_transient( 'mm_scrap_err_' . get_current_user_id(), $bad, 300 );
		mm_back( 'scrap', 'e_scrap' );
	}
	if ( ! $want ) {
		mm_back( 'scrap', 'e_none' );
	}
	$expense = '1' === (string) mm_post( 'expense', '0' );
	if ( $expense && ! function_exists( 'mf_record_entry' ) ) {
		mm_back( 'scrap', 'e_mv_fin' );
	}
	$total = 0.0;
	$first = 0;
	$done  = 0;
	$errs  = array();
	foreach ( $want as $w ) {
		$r = mm_record_movement( $w[0], 'out', $w[1], $w[2], array( 'source' => 'scrap', 'doc_ref' => 'Бракуване: ' . $reason, 'note' => $note ) );
		if ( is_wp_error( $r ) ) {
			$errs[] = $r->get_error_message();
			continue;
		}
		$done++;
		$first  = $first ? $first : (int) $r;
		$total += $w[1] * $w[2];
	}
	if ( $errs ) {
		set_transient( 'mm_scrap_err_' . get_current_user_id(), array_merge( array( 'Записани: ' . $done . ' от ' . count( $want ) . '.' ), $errs ), 300 );
		mm_back( 'scrap', 'e_scrap' );
	}
	if ( $expense && $total > 0 ) {
		mf_record_entry(
			array(
				'type'       => 'expense',
				'amount'     => round( $total, 2 ),
				'date'       => wp_date( 'Y-m-d' ),
				'category'   => 'Бракуване',
				'party'      => '',
				'source'     => 'scrap',
				'source_ref' => 'scrap-' . $first,
				'note'       => 'Бракуване: ' . $reason . ( '' !== $note ? ' – ' . $note : '' ),
			)
		);
		mm_back( 'scrap', 'scrapped_exp' );
	}
	mm_back( 'scrap', 'scrapped' );
}
