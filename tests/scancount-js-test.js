// Тест на JS логиката на сканирането (node tests/scancount-js-test.js), с имитация на DOM.
const fs=require('fs');const php=fs.readFileSync(__dirname+'/../plugins/mservice-materials/inc/scancount.php','utf8');const src=php.split("<<<'JS'\n")[1].split('\nJS;')[0];
function El(){this.h={};this.value='';this.style={};this.innerHTML='';this.textContent='';this.focus=()=>{this.focused=true};this.select=()=>{};this.addEventListener=(t,f)=>{this.h[t]=f};}
const els={};['mm-sc-code','mm-sc-qty','mm-sc-qwrap','mm-sc-msg','mm-sc-cur','mm-sc-fields','mm-sc-clear','mm-sc-form','mm-sc-done'].forEach(i=>els[i]=new El());
const tb=new El();
global.document={getElementById:i=>els[i],querySelector:s=>s.includes('tbody')?tb:null};
const store={};global.localStorage={getItem:k=>store[k]||null,setItem:(k,v)=>{store[k]=v},removeItem:k=>{delete store[k]}};
global.window={MM_SC:{MM000001:{id:1,name:'Химикалка',variant:'бяла',sku:'P1',unit:'бр',stock:10},S2:{id:2,name:'Тиксо',variant:'',sku:'S2',unit:'бр',stock:3}},confirm:()=>true,AudioContext:function(){throw 1}};
eval(src);
let ok=0,bad=0;const t=(n,c)=>{if(c)ok++;else{bad++;console.log('FAIL',n)}};
const enter=(el,v)=>{el.value=v;el.h.keydown({key:'Enter',preventDefault(){}})};
enter(els['mm-sc-code'],'mm000001');t('qty asked',els['mm-sc-qwrap'].style.display===''&&els['mm-sc-qty'].value==='1'&&els['mm-sc-cur'].textContent.includes('Химикалка'));
enter(els['mm-sc-qty'],'7');t('row rendered with missing 3',tb.innerHTML.includes('липсват 3')&&tb.innerHTML.includes('<strong>7</strong>'));
t('persisted',JSON.parse(store['mm_scan_v1']).e.length===1);
enter(els['mm-sc-code'],'MM000001');t('default is last qty',els['mm-sc-qty'].value==='7');
enter(els['mm-sc-qty'],'1,5');t('decimal comma + sum 8,5',tb.innerHTML.includes('<strong>8,5</strong>'));
els['mm-sc-qty'].h.keydown({key:'Escape'});
enter(els['mm-sc-code'],'ММ000001');t('Cyrillic М (scanner on BG layout) is understood',els['mm-sc-cur'].textContent.includes('Химикалка')&&els['mm-sc-msg'].textContent==='');
els['mm-sc-qty'].h.keydown({key:'Escape'});
enter(els['mm-sc-code'],'NOPE');t('unknown code message',els['mm-sc-msg'].textContent.includes('Непознат код: NOPE'));
enter(els['mm-sc-code'],'s2');enter(els['mm-sc-qty'],'0');t('zero qty rejected',els['mm-sc-msg'].textContent.includes('над 0')&&JSON.parse(store['mm_scan_v1']).e.length===2);
els['mm-sc-qty'].h.keydown({key:'Escape'});
let prevented=false;els['mm-sc-form'].h.submit({preventDefault(){prevented=true}});t('submit builds hidden fields',els['mm-sc-fields'].innerHTML.includes('name="cnt[1]" value="8.5"')&&!prevented&&!store['mm_scan_v1']);
// екран „Приемане“ (mm-scan.js): същата поправка
const ms=fs.readFileSync(__dirname+'/../plugins/mservice-materials/assets/mm-scan.js','utf8');const fx=ms.match(/function fixKey\(k\) \{[\s\S]*?\n\t\}/)[0];
const catalog={MM000182:{id:5},'ПЕЧ-0001-A4':{id:6}};const fixKey=eval('('+fx+')');
t('receive: ММ000182 -> MM000182',fixKey('ММ000182')==='MM000182');
t('receive: real Cyrillic SKU kept as is',fixKey('ПЕЧ-0001-A4')==='ПЕЧ-0001-A4');
t('receive: unknown stays unknown',fixKey('ЖЖ1')==='ЖЖ1');
console.log('ok='+ok+' bad='+bad);
