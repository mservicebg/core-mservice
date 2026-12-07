<?php
/**
 * Макс Пен: четене на PDF поръчка (преизползва парсера от работещия импортер v2.2.5).
 * Само разчита файла: нищо не записва. Връща редове с модел, код, цвят, количество, цена с ДДС.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/* Limited reader for browser-printed Maxpen PDFs with direct objects and ToUnicode maps. */
final class MM_Maxpen_Native {
 static function stream($obj) {
  if (!preg_match('/\A(.*?)\bstream\r?\n/s',$obj,$m)) throw new RuntimeException('Неподдържан PDF поток.');
  if (!preg_match('/\/Length\s+(\d+)\b(?!\s+\d+\s+R)/',$m[1],$n)) throw new RuntimeException('Неподдържан размер на поток.');
  $len=(int)$n[1]; if($len>5242880)throw new RuntimeException('PDF потокът е прекалено голям.');
  $s=substr($obj,strlen($m[0]),$len);
  if (preg_match('/\/Filter\s*\/FlateDecode\b/',$m[1])) {$s=@gzuncompress($s,4194304);if($s===false)throw new RuntimeException('Неуспешна декомпресия.');}
  elseif(preg_match('/\/Filter\b/',$m[1]))throw new RuntimeException('Неподдържана PDF компресия.');
  return $s;
 }
 static function unicode($hex){return iconv('UTF-16BE','UTF-8',hex2bin($hex));}
 static function cmap($s){$map=[];preg_match_all('/beginbfchar(.*?)endbfchar/s',$s,$blocks);foreach($blocks[1] as $b){preg_match_all('/<([0-9A-Fa-f]{4})>\s*<([0-9A-Fa-f]{4,8})>/',$b,$a,PREG_SET_ORDER);foreach($a as $r)$map[hexdec($r[1])]=self::unicode($r[2]);}preg_match_all('/beginbfrange(.*?)endbfrange/s',$s,$blocks);foreach($blocks[1] as $b){preg_match_all('/<([0-9A-Fa-f]{4})>\s*<([0-9A-Fa-f]{4})>\s*<([0-9A-Fa-f]{4})>/',$b,$a,PREG_SET_ORDER);foreach($a as $r){$start=hexdec($r[1]);$end=hexdec($r[2]);if($end-$start>4096)throw new RuntimeException('Неподдържана карта на шрифт.');for($i=$start;$i<=$end;$i++)$map[$i]=self::unicode(sprintf('%04X',hexdec($r[3])+$i-$start));}}return $map;}
 static function extract($file){
  if(!function_exists('gzuncompress')||!function_exists('iconv'))throw new RuntimeException('Необходими са PHP zlib и iconv.');
  $pdf=file_get_contents($file,false,null,0,5242881);if(!$pdf||strlen($pdf)>5242880||strpos($pdf,'%PDF-')!==0)throw new RuntimeException('Невалиден PDF.');
  if(preg_match('/\/Encrypt\s+\d+\s+\d+\s+R/',$pdf))throw new RuntimeException('Криптиран PDF.');
  preg_match_all('/(?:^|\r?\n)(\d+) 0 obj\s*\r?\n(.*?)\r?\nendobj\b/s',$pdf,$a,PREG_SET_ORDER);$objs=[];foreach($a as $r)$objs[(int)$r[1]]=$r[2];$tokens=[];$pages=0;
  foreach($objs as $o){if(!preg_match('/\/Type\s*\/Page\b/',$o)||!preg_match('/\/Contents\s+(\d+) 0 R/',$o,$c)||!preg_match('/\/Font\s*<<(.*?)>>/s',$o,$f))continue;if(++$pages>100)throw new RuntimeException('Твърде много страници.');$maps=[];preg_match_all('/\/(F\d+)\s+(\d+) 0 R/',$f[1],$fs,PREG_SET_ORDER);foreach($fs as $r){if(preg_match('/\/ToUnicode\s+(\d+) 0 R/',$objs[(int)$r[2]]??'',$u))$maps[$r[1]]=self::cmap(self::stream($objs[(int)$u[1]]??''));}
   $s=self::stream($objs[(int)$c[1]]??'');preg_match_all('/\bBT\s+(.*?)\bET\b/s',$s,$bs);foreach($bs[1] as $b){if(!preg_match('/\/(F\d+)\s+[\d.]+\s+Tf/',$b,$font)||!isset($maps[$font[1]]))continue;preg_match_all('/<([0-9A-Fa-f]+)>\s*Tj\b/',$b,$hs);$t='';foreach($hs[1] as $h){foreach(str_split($h,4) as $ch)$t.=$maps[$font[1]][hexdec($ch)]??'�';}if(trim($t)!=='')$tokens[]=trim($t);}
  }
  $all=implode("\n",$tokens);
  if(preg_match('/Код\s*:/iu',$all)){
   // Prefer an actual printed order number; headers/footers can be disabled.
   $ids=[];if(preg_match_all('/ПОРЪЧКА\s*#\s*(\d+)/iu',$all,$found))$ids=$found[1];
   if(!$ids){preg_match_all('~(?:orders\.(?:details|print_invoice|reorder))[^\s()<>]{0,300}?order_id=(\d+)~',$pdf,$found);$ids=$found[1];}
   $ids=array_values(array_unique($ids));
   if(count($ids)!==1)throw new RuntimeException('Липсва или е нееднозначен номерът на поръчката.');
   return 'ПОРЪЧКА #'.$ids[0]."\n".$all;
  }

if(!preg_match('/ПОРЪЧКА\s*#\s*(\d+)/u',$all,$order))throw new RuntimeException('Не е разпозната поръчка.');
  $out='ПОРЪЧКА #'.$order[1]."\n";$count=0;
  for($i=0;$i+6<count($tokens);$i++){if(!preg_match('/^[A-Z0-9][A-Z0-9._\/-]*$/D',$tokens[$i])||!preg_match('/^\d{5,}$/D',$tokens[$i+1])||!preg_match('/^\d+$/D',$tokens[$i+2]))continue;$ok=true;for($j=3;$j<=6;$j++)if(!preg_match('/^€[\d.,]+$/uD',$tokens[$i+$j]))$ok=false;if(!$ok)continue;$out.=$tokens[$i]."\n".implode(' ',array_slice($tokens,$i+2,5))."\n".$tokens[$i+1]."\n";$i+=6;$count++;}
  if(!$count||!preg_match('/Междинна\s+сума\s+(€[\d.,]+)/u',$all,$sub))throw new RuntimeException('Не е разпозната таблицата или междинната сума.');$out.='Междинна '.$sub[1]."\n";if(preg_match('/Общо\s+(€[\d.,]+)/u',$all,$g))$out.='Общо '.$g[1]."\n";return $out;
 }
}

final class MM_Maxpen_PDF {
 static function normalize($text){
  $text=str_replace(["\r\n","\r","\x0c","\xC2\xA0","\xE2\x80\xAF"],["\n","\n","\n"," "," "],$text);
  $text=preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}\x{FEFF}]/u','',$text);
  $text=preg_replace('~^\h*(?:\d{1,4}[./-]\d{1,2}[./-]\d{1,4}\s*,?\h*\d{1,2}:\d{2}(?:\h*[AP]M)?\h*)?(?:Поръчки\h*::\h*Информация за поръчка)?\h*$~miu','',$text);
  $text=preg_replace('~^\h*https?://(?:www\.)?max-pen\.com/[^\s]+(?:\h+\d+\h*/\h*\d+)?\h*$~miu','',$text);
  $text=preg_replace('~^\h*\d+\s*/\s*\d+\h*$~mu','',$text);
  // Долен колонтитул на сайта („© 2004-2026 …“, „© pkarolev“): при последната позиция на страница PDF-ът понякога
  // го вмъква преди последната сума на реда, което къса четирите цени. Редове, започващи с ©, не са данни.
  $text=preg_replace('~^\h*©[^\r\n]*$~mu','',$text);
  $text=preg_replace('/€\s+([0-9.,]+)/u','€$1',$text);
  return $text;
 }
 static function parse($text) {
  $text=self::normalize($text);
  if(preg_match('/Код\s*:/iu',$text)){
   if(!preg_match('/ПОРЪЧКА\s*#\s*(\d+)/iu',$text,$order))throw new RuntimeException('Липсва номер на поръчката.');
   // Match the model/code separately, then read the values in each bounded block.
   // A missing colour is left blank, never inferred. No partial import on mismatch.
   preg_match_all('~(?<![A-Z0-9._/-])([A-Z0-9][A-Z0-9._/-]*)\s+Код\s*:\s*(\d+)\b~iu',$text,$heads,PREG_SET_ORDER|PREG_OFFSET_CAPTURE);
   preg_match_all('/Код\s*:\s*\d+/iu',$text,$codes);
   $n=count($heads);$expected=count($codes[0]);
   if(!$n||$n!==$expected||$n>1000)throw new RuntimeException('Непълен подробен PDF: разпознати '.$n.' от '.$expected.' модел/код позиции.');
   if(!preg_match('/Междинна\s+сума\s*:?\s*€\s*([0-9]+[.,][0-9]+)/iu',$text,$sub))throw new RuntimeException('Липсва междинната сума в подробния PDF.');
   $rows=[];$seen=[];
   $money='([0-9]+(?:[.,][0-9]+)?)(?![0-9.,])';
   $field='(?:\s*(?:Единична цена|Цена|Количество|Бр\.?|Отстъпка|ДДС|Общо)\s*:?\s*)?';
   $e='€\s*'.$money;
   $p='~^\s*(?:Цвят\s*:\s*([^€\r\n]*?)(?=\s*(?:€|Единична цена|Цена|Количество|Бр\.?)))?\s*'.$field.$e.'\s*'.$field.'(\d+)(?![0-9.,])\s*'.$field.$e.'\s*'.$field.$e.'\s*'.$field.$e.'(?![0-9.,])~iu';
   // Also support a quantity-first layout if it still has exactly the same four monetary fields.
   $p2='~^\s*(?:Цвят\s*:\s*([^€\r\n]*?)(?=\s*(?:Количество|Бр\.?|\d+\s+€)))?\s*'.$field.'(\d+)(?![0-9.,])\s*'.$field.$e.'\s*'.$field.$e.'\s*'.$field.$e.'\s*'.$field.$e.'(?![0-9.,])~iu';
   foreach($heads as $i=>$h){
    $start=$h[0][1]+strlen($h[0][0]);$end=$heads[$i+1][0][1]??strlen($text);$block=substr($text,$start,$end-$start);
    // Join wrapped colour/label lines inside a single position; never join across model boundaries.
    // Допълнителни атрибути между кода и цвета (напр. „Марка: MaxPen International“) не са цени и се пропускат.
    $block=preg_replace('/^[ \t]*(?!Цвят\b|Код\b)[^\W\d_][\w ]{1,24}[ \t]*:[ \t]*[^€\r\n]*$/mu','',$block);
    $block=trim(preg_replace('/\s+/u',' ',$block));
    if(preg_match($p,$block,$a)){[$all,$color,$listed,$q,$discount,$vat,$total]=$a;}
    elseif(preg_match($p2,$block,$a)){[$all,$color,$q,$listed,$discount,$vat,$total]=$a;}
    else throw new RuntimeException('Непълна позиция '.$h[2][0].' ('.($i+1).'/'.$n.'): липсват количество или четирите ценови полета. Прочетено: «'.mb_substr($block,0,150).'»');
    $q=(int)$q;$code=$h[2][0];$total=(float)str_replace(',','.',$total);
    if($q<1||$total<=0||isset($seen[$code]))throw new RuntimeException('Невалидна или повторена позиция '.$code.'.');
    // Gross line total is authoritative: displayed unit prices and discounts
    // can differ from the supplier calculation. Only validate basic consistency.
    $net=((float)str_replace(',','.',$listed)-(float)str_replace(',','.',$discount))*$q;
    $tax=(float)str_replace(',','.',$vat);
    if($net<0||$tax>$total)throw new RuntimeException('Несъответствие в цените на позиция '.$code.'.');
    $seen[$code]=1;$rows[]=['model'=>$h[1][0],'code'=>$code,'color'=>trim($color),'qty'=>$q,'listed'=>$listed,'discount'=>$discount,'vat'=>$vat,'total'=>$total,'price'=>number_format($total/$q,6,'.','')];
   }
   $sum=array_sum(array_column($rows,'total'));if(abs($sum-(float)str_replace(',','.',$sub[1]))>0.01)throw new RuntimeException('Сумата на редовете не съвпада с междинната сума.');
   preg_match('/Общо\s*:\s*€\s*([\d.,]+)/iu',$text,$g);return ['order'=>$order[1],'rows'=>$rows,'sum'=>$sum,'grand'=>$g[1]??''];
  }

  if(!preg_match('/ПОРЪЧКА\s*#\s*(\d+)/u',$text,$order)) throw new RuntimeException('Не е разпозната поръчка Maxpen.');
  $pattern='/^\h*([A-Z0-9][A-Z0-9._\/-]*)\h*\R\h*(\d+)\h+€\h*([\d.,]+)\h+€\h*([\d.,]+)\h+€\h*([\d.,]+)\h+€\h*([\d.,]+)\h*\R\h*(\d+)\h*$/m';
  preg_match_all($pattern,$text,$matches,PREG_SET_ORDER); $rows=[];$seen=[];
  foreach($matches as $a){$q=(int)$a[2];$total=(float)str_replace(',','.',$a[6]);if($q<1||$total<=0||isset($seen[$a[7]]))throw new RuntimeException('Невалидна или повторена позиция.');$seen[$a[7]]=1;$rows[]=['model'=>$a[1],'code'=>$a[7],'qty'=>$q,'listed'=>$a[3],'discount'=>$a[4],'vat'=>$a[5],'total'=>$total,'price'=>number_format($total/$q,6,'.','')];}
  if(!$rows||count($rows)>1000||!preg_match('/Междинна\h+€\h*([\d.,]+)/u',$text,$subtotal))throw new RuntimeException('Не са разпознати всички необходими данни.');
  $sum=array_sum(array_column($rows,'total'));if(abs($sum-(float)str_replace(',','.',$subtotal[1]))>0.01)throw new RuntimeException('Сумата на редовете не съвпада с междинната сума.');
  preg_match('/^\h*Общо\h+€\h*([\d.,]+)/mu',$text,$grand);
  return ['order'=>$order[1],'rows'=>$rows,'sum'=>$sum,'grand'=>$grand[1]??''];
 }
 static function extract($file){
  $reasons=[];
  try { $text=MM_Maxpen_Native::extract($file); self::parse($text); return $text; } catch(Throwable $native) { $reasons[]=$native->getMessage(); }
  if(function_exists('proc_open')) { foreach(['pdftotext','/usr/bin/pdftotext','/usr/local/bin/pdftotext'] as $bin){foreach(['-layout','-raw',''] as $mode){try{$args=[$bin];if($mode!=='')$args[]=$mode;array_push($args,'-enc','UTF-8',$file,'-');$p=@proc_open($args,[0=>['pipe','r'],1=>['pipe','w'],2=>['file','/dev/null','a']],$pipes);if(!is_resource($p))continue;fclose($pipes[0]);$txt=stream_get_contents($pipes[1],2000000);fclose($pipes[1]);$rc=proc_close($p);if($rc!==0)break;if($txt){self::parse($txt);return $txt;}}catch(Throwable $e){$reasons[]=$e->getMessage();}}} }
  throw new RuntimeException('PDF не е разпознат: '.implode(' / ',array_slice(array_unique($reasons),0,3)).' Запази всички страници чрез Ctrl+P → Save as PDF (EUR). При повторна грешка изпрати точно този PDF за проверка. Нищо не е импортирано.');
 }
 static function links($file,$rows){
  $pdf=file_get_contents($file);preg_match_all('~ /URI\s*\((https://max-pen\.com/[^()\s]+)\)~x',$pdf,$a);$urls=[];$groups=[];
  foreach($rows as $i=>$r)$groups[strtolower($r['model'])][]=$i;
  foreach(array_unique($a[1]) as $u){$base=strtolower(basename(rtrim(parse_url($u,PHP_URL_PATH),'/')));$matches=[];foreach($groups as $model=>$indices)if($base===$model||str_starts_with($base,$model.'-'))$matches[]=$model;
   if($matches){usort($matches,static fn($a,$b)=>strlen($b)<=>strlen($a));$urls[$matches[0]][]=$u;}}
  // Assign only complete model groups, so one missing link does not discard all other links.
  foreach($groups as $model=>$indices){$found=$urls[$model]??[];if(count($indices)!==count($found))continue;foreach($indices as $j=>$i)$rows[$i]['product']=$found[$j];}return $rows;
 }
 static function embedded_images($file,$rows){
  $pdf=file_get_contents($file);preg_match_all('/(?:^|\r?\n)(\d+) 0 obj\s*\r?\n(.*?)\r?\nendobj\b/s',$pdf,$a,PREG_SET_ORDER);$imgs=[];
  foreach($a as $obj){$o=$obj[2];$header=explode('stream',$o,2)[0];if(!preg_match('~/Subtype\s*/Image\b~',$header)||!preg_match('~/Width\s+(50|120)\b~',$header,$w)||!preg_match('~/Height\s+'.$w[1].'\b~',$header)||!preg_match('~/BitsPerComponent\s+8\b~',$header)||strpos($header,'/SMask')!==false)continue;
   try{$raw=MM_Maxpen_Native::stream($o);}catch(Throwable $e){continue;}$n=(int)$w[1];if(strlen($raw)!==$n*$n*3)continue;$scan='';for($i=0;$i<$n;$i++)$scan.="\0".substr($raw,$i*$n*3,$n*3);$chunk=static fn($type,$data)=>pack('N',strlen($data)).$type.$data.pack('N',crc32($type.$data));$png="\x89PNG\r\n\x1a\n".$chunk('IHDR',pack('NNCCCCC',$n,$n,8,2,0,0,0)).$chunk('IDAT',gzcompress($scan)).$chunk('IEND','');$imgs[]=base64_encode($png);
  }
  if(count($imgs)!==count($rows))return $rows;foreach($rows as $i=>&$r)$r['embedded']=$imgs[$i];unset($r);return $rows;
 }
 static function catalog_attrs($tag){
  $out=[];preg_match_all('~([a-zA-Z_][a-zA-Z0-9_:.\-]*)\s*=\s*(?:"([^"]*)"|\x27([^\x27]*)\x27|([^\s>]+))~s',$tag,$m,PREG_SET_ORDER|PREG_UNMATCHED_AS_NULL);
  foreach($m as $a)$out[strtolower($a[1])]=html_entity_decode($a[2]??$a[3]??$a[4]??'',ENT_QUOTES|ENT_HTML5,'UTF-8');return $out;
 }
 static function catalog_url($u){
  $u=trim($u);if(str_starts_with($u,'//'))$u='https:'.$u;elseif(str_starts_with($u,'/'))$u='https://max-pen.com'.$u;
  $p=parse_url($u);if(!is_array($p)||($p['scheme']??'')!=='https'||!in_array(strtolower($p['host']??''),['max-pen.com','www.max-pen.com'],true)||isset($p['user'])||isset($p['pass'])||isset($p['port']))return '';
  return $u;
 }
 static function catalog_image($u){
  $u=self::catalog_url($u);if(!$u)return '';$path=rawurldecode(parse_url($u,PHP_URL_PATH)??'');
  if(!preg_match('~^/images/(?:thumbnails/\d+/\d+/)?(?:detailed|product)/.+\.(?:jpe?g|png|webp)$~iD',$path)||preg_match('~(?:logo|no[_-]?image|placeholder)~i',basename($path)))return '';return $u;
 }
 static function catalog_candidates($html,$model,$code){
  $html=preg_replace('~<!--.*?-->|<(?:script|style)\b[^>]*>.*?</(?:script|style)\s*>~is',' ',$html);
  $visible=html_entity_decode(strip_tags(str_replace('>','> ',$html)),ENT_QUOTES|ENT_HTML5,'UTF-8');
  $visible=preg_replace('/\s+/u',' ',$visible);
  if(!$code||!preg_match('/(?:Код|Code)\s*:\s*(\d+)/iu',$visible,$c)||$c[1]!==strval($code))return [];
  // Product gallery is before related/recommended items. Restrict generic images to the exact model/code.
  $chunks=preg_split('~(?:Similar products|Already viewed products|Подобни продукти|Вече прегледахте|ty-product-block__similar)~iu',$html,2);$main=$chunks[0];
  $model=strtolower($model);$gallery=[];$generic=[];$meta=[];
  preg_match_all('~<(?:img|a|meta|source)\b[^>]*>~is',$main,$tags);
  foreach($tags[0] as $tag){$at=self::catalog_attrs($tag);$class=($at['class']??'').' '.($at['id']??'');$isGallery=preg_match('~(?:cm-image|cm-previewer|ty-pict|ty-product-img|image-gallery|product-image|\bmagnific\b|\bzoom\b)~i',$class)||isset($at['data-ca-image-id']);
   $isMeta=str_starts_with(strtolower($tag),'<meta');if($isMeta&&!in_array(strtolower($at['property']??$at['name']??$at['itemprop']??''),['og:image','og:image:secure_url','twitter:image','image'],true))continue;
   foreach(['data-zoom-image','data-large-image','data-ca-image-path','data-original','data-lazy-src','data-src','href','src','content'] as $k){if(empty($at[$k]))continue;$u=self::catalog_image($at[$k]);if(!$u)continue;$path=rawurldecode(parse_url($u,PHP_URL_PATH));$name=strtolower(pathinfo($path,PATHINFO_FILENAME));$match=($model!==''&&preg_match('~(?:^|[^a-z0-9])'.preg_quote($model,'~').'(?:[^a-z0-9]|$)~i',$name))||str_contains($name,(string)$code);
    if($isMeta){if($match)$meta[$u]=$u;continue;}
    if($isGallery&&$match)$gallery[$u]=$u;elseif($match)$generic[$u]=$u;
   }
  }
  // Prefer a gallery photo over a generic metadata image, and the original over a thumbnail of the same photo.
  $pool=array_values($gallery?:($generic?:$meta));if(!$pool)return []; $expanded=[];foreach($pool as $u){$full=preg_replace('~/images/thumbnails/\d+/\d+/~','/images/',$u,1);if($full!==$u&&self::catalog_image($full))$expanded[$full]=$full;$expanded[$u]=$u;}$pool=array_values($expanded);$first=basename(parse_url($pool[0],PHP_URL_PATH));
  usort($pool,static function($a,$b)use($first){$rank=static fn($u)=>(basename(parse_url($u,PHP_URL_PATH))===$first?0:4)+(str_contains($u,'/thumbnails/')?1:0);return $rank($a)<=>$rank($b);});return $pool;
 }
}
