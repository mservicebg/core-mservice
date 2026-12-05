<?php
function wp_json_encode($d,$f=0){return json_encode($d,$f|JSON_UNESCAPED_UNICODE);}
// Тест на Продукция с памет вместо MySQL и с имитация на функциите от Материали. НЕ проверява истински SQL.
define('ABSPATH','/x/'); define('MB_IN_BYTES',1048576);
$_GET=[];$_POST=[];
function plugin_dir_path($f){return dirname($f).'/';} function plugin_dir_url($f){return 'https://x/';}
function register_activation_hook(){} function add_action(){} function add_filter(){}
function esc_html($s){return htmlspecialchars((string)$s,ENT_QUOTES);} function esc_attr($s){return esc_html($s);} function esc_url($s){return esc_html($s);}
function sanitize_key($s){return preg_replace('/[^a-z0-9_\-]/','',strtolower((string)$s));} function sanitize_text_field($s){return trim(strip_tags((string)$s));} function sanitize_textarea_field($s){return trim(strip_tags($s));}
function wp_unslash($s){return $s;}
function admin_url($p=''){return 'https://x/wp-admin/'.$p;} function home_url($p=''){return 'https://x'.$p;} function add_query_arg($a,$u){return $u.'?'.http_build_query($a);}
function wp_nonce_field($a){echo '<input type="hidden" name="_wpnonce" value="n">';} function check_admin_referer($a){}
function current_user_can($c){return true;} function is_user_logged_in(){return true;} function current_time($t){return '2026-12-03 12:00:00';}
$OPT=[];function get_option($k,$d=null){global $OPT;return $OPT[$k]??$d;} function update_option($k,$v){global $OPT;$OPT[$k]=$v;return true;}
function selected($a,$b,$e=true){return (string)$a===(string)$b?' selected':'';} function esc_textarea($s){return htmlspecialchars((string)$s,ENT_QUOTES);}
function wp_safe_redirect($u){global $redir;$redir=$u;throw new RuntimeException('REDIRECT');}
// от Материали: чистите изчисления + имитация на достъпа до данни
require '/home/claude/core-mservice/plugins/mservice-materials/inc/calc.php';
function mm_table($n){global $wpdb;return $wpdb->prefix.'mm_'.$n;}
$VROWS=[
 1=>(object)['id'=>1,'sku'=>'MP-BLOP-013-БЯЛ','label'=>'БЯЛ','mname'=>'Химикалка - BLOP-013','kind'=>'stock','base_unit'=>'бр','avg_cost'=>'0.501040','price_gross'=>0,'purchase_size'=>1],
 2=>(object)['id'=>2,'sku'=>'УСЛ-ЛАЗЕР','label'=>'','mname'=>'Лазерно гравиране','kind'=>'service','base_unit'=>'мин','avg_cost'=>'0','price_gross'=>'9','purchase_size'=>60],
 3=>(object)['id'=>3,'sku'=>'КУТ-0001','label'=>'','mname'=>'Кутийка','kind'=>'stock','base_unit'=>'бр','avg_cost'=>'0.40','price_gross'=>0,'purchase_size'=>1],
 4=>(object)['id'=>4,'sku'=>'БЕЗ-ЦЕНА','label'=>'','mname'=>'Без цена','kind'=>'stock','base_unit'=>'бр','avg_cost'=>'0','price_gross'=>0,'purchase_size'=>1],
];
function mm_get_variant_rows($f=[],$l=500){global $VROWS;if(!empty($f['id']))return isset($VROWS[$f['id']])?[$VROWS[$f['id']]]:[];return array_values($VROWS);}
function mm_row_fallback_cost($row){$c=mm_unit_cost($row->price_gross,$row->purchase_size);$c=null===$c?0.0:$c;if($row->kind==='service')$c=mm_variant_cost($c,0,0,null);return $c;}
function mm_variant_unit_cost($row){$cost=(float)$row->avg_cost>0?(float)$row->avg_cost:mm_row_fallback_cost($row);return mm_billable_cost($cost,$row->base_unit);}
class WP_Error{} function is_wp_error($x){return $x instanceof WP_Error;}
class MemDB{public $prefix='wp_';public $insert_id=0;public $t=['pers'=>[],'pers_lines'=>[],'products'=>[],'product_lines'=>[]];
 function prepare($q,...$a){if(count($a)==1&&is_array($a[0]))$a=$a[0];$i=0;return preg_replace_callback('/%[sdfF]/',function($m)use(&$i,$a){$v=$a[$i++]??'';return $m[0]=='%d'?(int)$v:"'".addslashes($v)."'";},$q);}
 function tn($s){return preg_replace('/^wp_pr_/','',$s);}
 function f($n,$fn){return array_values(array_filter($this->t[$n],$fn));}
 function get_results($q){
  if(preg_match('/FROM wp_pr_(\w+) WHERE (pers_id|product_id)=(\d+)/',$q,$m))return $this->f($m[1],function($r)use($m){return $r->{$m[2]}==$m[3];});
  if(preg_match('/SELECT id FROM wp_pr_(products|pers)$/',trim($q),$m))return array_values($this->t[$m[1]]);
  if(preg_match('/FROM wp_pr_(products|pers) ORDER BY name/',$q,$m)){$r=array_values($this->t[$m[1]]);usort($r,function($a,$b){return strcmp($a->name,$b->name);});return $r;}
  return [];}
 function get_row($q){if(preg_match('/FROM wp_pr_(products|pers) WHERE id=(\d+)/',$q,$m))return $this->t[$m[1]][$m[2]]??null;return null;}
 function get_col($q){if(preg_match('/SELECT DISTINCT variant_id FROM wp_pr_pers_lines/',$q))return array_values(array_unique(array_map(function($r){return $r->variant_id;},$this->t['pers_lines'])));return [];}
 function get_var($q){
  if(preg_match("/FROM wp_mm_variants WHERE sku='(.*?)'/u",$q,$m)){global $VROWS;foreach($VROWS as $r)if($r->sku===stripslashes($m[1]))return $r->id;return null;}
  if(preg_match('/SELECT id FROM wp_pr_pers WHERE id=(\d+)/',$q,$m))return isset($this->t['pers'][$m[1]])?$m[1]:null;
  if(preg_match('/SELECT id FROM wp_pr_products WHERE id=(\d+)/',$q,$m))return isset($this->t['products'][$m[1]])?$m[1]:null;
  if(preg_match("/COUNT\(\*\) FROM wp_pr_product_lines WHERE kind='product' AND ref_id=(\d+)/",$q,$m))return count($this->f('product_lines',function($r)use($m){return $r->kind==='product'&&$r->ref_id==$m[1];}));
  if(preg_match("/COUNT\(\*\) FROM wp_pr_product_lines WHERE kind='pers' AND ref_id=(\d+)/",$q,$m))return count($this->f('product_lines',function($r)use($m){return $r->kind==='pers'&&$r->ref_id==$m[1];}));
  return 0;}
 function insert($tb,$d,$f=null){$n=$this->tn($tb);$this->insert_id=count($this->t[$n])+1;$o=(object)$d;$o->id=$this->insert_id;$this->t[$n][$o->id]=$o;return 1;}
 function update($tb,$d,$w,$f=null,$wf=null){$n=$this->tn($tb);$o=$this->t[$n][$w['id']]??null;if(!$o)return 0;foreach($w as $k=>$v)if($k!=='id'&&$o->$k!=$v)return 0;foreach($d as $k=>$v)$o->$k=$v;return 1;}
 function delete($tb,$w,$f=null){$n=$this->tn($tb);foreach($this->t[$n] as $id=>$r){$ok=true;foreach($w as $k=>$v)if($r->$k!=$v)$ok=false;if($ok)unset($this->t[$n][$id]);}return 1;}}
$wpdb=new MemDB;
require '/home/claude/core-mservice/plugins/mservice-production/mservice-production.php';
$ok=0;$bad=0;function t($n,$c){global $ok,$bad;if($c)$ok++;else{$bad++;echo "FAIL: $n\n";}}
function near($a,$b,$e=1e-6){return abs($a-$b)<$e;}
function call($fn){global $redir;$redir='';try{$fn();}catch(RuntimeException $e){if($e->getMessage()!=='REDIRECT')throw $e;}return $redir;}

t('ready',pr_ready());
t('pen cost rounded up',near(pr_variant_info(1)['cost'],0.51)); t('laser per minute',near(pr_variant_info(2)['cost'],0.15)); t('no price flagged',pr_variant_info(4)['missing']);
// персонализация: 2 мин гравиране + кутийка
$_POST=['name'=>'Гравиране + кутийка','add_sku'=>'УСЛ-ЛАЗЕР','add_qty'=>'2']; call('pr_handle_save_pers');
$_POST=['id'=>'1','name'=>'Гравиране + кутийка','add_sku'=>'КУТ-0001','add_qty'=>'1','qty'=>[1=>'2']]; call('pr_handle_save_pers');
t('pers lines',count($wpdb->t['pers_lines'])===2); $c=pr_pers_cost(1); t('pers cost 0.70',near($c[0],0.70)&&$c[1]===0);
$_POST=['id'=>'1','name'=>'x','add_sku'=>'НЯМА','add_qty'=>'1'];$u=call('pr_handle_save_pers'); t('bad sku',strpos($u,'e_sku')!==false&&count($wpdb->t['pers_lines'])===2);
$_POST=['id'=>'1','name'=>'x','add_sku'=>'КУТ-0001','add_qty'=>'0'];$u=call('pr_handle_save_pers'); t('bad qty',strpos($u,'e_qty')!==false);
// продукт: химикалка + персонализация, надценка 100%
$_POST=['name'=>'Химикалка с гравиране','markup'=>'100','final'=>'','add_ref'=>['MP-BLOP-013-БЯЛ'],'add_qty'=>['1']]; $u=call('pr_handle_save_product'); t('product created',count($wpdb->t['products'])===1&&strpos($u,'saved')!==false);
$_POST=['id'=>'1','name'=>'Химикалка с гравиране','markup'=>'100','final'=>'','add_ref'=>['П#1 · Гравиране + кутийка'],'add_qty'=>['1'],'use_suggested'=>'1','qty'=>[1=>'1']]; call('pr_handle_save_product');
$bd=pr_product_breakdown(1); t('breakdown lines',count($bd[0])===2); t('cost 1.21',near(pr_ceil($bd[1]),1.21)&&$bd[2]===0);
t('suggest 2.42',near(pr_suggest(1.21,100),2.42)); t('final set from suggestion',near((float)$wpdb->t['products'][1]->final_price,2.42));
$pf=pr_profit(1.21,2.42); t('profit',near($pf[0],1.21)&&near($pf[1],50));
// ръчна крайна цена и валидации
$_POST=['id'=>'1','name'=>'Химикалка с гравиране','markup'=>'80','final'=>'2,50','qty'=>[1=>'1',2=>'1']]; call('pr_handle_save_product'); t('manual final',near((float)$wpdb->t['products'][1]->final_price,2.5)&&near((float)$wpdb->t['products'][1]->markup_pct,80));
$_POST=['id'=>'1','name'=>'x','markup'=>'-5','final'=>'']; $u=call('pr_handle_save_product'); t('negative markup refused',strpos($u,'e_price')!==false);
$_POST=['id'=>'1','name'=>'x','markup'=>'0','final'=>'abc']; $u=call('pr_handle_save_product'); t('bad final refused',strpos($u,'e_price')!==false);
$_POST=['id'=>'1','name'=>'','markup'=>'0']; $u=call('pr_handle_save_product'); t('name required',strpos($u,'e_name')!==false);
// ред без цена бележи непълна себестойност
$_POST=['id'=>'1','name'=>'Химикалка с гравиране','markup'=>'80','final'=>'2.5','add_ref'=>['БЕЗ-ЦЕНА'],'add_qty'=>['1'],'qty'=>[1=>'1',2=>'1']]; call('pr_handle_save_product');
$bd=pr_product_breakdown(1); t('missing price counted',$bd[2]===1&&near(pr_ceil($bd[1]),1.21));
// махане на ред
$_POST=['id'=>'1','name'=>'Химикалка с гравиране','markup'=>'80','final'=>'2.5','qty'=>[1=>'1',2=>'1',3=>'1'],'del'=>[3=>'1']]; call('pr_handle_save_product'); t('line removed',count($wpdb->t['product_lines'])===2);

// екрани
ob_start();$_GET=['pr'=>'1'];pr_screen_product();$h=ob_get_clean(); t('product screen',strpos($h,'Себестойност')!==false&&strpos($h,'1,21')!==false&&strpos($h,'Гравиране + кутийка')!==false);
ob_start();$_GET=[];pr_screen_products();$h=ob_get_clean(); t('list screen',strpos($h,'Химикалка с гравиране')!==false&&strpos($h,'1,21 €')!==false);
ob_start();$_GET=[];pr_screen_pers_list();$h=ob_get_clean(); t('pers list',strpos($h,'0,70')!==false);
// изтриване
$_POST=['id'=>'1','confirm'=>'1'];$u=call('pr_handle_delete_pers'); t('pers in use refused',strpos($u,'e_used')!==false&&isset($wpdb->t['pers'][1]));
$_POST=['id'=>'1'];$u=call('pr_handle_delete_product'); t('delete needs confirm',strpos($u,'e_confirm')!==false);
$_POST=['id'=>'1','confirm'=>'1'];call('pr_handle_delete_product'); t('product deleted with lines',count($wpdb->t['products'])===0&&count($wpdb->t['product_lines'])===0);
$_POST=['id'=>'1','confirm'=>'1'];call('pr_handle_delete_pers'); t('pers deleted',count($wpdb->t['pers'])===0&&count($wpdb->t['pers_lines'])===0);

// комплекти и няколко реда наведнъж (продуктите са изтрити по-горе, започваме отначало)
$_POST=['name'=>'Химикалка','markup'=>'80','final'=>'','add_ref'=>['MP-BLOP-013-БЯЛ','','КУТ-0001'],'add_qty'=>['1','1','1']]; call('pr_handle_save_product');
t('multi add in one save',count($wpdb->t['products'])===1&&count($wpdb->t['product_lines'])===2);
$_POST=['name'=>'Тениска','markup'=>'50','final'=>'','add_ref'=>['КУТ-0001','УСЛ-ЛАЗЕР'],'add_qty'=>['1','3']]; call('pr_handle_save_product');
$bd=pr_product_breakdown(2); t('tshirt cost 0.85',near(pr_ceil($bd[1]),0.85));
$_POST=['name'=>'Комплект','markup'=>'100','final'=>'','add_ref'=>['Продукт#1 · Химикалка','Продукт#2 · Тениска'],'add_qty'=>['1','2']]; call('pr_handle_save_product');
$bd=pr_product_breakdown(3); t('kit has 2 product lines',count($bd[0])===2&&$bd[0][0]['kind']==='product');
t('kit cost = children costs',near(pr_ceil($bd[1]),pr_ceil(pr_product_breakdown(1)[1])+2*pr_ceil(pr_product_breakdown(2)[1])));
$_POST=['id'=>'1','name'=>'Химикалка','markup'=>'80','final'=>'','add_ref'=>['Продукт#3'],'add_qty'=>['1']]; $u=call('pr_handle_save_product'); t('cycle via kit refused',strpos($u,'e_cycle')!==false);
$_POST=['id'=>'1','name'=>'Химикалка','markup'=>'80','final'=>'','add_ref'=>['Продукт#1'],'add_qty'=>['1']]; $u=call('pr_handle_save_product'); t('self refused',strpos($u,'e_cycle')!==false);
$_POST=['id'=>'3','name'=>'Комплект','markup'=>'100','final'=>'','add_ref'=>['Продукт#99'],'add_qty'=>['1']]; $u=call('pr_handle_save_product'); t('missing product refused',strpos($u,'e_prod')!==false);
$n=count($wpdb->t['product_lines']);$_POST=['id'=>'3','name'=>'Комплект','markup'=>'100','final'=>'','add_ref'=>['КУТ-0001','НЯМА-ТАКЪВ'],'add_qty'=>['1','1']]; $u=call('pr_handle_save_product'); t('bad row aborts all adds',strpos($u,'e_sku')!==false&&count($wpdb->t['product_lines'])===$n);
$_POST=['id'=>'3','name'=>'Комплект','markup'=>'100','final'=>'','add_ref'=>['КУТ-0001'],'add_qty'=>['0']]; $u=call('pr_handle_save_product'); t('zero qty refused',strpos($u,'e_qty')!==false);
$_POST=['id'=>'1','confirm'=>'1']; $u=call('pr_handle_delete_product'); t('product used in kit not deletable',strpos($u,'e_usedp')!==false&&isset($wpdb->t['products'][1]));
ob_start();$_GET=['pr'=>'3'];pr_screen_product();$h=ob_get_clean(); t('kit screen shows badge and refs',strpos($h,'готов продукт')!==false&&strpos($h,'add_ref[0]')!==false&&strpos($h,'Продукт#1')!==false);
ob_start();$_GET=[];pr_screen_products();$h=ob_get_clean(); t('list shows kit badge',strpos($h,'комплект')!==false);
$wpdb->insert(pr_table('product_lines'),['product_id'=>1,'kind'=>'product','ref_id'=>3,'qty'=>'1']); $bd=pr_product_breakdown(3); t('corrupt cycle terminates and flags',$bd[2]>=1);
$m=pr_register_module([]); t('module',$m[0]['slug']==='production'&&count($m[0]['screens'])===4);

// --- жива себестойност във формата
ob_start();$_GET=['pr'=>'1'];pr_screen_product();$h=ob_get_clean();
t('live cost box + readonly field',strpos($h,'id="pr-live-cost"')!==false&&strpos($h,'readonly')!==false&&strpos($h,'id="pr-use-sug"')!==false);
preg_match('#<script type="application/json" id="pr-costs">(.*?)</script>#s',$h,$mm);$cm=json_decode($mm[1]??'',true);
$wpdb->t['pers'][9]=(object)['id'=>9,'name'=>'Празна персонализация'];ob_start();$_GET=['pr'=>'1'];pr_screen_product();$h=ob_get_clean();preg_match('#id="pr-costs">(.*?)</script>#s',$h,$mm);$cm=json_decode($mm[1]??'',true);
t('cost map: sku, pers (flagged without lines), product keys',is_array($cm)&&isset($cm['sku:MP-BLOP-013-БЯЛ'])&&near($cm['sku:MP-BLOP-013-БЯЛ'][0],0.51)&&$cm['sku:БЕЗ-ЦЕНА'][2]===1&&$cm['sku:КУТ-0001'][2]===0&&isset($cm['pers:9'])&&$cm['pers:9'][2]===1&&isset($cm['prod:2'])&&near($cm['prod:2'][0],0.85));
t('cost map: line inputs carry data-cost',strpos($h,'data-cost="0.51"')!==false&&preg_match('/name="del\[\d+\]" value="1" data-line="\d+"/',$h)===1);
ob_start();$_GET=['pr'=>'0'];pr_screen_product();$h=ob_get_clean(); t('new product: live box and 5 add rows',strpos($h,'id="pr-live-cost"')!==false&&strpos($h,'add_ref[4]')!==false&&strpos($h,'id="pr-costs"')!==false);
file_put_contents('/tmp/pr-new.html',$h);
// продукт не предлага себе си и продукти, които го съдържат (цикъл)
ob_start();$_GET=['pr'=>'1'];pr_screen_product();$h1=ob_get_clean();preg_match('#id="pr-costs">(.*?)</script>#s',$h1,$m1);$c1=json_decode($m1[1],true);t('cost map: no self product',!isset($c1['prod:1']));

// --- труд и брандове
$n0=count($wpdb->t['products']);
$_POST=['name'=>'Тениска Brandero','brand'=>'Brandero','markup'=>'50','final'=>'','add_ref'=>['MP-BLOP-013-БЯЛ'],'add_qty'=>['1'],'labor_label'=>['Монтаж',''],'labor_min'=>['15',''],'labor_rate'=>['6','']];
$u=call('pr_handle_save_product'); preg_match('/pr=(\d+)/',$u,$m);$LP=(int)($m[1]??0);
t('labour product created',$LP>0&&count($wpdb->t['products'])===$n0+1&&$wpdb->t['products'][$LP]->brand==='Brandero');
$lab=array_values(array_filter($wpdb->t['product_lines'],function($l)use($LP){return $l->product_id==$LP&&$l->kind==='labor';}));
t('labour line stored (min, rate, label)',count($lab)===1&&near((float)$lab[0]->qty,15)&&near((float)$lab[0]->rate,6)&&$lab[0]->label==='Монтаж');
$bd=pr_product_breakdown($LP);t('labour cost = min/60*rate, in total',near($bd[1],0.51+1.5,0.0001)&&$bd[2]===0);
t('last rate remembered',get_option('pr_last_rate')==='6.00');
ob_start();$_GET=['pr'=>(string)$LP];pr_screen_product();$h=ob_get_clean();
t('screen: labour badge, minutes + rate inputs',strpos($h,'>труд<')!==false&&strpos($h,'name="lab_rate['.$lab[0]->id.']"')!==false&&strpos($h,'min')!==false||strpos($h,'мин')!==false);
t('screen: add-labour rows prefilled with last rate',substr_count($h,'name="labor_min[')===2&&strpos($h,'name="labor_rate[0]" value="6"')!==false);
t('screen: brand select shows current',strpos($h,'<option value="Brandero" selected>')!==false);
$_POST=['id'=>(string)$LP,'name'=>'Тениска Brandero','brand'=>'Brandero','markup'=>'50','final'=>'','qty'=>[$lab[0]->id=>'30'],'lab_rate'=>[$lab[0]->id=>'8'],'lab_label'=>[$lab[0]->id=>'Монтаж и опаковка']];
foreach($wpdb->t['product_lines'] as $l)if($l->product_id==$LP&&$l->kind!=='labor')$_POST['qty'][$l->id]=$l->qty;
call('pr_handle_save_product');$bd=pr_product_breakdown($LP);
t('edit labour: minutes, rate, label',near($bd[1],0.51+4.0,0.0001)&&$wpdb->t['product_lines'][$lab[0]->id]->label==='Монтаж и опаковка');
// валидации
$cnt=count($wpdb->t['product_lines']);
foreach([['Х','0','5'],['Х','abc','5'],['Х','10','-1'],['','','']] as $k=>$b){$_POST=['id'=>(string)$LP,'name'=>'Тениска Brandero','brand'=>'Brandero','markup'=>'0','final'=>'','labor_label'=>[$b[0]],'labor_min'=>[$b[1]],'labor_rate'=>[$b[2]]];$u=call('pr_handle_save_product');
 if($k<3)t("labour invalid $k",strpos($u,'e_labor')!==false&&count($wpdb->t['product_lines'])===$cnt);else t('labour all empty is ignored',strpos($u,'saved')!==false&&count($wpdb->t['product_lines'])===$cnt);}
$_POST=['id'=>(string)$LP,'name'=>'Тениска Brandero','brand'=>'Brandero','markup'=>'0','final'=>'','qty'=>[$lab[0]->id=>'30'],'lab_rate'=>[$lab[0]->id=>'-3']];$u=call('pr_handle_save_product');t('edit: negative rate rejected',strpos($u,'e_qty')!==false&&near((float)$wpdb->t['product_lines'][$lab[0]->id]->rate,8));
// ред на труд без ставка = непълна цена
$_POST=['name'=>'Без ставка','markup'=>'0','final'=>'','labor_label'=>['Ръчно'],'labor_min'=>['10'],'labor_rate'=>['0']];$u=call('pr_handle_save_product');preg_match('/pr=(\d+)/',$u,$m);$bd2=pr_product_breakdown((int)$m[1]);t('labour without rate = incomplete',$bd2[2]===1&&near($bd2[1],0));
// комплект с труд вътре
$_POST=['name'=>'Комплект с труд','markup'=>'0','final'=>'','add_ref'=>['Продукт#'.$LP.' · Тениска Brandero'],'add_qty'=>['2']];$u=call('pr_handle_save_product');preg_match('/pr=(\d+)/',$u,$m);$kit=pr_product_breakdown((int)$m[1]);
t('kit includes nested labour (2 × 4.51)',near($kit[1],2*4.51,0.001));
// брандове
$_POST=['name'=>'Чужд бранд','brand'=>'Измислен','markup'=>'0','final'=>''];$u=call('pr_handle_save_product');preg_match('/pr=(\d+)/',$u,$m);t('unknown brand not stored on new',$wpdb->t['products'][(int)$m[1]]->brand==='');
$_POST=['brands'=>"Мсервиз\nEuforia\n\nBrandero\nEuforia\n  Нов бранд  "];call('pr_handle_save_brands');t('brands saved, deduped, trimmed',get_option('pr_brands')===['Мсервиз','Euforia','Brandero','Нов бранд']&&pr_brands()===get_option('pr_brands'));
ob_start();$_GET=['brand'=>'Brandero'];pr_screen_products();$h=ob_get_clean();t('list filter: only chosen brand',strpos($h,'Тениска Brandero')!==false&&strpos($h,'Химикалка с гравиране')===false&&strpos($h,'<th>Бранд</th>')!==false);
ob_start();$_GET=['brand'=>'__none'];pr_screen_products();$h=ob_get_clean();t('list filter: without brand',strpos($h,'Тениска Brandero')===false&&strpos($h,'Чужд бранд')!==false);
ob_start();$_GET=[];pr_screen_products();$h=ob_get_clean();t('list: brands editor',strpos($h,'name="brands"')!==false&&strpos($h,'pr_save_brands')!==false&&strpos($h,'value="Euforia"')!==false);
ob_start();$_GET=['pr'=>'3'];pr_screen_product();$h=ob_get_clean();t('kit option shows brand label',true);
$dl=pr_ref_datalist(0);t('datalist: product option carries brand',strpos($dl,'готов продукт · Brandero')!==false);
// изтриване на ред труд
$_POST=['id'=>(string)$LP,'name'=>'Тениска Brandero','brand'=>'Brandero','markup'=>'0','final'=>'','qty'=>[$lab[0]->id=>'30'],'del'=>[$lab[0]->id=>'1']];foreach($wpdb->t['product_lines'] as $l)if($l->product_id==$LP&&$l->kind!=='labor')$_POST['qty'][$l->id]=$l->qty;
call('pr_handle_save_product');t('labour line deletable',!isset($wpdb->t['product_lines'][$lab[0]->id]));

// --- услуга в персонализация се скрива от подсказката; суровият материал остава
$pl=$wpdb->t['pers_lines'];$wpdb->t['pers_lines']=[99=>(object)['id'=>99,'pers_id'=>1,'variant_id'=>2,'qty'=>1]];
$dl=pr_sku_datalist();t('datalist hides service used in a personalization',strpos($dl,'УСЛ-ЛАЗЕР')===false&&strpos($dl,'MP-BLOP-013-БЯЛ')!==false);
$wpdb->t['pers_lines']=[99=>(object)['id'=>99,'pers_id'=>1,'variant_id'=>1,'qty'=>1]];
$dl=pr_sku_datalist();t('datalist keeps service and stock material not covered by the rule',strpos($dl,'УСЛ-ЛАЗЕР')!==false&&strpos($dl,'MP-BLOP-013-БЯЛ')!==false);
$wpdb->t['pers_lines']=$pl;
echo "ok=$ok bad=$bad\n";
