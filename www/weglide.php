<?php
declare(strict_types=1);
ini_set('display_errors','0');
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=60');
function respond(array $data,int $status=200): never {http_response_code($status);echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit;}
function flightDuration(array $r): ?int { $v=$r['duration']??$r['flight_duration']??null; if(is_numeric($v)&&$v>=0)return (int)$v; if(is_string($v)&&preg_match('/^(\d+):(\d{2}):(\d{2})$/D',$v,$m))return (int)$m[1]*3600+(int)$m[2]*60+(int)$m[3]; $a=$r['takeoff_time']??$r['takeoff']??null;$b=$r['landing_time']??$r['landing']??null;if(is_string($a)&&is_string($b)){ $x=strtotime($a);$y=strtotime($b);if($x!==false&&$y!==false&&$y>=$x)return $y-$x;}return null;}
$key=trim((string)(getenv('WEGLIDE_API_KEY') ?: ''));
// Resolve relative to the deployed web root, not PHP's potentially different HOME.
$dir=dirname(__DIR__).'/.puivert-weglide';
$private=dirname(__DIR__).'/prive';
if(!$key && is_readable($private.'/weglide-key.txt')) $key=trim((string)file_get_contents($private.'/weglide-key.txt'));
if(!$key && is_readable($dir.'/key.txt')) $key=trim((string)file_get_contents($dir.'/key.txt'));
$home=getenv('HOME');
if(!$key && $home && is_readable($home.'/.puivert-weglide/key.txt')) $key=trim((string)file_get_contents($home.'/.puivert-weglide/key.txt'));
if(!preg_match('/^wg_[a-zA-Z0-9]+$/D',$key)) respond(['error'=>'Clé WeGlide absente ou format invalide.'],503);
if(!is_dir($dir) && !@mkdir($dir,0700,true)) respond(['error'=>'Dossier de cache WeGlide inaccessible.'],503);
$lock=@fopen($dir.'/cache.lock','c+');
if(!$lock || !flock($lock,LOCK_EX)) respond(['error'=>'Cache indisponible'],503);
$file=$dir.'/flights-v2.json';$old=is_file($file)?json_decode((string)file_get_contents($file),true):null;
if(is_array($old)&&time()-($old['updated']??0)<3600) respond($old);
$attempt=$dir.'/last-attempt-v3';
if(is_file($attempt)&&time()-(int)file_get_contents($attempt)<60){if(is_array($old)) respond($old+['stale'=>true]);respond(['error'=>'WeGlide temporairement indisponible'],503);}
file_put_contents($attempt,(string)time(),LOCK_EX);
try {
 $url='https://api.weglide.org/v1/flight?club_id_in=1613&order_by=-distance&limit=10';
 $headers=['X-API-Key: '.$key,'Accept: application/json'];$status=0;
 if(function_exists('curl_init')){
  $ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_HTTPHEADER=>$headers]);
  $raw=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
 }elseif(filter_var(ini_get('allow_url_fopen'),FILTER_VALIDATE_BOOLEAN)){
  $ctx=stream_context_create(['http'=>['header'=>implode("\r\n",$headers),'timeout'=>15,'ignore_errors'=>true,'follow_location'=>0],'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]);
  $raw=@file_get_contents($url,false,$ctx,0,5000000);
  foreach($http_response_header??[] as $h)if(preg_match('~^HTTP/[^ ]+ ([0-9]{3})~',$h,$m))$status=(int)$m[1];
 }else throw new RuntimeException('HTTPS transport unavailable');
 if($status!==200||!is_string($raw)) throw new RuntimeException('HTTP '.$status);
 $data=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
 $rows=$data['flights']??$data['items']??$data['results']??$data['data']??$data;
 if(!is_array($rows)||!array_is_list($rows)) throw new RuntimeException('Unexpected response');
 $out=[];foreach($rows as $r){if(!is_array($r)||!ctype_digit((string)($r['id']??'')))continue;if(isset($r['club']['id']) && (int)$r['club']['id']!==1613)continue;
 $d=$r['contest']['distance']??$r['distance']??null;
 // Keep API order; the official embedded widget displays the authoritative distance and units.
 $out[]=['id'=>(int)$r['id'],'pilot'=>(string)($r['user']['name']??''),'date'=>(string)($r['scoring_date']??$r['date']??''),'aircraft'=>(string)($r['aircraft']['name']??''),'distance_raw'=>is_numeric($d)?(float)$d:null,'distance_km'=>is_numeric($d)?(float)$d:null,'duration_seconds'=>flightDuration($r)];}
 if(count($rows)>0 && !$out) throw new RuntimeException('No valid flight IDs');
 $out=array_slice($out,0,10);$payload=['updated'=>time(),'flights'=>$out];
 $tmp=$file.'.tmp';if(file_put_contents($tmp,json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))===false||!rename($tmp,$file))throw new RuntimeException('Cache write failed');respond($payload);
} catch(Throwable $e){error_log('Puivert WeGlide: '.$e->getMessage());if(is_array($old))respond($old+['stale'=>true]); $msg=match($e->getMessage()){'HTTP 401','HTTP 403'=>'Clé API refusée par WeGlide.','HTTP 429'=>'Limite de requêtes WeGlide atteinte.','HTTP 0','HTTPS transport unavailable'=>'Connexion HTTPS à WeGlide impossible.','Unexpected response','No valid flight IDs'=>'Réponse WeGlide inattendue.','Cache write failed'=>'Cache WeGlide non accessible en écriture.',default=>'Classement WeGlide temporairement indisponible.'};respond(['error'=>$msg],503);}
