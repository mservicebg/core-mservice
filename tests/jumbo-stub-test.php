<?php
// Тест на адаптера Jumbo (e-jumbo.bg, кошница). Истински файл (по желание): JUMBO_SAMPLE=/път/Jumbo.pdf php tests/jumbo-stub-test.php
define('ABSPATH','/x/');define('MB_IN_BYTES',1048576);
function add_action(){}function apply_filters($n,$v){return $v;}
$d=__DIR__.'/../plugins/mservice-materials/inc/';
require $d.'import-maxpen.php'; require $d.'pdf-text.php'; require $d.'import-promostars.php'; require $d.'import-hans.php'; require $d.'import-jumbo.php'; require $d.'import.php';
$ok=0;$bad=0;function t($n,$c){global $ok,$bad;if($c)$ok++;else{$bad++;echo "FAIL: $n\n";}}
function fails($fn){try{$fn();return '';}catch(RuntimeException $e){return $e->getMessage();}}
function R($t,$s=13.0,$x=0.0){return [$t,$s,$x,0.0,0];}
function item($name1,$name2,$code,$moneys,$qty,$total,$points=true){
  $o=[R('',13.0,45),R($name1,13.0,195)];if($name2!=='')$o[]=R($name2,13.0,195);
  $o[]=R("[Код. $code]",12.0,195);$o[]=R('ЕДИНИЧНА ЦЕНА:',11.0,195);foreach($moneys as $m)$o[]=R("$m €",12.0,296);
  if($points){$o[]=R('+',12.0,200);$o[]=R('40 ',12.0,206);$o[]=R('Точки',12.0,223);}
  $o[]=R((string)$qty,13.0,582);$o[]=R("$total €",15.0,714);return $o;}
function head(){return [R('12/7/26, 6:11 PM',10.7,32),R('1',14.0,365),R('КОШНИЦА',14.0,382),R('МОИТЕ ПРОДУКТИ',17.0,45),R('12 ',11.0,701),R('Продукти',11.0,717),R('Имате безплатна доставка',13.0,329),R('КОШНИЦА',35.0,20)];}
function summary($v='47,88',$ship='0,00',$tot='47,88'){return [R('СТОЙНОСТ НА ПРОДУКТА:',12.0,40),R("$v €",12.0,300),R('ТРАНСПОРТ:',12.0,40),R("$ship €",12.0,300),R('ОБЩО:',12.0,40),R("$tot €",18.0,261)];}
$one=array_merge(head(),item('Бамбукова кутия с 6 отделения и стъклен капак','за чай – 30×18×9см','1257367',['3,99'],12,'47,88'),[R('РЕЗЮМЕ НА ПОРЪЧКАТА',17.0,30),R('СТОЙНОСТ НА ПРОДУКТА:',12.0,40),R('ТРАНСПОРТ:',12.0,40),R('ОБЩО:',12.0,40),R('4',18.0,261)]);
$r=MM_Jumbo::parse_runs($one);
t('one row',count($r['rows'])===1);
$x=$r['rows'][0];
t('name from 2 lines above the code; header text not included',$x['model']==='Бамбукова кутия с 6 отделения и стъклен капак за чай – 30×18×9см'&&strpos($x['model'],'Имате')===false);
t('supplier code',$x['code']==='1257367');
t('qty 12 (not the 40 points)',$x['qty']===12);
t('price with VAT is final: 47.88 / 12 = 3.99, no x1.2',$x['total']==47.88&&$x['price']==='3.990000');
t('VAT part and net per unit',$x['vat']==='7.98'&&$x['listed']==='3.3250');
t('date from browser header (M/D/YY)',$r['date']==='2026-12-07'&&strpos($r['order'],'2026-12-07')!==false);
t('cut-off summary ("4") ignored; grand = sum of lines',$r['grand']==='47.88'&&$r['sum']==47.88&&!isset($r['ship']));
// няколко реда, без точки, стара цена
$many=array_merge(head(),item('Кутия А','','111',['4,99','3,99'],2,'7,98',false),item('Кутия Б','втори ред','222',['1,50'],3,'4,50'),summary('12,48','2,00','14,48'));
$m=MM_Jumbo::parse_runs($many);
t('two rows',count($m['rows'])===2);
t('no points: qty read directly',$m['rows'][0]['qty']===2&&$m['rows'][1]['qty']===3);
t('old+new price: the one matching the total is used',$m['rows'][0]['price']==='3.990000');
t('visible summary checked, shipping read',$m['ship']==='2.00'&&$m['grand']==='12.48'&&abs($m['sum']-12.48)<0.001);
t('wrong "Стойност на продукта" rejected',strpos(fails(function(){MM_Jumbo::parse_runs(array_merge(head(),item('Кутия А','','111',['3,99'],2,'7,98'),summary('99,00','0,00','99,00')));}),'Стойност')!==false);
t('wrong "Общо" rejected',strpos(fails(function(){MM_Jumbo::parse_runs(array_merge(head(),item('Кутия А','','111',['3,99'],2,'7,98'),summary('7,98','0,00','50,00')));}),'Общо')!==false);
t('bad line math rejected',fails(function(){MM_Jumbo::parse_runs(array_merge(head(),item('Кутия А','','111',['3,99'],3,'7,98')));})!=='');
t('missing total rejected',fails(function(){MM_Jumbo::parse_runs(array_merge(head(),[R('Кутия',13.0,195),R('[Код. 5]',12.0,195),R('ЕДИНИЧНА ЦЕНА:',11.0,195),R('3,99 €',12.0,296),R('2',13.0,582)]));})!=='');
t('no products rejected',fails(function(){MM_Jumbo::parse_runs(head());})!=='');
t('same code merges',count(MM_Jumbo::parse_runs(array_merge(head(),item('Кутия','','7',['2,00'],1,'2,00'),item('Кутия','','7',['2,00'],2,'4,00')))['rows'])===1);
t('photos assigned by row order when counts match',isset(MM_Jumbo::parse_runs($many,['AAA','BBB'])['rows'][1]['embedded'])&&MM_Jumbo::parse_runs($many,['AAA','BBB'])['rows'][1]['embedded']==='BBB'&&!isset(MM_Jumbo::parse_runs($many,['AAA'])['rows'][0]['embedded']));
t('money helper',MM_Jumbo::money('1 234,56 €')===1234.56&&MM_Jumbo::money('47.88 €')===47.88&&MM_Jumbo::money('4')===null&&MM_Jumbo::money('Общо')===null);
t('registered: cart importer with detect+parse, catalog only',is_callable(mm_importers()['jumbo_cart']['detect'])&&is_callable(mm_importers()['jumbo_cart']['parse'])&&!empty(mm_importers()['jumbo_cart']['catalog_only']));
$f=getenv('JUMBO_SAMPLE');
if($f&&is_file($f)){$rr=mm_jumbo_cart_read($f);t('real: 1 row, 12 pcs, 47.88',count($rr['rows'])===1&&$rr['rows'][0]['qty']===12&&abs($rr['sum']-47.88)<0.001&&$rr['rows'][0]['code']==='1257367');t('real: product photo',!empty($rr['images_ok'])&&isset($rr['rows'][0]['embedded']));t('real: detect + auto',mm_jumbo_detect($f)&&mm_detect_importer($f,mm_importers())==='jumbo_cart');}
echo "ok=$ok bad=$bad\n";
