<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function st_get( $key, $default = '' ) {
	return isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : $default;
}

function st_notice() {
	if ( ! st_ready() ) {
		echo '<div class="mfd-alert mfd-alert-err">Преобразуването на поръчки в продажби изисква активен плъгин „Продажби“ (0.1.0+) и „Продукция“.</div>';
	}
	$msgs = st_messages();
	foreach ( array( 'st_ok' => 'ok', 'st_err' => 'err' ) as $key => $kind ) {
		$code = sanitize_key( st_get( $key ) );
		if ( $code && isset( $msgs[ $code ] ) ) {
			echo '<div class="mfd-alert ' . ( 'err' === $kind ? 'mfd-alert-err' : 'mm-ok' ) . '" role="status">' . esc_html( $msgs[ $code ] ) . '</div>';
		}
	}
}

function st_form_open( $action, $extra = '' ) {
	echo '<form method="post" class="mm-form" ' . $extra . ' action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( $action ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput
	wp_nonce_field( $action );
}

function st_status_chip( $status ) {
	$names = array( 'pending' => 'чака плащане', 'processing' => 'в обработка', 'on-hold' => 'на изчакване', 'completed' => 'завършена', 'cancelled' => 'отказана', 'refunded' => 'върната', 'failed' => 'неуспешна', 'trash' => 'изтрита' );
	$cls   = in_array( $status, st_sellable_statuses(), true ) ? 'ok' : ( in_array( $status, array( 'cancelled', 'refunded', 'failed', 'trash' ), true ) ? 'bad' : 'warn' );
	return '<span class="st-chip ' . $cls . '">' . esc_html( isset( $names[ $status ] ) ? $names[ $status ] : $status ) . '</span>';
}

function st_screen_stores() {
	st_notice();
	$stores = st_stores();
	$unk = get_option( 'st_unknown_hook' );
	if ( is_array( $unk ) && ! empty( $unk['id'] ) ) {
		echo '<div class="mfd-alert mfd-alert-err">Магазин е пратил известие към номер ' . (int) $unk['id'] . ' (' . esc_html( $unk['why'] ) . ', ' . esc_html( mysql2date( 'd.m.Y H:i', $unk['at'] ) ) . '). Натиснете „Свържи (webhook)“ на магазина – старите webhook-ове ще бъдат пренасочени.</div>';
	}
	$edit   = (int) st_get( 'edit', 0 );
	$cur    = $edit ? st_get_store( $edit ) : null;
	if ( $stores ) {
		echo '<table class="mfd-table mm-table"><thead><tr><th>Магазин</th><th>Бранд</th><th>Връзка</th><th>Последно теглене</th><th>Последен webhook</th><th></th></tr></thead><tbody>';
		foreach ( $stores as $s ) {
			echo '<tr><td>' . esc_html( $s->name ) . '<div class="st-meta">' . esc_html( $s->url ) . '</div><div class="st-meta">Номер ' . (int) $s->id . ' · webhook към: ' . esc_html( st_hook_url( $s->id ) ) . ( '' === (string) $s->secret ? ' · <b>липсва тайна – натиснете „Свържи“</b>' : '' ) . '</div></td><td>' . esc_html( $s->brand ) . '</td><td>' . ( (int) $s->connected ? '<span class="st-chip ok">свързан (webhook)</span>' : '<span class="st-chip warn">не е свързан</span>' ) . '</td><td>' . ( ! empty( $s->last_pull ) ? esc_html( mysql2date( 'd.m.Y H:i', $s->last_pull ) ) : '–' ) . '</td><td>' . ( ! empty( $s->last_hook ) ? esc_html( mysql2date( 'd.m.Y H:i', $s->last_hook ) ) . '<div class="st-meta">' . esc_html( $s->last_hook_note ) . '</div>' : '<span class="st-meta">още нито един</span>' ) . '</td><td class="mm-act">';
			foreach ( array( 'st_test' => 'Провери връзката', 'st_connect' => 'Свържи (webhook)', 'st_pull' => 'Изтегли поръчки' ) as $act => $label ) {
				st_form_open( $act, 'style="display:inline"' );
				echo '<input type="hidden" name="id" value="' . (int) $s->id . '"><button class="mfd-btn mm-alt" type="submit">' . esc_html( $label ) . '</button></form> ';
			}
			echo '<a href="' . esc_url( st_url( 'stores', array( 'edit' => (int) $s->id ) ) ) . '">Редакция</a></td></tr>';
		}
		echo '</tbody></table>';
	} else {
		echo '<div class="mfd-empty"><p>Още няма добавен магазин.</p></div>';
	}
	echo '<h2 class="mm-h2">' . ( $cur ? 'Редакция на магазин' : 'Нов магазин' ) . '</h2>';
	st_form_open( 'st_save_store' );
	echo '<input type="hidden" name="id" value="' . (int) ( $cur ? $cur->id : 0 ) . '"><div class="mm-grid">';
	echo '<label>Име<input class="mfd-field" name="name" required maxlength="80" placeholder="Euforia" value="' . esc_attr( $cur ? $cur->name : '' ) . '"></label>';
	echo '<label>Бранд (както е в Продукция)<input class="mfd-field" name="brand" required maxlength="60" placeholder="Euforia" value="' . esc_attr( $cur ? $cur->brand : '' ) . '"></label>';
	echo '<label class="mm-wide">Адрес на магазина<input class="mfd-field" name="url" required placeholder="https://euforiabg.com" value="' . esc_attr( $cur ? $cur->url : '' ) . '"></label>';
	echo '<label>Consumer key' . ( $cur ? ' (празно = без промяна)' : '' ) . '<input class="mfd-field" name="ck" autocomplete="off" placeholder="ck_…"></label>';
	echo '<label>Consumer secret' . ( $cur ? ' (празно = без промяна)' : '' ) . '<input class="mfd-field" type="password" name="cs" autocomplete="off" placeholder="cs_…"></label></div>';
	echo '<button class="mfd-btn" type="submit">Запази</button>' . ( $cur ? ' <a href="' . esc_url( st_url( 'stores' ) ) . '">Откажи</a>' : '' ) . '</form>';
	echo '<details class="mfd-details"><summary>Откъде да взема ключовете?</summary><ol class="mm-hint"><li>В магазина: WooCommerce → Настройки → Разширени → REST API → „Добавяне на ключ“.</li><li>Потребител: администраторът; Права: <b>Четене/Запис (Read/Write)</b>.</li><li>Копирайте Consumer key (ck_…) и Consumer secret (cs_…) веднага – вторият се показва само веднъж.</li><li>Тук: Запази → „Провери връзката“ → „Свържи (webhook)“ → „Изтегли поръчки“.</li></ol></details>';
	echo '<p class="mm-hint">Ключовете се пазят в базата на хъба (само за администратор) и не се показват отново. Личните данни на клиентите (адрес, имейл, телефон) НЕ се копират – пази се само името, редовете и сумите.</p>';
	if ( $cur ) {
		st_form_open( 'st_delete_store' );
		echo '<input type="hidden" name="id" value="' . (int) $cur->id . '"><label class="mm-check"><input type="checkbox" name="confirm" value="1" required> Потвърждавам изтриването</label> <button class="mfd-btn mm-danger" type="submit">Изтрий магазина</button></form>';
	}
}

function st_screen_inbox() {
	global $wpdb;
	st_notice();
	$stores = st_stores();
	if ( ! $stores ) {
		echo '<div class="mfd-empty"><p>Първо добавете магазин: <a href="' . esc_url( st_url( 'stores' ) ) . '">Магазини</a>.</p></div>';
		return;
	}
	$state = sanitize_key( st_get( 'state', 'new' ) );
	if ( ! in_array( $state, array( 'new', 'sold', 'ignored', 'all' ), true ) ) {
		$state = 'new';
	}
	echo '<p class="mm-act">';
	foreach ( $stores as $s ) {
		st_form_open( 'st_pull', 'style="display:inline"' );
		echo '<input type="hidden" name="id" value="' . (int) $s->id . '"><button class="mfd-btn mm-alt" type="submit">Изтегли: ' . esc_html( $s->name ) . '</button></form> ';
	}
	echo '</p><form method="get" class="mm-filter" action="' . esc_url( st_url( 'inbox' ) ) . '"><label>Показвай<select class="mfd-field" name="state" onchange="this.form.submit()">';
	foreach ( array( 'new' => 'Нови', 'sold' => 'Продадени', 'ignored' => 'Игнорирани', 'all' => 'Всички' ) as $k => $v ) {
		echo '<option value="' . esc_attr( $k ) . '"' . selected( $state, $k, false ) . '>' . esc_html( $v ) . '</option>';
	}
	echo '</select></label><noscript><button class="mfd-btn" type="submit">Покажи</button></noscript></form>';
	$where = 'all' === $state ? '' : $wpdb->prepare( ' WHERE state=%s', $state );
	$rows  = (array) $wpdb->get_results( 'SELECT * FROM ' . st_table( 'orders' ) . $where . ' ORDER BY ordered_at DESC, id DESC LIMIT 200' );
	if ( ! $rows ) {
		echo '<div class="mfd-empty"><p>Няма поръчки в това състояние.</p></div>';
		return;
	}
	$names = array();
	foreach ( $stores as $s ) {
		$names[ (int) $s->id ] = $s->name;
	}
	echo '<table class="mfd-table mm-table"><thead><tr><th>Дата</th><th>Магазин</th><th>№</th><th>Клиент</th><th>Статус</th><th class="num">Сума</th><th></th></tr></thead><tbody>';
	foreach ( $rows as $r ) {
		echo '<tr><td>' . esc_html( mysql2date( 'd.m.Y H:i', $r->ordered_at ) ) . '</td><td>' . esc_html( isset( $names[ (int) $r->store_id ] ) ? $names[ (int) $r->store_id ] : '–' ) . '</td><td>' . esc_html( $r->number ) . '</td><td>' . esc_html( $r->customer ) . '</td><td>' . st_status_chip( $r->status ) . ( 'sold' === $r->state ? ' <span class="st-chip ok">продадена</span>' : '' ) . '</td><td class="num">' . esc_html( st_money( $r->total ) ) . '</td><td class="mm-act"><a href="' . esc_url( st_url( 'order', array( 'id' => (int) $r->id ) ) ) . '">Отвори</a></td></tr>';
	}
	echo '</tbody></table>';
}

function st_screen_order() {
	global $wpdb;
	st_notice();
	$id  = (int) st_get( 'id', 0 );
	$row = $id ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . st_table( 'orders' ) . ' WHERE id=%d', $id ) ) : null;
	if ( ! $row ) {
		echo '<div class="mfd-empty"><p>Поръчката не е намерена.</p></div>';
		return;
	}
	$store = st_get_store( $row->store_id );
	$p     = st_order_payload( $row );
	$done  = st_order_done( $row );
	echo '<p><a href="' . esc_url( st_url( 'inbox' ) ) . '">← Входящи поръчки</a></p>';
	echo '<h2 class="mm-h2">Поръчка №' . esc_html( $row->number ) . ' · ' . esc_html( $store ? $store->name : '' ) . ' ' . st_status_chip( $row->status ) . '</h2>';
	echo '<div class="sa-sum"><div>Дата<b>' . esc_html( mysql2date( 'd.m.Y', $row->ordered_at ) ) . '</b></div><div>Клиент<b>' . esc_html( $row->customer ) . '</b></div><div>Общо<b>' . esc_html( st_money( $row->total ) ) . '</b></div><div>Доставка (не е приход от продукт)<b>' . esc_html( st_money( $p['shipping'] ) ) . '</b></div><div>Плащане<b>' . esc_html( $p['pay'] ) . '</b></div></div>';
	if ( '' !== (string) $p['note'] ) {
		echo '<div class="mfd-alert">Бележка на клиента: ' . esc_html( $p['note'] ) . '</div>';
	}
	if ( ! in_array( $row->status, st_sellable_statuses(), true ) ) {
		echo '<div class="mfd-alert mfd-alert-err">Статусът е „' . esc_html( $row->status ) . '“: поръчката не може да стане продажба, докато не е платена/в обработка.</div>';
	}
	$prods = st_ready() ? (array) $wpdb->get_results( 'SELECT id, name, brand FROM ' . pr_table( 'products' ) . ' ORDER BY name' ) : array();
	$can   = in_array( $row->status, st_sellable_statuses(), true ) && 'ignored' !== $row->state && st_ready();
	if ( $can ) {
		st_form_open( 'st_convert' );
		echo '<input type="hidden" name="id" value="' . (int) $row->id . '">';
	}
	echo '<table class="mfd-table mm-table"><thead><tr><th>Ред от магазина</th><th class="num">Бр.</th><th class="num">Сума</th><th>Продукт в хъба</th></tr></thead><tbody>';
	foreach ( $p['lines'] as $ln ) {
		$lid  = (string) $ln['id'];
		$sale = isset( $done[ $lid ] ) ? (int) $done[ $lid ] : null;
		echo '<tr><td>' . esc_html( $ln['name'] );
		foreach ( $ln['meta'] as $m ) {
			echo '<div class="st-meta">' . esc_html( $m['k'] . ': ' . $m['v'] ) . '</div>';
		}
		if ( isset( $done[ 'err' . $lid ] ) && null === $sale ) {
			$msgs = function_exists( 'sa_messages' ) ? sa_messages() : array();
			echo '<div class="sa-neg">' . esc_html( isset( $msgs[ $done[ 'err' . $lid ] ] ) ? $msgs[ $done[ 'err' . $lid ] ] : (string) $done[ 'err' . $lid ] ) . '</div>';
		}
		echo '</td><td class="num">' . esc_html( rtrim( rtrim( number_format( $ln['qty'], 4, '.', '' ), '0' ), '.' ) ) . '</td><td class="num">' . esc_html( st_money( $ln['total'] ) ) . '</td><td>';
		if ( null !== $sale ) {
			echo $sale ? '<span class="st-chip ok">продадено</span> <a href="' . esc_url( function_exists( 'sa_url' ) ? sa_url( 'sale', array( 'id' => $sale ) ) : '#' ) . '">ПР-' . (int) $sale . '</a>' : '<span class="st-chip">пропуснат</span>';
		} elseif ( $can ) {
			$guess = st_guess_product( $row->store_id, $ln );
			echo '<select class="mfd-field" name="map[' . esc_attr( $lid ) . ']"><option value="">— изберете —</option><option value="skip">Не е продукт (пропусни)</option>';
			foreach ( $prods as $pr ) {
				echo '<option value="' . (int) $pr->id . '"' . selected( $guess, (int) $pr->id, false ) . '>' . esc_html( $pr->name . ( '' !== (string) $pr->brand ? ' [' . $pr->brand . ']' : '' ) ) . '</option>';
			}
			echo '</select>';
		} else {
			echo '–';
		}
		echo '</td></tr>';
	}
	echo '</tbody></table>';
	if ( $can ) {
		echo '<label class="mm-check"><input type="checkbox" name="allow_short" value="1"> Продай и при липса на склад (изписва се само наличното)</label><br><button class="mfd-btn" type="submit">Направи продажби</button> <span class="mm-hint">За всеки избран ред: изписва материалите, записва приход във Финанси и печалба (цената е сумата на реда).</span></form>';
		if ( 'sold' !== $row->state ) {
			st_form_open( 'st_ignore' );
			echo '<input type="hidden" name="id" value="' . (int) $row->id . '"><button class="mfd-btn mm-alt" type="submit">Игнорирай поръчката</button></form>';
		}
	}
	echo '<p class="mm-hint">Избраното съответствие се помни за следващи поръчки на същия продукт. Доставката не се записва като приход. Ако статусът на продадена поръчка се промени (напр. отказана), анулирайте продажбата от „Продажби“.</p>';
}
