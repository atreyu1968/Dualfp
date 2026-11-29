<?php
declare(strict_types=1);
function h($v): string {return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function uid(): string {return bin2hex(random_bytes(12));}
function fail(string $m,int $code=400): never {
 if(ob_get_level()>0)ob_clean();
 http_response_code($code);header('Content-Type: text/html; charset=UTF-8');header('Cache-Control: no-store');
 $role=$_SESSION['role']??'';$title=match($code){403=>'Acceso no autorizado',404=>'Página no encontrada',409=>'Operación no disponible',default=>$code>=500?'Servicio no disponible':'No se ha podido completar la operación'};
 $home=match($role){'admin'=>'dashboard','tutor'=>'teacher','company'=>'portal',default=>'login'};
 echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.h($title).' · DualFP Conecta</title><link rel="icon" href="favicon-dualfp.png?v=314"><link rel="stylesheet" href="style.css?v=3141"></head><body class="error-ui"><header class="error-header"><a class="brand" href="index.php?v=landing"><div class="brand-lockup"><img src="logo-dualfp.png?v=314" alt="DualFP Conecta"><small>Administración y Gestión</small></div></a></header><main class="error-main"><section class="error-card" aria-labelledby="error-title"><div class="error-number">'.h($code).'</div><p class="eyebrow">DUALFP CONECTA</p><h1 id="error-title">'.h($title).'</h1><p>'.h($m).'</p>';
 if($code===403)echo '<p class="muted">Compruebe que ha iniciado sesión con el perfil adecuado. Si necesita permisos adicionales, contacte con la administración del centro.</p>';
 // Return only to an allowlisted local screen; never replay a POST.
 $action=is_string($_POST['action']??null)?$_POST['action']:'';
 $routes=['teacher_invite'=>'teachers','teacher_grant'=>'teachers','student'=>'students','student_csv_import'=>'students','newcompany'=>'directory','linkcompany'=>'directory','admin_settings'=>'settings','mail_settings'=>'settings','settings'=>'settings','group'=>'courses','newcourse'=>'courses','camp_create'=>'campaigns'];
 $target=$role==='admin'?($routes[$action]??''):'';
 $courseId=is_string($_POST['c']??null)?$_POST['c']:'';
 $returnUrl=$target!==''?'index.php?'.http_build_query(array_filter(['v'=>$target,'c'=>$courseId],fn($v)=>$v!=='')):'';
 echo '<div class="error-actions">';
 if($returnUrl!=='')echo '<a class="button" href="'.h($returnUrl).'">Volver a la gestión</a>';
 echo '<a class="button'.($returnUrl!==''?' secondary':'').'" href="index.php?v='.h($home).'">'.($role?'Volver a mi panel':'Iniciar sesión').'</a><a class="button secondary" href="index.php?v=landing">Página principal</a>';
 if($role&&!empty($_SESSION['csrf']))echo '<form method="post" action="index.php">'.post_hidden('logout').'<button class="secondary" type="submit">Cerrar sesión</button></form>';
 echo '</div></section></main></body></html>';exit;
}
function local_redirect(string $q=''):string{
 if(str_starts_with($q,'index.php?'))$q=substr($q,9);
 if($q!==''&&(!str_starts_with($q,'?')||preg_match('/[\\r\\n]/',$q)))return 'index.php';
 return 'index.php'.$q;
}
function go(string $q=''): never {header('Location: '.local_redirect($q),true,303);exit;}
function field(string $k,int $max=500): string {$v=$_POST[$k]??'';if(!is_string($v)||strlen($v)>$max)fail('Campo inválido: '.$k);return trim($v);}
function integer(string $k,int $max=500): int {$v=filter_var($_POST[$k]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>$max]]);if($v===false)fail('Cantidad inválida');return $v;}
function email(string $k): string {$v=strtolower(field($k,254));if(!filter_var($v,FILTER_VALIDATE_EMAIL))fail('Correo no válido');return $v;}
function require_admin(): void {if(($_SESSION['role']??'')!=='admin')fail('Acceso no autorizado',403);}
function require_company(): string {if(($_SESSION['role']??'')!=='company')fail('Acceso no autorizado',403);return $_SESSION['company'];}
function course(array $d,string $id): array {if(!isset($d['courses'][$id]))fail('Curso inexistente',404);return $d['courses'][$id];}
function editable(array $d,string $id): void {if(course($d,$id)['closed'])fail('Curso cerrado: solo consulta',403);}
function company(array $d,string $id): array {$id=master_id($id);if(!isset($d['companies'][$id]))fail('Empresa inexistente',404);return $d['companies'][$id];}
function participation(array $d,string $cid,string $eid): array {if(!isset($d['links'][$cid][$eid]))fail('Empresa no vinculada a este curso',404);return $d['links'][$cid][$eid];}
function audit(array &$d,string $event,string $cid='',string $eid=''): void {$d['audit'][]=['at'=>date(DATE_ATOM),'role'=>$_SESSION['role']??'public','event'=>$event,'course'=>$cid,'company'=>$eid];}
function seed(?array $initialCompanies=null): array {$d=['settings'=>['center'=>'IES Manuel Martín González','contact'=>'38001553@gobiernodecanarias.org','tutor'=>'','external'=>'','privacy'=>'','public'=>false,'active'=>'2026-2027','rate'=>3.5,'reference'=>'2025/2026','boc'=>'https://www.gobiernodecanarias.org/boc/2026/230/3988.html'],'courses'=>[],'companies'=>[],'links'=>[],'students'=>[],'docs'=>[],'accounts'=>[],'invites'=>[],'audit'=>[],'attempts'=>[]];$c='2026-2027';$d['courses'][$c]=['name'=>'2026/2027','closed'=>false,'groups'=>['g1'=>['cycle'=>'ga','level'=>'1','label'=>'','name'=>'1.º CFGM Gestión Administrativa','target'=>28,'hours'=>0,'start'=>'','end'=>'']]];$d['links'][$c]=[];foreach(($initialCompanies??json_decode(file_get_contents(__DIR__.'/seed.json'),true,512,JSON_THROW_ON_ERROR)) as $e){$id=$e['id'];$d['companies'][$id]=['name'=>$e['name'],'zone'=>$e['zone'],'sector'=>$e['sector'],'kind'=>$e['kind'],'emails'=>$e['emails'],'phone'=>$e['phone'],'contact'=>$e['contact'],'nif'=>'','address'=>'','tutors'=>[],'sites'=>[]];$d['links'][$c][$id]=['status'=>$e['status'],'requested'=>$e['requested'],'confirmed'=>$e['confirmed'],'group'=>'g1','notes'=>$e['notes'],'next'=>$e['next'],'history'=>$e['history'],'snapshot'=>null];}for($i=1;$i<=28;$i++)$d['students'][$c]['A'.str_pad((string)$i,2,'0',STR_PAD_LEFT)]=['name'=>'','group'=>'g1','zone'=>'','company'=>'','site'=>'','tutor'=>'','notes'=>''];return $d;}
function load_db(string $dir): array {$file=$dir.'/data.json';return is_file($file)?json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR):seed(is_file($dir.'/seed.json')?json_decode(file_get_contents($dir.'/seed.json'),true,512,JSON_THROW_ON_ERROR):null);}
function save_db(string $dir,array $d): void {$tmp=tempnam($dir,'db-');chmod($tmp,0600);$s=json_encode($d,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);if(file_put_contents($tmp,$s)!==strlen($s)||!rename($tmp,$dir.'/data.json')){ @unlink($tmp);fail('Error al guardar',500);}}
function auth_doc(array $d,array $doc): bool {if(!empty($doc['assignment_archived_at'])&&!in_array($_SESSION['role']??'',['admin','tutor'],true))return false;if(($_SESSION['role']??'')==='business_tutor')return bt_doc($d,$doc);if(($doc['scope']??'')==='course_common')return common_doc_access($d,$doc);if(($_SESSION['role']??'')==='admin')return true;if(($_SESSION['role']??'')==='tutor')return isset($d['links'][$doc['course']][$doc['company']])&&isset(tutor_groups($d,$doc['course'])[$d['links'][$doc['course']][$doc['company']]['group']]);return empty($doc['replaced_by'])&&empty($doc['withdrawn'])&&($_SESSION['role']??'')==='company'&&master_id($doc['company'])===$_SESSION['company']&&$doc['shared']&&isset($d['links'][$doc['course']][$doc['company']])&&(empty($doc['student'])||($d['students'][$doc['course']][$doc['student']]['company']??null)===$doc['company']);}
function csv(array $rows): string {$f=fopen('php://temp','r+');fwrite($f,"\xEF\xBB\xBF");foreach($rows as $row){$row=array_map(fn($v)=>preg_match('/^[\s]*[=+@-]/',(string)$v)?"'".$v:$v,$row);fputcsv($f,$row,';','"','');}rewind($f);return stream_get_contents($f);}
function safe_name(string $n): string {return substr(preg_replace('/[^a-zA-Z0-9._-]/','_',iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$n)?:'documento'),0,120);}
function download(string $name,string $data,string $type): never {header('Content-Type: '.$type);header('Content-Disposition: attachment; filename="'.safe_name($name).'"');header('Content-Length: '.strlen($data));echo $data;exit;}
// ZIP sin extensión ZipArchive; tamaño total limitado antes de construirlo.
function zip_bytes(array $files): string {$out='';$central='';$count=0;foreach($files as $name=>$data){$n=strlen($name);$len=strlen($data);$crc=crc32($data);$offset=strlen($out);$out.=pack('VvvvvvVVVvv',0x04034b50,20,0,0,0,33,$crc,$len,$len,$n,0).$name.$data;$central.=pack('VvvvvvvVVVvvvvvVV',0x02014b50,20,20,0,0,0,33,$crc,$len,$len,$n,0,0,0,0,0,$offset).$name;$count++;}return $out.$central.pack('VvvvvVVv',0x06054b50,0,0,$count,$count,strlen($central),strlen($out),0);}
function post_hidden(string $action,array $params=[]): string {$s='<input type="hidden" name="csrf" value="'.h($_SESSION['csrf']).'"><input type="hidden" name="action" value="'.h($action).'">';foreach($params as $k=>$v)$s.='<input type="hidden" name="'.h($k).'" value="'.h($v).'">';return $s;}
function input(string $k,string $label,$v='',string $type='text',bool $req=false): void {echo '<label>'.h($label).'<input name="'.h($k).'" type="'.h($type).'" value="'.h($v).'" '.($req?'required':'').'></label>';}
function area(string $k,string $label,$v=''): void {echo '<label>'.h($label).'<textarea name="'.h($k).'" rows="3">'.h($v).'</textarea></label>';}
function select_field(string $k,string $label,array $opts,$v='',bool $required=false): void {echo '<label>'.h($label).'<select name="'.h($k).'"'.($required?' required':'').'>';foreach($opts as $id=>$n)echo '<option value="'.h($id).'"'.((string)$id===(string)$v?' selected':'').'>'.h($n).'</option>';echo '</select></label>';}
function groups(array $c): array {return array_map(fn($g)=>$g['name'],$c['groups']);}
function count_assigned(array $d,string $cid,string $eid): int {return count(array_filter($d['students'][$cid]??[],fn($s)=>$s['company']===$eid));}
function set_profile(array &$e): void {$old=$e;foreach(['name','sector','emails','phone','contact','nif','address'] as $k)$e[$k]=field($k,500);if(array_key_exists('zone',$_POST))$e['zone']=field('zone',500);if(array_key_exists('trade_name',$_POST))$e['trade_name']=field('trade_name',500);if(array_key_exists('website',$_POST)){$web=field('website',500);if($web&&!company_web_valid($web))fail('Web: introduzca una URL HTTP o HTTPS válida');$e['website']=$web;}foreach(['map','route','location_source'] as $k)if(array_key_exists($k,$_POST)){$v=field($k,1000);if($v&&!location_safe_url($v))fail('URL de ubicación inválida');$e[$k]=$v;}if(array_key_exists('location_note',$_POST))$e['location_note']=field('location_note',500);if(array_key_exists('municipality',$_POST))$e=company_location_update($e,location_post($old));$e['zone']=$e['zone']??'';if(!$e['name'])fail('Nombre obligatorio');$kind=field('kind');if(!in_array($kind,['Empresa','Organismo','Asociación'],true))fail('Tipo incorrecto');$e['kind']=$kind;}

function ag_cycles(): array {return ['sa'=>'CFGB Servicios Administrativos','ga'=>'CFGM Gestión Administrativa','af'=>'CFGS Administración y Finanzas','ad'=>'CFGS Asistencia a la Dirección'];}
function ag_activities(): array {return ['sa'=>'Archivo, digitalización, comunicación básica y apoyo de oficina.','ga'=>'Facturación, documentación comercial, contabilidad auxiliar, atención al cliente y apoyo administrativo.','af'=>'Gestión contable y financiera, fiscalidad, aprovisionamiento, tesorería y recursos humanos.','ad'=>'Organización de agendas, comunicación profesional, documentación, eventos y apoyo a dirección.'];}

// Oferta FEOE del centro: seis combinaciones de ciclo y nivel.
function ag_feoe_groups(): array {
    $cycles=ag_cycles(); $allowed=['sa'=>['2'],'ga'=>['1','2'],'af'=>['1','2'],'ad'=>['2']]; $out=[];
    foreach($allowed as $cycle=>$levels)foreach($levels as $level)$out[$cycle.':'.$level]=$level.'.º '.$cycles[$cycle];
    return $out;
}
function ag_feoe_allowed(string $cycle,string $level): bool {return isset(ag_feoe_groups()[$cycle.':'.$level]);}

/** Stable collaboration references: legacy IDs stay unchanged; extra links use master~random. */
function master_id(string $id): string {return explode('~',$id,2)[0];}
function company_links(array $d,string $cid,string $master): array {
    return array_filter($d['links'][$cid]??[],fn($l,$id)=>master_id((string)$id)===$master,ARRAY_FILTER_USE_BOTH);
}
function group_link(array $links,string $master,string $group): ?string {
    foreach($links as $id=>$l)if(master_id((string)$id)===$master&&$l['group']===$group)return (string)$id;
    return null;
}
function new_link_key(array $links,string $master,string $group): string {
    if(group_link($links,$master,$group)!==null)throw new InvalidArgumentException('La empresa ya está vinculada a este grupo.');
    if(!isset($links[$master]))return $master;
    do{$id=$master.'~'.uid();}while(isset($links[$id]));
    return $id;
}
function company_link_scope(array $d,string $cid,string $id): array {
    $master=require_company();
    if(master_id($id)!==$master)fail('Colaboración no autorizada',403);
    return participation($d,$cid,$id);
}
function collaboration_label(array $d,string $cid,string $id): string {
    $l=participation($d,$cid,$id);$e=course_company_profile($d,$cid,$id,$l);
    return $e['name'].' · '.($d['courses'][$cid]['groups'][$l['group']]['name']??$l['group']);
}

function location_safe_url(string $url):bool{
 if(strlen($url)>1000||preg_match('/[\x00-\x20\x7f]/',$url)||!filter_var($url,FILTER_VALIDATE_URL))return false;
 $p=parse_url($url);return is_array($p)&&in_array(strtolower($p['scheme']??''),['http','https'],true)&&!empty($p['host'])&&!isset($p['user'])&&!isset($p['pass']);
}
function company_web_valid(string $url):bool{return strlen($url)<=500&&location_safe_url($url);}
function location_anchor(string $url,string $label):void{
 if($url!==''&&location_safe_url($url))echo '<a class="button secondary" href="'.h($url).'" target="_blank" rel="noopener noreferrer">'.h($label).' ↗</a>';
}
function company_web_link(array $e):void{
 location_anchor($e['website']??'','Web oficial');
 location_anchor($e['map']??'','Mapa de empresa');
 location_anchor($e['route']??'','Cómo llegar a empresa');
 if(!empty($e['location_note']))echo '<small>'.h($e['location_note']).'</small>';
 if(!empty($e['location_source']))location_anchor($e['location_source'],'Fuente de ubicación');
}
function site_map_links(string $name,string $detail,string $zone='',array $site=[]):void{
 $approx=str_starts_with($detail,'Referencia de ubicación (confirmar dirección exacta):');
 if($approx)$detail=trim(substr($detail,strlen('Referencia de ubicación (confirmar dirección exacta):')));
 $hasPlace=trim($detail)!==''||trim($zone)!=='';
 $q=rawurlencode(implode(', ',array_filter([$name,$detail,$zone,'Tenerife, España'])));
 if($approx)echo '<p class="muted">Ubicación orientativa: confirme la dirección antes de desplazarse.</p>';
 echo '<div class="actions location-links">';
 location_anchor($site['web']??'','Web del centro');
 $map=$site['map']??'';$route=$site['route']??'';
 if(!$map&&$hasPlace)$map='https://www.google.com/maps/search/?api=1&query='.$q;
 if(!$route&&$hasPlace)$route='https://www.google.com/maps/dir/?api=1&destination='.$q;
 location_anchor($map,'Ver mapa');location_anchor($route,'Cómo llegar');echo '</div>';
}
function company_location_fallback(array $e):void{
 // Explicit corporate links already appear through company_web_link.
 if(!empty($e['map'])&&!empty($e['route']))return;
 if(!empty($e['address'])){site_map_links($e['name'],$e['address'],$e['zone']??'');return;}
 $zone=trim($e['zone']??'');if(!$zone||in_array(location_norm($zone),['por concretar','tenerife','tenerife sur'],true))return;
 $q=rawurlencode($e['name'].', '.$zone.', Tenerife, España');
 echo '<p class="muted">Centro de trabajo por confirmar.</p>';location_anchor('https://www.google.com/maps/search/?api=1&query='.$q,'Buscar ubicación');
}
function company_locations(array $e):void{
 company_web_link($e);
 if(!empty($e['sites'])){foreach($e['sites'] as $s){echo '<p><strong>'.h($s['name']).'</strong><small>'.h($s['detail']).'</small></p>';site_map_links($s['name'],$s['detail'],site_municipality($s,$e['zone']??''),$s);}}
 else company_location_fallback($e);
}

function location_norm(string $s):string{
 $s=iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$s)?:$s;return trim(preg_replace('/[^a-z0-9]+/',' ',strtolower($s))??'');
}
function location_municipalities():array{
 return ['Adeje','Arafo','Arico','Arona','Buenavista del Norte','Candelaria','El Rosario','El Sauzal','El Tanque','Fasnia','Garachico','Granadilla de Abona','Guía de Isora','Güímar','Icod de los Vinos','La Guancha','La Matanza de Acentejo','La Orotava','La Victoria de Acentejo','Los Realejos','Los Silos','Puerto de la Cruz','San Cristóbal de La Laguna','San Juan de la Rambla','San Miguel de Abona','Santa Cruz de Tenerife','Santa Úrsula','Santiago del Teide','Tacoronte','Tegueste','Vilaflor de Chasna'];
}
function location_matches(string $s):array{
 $norm=' '.location_norm($s).' ';$out=[];
 foreach(location_municipalities() as $m)if(str_contains($norm,' '.location_norm($m).' '))$out[]=$m;
 if(preg_match('/\b(al cala|alcala|playa de san juan|fonsalia|tejina de isora|piedra hincada|himeche|ch io|chio)\b/',$norm))$out[]='Guía de Isora';
 if(preg_match('/\b(los cristianos|el fraile|las galletas|valle de san lorenzo|buzanada|guaza|palm mar)\b/',$norm))$out[]='Arona';
 if(preg_match('/\b(los gigantes|puerto de santiago|tamaimo|argen guicho|arguayo)\b/',$norm))$out[]='Santiago del Teide';
 if(preg_match('/\b(costa adeje|torviscas|playa paraiso|callao salvaje)\b/',$norm))$out[]='Adeje';
 return array_values(array_unique($out));
}
function site_municipality(array $s,string $zone=''):string{
 $explicit=trim($s['municipality']??'');if($explicit!=='')return $explicit;
 $found=location_matches($s['detail']??'');if(count($found)===1)return $found[0];if($found)return '';
 $found=location_matches($zone);return count($found)===1?$found[0]:'';
}
function directory_locations(array $e):array{
 $out=[];foreach($e['sites']??[] as $s)$out[]=['name'=>$s['name'],'detail'=>$s['detail'],'municipality'=>site_municipality($s,$e['zone']??'')];
 if(!$out)$out[]=['name'=>$e['name'],'detail'=>trim(($e['address']??'').' '.($e['zone']??'')),'municipality'=>site_municipality(['detail'=>$e['address']??''],$e['zone']??'')];
 return $out;
}
function directory_location_attrs(array $e):string{return h(json_encode(directory_locations($e),JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE));}
function directory_location_filters():void{
 echo '<label>Municipio del centro de trabajo<select id="municipality-filter"><option value="">Todos los municipios</option>';
 foreach(location_municipalities() as $m)echo '<option>'.h($m).'</option>';
 echo '<option value="__unknown">Sin municipio determinado</option></select></label><label>Centro de trabajo o lugar<input id="site-search" placeholder="Hotel, barrio, calle, polígono…"></label>';
}
function directory_location_summary(array $e):void{
 if(empty($e['sites'])){if(!empty($e['address']))echo '<small>'.h($e['address']).'</small>';return;}
 foreach(directory_locations($e) as $s){$bits=array_filter([$s['name'],$s['municipality'],$s['detail']]);$unique=[];foreach($bits as $b)$unique[location_norm($b)]=$b;echo '<small>'.h(implode(' · ',$unique)).'</small>';}
}
// Only remove unused records. Historical references must not be broken.
function company_link_delete_blockers(array $d,string $cid,string $eid):array{
 $l=$d['links'][$cid][$eid]??null;if(!$l)return ['Colaboración inexistente'];
 $reasons=[];
 if(!empty($d['courses'][$cid]['closed']))$reasons[]='Curso cerrado';
 if(!empty($l['confirmed'])||!empty($l['requested']))$reasons[]='Plazas solicitadas o confirmadas';
 if(!empty($l['history'])||!empty($l['notes'])||!empty($l['next'])||!in_array($l['status']??'',['Identificada','Rechazada'],true))$reasons[]='Seguimiento o actividad registrada';
 foreach($d['students'][$cid]??[] as $s)if(($s['company']??'')===$eid){$reasons[]='Alumnado asignado';break;}
 foreach($d['docs']??[] as $doc)if($doc['course']===$cid&&$doc['company']===$eid){$reasons[]='Documentos asociados';break;}
 foreach($d['campaigns']??[] as $campaign)if($campaign['course']===$cid&&isset($campaign['rows'][$eid])){$reasons[]='Campañas vinculadas';break;}
 foreach($d['inbox']??[] as $m)if(($m['course']??'')===$cid&&($m['link']??'')===$eid){$reasons[]='Mensajes vinculados';break;}
 return $reasons;
}
function company_delete_blockers(array $d,string $master):array{
 $reasons=[];$e=$d['companies'][$master]??null;if(!$e)return ['Ficha inexistente'];if(!empty($e['ever_assigned']))$reasons[]='Historial de alumnado asignado';
 foreach($d['links']??[] as $cid=>$links)foreach($links as $id=>$l)if(master_id((string)$id)===$master)$reasons=array_merge($reasons,company_link_delete_blockers($d,(string)$cid,(string)$id));
 foreach(['accounts','invites','interest_evidence'] as $k)foreach($d[$k]??[] as $v)if(($v['company']??'')===$master){$reasons[]='Cuenta, invitación o evidencia de interés asociada';break;}
 if(!empty($d['campaign_permissions'][$master]))$reasons[]='Permisos de comunicaciones registrados';
 foreach($d['students']??[] as $students)foreach($students as $s)if(($s['company']??'')!==''&&master_id($s['company'])===$master)$reasons[]='Alumnado asignado';
 foreach($d['docs']??[] as $doc)if(master_id((string)$doc['company'])===$master)$reasons[]='Documentos asociados';
 foreach($d['campaigns']??[] as $campaign)foreach($campaign['rows']??[] as $id=>$row)if(master_id((string)$id)===$master)$reasons[]='Campañas vinculadas';
 foreach($d['inbox']??[] as $m)if(($m['link']??'')!==''&&master_id($m['link'])===$master)$reasons[]='Mensajes vinculados';
 return array_values(array_unique($reasons));
}
/** Permanent trash removal: simple prospecting history is not proof of student placement. */
function company_trash_blockers(array $d,string $master):array{
 $e=$d['companies'][$master]??null;if(!$e)return ['Ficha inexistente'];
 if(($e['directory_state']??'')!=='trash')return ['La ficha no está en papelera'];
 $reasons=[];
 if(!empty($e['ever_assigned'])||in_array(true,array_map('boolval',$d['company_course_history'][$master]??[]),true))$reasons[]='Historial de alumnado asignado';
 $ids=[$master];foreach($d['links']??[] as $links)foreach($links as $id=>$l)if(master_id((string)$id)===$master)$ids[]=(string)$id;
 foreach($d['students']??[] as $students)foreach($students as $st)if(master_id((string)($st['company']??''))===$master)$reasons[]='Alumnado asignado';
 foreach(['student_trash'=>'Alumnado en papelera','student_move_history'=>'Historial de cambios de alumnado','attendance'=>'Asistencia','attendance_history'=>'Historial de asistencia','gd_tracking'=>'Seguimiento formativo','gd_tracking_history'=>'Historial formativo','company_followup'=>'Seguimiento de prácticas','docs'=>'Documentos asociados','signature_requests'=>'Documentos y firmas','accounts'=>'Cuentas vinculadas','invites'=>'Invitaciones vigentes o registradas','interest_evidence'=>'Evidencias de interés','campaign_permissions'=>'Permisos de comunicación','inbox'=>'Mensajes recibidos','internal_messages'=>'Mensajes internos','contact_agenda'=>'Agenda vinculada','contact_agenda_history'=>'Historial de agenda','placement_alternatives'=>'Propuestas de plazas','campaign_reminders'=>'Recordatorios','annual_responses'=>'Respuestas empresariales'] as $key=>$label){
  foreach($ids as $id)if(mg_reference($d[$key]??[],$id)){$reasons[]=$label;break;}
 }
 return array_values(array_unique($reasons));
}
/** Remove operational prospecting references; never remove student or document history. */
function company_purge_prospecting(array &$d,string $master):void{
 foreach($d['campaigns']??[] as $cid=>$campaign)foreach(array_keys($campaign['rows']??[]) as $eid)if(master_id((string)$eid)===$master)unset($d['campaigns'][$cid]['rows'][$eid]);
 foreach($d['directory_offers']??[] as $cid=>$offers)unset($d['directory_offers'][$cid][$master]);
 foreach($d['migration_archive']??[] as $cid=>$records)foreach($records as $rid=>$r)if(($r['master']??'')===$master||master_id((string)($r['link_id']??''))===$master)unset($d['migration_archive'][$cid][$rid]);
}
function company_remove(array &$d,string $cid,string $eid,bool $global):void{
 require_admin();editable($d,$cid);participation($d,$cid,$eid);$master=master_id($eid);company($d,$master);
 $reasons=$global?company_delete_blockers($d,$master):company_link_delete_blockers($d,$cid,$eid);
 if($reasons)throw new InvalidArgumentException(implode(' · ',$reasons));
 if($global){
  foreach($d['links'] as $c=>&$links)foreach(array_keys($links) as $id)if(master_id((string)$id)===$master)unset($links[$id]);unset($links);
  unset($d['companies'][$master],$d['campaign_permissions'][$master]);audit($d,'Ficha empresarial eliminada',$cid,$master);
 }else{unset($d['links'][$cid][$eid]);audit($d,'Colaboración empresarial desvinculada',$cid,$eid);}
 unset($_SESSION['imp_batch'],$_SESSION['mc_batch']);
}
function company_remove_ui(array $d,string $cid,string $eid):void{
 $e=company($d,$eid);echo '<section class="card"><h2>Eliminar o desvincular ficha</h2><p>Solo administración. La eliminación es irreversible en los datos activos; las copias de seguridad pueden conservarla. No se eliminan expedientes con actividad o referencias históricas.</p>';
 foreach(['unlink_company'=>'Desvincular de este grupo','delete_company'=>'Eliminar ficha de todos los grupos y cursos'] as $action=>$label){
  $reasons=$action==='delete_company'?company_delete_blockers($d,master_id($eid)):company_link_delete_blockers($d,$cid,$eid);
  echo '<details><summary>'.h($label).'</summary>';if($reasons)echo '<p>No disponible: '.h(implode(' · ',$reasons)).'.</p>';
  else{form_start($action,['c'=>$cid,'e'=>$eid]);input('current_password','Contraseña actual de administración','','password',true);echo '<label class="check"><input type="checkbox" name="confirm" value="yes" required> Confirmo: '.h($label.' · '.$e['name']).'.</label>';end_form($label);}echo '</details>';
 }echo '</section>';
}

// Single source of truth for operational company visibility.
function company_active(array $d,string $id):bool { $master=master_id($id);return isset($d['companies'][$master])&&empty($d['companies'][$master]['directory_state']); }
function active_company_links(array $d,string $cid):array {return array_filter($d['links'][$cid]??[],fn($l,$id)=>company_active($d,(string)$id),ARRAY_FILTER_USE_BOTH);}

function course_company_profile(array $d,string $cid,string $id,array $link):array{return !empty($d['courses'][$cid]['closed'])&&is_array($link['snapshot']??null)?$link['snapshot']:company($d,$id);}

/** Local postal catalogue, derived from INE electoral street directory. */
function location_clean_label(string $value):string{
 $value=trim(preg_replace('/[\p{Z}\s]+/u',' ',$value)??$value);
 $value=preg_replace('/^(.+?)\s*\((El|La|Los|Las)\)$/iu','$2 $1',$value)??$value;
 $value=preg_replace('/^(.+?),\s*(El|La|Los|Las)$/iu','$2 $1',$value)??$value;
 return trim($value);
}
function location_catalogue():array{
 static $catalogue=null;if($catalogue!==null)return $catalogue;
 return $catalogue=location_catalogue_read(__DIR__.'/postal-tenerife.csv');
}
function location_catalogue_read(string $file):array{
 $catalogue=[];$municipalities=[];foreach(location_municipalities() as $m)$municipalities[location_norm($m)]=$m;
 if(!is_readable($file))return $catalogue;
 $fp=fopen($file,'rb');if(!$fp)return $catalogue;
 $header=fgetcsv($fp,0,',','"','');if(!$header){fclose($fp);return $catalogue;}$header[0]=preg_replace('/^\xEF\xBB\xBF/','',$header[0]);
 $idx=array_flip($header);foreach(['codigo_postal','municipio_nombre','entidad_singular_nombre','nucleo_nombre'] as $k)if(!isset($idx[$k])){fclose($fp);return $catalogue;}
 while(($r=fgetcsv($fp,0,',','"',''))!==false){$cp=$r[$idx['codigo_postal']]??'';if(!preg_match('/^38[0-9]{3}$/D',$cp))continue;$raw=location_clean_label($r[$idx['municipio_nombre']]??'');$m=$municipalities[location_norm($raw)]??'';if(!$m)continue;
 foreach(['entidad_singular_nombre','nucleo_nombre'] as $k){$l=location_clean_label($r[$idx[$k]]??'');if(!$l||location_norm($l)==='diseminado')continue;$catalogue[$m][$l][$cp]=$cp;}}
 fclose($fp);foreach($catalogue as &$locs){ksort($locs,SORT_NATURAL|SORT_FLAG_CASE);foreach($locs as &$codes){sort($codes,SORT_STRING);}unset($codes);}unset($locs);return $catalogue;
}
/* Resolve only exact or unambiguous normalized matches, never guess a different locality. */
function location_catalogue_key(string $value,array $keys):string{
 if($value==='')return '';
 if(in_array($value,$keys,true))return $value;
 $norm=location_norm(location_clean_label($value));if($norm==='')return $value;
 $matches=array_values(array_filter($keys,fn($k)=>location_norm(location_clean_label((string)$k))===$norm));
 return count($matches)===1?(string)$matches[0]:$value;
}
function location_canonical(array $v,array $cat):array{
 $m=location_catalogue_key((string)($v['municipality']??''),location_municipalities());
 $l=location_catalogue_key((string)($v['locality']??''),array_keys($cat[$m]??[]));
 return ['municipality'=>$m,'locality'=>$l,'postal_code'=>trim((string)($v['postal_code']??''))];
}
function location_fields(array $record,bool $required=false):void{
 $cat=location_catalogue();$v=location_canonical($record,$cat);$m=$v['municipality'];$l=$v['locality'];$p=$v['postal_code'];
 if(!$cat){echo '<small>Catálogo postal no instalado: datos pendientes de validación.</small>';foreach(['municipality'=>'Municipio','locality'=>'Localidad','postal_code'=>'Código postal'] as $k=>$label)input($k,$label,$record[$k]??'','text',$required);return;}
 echo '<div class="location-cascade" data-catalogue="'.h(json_encode($cat,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE)).'"><div class="fields">';
 $ms=[''=>'Seleccione municipio']+array_combine(location_municipalities(),location_municipalities());if($m&&!isset($ms[$m]))$ms[$m]=$m.' (dato anterior)';
 select_field('municipality','Municipio',$ms,$m,$required);
 $ls=[''=>'Seleccione localidad'];foreach($cat[$m]??[] as $key=>$v)$ls[$key]=$key;if($l&&!isset($ls[$l]))$ls[$l]=$l.' (dato anterior)';select_field('locality','Localidad',$ls,$l,$required);
 $ps=[''=>'Seleccione código postal'];foreach($cat[$m][$l]??[] as $cp)$ps[$cp]=$cp;if($p&&!isset($ps[$p]))$ps[$p]=$p.' (dato anterior)';select_field('postal_code','Código postal',$ps,$p,$required);
 echo '</div><small>Seleccione municipio, localidad y código postal. Los datos anteriores no reconocidos se conservan hasta que los corrija.</small></div>';
}
function location_validate(array $new,array $old=[]):void{$err=location_error($new,$old);if($err!=='')fail($err);}
function location_error(array $new,array $old=[]):string{
 $cat=location_catalogue();$new=location_canonical($new,$cat);$old=location_canonical($old,$cat);
 $m=$new['municipality'];$l=$new['locality'];$p=$new['postal_code'];
 if($p!==''&&!preg_match('/^[0-9]{5}$/D',$p))return 'Código postal: cinco dígitos';
 if($new===$old)return '';
 if(!$cat)return '';
 if(!$m&&($l||$p))return 'Seleccione primero el municipio';if($m&&!in_array($m,location_municipalities(),true))return 'Municipio no reconocido';
 if($l&&!isset($cat[$m][$l]))return 'La localidad «'.$l.'» no figura en el municipio «'.$m.'» del catálogo postal. Revise la selección.';
 if($p&&(!$l||!in_array($p,$cat[$m][$l]??[],true)))return 'El código postal '.$p.' no figura para «'.$l.'» en «'.$m.'». Revise la selección.';
 return '';
}
function location_post(array $old=[]):array{
 $v=[];foreach(['municipality','locality','postal_code'] as $k)$v[$k]=array_key_exists($k,$_POST)?field($k,100):($old[$k]??'');$v=location_canonical($v,location_catalogue());location_validate($v,$old);return $v;
}

/* Keep legal identity in legacy name; trade name is optional and never inferred. */
function company_display(array $e):string{$legal=(string)($e['name']??'');$trade=trim((string)($e['trade_name']??''));return $trade!==''&&strcasecmp($trade,$legal)!==0?$trade.' · '.$legal:$legal;}

/* Course-wide material is explicitly published, never inferred from old internal documents. */
function common_doc_access(array $d,array $doc):bool{
 $cid=(string)($doc['course']??'');$role=$_SESSION['role']??'';
 if(!isset($d['courses'][$cid])||($doc['scope']??'')!=='course_common'||!empty($doc['company'])||!empty($doc['student']))return false;
 if($role==='admin')return true;
 if($role==='tutor')return (bool)tutor_groups($d,$cid);
 if($role!=='company'||empty($doc['shared'])||!empty($doc['withdrawn'])||!empty($doc['replaced_by']))return false;
 $mid=(string)($_SESSION['company']??'');if(!$mid||!company_active($d,$mid))return false;
 foreach($d['students'][$cid]??[] as $st){$lid=(string)($st['company']??'');if($lid!==''&&master_id($lid)===$mid&&isset($d['links'][$cid][$lid]))return true;}return false;
}
function common_doc_active(array $doc):bool{return ($doc['scope']??'')==='course_common'&&empty($doc['withdrawn'])&&empty($doc['replaced_by'])&&!empty($doc['shared']);}

function fc_valid_date(string $s):bool{return preg_match('/^\d{4}-\d{2}-\d{2}$/D',$s)===1&&checkdate((int)substr($s,5,2),(int)substr($s,8,2),(int)substr($s,0,4));}
function fc_minutes(array $d,string $cid,string $sid,string $day):int{
 if(($d['students'][$cid][$sid]['feoe_status']??'')==='withdrawn')return 0;
 if(!fc_valid_date($day))return 0;
 $st=$d['students'][$cid][$sid]??null;if(!$st)return 0;
 $plan=fc_pattern($d,$cid,$sid);
 if(isset($d['feoe_calendar'][$cid]['closed_days'][$day]))return 0;
 $individual=$d['feoe_calendar'][$cid]['students'][$sid]??[];
 if(isset($individual['days'][$day]))return (int)$individual['days'][$day]['minutes'];
 if(empty($plan['start'])||empty($plan['end'])||$day<$plan['start']||$day>$plan['end'])return 0;
 if(!empty($plan['segments'])){
  foreach($plan['segments'] as $s)if($day>=$s['start']&&$day<=$s['end'])return (int)($s['week'][(int)date('N',strtotime($day))]??0);
  return 0;
 }
 return (int)($plan['week'][(int)date('N',strtotime($day))]??0);
}
function fc_dates(array $d,string $cid,string $sid):array{
 if(($d['students'][$cid][$sid]['feoe_status']??'')==='withdrawn')return [];
 $g=fc_pattern($d,$cid,$sid);$dates=[];
 if(fc_valid_date($g['start']??'')&&fc_valid_date($g['end']??'')&&$g['start']<=$g['end']){
  $day=$g['start'];for($i=0;$i<730&&$day<=$g['end'];$i++,$day=date('Y-m-d',strtotime($day.' +1 day')))if(($m=fc_minutes($d,$cid,$sid,$day))>0)$dates[$day]=$m;
 }
 foreach($d['feoe_calendar'][$cid]['students'][$sid]['days']??[] as $day=>$r)if(($m=fc_minutes($d,$cid,$sid,$day))>0)$dates[$day]=$m;ksort($dates);return $dates;
}

/* Notification helpers use explicit account context, not the web session. */
function fc_alert_scope(array $d,string $cid,array $st,string $role,array $acc):bool{
 $lid=(string)($st['company']??'');if($lid===''||!isset($d['links'][$cid][$lid]))return false;
 if($role==='admin')return true;
 if($role==='tutor')return in_array($st['group']??'', $acc['grants'][$cid]??[],true);
 $mid=(string)($acc['company']??'');if(!in_array($role,['company','business_tutor'],true)||$mid===''||master_id($lid)!==$mid||!company_active($d,$mid))return false;
 if($role==='company')return true;$tid=(string)($acc['business_tutor']??'');
 return $tid!==''&&($st['tutor']??'')===$tid&&isset($d['companies'][$mid]['tutors'][$tid])&&strcasecmp((string)($d['companies'][$mid]['tutors'][$tid]['email']??''),(string)($acc['email']??''))===0;
}
function fc_pending_days(array $d,string $cid,string $sid,string $today):array{
 $st=$d['students'][$cid][$sid]??[];$out=[];if(empty($st['company']))return $out;
 foreach(fc_dates($d,$cid,$sid) as $day=>$m){if($day>=$today)continue;$r=$d['attendance'][$cid][$sid][$day]??[];if(!fc_previous_record($st,$r)&&(($r['company']??null)!==$st['company']||!in_array($r['status']??'',['Asistencia','Ausencia justificada','Ausencia no justificada'],true)))$out[$day]=$m;}return $out;
}
function fc_recovery_current(array $st,array $r):bool{
 return empty($r['assignment_ended_at'])&&!empty($st['company'])&&($r['company']??null)===$st['company']&&($r['tutor']??'')===($st['tutor']??'')&&($r['group']??'')===($st['group']??'');
}

/* Individual schedule overrides only the recurring pattern; dated exceptions remain independent. */
function fc_pattern(array $d,string $cid,string $sid):array{
 $st=$d['students'][$cid][$sid]??[];$gid=$st['group']??'';$g=$d['courses'][$cid]['groups'][$gid]??[];
 $p=$d['feoe_calendar'][$cid]['students'][$sid]['pattern']??[];
 $custom=!empty($p)&&($p['group']??'')===$gid;
 return ['start'=>$custom&&isset($p['start'])?$p['start']:($g['start']??''),'end'=>$custom&&isset($p['end'])?$p['end']:($g['end']??''),'week'=>$custom&&isset($p['week'])?$p['week']:($d['feoe_calendar'][$cid]['groups'][$gid]['week']??[]),'custom'=>$custom,'segments'=>$custom?($p['segments']??[]):[]];
}
function fc_period_valid(string $cid,string $start,string $end):bool{
 if(!preg_match('/^(20[0-9]{2})-(20[0-9]{2})$/D',$cid,$m)||(int)$m[2]!==((int)$m[1]+1))return false;
 return fc_valid_date($start)&&fc_valid_date($end)&&$start<=$end&&$start>=$m[1].'-09-01'&&$end<=$m[2].'-08-31';
}

function fc_previous_record(array $st,array $r):bool{
 return !empty($r['company'])&&(!empty($r['assignment_ended_at'])||$r['company']!==($st['company']??''));
}
function fc_previous_totals(array $d,string $cid,string $sid,string $today):array{
 $st=$d['students'][$cid][$sid]??[];$out=['reviewed'=>0,'pending'=>0];
 foreach($d['attendance'][$cid][$sid]??[] as $day=>$r)if($day<=$today&&fc_previous_record($st,$r)&&($r['status']??'')==='Asistencia')$out[empty($r['reviewed'])?'pending':'reviewed']+=max(0,(int)($r['minutes']??0));return $out;
}

/* Read only registered private file identifiers. Validate the returned bytes, not a separate read. */
function private_document_bytes(string $dir,string $id,$hash=null):?string{
 if(!preg_match('/^[a-f0-9]{24}$/D',$id))return null;
 $root=$dir.'/files';$path=$root.'/'.$id;
 if(is_link($root)||is_link($path)||!is_file($path)||!is_readable($path))return null;
 $bytes=@file_get_contents($path,false,null,0,10*1024*1024+1);
 if(!is_string($bytes)||strlen($bytes)>10*1024*1024)return null;
 if($hash!==null&&$hash!==''){
  if(!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash)||!hash_equals($hash,hash('sha256',$bytes)))return null;
 }
 return $bytes;
}
function private_document_require(string $dir,string $id,$hash=null):string{
 $bytes=private_document_bytes($dir,$id,$hash);
 if($bytes===null)fail('Archivo no disponible o integridad no comprobada. Contacte con administración.',409);
 return $bytes;
}


/* Single editable location: zone remains the derived compatibility value. Preserve legacy text. */
function company_zone_label(array $e):string{
 $m=trim((string)($e['municipality']??''));$l=trim((string)($e['locality']??''));
 if($m!==''&&location_norm($m)===location_norm($l))$l='';
 return implode(' · ',array_filter([$m,$l],fn($v)=>$v!==''))?:trim((string)($e['zone']??''));
}
function company_location_update(array $e,array $v):array{
 $old=trim((string)($e['zone']??''));$e=array_replace($e,$v);
 if(!empty($v['municipality'])||!empty($v['locality'])){
  $zone=company_zone_label($e);
  if($old!==''&&location_norm($old)!==location_norm($zone)&&location_norm($old)!==location_norm((string)($v['locality']??''))&&location_norm($old)!==location_norm((string)($v['municipality']??''))){
   $legacy=$e['location_legacy']??[];if(!is_array($legacy))$legacy=[$legacy];if(!in_array($old,$legacy,true))$legacy[]=$old;$e['location_legacy']=$legacy;
  }
  $e['zone']=$zone;
 }
 return $e;
}
function company_location_fields(array $e):void{
 echo '<h3>Ubicación y dirección</h3><div class="fields">';input('address','Dirección postal',$e['address']??'');echo '</div>';
 if(empty($e['municipality'])&&empty($e['locality'])){echo '<details class="legacy-zone"><summary>Referencia de ubicación sin clasificar (opcional)</summary>';input('zone','Referencia libre',$e['zone']??'');echo '<small>Solo si no se conoce la ubicación exacta. La ubicación estructurada tendrá prioridad.</small></details>';}
 else{if(!empty($e['zone'])&&location_norm($e['zone'])!==location_norm(company_zone_label($e))&&!in_array(location_norm($e['zone']),[location_norm((string)($e['municipality']??'')),location_norm((string)($e['locality']??''))],true))echo '<p class="notice">Referencia anterior pendiente de conciliar: '.h($e['zone']).'</p>';}
 location_fields($e);
 if(!empty($e['location_legacy']))echo '<details><summary>Referencias históricas de ubicación</summary><p>'.h(implode(' · ',(array)$e['location_legacy'])).'</p></details>';
}


/* Mandatory company onboarding, independent of the course and of optional marketing consent. */
function company_required_fields():array{return ['name'=>'Razón social','nif'=>'NIF','sector'=>'Actividad o sector','contact'=>'Persona responsable','emails'=>'Correo profesional','phone'=>'Teléfono','address'=>'Dirección postal','municipality'=>'Municipio','locality'=>'Localidad','postal_code'=>'Código postal'];}
function company_profile_issues(array $e):array{
 $errors=[];foreach(company_required_fields() as $k=>$label){
  $val=trim((string)($e[$k]??''));if($val===''||in_array(location_norm($val),['pendiente','por concretar','sin datos','no consta','desconocido','no disponible','n a'],true))$errors[$k]=$label.': obligatorio.';
 }
 if(!isset($errors['emails'])){$mails=preg_split('/[\s,;]+/',trim($e['emails']),-1,PREG_SPLIT_NO_EMPTY);if(!$mails||count(array_filter($mails,fn($m)=>filter_var($m,FILTER_VALIDATE_EMAIL)))!==count($mails))$errors['emails']='Correo profesional no válido.';}
 if(!isset($errors['phone'])&&!preg_match('/^[+0-9(). -]{6,40}$/D',$e['phone']))$errors['phone']='Teléfono no válido.';
 if(!isset($errors['nif'])&&(strlen($e['nif'])>30||!preg_match('/[0-9]/',$e['nif'])))$errors['nif']='Introduzca el identificador fiscal válido de la organización.';
 if(!empty($e['website'])&&!company_web_valid($e['website']))$errors['website']='Web: introduzca una URL HTTP o HTTPS válida o deje el campo vacío.';
 if(!array_intersect_key($errors,array_flip(['municipality','locality','postal_code']))){$err=location_error($e);if($err)$errors['postal_code']=$err;}
 return $errors;
}
function company_onboarding_required(array $d,array $session):bool{
 return ($session['role']??'')==='company'&&!empty($d['accounts'][$session['account']??'']['profile_required'])&& (bool)company_profile_issues($d['companies'][$session['company']??'']??[]);
}
