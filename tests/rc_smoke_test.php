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
$before=$d; $report=di_scan($d,$c);
rc_check($before===$d,'Diagnostico de solo lectura');
rc_check(in_array('Vinculación sin plazas',array_column($report,'type'),true),'Detecta vinculaciones antiguas sin plazas');
$d['students'][$c]['A02']['company']='MISSING';
rc_check(in_array('Asignación sin referencia',array_column(di_scan($d,$c),'type'),true),'Detecta asignacion sin referencia');
$_SESSION=['role'=>'admin'];ga_record_change($d,$c,'A02',['company'=>''],['company'=>$e],'Ficha individual');
rc_check(count($d['group_assignment_history'][$c]['A02'])===1,'Historico comun de asignaciones');
ga_record_change($d,$c,'A02',['company'=>$e],['company'=>$e],'Ficha individual');
rc_check(count($d['group_assignment_history'][$c]['A02'])===1,'No registra cambios inexistentes');
$rev=ga_student_revision($d['students'][$c]['A01']);$d['students'][$c]['A01']['notes']='Cambio concurrente';rc_check($rev!==ga_student_revision($d['students'][$c]['A01']),'Revision de ficha individual');
$rev=ga_assign_revision($d,$c,$g);$d['links'][$c][$e]['confirmed']=4;rc_check($rev!==ga_assign_revision($d,$c,$g),'Revision detecta cambios de capacidad');
$d['students'][$c]['A01']['company']=$e;$d['docs']['TEST_ARCHIVE']=['course'=>$c,'student'=>'A01','company'=>$e,'shared'=>true];$d['signature_requests']['TEST_ARCHIVE']=['course'=>$c,'student'=>'A01','company'=>$e,'state'=>'Pendiente'];$d['internal_messages']['TEST_ARCHIVE']=['course'=>$c,'student'=>'A01','company'=>$e];
ga_record_change($d,$c,'A01',['company'=>$e],['company'=>'T2'],'Prueba');
rc_check(!empty($d['docs']['TEST_ARCHIVE']['assignment_archived_at'])&&!empty($d['signature_requests']['TEST_ARCHIVE']['assignment_archived_at'])&&!empty($d['internal_messages']['TEST_ARCHIVE']['assignment_archived_at']),'Archivo de accesos al reasignar sin eliminar originales');
rc_check(!ga_document_current($d,$d['docs']['TEST_ARCHIVE']),'Documento archivado no se reactiva al regresar a la empresa');
$_SESSION=['role'=>'company','company'=>$e];rc_check(!auth_doc($d,$d['docs']['TEST_ARCHIVE']),'Empresa no accede al documento archivado');
$_SESSION=['role'=>'admin'];rc_check(auth_doc($d,$d['docs']['TEST_ARCHIVE']),'Centro conserva acceso historico');
echo "Prueba RC finalizada".PHP_EOL;

$d['courses'][$c]['groups']['g1']['start']='2027-01-04';$d['courses'][$c]['groups']['g1']['end']='2027-01-15';
$d['feoe_calendar'][$c]['groups']['g1']['week']=[1=>360,3=>420,5=>360];
$d['feoe_calendar'][$c]['closed_days']['2027-01-06']='Festivo ficticio';
rc_check(fc_minutes($d,$c,'A01','2027-01-04')===360,'Calendario hereda semana');
rc_check(fc_minutes($d,$c,'A01','2027-01-05')===0,'Dia sin FEOE excluido');
rc_check(fc_minutes($d,$c,'A01','2027-01-06')===0,'No lectivo excluido');
$d['feoe_calendar'][$c]['students']['A01']['days']['2027-01-04']=['minutes'=>0,'reason'=>'Cancelacion'];
$d['feoe_calendar'][$c]['students']['A01']['days']['2027-01-16']=['minutes'=>240,'reason'=>'Recuperacion'];
rc_check(fc_minutes($d,$c,'A01','2027-01-04')===0&&fc_minutes($d,$c,'A02','2027-01-04')===360,'Excepcion solo individual');
rc_check((fc_dates($d,$c,'A01')['2027-01-16']??0)===240,'Recuperacion autorizada fuera de periodo');

$_SESSION=['role'=>'admin'];$d['students'][$c]['A01']['company']=$e;$d['courses'][$c]['groups']['g1']['hours']=30;
$d['attendance'][$c]['A01']['2027-01-08']=['company'=>$e,'status'=>'Asistencia','minutes'=>180,'reviewed'=>true];
$d['attendance'][$c]['A01']['2027-01-04']=['company'=>$e,'status'=>'Asistencia','minutes'=>60,'reviewed'=>true];
$sum=fc_summary($d,$c,'A01','2027-01-08');
rc_check($sum['done']===180&&$sum['reviewed']===180&&$sum['outside']===60,'Resumen separa historico fuera de calendario');
rc_check($sum['absent']===180&&$sum['pending']===0&&$sum['future']>0,'Resumen distingue parcial y futuro');
rc_check($sum['remaining']===1620,'Horas restantes sobre objetivo de grupo');
$sum=fc_summary($d,$c,'A02','2027-01-08');
rc_check($sum['pending']>0&&$sum['absent']===0,'Sin registro no equivale a ausencia');

$import=fc_parse_csv("fecha;motivo\n2027-01-06;Festivo\n2027-01-07;No lectivo",$c);
rc_check(count($import)===2&&$import['2027-01-06']==='Festivo','Importacion CSV valida');
try{fc_parse_csv("2027-02-30;Invalido",$c);rc_check(false,'Rechaza fecha imposible');}catch(InvalidArgumentException $ex){rc_check(true,'Rechaza fecha imposible');}
try{fc_parse_csv("2029-01-01;Otro curso",$c);rc_check(false,'Rechaza fecha fuera del curso');}catch(InvalidArgumentException $ex){rc_check(true,'Rechaza fecha fuera del curso');}
$_SESSION=['role'=>'admin'];$report=fc_report_rows($d,$c,'A01','2027-01','2027-01-08');
rc_check(count(array_filter($report,fn($row)=>str_contains($row[4]??'','Fuera del calendario actual')))===1,'Parte conserva asistencia historica separada');
$_SESSION=['role'=>'company','company'=>master_id($e)];rc_check(fc_read_scope($d,$c,'A01'),'Empresa consulta alumno propio');
$_SESSION=['role'=>'company','company'=>'unknown'];rc_check(!fc_read_scope($d,$c,'A01'),'Empresa ajena no descarga asistencia');

rc_check(fc_alert_scope($d,$c,$d['students'][$c]['A01'],'company',['company'=>master_id($e)]),'Aviso de empresa propio');
rc_check(!fc_alert_scope($d,$c,$d['students'][$c]['A01'],'company',['company'=>'unknown']),'Aviso empresa ajena excluido');
rc_check(!fc_pending_days($d,$c,'A01','2027-01-08'),'No avisa jornada del dia ni dias excluidos');
rc_check(isset(fc_pending_days($d,$c,'A01','2027-01-12')['2027-01-11']),'Aviso jornada vencida sin asistencia');
rc_check(fc_recovery_current($d['students'][$c]['A01'],['company'=>$e,'tutor'=>$d['students'][$c]['A01']['tutor']??'','group'=>'g1']),'Recuperacion vinculada a asignacion');
rc_check(!fc_recovery_current($d['students'][$c]['A01'],['company'=>'otro','tutor'=>'','group'=>'g1']),'Recuperacion anterior no se reactiva');

$_SESSION=['role'=>'admin'];$d['students'][$c]['A01']['name']='Alumno de prueba';$d['students'][$c]['A02']['name']='Sin asignar';$d['students'][$c]['A02']['company']='';
$rr=fc_group_rows($d,$c,'g1','2027-01-12');
rc_check(isset($rr['A01'],$rr['A02'])&&count($rr)===2,'Resumen colectivo incluye alumnado identificado');
rc_check(fc_group_filter($rr['A01'],'pending')&&!fc_group_filter($rr['A02'],'pending'),'Pendientes solo alumnado asignado');
rc_check(fc_group_filter($rr['A02'],'unassigned')&&!fc_group_filter($rr['A02'],'risk'),'Sin empresa separado del riesgo de horas');
rc_check(fc_group_filter($rr['A01'],'outside'),'Filtro horas historicas');
$_SESSION=['role'=>'company','company'=>master_id($e)];rc_check(!fc_group_scope($d,$c,'g1'),'Empresa no accede al resumen colectivo docente');

$tot=fc_month_totals([['Fecha','Alumno/a','Grupo','Minutos previstos','Estado','Minutos efectivos','Revisión'],['2027-01-01','A','G',360,'Asistencia',180,'Revisada'],['2027-01-02','A','G',360,'Sin registrar','',''],['2027-01-03','A','G',360,'Prevista','',''],['2027-01-04','A','G',0,'Fuera del calendario actual · Asistencia',60,'Revisada']]);
rc_check($tot['planned']===1080&&$tot['done']===180&&$tot['reviewed']===180,'Parte imprimible calcula horas del mes');
rc_check($tot['pending']===360&&$tot['future']===360&&$tot['absent']===180&&$tot['outside']===60,'Parte imprimible separa incidencias y horas historicas');

$ics="BEGIN:VCALENDAR\r\nVERSION:2.0\r\nBEGIN:VEVENT\r\nDTSTART;VALUE=DATE:20261224\r\nDTEND;VALUE=DATE:20261227\r\nSUMMARY:Vacaciones\r\nEND:VEVENT\r\nBEGIN:VEVENT\r\nDTSTART:20270108T100000Z\r\nSUMMARY:Reunion\r\nEND:VEVENT\r\nEND:VCALENDAR";
$parsed=fc_parse_ics($ics,$c);
rc_check(count($parsed['days'])===3&&isset($parsed['days']['2026-12-26'])&&!isset($parsed['days']['2026-12-27']),'ICS DTEND exclusivo y fechas multiples');
rc_check($parsed['ignored']===1&&!isset($parsed['days']['2027-01-08']),'ICS ignora evento con horario');
try{fc_parse_ics(str_replace('SUMMARY:Vacaciones',"SUMMARY:Vacaciones\r\nRRULE:FREQ=YEARLY",$ics),$c);rc_check(false,'Rechaza recurrencia');}catch(InvalidArgumentException $ex){rc_check(true,'Rechaza recurrencia');}
try{fc_parse_ics(str_replace('20261224','20261232',$ics),$c);rc_check(false,'Rechaza fecha ICS imposible');}catch(InvalidArgumentException $ex){rc_check(true,'Rechaza fecha ICS imposible');}

$_SESSION=['role'=>'admin'];$d['annual_responses'][$c][$e]=['state'=>'Revisada','interest'=>'yes','capacity'=>6,'preferences'=>['g1'=>3],'alternative'=>'yes'];
unset($d['placement_capacity'][$c][$e]);$ci=ar_capacity_info($d,$c,$e);rc_check($ci['declared']===6&&$ci['agreed']===null&&$ci['available']===null,'Declaracion anual no equivale a pacto');
$d['placement_capacity'][$c][$e]=['total'=>6];$ci=ar_capacity_info($d,$c,$e);rc_check($ci['available']===max(0,6-bp_total($d,$c,$e)),'Capacidad pactada descuenta confirmadas');
$d['agreements'][$e]=['test'=>['verified'=>true,'start'=>'2026-09-01','end'=>'2027-06-30']];$cov=ar_group_coverage($d,$c,$e);rc_check($cov['g1']['covered'],'Convenio cubre periodo completo de grupo');
$d['agreements'][$e]['test']['end']='2027-01-05';$cov=ar_group_coverage($d,$c,$e);rc_check(!$cov['g1']['covered'],'Convenio vence durante periodo');

$_SESSION=['role'=>'admin'];$d['companies'][$e]['emails']='first-contact-test@example.org';unset($d['first_contact'][$e],$d['annual_responses'][$c][$e]);$d['links'][$c][$e]['status']='Confirmada';$d['links'][$c][$e]['confirmed']=2;
$fc=pc_first_candidates($d,$c);rc_check(isset($fc[$e])&&$fc[$e]['assigned']>0,'Primer contacto incluye empresas con alumnado asignado');
rc_check($fc[$e]['status']==='Pendiente de autorización','Plazas confirmadas no equivalen a primer contacto');

$offer=['requested'=>6,'confirmed'=>2,'assigned'=>1,'at'=>'test-revision'];
$d['placement_alternatives'][$c][$e]['partial-test']=['from'=>'g1','to'=>'g2','places'=>2,'state'=>'Confirmada','source_offer_at'=>'test-revision'];
rc_check(ba_remaining($d,$c,$e,'g1',$offer)===2,'Reorientacion parcial conserva plazas comprometidas y descuenta traslados');
$offer['at']='new-revision';rc_check(ba_remaining($d,$c,$e,'g1',$offer)===4,'Nueva oferta no hereda consumo de revision anterior');

$_SESSION=['role'=>'admin'];$d['links'][$c][$e]['confirmed']=0;
rc_check(!isset(group_confirmed_links($d,$c)[$e])&&isset($d['links'][$c][$e]),'Sin plazas no hay colaboracion operativa; conserva registro');
$d['links'][$c][$e]['confirmed']=2;
rc_check(isset(group_confirmed_links($d,$c)[$e]),'Con plazas confirmadas aparece en grupo');

$_SESSION=['role'=>'admin'];$d['feoe_calendar'][$c]['students']['A01']['pattern']=['group'=>'g1','start'=>'2027-01-05','end'=>'2027-01-20','week'=>[2=>300,3=>300,6=>180]];
rc_check(fc_minutes($d,$c,'A01','2027-01-05')===300&&fc_minutes($d,$c,'A01','2027-01-06')===0,'Patron particular respeta exclusiones del centro');
rc_check(fc_minutes($d,$c,'A01','2027-01-16')===240,'Excepcion fechada prevalece sobre patron individual');
rc_check((fc_dates($d,$c,'A01')['2027-01-19']??0)===300,'Periodo particular se extiende mas alla del grupo');
rc_check(fc_period_valid($c,'2027-01-01','2027-08-31')&&!fc_period_valid($c,'2027-01-01','2027-09-01'),'Limites del curso individual');
unset($d['feoe_calendar'][$c]['students']['A01']['pattern']);rc_check(!fc_pattern($d,$c,'A01')['custom'],'Restauracion del patron heredado');

$_SESSION=['role'=>'admin'];$d['attendance'][$c]['A01']['2027-01-08']=['company'=>'old-company','status'=>'Asistencia','minutes'=>180,'reviewed'=>true];
$d['attendance'][$c]['A01']['2027-01-11']=['company'=>'old-company','status'=>'Asistencia','minutes'=>120,'reviewed'=>false];
$old=fc_previous_totals($d,$c,'A01','2027-01-12');rc_check($old['reviewed']===180&&$old['pending']===120,'Horas anteriores separadas por revision');
$sum=fc_summary($d,$c,'A01','2027-01-12');rc_check($sum['previous_reviewed']===180&&$sum['done']===$sum['current_done']+180,'Horas anteriores revisadas computan una vez');
$_SESSION=['role'=>'company'];$sum=fc_summary($d,$c,'A01','2027-01-12');rc_check($sum['previous_reviewed']===0&&$sum['previous_pending']===0,'Empresa no recibe totales historicos');
$_SESSION=['role'=>'admin'];rc_check(!fc_record_visible(['company'=>'old-company'],['company'=>'old-company','assignment_ended_at'=>'2027-01-12']),'Retorno a empresa anterior no reactiva asistencia archivada');

$fixture=$d;unset($fixture['directory_offers'][$c][$e]);$r=['interest'=>'yes','preferences'=>['g1'=>4],'note'=>'Inicial','revision'=>'v1'];
ar_publish_offers($fixture,$c,$e,$r);$n=count($fixture['directory_offers'][$c][$e]);ar_publish_offers($fixture,$c,$e,$r);rc_check(count($fixture['directory_offers'][$c][$e])===$n,'Revision anual repetida no duplica ofertas');
$r=['interest'=>'no','preferences'=>[],'note'=>'Retirada','revision'=>'v2'];ar_publish_offers($fixture,$c,$e,$r);$last=end($fixture['directory_offers'][$c][$e]);rc_check($last['requested']===0&&$last['annual_revision']==='v2','Rectificacion negativa retira oferta anual vigente');
rc_check($fixture['links'][$c][$e]['confirmed']===$d['links'][$c][$e]['confirmed'],'Rectificacion conserva acuerdos confirmados');

$fixture=$d;$fixture['feoe_calendar'][$c]['closed_days']['2027-01-08']='Motivo existente';
$plan=fc_import_plan($fixture,$c,['2027-01-08'=>'Motivo nuevo','2027-01-09'=>'Festivo']);
rc_check($plan['2027-01-08']['existing']==='Motivo existente'&&$plan['2027-01-09']['existing']===null,'Previsualizacion conserva exclusiones existentes');
rc_check($plan['2027-01-08']['records']>0,'Previsualizacion avisa de asistencias registradas');
rc_check(!isset($fixture['feoe_calendar'][$c]['closed_days']['2027-01-09']),'Previsualizacion no altera calendario');

$_SESSION=['role'=>'admin'];$d['attendance'][$c]['A01']['2027-01-08']=['company'=>'old-company','status'=>'Asistencia','minutes'=>180,'reviewed'=>true];
$d['attendance'][$c]['A01']['2027-01-11']=['company'=>'old-company','status'=>'Asistencia','minutes'=>120,'reviewed'=>false];
$rows=fc_consolidated_rows($d,$c,'A01','2027-01-12');$by=array_column(array_slice($rows,1),null,0);
rc_check($by['2027-01-08'][9]===180&&$by['2027-01-11'][9]===0,'Expediente computa solo horas historicas revisadas');
rc_check(count(fc_history_issues($d,$c))>0,'Diagnostico detecta referencias historicas pendientes');
$_SESSION=['role'=>'company'];rc_check(!fc_center_scope($d,$c,'A01'),'Expediente consolidado excluye perfil empresa');
$_SESSION=['role'=>'admin'];

rc_check(tech_revision(str_repeat('a',40)."\n")===str_repeat('a',40),'Revision instalada valida');
rc_check(tech_revision('invalid revision')===''&&tech_revision(str_repeat('a',41))==='','Revision instalada rechaza marcadores invalidos');
$future=fc_consolidated_rows($d,$c,'A01','2026-11-28');$byFuture=array_column(array_slice($future,1),null,0);rc_check($byFuture['2027-01-08'][9]===0,'Expediente no computa jornadas futuras');

$remote=str_repeat('b',40);$parsed=tech_update_parse(json_encode(['sha'=>$remote,'commit'=>['message'=>'Test','committer'=>['date'=>'2026-11-28T00:00:00Z']]]));
rc_check($parsed['sha']===$remote&&$parsed['message']==='Test','Consulta GitHub analiza revision valida');
rc_check(tech_update_parse('{"sha":"invalid"}')===[]&&tech_update_parse('not json')===[],'Consulta GitHub rechaza respuestas invalidas');
rc_check(tech_update_state($remote,$remote)==='Coincide con main','Revision instalada coincide');
rc_check(tech_update_state(str_repeat('a',40),$remote)==='Revisión diferente de main; revisar antes de actualizar','Revision distinta no implica version posterior');

$now=1800000000;
$receipt=tech_backup_parse(json_encode(['schema'=>1,'verified_at'=>$now-86400,'bytes'=>1048576]),$now);
rc_check($receipt['age']===86400&&$receipt['bytes']===1048576,'Recibo de copia calcula antiguedad y tamano');
rc_check(tech_backup_parse('not json',$now)===[]&&tech_backup_parse('{"schema":1,"verified_at":1,"bytes":0}',$now)===[],'Recibo rechaza datos corruptos');
rc_check(tech_backup_parse(json_encode(['schema'=>1,'verified_at'=>$now+3600,'bytes'=>10]),$now)===[],'Recibo rechaza fecha futura');

$root=sys_get_temp_dir().'/dualfp-integrity-'.uid();mkdir($root,0700);
try{
 $id=str_repeat('a',24);$v=str_repeat('b',24);$orphan=str_repeat('c',24);$missing=str_repeat('d',24);
 file_put_contents($root.'/'.$id,'original');file_put_contents($root.'/'.$v,'rejected');file_put_contents($root.'/'.$orphan,'orphan');file_put_contents($root.'/batch-'.str_repeat('e',24),'temp');
 $data=['docs'=>[$id=>['sha256'=>hash('sha256','original'),'size'=>8,'withdrawn'=>true]],'signature_requests'=>[['doc'=>$id,'original_hash'=>hash('sha256','original'),'current'=>$id,'current_hash'=>hash('sha256','original'),'rejected_versions'=>[['file'=>$v,'sha256'=>hash('sha256','rejected')]]]]];
 $inv=di_file_refs($data);rc_check(count($inv['refs'])===2&&isset($inv['refs'][$v]),'Inventario conserva versiones rechazadas y retiradas');
 rc_check(di_file_check($root,$id,$inv['refs'][$id])===[],'Archivo y huella coinciden');
 rc_check(in_array('Archivo ausente o no regular',di_file_check($root,$missing,[]),true),'Detecta archivo ausente');
 file_put_contents($root.'/'.$id,'alterado');rc_check(in_array('Contenido distinto a la huella registrada',di_file_check($root,$id,$inv['refs'][$id]),true),'Detecta alteracion de igual longitud');
 $o=di_file_orphans($root,$inv['refs']);rc_check($o['complete']&&$o['count']===1&&$o['sample']===[$orphan],'Inventario distingue huerfano de lote temporal y versiones rechazadas');
 rc_check(di_file_check($root,'../invalid',[])===['Referencia inválida'],'Rechaza identificadores no seguros');
}finally{foreach(glob($root.'/*')?:[] as $f)unlink($f);rmdir($root);}

$pw=password_hash('fictional-test-password',PASSWORD_DEFAULT);$cfgTest=['admin_email'=>'admin@example.invalid','admin_password_hash'=>$pw];
$testData=['accounts'=>['acct'=>['role'=>'company','company'=>'company-a','hash'=>$pw]]];
$sess=['role'=>'company','company'=>'company-a','account'=>'acct','credential'=>hash('sha256',$pw)];
rc_check(auth_session_valid($testData,$cfgTest,$sess),'Sesion vigente con identidad y rol coincidentes');
$testData['accounts']['acct']['company']='company-b';rc_check(!auth_session_valid($testData,$cfgTest,$sess),'Cambio de empresa invalida sesion');
$testData['accounts']['acct']['company']='company-a';$testData['accounts']['acct']['role']='tutor';rc_check(!auth_session_valid($testData,$cfgTest,$sess),'Cambio de rol invalida sesion');
unset($testData['accounts']['acct']);rc_check(!auth_session_valid($testData,$cfgTest,$sess),'Cuenta revocada invalida sesion');
rc_check(auth_session_valid($testData,$cfgTest,['role'=>'tutor','admin_tutor_mode'=>true,'credential'=>hash('sha256',$pw)]),'Modo docente administrativo conserva identidad');
$_SESSION=['role'=>'company','company'=>$e];
$common=['scope'=>'course_common','course'=>$c,'company'=>'','student'=>'','shared'=>true];
rc_check(common_doc_access($d,$common),'Empresa asignada accede documento comun vigente');
$common['replaced_by']='new';rc_check(!common_doc_access($d,$common)&&!common_doc_active($common),'Documento comun sustituido queda restringido');
$_SESSION=['role'=>'admin'];rc_check(common_doc_access($d,$common),'Centro conserva documento comun sustituido');
$tmp=sys_get_temp_dir().'/dualfp-security-'.uid();mkdir($tmp,0700);mkdir($tmp.'/files',0700);
try{
 $id=str_repeat('a',24);$sym=str_repeat('b',24);file_put_contents($tmp.'/files/'.$id,'test');symlink($tmp.'/files/'.$id,$tmp.'/files/'.$sym);
 rc_check(private_document_bytes($tmp,$id,hash('sha256','test'))==='test','Lectura privada verifica contenido devuelto');
 rc_check(private_document_bytes($tmp,$id,hash('sha256','bad'))===null,'Lectura bloquea contenido alterado');
 rc_check(private_document_bytes($tmp,$sym)===null&&private_document_bytes($tmp,'../invalid')===null,'Lectura bloquea enlaces simbolicos y rutas invalidas');
}finally{foreach(glob($tmp.'/files/*')?:[] as $f)unlink($f);rmdir($tmp.'/files');rmdir($tmp);}

$stRecovery=['company'=>'T1','tutor'=>'t1','group'=>'g1'];$recRecovery=$stRecovery+['state'=>'Pendiente'];
rc_check(fc_recovery_current($stRecovery,$recRecovery),'Recuperacion de asignacion vigente');
$recRecovery['assignment_ended_at']='2026-11-28';rc_check(!fc_recovery_current($stRecovery,$recRecovery),'Retorno a empresa no reactiva recuperacion archivada');

$u='https://example.invalid/empresa';$fake='https://example.invalid/inventada';
$company=['name'=>'Empresa ficticia','zone'=>'Alcalá','source'=>$u,'emails'=>'info@example.invalid'];
$message=['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode(['companies'=>[$company,array_replace($company,['source'=>$fake])]]),'annotations'=>[]]]];
$search=['type'=>'web_search_call','status'=>'completed','action'=>['type'=>'search','sources'=>[['type'=>'url','url'=>$u]]]];
$x=['status'=>'completed','output'=>[$search,$message]];$parsed=aw_parse($x,5);
rc_check(count($parsed['rows']??[])===1&&$parsed['diagnostic']['discarded']===1&&$parsed['diagnostic']['citations']===0,'Prospeccion admite fuentes acreditadas por herramienta y descarta URL inventada');
$x['output'][0]['action']['sources']=[];$x['output'][1]['content'][0]['annotations']=[['type'=>'url_citation','url'=>$u]];
$parsed=aw_parse($x,5);rc_check(count($parsed['rows']??[])===1&&$parsed['diagnostic']['citations']===1,'Prospeccion conserva compatibilidad con citas en respuesta');
$x['output'][0]['status']='failed';rc_check(isset(aw_parse($x,5)['error']),'No admite citas sin busqueda completada');
$x['output'][0]['status']='completed';$x['output'][1]['content'][0]['annotations']=[];rc_check(isset(aw_parse($x,5)['error']),'No admite busqueda sin referencias');

$cal=$d;$cal['feoe_calendar'][$c]['students']['A01']=[];$cal['feoe_calendar'][$c]['closed_days']=[];$cal['feoe_calendar'][$c]['students']['A01']['pattern']=['group'=>$g,'start'=>'2027-01-11','end'=>'2027-01-29','week'=>[1=>360],'segments'=>[['start'=>'2027-01-11','end'=>'2027-01-15','week'=>[1=>360,3=>360,5=>360]],['start'=>'2027-01-25','end'=>'2027-01-29','week'=>[2=>240,4=>240]]]];
$cal['feoe_calendar'][$c]['closed_days']['2027-01-13']='No lectivo ficticio';$cal['feoe_calendar'][$c]['students']['A01']['days']['2027-01-19']=['minutes'=>90,'reason'=>'Excepción ficticia'];
rc_check(fc_minutes($cal,$c,'A01','2027-01-11')===360&&fc_minutes($cal,$c,'A01','2027-01-13')===0&&fc_minutes($cal,$c,'A01','2027-01-18')===0&&fc_minutes($cal,$c,'A01','2027-01-26')===240,'Tramos independientes, festivos y huecos');
rc_check(fc_minutes($cal,$c,'A01','2027-01-19')===90&&array_sum(fc_dates($cal,$c,'A01'))===1290,'Excepciones y cálculo exacto de tramos');

$old=['name'=>'Empresa ficticia SL','zone'=>'Alcalá','website'=>'','phone'=>'922111111','emails'=>''];$candidate=['name'=>'Empresa ficticia SL','zone'=>'Alcalá','municipality'=>'Guía de Isora','locality'=>'Alcalá','website'=>'https://example.invalid','phone'=>'922222222','emails'=>'info@example.invalid','nif'=>'12345678Z','trade_name'=>'Empresa ficticia SL'];
rc_check(aq_identity($old,$candidate),'Identidad con nombre y localidad coincidentes');
$patch=aq_patch($old,$candidate);rc_check(isset($patch['website'],$patch['emails'])&&!isset($patch['phone'],$patch['nif'],$patch['trade_name']),'Enriquecimiento solo ausentes, no DNI ni nombre redundante');
rc_check(!aq_identity($old,array_replace($candidate,['zone'=>'Arona','municipality'=>'Arona','locality'=>'Arona'])),'No confunde ubicación diferente');
rc_check(!aq_identity(['name'=>'Empresa ficticia SL'],$candidate),'Nombre sin ubicación ni dominio no basta');
$loc=company_location_update(['zone'=>'Alcalá · referencia anterior'],['municipality'=>'Guía de Isora','locality'=>'Alcalá','postal_code'=>'38686']);
rc_check($loc['zone']==='Guía de Isora · Alcalá'&&$loc['location_legacy']===['Alcalá · referencia anterior'],'Ubicación canónica conserva referencia previa');
rc_check(company_zone_label(['municipality'=>'Arona','locality'=>'Arona'])==='Arona','Ubicación sin duplicar municipio y localidad');

$full=['name'=>'Empresa','sector'=>'Administración','address'=>'Calle ficticia 1','municipality'=>'Guía de Isora','locality'=>'Alcalá','postal_code'=>'38686','website'=>'https://example.invalid','emails'=>'info@example.invalid','phone'=>'922111111'];
rc_check(!aq_basic_missing($full)&&isset(aq_missing($full)['trade_name']),'Nombre comercial y NIF adicionales no cuentan como falta básica');
rc_check(!aq_review_due($full,['version'=>2,'snapshot'=>aq_snapshot($full),'state'=>'Revisada'])&&aq_review_due($full,[]),'Filtro separa fichas ya analizadas');

$badloc=aq_new_location(['name'=>'Empresa','zone'=>'Referencia libre','municipality'=>'Inventado','locality'=>'Inventado','postal_code'=>'12345']);
rc_check(!isset($badloc['municipality'],$badloc['postal_code'])&&$badloc['zone']==='Referencia libre','Prospección no introduce ubicación estructurada no reconocida');
rc_check(!aw_url('https://usuario@example.invalid/fuente'),'Rechaza fuentes con credenciales');

$postal=tempnam(sys_get_temp_dir(),'postal-fixture-');
file_put_contents($postal,"codigo_postal,municipio_nombre,entidad_singular_nombre,nucleo_nombre\n38650,Arona,Cristianos (Los),Los Cristianos\n38660,Arona,Américas (Las),Las Américas\n");
$cat=location_catalogue_read($postal);unlink($postal);
rc_check(($cat['Arona']['Los Cristianos']??[])===['38650']&&!isset($cat['Arona']['Los Cristianos ']),'Catálogo limpia espacio residual tras invertir artículo');
rc_check(location_canonical(['municipality'=>'ARONA','locality'=>'Los Cristianos ','postal_code'=>'38650'],$cat)===['municipality'=>'Arona','locality'=>'Los Cristianos','postal_code'=>'38650'],'Normalización de ubicación reconoce selección anterior');
rc_check(location_canonical(['municipality'=>'Arona','locality'=>'Cristianos (Los)','postal_code'=>'38650'],$cat)['locality']==='Los Cristianos','Alias con artículo al final');
rc_check(location_canonical(['municipality'=>'Arona','locality'=>'Alcalá','postal_code'=>'38650'],$cat)['locality']==='Alcalá','No inventa correspondencia para localidad ajena');

$cat=['Guía de Isora'=>['Guía de Isora'=>['38680'],'Alcalá'=>['38686']]];
rc_check(aq_local_patch(['zone'=>'Guía de Isora'],$cat)===['municipality'=>'Guía de Isora'],'Municipio inequívoco sin inventar localidad ni CP');
rc_check(aq_local_patch(['zone'=>'Alcalá'],$cat)===['municipality'=>'Guía de Isora','locality'=>'Alcalá','postal_code'=>'38686'],'Completa localidad y CP únicos desde catálogo');
rc_check(aq_identity(['name'=>'Marca ficticia','zone'=>'Guía de Isora','phone'=>'922 851 256','address'=>'Calle Las Veredas 12'],['name'=>'Empresa ficticia SL','trade_name'=>'Marca ficticia','zone'=>'Guía de Isora','phone'=>'+34 922851256','address'=>'C/ Las Veredas 12 bajo']),'Identidad con marca y datos de contacto coincidentes');
$e=['name'=>'Prueba'];$r=['version'=>2,'snapshot'=>aq_snapshot($e),'state'=>'Sin datos adicionales'];
rc_check(aq_processed($e,$r)&&!aq_processed($e,array_replace($r,['state'=>'Error de consulta'])),'Procesadas distingue resultados terminados de errores');

$tpCat=['Arona'=>['Los Cristianos'=>['38650'],'Las Américas'=>['38660']],'Adeje'=>['Costa Adeje'=>['38660']]];
rc_check(count(tp_plan('advisory',array_keys(tp_lines('advisory'))))===8,'Prospección ocho líneas iniciales');
$tpRow=['name'=>'Despacho ficticio','zone'=>'Los Cristianos','municipality'=>'Arona','locality'=>'Los Cristianos','address'=>'Calle Ficticia 1','phone'=>'922111111','source'=>'https://example.invalid/a'];
rc_check(tp_scope($tpRow,'Arona','Los Cristianos',$tpCat)&&!tp_scope(array_replace($tpRow,['municipality'=>'Adeje']),'Arona','Los Cristianos',$tpCat),'Filtro territorial excluye municipio ajeno');
$tp=['municipality'=>'Arona','locality'=>'Los Cristianos','sector'=>'Asesorías','plan'=>tp_plan('advisory',array_keys(tp_lines('advisory'))),'budget'=>20,'history'=>[],'rows'=>[],'dry'=>0,'state'=>'Preparada','revision'=>'test'];
$tpD=['companies'=>[]];$st=tp_next($tp);$s=tp_ingest($tp,[$tpRow,$tpRow,array_replace($tpRow,['name'=>'Fuera','municipality'=>'Adeje'])],$tpD,$tpCat,$st);
rc_check($s['new']===1&&$s['repeated']===1&&$s['outside']===1&&count($tp['rows'])===1,'Acumula sin repetir y descarta zona incompatible');
$s=tp_ingest($tp,[array_replace($tpRow,['name'=>'Marca relacionada'])],$tpD,$tpCat,$st);rc_check($s['related']===1&&count($tp['rows'])===2,'Marca relacionada no se fusiona');
foreach($tp['plan'] as $line)$tp['history'][]=['kind'=>'discover']+$line;
rc_check(tp_next($tp)['kind']==='refine','Ampliación después de todas las líneas');
$tp['history'][]=['kind'=>'refine'];$tp['history'][]=['kind'=>'refine'];$tp['dry']=2;
rc_check(tp_next($tp)['kind']==='verify','Saturación da paso a comprobación individual');
$tp['budget']=count($tp['history']);rc_check(tp_next($tp)===null,'No supera presupuesto autorizado');

$contact=['data'=>['name'=>'Contacto ficticio','phone'=>'922111111','emails'=>'','source'=>'https://example.invalid/a']];
rc_check(!tp_contact_ready($contact),'Sin correo no se puede importar');
$contact['data']['emails']='info@example.invalid';rc_check(tp_contact_ready($contact),'Teléfono y correo publicados con fuente habilitan revisión');
$contact['data']['phone']='123';rc_check(!tp_contact_ready($contact),'Teléfono inválido bloquea importación');
$tp['budget']=20;$tp['rows']=['a'=>['data'=>['name'=>'A','phone'=>'922111111','emails'=>'','source'=>'https://example.invalid/a'],'verified'=>true],'b'=>['data'=>['name'=>'B','phone'=>'','emails'=>'info@example.invalid','source'=>'https://example.invalid/b'],'verified'=>true]];
$tp['history'][]=['kind'=>'verify','candidate'=>'a'];rc_check(tp_next($tp)['candidate']==='b','Continúa buscando contactos aunque ficha ya investigada; reparte intentos');

foreach(['juridico','asesores','contageneral','asesoriaconsulting','hola','info','fiscal','laboral'] as $box)rc_check(aw_public_mail($box.'@example.invalid'),'Buzón departamental admitido: '.$box);
rc_check(!aw_public_mail('nombre.apellido@example.invalid')&&!aw_public_mail('info-invalido'),'Rechaza correo nominativo y sintaxis inválida');

/* Withdrawal, reactivation and reassignment with isolated fixture. */
$w=seed(json_decode(file_get_contents(__DIR__.'/fixture.json'),true,512,JSON_THROW_ON_ERROR));camp_init($w);
$_SESSION=['role'=>'admin'];$wc=$w['settings']['active'];$ws='A01';$we=(string)array_key_first($w['companies']);$wg=$w['students'][$wc][$ws]['group'];
$w['students'][$wc][$ws]['name']='Alumno ficticio FEOE';
$w['students'][$wc][$ws]['company']=$we;$w['students'][$wc][$ws]['site']='';$w['students'][$wc][$ws]['tutor']='';
$w['links'][$wc][$we]['confirmed']=3;
$w['attendance'][$wc][$ws]['2026-11-02']=['company'=>$we,'day'=>'2026-11-02','status'=>'Asistencia','minutes'=>360,'reviewed'=>true];
$w['docs']['withdraw-fixture']=['course'=>$wc,'company'=>$we,'student'=>$ws,'shared'=>true];
$w['feoe_calendar'][$wc]['students'][$ws]['days']['2026-11-03']=['minutes'=>360,'reason'=>'Fixture'];
$beforeNeed=bp_group_needs($w,$wc,groups(course($w,$wc)))[$wg]['students'];
rc_check(isset(fc_plan_students($w,$wc,$wg)[$ws]),'Alumno identificado inicialmente elegible para planificar');
$beforeRevision=ga_assign_revision($w,$wc,$wg);$beforeCount=count_assigned($w,$wc,$we);
ga_set_status($w,$wc,$ws,'withdraw','Renuncia de prueba');
rc_check(ga_withdrawn($w['students'][$wc][$ws])&&empty($w['students'][$wc][$ws]['company']),'Renuncia libera asignacion sin borrar ficha');
rc_check(count_assigned($w,$wc,$we)===$beforeCount-1,'Renuncia devuelve plaza a empresa');
rc_check(!empty($w['docs']['withdraw-fixture']['assignment_archived_at']),'Renuncia archiva acceso documental anterior');
rc_check(fc_previous_totals($w,$wc,$ws,'2026-11-29')['reviewed']===360,'Renuncia conserva horas revisadas');
rc_check(fc_dates($w,$wc,$ws)===[]&&fc_minutes($w,$wc,$ws,'2026-11-03')===0,'Renuncia suspende calendario');
rc_check(!isset(fc_plan_students($w,$wc,$wg)[$ws]),'Renuncia excluida de planificacion colectiva');
rc_check(bp_group_needs($w,$wc,groups(course($w,$wc)))[$wg]['students']===$beforeNeed-1,'Renuncia reduce demanda de plazas');
rc_check($beforeRevision!==ga_assign_revision($w,$wc,$wg),'Renuncia invalida editor colectivo anterior');
ga_set_status($w,$wc,$ws,'reactivate','Reactivacion de prueba');
rc_check(!ga_withdrawn($w['students'][$wc][$ws])&&empty($w['students'][$wc][$ws]['company']),'Reactivacion sin recuperar plaza');
rc_check(count($w['student_feoe_history'][$wc][$ws])===2,'Historial de renuncia y reactivacion');
rc_check(isset(fc_plan_students($w,$wc,$wg)[$ws]),'Reactivacion permite planificar');
$w['students'][$wc][$ws]['company']=$we;
rc_check(!ga_document_current($w,$w['docs']['withdraw-fixture']),'Reasignacion no reactiva documento archivado');
rc_check(fc_previous_totals($w,$wc,$ws,'2026-11-29')['reviewed']===360,'Reasignacion conserva horas historicas');
