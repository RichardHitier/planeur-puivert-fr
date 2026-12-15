<?php
// Personal read-only calendar. Loaded by api.php, never a standalone endpoint.
if(!defined('PUIVERT_CC_API')){http_response_code(404);exit;}
function ppqCalendarToken(&$db,$u,$rotate=false){
 if(!ccActive($u))bad('Compte indisponible',403);
 $i=idx($db['users'],$u['id']);
 if($rotate||empty($db['users'][$i]['calendar_token']))$db['users'][$i]['calendar_token']=bin2hex(random_bytes(32));
 return ['token'=>$db['users'][$i]['calendar_token']];
}
function ppqIcsEscape($v){return str_replace(["\\","\r\n","\r","\n",';',','],["\\\\","\\n","\\n","\\n","\\;","\\,"],(string)$v);}
function ppqIcsFold($s){$out='';while(strlen($s)>75){$n=75;while((ord($s[$n])&192)===128)$n--;$out.=substr($s,0,$n)."\r\n";$s=' '.substr($s,$n);}return $out.$s;}
function ppqCalendarBuild($db,$u){
 $mid=(int)$u['id'];$from=date('Y-m-d',strtotime('-1 year'));$to=date('Y-m-d',strtotime('+2 years'));$dates=[];$events=[];
 $range=function($start,$end)use(&$dates,$from,$to){if(!is_string($start)||!is_string($end)||!dateok($start)||!dateok($end))return;for($d=max($start,$from);$d<=min($end,$to);$d=date('Y-m-d',strtotime($d.' +1 day')))$dates[$d]=true;};
 foreach($db['stage_requests']??[] as $r)if((int)$r['member_id']===$mid&&stageStatus($db,$r)==='approved')$range($r['start'],$r['end']);
 foreach($db['roomStays']??[] as $r)if((int)$r['member_id']===$mid)$range($r['start'],date('Y-m-d',strtotime($r['end'].' -1 day')));
 foreach($db['cc_events']??[] as $e)foreach($e['signups']??[] as $d=>$ids)if(in_array($mid,array_map('intval',$ids),true))$range($d,$d);
 foreach($db['reservations']??[] as $r){$p=$r['planning']??[];if(pilot($u)&&(int)($p['pilot_id']??0)===$mid&&($r['statut']??'')!=='Annulé'&&($r['paiement']??'')!=='Remboursé'&&isset($p['date']))$range($p['date'],$p['date']);}
 $labels=['eleve'=>'Élève','eleve_solo'=>'Élève solo','pilote_brevete'=>'Pilote breveté','instructeur'=>'Instructeur','treuilleur'=>'Treuilleur','pilote_vi'=>'Pilote VI','remorqueur'=>'Pilote remorqueur','responsable_plateforme'=>'Responsable plateforme','moniteur_simulateur'=>'Moniteur simulateur'];
 $add=function($d,$uid,$title,$details=[])use(&$events){
  $event=['BEGIN:VEVENT','UID:'.$uid.'@planeurs-puivert','DTSTAMP:'.gmdate('Ymd\THis\Z'),'DTSTART;VALUE=DATE:'.str_replace('-','',$d),'DTEND;VALUE=DATE:'.date('Ymd',strtotime($d.' +1 day')),'SUMMARY:'.ppqIcsEscape($title)];
  if($details)$event[]='DESCRIPTION:'.ppqIcsEscape(implode("\n",array_unique($details)));
  $event[]='END:VEVENT';$events[]=$event;
 };
 ksort($dates);
 foreach(array_keys($dates) as $d){
  $rows=ccRows($db,$d)[$mid]??[];$p=ccDayPerson($db,$d,$u,$rows);$parts=[];
  foreach($p['roles'] as $role)$parts[]=$labels[$role]??$role;
  if($p['lunch'])$parts[]='Repas du midi';if($p['dinner'])$parts[]='Repas du soir';if($p['night'])$parts[]='Nuitée';
  if($p['stage']||$p['present']||$parts)$add($d,'ppq-'.$mid.'-'.$d,$p['stage']?'Stage Puivert':'Journée planeur',$parts);
  foreach($db['cc_events']??[] as $e)if(in_array($mid,array_map('intval',$e['signups'][$d]??[]),true))$add($d,'ppq-'.$mid.'-'.$d.'-event-'.hash('sha256',(string)$e['id']),(string)$e['title']);
 }
 $lines=['BEGIN:VCALENDAR','VERSION:2.0','PRODID:-//Planeurs de Puivert//Clic Clac//FR','CALSCALE:GREGORIAN','METHOD:PUBLISH','X-WR-CALNAME:Les Planeurs de Puivert','X-WR-TIMEZONE:Europe/Paris','REFRESH-INTERVAL;VALUE=DURATION:PT1H'];foreach($events as $e)$lines=array_merge($lines,$e);$lines[]='END:VCALENDAR';return implode("\r\n",array_map('ppqIcsFold',$lines))."\r\n";
}
function ppqCalendarRead($db){$token=$_GET['token']??'';if(!is_string($token)||!preg_match('/^[a-f0-9]{64}$/D',$token))bad('Calendrier introuvable',404);foreach($db['users'] as $u)if(ccActive($u)&&!empty($u['calendar_token'])&&hash_equals($u['calendar_token'],$token))return ppqCalendarBuild($db,$u);bad('Calendrier introuvable',404);}
