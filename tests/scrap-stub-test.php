<?php
// Тест: Бракувай (екран + запис) с по-простата имитация от finance-link теста.
define('ABSPATH','/x/'); define('MB_IN_BYTES',1048576);
$_GET=[];$_POST=[];$GLOBALS['TR']=[];$GLOBALS['REDIR']='';
function plugin_dir_path($f){return dirname($f).'/';} function plugin_dir_url($f){return 'https://x/';}
function register_activation_hook(){} function add_action(){} function add_filter(){}
function esc_html($s){return htmlspecialchars((string)$s,ENT_QUOTES);} function esc_attr($s){return esc_html($s);} function esc_url($s){return esc_html($s);} function esc_url_raw($s){return $s;}
function sanitize_key($s){return preg_replace('/[^a-z0-9_\-]/','',strtolower($s));} function sanitize_text_field($s){return trim(strip_tags($s));} function sanitize_textarea_field($s){return $s;}
function wp_unslash($s){return $s;} function admin_url($p=''){return 'https://x/'.$p;} function wp_nonce_field(){} function selected($a,$b,$e=true){return (string)$a===(string)$b?' selected':'';} function checked($a,$b,$e=true){return (string)$a===(string)$b?' checked':'';}
function current_user_can(){return true;} function is_user_logged_in(){return true;} function get_current_user_id(){return 1;} function check_admin_referer(){return true;}
function wp_date($f){return '2026-12-07';} function current_time(){return '2026-12-07 12:00:00';} function mysql2date($f,$d){return $d;}
function get_transient($k){return $GLOBALS['TR'][$k]??false;} function set_transient($k,$v){$GLOBALS['TR'][$k]=$v;return true;}
function home_url($p=''){return 'https://x'.$p;} function wp_safe_redirect($u){$GLOBALS['REDIR']=$u;throw new Exception('redir');} function add_query_arg($a,$u){return $u.'?'.http_build_query($a);} function wp_get_attachment_image_url(){return false;}
class WP_Error{public $m;function __construct($c='',$m=''){$this->m=$m;}function get_error_message(){return $this->m;}} function is_wp_error($x){return $x instanceof WP_Error;}
class DB{public $prefix='wp_';public $users='wp_users';public $S=[];public $M=[];public $insert_id=0;
 function prepare($q,...$a){if(count($a)==1&&is_array($a[0]))$a=$a[0];$i=0;return preg_replace_callback('/%[sd]/',function($m)use(&$i,$a){$v=$a[$i++]??'';return $m[0]=='%d'?(int)$v:"'".$v."'";},$q);}
 function esc_like($s){return $s;}
 function get_results($q){ if(strpos($q,'FROM wp_mm_variants v JOIN')!==false){ if(preg_match('/v\.id=(\d+)/',$q,$m))return isset($this->S[$m[1]])?[clone $this->S[$m[1]]]:[]; return array_map(fn($x)=>clone $x,array_values($this->S)); } return []; }
 function get_row($q){ if(preg_match('/FROM wp_mm_variants WHERE id=(\d+) FOR UPDATE/',$q,$m))return $this->S[$m[1]]??null; return null; }
 function get_var($q){ return strpos($q,'SELECT kind')!==false?'stock':0; }
 function query($q){return 1;}
 function update($t,$d,$w){ if($t=='wp_mm_variants'){$this->S[$w['id']]->stock_qty=$d['stock_qty'];$this->S[$w['id']]->avg_cost=$d['avg_cost'];} return 1;}
 function insert($t,$d){ $this->M[]=(object)$d; $this->insert_id=count($this->M); return 1;}}
$wpdb=new DB;
function mm_exit(){throw new Exception('redir');}
$dir='/home/claude/core-mservice/plugins/mservice-materials/'; require $dir.'mservice-materials.php';
$ok=0;$bad=0; function t($n,$c){global $ok,$bad;if($c)$ok++;else{$bad++;echo "FAIL: $n\n";}}
// Подмяна на четеца и записа на движения
$STOCK=[1=>(object)['id'=>1,'mname'=>'Чаша','label'=>'бяла','sku'=>'CH-1','base_unit'=>'бр','stock_qty'=>10,'avg_cost'=>2,'photo_id'=>0,'mphoto'=>0,'kind'=>'stock','price_gross'=>2,'purchase_size'=>1],2=>(object)['id'=>2,'mname'=>'Тиксо','label'=>'','sku'=>'TX','base_unit'=>'бр','stock_qty'=>3,'avg_cost'=>1.5,'photo_id'=>0,'mphoto'=>0,'kind'=>'stock','price_gross'=>1.5,'purchase_size'=>1]];
function run(){global $REDIR;try{mm_handle_scrap();}catch(Exception $e){} return $GLOBALS['REDIR'];}
function mk($id,$name,$stock,$avg){return (object)['id'=>$id,'material_id'=>$id,'mname'=>$name,'label'=>'','sku'=>'S'.$id,'base_unit'=>'бр','stock_qty'=>$stock,'avg_cost'=>$avg,'photo_id'=>0,'mphoto'=>0,'kind'=>'stock','price_gross'=>$avg,'purchase_size'=>1,'cname'=>'','sname'=>''];}
$wpdb->S=[1=>mk(1,'Чаша',10,2.0),2=>mk(2,'Тиксо',3,1.5)];
t('reasons',isset(mm_scrap_reasons()['Настройка на машина']));
// екран
ob_start();mm_screen_scrap();$h=ob_get_clean();
t('screen lists both',strpos($h,'Чаша')!==false&&strpos($h,'Тиксо')!==false&&strpos($h,'name="qty[1]"')!==false&&strpos($h,'name="reason"')!==false);
t('expense checkbox unchecked',strpos($h,'name="expense" value="1">')!==false);
// успешно бракуване (без разход)
$_POST=['reason'=>'Настройка на машина','note'=>'преса','qty'=>[1=>'3',2=>'']];
$u=run(); t('ok redirect',strpos($u,'mm_ok=scrapped')!==false);
t('stock reduced',(float)$wpdb->S[1]->stock_qty==7.0&&(float)$wpdb->S[2]->stock_qty==3.0);
t('movement scrap',count($wpdb->M)===1&&$wpdb->M[0]->type==='out'&&$wpdb->M[0]->source==='scrap'&&$wpdb->M[0]->doc_ref==='Бракуване: Настройка на машина'&&$wpdb->M[0]->note==='преса'&&abs((float)$wpdb->M[0]->unit_cost-2.0)<1e-9);
// всичко или нищо при надвишаване
$_POST=['reason'=>'Мостра','qty'=>[1=>'1',2=>'5']]; $u=run();
t('over stock aborts all',strpos($u,'mm_err=e_scrap')!==false&&(float)$wpdb->S[1]->stock_qty==7.0&&count($wpdb->M)===1);
t('over stock message names item',strpos(implode(' ',$GLOBALS['TR']['mm_scrap_err_1']),'Тиксо')!==false);
ob_start();$_GET=['mm_err'=>'e_scrap'];mm_screen_scrap();$h2=ob_get_clean();$_GET=[];
t('screen shows error',strpos($h2,'Нищо не е записано')!==false&&strpos($h2,'Тиксо')!==false);
// нищо въведено
$_POST=['reason'=>'Мостра','qty'=>[1=>'',2=>'0']]; $u=run(); t('nothing to do',strpos($u,'mm_err=e_none')!==false);
// невалидно количество
$_POST=['reason'=>'Мостра','qty'=>[1=>'abc']]; $u=run(); t('invalid qty aborts',strpos($u,'mm_err=e_scrap')!==false&&count($wpdb->M)===1);
// непозната причина -> Друго
$_POST=['reason'=>'хакерство','qty'=>[2=>'1']]; $u=run(); t('unknown reason -> Друго',$wpdb->M[1]->doc_ref==='Бракуване: Друго'&&strpos($u,'mm_ok=scrapped')!==false);
echo "ok=$ok bad=$bad\n";
