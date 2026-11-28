<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
date_default_timezone_set('Atlantic/Canary');
$base=getenv('FPDUAL_TEST_BASE')?:'/var/www/fpdual';
require $base.'/lib.php';require $base.'/auth.php';require $base.'/campaigns.php';require $base.'/prospecting.php';require $base.'/mail_composer.php';
$cfg=require (getenv('FPDUAL_TEST_CONFIG')?:'/etc/fpdual/config.php');$dir=$cfg['data_dir'];
$lock=fopen($dir.'/lock','c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))exit(0);
$d=load_db($dir);$cfg=runtime_config($cfg,$d);if(($cfg['mail_mode']??'')==='test'&&!($cfg['https_required']??true))$_SERVER['REMOTE_ADDR']='127.0.0.1';$d['system_worker_health']=array_replace($d['system_worker_health']??[],['started'=>date(DATE_ATOM),'state'=>'En ejecución']);save_db($dir,$d);
try{
 ib_tick($d,$dir);$task='Campañas';if(nt_tick($d,$cfg,$dir))$task='Avisos';elseif(pc_first_tick($d,$cfg,$dir))$task='Primer contacto';else camp_tick($d,$cfg,$dir);
 $d['system_worker_health']=array_replace($d['system_worker_health']??[],['completed'=>date(DATE_ATOM),'state'=>'Completada','task'=>$task]);save_db($dir,$d);
}catch(Throwable $e){$fresh=load_db($dir);$fresh['system_worker_health']=array_replace($fresh['system_worker_health']??[],['state'=>'Error de ejecución','failed'=>date(DATE_ATOM)]);save_db($dir,$fresh);throw $e;}
