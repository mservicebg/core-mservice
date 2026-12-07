<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$GLOBALS['mm_imp_js'] = <<<'JS'

function mmImpInit(){var f=document.querySelector('[data-imp-all]');if(!f)return;var form=f.closest('form');var out=document.getElementById('mm-imp-sum');
function all(){return form.querySelectorAll('input[name^="pick["]');}
function cards(){var cs=form.querySelectorAll('.mm-card'),i,k,any,box,n,inp;for(i=0;i<cs.length;i++){box=cs[i].querySelectorAll('input[name^="pick["]');any=false;for(k=0;k<box.length;k++){if(box[k].checked){any=true;}}
n=cs[i].querySelector('[data-need-name]');if(n){n.required=any;}
cs[i].classList.toggle('mm-card-off',!any);inp=cs[i].querySelectorAll('[data-need-name],select[name^="cat["],input[name^="newcat["]');for(k=0;k<inp.length;k++){inp[k].disabled=!any;}}}
function upd(){cards();var n=0,t=0,c=all();for(var i=0;i<c.length;i++){if(c[i].checked){n++;t+=parseFloat(c[i].getAttribute('data-total'))||0;}}out.textContent='Избрани: '+n+' от '+c.length+' · '+t.toFixed(2).replace('.',',')+' € с ДДС';}
form.addEventListener('click',function(e){var b=e.target.closest?e.target.closest('button'):null;if(!b)return;var v;
if(b.hasAttribute('data-imp-all')){v=b.getAttribute('data-imp-all')==='1';var c=all();for(var i=0;i<c.length;i++){c[i].checked=v;}upd();}
else if(b.hasAttribute('data-imp-grp')){v=b.getAttribute('data-imp-grp')==='1';var t=b.parentNode.nextElementSibling;var c2=t?t.querySelectorAll('input[name^="pick["]'):[];for(var j=0;j<c2.length;j++){c2[j].checked=v;}upd();}});
form.addEventListener('change',upd);upd();var bad=document.querySelector('.mm-card-err');if(bad&&bad.scrollIntoView){bad.scrollIntoView({block:'center'});var i=bad.querySelector('.mm-field-err input,.mm-field-err select');if(i&&i.focus){try{i.focus({preventScroll:true});}catch(x){}}}}
if(document.readyState==='loading'){document.addEventListener('DOMContentLoaded',mmImpInit);}else{mmImpInit();}
JS;
