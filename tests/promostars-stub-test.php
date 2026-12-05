<?php
// Тест на адаптера Promostars: разчитане на текста от поръчка, ДДС, снимки. Без истински PDF в репото (съдържа лични данни).
// Истински файл: PS_SAMPLE=/път/до/поръчка.pdf php tests/promostars-stub-test.php
define('ABSPATH','/x/'); define('MB_IN_BYTES',1048576);
function wp_parse_url($u,$c=-1){return parse_url($u,$c);}
$d=__DIR__.'/../plugins/mservice-materials/inc/';
require $d.'import-maxpen.php'; require $d.'pdf-text.php'; require $d.'import-promostars.php';
$ok=0;$bad=0;function t($n,$c){global $ok,$bad;if($c)$ok++;else{$bad++;echo "FAIL: $n\n";}}
function fails($fn){try{$fn();return '';}catch(RuntimeException $e){return $e->getMessage();}}

$T='Табло Поръчки Поръчка #65379 бе извършена на ноември 26, 2026 и в момента е Предадена на куриер. Данни на поръчката Продукт Общо Classic - 26 Black × 5 ONE България 8.80 € Детски тениски Промостарс модел Standard Kid 150 - 32 Royal Blue × 2 144 България 4.74 € Тениски Промостарс модел Heavy 170 - 26 Black × 2 M България 6.60 € Тениски Промостарс модел Heavy 170 - 26 Black × 2 L България 6.60 € Тениски Промостарс модел Heavy 170 - 26 Black × 2 6.60 € Междинна сума : 33.34 € ДДС 20%: 6.67 € Общо : 40.01 € Размер : Склад : Продукт Общо XL България Междинна сума : 33.34 € ДДС 20%: 6.67 € Общо : 40.01 €';
$r=MM_Promostars::parse($T);
t('order+date',$r['order']==='65379'&&$r['date']==='2026-11-26');
t('5 rows',count($r['rows'])===5);
t('model names',array_column($r['rows'],'model')===['Classic','Standard Kid 150','Heavy 170','Heavy 170','Heavy 170']);
t('size from next page for last row',$r['rows'][4]['color']==='26 Black / XL'&&$r['rows'][4]['code']==='HEAVY-170/26-BLACK/XL');
t('labels',$r['rows'][0]['color']==='26 Black / ONE'&&$r['rows'][1]['color']==='32 Royal Blue / 144');
t('gross = net*1.2',abs($r['rows'][0]['total']-10.56)<0.001&&abs($r['rows'][2]['total']-7.92)<0.001&&abs((float)$r['rows'][0]['price']-2.112)<0.0001);
t('sum equals grand 40.01',abs($r['sum']-40.01)<0.0001&&$r['grand']==='40.01');
t('codes unique',count(array_unique(array_column($r['rows'],'code')))===5);
t('vat field',abs((float)$r['rows'][0]['vat']-1.76)<0.001);

t('no order number',strpos(fails(function()use($T){MM_Promostars::parse(str_replace('Поръчка #65379','X',$T));}),'номер на поръчка')!==false);
t('vat != 20 rejected',strpos(fails(function()use($T){MM_Promostars::parse(str_replace('ДДС 20%','ДДС 9%',$T));}),'ставка')!==false);
t('sum mismatch rejected',strpos(fails(function()use($T){MM_Promostars::parse(str_replace('33.34','34.34',$T));}),'не съвпада')!==false);
t('missing totals rejected',strpos(fails(function()use($T){MM_Promostars::parse(str_replace('Междинна сума','Х',$T));}),'Липсват')!==false);
t('no table rejected',fails(function(){MM_Promostars::parse('Поръчка #1 Междинна сума : 1.00 € ДДС 20%: 0.20 € Общо : 1.20 €');})!=='');

// дубликат на ред се събира
$T2='Поръчка #7 бе извършена на март 5, 2027 Продукт Общо Тениски Промостарс модел Heavy 170 - 26 Black × 1 M България 3.30 € Тениски Промостарс модел Heavy 170 - 26 Black × 2 M България 6.60 € Междинна сума : 9.90 € ДДС 20%: 1.98 € Общо : 11.88 €';
$r2=MM_Promostars::parse($T2); t('duplicate merged',count($r2['rows'])===1&&$r2['rows'][0]['qty']===3&&abs($r2['rows'][0]['total']-11.88)<0.001&&$r2['date']==='2027-03-05');
// дълъг код се съкращава до 60 с отпечатък, различен за различни имена
$long=str_repeat('Z',70);$T3=str_replace('Heavy 170',$long,$T2);$r3=MM_Promostars::parse($T3);t('long code <=60',strlen($r3['rows'][0]['code'])<=60&&strpos($r3['rows'][0]['code'],'~')!==false);

// адреси на снимки
$urls=['https://promostars.bg/product/classic/?attribute_pa_color=26-black','https://promostars.bg/product/detski-x/?attribute_pa_color=32-royal-blue','https://promostars.bg/product/heavy/?attribute_pa_color=26-black'];
$ra=MM_Promostars::attach_urls($r['rows'],$urls);
t('urls attached by group',$ra[0]['product']===$urls[0]&&$ra[1]['product']===$urls[1]&&$ra[2]['product']===$urls[2]&&$ra[4]['product']===$urls[2]);
$rb=MM_Promostars::attach_urls($r['rows'],array_slice($urls,0,2)); t('count mismatch: no urls guessed',!isset($rb[0]['product']));
$wrong=$urls;$wrong[0]='https://promostars.bg/product/classic/?attribute_pa_color=27-red';$rc=MM_Promostars::attach_urls($r['rows'],$wrong); t('colour mismatch: not attached',!isset($rc[0]['product'])&&isset($rc[1]['product']));

// кандидати за снимка
$vars=htmlspecialchars(json_encode([['attributes'=>['attribute_pa_color'=>'27-red'],'image'=>['full_src'=>'https://promostars.bg/u/red.jpg']],['attributes'=>['attribute_pa_color'=>'26-black'],'image'=>['full_src'=>'https://promostars.bg/u/black-full.jpg','src'=>'https://promostars.bg/u/black.jpg']]]),ENT_QUOTES);
$html='<meta property="og:image" content="https://promostars.bg/u/og.jpg"><form data-product_variations="'.$vars.'"></form><img class="x wp-post-image y" src="https://promostars.bg/u/main.webp" data-large_image="https://promostars.bg/u/large.png">';
$c=MM_Promostars::image_candidates($html,'26-black');
t('variant image first',$c[0]==='https://promostars.bg/u/black-full.jpg'&&$c[1]==='https://promostars.bg/u/black.jpg'&&in_array('https://promostars.bg/u/og.jpg',$c,true));
t('other colour not used',!in_array('https://promostars.bg/u/red.jpg',$c,true));
$c2=MM_Promostars::image_candidates('<meta property="og:image" content="http://insecure/x.jpg"><meta property="og:image" content="javascript:alert(1)">','26-black'); t('only https images',$c2===[]);
t('model_of / split',MM_Promostars::model_of('Тениски Промостарс модел Heavy 170')==='Heavy 170'&&MM_Promostars::split_title('A - B - 26 Black')===['A - B','26 Black']);


// --- количка
$CT='Количка Цвят : Размер : Склад : Продукт Цен а Количест во Об що × Classic - 26 Black 26 Black ONE България 1.7 6 € 5 8.80 € × Детски тениски Промостарс модел Standard Kid 150 - 32 Royal Blue 32 Royal Blue 144 България 2.3 7 € 2 4.74 € × Тениски Промостарс модел Heavy 170 - 26 Black 26 Black M България 3.3 0 € 2 6.60 € × Тениски Промостарс модел Heavy 170 - 26 Black 26 Black L България 3.3 0 € 2 6.60 € × Тениски Промостарс модел Heavy 170 - 26 Black 26 Black XL България 3.3 0 € 2 6.60 € Съгласен съм с общите условия Количка 13 Начало Количка 12/5/26, 2:42 PM Cart | promostars.bg Обща сума на количката Общо 33.34 € ДДС 20% ( изчислено за България ) 6.67 € Общо 40.01 € Приключване на поръчката';
$im=['AAA','BBB','CCC','CCC','CCC'];
$c=MM_Promostars::parse_cart($CT,$im);
t('cart: 5 rows',count($c['rows'])===5&&$c['date']==='2026-12-05'&&$c['order']==='05.12.2026 14:42');
t('cart: same codes as the order import',array_column($c['rows'],'code')===array_column($r['rows'],'code')&&array_column($c['rows'],'color')===array_column($r['rows'],'color')&&array_column($c['rows'],'model')===array_column($r['rows'],'model'));
t('cart: gross prices and sum',abs($c['rows'][0]['total']-10.56)<0.001&&abs($c['sum']-40.01)<0.001&&$c['grand']==='40.01');
t('cart: images by row',$c['rows'][0]['embedded']==='AAA'&&$c['rows'][1]['embedded']==='BBB'&&$c['rows'][4]['embedded']==='CCC'&&$c['images_ok']===true);
$c2=MM_Promostars::parse_cart($CT,['AAA']);t('cart: image count mismatch flagged',$c2['images_ok']===false&&!isset($c2['rows'][0]['embedded']));
t('cart: bad sum rejected',strpos(fails(function()use($CT){MM_Promostars::parse_cart(str_replace('Общо 33.34','Общо 34.34',$CT));}),'не съвпада')!==false);
t('cart: bad price*qty rejected',strpos(fails(function()use($CT){MM_Promostars::parse_cart(str_replace('1.7 6 € 5','1.9 6 € 5',$CT));}),'Невалиден ред')!==false);
t('cart: vat 9 rejected',strpos(fails(function()use($CT){MM_Promostars::parse_cart(str_replace('ДДС 20%','ДДС 9%',$CT));}),'ставка')!==false);
t('cart: unreadable colour rejected',strpos(fails(function()use($CT){MM_Promostars::parse_cart(str_replace('Heavy 170 - 26 Black 26 Black M','Heavy 170 - 26 Black 27 Red M',$CT));}),'цветът')!==false);
t('cart: not a cart',fails(function(){MM_Promostars::parse_cart('Поръчка #1');})!=='');
// истински файл (по желание)
$f=getenv('PS_SAMPLE');
$g=getenv('PS_CART');if($g&&is_file($g)){$cc=mm_promostars_cart_read($g);t('real cart PDF: 5 rows, photos, 40.01',count($cc['rows'])===5&&abs($cc['sum']-40.01)<0.001&&strlen($cc['rows'][2]['embedded'])>1000&&$cc['rows'][2]['embedded']===$cc['rows'][4]['embedded']);}
if($f&&is_file($f)){$rr=mm_promostars_read($f);t('real PDF: 5 rows, 40.01',count($rr['rows'])===5&&abs($rr['sum']-40.01)<0.001);t('real PDF: urls',isset($rr['rows'][4]['product'])&&isset($rr['rows'][0]['product']));}
echo "ok=$ok bad=$bad\n";
