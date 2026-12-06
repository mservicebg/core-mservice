<?php
// Тест на Магазини с памет вместо MySQL и имитация на WooCommerce/Продажби. НЕ проверява истински SQL/HTTP.
define('ABSPATH','/x/');
function wp_json_encode($d,$f=0){return json_encode($d,$f|JSON_UNESCAPED_UNICODE);}
$_GET=[];$_POST=[];$OPT=[];
function plugin_dir_path($f){return dirname($f).'/';} function plugin_dir_url($f){return 'https://x/';}
function register_activation_hook(){} function add_action(){} function add_filter(){} function apply_filters($h,$v){return $v;}
function get_option($k,$d=false){global $OPT;return $OPT[$k]??$d;} function update_option($k,$v,$a=null){global $OPT;$OPT[$k]=$v;} function delete_option($k){global $OPT;unset($OPT[$k]);}
function esc_html($s){return htmlspecialchars((string)$s,ENT_QUOTES);} function esc_attr($s){return esc_html($s);} function esc_url($s){return esc_html($s);} function esc_url_raw($s){return filter_var($s,FILTER_VALIDATE_URL)?$s:'';}
function sanitize_key($s){return preg_replace('/[^a-z0-9_\-]/','',strtolower((string)$s));} function sanitize_text_field($s){return trim(strip_tags((string)$s));} function wp_unslash($s){return $s;}
function admin_url($p=''){return 'https://x/wp-admin/'.$p;} function home_url($p=''){return 'https://x'.$p;} function add_query_arg($a,$u){return $u.'?'.http_build_query($a);} function rest_url($p=''){return 'https://core.x/wp-json/'.$p;}
function wp_nonce_field($a){echo '<input type="hidden" name="_wpnonce" value="n">';} function check_admin_referer($a){}
function is_user_logged_in(){return true;} function current_user_can($c){return true;} function current_time($t){return '2026-12-06 10:00:00';} function wp_generate_password($n,$s){return str_repeat('a',$n);}
function mysql2date($f,$d){return $d;} function selected($a,$b,$e=true){return $a==$b?' selected':'';}
function is_wp_error($x){return $x instanceof WP_Error;} class WP_Error{public $c;function __construct($c='',$m=''){$this->c=$c;$this->m=$m;}function get_error_message(){return $this->m;}}
class WP_REST_Response{public $d,$s;function __construct($d,$s=200){$this->d=$d;$this->s=$s;}}
class Req{public $store,$body,$sig;function __construct($store,$body,$sig){$this->store=$store;$this->body=$body;$this->sig=$sig;}function get_body(){return $this->body;}function get_header($h){return $this->sig;}function get_url_params(){return ['store'=>(string)$this->store];}
 /* както в WordPress: полетата от JSON тялото имат предимство пред тези от адреса */ function offsetGet($k){$j=json_decode($this->body,true);return is_array($j)&&isset($j[$k])?$j[$k]:$this->store;}}
class RedirectEx extends Exception{public $url;} function wp_safe_redirect($u){$e=new RedirectEx($u);$e->url=$u;throw $e;}
function dbDelta($s){} function get_query_var($k){return '';} function wp_enqueue_style(){} function register_rest_route(){}
// --- HTTP
$HTTP=[];$CALLS=[];function wp_remote_request($u,$a){global $HTTP,$CALLS;$CALLS[]=[$a['method'],$u,$a['body']??null];foreach($HTTP as $re=>$resp){if(preg_match($re,$a['method'].' '.$u))return is_callable($resp)?$resp($a):$resp;}return new WP_Error('net','down');}
function wp_remote_retrieve_response_code($r){return $r['code'];} function wp_remote_retrieve_body($r){return $r['body'];}
// --- Продукция/Продажби (имитация)
function pr_table($n){return 'wp_pr_'.$n;}
$SALES=[];$SALE_ERR=[];function sa_create_sale($a){global $SALES,$SALE_ERR;if(isset($SALE_ERR[$a['product_id']]))return ['err'=>$SALE_ERR[$a['product_id']],'args'=>[]];$SALES[]=$a;return ['ok'=>true,'id'=>count($SALES)];}
function sa_url($s,$a=[]){return 'https://x/sales/'.$s;} function sa_messages(){return ['e_short'=>'Няма достатъчно количество'];}
function mm_money($v){return number_format((float)$v,2,',',' ').' €';}
class MemDB{public $prefix='wp_';public $insert_id=0;public $t=['stores'=>[],'orders'=>[],'map'=>[]];public $PR=[1=>'Чаша с гравиране',2=>'Тениска'];
 function get_charset_collate(){return '';} function prepare($q,...$a){if(count($a)==1&&is_array($a[0]))$a=$a[0];$i=0;return preg_replace_callback('/%[sdf]/',function($m)use(&$i,$a){$v=$a[$i++]??'';return $m[0]=='%d'?(int)$v:"'".addslashes($v)."'";},$q);}
 private function n($tb){return preg_replace('/^wp_st_/','',$tb);}
 function insert($tb,$d){$n=$this->n($tb);$this->insert_id=count($this->t[$n])?max(array_keys($this->t[$n]))+1:1;$this->t[$n][$this->insert_id]=(object)($d+['id'=>$this->insert_id]);return 1;}
 function update($tb,$d,$w){$n=$this->n($tb);foreach($this->t[$n] as $r)if($r->id==$w['id'])foreach($d as $k=>$v)$r->$k=$v;return 1;}
 function delete($tb,$w){$n=$this->n($tb);foreach($this->t[$n] as $k=>$r)if($r->id==$w['id'])unset($this->t[$n][$k]);return 1;}
 function query($q){if(preg_match('/REPLACE INTO wp_st_map .*VALUES \((\d+),(\d+),(\d+)\)/',$q,$m)){foreach($this->t['map'] as $k=>$r)if($r->store_id==$m[1]&&$r->remote_product_id==$m[2])unset($this->t['map'][$k]);$this->insert_id=count($this->t['map'])+1;$this->t['map'][]=(object)['store_id'=>$m[1],'remote_product_id'=>$m[2],'product_id'=>$m[3]];}return 1;}
 function get_var($q){if(preg_match('/FROM wp_st_map WHERE store_id=(\d+) AND remote_product_id=(\d+)/',$q,$m)){foreach($this->t['map'] as $r)if($r->store_id==$m[1]&&$r->remote_product_id==$m[2])return $r->product_id;}return null;}
 function get_row($q){if(preg_match('/FROM wp_st_stores WHERE id=(\d+)/',$q,$m))return $this->t['stores'][$m[1]]??null;if(preg_match('/FROM wp_st_orders WHERE store_id=(\d+) AND remote_id=(\d+)/',$q,$m)){foreach($this->t['orders'] as $r)if($r->store_id==$m[1]&&$r->remote_id==$m[2])return $r;return null;}if(preg_match('/FROM wp_st_orders WHERE id=(\d+)/',$q,$m))return $this->t['orders'][$m[1]]??null;return null;}
 function get_results($q){if(strpos($q,'FROM wp_st_stores')!==false)return array_values($this->t['stores']);if(strpos($q,'FROM wp_pr_products')!==false){$o=[];foreach($this->PR as $i=>$n)$o[]=(object)['id'=>$i,'name'=>$n,'brand'=>'Euforia'];return $o;}if(strpos($q,'FROM wp_st_orders')!==false){$r=array_values($this->t['orders']);if(preg_match("/state='(\w+)'/",$q,$m))$r=array_values(array_filter($r,function($x)use($m){return $x->state==$m[1];}));return $r;}return [];}}
$wpdb=new MemDB;
require __DIR__.'/../plugins/mservice-stores/mservice-stores.php';
$ok=0;$bad=0;function t($n,$c){global $ok,$bad;if($c)$ok++;else{$bad++;echo "FAIL: $n\n";}}
function post($a,$f){global $_POST;$_POST=$f;try{$fn='st_handle_'.$a;$fn();}catch(RedirectEx $e){return $e->url;}return 'NOREDIRECT';}
function ok($code){return ['code'=>$code,'body'=>'[]'];}
$ORDER=['id'=>501,'number'=>'1001','status'=>'processing','date_created'=>'2026-12-05T14:30:00','total'=>'30.00','shipping_total'=>'4.00','shipping_tax'=>'0','discount_total'=>'0','payment_method_title'=>'Наложен платеж','customer_note'=>'Със снимка','currency'=>'EUR',
 'billing'=>['first_name'=>'Иван','last_name'=>'Петров','email'=>'ivan@x.bg','phone'=>'0888','address_1'=>'ул. Тайна 1'],'shipping'=>['address_1'=>'ул. Тайна 1'],
 'line_items'=>[['id'=>9001,'name'=>'Чаша с гравиране','sku'=>'CH-1','product_id'=>77,'variation_id'=>0,'quantity'=>2,'total'=>'20.00','total_tax'=>'0','meta_data'=>[['key'=>'Надпис','display_key'=>'Надпис','value'=>'Мама'],['key'=>'_internal','value'=>'x']]],['id'=>9002,'name'=>'Подаръчна кутия','sku'=>'','product_id'=>78,'variation_id'=>0,'quantity'=>1,'total'=>'6.00','total_tax'=>'0','meta_data'=>[]]]];

// --- магазини
$u=post('save_store',['name'=>'Euforia','brand'=>'Euforia','url'=>'http://euforiabg.com','ck'=>'ck_a','cs'=>'cs_b']);
t('http url rejected',strpos($u,'e_url')!==false&&!$wpdb->t['stores']);
$u=post('save_store',['name'=>'Euforia','brand'=>'Euforia','url'=>'https://euforiabg.com/','ck'=>'xx','cs'=>'cs_b']);
t('bad keys rejected',strpos($u,'e_keys')!==false);
$u=post('save_store',['name'=>'','brand'=>'x','url'=>'https://a.bg','ck'=>'ck_a','cs'=>'cs_b']);
t('name required',strpos($u,'e_name')!==false);
$u=post('save_store',['name'=>'Euforia','brand'=>'Euforia','url'=>'https://euforiabg.com/','ck'=>'ck_aaa','cs'=>'cs_bbb']);
$S=reset($wpdb->t['stores']);
t('store saved, trailing slash trimmed, secret generated',strpos($u,'st_ok=saved')!==false&&$S->url==='https://euforiabg.com'&&strlen($S->secret)===32&&(int)$S->connected===0);
post('save_store',['id'=>'1','name'=>'Euforia 2','brand'=>'Euforia','url'=>'https://euforiabg.com','ck'=>'','cs'=>'']);
t('edit keeps keys when blank',$wpdb->t['stores'][1]->ck==='ck_aaa'&&$wpdb->t['stores'][1]->cs==='cs_bbb'&&$wpdb->t['stores'][1]->name==='Euforia 2');
$wpdb->t['stores'][1]->connected=1;post('save_store',['id'=>'1','name'=>'E','brand'=>'Euforia','url'=>'https://other.bg','ck'=>'','cs'=>'']);
t('url change resets connection',(int)$wpdb->t['stores'][1]->connected===0);
post('save_store',['id'=>'1','name'=>'Euforia','brand'=>'Euforia','url'=>'https://euforiabg.com','ck'=>'','cs'=>'']);

// --- тест на връзката
$HTTP=['~^GET https://euforiabg.com/wp-json/wc/v3/orders~'=>['code'=>200,'body'=>'[]']];
t('test ok',strpos(post('test',['id'=>'1']),'t_ok')!==false&&strpos($CALLS[0][1],'/wp-json/wc/v3/orders?per_page=1')!==false);
$HTTP=['~orders~'=>['code'=>401,'body'=>'{}']];t('test 401',strpos(post('test',['id'=>'1']),'e_t_auth')!==false);
$HTTP=['~orders~'=>['code'=>404,'body'=>'{}']];t('test 404',strpos(post('test',['id'=>'1']),'e_t_http')!==false);
$HTTP=[];t('test net error',strpos(post('test',['id'=>'1']),'e_t_net')!==false);

// --- свързване (webhook)
$created=[];
$HTTP=['~^GET .*webhooks~'=>['code'=>200,'body'=>json_encode([['id'=>5,'topic'=>'order.created','delivery_url'=>'https://core.x/wp-json/mservice-stores/v1/hook/1']])],
 '~^PUT .*webhooks/5~'=>function($a)use(&$created){$created[]=['PUT',$a['body']];return ['code'=>200,'body'=>'{}'];},
 '~^POST .*webhooks~'=>function($a)use(&$created){$created[]=['POST',$a['body']];return ['code'=>201,'body'=>'{}'];}];
$u=post('connect',['id'=>'1']);
t('connect: existing hook updated, missing created, no duplicates',strpos($u,'st_ok=connected')!==false&&count($created)===2&&$created[0][0]==='PUT'&&$created[1][0]==='POST'&&strpos($created[1][1],'order.updated')!==false&&strpos($created[1][1],str_repeat('a',32))!==false&&(int)$wpdb->t['stores'][1]->connected===1);
// стари webhook-ове сочат към друг номер на магазин (напр. след изтриване и ново добавяне) -> пренасочват се, не се дублират
$created=[];
$HTTP=['~^GET .*webhooks~'=>['code'=>200,'body'=>json_encode([['id'=>7,'topic'=>'order.created','name'=>'Mservice хъб: order.created','delivery_url'=>'https://core.x/wp-json/mservice-stores/v1/hook/9'],['id'=>8,'topic'=>'order.updated','name'=>'Mservice хъб: order.updated','delivery_url'=>'https://core.x/wp-json/mservice-stores/v1/hook/9'],['id'=>3,'topic'=>'order.created','name'=>'Друг плъгин','delivery_url'=>'https://other.example/hook']])],
 '~^PUT .*webhooks/(7|8)~'=>function($a)use(&$created){$created[]=['PUT',$a['body']];return ['code'=>200,'body'=>'{}'];},
 '~^POST .*webhooks~'=>function($a)use(&$created){$created[]=['POST',$a['body']];return ['code'=>201,'body'=>'{}'];}];
post('connect',['id'=>'1']);
t('connect: old hooks with wrong store number are redirected (PUT), no duplicates, foreign hooks untouched',count($created)===2&&$created[0][0]==='PUT'&&$created[1][0]==='PUT'&&substr(json_decode($created[0][1],true)['delivery_url'],-7)==='/hook/1');
$wpdb->t['stores'][1]->secret='';
post('connect',['id'=>'1']);
t('connect: empty secret regenerated',strlen($wpdb->t['stores'][1]->secret)===32);
$OPT['st_unknown_hook']=['id'=>5,'at'=>'2026-12-06 10:00:00','why'=>'няма магазин с този номер'];
ob_start();st_screen_stores();$h=ob_get_clean();t('stores screen warns about hook to unknown store',strpos($h,'номер 5')!==false);
$r=st_rest_hook(new Req(98,'{}','x'));t('unknown store hook recorded for diagnosis',$OPT['st_unknown_hook']['id']===98);
post('connect',['id'=>'1']);t('connect clears the warning',!isset($OPT['st_unknown_hook']));
$HTTP=['~^GET .*webhooks~'=>['code'=>200,'body'=>'[]'],'~^POST~'=>['code'=>400,'body'=>'{}']];
t('connect failure reported',strpos(post('connect',['id'=>'1']),'e_hook')!==false);

// --- webhook (подпис)
$S=$wpdb->t['stores'][1];$body=json_encode($ORDER);$sig=base64_encode(hash_hmac('sha256',$body,$S->secret,true));
$r=st_rest_hook(new Req(1,$body,$sig));
t('webhook: valid signature stored',$r->s===200&&count($wpdb->t['orders'])===1);
t('webhook: last hook logged with order number',strpos($wpdb->t['stores'][1]->last_hook_note,'1001')!==false);
$r=st_rest_hook(new Req(1,$body,'bad'));t('webhook: bad signature 401',$r->s===401);
t('webhook: bad signature logged for diagnosis',$wpdb->t['stores'][1]->last_hook_note==='грешен подпис');
$r=st_rest_hook(new Req(1,$body,''));t('webhook: missing signature 401',$r->s===401);
$r=st_rest_hook(new Req(99,json_encode(['id'=>501,'line_items'=>[]]),$sig));t('webhook: unknown store 404',$r->s===404&&$OPT['st_unknown_hook']['id']===99);
$ping='webhook_id=5';$r=st_rest_hook(new Req(1,$ping,base64_encode(hash_hmac('sha256',$ping,$S->secret,true))));t('webhook: ping answered 200, nothing stored',$r->s===200&&count($wpdb->t['orders'])===1);
$r=st_rest_hook(new Req(1,'webhook_id=5',''));t('webhook: UNSIGNED ping (as WooCommerce sends it) answered 200',$r->s===200&&$wpdb->t['stores'][1]->last_hook_note==='тестово съобщение');
$r=st_rest_hook(new Req(1,$body,''));t('webhook: unsigned real order still refused',$r->s===401);
unset($OPT['st_unknown_hook']);$r=st_rest_hook(new Req(1,$body,$sig));
t('REGRESSION: body id (order 501) is not mistaken for store id (valid signed order accepted)',$r->s===200&&!isset($OPT['st_unknown_hook']));
$o=reset($wpdb->t['orders']);
t('order stored: number, customer name, total, date',$o->number==='1001'&&$o->customer==='Иван Петров'&&abs($o->total-30)<1e-6&&$o->ordered_at==='2026-12-05 14:30:00'&&$o->state==='new');
t('NO personal data stored (email, phone, address)',strpos($o->payload,'ivan@x.bg')===false&&strpos($o->payload,'0888')===false&&strpos($o->payload,'Тайна')===false);
t('line meta kept (personalization text), internal meta dropped',strpos($o->payload,'Мама')!==false&&strpos($o->payload,'_internal')===false);
$ORDER['status']='completed';st_upsert_order($S,$ORDER);
t('same order updates in place',count($wpdb->t['orders'])===1&&reset($wpdb->t['orders'])->status==='completed');

// --- поръчки: изтегляне
$HTTP=['~^GET .*orders\?per_page=50~'=>['code'=>200,'body'=>json_encode([$ORDER,array_merge($ORDER,['id'=>502,'number'=>'1002'])])]];
t('pull stores new orders',strpos(post('pull',['id'=>'1']),'st_ok=pulled')!==false&&count($wpdb->t['orders'])===2&&$wpdb->t['stores'][1]->last_pull==='2026-12-06 10:00:00');

// --- превръщане в продажби
$oid=array_keys($wpdb->t['orders'])[0];
$wpdb->t['orders'][$oid]->status='pending';
t('pending order cannot be converted',strpos(post('convert',['id'=>$oid,'map'=>['9001'=>'1']]),'e_status')!==false&&!$SALES);
$wpdb->t['orders'][$oid]->status='completed';
t('nothing selected -> e_nomap',strpos(post('convert',['id'=>$oid,'map'=>[]]),'e_nomap')!==false&&!$SALES);
$u=post('convert',['id'=>$oid,'map'=>['9001'=>'1','9002'=>'']]);
t('partial: one line sold, one left, order stays new',strpos($u,'e_partial')!==false&&count($SALES)===1&&$wpdb->t['orders'][$oid]->state==='new');
t('sale params: qty 2, unit price 10 (20/2), order date, channel store, note',$SALES[0]['qty']==2&&abs($SALES[0]['price']-10)<1e-6&&$SALES[0]['sold_at']==='2026-12-05'&&$SALES[0]['channel']==='Euforia'&&strpos($SALES[0]['note'],'1001')!==false);
t('mapping remembered',reset($wpdb->t['map'])->remote_product_id==77&&reset($wpdb->t['map'])->product_id==1);
$u=post('convert',['id'=>$oid,'map'=>['9001'=>'1','9002'=>'skip']]);
t('rerun: first line NOT sold twice; skip finishes order',strpos($u,'st_ok=sold')!==false&&count($SALES)===1&&$wpdb->t['orders'][$oid]->state==='sold');
// грешка при ред
$oid2=array_keys($wpdb->t['orders'])[1];$SALE_ERR[2]='e_short';
$u=post('convert',['id'=>$oid2,'map'=>['9001'=>'2','9002'=>'skip']]);
t('sale error: order stays new, error remembered, no duplicate on retry',strpos($u,'e_partial')!==false&&$wpdb->t['orders'][$oid2]->state==='new'&&count($SALES)===1);
$SALE_ERR=[];$u=post('convert',['id'=>$oid2,'map'=>['9001'=>'2','9002'=>'skip'],'allow_short'=>'1']);
t('retry succeeds with allow_short',strpos($u,'st_ok=sold')!==false&&count($SALES)===2&&$SALES[1]['allow_short']===true);
post('ignore',['id'=>$oid]);t('ignore sets state',$wpdb->t['orders'][$oid]->state==='ignored');
$wpdb->t['orders'][$oid]->state='new';

// --- екрани
ob_start();st_screen_stores();$h0=ob_get_clean();t('stores screen shows store number and exact webhook url',strpos($h0,'Номер 1')!==false&&strpos($h0,'/wp-json/mservice-stores/v1/hook/1')!==false);
ob_start();st_screen_stores();$h=ob_get_clean();t('stores screen: no keys shown, has actions',strpos($h,'Euforia')!==false&&strpos($h,'cs_bbb')===false&&strpos($h,'ck_aaa')===false&&strpos($h,'Свържи (webhook)')!==false);
$_GET=[];ob_start();st_screen_inbox();$h=ob_get_clean();t('inbox lists new orders',strpos($h,'1001')!==false||strpos($h,'1002')!==false);
$wpdb->t['orders'][$oid]->state='new';$wpdb->t['orders'][$oid]->done='{}';
$_GET=['id'=>(string)$oid];ob_start();st_screen_order($oid);$h=ob_get_clean();
t('order screen: lines, personalization, product preselected from the latest remembered mapping, personal data absent',strpos($h,'Чаша с гравиране')!==false&&strpos($h,'Надпис: Мама')!==false&&strpos($h,'<option value="2" selected>')!==false&&strpos($h,'Направи продажби')!==false&&strpos($h,'ivan@x.bg')===false);
echo "ok=$ok bad=$bad\n";
