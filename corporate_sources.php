<?php
declare(strict_types=1);
if(!defined('FPDUAL_ENTRY')){http_response_code(404);exit;}
// No AI, no cookies, no redirects, no proxy, and no private/reserved targets.
function cs_public_ip(string $ip):bool{
 if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4))return false;
 $n=unpack('N',inet_pton($ip))[1];
 if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE))return false;
 foreach(['0.0.0.0/8','10.0.0.0/8','127.0.0.0/8','172.16.0.0/12','192.168.0.0/16','100.64.0.0/10','169.254.0.0/16','192.0.0.0/24','192.0.2.0/24','192.88.99.0/24','198.18.0.0/15','198.51.100.0/24','203.0.113.0/24','224.0.0.0/3'] as $range){
  [$base,$bits]=explode('/',$range);$b=unpack('N',inet_pton($base))[1];$shift=32-(int)$bits;
  if(($n>>$shift)===($b>>$shift))return false;
 }
 return true;
}
function cs_target(string $url):array{
 if(strlen($url)>500||preg_match('/[\x00-\x20\\\\]/',$url))throw new InvalidArgumentException('URL no válida.');
 $u=parse_url($url);$host=strtolower($u['host']??'');
 if(($u['scheme']??'')!=='https'||isset($u['user'])||isset($u['pass'])||isset($u['fragment'])||($u['port']??443)!==443||!preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/D',$host))throw new InvalidArgumentException('Se requiere una web HTTPS pública con dominio DNS y puerto 443.');
 return [$host,$url];
}
function cs_fetch(string $url,bool $robots=false):string{
 [$host,$url]=cs_target($url);$ips=gethostbynamel($host);
 if(!$ips)throw new RuntimeException('No se pudo resolver el dominio.');
 foreach($ips as $ip)if(!cs_public_ip($ip))throw new RuntimeException('Destino de red no autorizado.');
 $ch=curl_init($url);$body='';
 try{
 curl_setopt_array($ch,[CURLOPT_RESOLVE=>[$host.':443:'.$ips[0]],CURLOPT_IPRESOLVE=>CURL_IPRESOLVE_V4,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROXY=>'',CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>10,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_USERAGENT=>'DualFP/1.0',CURLOPT_HTTPHEADER=>[$robots?'Accept: text/plain':'Accept: text/html'],CURLOPT_WRITEFUNCTION=>function($ch,$chunk)use(&$body){if(strlen($body)+strlen($chunk)>524288)return 0;$body.=$chunk;return strlen($chunk);}]);
 if(curl_exec($ch)===false||curl_getinfo($ch,CURLINFO_RESPONSE_CODE)!==200||!str_starts_with(strtolower((string)curl_getinfo($ch,CURLINFO_CONTENT_TYPE)),$robots?'text/plain':'text/html'))throw new RuntimeException('No se pudo consultar una página HTML válida.');
 return $body;
 }finally{curl_close($ch);}
}
function cs_extract(string $html):array{
 if(strlen($html)>524288)throw new InvalidArgumentException('HTML demasiado grande.');
 $out=['emails'=>[],'phone'=>[]];
 // Only explicit contact links; never infer a person or guess an address.
 preg_match_all('~\bhref\s*=\s*(?:"([^"]*)"|\'([^\']*)\')~i',$html,$matches,PREG_SET_ORDER);
 foreach($matches as $m){
  $link=html_entity_decode($m[1]!==''?$m[1]:($m[2]??''),ENT_QUOTES|ENT_HTML5,'UTF-8');
  if(strncasecmp($link,'mailto:',7)===0){
   $email=trim(rawurldecode(explode('?',substr($link,7),2)[0]));
   if(strlen($email)<=254&&filter_var($email,FILTER_VALIDATE_EMAIL))$out['emails'][strtolower($email)]=$email;
  }elseif(strncasecmp($link,'tel:',4)===0){
   $raw=rawurldecode(substr($link,4));if(!preg_match('/^\+?[0-9 ().-]{7,30}$/D',$raw))continue;
   $phone=preg_replace('/[^0-9+]/','',$raw);if(preg_match('/^(?:\+34|0034)?[6789][0-9]{8}$/D',$phone))$out['phone'][$phone]=$phone;
  }
 }
 return array_map(fn($v)=>array_slice(array_values($v),0,20),$out);
}

function cs_same_host_url(string $base,string $href):?string{
 try{[$host]=cs_target($base);}catch(InvalidArgumentException $e){return null;}
 $href=trim(html_entity_decode($href,ENT_QUOTES|ENT_HTML5,'UTF-8'));
 if($href===''||str_starts_with($href,'#')||str_starts_with($href,'?'))return null;
 $href=explode('#',$href,2)[0];
 if(str_starts_with($href,'//'))$href='https:'.$href;
 elseif(!preg_match('/^[a-z][a-z0-9+.-]*:/i',$href)){
  $path=parse_url($base,PHP_URL_PATH)?:'/';
  $href='https://'.$host.(str_starts_with($href,'/')?$href:substr($path,0,strrpos($path,'/')+1).$href);
 }
 try{[$target]=cs_target($href);}catch(InvalidArgumentException $e){return null;}
 if($host!==$target||parse_url($href,PHP_URL_QUERY)!==null)return null;
 $parts=[];foreach(explode('/',parse_url($href,PHP_URL_PATH)?:'/') as $p){
  if($p==='.'||$p==='')continue;
  if($p==='..'){array_pop($parts);continue;}
  if(preg_match('/%2e|%2f|%5c/i',$p))return null;
  $parts[]=$p;
 }
 $path='/'.implode('/',$parts);
 if(str_ends_with($href,'/')&&$path!=='/')$path.='/';
 return 'https://'.$host.$path;
}
function cs_discover(string $base,string $html):array{
 if(strlen($html)>524288)throw new InvalidArgumentException('HTML demasiado grande.');
 $found=[];
 // Only explicit anchors. Do not invent paths or follow arbitrary external links.
 preg_match_all('~<a\b[^>]*\bhref\s*=\s*(?:"([^"]*)"|\'([^\']*)\')[^>]*>(.*?)</a\s*>~is',$html,$matches,PREG_SET_ORDER);
 foreach($matches as $m){
  $url=cs_same_host_url($base,$m[1]!==''?$m[1]:($m[2]??''));if(!$url||$url===$base)continue;
  $label=strtolower(strip_tags(html_entity_decode($m[3],ENT_QUOTES|ENT_HTML5,'UTF-8')).' '.rawurldecode(parse_url($url,PHP_URL_PATH)??''));
  $score=preg_match('/contact|contacto|localizaci|oficinas|delegaciones/iu',$label)?1:(preg_match('/aviso.?legal|legal.notice|impressum/iu',$label)?2:0);
  if($score)$found[$url]=min($found[$url]??99,$score);
 }
 asort($found,SORT_NUMERIC);return array_slice(array_keys($found),0,2);
}
function cs_collect(string $url,callable $fetch,callable $allowed):array{
 cs_target($url);$pages=[];$errors=[];$queue=[$url];$seen=[];
 while($queue&&count($seen)<3){
  $page=array_shift($queue);if(isset($seen[$page]))continue;$seen[$page]=true;
  // Caller must verify authorization/robots policy before each fetch.
  if(!$allowed($page)){$errors[$page]='Consulta no autorizada';continue;}
  try{$html=$fetch($page);$contacts=cs_extract($html);$contacts['organizations']=cs_structured($html);$pages[$page]=$contacts;
   if($page===$url)$queue=cs_discover($url,$html);
  }catch(RuntimeException|InvalidArgumentException $e){$errors[$page]='Consulta no completada';}
 }
 return ['pages'=>$pages,'errors'=>$errors];
}

function cs_text($v,int $max=500):string{
 return is_string($v)&&strlen($v)<=$max&&!preg_match('/[\x00-\x1f<>]/',$v)?trim($v):'';
}
function cs_structured(string $html):array{
 if(strlen($html)>524288)throw new InvalidArgumentException('HTML demasiado grande.');
 $out=[];$budget=300;
 preg_match_all('~<script\b[^>]*\btype\s*=\s*(?:"application/ld\+json"|\'application/ld\+json\')[^>]*>(.*?)</script\s*>~is',$html,$matches);
 $walk=function($node,int $depth=0)use(&$walk,&$out,&$budget){
  if(!is_array($node)||$depth>12||--$budget<0||count($out)>=20)return;
  if(array_is_list($node)){foreach($node as $child)$walk($child,$depth+1);return;}
  $types=(array)($node['@type']??[]);
  $types=array_map(fn($t)=>is_string($t)?preg_replace('~^https?://schema\.org/~','',$t):'',$types);
  if(array_intersect($types,['Organization','LocalBusiness','ProfessionalService','AccountingService','LegalService','FinancialService','RealEstateAgent','Store','Hotel','EmploymentAgency','Corporation'])){
   $row=['types'=>$types];
   foreach(['name','legalName','description','taxID','vatID'] as $k){$v=cs_text($node[$k]??null,$k==='description'?1000:250);if($v!=='')$row[$k]=$v;}
   $email=cs_text($node['email']??null,254);if(filter_var($email,FILTER_VALIDATE_EMAIL))$row['email']=$email;
   $tel=cs_text($node['telephone']??null,40);
   if(preg_match('/^\+?[0-9 ().-]{7,30}$/D',$tel)){$tel=preg_replace('/[^0-9+]/','',$tel);if(preg_match('/^(?:\+34|0034)?[6789][0-9]{8}$/D',$tel))$row['telephone']=$tel;}
   $addresses=$node['address']??[];if(is_array($addresses)&&!array_is_list($addresses))$addresses=[$addresses];
   if(is_array($addresses))foreach(array_slice($addresses,0,10) as $address){
    if(!is_array($address))continue;$a=[];
    foreach(['streetAddress','postalCode','addressLocality','addressRegion','addressCountry'] as $k){$v=cs_text($address[$k]??null,250);if($v!=='')$a[$k]=$v;}
    if($a)$row['addresses'][]=$a;
   }
   if($row)$out[hash('sha256',json_encode($row,JSON_INVALID_UTF8_SUBSTITUTE))]=$row;
  }
  if(isset($node['@graph']))$walk($node['@graph'],$depth+1);
 };
 foreach(array_slice($matches[1],0,20) as $json){if(strlen($json)>131072)continue;$data=json_decode($json,true,32);if(json_last_error()===JSON_ERROR_NONE)$walk($data);}
 return array_values($out);
}

/** Cache only extracted evidence, never downloaded HTML or credentials. */
function cs_cache_key(string $url):string{
 cs_target($url);return hash('sha256','corporate-v1|'.$url);
}
function cs_cache_read(string $dir,string $url,int $ttl=604800,?int $now=null):?array{
 $key=cs_cache_key($url);$path=$dir.'/corporate-cache/'.$key.'.json';$now=$now??time();
 if(!is_file($path)||is_link($path)||filesize($path)>1048576)return null;
 $raw=file_get_contents($path);if($raw===false)return null;
 $row=json_decode($raw,true);
 if(!is_array($row)||($row['version']??null)!==1||($row['url']??null)!==$url||!is_int($row['at']??null)||$row['at']>$now||$now-$row['at']>=max(0,min($ttl,2592000))||!is_array($row['result']['pages']??null)||!is_array($row['result']['errors']??null))return null;
 return $row;
}
function cs_cache_write(string $dir,string $url,array $result,?int $now=null):void{
 $key=cs_cache_key($url);$folder=$dir.'/corporate-cache';
 if(is_link($folder)||(!is_dir($folder)&&!mkdir($folder,0700)&&!is_dir($folder)))throw new RuntimeException('Caché privada no disponible.');
 $row=['version'=>1,'url'=>$url,'at'=>$now??time(),'result'=>$result];
 $raw=json_encode($row,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
 if(strlen($raw)>1048576)throw new RuntimeException('Resultado demasiado grande.');
 $tmp=tempnam($folder,'.cache-');if($tmp===false)throw new RuntimeException('No se pudo preparar la caché.');
 try{
  if(!chmod($tmp,0600)||file_put_contents($tmp,$raw)!==strlen($raw)||!rename($tmp,$folder.'/'.$key.'.json'))throw new RuntimeException('No se pudo guardar la caché.');
 }finally{if(is_file($tmp))unlink($tmp);}
}
function cs_collect_cached(string $dir,string $url,callable $fetch,callable $allowed,bool $force=false,int $ttl=604800):array{
 // A cached result must not bypass a newly revoked authorization.
 if(!$allowed($url))return ['cached'=>false,'result'=>['pages'=>[],'errors'=>[$url=>'Consulta no autorizada']]];
 $key=cs_cache_key($url);$folder=$dir.'/corporate-cache';
 if(is_link($folder)||(!is_dir($folder)&&!mkdir($folder,0700)&&!is_dir($folder)))throw new RuntimeException('Caché privada no disponible.');
 $lock=fopen($folder.'/'.$key.'.lock','c');if($lock===false)throw new RuntimeException('No se pudo bloquear la investigación.');
 try{
  if(!flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('Investigación en curso.');
  $cached=$force?null:cs_cache_read($dir,$url,$ttl);
  if($cached){
   $result=$cached['result'];foreach(array_keys($result['pages']) as $page)if(!$allowed($page)){unset($result['pages'][$page]);$result['errors'][$page]='Consulta no autorizada';}
   return ['cached'=>true,'at'=>$cached['at'],'result'=>$result];
  }
  $result=cs_collect($url,$fetch,$allowed);$at=time();
  // Do not cache failures or partial investigations as completed.
  if($result['pages']&&!$result['errors'])cs_cache_write($dir,$url,$result,$at);
  return ['cached'=>false,'at'=>$at,'result'=>$result];
 }finally{flock($lock,LOCK_UN);fclose($lock);}
}

/** Conservative robots subset: deny ambiguous or unsupported relevant rules. */
function cs_robots_allowed(string $body,string $url):bool{
 if(strlen($body)>524288||!preg_match('//u',$body))return false;
 $body=preg_replace('/^\xEF\xBB\xBF/','',$body);
 $groups=[];$agents=[];$rules=[];$directives=false;
 foreach(preg_split('/\r\n|\n|\r/',$body) as $line){
  $line=trim(explode('#',$line,2)[0]);if($line==='')continue;
  if(!str_contains($line,':'))return false;
  [$key,$value]=array_map('trim',explode(':',$line,2));$key=strtolower($key);
  if($key==='user-agent'){
   if($directives){$groups[]=[$agents,$rules];$agents=[];$rules=[];$directives=false;}
   $agents[]=strtolower($value);
  }elseif($agents){
   $directives=true;
   if(in_array($key,['allow','disallow','crawl-delay','request-rate'],true))$rules[]=[$key,$value];
  }
 }
 if($agents)$groups[]=[$agents,$rules];
 $selected=[];$specific=false;
 foreach($groups as [$a,$r]){
  if(in_array('dualfp',$a,true)){if(!$specific){$selected=[];$specific=true;}$selected=array_merge($selected,$r);}
  elseif(!$specific&&in_array('*',$a,true))$selected=array_merge($selected,$r);
 }
 $path=parse_url($url,PHP_URL_PATH)?:'/';$query=parse_url($url,PHP_URL_QUERY);if($query!==null)$path.='?'.$query;
 // Percent encodings can be ambiguous; skip these URLs rather than risk bypassing a rule.
 if(str_contains($path,'%'))return false;
 $best=-1;$permit=true;
 foreach($selected as [$key,$value]){
  if($key==='crawl-delay'||$key==='request-rate')return false;
  if($value==='')continue;
  if(!str_starts_with($value,'/')||str_contains($value,'%'))return false;
  $end=str_ends_with($value,'$');$pattern=$end?substr($value,0,-1):$value;
  $rx='~^'.str_replace('\*','.*',preg_quote($pattern,'~')).($end?'$':'').'~D';
  if(!preg_match($rx,$path))continue;
  $length=strlen(str_replace('*','',$pattern));
  if($length>$best||($length===$best&&$key==='allow')){$best=$length;$permit=$key==='allow';}
 }
 return $permit;
}
function cs_policy(string $website,callable $fetchRobots):callable{
 [$host]=cs_target($website);$robots='https://'.$host.'/robots.txt';
 // Missing, redirected, or unreachable robots files fail closed in this initial version.
 try{$body=$fetchRobots($robots);if(!is_string($body)||strlen($body)>524288)$body=null;}catch(Throwable $e){$body=null;}
 return static function(string $url)use($host,$body):bool{
  try{[$target]=cs_target($url);return $target===$host&&$body!==null&&cs_robots_allowed($body,$url);}catch(Throwable $e){return false;}
 };
}

/** A private queue snapshot. No network activity occurs when creating a job. */
function cs_queue_new(array $companies,array $ids,bool $force=false):array{
 $items=[];foreach(array_unique($ids) as $id){
  if(!is_string($id)||!isset($companies[$id])||!empty($companies[$id]['directory_state']))continue;
  $web=$companies[$id]['website']??'';if(!is_string($web))continue;
  try{cs_target($web);}catch(InvalidArgumentException $e){continue;}
  $items[$id]=['url'=>$web,'state'=>'pending','attempts'=>0];
 }
 return ['id'=>bin2hex(random_bytes(16)),'created'=>time(),'force'=>$force,'state'=>'queued','items'=>$items];
}
function cs_queue_step(array &$job,callable $investigate,int $limit=20):int{
 if(!in_array($job['state']??'',['queued','running'],true))return 0;
 $job['state']='running';$done=0;
 foreach($job['items'] as $id=>&$item){
  if(($item['state']??'')!=='pending')continue;
  if($done>=max(1,min(20,$limit)))break;
  $item['attempts']++;$item['started']=time();
  try{
   $r=$investigate($id,$item['url'],(bool)$job['force']);
   if(!is_array($r)||!isset($r['result']['pages'],$r['result']['errors']))throw new RuntimeException('Invalid result');
   $item['state']=$r['result']['pages']?($r['result']['errors']?'partial':'processed'):'failed';
   $item['result']=$r;
  }catch(Throwable $e){$item['state']='failed';$item['error']='Investigación no completada';}
  $item['finished']=time();$done++;
 }
 unset($item);
 if(!array_filter($job['items'],fn($i)=>$i['state']==='pending'))$job['state']='completed';
 return $done;
}
function cs_queue_counts(array $job):array{
 $out=['pending'=>0,'processed'=>0,'partial'=>0,'failed'=>0];
 foreach($job['items']??[] as $i)if(isset($out[$i['state']]))$out[$i['state']]++;
 return $out;
}

function cs_job_load(string $dir):?array{
 $path=$dir.'/corporate-job.json';if(!is_file($path))return null;
 if(is_link($path))throw new RuntimeException('Ruta de cola no válida.');
 $raw=file_get_contents($path);if($raw===false)throw new RuntimeException('No se pudo leer la cola.');
 $job=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
 if(!is_array($job)||!is_array($job['items']??null)||!is_string($job['id']??null))throw new RuntimeException('Cola no válida.');
 return $job;
}
function cs_job_save(string $dir,array $job):void{
 $tmp=tempnam($dir,'.corporate-job-');if($tmp===false)throw new RuntimeException('No se pudo preparar la cola.');
 try{
  $raw=json_encode($job,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
  if(!chmod($tmp,0600)||file_put_contents($tmp,$raw)!==strlen($raw)||!rename($tmp,$dir.'/corporate-job.json'))throw new RuntimeException('No se pudo guardar la cola.');
 }finally{if(is_file($tmp))unlink($tmp);}
}
function cs_job_locked(string $dir,callable $work){
 $path=$dir.'/corporate-job.lock';if(is_link($path))throw new RuntimeException('Ruta de bloqueo no válida.');
 $lock=fopen($path,'c');if($lock===false)throw new RuntimeException('Bloqueo no disponible.');
 try{
  if(!flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('Hay una operación de investigación en curso.');
  return $work();
 }finally{flock($lock,LOCK_UN);fclose($lock);}
}
function cs_job_run(string $dir,callable $investigate,int $limit=20):int{
 return cs_job_locked($dir,function()use($dir,$investigate,$limit){
  $job=cs_job_load($dir);
  if(!$job||!in_array($job['state'],['queued','running'],true))return 0;
  $done=0;
  while($done<max(1,min(20,$limit))){
   if(!is_file($dir.'/corporate-enabled'))break;
   $n=cs_queue_step($job,$investigate,1);cs_job_save($dir,$job);$done+=$n;
   if(!$n||$job['state']==='completed')break;
  }
  return $done;
 });
}

function cs_admin_action(array &$d,string $dir):string{
 require_admin();$cid=$d['settings']['active'];editable($d,$cid);
 if(field('confirm')!=='yes')fail('Confirme la decisión.');
 $mode=field('mode');$flag=$dir.'/corporate-enabled';
 try{
 if($mode==='pause'){if(is_file($flag)&&!unlink($flag))throw new RuntimeException('No se pudo pausar.');}
 elseif(in_array($mode,['archive','retry'],true)){
  cs_job_locked($dir,function()use($d,$dir,$mode){
   $job=cs_job_load($dir);
   if(!$job||$job['id']!==field('job')||$job['state']!=='completed')throw new RuntimeException('La investigación ha cambiado o sigue pendiente.');
   $next=$mode==='retry'?cs_job_retry($d['companies'],$job):null;
   cs_job_archive($dir,$job);
   if($next)cs_job_save($dir,$next);
   elseif(!unlink($dir.'/corporate-job.json'))throw new RuntimeException('No se pudo cerrar la cola.');
  });
 }
 elseif($mode==='resume'||$mode==='start'){
  if($mode==='start')cs_job_locked($dir,function()use($d,$dir){
   $old=cs_job_load($dir);
   if($old&&in_array($old['state'],['queued','running'],true))throw new RuntimeException('Ya existe una cola pendiente.');
   if($old)throw new RuntimeException('La cola anterior debe archivarse tras revisar sus resultados.');
   $ids=field('scope')==='all'?array_keys($d['companies']):($_POST['company_ids']??[]);
   if(!is_array($ids)||count($ids)>10000)throw new RuntimeException('Selección no válida.');
   foreach($ids as $id)if(!is_string($id))throw new RuntimeException('Empresa no válida.');
   $job=cs_queue_new($d['companies'],$ids,field('force')==='yes');
   if(!$job['items'])throw new RuntimeException('No hay empresas con web HTTPS compatible.');
   cs_job_save($dir,$job);
  });
  if(is_link($flag)||file_put_contents($flag,'authorized',LOCK_EX)===false)throw new RuntimeException('No se pudo autorizar.');chmod($flag,0600);
 }else throw new RuntimeException('Acción no válida.');
 }catch(RuntimeException|JsonException $e){fail($e->getMessage(),409);}
 audit($d,'Investigación corporativa: '.$mode,$cid);flash('Configuración de investigación actualizada.');return '?v=public_sources';
}
function cs_admin_ui(array $d,string $dir):void{
 require_admin();$enabled=is_file($dir.'/corporate-enabled');$edit=empty($d['courses'][$d['settings']['active']]['closed']);
 echo '<section class="card"><h2>Centro de investigación corporativa</h2><p>Bloques de 20 empresas · Sin OpenAI · Solo páginas autorizadas. Compruebe las condiciones de reutilización antes de iniciar.</p>';
 try{$job=cs_job_load($dir);}catch(Throwable $e){echo '<p>Cola no disponible. Revise el almacenamiento privado.</p></section>';return;}
 echo '<p>'.($enabled?'Investigación autorizada':'Investigación pausada o no autorizada').'</p>';
 if($job){
  $counts=cs_queue_counts($job);$total=array_sum($counts);echo '<p>'.h($total-$counts['pending']).' / '.h($total).' procesadas · '.h($counts['pending']).' pendientes · '.h($counts['processed']).' completas · '.h($counts['partial']).' parciales · '.h($counts['failed']).' fallidas</p><progress max="'.max(1,$total).'" value="'.($total-$counts['pending']).'"></progress>';
  if($edit&&$job['state']!=='completed'){form_start('cs_admin',['mode'=>$enabled?'pause':'resume']);echo '<label><input type="checkbox" name="confirm" value="yes" required> Confirmar</label>';end_form($enabled?'Pausar':'Reanudar');}
  if($edit&&$job['state']==='completed'){
   foreach(['archive'=>'Archivar investigación','retry'=>'Reintentar fallidas y parciales'] as $mode=>$label){
    if($mode==='retry'&&!($counts['failed']+$counts['partial']))continue;
    form_start('cs_admin',['mode'=>$mode,'job'=>$job['id']]);echo '<label><input type="checkbox" name="confirm" value="yes" required> Confirmo conservar la investigación anterior en el historial.</label>';end_form($label);
   }
  }
  $filter=$_GET['corporate_state']??'all';if(!is_string($filter)||!in_array($filter,['all','pending','processed','partial','failed'],true))$filter='all';
  echo '<p>';foreach(['all'=>'Todas','pending'=>'Pendientes','processed'=>'Procesadas','partial'=>'Parciales','failed'=>'Fallidas'] as $k=>$label)echo '<a href="?v=public_sources&amp;corporate_state='.h($k).'">'.h($label).'</a> · ';echo '</p>';
  if($edit){form_start('cs_review_results',['job'=>$job['id']]);echo '<button type="button" class="secondary" data-ps-select="all">Marcar página</button> <button type="button" class="secondary" data-ps-select="none">Desmarcar</button>';}
  echo '<div class="scroll"><table><thead><tr><th>Selección</th><th>Empresa</th><th>Estado</th><th>Resultados</th></tr></thead><tbody>';
  $page=max(1,(int)($_GET['corporate_page']??1));$offset=($page-1)*50;$n=0;
  foreach($job['items'] as $id=>$item){if($filter!=='all'&&$item['state']!==$filter)continue;if($n++<$offset||$n>$offset+50)continue;echo '<tr><td>';if($edit&&in_array($item['state'],['processed','partial'],true))echo '<input type="checkbox" name="result_ids[]" value="'.h($id).'">';echo '</td><td>'.h($d['companies'][$id]['name']??$id).'</td><td>'.h($item['state']).'</td><td>';foreach($item['result']['result']['pages']??[] as $url=>$data){echo '<details><summary>'.h($url).'</summary><pre>'.h(json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)).'</pre></details>';}foreach(cs_enrichment_proposals($d['companies'][$id]??[],$item) as $k=>$v)echo '<p>Propuesta '.h($k).': '.h($v['value']).'</p>';foreach(cs_site_proposals($d['companies'][$id]??[],$item) as $site)echo '<p>Posible centro: '.h($site['name']).' · '.h($site['detail']).'</p>';foreach(cs_site_proposals($d['companies'][$id]??[],$item) as $site)echo '<p>Centro propuesto: '.h($site['name'].' · '.$site['detail']).'</p>';echo '</td></tr>';}
  echo '</tbody></table></div>';if($edit){select_field('decision','Decisión',['evidence'=>'Guardar evidencias','accept'=>'Guardar evidencias y completar campos inequívocos','sites'=>'Incorporar centros revisados sin asignar plazas','sites'=>'Incorporar centros de trabajo revisados']);echo '<label><input type="checkbox" name="confirm" value="yes" required> He revisado las empresas seleccionadas y sus datos.</label>';end_form('Aplicar resultados');} $base='?v=public_sources&amp;corporate_state='.h($filter).'&amp;corporate_page=';if($page>1)echo '<a href="'.$base.($page-1).'">Anterior</a> ';if($n>$offset+50)echo '<a href="'.$base.($page+1).'">Siguiente</a>';
 }elseif($edit){
  $eligible=cs_queue_new($d['companies'],array_keys($d['companies']))['items'];
  echo '<p>'.h(count($eligible)).' empresas compatibles. Las fichas sin web HTTPS quedan fuera de esta cola.</p>';
  form_start('cs_admin',['mode'=>'start']);select_field('scope','Selección',['all'=>'Todas las empresas compatibles','selected'=>'Solo las seleccionadas']);
  echo '<details><summary>Seleccionar empresas individualmente</summary>';
  foreach($eligible as $id=>$item)echo '<label><input type="checkbox" name="company_ids[]" value="'.h($id).'"> '.h($d['companies'][$id]['name']??$id).'</label>';
  echo '</details><label><input type="checkbox" name="force" value="yes"> Reinvestigar aunque exista caché vigente</label><label><input type="checkbox" name="confirm" value="yes" required> Autorizo la investigación y he comprobado las condiciones de reutilización.</label>';end_form('Iniciar investigación');
 }
 echo '</section>';
}

function cs_contact_proposals(array $company,array $item):array{
 if(!empty($company['directory_state'])||($company['website']??'')!==($item['url']??null))return [];
 $values=['emails'=>[],'phone'=>[]];
 foreach($item['result']['result']['pages']??[] as $url=>$page){
  if(cs_same_host_url($item['url'],$url)===null)continue;
  foreach(['emails','phone'] as $k){
   $list=$page[$k]??[];
   foreach($page['organizations']??[] as $org){$v=$org[$k==='emails'?'email':'telephone']??'';if(is_string($v)&&$v!=='')$list[]=$v;}
   foreach($list as $v){
    if(!is_string($v))continue;
    if($k==='emails'){if(!filter_var($v,FILTER_VALIDATE_EMAIL)||strlen($v)>254)continue;$v=strtolower($v);}
    else{$v=preg_replace('/[ ().-]/','',$v);if(!preg_match('/^(?:\+34|0034)?[6789][0-9]{8}$/D',$v))continue;$v='+34'.substr($v,-9);}
    $values[$k][$v][$url]=true;
   }
  }
 }
 $out=[];
 foreach($values as $k=>$list)if(trim((string)($company[$k]??''))===''&&count($list)===1){
  $v=array_key_first($list);$out[$k]=['value'=>$v,'sources'=>array_keys($list[$v])];
 }
 return $out;
}
/** Structured data must identify the existing company, not merely share its domain. */
function cs_identity_key(string $v):string{
 return preg_replace('/[^a-z0-9]/','',strtolower(strtr(trim($v),['Á'=>'a','É'=>'e','Í'=>'i','Ó'=>'o','Ú'=>'u','Ñ'=>'n','á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ñ'=>'n'])));
}
function cs_tax_id(string $v):string{
 $v=strtoupper(preg_replace('/[\s.-]/','',trim($v)));if(str_starts_with($v,'ES'))$v=substr($v,2);
 // Only corporate identifiers; personal identifiers are not imported automatically.
 if(!preg_match('/^[ABCDEFGHJNPQRSUVW][0-9]{7}[0-9A-J]$/D',$v))return '';
 $sum=0;for($i=1;$i<=7;$i++){$n=(int)$v[$i];if($i%2){$n*=2;$n=intdiv($n,10)+$n%10;}$sum+=$n;}
 $digit=(10-$sum%10)%10;$letter='JABCDEFGHI'[$digit];
 if(in_array($v[0],['A','B','E','H'],true))return $v[8]===(string)$digit?$v:'';
 if(in_array($v[0],['N','P','Q','R','S','W'],true))return $v[8]===$letter?$v:'';
 return in_array($v[8],[(string)$digit,$letter],true)?$v:'';
}
function cs_enrichment_proposals(array $company,array $item):array{
 $out=cs_contact_proposals($company,$item);
 if(!empty($company['directory_state'])||($company['website']??'')!==($item['url']??null)||empty($item['url']))return $out;
 $names=[];foreach(['name','trade_name'] as $k){$v=cs_identity_key((string)($company[$k]??''));if($v!=='')$names[]=$v;}
 $existingTax=cs_tax_id((string)($company['nif']??''));
 $values=['trade_name'=>[],'nif'=>[]];$addresses=[];$catalogue=location_catalogue();
 foreach($item['result']['result']['pages']??[] as $url=>$page){
  if(cs_same_host_url($item['url'],$url)===null)continue;
  foreach($page['organizations']??[] as $org){
   $taxes=[];foreach(['taxID','vatID'] as $k){$v=cs_tax_id((string)($org[$k]??''));if($v!=='')$taxes[$v]=true;}
   if($existingTax!==''&&$taxes&&!isset($taxes[$existingTax]))continue;
   $legal=cs_identity_key((string)($org['legalName']??''));$name=cs_identity_key((string)($org['name']??''));
   if(!($existingTax!==''&&isset($taxes[$existingTax]))&&!in_array($legal,$names,true)&&!in_array($name,$names,true))continue;
   foreach(array_keys($taxes) as $v)$values['nif'][$v][$url]=true;
   $v=cs_text($org['name']??null,250);
   if($v!==''&&$legal!==''&&$name!==$legal)$values['trade_name'][$v][$url]=true;
   foreach($org['addresses']??[] as $address){
    if(!is_array($address))continue;
    $street=cs_text($address['streetAddress']??null,250);$local=cs_text($address['addressLocality']??null,250);$postal=cs_text($address['postalCode']??null,10);
    if($street===''||$local===''||!preg_match('/^38[0-9]{3}$/D',$postal))continue;
    $country=cs_identity_key((string)($address['addressCountry']??''));
    if($country!==''&&!in_array($country,['es','esp','espana','spain'],true))continue;
    $matches=[];
    foreach($catalogue as $town=>$localities){
     $canonical=location_catalogue_key($local,array_keys($localities));
     if(isset($localities[$canonical])&&in_array($postal,$localities[$canonical],true))$matches[]=['municipality'=>$town,'locality'=>$canonical,'postal_code'=>$postal];
    }
    if(count($matches)!==1)continue;
    $loc=$matches[0]+['address'=>$street];
    $key=hash('sha256',json_encode($loc,JSON_UNESCAPED_UNICODE));
    $addresses[$key]['location']=$loc;$addresses[$key]['sources'][$url]=true;
   }
  }
 }
 foreach($values as $k=>$list)if(trim((string)($company[$k]??''))===''&&count($list)===1){
  $v=array_key_first($list);$out[$k]=['value'=>$v,'sources'=>array_keys($list[$v])];
 }
 // A single compatible postal address can be proposed as contact location, never as a confirmed workplace.
 if(count($addresses)===1){
  $entry=reset($addresses);$loc=$entry['location'];$compatible=true;
  foreach($loc as $key=>$v){
   $old=trim((string)($company[$key]??''));
   if($old!==''&&location_norm($old)!==location_norm($v)){$compatible=false;break;}
  }
  if($compatible&&location_error($loc,$company)==='')foreach($loc as $key=>$v){
   if(trim((string)($company[$key]??''))==='')$out[$key]=['value'=>$v,'sources'=>array_keys($entry['sources'])];
  }
 }
 return $out;
}
/** Only explicitly typed local establishments with a matching legal identity can become site proposals. */
function cs_site_proposals(array $company,array $item):array{
 if(!empty($company['directory_state'])||empty($company['website'])||$company['website']!==($item['url']??null))return [];
 $tax=cs_tax_id((string)($company['nif']??''));
 $legal=cs_identity_key((string)($company['name']??''));
 $catalogue=location_catalogue();$out=[];
 foreach($item['result']['result']['pages']??[] as $url=>$page){
  if(cs_same_host_url($item['url'],$url)===null)continue;
  foreach($page['organizations']??[] as $org){
   if(!array_intersect($org['types']??[],['LocalBusiness','ProfessionalService','AccountingService','LegalService','FinancialService','RealEstateAgent','Store','Hotel','EmploymentAgency']))continue;
   $ids=[];foreach(['taxID','vatID'] as $k){$v=cs_tax_id((string)($org[$k]??''));if($v!=='')$ids[$v]=true;}
   if($tax!==''&&$ids&&!isset($ids[$tax]))continue;
   if(!($tax!==''&&isset($ids[$tax]))&&($legal===''||cs_identity_key((string)($org['legalName']??''))!==$legal))continue;
   $name=cs_text($org['name']??null,250);if($name==='')continue;
   foreach($org['addresses']??[] as $a){
    $street=cs_text($a['streetAddress']??null,250);$local=cs_text($a['addressLocality']??null,250);$cp=cs_text($a['postalCode']??null,10);
    $country=cs_identity_key((string)($a['addressCountry']??''));
    if($street===''||$local===''||!preg_match('/^38[0-9]{3}$/D',$cp)||($country!==''&&!in_array($country,['es','esp','espana','spain'],true)))continue;
    $matches=[];foreach($catalogue as $town=>$ls){$l=location_catalogue_key($local,array_keys($ls));if(isset($ls[$l])&&in_array($cp,$ls[$l],true))$matches[]=[$town,$l];}
    if(count($matches)!==1)continue;[$town,$l]=$matches[0];
    $detail=$street.', '.$cp.' '.$l;$duplicate=false;
    foreach($company['sites']??[] as $site){
     $old=location_norm((string)($site['address']??$site['detail']??''));
     if($old!==''&&($old===location_norm($detail)||$old===location_norm($street)||str_starts_with($old,location_norm($street).' '))){$duplicate=true;break;}
    }
    if($duplicate)continue;
    $key=substr(hash('sha256',location_norm($street).'|'.$cp.'|'.$town),0,24);
    if(isset($out[$key]))continue;
    $out[$key]=['name'=>$name,'detail'=>$detail,'address'=>$street,'municipality'=>$town,'locality'=>$l,'postal_code'=>$cp,'email'=>'','phone'=>'','web'=>$item['url'],'map'=>'','route'=>'','location_source'=>$url];
   }
  }
 }
 return $out;
}
/** Only explicitly typed local businesses with matched legal identity and verified postal data. */
function cs_site_proposals(array $company,array $item):array{
 if(!empty($company['directory_state'])||empty($item['url'])||($company['website']??'')!==$item['url'])return [];
 $cat=location_catalogue();$names=array_filter(array_map(fn($k)=>cs_identity_key((string)($company[$k]??'')),['name','trade_name']));
 $tax=cs_tax_id((string)($company['nif']??''));$out=[];
 foreach($item['result']['result']['pages']??[] as $url=>$page){
  if(cs_same_host_url($item['url'],$url)===null)continue;
  foreach($page['organizations']??[] as $org){
   if(!array_intersect($org['types']??[],['LocalBusiness','ProfessionalService','AccountingService','LegalService','FinancialService','RealEstateAgent','Store','Hotel','EmploymentAgency']))continue;
   $ids=[];foreach(['taxID','vatID'] as $k){$v=cs_tax_id((string)($org[$k]??''));if($v!=='')$ids[$v]=true;}
   if($tax!==''&&$ids&&!isset($ids[$tax]))continue;
   if(!($tax!==''&&isset($ids[$tax]))&&!in_array(cs_identity_key((string)($org['legalName']??'')),$names,true))continue;
   $label=cs_text($org['name']??null,250);if($label==='')continue;
   foreach($org['addresses']??[] as $a){
    $street=cs_text($a['streetAddress']??null,250);$local=cs_text($a['addressLocality']??null,250);$cp=cs_text($a['postalCode']??null,10);
    if($street===''||$local===''||!preg_match('/^38[0-9]{3}$/D',$cp))continue;
    $country=cs_identity_key((string)($a['addressCountry']??''));if($country!==''&&!in_array($country,['es','esp','espana','spain'],true))continue;
    $matches=[];foreach($cat as $town=>$ls){$l=location_catalogue_key($local,array_keys($ls));if(isset($ls[$l])&&in_array($cp,$ls[$l],true))$matches[]=[$town,$l];}
    if(count($matches)!==1)continue;[$town,$l]=$matches[0];
    $detail=$street.', '.$cp.' '.$l;$key=substr(hash('sha256',location_norm($town.' '.$detail)),0,24);
    $duplicate=false;foreach($company['sites']??[] as $sid=>$site){
     if((string)$sid===$key||location_norm((string)($site['address']??$site['detail']??''))===location_norm($street)||location_norm((string)($site['detail']??''))===location_norm($detail)){$duplicate=true;break;}
    }
    if($duplicate||isset($out[$key]))continue;
    $out[$key]=['name'=>$label,'detail'=>$detail,'address'=>$street,'municipality'=>$town,'locality'=>$l,'postal_code'=>$cp,'web'=>$url,'location_source'=>$url,'email'=>'','phone'=>'','map'=>'','route'=>''];
   }
  }
 }
 return $out;
}
function cs_review_results(array &$d,string $dir):string{
 require_admin();$cid=$d['settings']['active'];editable($d,$cid);
 if(field('confirm')!=='yes')fail('Confirme la revisión de los resultados.');
 $requested=field('job');$job=field('archived')==='yes'?cs_history_read($dir,$requested):cs_job_load($dir);if(!$job||$job['id']!==$requested)fail('La investigación ha cambiado.',409);
 $ids=$_POST['result_ids']??[];if(!is_array($ids)||count($ids)<1||count($ids)>50)fail('Seleccione entre 1 y 50 empresas.');
 foreach($ids as $id)if(!is_string($id)||!isset($job['items'][$id]))fail('Empresa no válida.');
 $mode=field('decision');if(!in_array($mode,['evidence','accept','sites'],true))fail('Decisión no válida.');
 $linked=0;$accepted=0;$sites=0;$sites=0;
 foreach(array_unique($ids) as $id){
  $item=$job['items'][$id];if(!isset($d['companies'][$id])||!company_active($d,$id)||!in_array($item['state'],['processed','partial'],true))continue;
  $p=&$d['companies'][$id];if(($p['website']??'')!==$item['url']){unset($p);continue;}
  foreach($item['result']['result']['pages']??[] as $url=>$page){
   if(cs_same_host_url($item['url'],$url)===null)continue;
   $ref=hash('sha256',$job['id'].'|'.$id.'|'.$url);
   ps_link_evidence($p,'corporate',$ref,['name'=>$p['name'],'url'=>$url,'contacts'=>$page,'investigated_at'=>date(DATE_ATOM,$item['finished']??time())]);$linked++;
  }
  $locationChanged=false;
  if($mode==='accept')foreach(cs_enrichment_proposals($p,$item) as $k=>$proposal){
   $p[$k]=$proposal['value'];if(in_array($k,['municipality','locality','postal_code'],true))$locationChanged=true;$p['public_source_field_history'][]=['field'=>$k,'value'=>$proposal['value'],'reference'=>$job['id'],'url'=>$proposal['sources'][0],'sources'=>$proposal['sources'],'accepted_at'=>date(DATE_ATOM)];$accepted++;
  }
  if($mode==='sites')foreach(cs_site_proposals($p,$item) as $sid=>$site){if(!isset($p['sites'][$sid])){$p['sites'][$sid]=$site;$sites++;}}
  if($locationChanged)$p=company_location_update($p,array_intersect_key($p,array_flip(['municipality','locality','postal_code'])));
  if($mode==='sites')foreach(cs_site_proposals($p,$item) as $key=>$site){$p['sites'][$key]=$site;$sites++;}
  audit($d,'Revisión de investigación corporativa',$cid,$id);unset($p);
 }
 flash($linked.' referencias procesadas y '.$accepted.' campos completados y '.$sites.' centros incorporados. No se han sobrescrito datos.');return '?v=public_sources';
}

function cs_job_archive(string $dir,array $job):void{
 if(($job['state']??'')!=='completed'||!preg_match('/^[a-f0-9]{32}$/D',$job['id']??''))throw new RuntimeException('Solo se pueden archivar investigaciones completadas.');
 $folder=$dir.'/corporate-history';
 if(is_link($folder)||(!is_dir($folder)&&!mkdir($folder,0700)&&!is_dir($folder)))throw new RuntimeException('Historial no disponible.');
 $path=$folder.'/'.$job['id'].'.json';$tmp=tempnam($folder,'.history-');
 if($tmp===false)throw new RuntimeException('No se pudo preparar el archivo.');
 try{
  $raw=json_encode($job,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
  if(!chmod($tmp,0600)||file_put_contents($tmp,$raw)!==strlen($raw)||!rename($tmp,$path))throw new RuntimeException('No se pudo archivar.');
 }finally{if(is_file($tmp))unlink($tmp);}
}
function cs_job_retry(array $companies,array $job):array{
 $ids=[];foreach($job['items'] as $id=>$item)if(in_array($item['state'],['failed','partial'],true))$ids[]=(string)$id;
 $new=cs_queue_new($companies,$ids,true);if(!$new['items'])throw new RuntimeException('No hay investigaciones fallidas o parciales compatibles.');
 $new['previous_job']=$job['id'];return $new;
}

function cs_history_read(string $dir,string $id):?array{
 if(!preg_match('/^[a-f0-9]{32}$/D',$id))return null;
 $folder=$dir.'/corporate-history';$path=$folder.'/'.$id.'.json';
 if(is_link($folder)||is_link($path)||!is_file($path))return null;
 try{$job=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
  return is_array($job)&&($job['id']??'')===$id&&($job['state']??'')==='completed'&&is_array($job['items']??null)?$job:null;
 }catch(Throwable $e){return null;}
}
function cs_history_ui(array $d,string $dir):void{
 require_admin();
 $folder=$dir.'/corporate-history';if(is_link($folder)||!is_dir($folder))return;
 $files=glob($folder.'/*.json')?:[];usort($files,fn($a,$b)=>(filemtime($b)?:0)<=>(filemtime($a)?:0));
 echo '<section class="card"><h2>Historial de investigaciones corporativas</h2>';
 $id=$_GET['corporate_history']??'';$job=is_string($id)&&$id!==''?cs_history_read($dir,$id):null;
 if($job){
  echo '<p><a href="?v=public_sources">Volver a la lista de investigaciones</a></p><h3>Investigación '.h(date('d/m/Y H:i',$job['created']??0)).'</h3>';
  $counts=cs_queue_counts($job);echo '<p>'.h(array_sum($counts)).' empresas · '.h($counts['processed']).' completas · '.h($counts['partial']).' parciales · '.h($counts['failed']).' fallidas</p>';
  $edit=empty($d['courses'][$d['settings']['active']]['closed']);
  if($edit){form_start('cs_review_results',['job'=>$id,'archived'=>'yes']);echo '<button type="button" class="secondary" data-ps-select="all">Marcar página</button> <button type="button" class="secondary" data-ps-select="none">Desmarcar</button>';}
  $page=max(1,(int)($_GET['history_page']??1));
  foreach(array_slice($job['items'],($page-1)*50,50,true) as $mid=>$item){
   echo '<details><summary>'.h($d['companies'][$mid]['name']??$mid).' · '.h($item['state']).'</summary>';
   if($edit&&isset($d['companies'][$mid])&&in_array($item['state'],['processed','partial'],true))echo '<label><input type="checkbox" name="result_ids[]" value="'.h($mid).'"> Seleccionar resultados</label>';
   foreach($item['result']['result']['pages']??[] as $url=>$data)echo '<h4>'.h($url).'</h4><pre>'.h(json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)).'</pre>';
   foreach($item['result']['result']['errors']??[] as $url=>$error)echo '<p>'.h($url).' · '.h($error).'</p>';
   foreach(cs_enrichment_proposals($d['companies'][$mid]??[],$item) as $k=>$v)echo '<p>Propuesta '.h($k).': '.h($v['value']).'</p>';
   foreach(cs_site_proposals($d['companies'][$mid]??[],$item) as $site)echo '<p>Centro propuesto: '.h($site['name'].' · '.$site['detail']).'</p>';
   echo '</details>';
  }
  if($edit){select_field('decision','Decisión',['evidence'=>'Guardar evidencias','accept'=>'Completar campos inequívocos','sites'=>'Incorporar centros revisados sin asignar plazas']);echo '<label><input type="checkbox" name="confirm" value="yes" required> He revisado los resultados y su vigencia.</label>';end_form('Aplicar resultados archivados');}
  $base='?v=public_sources&amp;corporate_history='.h($id).'&amp;history_page=';
  if($page>1)echo '<a href="'.$base.($page-1).'">Anterior</a> ';
  if(count($job['items'])>$page*50)echo '<a href="'.$base.($page+1).'">Siguiente</a>';
 }else{
  $page=max(1,(int)($_GET['history_list_page']??1));
  foreach(array_slice($files,($page-1)*25,25) as $file){
   $key=basename($file,'.json');$old=cs_history_read($dir,$key);if(!$old)continue;
   $counts=cs_queue_counts($old);echo '<p><a href="?v=public_sources&amp;corporate_history='.h($key).'">'.h(date('d/m/Y H:i',$old['created']??0)).'</a> · '.h(array_sum($counts)).' empresas · '.h($counts['failed']).' fallidas</p>';
  }
  if(!$files)echo '<p>No hay investigaciones archivadas.</p>';
  if($page>1)echo '<a href="?v=public_sources&amp;history_list_page='.($page-1).'">Anterior</a> ';
  if(count($files)>$page*25)echo '<a href="?v=public_sources&amp;history_list_page='.($page+1).'">Siguiente</a>';
 }
 echo '</section>';
}
