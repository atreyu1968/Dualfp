<?php
declare(strict_types=1);
define('FPDUAL_ENTRY',true);
require __DIR__.'/../lib.php';
require __DIR__.'/../imports.php';
require __DIR__.'/../public_sources.php';
require __DIR__.'/../corporate_sources.php';
require __DIR__.'/../discovery.php';
// Match the production form helpers, which live in the front controller.
function form_start(string $a,array $p=[],bool $upload=false):void{echo '<form method="post"><input type="hidden" name="action" value="'.h($a).'">';foreach($p as $k=>$v)echo '<input type="hidden" name="'.h($k).'" value="'.h($v).'">';}
function end_form(string $label='Guardar'):void{echo '<button type="submit">'.h($label).'</button></form>';}
function ds_check(bool $ok,string $label):void{
 if(!$ok)throw new RuntimeException('FAIL '.$label);
 echo "OK $label\n";
}
function ds_throws(callable $fn):bool{try{$fn();return false;}catch(InvalidArgumentException|RuntimeException $e){return true;}}
$dir=sys_get_temp_dir().'/dualfp-ds-'.bin2hex(random_bytes(8));mkdir($dir,0700);umask(0077);
try{
 $db=ds_store($dir);
 $plans=ds_plan('Arona','advisory');
 ds_check(count($plans)===54,'expanded municipality and sector plan');
 ds_check(count(ds_sectors())===13&&count(ds_sector_options())===13,'sector catalogue and UI share keys');
 ds_check(array_sum(array_map('count',ds_sectors()))===58,'expanded query vocabulary');
 ds_check(in_array('asesoría fiscal Los Cristianos Tenerife',array_column($plans,'query'),true)&&in_array('asesoría laboral Los Cristianos Tenerife',array_column($plans,'query'),true),'independent advisory search terms');
 ds_check(in_array(hash('sha256','Arona|advisory|asesoría fiscal contable laboral Los Cristianos Tenerife'),array_column($plans,'id'),true),'legacy query identifiers preserved');
 ds_check(ds_throws(fn()=>ds_plan('Madrid','advisory')),'out of area blocked');
 ds_check(ds_enqueue($db,$plans)===54&&ds_enqueue($db,$plans)===0,'idempotent persistent queue');
 $calls=0;$search=function($q)use(&$calls){$calls++;return [['url'=>'https://example.com/','title'=>'Example'],['url'=>'http://example.org/','title'=>'Unsafe']];};
 ds_check(ds_worker_run($dir,$db,$search,fn()=>false,10)===0&&$calls===0,'disabled provider never called');
 ds_check(ds_worker_run($dir,$db,$search,fn()=>true,0)===0&&$calls===0,'zero budget no provider call');
 ds_check(ds_worker_run($dir,$db,$search,fn()=>true,2)===2&&$calls===2,'global daily limit');
 $db=null;$db=ds_store($dir);
 ds_check(ds_worker_run($dir,$db,$search,fn()=>true,2)===0,'daily limit survives reopening');
 ds_check((int)$db->query('SELECT COUNT(*) FROM candidates')->fetchColumn()===1,'same URL and municipality deduplicated');
 ds_check((int)$db->query('SELECT COUNT(*) FROM sightings')->fetchColumn()===2,'retain query provenance');
 ds_check(ds_worker_run($dir,$db,function(){throw new RuntimeException('simulated outage');},fn()=>true,10)===1,'stop batch on provider failure');
 ds_check((int)$db->query("SELECT COUNT(*) FROM search_queue WHERE state='failed'")->fetchColumn()===1,'failed query recorded');
 $d=['settings'=>['active'=>'2026-2027'],'companies'=>['c1'=>['name'=>'Asesoría Ejemplo SL','trade_name'=>'Asesoría Ejemplo','municipality'=>'Arona','zone'=>'Los Cristianos','website'=>''],'c2'=>['name'=>'Otra empresa','municipality'=>'Arona','website'=>'https://other.example/']]];
 $queries=ds_missing_web_queries($d);
 ds_check(count($queries)===4&&$queries[0]['company_id']==='c1','missing web company references');
 $rows=ds_candidates($queries[0],[['url'=>'https://example.com/','title'=>'Example']],'brave');
 ds_save_candidates($db,$rows,time());
 $id=$db->query('SELECT id FROM candidates')->fetchColumn();
 ds_check(ds_origin_companies($db,$id)===['c1'],'deduplicated candidate retains company origin');
 ds_check(ds_research_batch($db)['queued']===1&&ds_research_batch($db)['queued']===0,'research batch idempotent');
 $html='<a href="mailto:info@example.com">Contacto</a><a href="tel:+34922123456">Tel</a><script type="application/ld+json">{"@type":"AccountingService","legalName":"Asesoría Ejemplo SL","name":"Asesoría Ejemplo","address":{"streetAddress":"Calle Ejemplo 1","addressLocality":"Los Cristianos"}}</script>';
 ds_check(ds_research_run($db,$dir,fn($url)=>['result'=>cs_collect($url,fn($p)=>$html,fn($p)=>true)])===1,'research queue processes fixture');
 $r=ds_research_get($db,$id);
 ds_check($r['state']==='processed','research persisted');
 $p=ds_research_prefill($r);
 ds_check(($p['emails']??'')==='info@example.com'&&($p['phone']??'')==='+34922123456','contact prefill');
 ds_check(ds_throws(fn()=>ds_accept_web_batch($d,$db,[$id.'|c1',$id.'|c1'])),'duplicate selection rejected');
 ds_check($d['companies']['c1']['website']==='','failed batch leaves original unchanged');
 ds_check(ds_accept_web_batch($d,$db,[$id.'|c1'])===1,'verified website acceptance');
 ds_check($d['companies']['c1']['website']==='https://example.com/'&&!empty($d['companies']['c1']['public_source_evidence']),'website and evidence saved');
 ds_check(ds_throws(fn()=>ds_accept_web_batch($d,$db,[$id.'|c1'])),'existing website protected');
 ds_check(ds_missing_web_queries($d)===[],'completed companies excluded');
 $next=ds_config_read($dir);ds_check(!$next['enabled']&&$next['daily_limit']===0,'disabled default');
 ds_config_save($dir,$next);ds_check(ds_config_read($dir)===$next,'private configuration roundtrip');
 ds_check((fileperms($dir.'/discovery-config.json')&0777)===0600,'configuration permission');
 $_SESSION['role']='admin';
 $d['courses']['2026-2027']=['closed'=>false];
 $d['companies']['c3']=['name'=>'Empresa sin web','municipality'=>'Arona','website'=>''];
 // The default research filter is unplanned; seed an actual unplanned candidate.
 $fresh=ds_candidates($plans[0],[['url'=>'https://fresh.example.org/','title'=>'Fresh candidate']],'brave');
 ds_save_candidates($db,$fresh,time());
 $_GET=['research_state'=>'unplanned','missing_web_state'=>'all'];
 $next['token']='test_secret_not_for_html';ds_config_save($dir,$next);
 ob_start();ds_admin_ui($d,$dir);$markup=ob_get_clean();
 ds_check(!str_contains($markup,'Repositorio no disponible'),'admin panel renders without swallowed exception');
 ds_check(str_contains($markup,'name="api_token"')&&!str_contains($markup,$next['token']),'credential never rendered');
 ds_check(str_contains($markup,'discovery_company_ids[]')&&str_contains($markup,'discovery_research_ids[]'),'bulk selection fields rendered');
 ds_check(str_contains($markup,'data-ps-select="all"')&&str_contains($markup,'data-ps-select="none"'),'bulk buttons rendered');
 $d['courses']['2026-2027']['closed']=true;
 ob_start();ds_admin_ui($d,$dir);$markup=ob_get_clean();
 ds_check(!str_contains($markup,'name="api_token"')&&!str_contains($markup,'discovery_company_ids[]'),'closed course read only');
 ds_check(array_sum(ds_quality_weights())===100,'quality weights total 100');
 $profile=['name'=>'Empresa ejemplo','nif'=>'B12345678','sector'=>'Asesoría','municipality'=>'Arona','locality'=>'Los Cristianos','address'=>'Calle Ejemplo 1','phone'=>'+34 922 123 456','emails'=>'info@example.com','website'=>'https://example.com/','sites'=>[['name'=>'Oficina','detail'=>'Calle Ejemplo 1']]];
 ds_check(ds_quality($profile)['score']===100,'complete profile scores 100');
 ds_check(ds_quality($profile)['evidence']===0,'presence does not imply evidence');
 $profile['public_source_field_history']=[['field'=>'website','value'=>'https://example.com/','url'=>'https://example.com/contact','accepted_at'=>'2026-11-29T10:00:00Z'],['field'=>'website','value'=>'https://example.com/','url'=>'https://example.com/','accepted_at'=>'2026-11-29T11:00:00Z']];
 ds_check(ds_quality($profile)['evidence']===10,'duplicate evidence counted once');
 $profile['website']='https://different.example.com/';
 ds_check(ds_quality($profile)['evidence']===0,'changed value invalidates previous evidence');
 $profile['emails']='invalid';$profile['phone']='000';$profile['locality']='';$profile['zone']='Los Cristianos';
 ds_check(ds_quality($profile)['score']===65&&ds_quality($profile)['priority']==='high','invalid contacts and missing actual locality');
 ds_check(ds_quality([])['score']===0&&ds_quality([])['priority']==='critical','empty profile critical');
 $qualityData=['settings'=>['active'=>'2026-2027'],'courses'=>['2026-2027'=>['closed'=>false]],'companies'=>[]];
 for($i=0;$i<65;$i++)$qualityData['companies']['q'.$i]=['name'=>'Empresa '.$i,'municipality'=>'Arona','website'=>''];
 $qualityData['companies']['known']=['name'=>'Web conocida','municipality'=>'Arona','website'=>'https://example.com/'];
 $qualityData['companies']['deleted']=['name'=>'Eliminada','municipality'=>'Arona','directory_state'=>'deleted'];
 $qualityData['companies']['other']=['name'=>'Otro municipio','municipality'=>'Adeje','website'=>''];
 $qualityData['companies']['unsafe']=['name'=>'Web incompatible','municipality'=>'Arona','website'=>'http://example.com/'];
 $selection=ds_quality_selection($qualityData,'Arona','','');
 ds_check(count($selection['web'])===65&&$selection['corporate']===['known'],'filtered bulk selection spans all pages and excludes incompatible or deleted companies');
 ds_check(ds_quality_selection($qualityData,'Arona','','website')['corporate']===[],'missing field filter enforced');
 ds_check(ds_quality_selection($qualityData,'Arona','','',['q0','known','other','deleted'])===['web'=>['q0'],'corporate'=>['known']],'manual selection intersects current eligible filters');
 ds_check(ds_throws(fn()=>ds_quality_selection($qualityData,'Arona','','',array_keys($qualityData['companies']))),'manual selection limited to 50');
 ds_check(ds_throws(fn()=>ds_quality_selection($qualityData,'Invalid municipality','','')),'invalid filter rejected');
 $_GET=['quality_town'=>'Arona'];ob_start();ds_quality_ui($qualityData);$markup=ob_get_clean();
 ds_check(substr_count($markup,'name="discovery_company_ids[]"')===50&&str_contains($markup,'quality_corporate')&&str_contains($markup,'quality_web'),'quality panel renders page selection and both operations');
 $qualityData['courses']['2026-2027']['closed']=true;
 ob_start();ds_quality_ui($qualityData);$markup=ob_get_clean();
 ds_check(!str_contains($markup,'name="discovery_company_ids[]"')&&!str_contains($markup,'Investigar selección'),'closed course quality panel read only');
 $batch=['settings'=>['active'=>'2026-2027'],'courses'=>['2026-2027'=>['closed'=>false]],'companies'=>[]];
 $batchIds=[];$reviews=[];
 foreach(['alpha','beta'] as $i=>$label){
  $url='https://'.$label.'.example.net/';
  ds_save_candidates($db,ds_candidates($plans[0],[['url'=>$url,'title'=>'Gestión '.$label]],'brave'),time());
  $q=$db->prepare('SELECT id FROM candidates WHERE url=?');$q->execute([$url]);$bid=$q->fetchColumn();
  $batchIds[]=$bid;ds_research_enqueue($db,ds_candidate_get($db,$bid),$url);
  $reviews[$bid]=['checked'=>'yes','name'=>'Gestión '.$label.' SL','trade_name'=>'Gestión '.$label,'nif'=>'','municipality'=>'Arona','zone'=>'Los Cristianos','address'=>'Calle '.$label.' 1','website'=>$url,'emails'=>'info@'.$label.'.example.net','phone'=>'+3492212345'.$i,'sector'=>'Asesoría','kind'=>'Empresa'];
 }
 ds_check(ds_research_run($db,$dir,fn($url)=>['result'=>cs_collect($url,fn($p)=>$html,fn($p)=>true)])>=2,'batch candidates researched');
 $_GET=[];ob_start();ds_create_batch_ui($batch,$db);$markup=ob_get_clean();
 ds_check(substr_count($markup,'name="discovery_create_ids[]"')===2&&str_contains($markup,'Incorporar empresas seleccionadas'),'batch review form renders candidates');
 $bad=$reviews;$bad[$batchIds[1]]['checked']='';
 ds_check(ds_throws(function()use(&$batch,$db,$batchIds,$bad){ds_create_batch($batch,$db,$batchIds,$bad);})&&$batch['companies']===[],'unverified row rolls back whole batch');
 $bad=$reviews;$bad[$batchIds[1]]['name']=$bad[$batchIds[0]]['name'];$bad[$batchIds[1]]['trade_name']=$bad[$batchIds[0]]['trade_name'];
 ds_check(ds_throws(function()use(&$batch,$db,$batchIds,$bad){ds_create_batch($batch,$db,$batchIds,$bad);})&&$batch['companies']===[],'duplicate inside batch rolls back');
 ds_check(ds_throws(function()use(&$batch,$db,$id,$reviews){ds_create_batch($batch,$db,[$id],$reviews);})&&$batch['companies']===[],'existing-company research cannot create new company');
 $created=ds_create_batch($batch,$db,$batchIds,$reviews);
 ds_check(count($created)===2&&count($batch['companies'])===2,'two reviewed companies created');
 ds_check(!empty($batch['companies'][$created[0]]['public_source_evidence'])&&empty($batch['links']),'evidence preserved without placements');
 ds_check(ds_throws(function()use(&$batch,$db,$batchIds,$reviews){ds_create_batch($batch,$db,$batchIds,$reviews);})&&count($batch['companies'])===2,'repeat batch rejected');
 ob_start();ds_create_batch_ui($batch,$db);$markup=ob_get_clean();
 ds_check(!str_contains($markup,'name="discovery_create_ids[]"'),'linked candidates excluded from bulk review');
 $batch['courses']['2026-2027']['closed']=true;ob_start();ds_create_batch_ui($batch,$db);$markup=ob_get_clean();
 ds_check($markup==='','closed course hides bulk creation');
 echo "Discovery suite passed\n";
}finally{
 $db=null;foreach(glob($dir.'/*')?:[] as $file)if(is_file($file))unlink($file);rmdir($dir);
}
