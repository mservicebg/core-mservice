<?php
// Тест на Продажби с памет вместо MySQL и имитация на Материали/Продукция/Финанси. НЕ проверява истински SQL.
define('ABSPATH','/x/');
$_GET=[];$_POST=[];$OPT=[];
function plugin_dir_path($f){return dirname($f).'/';} function plugin_dir_url($f){return 'https://x/';}
function register_activation_hook(){} function add_action(){} function add_filter(){} function apply_filters($h,$v){return $v;}
function get_option($k,$d=false){global $OPT;return $OPT[$k]??$d;} function update_option($k,$v){global $OPT;$OPT[$k]=$v;}
function esc_html($s){return htmlspecialchars((string)$s,ENT_QUOTES);} function esc_attr($s){return esc_html($s);} function esc_url($s){return esc_html($s);}
function sanitize_key($s){return preg_replace('/[^a-z0-9_\-]/','',strtolower((string)$s));} function sanitize_text_field($s){return trim(strip_tags((string)$s));} function wp_unslash($s){return $s;}
function admin_url($p=''){return 'https://x/wp-admin/'.$p;} function home_url($p=''){return 'https://x'.$p;} function add_query_arg($a,$u){return $u.'?'.http_build_query($a);}
function wp_nonce_field($a){echo '<input type="hidden" name="_wpnonce" value="n">';} function check_admin_referer($a){}
function is_user_logged_in(){return true;} function current_user_can($c){return true;} function get_current_user_id(){return 1;} function current_time($t){return '2026-12-06 10:00:00';}
function wp_date($f){return $f==='Y-m'?'2026-12':'2026-12-06';} function mysql2date($f,$d){return $d;} function selected($a,$b,$e=true){return $a==$b?' selected':'';} function checked($a,$b,$e=true){return $a==$b?' checked':'';}
function is_wp_error($x){return $x instanceof WP_Error;} class WP_Error{public $m;function __construct($c='',$m=''){$this->m=$m;}}
class RedirectEx extends Exception{public $url;} function wp_safe_redirect($u){$e=new RedirectEx($u);$e->url=$u;throw $e;}
function dbDelta($s){} function get_query_var($k){return '';} function wp_enqueue_style(){}
// --- имитация на Продукция
function pr_table($n){return 'wp_pr_'.$n;}
$PRODUCTS=[1=>(object)['id'=>1,'name'=>'Чаша с гравиране','brand'=>'Euforia','final_price'=>'12.00'],2=>(object)['id'=>2,'name'=>'Празен','brand'=>'','final_price'=>null],3=>(object)['id'=>3,'name'=>'Комплект','brand'=>'Brandero','final_price'=>'30.00']];
$LINES=[1=>[(object)['kind'=>'variant','ref_id'=>10,'qty'=>1,'label'=>'','rate'=>0],(object)['kind'=>'pers','ref_id'=>7,'qty'=>1,'label'=>'','rate'=>0],(object)['kind'=>'labor','ref_id'=>0,'qty'=>30,'label'=>'Опаковане','rate'=>12]],2=>[],3=>[(object)['kind'=>'product','ref_id'=>1,'qty'=>2,'label'=>'','rate'=>0],(object)['kind'=>'variant','ref_id'=>11,'qty'=>1,'label'=>'','rate'=>0]]];
$PERS=[7=>[(object)['variant_id'=>12,'qty'=>0.5],(object)['variant_id'=>10,'qty'=>1]]];
function pr_product_lines($id){global $LINES;return $LINES[$id]??[];} function pr_pers_lines($id){global $PERS;return $PERS[$id]??[];}
$VAR=[10=>['name'=>'Чаша бяла','kind'=>'stock','cost'=>2.0,'stock'=>10.0],11=>['name'=>'Кутия','kind'=>'stock','cost'=>0.5,'stock'=>1.0],12=>['name'=>'Лак','kind'=>'stock','cost'=>0.2,'stock'=>3.0],13=>['name'=>'Услуга гравиране','kind'=>'service','cost'=>1.0,'stock'=>0.0]];
function pr_variant_info($v){global $VAR;if(!isset($VAR[$v]))return null;return ['id'=>$v,'name'=>$VAR[$v]['name'],'sku'=>'','unit'=>'бр','kind'=>$VAR[$v]['kind'],'cost'=>$VAR[$v]['cost'],'missing'=>$VAR[$v]['cost']<=0];}
function pr_product_breakdown($id){return [[],10.0,0];} function pr_ceil($v){return ceil($v*100)/100;}
// --- имитация на Материали
$MOVES=[];$MOVE_FAIL=null;
function mm_get_variant_rows($f,$l){global $VAR,$SELLP;if(isset($f['id']))return isset($VAR[$f['id']])?[(object)['stock_qty'=>$VAR[$f['id']]['stock']]]:[];$o=[];foreach($VAR as $id=>$v)if(($v['kind']??'')==='stock'&&isset($SELLP[$id]))$o[]=(object)['id'=>$id,'mname'=>$v['name'],'label'=>'','stock_qty'=>$v['stock'],'sell_price'=>$SELLP[$id]];return $o;}
function mm_row_sell_price($r){return isset($r->sell_price)&&$r->sell_price>0?(float)$r->sell_price:null;}
function mm_variant_sell_price($v){global $SELLP;return $SELLP[$v]??null;}
$SELLP=[];
function mm_record_movement($vid,$type,$qty,$cost,$meta=[]){global $VAR,$MOVES,$MOVE_FAIL;if($MOVE_FAIL===$vid)return new WP_Error('x','fail');if($type==='out'){if($qty>$VAR[$vid]['stock']+0.00005)return new WP_Error('x','short');$VAR[$vid]['stock']-=$qty;}else{$VAR[$vid]['stock']+=$qty;}$MOVES[]=[$vid,$type,round($qty,4),$meta['source']??'',$meta['doc_ref']??''];return count($MOVES);}
function mm_money($v){return number_format((float)$v,2,',',' ').' €';}
// --- имитация на Финанси
$FIN=[];$FIN_FAIL=false;function mf_record_entry($a){global $FIN,$FIN_FAIL;if($FIN_FAIL)return new WP_Error('mf','x');$FIN[]=$a;return count($FIN);}
// --- памет вместо MySQL (само заявките на този плъгин)
class MemDB{public $prefix='wp_';public $insert_id=0;public $t=['sales'=>[],'sale_items'=>[]];
 function get_charset_collate(){return '';} function prepare($q,...$a){if(count($a)==1&&is_array($a[0]))$a=$a[0];$i=0;return preg_replace_callback('/%[sdf]/',function($m)use(&$i,$a){$v=$a[$i++]??'';return $m[0]=='%d'?(int)$v:"'".addslashes($v)."'";},$q);}
 function insert($tb,$d){$n=preg_replace('/^wp_sa_/','',$tb);$this->insert_id=count($this->t[$n])?max(array_keys($this->t[$n]))+1:1;$this->t[$n][$this->insert_id]=(object)($d+['id'=>$this->insert_id]);return 1;}
 function update($tb,$d,$w){$n=preg_replace('/^wp_sa_/','',$tb);foreach($this->t[$n] as $r)if($r->id==$w['id'])foreach($d as $k=>$v)$r->$k=$v;return 1;}
 function delete($tb,$w){$n=preg_replace('/^wp_sa_/','',$tb);foreach($this->t[$n] as $k=>$r){foreach($w as $c=>$v)if($r->$c==$v){unset($this->t[$n][$k]);break;}}return 1;}
 function get_row($q){global $PRODUCTS;if(preg_match('/FROM wp_pr_products WHERE id=(\d+)/',$q,$m))return $PRODUCTS[$m[1]]??null;if(preg_match('/FROM wp_sa_sales WHERE id=(\d+)/',$q,$m))return $this->t['sales'][$m[1]]??null;return null;}
 function get_results($q){global $PRODUCTS;if(strpos($q,'FROM wp_pr_products')!==false)return array_values($PRODUCTS);if(preg_match('/FROM wp_sa_sale_items WHERE sale_id=(\d+)/',$q,$m))return array_values(array_filter($this->t['sale_items'],function($r)use($m){return $r->sale_id==$m[1];}));if(preg_match("/FROM wp_sa_sales WHERE sold_at >= '([^']+)' AND sold_at < '([^']+)'/",$q,$m))return array_values(array_filter($this->t['sales'],function($r)use($m){return $r->sold_at>=$m[1]&&$r->sold_at<$m[2];}));return [];}}
$wpdb=new MemDB;
$d=__DIR__.'/../plugins/mservice-sales/';
require $d.'mservice-sales.php';
$ok=0;$bad=0;function t($n,$c){global $ok,$bad;if($c)$ok++;else{$bad++;echo "FAIL: $n\n";}}
$NORC=false;function post($a,$f){global $_POST,$NORC;if(!$NORC&&in_array($a,['sell','sellmat'],true)&&!isset($f['receipt']))$f['receipt']='yes';$_POST=$f;try{$f2='sa_handle_'.$a;$f2();}catch(RedirectEx $e){return $e->url;}return 'NOREDIRECT';}
function reset_state(){global $wpdb,$VAR,$MOVES,$FIN,$MOVE_FAIL,$FIN_FAIL,$OPT;$wpdb->t=['sales'=>[],'sale_items'=>[]];$MOVES=[];$FIN=[];$MOVE_FAIL=null;$FIN_FAIL=false;$OPT=[];$VAR[10]['stock']=10.0;$VAR[11]['stock']=1.0;$VAR[12]['stock']=3.0;}

// --- план
$p=sa_plan(1,2);
t('plan: direct + personalization materials merged (variant 10: 2 + 2)',abs(array_values(array_filter($p['items'],function($i){return $i['variant_id']===10;}))[0]['need']-4.0)<1e-9);
t('plan: lacquer 0.5 x 2 = 1',abs(array_values(array_filter($p['items'],function($i){return $i['variant_id']===12;}))[0]['need']-1.0)<1e-9);
t('plan: labour 30 min x 12/h x 2 = 12',abs($p['labor_cost']-12.0)<1e-6);
t('plan: materials cost = 4x2.0 + 1x0.2',abs($p['materials_cost']-8.2)<1e-6&&abs($p['cost']-20.2)<1e-6);
$k=sa_plan(3,1);
t('kit: nested product multiplied (2 x cup stuff -> variant 10 = 4)',abs(array_values(array_filter($k['items'],function($i){return $i['variant_id']===10;}))[0]['need']-4.0)<1e-9);
t('plan: shortage detected (box stock 1, kit needs... ok) and cup stock 10',count($k['short'])===0);
$k2=sa_plan(3,3);
t('plan: kit x3 -> cups need 12 > stock 10 -> short',count($k2['short'])>=1&&$k2['short'][0]['variant_id']===10);

// --- продажба
reset_state();
$u=post('sell',['product_id'=>'1','qty'=>'2','price'=>'12,50','sold_at'=>'2026-12-06','channel'=>'Euforia']);
t('sale ok redirect',strpos($u,'sa_ok=sold')!==false);
$s=reset($wpdb->t['sales']);
t('sale row: revenue 25, cost 20.2, profit 4.8',abs($s->revenue-25)<1e-6&&abs($s->cost_total-20.2)<1e-6&&abs($s->profit-4.8)<1e-6&&$s->status==='ok'&&$s->brand==='Euforia');
t('stock deducted: cups 10->6, lacquer 3->2',abs($VAR[10]['stock']-6)<1e-6&&abs($VAR[12]['stock']-2)<1e-6);
t('movements marked as sale with doc ref',count($MOVES)===2&&$MOVES[0][3]==='sale'&&$MOVES[0][4]==='ПР-1');
t('finance income only (no cost expense by default)',count($FIN)===1&&$FIN[0]['type']==='income'&&abs($FIN[0]['amount']-25)<1e-6&&$FIN[0]['source_ref']==='sale-1'&&$FIN[0]['date']==='2026-12-06');
t('items stored incl. labour',count($wpdb->t['sale_items'])===3);

reset_state();$OPT['sa_cost_expense']='1';
post('sell',['product_id'=>'1','qty'=>'1','price'=>'','sold_at'=>'']);
$s=reset($wpdb->t['sales']);
t('empty price -> product final price 12.00; empty date -> today',abs($s->unit_price-12)<1e-6&&$s->sold_at==='2026-12-06');
t('setting on: also cost expense',count($FIN)===2&&$FIN[1]['type']==='expense'&&$FIN[1]['source_ref']==='salecost-1'&&abs($FIN[1]['amount']-10.1)<1e-6&&(int)$s->cost_booked===1);

reset_state();
$u=post('sell',['product_id'=>'3','qty'=>'3','price'=>'30']);
t('not enough stock -> refused, nothing written',strpos($u,'sa_err=e_short')!==false&&strpos($u,'miss=')!==false&&!$wpdb->t['sales']&&!$MOVES&&!$FIN);
$u=post('sell',['product_id'=>'3','qty'=>'3','price'=>'30','allow_short'=>'1']);
t('allow_short -> sells, deducts only available',strpos($u,'sa_ok=sold')!==false&&abs($VAR[10]['stock'])<1e-6&&abs($VAR[11]['stock'])<1e-6&&count($FIN)===1);
$items=array_values(array_filter($wpdb->t['sale_items'],function($i){return $i->variant_id==10;}));
t('allow_short: deducted 10 of needed 12',abs($items[0]->deducted-10)<1e-6&&abs($items[0]->need-12)<1e-6);

reset_state();
t('empty product refused',strpos(post('sell',['product_id'=>'2','qty'=>'1','price'=>'5']),'e_empty')!==false);
t('no price anywhere refused',strpos(post('sell',['product_id'=>'2','qty'=>'1']),'e_')!==false);
t('bad qty refused',strpos(post('sell',['product_id'=>'1','qty'=>'0','price'=>'5']),'e_qty')!==false);
t('unknown product refused',strpos(post('sell',['product_id'=>'99','qty'=>'1','price'=>'5']),'e_product')!==false);
t('bad date refused',strpos(post('sell',['product_id'=>'1','qty'=>'1','price'=>'5','sold_at'=>'06.12.2026']),'e_nopast')!==false);
t('nothing written by refusals',!$wpdb->t['sales']&&!$MOVES&&!$FIN);

reset_state();$MOVE_FAIL=12;
$u=post('sell',['product_id'=>'1','qty'=>'1','price'=>'12']);
t('move failure mid-way: rolled back (stock restored, no sale, no finance)',strpos($u,'e_move')!==false&&!$wpdb->t['sales']&&!$FIN&&abs($VAR[10]['stock']-10)<1e-6);
reset_state();$FIN_FAIL=true;
$u=post('sell',['product_id'=>'1','qty'=>'1','price'=>'12']);
t('finance failure: stock returned, sale removed',strpos($u,'e_fin')!==false&&!$wpdb->t['sales']&&!$wpdb->t['sale_items']&&abs($VAR[10]['stock']-10)<1e-6&&abs($VAR[12]['stock']-3)<1e-6);

// --- анулиране
reset_state();$OPT['sa_cost_expense']='1';
post('sell',['product_id'=>'1','qty'=>'2','price'=>'12.50']);
$u=post('void',['sale_id'=>'1']);
t('void needs confirmation',strpos($u,'e_nosale')!==false&&reset($wpdb->t['sales'])->status==='ok');
$u=post('void',['sale_id'=>'1','confirm'=>'1']);
t('void ok: stock restored',strpos($u,'sa_ok=voided')!==false&&abs($VAR[10]['stock']-10)<1e-6&&abs($VAR[12]['stock']-3)<1e-6&&reset($wpdb->t['sales'])->status==='void');
$cats=array_column($FIN,'category');
t('void: finance reversal entries (expense revenue + income cost)',in_array('Сторно продажба',$cats,true)&&in_array('Сторно себестойност',$cats,true));
t('void twice refused',strpos(post('void',['sale_id'=>'1','confirm'=>'1']),'e_already')!==false);

// --- екрани
reset_state();post('sell',['product_id'=>'1','qty'=>'2','price'=>'12.50']);
$_GET=['m'=>'2026-12'];ob_start();sa_screen_list();$h=ob_get_clean();
t('list shows totals and the sale',strpos($h,'Чаша с гравиране')!==false&&strpos($h,'25,00 €')!==false&&strpos($h,'4,80 €')!==false&&strpos($h,'Настройки')!==false);
$_GET=['m'=>'2026-11'];ob_start();sa_screen_list();$h=ob_get_clean();t('list: other month empty',strpos($h,'Няма продажби')!==false);
$_GET=['id'=>'1'];ob_start();sa_screen_sale();$h=ob_get_clean();t('detail shows items and void button',strpos($h,'Чаша бяла')!==false&&strpos($h,'Опаковане')!==false&&strpos($h,'Анулирай продажбата')!==false);
$_GET=[];ob_start();sa_screen_sell();$h=ob_get_clean();t('sell form lists products with price and cost',strpos($h,'Чаша с гравиране')!==false&&strpos($h,'цена 12,00 €')!==false&&strpos($h,'себестойност')!==false);
$_GET=['product'=>'3','qty'=>'3','sa_err'=>'e_short'];ob_start();sa_screen_sell();$h=ob_get_clean();t('sell form shows shortage list',strpos($h,'Липсват на склад')!==false&&strpos($h,'Чаша бяла')!==false);
// --- продукт с избираем модел (цвят и размер)
function pr_model_variants($m){global $VAR;return $m==77?[(object)['id'=>601,'label'=>'Бял / L','sku'=>'T1','stock_qty'=>$VAR[601]['stock']],(object)['id'=>602,'label'=>'Черен / M','sku'=>'T2','stock_qty'=>$VAR[602]['stock']]]:[];}
function pr_product_model_line($pid){global $LINES;foreach($LINES[$pid]??[] as $l)if($l->kind==='model')return $l;return null;}
$PRODUCTS[8]=(object)['id'=>8,'name'=>'Мъжка тениска','brand'=>'Euforia','final_price'=>'30.00'];
$LINES[8]=[(object)['kind'=>'model','ref_id'=>77,'qty'=>1,'label'=>'','rate'=>0],(object)['kind'=>'labor','ref_id'=>0,'qty'=>6,'label'=>'Щампа','rate'=>10]];
$VAR[601]=['name'=>'Тениска · Бял / L','kind'=>'stock','cost'=>5.0,'stock'=>4.0];$VAR[602]=['name'=>'Тениска · Черен / M','kind'=>'stock','cost'=>6.0,'stock'=>0.0];
reset_state(); $VAR[601]['stock']=4.0;$VAR[602]['stock']=0.0;
$pl=sa_plan(8,1); t('model without choice -> need_choice',$pl['need_choice']===true&&$pl['missing']>=1);
$pl=sa_plan(8,2,601); t('model with valid choice: variant 601 x2, no choice needed',$pl['need_choice']===false&&abs(array_values(array_filter($pl['items'],fn($i)=>$i['variant_id']===601))[0]['need']-2.0)<1e-9);
$pl=sa_plan(8,1,10); t('foreign variant (not of the model) rejected',$pl['need_choice']===true);
$r=sa_create_sale(['product_id'=>8,'qty'=>1]); t('sale without choice refused, nothing written',($r['err']??'')==='e_choice'&&count($wpdb->t['sales'])===0&&count($MOVES)===0);
$r=sa_create_sale(['product_id'=>8,'qty'=>1,'variant_id'=>10]); t('sale with foreign variant refused',($r['err']??'')==='e_choice'&&count($MOVES)===0);
$u=post('sell',['product_id'=>'8','qty'=>'2','price'=>'','sold_at'=>'2026-12-06','channel'=>'Партньор','variant'=>[8=>'601']]);
t('model sale ok via form',strpos($u,'sa_ok=sold')!==false);
$s=reset($wpdb->t['sales']);
t('sale name carries variant, price = final',$s->product_name==='Мъжка тениска (Бял / L)'&&abs($s->unit_price-30)<1e-6&&abs($s->cost_total-12)<1e-6);
t('only the chosen variant is deducted (4 -> 2), other untouched',abs($VAR[601]['stock']-2)<1e-6&&abs($VAR[602]['stock']-0)<1e-6&&count($MOVES)===1);
t('finance note names variant',strpos($FIN[0]['note'],'Бял / L')!==false);
$u=post('sell',['product_id'=>'8','qty'=>'1','variant'=>[8=>'602']]); t('out of stock variant refused (e_short)',strpos($u,'e_short')!==false&&abs($VAR[602]['stock'])<1e-9);
$u=post('sell',['product_id'=>'8','qty'=>'1']); t('form without variant -> e_choice',strpos($u,'e_choice')!==false);
$_GET=[];ob_start();sa_screen_sell();$h=ob_get_clean();t('sell form: variant select for model product with stock info',strpos($h,'name="variant[8]"')!==false&&strpos($h,'налични 2')!==false&&strpos($h,'name="variant[1]"')===false);
// --- директна продажба на материал (опаковка от кашон)
$VAR[701]=['name'=>'Кутия 20x20 · бяла','kind'=>'stock','cost'=>0.50,'stock'=>10.0];$VAR[702]=['name'=>'Кутия без цена','kind'=>'stock','cost'=>0.30,'stock'=>5.0];$SELLP[701]=1.20;
$GLOBALS['MOVES']=[];$FIN=[];
$u=post('sellmat',['variant_id'=>'701','qty'=>'4','price'=>'','sold_at'=>'2026-12-10','channel'=>'Клиент X']);
$s=end($wpdb->t['sales']);
t('material sale ok, product_id 0, price = material sell price',strpos($u,'sa_ok=sold')!==false&&(int)$s->product_id===0&&$s->product_name==='Кутия 20x20 · бяла'&&abs($s->unit_price-1.20)<1e-6&&abs($s->revenue-4.8)<1e-6);
t('profit = revenue - cost (4.80 - 2.00)',abs($s->cost_total-2.0)<1e-6&&abs($s->profit-2.8)<1e-6);
t('stock deducted for the variant only (10 -> 6)',abs($VAR[701]['stock']-6)<1e-6&&count($GLOBALS['MOVES'])===1&&abs($VAR[702]['stock']-5)<1e-6);
t('finance income recorded',$FIN&&$FIN[0]['type']==='income'&&abs($FIN[0]['amount']-4.8)<1e-6&&$FIN[0]['source']==='sale');
$u=post('sellmat',['variant_id'=>'701','qty'=>'2','price'=>'2,50']); $s=end($wpdb->t['sales']); t('manual price overrides',abs($s->unit_price-2.5)<1e-6);
$n=count($wpdb->t['sales']);$u=post('sellmat',['variant_id'=>'702','qty'=>'1']); t('material without sell price and no manual price refused (e_price)',strpos($u,'e_price')!==false&&count($wpdb->t['sales'])===$n);
$u=post('sellmat',['variant_id'=>'702','qty'=>'1','price'=>'1']); t('material without sell price sold with manual price',strpos($u,'sa_ok=sold')!==false);
$n=count($wpdb->t['sales']);$st=$VAR[701]['stock'];$u=post('sellmat',['variant_id'=>'701','qty'=>'99']); t('too many -> e_short, nothing written',strpos($u,'e_short')!==false&&count($wpdb->t['sales'])===$n&&abs($VAR[701]['stock']-$st)<1e-6);
$u=post('sellmat',['variant_id'=>'701','qty'=>'0']); t('qty 0 -> e_qty',strpos($u,'e_qty')!==false);
$u=post('sellmat',['variant_id'=>'999','qty'=>'1','price'=>'1']); t('unknown variant -> e_product',strpos($u,'e_product')!==false);
$_GET=[];ob_start();sa_screen_sellmat();$h=ob_get_clean(); t('sellmat screen lists only materials with sell price',strpos($h,'Кутия 20x20')!==false&&strpos($h,'Кутия без цена')===false&&strpos($h,'name="variant_id"')!==false);
// --- със / без касов бон
$NORC=true;$n=count($wpdb->t['sales']);
$u=post('sell',['product_id'=>'1','qty'=>'1','price'=>'12']);t('sell form: receipt choice required',strpos($u,'e_receipt')!==false&&count($wpdb->t['sales'])===$n);
$u=post('sell',['product_id'=>'1','qty'=>'1','price'=>'12','receipt'=>'maybe']);t('sell form: invalid receipt refused',strpos($u,'e_receipt')!==false&&count($wpdb->t['sales'])===$n);
$u=post('sellmat',['variant_id'=>'701','qty'=>'1']);t('sell material: receipt required',strpos($u,'e_receipt')!==false&&count($wpdb->t['sales'])===$n);
$NORC=false;
$u=post('sell',['product_id'=>'1','qty'=>'1','price'=>'12','receipt'=>'no','pay_method'=>'cod','doc_no'=>'  F-123 ']);$s=end($wpdb->t['sales']);
t('saved: without receipt, cash on delivery, number',$s->receipt==='no'&&$s->pay_method==='cod'&&$s->doc_no==='F-123');
$u=post('sell',['product_id'=>'1','qty'=>'1','price'=>'12','receipt'=>'yes','pay_method'=>'xx']);$s=end($wpdb->t['sales']);
t('saved: with receipt, bad payment method dropped',$s->receipt==='yes'&&$s->pay_method==='');
$r=sa_create_sale(['product_id'=>1,'qty'=>1,'price'=>12]);$s=end($wpdb->t['sales']);t('automatic sales (stores) default to without receipt',empty($r['err'])&&$s->receipt==='no');
$wpdb->t['sales'][9001]=(object)['id'=>9001,'product_id'=>1,'product_name'=>'Стара','brand'=>'','qty'=>1,'unit_price'=>5,'revenue'=>5,'materials_cost'=>1,'labor_cost'=>0,'cost_total'=>1,'profit'=>4,'sold_at'=>wp_date('Y-m-d'),'channel'=>'','note'=>'','status'=>'ok','receipt'=>'','pay_method'=>'','doc_no'=>''];
$_GET=['m'=>wp_date('Y-m')];ob_start();sa_screen_list();$h=ob_get_clean();
t('list: document column, badge, totals by document, old sales undefined',strpos($h,'<th>Документ</th>')!==false&&strpos($h,'Без касов бон')!==false&&strpos($h,'със касов бон')!==false&&strpos($h,'неопределени')!==false&&strpos($h,'Наложен платеж')!==false&&strpos($h,'№F-123')!==false);
$_GET=['m'=>wp_date('Y-m'),'rc'=>'yes'];ob_start();sa_screen_list();$h=ob_get_clean();t('list filter: only with receipt',strpos($h,'№F-123')===false&&strpos($h,'>Стара<')===false);
$_GET=['m'=>wp_date('Y-m'),'rc'=>'none'];ob_start();sa_screen_list();$h=ob_get_clean();t('list filter: undefined only',strpos($h,'>Стара<')!==false&&strpos($h,'№F-123')===false);
$_GET=['id'=>'9001'];ob_start();sa_screen_sale();$h=ob_get_clean();t('detail: shows document line',strpos($h,'Документ:')!==false);
ob_start();$_GET=[];sa_screen_sell();$h=ob_get_clean();t('sell form has receipt (required), payment and number fields',strpos($h,'name="receipt" required')!==false&&strpos($h,'name="pay_method"')!==false&&strpos($h,'name="doc_no"')!==false&&strpos($h,'Със касов бон')!==false);
ob_start();sa_screen_sellmat();$h=ob_get_clean();t('sell material form has receipt field',strpos($h,'name="receipt" required')!==false);
// --- подарък
$n=count($wpdb->t['sales']);$fe=count($FIN??[]);$st=$VAR[701]['stock'];
$u=post('sellmat',['variant_id'=>'701','qty'=>'1','price'=>'5','receipt'=>'gift','pay_method'=>'cash','channel'=>'Подарък на клиент']);$s=end($wpdb->t['sales']);
t('gift: saved, no revenue, no payment, profit = -cost',strpos($u,'sa_ok=sold')!==false&&$s->receipt==='gift'&&(float)$s->revenue==0.0&&(float)$s->unit_price==0.0&&$s->pay_method===''&&(float)$s->profit<0&&abs((float)$s->profit+(float)$s->cost_total)<1e-6);
t('gift: stock still deducted',abs($VAR[701]['stock']-($st-1))<1e-6);
$u=post('sellmat',['variant_id'=>'702','qty'=>'1','receipt'=>'gift']);t('gift: no sell price needed (no e_price)',strpos($u,'e_price')===false&&strpos($u,'sa_ok=sold')!==false);
$u=post('sell',['product_id'=>'1','qty'=>'1','receipt'=>'gift']);$s=end($wpdb->t['sales']);t('gift product without price ok',strpos($u,'sa_ok=sold')!==false&&(float)$s->revenue==0.0);
$gid=$s->id;
$n0=count($FIN);$st=$VAR[701]['stock'];$u=post('sellmat',['variant_id'=>'701','qty'=>'2','receipt'=>'gift']);t('gift: nothing recorded in Finance',count($FIN)===$n0);
$gid2=end($wpdb->t['sales'])->id;$st2=$VAR[701]['stock'];$n0=count($FIN);$u=post('void',['sale_id'=>(string)$gid2,'confirm'=>'1']);t('gift void: stock back, no finance reversal',abs($VAR[701]['stock']-($st2+2))<1e-6&&count($FIN)===$n0);
$_GET=['m'=>wp_date('Y-m')];ob_start();sa_screen_list();$h=ob_get_clean();t('list: gifts shown as cost, not revenue',strpos($h,'подаръци (себестойност)')!==false&&strpos($h,'Подарък (без плащане)')!==false);
echo "ok=$ok bad=$bad\n";
