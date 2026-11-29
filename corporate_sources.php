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
function cs_fetch(string $url):string{
 [$host,$url]=cs_target($url);$ips=gethostbynamel($host);
 if(!$ips)throw new RuntimeException('No se pudo resolver el dominio.');
 foreach($ips as $ip)if(!cs_public_ip($ip))throw new RuntimeException('Destino de red no autorizado.');
 $ch=curl_init($url);$body='';
 try{
 curl_setopt_array($ch,[CURLOPT_RESOLVE=>[$host.':443:'.$ips[0]],CURLOPT_IPRESOLVE=>CURL_IPRESOLVE_V4,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROXY=>'',CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>10,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_USERAGENT=>'DualFP corporate contact review',CURLOPT_HTTPHEADER=>['Accept: text/html'],CURLOPT_WRITEFUNCTION=>function($ch,$chunk)use(&$body){if(strlen($body)+strlen($chunk)>524288)return 0;$body.=$chunk;return strlen($chunk);}]);
 if(curl_exec($ch)===false||curl_getinfo($ch,CURLINFO_RESPONSE_CODE)!==200||!str_starts_with(strtolower((string)curl_getinfo($ch,CURLINFO_CONTENT_TYPE)),'text/html'))throw new RuntimeException('No se pudo consultar una página HTML válida.');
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
  try{$html=$fetch($page);$contacts=cs_extract($html);$pages[$page]=$contacts;
   if($page===$url)$queue=cs_discover($url,$html);
  }catch(RuntimeException|InvalidArgumentException $e){$errors[$page]='Consulta no completada';}
 }
 return ['pages'=>$pages,'errors'=>$errors];
}
