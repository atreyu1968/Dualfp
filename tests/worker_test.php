<?php
declare(strict_types=1);
require dirname(__DIR__).'/lib.php';
require dirname(__DIR__).'/auth.php';
require dirname(__DIR__).'/campaigns.php';
date_default_timezone_set('Atlantic/Canary');
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "OK $msg\n";}
check(local_redirect('?v=teacher')==='index.php?v=teacher'&&local_redirect('index.php?v=teacher')==='index.php?v=teacher','Redireccion local normalizada');
check(local_redirect('https://example.invalid')==='index.php'&&local_redirect("?v=x\r\nX-Test: y")==='index.php','Redireccion externa o con salto de linea rechazada');
$base=dirname(__DIR__);$dir=sys_get_temp_dir().'/dualfp-worker-'.uid();mkdir($dir,0700);
try{
 $cfg=['data_dir'=>$dir,'mail_mode'=>'test','https_required'=>false,'public_url'=>'https://example.invalid','admin_email'=>'admin@example.invalid'];
 file_put_contents($dir.'/config.php','<?php return '.var_export($cfg,true).';');
 $d=seed(json_decode(file_get_contents(__DIR__.'/fixture.json'),true,512,JSON_THROW_ON_ERROR));camp_init($d);$c=$d['settings']['active'];$e='T1';$e2='T2';
 $d['settings']['public']=true;$d['settings']['privacy']='Aviso ficticio';$d['settings']['registration']=true;
 $d['companies'][$e]['emails']='first@example.invalid';$d['companies'][$e2]['emails']='blocked@example.invalid';
 $d['campaign_optouts']['blocked@example.invalid']=date(DATE_ATOM);
 foreach([$e2=>'blocked@example.invalid',$e=>'first@example.invalid'] as $id=>$m)$d['first_contact'][$id]=['course'=>$c,'email'=>$m,'state'=>'queued','school_end'=>camp_school_end(),'at'=>date(DATE_ATOM),'scope'=>'weekly_invitation'];
 save_db($dir,$d);
 $run=function()use($base,$dir){$cmd='FPDUAL_TEST_BASE='.escapeshellarg($base).' FPDUAL_TEST_CONFIG='.escapeshellarg($dir.'/config.php').' '.escapeshellarg(PHP_BINARY).' '.escapeshellarg($base.'/ubuntu/worker.php').' 2>&1';exec($cmd,$out,$status);check($status===0&&!preg_grep('/PHP (Warning|Fatal error|Notice|Deprecated)/',$out),'Trabajador CLI sin errores: '.implode(' ',$out));return load_db($dir);};
 $d=$run();
 check($d['first_contact'][$e2]['state']==='cancelled','Baja cancela primer contacto en cola');
 check($d['first_contact'][$e]['state']==='accepted'&&$d['system_worker_health']['state']==='Completada'&&$d['system_worker_health']['task']==='Primer contacto','Trabajador procesa cola y registra salud');
 $mail=$dir.'/mail-test.jsonl';check(count(file($mail))===1,'Un solo mensaje simulado');
 $msg=json_decode(file($mail)[0],true,512,JSON_THROW_ON_ERROR);check($msg['to']==='first@example.invalid'&&str_contains($msg['body'],'v=register&invite='),'Invitacion de captacion dirige a registro');
 $d=$run();check(count(file($mail))===1,'No duplica envio al ejecutar de nuevo');
 $d['first_contact'][$e]['next_at']=time()-1;$d['first_last_attempt']=time()-120;$d['annual_responses'][$c][$e]=['state'=>'Pendiente'];save_db($dir,$d);
 $d=$run();check(!empty($d['first_contact'][$e]['stopped'])&&count(file($mail))===1,'Respuesta registrada detiene recordatorio');
 $d['first_contact'][$e]['state']='queued';unset($d['first_contact'][$e]['stopped'],$d['annual_responses'][$c][$e]);$d['first_settings']['paused']=true;$d['first_last_attempt']=time()-120;save_db($dir,$d);
 $d=$run();check($d['first_contact'][$e]['state']==='queued'&&count(file($mail))===1,'Cola pausada no envia');
 $lock=fopen($dir.'/lock','c');flock($lock,LOCK_EX);try{$before=$d['system_worker_health'];$d=$run();check($d['system_worker_health']===$before&&count(file($mail))===1,'Bloqueo evita trabajo concurrente');}finally{flock($lock,LOCK_UN);fclose($lock);}
}finally{foreach(glob($dir.'/*')?:[] as $f)unlink($f);rmdir($dir);}
