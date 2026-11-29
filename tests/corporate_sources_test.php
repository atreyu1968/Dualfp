<?php
declare(strict_types=1);
define('FPDUAL_ENTRY',true);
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
