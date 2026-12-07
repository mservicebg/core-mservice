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
function home_url($p=''){return 'https://x'.$p;} function wp_json_encode($v){return json_encode($v,JSON_UNESCAPED_UNICODE);} function wp_generate_password(){static $n=0;return 'tok'.(++$n);} function delete_transient($k){unset($GLOBALS['TR'][$k]);} function wp_safe_redirect($u){$GLOBALS['REDIR']=$u;throw new Exception('redir');} function add_query_arg($a,$u){return $u.'?'.http_build_query($a);} function wp_get_attachment_image_url(){return false;}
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
define('HOUR_IN_SECONDS',3600); function mm_exit(){throw new Exception('redir');}
$dir='/home/claude/core-mservice/plugins/mservice-materials/'; require $dir.'mservice-materials.php';
$ok=0;$bad=0; function t($n,$c){global $ok,$bad;if($c)$ok++;else{$bad++;echo "FAIL: $n\n";}}
// Подмяна на четеца и записа на движения
$STOCK=[1=>(object)['id'=>1,'mname'=>'Чаша','label'=>'бяла','sku'=>'CH-1','base_unit'=>'бр','stock_qty'=>10,'avg_cost'=>2,'photo_id'=>0,'mphoto'=>0,'kind'=>'stock','price_gross'=>2,'purchase_size'=>1],2=>(object)['id'=>2,'mname'=>'Тиксо','label'=>'','sku'=>'TX','base_unit'=>'бр','stock_qty'=>3,'avg_cost'=>1.5,'photo_id'=>0,'mphoto'=>0,'kind'=>'stock','price_gross'=>1.5,'purchase_size'=>1]];

function mk($id,$name,$stock,$avg,$label=''){return (object)['id'=>$id,'material_id'=>$id,'mname'=>$name,'label'=>$label,'sku'=>'S'.$id,'supplier_code'=>'SUP'.$id,'base_unit'=>'бр','stock_qty'=>$stock,'avg_cost'=>$avg,'photo_id'=>0,'mphoto'=>0,'kind'=>'stock','price_gross'=>$avg,'purchase_size'=>1,'cname'=>'','sname'=>''];}
$wpdb->S=[1=>mk(1,'Химикалка',10,2.0,'бяла'),2=>mk(2,'Тиксо',3,1.5),3=>mk(3,'Чаша',5,2.0)];
function run($fn){try{$fn();}catch(Exception $e){} return $GLOBALS['REDIR'];}
// каталог по MM-код, SKU и код на доставчика
$c=mm_scan_catalog(); t('catalog keys',isset($c['MM000001'])&&isset($c['S2'])&&isset($c['SUP3'])&&$c['MM000001']['stock']==10.0);
// екран за сканиране
ob_start();mm_screen_scancount();$h=ob_get_clean();
t('scan screen',strpos($h,'id="mm-sc-code"')!==false&&strpos($h,'window.MM_SC=')!==false&&strpos($h,'mm_scan_review')!==false);
// преглед: 7 химикалки (липсват 3), тиксо съвпада, чашата не е сканирана
$_POST=['cnt'=>[1=>'7',2=>'3']]; $u=run('mm_handle_scan_review'); t('review redirect with token',preg_match('/mm_tok=(tok\d+)/',$u,$m)===1); $tok=$m[1];
ob_start();$_GET=['mm_tok'=>$tok];mm_screen_scancount();$r=ob_get_clean();$_GET=[];
t('report missing 3',strpos($r,'липсват 3 бр')!==false&&strpos($r,'name="apply[1]"')!==false&&strpos($r,'name="apply[2]"')===false);
t('same listed',strpos($r,'Съвпадат (1)')!==false&&strpos($r,'Тиксо')!==false);
t('unscanned listed unchecked',strpos($r,'name="zero[3]"')!==false&&!preg_match('/name="zero\[3\]" value="1" checked/',$r));
// записване само на отметнатото
$_POST=['tok'=>$tok,'apply'=>[1=>'1']]; $u=run('mm_handle_scan_apply');
t('applied adjust',strpos($u,'mm_ok=counted')!==false&&(float)$wpdb->S[1]->stock_qty==7.0&&(float)$wpdb->S[3]->stock_qty==5.0&&count($wpdb->M)===1&&$wpdb->M[0]->type==='adjust'&&strpos($wpdb->M[0]->note,'Инвентаризация със сканиране')===0);
t('token consumed',!isset($GLOBALS['TR']['mm_scn_'.$tok]));
$_POST=['tok'=>$tok]; $u=run('mm_handle_scan_apply'); t('expired token',strpos($u,'e_scan_gone')!==false);
// нулиране на неброени само ако е отметнато; излишък
$_POST=['cnt'=>[1=>'9']]; run('mm_handle_scan_review'); $tok2='tok2'; 
$_POST=['cnt'=>[1=>'9']]; $u=run('mm_handle_scan_review'); preg_match('/mm_tok=(tok\d+)/',$u,$m);$tok2=$m[1];
$_POST=['tok'=>$tok2,'apply'=>[1=>'1'],'zero'=>[3=>'1']]; run('mm_handle_scan_apply');
t('surplus + zeroed',(float)$wpdb->S[1]->stock_qty==9.0&&(float)$wpdb->S[3]->stock_qty==0.0&&(float)$wpdb->S[2]->stock_qty==3.0);
// празно
$_POST=['cnt'=>[]]; $u=run('mm_handle_scan_review'); t('empty rejected',strpos($u,'e_scan_empty')!==false);
// нищо отметнато
$_POST=['cnt'=>[2=>'3']]; $u=run('mm_handle_scan_review'); preg_match('/mm_tok=(tok\d+)/',$u,$m);$_POST=['tok'=>$m[1]]; $u=run('mm_handle_scan_apply'); t('nothing checked',strpos($u,'e_scan_none')!==false);
// JS синтаксис
$js=mm_scan_js(); file_put_contents('/tmp/scan.js',$js); exec('node --check /tmp/scan.js 2>&1',$o,$rc); t('js syntax',$rc===0||!trim(shell_exec('which node')));
echo "ok=$ok bad=$bad\n";
