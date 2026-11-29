<?php
declare(strict_types=1);
define('FPDUAL_ENTRY',true);
require __DIR__.'/../lib.php';
require __DIR__.'/../corporate_sources.php';
function cs_assert(bool $ok,string $label):void{
 if(!$ok){fwrite(STDERR,"FAIL ".$label."\n");exit(1);}
 echo "OK ".$label."\n";
}
foreach(['127.0.0.1','10.1.2.3','172.16.0.1','192.168.1.1','169.254.169.254','100.64.1.2','192.0.2.1','198.18.1.2','224.1.1.1','0.0.0.0','::1'] as $ip)cs_assert(!cs_public_ip($ip),'blocked '.$ip);
cs_assert(cs_public_ip('8.8.8.8'),'public IPv4');
$base='https://example.com/';
foreach(['http://example.com/','https://127.0.0.1/','https://example.com:8443/','https://user@example.com/'] as $url){
 $blocked=false;try{cs_target($url);}catch(InvalidArgumentException $e){$blocked=true;}
 cs_assert($blocked,'invalid target '.$url);
}
$html='<a href="/contacto">Contacto</a><a href="/aviso-legal">Aviso legal</a><a href="https://other.example/contacto">Externo</a><a href="mailto:info@example.com">Correo</a><a href="tel:+34 922 123 456">Teléfono</a><a href="mailto:INFO@example.com">Correo duplicado</a>';
$c=cs_extract($html);
cs_assert(count($c['emails'])===1,'deduplicate mail');
cs_assert($c['phone']===['+34922123456'],'normalize Spanish telephone');
cs_assert(cs_discover($base,$html)===['https://example.com/contacto','https://example.com/aviso-legal'],'discover same-host contact and legal pages');
cs_assert(cs_same_host_url($base,'//evil.example/contacto')===null,'external URL rejected');
cs_assert(cs_same_host_url('https://example.com/a/b','../contacto')==='https://example.com/contacto','relative path resolution');
cs_assert(cs_same_host_url($base,'/contacto?tracking=1')===null,'query rejected');
$calls=[];$result=cs_collect($base,function($url)use(&$calls,$html){$calls[]=$url;return $html;},fn($url)=>!str_contains($url,'aviso-legal'));
cs_assert(count($calls)===2,'policy blocks disallowed page before fetching');
cs_assert(count($result['pages'])===2&&isset($result['errors']['https://example.com/aviso-legal']),'page provenance and denial');
$calls=[];$result=cs_collect($base,function($url)use(&$calls,$html){$calls[]=$url;return $html;},fn($url)=>true);
cs_assert(count($calls)===3&&count($result['pages'])===3,'three-page bound');

$org=['@type'=>'AccountingService','name'=>'Asesoría Ejemplo','legalName'=>'Asesoría Ejemplo SL','taxID'=>'B00000000','email'=>'info@example.com','telephone'=>'+34 922 123 456','address'=>['@type'=>'PostalAddress','streetAddress'=>'Calle Ejemplo 1','postalCode'=>'38650','addressLocality'=>'Los Cristianos'],'description'=>'Servicios contables y fiscales'];
$fixture='<script type="application/ld+json">'.json_encode(['@graph'=>[$org,['@type'=>'Person','name'=>'Persona ficticia','email'=>'personal@example.com'],$org]]).'</script>';
$structured=cs_structured($fixture);
cs_assert(count($structured)===1,'deduplicate organizations and ignore Person');
cs_assert($structured[0]['legalName']==='Asesoría Ejemplo SL','extract legal name');
cs_assert($structured[0]['taxID']==='B00000000','retain published tax identifier as evidence');
cs_assert($structured[0]['addresses'][0]['postalCode']==='38650','preserve structured address');
cs_assert($structured[0]['telephone']==='+34922123456','normalize structured telephone');
cs_assert($structured[0]['email']==='info@example.com','validate structured email');
cs_assert(cs_structured('<script type="application/ld+json">{bad}</script>')===[],'malformed JSON ignored');
$org['email']='not an email';$org['description']='<script>bad</script>';
$bad=cs_structured('<script type="application/ld+json">'.json_encode($org).'</script>');
cs_assert(!isset($bad[0]['email'],$bad[0]['description'])&&!isset($bad[0]['email'])&&!isset($bad[0]['description']),'reject malformed fields');
$multiple=cs_collect($base,fn($url)=>$fixture,fn($url)=>true);
cs_assert(isset($multiple['pages'][$base]['organizations'][0]['legalName']),'preserve structured evidence per page');

$dir=sys_get_temp_dir().'/dualfp-cs-'.bin2hex(random_bytes(8));mkdir($dir,0700);
try{
 $calls=0;$fetch=function($url)use(&$calls){$calls++;return '<a href="mailto:info@example.com">Contacto</a>';};
 $allow=fn($url)=>true;
 $first=cs_collect_cached($dir,$base,$fetch,$allow);
 cs_assert(!$first['cached']&&$calls===1,'first investigation fetches website');
 $second=cs_collect_cached($dir,$base,$fetch,$allow);
 cs_assert($second['cached']&&$calls===1,'cache avoids repeated request');
 cs_assert($second['result']===$first['result'],'cache preserves evidence');
 $forced=cs_collect_cached($dir,$base,$fetch,$allow,true);
 cs_assert(!$forced['cached']&&$calls===2,'forced investigation bypasses cache');
 $denied=cs_collect_cached($dir,$base,$fetch,fn($url)=>false);
 cs_assert(!$denied['cached']&&!$denied['result']['pages']&&$calls===2,'revoked policy blocks cached evidence');
 cs_assert(cs_cache_read($dir,$base,60,$forced['at']+60)===null,'expired cache not returned');
 $key=cs_cache_key($base);
 cs_assert((fileperms($dir.'/corporate-cache/'.$key.'.json')&0777)===0600,'cache file private');
 file_put_contents($dir.'/corporate-cache/'.$key.'.json','invalid JSON');
 cs_assert(cs_cache_read($dir,$base)===null,'corrupted cache ignored');
 $other='https://example.org/';
 $partial=cs_collect_cached($dir,$other,fn($url)=>throw new RuntimeException('fixture failure'),$allow);
 cs_assert(!$partial['result']['pages']&&cs_cache_read($dir,$other)===null,'failed investigations not cached');
}finally{
 foreach(glob($dir.'/corporate-cache/*')?:[] as $file)unlink($file);
 if(is_dir($dir.'/corporate-cache'))rmdir($dir.'/corporate-cache');rmdir($dir);
}

$robots="User-agent: *\nDisallow: /privado/\nAllow: /privado/contacto$\n";
cs_assert(cs_robots_allowed($robots,$base),'robots permits public page');
cs_assert(!cs_robots_allowed($robots,$base.'privado/datos'),'robots blocks disallowed path');
cs_assert(cs_robots_allowed($robots,$base.'privado/contacto'),'robots specific allow');
cs_assert(!cs_robots_allowed($robots,$base.'privado/contacto/otra'),'robots end anchor');
cs_assert(!cs_robots_allowed("User-agent: *\nDisallow: /*.pdf$",$base.'archivo.pdf'),'robots wildcard');
cs_assert(cs_robots_allowed("User-agent: *\nDisallow: /\nUser-agent: DualFP\nAllow: /",$base),'specific agent overrides wildcard');
cs_assert(!cs_robots_allowed("User-agent: *\nCrawl-delay: 5",$base),'conservative crawl delay handling');
cs_assert(!cs_robots_allowed($robots,$base.'privado%2fdatos'),'encoded ambiguous path blocked');
$policy=cs_policy($base,fn($url)=>$robots);
cs_assert($policy($base)&&!$policy('https://other.example/'),'policy limited to original host');
$unavailable=cs_policy($base,fn($url)=>throw new RuntimeException('fixture'));
cs_assert(!$unavailable($base),'unavailable robots fails closed');

$companies=[];
for($i=0;$i<45;$i++)$companies['co'.$i]=['website'=>'https://example.com/'];
$companies['archived']=['website'=>$base,'directory_state'=>'archive'];
$companies['missing']=['website'=>''];
$companies['invalid']=['website'=>'http://example.com/'];
$job=cs_queue_new($companies,array_keys($companies));
cs_assert(count($job['items'])===45,'queue excludes inactive and incompatible companies');
$investigate=fn($id,$url,$force)=>['result'=>['pages'=>[$url=>['emails'=>[]]],'errors'=>[]]];
cs_assert(cs_queue_step($job,$investigate,100)===20,'queue hard limit of twenty');
cs_assert(cs_queue_counts($job)['pending']===25,'queue preserves pending companies');
cs_assert(cs_queue_step($job,$investigate)===20,'second block processes twenty');
cs_assert(cs_queue_step($job,$investigate)===5&&$job['state']==='completed','final block completes queue');
cs_assert(cs_queue_step($job,$investigate)===0,'completed queue does not repeat');
$job=cs_queue_new($companies,['co0','co1','co2'],true);
cs_queue_step($job,function($id,$url,$force){
 if(!$force)throw new LogicException('Force lost');
 if($id==='co0')throw new RuntimeException('fixture failure');
 return ['result'=>['pages'=>[$url=>[]],'errors'=>$id==='co1'?['other'=>'denied']:[]]];
});
cs_assert(cs_queue_counts($job)===['pending'=>0,'processed'=>1,'partial'=>1,'failed'=>1],'independent item outcomes and forced flag');

$dir=sys_get_temp_dir().'/dualfp-job-'.bin2hex(random_bytes(8));mkdir($dir,0700);
try{
 $job=cs_queue_new($companies,['co0','co1','co2']);
 cs_job_save($dir,$job);touch($dir.'/corporate-enabled');
 cs_assert(cs_job_load($dir)===$job,'queue persists without modification');
 $run=function($id,$url,$force){
  if($id==='co0')throw new RuntimeException('fixture');
  return ['result'=>['pages'=>[$url=>[]],'errors'=>$id==='co1'?['other'=>'denied']:[]]];
 };
 cs_assert(cs_job_run($dir,$run,1)===1,'persistent worker saves first item');
 cs_assert(cs_queue_counts(cs_job_load($dir))['pending']===2,'remaining queue preserved');
 unlink($dir.'/corporate-enabled');
 cs_assert(cs_job_run($dir,$run)===0,'paused worker leaves pending items');
 touch($dir.'/corporate-enabled');
 cs_assert(cs_job_run($dir,$run)===2,'persistent worker resumes remaining items');
 $old=cs_job_load($dir);cs_assert($old['state']==='completed','persistent job completed');
 cs_job_archive($dir,$old);
 $archive=$dir.'/corporate-history/'.$old['id'].'.json';
 cs_assert(json_decode(file_get_contents($archive),true)===$old,'archive retains original evidence');
 cs_assert((fileperms($archive)&0777)===0600,'archive file private');
 $next=cs_job_retry($companies,$old);
 cs_assert(count($next['items'])===2&&$next['id']!==$old['id']&&$next['previous_job']===$old['id']&&$next['force'],'retry only failed and partial with new identity');
 cs_job_save($dir,$next);
 cs_assert(json_decode(file_get_contents($archive),true)===$old,'new queue does not overwrite archive');
}finally{
 foreach(glob($dir.'/corporate-history/*')?:[] as $file)unlink($file);
 if(is_dir($dir.'/corporate-history'))rmdir($dir.'/corporate-history');
 foreach(glob($dir.'/*')?:[] as $file)unlink($file);rmdir($dir);
}

cs_assert(cs_tax_id('ES B-12345674')==='B12345674','corporate NIF normalization and checksum');
cs_assert(cs_tax_id('B12345678')===''&&cs_tax_id('12345678Z')==='','invalid and personal identifiers excluded');
// Deterministic reference data only for tests; production still loads its installed catalogue.
$postalFixture=tempnam(sys_get_temp_dir(),'dualfp-postal-');
try{
 file_put_contents($postalFixture,"codigo_postal,municipio_id,municipio_nombre,entidad_singular_nombre,nucleo_nombre\n38650,38006,Arona,Los Cristianos,Los Cristianos\n");
 $catalogue=location_catalogue_read($postalFixture);
}finally{unlink($postalFixture);}
$town='Arona';$local=location_catalogue_key('Los Cristianos',array_keys($catalogue[$town]??[]));$cp=$catalogue[$town][$local][0]??null;
cs_assert(is_string($cp)&&preg_match('/^38[0-9]{3}$/D',$cp)===1,'postal catalogue fixture available');
$org=['@type'=>'AccountingService','name'=>'Asesoría Ejemplo','legalName'=>'Gestión Ejemplo SL','taxID'=>'B12345674','email'=>'office@example.com','telephone'=>'+34 922 123 456','address'=>['streetAddress'=>'Calle Ejemplo 15','addressLocality'=>$local,'postalCode'=>$cp,'addressCountry'=>'ES'],'additionalProperty'=>[['@type'=>'PropertyValue','name'=>'Domicilio social','value'=>'Calle Fiscal 10, Madrid']]];
$html='<script type="application/ld+json">'.json_encode($org,JSON_UNESCAPED_UNICODE).'</script>';
$company=['website'=>$base,'name'=>'Gestión Ejemplo SL','municipality'=>$town];
$item=['url'=>$base,'result'=>['result'=>cs_collect($base,fn($url)=>$html,fn($url)=>true)]];
$p=cs_enrichment_proposals($company,$item,$catalogue);
cs_assert(($p['nif']['value']??'')==='B12345674'&&($p['trade_name']['value']??'')==='Asesoría Ejemplo','matched identity tax and trade name');
cs_assert(($p['sector']['value']??'')==='Asesoría contable y fiscal','specific structured sector');
cs_assert(($p['registered_address']['value']??'')==='Calle Fiscal 10, Madrid'&&($p['address']['value']??'')==='Calle Ejemplo 15','registered office kept separate');
cs_assert(($p['locality']['value']??'')===$local&&($p['postal_code']['value']??'')===$cp&&!isset($p['municipality']),'consistent postal completion without overwrite');
$other=$company;$other['name']='Otra entidad SL';$p2=cs_enrichment_proposals($other,$item,$catalogue);
cs_assert(!isset($p2['nif'],$p2['trade_name'],$p2['sector'],$p2['address'],$p2['registered_address']),'unmatched identity not enriched');
$other=$company;$other['address']='Dirección anterior';$p2=cs_enrichment_proposals($other,$item,$catalogue);
cs_assert(!isset($p2['address'],$p2['locality'],$p2['postal_code']),'conflicting address blocks location proposals');
$other=$company;$other['website']='https://example.net/';
cs_assert(cs_enrichment_proposals($other,$item,$catalogue)===[]&&cs_site_proposals($other,$item,$catalogue)===[],'changed website invalidates proposals');
$sites=cs_site_proposals($company,$item,$catalogue);$site=reset($sites);
cs_assert(count($sites)===1&&$site['address']==='Calle Ejemplo 15','matched local business site');
cs_assert($site['email']==='office@example.com'&&$site['phone']==='+34922123456','branch-specific contacts');
cs_assert(str_contains($site['map'],'maps/search/?api=1')&&str_contains($site['route'],'maps/dir/?api=1'),'address-based map and directions');
$other=$company;$other['sites']=$sites;
cs_assert(cs_site_proposals($other,$item,$catalogue)===[],'existing site excluded');
$org['address']=[$org['address'],array_replace($org['address'],['streetAddress'=>'Calle Ejemplo 16'])];
$html='<script type="application/ld+json">'.json_encode($org,JSON_UNESCAPED_UNICODE).'</script>';
$item['result']['result']=cs_collect($base,fn($url)=>$html,fn($url)=>true);
$p=cs_enrichment_proposals($company,$item,$catalogue);$sites=cs_site_proposals($company,$item,$catalogue);
cs_assert(!isset($p['address'],$p['locality'],$p['postal_code'])&&count($sites)===2,'multiple addresses not conflated with general contact');
cs_assert(!array_filter($sites,fn($v)=>$v['email']!==''||$v['phone']!==''),'shared contact not assigned to multiple branches');
cs_assert(!isset(cs_enrichment_proposals($company,$item,[])['address'])&&cs_site_proposals($company,$item,[])===[],'empty catalogue never guesses locations');
echo "Corporate enrichment suite passed\n";
