<?php
/**
 * Инвентаризация със сканиране: скенер (или камера) чете етикетите, по избор се въвежда брой за кутия/пачка,
 * след това се показва отчет за разликите и се записват само отметнатите като корекции.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_post_mm_scan_review', 'mm_handle_scan_review' );
add_action( 'admin_post_mm_scan_apply', 'mm_handle_scan_apply' );

/** Код (MM000123, SKU, код на доставчика) -> вариант, с текущото количество. */
function mm_scan_catalog() {
	$out = array();
	foreach ( mm_get_variant_rows( array( 'kind' => 'stock' ), 5000 ) as $r ) {
		$item = array(
			'id'      => (int) $r->id,
			'name'    => (string) $r->mname,
			'variant' => (string) $r->label,
			'sku'     => (string) $r->sku,
			'unit'    => (string) $r->base_unit,
			'stock'   => (float) $r->stock_qty,
		);
		$keys = array( 'MM' . str_pad( (string) (int) $r->id, 6, '0', STR_PAD_LEFT ), (string) $r->sku, (string) $r->supplier_code );
		foreach ( $keys as $k ) {
			$k = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( trim( $k ), 'UTF-8' ) : strtoupper( trim( $k ) );
			if ( '' !== $k && ! isset( $out[ $k ] ) ) {
				$out[ $k ] = $item;
			}
		}
	}
	return $out;
}

function mm_scan_messages() {
	return array(
		'e_scan_empty' => 'Няма сканирани артикули.',
		'e_scan_gone'  => 'Прегледът е изтекъл или вече е записан. Започни ново сканиране.',
		'e_scan_none'  => 'Няма отметнати разлики за записване.',
	);
}

function mm_screen_scancount() {
	mm_notice();
	foreach ( mm_scan_messages() as $code => $txt ) {
		if ( mm_get( 'mm_err' ) === $code ) {
			echo '<div class="mfd-alert mfd-alert-err" role="alert">' . esc_html( $txt ) . '</div>';
		}
	}
	$tok = sanitize_key( (string) mm_get( 'mm_tok', '' ) );
	if ( '' !== $tok ) {
		mm_scan_render_review( $tok );
		return;
	}
	$cat = mm_scan_catalog();
	if ( ! $cat ) {
		echo '<div class="mfd-empty"><p>Няма материали за броене.</p></div>';
		return;
	}
	echo '<p class="mm-hint">Сканирай етикета на кутията/пачката/артикула. След всяко сканиране въведи колко бройки има в нея и натисни Enter (предпълва се последното количество за същия артикул, така че за еднакви кутии само сканираш и натискаш Enter). Непознат код дава звук. Броенето се пази в браузъра, така че можеш да спреш и да продължиш.</p>';
	echo '<div class="mm-co"><label>Скенер / код<input class="mfd-field" id="mm-sc-code" autocomplete="off" autofocus placeholder="Сканирай или напиши код и Enter"></label>';
	echo '<div id="mm-sc-cur" class="mm-hint" aria-live="polite"></div>';
	echo '<label id="mm-sc-qwrap" style="display:none">Бройки в тази кутия/пачка<input class="mfd-field mm-narrow" id="mm-sc-qty" inputmode="decimal"></label><div id="mm-sc-msg" class="mm-err-txt" role="status"></div></div>';
	echo '<table class="mfd-table mm-table mm-list" id="mm-sc-tbl"><thead><tr><th>Артикул</th><th class="num">Преброено</th><th class="num">В системата</th><th class="num">Разлика</th><th></th></tr></thead><tbody></tbody></table>';
	echo '<form method="post" id="mm-sc-form" class="mm-form" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="mm_scan_review">';
	wp_nonce_field( 'mm_scan_review' );
	echo '<div id="mm-sc-fields"></div><button class="mfd-btn" type="submit" id="mm-sc-done">Приключи и виж разликите</button> <button class="mfd-btn mm-alt" type="button" id="mm-sc-clear">Изчисти всичко</button></form>';
	echo '<script>window.MM_SC=' . wp_json_encode( $cat ) . ';</script><script>' . mm_scan_js() . '</script>';
}

function mm_scan_js() {
	return <<<'JS'
(function(){
var C=window.MM_SC||{},K='mm_scan_v1',S={e:[]},cur=null,last={};
var code=document.getElementById('mm-sc-code'),qty=document.getElementById('mm-sc-qty'),qw=document.getElementById('mm-sc-qwrap'),msg=document.getElementById('mm-sc-msg'),curE=document.getElementById('mm-sc-cur'),tb=document.querySelector('#mm-sc-tbl tbody'),ff=document.getElementById('mm-sc-fields');
function load(){try{var v=localStorage.getItem(K);if(v){S=JSON.parse(v)||{e:[]};}}catch(x){}if(!S.e)S.e=[];}
function save(){try{localStorage.setItem(K,JSON.stringify(S));}catch(x){}}
function beep(){try{var a=new (window.AudioContext||window.webkitAudioContext)(),o=a.createOscillator();o.frequency.value=220;o.connect(a.destination);o.start();setTimeout(function(){o.stop();a.close();},250);}catch(x){}}
function num(s){s=String(s).replace(/\s/g,'').replace(',','.');var n=parseFloat(s);return isFinite(n)?n:NaN;}
function fmt(n){return (Math.round(n*10000)/10000).toString().replace('.',',');}
function byId(){var m={},k;for(k in C){m[C[k].id]=C[k];}return m;}
function render(){var ids=byId(),tot={},i,e,h='';for(i=0;i<S.e.length;i++){e=S.e[i];tot[e.v]=(tot[e.v]||0)+e.q;}
Object.keys(tot).forEach(function(v){var it=ids[v];if(!it)return;var d=tot[v]-it.stock,t=d<0?'<span class="mm-lowtag">липсват '+fmt(-d)+'</span>':(d>0?'излишък '+fmt(d):'съвпада');
h+='<tr><td><div class="mm-title">'+esc(it.name)+(it.variant?' <span class="mm-var">'+esc(it.variant)+'</span>':'')+'</div><div class="mm-meta"><span class="mfd-badge">'+esc(it.sku)+'</span></div></td><td class="num"><strong>'+fmt(tot[v])+'</strong> '+esc(it.unit)+'</td><td class="num">'+fmt(it.stock)+'</td><td class="num">'+t+'</td><td><button type="button" class="mm-pill" data-undo="'+v+'">Върни последното</button></td></tr>';});
tb.innerHTML=h||'<tr><td colspan="5" class="mm-hint">Още няма сканирани артикули.</td></tr>';}
function fixKey(k){if(C[k])return k;var P={'А':'A','Б':'B','Ц':'C','Д':'D','Е':'E','Ф':'F','Г':'G','Х':'H','И':'I','Й':'J','К':'K','Л':'L','М':'M','Н':'N','О':'O','П':'P','Я':'Q','Р':'R','С':'S','Т':'T','У':'U','Ж':'V','В':'W','Ь':'X','Ъ':'Y','З':'Z','Ч':'4','Ш':'[','Щ':']'};var t=k.replace(/[А-Я]/g,function(c){return P[c]||c;});return C[t]?t:k;}
function esc(s){return String(s).replace(/[&<>"]/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c];});}
function ask(it){cur=it;curE.textContent=it.name+(it.variant?' · '+it.variant:'')+' ('+it.sku+') — в системата: '+fmt(it.stock)+' '+it.unit;qw.style.display='';qty.value=last[it.id]!==undefined?String(last[it.id]).replace('.',','):'1';qty.focus();qty.select();}
function done(){cur=null;qw.style.display='none';curE.textContent='';code.value='';code.focus();}
code.addEventListener('keydown',function(ev){if(ev.key!=='Enter')return;ev.preventDefault();var k=fixKey(code.value.trim().toUpperCase());if(!k)return;msg.textContent='';var it=C[k];if(!it){beep();msg.textContent='Непознат код: '+k;code.value='';return;}code.value='';ask(it);});
qty.addEventListener('keydown',function(ev){if(ev.key==='Escape'){done();return;}if(ev.key!=='Enter')return;ev.preventDefault();var q=num(qty.value);if(!cur||!(q>0)){beep();msg.textContent='Въведи количество над 0.';return;}msg.textContent='';S.e.push({v:cur.id,q:q});last[cur.id]=q;save();render();done();});
tb.addEventListener('click',function(ev){var b=ev.target.closest?ev.target.closest('[data-undo]'):null;if(!b)return;var v=parseInt(b.getAttribute('data-undo'),10),i;for(i=S.e.length-1;i>=0;i--){if(S.e[i].v===v){S.e.splice(i,1);break;}}save();render();code.focus();});
document.getElementById('mm-sc-clear').addEventListener('click',function(){if(S.e.length&&!window.confirm('Да се изчисти цялото броене?'))return;S.e=[];save();render();code.focus();});
document.getElementById('mm-sc-form').addEventListener('submit',function(ev){var tot={},i,h='';for(i=0;i<S.e.length;i++){tot[S.e[i].v]=(tot[S.e[i].v]||0)+S.e[i].q;}Object.keys(tot).forEach(function(v){h+='<input type="hidden" name="cnt['+v+']" value="'+tot[v]+'">';});ff.innerHTML=h;if(!h){ev.preventDefault();msg.textContent='Още няма сканирани артикули.';}else{try{localStorage.removeItem(K);}catch(x){}}});
load();render();code.focus();
})();
JS;
}

function mm_handle_scan_review() {
	mm_guard( 'mm_scan_review', 'manage_options', 'scancount' );
	$cnt = array();
	foreach ( (array) mm_post( 'cnt', array() ) as $vid => $val ) {
		$q = mm_parse_decimal( is_scalar( $val ) ? (string) $val : '' );
		if ( null !== $q && $q >= 0 && (int) $vid > 0 ) {
			$cnt[ (int) $vid ] = $q;
		}
	}
	if ( ! $cnt ) {
		mm_back( 'scancount', 'e_scan_empty' );
	}
	$tok = strtolower( wp_generate_password( 20, false, false ) );
	set_transient( 'mm_scn_' . $tok, array( 'uid' => get_current_user_id(), 'cnt' => $cnt ), HOUR_IN_SECONDS );
	mm_back( 'scancount', 'review', array( 'mm_tok' => $tok ) );
}

function mm_scan_diff_text( $d, $unit ) {
	if ( abs( $d ) < 0.00005 ) {
		return 'съвпада';
	}
	return ( $d < 0 ? 'липсват ' : 'излишък ' ) . mm_qty_fmt( abs( $d ) ) . ' ' . $unit;
}

function mm_scan_render_review( $tok ) {
	$st = get_transient( 'mm_scn_' . $tok );
	if ( ! is_array( $st ) || (int) $st['uid'] !== get_current_user_id() ) {
		echo '<div class="mfd-alert mfd-alert-err">' . esc_html( mm_scan_messages()['e_scan_gone'] ) . '</div>';
		return;
	}
	$rows = array();
	foreach ( mm_get_variant_rows( array( 'kind' => 'stock' ), 5000 ) as $r ) {
		$rows[ (int) $r->id ] = $r;
	}
	$diff = array();
	$same = array();
	$none = array();
	foreach ( $rows as $vid => $r ) {
		if ( isset( $st['cnt'][ $vid ] ) ) {
			$d = $st['cnt'][ $vid ] - (float) $r->stock_qty;
			if ( abs( $d ) < 0.00005 ) {
				$same[] = $r;
			} else {
				$diff[] = array( $r, $d );
			}
		} elseif ( (float) $r->stock_qty > 0 ) {
			$none[] = $r;
		}
	}
	$name = function ( $r ) {
		return $r->mname . ( '' !== $r->label ? ' · ' . $r->label : '' );
	};
	echo '<h2 class="mm-h2">Отчет за разликите</h2>';
	echo '<p class="mm-hint">Сканирани артикули: ' . count( $st['cnt'] ) . ' · разлики: ' . count( $diff ) . ' · съвпадат: ' . count( $same ) . ' · неброени (с наличност): ' . count( $none ) . '. Записват се само отметнатите, като корекции „Инвентаризация“.</p>';
	echo '<form method="post" class="mm-form" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="mm_scan_apply"><input type="hidden" name="tok" value="' . esc_attr( $tok ) . '">';
	wp_nonce_field( 'mm_scan_apply' );
	if ( $diff ) {
		usort( $diff, function ( $a, $b ) {
			return $a[1] <=> $b[1];
		} );
		echo '<h3 class="mm-h2">Разлики</h3><table class="mfd-table mm-table"><thead><tr><th>Запиши</th><th>Артикул</th><th class="num">В системата</th><th class="num">Преброено</th><th>Разлика</th></tr></thead><tbody>';
		foreach ( $diff as $x ) {
			list( $r, $d ) = $x;
			echo '<tr><td><input type="checkbox" name="apply[' . (int) $r->id . ']" value="1" checked aria-label="Запиши"></td><td>' . esc_html( $name( $r ) ) . ' <span class="mfd-badge">' . esc_html( $r->sku ) . '</span></td><td class="num">' . esc_html( mm_qty_fmt( $r->stock_qty ) ) . '</td><td class="num">' . esc_html( mm_qty_fmt( $st['cnt'][ (int) $r->id ] ) ) . '</td><td' . ( $d < 0 ? ' class="mm-lowtag"' : '' ) . '>' . esc_html( mm_scan_diff_text( $d, $r->base_unit ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
	if ( $none ) {
		echo '<h3 class="mm-h2">Неброени (не са сканирани)</h3><p class="mm-hint">Не се записват, освен ако ги отметнеш: тогава наличността им става 0. Отметни само ако си сигурен, че си обходил всичко.</p><p><button type="button" class="mfd-btn mm-alt" id="mm-none-all">Отметни всички неброени</button></p><table class="mfd-table mm-table" id="mm-none-tbl"><thead><tr><th>Нулирай</th><th>Артикул</th><th class="num">В системата</th></tr></thead><tbody>';
		foreach ( $none as $r ) {
			echo '<tr><td><input type="checkbox" name="zero[' . (int) $r->id . ']" value="1" aria-label="Нулирай"></td><td>' . esc_html( $name( $r ) ) . ' <span class="mfd-badge">' . esc_html( $r->sku ) . '</span></td><td class="num">' . esc_html( mm_qty_fmt( $r->stock_qty ) . ' ' . $r->base_unit ) . '</td></tr>';
		}
		echo '</tbody></table><script>document.getElementById("mm-none-all").addEventListener("click",function(){var c=document.querySelectorAll("#mm-none-tbl input[type=checkbox]"),i;for(i=0;i<c.length;i++){c[i].checked=true;}});</script>';
	}
	if ( $same ) {
		echo '<details><summary>Съвпадат (' . count( $same ) . ')</summary><ul>';
		foreach ( $same as $r ) {
			echo '<li>' . esc_html( $name( $r ) . ' – ' . mm_qty_fmt( $r->stock_qty ) . ' ' . $r->base_unit ) . '</li>';
		}
		echo '</ul></details>';
	}
	echo '<p><button class="mfd-btn" type="submit">Запиши отметнатите</button> <a class="mfd-btn mm-alt" href="' . esc_url( mm_url( 'scancount' ) ) . '">Назад към сканирането</a></p></form>';
}

function mm_handle_scan_apply() {
	mm_guard( 'mm_scan_apply', 'manage_options', 'scancount' );
	$tok = sanitize_key( (string) mm_post( 'tok', '' ) );
	$st  = get_transient( 'mm_scn_' . $tok );
	if ( ! is_array( $st ) || (int) $st['uid'] !== get_current_user_id() ) {
		mm_back( 'scancount', 'e_scan_gone' );
	}
	$note = 'Инвентаризация със сканиране ' . wp_date( 'd.m.Y' );
	$n    = 0;
	$sel  = array();
	foreach ( (array) mm_post( 'apply', array() ) as $vid => $on ) {
		if ( isset( $st['cnt'][ (int) $vid ] ) ) {
			$sel[ (int) $vid ] = (float) $st['cnt'][ (int) $vid ];
		}
	}
	foreach ( (array) mm_post( 'zero', array() ) as $vid => $on ) {
		if ( ! isset( $st['cnt'][ (int) $vid ] ) ) {
			$sel[ (int) $vid ] = 0.0;
		}
	}
	foreach ( $sel as $vid => $q ) {
		$vr = mm_get_variant_rows( array( 'id' => (int) $vid, 'kind' => 'stock' ), 1 );
		if ( ! $vr || abs( (float) $vr[0]->stock_qty - $q ) < 0.00005 ) {
			continue;
		}
		$r = mm_record_movement( (int) $vid, 'adjust', $q, mm_row_fallback_cost( $vr[0] ), array( 'source' => 'count', 'note' => $note ) );
		if ( ! is_wp_error( $r ) ) {
			$n++;
		}
	}
	if ( ! $n ) {
		mm_back( 'scancount', 'e_scan_none', array( 'mm_tok' => $tok ) );
	}
	delete_transient( 'mm_scn_' . $tok );
	mm_back( 'count', 'counted' );
}
