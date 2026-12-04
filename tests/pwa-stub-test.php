<?php
define('ABSPATH','/x/');
function wp_parse_url($u,$c=-1){return parse_url($u,$c);} function trailingslashit($s){return rtrim($s,'/').'/';}
function wp_json_encode($d,$f=0){return json_encode($d,$f);} function add_action(){}
require '/home/claude/core-mservice/themes/mservice-frontdesk/inc/pwa.php';
$ok=0;$bad=0;function t($n,$c){global $ok,$bad;if($c)$ok++;else{$bad++;echo "FAIL: $n\n";}}
t('route manifest',mfd_pwa_route('/mfd-manifest.json?x=1','/')==='manifest');
t('route sw',mfd_pwa_route('/mfd-sw.js','/')==='sw');
t('route other',mfd_pwa_route('/app/materials/','/')==='' && mfd_pwa_route('/mfd-sw.js.php','/')==='');
t('route subdir',mfd_pwa_route('/core/mfd-sw.js','/core/')==='sw' && mfd_pwa_route('/mfd-sw.js','/core/')==='');
$m=mfd_pwa_manifest('http://localhost:8765','http://localhost:8765/wp-content/themes/mservice-frontdesk');
t('manifest fields',$m['display']==='standalone'&&$m['start_url']==='http://localhost:8765/'&&count($m['icons'])===3&&$m['scope']===$m['start_url']);
$js=mfd_pwa_sw_js(); t('sw has fetch',strpos($js,"addEventListener('fetch'")!==false&&strpos($js,'</script')===false);
echo "ok=$ok bad=$bad\n";
