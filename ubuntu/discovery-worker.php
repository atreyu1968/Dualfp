<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
define('FPDUAL_ENTRY',true);
umask(0077);
$dir=$argv[1]??'/var/lib/fpdual';
$base=__DIR__;
if(!is_file($base.'/discovery.php'))$base=dirname($base);
require $base.'/corporate_sources.php';
require $base.'/discovery.php';
function ds_private_config(string $dir):?array{
 $file=$dir.'/discovery-config.json';
 if(is_link($file)||!is_file($file)||filesize($file)>8192||(fileperms($file)&0077)!==0)return null;
 $raw=file_get_contents($file);if($raw===false)return null;
 $c=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
 if(!is_array($c)||($c['enabled']??false)!==true||($c['reuse_confirmed']??false)!==true||($c['provider']??'')!=='brave'||!is_int($c['daily_limit']??null)||$c['daily_limit']<1||$c['daily_limit']>100||!is_string($c['token']??null)||!preg_match('/^[A-Za-z0-9._-]{10,512}$/D',$c['token']))return null;
 return $c;
}
try{
 $db=ds_store($dir);
 // Candidate investigations are individually authorized when queued; no paid search key is required.
 ds_research_run($db,$dir,function($url)use($dir){
  $policy=cs_policy($url,fn($page)=>cs_fetch($page,true));
  return cs_collect_cached($dir,$url,fn($page)=>cs_fetch($page),$policy);
 },20);
 $c=ds_private_config($dir);if(!$c)exit(0);
 // A changed or revoked configuration stops the current batch before the next request.
 $authorized=fn()=>ds_private_config($dir)===$c;
 ds_worker_run($dir,$db,fn($query)=>ds_brave_search($query,$c['token']),$authorized,$c['daily_limit']);
}catch(Throwable $e){fwrite(STDERR,"Discovery worker: ".get_class($e)."\n");exit(1);}
