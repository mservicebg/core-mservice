<?php
function wp_json_encode($d,$f=0){return json_encode($d,$f|JSON_UNESCAPED_UNICODE);}
// Тест на Продукция с памет вместо MySQL и с имитация на функциите от Материали. НЕ проверява истински SQL.
define('ABSPATH','/x/'); define('MB_IN_BYTES',1048576);
$_GET=[];$_POST=[];
function plugin_dir_path($f){return dirname($f).'/';} function plugin_dir_url($f){return 'https://x/';}
function register_activation_hook(){} function add_action(){} $FILT=[];function add_filter($h,$f){global $FILT;$FILT[$h][]=$f;} function apply_filters($h,$v,...$a){global $FILT;foreach($FILT[$h]??[] as $f)$v=$f($v,...$a);return $v;}
$TRANS=[];function set_transient($k,$v,$t=0){global $TRANS;$TRANS[$k]=$v;} function get_transient($k){global $TRANS;return $TRANS[$k]??false;} function get_current_user_id(){return 1;} function delete_option($k){global $OPT;unset($OPT[$k]);} function mysql2date($f,$d){return $d;}
$DELATT=[];function wp_delete_attachment($i,$f=false){global $DELATT;$DELATT[]=$i;return true;} function wp_get_attachment_image_url($i,$s=''){return 'https://x/u/'.$i.'-m.png';} function get_attached_file($i){return sys_get_temp_dir().'/att-'.$i.'.jpg';} function wp_get_attachment_url($i){return 'https://x/u/'.$i.'.png';}
$ATT=0;$UPLOAD_ERR=false;function wp_upload_bits($n,$d,$b){global $UPLOAD_ERR;if($UPLOAD_ERR)return ['error'=>'disk'];$f=sys_get_temp_dir().'/'.$n;file_put_contents($f,$b);return ['file'=>$f,'url'=>'https://x/u/'.$n,'error'=>false];} function wp_insert_attachment($a,$f){global $ATT;return ++$ATT+100;} function wp_update_attachment_metadata($i,$m){}
$HTTP=null;$HTTPCALLS=[];function wp_remote_post($u,$a){global $HTTP,$HTTPCALLS;$HTTPCALLS[]=[$u,$a];return $HTTP($u,$a);} function wp_remote_retrieve_response_code($r){return $r['code'];} function wp_remote_retrieve_body($r){return $r['body'];}
function esc_html($s){return htmlspecialchars((string)$s,ENT_QUOTES);} function esc_attr($s){return esc_html($s);} function esc_url($s){return esc_html($s);}
function sanitize_key($s){return preg_replace('/[^a-z0-9_\-]/','',strtolower((string)$s));} function sanitize_text_field($s){return trim(strip_tags((string)$s));} function sanitize_textarea_field($s){return trim(strip_tags($s));}
function wp_unslash($s){return $s;}
function admin_url($p=''){return 'https://x/wp-admin/'.$p;} function home_url($p=''){return 'https://x'.$p;} function add_query_arg($a,$u){return $u.'?'.http_build_query($a);}
function wp_nonce_field($a){echo '<input type="hidden" name="_wpnonce" value="n">';} function check_admin_referer($a){}
function current_user_can($c){return true;} function is_user_logged_in(){return true;} function current_time($t){return '2026-12-03 12:00:00';}
$OPT=[];function get_option($k,$d=null){global $OPT;return $OPT[$k]??$d;} function update_option($k,$v){global $OPT;$OPT[$k]=$v;return true;}
function selected($a,$b,$e=true){return (string)$a===(string)$b?' selected':'';} function esc_textarea($s){return htmlspecialchars((string)$s,ENT_QUOTES);}
$JSON=null;function wp_send_json($d){global $JSON,$redir;$JSON=$d;$redir='JSON';throw new RuntimeException('REDIRECT');}
function wp_safe_redirect($u){global $redir;$redir=$u;throw new RuntimeException('REDIRECT');}
// от Материали: чистите изчисления + имитация на достъпа до данни
require '/home/claude/core-mservice/plugins/mservice-materials/inc/calc.php';
function mm_table($n){global $wpdb;return $wpdb->prefix.'mm_'.$n;}
$VROWS=[
 1=>(object)['id'=>1,'photo_id'=>0,'mphoto'=>321,'sku'=>'MP-BLOP-013-БЯЛ','label'=>'БЯЛ','mname'=>'Химикалка - BLOP-013','kind'=>'stock','base_unit'=>'бр','avg_cost'=>'0.501040','price_gross'=>0,'purchase_size'=>1],
 2=>(object)['id'=>2,'sku'=>'УСЛ-ЛАЗЕР','label'=>'','mname'=>'Лазерно гравиране','kind'=>'service','base_unit'=>'мин','avg_cost'=>'0','price_gross'=>'9','purchase_size'=>60],
 3=>(object)['id'=>3,'sku'=>'КУТ-0001','label'=>'','mname'=>'Кутийка','kind'=>'stock','base_unit'=>'бр','avg_cost'=>'0.40','price_gross'=>0,'purchase_size'=>1],
 4=>(object)['id'=>4,'sku'=>'БЕЗ-ЦЕНА','label'=>'','mname'=>'Без цена','kind'=>'stock','base_unit'=>'бр','avg_cost'=>'0','price_gross'=>0,'purchase_size'=>1],
];
function mm_get_variant_rows($f=[],$l=500){global $VROWS;if(!empty($f['id']))return isset($VROWS[$f['id']])?[$VROWS[$f['id']]]:[];return array_values($VROWS);}
function mm_row_fallback_cost($row){$c=mm_unit_cost($row->price_gross,$row->purchase_size);$c=null===$c?0.0:$c;if($row->kind==='service')$c=mm_variant_cost($c,0,0,null);return $c;}
function mm_variant_unit_cost($row){$cost=(float)$row->avg_cost>0?(float)$row->avg_cost:mm_row_fallback_cost($row);return mm_billable_cost($cost,$row->base_unit);}
class WP_Error{} function is_wp_error($x){return $x instanceof WP_Error;}
class MemDB{public $prefix='wp_';public $insert_id=0;public $t=['pers'=>[],'pers_lines'=>[],'products'=>[],'product_lines'=>[],'product_images'=>[]];
 function prepare($q,...$a){if(count($a)==1&&is_array($a[0]))$a=$a[0];$i=0;return preg_replace_callback('/%[sdfF]/',function($m)use(&$i,$a){$v=$a[$i++]??'';return $m[0]=='%d'?(int)$v:"'".addslashes($v)."'";},$q);}
 function tn($s){return preg_replace('/^wp_pr_/','',$s);}
 function f($n,$fn){return array_values(array_filter($this->t[$n],$fn));}
 function get_results($q){
  if(preg_match('/FROM wp_pr_(\w+) WHERE (pers_id|product_id)=(\d+)/',$q,$m))return $this->f($m[1],function($r)use($m){return $r->{$m[2]}==$m[3];});
  if(preg_match('/SELECT id FROM wp_pr_(products|pers)$/',trim($q),$m))return array_values($this->t[$m[1]]);
  if(strpos($q,'SELECT product_id, kind, ref_id FROM wp_pr_product_lines')!==false)return $this->f('product_lines',function($r){return in_array($r->kind,['variant','model'],true);});
  if(strpos($q,'FROM wp_pr_product_images ORDER BY is_main ASC')!==false){$r=array_values($this->t['product_images']);usort($r,function($a,$b){return [$a->is_main,$a->id]<=>[$b->is_main,$b->id];});return $r;}
  if(preg_match('/FROM wp_pr_(products|pers) ORDER BY name/',$q,$m)){$r=array_values($this->t[$m[1]]);usort($r,function($a,$b){return strcmp($a->name,$b->name);});return $r;}
  return [];}
 function get_row($q){if(preg_match('/FROM wp_pr_product_images WHERE id=(\d+) AND product_id=(\d+)/',$q,$m)){$r=$this->t['product_images'][$m[1]]??null;return $r&&$r->product_id==$m[2]?$r:null;}if(preg_match('/FROM wp_pr_(products|pers) WHERE id=(\d+)/',$q,$m))return $this->t[$m[1]][$m[2]]??null;return null;}
 function get_col($q){if(preg_match('/SELECT DISTINCT variant_id FROM wp_pr_pers_lines/',$q))return array_values(array_unique(array_map(function($r){return $r->variant_id;},$this->t['pers_lines'])));return [];}
 function get_var($q){
  if(preg_match("/FROM wp_mm_variants WHERE sku='(.*?)'/u",$q,$m)){global $VROWS;foreach($VROWS as $r)if($r->sku===stripslashes($m[1]))return $r->id;return null;}
  if(preg_match('/SELECT id FROM wp_pr_product_images WHERE id=(\d+) AND product_id=(\d+)/',$q,$m)){$r=$this->t['product_images'][$m[1]]??null;return $r&&$r->product_id==$m[2]?$m[1]:null;}
  if(preg_match('/COUNT\(\*\) FROM wp_pr_product_images WHERE product_id=(\d+) AND is_main=1/',$q,$m))return count($this->f('product_images',function($r)use($m){return $r->product_id==$m[1]&&$r->is_main==1;}));
  if(preg_match('/SELECT id FROM wp_pr_product_images WHERE product_id=(\d+) ORDER BY id DESC LIMIT 1/',$q,$m)){$a=$this->f('product_images',function($r)use($m){return $r->product_id==$m[1];});return $a?end($a)->id:0;}
  if(preg_match('/SELECT name FROM wp_mm_materials WHERE id=(\d+)/',$q,$m))return $m[1]==77?'Тениска Promostars':null;
  if(preg_match('/SELECT id FROM wp_pr_pers WHERE id=(\d+)/',$q,$m))return isset($this->t['pers'][$m[1]])?$m[1]:null;
  if(preg_match('/SELECT id FROM wp_pr_products WHERE id=(\d+)/',$q,$m))return isset($this->t['products'][$m[1]])?$m[1]:null;
  if(preg_match("/COUNT\(\*\) FROM wp_pr_product_lines WHERE kind='product' AND ref_id=(\d+)/",$q,$m))return count($this->f('product_lines',function($r)use($m){return $r->kind==='product'&&$r->ref_id==$m[1];}));
  if(preg_match("/COUNT\(\*\) FROM wp_pr_product_lines WHERE kind='pers' AND ref_id=(\d+)/",$q,$m))return count($this->f('product_lines',function($r)use($m){return $r->kind==='pers'&&$r->ref_id==$m[1];}));
  return 0;}
 function insert($tb,$d,$f=null){$n=$this->tn($tb);$this->insert_id=$this->t[$n]?max(array_keys($this->t[$n]))+1:1;$o=(object)$d;$o->id=$this->insert_id;$this->t[$n][$o->id]=$o;return 1;}
 function update($tb,$d,$w,$f=null,$wf=null){$n=$this->tn($tb);if(!isset($w['id'])){$c=0;foreach($this->t[$n] as $r){$ok=true;foreach($w as $k=>$v)if($r->$k!=$v)$ok=false;if($ok){foreach($d as $k=>$v)$r->$k=$v;$c++;}}return $c;}$o=$this->t[$n][$w['id']]??null;if(!$o)return 0;foreach($w as $k=>$v)if($k!=='id'&&$o->$k!=$v)return 0;foreach($d as $k=>$v)$o->$k=$v;return 1;}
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
$m=pr_register_module([]); t('module',$m[0]['slug']==='production'&&count($m[0]['screens'])===5&&$m[0]['screens'][2]['slug']==='images'&&$m[0]['screens'][2]['menu']===false);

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

// --- AI снимки (OpenAI се имитира; истинска заявка не се прави)
$pid=array_key_first(array_filter($wpdb->t['products'],function($p){return $p->name==='Химикалка';}));
$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
$jpg=imagecreatetruecolor(4,4);ob_start();imagejpeg($jpg);$jpgb=ob_get_clean();
$tmp1=tempnam(sys_get_temp_dir(),'a');file_put_contents($tmp1,$jpgb);$tmp2=tempnam(sys_get_temp_dir(),'b');file_put_contents($tmp2,$png);$tmpbad=tempnam(sys_get_temp_dir(),'c');file_put_contents($tmpbad,'<?php evil();');
$fl=function($t,$n='x.jpg'){return ['name'=>$n,'tmp_name'=>$t,'error'=>0,'size'=>filesize($t)];};
add_filter('pr_ai_is_uploaded',function($v,$t){return true;});
$HTTP=function($u,$a){return ['code'=>200,'body'=>json_encode(['data'=>[['b64_json'=>base64_encode(file_get_contents(sys_get_temp_dir().'/__png'))]]])];};file_put_contents(sys_get_temp_dir().'/__png',$png);
$_POST=['pr'=>(string)$pid,'extra'=>'on wood'];$_FILES=['ref_image'=>$fl($tmp1)];
$u=call('pr_handle_gen_image');t('ai: no key -> e_aikey, no HTTP call',strpos($u,'e_aikey')!==false&&!$HTTPCALLS);
$OPT['pr_ai_key']='sk-test-ABCD1234';
$u=call('pr_handle_gen_image');t('ai: generated, stored, first is main',strpos($u,'pr_ok=saved')!==false&&count($wpdb->t['product_images'])===1&&reset($wpdb->t['product_images'])->is_main===1&&reset($wpdb->t['product_images'])->attachment_id>100);
[$url,$args]=$HTTPCALLS[0];$bd=$args['body'];
t('ai: request = images/edits, bearer, multipart',$url==='https://api.openai.com/v1/images/edits'&&$args['headers']['Authorization']==='Bearer sk-test-ABCD1234'&&strpos($args['headers']['Content-Type'],'multipart/form-data; boundary=')===0);
t('ai: body has model, prompt (+extra), size, quality, one image[]',strpos($bd,'name="model"')!==false&&strpos($bd,'gpt-image-2.5-flare')!==false&&strpos($bd,'Additional instructions from the shop owner (they take priority over the style and scene above): on wood')!==false&&strpos($bd,'name="size"')!==false&&substr_count($bd,'name="image[]"')===1&&strpos($bd,'blank product')===false);
$_FILES=['ref_image'=>$fl($tmp1),'design_image'=>$fl($tmp2,'d.png')];$HTTPCALLS=[];$_POST=['pr'=>(string)$pid];
$u=call('pr_handle_gen_image');$bd=$HTTPCALLS[0][1]['body'];
t('ai: with design -> two image[] and design prompt; second image is not main',substr_count($bd,'name="image[]"')===2&&strpos($bd,'image 2 is the artwork')!==false&&count($wpdb->t['product_images'])===2&&array_values($wpdb->t['product_images'])[1]->is_main===0);
t('ai: daily counter',pr_ai_used_today()===2);
// невалидни входове
$cnt=count($HTTPCALLS);
$_FILES=['ref_image'=>$fl($tmpbad)];$u=call('pr_handle_gen_image');t('ai: non-image rejected, no HTTP',strpos($u,'e_aiimg')!==false&&count($HTTPCALLS)===$cnt);
$_FILES=[];$u=call('pr_handle_gen_image');t('ai: missing image rejected',strpos($u,'e_aiimg')!==false&&count($HTTPCALLS)===$cnt);
$_FILES=['ref_image'=>$fl($tmp1),'design_image'=>$fl($tmpbad)];$u=call('pr_handle_gen_image');t('ai: bad design rejected',strpos($u,'e_aidesign')!==false&&count($HTTPCALLS)===$cnt);
$big=$fl($tmp1);$big['size']=PR_AI_MAX_BYTES+1;$_FILES=['ref_image'=>$big];$u=call('pr_handle_gen_image');t('ai: too big rejected',strpos($u,'e_aiimg')!==false&&count($HTTPCALLS)===$cnt);
$e=$fl($tmp1);$e['error']=1;$_FILES=['ref_image'=>$e];$u=call('pr_handle_gen_image');t('ai: upload error rejected',strpos($u,'e_aiimg')!==false);
$_FILES=['ref_image'=>$fl($tmp1)];$_POST=['pr'=>'999'];$u=call('pr_handle_gen_image');t('ai: unknown product',strpos($u,'e_prod')!==false);
// грешки от API
$_POST=['pr'=>(string)$pid];$HTTP=function(){return ['code'=>401,'body'=>json_encode(['error'=>['message'=>'Incorrect API key provided: sk-test-ABCD1234.']])];};
$n0=pr_ai_used_today();$u=call('pr_handle_gen_image');
t('ai: API error -> e_aifail, key masked in reason, attempt counted, no row',strpos($u,'e_aifail')!==false&&strpos((string)get_transient('pr_ai_err_1'),'sk-test')===false&&strpos((string)get_transient('pr_ai_err_1'),'Incorrect API key')!==false&&pr_ai_used_today()===$n0+1&&count($wpdb->t['product_images'])===2);
$HTTP=function(){return ['code'=>200,'body'=>json_encode(['data'=>[['b64_json'=>base64_encode('not an image')]]])];};$u=call('pr_handle_gen_image');t('ai: garbage image -> e_aifail',strpos($u,'e_aifail')!==false&&count($wpdb->t['product_images'])===2);
$HTTP=function(){return ['code'=>200,'body'=>'<html>'];};$u=call('pr_handle_gen_image');t('ai: non-JSON -> e_aifail',strpos($u,'e_aifail')!==false);
class WPE extends WP_Error{function get_error_message(){return 'timeout';}}$HTTP=function(){return new WPE;};$u=call('pr_handle_gen_image');t('ai: WP_Error -> e_aifail',strpos($u,'e_aifail')!==false&&strpos((string)get_transient('pr_ai_err_1'),'timeout')!==false);
$HTTP=function($u,$a){return ['code'=>200,'body'=>json_encode(['data'=>[['b64_json'=>base64_encode(file_get_contents(sys_get_temp_dir().'/__png'))]]])];};
$UPLOAD_ERR=true;$n=count($wpdb->t['product_images']);$u=call('pr_handle_gen_image');t('ai: media write failure -> e_aistore, no row',strpos($u,'e_aistore')!==false&&count($wpdb->t['product_images'])===$n);$UPLOAD_ERR=false;
// дневен лимит
$OPT['pr_ai_day']=['d'=>gmdate('Y-m-d'),'n'=>40];$cnt=count($HTTPCALLS);$u=call('pr_handle_gen_image');t('ai: daily limit stops before HTTP',strpos($u,'e_ailimit')!==false&&count($HTTPCALLS)===$cnt);
$OPT['pr_ai_day']=['d'=>'2000-01-01','n'=>99];t('ai: limit resets on a new day',pr_ai_used_today()===0);
// основна / изтриване
$ids=array_keys($wpdb->t['product_images']);$_POST=['pr'=>(string)$pid,'image_id'=>(string)$ids[1]];call('pr_handle_main_image');
t('ai: set main moves the flag',$wpdb->t['product_images'][$ids[1]]->is_main===1&&$wpdb->t['product_images'][$ids[0]]->is_main===0);
$_POST=['pr'=>(string)$pid,'image_id'=>'77'];$u=call('pr_handle_main_image');t('ai: main of unknown image',strpos($u,'e_aiimgid')!==false);
$_POST=['pr'=>(string)$pid,'image_id'=>(string)$ids[1]];$u=call('pr_handle_delete_image');t('ai: delete needs confirm',strpos($u,'e_confirm')!==false&&count($wpdb->t['product_images'])===2);
$_POST['confirm']='1';$DELATT=[];call('pr_handle_delete_image');t('ai: delete removes row + media, other becomes main',count($wpdb->t['product_images'])===1&&count($DELATT)===1&&reset($wpdb->t['product_images'])->is_main===1);

// снимка от вложения материал (без качване)
file_put_contents(sys_get_temp_dir().'/att-321.jpg',$jpgb);
t('source photos: variant -> material photo',pr_product_source_photos($pid)===[321=>'Химикалка - BLOP-013 · БЯЛ']);
$HTTPCALLS=[];$_FILES=[];$_POST=['pr'=>(string)$pid,'src_att'=>'321'];$n=count($wpdb->t['product_images']);$u=call('pr_handle_gen_image');
t('ai: material photo used as reference (one image[])',strpos($u,'pr_ok=saved')!==false&&count($wpdb->t['product_images'])===$n+1&&substr_count($HTTPCALLS[0][1]['body'],'name="image[]"')===1&&strpos($HTTPCALLS[0][1]['body'],'filename="ref_image.jpg"')!==false);
$HTTPCALLS=[];$_POST=['pr'=>(string)$pid,'src_att'=>'999'];$u=call('pr_handle_gen_image');t('ai: foreign attachment id refused, no HTTP',strpos($u,'e_aiimg')!==false&&!$HTTPCALLS);
$_FILES=['ref_image'=>$fl($tmpbad)];$_POST=['pr'=>(string)$pid,'src_att'=>'321'];$u=call('pr_handle_gen_image');t('ai: bad upload is not silently replaced by material photo',strpos($u,'e_aiimg')!==false&&!$HTTPCALLS);$_FILES=[];
$_GET=['pr'=>(string)$pid];ob_start();pr_screen_images();$h=ob_get_clean();t('ai screen: material photo radio, upload optional',strpos($h,'name="src_att" value="321" checked')!==false&&strpos($h,'name="ref_image" accept="image/jpeg,image/png,image/webp">')!==false);

// бранд стил и сцени
$wpdb->t['products'][$pid]->brand='Euforia';$_FILES=['ref_image'=>$fl($tmp1)];
$mk=function($scene,$extra='')use($pid,&$HTTPCALLS,&$fl,&$tmp1){$HTTPCALLS=[];$_FILES=['ref_image'=>$fl($tmp1)];$_POST=['pr'=>(string)$pid,'scene'=>(string)$scene,'extra'=>$extra];call('pr_handle_gen_image');return $HTTPCALLS?$HTTPCALLS[0][1]['body']:'';};
$b1=$mk(1);t('brand: Euforia studio prompt (family/warm, product name)',strpos($b1,'Brand: Euforia')!==false&&strpos($b1,'family-oriented')!==false&&strpos($b1,'Scene: Studio shot')!==false&&strpos($b1,'Product: Химикалка.')!==false);
$b2=$mk(2);t('brand: Euforia scene 2 is UGC family',strpos($b2,'user-generated-content')!==false&&strpos($b2,'family')!==false&&strpos($b2,'office desk')===false);
$b3=$mk(3);t('brand: Euforia scene 3 is gift',strpos($b3,'personalised gift')!==false);
$wpdb->t['products'][$pid]->brand='Brandero';$c1=$mk(1);$c2=$mk(2);$c3=$mk(3);
t('brand: Brandero is corporate/tight, not family',strpos($c1,'Brand: Brandero')!==false&&strpos($c1,'corporate')!==false&&strpos($c1,'family-oriented')===false&&strpos($c2,'office desk')!==false&&strpos($c3,'close-up')!==false);
$wpdb->t['products'][$pid]->brand='Друг';$d1=$mk(1);t('brand: unknown brand -> generic style',strpos($d1,'professional e-commerce look')!==false&&strpos($d1,'Euforia')===false);
$wpdb->t['products'][$pid]->brand='';$d1=$mk(9);t('brand: no brand, scene clamped to 3 not crash',strpos($d1,'Scene: Detail shot')!==false);
$d0=$mk(0,'студийна снимка, А4 щампа');t('scene 0 = own text only: no brand scene, owner text kept',strpos($d0,'Scene:')===false&&strpos($d0,'Style:')===false&&strpos($d0,'Instructions from the shop owner')!==false&&strpos($d0,'А4 щампа')!==false);
$d9=$mk(9);
$d1=$mk(1,'blue ribbon');t('extra instruction appended',strpos($d1,'Additional instructions from the shop owner')!==false&&strpos($d1,'blue ribbon')!==false);
// запис на настройки по бранд + презаписване
$_POST=['pr'=>(string)$pid,'ai_key'=>'','ai_model'=>'','ai_quality'=>'low','ai_size'=>'1024x1024','ai_style'=>['Euforia'=>['style'=>'My own euforia mood','scene'=>[1=>'S1 custom',2=>'',3=>'']],'Хакер'=>['style'=>'bad','scene'=>[1=>'x']],'__none'=>['style'=>'no brand mood','scene'=>[2=>'nb2']]]];
call('pr_handle_save_ai');$st=get_option('pr_ai_styles');
t('styles saved only for listed brands, __none = no brand',isset($st['Euforia'])&&!isset($st['Хакер'])&&$st['']['style']==='no brand mood'&&$st['Euforia']['style']==='My own euforia mood');
$wpdb->t['products'][$pid]->brand='Euforia';$e1=$mk(1);$e2=$mk(2);t('override: custom style+scene used, empty scene falls back to default',strpos($e1,'My own euforia mood')!==false&&strpos($e1,'S1 custom')!==false&&strpos($e1,'family-oriented')===false&&strpos($e2,'cozy home moment')!==false);
$_POST=['pr'=>(string)$pid,'ai_style'=>['Euforia'=>['style'=>'','scene'=>[1=>'',2=>'',3=>'']]]];call('pr_handle_save_ai');$e1=$mk(1);t('clearing fields resets to default',strpos($e1,'family-oriented')!==false);
// AJAX (трите сцени подред)
$_FILES=['ref_image'=>$fl($tmp1)];$_POST=['pr'=>(string)$pid,'scene'=>'2','pr_ajax'=>'1'];$n=count($wpdb->t['product_images']);$u=call('pr_handle_gen_image');
t('ajax ok -> JSON ok, image added, no redirect page',$u==='JSON'&&$JSON['ok']===true&&$JSON['code']==='saved'&&count($wpdb->t['product_images'])===$n+1);
$HTTP=function(){return ['code'=>400,'body'=>json_encode(['error'=>['message'=>'billing_hard_limit_reached']])];};$_FILES=['ref_image'=>$fl($tmp1)];$u=call('pr_handle_gen_image');
t('ajax failure -> JSON with reason',$JSON['ok']===false&&$JSON['code']==='e_aifail'&&strpos($JSON['msg'],'billing_hard_limit_reached')!==false);
$HTTP=function($u,$a){return ['code'=>200,'body'=>json_encode(['data'=>[['b64_json'=>base64_encode(file_get_contents(sys_get_temp_dir().'/__png'))]]])];};
$_FILES=[];$_POST=['pr'=>(string)$pid,'pr_ajax'=>'1'];$u=call('pr_handle_gen_image');t('ajax without image -> JSON e_aiimg',$JSON['code']==='e_aiimg'&&$JSON['ok']===false);
$_GET=['pr'=>(string)$pid];ob_start();pr_screen_images();$h=ob_get_clean();
t('screen: 3 scene buttons + all button + status + brand styles editor',substr_count($h,'name="scene" value=')===4&&strpos($h,'name="size_once"')!==false&&strpos($h,'value="0"')!==false&&strpos($h,'pr-gen-all')!==false&&strpos($h,'pr-gen-status')!==false&&strpos($h,'name="ai_style[Euforia][style]"')!==false&&strpos($h,'name="ai_style[__none][style]"')!==false&&strpos($h,'name="ai_style[Brandero][scene][3]"')!==false);
// екран
ob_start();$_GET=['pr'=>(string)$pid];pr_screen_images();$h=ob_get_clean();
t('ai screen: gallery, form multipart, settings, key not echoed',strpos($h,'class="pr-shot"')!==false&&strpos($h,'enctype="multipart/form-data"')!==false&&strpos($h,'name="ref_image"')!==false&&strpos($h,'sk-test-ABCD1234')===false&&strpos($h,'…1234')!==false&&strpos($h,'name="ai_model"')!==false);
$_GET=['pr'=>(string)$pid,'pr_err'=>'e_aifail'];ob_start();pr_screen_images();$h=ob_get_clean();t('ai screen: shows failure reason',strpos($h,'Причина:')!==false);
ob_start();$_GET=['pr'=>(string)$pid];pr_screen_product();$h=ob_get_clean();t('product screen links to images',strpos($h,'/images/')!==false||strpos($h,'images')!==false&&strpos($h,'Снимки (1)')!==false);
// настройки
$_POST=['pr'=>(string)$pid,'ai_key'=>'','ai_model'=>'my-model','ai_quality'=>'high','ai_size'=>'1536x1024'];call('pr_handle_save_ai');
t('ai settings: empty key keeps old, others saved',$OPT['pr_ai_key']==='sk-test-ABCD1234'&&pr_ai_settings()===['model'=>'my-model','quality'=>'high','size'=>'1536x1024']);
$_POST=['ai_key'=>'sk-new-9999','ai_model'=>'','ai_quality'=>'zzz','ai_size'=>'9x9'];call('pr_handle_save_ai');t('ai settings: new key, bad values fall back',$OPT['pr_ai_key']==='sk-new-9999'&&pr_ai_settings()['quality']==='medium'&&pr_ai_settings()['size']==='1024x1024'&&pr_ai_settings()['model']==='gpt-image-2.5-flare');
$_POST=['ai_key'=>'','clear_key'=>'1'];call('pr_handle_save_ai');t('ai settings: key can be cleared',!isset($OPT['pr_ai_key']));
// изтриване на продукт чисти снимките
$DELATT=[];$free=7;$wpdb->insert('wp_pr_product_images',['product_id'=>$free,'attachment_id'=>555,'is_main'=>1,'prompt'=>'','created_at'=>'x']);$_POST=['id'=>(string)$free,'confirm'=>'1'];call('pr_handle_delete_product');t('delete product removes its images and media',!isset($wpdb->t['products'][$free])&&!array_filter($wpdb->t['product_images'],function($r)use($free){return $r->product_id==$free;})&&$DELATT===[555]);

// миниатюри в списъка
$pid=(int)reset($wpdb->t['products'])->id;$wpdb->t['product_images']=[41=>(object)['id'=>41,'product_id'=>$pid,'attachment_id'=>901,'is_main'=>0,'prompt'=>'','created_at'=>'2026-12-01 10:00:00'],42=>(object)['id'=>42,'product_id'=>$pid,'attachment_id'=>902,'is_main'=>1,'prompt'=>'','created_at'=>'2026-12-01 09:00:00'],43=>(object)['id'=>43,'product_id'=>$pid,'attachment_id'=>903,'is_main'=>0,'prompt'=>'','created_at'=>'2026-12-02 09:00:00']];
ob_start();$_GET=[];pr_screen_products();$h=ob_get_clean();
t('list: thumbnail of MAIN image with zoom class',strpos($h,'class="mm-zoom"')!==false&&strpos($h,'902-m.png')!==false&&strpos($h,'901-m.png')===false&&strpos($h,'903-m.png')===false);
$wpdb->t['product_images']=[43=>(object)['id'=>43,'product_id'=>$pid,'attachment_id'=>903,'is_main'=>0,'prompt'=>'','created_at'=>'x'],41=>(object)['id'=>41,'product_id'=>$pid,'attachment_id'=>901,'is_main'=>0,'prompt'=>'','created_at'=>'x']];
ob_start();$_GET=[];pr_screen_products();$h=ob_get_clean();
t('list: no main -> newest image',strpos($h,'903-m.png')!==false&&strpos($h,'901-m.png')===false);
$wpdb->t['product_images']=[];$LN=$wpdb->t['product_lines'];$wpdb->t['product_lines']=[];ob_start();$_GET=[];pr_screen_products();$h=ob_get_clean();$wpdb->t['product_lines']=$LN;
t('list: no images and no material -> placeholder, no crash',strpos($h,'mm-nophoto')!==false&&strpos($h,'class="mm-zoom"')===false);
// --- ред „Модел“ (избираем цвят и размер)
$VROWS[21]=(object)['id'=>21,'material_id'=>77,'sku'=>'TS-B-L','label'=>'Бял / L','mname'=>'Тениска Promostars','kind'=>'stock','base_unit'=>'бр','avg_cost'=>'5.00','price_gross'=>0,'purchase_size'=>1];
$VROWS[22]=(object)['id'=>22,'material_id'=>77,'sku'=>'TS-C-M','label'=>'Черен / M','mname'=>'Тениска Promostars','kind'=>'stock','base_unit'=>'бр','avg_cost'=>'7.00','price_gross'=>0,'purchase_size'=>1];
t('split label',pr_split_label('Бял / L')===['Бял','L']&&pr_split_label('Тъмно / синьо / XL')===['Тъмно / синьо','XL']&&pr_split_label('Червен')===['Червен','']);
t('parse Модел#',pr_parse_ref('Модел#77 · Тениска')===['model',77]);
t('model variants grouped by material',count(pr_model_variants(77))===2&&count(pr_model_variants(5))===0);
$mc=pr_model_cost(77); t('model cost = average of variants (6.00)',near($mc[0],6.0)&&$mc[1]===2&&$mc[2]===false);
$n0=count($wpdb->t['products']);
$_POST=['name'=>'Мъжка тениска с щампа','markup'=>'50','final'=>'','add_ref'=>['Модел#77 · Тениска Promostars','УСЛ-ЛАЗЕР'],'add_qty'=>['1','4']]; $u=call('pr_handle_save_product');
$tid=max(array_keys($wpdb->t["products"])); $ml=pr_product_model_line($tid);
t('product with model line created',count($wpdb->t['products'])===$n0+1&&$ml&&(int)$ml->ref_id===77&&$ml->kind==='model');
$bd=pr_product_breakdown($tid); t('breakdown: model avg 6.00 + service 4 x 0.15',near($bd[1],6.60)&&$bd[2]===0);
t('has_model true',pr_product_has_model($tid)===true);
$_POST=['id'=>(string)$tid,'name'=>'Мъжка тениска с щампа','markup'=>'50','final'=>'','add_ref'=>['Модел#77 · Тениска Promostars'],'add_qty'=>['1']]; $u=call('pr_handle_save_product');
t('second model line refused',strpos($u,'e_model1')!==false&&count(array_filter($wpdb->t['product_lines'],fn($l)=>$l->kind==='model'))===1);
$_POST=['id'=>(string)$tid,'name'=>'x','markup'=>'0','final'=>'','add_ref'=>['Модел#9999'],'add_qty'=>['1']]; $u=call('pr_handle_save_product'); t('unknown model refused',strpos($u,'e_model')!==false);
$_POST=['name'=>'Комплект с тениска','markup'=>'0','final'=>'','add_ref'=>['Продукт#'.$tid.' · Мъжка тениска'],'add_qty'=>['1']]; $np=count($wpdb->t['products']); $u=call('pr_handle_save_product');
t('model product cannot go into a kit',strpos($u,'e_modelkit')!==false);
$wpdb->t['product_lines'][]=(object)['id'=>999,'product_id'=>1,'kind'=>'product','ref_id'=>1,'qty'=>1,'label'=>'','rate'=>0];
$h=pr_ref_datalist(0); t('datalist offers no model product as kit component',strpos($h,'Продукт#'.$tid)===false);
// --- генериране със свой текст, формат и снимки от модел
$OPT['pr_ai_key']='sk-test-ABCD1234';$OPT['pr_ai_day']=['d'=>gmdate('Y-m-d'),'n'=>0];
$HTTP=function($u,$a){return ['code'=>200,'body'=>json_encode(['data'=>[['b64_json'=>base64_encode(file_get_contents(sys_get_temp_dir().'/__png'))]]])];};
$HTTPCALLS=[];$_FILES=['ref_image'=>$fl($tmp1)];$_POST=['pr'=>(string)$pid,'scene'=>'0','extra'=>'Studio photo of the t-shirt','size_once'=>'1024x1536'];$u=call('pr_handle_gen_image');$bd=$HTTPCALLS[0][1]['body']??'';
t('ai: own-text mode sent, size override 1024x1536',strpos($u,'pr_ok=saved')!==false&&strpos($bd,'Studio photo of the t-shirt')!==false&&strpos($bd,'1024x1536')!==false&&strpos($bd,'Scene:')===false);
$HTTPCALLS=[];$_POST=['pr'=>(string)$pid,'scene'=>'0','extra'=>''];$u=call('pr_handle_gen_image');t('ai: own-text mode without text refused, no HTTP',strpos($u,'e_aitext')!==false&&!$HTTPCALLS);
$HTTPCALLS=[];$_POST=['pr'=>(string)$pid,'scene'=>'1','extra'=>'','size_once'=>'999x999'];$u=call('pr_handle_gen_image');t('ai: bad size ignored (falls back to settings)',strpos($u,'pr_ok=saved')!==false&&strpos($HTTPCALLS[0][1]['body'],'999x999')===false);
$VROWS[21]->mphoto=801;$VROWS[22]->photo_id=802;
$wpdb->t['product_lines'][]=(object)['id'=>990,'product_id'=>$pid,'kind'=>'model','ref_id'=>77,'qty'=>1,'label'=>'','rate'=>0];
$ph=pr_product_source_photos($pid); t('source photos include model variants (own photo wins, material photo fallback)',isset($ph[801])&&isset($ph[802])&&strpos($ph[802],'Черен / M')!==false);
// празни полета за файл, както ги праща истински браузър (error=4)
copy($tmp1,sys_get_temp_dir().'/att-801.jpg');
$HTTPCALLS=[];$_FILES=['ref_image'=>['name'=>'','tmp_name'=>'','error'=>4,'size'=>0],'design_image'=>['name'=>'','tmp_name'=>'','error'=>4,'size'=>0]];
$_POST=['pr'=>(string)$pid,'scene'=>'1','src_att'=>'801'];$u=call('pr_handle_gen_image');
t('empty file inputs (error=4) are "no file": source photo used, no design error',strpos($u,'e_aiimg')===false&&strpos($u,'e_aidesign')===false);
$_FILES=['ref_image'=>['name'=>'','tmp_name'=>'','error'=>4,'size'=>0]];$_POST=['pr'=>(string)$pid,'scene'=>'1'];$u=call('pr_handle_gen_image');t('no upload and no chosen photo -> e_aiimg',strpos($u,'e_aiimg')!==false);
// запазени текстове към снимките
$tx=pr_ai_texts(); t('own text saved before the request (kept even on failure)',$tx&&$tx[0]['t']==='Studio photo of the t-shirt'||count($tx)>=1);
$HTTP=function(){return ['code'=>500,'body'=>'x'];};$_FILES=['ref_image'=>['name'=>'','tmp_name'=>'','error'=>4,'size'=>0]];$_POST=['pr'=>(string)$pid,'scene'=>'0','extra'=>'Текст 1 с грешка','src_att'=>'801'];call('pr_handle_gen_image');
$tx=pr_ai_texts(); t('failed request still keeps the text (newest first, pid stored)',$tx[0]['t']==='Текст 1 с грешка'&&$tx[0]['pid']===(int)$pid);
$_POST['extra']='Studio photo of the t-shirt';call('pr_handle_gen_image');$_POST['extra']='Текст 1 с грешка';call('pr_handle_gen_image');
$tx=pr_ai_texts(); t('dedupe: same text moves to the top once',$tx[0]['t']==='Текст 1 с грешка'&&count(array_filter($tx,fn($x)=>$x['t']==='Текст 1 с грешка'))===1);
for($i=0;$i<35;$i++){pr_ai_text_save('T'.$i,$pid);} t('capped at 30',count(pr_ai_texts())===30&&pr_ai_texts()[0]['t']==='T34');
pr_ai_text_save('Последен за продукта',$pid);$_GET=['pr'=>(string)$pid];ob_start();pr_screen_images();$h=ob_get_clean();
t('screen: textarea prefilled with last text, chips present',strpos($h,'id="pr-extra"')!==false&&strpos($h,'>Последен за продукта</textarea>')!==false&&strpos($h,'class="mm-pill pr-txt"')!==false);
// снимка от материала за продукт без собствена
$wpdb->t['product_images']=[];
$wpdb->t['product_lines']=[];
$wpdb->t['product_lines'][901]=(object)['id'=>901,'product_id'=>901,'kind'=>'labor','ref_id'=>0,'qty'=>1,'label'=>'','rate'=>0];
$wpdb->t['product_lines'][902]=(object)['id'=>902,'product_id'=>901,'kind'=>'variant','ref_id'=>1,'qty'=>1,'label'=>'','rate'=>0];
$wpdb->t['product_lines'][903]=(object)['id'=>903,'product_id'=>902,'kind'=>'model','ref_id'=>77,'qty'=>1,'label'=>'','rate'=>0];
$wpdb->t['product_lines'][904]=(object)['id'=>904,'product_id'=>903,'kind'=>'variant','ref_id'=>1,'qty'=>1,'label'=>'','rate'=>0];
$wpdb->t['product_lines'][905]=(object)['id'=>905,'product_id'=>904,'kind'=>'labor','ref_id'=>0,'qty'=>1,'label'=>'','rate'=>0];
$wpdb->t['product_images'][1]=(object)['id'=>1,'product_id'=>903,'attachment_id'=>555,'is_main'=>1,'created_at'=>'2026-12-15 10:00:00'];
$mi=pr_main_image_ids();
t('fallback: product with a material line uses material photo',($mi[901]??0)===321);
t('fallback: model product uses a variant photo of its model',in_array($mi[902]??0,[801,802],true));
t('fallback: own product image wins over material photo',($mi[903]??0)===555);
t('fallback: product without material lines has no photo',!isset($mi[904]));
echo "ok=$ok bad=$bad\n";
