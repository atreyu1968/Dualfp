<?php
declare(strict_types=1);
if(!defined('FPDUAL_ENTRY')){http_response_code(404);exit;}
function ds_municipalities():array{
 return ['Arona'=>['Arona','Los Cristianos','Las Américas','Las Galletas','Costa del Silencio','Valle San Lorenzo'],
 'Adeje'=>['Adeje','Costa Adeje','Fañabé','Callao Salvaje','Playa Paraíso'],
 'Guía de Isora'=>['Guía de Isora','Playa San Juan','Alcalá','Chío'],
 'Santiago del Teide'=>['Santiago del Teide','Puerto de Santiago','Los Gigantes','Tamaimo']];
}
function ds_sector_catalog():array{
 // Preserve previous sector keys and query strings so existing planned jobs remain idempotent.
 return [
 'advisory'=>['Asesorías fiscales, contables y laborales',['asesoría fiscal contable laboral','gestoría administrativa','despacho de economistas','asesoría fiscal','asesoría contable','asesoría laboral','asesoría tributaria','asesoría de empresas','despacho de graduados sociales']],
 'employment'=>['Empleo y recursos humanos',['empresa de trabajo temporal','agencia de colocación','ETT','selección de personal','consultoría recursos humanos']],
 'property'=>['Inmobiliario y administración de fincas',['administrador de fincas','inmobiliaria','notaría','gestión de comunidades','administración de propiedades']],
 'hospitality'=>['Hostelería y alojamientos',['hotel','apartahotel','cadena hotelera','gestión hotelera','complejo turístico']],
 'commerce'=>['Comercio y distribución',['distribuidor mayorista','empresa de suministros','supermercado','distribución comercial','almacén mayorista']],
 'logistics'=>['Transporte y logística',['transporte de mercancías','operador logístico','almacén logístico','empresa de mensajería','distribución de mercancías']],
 'automotive'=>['Automoción y alquiler de vehículos',['taller mecánico','concesionario de vehículos','alquiler de coches','recambios automoción']],
 'management'=>['Gestorías especializadas',['gestoría de vehículos','gestoría mercantil','gestoría administrativa colegiada']],
 'legal'=>['Servicios jurídicos y registrales',['despacho de abogados','registro de la propiedad','registro mercantil']],
 'insurance'=>['Seguros',['correduría de seguros','agencia de seguros','oficina aseguradora']],
 'health'=>['Sanidad privada',['clínica privada','centro médico privado','clínica dental','laboratorio de análisis clínicos']],
 'public'=>['Organismos y empresas públicas',['ayuntamiento','organismo autónomo municipal','empresa pública municipal']],
 'agriculture'=>['Sector agrario y cooperativas',['cooperativa agrícola','empaquetadora de plátanos','comercializadora agrícola','empresa agrícola']]
 ];
}
function ds_sectors():array{
 $out=[];foreach(ds_sector_catalog() as $key=>$entry)$out[$key]=$entry[1];return $out;
}
function ds_sector_options():array{
 $out=[];foreach(ds_sector_catalog() as $key=>$entry)$out[$key]=$entry[0];return $out;
}
function ds_plan(string $municipality,string $sector):array{
 $places=ds_municipalities();$sectors=ds_sectors();
 if(!isset($places[$municipality],$sectors[$sector]))throw new InvalidArgumentException('Ámbito de búsqueda no válido.');
 $out=[];
 foreach($places[$municipality] as $place)foreach($sectors[$sector] as $term){
  $query=$term.' '.$place.' Tenerife';
  $out[]=['id'=>hash('sha256',$municipality.'|'.$sector.'|'.$query),'municipality'=>$municipality,'locality'=>$place,'sector'=>$sector,'query'=>$query];
 }
 return $out;
}
function ds_company_queries(string $name,string $municipality):array{
 $name=trim($name);
 if($name===''||strlen($name)>250||preg_match('/[\x00-\x1f]/',$name)||!isset(ds_municipalities()[$municipality]))throw new InvalidArgumentException('Datos de empresa no válidos.');
 $safe=str_replace(['"','\\'],' ',$name);
 return ['"'.$safe.'" '.$municipality.' Tenerife web oficial','"'.$safe.'" Tenerife contacto'];
}

/** Normalize search responses as unverified evidence, never as company profiles. */
function ds_candidates(array $query,array $results,string $provider):array{
 $out=[];
 foreach(array_slice($results,0,20) as $row){
  if(!is_array($row))continue;
  $url=$row['url']??null;$title=$row['title']??null;
  if(!is_string($url)||!is_string($title)||trim($title)===''||strlen($title)>500)continue;
  try{[$host]=cs_target($url);}catch(InvalidArgumentException $e){continue;}
  $snippet=$row['snippet']??'';if(!is_string($snippet))$snippet='';
  $key=hash('sha256',$query['id'].'|'.$url);
  $out[$key]=['id'=>$key,'query_id'=>$query['id'],'company_id'=>$query['company_id']??null,'municipality'=>$query['municipality'],'locality'=>$query['locality'],'sector'=>$query['sector'],'title'=>trim(strip_tags($title)),'url'=>$url,'host'=>$host,'snippet'=>substr(strip_tags($snippet),0,1000),'provider'=>$provider,'state'=>'pending','discovered_at'=>time()];
 }
 return $out;
}
/** Provider is injected: tests need no network or credentials. Count failed attempts too. */
function ds_search_step(array &$job,callable $search,string $provider,int $dailyLimit,int $now):int{
 $day=gmdate('Y-m-d',$now);
 if(($job['budget_day']??'')!==$day){$job['budget_day']=$day;$job['attempts']=0;}
 $dailyLimit=max(0,min(100,$dailyLimit));$done=0;
 foreach($job['queries'] as &$query){
  if(($query['state']??'pending')!=='pending')continue;
  if($job['attempts']>=$dailyLimit||$done>=20)break;
  $job['attempts']++;$done++;
  try{
   $rows=$search($query['query']);
   if(!is_array($rows))throw new RuntimeException('Invalid provider response');
   $query['candidates']=ds_candidates($query,$rows,$provider);
   $query['state']='processed';
  }catch(Throwable $e){$query['state']='failed';$query['error']='Consulta no completada';}
  $query['finished']=$now;
 }
 unset($query);return $done;
}

function ds_brave_rows(array $response):array{
 $rows=$response['web']['results']??[];
 if(!is_array($rows))throw new RuntimeException('Respuesta de búsqueda no válida.');
 $out=[];foreach(array_slice($rows,0,20) as $r){
  if(!is_array($r))continue;
  $out[]=['url'=>$r['url']??null,'title'=>$r['title']??null,'snippet'=>$r['description']??''];
 }
 return $out;
}
function ds_brave_search(string $query,string $token):array{
 if(!preg_match('/^[A-Za-z0-9._-]{10,512}$/D',$token)||trim($query)===''||strlen($query)>600)throw new InvalidArgumentException('Configuración de búsqueda no válida.');
 $url='https://api.search.brave.com/res/v1/web/search?'.http_build_query(['q'=>$query,'country'=>'ES','search_lang'=>'es','count'=>20,'safesearch'=>'moderate'],'','&',PHP_QUERY_RFC3986);
 $ch=curl_init($url);$body='';
 try{
 curl_setopt_array($ch,[CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROXY=>'',CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>20,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_HTTPHEADER=>['Accept: application/json','X-Subscription-Token: '.$token],CURLOPT_WRITEFUNCTION=>function($ch,$chunk)use(&$body){if(strlen($body)+strlen($chunk)>1048576)return 0;$body.=$chunk;return strlen($chunk);}]);
 if(curl_exec($ch)===false)throw new RuntimeException('Proveedor no disponible.');
 $status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
 if($status!==200)throw new RuntimeException('Proveedor HTTP '.$status);
 return ds_brave_rows(json_decode($body,true,32,JSON_THROW_ON_ERROR));
 }finally{curl_close($ch);}
}
/** Reserve a request globally before sending it; crashes and failures consume quota. */
function ds_reserve(string $dir,int $limit,int $now):bool{
 $limit=max(0,min(100,$limit));if(!$limit)return false;
 $day=(new DateTimeImmutable('@'.$now))->setTimezone(new DateTimeZone('Atlantic/Canary'))->format('Y-m-d');
 $path=$dir.'/discovery-budget.json';$lockPath=$dir.'/discovery-budget.lock';
 if(is_link($path)||is_link($lockPath))throw new RuntimeException('Ruta privada no válida.');
 $lock=fopen($lockPath,'c');if($lock===false)throw new RuntimeException('No se pudo bloquear presupuesto.');
 try{
  if(!flock($lock,LOCK_EX))throw new RuntimeException('No se pudo bloquear presupuesto.');
  $row=['day'=>$day,'attempts'=>0];
  if(is_file($path)){
   $row=json_decode(file_get_contents($path),true,16,JSON_THROW_ON_ERROR);
   if(!is_array($row)||!is_string($row['day']??null)||!is_int($row['attempts']??null)||$row['attempts']<0)throw new RuntimeException('Presupuesto dañado.');
   if($row['day']>$day)throw new RuntimeException('Reloj anterior al presupuesto registrado.');
   if($row['day']!==$day)$row=['day'=>$day,'attempts'=>0];
  }
  if($row['attempts']>=$limit)return false;
  $row['attempts']++;$raw=json_encode($row,JSON_THROW_ON_ERROR);
  $tmp=tempnam($dir,'.discovery-budget-');if($tmp===false)throw new RuntimeException('No se pudo preparar presupuesto.');
  try{if(!chmod($tmp,0600)||file_put_contents($tmp,$raw)!==strlen($raw)||!rename($tmp,$path))throw new RuntimeException('No se pudo reservar presupuesto.');}
  finally{if(is_file($tmp))unlink($tmp);}
  return true;
 }finally{flock($lock,LOCK_UN);fclose($lock);}
}

function ds_store(string $dir):PDO{
 $path=$dir.'/discovery.sqlite';
 if(is_link($path))throw new RuntimeException('Ruta privada no válida.');
 $db=new PDO('sqlite:'.$path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
 chmod($path,0600);$db->exec('PRAGMA busy_timeout=5000');
 $db->exec('CREATE TABLE IF NOT EXISTS candidates (id TEXT PRIMARY KEY, url TEXT NOT NULL, host TEXT NOT NULL, municipality TEXT NOT NULL, state TEXT NOT NULL DEFAULT "pending", payload TEXT NOT NULL, last_seen INTEGER NOT NULL)');
 $db->exec('CREATE INDEX IF NOT EXISTS ds_host ON candidates(host,municipality)');
 $db->exec('CREATE TABLE IF NOT EXISTS sightings (candidate_id TEXT NOT NULL, query_id TEXT NOT NULL, provider TEXT NOT NULL, seen_at INTEGER NOT NULL, PRIMARY KEY(candidate_id,query_id,provider))');
 return $db;
}
function ds_save_candidates(PDO $db,array $candidates,int $now):int{
 ds_origin_schema($db);$db->beginTransaction();
 try{
  $origin=$db->prepare('INSERT OR IGNORE INTO candidate_origins VALUES(?,?,?)');
  $insert=$db->prepare('INSERT INTO candidates(id,url,host,municipality,payload,last_seen) VALUES(?,?,?,?,?,?) ON CONFLICT(id) DO UPDATE SET last_seen=excluded.last_seen');
  $seen=$db->prepare('INSERT INTO sightings VALUES(?,?,?,?) ON CONFLICT(candidate_id,query_id,provider) DO UPDATE SET seen_at=excluded.seen_at');
  $count=0;
  foreach($candidates as $c){
   // A shared corporate domain may cover several branches: do not merge on host alone.
   $id=hash('sha256',$c['municipality'].'|'.$c['url']);
   $insert->execute([$id,$c['url'],$c['host'],$c['municipality'],json_encode($c,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE),$now]);
   $seen->execute([$id,$c['query_id'],$c['provider'],$now]);if(!empty($c['company_id']))$origin->execute([$id,$c['company_id'],$c['query_id']]);$count++;
  }
  $db->commit();return $count;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function ds_domain_matches(array $candidate,array $companies):array{
 $out=[];$host=preg_replace('/^www\./i','',strtolower($candidate['host']??''));
 if($host==='')return [];
 foreach($companies as $id=>$p){
  $web=$p['website']??'';if(!is_string($web)||$web==='')continue;
  $h=parse_url($web,PHP_URL_HOST);if(!is_string($h))continue;
  if(preg_replace('/^www\./i','',strtolower($h))===$host)$out[]=['company'=>(string)$id,'name'=>$p['name']??'','municipality'=>$p['municipality']??'','inactive'=>!empty($p['directory_state']),'reason'=>'same_domain'];
 }
 return $out;
}
/** Execute one pending query, respecting the global reservation before any provider call. */
function ds_execute_query(string $dir,PDO $db,array &$query,callable $search,string $provider,int $limit,int $now):bool{
 if(($query['state']??'pending')!=='pending')return false;
 if(!ds_reserve($dir,$limit,$now))return false;
 try{
  $rows=$search($query['query']);if(!is_array($rows))throw new RuntimeException('Respuesta no válida.');
  $query['found']=ds_save_candidates($db,ds_candidates($query,$rows,$provider),$now);
  $query['state']='processed';
 }catch(Throwable $e){$query['state']='failed';$query['error']='Consulta o almacenamiento no completado';}
 $query['finished']=$now;return true;
}

/** Reviewed identity fields only: search titles are not legal names. */
function ds_identity_matches(array $candidate,array $profile,array $companies):array{
 $out=[];
 $add=function(string $id,string $reason)use(&$out,$companies){
  if(!isset($companies[$id]))return;
  $p=$companies[$id];$out[$id]??=['company'=>$id,'name'=>$p['name']??'','municipality'=>$p['municipality']??'','inactive'=>!empty($p['directory_state']),'reasons'=>[]];
  if(!in_array($reason,$out[$id]['reasons'],true))$out[$id]['reasons'][]=$reason;
 };
 foreach(ds_domain_matches($candidate,$companies) as $r)$add($r['company'],'same_domain');
 $idx=imp_index($companies);
 $nif=imp_nif($profile['nif']??'');
 if($nif!=='')foreach(array_keys($idx['nif'][$nif]??[]) as $id)$add((string)$id,'same_published_nif');
 foreach(['name','trade_name'] as $field){
  $name=imp_norm($profile[$field]??'');if($name==='')continue;
  foreach(['name','trade'] as $type)foreach(array_keys($idx[$type][$name]??[]) as $id)$add((string)$id,'same_name');
  $base=ps_cross_name($profile[$field]);
  if(strlen($base)<5||empty($profile['municipality']))continue;
  foreach($companies as $id=>$p){
   if(location_norm($p['municipality']??'')!==location_norm($profile['municipality']))continue;
   foreach(['name','trade_name'] as $k)if(ps_cross_name($p[$k]??'')===$base)$add((string)$id,'similar_legal_name_same_municipality');
  }
 }
 return array_values($out);
}
function ds_cross_sources(array $profile,?array $borme,array $professional):array{
 $out=['borme'=>null,'professional'=>[]];
 $name=$profile['name']??'';$town=$profile['municipality']??'';
 if(trim($name)==='')return $out;
 if($borme!==null)$out['borme']=ps_cross_find($borme,$name,$town);
 $out['professional']=ps_cross_find($professional,$name,$town);
 return $out;
}

function ds_queue_schema(PDO $db):void{
 $db->exec("CREATE TABLE IF NOT EXISTS search_queue (id TEXT PRIMARY KEY, payload TEXT NOT NULL, state TEXT NOT NULL DEFAULT 'pending', attempts INTEGER NOT NULL DEFAULT 0, finished INTEGER, found INTEGER NOT NULL DEFAULT 0)");
}
function ds_enqueue(PDO $db,array $queries):int{
 ds_queue_schema($db);$q=$db->prepare('INSERT OR IGNORE INTO search_queue(id,payload) VALUES(?,?)');$count=0;
 $db->beginTransaction();
 try{
  foreach($queries as $row){
   if(!is_array($row)||!preg_match('/^[a-f0-9]{64}$/D',$row['id']??'')||!is_string($row['query']??null)||strlen($row['query'])>600)throw new InvalidArgumentException('Consulta no válida.');
   $q->execute([$row['id'],json_encode($row,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);$count+=$q->rowCount();
  }
  $db->commit();return $count;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function ds_worker_run(string $dir,PDO $db,callable $search,callable $authorization,int $limit,int $batch=20):int{
 ds_queue_schema($db);$path=$dir.'/discovery-worker.lock';
 if(is_link($path))throw new RuntimeException('Ruta de bloqueo no válida.');
 $lock=fopen($path,'c');if($lock===false)throw new RuntimeException('Bloqueo no disponible.');
 try{
  if(!flock($lock,LOCK_EX|LOCK_NB))return 0;
  // Interrupted requests are not repeated automatically: they may have been billed.
  $db->exec("UPDATE search_queue SET state='interrupted' WHERE state='running'");
  $done=0;$next=$db->prepare("SELECT id,payload FROM search_queue WHERE state='pending' ORDER BY rowid LIMIT 1");
  $claim=$db->prepare("UPDATE search_queue SET state='running',attempts=attempts+1 WHERE id=? AND state='pending'");
  $finish=$db->prepare("UPDATE search_queue SET state=?,finished=?,found=? WHERE id=? AND state='running'");
  while($done<max(1,min(20,$batch))&&$authorization()){
   $next->execute();$row=$next->fetch(PDO::FETCH_ASSOC);$next->closeCursor();if(!$row)break;
   $query=json_decode($row['payload'],true,32,JSON_THROW_ON_ERROR);
   if(!ds_reserve($dir,$limit,time()))break;
   $claim->execute([$row['id']]);if($claim->rowCount()!==1)continue;
   $state='failed';$found=0;
   try{
    if(!$authorization()){$state='interrupted';}
    else{
     $rows=$search($query['query']);if(!is_array($rows))throw new RuntimeException('Respuesta incorrecta.');
     $found=ds_save_candidates($db,ds_candidates($query,$rows,'brave'),time());$state='processed';
    }
   }catch(Throwable $e){$state='failed';}
   $finish->execute([$state,time(),$found,$row['id']]);$done++;
   // Stop on provider failure to avoid spending the remaining daily allowance.
   if($state!=='processed')break;
  }
  return $done;
 }finally{flock($lock,LOCK_UN);fclose($lock);}
}

function ds_config_read(string $dir):array{
 $default=['provider'=>'brave','enabled'=>false,'reuse_confirmed'=>false,'daily_limit'=>0,'token'=>''];
 $path=$dir.'/discovery-config.json';
 if(is_link($path))throw new RuntimeException('Ruta de configuración no válida.');
 if(!is_file($path))return $default;
 if(filesize($path)>8192||(fileperms($path)&0077)!==0)throw new RuntimeException('Configuración privada no válida.');
 $raw=file_get_contents($path);if($raw===false)throw new RuntimeException('No se pudo leer configuración.');
 $c=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
 if(!is_array($c)||($c['provider']??null)!=='brave'||!is_bool($c['enabled']??null)||!is_bool($c['reuse_confirmed']??null)||!is_int($c['daily_limit']??null)||$c['daily_limit']<0||$c['daily_limit']>100||!is_string($c['token']??null))throw new RuntimeException('Configuración dañada.');
 return $c;
}
function ds_config_save(string $dir,array $c):void{
 $path=$dir.'/discovery-config.json';if(is_link($path))throw new RuntimeException('Ruta de configuración no válida.');
 $tmp=tempnam($dir,'.discovery-config-');if($tmp===false)throw new RuntimeException('Configuración no disponible.');
 try{
  $raw=json_encode($c,JSON_THROW_ON_ERROR);
  if(!chmod($tmp,0600)||file_put_contents($tmp,$raw)!==strlen($raw)||!rename($tmp,$path))throw new RuntimeException('No se pudo guardar configuración.');
 }finally{if(is_file($tmp))unlink($tmp);}
}
function ds_admin_action(array &$d,string $dir):string{
 require_admin();$cid=$d['settings']['active'];editable($d,$cid);
 $mode=field('mode');
 try{
  if($mode==='config'){
   $c=ds_config_read($dir);
   $limit=field('daily_limit');if(!preg_match('/^(?:[0-9]|[1-9][0-9]|100)$/D',$limit))throw new InvalidArgumentException('Límite entre 0 y 100.');
   $token=field('api_token',512);
   if($token!==''&&!preg_match('/^[A-Za-z0-9._-]{10,512}$/D',$token))throw new InvalidArgumentException('Formato de clave no válido.');
   if(field('remove_token')==='yes')$c['token']='';elseif($token!=='')$c['token']=$token;
   $c['daily_limit']=(int)$limit;$c['reuse_confirmed']=field('reuse')==='yes';
   $c['enabled']=field('enabled')==='yes'&&$c['daily_limit']>0;
   if($c['enabled']&&(!$c['reuse_confirmed']||$c['token']===''))throw new InvalidArgumentException('Se requiere clave y autorización expresa de uso y coste.');
   ds_config_save($dir,$c);
   flash('Configuración guardada. No se ha ejecutado ninguna consulta.');
  }elseif($mode==='pause'){
   $c=ds_config_read($dir);$c['enabled']=false;ds_config_save($dir,$c);flash('Prospección pausada.');
  }elseif($mode==='research_batch'){
   if(field('confirm')!=='yes')throw new InvalidArgumentException('Confirme la investigación.');
   $scope=field('scope');$ids=null;
   if($scope==='selected'){$ids=$_POST['discovery_research_ids']??[];if(!is_array($ids))throw new InvalidArgumentException('Selección no válida.');}
   elseif($scope!=='all')throw new InvalidArgumentException('Ámbito no válido.');
   $r=ds_research_batch(ds_store($dir),$ids);flash($r['queued'].' investigaciones añadidas; '.$r['skipped'].' URLs incompatibles.');
  }elseif($mode==='create_batch'){
   if(field('confirm')!=='yes')throw new InvalidArgumentException('Confirme la identidad y los datos de cada empresa.');
   $ids=$_POST['discovery_create_ids']??[];if(!is_array($ids))throw new InvalidArgumentException('Selección no válida.');
   $created=ds_create_batch($d,ds_store($dir),$ids,$_POST['review']??[]);
   foreach($created as $mid)audit($d,'Alta masiva revisada desde prospección activa',$cid,$mid);
   flash(count($created).' empresas incorporadas sin asignar plazas.');
  }elseif($mode==='accept_web_batch'){
   if(field('confirm')!=='yes')throw new InvalidArgumentException('Confirme la titularidad de las webs.');
   $pairs=$_POST['discovery_pairs']??[];if(!is_array($pairs))throw new InvalidArgumentException('Selección no válida.');
   $count=ds_accept_web_batch($d,ds_store($dir),$pairs);flash($count.' webs incorporadas a fichas existentes.');
  }elseif(in_array($mode,['quality_web','quality_corporate'],true)){
   if(field('confirm')!=='yes')throw new InvalidArgumentException('Confirme la investigación.');
   $scope=field('scope');if(!in_array($scope,['all','selected'],true))throw new InvalidArgumentException('Ámbito no válido.');
   $ids=$scope==='selected'?($_POST['discovery_company_ids']??[]):null;
   if($ids!==null&&!is_array($ids))throw new InvalidArgumentException('Selección no válida.');
   $selection=ds_quality_selection($d,field('quality_town'),field('quality_priority'),field('quality_missing'),$ids);
   if($mode==='quality_web'){
    $count=$selection['web']?ds_enqueue(ds_store($dir),ds_missing_web_queries($d,null,$selection['web'])):0;
    flash($count.' consultas nuevas añadidas a la cola.');
   }else{
    cs_job_locked($dir,function()use($d,$dir,$selection){
     if(cs_job_load($dir))throw new RuntimeException('Archive primero la investigación anterior tras revisar sus resultados.');
     $job=cs_queue_new($d['companies'],$selection['corporate']);
     if(!$job['items'])throw new RuntimeException('No hay fichas incompletas con web HTTPS compatible.');
     $flag=$dir.'/corporate-enabled';if(is_link($flag))throw new RuntimeException('Autorización no válida.');
     cs_job_save($dir,$job);
     if(file_put_contents($flag,'authorized',LOCK_EX)===false)throw new RuntimeException('No se pudo autorizar la investigación.');chmod($flag,0600);
    });
    flash('Investigación corporativa de fichas filtradas planificada.');
   }
  }elseif($mode==='missing_web'){
   if(field('confirm')!=='yes')throw new InvalidArgumentException('Confirme la planificación.');
   $town=field('municipality');if($town!==''&&!isset(ds_municipalities()[$town]))throw new InvalidArgumentException('Municipio no válido.');
   $scope=field('scope');$selected=null;
   if($scope==='selected'){
    $selected=$_POST['discovery_company_ids']??[];
    if(!is_array($selected)||!count($selected)||count($selected)>50)throw new InvalidArgumentException('Seleccione entre 1 y 50 fichas.');
    foreach($selected as $id)if(!is_string($id)||!isset($d['companies'][$id]))throw new InvalidArgumentException('Empresa no válida.');
   }elseif($scope!=='all')throw new InvalidArgumentException('Ámbito no válido.');
   $count=ds_enqueue(ds_store($dir),ds_missing_web_queries($d,$town===''?null:$town,$selected));flash($count.' consultas nuevas añadidas a la cola.');
  }elseif($mode==='plan'){
   if(field('confirm')!=='yes')throw new InvalidArgumentException('Confirme la planificación.');
   $town=field('municipality');$sector=field('sector');$queries=ds_plan($town,$sector);
   $count=ds_enqueue(ds_store($dir),$queries);flash($count.' consultas nuevas añadidas. No se han repetido las existentes.');
  }else throw new InvalidArgumentException('Operación no válida.');
 }catch(Throwable $e){fail('No se pudo completar la operación de prospección. Compruebe los datos y la configuración privada.',409);}
 audit($d,'Prospección activa: '.$mode,$cid);return '?v=public_sources';
}
function ds_admin_ui(array $d,string $dir):void{
 require_admin();ds_quality_ui($d);$edit=empty($d['courses'][$d['settings']['active']]['closed']);
 echo '<section class="card"><h2>Prospección activa de nuevas empresas</h2><p>Brave Search API · Servicio externo opcional. Las consultas pueden generar costes. El límite cuenta intentos, no euros.</p>';
 try{$c=ds_config_read($dir);}catch(Throwable $e){echo '<p>Configuración privada no disponible.</p></section>';return;}
 echo '<p>'.($c['enabled']?'Búsquedas autorizadas':'Búsquedas desactivadas').' · Límite diario: '.h($c['daily_limit']).' · Clave '.($c['token']!==''?'configurada':'no configurada').'</p>';
 if($edit){
  form_start('ds_admin',['mode'=>'config']);
  echo '<label>Clave API (dejar vacía para conservar)<input type="password" name="api_token" autocomplete="new-password" maxlength="512"></label>';
  echo '<label>Límite diario de consultas<input type="number" name="daily_limit" min="0" max="100" required value="'.h($c['daily_limit']).'"></label>';
  echo '<label class="check"><input type="checkbox" name="remove_token" value="yes"> Eliminar clave guardada</label>';
  echo '<label class="check"><input type="checkbox" name="reuse" value="yes"'.($c['reuse_confirmed']?' checked':'').'> Confirmo que el plan permite almacenar y reutilizar resultados y acepto sus costes.</label>';
  echo '<label class="check"><input type="checkbox" name="enabled" value="yes"'.($c['enabled']?' checked':'').'> Autorizar búsquedas automáticas</label>';
  end_form('Guardar configuración');
  if($c['enabled']){form_start('ds_admin',['mode'=>'pause']);end_form('Pausar búsquedas');}
  form_start('ds_admin',['mode'=>'plan']);
  $towns=array_keys(ds_municipalities());select_field('municipality','Municipio',array_combine($towns,$towns));
  select_field('sector','Sector',ds_sector_options());
  echo '<label class="check"><input type="checkbox" name="confirm" value="yes" required> Añadir las consultas a la cola. Si el servicio está autorizado, se ejecutarán automáticamente.</label>';end_form('Planificar búsquedas');
 }
 try{
  $db=ds_store($dir);ds_queue_schema($db);
  echo '<h3>Estado de la cola</h3>';
  $counts=$db->query('SELECT state, COUNT(*) AS n FROM search_queue GROUP BY state')->fetchAll(PDO::FETCH_ASSOC);
  foreach($counts as $row)echo '<p>'.h($row['state']).': '.h($row['n']).'</p>';
  echo '<p>Candidatos almacenados: '.h($db->query('SELECT COUNT(*) FROM candidates')->fetchColumn()).'</p>';ds_missing_web_ui($d,$db);ds_batch_web_ui($d,$db);ds_research_batch_ui($d,$db);ds_create_batch_ui($d,$db);ds_candidate_ui($d,$dir,$db);
 }catch(Throwable $e){echo '<p>Repositorio no disponible. Compruebe PDO SQLite.</p>';}
 echo '</section>';
}

function ds_candidate_get(PDO $db,string $id):?array{
 if(!preg_match('/^[a-f0-9]{64}$/D',$id))return null;
 $q=$db->prepare('SELECT * FROM candidates WHERE id=?');$q->execute([$id]);$r=$q->fetch(PDO::FETCH_ASSOC);
 if(!$r)return null;
 $p=json_decode($r['payload'],true,32,JSON_THROW_ON_ERROR);
 return is_array($p)?array_merge($p,['id'=>$r['id'],'state'=>$r['state'],'last_seen'=>(int)$r['last_seen']]):null;
}
function ds_candidate_action(array &$d,string $dir):string{
 require_admin();$cid=$d['settings']['active'];editable($d,$cid);
 if(field('confirm')!=='yes')fail('Confirme la revisión.');
 $db=ds_store($dir);$id=field('candidate');$r=ds_candidate_get($db,$id);
 if(!$r)fail('Candidato no disponible.',404);
 $mode=field('decision');
 if($mode==='discard'||$mode==='reopen'){
  $next=$mode==='discard'?'discarded':'pending';
  $q=$db->prepare("UPDATE candidates SET state=? WHERE id=? AND state IN ('pending','discarded')");$q->execute([$next,$id]);
 }elseif($mode==='research'){
  try{ds_research_enqueue($db,$r,field('verified_website',500));}catch(InvalidArgumentException $e){fail($e->getMessage(),409);}
  flash('Investigación corporativa añadida a la cola.');return '?v=public_sources';
 }elseif($mode==='create'){
  $raw=[];foreach(['name','trade_name','nif','municipality','zone','address','website','emails','phone','sector','kind'] as $k)$raw[$k]=field($k,500);
  try{$mid=ds_create_from_review($d,$r,$raw);}catch(InvalidArgumentException|RuntimeException $e){fail($e->getMessage(),409);}
  audit($d,'Alta revisada desde prospección activa, sin plazas FEOE asignadas',$cid,$mid);
  flash('Empresa incorporada al directorio con evidencia de procedencia.');return '?v=public_sources';
 }elseif($mode==='link'){
  if($r['state']!=='pending')fail('Candidato no pendiente.',409);
  $mid=field('company');if(!isset($d['companies'][$mid])||!company_active($d,$mid))fail('Empresa no válida.',404);
  $p=&$d['companies'][$mid];
  // The result URL is not assumed to be the official site. Administrator must provide a verified website.
  $web=field('verified_website',500);
  try{[$host]=cs_target($web);}catch(InvalidArgumentException $e){fail('Web HTTPS no válida.');}
  if(preg_replace('/^www\./','',$host)!==preg_replace('/^www\./','',$r['host']))fail('La web debe corresponder al dominio de la evidencia.');
  if(!company_web_valid($web))fail('Web no válida.');
  $existing=trim($p['website']??'');
  if($existing!==''&&$existing!==$web)fail('La ficha ya dispone de otra web; no se sobrescribirá.',409);
  ps_link_evidence($p,'discovery',$id,['name'=>$p['name'],'url'=>$r['url'],'website'=>$web,'provider'=>$r['provider'],'investigated_at'=>date(DATE_ATOM,$r['last_seen'])]);
  if($existing===''){
   $p['website']=$web;$p['public_source_field_history'][]=['field'=>'website','value'=>$web,'reference'=>$id,'url'=>$r['url'],'accepted_at'=>date(DATE_ATOM)];
  }
  // The main JSON is saved by the controller; do not mark the SQLite record as linked before that save.
  audit($d,'Vinculación de web desde prospección activa',$cid,$mid);
 }else fail('Decisión no válida.');
 flash('Revisión guardada.');return '?v=public_sources';
}
function ds_candidate_ui(array $d,string $dir,PDO $db):void{
 $filter=$_GET['discovery_state']??'pending';if(!is_string($filter)||!in_array($filter,['pending','discarded','all'],true))$filter='pending';
 $page=max(1,min(100000,(int)($_GET['discovery_page']??1)));$edit=empty($d['courses'][$d['settings']['active']]['closed']);
 $linked=[];foreach($d['companies'] as $mid=>$p)foreach($p['public_source_evidence']??[] as $e)if(($e['type']??'')==='discovery')$linked[$e['reference']][]=$mid;
 echo '<h3>Candidatos localizados</h3><p>El municipio es el ámbito de búsqueda, no una ubicación acreditada. Compruebe la identidad y la web oficial antes de vincular.</p>';
 foreach(['pending'=>'Pendientes','discarded'=>'Descartados','all'=>'Todos'] as $k=>$label)echo '<a href="?v=public_sources&amp;discovery_state='.h($k).'">'.h($label).'</a> · ';
 $q=$db->prepare('SELECT id FROM candidates'.($filter==='all'?'':' WHERE state=:state').' ORDER BY last_seen DESC,id LIMIT 26 OFFSET :offset');
 if($filter!=='all')$q->bindValue(':state',$filter);$q->bindValue(':offset',($page-1)*25,PDO::PARAM_INT);$q->execute();$ids=$q->fetchAll(PDO::FETCH_COLUMN);
 foreach(array_slice($ids,0,25) as $id){
  $r=ds_candidate_get($db,$id);if(!$r)continue;
  $research=ds_research_get($db,$id);$prefill=ds_research_prefill($research);$matches=ds_identity_matches($r,$prefill,$d['companies']);
  echo '<details><summary>'.h($r['title']).' · '.h($r['municipality']).($linked[$id]??[]?' · Vinculado':'').'</summary><p>'.h($r['snippet']).'</p><p><a href="'.h($r['url']).'" target="_blank" rel="noopener noreferrer">'.h($r['url']).'</a></p>';
  foreach($matches as $m)echo '<p>Posible coincidencia: '.h($m['name']).($m['inactive']?' (inactiva)':'').'</p>';
  foreach(ds_origin_companies($db,$id) as $mid)if(isset($d['companies'][$mid]))echo '<p>Consulta originada por: '.h($d['companies'][$mid]['name']).'</p>';
  foreach($linked[$id]??[] as $mid)echo '<p>Evidencia vinculada a '.h($d['companies'][$mid]['name']??$mid).'</p>';
  if($edit){
   form_start('ds_candidate',['candidate'=>$id,'decision'=>$r['state']==='discarded'?'reopen':'discard']);echo '<label><input type="checkbox" name="confirm" value="yes" required> Confirmar</label>';end_form($r['state']==='discarded'?'Recuperar candidato':'Descartar candidato');
   if($r['state']==='pending'&&empty($linked[$id])){
    if($research)echo '<p>Investigación corporativa: '.h($research['state']).'</p><details><summary>Evidencias de investigación</summary><pre>'.h(json_encode($research['result'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)).'</pre></details>';
    if(!$research||!in_array($research['state'],['pending','running'],true)){form_start('ds_candidate',['candidate'=>$id,'decision'=>'research']);input('verified_website','Web oficial comprobada',$prefill['website']??'','url',true);echo '<label><input type="checkbox" name="confirm" value="yes" required> Autorizo la consulta de esta web y he comprobado las condiciones de reutilización.</label>';end_form('Investigar web sin IA');}
    echo '<details><summary>Alta de empresa verificada</summary><p>Introduzca datos comprobados en la fuente. No se asignarán plazas ni se confirmarán centros de trabajo.</p>';
    form_start('ds_candidate',['candidate'=>$id,'decision'=>'create']);
    input('name','Razón social comprobada',$prefill['name']??'','text',true);input('trade_name','Nombre comercial',$prefill['trade_name']??'');input('nif','NIF publicado (opcional)',$prefill['nif']??'');
    $towns=array_keys(ds_municipalities());select_field('municipality','Municipio comprobado',array_combine($towns,$towns),$r['municipality']);
    input('zone','Localidad comprobada',$prefill['zone']??'','text',true);input('address','Dirección comprobada',$prefill['address']??'','text',true);input('website','Web oficial verificada',$prefill['website']??'','url',true);input('emails','Correo profesional',$prefill['emails']??'','email',true);input('phone','Teléfono profesional',$prefill['phone']??'','tel',true);input('sector','Actividad económica',$prefill['sector']??'','text',true);
    select_field('kind','Tipo',['Empresa'=>'Empresa','Organismo'=>'Organismo','Asociación'=>'Asociación']);
    echo '<label class="check"><input type="checkbox" name="confirm" value="yes" required> He comprobado la identidad, ubicación, contacto y procedencia de los datos.</label>';end_form('Incorporar empresa');echo '</details>';
   }
   if($r['state']==='pending'){
    $opts=[];foreach($d['companies'] as $mid=>$p)if(company_active($d,(string)$mid)&&trim($p['website']??'')==='')$opts[$mid]=$p['name'];
    if($opts){form_start('ds_candidate',['candidate'=>$id,'decision'=>'link']);select_field('company','Empresa existente sin web',$opts);input('verified_website','Web oficial verificada','','url',true);echo '<label><input type="checkbox" name="confirm" value="yes" required> He comprobado que es la web oficial de esta empresa.</label>';end_form('Vincular web');}
   }
  }
  echo '</details>';
 }
 $base='?v=public_sources&amp;discovery_state='.h($filter).'&amp;discovery_page=';
 if($page>1)echo '<a href="'.$base.($page-1).'">Anterior</a> ';if(count($ids)>25)echo '<a href="'.$base.($page+1).'">Siguiente</a>';
}

function ds_review_profile(array $raw,array $candidate):array{
 foreach(['name','municipality','zone','address','website','emails','phone','sector'] as $k)if(!is_string($raw[$k]??null)||trim($raw[$k])==='')throw new InvalidArgumentException('Campo obligatorio: '.$k);
 if(!isset(ds_municipalities()[$raw['municipality']]))throw new InvalidArgumentException('Municipio fuera del ámbito.');
 [$host]=cs_target($raw['website']);
 if(preg_replace('/^www\./','',$host)!==preg_replace('/^www\./','',$candidate['host']))throw new InvalidArgumentException('Dominio distinto de la evidencia.');
 if(!company_web_valid($raw['website']))throw new InvalidArgumentException('Web no válida.');
 if(!preg_match('/^\+?[0-9 ().-]{7,30}$/D',$raw['phone']))throw new InvalidArgumentException('Teléfono no válido.');
 $phone=preg_replace('/[^0-9+]/','',$raw['phone']);
 if(!preg_match('/^(?:\+34|0034)?[6789][0-9]{8}$/D',$phone))throw new InvalidArgumentException('Teléfono español no válido.');
 $raw['phone']='+34'.substr($phone,-9);
 $raw['location_source']=$candidate['url'];
 $p=imp_profile($raw);
 $p['municipality']=$raw['municipality'];
 // An address is reviewed location evidence, not confirmation of a FEOE placement.
 return $p;
}
function ds_existing_links(array $companies,string $id):array{
 $out=[];foreach($companies as $mid=>$p)foreach($p['public_source_evidence']??[] as $e)if(($e['type']??'')==='discovery'&&($e['reference']??'')===$id){$out[]=(string)$mid;break;}
 return $out;
}
function ds_create_from_review(array &$d,array $candidate,array $raw):string{
 if($candidate['state']!=='pending'||ds_existing_links($d['companies'],$candidate['id']))throw new RuntimeException('Candidato ya vinculado o no pendiente.');
 $p=ds_review_profile($raw,$candidate);
 if(ds_identity_matches($candidate,$p,$d['companies'])||imp_matches(imp_index($d['companies']),$p))throw new RuntimeException('Existe una posible coincidencia. Revise las fichas antes de crear otra.');
 $mid=uid();
 ps_link_evidence($p,'discovery',$candidate['id'],['name'=>$p['name'],'url'=>$candidate['url'],'website'=>$p['website'],'provider'=>$candidate['provider'],'investigated_at'=>date(DATE_ATOM,$candidate['last_seen'])]);
 $d['companies'][$mid]=$p;
 return $mid;
}

function ds_research_schema(PDO $db):void{
 $db->exec("CREATE TABLE IF NOT EXISTS candidate_research (candidate_id TEXT PRIMARY KEY, website TEXT NOT NULL, state TEXT NOT NULL DEFAULT 'pending', payload TEXT, finished INTEGER)");
}
function ds_research_enqueue(PDO $db,array $candidate,string $web):void{
 if($candidate['state']!=='pending')throw new InvalidArgumentException('Candidato no pendiente.');
 [$host]=cs_target($web);
 if(preg_replace('/^www\./','',$host)!==preg_replace('/^www\./','',$candidate['host']))throw new InvalidArgumentException('La web debe pertenecer al dominio localizado.');
 ds_research_schema($db);
 $q=$db->prepare("INSERT INTO candidate_research(candidate_id,website) VALUES(?,?) ON CONFLICT(candidate_id) DO UPDATE SET website=excluded.website,state='pending',payload=NULL,finished=NULL WHERE candidate_research.state IN ('failed','partial','processed','interrupted')");
 $q->execute([$candidate['id'],$web]);
}
function ds_research_get(PDO $db,string $id):?array{
 ds_research_schema($db);$q=$db->prepare('SELECT * FROM candidate_research WHERE candidate_id=?');$q->execute([$id]);$r=$q->fetch(PDO::FETCH_ASSOC);
 if(!$r)return null;
 $r['result']=$r['payload']?json_decode($r['payload'],true,32,JSON_THROW_ON_ERROR):[];
 unset($r['payload']);return $r;
}
function ds_research_run(PDO $db,string $dir,callable $investigate,int $limit=20):int{
 ds_research_schema($db);$path=$dir.'/discovery-research.lock';
 if(is_link($path))throw new RuntimeException('Ruta de bloqueo no válida.');
 $lock=fopen($path,'c');if($lock===false)throw new RuntimeException('Bloqueo no disponible.');
 try{
  if(!flock($lock,LOCK_EX|LOCK_NB))return 0;
  $db->exec("UPDATE candidate_research SET state='interrupted' WHERE state='running'");
  $q=$db->prepare("SELECT r.candidate_id,r.website FROM candidate_research r JOIN candidates c ON c.id=r.candidate_id WHERE r.state='pending' AND c.state='pending' ORDER BY r.rowid LIMIT 1");
  $claim=$db->prepare("UPDATE candidate_research SET state='running' WHERE candidate_id=? AND state='pending'");
  $finish=$db->prepare("UPDATE candidate_research SET state=?,payload=?,finished=? WHERE candidate_id=? AND state='running'");
  $done=0;
  while($done<max(1,min(20,$limit))){
   $q->execute();$r=$q->fetch(PDO::FETCH_ASSOC);$q->closeCursor();if(!$r)break;
   $claim->execute([$r['candidate_id']]);if($claim->rowCount()!==1)continue;
   $state='failed';$result=[];
   try{
    $result=$investigate($r['website']);
    if(!is_array($result)||!is_array($result['result']['pages']??null)||!is_array($result['result']['errors']??null))throw new RuntimeException('Resultado no válido.');
    $state=$result['result']['pages']?($result['result']['errors']?'partial':'processed'):'failed';
   }catch(Throwable $e){$result=[];}
   $finish->execute([$state,json_encode($result,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE),time(),$r['candidate_id']]);$done++;
  }
  return $done;
 }finally{flock($lock,LOCK_UN);fclose($lock);}
}
function ds_research_prefill(?array $research):array{
 if(!$research||!in_array($research['state'],['processed','partial'],true))return [];
 $out=['website'=>$research['website']];$values=[];
 $item=['url'=>$research['website'],'result'=>$research['result']];
 foreach(cs_contact_proposals(['website'=>$research['website']],$item) as $k=>$p)$out[$k]=$p['value'];
 foreach($research['result']['result']['pages']??[] as $page)foreach($page['organizations']??[] as $org){
  foreach(['legalName'=>'name','name'=>'trade_name','taxID'=>'nif','description'=>'sector'] as $src=>$dst){
   $v=cs_text($org[$src]??null,500);if($v!=='')$values[$dst][$v]=true;
  }
  foreach($org['addresses']??[] as $a){
   $v=cs_text($a['streetAddress']??null,500);if($v!=='')$values['address'][$v]=true;
   $v=cs_text($a['addressLocality']??null,250);if($v!=='')$values['zone'][$v]=true;
  }
 }
 foreach($values as $k=>$v)if(count($v)===1)$out[$k]=array_key_first($v);
 // Search municipality is not verified geography; administrator must check it.
 return $out;
}

function ds_missing_web_queries(array $d,?string $municipality=null,?array $selected=null):array{
 $out=[];
 foreach($d['companies'] as $mid=>$p){
  $mid=(string)$mid;
  if(!company_active($d,$mid)||trim($p['website']??'')!==''||($selected!==null&&!in_array($mid,$selected,true)))continue;
  $town=$p['municipality']??'';
  if(!isset(ds_municipalities()[$town])||($municipality!==null&&$town!==$municipality))continue;
  $names=array_unique(array_filter([trim($p['name']??''),trim($p['trade_name']??'')]));
  foreach($names as $name){
   try{$queries=ds_company_queries($name,$town);}catch(InvalidArgumentException $e){continue;}
   foreach($queries as $query){
    $id=hash('sha256','missing_web|'.$mid.'|'.$query);
    $out[$id]=['id'=>$id,'company_id'=>$mid,'municipality'=>$town,'locality'=>$p['zone']??$town,'sector'=>'missing_web','query'=>$query];
   }
  }
 }
 return array_values($out);
}
function ds_origin_schema(PDO $db):void{
 $db->exec('CREATE TABLE IF NOT EXISTS candidate_origins (candidate_id TEXT NOT NULL, company_id TEXT NOT NULL, query_id TEXT NOT NULL, PRIMARY KEY(candidate_id,company_id,query_id))');
}
function ds_origin_companies(PDO $db,string $id):array{
 ds_origin_schema($db);
 $q=$db->prepare('SELECT DISTINCT company_id FROM candidate_origins WHERE candidate_id=?');$q->execute([$id]);return $q->fetchAll(PDO::FETCH_COLUMN);
}
function ds_missing_web_ui(array $d,PDO $db):void{
 $town=$_GET['missing_web_town']??'';if(!is_string($town)||($town!==''&&!isset(ds_municipalities()[$town])))$town='';
 $filter=$_GET['missing_web_state']??'all';if(!is_string($filter)||!in_array($filter,['all','unplanned','pending','processed','empty','failed'],true))$filter='all';
 $stats=[];
 $q=$db->query('SELECT payload,state,found FROM search_queue');
 while($r=$q->fetch(PDO::FETCH_ASSOC)){
  $p=json_decode($r['payload'],true);$mid=$p['company_id']??null;if(!is_string($mid))continue;
  $stats[$mid][]=$r;
 }
 $rows=[];
 foreach(ds_missing_web_queries($d,$town===''?null:$town) as $p)$rows[$p['company_id']]=$d['companies'][$p['company_id']];
 $state=function(string $mid)use($stats):string{
  $r=$stats[$mid]??[];if(!$r)return 'unplanned';$states=array_column($r,'state');
  if(array_intersect($states,['pending','running']))return 'pending';
  if(array_sum(array_column($r,'found'))>0)return 'processed';
  if(array_intersect($states,['failed','interrupted']))return 'failed';
  return 'empty';
 };
 $labels=['all'=>'Todas','unplanned'=>'Sin planificar','pending'=>'Pendientes','processed'=>'Con resultados','empty'=>'Sin resultados','failed'=>'Con incidencias'];
 echo '<h3>Empresas existentes sin página web</h3><p>'.h(count($rows)).' empresas activas con municipio identificado. Las consultas se incorporan a la cola y respetan el presupuesto diario.</p>';
 echo '<form method="get"><input type="hidden" name="v" value="public_sources">';
 select_field('missing_web_town','Municipio',[''=>'Todos']+array_combine(array_keys(ds_municipalities()),array_keys(ds_municipalities())),$town);
 select_field('missing_web_state','Estado',$labels,$filter);
 echo '<button>Filtrar</button></form>';
 $edit=empty($d['courses'][$d['settings']['active']]['closed']);
 if($edit){
  form_start('ds_admin',['mode'=>'missing_web','scope'=>'all','municipality'=>$town]);echo '<label><input type="checkbox" name="confirm" value="yes" required> Planificar todas las empresas sin web del municipio seleccionado, independientemente del filtro de estado.</label>';end_form('Planificar todas');
  form_start('ds_admin',['mode'=>'missing_web','scope'=>'selected','municipality'=>$town]);echo '<button type="button" class="secondary" data-ps-select="all">Marcar página</button> <button type="button" class="secondary" data-ps-select="none">Desmarcar</button>';
 }
 $page=max(1,min(100000,(int)($_GET['missing_web_page']??1)));$visible=array_filter($rows,fn($p,$mid)=>$filter==='all'||$state((string)$mid)===$filter,ARRAY_FILTER_USE_BOTH);
 echo '<div class="scroll"><table><thead><tr>'.($edit?'<th>Seleccionar</th>':'').'<th>Empresa</th><th>Municipio</th><th>Estado</th></tr></thead><tbody>';
 foreach(array_slice($visible,($page-1)*50,50,true) as $mid=>$p){
  echo '<tr>'.($edit?'<td><input type="checkbox" name="discovery_company_ids[]" value="'.h($mid).'"></td>':'').'<td>'.h($p['name']).'</td><td>'.h($p['municipality']).'</td><td>'.h($labels[$state((string)$mid)]).'</td></tr>';
 }
 echo '</tbody></table></div>';
 if($edit){echo '<label><input type="checkbox" name="confirm" value="yes" required> Confirmo las consultas seleccionadas.</label>';end_form('Planificar selección');}
 $base='?v=public_sources&amp;missing_web_town='.rawurlencode($town).'&amp;missing_web_state='.rawurlencode($filter).'&amp;missing_web_page=';
 if($page>1)echo '<a href="'.$base.($page-1).'">Anterior</a> ';if(count($visible)>$page*50)echo '<a href="'.$base.($page+1).'">Siguiente</a>';
}

/** Only explicit, reviewed company/candidate pairs are accepted; never overwrite existing sites. */
function ds_accept_web_batch(array &$d,PDO $db,array $pairs):int{
 if(count($pairs)<1||count($pairs)>50)throw new InvalidArgumentException('Seleccione entre 1 y 50 propuestas.');
 $prepared=[];$companies=[];$cid=$d['settings']['active'];
 foreach($pairs as $pair){
  if(!is_string($pair))throw new InvalidArgumentException('Selección no válida.');
  $parts=explode('|',$pair,2);if(count($parts)!==2)throw new InvalidArgumentException('Selección no válida.');
  [$id,$mid]=$parts;
  if(isset($companies[$mid]))throw new InvalidArgumentException('Seleccione una sola web por empresa.');
  $r=ds_candidate_get($db,$id);
  if(!$r||$r['state']!=='pending'||!in_array($mid,ds_origin_companies($db,$id),true)||!company_active($d,$mid)||!isset($d['companies'][$mid]))throw new InvalidArgumentException('Propuesta no disponible.');
  if(trim($d['companies'][$mid]['website']??'')!=='')throw new InvalidArgumentException('Una ficha ya dispone de web. Actualice la lista.');
  $research=ds_research_get($db,$id);
  if(!$research||!in_array($research['state'],['processed','partial'],true))throw new InvalidArgumentException('La web debe investigarse previamente.');
  $web=$research['website'];[$host]=cs_target($web);
  if(!company_web_valid($web)||preg_replace('/^www\./','',$host)!==preg_replace('/^www\./','',$r['host']))throw new InvalidArgumentException('Web no válida.');
  $companies[$mid]=true;$prepared[]=[$id,$mid,$r,$web];
 }
 foreach($prepared as [$id,$mid,$r,$web]){
  $p=&$d['companies'][$mid];$p['website']=$web;
  ps_link_evidence($p,'discovery',$id,['name'=>$p['name'],'url'=>$r['url'],'website'=>$web,'provider'=>$r['provider'],'investigated_at'=>date(DATE_ATOM,$r['last_seen'])]);
  $p['public_source_field_history'][]=['field'=>'website','value'=>$web,'reference'=>$id,'url'=>$r['url'],'accepted_at'=>date(DATE_ATOM)];
  audit($d,'Aceptación masiva de web comprobada',$cid,$mid);unset($p);
 }
 return count($prepared);
}
function ds_batch_web_ui(array $d,PDO $db):void{
 ds_origin_schema($db);ds_research_schema($db);
 $q=$db->query("SELECT o.candidate_id,o.company_id,r.website FROM (SELECT DISTINCT candidate_id,company_id FROM candidate_origins) o JOIN candidates c ON c.id=o.candidate_id JOIN candidate_research r ON r.candidate_id=c.id WHERE c.state='pending' AND r.state IN ('processed','partial') ORDER BY o.company_id,o.candidate_id");
 $rows=[];while($r=$q->fetch(PDO::FETCH_ASSOC)){
  $mid=$r['company_id'];if(!company_active($d,$mid)||trim($d['companies'][$mid]['website']??'')!=='')continue;
  $rows[]=$r;
 }
 echo '<h3>Webs investigadas pendientes de aceptación</h3><p>Seleccione únicamente webs cuya identidad empresarial haya comprobado. Una propuesta por ficha. El lote completo se valida antes de modificar las fichas.</p>';
 if(!$rows){echo '<p>No hay propuestas investigadas disponibles.</p>';return;}
 $page=max(1,min(100000,(int)($_GET['web_proposal_page']??1)));$edit=empty($d['courses'][$d['settings']['active']]['closed']);
 if($edit){form_start('ds_admin',['mode'=>'accept_web_batch']);echo '<button type="button" class="secondary" data-ps-select="all">Marcar página</button> <button type="button" class="secondary" data-ps-select="none">Desmarcar</button>';}
 echo '<div class="scroll"><table><thead><tr>'.($edit?'<th>Selección</th>':'').'<th>Empresa</th><th>Web investigada</th></tr></thead><tbody>';
 foreach(array_slice($rows,($page-1)*50,50) as $r){
  $mid=$r['company_id'];$web=$r['website'];$id=$r['candidate_id'];
  echo '<tr>'.($edit?'<td><input type="checkbox" name="discovery_pairs[]" value="'.h($id.'|'.$mid).'"></td>':'').'<td>'.h($d['companies'][$mid]['name']).'</td><td><a href="'.h($web).'" target="_blank" rel="noopener noreferrer">'.h($web).'</a></td></tr>';
 }
 echo '</tbody></table></div>';
 if($edit){echo '<label><input type="checkbox" name="confirm" value="yes" required> He comprobado individualmente la titularidad de todas las webs seleccionadas.</label>';end_form('Aceptar webs seleccionadas');}
 if($page>1)echo '<a href="?v=public_sources&amp;web_proposal_page='.($page-1).'">Anterior</a> ';if(count($rows)>$page*50)echo '<a href="?v=public_sources&amp;web_proposal_page='.($page+1).'">Siguiente</a>';
}

function ds_research_batch(PDO $db,?array $ids=null):array{
 ds_research_schema($db);
 if($ids!==null){
  if(count($ids)<1||count($ids)>50)throw new InvalidArgumentException('Seleccione entre 1 y 50 candidatos.');
  foreach($ids as $id)if(!is_string($id)||!preg_match('/^[a-f0-9]{64}$/D',$id))throw new InvalidArgumentException('Candidato no válido.');
 }
 $q=$db->query("SELECT c.id,c.url,c.host,c.state FROM candidates c LEFT JOIN candidate_research r ON r.candidate_id=c.id WHERE c.state='pending' AND r.candidate_id IS NULL ORDER BY c.last_seen DESC,c.id");
 $insert=$db->prepare('INSERT OR IGNORE INTO candidate_research(candidate_id,website) VALUES(?,?)');
 $count=0;$skipped=0;
 $db->beginTransaction();
 try{
  while($row=$q->fetch(PDO::FETCH_ASSOC)){
   if($ids!==null&&!in_array($row['id'],$ids,true))continue;
   try{cs_target($row['url']);if(parse_url($row['url'],PHP_URL_QUERY)!==null)throw new InvalidArgumentException('URL con parámetros.');}
   catch(InvalidArgumentException $e){$skipped++;continue;}
   // Investigate the exact public result, not an inferred official site.
   $insert->execute([$row['id'],$row['url']]);$count+=$insert->rowCount();
  }
  $q->closeCursor();$db->commit();return ['queued'=>$count,'skipped'=>$skipped];
 }catch(Throwable $e){$q->closeCursor();if($db->inTransaction())$db->rollBack();throw $e;}
}
function ds_research_batch_ui(array $d,PDO $db):void{
 ds_research_schema($db);
 $states=['all'=>'Todos','unplanned'=>'Sin investigar','pending'=>'Pendientes','running'=>'En ejecución','processed'=>'Procesados','partial'=>'Parciales','failed'=>'Fallidos','interrupted'=>'Interrumpidos'];
 $filter=$_GET['research_state']??'unplanned';if(!is_string($filter)||!isset($states[$filter]))$filter='unplanned';
 $page=max(1,min(100000,(int)($_GET['research_page']??1)));$edit=empty($d['courses'][$d['settings']['active']]['closed']);
 echo '<h3>Investigación masiva de candidatos</h3><p>Consulte únicamente páginas públicas cuya reutilización esté autorizada. Los resultados no acreditan por sí solos la titularidad de la web ni la ubicación de la empresa.</p>';
 foreach($states as $key=>$label)echo '<a href="?v=public_sources&amp;research_state='.h($key).'">'.h($label).'</a> · ';
 if($edit){
  form_start('ds_admin',['mode'=>'research_batch','scope'=>'all']);
  echo '<label><input type="checkbox" name="confirm" value="yes" required> Autorizo la investigación de todos los candidatos pendientes sin investigación previa, independientemente del filtro.</label>';end_form('Investigar todos los pendientes');
  form_start('ds_admin',['mode'=>'research_batch','scope'=>'selected']);
  echo '<button type="button" class="secondary" data-ps-select="all">Marcar página</button> <button type="button" class="secondary" data-ps-select="none">Desmarcar</button>';
 }
 $sql="SELECT c.id,c.url,c.payload,COALESCE(r.state,'unplanned') AS research_state FROM candidates c LEFT JOIN candidate_research r ON r.candidate_id=c.id WHERE c.state='pending'";
 if($filter!=='all')$sql.=" AND COALESCE(r.state,'unplanned')=:state";
 $q=$db->prepare($sql.' ORDER BY c.last_seen DESC,c.id LIMIT 51 OFFSET :offset');
 if($filter!=='all')$q->bindValue(':state',$filter);$q->bindValue(':offset',($page-1)*50,PDO::PARAM_INT);$q->execute();$rows=$q->fetchAll(PDO::FETCH_ASSOC);
 echo '<div class="scroll"><table><thead><tr>'.($edit?'<th>Selección</th>':'').'<th>Candidato</th><th>Web</th><th>Estado</th></tr></thead><tbody>';
 foreach(array_slice($rows,0,50) as $row){
  $p=json_decode($row['payload'],true);$state=$row['research_state'];
  echo '<tr>'.($edit?'<td><input type="checkbox" name="discovery_research_ids[]" value="'.h($row['id']).'"'.($state!=='unplanned'?' disabled':'').'></td>':'').'<td>'.h($p['title']??'').'</td><td><a href="'.h($row['url']).'" target="_blank" rel="noopener noreferrer">'.h($row['url']).'</a></td><td>'.h($states[$state]??$state).'</td></tr>';
 }
 echo '</tbody></table></div>';
 if($edit){echo '<label><input type="checkbox" name="confirm" value="yes" required> Autorizo la investigación de las páginas seleccionadas.</label>';end_form('Investigar selección');}
 $base='?v=public_sources&amp;research_state='.h($filter).'&amp;research_page=';
 if($page>1)echo '<a href="'.$base.($page-1).'">Anterior</a> ';if(count($rows)>50)echo '<a href="'.$base.($page+1).'">Siguiente</a>';
}

function ds_quality_weights():array{
 return ['name'=>10,'nif'=>10,'sector'=>10,'municipality'=>10,'locality'=>5,'address'=>10,'phone'=>15,'emails'=>15,'website'=>10,'sites'=>5];
}
function ds_quality_labels():array{
 return ['name'=>'Razón social','nif'=>'NIF','sector'=>'Actividad','municipality'=>'Municipio','locality'=>'Localidad','address'=>'Dirección','phone'=>'Teléfono','emails'=>'Correo','website'=>'Web','sites'=>'Centro de trabajo'];
}
function ds_quality_present(array $p,string $key):bool{
 $v=$p[$key]??null;
 if($key==='sites'){
  if(!is_array($v))return false;
  foreach($v as $site)if(is_array($site)&&trim((string)($site['name']??''))!==''&&trim((string)($site['detail']??''))!=='')return true;
  return false;
 }
 if(!is_string($v)||trim($v)==='')return false;
 if($key==='municipality')return in_array($v,location_municipalities(),true);
 if($key==='website')return company_web_valid($v);
 if($key==='emails'){foreach(imp_mail($v) as $mail)if(filter_var($mail,FILTER_VALIDATE_EMAIL))return true;return false;}
 if($key==='phone')return (bool)preg_match('/^(?:\+34|0034)?[6789][0-9]{8}$/D',preg_replace('/[ ().-]/','',$v));
 return true;
}
function ds_quality(array $p):array{
 $present=[];$missing=[];$supported=[];$score=0;$evidence=0;
 foreach(ds_quality_weights() as $key=>$weight){
  if(!ds_quality_present($p,$key)){$missing[]=$key;continue;}
  $present[]=$key;$score+=$weight;
  // Only an accepted field value that still matches the current value counts.
  if($key==='sites')continue;
  foreach($p['public_source_field_history']??[] as $h){
   if(!is_array($h)||($h['field']??'')!==$key||!is_string($h['value']??null)||trim($h['value'])!==trim($p[$key])||empty($h['accepted_at'])||!is_string($h['url']??null)||!location_safe_url($h['url']))continue;
   $supported[]=$key;$evidence+=$weight;break;
  }
 }
 return ['score'=>$score,'evidence'=>$evidence,'present'=>$present,'missing'=>$missing,'supported'=>$supported,'priority'=>$score<50?'critical':($score<70?'high':($score<90?'medium':'low'))];
}
function ds_quality_rows(array $d,string $town,string $priority,string $missing):array{
 $rows=[];
 foreach($d['companies']??[] as $id=>$p){
  if(!company_active($d,(string)$id)||($town!==''&&($p['municipality']??'')!==$town))continue;
  $q=ds_quality($p);
  if(($priority!==''&&$q['priority']!==$priority)||($missing!==''&&!in_array($missing,$q['missing'],true)))continue;
  $rows[]=['id'=>$id,'name'=>$p['name']??'','town'=>$p['municipality']??'','quality'=>$q];
 }
 usort($rows,fn($a,$b)=>($a['quality']['score']<=>$b['quality']['score'])?:($a['quality']['evidence']<=>$b['quality']['evidence'])?:strnatcasecmp($a['name'],$b['name']));
 return $rows;
}
function ds_quality_selection(array $d,string $town,string $priority,string $missing,?array $selected=null):array{
 if(($town!==''&&!in_array($town,location_municipalities(),true))||!in_array($priority,['','critical','high','medium','low'],true)||($missing!==''&&!isset(ds_quality_labels()[$missing])))throw new InvalidArgumentException('Filtros no válidos.');
 if($selected!==null){if(!$selected||count($selected)>50)throw new InvalidArgumentException('Seleccione entre 1 y 50 fichas.');foreach($selected as $id)if(!is_string($id))throw new InvalidArgumentException('Selección no válida.');}
 $web=[];$corporate=[];
 foreach(ds_quality_rows($d,$town,$priority,$missing) as $r){
  $id=(string)$r['id'];if($r['quality']['score']===100||($selected!==null&&!in_array($id,$selected,true)))continue;
  $p=$d['companies'][$id];$url=$p['website']??'';
  if(trim((string)$url)===''){if(isset(ds_municipalities()[$p['municipality']??'']))$web[]=$id;}
  else{try{cs_target($url);$corporate[]=$id;}catch(InvalidArgumentException $e){}}
 }
 return ['web'=>$web,'corporate'=>$corporate];
}
function ds_quality_ui(array $d):void{
 $labels=ds_quality_labels();$priorities=[''=>'Todas','critical'=>'Muy alta','high'=>'Alta','medium'=>'Media','low'=>'Baja'];
 $town=$_GET['quality_town']??'';$priority=$_GET['quality_priority']??'';$missing=$_GET['quality_missing']??'';
 if(!is_string($town)||($town!==''&&!in_array($town,location_municipalities(),true)))$town='';
 if(!is_string($priority)||!isset($priorities[$priority]))$priority='';
 if(!is_string($missing)||($missing!==''&&!isset($labels[$missing])))$missing='';
 $rows=ds_quality_rows($d,$town,$priority,$missing);
 $edit=empty($d['courses'][$d['settings']['active']]['closed']);
 $filters=['quality_town'=>$town,'quality_priority'=>$priority,'quality_missing'=>$missing];
 echo '<section class="card"><h2>Calidad del directorio empresarial</h2><p>Completitud ponderada y respaldo mediante aceptación registrada del valor vigente. No acreditan por sí solos la veracidad ni la disponibilidad de plazas.</p>';
 echo '<form method="get"><input type="hidden" name="v" value="public_sources">';
 $towns=location_municipalities();select_field('quality_town','Municipio',[''=>'Todos']+array_combine($towns,$towns),$town);
 select_field('quality_priority','Prioridad',$priorities,$priority);select_field('quality_missing','Campo pendiente',[''=>'Todos']+$labels,$missing);
 echo '<button>Filtrar calidad</button></form>';
 if($edit){foreach(['quality_web'=>'Buscar webs de todas las fichas filtradas','quality_corporate'=>'Investigar webs de todas las fichas filtradas'] as $mode=>$label){form_start('ds_admin',$filters+['mode'=>$mode,'scope'=>'all']);echo '<label><input type="checkbox" name="confirm" value="yes" required> Autorizo esta investigación de fichas incompletas según los filtros, en todas las páginas y con los límites existentes.</label>';end_form($label);}}
 if($edit){
  form_start('ds_admin',$filters+['scope'=>'selected']);
  select_field('mode','Operación para las fichas marcadas',['quality_web'=>'Buscar página web','quality_corporate'=>'Investigar web conocida']);
  echo '<button type="button" class="secondary" data-ps-select="all">Marcar página</button> <button type="button" class="secondary" data-ps-select="none">Desmarcar</button>';
 }
 $page=max(1,min(100000,(int)($_GET['quality_page']??1)));echo '<p>'.h(count($rows)).' fichas activas coincidentes.</p><div class="scroll"><table><thead><tr>'.($edit?'<th>Seleccionar</th>':'').'<th>Empresa</th><th>Municipio</th><th>Completitud</th><th>Respaldo sobre 100</th><th>Prioridad</th><th>Campos pendientes</th></tr></thead><tbody>';
 foreach(array_slice($rows,($page-1)*50,50) as $r){
  $q=$r['quality'];echo '<tr>'.($edit?'<td>'.($q['score']<100?'<input type="checkbox" name="discovery_company_ids[]" value="'.h($r['id']).'" aria-label="Seleccionar '.h($r['name']).'">':'—').'</td>':'').'<td>'.h($r['name']).'</td><td>'.h($r['town']).'</td><td>'.h($q['score']).'%</td><td>'.h($q['evidence']).'%</td><td>'.h($priorities[$q['priority']]).'</td><td>'.h(implode(', ',array_map(fn($k)=>$labels[$k],$q['missing']))).'</td></tr>';
 }
 echo '</tbody></table></div>';
 if($edit){echo '<label><input type="checkbox" name="confirm" value="yes" required> Autorizo la investigación de las fichas marcadas mediante la operación elegida.</label>';end_form('Investigar selección');}
 $base='?v=public_sources&amp;quality_town='.rawurlencode($town).'&amp;quality_priority='.rawurlencode($priority).'&amp;quality_missing='.rawurlencode($missing).'&amp;quality_page=';
 if($page>1)echo '<a href="'.$base.($page-1).'">Anterior</a> ';if(count($rows)>$page*50)echo '<a href="'.$base.($page+1).'">Siguiente</a>';
 echo '</section>';
}

/** Validate the entire batch on a working copy; a conflict leaves the directory unchanged. */
function ds_create_batch(array &$d,PDO $db,array $ids,array $reviews):array{
 if(!$ids||count($ids)>25||count(array_unique($ids,SORT_REGULAR))!==count($ids))throw new InvalidArgumentException('Seleccione entre 1 y 25 candidatos distintos.');
 $working=$d;$created=[];
 foreach($ids as $id){
  if(!is_string($id)||!preg_match('/^[a-f0-9]{64}$/D',$id))throw new InvalidArgumentException('Candidato no válido.');
  $r=ds_candidate_get($db,$id);$research=ds_research_get($db,$id);
  if(!$r||!$research||!in_array($research['state'],['processed','partial'],true)||ds_origin_companies($db,$id))throw new RuntimeException('Candidato no disponible para alta masiva.');
  $raw=$reviews[$id]??null;
  if(!is_array($raw)||($raw['checked']??'')!=='yes')throw new InvalidArgumentException('Revise individualmente cada identidad.');
  $profile=[];foreach(['name','trade_name','nif','municipality','zone','address','website','emails','phone','sector','kind'] as $key){
   $v=$raw[$key]??'';if(!is_string($v)||strlen($v)>500)throw new InvalidArgumentException('Campo no válido.');$profile[$key]=trim($v);
  }
  $created[]=ds_create_from_review($working,$r,$profile);
 }
 $d['companies']=$working['companies'];return $created;
}

function ds_create_batch_ui(array $d,PDO $db):void{
 if(!empty($d['courses'][$d['settings']['active']]['closed']))return;
 ds_research_schema($db);
 $page=max(1,min(100000,(int)($_GET['create_batch_page']??1)));
 $linked=[];foreach($d['companies'] as $p)foreach($p['public_source_evidence']??[] as $e)if(($e['type']??'')==='discovery'&&is_string($e['reference']??null))$linked[$e['reference']]=true;
 $q=$db->query("SELECT c.id FROM candidates c JOIN candidate_research r ON r.candidate_id=c.id WHERE c.state='pending' AND r.state IN ('processed','partial') ORDER BY c.last_seen DESC,c.id");
 $eligible=[];
 while($id=$q->fetchColumn()){if(isset($linked[$id])||ds_origin_companies($db,$id))continue;$eligible[]=$id;}
 echo '<section class="card"><h3>Alta masiva de empresas investigadas</h3><p>'.h(count($eligible)).' candidatos investigados sin vincular. Compruebe los datos, corrija los campos y marque individualmente las identidades verificadas. No se asignarán plazas FEOE.</p>';
 if(!$eligible){echo '</section>';return;}
 form_start('ds_admin',['mode'=>'create_batch']);
 echo '<button type="button" class="secondary" data-ps-select="all">Marcar página</button> <button type="button" class="secondary" data-ps-select="none">Desmarcar</button>';
 foreach(array_slice($eligible,($page-1)*25,25) as $id){
  $r=ds_candidate_get($db,$id);$research=ds_research_get($db,$id);if(!$r||!$research)continue;
  $p=ds_research_prefill($research);$matches=ds_identity_matches($r,$p,$d['companies']);
  echo '<fieldset><legend>'.h($r['title']).'</legend><p>Ámbito de búsqueda: '.h($r['municipality']).' · Investigación: '.h($research['state']).'</p><p><a href="'.h($r['url']).'" target="_blank" rel="noopener noreferrer">'.h($r['url']).'</a></p>';
  foreach($matches as $m)echo '<p>Posible duplicado: '.h($m['name']).'. Revise antes de incorporar.</p>';
  echo '<details><summary>Consultar evidencias</summary><pre>'.h(json_encode($research['result'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE)).'</pre></details>';
  foreach(['name'=>'Razón social','trade_name'=>'Nombre comercial','nif'=>'NIF','zone'=>'Localidad','address'=>'Dirección','website'=>'Web oficial','emails'=>'Correo profesional','phone'=>'Teléfono','sector'=>'Actividad'] as $key=>$label){
   // Do not set required on unselected rows: validation is performed for selected rows on the server.
   input('review['.$id.']['.$key.']',$label,$p[$key]??'');
  }
  $towns=array_keys(ds_municipalities());
  select_field('review['.$id.'][municipality]','Municipio comprobado',[''=>'Seleccione']+array_combine($towns,$towns),'');
  select_field('review['.$id.'][kind]','Tipo',['Empresa'=>'Empresa','Organismo'=>'Organismo','Asociación'=>'Asociación'],'Empresa');
  echo '<label class="check"><input type="checkbox" name="review['.h($id).'][checked]" value="yes"> He verificado identidad, municipio, actividad y contacto.</label>';
  echo '<label class="check"><input type="checkbox" name="discovery_create_ids[]" value="'.h($id).'"> Seleccionar para incorporar</label></fieldset>';
 }
 echo '<label class="check"><input type="checkbox" name="confirm" value="yes" required> Confirmo el alta conjunta de las empresas seleccionadas.</label>';end_form('Incorporar empresas seleccionadas');
 $base='?v=public_sources&amp;create_batch_page=';
 if($page>1)echo '<a href="'.$base.($page-1).'">Anterior</a> ';if(count($eligible)>$page*25)echo '<a href="'.$base.($page+1).'">Siguiente</a>';
 echo '</section>';
}
