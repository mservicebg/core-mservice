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
	return '<a href="' . esc_url( $full ? $full : $img ) . '" target="_blank" rel="noopener"><img class="pt-img" src="' . esc_url( $img ) . '" alt="' . esc_attr( $alt ) . '" loading="lazy" width="72" height="72"></a>';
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
	echo '<p class="mm-hint">' . esc_html( mysql2date( 'd.m.Y H:i', $o->created_at ) ) . ' · ' . esc_html( pt_status_label( $o->status ) ) . ( $p ? ' · отстъпка ' . esc_html( rtrim( rtrim( number_format( (float) $p->discount_pct, 2, ',', '' ), '0' ), ',' ) ) . '%' : '' ) . '</p>';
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
				$pl = sa_plan( (int) $it->product_id, (float) $it->qty );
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
	echo '<table class="mfd-table mm-table"><thead><tr><th>Фирма</th><th>Вход (имейл)</th><th class="num">Отстъпка</th><th class="num">Заявки</th><th>Статус</th><th></th></tr></thead><tbody>';
	foreach ( $rows as $p ) {
		echo '<tr><td>' . esc_html( $p->company ) . '</td><td>' . esc_html( (string) $p->user_email ) . '</td><td class="num">' . esc_html( rtrim( rtrim( number_format( (float) $p->discount_pct, 2, ',', '' ), '0' ), ',' ) ) . '%</td><td class="num">' . (int) $p->orders . '</td><td>' . ( (int) $p->active ? 'активен' : 'спрян' ) . '</td><td class="mm-act"><a href="' . esc_url( pt_url( 'edit', array( 'id' => (int) $p->id ) ) ) . '">Редакция</a></td></tr>';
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
	echo '<label>Отстъпка в % (0–90)<input class="mfd-field" name="discount_pct" inputmode="decimal" required value="' . esc_attr( $p ? rtrim( rtrim( number_format( (float) $p->discount_pct, 2, '.', '' ), '0' ), '.' ) : '' ) . '"></label>';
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
	foreach ( (array) $wpdb->get_col( 'SELECT product_id FROM ' . pt_table( 'visible' ) ) as $v ) {
		$vis[ (int) $v ] = true;
	}
	$imgs = function_exists( 'pr_main_image_ids' ) ? pr_main_image_ids() : array();
	echo '<p class="mm-hint">Отметни кои готови продукти виждат партньорите. Виждат се само продукти с зададена „Крайна цена“. Партньорската цена се смята от нея по процента на всеки партньор.</p>';
	if ( ! $rows ) {
		echo '<div class="mfd-empty"><p>Няма активни продукти.</p></div>';
		return;
	}
	pt_form_open( 'pt_save_visible' );
	echo '<table class="mfd-table mm-table"><thead><tr><th>Видим</th><th></th><th>Продукт</th><th class="num">Крайна цена</th></tr></thead><tbody>';
	foreach ( $rows as $r ) {
		$has = null !== $r->final_price && (float) $r->final_price > 0;
		echo '<tr><td><input type="checkbox" name="vis[' . (int) $r->id . ']" value="1"' . ( isset( $vis[ (int) $r->id ] ) ? ' checked' : '' ) . ( $has ? '' : ' disabled' ) . ' aria-label="Видим за партньори"></td><td>' . pt_thumb( isset( $imgs[ (int) $r->id ] ) ? $imgs[ (int) $r->id ] : 0, $r->name ) . '</td><td>' . esc_html( $r->name ) . ( '' !== (string) $r->brand ? ' <span class="mfd-badge">' . esc_html( $r->brand ) . '</span>' : '' ) . '</td><td class="num">' . ( $has ? esc_html( pt_money( $r->final_price ) ) : '<span class="mm-hint">няма цена</span>' ) . '</td></tr>';
	}
	echo '</tbody></table><p><button class="mfd-btn" type="submit">Запази</button></p></form>';
}

/* ---------------------------- Партньор ---------------------------- */

function pt_screen_catalog() {
	pt_notice();
	$partner = current_user_can( 'manage_options' ) ? null : pt_get_partner_by_user( get_current_user_id() );
	$preview = current_user_can( 'manage_options' );
	if ( ! $preview && ( ! $partner || ! (int) $partner->active ) ) {
		echo '<div class="mfd-alert mfd-alert-err">' . esc_html( pt_messages()['e_inactive'] ) . '</div>';
		return;
	}
	$pct  = $partner ? (float) $partner->discount_pct : 0.0;
	$rows = pt_visible_products();
	if ( $preview ) {
		echo '<div class="mfd-alert">Преглед от администратор: цените са без отстъпка и поръчка не може да се подаде.</div>';
	}
	if ( ! $rows ) {
		echo '<div class="mfd-empty"><p>Още няма продукти в каталога.</p></div>';
		return;
	}
	$imgs = function_exists( 'pr_main_image_ids' ) ? pr_main_image_ids() : array();
	if ( $pct > 0 ) {
		echo '<p class="mm-hint">Твоята отстъпка: <strong>' . esc_html( rtrim( rtrim( number_format( $pct, 2, ',', '' ), '0' ), ',' ) ) . '%</strong>. Цените са с включено ДДС, както са крайните ни цени.</p>';
	}
	if ( ! $preview ) {
		pt_form_open( 'pt_order_send', 'id="pt-form"' );
	}
	echo '<table class="mfd-table mm-table pt-cat" id="pt-tbl"><thead><tr><th></th><th>Продукт</th><th class="num">Крайна цена</th><th class="num">Твоя цена</th>' . ( $preview ? '' : '<th>Брой</th><th class="num">Сума</th>' ) . '</tr></thead><tbody>';
	foreach ( $rows as $r ) {
		$mine = pt_partner_price( $r->final_price, $pct );
		echo '<tr data-price="' . esc_attr( number_format( $mine, 2, '.', '' ) ) . '"><td>' . pt_thumb( isset( $imgs[ (int) $r->id ] ) ? $imgs[ (int) $r->id ] : 0, $r->name ) . '</td><td><div class="mm-title">' . esc_html( $r->name ) . '</div></td>';
		echo '<td class="num">' . ( $pct > 0 ? '<s>' . esc_html( pt_money( $r->final_price ) ) . '</s>' : esc_html( pt_money( $r->final_price ) ) ) . '</td><td class="num"><strong>' . esc_html( pt_money( $mine ) ) . '</strong></td>';
		if ( ! $preview ) {
			echo '<td><input class="mfd-field pt-qty" type="number" min="0" max="99999" step="1" inputmode="numeric" name="qty[' . (int) $r->id . ']" aria-label="Брой ' . esc_attr( $r->name ) . '"></td><td class="num pt-line">–</td>';
		}
		echo '</tr>';
	}
	echo '</tbody></table>';
	if ( ! $preview ) {
		echo '<p class="pt-total">Общо: <strong id="pt-sum">0,00 €</strong></p>';
		echo '<label>Бележка към заявката (по желание)<textarea class="mfd-field" name="note" rows="2" maxlength="500"></textarea></label>';
		echo '<p><button class="mfd-btn" type="submit">Изпрати заявка</button></p></form>';
		echo '<script>(function(){var t=document.getElementById("pt-tbl"),s=document.getElementById("pt-sum");if(!t)return;function f(n){return n.toFixed(2).replace(".",",")+" €";}function u(){var r=t.tBodies[0].rows,i,q,p,tot=0,l;for(i=0;i<r.length;i++){q=parseInt(r[i].querySelector(".pt-qty").value,10)||0;p=parseFloat(r[i].getAttribute("data-price"))||0;l=r[i].querySelector(".pt-line");l.textContent=q>0?f(q*p):"–";tot+=q>0?q*p:0;}s.textContent=f(tot);}t.addEventListener("input",u);u();})();</script>';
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
