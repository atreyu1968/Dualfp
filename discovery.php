<?php
declare(strict_types=1);
if(!defined('FPDUAL_ENTRY')){http_response_code(404);exit;}
function ds_municipalities():array{
 return ['Arona'=>['Arona','Los Cristianos','Las Américas','Las Galletas','Costa del Silencio','Valle San Lorenzo'],
 'Adeje'=>['Adeje','Costa Adeje','Fañabé','Callao Salvaje','Playa Paraíso'],
 'Guía de Isora'=>['Guía de Isora','Playa San Juan','Alcalá','Chío'],
 'Santiago del Teide'=>['Santiago del Teide','Puerto de Santiago','Los Gigantes','Tamaimo']];
}
function ds_sectors():array{
 return ['advisory'=>['asesoría fiscal contable laboral','gestoría administrativa','despacho de economistas'],
 'employment'=>['empresa de trabajo temporal','agencia de colocación'],
 'property'=>['administrador de fincas','inmobiliaria','notaría'],
 'hospitality'=>['hotel','apartahotel','cadena hotelera'],
 'commerce'=>['distribuidor mayorista','empresa de suministros'],
 'logistics'=>['transporte de mercancías','operador logístico'],
 'automotive'=>['taller mecánico','concesionario de vehículos']];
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
  $out[$key]=['id'=>$key,'query_id'=>$query['id'],'municipality'=>$query['municipality'],'locality'=>$query['locality'],'sector'=>$query['sector'],'title'=>trim(strip_tags($title)),'url'=>$url,'host'=>$host,'snippet'=>substr(strip_tags($snippet),0,1000),'provider'=>$provider,'state'=>'pending','discovered_at'=>time()];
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
