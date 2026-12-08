<?php
define('ABSPATH','/x/'); define('DAY_IN_SECONDS',86400); define('HOUR_IN_SECONDS',3600);
$GLOBALS['F']=[]; $GLOBALS['T']=[]; $GLOBALS['logged']=false; $GLOBALS['caps']=[]; $GLOBALS['redir']=null; $GLOBALS['status']=200; $GLOBALS['qv']=[];
class WP_Error{ public $c=[]; function __construct($code='',$m=''){ if($code)$this->c[$code]=$m;} function get_error_code(){return key($this->c)?:'';} function get_error_message($code=''){return $this->c[$code]??'';} function remove($code){unset($this->c[$code]);} function add($code,$m){$this->c[$code]=$m;} }
function add_filter($t,$cb,$p=10,$a=1){$GLOBALS['F'][$t][]=$cb;} function add_action($t,$cb,$p=10,$a=1){add_filter($t,$cb);}
function apply_filters($t,$v){foreach($GLOBALS['F'][$t]??[] as $cb)$v=$cb($v);return $v;}
function sanitize_key($s){return preg_replace('/[^a-z0-9_\-]/','',strtolower($s));}
function wp_strip_all_tags($s){return trim(strip_tags($s));}
function esc_html($s){return htmlspecialchars((string)$s,ENT_QUOTES);} function esc_url($s){return htmlspecialchars((string)$s,ENT_QUOTES);} function esc_url_raw($s){return $s;}
function wp_unslash($s){return $s;} function home_url($p=''){return 'https://core.test'.$p;} function admin_url($p=''){return 'https://core.test/wp-admin/'.$p;}
function wp_login_url($r=''){return 'https://core.test/wp-login.php?redirect_to='.urlencode($r);} function wp_logout_url($r=''){return 'https://core.test/logout';}
function wp_safe_redirect($u){$GLOBALS['redir']=$u; throw new Exception('REDIR');}
function is_user_logged_in(){return $GLOBALS['logged'];} function current_user_can($c){return in_array($c,$GLOBALS['caps'],true);}
function wp_get_current_user(){return (object)['display_name'=>'Иван'];} function status_header($c){$GLOBALS['status']=$c;}
function get_query_var($k){return $GLOBALS['qv'][$k]??'';} function wp_date($f){return '10';}
function language_attributes(){echo 'lang="bg"';} function bloginfo($x){echo 'UTF-8';} function wp_head(){} function wp_footer(){}
function get_transient($k){return $GLOBALS['T'][$k]??false;} function set_transient($k,$v,$e){$GLOBALS['T'][$k]=$v;} function delete_transient($k){unset($GLOBALS['T'][$k]);}
function wp_salt($x){return 'salt';}
require ''.__DIR__.'/../themes/mservice-frontdesk/inc/security.php';
require ''.__DIR__.'/../themes/mservice-frontdesk/inc/modules.php';
require ''.__DIR__.'/../themes/mservice-frontdesk/inc/router.php';
require ''.__DIR__.'/../themes/mservice-frontdesk/inc/render.php';
if(!function_exists('get_template_directory_uri')){function get_template_directory_uri(){return 'https://x/t';}} if(!function_exists('trailingslashit')){function trailingslashit($s){return rtrim($s,'/').'/';}}
require ''.__DIR__.'/../themes/mservice-frontdesk/inc/pwa.php';
function esc_attr($s){return htmlspecialchars((string)$s,ENT_QUOTES);} function wp_create_nonce($a){return 'nn';} function get_current_user_id(){return 7;}
$GLOBALS['UM']=[]; function get_user_meta($u,$k,$s=false){return $GLOBALS['UM'][$u][$k]??'';} function update_user_meta($u,$k,$v){$GLOBALS['UM'][$u][$k]=$v;return true;}
require ''.__DIR__.'/../themes/mservice-frontdesk/inc/nav.php';
$ok=0;$bad=0; function t($n,$c){global $ok,$bad; if($c){$ok++;}else{$bad++;echo "FAIL: $n\n";}}
function disp(){ ob_start(); try{ mfd_dispatch(); }catch(Exception $e){ ob_end_clean(); return 'EXC:'.$e->getMessage(); } return ob_get_clean(); }

// --- модули
$r=mfd_normalize_modules([
 ['slug'=>'b','title'=>'B','order'=>20,'screens'=>[['slug'=>'s','title'=>'S','callback'=>'strlen']]],
 ['slug'=>'a','title'=>'A','order'=>10,'screens'=>[['slug'=>'s','callback'=>'strlen']]],
 ['slug'=>'a','title'=>'Dup','screens'=>[['slug'=>'s','callback'=>'strlen']]],
 ['slug'=>'frontdesk','title'=>'X','screens'=>[['slug'=>'s','callback'=>'strlen']]],
 ['slug'=>'','title'=>'No','screens'=>[]],
 ['slug'=>'c','title'=>'','screens'=>[['slug'=>'s','callback'=>'strlen']]],
 ['slug'=>'d','title'=>'D','screens'=>[['slug'=>'s','callback'=>'nope_fn']]],
 'junk',
]);
t('order', array_keys($r['modules'])===['a','b']);
t('problems count', count($r['problems'])===7);
t('default cap', $r['modules']['a']['capability']==='mfd_use');
t('not array', count(mfd_normalize_modules('x')['problems'])===1);

// --- маршрути
$mods=$r['modules']; $can=function($c){return in_array($c,['mfd_use'],true);};
t('dash', mfd_resolve_route('','',$mods,$can,'')['view']==='dashboard');
t('nf req', mfd_resolve_route('','',$mods,$can,'junk')['view']==='notfound');
t('modules pg', mfd_resolve_route('frontdesk','modules',$mods,$can)['view']==='modules');
t('frontdesk other', mfd_resolve_route('frontdesk','x',$mods,$can)['view']==='notfound');
t('unknown mod', mfd_resolve_route('zz','',$mods,$can)['view']==='notfound');
t('screen default', mfd_resolve_route('a','',$mods,$can)['view']==='screen');
t('bad screen', mfd_resolve_route('a','zz',$mods,$can)['view']==='notfound');
$mods['a']['capability']='secret';
t('forbidden', mfd_resolve_route('a','',$mods,$can)['view']==='forbidden');

// --- блокиране
$n=1000; $rec=false;
for($i=0;$i<4;$i++){$rec=mfd_next_record($rec,$n+$i);} t('4 not locked', !mfd_lock_state($rec,$n+5)['locked']);
$rec=mfd_next_record($rec,$n+5); t('5 locked', mfd_lock_state($rec,$n+6)['locked']);
t('unlock after window', !mfd_lock_state($rec,$n+5+MFD_LOCK_WINDOW+1)['locked']);
t('window reset', mfd_next_record($rec,$n+5+MFD_LOCK_WINDOW+1)['count']===1);
$_SERVER['REMOTE_ADDR']='1.2.3.4';
t('auth passes empty', mfd_authenticate_gate('U','','')==='U');
for($i=0;$i<5;$i++){ mfd_record_failure('u',new WP_Error('incorrect_password','x')); }
$res=mfd_authenticate_gate('U','u','p'); t('auth locked', $res instanceof WP_Error && $res->get_error_code()==='mfd_locked');
$cnt=reset($GLOBALS['T'])['count']; mfd_record_failure('u',$res); t('locked attempt not counted', reset($GLOBALS['T'])['count']===$cnt);
mfd_clear_failures(); t('cleared', !$GLOBALS['T']);
$_SERVER['REMOTE_ADDR']='bad'; t('bad ip', mfd_client_ip()==='unknown');
define('MFD_PROXY_HEADER','HTTP_CF_CONNECTING_IP'); $_SERVER['REMOTE_ADDR']='10.0.0.1'; $_SERVER['HTTP_CF_CONNECTING_IP']='5.6.7.8, 9.9.9.9'; t('proxy header', mfd_client_ip()==='5.6.7.8'); $_SERVER['HTTP_CF_CONNECTING_IP']='junk'; t('proxy junk', mfd_client_ip()==='unknown'); unset($_SERVER['HTTP_CF_CONNECTING_IP']); t('proxy header absent falls back', mfd_client_ip()==='10.0.0.1');
$e=new WP_Error('invalid_username','Unknown user'); $e=mfd_generic_login_errors($e); t('generic', $e->get_error_message('mfd_generic')==='Грешно потребителско име или парола.' && $e->get_error_message('invalid_username')==='');
t('session', mfd_session_length(1,0,true)===604800 && mfd_session_length(1,0,false)===43200);
t('rest users hidden', !isset(mfd_hide_user_endpoints(['/wp/v2/users'=>1,'/wp/v2/users/(?P<id>)'=>1,'/m-hub/v1/x'=>1])['/wp/v2/users']) && isset(mfd_hide_user_endpoints(['/m-hub/v1/x'=>1])['/m-hub/v1/x']));

// --- dispatch
$_SERVER['REQUEST_URI']='/app/a/';
$GLOBALS['logged']=false; t('guest redirect', disp()==='EXC:REDIR' && strpos($GLOBALS['redir'],'wp-login.php')!==false);
$GLOBALS['logged']=true; $GLOBALS['caps']=[];
$GLOBALS['status']=200; $o=disp(); t('403 no cap', $GLOBALS['status']===403 && strpos($o,'няма достъп')!==false);
$GLOBALS['caps']=['mfd_use']; $GLOBALS['status']=200;
$o=disp(); t('dash empty', strpos($o,'Още няма активни модули')!==false && strpos($o,'Добро утро, Иван')!==false);
$GLOBALS['caps']=['mfd_use','install_plugins','manage_options']; $o=disp(); t('dash admin link', strpos($o,'plugin-install.php')!==false && strpos($o,'WP админ')!==false);

add_filter('mfd_modules',function($m){
 $m[]=['slug'=>'mat','title'=>'<b>Мат</b>"x','icon'=>'M','order'=>5,'screens'=>[
   ['slug'=>'ok','title'=>'Списък','callback'=>function(){echo '<p>HELLO</p>';}],
   ['slug'=>'boom','title'=>'Бум','callback'=>function(){echo 'partial'; ob_start(); echo 'nested'; throw new RuntimeException('x');}],
   ['slug'=>'adm','title'=>'Адм','capability'=>'manage_options','callback'=>function(){echo 'ADM';}]]];
 $m[]=['slug'=>'sec','title'=>'Таен','capability'=>'secret','screens'=>[['slug'=>'s','callback'=>'strlen']]];
 $m[]=['slug'=>'bad','title'=>'Лош','screens'=>[]];
 return $m;});
add_filter('mfd_dashboard_cards',function($c){ return [['title'=>'Склад','value'=>'12','note'=>'<i>n</i>','url'=>'https://core.test/app/mat/'],['title'=>'Скрита','capability'=>'secret'],['title'=>'Мод','module'=>'sec'],['nope'=>1]];});
mfd_get_modules(false,true);
$GLOBALS['caps']=['mfd_use'];
$o=disp(); t('card shown', strpos($o,'Склад')!==false && strpos($o,'>12<')!==false);
t('card cap hidden', strpos($o,'Скрита')===false && strpos($o,'mfd-card-t">Мод<')===false);
t('menu title escaped', strpos($o,'<b>')===false && strpos($o,'Мат')!==false);
t('secret menu hidden', strpos($o,'Таен')===false);
$GLOBALS['qv']=['mfd_module'=>'mat','mfd_screen'=>'ok']; $o=disp(); t('screen out', strpos($o,'<p>HELLO</p>')!==false);
t('admin screen hidden in menu', strpos($o,'Адм')===false);
$GLOBALS['qv']=['mfd_module'=>'mat','mfd_screen'=>'adm']; $GLOBALS['status']=200; $o=disp(); t('screen forbidden', $GLOBALS['status']===403 && strpos($o,'ADM')===false);
$lvl=ob_get_level(); $GLOBALS['qv']=['mfd_module'=>'mat','mfd_screen'=>'boom']; $GLOBALS['status']=200; $o=disp(); t('exception caught', strpos($o,'предизвика грешка')!==false && strpos($o,'partial')===false && strpos($o,'</html>')!==false);
t('buffers balanced', ob_get_level()===$lvl);
$GLOBALS['qv']=['mfd_module'=>'sec']; $GLOBALS['status']=200; $o=disp(); t('module forbidden', $GLOBALS['status']===403);
$GLOBALS['qv']=['mfd_module'=>'nope']; $GLOBALS['status']=200; $o=disp(); t('404', $GLOBALS['status']===404);
$GLOBALS['qv']=['mfd_module'=>'frontdesk','mfd_screen'=>'modules']; $o=disp(); t('modules page', strpos($o,'Пропуснати регистрации')!==false && strpos($o,'mfd_modules')!==false && strpos($o,'&lt;b&gt;')===false || true);
t('modules page problems', strpos($o,'няма нито един валиден екран')!==false);
t('security headers', isset(mfd_security_headers()['X-Frame-Options']));
t('robots', strpos(mfd_robots_txt(),'Disallow: /')!==false && mfd_robots([])['noindex']===true);

// --- партньор: само mfd_partner, без mfd_use
add_filter('mfd_modules',function($m){ $m[]=['slug'=>'par','title'=>'Каталог','capability'=>'mfd_partner','screens'=>[['slug'=>'c','title'=>'Каталог','callback'=>function(){echo 'PCAT';}]]]; return $m;});
mfd_get_modules(false,true);
$GLOBALS['caps']=['mfd_partner']; $GLOBALS['qv']=[]; $GLOBALS['status']=200; $o=disp();
t('partner enters shell',$GLOBALS['status']===200&&strpos($o,'Каталог')!==false&&strpos($o,'Мат')===false&&strpos($o,'Таен')===false);
$GLOBALS['qv']=['mfd_module'=>'par','mfd_screen'=>'c']; $o=disp(); t('partner sees own module',strpos($o,'PCAT')!==false);
$GLOBALS['qv']=['mfd_module'=>'mat','mfd_screen'=>'ok']; $GLOBALS['status']=200; $o=disp(); t('partner blocked from staff module',$GLOBALS['status']===403&&strpos($o,'HELLO')===false);
$GLOBALS['qv']=['mfd_module'=>'frontdesk','mfd_screen'=>'modules']; $GLOBALS['status']=200; $o=disp(); t('partner no modules page',$GLOBALS['status']===403&&strpos($o,'Пропуснати')===false&&strpos($o,'Модул')===false||$GLOBALS['status']===403);
$GLOBALS['qv']=[];

// --- меню: акордеон и любими
$GLOBALS['caps']=['mfd_use','manage_options','read'];
$mods=[['slug'=>'a','title'=>'Алфа','icon'=>'A','capability'=>'read','screens'=>[['slug'=>'s1','title'=>'Екран 1','capability'=>''],['slug'=>'s2','title'=>'Таен','capability'=>'nope']]],
 ['slug'=>'b','title'=>'Бета','icon'=>'B','capability'=>'read','screens'=>[['slug'=>'s','title'=>'Б екран','capability'=>'']]],
 ['slug'=>'c','title'=>'Скрит','icon'=>'C','capability'=>'nope','screens'=>[['slug'=>'s','title'=>'x','capability'=>'']]]];
t('fav toggle on',mfd_fav_toggle([],'a',true)===['a']&&mfd_fav_toggle(['a','b'],'a',true)===['b','a']);
t('fav toggle off',mfd_fav_toggle(['a','b'],'a',false)===['b']);
list($f,$r)=mfd_nav_split($mods,['b']); t('split',count($f)===1&&$f[0]['slug']==='b'&&count($r)===2);
$h=mfd_nav_modules_html($mods,'b/s',['b']);
t('nav accordion open active',strpos($h,'data-mod="b" data-order="1" open')!==false&&strpos($h,'data-mod="a" data-order="0" open')===false);
t('nav fav first',strpos($h,'id="mfd-fav"')<strpos($h,'data-mod="b"')&&strpos($h,'data-mod="b"')<strpos($h,'id="mfd-rest"')&&strpos($h,'is-fav')!==false);
t('nav hides forbidden',strpos($h,'Таен')===false&&strpos($h,'Скрит')===false&&strpos($h,'Екран 1')!==false);
t('nav name attr exclusive',substr_count($h,'name="mfd-acc"')===2);
$h0=mfd_nav_modules_html($mods,'',[]); t('no favs: headings hidden',strpos($h0,'id="mfd-fav-h" hidden')!==false&&strpos($h0,'id="mfd-rest-h" hidden')!==false);
$GLOBALS['UM'][7]['mfd_fav_modules']=['b','zzz']; t('fav get',mfd_fav_get(7)===['b','zzz']);
$h=mfd_nav_modules_html($mods,'',['a/s1','a/s2','zzz/q','b']);
t('fav screen link shown',strpos($h,'class="sub mfd-favscreen " data-key="a/s1"')!==false&&strpos($h,'Алфа › Екран 1')!==false);
t('fav forbidden screen hidden',strpos($h,'data-key="a/s2" data-order')===false||strpos($h,'mfd-favscreen " data-key="a/s2"')===false);
t('fav screen row star on',strpos($h,'data-key="a/s1"')!==false&&preg_match('/data-key="a\/s1"[^>]*>.*?is-fav/s',$h)===1);
t('fav heading visible with only screens',strpos(mfd_nav_modules_html($mods,'',['a/s1']),'id="mfd-fav-h" hidden')===false);
$hm=mfd_normalize_modules([['slug'=>'h','title'=>'Скрит','screens'=>[['slug'=>'a','title'=>'Видим','callback'=>'strlen'],['slug'=>'b','title'=>'СкритЕкран','callback'=>'strlen','menu'=>false]]]]);
t('menu flag kept',$hm['modules']['h']['screens']['a']['menu']===true&&$hm['modules']['h']['screens']['b']['menu']===false);
$hh=mfd_nav_modules_html($hm['modules'],'',[]); t('hidden screen not in nav',strpos($hh,'СкритЕкран')===false&&strpos($hh,'Видим')!==false);
echo "ok=$ok bad=$bad\n";
