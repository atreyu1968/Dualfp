<?php
declare(strict_types=1);
require dirname(__DIR__).'/lib.php';
require dirname(__DIR__).'/auth.php';
require dirname(__DIR__).'/campaigns.php';
require dirname(__DIR__).'/imports.php';
require dirname(__DIR__).'/prospecting.php';
require dirname(__DIR__).'/mail_composer.php';
define('FPDUAL_ENTRY',true);
require dirname(__DIR__).'/panels.php';
date_default_timezone_set('Atlantic/Canary');
function rc_check(bool $ok,string $label):void{
 if(!$ok)throw new RuntimeException($label);
 echo "OK ".$label.PHP_EOL;
}
$d=seed(json_decode(file_get_contents(__DIR__.'/fixture.json'),true,512,JSON_THROW_ON_ERROR));camp_init($d);
$c=$d['settings']['active'];$e=(string)array_key_first($d['companies']);$g='g1';
$d['links'][$c][$e]['confirmed']=3;
$d['students'][$c]['A01']['company']=$e;
$n=bp_group_needs($d,$c,groups(course($d,$c)));
rc_check($n[$g]['students']===28&&$n[$g]['assigned']===1&&$n[$g]['free']===2&&$n[$g]['need']===25,'Calculo de necesidades y plazas libres');
$d['accounts']['teacher']=['role'=>'tutor','grants'=>[$c=>[$g]]];
$_SESSION=['role'=>'tutor','account'=>'teacher'];
rc_check(auth_doc($d,['course'=>$c,'company'=>$e,'shared'=>false]),'Tutor autorizado de grupo');
$d['accounts']['teacher']['grants'][$c]=[];
rc_check(!auth_doc($d,['course'=>$c,'company'=>$e,'shared'=>false]),'Tutor sin permiso excluido');
$_SESSION=['role'=>'company','company'=>$e];
rc_check(!auth_doc($d,['course'=>$c,'company'=>$e,'shared'=>false]),'Documento interno no accesible a empresa');
rc_check(auth_doc($d,['course'=>$c,'company'=>$e,'shared'=>true]),'Documento compartido accesible a empresa');
$d['agreements'][$e]['agreement']=['verified'=>true,'shared'=>true,'start'=>date('Y-m-d',strtotime('-1 year')),'end'=>date('Y-m-d',strtotime('+10 days'))];
rc_check(cv_state($d['agreements'][$e]['agreement'])==='Próximo a vencer','Vigencia de convenio');
$items=nt_items($d,'admin','admin');
rc_check(count(array_filter(array_keys($items),fn($key)=>str_starts_with($key,'cv:')))===1,'Aviso de vencimiento administrativo');
$d['accounts']['other']=['role'=>'company','company'=>'unknown'];
rc_check(!nt_items($d,'other','company'),'Avisos aislados por empresa');
rc_check(str_contains(pc_next_step(['status'=>'Rebotado','previous'=>[]]),'No enviar'),'Recomendacion de prospeccion segura');
// Mobility and geographic planning, using isolated fictitious records.
$st=['municipality'=>'Guía de Isora','feoe_mobility'=>['transport'=>'public','preferred'=>'Guía de Isora','restriction'=>'municipality']];
$geo=['name'=>'Prueba','zone'=>'Adeje','sites'=>['s1'=>['name'=>'Sede 1','municipality'=>'Guía de Isora'],'s2'=>['name'=>'Sede 2','municipality'=>'Adeje']]];
rc_check(ga_student_municipality($st)===location_norm('Guía de Isora'),'Municipio de residencia normalizado');
rc_check(ga_mobility_allowed($st,$geo,'s1'),'Centro compatible con restriccion');
rc_check(!ga_mobility_allowed($st,$geo,'s2'),'Centro fuera de restriccion excluido');
rc_check(!ga_mobility_allowed($st,$geo,''),'Centro no determinado excluido');
rc_check(count(ga_company_locations($geo))===2,'Localizaciones de centros independientes');
$rev=ga_assign_revision($d,$c,$g);$d['students'][$c]['A01']['feoe_mobility']=$st['feoe_mobility'];
rc_check($rev!==ga_assign_revision($d,$c,$g),'Revision detecta cambios de movilidad');
rc_check(str_contains(ga_geo_destination($geo,$geo['sites']['s1']),'Guía de Isora'),'Destino empresarial localizado');
echo "Prueba RC finalizada".PHP_EOL;
