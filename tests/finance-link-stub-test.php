<?php
// Тест: изтриване на финансов запис изтрива свързаните движения/варианти/материали (с имитация на базата).
define('ABSPATH','/x/'); $_GET=[];$_POST=[];
function plugin_dir_path($f){return dirname($f).'/';} function plugin_dir_url($f){return 'https://x/';}
function register_activation_hook(){} function add_action(){}
$GLOBALS['F']=[]; function add_filter($n,$cb){$GLOBALS['F'][$n][]=$cb;} function apply_filters($n,$v,...$a){foreach($GLOBALS['F'][$n]??[] as $cb)$v=$cb($v,...$a);return $v;}
function get_current_user_id(){return 1;} function current_time($t){return '2026-12-07 10:00:00';}
class WP_Error{public $c;function __construct($c='',$m=''){$this->c=$c;}} function is_wp_error($x){return $x instanceof WP_Error;}
class DB{public $prefix='wp_';public $mv=[];public $var=[];public $mat=[];public $lines=[];
 function esc_like($s){return $s;} function prepare($q,...$a){if(count($a)==1&&is_array($a[0]))$a=$a[0];$i=0;return preg_replace_callback('/%[sd]/',function($m)use(&$i,$a){$v=$a[$i++];return $m[0]=='%d'?(int)$v:"'".$v."'";},$q);}
 function get_results($q){
  if(preg_match("/FROM wp_mm_movements WHERE id=(\d+)/",$q,$m))return array_values(array_filter($this->mv,fn($r)=>$r->id==$m[1]));
  if(preg_match("/source='import' AND doc_ref='(.*)'/",$q,$m))return array_values(array_filter($this->mv,fn($r)=>$r->source=='import'&&$r->doc_ref==$m[1]));
  if(preg_match("/WHERE variant_id=(\d+) ORDER BY id/",$q,$m)){$o=array_values(array_filter($this->mv,fn($r)=>$r->variant_id==$m[1]));return $o;}
  return [];}
 function get_var($q){
  if(preg_match("/COUNT\(\*\) FROM wp_mm_movements WHERE variant_id=(\d+) AND id NOT IN \(([\d,]+)\)/",$q,$m)){$ex=explode(',',$m[2]);return count(array_filter($this->mv,fn($r)=>$r->variant_id==$m[1]&&!in_array($r->id,$ex)));}
  if(preg_match("/SELECT material_id FROM wp_mm_variants WHERE id=(\d+)/",$q,$m))return $this->var[$m[1]]['material_id']??0;
  if(preg_match("/COUNT\(\*\) FROM wp_mm_variants WHERE material_id=(\d+)/",$q,$m))return count(array_filter($this->var,fn($v)=>$v['material_id']==$m[1]));
  if(strpos($q,'product_lines')!==false){preg_match("/ref_id=(\d+)/",$q,$m);return in_array((int)$m[1],$this->lines)?1:0;}
  return 0;}
 function query($q){ if(preg_match("/DELETE FROM wp_mm_movements WHERE id IN \(([\d,]+)\)/",$q,$m)){$ids=explode(',',$m[1]);$this->mv=array_values(array_filter($this->mv,fn($r)=>!in_array($r->id,$ids)));} return 1;}
 function delete($t,$w){ if($t=='wp_mm_variants')unset($this->var[$w['id']]); if($t=='wp_mm_materials')unset($this->mat[$w['id']]); return 1;}
 function update($t,$d,$w){ if($t=='wp_mm_variants'){$this->var[$w['id']]['stock_qty']=$d['stock_qty'];$this->var[$w['id']]['avg_cost']=$d['avg_cost'];} return 1;}}
$wpdb=new DB; function pr_table($n){global $wpdb;return $wpdb->prefix.'pr_'.$n;}
require '/home/claude/core-mservice/plugins/mservice-materials/mservice-materials.php';
$ok=0;$bad=0; function t($n,$c){global $ok,$bad;if($c)$ok++;else{$bad++;echo "FAIL: $n\n";}}
function mv($id,$vid,$type,$qty,$cost,$src='import',$doc='',$note='',$after=0){return (object)['id'=>$id,'variant_id'=>$vid,'type'=>$type,'qty'=>$qty,'unit_cost'=>$cost,'source'=>$src,'doc_ref'=>$doc,'note'=>$note,'qty_after'=>$after];}
$reg=mm_importers(); $k='hans'; foreach($reg as $kk=>$v){ if(stripos($v['title'],'hans')!==false||stripos($v['title'],'ханс')!==false){$k=$kk;break;} } $title=$reg[$k]['title'];
// материал 1: варианти 10,11 само от импорта; материал 2: вариант 20 има и друго движение; вариант 30 е в готов продукт
$wpdb->mat=[1=>1,2=>1,3=>1];
$wpdb->var=[10=>['material_id'=>1],11=>['material_id'=>1],20=>['material_id'=>2],30=>['material_id'=>3]];
$wpdb->lines=[30];
$wpdb->mv=[mv(1,10,'in',5,1,'import',"$title #77"),mv(2,11,'in',3,2,'import',"$title #77"),mv(3,20,'in',10,1,'import',"$title #77"),mv(4,20,'in',4,3,'manual'),mv(5,30,'in',6,1,'import',"$title #77"),mv(6,10,'in',1,1,'import','друг')];
$e=(object)['source'=>'import-'.$k,'source_ref'=>'77','type'=>'expense'];
$p=mm_fin_plan($e);
t('moves found',count($p['moves'])===4);
t('variant 11 deleted, 10 kept (other doc)',isset($p['del_var'][11])&&!isset($p['del_var'][10])&&isset($p['keep_var'][10]));
t('variant 30 kept (in product)',isset($p['keep_var'][30])&&!isset($p['del_var'][30]));
t('variant 20 kept with other movement',isset($p['keep_var'][20]));
t('no material wholly deleted (mat 1 keeps var 10)',$p['del_mat']===[]);
$pv=apply_filters('mf_entry_delete_preview',[],$e); t('preview lines',count($pv)>=3);
$r=apply_filters('mf_entry_delete_run',null,$e);
t('run ok text',is_string($r)&&strpos($r,'Изтрити движения: 4')===0);
t('movement removed',count(array_filter($wpdb->mv,fn($x)=>$x->doc_ref=="$title #77"))===0);
t('variant 11 gone',!isset($wpdb->var[11])); t('variant 10 stock recalculated to 1',isset($wpdb->var[10]['stock_qty'])&&$wpdb->var[10]['stock_qty']==='1.0000');
t('variant 20 stock 4 avg 3',$wpdb->var[20]['stock_qty']==='4.0000'&&$wpdb->var[20]['avg_cost']==='3.000000');
t('variant 30 zero stock',$wpdb->var[30]['stock_qty']==='0.0000');
// материал се изтрива изцяло
$wpdb->mat=[9=>1];$wpdb->var=[90=>['material_id'=>9]];$wpdb->mv=[mv(50,90,'in',2,1,'move')];
$e2=(object)['source'=>'move','source_ref'=>'mv-50','type'=>'expense'];
$p=mm_fin_plan($e2); t('mat wholly deleted',$p['del_mat']===[9]);
apply_filters('mf_entry_delete_run',null,$e2); t('mat removed',!isset($wpdb->mat[9])&&!isset($wpdb->var[90])&&!$wpdb->mv);
// транспорт и неизвестен източник не пипат склада
t('ship no moves',mm_fin_plan((object)['source'=>'import-'.$k,'source_ref'=>'77-ship'])['moves']===[]);
t('manual no moves',mm_fin_plan((object)['source'=>'manual','source_ref'=>'m-1'])['moves']===[]);
echo "ok=$ok bad=$bad\n";
