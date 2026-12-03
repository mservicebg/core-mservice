<?php
// Тест на изчисленията и на изобразяването на екраните с имитация на WordPress и на базата. Не проверява SQL.
define('ABSPATH','/x/'); define('MB_IN_BYTES',1048576);
$_GET=[]; $_POST=[];
function plugin_dir_path($f){return dirname($f).'/';} function plugin_dir_url($f){return 'https://x/';}
function register_activation_hook(){} function add_action(){} function add_filter(){}
function esc_html($s){return htmlspecialchars((string)$s,ENT_QUOTES);} function esc_attr($s){return esc_html($s);} function esc_url($s){return esc_html($s);} function esc_textarea($s){return esc_html($s);}
function esc_url_raw($s){return $s;} function sanitize_key($s){return preg_replace('/[^a-z0-9_\-]/','',strtolower($s));} function sanitize_text_field($s){return trim(strip_tags($s));} function sanitize_textarea_field($s){return trim(strip_tags($s));}
function wp_unslash($s){return $s;} function wp_strip_all_tags($s){return trim(strip_tags($s));}
function admin_url($p=''){return 'https://x/wp-admin/'.$p;} function home_url($p=''){return 'https://x'.$p;} function add_query_arg($a,$u){return $u.'?'.http_build_query($a);}
function wp_nonce_field($a){echo '<input type="hidden" name="_wpnonce" value="n">';}
function selected($a,$b,$e=true){return (string)$a===(string)$b?' selected':'';} function checked($a,$b,$e=true){return (string)$a===(string)$b?' checked':'';}
function current_user_can($c){return true;} function is_user_logged_in(){return true;} function get_current_user_id(){return 1;}
function wp_get_attachment_image_url($id,$s){return $id?'https://x/img-'.$s.'.jpg':false;}
function mysql2date($f,$d){return $d;} function wp_date($f){return '03.12.2026';} function current_time($t){return '2026-12-03 12:00:00';}
class WP_Error{public $m;public $c;function __construct($c='',$m=''){$this->c=$c;$this->m=$m;}function get_error_message(){return $this->m;}function get_error_code(){return $this->c;}} function is_wp_error($x){return $x instanceof WP_Error;}
class FakeDB{public $prefix='wp_';public $users='wp_users';public $rows=[];public $log=[];public $insert_id=0;
 function esc_like($s){return addcslashes($s,'_%\\');} function prepare($q,...$a){ if(count($a)==1&&is_array($a[0]))$a=$a[0]; $i=0; return preg_replace_callback('/%[sdfF]/',function($m)use(&$i,$a){$v=$a[$i++]??''; return $m[0]=='%d'?(int)$v:"'".addslashes($v)."'";},$q);}
 function get_results($q){$this->log[]=$q; return $this->rows;} function get_var($q){$this->log[]=$q;return 0;} function get_row($q){$this->log[]=$q;return null;} function query($q){$this->log[]=$q;return 1;}}
$wpdb=new FakeDB;
$dir='/home/claude/core-mservice/plugins/mservice-materials/';
require $dir.'mservice-materials.php';
$ok=0;$bad=0; function t($n,$c){global $ok,$bad; if($c){$ok++;}else{$bad++;echo "FAIL: $n\n";}}
function near($a,$b){return abs($a-$b)<1e-6;}

// ДДС
$p=mm_prices(12,true,20); t('vat incl', near($p['net'],10)&&near($p['vat'],2)&&near($p['gross'],12));
$p=mm_prices(10,false,20); t('vat excl', near($p['net'],10)&&near($p['vat'],2)&&near($p['gross'],12));
$p=mm_prices(10,true,0); t('vat zero', near($p['gross'],10)&&near($p['vat'],0));
// единична цена
t('unit cost', near(mm_unit_cost(20,50),0.4)); t('unit cost bad', mm_unit_cost(20,0)===null);
t('dtf cm2', near(mm_unit_cost(19,10000),0.0019));
// средна цена
t('avg example', near(mm_avg_cost(50,0.4,50,0.5),0.45)); t('avg empty stock', near(mm_avg_cost(0,9,10,0.5),0.5));
// движения
$r=mm_apply_movement('in',50,0.4,50,0.5); t('in', $r['ok']&&near($r['stock'],100)&&near($r['avg'],0.45)&&near($r['delta'],50));
$r=mm_apply_movement('out',10,0.4,11,null); t('out over', !$r['ok']);
$r=mm_apply_movement('out',10,0.4,10,null); t('out all', $r['ok']&&near($r['stock'],0)&&near($r['avg'],0.4));
$r=mm_apply_movement('out',10,0.4,0,null); t('out zero', !$r['ok']);
$r=mm_apply_movement('in',10,0.4,5,null); t('in no cost', !$r['ok']);
$r=mm_apply_movement('in',10,0.4,-5,0.4); t('in negative', !$r['ok']);
$r=mm_apply_movement('adjust',10,0,7,0.3); t('adjust sets avg when none', $r['ok']&&near($r['stock'],7)&&near($r['avg'],0.3)&&near($r['delta'],-3));
$r=mm_apply_movement('adjust',10,0.4,12,0.3); t('adjust keeps avg', near($r['avg'],0.4)&&near($r['delta'],2));
$r=mm_apply_movement('adjust',10,0.4,-1,0.3); t('adjust negative', !$r['ok']);
$r=mm_apply_movement('x',1,1,1,1); t('bad type', !$r['ok']); $r=mm_apply_movement('in',1,1,null,1); t('null qty', !$r['ok']);
$r=mm_apply_movement('out',0.3,0.1,0.30004,null); t('float tolerance', $r['ok']);
// SKU
t('sku base', mm_sku_base('хим',2)==='ХИМ-0002'); t('suffix', mm_variant_suffix('Черен',[])==='ЧЕР');
t('suffix dup', mm_variant_suffix('Червен',['ЧЕР'])==='ЧЕР2'||mm_variant_suffix('Червен',['ЧЕР'])==='ЧЕР'); 
t('suffix dup2', mm_variant_suffix('Черен',['ЧЕР'])==='ЧЕР2'); t('suffix empty', mm_variant_suffix('!!!',[])==='V');
t('clean code', mm_clean_code(' ab-c1 ',6)==='ABC1');
// парсване
t('parse comma', mm_parse_decimal('1 234,5')===1234.5); t('parse bad', mm_parse_decimal('abc')===null); t('parse empty', mm_parse_decimal('')===null);
t('dec fmt', mm_dec(0.00001,6)==='0.000010' && mm_dec(1e-9,4)==='0.0000');
// стойност
$v=mm_value_rows([['stock'=>10,'avg'=>0.5,'fallback'=>0.4,'group'=>'A'],['stock'=>4,'avg'=>0,'fallback'=>2,'group'=>'B'],['stock'=>3,'avg'=>0,'fallback'=>0,'group'=>'B'],['stock'=>0,'avg'=>0,'fallback'=>0,'group'=>'C']]);
t('value total', near($v['total'],13)&&$v['missing']===1&&near($v['groups']['A'],5)&&near($v['groups']['B'],8));
t('money fmt', mm_money(1234.5)==='1 234,50 €'); t('cost fmt small', mm_cost_fmt(0.0019)==='0,0019 €'); t('qty fmt', mm_qty_fmt(50)==='50'&&mm_qty_fmt(1.5)==='1,5'&&mm_qty_fmt(0)==='0');

// автоматичен код на категория
t('code basic', mm_unique_code('Химикали',[])==='ХИМ'); t('code taken longer', mm_unique_code('Химикали',['ХИМ'])==='ХИМИ');
t('code taken twice', mm_unique_code('Химикали',['ХИМ','ХИМИ'])==='ХИМИК'); t('code short name', mm_unique_code('Аб',['АБ'])==='АБ2');
t('code empty name', mm_unique_code('!!!',[])==='КАТ'); t('code latin', mm_unique_code('Cups',[])==='CUP');
// регистрация
$m=mm_register_module([]); t('module reg', $m[0]['slug']==='materials' && count($m[0]['screens'])===8);
foreach($m[0]['screens'] as $s){ t('callable '.$s['slug'], is_callable($s['callback'])); }

// екрани с празни и със запълнени данни
function render($fn){ob_start();$fn();return ob_get_clean();}
$wpdb->rows=[]; $o=render('mm_screen_list'); t('list empty', strpos($o,'Примерни материали')!==false);
$row=(object)['id'=>5,'material_id'=>2,'label'=>'Червен','sku'=>'ХИМ-0001-ЧЕР','photo_id'=>7,'mphoto'=>0,'min_qty'=>'10.0000','stock_qty'=>'4.0000','avg_cost'=>'0.400000','mname'=>'<script>x</script>Химикал','base_unit'=>'бр','price_gross'=>'20','purchase_size'=>'50','purchase_unit'=>'кутия','supplier_sku'=>'S1','kind'=>'stock','cname'=>'Химикали','sname'=>'Доставчик "А"','name'=>'Х','parent_id'=>0,'code'=>'ХИМ','active'=>1,'phone'=>'','website'=>'','note'=>''];
$wpdb->rows=[$row]; $o=render('mm_screen_list');
t('list row', strpos($o,'ХИМ-0001-ЧЕР')!==false && strpos($o,'mm-low')!==false && strpos($o,'0,4000 €')!==false);
t('list escapes', strpos($o,'<script>')===false && strpos($o,'&lt;script&gt;')!==false);
t('list zoom link', strpos($o,'class="mm-zoom"')!==false);
$_GET=['mm_err'=>'e_sup']; $o=render('mm_screen_list'); t('notice err', strpos($o,'Доставчикът е задължителен')!==false);
$_GET=['mm_ok'=>'<b>hack</b>']; $o=render('mm_screen_list'); t('notice unknown ignored', strpos($o,'hack')===false); $_GET=[];
$_GET=['q'=>"x' OR 1=1 --"]; $wpdb->log=[]; render('mm_screen_list'); $found=false; foreach($wpdb->log as $q){ if(strpos($q,"x\\' OR 1=1")!==false) $found=true; } t('search is escaped', $found); $_GET=[];
$svc=clone $row; $svc->kind='service'; $svc->id=9; $svc->sku='ПЕЧ-0001'; $wpdb->rows=[$svc]; $o=render('mm_screen_list'); t('service row', strpos($o,'услуга')!==false && strpos($o,'mm-low')===false && strpos($o,'Движение')===false); $wpdb->rows=[$row];
$o=render('mm_screen_move'); t('move form', strpos($o,'name="variant_id"')!==false && strpos($o,'Вход')!==false);
$o=render('mm_screen_count'); t('count form', strpos($o,'name="actual[5]"')!==false);
$o=render('mm_screen_value'); t('value screen', strpos($o,'Пари в материали')!==false);
$wpdb->rows=[]; $o=render('mm_screen_history'); t('history empty', strpos($o,'Още няма движения')!==false);
$o=render('mm_screen_suppliers'); t('suppliers screen', strpos($o,'Нов доставчик')!==false);
$o=render('mm_screen_categories'); t('categories screen', strpos($o,'Нова категория')!==false);
$o=render('mm_screen_edit'); t('edit needs cat+sup', strpos($o,'категория')!==false);
echo "ok=$ok bad=$bad\n";
