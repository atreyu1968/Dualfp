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
