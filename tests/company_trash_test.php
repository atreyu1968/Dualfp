<?php
declare(strict_types=1);
require dirname(__DIR__).'/lib.php';
define('FPDUAL_ENTRY',true);
require dirname(__DIR__).'/panels.php';
function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "OK $label\n";}
$id='empresa1';$cid='2026-2027';$lid=$id.'~grupo';
$d=['companies'=>[$id=>['name'=>'Empresa ficticia','directory_state'=>'trash']],'links'=>[$cid=>[$lid=>['status'=>'Contactada','requested'=>2,'confirmed'=>0,'history'=>[['note'=>'Primer contacto']]]]]];
check(!company_active($d,$id),'Trash is hidden');
check(active_company_links($d,$cid)===[],'Trash collaborations hidden from operational lists');
check(company_trash_blockers($d,$id)===[],'Prospecting without protected references may be purged');
$x=$d;unset($x['companies'][$id]['directory_state']);check(company_active($x,$id),'Restored company visible');check(count(active_company_links($x,$cid))===1,'Restored link visible');check((bool)company_trash_blockers($x,$id),'Cannot purge active company');
$x=$d;$x['companies'][$id]['directory_state']='archive';check(!company_active($x,$id),'Archived company hidden');check((bool)company_trash_blockers($x,$id),'Cannot purge archived company');
$x=$d;$x['companies'][$id]['ever_assigned']=true;check((bool)company_trash_blockers($x,$id),'Historical assignment flag blocks');
$x=$d;$x['company_course_history'][$id]['2024-2025']=true;check((bool)company_trash_blockers($x,$id),'Historical course assignment blocks');
$x=$d;$x['students']['2025-2026']['student']=['company'=>$lid];check((bool)company_trash_blockers($x,$id),'Assigned student in another course blocks');
foreach(['student_trash','student_move_history','attendance','attendance_history','gd_tracking','gd_tracking_history','company_followup','docs','signature_requests','accounts','invites','interest_evidence','campaign_permissions','campaigns','inbox','internal_messages','contact_agenda','contact_agenda_history','placement_alternatives','campaign_reminders','directory_offers','migration_archive','annual_responses'] as $key){
 $x=$d;$x[$key]=['record'=>['company'=>$lid]];check((bool)company_trash_blockers($x,$id),'Protect linked '.$key);
}
echo "All trash eligibility checks completed.\n";
