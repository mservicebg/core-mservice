<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function pt_get( $key, $default = '' ) {
	return isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : $default;
}

function pt_notice() {
	$msgs = pt_messages();
	foreach ( array( 'pt_ok' => 'ok', 'pt_err' => 'err' ) as $key => $kind ) {
		$code = sanitize_key( pt_get( $key ) );
		if ( $code && isset( $msgs[ $code ] ) ) {
			echo '<div class="mfd-alert ' . ( 'err' === $kind ? 'mfd-alert-err' : 'mm-ok' ) . '" role="status">' . esc_html( $msgs[ $code ] ) . '</div>';
		}
	}
}

function pt_form_open( $action, $extra = '' ) {
	echo '<form method="post" class="mm-form" ' . $extra . ' action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( $action ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput
	wp_nonce_field( $action );
}

function pt_thumb( $attachment_id, $alt = '' ) {
	if ( ! $attachment_id || ! function_exists( 'wp_get_attachment_image_url' ) ) {
		return '<span class="pt-nophoto">–</span>';
	}
	$img  = wp_get_attachment_image_url( (int) $attachment_id, 'medium' );
	$full = wp_get_attachment_url( (int) $attachment_id );
	if ( ! $img ) {
		return '<span class="pt-nophoto">–</span>';
	}
	return '<a class="pt-zoom" href="' . esc_url( $full ? $full : $img ) . '" target="_blank" rel="noopener"><img class="pt-img" src="' . esc_url( $img ) . '" alt="' . esc_attr( $alt ) . '" loading="lazy" width="72" height="72"></a>';
}

function pt_order_table( $items, $show_list = true ) {
	echo '<table class="mfd-table mm-table"><thead><tr><th>Продукт</th><th class="num">Бр.</th>' . ( $show_list ? '<th class="num">Крайна цена</th>' : '' ) . '<th class="num">Партньорска цена</th><th class="num">Сума</th></tr></thead><tbody>';
	$sum = 0.0;
	foreach ( $items as $it ) {
		$line = (float) $it->qty * (float) $it->unit_price;
		$sum += $line;
		echo '<tr><td>' . esc_html( $it->name ) . '</td><td class="num">' . esc_html( rtrim( rtrim( number_format( (float) $it->qty, 4, ',', '' ), '0' ), ',' ) ) . '</td>' . ( $show_list ? '<td class="num">' . esc_html( pt_money( $it->list_price ) ) . '</td>' : '' ) . '<td class="num">' . esc_html( pt_money( $it->unit_price ) ) . '</td><td class="num">' . esc_html( pt_money( $line ) ) . '</td></tr>';
	}
	echo '<tr><th colspan="' . ( $show_list ? 4 : 3 ) . '">Общо</th><th class="num">' . esc_html( pt_money( $sum ) ) . '</th></tr></tbody></table>';
}

/* ---------------------------- Админ ---------------------------- */

function pt_screen_orders() {
	global $wpdb;
	pt_notice();
	$st  = sanitize_key( pt_get( 'status', 'new' ) );
	$st  = in_array( $st, array( 'new', 'approved', 'declined', 'cancelled', 'all' ), true ) ? $st : 'new';
	$sql = 'SELECT o.*, p.company FROM ' . pt_table( 'orders' ) . ' o LEFT JOIN ' . pt_table( 'partners' ) . ' p ON p.id=o.partner_id' . ( 'all' === $st ? '' : $wpdb->prepare( ' WHERE o.status=%s', $st ) ) . ' ORDER BY o.id DESC LIMIT 200';
	echo '<div class="mm-filter">';
	foreach ( array( 'new' => 'Чакат', 'approved' => 'Одобрени', 'declined' => 'Отказани', 'cancelled' => 'Отменени', 'all' => 'Всички' ) as $k => $l ) {
		echo '<a class="mfd-btn' . ( $k === $st ? '' : ' mm-alt' ) . '" href="' . esc_url( pt_url( 'orders', array( 'status' => $k ) ) ) . '">' . esc_html( $l ) . '</a> ';
	}
	echo '</div>';
	$rows = (array) $wpdb->get_results( $sql );
	if ( ! $rows ) {
		echo '<div class="mfd-empty"><p>Няма заявки.</p></div>';
		return;
	}
	echo '<table class="mfd-table mm-table"><thead><tr><th>№</th><th>Партньор</th><th>Дата</th><th class="num">Общо</th><th>Статус</th><th></th></tr></thead><tbody>';
	foreach ( $rows as $o ) {
		echo '<tr><td>' . (int) $o->id . '</td><td>' . esc_html( (string) $o->company ) . '</td><td>' . esc_html( mysql2date( 'd.m.Y H:i', $o->created_at ) ) . '</td><td class="num">' . esc_html( pt_money( $o->total ) ) . '</td><td>' . esc_html( pt_status_label( $o->status ) ) . '</td><td class="mm-act"><a href="' . esc_url( pt_url( 'order', array( 'id' => (int) $o->id ) ) ) . '">Отвори</a></td></tr>';
	}
	echo '</tbody></table>';
}

function pt_screen_order() {
	pt_notice();
	$o = pt_load_order( (int) pt_get( 'id', 0 ) );
	if ( ! $o ) {
		echo '<div class="mfd-alert mfd-alert-err">Заявката не е намерена.</div>';
		return;
	}
	$p     = pt_get_partner( $o->partner_id );
	$items = pt_order_items( $o->id );
	$bad   = get_transient( 'pt_bad_' . $o->id );
	if ( is_array( $bad ) && $bad ) {
		echo '<div class="mfd-alert mfd-alert-err"><strong>Не станаха продажби за:</strong> ' . esc_html( implode( ' · ', $bad ) ) . '</div>';
	}
	echo '<h2 class="mm-h2">Заявка №' . (int) $o->id . ' · ' . esc_html( $p ? $p->company : '' ) . '</h2>';
	echo '<p class="mm-hint">' . esc_html( mysql2date( 'd.m.Y H:i', $o->created_at ) ) . ' · ' . esc_html( pt_status_label( $o->status ) )  . '</p>';
	if ( '' !== (string) $o->partner_note ) {
		echo '<p><strong>Бележка:</strong> ' . esc_html( $o->partner_note ) . '</p>';
	}
	pt_order_table( $items );
	if ( 'declined' === $o->status && '' !== (string) $o->admin_note ) {
		echo '<p><strong>Причина за отказ:</strong> ' . esc_html( $o->admin_note ) . '</p>';
	}
	if ( 'new' === $o->status ) {
		$short = array();
		if ( function_exists( 'sa_plan' ) ) {
			foreach ( $items as $it ) {
				$pl = sa_plan( (int) $it->product_id, (float) $it->qty, (int) $it->variant_id );
				if ( ! empty( $pl['short'] ) || ! empty( $pl['missing'] ) ) {
					$short[] = $it->name;
				}
			}
		}
		if ( $short ) {
			echo '<div class="mfd-alert mfd-alert-err">Липсват материали или цени за: ' . esc_html( implode( ', ', $short ) ) . '. Одобряването ще откаже, освен ако не разрешиш изписване под нулата.</div>';
		}
		pt_form_open( 'pt_approve' );
		echo '<input type="hidden" name="id" value="' . (int) $o->id . '"><label class="mm-check"><input type="checkbox" name="allow_short" value="1"> Разреши изписване на материали под наличното</label><p><button class="mfd-btn" type="submit">Одобри и направи продажби</button></p></form>';
		pt_form_open( 'pt_decline' );
		echo '<input type="hidden" name="id" value="' . (int) $o->id . '"><label>Причина за отказ (по желание)<input class="mfd-field" name="admin_note" maxlength="500"></label><p><button class="mfd-btn mm-danger" type="submit">Откажи</button></p></form>';
	}
	echo '<p><a class="mfd-btn mm-alt" href="' . esc_url( pt_url( 'orders' ) ) . '">Към заявките</a></p>';
}

function pt_screen_list() {
	global $wpdb;
	pt_notice();
	echo '<p><a class="mfd-btn" href="' . esc_url( pt_url( 'edit' ) ) . '">Нов партньор</a></p>';
	$rows = (array) $wpdb->get_results( 'SELECT p.*, u.user_email, (SELECT COUNT(*) FROM ' . pt_table( 'orders' ) . ' o WHERE o.partner_id=p.id) AS orders FROM ' . pt_table( 'partners' ) . ' p LEFT JOIN ' . $wpdb->users . ' u ON u.ID=p.user_id ORDER BY p.company ASC' );
	if ( ! $rows ) {
		echo '<div class="mfd-empty"><p>Още няма партньори.</p></div>';
		return;
	}
	echo '<table class="mfd-table mm-table"><thead><tr><th>Фирма</th><th>Вход (имейл)</th><th class="num">Заявки</th><th>Статус</th><th></th></tr></thead><tbody>';
	foreach ( $rows as $p ) {
		echo '<tr><td>' . esc_html( $p->company ) . '</td><td>' . esc_html( (string) $p->user_email ) . '</td><td class="num">' . (int) $p->orders . '</td><td>' . ( (int) $p->active ? 'активен' : 'спрян' ) . '</td><td class="mm-act"><a href="' . esc_url( pt_url( 'edit', array( 'id' => (int) $p->id ) ) ) . '">Редакция</a></td></tr>';
	}
	echo '</tbody></table>';
}

function pt_screen_edit() {
	pt_notice();
	$id = (int) pt_get( 'id', 0 );
	$p  = $id ? pt_get_partner( $id ) : null;
	if ( $id && ! $p ) {
		echo '<div class="mfd-alert mfd-alert-err">Партньорът не е намерен.</div>';
		return;
	}
	if ( $p ) {
		$pw = get_transient( 'pt_pw_' . $p->id );
		if ( is_array( $pw ) ) {
			delete_transient( 'pt_pw_' . $p->id );
			echo '<div class="pt-secret" role="alert"><strong>Данни за вход (показват се само веднъж):</strong><br>Вход: <code>' . esc_html( $pw['login'] ) . '</code><br>Парола: <code>' . esc_html( $pw['pw'] ) . '</code><br><span class="mm-hint">Изпрати ги по сигурен канал. Партньорът влиза от обичайния вход на core.mservice.bg.</span></div>';
		}
	}
	pt_form_open( 'pt_save_partner' );
	echo '<input type="hidden" name="id" value="' . (int) $id . '"><div class="mm-grid">';
	echo '<label>Фирма<input class="mfd-field" name="company" maxlength="190" required value="' . esc_attr( $p ? $p->company : '' ) . '"></label>';
	echo '<label>Лице за контакт<input class="mfd-field" name="contact" maxlength="190" value="' . esc_attr( $p ? $p->contact : '' ) . '"></label>';
	echo '<label>Телефон<input class="mfd-field" name="phone" maxlength="60" value="' . esc_attr( $p ? $p->phone : '' ) . '"></label>';
	if ( ! $p ) {
		echo '<label>Имейл (става и потребителско име)<input class="mfd-field" type="email" name="email" required></label>';
	}
	echo '<label class="mm-wide">Бележка (само за теб)<textarea class="mfd-field" name="note" rows="2">' . esc_textarea( $p ? (string) $p->note : '' ) . '</textarea></label></div>';
	if ( $p ) {
		echo '<label class="mm-check"><input type="checkbox" name="active" value="1"' . ( (int) $p->active ? ' checked' : '' ) . '> Активен (може да поръчва)</label>';
	}
	echo '<p><button class="mfd-btn" type="submit">' . ( $p ? 'Запази' : 'Създай партньор и акаунт' ) . '</button> <a class="mfd-btn mm-alt" href="' . esc_url( pt_url( 'list' ) ) . '">Назад</a></p></form>';
	if ( $p ) {
		pt_form_open( 'pt_reset_pw' );
		echo '<input type="hidden" name="id" value="' . (int) $p->id . '"><p><button class="mfd-btn mm-alt" type="submit">Задай нова парола</button> <span class="mm-hint">Старата спира да работи; новата се показва само веднъж.</span></p></form>';
	}
}

function pt_screen_products() {
	global $wpdb;
	pt_notice();
	if ( ! pt_ready() ) {
		echo '<div class="mfd-alert mfd-alert-err">Нужен е активен плъгин „Продукция“.</div>';
		return;
	}
	$rows = (array) $wpdb->get_results( 'SELECT id, name, final_price, brand, active FROM ' . pr_table( 'products' ) . ' WHERE active=1 ORDER BY name ASC' );
	$vis  = array();
	foreach ( (array) $wpdb->get_results( 'SELECT product_id, price FROM ' . pt_table( 'visible' ) ) as $v ) {
		$vis[ (int) $v->product_id ] = $v->price;
	}
	$imgs = function_exists( 'pr_main_image_ids' ) ? pr_main_image_ids() : array();
	echo '<p class="mm-hint">Отметни кои готови продукти виждат партньорите. Виждат се само продукти с зададена „Крайна цена“. Партньорската цена въвеждаш ръчно за всеки продукт (не може да е над крайната) и е една и съща за всички партньори. Продукт без цена не се показва.</p>';
	if ( ! $rows ) {
		echo '<div class="mfd-empty"><p>Няма активни продукти.</p></div>';
		return;
	}
	pt_form_open( 'pt_save_visible' );
	echo '<table class="mfd-table mm-table"><thead><tr><th>Видим</th><th></th><th>Продукт</th><th class="num">Крайна цена</th><th class="num">Партньорска цена (€)</th></tr></thead><tbody>';
	foreach ( $rows as $r ) {
		$has = null !== $r->final_price && (float) $r->final_price > 0;
		echo '<tr><td><input type="checkbox" name="vis[' . (int) $r->id . ']" value="1"' . ( isset( $vis[ (int) $r->id ] ) ? ' checked' : '' ) . ( $has ? '' : ' disabled' ) . ' aria-label="Видим за партньори"></td><td>' . pt_thumb( isset( $imgs[ (int) $r->id ] ) ? $imgs[ (int) $r->id ] : 0, $r->name ) . '</td><td>' . esc_html( $r->name ) . ( '' !== (string) $r->brand ? ' <span class="mfd-badge">' . esc_html( $r->brand ) . '</span>' : '' ) . '</td><td class="num">' . ( $has ? esc_html( pt_money( $r->final_price ) ) : '<span class="mm-hint">няма цена</span>' ) . '</td><td class="num"><input class="mfd-field pt-pp" name="pp[' . (int) $r->id . ']" inputmode="decimal" size="8" value="' . esc_attr( isset( $vis[ (int) $r->id ] ) ? number_format( (float) $vis[ (int) $r->id ], 2, '.', '' ) : '' ) . '"' . ( $has ? '' : ' disabled' ) . ' aria-label="Партньорска цена"></td></tr>';
	}
	echo '</tbody></table><p><button class="mfd-btn" type="submit">Запази</button></p></form>';
	echo '<script>(function(){document.querySelectorAll(".pt-pp").forEach(function(i){i.addEventListener("input",function(){var c=i.closest("tr").querySelector("input[type=checkbox]");if(c&&!c.disabled)c.checked=i.value.trim()!=="";});});})();</script>';
}

/* ---------------------------- Партньор ---------------------------- */

/** Матрица цвят × размер за продукт с избираем модел: поле за брой на всеки вариант. */
function pt_model_matrix( $pid, $ml, $preview, $price ) {
	$order  = array( 'XXS', 'XS', 'S', 'M', 'L', 'XL', '2XL', 'XXL', '3XL', 'XXXL', '4XL', '5XL' );
	$colors = array();
	$sizes  = array();
	$cell   = array();
	foreach ( pr_model_variants( (int) $ml->ref_id ) as $v ) {
		$lab = pr_split_label( '' !== (string) $v->label ? $v->label : $v->sku );
		$c   = '' !== $lab[0] ? $lab[0] : '—';
		$sz  = '' !== $lab[1] ? $lab[1] : '—';
		$colors[ $c ]   = true;
		$sizes[ $sz ]   = true;
		$cell[ $c ][ $sz ] = (int) $v->id;
	}
	$sizes = array_keys( $sizes );
	usort( $sizes, function ( $a, $b ) use ( $order ) {
		$ia = array_search( strtoupper( $a ), $order, true );
		$ib = array_search( strtoupper( $b ), $order, true );
		if ( false !== $ia && false !== $ib ) {
			return $ia - $ib;
		}
		if ( false !== $ia ) {
			return -1;
		}
		if ( false !== $ib ) {
			return 1;
		}
		return strnatcasecmp( $a, $b );
	} );
	echo '<tr class="pt-mx" data-pid="' . (int) $pid . '"><td></td><td colspan="5"><table class="mfd-table pt-matrix"><thead><tr><th>Цвят</th>';
	foreach ( $sizes as $sz ) {
		echo '<th>' . esc_html( $sz ) . '</th>';
	}
	echo '</tr></thead><tbody>';
	foreach ( array_keys( $colors ) as $c ) {
		echo '<tr><td>' . esc_html( $c ) . '</td>';
		foreach ( $sizes as $sz ) {
			if ( isset( $cell[ $c ][ $sz ] ) ) {
				echo '<td>' . ( $preview ? '' : '<input class="mfd-field pt-qty" type="number" min="0" max="99999" step="1" inputmode="numeric" style="width:70px" name="vq[' . (int) $pid . '][' . (int) $cell[ $c ][ $sz ] . ']" aria-label="' . esc_attr( $c . ' ' . $sz ) . '">' ) . '</td>';
			} else {
				echo '<td class="mm-hint">–</td>';
			}
		}
		echo '</tr>';
	}
	echo '</tbody></table></td></tr>';
}

function pt_screen_catalog() {
	pt_notice();
	$partner = current_user_can( 'manage_options' ) ? null : pt_get_partner_by_user( get_current_user_id() );
	$preview = current_user_can( 'manage_options' );
	if ( ! $preview && ( ! $partner || ! (int) $partner->active ) ) {
		echo '<div class="mfd-alert mfd-alert-err">' . esc_html( pt_messages()['e_inactive'] ) . '</div>';
		return;
	}
	$rows = pt_visible_products();
	if ( $preview ) {
		echo '<div class="mfd-alert">Преглед от администратор: виждаш каталога както партньорите, но поръчка не може да се подаде.</div>';
	}
	if ( ! $rows ) {
		echo '<div class="mfd-empty"><p>Още няма продукти в каталога.</p></div>';
		return;
	}
	$imgs = function_exists( 'pr_main_image_ids' ) ? pr_main_image_ids() : array();
	echo '<p class="mm-hint">Цените са с включено ДДС.</p>';
	if ( ! $preview ) {
		pt_form_open( 'pt_order_send', 'id="pt-form"' );
	}
	echo '<table class="mfd-table mm-table pt-cat" id="pt-tbl"><thead><tr><th></th><th>Продукт</th><th class="num">Крайна цена</th><th class="num">Твоя цена</th>' . ( $preview ? '' : '<th>Брой</th><th class="num">Сума</th>' ) . '</tr></thead><tbody>';
	foreach ( $rows as $r ) {
		$mine = (float) $r->partner_price;
		$ml   = function_exists( 'pr_product_model_line' ) ? pr_product_model_line( (int) $r->id ) : null;
		echo '<tr data-price="' . esc_attr( number_format( $mine, 2, '.', '' ) ) . '"' . ( $ml ? ' data-model="1" data-pid="' . (int) $r->id . '"' : '' ) . '><td>' . pt_thumb( isset( $imgs[ (int) $r->id ] ) ? $imgs[ (int) $r->id ] : 0, $r->name ) . '</td><td><div class="mm-title">' . esc_html( $r->name ) . '</div></td>';
		echo '<td class="num">' . ( $mine < (float) $r->final_price ? '<s>' . esc_html( pt_money( $r->final_price ) ) . '</s>' : esc_html( pt_money( $r->final_price ) ) ) . '</td><td class="num"><strong>' . esc_html( pt_money( $mine ) ) . '</strong></td>';
		if ( ! $preview && $ml ) {
			echo '<td><span class="mm-hint">избери цвят и размер ↓</span></td><td class="num pt-line">–</td>';
		} elseif ( ! $preview ) {
			echo '<td><input class="mfd-field pt-qty" type="number" min="0" max="99999" step="1" inputmode="numeric" name="qty[' . (int) $r->id . ']" aria-label="Брой ' . esc_attr( $r->name ) . '"></td><td class="num pt-line">–</td>';
		}
		echo '</tr>';
		if ( $ml ) {
			pt_model_matrix( (int) $r->id, $ml, $preview, $mine );
		}
	}
	echo '</tbody></table>';
	if ( ! $preview ) {
		echo '<p class="pt-total">Общо: <strong id="pt-sum">0,00 €</strong></p>';
		echo '<label>Бележка към заявката (по желание)<textarea class="mfd-field" name="note" rows="2" maxlength="500"></textarea></label>';
		echo '<p><button class="mfd-btn" type="submit">Изпрати заявка</button></p></form>';
		echo '<script>(function(){var t=document.getElementById("pt-tbl"),s=document.getElementById("pt-sum");if(!t)return;function f(n){return n.toFixed(2).replace(".",",")+" €";}function u(){var tot=0;t.querySelectorAll("tr[data-price]:not(.pt-mx)").forEach(function(r){var p=parseFloat(r.getAttribute("data-price"))||0,sub=0,id=r.getAttribute("data-pid"),ins=id?t.querySelectorAll("tr.pt-mx[data-pid=\""+id+"\"] .pt-qty"):r.querySelectorAll(".pt-qty");ins.forEach(function(i){sub+=(parseInt(i.value,10)||0)*p;});r.querySelector(".pt-line").textContent=sub>0?f(sub):"–";tot+=sub;});s.textContent=f(tot);}t.addEventListener("input",u);u();})();</script>';
	}
}

function pt_screen_my() {
	global $wpdb;
	pt_notice();
	$p = current_user_can( 'manage_options' ) ? null : pt_get_partner_by_user( get_current_user_id() );
	if ( ! $p ) {
		echo '<div class="mfd-empty"><p>Още нямаш заявки.</p></div>';
		return;
	}
	$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . pt_table( 'orders' ) . ' WHERE partner_id=%d ORDER BY id DESC LIMIT 100', (int) $p->id ) );
	if ( ! $rows ) {
		echo '<div class="mfd-empty"><p>Още нямаш заявки.</p><a class="mfd-btn" href="' . esc_url( pt_partner_url( 'catalog' ) ) . '">Към каталога</a></div>';
		return;
	}
	echo '<table class="mfd-table mm-table"><thead><tr><th>№</th><th>Дата</th><th class="num">Общо</th><th>Статус</th><th></th></tr></thead><tbody>';
	foreach ( $rows as $o ) {
		echo '<tr><td>' . (int) $o->id . '</td><td>' . esc_html( mysql2date( 'd.m.Y H:i', $o->created_at ) ) . '</td><td class="num">' . esc_html( pt_money( $o->total ) ) . '</td><td>' . esc_html( pt_status_label( $o->status ) ) . '</td><td class="mm-act"><a href="' . esc_url( pt_partner_url( 'my-order', array( 'id' => (int) $o->id ) ) ) . '">Отвори</a></td></tr>';
	}
	echo '</tbody></table>';
}

function pt_screen_my_order() {
	global $wpdb;
	pt_notice();
	$p = current_user_can( 'manage_options' ) ? null : pt_get_partner_by_user( get_current_user_id() );
	$o = $p ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . pt_table( 'orders' ) . ' WHERE id=%d AND partner_id=%d', (int) pt_get( 'id', 0 ), (int) $p->id ) ) : null;
	if ( ! $o ) {
		echo '<div class="mfd-alert mfd-alert-err">Заявката не е намерена.</div>';
		return;
	}
	echo '<h2 class="mm-h2">Заявка №' . (int) $o->id . '</h2><p class="mm-hint">' . esc_html( mysql2date( 'd.m.Y H:i', $o->created_at ) ) . ' · ' . esc_html( pt_status_label( $o->status ) ) . '</p>';
	pt_order_table( pt_order_items( $o->id ) );
	if ( 'declined' === $o->status && '' !== (string) $o->admin_note ) {
		echo '<p><strong>Причина:</strong> ' . esc_html( $o->admin_note ) . '</p>';
	}
	if ( 'new' === $o->status ) {
		pt_form_open( 'pt_order_cancel' );
		echo '<input type="hidden" name="id" value="' . (int) $o->id . '"><p><button class="mfd-btn mm-danger" type="submit">Отмени заявката</button></p></form>';
	}
	echo '<p><a class="mfd-btn mm-alt" href="' . esc_url( pt_partner_url( 'my' ) ) . '">Към заявките</a></p>';
}
