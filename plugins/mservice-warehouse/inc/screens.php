<?php
/**
 * Екрани на склада.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function wh_get( $key, $default = '' ) {
	return isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : $default;
}

function wh_notice() {
	$msgs = wh_messages();
	foreach ( array( 'wh_ok' => 'ok', 'wh_err' => 'err' ) as $key => $kind ) {
		$code = sanitize_key( wh_get( $key ) );
		if ( 'bulk' === $code && 'ok' === $kind ) {
			$n = (int) wh_get( 'wh_n', 0 );
			$k = (int) wh_get( 'wh_s', 0 );
			echo '<div class="mfd-alert mm-ok" role="status">Добавени: ' . $n . ( $k ? '. Пропуснати (вече съществуват): ' . $k : '' ) . '.</div>';
		} elseif ( $code && isset( $msgs[ $code ] ) ) {
			echo '<div class="mfd-alert ' . ( 'err' === $kind ? 'mfd-alert-err' : 'mm-ok' ) . '" role="status">' . esc_html( $msgs[ $code ] ) . '</div>';
		}
	}
}

function wh_form_open( $action, $multipart = false ) {
	echo '<form method="post" class="mm-form" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $multipart ? ' enctype="multipart/form-data"' : '' ) . '>';
	echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
	wp_nonce_field( $action );
}

function wh_loc_options( $all, array $exclude = array() ) {
	$opts = array();
	foreach ( $all as $r ) {
		if ( ! in_array( (int) $r->id, $exclude, true ) ) {
			$opts[ (int) $r->id ] = wh_path_text( $r->id, $all );
		}
	}
	asort( $opts );
	return $opts;
}

function wh_select( $name, array $options, $selected, $empty = '' ) {
	$h = '<select class="mfd-field" name="' . esc_attr( $name ) . '">';
	if ( '' !== $empty ) {
		$h .= '<option value="0">' . esc_html( $empty ) . '</option>';
	}
	foreach ( $options as $v => $l ) {
		$h .= '<option value="' . esc_attr( $v ) . '"' . selected( (string) $selected, (string) $v, false ) . '>' . esc_html( $l ) . '</option>';
	}
	return $h . '</select>';
}

function wh_label_button( $r, $all ) {
	if ( ! function_exists( 'ml_button' ) ) {
		return '';
	}
	$kinds = wh_kinds();
	return ml_button(
		array(
			'title' => $r->name,
			'sub'   => isset( $kinds[ $r->kind ] ) ? $kinds[ $r->kind ] : '',
			'text'  => wh_parent_path_text( $r->id, $all ),
			'code'  => wh_scan_url( $r->id ),
		)
	);
}

function wh_screen_browse() {
	global $wpdb;
	wh_notice();
	$all = wh_locations_all();
	$cur = (int) wh_get( 'wh', 0 );
	if ( $cur && ! isset( $all[ $cur ] ) ) {
		$cur = 0;
	}

	echo '<form method="get" class="mm-filter" action="' . esc_url( wh_url( 'search' ) ) . '"><input class="mfd-field" type="search" name="q" placeholder="Какво търсите? (име, SKU, описание)"><button class="mfd-btn" type="submit">Къде е…</button></form>';

	echo '<p class="wh-crumbs"><a href="' . esc_url( wh_url( 'browse' ) ) . '">Склад</a>';
	foreach ( wh_path( $cur, $all ) as $p ) {
		echo ' › <a href="' . esc_url( wh_url( 'browse', array( 'wh' => (int) $p->id ) ) ) . '">' . esc_html( $p->name ) . '</a>';
	}
	echo '</p>';

	if ( $cur ) {
		$r     = $all[ $cur ];
		$kinds = wh_kinds();
		echo '<div class="wh-head">' . wh_thumb( $r->photo_id, $r->name ) . '<div><h2 class="mm-h2">' . esc_html( $r->name ) . ' <span class="mfd-badge">' . esc_html( isset( $kinds[ $r->kind ] ) ? $kinds[ $r->kind ] : '' ) . '</span> <span class="mfd-badge">' . esc_html( wh_loc_code( $r->id ) ) . '</span></h2>';
		if ( '' !== trim( (string) $r->note ) ) {
			echo '<p>' . nl2br( esc_html( $r->note ) ) . '</p>';
		}
		echo '<p class="mm-act"><a href="' . esc_url( wh_url( 'edit', array( 'wh' => $cur ) ) ) . '">Редакция</a> ' . wh_label_button( $r, $all ) . '</p></div></div>';
	}

	// Под-локации с броячи.
	$counts = array();
	foreach ( (array) $wpdb->get_results( 'SELECT location_id, COUNT(*) AS n FROM ' . wh_table( 'items' ) . ' GROUP BY location_id' ) as $c ) {
		$counts[ (int) $c->location_id ] = (int) $c->n;
	}
	$kids = array();
	foreach ( $all as $r2 ) {
		if ( (int) $r2->parent_id === $cur && (int) $r2->active ) {
			$kids[] = $r2;
		}
	}
	echo '<h2 class="mm-h2">' . ( $cur ? 'Под-локации' : 'Локации' ) . '</h2>';
	if ( $kids ) {
		$kinds = wh_kinds();
		if ( function_exists( 'ml_batch_button' ) ) {
			echo '<p class="mm-act">' . ml_batch_button( 'wh' ) . '</p>';
		}
		echo '<table class="mfd-table mm-table"><thead><tr><th>' . ( function_exists( 'ml_pick_all' ) ? ml_pick_all( 'wh' ) : '' ) . '</th><th>Име</th><th>Вид</th><th class="num">Под-локации</th><th class="num">Съдържание</th></tr></thead><tbody>';
		foreach ( $kids as $k ) {
			$sub  = count( wh_descendants( $k->id, $all ) );
			$pick = function_exists( 'ml_pick' ) ? ml_pick( array( 'title' => $k->name, 'sub' => isset( $kinds[ $k->kind ] ) ? $kinds[ $k->kind ] : '', 'text' => wh_parent_path_text( $k->id, $all ), 'code' => wh_scan_url( $k->id ) ), 'wh' ) : '';
			echo '<tr><td>' . $pick . ' ' . wh_thumb( $k->photo_id, $k->name ) . '</td><td><a href="' . esc_url( wh_url( 'browse', array( 'wh' => (int) $k->id ) ) ) . '">' . esc_html( $k->name ) . '</a></td><td>' . esc_html( isset( $kinds[ $k->kind ] ) ? $kinds[ $k->kind ] : '' ) . '</td><td class="num">' . (int) $sub . '</td><td class="num">' . (int) ( isset( $counts[ (int) $k->id ] ) ? $counts[ (int) $k->id ] : 0 ) . '</td></tr>';
		}
		echo '</tbody></table>';
	} else {
		echo '<div class="mfd-empty"><p>' . ( $cur ? 'Няма под-локации.' : 'Още няма локации. Започнете с помещение, например „Гараж“ или „Склад“.' ) . '</p></div>';
	}

	echo '<details class="mfd-details"' . ( $kids || $cur ? '' : ' open' ) . '><summary>Нова локация' . ( $cur ? ' в „' . esc_html( $all[ $cur ]->name ) . '“' : '' ) . '</summary>';
	wh_form_open( 'wh_save_location', true );
	echo '<input type="hidden" name="parent_id" value="' . (int) $cur . '"><div class="mm-grid">';
	echo '<label>Име<input class="mfd-field" name="name" required maxlength="190" placeholder="напр. Стелаж 1"></label>';
	echo '<label>Вид' . wh_select( 'kind', wh_kinds(), $cur ? 'shelf' : 'place' ) . '</label>';
	echo '<label class="mm-wide">Описание<input class="mfd-field" name="note" maxlength="500"></label>';
	echo '<label>Снимка (от телефона)<input class="mfd-field" type="file" name="photo" accept="image/*"></label></div>';
	echo '<button class="mfd-btn" type="submit">Добави</button></form></details>';

	echo '<details class="mfd-details"><summary>Добави няколко наведнъж (А1, А2, А3…)</summary>';
	wh_form_open( 'wh_bulk_locations' );
	echo '<input type="hidden" name="parent_id" value="' . (int) $cur . '"><div class="mm-grid">';
	echo '<label>Префикс<input class="mfd-field" name="prefix" required maxlength="40" value="' . esc_attr( $cur ? $all[ $cur ]->name : '' ) . '" placeholder="напр. А"></label>';
	echo '<label>Започни от номер<input class="mfd-field" name="start" value="1" inputmode="numeric"></label>';
	echo '<label>Колко<input class="mfd-field" name="count" value="10" inputmode="numeric"></label>';
	echo '<label>Вид' . wh_select( 'kind', wh_kinds(), 'box' ) . '</label></div>';
	echo '<button class="mfd-btn" type="submit">Създай</button></form>';
	echo '<p class="mm-hint">Пример: префикс „А“, от 1, колко 10 → А1 … А10 в ' . ( $cur ? '„' . esc_html( $all[ $cur ]->name ) . '“' : 'най-горното ниво' ) . '. Имена, които вече съществуват на това място, се пропускат.</p></details>';

	if ( ! $cur ) {
		return;
	}

	// Съдържание.
	echo '<h2 class="mm-h2">Какво има тук</h2>';
	$items = wh_items_in( $cur );
	if ( $items ) {
		$opts = wh_loc_options( $all, array( $cur ) );
		echo '<table class="mfd-table mm-table"><thead><tr><th></th><th>Какво</th><th class="num">Количество</th><th>Бележка</th><th></th></tr></thead><tbody>';
		foreach ( $items as $it ) {
			$linked = (int) $it->variant_id && null !== $it->m_name;
			$name   = $linked ? $it->m_name . ( '' !== (string) $it->v_label ? ' · ' . $it->v_label : '' ) : $it->name;
			echo '<tr><td>' . wh_thumb( $it->photo_id, $name ) . '</td><td>' . esc_html( $name ) . ( $linked ? ' <span class="mfd-badge">' . esc_html( $it->v_sku ) . '</span>' : '' ) . '</td>';
			echo '<td class="num">' . ( null !== $it->qty ? esc_html( rtrim( rtrim( number_format( (float) $it->qty, 4, ',', ' ' ), '0' ), ',' ) . ' ' . $it->unit ) : '–' ) . '</td><td>' . esc_html( (string) $it->note ) . '</td><td class="mm-act">';
			if ( $opts ) {
				wh_form_open( 'wh_move_item' );
				echo '<input type="hidden" name="id" value="' . (int) $it->id . '">' . wh_select( 'location_id', $opts, 0, 'Премести в…' ) . ' <button class="mfd-btn mm-alt" type="submit">Премести</button></form>';
			}
			wh_form_open( 'wh_delete_item' );
			echo '<input type="hidden" name="id" value="' . (int) $it->id . '"><button class="mfd-btn mm-danger" type="submit" onclick="return confirm(\'Да се махне ли от тази локация?\')">Махни</button></form></td></tr>';
		}
		echo '</tbody></table>';
	} else {
		echo '<div class="mfd-empty"><p>Празно. Добавете какво има в тази локация.</p></div>';
	}

	echo '<details class="mfd-details" id="wh-add"' . ( wh_get( 'add' ) ? ' open' : '' ) . '><summary>Добави съдържание</summary>';
	wh_form_open( 'wh_save_item', true );
	echo '<input type="hidden" name="location_id" value="' . (int) $cur . '"><div class="mm-grid">';
	echo '<label>Име (свободен текст)<input class="mfd-field" name="name" maxlength="190" placeholder="напр. Коледна украса"></label>';
	if ( wh_has_materials() ) {
		echo '<label>…или материал по SKU<input class="mfd-field" name="sku" list="wh-skus" maxlength="60" placeholder="SKU от Материали"></label><datalist id="wh-skus">';
		if ( function_exists( 'mm_get_variant_rows' ) ) {
			foreach ( mm_get_variant_rows( array( 'kind' => 'stock' ), 2000 ) as $v ) {
				echo '<option value="' . esc_attr( $v->sku ) . '">' . esc_html( $v->mname . ( '' !== (string) $v->label ? ' · ' . $v->label : '' ) ) . '</option>';
			}
		}
		echo '</datalist>';
	}
	echo '<label>Количество (по желание)<input class="mfd-field" name="qty" inputmode="decimal"></label>';
	echo '<label>Мярка<input class="mfd-field" name="unit" maxlength="20" placeholder="бр, кутии…"></label>';
	echo '<label class="mm-wide">Бележка<input class="mfd-field" name="note" maxlength="500"></label>';
	echo '<label>Снимка (от телефона)<input class="mfd-field" type="file" name="photo" accept="image/*"></label></div>';
	echo '<button class="mfd-btn" type="submit">Добави</button></form>';
	echo '<p class="mm-hint">Количеството тук е ориентировъчно (колко има в тази локация). Общото количество и движенията на материалите са в модул „Материали“.</p></details>';
}

function wh_screen_search() {
	global $wpdb;
	wh_notice();
	$q = trim( wh_get( 'q' ) );
	echo '<form method="get" class="mm-filter" action="' . esc_url( wh_url( 'search' ) ) . '"><input class="mfd-field" type="search" name="q" value="' . esc_attr( $q ) . '" placeholder="Какво търсите?" autofocus><button class="mfd-btn" type="submit">Търси</button></form>';
	if ( '' === $q ) {
		echo '<p class="mm-hint">Търсете по име, описание, SKU или код на локация (WH000012).</p>';
		return;
	}
	$all = wh_locations_all();
	if ( preg_match( '/^WH0*(\d+)$/i', $q, $m ) && isset( $all[ (int) $m[1] ] ) ) {
		echo '<p>Локация: <a href="' . esc_url( wh_url( 'browse', array( 'wh' => (int) $m[1] ) ) ) . '">' . esc_html( wh_path_text( (int) $m[1], $all ) ) . '</a></p>';
		return;
	}
	$like = '%' . $wpdb->esc_like( $q ) . '%';
	$lt   = wh_table( 'locations' );
	$locs = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id FROM $lt WHERE name LIKE %s OR note LIKE %s LIMIT 100", $like, $like ) );
	echo '<h2 class="mm-h2">Локации</h2>';
	if ( $locs ) {
		echo '<ul class="wh-list">';
		foreach ( $locs as $l ) {
			echo '<li><a href="' . esc_url( wh_url( 'browse', array( 'wh' => (int) $l->id ) ) ) . '">' . esc_html( wh_path_text( $l->id, $all ) ) . '</a></li>';
		}
		echo '</ul>';
	} else {
		echo '<p class="mm-hint">Няма съвпадение сред локациите.</p>';
	}
	$it = wh_table( 'items' );
	if ( wh_has_materials() ) {
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT i.id, i.location_id, i.name, i.qty, i.unit, v.sku AS v_sku, v.label AS v_label, m.name AS m_name FROM $it i LEFT JOIN " . mm_table( 'variants' ) . ' v ON v.id=i.variant_id LEFT JOIN ' . mm_table( 'materials' ) . ' m ON m.id=v.material_id WHERE i.name LIKE %s OR i.note LIKE %s OR m.name LIKE %s OR v.sku LIKE %s OR v.supplier_code LIKE %s OR v.label LIKE %s ORDER BY i.id DESC LIMIT 100', $like, $like, $like, $like, $like, $like ) );
	} else {
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT i.id, i.location_id, i.name, i.qty, i.unit FROM $it i WHERE i.name LIKE %s OR i.note LIKE %s ORDER BY i.id DESC LIMIT 100", $like, $like ) );
	}
	echo '<h2 class="mm-h2">Съдържание</h2>';
	if ( ! $rows ) {
		echo '<p class="mm-hint">Няма съвпадение в съдържанието.</p>';
		return;
	}
	echo '<table class="mfd-table mm-table"><thead><tr><th>Какво</th><th>Къде</th><th class="num">Количество</th></tr></thead><tbody>';
	foreach ( $rows as $r ) {
		$name = isset( $r->m_name ) && null !== $r->m_name ? $r->m_name . ( '' !== (string) $r->v_label ? ' · ' . $r->v_label : '' ) : $r->name;
		echo '<tr><td>' . esc_html( $name ) . '</td><td><a href="' . esc_url( wh_url( 'browse', array( 'wh' => (int) $r->location_id ) ) ) . '">' . esc_html( wh_path_text( $r->location_id, $all ) ) . '</a></td><td class="num">' . ( null !== $r->qty ? esc_html( rtrim( rtrim( number_format( (float) $r->qty, 4, ',', ' ' ), '0' ), ',' ) . ' ' . $r->unit ) : '–' ) . '</td></tr>';
	}
	echo '</tbody></table>';
}

function wh_screen_edit() {
	wh_notice();
	$all = wh_locations_all();
	$id  = (int) wh_get( 'wh', 0 );
	if ( ! $id || ! isset( $all[ $id ] ) ) {
		echo '<div class="mfd-empty"><p>Изберете локация от списъка.</p></div>';
		return;
	}
	$r = $all[ $id ];
	echo '<p><a href="' . esc_url( wh_url( 'browse', array( 'wh' => $id ) ) ) . '">← Към локацията</a></p>';
	wh_form_open( 'wh_save_location', true );
	echo '<input type="hidden" name="id" value="' . $id . '"><div class="mm-grid">';
	echo '<label>Име<input class="mfd-field" name="name" required maxlength="190" value="' . esc_attr( $r->name ) . '"></label>';
	echo '<label>Вид' . wh_select( 'kind', wh_kinds(), $r->kind ) . '</label>';
	echo '<label>Намира се в' . wh_select( 'parent_id', wh_loc_options( $all, array_merge( array( $id ), wh_descendants( $id, $all ) ) ), (int) $r->parent_id, '(най-горно ниво)' ) . '</label>';
	echo '<label>Състояние' . wh_select( 'active', array( '1' => 'Активна', '0' => 'Скрита' ), (string) (int) $r->active ) . '</label>';
	echo '<label class="mm-wide">Описание<input class="mfd-field" name="note" maxlength="500" value="' . esc_attr( (string) $r->note ) . '"></label>';
	echo '<label>Нова снимка<input class="mfd-field" type="file" name="photo" accept="image/*"></label><div>' . wh_thumb( $r->photo_id, $r->name ) . '</div></div>';
	echo '<button class="mfd-btn" type="submit">Запази</button></form>';
	echo '<h2 class="mm-h2">Изтриване</h2>';
	wh_form_open( 'wh_delete_location' );
	echo '<input type="hidden" name="id" value="' . $id . '"><label class="mm-check"><input type="checkbox" name="confirm" value="1"> Потвърждавам изтриването</label> <button class="mfd-btn mm-danger" type="submit">Изтрий локацията</button></form>';
	echo '<p class="mm-hint">Може само ако няма под-локации и съдържание.</p>';
}


/** Какво се отваря при сканиране на QR кода на локация: Виж / Добави / Камера. */
function wh_screen_scan() {
	global $wpdb;
	wh_notice();
	$all = wh_locations_all();
	$id  = (int) wh_get( 'wh', 0 );
	if ( ! $id || ! isset( $all[ $id ] ) ) {
		echo '<div class="mfd-empty"><p>Локацията не е намерена. <a href="' . esc_url( wh_url( 'browse' ) ) . '">Към склада</a></p></div>';
		return;
	}
	$r     = $all[ $id ];
	$kinds = wh_kinds();
	$n     = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . wh_table( 'items' ) . ' WHERE location_id=%d', $id ) );
	$sub   = 0;
	foreach ( $all as $c ) {
		if ( (int) $c->parent_id === $id && (int) $c->active ) {
			$sub++;
		}
	}
	$parents = wh_parent_path_text( $id, $all );
	echo '<div class="wh-scan"><h2 class="mm-h2">' . esc_html( $r->name ) . ' <span class="mfd-badge">' . esc_html( isset( $kinds[ $r->kind ] ) ? $kinds[ $r->kind ] : '' ) . '</span></h2>';
	if ( '' !== $parents ) {
		echo '<p class="mm-hint">' . esc_html( $parents ) . '</p>';
	}
	echo '<p class="mm-hint">Тук: ' . (int) $n . ' ' . ( 1 === $n ? 'запис' : 'записа' ) . ( $sub ? ', ' . (int) $sub . ' под-локации' : '' ) . '.</p>';
	echo '<div class="wh-actions">';
	echo '<a class="mfd-btn wh-big" href="' . esc_url( wh_url( 'browse', array( 'wh' => $id ) ) ) . '">Виж<small>какво има тук</small></a>';
	echo '<a class="mfd-btn wh-big" href="' . esc_url( wh_url( 'browse', array( 'wh' => $id, 'add' => 1 ) ) . '#wh-add' ) . '">Добави<small>ново съдържание</small></a>';
	echo '<a class="mfd-btn wh-big" href="' . esc_url( wh_url( 'fill', array( 'wh' => $id ) ) ) . '">Напълни<small>сканирай материали</small></a>';
	echo '<form method="post" class="wh-cam" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wh_quick_photo">';
	wp_nonce_field( 'wh_quick_photo' );
	echo '<input type="hidden" name="location_id" value="' . $id . '">';
	echo '<label class="mfd-btn wh-big">Камера<small>снимай и запази тук</small><input type="file" name="photo" accept="image/*" capture="environment" class="wh-camfile" hidden></label>';
	echo '<label class="wh-camname">Име на снимката (по желание)<input class="mfd-field" name="name" maxlength="190" placeholder="напр. Кабели"></label></form>';
	echo '</div></div>';
}


/** „Прати в склад“: избираш материал + локация + количество; виждаш колко е разположено от наличността. */
function wh_screen_place() {
	wh_notice();
	if ( ! wh_has_materials() ) {
		echo '<div class="mfd-empty"><p>Нужен е плъгинът Материали.</p></div>';
		return;
	}
	$all  = wh_locations_all();
	$rows = mm_get_variant_rows( array( 'kind' => 'stock' ), 2000 );
	if ( ! $all || ! $rows ) {
		echo '<div class="mfd-empty"><p>' . ( $all ? 'Няма материали на склад.' : 'Първо създай локации в Склад.' ) . '</p></div>';
		return;
	}
	$sel  = (int) wh_get( 'mm_variant', 0 );
	$loc  = (int) wh_get( 'loc', 0 );
	$opts = array();
	foreach ( $rows as $r ) {
		$opts[ (int) $r->id ] = $r->sku . ' · ' . $r->mname . ( '' !== $r->label ? ' · ' . $r->label : '' );
	}
	wh_form_open( 'wh_place' );
	echo '<div class="mm-grid">';
	echo '<label class="mm-wide">Материал' . wh_select( 'variant_id', $opts, $sel ) . '</label>';
	echo '<label class="mm-wide">Къде го слагаш' . wh_select( 'location_id', wh_loc_options( $all ), $loc ) . '</label>';
	echo '<label>Количество<input class="mfd-field" name="qty" inputmode="decimal" required></label>';
	echo '</div><button class="mfd-btn" type="submit">Прати в склад</button></form>';
	echo '<p class="mm-hint">Тук се записва само къде стои материалът. Общата наличност се променя в Материали → Движение.</p>';
	if ( ! $sel ) {
		return;
	}
	$map    = wh_places_map( array( $sel ) );
	$places = isset( $map[ $sel ] ) ? $map[ $sel ] : array();
	$total  = 0.0;
	foreach ( $rows as $r ) {
		if ( (int) $r->id === $sel ) {
			$total = (float) $r->stock_qty;
			$unit  = $r->base_unit;
		}
	}
	$placed = 0.0;
	echo '<h2 class="mm-h2">Къде е сега</h2>';
	if ( ! $places ) {
		echo '<p class="mm-hint">Още не е разположен никъде.</p>';
	} else {
		echo '<ul class="wh-list">';
		foreach ( $places as $pl ) {
			$placed += (float) $pl[1];
			echo '<li><a href="' . esc_url( wh_url( 'browse', array( 'wh' => $pl[0] ) ) ) . '">' . esc_html( wh_path_text( $pl[0], $all ) ) . '</a> — ' . esc_html( null === $pl[1] ? '?' : mm_qty_fmt( $pl[1] ) . ' ' . $pl[2] ) . '</li>';
		}
		echo '</ul>';
	}
	$diff = $total - $placed;
	echo '<p class="mm-hint">Наличност: ' . esc_html( mm_qty_fmt( $total ) ) . ' · разположено: ' . esc_html( mm_qty_fmt( $placed ) ) . ( abs( $diff ) > 0.00001 ? ' · <strong>' . ( $diff > 0 ? 'неразположени: ' : 'повече от наличността с: ' ) . esc_html( mm_qty_fmt( abs( $diff ) ) ) . '</strong>' : ' · всичко е разположено' ) . '</p>';
}

/** Кратък текст „къде е“ за списъка в Материали (за всички варианти с една заявка). */
function wh_places_text_map( array $variant_ids ) {
	$map = wh_places_map( $variant_ids );
	if ( ! $map ) {
		return array();
	}
	$all = wh_locations_all();
	$out = array();
	foreach ( $map as $vid => $pls ) {
		$parts = array();
		foreach ( $pls as $pl ) {
			$parts[] = ( isset( $all[ $pl[0] ] ) ? wh_path_text( $pl[0], $all ) : '?' ) . ( null === $pl[1] ? '' : ' (' . mm_qty_fmt( $pl[1] ) . ')' );
		}
		$out[ $vid ] = $parts;
	}
	return $out;
}


/** Данни за скенера: код -> материал + наличност + колко е разположено (общо и в избраната кутия). */
function wh_fill_catalog( $loc ) {
	if ( ! wh_has_materials() || ! function_exists( 'mm_scan_catalog' ) ) {
		return array();
	}
	$cat = mm_scan_catalog();
	$ids = array();
	foreach ( $cat as $it ) {
		$ids[ (int) $it['id'] ] = true;
	}
	$map = wh_places_map( array_keys( $ids ) );
	foreach ( $cat as $k => $it ) {
		$placed = 0.0;
		$here   = 0.0;
		foreach ( isset( $map[ $it['id'] ] ) ? $map[ $it['id'] ] : array() as $pl ) {
			$placed += (float) $pl[1];
			if ( (int) $pl[0] === (int) $loc ) {
				$here += (float) $pl[1];
			}
		}
		$cat[ $k ]['placed'] = $placed;
		$cat[ $k ]['here']   = $here;
	}
	return $cat;
}

/** „Напълни кутия“: избираш кутия, сканираш материал, виждаш наличността и потвърждаваш колко да се сложат в кутията. */
function wh_screen_fill() {
	wh_notice();
	if ( ! wh_has_materials() || ! function_exists( 'mm_scan_catalog' ) ) {
		echo '<div class="mfd-empty"><p>Нужен е плъгинът Материали.</p></div>';
		return;
	}
	$all = wh_locations_all();
	if ( ! $all ) {
		echo '<div class="mfd-empty"><p>Първо създай локации в Склад.</p></div>';
		return;
	}
	$loc = (int) wh_get( 'wh', 0 );
	echo '<form method="get" class="mm-form" action="' . esc_url( wh_url( 'fill' ) ) . '"><label class="mm-wide">Коя кутия пълниш' . wh_select( 'wh', wh_loc_options( $all ), $loc, '— избери —' ) . '</label><button class="mfd-btn mm-alt" type="submit">Избери</button></form>';
	if ( ! $loc || ! isset( $all[ $loc ] ) ) {
		echo '<p class="mm-hint">Избери кутията (или сканирай QR кода на кутията с камерата и натисни „Напълни“).</p>';
		return;
	}
	$cat = wh_fill_catalog( $loc );
	if ( ! $cat ) {
		echo '<div class="mfd-empty"><p>Няма материали на склад.</p></div>';
		return;
	}
	echo '<h2 class="mm-h2">' . esc_html( wh_path_text( $loc, $all ) ) . '</h2>';
	echo '<p class="mm-hint">Сканирай етикета на материала. Ще видиш колко бройки има в системата и колко от тях още не са разположени; въведи колко да се сложат в тази кутия и натисни Enter (Esc = пропусни). Накрая натисни „Запиши в кутията“.</p>';
	echo '<div class="mm-co"><label>Скенер / код<input class="mfd-field" id="wh-fl-code" autocomplete="off" autofocus placeholder="Сканирай или напиши код и Enter"></label>';
	echo '<div id="wh-fl-cur" class="mm-hint" aria-live="polite"></div>';
	echo '<label id="wh-fl-qwrap" style="display:none">Колко бройки да се сложат в кутията<input class="mfd-field mm-narrow" id="wh-fl-qty" inputmode="decimal"></label><div id="wh-fl-msg" class="mm-err-txt" role="status"></div></div>';
	echo '<table class="mfd-table mm-table mm-list" id="wh-fl-tbl"><thead><tr><th>Материал</th><th class="num">Ще влязат в кутията</th><th></th></tr></thead><tbody></tbody></table>';
	wh_form_open( 'wh_fill' );
	echo '<input type="hidden" name="location_id" value="' . (int) $loc . '"><div id="wh-fl-fields"></div><button class="mfd-btn" type="submit" id="wh-fl-done">Запиши в кутията</button></form>';
	echo '<p class="mm-hint">Записва се само къде стои материалът; общата наличност се променя в Материали → Движение.</p>';
	echo '<script type="application/json" id="wh-fl-data">' . wp_json_encode( array( 'loc' => $loc, 'cat' => $cat ) ) . '</script>';
}
