<?php
// Тест на импорта с истинския PDF и с памет вместо MySQL (разпознава само заявките, които кодът ползва). НЕ проверява истински SQL.
define('ABSPATH','/x/'); define('MB_IN_BYTES',1048576); define('HOUR_IN_SECONDS',3600);
$_GET=[];$_POST=[];$_FILES=[];
function plugin_dir_path($f){return dirname($f).'/';} function plugin_dir_url($f){return 'https://x/';}
function register_activation_hook(){} function add_action(){} function add_filter(){} function apply_filters($t,$v){return $v;}
function esc_html($s){return htmlspecialchars((string)$s,ENT_QUOTES);} function esc_attr($s){return esc_html($s);} function esc_url($s){return esc_html($s);}
function esc_url_raw($s){return $s;} function sanitize_key($s){return preg_replace('/[^a-z0-9_\-]/','',strtolower((string)$s));} function sanitize_text_field($s){return trim(strip_tags((string)$s));} function sanitize_textarea_field($s){return trim(strip_tags($s));}
function sanitize_file_name($s){return preg_replace('/[^A-Za-z0-9._-]/','-',$s);}
function wp_unslash($s){return $s;} function wp_strip_all_tags($s){return trim(strip_tags($s));}
function admin_url($p=''){return 'https://x/wp-admin/'.$p;} function home_url($p=''){return 'https://x'.$p;} function add_query_arg($a,$u){return $u.'?'.http_build_query($a);}
function wp_nonce_field($a){echo '<input type="hidden" name="_wpnonce" value="n">';} function check_admin_referer($a){}
function selected($a,$b,$e=true){return (string)$a===(string)$b?' selected':'';} function checked($a,$b,$e=true){return (string)$a===(string)$b?' checked':'';}
function current_user_can($c){return true;} function is_user_logged_in(){return true;} function get_current_user_id(){return 1;}
function mysql2date($f,$d){return $d;} function wp_date($f){return '2026-12-03';} function current_time($t){return '2026-12-03 12:00:00';}
function mm_is_uploaded_file($p){return true;} function wp_json_encode($d,$f=0){return json_encode($d,$f);}
function wp_safe_redirect($u){global $redir;$redir=$u;throw new RuntimeException('REDIRECT');} 
function wp_generate_password(){return 'tok'.mt_rand(100000,999999);} 
$T=[];function set_transient($k,$v,$t=0){global $T;$T[$k]=$v;} function get_transient($k){global $T;return $T[$k]??false;} function delete_transient($k){global $T;unset($T[$k]);}
function update_option(){} function get_option(){return '4';}
function wp_upload_bits($n,$d,$b){$f='/tmp/t/up-'.$n;file_put_contents($f,$b);return ['file'=>$f,'error'=>false];}
$ATT=0;function wp_insert_attachment($a,$f){global $ATT;return ++$ATT;} function wp_generate_attachment_metadata(){return [];} function wp_update_attachment_metadata(){}
function wp_get_attachment_image_url($id,$s){return $id?'https://x/i.jpg':false;}
class WP_Error{public $m;public $c;function __construct($c='',$m=''){$this->c=$c;$this->m=$m;}function get_error_message(){return $this->m;}} function is_wp_error($x){return $x instanceof WP_Error;}
class MemDB{public $prefix='wp_';public $insert_id=0;public $t=[];public $q=[];
 function __construct(){foreach(['suppliers','categories','materials','variants','movements','mf_entries'] as $n)$this->t[$n]=[];}
 function prepare($q,...$a){if(count($a)==1&&is_array($a[0]))$a=$a[0];$i=0;return preg_replace_callback('/%[sdfF]/',function($m)use(&$i,$a){$v=$a[$i++]??'';return $m[0]=='%d'?(int)$v:"'".addslashes($v)."'";},$q);}
 
 function esc_like($s){return $s;}
 function rows($n,$f){return array_values(array_filter($this->t[$n],$f));}
 function get_var($q){$this->q[]=$q;
  if(strpos($q,'information_schema')!==false)return 'InnoDB';
  if(preg_match("/FROM wp_mm_suppliers WHERE name='(.*?)'/",$q,$m)){foreach($this->t['suppliers'] as $r)if($r->name===stripslashes($m[1]))return $r->id;return null;}
  if(preg_match("/FROM wp_mm_movements WHERE variant_id=(\d+) AND source='import' AND doc_ref='(.*?)'/",$q,$m)){foreach($this->t['movements'] as $r)if($r->variant_id==$m[1]&&$r->source=='import'&&$r->doc_ref===stripslashes($m[2]))return $r->id;return null;}
  if(preg_match("/FROM wp_mm_movements WHERE variant_id=(\d+) AND source='import' AND doc_ref LIKE/",$q)){preg_match('/variant_id=(\d+)/',$q,$vm);foreach($this->t['movements'] as $r)if($r->variant_id==$vm[1]&&$r->source=='import'&&strpos($r->doc_ref,'количка #')!==false)return $r->id;return null;}
  if(preg_match("/FROM wp_mf_entries WHERE source='(.*?)' AND source_ref='(.*?)'/",$q,$m)){foreach($this->t['mf_entries'] as $r)if($r->source===$m[1]&&$r->source_ref===$m[2])return $r->id;return null;}
  if(preg_match("/FROM wp_mm_materials WHERE sku_base='(.*?)'/",$q,$m)){foreach($this->t['materials'] as $r)if(($r->sku_base??'')===$m[1])return $r->id;return null;}
  if(preg_match("/FROM wp_mm_categories WHERE LOWER\(name\)='(.*?)'/u",$q,$m)){foreach($this->t['categories'] as $r)if(mb_strtolower($r->name)===stripslashes($m[1]))return $r->id;return null;}
  if(preg_match('/SELECT kind FROM wp_mm_materials WHERE id=(\d+)/',$q,$m))return $this->t['materials'][$m[1]]->kind;
  return 0;}
 function get_row($q){$this->q[]=$q;
  if(preg_match('/FROM wp_mm_categories WHERE id=(\d+)/',$q,$m))return $this->t['categories'][$m[1]]??null;
  if(preg_match('/FROM wp_mm_materials WHERE id=(\d+)/',$q,$m))return $this->t['materials'][$m[1]]??null;
  if(preg_match("/FROM wp_mm_materials WHERE supplier_id=(\d+) AND supplier_sku='(.*?)'/",$q,$m)){foreach($this->t['materials'] as $r)if($r->supplier_id==$m[1]&&($r->supplier_sku??'')===$m[2])return $r;return null;}
  if(preg_match('/FROM wp_mm_variants WHERE id=(\d+)/',$q,$m))return $this->t['variants'][$m[1]]??null;
  if(strpos($q,'JOIN wp_mm_materials')!==false&&preg_match("/supplier_id=(\d+) AND v.supplier_code='(.*?)'/",$q,$m)){foreach($this->t['variants'] as $v){$mt=$this->t['materials'][$v->material_id];if($mt->supplier_id==$m[1]&&$v->supplier_code===$m[2]){$o=clone $v;$o->name=$mt->name;return $o;}}return null;}
  return null;}
 function get_col($q){return [];}
 function get_results($q){$this->q[]=$q;
  if(preg_match('/FROM wp_mm_categories/',$q))return array_values($this->t['categories']);
  if(strpos($q,'JOIN wp_mm_materials m')!==false&&strpos($q,'FROM wp_mm_variants v')!==false){$o=[];foreach($this->t['variants'] as $v){$mt=$this->t['materials'][$v->material_id];$r=clone $v;$r->mname=$mt->name;$r->kind=$mt->kind;$r->base_unit=$mt->base_unit;$r->mphoto=$mt->photo_id;$r->price_gross=$mt->price_gross;$r->purchase_size=$mt->purchase_size;$r->cname='';$r->sname='';$o[]=$r;}return $o;}
  if(preg_match('/FROM wp_mm_variants WHERE material_id=(\d+)/',$q,$m))return $this->rows('variants',function($r)use($m){return $r->material_id==$m[1];});
  return [];}
 function insert($tb,$d,$f=null){$n=preg_replace('/^wp_(mm_)?/','',$tb);$this->insert_id=count($this->t[$n])+1;$o=(object)$d;$o->id=$this->insert_id;
  if($n=='variants'){$o->supplier_code=$o->supplier_code??'';$o->stock_qty='0';$o->avg_cost='0';$o->photo_id=0;}
  if($n=='materials'){$o->photo_id=$o->photo_id??0;}
  if($n=='categories'){$o->next_seq=1;}
  $this->t[$n][$o->id]=$o;return 1;}
 function update($tb,$d,$w,$f=null,$wf=null){$n=preg_replace('/^wp_(mm_)?/','',$tb);$id=$w['id'];foreach($d as $k=>$v)$this->t[$n][$id]->$k=$v;return 1;}
 function query($q){$this->q[]=$q;
  if(preg_match('/UPDATE wp_mm_materials SET photo_id=(\d+) WHERE id=(\d+) AND photo_id=0/',$q,$m)){if(!$this->t['materials'][$m[2]]->photo_id)$this->t['materials'][$m[2]]->photo_id=$m[1];}
  if(preg_match('/UPDATE wp_mm_variants SET sell_price=\'?([\d.]+)\'? WHERE id=(\d+) AND \(sell_price IS NULL OR sell_price<=0\)/',$q,$m)){$v=$this->t['variants'][$m[2]]??null;if($v&&(!isset($v->sell_price)||$v->sell_price===null||(float)$v->sell_price<=0))$v->sell_price=$m[1];}
  return 1;}}
$wpdb=new MemDB;
$dir='/home/claude/core-mservice/plugins/';
require $dir.'mservice-materials/mservice-materials.php'; require $dir.'mservice-finance/mservice-finance.php';
$ok=0;$bad=0;function t($n,$c){global $ok,$bad;if($c)$ok++;else{$bad++;echo "FAIL: $n\n";}}
function near($a,$b,$e=1e-6){return abs($a-$b)<$e;}
function call($fn){global $redir;$redir='';try{$fn();}catch(RuntimeException $e){if($e->getMessage()!=='REDIRECT')throw $e;}return $redir;}

// разпределяне
$a=mm_alloc_by_value([2.5052,1.2744,37.4549],5.00); t('alloc sum',near(array_sum($a),5.0)); t('alloc cents',near(round($a[0]*100),$a[0]*100));
t('alloc zero',array_sum(mm_alloc_by_value([1,2],0))==0);
$a=mm_alloc_by_value([1,1,1],1.00); t('alloc thirds',near(array_sum($a),1.0));

// категория
$wpdb->t['categories'][1]=(object)['id'=>1,'name'=>'Химикали','code'=>'ХИМ','next_seq'=>1,'active'=>1];
// качване
$_FILES['pdf']=['tmp_name'=>'/tmp/t/o.pdf','error'=>0,'size'=>filesize('/tmp/t/o.pdf'),'name'=>'o.pdf'];
$_POST=['importer'=>'maxpen'];
$u=call('mm_handle_import_upload'); preg_match('/mm_tok=(\w+)/',$u,$m); $tok=$m[1]??''; t('upload token',$tok!=='');
$st=mm_import_state($tok); t('state rows',count($st['data']['rows'])===11); t('date optional',in_array($st['data']['date'],['','2026-11-27'],true));
// преглед
ob_start(); $_GET=['mm_tok'=>$tok]; mm_screen_import(); $h=ob_get_clean(); t('preview has select controls',strpos($h,'data-imp-all')!==false&&strpos($h,'data-imp-grp')!==false&&strpos($h,'mm-imp-sum')!==false&&strpos($h,'data-total=')!==false&&strpos($h,'mmImpInit')!==false);
t('name not hard-required in HTML',strpos($h,'data-need-name="1"')!==false&&!preg_match('/name="name\[\d+\]"[^>]*\brequired\b/',$h)); t('card-toggle js',strpos($h,'mm-card-off')!==false||strpos($h,'data-need-name')!==false);
// Макс Пен, формат „Код:“: колонтитул (©) между цените на последния ред не трябва да къса позицията (native четец без pdftotext)
$mpt="ПОРЪЧКА #42046\nAB-1\nКод: 111\nЦвят: ЧЕРЕН\n€1.00\n2\n€0.25\n€0.30\n€1.80\nAB-2\nКод: 222\nЦвят: БЯЛ\n€1.00\n2\n€0.25\n€0.30\n\n© 2004-2026 МАКС ПЕН ИНТЕРНЕШЪНЪЛ ЕООД. Изработка и поддръжка —\n© pkarolev\n€1.80\nМеждинна сума: €3.60\nОбщо: €3.60\n";
try{$mr=MM_Maxpen_PDF::parse($mpt);t('maxpen footer between prices',count($mr['rows'])===2&&abs($mr['sum']-3.6)<1e-9&&$mr['rows'][1]['qty']===2);}catch(Throwable $e){t('maxpen footer between prices: '.$e->getMessage(),false);}
$mbad=str_replace("€1.80\nМеждинна","\nМеждинна",$mpt);try{MM_Maxpen_PDF::parse($mbad);t('missing total still fails',false);}catch(Throwable $e){t('missing total still fails with diagnostics',strpos($e->getMessage(),'Прочетено:')!==false);}
t('preview models',substr_count($h,'→ нов материал')===8); t('preview thumbs',substr_count($h,'data:image/png')===11); t('preview no write',count($wpdb->t['materials'])===0&&count($wpdb->t['mf_entries'])===0);
t('preview 0.50104',strpos($h,'0,50')!==false);
// без име/категория -> спира преди записа
$_POST=['token'=>$tok,'ship'=>'0','ship_alloc'=>'1','pick'=>array_fill(0,11,1)]; $u=call('mm_handle_import_apply'); t('needs names',strpos($u,'e_imp_new')!==false&&count($wpdb->t['materials'])===0);
$_POST=['token'=>$tok,'create_only'=>'1','ship'=>'0','ship_alloc'=>'1','pick'=>array_fill(0,11,1),'name'=>[0=>'Само име0',1=>'',2=>'Име2'],'cat'=>[0=>1,2=>0]]; call('mm_handle_import_apply');
ob_start();$_GET=['mm_tok'=>$tok,'mm_err'=>'e_imp_new'];mm_screen_import();$hm=ob_get_clean();
t('miss: alert lists models',strpos($hm,'id="mm-imp-miss"')!==false&&strpos($hm,'липсва име')!==false&&strpos($hm,'липсва категория')!==false);
t('miss: red fields',substr_count($hm,'mm-field-err')>=3&&strpos($hm,'Липсва име')!==false&&strpos($hm,'mm-card-err')!==false);
t('miss: entered values kept',strpos($hm,'value="Само име0"')!==false&&strpos($hm,'value="Име2"')!==false&&strpos($hm,' selected')!==false);
t('miss: create_only kept and on top',preg_match('/name="create_only" value="1" checked/',$hm)&&strpos($hm,'name="create_only"')<strpos($hm,'class="mm-card'));
ob_start();$_GET=['mm_tok'=>$tok];mm_screen_import();$hn=ob_get_clean();t('no miss without error',strpos($hn,'mm-imp-miss')===false&&strpos($hn,'value="Само име0"')===false);

// пълно прилагане
$names=[];$cats=[];for($i=0;$i<8;$i++){$names[$i]='Мат '.$i;$cats[$i]=1;}
$_POST=['token'=>$tok,'date'=>'2026-11-27','ship'=>'0','ship_alloc'=>'1','pick'=>array_fill(0,11,1),'name'=>$names,'cat'=>$cats,'newcat'=>[0=>'Нова кат',1=>'нова КАТ'],'catalog'=>'0'];
$u=call('mm_handle_import_apply');
t('new cat created once',count($wpdb->t['categories'])===2&&$wpdb->t['categories'][2]->name==='Нова кат'&&$wpdb->t['categories'][2]->code!==''); t('materials 8',count($wpdb->t['materials'])===8); t('variants 11',count($wpdb->t['variants'])===11); t('movements 11',count($wpdb->t['movements'])===11);
$stock=0;foreach($wpdb->t['variants'] as $v)$stock+=$v->stock_qty; t('stock total 78',near($stock,78));
$v=null;foreach($wpdb->t['variants'] as $x)if($x->supplier_code==='109929')$v=$x; t('cost SUB-002A',$v&&near((float)$v->avg_cost,3.74549)&&near((float)$v->stock_qty,10));
t('photos',count(array_filter($wpdb->t['variants'],function($x){return $x->photo_id>0;}))===11);
t('finance one',count($wpdb->t['mf_entries'])===1); $e=reset($wpdb->t['mf_entries']); t('finance amount grand',near((float)$e->amount,115.1452)&&$e->type==='expense'&&$e->entry_date==='2026-11-27');
t('transient cleared',mm_import_state($tok)===null);
// повторно качване на същата поръчка: всичко е „вече заприходено“, нищо не се удвоява
$_FILES['pdf']['tmp_name']='/tmp/t/o.pdf'; $_POST=['importer'=>'maxpen']; $u=call('mm_handle_import_upload'); preg_match('/mm_tok=(\w+)/',$u,$m); $tok2=$m[1];
ob_start(); $_GET=['mm_tok'=>$tok2]; mm_screen_import(); $h=ob_get_clean(); t('rerun preview done',substr_count($h,'вече заприходено')===11&&substr_count($h,'→ съществуващ материал')===8);
$_POST=['token'=>$tok2,'ship'=>'0','ship_alloc'=>'1','pick'=>array_fill(0,11,1)]; call('mm_handle_import_apply');
$stock=0;foreach($wpdb->t['variants'] as $v)$stock+=$v->stock_qty; t('rerun no double',near($stock,78)&&count($wpdb->t['movements'])===11&&count($wpdb->t['materials'])===8&&count($wpdb->t['mf_entries'])===1);
// транспорт, разпределен по стойност
$wpdb2=null; $_POST=['importer'=>'maxpen']; $u=call('mm_handle_import_upload');
// нова поръчка с друг номер: имитираме с промяна на данните
preg_match('/mm_tok=(\w+)/',$u,$m);$tok3=$m[1];$s=$GLOBALS['T']['mm_imp_'.$tok3];$s['data']['order']='99999';$GLOBALS['T']['mm_imp_'.$tok3]=$s;
$_POST=['token'=>$tok3,'ship'=>'6,00','ship_alloc'=>'1','pick'=>array_fill(0,11,1)]; call('mm_handle_import_apply');
$stock=0;foreach($wpdb->t['variants'] as $v)$stock+=$v->stock_qty; t('2nd order doubles stock',near($stock,156));
$last=end($wpdb->t['movements']); $mvs=array_values($wpdb->t['movements']); $tot=0;for($i=11;$i<22;$i++)$tot+=$mvs[$i]->unit_cost*$mvs[$i]->qty; t('ship allocated to cent',near($tot,115.1147+6.0,0.01));
$ents=array_values($wpdb->t['mf_entries']); t('finance 2nd incl ship',count($ents)===2&&near((float)$ents[1]->amount,121.1452));
// частичен избор: само 2 позиции от нова поръчка
$_POST=['importer'=>'maxpen']; $u=call('mm_handle_import_upload'); preg_match('/mm_tok=(\w+)/',$u,$m);$tok4=$m[1];$s=$GLOBALS['T']['mm_imp_'.$tok4];$s['data']['order']='77777';$GLOBALS['T']['mm_imp_'.$tok4]=$s;
$_POST=['token'=>$tok4,'date'=>'2026-11-28','ship'=>'0','ship_alloc'=>'1','pick'=>[8=>1,9=>1]]; $before=count($wpdb->t['movements']); call('mm_handle_import_apply');
t('partial moves 2',count($wpdb->t['movements'])===$before+2); $en=array_values($wpdb->t['mf_entries']); $le=end($en); t('partial expense',near((float)$le->amount,37.4549+43.4997)&&strpos($le->source_ref,'77777-')===0);
// само създай материалите: без движения и без разход
$_POST=['importer'=>'maxpen']; $u=call('mm_handle_import_upload'); preg_match('/mm_tok=(\w+)/',$u,$m);$tok5=$m[1];$s=$GLOBALS['T']['mm_imp_'.$tok5];$s['data']['order']='88888';$s['data']['rows']=array_slice($s['data']['rows'],0,2);$s['data']['sum']=0;$GLOBALS['T']['mm_imp_'.$tok5]=$s;
$mb=count($wpdb->t['movements']);$eb=count($wpdb->t['mf_entries']);$vb=count($wpdb->t['variants']);$stb=0;foreach($wpdb->t['variants'] as $v)$stb+=$v->stock_qty;
ob_start();$_GET=['mm_tok'=>$tok5];mm_screen_import();$hh=ob_get_clean();t('preview has create_only box',strpos($hh,'name="create_only"')!==false);
$_POST=['token'=>$tok5,'create_only'=>'1','ship'=>'0','ship_alloc'=>'1','pick'=>[0=>1,1=>1],'name'=>[0=>'Нов А',1=>'Нов Б'],'cat'=>[0=>1,1=>1]]; call('mm_handle_import_apply');
$sta=0;foreach($wpdb->t['variants'] as $v)$sta+=$v->stock_qty;
t('create_only no movements/finance',count($wpdb->t['movements'])===$mb&&count($wpdb->t['mf_entries'])===$eb&&near($sta,$stb));
t('create_only creates or reuses variants',count($wpdb->t['variants'])>=$vb);
$_POST=['importer'=>'maxpen']; $u=call('mm_handle_import_upload'); preg_match('/mm_tok=(\w+)/',$u,$m);$tok5=$m[1]; $_POST=['token'=>$tok5,'ship'=>'0','pick'=>[]]; $u=call('mm_handle_import_apply'); t('none picked',strpos($u,'e_imp_none')!==false);
// надценка за препродажба при импорт: продажна цена от цената на бройка; вече зададена не се пипа
$_POST=['importer'=>'maxpen']; $u=call('mm_handle_import_upload'); preg_match('/mm_tok=(\w+)/',$u,$m);$tk=$m[1];$s=$GLOBALS['T']['mm_imp_'.$tk];$s['data']['order']='77777';$s['data']['rows']=array_slice($s['data']['rows'],0,2);$s['data']['sum']=0;$GLOBALS['T']['mm_imp_'.$tk]=$s;$rows2=$s['data']['rows'];
ob_start();$_GET=['mm_tok'=>$tk];mm_screen_import();$hh=ob_get_clean();t('preview has markup field',strpos($hh,'name="markup"')!==false);
$_POST=['token'=>$tk,'create_only'=>'1','markup'=>'80','ship'=>'0','ship_alloc'=>'1','pick'=>[0=>1,1=>1],'name'=>[0=>'Прод А',1=>'Прод Б'],'cat'=>[0=>1,1=>1]]; call('mm_handle_import_apply');
$okp=0;foreach($rows2 as $r){foreach($wpdb->t['variants'] as $v){if($v->supplier_code===(string)$r['code']&&isset($v->sell_price)&&near((float)$v->sell_price,round($r['total']/$r['qty']*1.8,2),0.011))$okp++;}}
t('import markup 80% sets sell price = cost x 1.8 on the chosen rows',$okp===2);
// SKU и име по кода на производителя
$skus=array_map(function($m){return $m->sku_base;},array_values($wpdb->t['materials'])); t('sku from model',in_array('MP-BLOP-013',$skus,true)&&in_array('MP-SUB-004',$skus,true));
$nm=array_map(function($m){return $m->name;},array_values($wpdb->t['materials'])); t('name with model',in_array('Мат 0 - BLOP-013',$nm,true));
// втора поръчка с нов цвят на познат модел и актуализиране на цена
$_POST=['importer'=>'maxpen']; $u=call('mm_handle_import_upload'); preg_match('/mm_tok=(\w+)/',$u,$m);$tok6=$m[1];$s=$GLOBALS['T']['mm_imp_'.$tok6];$s['data']['order']='88888';$s['data']['rows'][0]['code']='999001';$s['data']['rows'][0]['color']='ЗЕЛЕН';$s['data']['rows'][1]['total']=5.0;$s['data']['rows'][1]['qty']=5;$GLOBALS['T']['mm_imp_'.$tok6]=$s;
$nmat=count($wpdb->t['materials']);$_POST=['token'=>$tok6,'date'=>'2026-11-29','ship'=>'0','ship_alloc'=>'1','pick'=>[0=>1,1=>1]]; call('mm_handle_import_apply');
t('known model no new material',count($wpdb->t['materials'])===$nmat);
$gv=null;foreach($wpdb->t['variants'] as $v)if($v->supplier_code==='999001')$gv=$v; t('new color attached',$gv&&$gv->material_id==1&&$gv->label==='ЗЕЛЕН');
$v2=null;foreach($wpdb->t['variants'] as $v)if($v->supplier_code==='114033')$v2=$v; t('stock +5 and avg cost updated',$v2&&near((float)$v2->stock_qty,15)&&(float)$v2->avg_cost>0.5&&(float)$v2->avg_cost<1.0);
t('material price updated',near((float)$wpdb->t['materials'][1]->price_gross,1.0));
// приемане със сканиране
$cat=mm_receive_catalog(); t('catalog keys',isset($cat['MM000001'])&&isset($cat['MP-BLOP-013-БЯЛ'])&&isset($cat['114033'])); t('catalog cost',$cat['114033']['cost']!=='');
ob_start(); mm_screen_receive(); $h=ob_get_clean(); t('receive screen',strpos($h,'mm-rcv-data')!==false&&strpos($h,'mm-scan-in')!==false); file_put_contents('/tmp/t/receive.html',$h);
preg_match('/name="token" value="(\w+)"/',$h,$m);$rt=$m[1]; $stk=0;foreach($wpdb->t['variants'] as $v)$stk+=$v->stock_qty; $ent=count($wpdb->t['mf_entries']);
$_POST=['token'=>$rt,'doc_ref'=>'Ф-1','expense'=>'1','qty'=>[1=>'3',2=>'2'],'cost'=>[1=>'1,50',2=>'0.5']]; call('mm_handle_receive');
$stk2=0;foreach($wpdb->t['variants'] as $v)$stk2+=$v->stock_qty; t('receive stock +5',near($stk2,$stk+5)); t('receive expense 5.5',count($wpdb->t['mf_entries'])===$ent+1&&near((float)end($wpdb->t['mf_entries'])->amount,5.5));
$u=call('mm_handle_receive'); t('receive double submit blocked',strpos($u,'e_rcv_gone')!==false&&near(array_sum(array_map(function($v){return $v->stock_qty;},$wpdb->t['variants'])),$stk2));
$h2=''; ob_start(); mm_screen_receive(); ob_end_clean(); preg_match('/mm_rcv_(\w+)/',implode(',',array_keys($GLOBALS['T'])),$mm);
$tk=array_keys(array_filter(array_keys($GLOBALS['T']),function($k){return strpos($k,'mm_rcv_')===0&&strpos($k,'res')===false;}));$last=end($tk);$tokn=substr(array_keys($GLOBALS['T'])[$last],7);
$_POST=['token'=>$tokn,'qty'=>[1=>'0'],'cost'=>[1=>'1']]; $u=call('mm_handle_receive'); t('receive bad qty',strpos($u,'e_rcv_bad')!==false);
// ръчен запис
$_POST=['type'=>'income','amount'=>'10,50','date'=>'2026-12-01','category'=>'Тест']; call('mf_handle_add'); call(function(){$_POST['amount']='5';mf_handle_add();}); t('manual two',count($wpdb->t['mf_entries'])===7);

// --- Promostars: цял поток (синтетични данни, снимките са подставени)
$GLOBALS['FETCH']=[];
function wp_safe_remote_get($u,$a=[]){$GLOBALS['FETCH'][]=$u;$mode=$GLOBALS['MODE']??'ok';
 $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
 if(strpos($u,'/wp-json/')!==false){return $mode==='api'?['code'=>200,'body'=>json_encode([['images'=>[['src'=>'https://promostars.bg/wp-content/uploads/api.png']]]])]:['code'=>404,'body'=>''];}
 if(strpos($u,'/product/')!==false){if($mode==='blocked'||$mode==='api')return ['code'=>403,'body'=>'x'];$slug=basename(rtrim(parse_url($u,PHP_URL_PATH),'/'));return ['code'=>200,'body'=>'<meta content="https://promostars.bg/u/'.$slug.'.png" property="og:image">'];}
 return ['code'=>200,'body'=>$png];}
function wp_remote_retrieve_response_code($r){return $r['code'];} function wp_remote_retrieve_body($r){return $r['body'];}
function wp_parse_url($u,$c=-1){return parse_url($u,$c);}
$PT='Поръчка #65379 бе извършена на ноември 26, 2026 Продукт Общо Classic - 26 Black × 5 ONE България 8.80 € Детски тениски Промостарс модел Standard Kid 150 - 32 Royal Blue × 2 144 България 4.74 € Тениски Промостарс модел Heavy 170 - 26 Black × 2 M България 6.60 € Тениски Промостарс модел Heavy 170 - 26 Black × 2 L България 6.60 € Тениски Промостарс модел Heavy 170 - 26 Black × 2 6.60 € Междинна сума : 33.34 € ДДС 20%: 6.67 € Общо : 40.01 € Размер : Склад : Продукт Общо XL България Междинна сума : 33.34 € ДДС 20%: 6.67 € Общо : 40.01 €';
$pd=MM_Promostars::parse($PT);
$pd['rows']=MM_Promostars::attach_urls($pd['rows'],['https://promostars.bg/product/classic/?attribute_pa_color=26-black','https://promostars.bg/product/detski-kid/?attribute_pa_color=32-royal-blue','https://promostars.bg/product/heavy/?attribute_pa_color=26-black']);
set_transient('mm_imp_pstok',['uid'=>1,'importer'=>'promostars','data'=>$pd]);
$m0=count($wpdb->t['materials']);$v0=count($wpdb->t['variants']);$mv0=count($wpdb->t['movements']);$att0=$ATT;$en0=count($wpdb->t['mf_entries']);
ob_start();$_GET=['mm_tok'=>'pstok'];mm_screen_import();$h=ob_get_clean();
t('PS preview 3 new materials',substr_count($h,'→ нов материал')===3&&strpos($h,'PS-HEAVY170')!==false&&strpos($h,'name="catalog" value="1"')!==false&&count($wpdb->t['materials'])===$m0);
$_POST=['token'=>'pstok','date'=>'2026-11-26','ship'=>'0','ship_alloc'=>'1','pick'=>array_fill(0,5,1),'name'=>[0=>'Тениска класик',1=>'Детска тениска',2=>'Тениска'],'cat'=>[0=>1,1=>1,2=>1],'catalog'=>'1'];
call('mm_handle_import_apply');
t('PS 3 materials, 5 variants, 5 movements',count($wpdb->t['materials'])===$m0+3&&count($wpdb->t['variants'])===$v0+5&&count($wpdb->t['movements'])===$mv0+5);
$nm=array_map(function($m){return $m->name;},array_values($wpdb->t['materials'])); t('PS names',in_array('Тениска - Heavy 170',$nm,true)&&in_array('Детска тениска - Standard Kid 150',$nm,true));
$xl=null;foreach($wpdb->t['variants'] as $x)if($x->supplier_code==='HEAVY-170/26-BLACK/XL')$xl=$x; t('PS XL variant + gross cost',$xl&&$xl->label==='26 Black / XL'&&near((float)$xl->stock_qty,2)&&near((float)$xl->avg_cost,3.96));
$cl=null;foreach($wpdb->t['variants'] as $x)if($x->supplier_code==='CLASSIC/26-BLACK/ONE')$cl=$x; t('PS classic cost 2.112',$cl&&near((float)$cl->avg_cost,2.112,0.0001));
t('PS photos: one per distinct URL (3), sizes share',$ATT===$att0+3&&count(array_filter($GLOBALS['FETCH'],function($u){return strpos($u,'/product/')!==false;}))===3);
$hv=array_values(array_filter($wpdb->t['variants'],function($x){return strpos($x->supplier_code,'HEAVY-170/')===0;})); t('PS all 3 heavy sizes same photo',count($hv)===3&&$hv[0]->photo_id>0&&$hv[0]->photo_id===$hv[1]->photo_id&&$hv[1]->photo_id===$hv[2]->photo_id);
$en=array_values($wpdb->t['mf_entries']); $le=end($en); t('PS finance 40.01',count($wpdb->t['mf_entries'])===$en0+1&&near((float)$le->amount,40.01,0.001));
// повторно: нищо не се дублира
set_transient('mm_imp_pstok2',['uid'=>1,'importer'=>'promostars','data'=>$pd]);
$_POST=['token'=>'pstok2','ship'=>'0','ship_alloc'=>'1','pick'=>array_fill(0,5,1)];call('mm_handle_import_apply');
t('PS rerun: no duplicates',count($wpdb->t['movements'])===$mv0+5&&count($wpdb->t['materials'])===$m0+3&&count($wpdb->t['variants'])===$v0+5);

// --- Promostars: снимки след неуспешно първо теглене
$PT2=str_replace('65379','65380',$PT);$pd2=MM_Promostars::parse($PT2);
$pd2['rows']=MM_Promostars::attach_urls($pd2['rows'],['https://promostars.bg/product/classic-b/?attribute_pa_color=26-black','https://promostars.bg/product/detski-kid-b/?attribute_pa_color=32-royal-blue','https://promostars.bg/product/heavy-b/?attribute_pa_color=26-black']);
foreach($pd2['rows'] as &$rw){$rw['code']='B-'.$rw['code'];}unset($rw);
$GLOBALS['MODE']='blocked';$GLOBALS['FETCH']=[];set_transient('mm_imp_ps3',['uid'=>1,'importer'=>'promostars','data'=>$pd2]);
$att1=$ATT;$_POST=['token'=>'ps3','date'=>'2026-11-26','ship'=>'0','ship_alloc'=>'1','pick'=>array_fill(0,5,1),'name'=>[0=>'А',1=>'Б',2=>'В'],'cat'=>[0=>1,1=>1,2=>1],'catalog'=>'1'];
call('mm_handle_import_apply');
$res=get_transient('mm_imp_res_1'); t('blocked: import ok, no photos, reason shown',$res&&$res['stat']['photos']===0&&$ATT===$att1&&count($res['stat']['errors'])===0&&strpos(implode(' ',$res['stat']['notes']),'HTTP 403')!==false);
ob_start();$_GET=['mm_res'=>'1'];mm_screen_import();$h=ob_get_clean(); t('reason visible on screen',strpos($h,'Снимки:')!==false&&strpos($h,'HTTP 403')!==false);
$nov=0;foreach($wpdb->t['variants'] as $x)if(strpos($x->supplier_code,'B-')===0&&$x->photo_id>0)$nov++; t('blocked: variants without photo',$nov===0);
// същата поръчка пак, сега през Store API: снимките се доставят на съществуващите варианти
$GLOBALS['MODE']='api';$GLOBALS['FETCH']=[];$pd4=$pd2;foreach($pd4['rows'] as &$rw4){$rw4['product']=str_replace('-b/','-c/',$rw4['product']);}unset($rw4); /* в една заявка отрицателният резултат се помни; тук симулираме нова заявка с нов адрес */
set_transient('mm_imp_ps4',['uid'=>1,'importer'=>'promostars','data'=>$pd4]);
ob_start();$_GET=['mm_tok'=>'ps4'];mm_screen_import();$h=ob_get_clean(); t('rerun preview offers retry for photoless',substr_count($h,'без снимка: ще се опита пак')===5&&substr_count($h,' checked')>=5);
$mv1=count($wpdb->t['movements']);$_POST=['token'=>'ps4','ship'=>'0','ship_alloc'=>'1','pick'=>array_fill(0,5,1),'catalog'=>'1'];call('mm_handle_import_apply');
$nov=0;foreach($wpdb->t['variants'] as $x)if(strpos($x->supplier_code,'B-')===0&&$x->photo_id>0)$nov++;
t('retry via API: 5 variants got photos, no double stock',$nov===5&&count($wpdb->t['movements'])===$mv1);
t('retry: page tried, then API',count(array_filter($GLOBALS['FETCH'],function($u){return strpos($u,'/wp-json/')!==false;}))===3);
$GLOBALS['MODE']='ok';
// og:image с обратен ред на атрибутите
$c=MM_Promostars::image_candidates('<meta content="https://promostars.bg/u/a.jpg" property="og:image" />','');t('og:image reversed attr order',$c===['https://promostars.bg/u/a.jpg']);
t('api candidates',MM_Promostars::api_candidates('[{"images":[{"src":"https://promostars.bg/x.jpg"},{"src":"http://bad/x.jpg"}]}]')===['https://promostars.bg/x.jpg']&&MM_Promostars::api_candidates('nonsense')===[]);

// --- Promostars количка: само артикули и снимки, после поръчката заприходява
$jpg=base64_encode(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
$CT='Количка × Cap - 26 Black 26 Black ONE България 1.7 6 € 5 8.80 € × Тениски Промостарс модел Cart Tee - 26 Black 26 Black M България 3.3 0 € 2 6.60 € × Тениски Промостарс модел Cart Tee - 26 Black 26 Black L България 3.3 0 € 2 6.60 € Съгласен съм Обща сума на количката Общо 22.00 € ДДС 20% ( изчислено за България ) 4.40 € Общо 26.40 €';
$jpg2=base64_encode(base64_decode($jpg)."\0"); /* друга снимка (други байтове) за тениската */
$cd=MM_Promostars::parse_cart($CT,[$jpg,$jpg2,$jpg2]);
set_transient('mm_imp_cart1',['uid'=>1,'importer'=>'promostars_cart','data'=>$cd]);
$m1=count($wpdb->t['materials']);$v1=count($wpdb->t['variants']);$mv1=count($wpdb->t['movements']);$en1=count($wpdb->t['mf_entries']);$a1=$ATT;
ob_start();$_GET=['mm_tok'=>'cart1'];mm_screen_import();$h=ob_get_clean();
t('cart preview: stock is opt-in, no ship/alloc selector',strpos($h,'name="stock" value="1"')!==false&&strpos($h,'name="stock" value="1" checked')===false&&strpos($h,'Заприходи и запиши')===false&&strpos($h,'<select class="mfd-field" name="ship_alloc"')===false&&substr_count($h,'нов вариант')===3);
$_POST=['token'=>'cart1','ship'=>'0','ship_alloc'=>'1','pick'=>array_fill(0,3,1),'name'=>[0=>'Шапка',1=>'Тениска карт'],'cat'=>[0=>1,1=>1]];
call('mm_handle_import_apply');
t('cart apply: materials+variants, NO stock, NO finance',count($wpdb->t['materials'])===$m1+2&&count($wpdb->t['variants'])===$v1+3&&count($wpdb->t['movements'])===$mv1&&count($wpdb->t['mf_entries'])===$en1);
$ph=array_values(array_filter($wpdb->t['variants'],function($x){return strpos($x->supplier_code,'CART-TEE/')===0;}));
t('cart apply: photos set, same picture saved once for sizes',count($ph)===2&&$ph[0]->photo_id>0&&$ph[0]->photo_id===$ph[1]->photo_id&&$ATT===$a1+2);
$rs=get_transient('mm_imp_res_1');t('cart result flag',!empty($rs['catonly'])&&$rs['stat']['moved']===0);
ob_start();$_GET=['mm_res'=>'1'];mm_screen_import();$h=ob_get_clean();t('cart result text',strpos($h,'Без наличност и без разход')!==false);
t('cart transient cleared',mm_import_state('cart1')===null);
// после реалната поръчка със същите кодове: само заприходява върху вече създадените варианти
$OT='Поръчка #70001 бе извършена на декември 5, 2026 Продукт Общо Cap - 26 Black × 5 ONE България 8.80 € Тениски Промостарс модел Cart Tee - 26 Black × 2 M България 6.60 € Тениски Промостарс модел Cart Tee - 26 Black × 2 L България 6.60 € Междинна сума : 22.00 € ДДС 20%: 4.40 € Общо : 26.40 €';
$od=MM_Promostars::parse($OT);
set_transient('mm_imp_ord1',['uid'=>1,'importer'=>'promostars','data'=>$od]);
ob_start();$_GET=['mm_tok'=>'ord1'];mm_screen_import();$h=ob_get_clean();t('order after cart: all variants exist',substr_count($h,'съществува (')===3&&substr_count($h,'нов вариант')===0&&strpos($h,'→ съществуващ материал')!==false);
$_POST=['token'=>'ord1','date'=>'2026-12-05','ship'=>'0','ship_alloc'=>'1','pick'=>array_fill(0,3,1)];call('mm_handle_import_apply');
t('order after cart: stock in, no new materials/variants, expense once',count($wpdb->t['materials'])===$m1+2&&count($wpdb->t['variants'])===$v1+3&&count($wpdb->t['movements'])===$mv1+3&&count($wpdb->t['mf_entries'])===$en1+1);
$cl=null;foreach($wpdb->t['variants'] as $x)if($x->supplier_code==='CAP/26-BLACK/ONE')$cl=$x; $cl2=array_values(array_filter($wpdb->t['variants'],function($x){return $x->supplier_code==='CAP/26-BLACK/ONE';}));
t('order after cart: photo kept from cart',count($cl2)>=1&&$cl2[count($cl2)-1]->photo_id>0);
// формата показва и количката
ob_start();$_GET=[];mm_import_upload_form();$h=ob_get_clean(); t('upload form has cart option',strpos($h,'value="promostars_cart"')!==false&&strpos($h,'преди поръчката')!==false);
t('upload form: auto + Hans option',strpos($h,'value="auto"')!==false&&strpos($h,'value="hans_cart"')!==false);
// --- Hans количка: цените са с ДДС (без надценка), снимки по ред, без бройки и без разход
$hr=function($t,$s=15.0,$x=98.0,$f=0){return [$t,$s,$x,0.0,$f];};
$hruns=[$hr('12/5/26, 6:32 PM',10.7),$hr('нето:',16),$hr('€12.00',16),$hr('Начало',10),$hr('Виж Количка',10),
 $hr('Чаша'),$hr('3',14,293),$hr('€2.00',13,377),$hr('€6.00',15,439),$hr('Цвят - СИВ',12,98,31),
 $hr('Чаша'),$hr('3',14,293),$hr('€2.00',13,377),$hr('€6.00',15,439),$hr('Цвят - ЧЕРЕН',12,98,32),$hr('Виж Количка',30)];
$hd=MM_Hans::parse_runs($hruns,[$jpg,$jpg2]);
set_transient('mm_imp_hans1',['uid'=>1,'importer'=>'hans_cart','data'=>$hd]);
$m2=count($wpdb->t['materials']);$v2=count($wpdb->t['variants']);$mv2=count($wpdb->t['movements']);$en2=count($wpdb->t['mf_entries']);$a2=$ATT;
ob_start();$_GET=['mm_tok'=>'hans1'];mm_screen_import();$h=ob_get_clean();
t('hans preview: 2 new variants, VAT-inclusive total, stock opt-in',substr_count($h,'нов вариант')===2&&strpos($h,'12,00')!==false&&strpos($h,'name="stock" value="1" checked')===false);
$_POST=['token'=>'hans1','ship'=>'0','ship_alloc'=>'1','pick'=>[1,1],'name'=>[0=>'Чаша Hans'],'cat'=>[0=>1]];call('mm_handle_import_apply');
t('hans apply: 1 material, 2 variants, no stock, no finance',count($wpdb->t['materials'])===$m2+1&&count($wpdb->t['variants'])===$v2+2&&count($wpdb->t['movements'])===$mv2&&count($wpdb->t['mf_entries'])===$en2);
$hv=array_values(array_filter($wpdb->t['variants'],function($x){return strpos($x->supplier_code,'ЧАША/')===0;}));
t('hans apply: codes by attribute, photos set',count($hv)===2&&$hv[0]->supplier_code==='ЧАША/СИВ'&&$hv[1]->supplier_code==='ЧАША/ЧЕРЕН'&&$hv[0]->photo_id>0&&$hv[1]->photo_id>0&&$ATT===$a2+2);
$sp=null;foreach($wpdb->t['suppliers'] as $x)if($x->name==='Hans')$sp=$x;t('hans supplier created',$sp!==null);


// --- количка С бройки (стоката се взима лично, няма PDF на поръчка)
$CT2='Количка 12/6/26, 9:10 AM × Mug - 26 Black 26 Black ONE България 2.0 0 € 10 20.00 € Съгласен съм Обща сума на количката Общо 20.00 € ДДС 20% ( изчислено за България ) 4.00 € Общо 24.00 €';
$cd2=MM_Promostars::parse_cart($CT2,[$jpg]);set_transient('mm_imp_cart2',['uid'=>1,'importer'=>'promostars_cart','data'=>$cd2]);
ob_start();$_GET=['mm_tok'=>'cart2'];mm_screen_import();$h=ob_get_clean(); t('cart preview offers stock checkbox + date',strpos($h,'name="stock"')!==false&&strpos($h,'name="date"')!==false&&strpos($h,'value="2026-12-06"')!==false);
$mvc=count($wpdb->t['movements']);$enc=count($wpdb->t['mf_entries']);
$_POST=['token'=>'cart2','date'=>'2026-12-06','ship'=>'0','ship_alloc'=>'1','pick'=>[0=>1],'name'=>[0=>'Чаша'],'cat'=>[0=>1],'stock'=>'1'];call('mm_handle_import_apply');
$mug=null;foreach($wpdb->t['variants'] as $x)if($x->supplier_code==='MUG/26-BLACK/ONE')$mug=$x;
t('cart+stock: stock in at gross cost',$mug&&near((float)$mug->stock_qty,10)&&near((float)$mug->avg_cost,2.4)&&count($wpdb->t['movements'])===$mvc+1&&$mug->photo_id>0);
$en=array_values($wpdb->t['mf_entries']);$le=end($en);t('cart+stock: one expense 24.00',count($wpdb->t['mf_entries'])===$enc+1&&near((float)$le->amount,24.0,0.001)&&$le->entry_date==='2026-12-06');
$rs=get_transient('mm_imp_res_1');t('cart+stock: normal result (not catonly)',empty($rs['catonly'])&&$rs['stat']['moved']===1);
// същата количка пак: не удвоява
set_transient('mm_imp_cart2b',['uid'=>1,'importer'=>'promostars_cart','data'=>$cd2]);
$_POST=['token'=>'cart2b','date'=>'2026-12-06','ship'=>'0','ship_alloc'=>'1','pick'=>[0=>1],'stock'=>'1'];call('mm_handle_import_apply');
t('cart+stock rerun: no double',near((float)$mug->stock_qty,10)&&count($wpdb->t['movements'])===$mvc+1&&count($wpdb->t['mf_entries'])===$enc+1);
// после PDF на поръчка със същата стока: предупреждение и неотметнат ред
$OT2='Поръчка #70002 бе извършена на декември 6, 2026 Продукт Общо Mug - 26 Black × 10 ONE България 20.00 € Междинна сума : 20.00 € ДДС 20%: 4.00 € Общо : 24.00 €';
set_transient('mm_imp_ord2',['uid'=>1,'importer'=>'promostars','data'=>MM_Promostars::parse($OT2)]);
ob_start();$_GET=['mm_tok'=>'ord2'];mm_screen_import();$h=ob_get_clean(); t('order after cart-stock: warned and unchecked',strpos($h,'ВЕЧЕ заприходено от количка')!==false&&!preg_match('/name="pick\[0\]" value="1" checked/',$h));
// формата показва подсказка и за двамата доставчици
ob_start();$_GET=[];mm_import_upload_form();$h=ob_get_clean(); t('upload form lists both',strpos($h,'value="promostars"')!==false&&strpos($h,'Promostars:')!==false&&strpos($h,'Макс Пен:')!==false);
echo "ok=$ok bad=$bad\n";
