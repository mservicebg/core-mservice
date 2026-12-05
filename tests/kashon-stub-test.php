<?php
// Тест на адаптера КашонБГ (kashon.bg, страница на поръчка). Истински файл (по желание): KASHON_SAMPLE=/път/Кашон.pdf php tests/kashon-stub-test.php
define('ABSPATH','/x/');define('MB_IN_BYTES',1048576);
$d=__DIR__.'/../plugins/mservice-materials/inc/';
require $d.'import-maxpen.php'; require $d.'pdf-text.php'; require $d.'import-promostars.php'; require $d.'import-kashon.php';
function add_action(){}function apply_filters($n,$v){return $v;}
require $d.'import-hans.php'; require $d.'import.php';
$ok=0;$bad=0;function t($n,$c){global $ok,$bad;if($c)$ok++;else{$bad++;echo "FAIL: $n\n";}}
function fails($fn){try{$fn();return '';}catch(RuntimeException $e){return $e->getMessage();}}
function R($t,$s=16.0){return [$t,$s,0.0,0.0,0];}
function item($name,$sku,$bc,$attrs,$n,$u,$tot,$wrap=false){
  $o=[R($name,13.3),R('Sku:'),R(' '),R($sku),R('Баркод:'),R($bc)];
  foreach($attrs as $a=>$v){$o[]=R($a);$o[]=R($v);}
  $o[]=R("$n x");$o[]=R("$u €");$o[]=R('/');$o[]=R('1,00 лв.');$o[]=R('Тегло:');$o[]=R('1.000 Кг.');
  $o[]=R("$tot €");$o[]=R('/');$o[]=R('2,00 лв.');return $o;}
function head($sub='25,00',$ship='6,30',$gr='31,30'){return [R('Изпратена '),R('20.11.2026'),R('Междинна сума '),R("$sub €"),R('/'),R('1 лв.'),R('Доставка: Еконт '),R("$ship €"),R('Общо '),R("$gr €"),R('Свали фактура 2000037846'),R('Принтирай фактура')];}
function foot(){return [R('Детайли за Поръчка',10.7),R('https://kashon.bg/account/order-view/45820',10.7),R(' ',13.3),R(' Повтори поръчката',13.3),R('гр. София, ул. Тайна 1',16)];}
$runs=array_merge(head(),
  item('Кутия 120/90/160 мм (20 броя в стек)','Ибеко 20 броя/стек','BF-AAA',[],2,'6,14','12,28'),
  item('Кутия 230 / 230 / 50 мм','Бял цвят 10 броя','BF-BBB',['Количество:'=>'10 броя','Цвят:'=>'БЯЛА'],1,'12,72','12,72'),
  foot());
$r=MM_Kashon::parse_runs($runs);
t('two rows',count($r['rows'])===2);
t('order id from url',$r['order']==='45820');
t('date',$r['date']==='2026-11-20');
t('shipping read',$r['ship']==='6.30');
t('pieces = stacks x pack (name)',$r['rows'][0]['qty']===40&&$r['rows'][0]['pack']===20);
t('pieces = stacks x pack (Количество)',$r['rows'][1]['qty']===10&&$r['rows'][1]['code']==='BF-BBB');
t('unit price per piece gross',abs((float)$r['rows'][0]['price']-0.307)<1e-6);
t('colour + pack label',$r['rows'][1]['color']==='БЯЛА · 10 бр/стек');
t('sum equals subtotal',abs($r['sum']-25.00)<0.001);
t('vat split sums to total',abs((float)$r['rows'][0]['vat']+ (float)$r['rows'][0]['listed']*40 - 12.28)<0.05);
t('personal data not in rows',strpos(json_encode($r,JSON_UNESCAPED_UNICODE),'Тайна')===false);
t('wrong subtotal rejected',strpos(fails(function()use($runs){$x=$runs;$x[3]=R('99,00 €');MM_Kashon::parse_runs($x);}),'Междинна')!==false);
t('wrong grand rejected',strpos(fails(function(){MM_Kashon::parse_runs(array_merge(head('25,00','6,30','40,00'),item('Кутия','S','BF-A',[],2,'6,14','12,28'),item('Кутия 2','S','BF-B',[],1,'12,72','12,72'),foot()));}),'Общо')!==false);
t('bad line math rejected',fails(function(){MM_Kashon::parse_runs(array_merge(head('25,00','0','25,00'),item('Кутия','S','BF-A',[],3,'6,14','12,28'),foot()));})!=='');
t('no products rejected',fails(function(){MM_Kashon::parse_runs(head());})!=='');
t('same barcode merges',count(MM_Kashon::parse_runs(array_merge(head('24,56','0','24,56'),item('Кутия','S','BF-A',[],2,'6,14','12,28'),item('Кутия','S','BF-A',[],2,'6,14','12,28'),foot()))['rows'])===1);
t('pack size helper',MM_Kashon::pack_size('Кутия','Нещо 10 бр','')===10&&MM_Kashon::pack_size('Кутия (20 броя в стек)','','')===20&&MM_Kashon::pack_size('К','','')===1);
t('num helper',MM_Kashon::num('1.234,56')===1234.56&&MM_Kashon::num('56,16')===56.16);
t('registered with detect+parse',is_callable(mm_importers()['kashon']['detect'])&&is_callable(mm_importers()['kashon']['parse']));
$f=getenv('KASHON_SAMPLE');
if($f&&is_file($f)){$rr=mm_kashon_read($f);t('real: 6 rows, 56.16, ship 6.30',count($rr['rows'])===6&&abs($rr['sum']-56.16)<0.001&&$rr['ship']==='6.30');t('real: photos',!empty($rr['images_ok'])&&isset($rr['rows'][0]['embedded']));t('real: detect',mm_kashon_detect($f));t('real: auto-detect picks kashon',mm_detect_importer($f,mm_importers())==='kashon');}
echo "ok=$ok bad=$bad\n";
