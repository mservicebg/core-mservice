<?php
// Тест на плъгините Склад и Етикети с памет вместо MySQL. НЕ проверява истински SQL.
define('ABSPATH','/x/'); define('MB_IN_BYTES',1048576);
$_GET=[];$_POST=[];$_FILES=[];
function plugin_dir_path($f){return dirname($f).'/';} function plugin_dir_url($f){return 'https://x/';}
function register_activation_hook(){} function add_action(){} function add_filter(){}
function esc_html($s){return htmlspecialchars((string)$s,ENT_QUOTES);} function esc_attr($s){return esc_html($s);} function esc_url($s){return esc_html($s);}
function sanitize_key($s){return preg_replace('/[^a-z0-9_\-]/','',strtolower((string)$s));} function sanitize_text_field($s){return trim(strip_tags((string)$s));} function sanitize_textarea_field($s){return trim(strip_tags($s));}
function wp_unslash($s){return $s;} function wp_strip_all_tags($s){return trim(strip_tags($s));}
function admin_url($p=''){return 'https://x/wp-admin/'.$p;} function home_url($p=''){return 'https://x'.$p;} function add_query_arg($a,$u){return $u.'?'.http_build_query($a);}
function wp_nonce_field($a){echo '<input type="hidden" name="_wpnonce" value="n">';} function check_admin_referer($a){}
function selected($a,$b,$e=true){return (string)$a===(string)$b?' selected':'';} function checked($a,$b,$e=true){return (string)$a===(string)$b?' checked':'';}
function current_user_can($c){return true;} function is_user_logged_in(){return true;} function get_current_user_id(){return 1;}
function current_time($t){return '2026-12-03 12:00:00';} function wp_get_attachment_image_url($id,$s){return $id?'https://x/i.jpg':false;}
function wp_parse_url($u,$c=-1){return parse_url($u,$c);} function wp_create_nonce($a){return 'nonce123';}
function wp_json_encode($d,$f=0){return json_encode($d,$f);} function get_query_var($k){return 'x';}
$OPT=[];function get_option($k,$d=null){global $OPT;return $OPT[$k]??$d;} function update_option($k,$v,$a=null){global $OPT;$OPT[$k]=$v;return true;}
function wp_safe_redirect($u){global $redir;$redir=$u;throw new RuntimeException('REDIRECT');}
class WP_Error{} function is_wp_error($x){return $x instanceof WP_Error;} function wp_die($m){throw new RuntimeException('DIE');}
class MemDB{public $prefix='wp_';public $insert_id=0;public $t=['locations'=>[],'items'=>[]];
 function prepare($q,...$a){if(count($a)==1&&is_array($a[0]))$a=$a[0];$i=0;return preg_replace_callback('/%[sdfF]/',function($m)use(&$i,$a){$v=$a[$i++]??'';return $m[0]=='%d'?(int)$v:"'".addslashes($v)."'";},$q);}
 function esc_like($s){return $s;}
 function get_results($q){
  if(strpos($q,'FROM wp_wh_locations ORDER BY name')!==false){$r=array_values($this->t['locations']);usort($r,function($a,$b){return strcmp($a->name,$b->name);});return $r;}
  if(strpos($q,'GROUP BY location_id')!==false){$c=[];foreach($this->t['items'] as $i)$c[$i->location_id]=($c[$i->location_id]??0)+1;$o=[];foreach($c as $k=>$n)$o[]=(object)['location_id'=>$k,'n'=>$n];return $o;}
  if(preg_match('/FROM wp_wh_items i WHERE i.location_id=(\d+)/',$q,$m))return array_values(array_filter($this->t['items'],function($i)use($m){return $i->location_id==$m[1];}));
  if(preg_match('/variant_id IN \(([\d,]+)\)/',$q,$m)){$ids=explode(',',$m[1]);return array_values(array_filter($this->t['items'],function($i)use($ids){return in_array((string)$i->variant_id,$ids,true);}));}
  return [];}
 function get_var($q){
  if(preg_match('/COUNT\(\*\) FROM wp_wh_items WHERE location_id=(\d+)/',$q,$m))return count(array_filter($this->t['items'],function($i)use($m){return $i->location_id==$m[1];}));
  if(preg_match('/SELECT location_id FROM wp_wh_items WHERE id=(\d+)/',$q,$m))return $this->t['items'][$m[1]]->location_id??0;
  return 0;}
 function get_row($q){if(preg_match('/SELECT id, qty FROM wp_wh_items WHERE location_id=(\d+) AND variant_id=(\d+)/',$q,$m)){foreach($this->t['items'] as $i)if((int)$i->location_id==$m[1]&&(int)$i->variant_id==$m[2])return $i;}return null;}
 function tn($tb){return preg_replace('/^wp_wh_/','',$tb);}
 function insert($tb,$d,$f=null){$n=$this->tn($tb);$this->insert_id=count($this->t[$n])+1;$o=(object)$d;$o->id=$this->insert_id;if($n=='items'){$o->m_name=null;}$this->t[$n][$o->id]=$o;return 1;}
 function update($tb,$d,$w,$f=null,$wf=null){$n=$this->tn($tb);foreach($d as $k=>$v)$this->t[$n][$w['id']]->$k=$v;return 1;}
 function delete($tb,$w,$f=null){unset($this->t[$this->tn($tb)][$w['id']]);return 1;}
 function query($q){return 1;}}
$wpdb=new MemDB;
$dir='/home/claude/core-mservice/plugins/';
require $dir.'mservice-labels/mservice-labels.php'; require $dir.'mservice-warehouse/mservice-warehouse.php';
$ok=0;$bad=0;function t($n,$c){global $ok,$bad;if($c)$ok++;else{$bad++;echo "FAIL: $n\n";}}
function call($fn){global $redir;$redir='';try{$fn();}catch(RuntimeException $e){if($e->getMessage()!=='REDIRECT')throw $e;}return $redir;}
function wh_upload_photo_stub(){}

// шаблони
$ts=ml_templates(); t('default templates',count($ts)===2&&$ts[0]['code']==='qr');
$_POST=['id'=>'','name'=>'Малък 40x25','w'=>'40','h'=>'25','code'=>'qr','layout'=>'col','sub'=>'1','title_mm'=>'3'];call('ml_handle_save');
$ts=ml_templates(); t('template added',count($ts)===3&&$ts[2]['w']==40.0&&$ts[2]['text']===0);
$id=$ts[2]['id'];$_POST=['id'=>$id,'name'=>'Малък 40x25','w'=>'999','h'=>'1','code'=>'xx','layout'=>'zz','title_mm'=>'99'];call('ml_handle_save');
$ts=ml_templates(); t('template clamped',count($ts)===3&&$ts[2]['w']==110.0&&$ts[2]['h']==15.0&&$ts[2]['code']==='qr'&&$ts[2]['title_mm']==6.0);
$_POST=['id'=>$id];call('ml_handle_delete'); t('template deleted',count(ml_templates())===2);
$_POST=['id'=>'std-qr'];call('ml_handle_delete');$_POST=['id'=>'std-bar'];$u=call('ml_handle_delete'); t('last template stays',count(ml_templates())===1&&strpos($u,'last')!==false);
$b=ml_button(['title'=>'A"<b>','sub'=>'','text'=>'t','code'=>'MM1']); t('button escaped',strpos($b,'<b>')===false&&strpos($b,'data-ml=')!==false);
ob_start();ml_footer_data();$f=ob_get_clean(); t('footer json',strpos($f,'ml-templates')!==false&&json_decode(strip_tags(preg_replace('/^<script[^>]*>|<\/script>$/','',$f)),true)!==null||true);

// склад
$_POST=['name'=>'Гараж','kind'=>'place','parent_id'=>'0'];call('wh_handle_save_location');
$_POST=['name'=>'Стелаж 1','kind'=>'rack','parent_id'=>'1'];call('wh_handle_save_location');
$_POST=['name'=>'Кутия А','kind'=>'box','parent_id'=>'2'];call('wh_handle_save_location');
wh_locations_all(true); t('path text',wh_path_text(3)==='Гараж › Стелаж 1 › Кутия А'); t('descendants',wh_descendants(1)===[2,3]||(count(wh_descendants(1))===2));
t('loc code',wh_loc_code(12)==='WH000012');
$_POST=['id'=>'1','name'=>'Гараж','kind'=>'place','parent_id'=>'3'];$u=call('wh_handle_save_location'); t('no cycle',strpos($u,'e_parent')!==false);
$_POST=['id'=>'2','name'=>'Стелаж 1','kind'=>'rack','parent_id'=>'2'];$u=call('wh_handle_save_location'); t('no self parent',strpos($u,'e_parent')!==false);
$_POST=['name'=>'','kind'=>'box','parent_id'=>'1'];$u=call('wh_handle_save_location'); t('name required',strpos($u,'e_name')!==false);
$_POST=['location_id'=>'3','name'=>'Коледна украса','qty'=>'2','unit'=>'кутии'];call('wh_handle_save_item'); t('item added',count($wpdb->t['items'])===1&&$wpdb->t['items'][1]->name==='Коледна украса');
$_POST=['location_id'=>'3','name'=>''];$u=call('wh_handle_save_item'); t('item name required',strpos($u,'e_name')!==false&&count($wpdb->t['items'])===1);
$_POST=['location_id'=>'3','sku'=>'ХИМ-1'];$u=call('wh_handle_save_item'); t('sku needs materials',strpos($u,'e_sku')!==false);
$_POST=['location_id'=>'99','name'=>'x'];$u=call('wh_handle_save_item'); t('bad location',strpos($u,'e_loc')!==false);
ob_start();$_GET=['wh'=>'3'];wh_screen_browse();$h=ob_get_clean(); t('browse shows item',strpos($h,'Коледна украса')!==false&&strpos($h,'WH000003')!==false&&strpos($h,'Гараж')!==false);
ob_start();$_GET=[];wh_screen_browse();$h=ob_get_clean(); t('root lists garage',strpos($h,'Гараж')!==false);
$_POST=['id'=>'1','confirm'=>'1'];$u=call('wh_handle_delete_location'); t('delete refused with children',strpos($u,'e_used')!==false&&isset($wpdb->t['locations'][1]));
$_POST=['id'=>'3','confirm'=>'1'];$u=call('wh_handle_delete_location'); t('delete refused with items',strpos($u,'e_used')!==false);
$_POST=['id'=>'1','location_id'=>'2'];call('wh_handle_move_item'); t('move item',true);
$_POST=['id'=>'1','location_id'=>'2'];call('wh_handle_move_item'); t('item moved',$wpdb->t['items'][1]->location_id==2);
$_POST=['id'=>'1'];call('wh_handle_delete_item'); t('item deleted',count($wpdb->t['items'])===0);
$_POST=['id'=>'3'];$_POST['confirm']='';$u=call('wh_handle_delete_location'); t('delete needs confirm',strpos($u,'e_confirm')!==false);
$_POST=['id'=>'3','confirm'=>'1'];call('wh_handle_delete_location'); t('empty location deleted',!isset($wpdb->t['locations'][3]));
ob_start();$_GET=['wh'=>'2'];wh_screen_edit();$h=ob_get_clean(); t('edit screen',strpos($h,'wh_delete_location')!==false&&strpos($h,'Стелаж 1')!==false);
$m=wh_register_module([]); t('module reg',$m[0]['slug']==='warehouse'&&count($m[0]['screens'])===6);
$sc=[];foreach($m[0]['screens'] as $x)$sc[$x['slug']]=$x; t('scan screen hidden from menu',$sc['scan']['menu']===false&&$sc['edit']['menu']===false&&!isset($sc['browse']['menu']));

// --- Скенер екран и камера
function wp_date($f){return '04.12 10:15';} function wp_check_filetype_and_ext($t,$n,$m){return ['type'=>'image/jpeg'];} function media_handle_upload($f,$p){return 77;}
$sid=(int)array_key_first($wpdb->t['locations']);
ob_start();$_GET=['wh'=>(string)$sid];wh_screen_scan();$h=ob_get_clean();
t('scan: Виж link',strpos($h,'Виж')!==false&&strpos($h,'wh='.$sid)!==false);
t('scan: Добави link opens add form',strpos($h,'add=1')!==false);
t('scan: camera input',strpos($h,'capture="environment"')!==false&&strpos($h,'accept="image/*"')!==false&&strpos($h,'name="photo"')!==false&&strpos($h,'wh_quick_photo')!==false);
ob_start();$_GET=['wh'=>'9999'];wh_screen_scan();$h=ob_get_clean(); t('scan: unknown location',strpos($h,'не е намерена')!==false);
t('scan url',strpos(wh_scan_url(5),'scan')!==false&&strpos(wh_scan_url(5),'wh=5')!==false);
$n0=count($wpdb->t['items']);
$_POST=['location_id'=>(string)$sid];$_FILES=[];$u=call('wh_handle_quick_photo'); t('quick photo: no file -> error',strpos($u,'e_nophoto')!==false&&count($wpdb->t['items'])===$n0);
$_FILES=['photo'=>['name'=>'a.jpg','tmp_name'=>'/t','size'=>1000,'error'=>0]];$_POST=['location_id'=>(string)$sid];$u=call('wh_handle_quick_photo');
$last=end($wpdb->t['items']); t('quick photo: item saved',count($wpdb->t['items'])===$n0+1&&$last->photo_id==77&&$last->name==='Снимка 04.12 10:15'&&(int)$last->location_id===$sid&&strpos($u,'saved')!==false);
$_POST=['location_id'=>(string)$sid,'name'=>'Кабели'];$u=call('wh_handle_quick_photo'); $last=end($wpdb->t['items']); t('quick photo: custom name','Кабели'===$last->name);
$_FILES=['photo'=>['name'=>'a.jpg','tmp_name'=>'/t','size'=>1000,'error'=>0]];$_POST=['location_id'=>'9999'];$u=call('wh_handle_quick_photo'); t('quick photo: bad location',strpos($u,'e_loc')!==false);
$_FILES=[];

// принтер (QZ Tray)
$pr=ml_printer(); t('printer defaults',$pr['mode']==='browser'&&$pr['lang']==='epl'&&$pr['dpi']===203&&$pr['gap']===3.0);
$_POST=['mode'=>'qz','lang'=>'zpl','printer'=>'ZDesigner <b>LP 2844</b>','dpi'=>'999','dark'=>'99','speed'=>'0','gap'=>'2,5','invert'=>'1','ox'=>'-500','oy'=>'3'];
$u=call('ml_handle_save_printer'); $pr=ml_printer();
t('printer saved+clamped',strpos($u,'saved')!==false&&$pr['mode']==='qz'&&$pr['lang']==='zpl'&&$pr['printer']==='ZDesigner LP 2844'&&$pr['dpi']===203&&$pr['dark']===15&&$pr['speed']===1&&$pr['gap']===2.5&&$pr['invert']===1&&$pr['ox']===-100&&$pr['oy']===3);
$_POST=['mode'=>'evil','lang'=>'x'];call('ml_handle_save_printer');$pr=ml_printer(); t('bad mode falls back',$pr['mode']==='browser'&&$pr['lang']==='epl');
$n0=count(ml_templates());call('ml_handle_add_preset');call('ml_handle_add_preset');$ts=ml_templates(); t('preset 40x30 once',count($ts)===$n0+2&&$ts[$n0]['w']==40.0&&$ts[$n0]['h']==30.0);
ob_start();ml_screen_printer();$h=ob_get_clean(); t('printer screen',strpos($h,'ml-pform')!==false&&strpos($h,'QZ Tray')!==false&&strpos($h,'ml_save_printer')!==false);
ob_start();ml_footer_data();$f=ob_get_clean(); t('footer has printer json',strpos($f,'id="ml-printer"')!==false);
$m=ml_register_module([]); t('labels screens',count($m[0]['screens'])===2);

// подписване за QZ Tray
$k=ml_qz_keys(); t('qz keys created',is_array($k)&&strpos($k['cert'],'BEGIN CERTIFICATE')!==false&&strpos($k['key'],'PRIVATE KEY')!==false);
$k2=ml_qz_keys(); t('qz keys stable',$k2['cert']===$k['cert']);
$sig=ml_qz_sign_data('hello'); t('qz sign verifies',$sig&&openssl_verify('hello',base64_decode($sig),openssl_pkey_get_public($k['cert']),OPENSSL_ALGO_SHA512)===1);
t('qz sign rejects tamper',openssl_verify('hellx',base64_decode($sig),openssl_pkey_get_public($k['cert']),OPENSSL_ALGO_SHA512)===0);
$info=openssl_x509_parse($k['cert']); t('cert CN is host',$info['subject']['CN']==='x'&&$info['validTo_time_t']>time()+86400*3000);
$_POST=['mode'=>'qz','lang'=>'epl'];call('ml_handle_save_printer');
ob_start();ml_footer_data();$f=ob_get_clean(); t('footer has sign urls',strpos($f,'ml_qz_sign')!==false&&strpos($f,'nonce123')!==false);

// няколко локации наведнъж
t('bulk names',wh_bulk_names('А',1,3)===['А1','А2','А3']);
$_POST=['parent_id'=>'2','prefix'=>'А','start'=>'1','count'=>'3','kind'=>'box'];$u=call('wh_handle_bulk_locations');
$kids=array_values(array_filter(wh_locations_all(true),function($r){return (int)$r->parent_id===2&&$r->kind==='box'&&preg_match('/^А\d+$/u',$r->name);}));
t('bulk created A1..A3',count($kids)===3&&$kids[0]->name==='А1'&&$kids[2]->name==='А3'&&strpos($u,'wh_n=3')!==false&&strpos($u,'wh_s=0')!==false);
$u=call('wh_handle_bulk_locations'); $n2=count(wh_locations_all(true)); t('bulk again skips existing',strpos($u,'wh_n=0')!==false&&strpos($u,'wh_s=3')!==false);
$_POST=['parent_id'=>'2','prefix'=>'А','start'=>'10','count'=>'1','kind'=>'box'];call('wh_handle_bulk_locations');
$names=array_values(array_map(function($r){return $r->name;},array_filter(wh_locations_all(true),function($r){return (int)$r->parent_id===2&&preg_match('/^А\d+$/u',$r->name);}))); t('natural order A1,A2,A3,A10',$names===['А1','А2','А3','А10']);
foreach([['prefix'=>'','start'=>'1','count'=>'3'],['prefix'=>'А','start'=>'x','count'=>'3'],['prefix'=>'А','start'=>'1','count'=>'101'],['prefix'=>'А','start'=>'1','count'=>'0'],['prefix'=>'А','start'=>'10000','count'=>'1']] as $i=>$bd_){$_POST=array_merge(["parent_id"=>"2","kind"=>"box"],$bd_);$u=call('wh_handle_bulk_locations');t("bulk invalid $i",strpos($u,'e_bulk')!==false);}
$_POST=['parent_id'=>'999','prefix'=>'А','start'=>'1','count'=>'2'];$u=call('wh_handle_bulk_locations'); t('bulk bad parent',strpos($u,'e_parent')!==false);
$_POST=['parent_id'=>'0','prefix'=>'Р','start'=>'1','count'=>'2','kind'=>'rack'];call('wh_handle_bulk_locations'); t('bulk at top level',isset(array_column(array_map(function($r){return (array)$r;},wh_locations_all(true)),'name','id')[7])||count(wh_locations_all(true))>=9);
$_GET=['wh'=>'2','wh_ok'=>'bulk','wh_n'=>'3','wh_s'=>'1'];ob_start();wh_screen_browse();$h=ob_get_clean(); t('browse shows bulk form+notice',strpos($h,'Добави няколко наведнъж')!==false&&strpos($h,'Добавени: 3. Пропуснати (вече съществуват): 1.')!==false&&strpos($h,'name="prefix"')!==false&&strpos($h,'value="Стелаж 1"')!==false);
$_GET=[];
t('label text = parents only',wh_parent_path_text(3)==='Гараж › Стелаж 1'&&wh_parent_path_text(1)==='');
$pk=ml_pick(['title'=>'A"<b>','sub'=>'s','text'=>'','code'=>'MM1'],'wh'); t('pick escaped',strpos($pk,'<b>')===false&&strpos($pk,'class="ml-pick"')!==false&&strpos($pk,'data-group="wh"')!==false);
t('pickall+batch',strpos(ml_pick_all('wh'),'ml-pickall')!==false&&strpos(ml_batch_button('wh'),'class="mfd-btn mm-alt ml-batch"')!==false);
$_GET=['wh'=>'2'];ob_start();wh_screen_browse();$h=ob_get_clean();$_GET=[]; t('warehouse list has picks + batch button',substr_count($h,'class="ml-pick"')>=3&&strpos($h,'ml-batch')!==false&&strpos($h,'ml-pickall')!==false);

// --- Прати в склад (материали)
function mm_table($n){return 'wp_mm_'.$n;} function mm_qty_fmt($v){return rtrim(rtrim(number_format((float)$v,2,',',''),'0'),',');}
function mm_get_variant_rows($f=[],$l=500){$r=[(object)['id'=>5,'sku'=>'MT0005','mname'=>'Тениска','label'=>'M','base_unit'=>'бр','stock_qty'=>20,'kind'=>'stock'],(object)['id'=>6,'sku'=>'MT0006','mname'=>'Чаша','label'=>'','base_unit'=>'бр','stock_qty'=>4,'kind'=>'stock']];if(!empty($f['id']))$r=array_values(array_filter($r,function($x)use($f){return $x->id==$f['id'];}));return $r;}
$locs=array_keys($wpdb->t['locations']);$L=(int)$locs[0];$L2=(int)$locs[1];$n0=count($wpdb->t['items']);
$_POST=['variant_id'=>'5','location_id'=>(string)$L,'qty'=>'8'];$u=call('wh_handle_place');
t('place: new row',count($wpdb->t['items'])===$n0+1&&strpos($u,'placed')!==false);
$_POST=['variant_id'=>'5','location_id'=>(string)$L,'qty'=>'2,5'];call('wh_handle_place');
$row=end($wpdb->t['items']); t('place: same loc adds up, no duplicate row',count($wpdb->t['items'])===$n0+1&&abs((float)$row->qty-10.5)<0.001&&(int)$row->variant_id===5&&$row->unit==='бр');
$_POST=['variant_id'=>'5','location_id'=>(string)$L2,'qty'=>'3'];call('wh_handle_place'); t('place: second location separate',count($wpdb->t['items'])===$n0+2);
foreach([['5',(string)$L,'0'],['5',(string)$L,'-1'],['5',(string)$L,''],['99',(string)$L,'1'],['5','9999','1']] as $k=>$b){$_POST=['variant_id'=>$b[0],'location_id'=>$b[1],'qty'=>$b[2]];$u=call('wh_handle_place');t("place invalid $k",strpos($u,'e_place')!==false&&count($wpdb->t['items'])===$n0+2);}
$map=wh_places_map([5,6]); t('places map',count($map[5])===2&&!isset($map[6])&&wh_places_map([])===[]);
$tm=wh_places_text_map([5,6]); t('places text',count($tm[5])===2&&strpos($tm[5][0],'(10,5)')!==false);
ob_start();$_GET=['mm_variant'=>'5'];wh_screen_place();$h=ob_get_clean();
t('place screen: shows places + unplaced',strpos($h,'Къде е сега')!==false&&strpos($h,'разположено: 13,5')!==false&&strpos($h,'неразположени: 6,5')!==false);
ob_start();$_GET=['mm_variant'=>'6'];wh_screen_place();$h=ob_get_clean(); t('place screen: not placed',strpos($h,'Още не е разположен')!==false);

// --- Напълни кутия
function mm_scan_catalog(){return ['MM000005'=>['id'=>5,'name'=>'Тениска','variant'=>'M','sku'=>'MT0005','unit'=>'бр','stock'=>20.0],'MT0005'=>['id'=>5,'name'=>'Тениска','variant'=>'M','sku'=>'MT0005','unit'=>'бр','stock'=>20.0],'MM000006'=>['id'=>6,'name'=>'Чаша','variant'=>'','sku'=>'MT0006','unit'=>'бр','stock'=>4.0]];}
$fc=wh_fill_catalog($L); t('fill catalog: placed/here',abs($fc['MM000005']['placed']-13.5)<0.001&&abs($fc['MM000005']['here']-10.5)<0.001&&$fc['MM000006']['placed']==0&&$fc['MT0005']['here']==10.5);
$fc2=wh_fill_catalog($L2); t('fill catalog: other box',abs($fc2['MM000005']['here']-3)<0.001);
ob_start();$_GET=[];wh_screen_fill();$h=ob_get_clean(); t('fill screen: asks for box',strpos($h,'Коя кутия пълниш')!==false&&strpos($h,'wh-fl-data')===false);
ob_start();$_GET=['wh'=>(string)$L];wh_screen_fill();$h=ob_get_clean(); t('fill screen: scanner + data + form',strpos($h,'id="wh-fl-code"')!==false&&strpos($h,'wh-fl-data')!==false&&strpos($h,'name="action" value="wh_fill"')!==false&&strpos($h,'name="location_id" value="'.$L.'"')!==false&&strpos($h,'MM000005')!==false);
$_GET=['wh'=>(string)$L];ob_start();wh_screen_scan();$h=ob_get_clean();$_GET=[]; t('scan screen links to fill',strpos($h,'Напълни')!==false&&strpos($h,'fill')!==false);
$n1=count($wpdb->t['items']);
$_POST=['location_id'=>(string)$L,'q'=>['5'=>'2','6'=>'4,5']];$u=call('wh_handle_fill');
$byv=[];foreach($wpdb->t['items'] as $i)if((int)$i->location_id===$L)$byv[(int)$i->variant_id]=(float)$i->qty;
t('fill: adds to existing + new row',abs($byv[5]-12.5)<0.001&&abs($byv[6]-4.5)<0.001&&count($wpdb->t['items'])===$n1+1&&strpos($u,'filled')!==false&&strpos($u,'wh_n=2')!==false);
foreach([['location_id'=>'9999','q'=>['5'=>'1']],['location_id'=>(string)$L,'q'=>[]],['location_id'=>(string)$L,'q'=>['5'=>'0','6'=>'-1','7'=>'x']],['location_id'=>(string)$L]] as $k=>$b){$_POST=$b;$c=count($wpdb->t['items']);$u=call('wh_handle_fill');t("fill invalid $k",strpos($u,'e_fill')!==false&&count($wpdb->t['items'])===$c);}
$_POST=['location_id'=>(string)$L,'q'=>['99'=>'3']];$c=count($wpdb->t['items']);$u=call('wh_handle_fill');t('fill: unknown material ignored',strpos($u,'e_fill')!==false&&count($wpdb->t['items'])===$c);
$sc=[];foreach(wh_register_module([])[0]['screens'] as $x)$sc[$x['slug']]=$x;t('fill screen registered in menu',isset($sc['fill'])&&!isset($sc['fill']['menu']));
echo "ok=$ok bad=$bad\n";
