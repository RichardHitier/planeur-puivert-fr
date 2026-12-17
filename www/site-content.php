<?php
if(!defined('PUIVERT_INTERNAL_API')){http_response_code(404);exit;}
// Synchronisation fichiers <-> éditeur (0.4.48) : ces valeurs éditeur ont été recopiées dans les fichiers
// (ou visent des champs supprimés / remplacés). On les retire tant qu'elles n'ont pas été re-modifiées depuis.
function ppqSyncContent($values){
 static $synced=[
  'v-tarifs-158-t0'=>'9,5 €',
  'v-tarifs-159-t0'=>'9,5 €',
  'v-accueil-10-t0'=>'Vol d\'initiation · 10 à 30 min · 100 €',
  'v-accueil-5-color'=>'#ffffff',
  'v-accueil-48-t0'=>'+100',
  'v-club-18-t0'=>'+100',
  'v-accueil-5-t0'=>'Voler sans moteur, au-dessus de l\'Aude',
  'footer-3-t0'=>'Association loi 1901',
  'v-tarifs-89-t0'=>'Tarifs cellule et moteur distincts.',
  'v-photos-13-t0'=>'Crédits photos : Amandine Foutrier, Daniel Jung, Arthur Zalkind, Vincent Bouygues, Franck Pechabadens.',
  'gateSection-5-t0'=>'Manuels de vol, nouvelles procédures, cours et compte-rendus de sécurité. Réservé aux membres du club.',
  'v-reservation-7-t0'=>' par personne · 10 à 30 min de vol',
  'v-initiation-9-color'=>'#176a9c',
  'v-initiation-9-t0'=>'Vol d\'initiation',
  'v-initiation-50-t0'=>'100 € pour 10 à 30 minutes dans le ciel.',
  'v-initiation-13-t0'=>'10 à 30 minutes de vol'
 ];
 foreach($synced as $k=>$v)if(array_key_exists($k,$values)&&$values[$k]===$v)unset($values[$k]);
 return $values;
}
// Correct legacy webmaster overrides for the three affected price fields only.
function ppqPackPriceContent($values){
 $values=ppqSyncContent($values);
 foreach(['v-accueil-72','v-rejoindre-12','v-rejoindre-24'] as $k){
  if(isset($values[$k])&&is_string($values[$k]))$values[$k]=preg_replace('/(?<!\d)200(?!\d)/u','235',$values[$k]);
 }
 return $values;
}
// Invoked by api.php with the existing transaction and authenticated user.
function siteContentActions(&$db,$a,$u,$admin){
 if($a==='site_content')return ['revision'=>(int)($db['site_content_revision']??0),'values'=>(object)ppqPackPriceContent($db['site_content']??[])];
 if($a==='site_create_webmaster'){
  if(!$admin)bad('Accès réservé aux administrateurs',403);
  foreach($db['users'] as $m)if(!empty($m['is_superadmin']))bad('Un super administrateur existe déjà.',409);
  if(!password_verify(val('current_password',72),$u['hash']))bad('Mot de passe administrateur incorrect',403);
  $name=val('username',100);if(!preg_match('/^[a-zA-Z0-9._@+-]{3,100}$/D',$name))bad('Identifiant invalide');
  foreach($db['users'] as $m)if(strcasecmp($m['username'],$name)===0||strcasecmp($m['email']??'', $name)===0)bad('Identifiant déjà utilisé');
  $db['users'][]=['id'=>nextid($db,'users'),'username'=>$name,'hash'=>passwd('password'),'roles'=>[],'is_admin'=>true,'is_superadmin'=>true,'active'=>1];
  return ['ok'=>true];
 }
 if(!$admin||empty($u['is_superadmin']))bad('Accès réservé au super administrateur',403);
 if($a!=='site_publish')bad('Action inconnue',404);
 $revision=filter_var($_POST['revision']??null,FILTER_VALIDATE_INT);if($revision===false||$revision!==(int)($db['site_content_revision']??0))bad('Le site a changé. Rechargez l’éditeur avant de publier.',409);
 $changes=json_decode(val('changes',12000000),true);if(!is_array($changes)||count($changes)>600)bad('Modifications invalides');
 $fields=json_decode(file_get_contents(__DIR__.'/site-fields.json'),true,512,JSON_THROW_ON_ERROR);$values=$db['site_content']??[];
 foreach($changes as $k=>$v){if(!is_string($k)||!isset($fields[$k]))bad('Champ inconnu');if($v===null){unset($values[$k]);continue;}if(!is_string($v))bad('Contenu invalide');
  if($fields[$k]==='text'){if(strlen($v)>12000||trim($v)==='')bad('Texte vide ou trop long');}
  elseif($fields[$k]==='color'){if(!preg_match('/^#[0-9a-fA-F]{6}$/D',$v))bad('Couleur invalide');}
  else{if(strlen($v)>1000000||!preg_match('/^data:image\/(jpeg|png|webp);base64,([A-Za-z0-9+\/=]+)$/D',$v,$m))bad('Image invalide ou trop volumineuse');$bytes=base64_decode($m[2],true);$info=$bytes===false?false:@getimagesizefromstring($bytes);if(!$info||$info['mime']!=='image/'.$m[1]||$info[0]>3000||$info[1]>3000)bad('Format ou dimensions d’image invalides');}
  $values[$k]=$v;
 }
 $values=ppqPackPriceContent($values);
 if(strlen(json_encode($values,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))>12000000)bad('Limite de stockage des images atteinte');
 $db['site_content']=$values;$db['site_content_revision']=$revision+1;return ['revision'=>$revision+1,'values'=>(object)$values];
}
