<?php
if(!defined('PUIVERT_DIRECTORY_API')){http_response_code(404);exit;}
function directoryEligible($u){return !empty($u['active'])&&empty($u['pending_approval'])&&empty($u['demo_stage_member'])&&empty($u['pack_invite_pending'])&&(!empty($u['is_admin'])||($u['access_directory']??true));}
function directoryProfile($u){$p=$u['directory']??[];$new=!isset($u['directory']);return ['visible'=>$new||!empty($p['visible']),'show_phone'=>$new||!empty($p['show_phone']),'show_job'=>$new||!empty($p['show_job']),'show_photo'=>$new||!empty($p['show_photo']),'show_email'=>$new||!empty($p['show_email']),'job'=>(string)($p['job']??''),'photo'=>(string)($p['photo']??'')];}
function directoryActions(&$db,$a,$u){
 if(!directoryEligible($u))bad('Annuaire réservé aux membres actifs du club.',403);
 $i=idx($db['users'],$u['id']);
 if($a==='directory_save'){
  $p=directoryProfile($u);foreach(['visible','show_phone','show_job','show_photo','show_email'] as $k)$p[$k]=val($k,1)==='1';
  $p['job']=val('job',600,false);$op=val('photo_action',10);
  if($op==='remove')$p['photo']='';elseif($op==='replace'){
   $s=val('photo',180000);if(!preg_match('~^data:image/jpeg;base64,([A-Za-z0-9+/=]+)$~D',$s,$m))bad('Photo JPEG invalide.');
   $raw=base64_decode($m[1],true);$info=$raw===false?false:@getimagesizefromstring($raw);if(!$info||$info[2]!==IMAGETYPE_JPEG||$info[0]>480||$info[1]>480||strlen($raw)>130000)bad('Photo trop grande ou invalide.');$p['photo']='data:image/jpeg;base64,'.base64_encode($raw);
  }elseif($op!=='keep')bad('Action photo invalide.');
  $db['users'][$i]['directory']=$p;return ['ok'=>true];
 }
 if($a!=='directory_list')bad('Action inconnue',404);
 $rows=[];foreach($db['users'] as $m){if(!directoryEligible($m)||!isset($m['directory']))continue;$p=directoryProfile($m);if(!$p['visible'])continue;$rows[]=['id'=>$m['id'],'prenom'=>$m['prenom']??'','nom'=>$m['nom']??'','phone'=>$p['show_phone']?clubPhone($m):'','email'=>$p['show_email']?(string)($m['email']??''):'','job'=>$p['show_job']?$p['job']:'','photo'=>$p['show_photo']?$p['photo']:''];}
 usort($rows,fn($a,$b)=>strcasecmp($a['nom'].' '.$a['prenom'],$b['nom'].' '.$b['prenom']));return ['members'=>$rows,'profile'=>directoryProfile($u),'self'=>['prenom'=>$u['prenom']??'','nom'=>$u['nom']??'','phone'=>clubPhone($u),'email'=>(string)($u['email']??'')]];
}
