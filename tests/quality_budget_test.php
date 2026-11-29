<?php
declare(strict_types=1);
require dirname(__DIR__).'/lib.php';
require dirname(__DIR__).'/imports.php';
define('FPDUAL_ENTRY',true);
require dirname(__DIR__).'/panels.php';
function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "OK $label\n";}
$d=[];$owner='admin';$day='2026-11-29';
check(aq_budget_limit($d,$owner)===10,'default daily limit');
$d['directory_quality_limits'][$owner]=0;check(aq_budget_limit($d,$owner)===0,'disable API');
$d['directory_quality_limits'][$owner]=500;check(aq_budget_limit($d,$owner)===100,'upper bound');
$b=aq_budget_state($d,$owner,$day);check($b['requests']===0&&$b['empty_streak']===0,'initial state');
$b['requests']=1;$b=aq_budget_record($b,['input_tokens'=>100,'output_tokens'=>50,'total_tokens'=>150],false);
check($b['requests']===1&&$b['total_tokens']===150&&$b['empty_streak']===1,'record usage and no useful results');
$b=aq_budget_record($b,[],false);check($b['unknown_usage']===1&&$b['empty_streak']===2,'unknown usage counted separately');
$b=aq_budget_record($b,[],false);check($b['empty_streak']===3,'three unproductive attempts');
$b=aq_budget_record($b,['total_tokens'=>20],true);check($b['empty_streak']===0&&$b['total_tokens']===170,'productive search resets streak only');
$d['directory_quality_budget'][$owner]=$b;check(aq_budget_state($d,$owner,$day)===$b,'persistent daily state');
check(aq_budget_state($d,$owner,'2026-11-30')['requests']===0,'new day resets counters');
check(aq_budget_state($d,'another',$day)['requests']===0,'separate owners');

$before=['name'=>'Empresa Ejemplo SL','municipality'=>'','phone'=>'','nif'=>'B12345678'];
check(aq_identity_compatible(aq_identity_values($before),$before+['website'=>'https://example.org']),'Add website without invalidating identity');
$after=array_replace($before,['municipality'=>'Adeje','phone'=>'922123456']);
check(aq_identity_compatible(aq_identity_values($before),$after),'Fill empty municipality and phone');
check(!aq_identity_compatible(aq_identity_values($before),array_replace($before,['nif'=>'B87654321'])),'Reject contradictory NIF');
check(!aq_identity_compatible(aq_identity_values($before),array_replace($before,['name'=>'Otra empresa'])),'Reject contradictory company name');
check(aq_identity_compatible(aq_identity_values($after),array_replace($after,['phone'=>'+34 922 123 456'])),'Accept equivalent phone formatting');
check(!aq_identity_compatible([], $after),'Do not trust missing historic identity');
