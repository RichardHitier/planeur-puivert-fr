<?php
if(!defined('PUIVERT_INTERNAL_API')){http_response_code(404);exit;}
function stageMailEligible($m){return (!empty($m['is_admin'])||($m['access_stages']??true))&&!empty($m['active'])&&empty($m['demo_stage_member'])&&empty($m['pending_approval'])&&empty($m['pack_invite_pending'])&&filter_var($m['email']??'',FILTER_VALIDATE_EMAIL);}
function stageMailReal($s){return $s&&empty($s['club_day'])&&empty($s['demo_christmas']);}
function stageMailJobs($before,$db,$a){
 $jobs=[];
 if(in_array($a,['stage_create','stage_toggle'],true)){
  foreach($db['stages'] as $s){$old=findrow($before['stages']??[],$s['id']);if(!stageMailReal($s)||empty($s['open'])||!empty($old['open'])||$s['end']<date('Y-m-d'))continue;$seen=[];foreach($db['users'] as $m){if(!stageMailEligible($m))continue;$email=strtolower($m['email']);if(isset($seen[$email]))continue;$seen[$email]=true;$jobs[]=['kind'=>'open','member'=>$m,'stage'=>$s];}}
 }
 if(in_array($a,['stage_request','stage_assign'],true)){
  $groups=[];foreach($db['stage_requests']??[] as $r){$s=findrow($db['stages'],$r['stage_id']);if(!stageMailReal($s)||stageStatus($db,$r)!=='approved')continue;$old=findrow($before['stage_requests']??[],$r['id']);if($old&&stageStatus($before,$old)==='approved'&&$old['start']===$r['start']&&$old['end']===$r['end'])continue;$m=findrow($db['users'],$r['member_id']);if(!stageMailEligible($m))continue;$k=$r['stage_id'].':'.$r['member_id'];$groups[$k]??=['kind'=>'approved','member'=>$m,'stage'=>$s,'periods'=>[]];$groups[$k]['periods'][]=[$r['start'],$r['end']];}foreach($groups as $j)$jobs[]=$j;
 }return $jobs;
}
function stageMailSend($j){
 $m=$j['member'];$s=$j['stage'];$url=ppqSiteUrl().'/#membres';$fmt=fn($d)=>(new DateTimeImmutable($d))->format('d/m/Y');$e=fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
 if($j['kind']==='open'){$subject='Ouverture des inscriptions – '.$s['title'];$paras=['Bonjour à tous,','Les inscriptions au stage '.$s['title'].', qui se déroulera du '.$fmt($s['start']).' au '.$fmt($s['end']).', sont ouvertes.','Vous pouvez dès à présent renseigner vos dates de présence ainsi que vos besoins en repas et en hébergement depuis votre espace membre.','À bientôt sur la plateforme !'];}else{$subject='Confirmation de votre inscription – '.$s['title'];$dates=[];foreach($j['periods'] as [$start,$end])$dates[]=$start===$end?$fmt($start):'Du '.$fmt($start).' au '.$fmt($end);$paras=['Bonjour '.($m['prenom']?:$m['username']).',','Tes dates de présence pour le stage '.$s['title'].' ont été validées.',"Dates retenues :\n".implode("\n",$dates),'Tu peux retrouver le détail de ton inscription, de tes repas et de tes nuitées dans ton espace membre.','À bientôt à Puivert !'];}
 $plain=implode("\n\n",$paras)."\n\nLes Planeurs de Puivert\n\nAccéder à mon espace membre : $url";
 $html='<html lang="fr"><body style="background:#fff;color:#222;font:16px Arial,sans-serif"><table role="presentation" style="width:100%;max-width:600px;margin:auto"><tr><td style="padding:24px"><img src="'.ppqSiteUrl().'/logo-mail.png" width="120" alt="Les Planeurs de Puivert" style="display:block;margin-bottom:24px">';foreach($paras as $p)$html.='<p style="line-height:1.55;margin:0 0 16px">'.nl2br($e($p)).'</p>';$html.='<p>Les Planeurs de Puivert</p><p><a href="'.$url.'" style="display:inline-block;background:#176a9c;color:#fff;padding:12px 18px;border-radius:5px;text-decoration:none">Accéder à mon espace membre</a></p></td></tr></table></body></html>';
 $b='ppq_'.bin2hex(random_bytes(16));$body='--'.$b."\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($plain)).'--'.$b."\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($html)).'--'.$b."--\r\n";
 try{return ppqMail($m['email'],'=?UTF-8?B?'.base64_encode($subject).'?=',$body,['From'=>'Les Planeurs de Puivert <'.ppqMailAddress().'>','Reply-To'=>ppqMailAddress(),'MIME-Version'=>'1.0','Content-Type'=>'multipart/alternative; boundary="'.$b.'"']);}catch(Throwable $ex){return false;}
}
