<?php
// Тест на плъгина „Партньори“ с имитация на WordPress и SQLite в паметта.
define('ABSPATH','/x/'); define('DAY_IN_SECONDS',86400);
$GLOBALS['F']=[];$GLOBALS['TR']=[];$GLOBALS['REDIR']='';$GLOBALS['CAPS']=[];$GLOBALS['UID']=0;$GLOBALS['MAIL']=[];$GLOBALS['OPT']=[];$GLOBALS['ROLES']=[];$GLOBALS['USERMETA']=[];
function plugin_dir_path($f){return dirname($f).'/';} function plugin_dir_url($f){return 'https://x/';} function register_activation_hook(){}
function add_action($n,$cb){$GLOBALS['F'][$n][]=$cb;} function add_filter($n,$cb){$GLOBALS['F'][$n][]=$cb;} function apply_filters($n,$v){foreach($GLOBALS['F'][$n]??[] as $cb)$v=$cb($v);return $v;}
function esc_html($s){return htmlspecialchars((string)$s,ENT_QUOTES);} function esc_attr($s){return esc_html($s);} function esc_url($s){return esc_html($s);} function esc_textarea($s){return esc_html($s);}
function sanitize_key($s){return preg_replace('/[^a-z0-9_\-]/','',strtolower($s));} function sanitize_text_field($s){return trim(strip_tags((string)$s));} function sanitize_textarea_field($s){return trim(strip_tags((string)$s));} function sanitize_email($s){return trim((string)$s);} function is_email($s){return (bool)filter_var($s,FILTER_VALIDATE_EMAIL);}
function wp_unslash($s){return $s;} function admin_url($p=''){return 'https://x/'.$p;} function home_url($p=''){return 'https://x'.$p;} function add_query_arg($a,$u){return $u.'?'.http_build_query($a);}
function wp_nonce_field(){} function check_admin_referer(){return true;} function is_user_logged_in(){return $GLOBALS['UID']>0;} function get_current_user_id(){return $GLOBALS['UID'];} function current_user_can($c){return in_array($c,$GLOBALS['CAPS'],true);}
function wp_date($f){return '2026-12-08';} function current_time($t){return '2026-12-08 12:00:00';} function mysql2date($f,$d){return $d;}
function get_transient($k){return $GLOBALS['TR'][$k]??false;} function set_transient($k,$v,$e=0){$GLOBALS['TR'][$k]=$v;return true;} function delete_transient($k){unset($GLOBALS['TR'][$k]);}
function wp_safe_redirect($u){$GLOBALS['REDIR']=$u;throw new Exception('redir');} function wp_mail($to,$s,$b){$GLOBALS['MAIL'][]=[$to,$s,$b];return true;} function get_option($k,$d=false){return $GLOBALS['OPT'][$k]??($k=='admin_email'?'admin@x.bg':$d);} function update_option($k,$v){$GLOBALS['OPT'][$k]=$v;}
function wp_generate_password($n=12){static $i=0;return 'Pw'.str_pad((string)(++$i),$n-2,'x');} function wp_set_password($pw,$uid){$GLOBALS['USERMETA'][$uid]['pw']=$pw;}
function get_role($r){return $GLOBALS['ROLES'][$r]??null;} function add_role($r,$n,$caps){$GLOBALS['ROLES'][$r]=new class{function has_cap($c){return true;} function add_cap($c){}};}
function wp_get_attachment_image_url($id,$s){return $id?'https://x/img'.$id.'.jpg':false;} function wp_get_attachment_url($id){return 'https://x/full'.$id.'.jpg';}
class WP_Error{public $c;function __construct($c='',$m=''){$this->c=$c;}function get_error_code(){return $this->c;}} function is_wp_error($x){return $x instanceof WP_Error;}
// --- SQLite shim
class DB{public $prefix='wp_';public $users='wp_users';public $insert_id=0;public $pdo;
 function __construct(){$this->pdo=new PDO('sqlite::memory:');$this->pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
  foreach(["CREATE TABLE wp_users(ID INTEGER PRIMARY KEY AUTOINCREMENT,user_login TEXT,user_email TEXT)",
  "CREATE TABLE wp_pr_products(id INTEGER PRIMARY KEY AUTOINCREMENT,name TEXT,final_price REAL,brand TEXT DEFAULT '',active INTEGER DEFAULT 1)",
  "CREATE TABLE wp_pt_partners(id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER UNIQUE,company TEXT,contact TEXT,phone TEXT,discount_pct REAL DEFAULT 0,active INTEGER,note TEXT,created_at TEXT)",
  "CREATE TABLE wp_pt_visible(product_id INTEGER PRIMARY KEY,price REAL DEFAULT 0)",
  "CREATE TABLE wp_pt_orders(id INTEGER PRIMARY KEY AUTOINCREMENT,partner_id INTEGER,status TEXT,partner_note TEXT DEFAULT '',admin_note TEXT DEFAULT '',total REAL,created_at TEXT,decided_at TEXT)",
  "CREATE TABLE wp_pt_items(id INTEGER PRIMARY KEY AUTOINCREMENT,order_id INTEGER,product_id INTEGER,variant_id INTEGER DEFAULT 0,name TEXT,qty REAL,list_price REAL,unit_price REAL,sale_id INTEGER)"] as $q)$this->pdo->exec($q);}
 function prepare($q,...$a){if(count($a)==1&&is_array($a[0]))$a=$a[0];$i=0;return preg_replace_callback('/%[sdf]/',function($m)use(&$i,$a){$v=$a[$i++]??'';return $m[0]=='%d'?(int)$v:($m[0]=='%f'?(float)$v:$this->pdo->quote((string)$v));},$q);}
 function q($q){ $q=preg_replace('/^START TRANSACTION$/','BEGIN',trim($q)); return $q;}
 function query($q){$this->pdo->exec($this->q($q));return 1;}
 function get_results($q){return array_map(fn($r)=>(object)$r,$this->pdo->query($q)->fetchAll(PDO::FETCH_ASSOC));}
 function get_row($q){$r=$this->pdo->query($q)->fetch(PDO::FETCH_ASSOC);return $r?(object)$r:null;}
 function get_var($q){$r=$this->pdo->query($q)->fetch(PDO::FETCH_NUM);return $r?$r[0]:null;}
 function get_col($q){return $this->pdo->query($q)->fetchAll(PDO::FETCH_COLUMN);}
 function insert($t,$d,$f=null){$c=implode(',',array_keys($d));$p=implode(',',array_fill(0,count($d),'?'));$s=$this->pdo->prepare("INSERT INTO $t($c) VALUES($p)");$s->execute(array_values($d));$this->insert_id=(int)$this->pdo->lastInsertId();return 1;}
 function update($t,$d,$w,$f=null,$wf=null){$set=implode(',',array_map(fn($k)=>"$k=?",array_keys($d)));$wh=implode(' AND ',array_map(fn($k)=>"$k=?",array_keys($w)));$s=$this->pdo->prepare("UPDATE $t SET $set WHERE $wh");$s->execute(array_merge(array_values($d),array_values($w)));return 1;}}
$wpdb=new DB;
function pr_table($n){return 'wp_pr_'.$n;}
// стубове на Продажби
$GLOBALS['SALES']=[];$GLOBALS['FAIL']=[];
// модел (цвят/размер) – стубове на Продукция
function pr_product_model_line($pid){return $pid==9?(object)['ref_id'=>77]:null;}
function pr_model_variants($m){return $m==77?[(object)['id'=>501,'label'=>'Бял / L','sku'=>'T1'],(object)['id'=>502,'label'=>'Бял / XL','sku'=>'T2'],(object)['id'=>503,'label'=>'Черен / L','sku'=>'T3'],(object)['id'=>504,'label'=>'Черен / S','sku'=>'T4']]:[];}
function pr_split_label($l){$p=strrpos($l,' / ');return $p===false?[trim($l),'']:[trim(substr($l,0,$p)),trim(substr($l,$p+3))];}
function sa_ready(){return true;} function sa_plan($pid,$q){return ['short'=>$pid==3?[1]:[],'missing'=>0];}
function sa_create_sale($a){if(in_array($a['product_id'],$GLOBALS['FAIL'],true))return ['err'=>'e_short','args'=>[]];$GLOBALS['SALES'][]=$a;return ['ok'=>true,'id'=>count($GLOBALS['SALES'])*10];}
// потребители
function email_exists($e){global $wpdb;return $wpdb->get_var("SELECT ID FROM wp_users WHERE user_email=".$wpdb->pdo->quote($e));} function username_exists($e){return email_exists($e);}
function wp_insert_user($a){global $wpdb;$wpdb->insert('wp_users',['user_login'=>$a['user_login'],'user_email'=>$a['user_email']]);$GLOBALS['USERMETA'][$wpdb->insert_id]=['role'=>$a['role']];return $wpdb->insert_id;}
function get_userdata($id){global $wpdb;return $wpdb->get_row("SELECT * FROM wp_users WHERE ID=".(int)$id);}
require '/home/claude/core-mservice/plugins/mservice-partners/mservice-partners.php';
$ok=0;$bad=0; function t($n,$c){global $ok,$bad;if($c){$ok++;}else{$bad++;echo "FAIL: $n\n";}}
function run($fn){$GLOBALS['REDIR']='';try{$fn();}catch(Exception $e){} return $GLOBALS['REDIR'];}
// продукти: 1 видим 100€, 2 видим 19.99€, 3 видим, 4 невидим, 5 без цена, 6 неактивен
foreach([[1,'Чаша',100,1],[2,'Тениска',19.99,1],[3,'Комплект',50,1],[4,'Скрит',10,1],[5,'Без цена',null,1],[6,'Спрян',10,0]] as $p)$wpdb->insert('wp_pr_products',['id'=>$p[0],'name'=>$p[1],'final_price'=>$p[2],'active'=>$p[3]]);
foreach([[1,80],[2,15.99],[3,40],[5,10],[6,5]] as $v)$wpdb->insert('wp_pt_visible',['product_id'=>$v[0],'price'=>$v[1]]);
$wpdb->insert('wp_pr_products',['id'=>7,'name'=>'БезПартньорскаЦена','final_price'=>30,'active'=>1]); $wpdb->insert('wp_pt_visible',['product_id'=>7,'price'=>0]);
$wpdb->insert('wp_pr_products',['id'=>8,'name'=>'ЦенаНадКрайната','final_price'=>30,'active'=>1]); $wpdb->insert('wp_pt_visible',['product_id'=>8,'price'=>35]);
// цени: ръчна партньорска цена на продукт
t('no percent helpers left',!function_exists('pt_partner_price')&&!function_exists('pt_parse_pct'));
t('price parse',pt_parse_price('15,5')===15.5&&pt_parse_price('1 200.50')===1200.5&&pt_parse_price('0')===null&&pt_parse_price('')===null&&pt_parse_price('abc')===null&&pt_parse_price('-3')===null);
$vis=array_map(fn($p)=>(int)$p->id,pt_visible_products()); sort($vis);
t('visible: only active+final price+partner price<=final',$vis===[1,2,3]);
// модули и роля
$mods=pt_register_modules([]); t('two modules',count($mods)===2&&$mods[1]['capability']==='mfd_partner'&&$mods[0]['capability']==='manage_options');
t('all partner screens need mfd_partner',count(array_filter($mods[1]['screens'],fn($s)=>$s['capability']==='mfd_partner'))===3);
t('admin screens need manage_options',count(array_filter($mods[0]['screens'],fn($s)=>$s['capability']==='manage_options'))===5);
pt_ensure_role(); t('role created',isset($GLOBALS['ROLES']['mfd_partner']));
// партньор (създаване от админ)
$GLOBALS['UID']=1;$GLOBALS['CAPS']=['manage_options'];
$_POST=['id'=>0,'company'=>'Фирма ООД','contact'=>'Иван','phone'=>'088','email'=>'p@firma.bg','note'=>''];
$u=run('pt_handle_save_partner'); t('partner created redirect',strpos($u,'pt_ok=created')!==false);
$pa=$wpdb->get_row("SELECT * FROM wp_pt_partners"); t('partner row',$pa&&(int)$pa->active===1);
t('user with partner role',$GLOBALS['USERMETA'][(int)$pa->user_id]['role']==='mfd_partner');
t('password one-time stored',isset($GLOBALS['TR']['pt_pw_'.$pa->id]['pw'])&&$GLOBALS['TR']['pt_pw_'.$pa->id]['login']==='p@firma.bg');
$_POST=['id'=>0,'company'=>'Друга','email'=>'p@firma.bg']; t('duplicate email',strpos(run('pt_handle_save_partner'),'e_user')!==false);
$_POST=['id'=>0,'company'=>'','email'=>'x@x.bg']; t('no company rejected',strpos(run('pt_handle_save_partner'),'e_form')!==false);
$_POST=['id'=>0,'company'=>'X','email'=>'bad']; t('bad email rejected',strpos(run('pt_handle_save_partner'),'e_form')!==false&&count($wpdb->get_results("SELECT * FROM wp_pt_partners"))===1);
$_POST=['id'=>$pa->id,'company'=>'Фирма ООД','active'=>'1','contact'=>'','phone'=>'','note'=>'']; run('pt_handle_save_partner'); t('edit saved',(int)$wpdb->get_var("SELECT active FROM wp_pt_partners")===1);
$_POST=['id'=>$pa->id]; t('reset pw',strpos(run('pt_handle_reset_pw'),'pt_ok=pw')!==false&&isset($GLOBALS['USERMETA'][(int)$pa->user_id]['pw']));
$_POST=['id'=>$pa->id,'company'=>'Фирма ООД','active'=>'1']; run('pt_handle_save_partner');
// не-админ не може да пази партньори
$GLOBALS['UID']=7;$GLOBALS['CAPS']=['mfd_partner']; $_POST=['id'=>0,'company'=>'Z','email'=>'z@z.bg']; t('partner cannot admin',strpos(run('pt_handle_save_partner'),'e_perm')!==false);
// видимост с ръчни цени
$GLOBALS['UID']=1;$GLOBALS['CAPS']=['manage_options'];
$_POST=['vis'=>[1=>'1',3=>'1',999=>'1'],'pp'=>[1=>'80',3=>'40,50',999=>'5']]; run('pt_handle_save_visible'); $v=array_map('intval',$wpdb->get_col("SELECT product_id FROM wp_pt_visible ORDER BY product_id")); t('visibility saved, ghost ignored',$v===[1,3]);
t('manual price saved (comma ok)',(float)$wpdb->get_var("SELECT price FROM wp_pt_visible WHERE product_id=3")===40.5);
$_POST=['vis'=>[1=>'1',2=>'1'],'pp'=>[1=>'80']]; t('checked without price rejected',strpos(run('pt_handle_save_visible'),'e_price')!==false&&array_map('intval',$wpdb->get_col("SELECT product_id FROM wp_pt_visible ORDER BY product_id"))===[1,3]);
$_POST=['vis'=>[1=>'1'],'pp'=>[1=>'100.01']]; t('price above final rejected, nothing changed',strpos(run('pt_handle_save_visible'),'e_price')!==false&&(float)$wpdb->get_var("SELECT price FROM wp_pt_visible WHERE product_id=1")===80.0);
$_POST=['vis'=>[5=>'1'],'pp'=>[5=>'5']]; t('product without final price rejected',strpos(run('pt_handle_save_visible'),'e_price')!==false);
$_POST=['vis'=>[1=>'1'],'pp'=>[1=>'0']]; t('zero price rejected',strpos(run('pt_handle_save_visible'),'e_price')!==false);
ob_start();pt_screen_products();$h=ob_get_clean(); t('products screen has price inputs',strpos($h,'name="pp[1]"')!==false&&strpos($h,'value="80.00"')!==false&&strpos($h,'name="pp[3]"')!==false);
$_POST=['vis'=>[1=>'1',2=>'1',3=>'1'],'pp'=>[1=>'80',2=>'15.99',3=>'40']]; run('pt_handle_save_visible'); t('three visible again',count(pt_visible_products())===3);
// поръчка от партньор
$GLOBALS['UID']=(int)$pa->user_id;$GLOBALS['CAPS']=['mfd_partner'];
$_POST=['qty'=>[1=>'3',2=>'2.9',3=>'0',4=>'5',5=>'1',999=>'1'],'note'=>'бързо'];
$u=run('pt_handle_order_send'); t('order sent',strpos($u,'pt_ok=sent')!==false&&strpos($u,'/partner/my-order')!==false);
$o=$wpdb->get_row("SELECT * FROM wp_pt_orders"); $its=pt_order_items($o->id);
t('only visible+positive items',count($its)===2);
t('server-side manual price 80 of 100',(float)$its[0]->unit_price===80.0&&(float)$its[0]->list_price===100.0&&(float)$its[0]->qty===3.0);
t('qty floored 2.9 -> 2 at 15.99',(float)$its[1]->qty===2.0&&(float)$its[1]->unit_price===15.99);
t('total',abs((float)$o->total-(3*80+2*15.99))<1e-6&&$o->status==='new'&&$o->partner_note==='бързо');
t('admin mailed',count($GLOBALS['MAIL'])===1&&strpos($GLOBALS['MAIL'][0][2],'/partners/order')!==false);
$_POST=['qty'=>[4=>'5',999=>'1']]; t('hidden products only -> empty',strpos(run('pt_handle_order_send'),'e_empty')!==false);
$GLOBALS['CAPS']=['mfd_partner','manage_options']; $_POST=['qty'=>[1=>'1']]; t('admin cannot order',strpos(run('pt_handle_order_send'),'e_perm')!==false);
$GLOBALS['CAPS']=['mfd_partner']; $GLOBALS['UID']=555; $_POST=['qty'=>[1=>'1']]; t('user without partner record',strpos(run('pt_handle_order_send'),'e_inactive')!==false);
$GLOBALS['UID']=(int)$pa->user_id; $wpdb->query("UPDATE wp_pt_partners SET active=0"); $_POST=['qty'=>[1=>'1']]; t('inactive partner blocked',strpos(run('pt_handle_order_send'),'e_inactive')!==false); $wpdb->query("UPDATE wp_pt_partners SET active=1");
// екрани на партньора
ob_start();pt_screen_catalog();$h=ob_get_clean();
t('catalog shows partner price & strikethrough',strpos($h,'<s>100,00 €</s>')!==false&&strpos($h,'<strong>80,00 €</strong>')!==false&&strpos($h,'name="qty[1]"')!==false);
t('catalog hides non-visible',strpos($h,'Скрит')===false&&strpos($h,'Без цена')===false&&strpos($h,'Спрян')===false&&strpos($h,'Чаша')!==false);
t('catalog has form + total js',strpos($h,'name="action" value="pt_order_send"')!==false&&strpos($h,'pt-sum')!==false);
t('catalog has no discount percent text',strpos($h,'отстъпка')===false);
ob_start();pt_screen_my();$h=ob_get_clean(); t('my orders lists',strpos($h,'Чака одобрение')!==false);
$_GET=['id'=>$o->id]; ob_start();pt_screen_my_order();$h=ob_get_clean(); t('my order detail + cancel',strpos($h,'Заявка №'.$o->id)!==false&&strpos($h,'pt_order_cancel')!==false);
// чужда заявка не се вижда
$wpdb->insert('wp_pt_partners',['user_id'=>900,'company'=>'Чужд','discount_pct'=>5,'active'=>1,'created_at'=>'x']); $other=$wpdb->insert_id;
$wpdb->insert('wp_pt_orders',['partner_id'=>$other,'status'=>'new','total'=>10,'created_at'=>'2026-12-01']); $oo=$wpdb->insert_id; $wpdb->insert('wp_pt_items',['order_id'=>$oo,'product_id'=>1,'name'=>'Чаша','qty'=>1,'list_price'=>100,'unit_price'=>95]);
$_GET=['id'=>$oo]; ob_start();pt_screen_my_order();$h=ob_get_clean(); t('foreign order hidden',strpos($h,'не е намерена')!==false&&strpos($h,'Чаша')===false);
$_POST=['id'=>$oo]; t('cannot cancel foreign',strpos(run('pt_handle_order_cancel'),'e_gone')!==false&&$wpdb->get_var("SELECT status FROM wp_pt_orders WHERE id=$oo")==='new');
// админ-преглед на каталога
$GLOBALS['UID']=1;$GLOBALS['CAPS']=['manage_options','mfd_partner']; ob_start();pt_screen_catalog();$h=ob_get_clean(); t('admin preview no form',strpos($h,'Преглед от администратор')!==false&&strpos($h,'pt_order_send')===false);
// одобряване
$_POST=['id'=>$o->id]; $u=run('pt_handle_approve');
t('approve ok',strpos($u,'pt_ok=approved')!==false&&$wpdb->get_var("SELECT status FROM wp_pt_orders WHERE id={$o->id}")==='approved');
t('sales use partner price & channel',count($GLOBALS['SALES'])===2&&$GLOBALS['SALES'][0]['price']==80.0&&$GLOBALS['SALES'][0]['channel']==='Партньор: Фирма ООД'&&$GLOBALS['SALES'][0]['note']==='Заявка №'.$o->id&&$GLOBALS['SALES'][0]['qty']==3.0);
$n=count($GLOBALS['SALES']); $u=run('pt_handle_approve'); t('re-approve is rejected (status)',strpos($u,'e_status')!==false&&count($GLOBALS['SALES'])===$n);
// частично одобряване + идемпотентност
$GLOBALS['UID']=(int)$pa->user_id;$GLOBALS['CAPS']=['mfd_partner']; $_POST=['qty'=>[1=>'1',2=>'1']]; run('pt_handle_order_send'); $o2=$wpdb->get_row("SELECT * FROM wp_pt_orders ORDER BY id DESC LIMIT 1");
$GLOBALS['UID']=1;$GLOBALS['CAPS']=['manage_options']; $GLOBALS['FAIL']=[2]; $n=count($GLOBALS['SALES']); $_POST=['id'=>$o2->id]; $u=run('pt_handle_approve');
t('partial: error + stays new',strpos($u,'e_partial')!==false&&$wpdb->get_var("SELECT status FROM wp_pt_orders WHERE id={$o2->id}")==='new'&&count($GLOBALS['SALES'])===$n+1);
t('partial: bad lines remembered',strpos(implode(' ',$GLOBALS['TR']['pt_bad_'.$o2->id]),'Тениска')!==false);
$_GET=['id'=>$o2->id]; ob_start();pt_screen_order();$h=ob_get_clean(); t('order screen shows failed lines + approve',strpos($h,'Не станаха продажби за')!==false&&strpos($h,'pt_approve')!==false);
$GLOBALS['FAIL']=[]; $n=count($GLOBALS['SALES']); $u=run('pt_handle_approve'); t('retry only missing line',strpos($u,'pt_ok=approved')!==false&&count($GLOBALS['SALES'])===$n+1&&$GLOBALS['SALES'][$n]['product_id']==2);
// отказ
$GLOBALS['UID']=(int)$pa->user_id;$GLOBALS['CAPS']=['mfd_partner']; $_POST=['qty'=>[1=>'1']]; run('pt_handle_order_send'); $o3=$wpdb->get_row("SELECT * FROM wp_pt_orders ORDER BY id DESC LIMIT 1");
$GLOBALS['UID']=1;$GLOBALS['CAPS']=['manage_options']; $_POST=['id'=>$o3->id,'admin_note'=>'Няма наличност']; $u=run('pt_handle_decline');
t('declined with reason',strpos($u,'pt_ok=declined')!==false&&$wpdb->get_var("SELECT admin_note FROM wp_pt_orders WHERE id={$o3->id}")==='Няма наличност');
$_POST=['id'=>$o3->id]; t('cannot approve declined',strpos(run('pt_handle_approve'),'e_status')!==false);
$GLOBALS['UID']=(int)$pa->user_id;$GLOBALS['CAPS']=['mfd_partner']; $_GET=['id'=>$o3->id]; ob_start();pt_screen_my_order();$h=ob_get_clean(); t('partner sees decline reason',strpos($h,'Няма наличност')!==false&&strpos($h,'pt_order_cancel')===false);
// отмяна от партньора
$_POST=['qty'=>[1=>'1']]; run('pt_handle_order_send'); $o4=$wpdb->get_row("SELECT * FROM wp_pt_orders ORDER BY id DESC LIMIT 1"); $_POST=['id'=>$o4->id]; run('pt_handle_order_cancel'); t('partner cancel own new',$wpdb->get_var("SELECT status FROM wp_pt_orders WHERE id={$o4->id}")==='cancelled');
$_POST=['id'=>$o4->id]; t('cannot cancel twice',strpos(run('pt_handle_order_cancel'),'e_status')!==false);
// цената в запазената заявка не се променя при промяна на цената на продукта
$wpdb->query("UPDATE wp_pr_products SET final_price=999 WHERE id=1"); t('price snapshot kept',(float)pt_order_items($o->id)[0]->unit_price===80.0);
// администраторски екрани
$GLOBALS['UID']=1;$GLOBALS['CAPS']=['manage_options']; $_GET=['status'=>'all']; ob_start();pt_screen_orders();$h=ob_get_clean(); t('orders list',strpos($h,'Фирма ООД')!==false&&strpos($h,'Одобрена')!==false);
ob_start();pt_screen_list();$h=ob_get_clean(); t('partners list shows company',strpos($h,'Фирма ООД')!==false&&strpos($h,'Отстъпка')===false);
ob_start();pt_screen_products();$h=ob_get_clean(); t('products screen: no-price disabled',strpos($h,'name="vis[5]" value="1" disabled')!==false&&strpos($h,'name="vis[1]" value="1" checked')!==false);
$GLOBALS['TR']['pt_pw_'.$pa->id]=['login'=>'p@firma.bg','pw'=>'S3cret']; $_GET=['id'=>$pa->id]; ob_start();pt_screen_edit();$h=ob_get_clean(); t('password shown once',strpos($h,'S3cret')!==false&&!isset($GLOBALS['TR']['pt_pw_'.$pa->id]));
ob_start();pt_screen_edit();$h2=ob_get_clean(); t('password gone second time',strpos($h2,'S3cret')===false);
// --- продукт с избираем модел (цвят и размер)
$GLOBALS['UID']=1;$GLOBALS['CAPS']=['manage_options'];
$wpdb->insert('wp_pr_products',['id'=>9,'name'=>'Мъжка тениска с щампа','final_price'=>40,'active'=>1]);
$_POST=['vis'=>[9=>'1'],'pp'=>[9=>'28']]; run('pt_handle_save_visible'); t('model product visible with one price',(float)$wpdb->get_var("SELECT price FROM wp_pt_visible WHERE product_id=9")===28.0);
$GLOBALS['UID']=(int)$pa->user_id;$GLOBALS['CAPS']=['mfd_partner'];
ob_start();pt_screen_catalog();$h=ob_get_clean();
t('catalog: matrix with colors and sorted sizes',strpos($h,'name="vq[9][501]"')!==false&&strpos($h,'name="vq[9][504]"')!==false&&strpos($h,'name="qty[9]"')===false);
t('catalog: sizes in order S,L,XL',strpos($h,'<th>S</th><th>L</th><th>XL</th>')!==false);
t('catalog: both colors shown',strpos($h,'<td>Бял</td>')!==false&&strpos($h,'<td>Черен</td>')!==false);
t('catalog: missing combo shown as dash (Бял/S)',strpos($h,'<td class="mm-hint">–</td>')!==false);
$n0=count($GLOBALS['SALES']); $c0=(int)$wpdb->get_var("SELECT COUNT(*) FROM wp_pt_orders");
$_POST=['vq'=>[9=>[501=>'2',503=>'3',502=>'0',999=>'4',504=>'1.9']],'qty'=>[9=>'5','1'=>'1'],'note'=>'']; $u=run('pt_handle_order_send');
$om=$wpdb->get_row("SELECT * FROM wp_pt_orders ORDER BY id DESC LIMIT 1"); $its=pt_order_items($om->id);
t('model order sent',strpos($u,'pt_ok=sent')!==false&&(int)$wpdb->get_var("SELECT COUNT(*) FROM wp_pt_orders")===$c0+1);
t('items: 3 variants (invisible product 1 and plain qty=5 for model product ignored)',count($its)===3&&(int)$its[0]->variant_id===501&&(float)$its[0]->qty===2.0);
t('item names carry variant',strpos($its[0]->name,'Мъжка тениска с щампа (Бял / L)')!==false&&strpos($its[1]->name,'(Черен / L)')!==false);
t('ghost variant 999 and zero qty dropped; 1.9 floored to 1',count(array_filter($its,fn($i)=>in_array((int)$i->variant_id,[502,999],true)))===0&&(int)$its[2]->variant_id===504&&(float)$its[2]->qty===1.0);
t('model prices 28 per piece',(float)$its[0]->unit_price===28.0&&(float)$its[1]->unit_price===28.0&&abs((float)$om->total-(2*28+3*28+28))<1e-6);
$_POST=['vq'=>[9=>[999=>'3']],'qty'=>[]]; t('only ghost variant -> empty',strpos(run('pt_handle_order_send'),'e_empty')!==false);
$_POST=['qty'=>[9=>'4']]; t('plain qty for model product -> empty',strpos(run('pt_handle_order_send'),'e_empty')!==false);
$GLOBALS['UID']=1;$GLOBALS['CAPS']=['manage_options']; $_POST=['id'=>$om->id]; run('pt_handle_approve');
$m=array_values(array_filter(array_slice($GLOBALS['SALES'],$n0),fn($a)=>$a['product_id']==9));
t('sales get chosen variant',count($m)===3&&$m[0]['variant_id']===501&&$m[1]['variant_id']===503&&$m[2]['variant_id']===504&&$m[0]['price']==28.0);
$th=pt_thumb(5,'x'); t('thumb is a zoom link to the full image (hover popup / lightbox)',strpos($th,'class="pt-zoom"')!==false&&strpos($th,'href=')!==false&&strpos($th,'class="pt-img"')!==false);
t('pt.js and popup css shipped',is_file(__DIR__.'/../plugins/mservice-partners/assets/pt.js')&&strpos(file_get_contents(__DIR__.'/../plugins/mservice-partners/assets/pt.css'),'.pt-tip')!==false&&strpos(file_get_contents(__DIR__.'/../plugins/mservice-partners/mservice-partners.php'),"assets/pt.js")!==false);
echo "ok=$ok bad=$bad\n";
