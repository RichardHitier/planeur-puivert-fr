<?php
// CLI only. Stores private, consistent snapshots; never exposed through the web API.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
date_default_timezone_set('Europe/Paris');
umask(0077);
function backupWrite(string $file,string $data):void {
 if(file_put_contents($file,$data)!==strlen($data))throw new RuntimeException('Écriture incomplète : '.basename($file));
 chmod($file,0600);
}
function backupCsv(string $path,array $rows,array $cols):void {
 $fp=fopen($path,'xb');if(!$fp)throw new RuntimeException('Création CSV impossible');
 try{if(fwrite($fp,"\xEF\xBB\xBF")!==3)throw new RuntimeException('CSV incomplet');
 if(fputcsv($fp,$cols,';','"','')===false)throw new RuntimeException('CSV incomplet');
 foreach($rows as $row){$line=[];foreach($cols as $k){$v=$row[$k]??'';if(is_array($v)||is_object($v))$v=json_encode($v,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);elseif(is_bool($v))$v=$v?'1':'0';else $v=(string)$v;
 // Prevent CSV formula injection, including values with leading control characters.
 if(preg_match('/^[\s\x00-\x1F]*[=+@-]/u',$v)||preg_match('/^[\t\r\n]/',$v))$v="'".$v;$line[]=$v;}
 if(fputcsv($fp,$line,';','"','')===false)throw new RuntimeException('CSV incomplet');}
 if(!fflush($fp))throw new RuntimeException('CSV incomplet');}finally{fclose($fp);}chmod($path,0600);
}
function backupRemove(string $dir):void{foreach(new DirectoryIterator($dir) as $f){if($f->isDot())continue;if(!$f->isFile()||$f->isLink())throw new RuntimeException('Fichier de sauvegarde inattendu');if(!unlink($f->getPathname()))throw new RuntimeException('Nettoyage impossible');}if(!rmdir($dir))throw new RuntimeException('Nettoyage impossible');}
function backupSize(string $dir):int{$n=0;foreach(new DirectoryIterator($dir) as $f)if(!$f->isDot()&&$f->isFile()&&!$f->isLink())$n+=$f->getSize();return $n;}
function backupPrune(string $root,string $newest):void{
 $dirs=array_values(array_filter(glob($root.'/20*',GLOB_ONLYDIR)?:[],fn($p)=>!is_link($p)&&preg_match('/^\d{8}T\d{6}Z-[a-f0-9]{8}$/D',basename($p))&&is_file($p.'/manifest.json')));rsort($dirs,SORT_STRING);
 $daily=[];$kept=[];$total=0;$budget=30*1024*1024;
 foreach($dirs as $i=>$p){$day=substr(basename($p),0,8);$size=backupSize($p);$withinDay=strtotime(substr($day,0,4).'-'.substr($day,4,2).'-'.substr($day,6,2).' UTC')>=strtotime('-7 days midnight UTC');$want=$i<24||($withinDay&&!isset($daily[$day]));
 if($p===$newest||($want&&$total+$size<=$budget)){ $kept[]=$p;$daily[$day]=true;$total+=$size;}else backupRemove($p);}
 if($total>$budget)fwrite(STDERR,"Attention : la dernière sauvegarde dépasse 30 Mio. Vérifier le quota.\n");
}
// Track the first observed absence from the live library, independently of blob age.
// Never delete a blob referenced by any retained snapshot; fail closed on invalid manifests.
function backupPruneDocuments(string $root,array $live,int $now):void {
 $pool=$root.'/documents';if(!is_dir($pool))return;if(is_link($pool))throw new RuntimeException('Dossier documents invalide');
 $ledger=$root.'/.document-orphans.json';if(is_link($ledger))throw new RuntimeException('Registre documents invalide');
 $old=is_file($ledger)?json_decode(file_get_contents($ledger),true,512,JSON_THROW_ON_ERROR):[];if(!is_array($old))throw new RuntimeException('Registre documents invalide');
 $refs=$live;
 foreach(glob($root.'/20*',GLOB_ONLYDIR)?:[] as $dir){
  if(!preg_match('/^\d{8}T\d{6}Z-[a-f0-9]{8}$/D',basename($dir)))continue;
  if(is_link($dir)||!is_file($dir.'/manifest.json'))throw new RuntimeException('Sauvegarde non vérifiable : nettoyage documents suspendu');
  $m=json_decode(file_get_contents($dir.'/manifest.json'),true,512,JSON_THROW_ON_ERROR);
  if(!is_array($m)||!isset($m['files']['state.json.gz']))throw new RuntimeException('Manifeste invalide');
  // Older manifests without the document index are verified from their state.
  if(!array_key_exists('document_blobs',$m)){
   $compressed=file_get_contents($dir.'/state.json.gz');if($compressed===false||hash('sha256',$compressed)!==$m['files']['state.json.gz'])throw new RuntimeException('Sauvegarde non vérifiable');
   $raw=gzdecode($compressed);if($raw===false)throw new RuntimeException('Sauvegarde invalide');$state=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
   if(!is_array($state))throw new RuntimeException('Sauvegarde invalide');
   $m['document_blobs']=[];foreach($state['documents']??[] as $d)if(isset($d['storage']))$m['document_blobs']['documents/'.$d['storage'].'.bin']=$d['storage'];
  }
  if(!is_array($m['document_blobs']))throw new RuntimeException('Index documents invalide');
  foreach($m['document_blobs'] as $path=>$key){if(!is_string($key)||!preg_match('/^[a-f0-9]{64}$/D',$key)||$path!=='documents/'.$key.'.bin')throw new RuntimeException('Index documents invalide');$refs[$path]=$key;}
 }
 $next=[];$remove=[];
 foreach(new DirectoryIterator($pool) as $f){if($f->isDot()||$f->isLink()||!$f->isFile()||!preg_match('/^([a-f0-9]{64})\.bin$/D',$f->getFilename(),$match))continue;
  $key=$match[1];$path='documents/'.$key.'.bin';if(isset($live[$path]))continue;
  $first=$old[$key]??$now;if(!is_int($first)||$first<0||$first>$now)$first=$now;
  $next[$key]=$first;if($now-$first>=7*86400&&!isset($refs[$path]))$remove[$key]=$f->getPathname();
 }
 // Record absence atomically before deleting any file.
 $tmp=tempnam($root,'.orphans-');if($tmp===false)throw new RuntimeException('Registre documents impossible');
 try{backupWrite($tmp,json_encode($next,JSON_THROW_ON_ERROR));if(!rename($tmp,$ledger))throw new RuntimeException('Registre documents impossible');}finally{if(is_file($tmp))unlink($tmp);}
 foreach($remove as $path)if(!unlink($path))throw new RuntimeException('Nettoyage copie document impossible');
}
function backupRun(string $private):string{
 if(!is_dir($private))throw new RuntimeException('Dossier privé introuvable');
 $root=$private.'/backups';if(!is_dir($root)&&!mkdir($root,0700))throw new RuntimeException('Création du dossier impossible');if(is_link($root))throw new RuntimeException('Dossier de sauvegarde invalide');chmod($root,0700);
 $guard=fopen($root.'/.backup.lock','c');if(!$guard||!flock($guard,LOCK_EX|LOCK_NB))throw new RuntimeException('Sauvegarde déjà en cours');
 $tmp=null;
 try{
 $c=require $private.'/config.php';
 if(!empty($c['dsn'])){$pdo=new PDO($c['dsn'],$c['db_user'],$c['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$raw=$pdo->query('SELECT payload FROM puivert_state WHERE id=1')->fetchColumn();$pdo=null;}
 else{
 $lockPath=$private.'/state.lock';
 // A shared flock only requires read access on an existing local lock file.
 $lock=is_file($lockPath)?@fopen($lockPath,'rb'):@fopen($lockPath,'c');
 if(!$lock)throw new RuntimeException('Impossible d’ouvrir state.lock : vérifier les permissions du fichier et du dossier prive pour la tâche CLI');
 try{
 $acquired=false;
 for($attempt=0;$attempt<30;$attempt++){
  $wouldBlock=0;
  if(@flock($lock,LOCK_SH|LOCK_NB,$wouldBlock)){$acquired=true;break;}
  if(!$wouldBlock)throw new RuntimeException('Verrou state.lock refusé par PHP ou le système de fichiers');
  sleep(2);
 }
 if(!$acquired)throw new RuntimeException('state.lock occupé après 60 secondes ; sauvegarde reportée à la prochaine exécution');
 $raw=file_get_contents($private.'/state.json');
 }finally{if(!empty($acquired))flock($lock,LOCK_UN);fclose($lock);}
 }
 if(!is_string($raw)||$raw==='')throw new RuntimeException('Aucune donnée à sauvegarder. Ouvrez le site une première fois.');
 $db=json_decode($raw,true,512,JSON_THROW_ON_ERROR);if(!is_array($db)||!isset($db['users'],$db['reservations']))throw new RuntimeException('Données invalides');
 $name=gmdate('Ymd\THis\Z').'-'.bin2hex(random_bytes(4));$tmp=$root.'/.tmp-'.$name;if(!mkdir($tmp,0700))throw new RuntimeException('Création impossible');
 $compressed=gzencode($raw,6);if($compressed===false)throw new RuntimeException('Compression impossible');backupWrite($tmp.'/state.json.gz',$compressed);
 $users=[];foreach($db['users'] as $u)$users[$u['id']]=$u;
 $memberName=fn($id)=>trim(($users[$id]['prenom']??'').' '.($users[$id]['nom']??''))?:($users[$id]['username']??'');
 $vi=[];$planning=[];$deleted=[];
 foreach(['reservations','deleted_reservations'] as $kind)foreach($db[$kind]??[] as $r){$p=$r['planning']??[];$r['reference_bons']=implode(' / ',$r['voucher_codes']??[]);$r['date_planifiee']=$p['date']??'';$r['heure']=$p['time']??'';$r['duree']=$p['duration']??'';$r['pilote']=$memberName($p['pilot_id']??0);$r['pilote_id']=$p['pilot_id']??'';if($kind==='reservations'){$vi[]=$r;if($p)$planning[]=$r;}else $deleted[]=$r;}
 $viCols=['id','reference','reference_bons','created_at','prenom','nom','email','tel','nombre','poids','message','mode','paiement','payment_simulated','statut','availability_dates','date_planifiee','heure','duree','pilote_id','pilote'];
 backupCsv($tmp.'/vi.csv',$vi,$viCols);backupCsv($tmp.'/vi_supprimes.csv',$deleted,array_merge($viCols,['deleted_at','deleted_by']));backupCsv($tmp.'/planning_vi.csv',$planning,['reference','reference_bons','prenom','nom','nombre','date_planifiee','heure','duree','pilote_id','pilote','statut','paiement']);
 $memberRows=array_values($users);foreach($memberRows as &$m){if(!array_key_exists('tel',$m)){foreach(array_reverse($m['discovery_packs']??[]) as $p)if(!empty($p['tel'])){$m['tel']=$p['tel'];break;}}}unset($m);
 backupCsv($tmp.'/membres.csv',$memberRows,['id','username','prenom','nom','email','tel','roles','active','is_admin','is_superadmin','email_verified','pending_approval','discovery_packs']);
 $rides=$db['carpools']??[];foreach($rides as &$r){$r['conducteur']=$memberName($r['driver_id']);$r['passagers_noms']=array_map($memberName,$r['passengers']??[]);}unset($r);backupCsv($tmp.'/covoiturage.csv',$rides,['id','driver_id','conducteur','date','time','origin','destination','seats','passengers','passagers_noms','note']);
 $book=$db['blackbook']??[];foreach($book as &$e)$e['membre']=$memberName($e['member_id']);unset($e);backupCsv($tmp.'/carnet_noir.csv',$book,['id','member_id','membre','reason','detail','date','done_at']);
 backupCsv($tmp.'/stages.csv',$db['stages']??[],['id','title','start','end','description','open','club_day']);
 $presences=$db['stage_requests']??[];foreach($presences as &$r)$r['membre']=$memberName($r['member_id']??0);unset($r);
 // Keep every non-secret field in the stage requests, including actual meal keys.
 $cols=['id','stage_id','member_id','membre','start','end','status','lodging','stay_id'];foreach($presences as $r)foreach(array_keys($r) as $k)if(!in_array($k,$cols,true)&&preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D',$k))$cols[]=$k;
 backupCsv($tmp.'/planning_club_repas.csv',$presences,$cols);
 $stays=$db['roomStays']??[];foreach($stays as &$r)$r['membre']=$memberName($r['member_id']??0);unset($r);backupCsv($tmp.'/planning_chambres.csv',$stays,['id','room','member_id','membre','start','end','note']);
 $bills=$db['billing_invoices']??[];backupCsv($tmp.'/factures.csv',$bills,['id','number','member_id','name','email','date','from','to','total','paid_at','sent_at','items']);
 // Immutable document blobs are copied only once, not into every hourly snapshot.
 $documentHashes=[];
 foreach($db['documents']??[] as $d){
  if(!isset($d['storage']))continue;$key=$d['storage'];
  if(!is_string($key)||!preg_match('/^[a-f0-9]{64}$/D',$key))throw new RuntimeException('Référence document invalide');
  $source=$private.'/documents/'.$key.'.bin';$pool=$root.'/documents';
  if(!is_dir($pool)&&!mkdir($pool,0700)&&!is_dir($pool))throw new RuntimeException('Création sauvegarde documents impossible');
  if(is_link($pool)||is_link($source)||!is_file($source))throw new RuntimeException('Document manquant : '.$key);
  $dest=$pool.'/'.$key.'.bin';
  if(!is_file($dest)||is_link($dest)||hash_file('sha256',$dest)!==$key){
   $copy=tempnam($pool,'.copy-');if($copy===false)throw new RuntimeException('Copie document impossible');
   try{if(!copy($source,$copy)||!chmod($copy,0600)||hash_file('sha256',$copy)!==$key||!rename($copy,$dest))throw new RuntimeException('Sauvegarde document impossible : '.$key);}finally{if(is_file($copy))unlink($copy);}
  }
  $documentHashes['documents/'.$key.'.bin']=$key;
 }
 $hashes=[];foreach(new DirectoryIterator($tmp) as $f)if(!$f->isDot()&&$f->isFile())$hashes[$f->getFilename()]=hash_file('sha256',$f->getPathname());
 backupWrite($tmp.'/manifest.json',json_encode(['created_at'=>gmdate('c'),'storage'=>empty($c['dsn'])?'json':'mysql','state_sha256'=>hash('sha256',$raw),'files'=>$hashes,'document_blobs'=>$documentHashes],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
 $final=$root.'/'.$name;if(!rename($tmp,$final))throw new RuntimeException('Publication de la sauvegarde impossible');$tmp=null;backupPrune($root,$final);backupPruneDocuments($root,$documentHashes,time());return $name;
 }finally{if($tmp&&is_dir($tmp))backupRemove($tmp);flock($guard,LOCK_UN);fclose($guard);}
}
if(realpath($_SERVER['SCRIPT_FILENAME']??'')===__FILE__){try{echo 'Sauvegarde terminée : '.backupRun(__DIR__.'/../prive').PHP_EOL;}catch(Throwable $e){fwrite(STDERR,'Échec sauvegarde : '.$e->getMessage().PHP_EOL);exit(1);}}
