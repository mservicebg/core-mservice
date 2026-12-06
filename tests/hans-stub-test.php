<?php
// Тест на адаптера Hans (количка от hansbg.com): последователност име -> брой -> цена -> сума -> атрибути (във форми).
// Истински файл (по желание): HANS_SAMPLE=/път/до/Hans.pdf php tests/hans-stub-test.php
define('ABSPATH','/x/'); define('MB_IN_BYTES',1048576);
$d=__DIR__.'/../plugins/mservice-materials/inc/';
function add_action(){} function apply_filters($h,$v){return $v;}
require $d.'import-maxpen.php'; require $d.'pdf-text.php'; require $d.'import-promostars.php'; require $d.'import-hans.php'; require $d.'import.php';
$ok=0;$bad=0;function t($n,$c){global $ok,$bad;if($c)$ok++;else{$bad++;echo "FAIL: $n\n";}}
function fails($fn){try{$fn();return '';}catch(RuntimeException $e){return $e->getMessage();}}
// блок: [текст, размер, x, y, форма]
function R($t,$s=15.0,$x=98.0,$f=0){return [$t,$s,$x,0.0,$f];}
function head($net='€54.04'){return [R('12/5/26, 6:32 PM',10.7,32),R('Сума',16,532.9),R('нето:',16,532.9),R($net,16,617.8),R('Общо:',16,532.9),R($net,16,617.8),R('Начало',10,20),R('Виж Количка',10,78)];}
function row($name,$q,$u,$t){$o=[];foreach((array)$name as $l)$o[]=R($l);$o[]=R((string)$q,14,293.6);$o[]=R($u,13,377);$o[]=R($t,15,439);$o[]=R(' ',13.3,256);return $o;}
function attr($lines,$f){$o=[];foreach((array)$lines as $l)$o[]=R($l,12,98,$f);return $o;}
$foot=[R('Виж Количка',30,261.9),R('ХАНС ЕООД',10.7,425),R('https://hansbg.com/cart.html',10.7,32),R('1',10.7,746),R('/',10.7,752),R('2',10.7,755)];

$runs=array_merge(head(),row(['Несесер с','пайети'],1,'€4.60','€4.60'),attr(['Цветове пайети','- ЛИЛАВО'],31),
 row(['Чаша с','мраморна','текстура'],3,'€5.52','€16.56'),attr('Цвят - СИВ',36),attr(['Кашон/Пакет -','НА БРОЙ'],37),
 row(['Чаша бяла -','клас A - Best','Sublimation'],10,'€1.80','€18.00'),attr(['Кашон/Пакет -','НА БРОЙ'],42),
 row(['Кутия за чаша','- бяла BH88','(при покупка','на чаша)'],10,'€0.18','€1.80'),
 row(['Стъклена','чаша с цветна','дръжка в','кафяво - мат'],2,'€3.30','€6.60'),attr(['Кашон/Пакет -','НА БРОЙ'],51),
 row(['Тиксо','термоустойчиво','- 33 м - КАФЯВО'],3,'€2.16','€6.48'),attr(['РАЗМЕР ТИКСО - 5','мм.'],56),$foot);
$r=MM_Hans::parse_runs($runs);
t('6 rows',count($r['rows'])===6);
t('date and order from the header',$r['date']==='2026-12-05'&&$r['order']==='05.12.2026 18:32');
t('names joined over wrapped lines',$r['rows'][2]['model']==='Чаша бяла - клас A - Best Sublimation'&&$r['rows'][3]['model']==='Кутия за чаша - бяла BH88 (при покупка на чаша)');
t('attribute with color',$r['rows'][0]['color']==='ЛИЛАВО'&&$r['rows'][1]['color']==='СИВ'&&$r['rows'][5]['color']==='5 мм.');
t('default pack "НА БРОЙ" is not part of label/code',$r['rows'][2]['color']===''&&strpos($r['rows'][2]['code'],'БРОЙ')===false);
t('codes are uppercase, unique, <=60',(function($rows){$c=array_column($rows,'code');return count(array_unique($c))===count($c)&&max(array_map('mb_strlen',$c))<=60&&$c[0]==='НЕСЕСЕР-С-ПАЙЕТИ/ЛИЛАВО';})($r['rows']));
t('prices include VAT: line total = shown total, no x1.2',$r['rows'][0]['total']==4.6&&$r['rows'][1]['total']==16.56&&$r['rows'][3]['price']==='0.180000'&&$r['rows'][0]['listed']==='3.8300'&&$r['rows'][0]['vat']==='0.77');
t('sum and grand = cart total (no x1.2)',abs($r['sum']-54.04)<0.011&&$r['grand']==='54.04');
t('no images given -> none embedded',!isset($r['rows'][0]['embedded'])&&$r['images_ok']===false);
$im=['A','B','C','D','E','F'];$r2=MM_Hans::parse_runs($runs,$im);t('images by row order when counts match',$r2['rows'][3]['embedded']==='D'&&$r2['images_ok']===true);
$r3=MM_Hans::parse_runs($runs,['A','B']);t('image count mismatch -> no photos, not an error',!isset($r3['rows'][0]['embedded']));
// проверки
t('wrong net total rejected',strpos(fails(function()use($runs){$x=$runs;$x[3]=R('€50.00',16,617.8);$x[5]=R('€50.00',16,617.8);MM_Hans::parse_runs($x);}),'не съвпада')!==false);
t('price x qty mismatch rejected',strpos(fails(function(){MM_Hans::parse_runs(array_merge(head('€5.00'),row('Х',2,'€2.00','€5.00'),[R('Виж Количка',30)]));}),'цена × брой')!==false);
t('no rows -> clear error',strpos(fails(function(){MM_Hans::parse_runs(array_merge(head(),[R('Виж Количка',30)]));}),'Не са намерени редове')!==false);
t('missing net total -> error',strpos(fails(function(){MM_Hans::parse_runs(array_merge([R('Начало',10),R('Виж Количка',10)],row('Х',1,'€1.00','€1.00'),[R('Виж Количка',30)]));}),'Сума нето')!==false);
t('incomplete last item -> error',strpos(fails(function(){MM_Hans::parse_runs(array_merge(head('€1.00'),row('Х',1,'€1.00','€1.00'),[R('Недовършен')],[R('Виж Количка',30)]));}),'непълен')!==false);
t('attribute before any item -> error',strpos(fails(function(){MM_Hans::parse_runs(array_merge([R('Начало',10),R('Виж Количка',10)],attr('Цвят - СИВ',9)));}),'Атрибут без артикул')!==false);
// един и същ артикул два пъти се събира
$dup=array_merge(head('€4.00'),row('Чаша',1,'€2.00','€2.00'),attr('Цвят - СИВ',1),row('Чаша',1,'€2.00','€2.00'),attr('Цвят - СИВ',2),[R('Виж Количка',30)]);
$rd=MM_Hans::parse_runs($dup);t('same item+attrs twice are merged',count($rd['rows'])===1&&$rd['rows'][0]['qty']===2&&abs($rd['rows'][0]['total']-4.0)<0.001);
// дълго име -> кратък код с отпечатък
$long=str_repeat('Много дълго име ',8);$rl=MM_Hans::parse_runs(array_merge(head('€1.00'),row([$long],1,'€1.00','€1.00'),[R('Виж Количка',30)]));
t('long name -> code <=60 with hash',mb_strlen($rl['rows'][0]['code'])<=60&&strpos($rl['rows'][0]['code'],'~')!==false);
// многостранично: колонтитулите (малък шрифт) се игнорират, редове на втората страница продължават
$p2=array_merge(head('€3.00'),row('Първи',1,'€1.00','€1.00'),[R('12/5/26, 6:32 PM',10.7),R('ХАНС ЕООД',10.7),R('1',10.7)],[R('Начало',10),R('Виж Количка',10)],row('Втори',2,'€1.00','€2.00'),[R('Виж Количка',30)]);
// при истинска втора страница пътечката пак е с дребен шрифт; повторното „Виж Количка“ малко не бива да нулира реда
$rp=MM_Hans::parse_runs($p2);t('footer text ignored, second page rows continue',count($rp['rows'])===2&&$rp['rows'][1]['model']==='Втори');
// истински файл
$f=getenv('HANS_SAMPLE');
if($f&&is_file($f)){$rr=mm_hans_cart_read($f);
 t('real Hans PDF: 6 rows with 6 photos',count($rr['rows'])===6&&$rr['images_ok']&&count(array_filter(array_column($rr['rows'],'embedded')))===6);
 t('real Hans PDF: sum 54.04 (VAT incl.), attributes',abs($rr['sum']-54.04)<0.011&&$rr['rows'][5]['color']==='5 мм.'&&$rr['rows'][1]['color']==='СИВ'&&$rr['rows'][0]['qty']===1);
 t('real Hans PDF detected',mm_hans_detect($f));
 t('real Hans PDF is not detected as Promostars',!mm_promostars_detect_cart($f)&&!mm_promostars_detect_order($f));}

// автоматично разпознаване (регистър)
$junk=tempnam(sys_get_temp_dir(),'j');file_put_contents($junk,'x');
$reg=mm_importers();
t('registry has hans_cart (catalog only, supplier Hans)',isset($reg['hans_cart'])&&$reg['hans_cart']['catalog_only']===true&&$reg['hans_cart']['supplier']==='Hans'&&$reg['hans_cart']['code']==='HN');
t('maxpen is the fallback, others have detect',!empty($reg['maxpen']['fallback'])&&is_callable($reg['hans_cart']['detect'])&&is_callable($reg['promostars']['detect'])&&is_callable($reg['promostars_cart']['detect']));
t('unreadable file falls back to maxpen',mm_detect_importer($junk,$reg)==='maxpen');
t('no fallback and no match -> empty',mm_detect_importer($junk,['x'=>['detect'=>'mm_hans_detect']])==='');
if($f&&is_file($f))t('auto-detect picks hans_cart for the real file',mm_detect_importer($f,$reg)==='hans_cart');
$a=getenv('PS_SAMPLE');$b=getenv('PS_CART');
if($a&&is_file($a))t('auto-detect: Promostars order',mm_detect_importer($a,$reg)==='promostars');
if($b&&is_file($b))t('auto-detect: Promostars cart',mm_detect_importer($b,$reg)==='promostars_cart');
echo "ok=$ok bad=$bad\n";
