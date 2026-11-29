<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
define('FPDUAL_ENTRY',true);
umask(0077);
$dir=$argv[1]??'/var/lib/fpdual';
$source=__DIR__.'/corporate_sources.php';
if(!is_file($source))$source=dirname(__DIR__).'/corporate_sources.php';
require $source;
if(!is_dir($dir)||!is_file($dir.'/corporate-enabled'))exit(0);
try{
 cs_job_run($dir,function($id,$url,$force)use($dir){
  if(!is_file($dir.'/corporate-enabled'))throw new RuntimeException('Investigación desautorizada.');
  $raw=file_get_contents($dir.'/data.json');$d=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
  $p=$d['companies'][$id]??null;
  if(!$p||!empty($p['directory_state'])||($p['website']??'')!==$url)throw new RuntimeException('Ficha modificada o inactiva.');
  $policy=cs_policy($url,fn($page)=>cs_fetch($page,true));
  return cs_collect_cached($dir,$url,fn($page)=>cs_fetch($page),fn($page)=>is_file($dir.'/corporate-enabled')&&$policy($page),$force);
 },20);
}catch(Throwable $e){fwrite(STDERR,"Corporate worker: ".get_class($e)."\n");exit(1);}
