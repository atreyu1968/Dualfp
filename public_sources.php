<?php
declare(strict_types=1);
if(!defined('FPDUAL_ENTRY')){http_response_code(404);exit;}
function ps_store(string $dir):?PDO{
 if(!class_exists('PDO')||!in_array('sqlite',PDO::getAvailableDrivers(),true)||!is_file($dir.'/borme.sqlite'))return null;
 $db=new PDO('sqlite:'.$dir.'/borme.sqlite',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
 $db->exec('PRAGMA query_only=ON');$db->exec('PRAGMA busy_timeout=2000');return $db;
}
function ps_candidate(array $r):?array{
 $ref=$r['referencia']??'';$source=$r['fuente']??'';
 if(!is_string($ref)||!preg_match('/^(BORME-A-\d{4}-\d+-38):\d{4,8}$/D',$ref,$m)||!is_string($source))return null;
 if($source!=='https://www.boe.es/diario_borme/txt.php?id='.$m[1]&&!preg_match('~^https://www\.boe\.es/borme/dias/\d{4}/\d{2}/\d{2}/pdfs/'.preg_quote($m[1],'~').'\.pdf$~D',$source))return null;
 foreach(['denominacion','municipio','domicilio_social'] as $k)if(!is_string($r[$k]??null)||trim($r[$k])===''||strlen($r[$k])>1000)return null;
 $towns=['arona'=>'Arona','adeje'=>'Adeje','guia de isora'=>'Guía de Isora','santiago del teide'=>'Santiago del Teide'];$town=$towns[location_norm($r['municipio'])]??null;if(!$town)return null;
 return ['ref'=>$ref,'name'=>$r['denominacion'],'town'=>$town,'address'=>$r['domicilio_social'],'source'=>$source];
}
function ps_action(array &$d,string $dir):string{
 require_admin();editable($d,$d['settings']['active']);if(field('confirm')!=='yes')fail('Confirme la decisión.');
 $refs=$_POST['references']??[field('reference',100)];if(!is_array($refs)||count($refs)<1||count($refs)>50)fail('Seleccione entre 1 y 50 candidatos.');foreach($refs as $ref)if(!is_string($ref))fail('Referencia no válida.');$refs=array_values(array_unique($refs,SORT_STRING));$state=field('decision');if(!in_array($state,['reviewed','discarded','pending','import'],true))fail('Decisión no válida');
 $db=ps_store($dir);if(!$db)fail('Repositorio BORME no disponible',409);
 $q=$db->prepare('SELECT payload FROM candidates WHERE reference=?');$validated=[];foreach($refs as $ref){if(!is_string($ref)||strlen($ref)>100)fail('Referencia no válida.');$q->execute([$ref]);$raw=$q->fetchColumn();$r=$raw?ps_candidate(json_decode($raw,true)??[]):null;if(!$r||$r['ref']!==$ref)fail('Candidato no válido',404);
 $validated[$ref]=$r;}
 if($state==='import'){
  $cid=$d['settings']['active'];$idx=imp_index($d['companies']);$created=0;$skipped=0;
  foreach($validated as $ref=>$r){
   $previous=$d['public_source_reviews'][$ref]['state']??'pending';if($previous!=='reviewed'){$skipped++;continue;}
   $name=imp_norm($r['name']);if(!empty($idx['name'][$name])||imp_matches($idx,['name'=>$r['name'],'zone'=>$r['town']])){$skipped++;continue;}
   try{$profile=imp_profile(['name'=>$r['name'],'zone'=>$r['town'],'kind'=>'Empresa','location_source'=>$r['source'],'location_note'=>'Domicilio social BORME (centro de trabajo no confirmado): '.$r['address'].' · '.$ref]);}catch(InvalidArgumentException $e){$skipped++;continue;}
   $id=uid();$profile['municipality']=$r['town'];$profile['borme_reference']=$ref;$profile['registered_address']=$r['address'];$d['companies'][$id]=$profile;imp_index_add($idx,$id,$profile);
   $d['public_source_reviews'][$ref]=['state'=>'imported','at'=>date(DATE_ATOM),'source'=>$r['source'],'name'=>$r['name'],'company'=>$id];
   audit($d,'Alta desde BORME sin centro confirmado',$cid,$id);$created++;
  }
  flash($created.' empresas incorporadas al directorio; '.$skipped.' omitidas por coincidencia, falta de revisión o datos inválidos. Sin asignación de plazas.');return '?v=public_sources&state=reviewed';
 }
 foreach($validated as $ref=>$r){if(($d['public_source_reviews'][$ref]['state']??'')==='imported')continue;$d['public_source_reviews'][$ref]=['state'=>$state,'at'=>date(DATE_ATOM),'source'=>$r['source'],'name'=>$r['name']];}
 audit($d,'Revisión fuente pública: '.$state,$d['settings']['active']);flash(count($validated).' decisiones guardadas. No se ha modificado el directorio.');return '?v=public_sources';
}
function ps_worker_action(array &$d,string $dir):string{
 require_admin();editable($d,$d['settings']['active']);if(field('confirm')!=='yes')fail('Confirme el cambio de configuración.');
 $mode=field('mode');$flag=$dir.'/borme-enabled';
 if($mode==='enable'){
  if(is_link($flag))fail('Archivo de control no válido',409);
  if(!is_file($flag)){
   $fp=@fopen($flag,'x');if(!$fp)fail('No se pudo activar la investigación',503);
   chmod($flag,0600);fclose($fp);
  }
 }elseif($mode==='run'){
  if(!is_file($flag))fail('Autorice primero las investigaciones.',409);
  $tmp=tempnam($dir,'.borme-run-');if(!$tmp)fail('No se pudo preparar la solicitud.',503);
  if(file_put_contents($tmp,json_encode(['requested'=>date(DATE_ATOM)],JSON_THROW_ON_ERROR))===false||!rename($tmp,$dir.'/borme-run-request.json')){@unlink($tmp);fail('No se pudo guardar la solicitud.',503);}
  audit($d,'Investigación BORME solicitada',$d['settings']['active']);flash('Solicitud registrada. El trabajador la recogerá en la próxima comprobación disponible.');return '?v=public_sources';
 }elseif($mode==='pause'){
  if((is_file($flag)||is_link($flag))&&!unlink($flag))fail('No se pudo suspender la investigación',503);
 }else fail('Operación no válida');
 audit($d,'Investigación BORME: '.$mode,$d['settings']['active']);flash($mode==='enable'?'Investigación autorizada para la próxima ejecución programada.':'Investigación suspendida; la ejecución actual terminará la fecha en curso.');return '?v=public_sources';
}
function ps_history_action(array &$d,string $dir):string{
 require_admin();editable($d,$d['settings']['active']);if(field('confirm')!=='yes')fail('Confirme la investigación histórica.');
 $from=field('from');$until=field('until');
 foreach([$from,$until] as $date){$parsed=DateTimeImmutable::createFromFormat('!Y-m-d',$date);if(!$parsed||$parsed->format('Y-m-d')!==$date)fail('Fecha no válida.');}
 if($from<'2009-01-01'||$until>date('Y-m-d')||$from>$until)fail('Intervalo no válido.');
 $job=['id'=>uid(),'from'=>$from,'until'=>$until,'created'=>date(DATE_ATOM)];
 $tmp=tempnam($dir,'.borme-history-');if(!$tmp)fail('No se pudo preparar la investigación',503);
 if(file_put_contents($tmp,json_encode($job,JSON_THROW_ON_ERROR),LOCK_EX)===false||!rename($tmp,$dir.'/borme-history.json')){@unlink($tmp);fail('No se pudo guardar la investigación',503);}
 audit($d,'Investigación histórica BORME: '.$from.' / '.$until,$d['settings']['active']);flash('Intervalo guardado. Se procesará por bloques cuando la investigación esté autorizada.');return '?v=public_sources';
}
function ps_history_ui(array $d,string $dir):void{
 $job=[];$progress=[];foreach(['borme-history.json'=>'job','borme-history-progress.json'=>'progress'] as $name=>$key){$path=$dir.'/'.$name;if(is_file($path)&&filesize($path)<16384){$value=json_decode((string)file_get_contents($path),true);if(is_array($value)){if($key==='job')$job=$value;else $progress=$value;}}}
 echo '<section class="card"><h2>Investigación histórica</h2><p>Procesamiento de hasta 20 fechas por ejecución, después de la consulta reciente. Requiere autorización activa.</p>';
 if($job){echo '<p>Intervalo solicitado: '.h($job['from']??'').' a '.h($job['until']??'').'</p>';if(($progress['id']??null)===($job['id']??null)){echo '<p>'.(!empty($progress['complete'])?'Recorrido finalizado':'Siguiente fecha: '.h($progress['next']??'')).' · Procesadas: '.h((int)($progress['processed']??0)).' · Ya conocidas: '.h((int)($progress['cached']??0)).' · No disponibles: '.h((int)($progress['missing']??0)).'</p>';}else echo '<p>Pendiente de comenzar.</p>';}
 if(empty($d['courses'][$d['settings']['active']]['closed'])){form_start('ps_history');input('from','Desde',$job['from']??'2009-01-01','date',true);input('until','Hasta',$job['until']??date('Y-m-d'),'date',true);echo '<label class="check"><input type="checkbox" name="confirm" value="yes" required> Confirmo sustituir el intervalo solicitado, conservando las publicaciones ya descargadas.</label>';end_form('Programar intervalo histórico');}
 echo '</section>';
}
function ps_worker_ui(array $d,string $dir):void{
 $enabled=is_file($dir.'/borme-enabled');$file=$dir.'/borme-status.json';$status=[];
 if(is_file($file)&&filesize($file)<16384){$value=json_decode((string)file_get_contents($file),true);if(is_array($value))$status=$value;}
 $labels=['running'=>'En ejecución (último estado registrado)','paused'=>'Suspendida','completed'=>'Finalizada','error'=>'Error'];
 echo '<section class="card"><h2>Investigación automática BORME</h2><p>Autorización: <strong>'.($enabled?'Activada':'Suspendida').'</strong> · Último estado registrado: '.h($labels[$status['state']??'']??'Sin ejecuciones registradas').'</p><p>Programación prevista: diariamente a las 09:30, hora canaria. Requiere que el temporizador esté instalado y activo. Puede solicitar una ejecución desde este panel.</p>';
 if($status){echo '<p>Inicio: '.h((string)($status['started']??'—')).' · Fin: '.h((string)($status['finished']??'—')).' · Fecha investigada: '.h((string)($status['day']??'—')).'</p><p>Procesados: '.h((int)($status['processed']??0)).' · Ya registrados: '.h((int)($status['cached']??0)).' · Sin publicación disponible: '.h((int)($status['missing']??0)).'</p>';if(isset($status['error']))echo '<p class="notice">Error registrado: '.h((string)$status['error']).'</p>';}
 if(empty($d['courses'][$d['settings']['active']]['closed'])){form_start('ps_worker',['mode'=>$enabled?'pause':'enable']);echo '<label class="check"><input type="checkbox" name="confirm" value="yes" required> Confirmo el cambio de autorización.</label>';end_form($enabled?'Suspender investigaciones':'Autorizar investigaciones');if($enabled){if(is_file($dir.'/borme-run-request.json'))echo '<p>Solicitud de ejecución pendiente.</p>';form_start('ps_worker',['mode'=>'run']);echo '<input type="hidden" name="confirm" value="yes">';end_form('Investigar ahora');}}
 echo '</section>';
}
function ps_professional_catalog():array{
 return ['gestores'=>['Gestores administrativos','gestorestenerife.org'],'registro'=>['Registro general de gestores','registro.consejogestores.org'],'economistas'=>['Economistas','economistas-sctenerife.es'],'fincas'=>['Administradores de fincas','caftenerife.org'],'abogados'=>['Abogacía','icatf.es']];
}
function ps_professional_validate(array $raw):array{
 $catalog=ps_professional_catalog();$source=$raw['source']??'';$url=$raw['location_source']??'';
 if(!is_string($source)||!isset($catalog[$source])||!is_string($url)||!location_safe_url($url)||strtolower((string)parse_url($url,PHP_URL_SCHEME))!=='https')throw new InvalidArgumentException('Fuente profesional no válida.');
 $host=strtolower((string)parse_url($url,PHP_URL_HOST));$allowed=$catalog[$source][1];
 if($host!==$allowed&&$host!=='www.'.$allowed)throw new InvalidArgumentException('La dirección debe pertenecer al colegio seleccionado.');
 $town=$raw['municipality']??'';if(!in_array($town,['Arona','Adeje','Guía de Isora','Santiago del Teide'],true))throw new InvalidArgumentException('Municipio no válido.');
 $profile=imp_profile(['name'=>$raw['name']??'','zone'=>$town,'kind'=>'Empresa','location_source'=>$url,'location_note'=>'Candidato profesional pendiente de verificar centro de trabajo y actividad actual.','website'=>$raw['website']??'']);
 $profile['municipality']=$town;
 return ['profile'=>$profile,'source'=>$source,'source_url'=>$url];
}
function ps_professional_action(array &$d,string $dir):string{
 require_admin();editable($d,$d['settings']['active']);if(field('confirm')!=='yes')fail('Confirme la consulta individual y la reutilización autorizada de los datos.');
 try{$row=ps_professional_validate(['source'=>field('source'),'location_source'=>field('location_source',1000),'name'=>field('name',500),'municipality'=>field('municipality'),'website'=>field('website',500)]);}catch(InvalidArgumentException $e){fail($e->getMessage());}
 $name=imp_norm($row['profile']['name']);$town=$row['profile']['municipality'];$id=hash('sha256',$name.'|'.$town);
 if(isset($d['professional_candidates'][$id]))fail('Ya existe un candidato profesional con ese nombre y municipio.',409);
 $row['state']='pending';$row['created']=date(DATE_ATOM);$d['professional_candidates'][$id]=$row;
 audit($d,'Candidato profesional registrado',$d['settings']['active']);flash('Candidato registrado para revisión. No se ha modificado el directorio.');return '?v=public_sources';
}
function ps_professional_parse_list(string $contents,string $format):array{
 if(strlen($contents)>262144||!preg_match('//u',$contents))throw new InvalidArgumentException('El listado debe estar codificado en UTF-8 y no superar 256 KB.');
 $contents=preg_replace('/^\xEF\xBB\xBF/','',$contents);
 $keys=['source','name','municipality','location_source','website'];
 if($format==='json'){
  $rows=json_decode($contents,true,32,JSON_THROW_ON_ERROR);
  if(!is_array($rows)||!array_is_list($rows))throw new InvalidArgumentException('El JSON debe contener una lista de candidatos.');
 }elseif($format==='csv'){
  $stream=fopen('php://temp','w+');fwrite($stream,$contents);rewind($stream);$rows=[];
  try{
   $header=fgetcsv($stream,0,';', '"','');
   if($header!==$keys)throw new InvalidArgumentException('Cabecera CSV incorrecta. Use las cinco columnas indicadas y punto y coma.');
   while(($values=fgetcsv($stream,0,';', '"',''))!==false){
    if($values===[null])continue;
    if(count($values)!==count($keys))throw new InvalidArgumentException('Número incorrecto de columnas en el registro '.(count($rows)+1).'.');
    $rows[]=array_combine($keys,$values);if(count($rows)>200)throw new InvalidArgumentException('Máximo 200 candidatos por listado.');
   }
  }finally{fclose($stream);}
 }else throw new InvalidArgumentException('Formato no admitido.');
 if(count($rows)<1||count($rows)>200)throw new InvalidArgumentException('Introduzca entre 1 y 200 candidatos.');
 $result=[];
 foreach($rows as $i=>$raw){
  try{
   if(!is_array($raw)||array_diff(array_keys($raw),$keys))throw new InvalidArgumentException('Columnas no admitidas.');
   foreach($raw as $value)if(!is_string($value))throw new InvalidArgumentException('Los campos deben ser texto.');
   $row=ps_professional_validate($raw);
   $name=imp_norm($row['profile']['name']);if($name==='')throw new InvalidArgumentException('Nombre no válido.');
   $id=hash('sha256',$name.'|'.$row['profile']['municipality']);
   if(isset($result[$id]))throw new InvalidArgumentException('Candidato duplicado dentro del listado.');
   $result[$id]=$row;
  }catch(InvalidArgumentException $e){throw new InvalidArgumentException('Registro '.($i+1).': '.$e->getMessage());}
 }
 return $result;
}
function ps_professional_batch(array &$d,string $dir):string{
 require_admin();editable($d,$d['settings']['active']);if(field('confirm')!=='yes')fail('Confirme la autorización de reutilización del listado.');
 $file=$_FILES['professional_file']??null;
 if(!is_array($file)||($file['error']??null)!==UPLOAD_ERR_OK||!is_uploaded_file($file['tmp_name']??'')||($file['size']??0)>262144)fail('Seleccione un archivo CSV o JSON de hasta 256 KB.');
 $contents=file_get_contents($file['tmp_name'],false,null,0,262145);if($contents===false)fail('No se pudo leer el listado.');
 try{$rows=ps_professional_parse_list($contents,field('format'));}catch(InvalidArgumentException|JsonException $e){fail($e->getMessage());}
 $added=0;$skipped=0;foreach($rows as $id=>$row){
  if(isset($d['professional_candidates'][$id])){$skipped++;continue;}
  $row['state']='pending';$row['created']=date(DATE_ATOM);$d['professional_candidates'][$id]=$row;$added++;
 }
 audit($d,'Importación autorizada de candidatos profesionales: '.$added,$d['settings']['active']);flash($added.' candidatos pendientes registrados; '.$skipped.' ya existentes omitidos. No se ha modificado el directorio.');return '?v=public_sources';
}
// Cross-source matches are evidence for review, never proof of legal identity.
function ps_cross_name(string $name):string{
 $name=imp_norm($name);
 return trim(preg_replace('/\s+(?:s\s*l\s*u|s\s*l|s\s*a\s*u|s\s*a|sociedad limitada unipersonal|sociedad limitada|sociedad anonima)$/D','',$name)??$name);
}
function ps_cross_add(array &$idx,string $id,string $name,string $town,string $url,string $state):void{
 $exact=imp_norm($name);$base=ps_cross_name($name);if($exact===''||$base==='')return;
 $row=['id'=>$id,'name'=>$name,'town'=>$town,'url'=>$url,'state'=>$state,'exact'=>$exact];
 $idx[$base][$id]=$row;
}
function ps_cross_find(array $idx,string $name,string $town):array{
 $exact=imp_norm($name);$base=ps_cross_name($name);$found=[];
 foreach($idx[$base]??[] as $r){
  if($r['state']==='discarded')continue;
  if($r['exact']===$exact)$r['confidence']='Denominación coincidente';
  elseif(strlen($base)>=5&&location_norm($r['town'])===location_norm($town))$r['confidence']='Posible relación (denominación sin forma jurídica y municipio)';
  else continue;
  $found[]=$r;
 }
 return $found;
}
function ps_cross_professional(array $d):array{
 $idx=[];foreach($d['professional_candidates']??[] as $id=>$r){$p=$r['profile'];ps_cross_add($idx,(string)$id,$p['name'],$p['municipality'],$r['source_url'],$r['state']??'pending');}return $idx;
}
function ps_cross_borme(array $d,string $dir):?array{
 try{$db=ps_store($dir);if(!$db)return null;$idx=[];
 $q=$db->query('SELECT payload FROM candidates');while($raw=$q->fetchColumn()){$r=ps_candidate(json_decode($raw,true)??[]);if($r)ps_cross_add($idx,$r['ref'],$r['name'],$r['town'],$r['source'],$d['public_source_reviews'][$r['ref']]['state']??'pending');}
 return $idx;
 }catch(Throwable $e){return null;}
}
function ps_cross_ui(?array $idx,string $name,string $town):void{
 if($idx===null){echo 'No disponible';return;}
 $matches=ps_cross_find($idx,$name,$town);if(!$matches){echo 'Sin coincidencia nominal';return;}
 foreach(array_slice($matches,0,5) as $r){echo '<div><a href="'.h($r['url']).'" target="_blank" rel="noopener noreferrer">'.h($r['name']).'</a> · '.h($r['town']).'<br><small>'.h($r['confidence']).'</small></div>';}
 if(count($matches)>5)echo '<small>+'.h(count($matches)-5).' coincidencias</small>';
}
function ps_professional_matches(array $idx,array $p):array{
 return array_values(array_unique(array_merge(imp_matches($idx,$p),array_keys($idx['name'][imp_norm($p['name'])]??[]))));
}
function ps_link_evidence(array &$company,string $type,string $reference,array $evidence):void{
 $key=hash('sha256',$type.'|'.$reference);
 if(isset($company['public_source_evidence'][$key]))return;
 $company['public_source_evidence'][$key]=['type'=>$type,'reference'=>$reference,'linked_at'=>date(DATE_ATOM)]+$evidence;
}
function ps_company_evidence_rows(array $d,string $mid):array{
 $p=$d['companies'][$mid];$rows=$p['public_source_evidence']??[];
 // Include legacy source imports that predate the unified evidence store.
 if(!empty($p['borme_reference'])){
  $key=hash('sha256','borme|'.$p['borme_reference']);
  $rows[$key]??=['type'=>'borme','reference'=>$p['borme_reference'],'name'=>$p['name'],'municipality'=>$p['municipality']??'','registered_address'=>$p['registered_address']??'','url'=>$d['public_source_reviews'][$p['borme_reference']]['source']??''];
 }
 if(!empty($p['professional_candidate'])){
  $id=$p['professional_candidate'];$r=$d['professional_candidates'][$id]??[];$key=hash('sha256','professional|'.$id);
  $rows[$key]??=['type'=>'professional','reference'=>$id,'name'=>$r['profile']['name']??$p['name'],'municipality'=>$r['profile']['municipality']??'','url'=>$r['source_url']??'','website'=>$r['profile']['website']??''];
 }
 return $rows;
}
function ps_evidence_options(array $p,array $r):array{
 $out=[];
 if(($r['type']??'')==='professional'&&trim((string)($p['website']??''))===''&&is_string($r['website']??null)&&$r['website']!==''&&company_web_valid($r['website']))$out['website']=$r['website'];
 if(($r['type']??'')==='borme'&&trim((string)($p['registered_address']??''))===''&&is_string($r['registered_address']??null)&&trim($r['registered_address'])!==''&&strlen($r['registered_address'])<=1000)$out['registered_address']=$r['registered_address'];
 return $out;
}
function ps_evidence_accept(array &$d,string $dir):string{
 require_admin();$cid=$d['settings']['active'];editable($d,$cid);
 if(field('confirm')!=='yes')fail('Confirme los datos seleccionados.');
 $mid=field('company');$key=field('evidence');if(!isset($d['companies'][$mid])||!company_active($d,$mid))fail('Empresa no válida.',404);
 $rows=ps_company_evidence_rows($d,$mid);$r=$rows[$key]??null;if(!$r)fail('Evidencia no disponible.',404);
 $p=&$d['companies'][$mid];$allowed=ps_evidence_options($p,$r);
 $fields=$_POST['evidence_fields']??[];if(!is_array($fields)||count($fields)<1||count($fields)>2)fail('Seleccione datos disponibles.');
 foreach($fields as $k)if(!is_string($k)||!isset($allowed[$k]))fail('El dato ya no está disponible o el campo ha dejado de estar vacío.',409);
 foreach(array_unique($fields) as $k){
  $p[$k]=$allowed[$k];$p['public_source_field_history'][]=['field'=>$k,'value'=>$allowed[$k],'evidence'=>$key,'reference'=>$r['reference']??'','url'=>$r['url']??'','accepted_at'=>date(DATE_ATOM)];
  audit($d,'Aceptación de evidencia: '.$k,$cid,$mid);
 }
 flash('Datos seleccionados incorporados sin sobrescribir campos existentes.');return '?'.http_build_query(['v'=>'directory','mode'=>'master','c'=>$cid,'e'=>$mid]);
}
function ps_company_evidence_ui(array $d,string $mid):void{
 if(($_SESSION['role']??'')!=='admin'||!isset($d['companies'][$mid]))return;
 $p=$d['companies'][$mid];$rows=ps_company_evidence_rows($d,$mid);
 echo '<section class="card"><h2>Fuentes y evidencias</h2><p>Expediente interno de prospección. Las evidencias no acreditan por sí solas actividad vigente ni centro de trabajo.</p>';
 if(!$rows){echo '<p>No hay evidencias vinculadas.</p></section>';return;}
 foreach(array_reverse($rows,true) as $key=>$r){
  echo '<details><summary>'.h(match($r['type']??''){'borme'=>'BORME','corporate'=>'Web corporativa',default=>'Fuente profesional'}).' · '.h($r['name']??'').'</summary>';
  foreach(['reference'=>'Referencia','municipality'=>'Municipio publicado','registered_address'=>'Domicilio social publicado (no centro de trabajo)','linked_at'=>'Fecha de vinculación'] as $k=>$label)if(!empty($r[$k]))echo '<p><strong>'.h($label).':</strong> '.h($r[$k]).'</p>';
  foreach(['url'=>'Consultar fuente original','website'=>'Consultar web aportada'] as $k=>$label)if(!empty($r[$k])&&location_safe_url($r[$k]))echo '<p><a href="'.h($r[$k]).'" target="_blank" rel="noopener noreferrer">'.h($label).'</a></p>';
  if(($r['type']??'')==='corporate'&&isset($r['contacts']))echo '<pre>'.h(json_encode($r['contacts'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)).'</pre>';
  $options=ps_evidence_options($p,$r);
  if($options&&company_active($d,$mid)&&empty($d['courses'][$d['settings']['active']]['closed'])){
   form_start('ps_evidence_accept',['company'=>$mid,'evidence'=>$key]);foreach($options as $k=>$value)echo '<label class="check"><input type="checkbox" name="evidence_fields[]" value="'.h($k).'"> '.h($k==='website'?'Web corporativa':'Domicilio social (no centro de trabajo)').': '.h($value).'</label>';
   echo '<label class="check"><input type="checkbox" name="confirm" value="yes" required> He comprobado los datos seleccionados.</label>';end_form('Aceptar datos seleccionados');
  }
  echo '</details>';
 }
 if(!empty($p['public_source_field_history'])){echo '<details><summary>Historial de datos aceptados</summary>';foreach(array_reverse($p['public_source_field_history']) as $entry)echo '<p>'.h($entry['accepted_at'].' · '.$entry['field'].' · '.$entry['value'].' · '.$entry['reference']).'</p>';echo '</details>';}
 echo '</section>';
}
function ps_link_action(array &$d,string $dir):string{
 require_admin();editable($d,$d['settings']['active']);if(field('confirm')!=='yes')fail('Confirme que ambas referencias corresponden a la misma empresa.');
 $type=field('source_type');$ref=field('source_ref',100);$company=field('company');
 if(!company_active($d,$company)||!isset($d['companies'][$company])||!is_array($d['companies'][$company]))fail('Empresa no válida.',404);
 if($type==='professional'){
  $r=$d['professional_candidates'][$ref]??null;if(!$r||($r['state']??'')!=='reviewed')fail('El candidato debe estar revisado.',409);
  $p=$r['profile'];$evidence=['name'=>$p['name'],'municipality'=>$p['municipality'],'url'=>$r['source_url'],'website'=>$p['website']??''];
  ps_link_evidence($d['companies'][$company],$type,$ref,$evidence);
  $d['professional_candidates'][$ref]['state']='imported';$d['professional_candidates'][$ref]['company']=$company;$d['professional_candidates'][$ref]['reviewed_at']=date(DATE_ATOM);
 }elseif($type==='borme'){
  if(($d['public_source_reviews'][$ref]['state']??'')!=='reviewed')fail('El candidato debe estar revisado.',409);
  $db=ps_store($dir);if(!$db)fail('Repositorio BORME no disponible.',409);
  $q=$db->prepare('SELECT payload FROM candidates WHERE reference=?');$q->execute([$ref]);$raw=$q->fetchColumn();$r=$raw?ps_candidate(json_decode($raw,true)??[]):null;
  if(!$r||$r['ref']!==$ref)fail('Referencia no válida.',404);
  ps_link_evidence($d['companies'][$company],$type,$ref,['name'=>$r['name'],'municipality'=>$r['town'],'registered_address'=>$r['address'],'url'=>$r['source']]);
  $d['public_source_reviews'][$ref]=['state'=>'imported','at'=>date(DATE_ATOM),'source'=>$r['source'],'name'=>$r['name'],'company'=>$company];
 }else fail('Fuente no válida.');
 audit($d,'Vinculación de evidencia '.$type,$d['settings']['active'],$company);flash('Fuente vinculada a la empresa existente. Sus datos operativos no se han modificado.');return '?v=public_sources';
}
function ps_link_ui(array $d,string $dir):void{
 if(!empty($d['courses'][$d['settings']['active']]['closed']))return;
 $type=(string)($_GET['link_type']??'');$ref=(string)($_GET['link_ref']??'');$name='';$town='';
 if($type==='professional'){$r=$d['professional_candidates'][$ref]??null;if($r&&($r['state']??'')==='reviewed'){$name=$r['profile']['name'];$town=$r['profile']['municipality'];}}
 elseif($type==='borme'&&($d['public_source_reviews'][$ref]['state']??'')==='reviewed'){try{$db=ps_store($dir);if($db){$q=$db->prepare('SELECT payload FROM candidates WHERE reference=?');$q->execute([$ref]);$raw=$q->fetchColumn();$r=$raw?ps_candidate(json_decode($raw,true)??[]):null;if($r){$name=$r['name'];$town=$r['town'];}}}catch(Throwable $e){}}
 if($name==='')return;
 $options=[];foreach($d['companies'] as $id=>$p)if(company_active($d,(string)$id))$options[$id]=($p['name']??$id).' · '.($p['municipality']??$p['zone']??'');asort($options,SORT_NATURAL|SORT_FLAG_CASE);
 echo '<section class="card"><h2>Vincular fuente a empresa existente</h2><p>'.h($name.' · '.$town).'</p>';
 form_start('ps_link',['source_type'=>$type,'source_ref'=>$ref]);select_field('company','Empresa de destino',[''=>'Seleccione una empresa']+$options,'',true);echo '<label class="check"><input type="checkbox" name="confirm" value="yes" required> He comprobado que se trata de la misma empresa. Conservar evidencia sin modificar los datos existentes.</label>';end_form('Vincular fuente');echo '</section>';
}
function ps_professional_review(array &$d,string $dir):string{
 require_admin();editable($d,$d['settings']['active']);if(field('confirm')!=='yes')fail('Confirme la decisión.');
 $ids=$_POST['professional_ids']??[];if(!is_array($ids)||count($ids)<1||count($ids)>50)fail('Seleccione entre 1 y 50 candidatos.');
 foreach($ids as $id)if(!is_string($id)||!preg_match('/^[a-f0-9]{64}$/D',$id)||!isset($d['professional_candidates'][$id]))fail('Candidato no válido.');
 $decision=field('decision');if(!in_array($decision,['reviewed','discarded','pending','import'],true))fail('Decisión no válida.');
 $idx=imp_index($d['companies']);$changed=0;$skipped=0;
 foreach(array_unique($ids) as $id){
  $r=&$d['professional_candidates'][$id];if(($r['state']??'pending')==='imported'){$skipped++;unset($r);continue;}
  if($decision==='import'){
   if(($r['state']??'pending')!=='reviewed'||ps_professional_matches($idx,$r['profile'])){$skipped++;unset($r);continue;}
   $p=$r['profile'];$p['professional_source']=$r['source'];$p['professional_candidate']=$id;$company=uid();
   $d['companies'][$company]=$p;imp_index_add($idx,$company,$p);$r['company']=$company;$r['state']='imported';
   audit($d,'Alta desde fuente profesional sin centro de trabajo confirmado',$d['settings']['active'],$company);
  }else{$r['state']=$decision;}
  $r['reviewed_at']=date(DATE_ATOM);$changed++;unset($r);
 }
 audit($d,'Revisión profesional: '.$decision,$d['settings']['active']);flash($changed.' candidatos procesados; '.$skipped.' omitidos por coincidencia o estado.');return '?v=public_sources';
}
function ps_professional_candidates_ui(array $d,string $dir):void{
 $catalog=ps_professional_catalog();$options=[];foreach($catalog as $key=>$entry)$options[$key]=$entry[0];
 echo '<section class="card"><h2>Candidatos profesionales</h2><p>Registro individual de despachos empresariales. No introduzca datos privados ni registros cuyo uso no esté autorizado.</p>';
 if(empty($d['courses'][$d['settings']['active']]['closed'])){form_start('ps_professional');select_field('source','Colegio o registro',$options);input('name','Nombre del despacho o empresa','','text',true);select_field('municipality','Municipio',array_combine(['Arona','Adeje','Guía de Isora','Santiago del Teide'],['Arona','Adeje','Guía de Isora','Santiago del Teide']));input('location_source','Enlace a la fuente oficial','','url',true);input('website','Web corporativa (opcional)','','url');echo '<label class="check"><input type="checkbox" name="confirm" value="yes" required> He comprobado individualmente el registro y las condiciones de reutilización.</label>';end_form('Registrar candidato');}
 if(empty($d['courses'][$d['settings']['active']]['closed'])){
 echo '<h3>Importar listado autorizado</h3><p>CSV UTF-8 separado por punto y coma o lista JSON. Hasta 200 registros. Campos: source;name;municipality;location_source;website. Códigos de fuente: gestores, registro, economistas, fincas, abogados.</p>';
 form_start('ps_professional_batch',[],true);select_field('format','Formato',['csv'=>'CSV','json'=>'JSON']);echo '<label>Archivo<input type="file" name="professional_file" accept=".csv,.json" required></label><label class="check"><input type="checkbox" name="confirm" value="yes" required> Dispongo de autorización para reutilizar este listado y he comprobado las fuentes.</label>';end_form('Importar a candidatos pendientes');
 }
 $cross=ps_cross_borme($d,$dir);$idx=imp_index($d['companies']);$editable=empty($d['courses'][$d['settings']['active']]['closed']);
 $states=['pending'=>'Pendientes','reviewed'=>'Revisados','discarded'=>'Descartados','imported'=>'Incorporados','all'=>'Todos'];$filter=(string)($_GET['professional_state']??'pending');if(!isset($states[$filter]))$filter='pending';
 echo '<p>';foreach($states as $key=>$label)echo '<a href="?v=public_sources&amp;professional_state='.h($key).'">'.h($label).'</a> · ';echo '</p>';
 if($editable){form_start('ps_professional_review');echo '<button type="button" class="secondary" data-ps-select="all">Marcar página</button> <button type="button" class="secondary" data-ps-select="none">Desmarcar</button>';}
 echo '<div class="scroll"><table><thead><tr>'.($editable?'<th>Selección</th>':'').'<th>Despacho</th><th>Municipio</th><th>Fuente</th><th>Coincidencias en directorio</th><th>Coincidencias BORME</th><th>Estado</th></tr></thead><tbody>';
 $page=max(1,(int)($_GET['professional_page']??1));$offset=($page-1)*50;$count=0;
 foreach(array_reverse($d['professional_candidates']??[],true) as $id=>$r){$state=$r['state']??'pending';if($filter!=='all'&&$state!==$filter)continue;if($count++<$offset||$count>$offset+50)continue;$p=$r['profile'];$matches=ps_professional_matches($idx,$p);echo '<tr>';if($editable)echo $state==='imported'?'<td>—</td>':'<td><input type="checkbox" name="professional_ids[]" value="'.h($id).'"></td>';echo '<td>'.h($p['name']).'</td><td>'.h($p['municipality']).'</td><td><a href="'.h($r['source_url']).'" target="_blank" rel="noopener noreferrer">'.h($catalog[$r['source']][0]??'Fuente').'</a></td><td>'.h(count($matches)).'</td><td>';ps_cross_ui($cross,$p['name'],$p['municipality']);echo '</td><td>'.h($states[$state]??'Pendientes');if($editable&&$state==='reviewed')echo ' <a href="?v=public_sources&amp;link_type=professional&amp;link_ref='.h($id).'">Vincular</a>';echo '</td></tr>';}
 echo '</tbody></table></div>';if($editable){select_field('decision','Decisión',['reviewed'=>'Marcar revisados','discarded'=>'Descartar','pending'=>'Volver a pendientes','import'=>'Incorporar revisados sin coincidencias']);echo '<label class="check"><input type="checkbox" name="confirm" value="yes" required> Confirmo la decisión.</label>';end_form('Aplicar decisión');}
 $link='?v=public_sources&amp;professional_state='.h($filter).'&amp;professional_page=';echo '<p>'.h($count).' candidatos. ';if($page>1)echo '<a href="'.$link.($page-1).'">Anterior</a> ';if($count>$offset+50)echo '<a href="'.$link.($page+1).'">Siguiente</a>';echo '</p></section>';

}
function ps_professional_sources():void{
 $sources=[
 ['Gestores administrativos','https://gestorestenerife.org/','Consulta individual y comprobación del despacho.'],
 ['Registro general de gestores','https://registro.consejogestores.org/buscador','Verificación profesional individual.'],
 ['Economistas','https://economistas-sctenerife.es/el-colegio/censo-de-colegiados-as/','Consulta individual del censo; verificar oficina y actividad.'],
 ['Administradores de fincas · Tenerife Sur','https://caftenerife.org/info-ciudadano/tenerife-sur/','Consulta territorial de despachos en ejercicio.'],
 ['Graduados sociales','https://www.graduadosocialtf.org/','Contacto institucional; no extraer masivamente el directorio.'],
 ['Abogacía','https://icatf.es/colegiados/buscador/','Consulta individual; verificar despacho empresarial.']
 ];
 echo '<section class="card"><h2>Colegios profesionales</h2><p>Fuentes de consulta manual sin consumo de IA. Verifique las condiciones de reutilización, la actividad actual y el centro de trabajo antes de incorporar una empresa. No se descargan ni importan registros automáticamente.</p><div class="scroll"><table><thead><tr><th>Fuente oficial</th><th>Uso permitido en este módulo</th></tr></thead><tbody>';
 foreach($sources as [$name,$url,$note])echo '<tr><td><a href="'.h($url).'" target="_blank" rel="noopener noreferrer">'.h($name).'</a></td><td>'.h($note).'</td></tr>';
 echo '</tbody></table></div></section>';
}
function ps_ui(array $d,string $dir):void{
 require_admin();echo '<div class="workspace"><section class="card"><h1>Prospección mediante fuentes públicas</h1><p>BORME · Domicilios sociales publicados, no centros de trabajo confirmados. Sin consumo de OpenAI.</p>';
 ds_admin_ui($d,$dir);cs_admin_ui($d,$dir);cs_history_ui($d,$dir);ps_link_ui($d,$dir);ps_professional_sources();ps_professional_candidates_ui($d,$dir);ps_worker_ui($d,$dir);ps_history_ui($d,$dir);
 try{$db=ps_store($dir);if(!$db){echo '<p>'.h(!class_exists('PDO')||!in_array('sqlite',PDO::getAvailableDrivers(),true)?'La extensión PDO SQLite no está disponible en PHP. Ejecute el actualizador de DualFP.':'El repositorio privado BORME no está inicializado. Ejecute el actualizador de DualFP.').'</p></section></div>';return;}
 $days=(int)$db->query('SELECT COUNT(*) FROM days')->fetchColumn();
 if($days===0)echo '<p>Repositorio preparado correctamente. Todavía no hay publicaciones procesadas. Autorice la investigación para comenzar.</p>';
 $page=max(1,min(100000,(int)($_GET['page']??1)));$states=['pending'=>'Pendientes','reviewed'=>'Revisadas','discarded'=>'Descartadas','imported'=>'Incorporadas','all'=>'Todas'];
 $filter=(string)($_GET['state']??'pending');if(!isset($states[$filter]))$filter='pending';
 $town=(string)($_GET['town']??'');$towns=['','Arona','Adeje','Guía de Isora','Santiago del Teide'];if(!in_array($town,$towns,true))$town='';
 $search=substr(trim((string)($_GET['q']??'')),0,150);$match=(string)($_GET['match']??'all');if(!in_array($match,['all','new','known'],true))$match='all';
 $from=(string)($_GET['from']??'');$until=(string)($_GET['until']??'');foreach(['from','until'] as $k)if(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$$k))$$k='';
 $params=[];$where=[];if($from!==''){$where[]='day>=?';$params[]=$from;}if($until!==''){$where[]='day<=?';$params[]=$until;}
 $q=$db->prepare('SELECT payload,day FROM candidates'.($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY day DESC,reference DESC');$q->execute($params);
 $professionalCross=ps_cross_professional($d);$index=imp_index($d['companies']);$rows=[];$count=0;
 while($entry=$q->fetch(PDO::FETCH_ASSOC)){$r=ps_candidate(json_decode($entry['payload'],true)??[]);if(!$r)continue;$ref=$r['ref'];$state=$d['public_source_reviews'][$ref]['state']??'pending';
 if($filter!=='all'&&$state!==$filter)continue;if($town!==''&&$r['town']!==$town)continue;if($search!==''&&!str_contains(location_norm($r['name']),location_norm($search)))continue;
 $matches=imp_matches($index,['name'=>$r['name'],'zone'=>$r['town'],'municipality'=>$r['town']]);if(($match==='known'&&!$matches)||($match==='new'&&$matches))continue;
 if($count>=($page-1)*50&&count($rows)<50)$rows[]=[$r,$state,count($matches),$entry['day']];$count++;}
 echo '<form method="get" class="card"><input type="hidden" name="v" value="public_sources"><div class="grid">';
 select_field('state','Estado',$states,$filter);select_field('town','Municipio',array_combine($towns,array_map(fn($t)=>$t?:'Todos',$towns)),$town);
 input('q','Razón social',$search);input('from','Desde',$from,'date');input('until','Hasta',$until,'date');select_field('match','Coincidencias',['all'=>'Todas','new'=>'Sin coincidencia','known'=>'Posible coincidencia'],$match);echo '</div><button type="submit">Filtrar</button> <a href="?v=public_sources">Restablecer</a></form>';
 echo '<p>'.h($days).' días procesados · '.h($count).' candidatos coincidentes con los filtros. Página '.h($page).'.</p>';
 $canEdit=empty($d['courses'][$d['settings']['active']]['closed']);if($canEdit){form_start('ps_review');echo '<div class="actions"><button type="button" class="secondary" data-ps-select="all">Marcar toda la página</button><button type="button" class="secondary" data-ps-select="none">Desmarcar todas</button></div>';}
 echo '<div class="scroll"><table><thead><tr>'.($canEdit?'<th>Seleccionar</th>':'').'<th>Empresa</th><th>Domicilio social</th><th>Fecha y fuente</th><th>Coincidencias en directorio</th><th>Coincidencias profesionales</th><th>Revisión</th></tr></thead><tbody>';
 foreach($rows as [$r,$state,$matches,$day]){echo '<tr>';if($canEdit&&$state==='imported')echo '<td>—</td>';elseif($canEdit)echo '<td><input type="checkbox" name="references[]" value="'.h($r['ref']).'" aria-label="Seleccionar '.h($r['name']).'"></td>';echo '<td>'.h($r['name']).'</td><td>'.h($r['address'].' · '.$r['town']).'</td><td>'.h($day).' <a href="'.h($r['source']).'" target="_blank" rel="noopener noreferrer">'.h($r['ref']).'</a></td><td>'.h($matches).' posibles coincidencias</td><td>';ps_cross_ui($professionalCross,$r['name'],$r['town']);echo '</td><td>'.h($states[$state]??'Pendiente');if($canEdit&&$state==='reviewed')echo ' <a href="?v=public_sources&amp;link_type=borme&amp;link_ref='.h($r['ref']).'">Vincular</a>';echo '</td></tr>';}
 echo '</tbody></table></div>';if($canEdit){select_field('decision','Decisión para la selección',['reviewed'=>'Revisadas','discarded'=>'Descartadas','pending'=>'Volver a pendientes','import'=>'Incorporar únicamente revisadas sin coincidencias']);echo '<label class="check"><input type="checkbox" name="confirm" value="yes" required> Confirmo la decisión para los candidatos seleccionados.</label>';end_form('Guardar decisiones');}
 $link='?'.http_build_query(['v'=>'public_sources','state'=>$filter,'town'=>$town,'q'=>$search,'from'=>$from,'until'=>$until,'match'=>$match]);echo '<div class="actions">';if($page>1)echo '<a href="'.h($link.'&page='.($page-1)).'">Anterior</a> ';if($page*50<$count)echo '<a href="'.h($link.'&page='.($page+1)).'">Siguiente</a>';echo '</div>';

 }catch(Throwable $e){echo '<p class="notice">No se pudo consultar el repositorio BORME. Compruebe su esquema y permisos.</p>';}echo '</section></div>';
}
