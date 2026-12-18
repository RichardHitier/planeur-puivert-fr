<?php
if(!defined('PUIVERT_INTERNAL_API')){http_response_code(404);exit;}
function viDisplayReference(array $x):string {
 return !empty($x['voucher_codes'])?implode(' / ',$x['voucher_codes']):$x['reference'];
}
function viVoucherCode(array $x,int $i):string {
 return $x['voucher_codes'][$i-1]??($x['reference'].'-'.str_pad((string)$i,2,'0',STR_PAD_LEFT));
}
function viAssignVoucherCodes(array &$db,array &$x):void {
 // Preserve references already sent before this update.
 if(!isset($x['voucher_codes'])&&in_array($x['confirmation_mail']['status']??'', ['accepted','pending'],true)){
  // Pending jobs are assigned before sending; accepted legacy codes remain unchanged.
  if(($x['confirmation_mail']['status']??'')==='accepted'){
   $x['voucher_codes']=[];for($i=1;$i<=(int)$x['nombre'];$i++)$x['voucher_codes'][]=viVoucherCode($x,$i);
  }
 }
 $x['voucher_codes']??=[];
 $date=new DateTimeImmutable($x['created_at']??'now');
 $month=$date->setTimezone(new DateTimeZone('Europe/Paris'))->format('Ym');
 $db['voucher_sequences']??=[];
 while(count($x['voucher_codes'])<(int)$x['nombre']){
  $n=($db['voucher_sequences'][$month]??0)+1;
  $db['voucher_sequences'][$month]=$n;
  $x['voucher_codes'][]=$month.'-'.str_pad((string)$n,3,'0',STR_PAD_LEFT);
 }
}
function viVoucherPdf(array $x,int $i):string {
 $enc=static function($s){$s=iconv('UTF-8','Windows-1252//TRANSLIT',(string)$s);return str_replace(['\\','(',')',"\r","\n"],['\\\\','\\(','\\)',' ',' '],$s===false?'':$s);};
 $s='';$rect=function($x,$y,$w,$h,$c)use(&$s){$s.="$c rg $x $y $w $h re f\n";};
 $text=function($x,$y,$size,$v,$font='F1',$c='0.20 0.26 0.30')use(&$s,$enc){$s.="$c rg BT /$font $size Tf 1 0 0 1 $x $y Tm (".$enc($v).") Tj ET\n";};
 $ink='0.12 0.18 0.23';$sand='0.54 0.36 0.19';$blue='0.29 0.43 0.56';$muted='0.42 0.46 0.50';
 $rect(0,0,595,300,'0.984 0.969 0.957');
 $jpg=@file_get_contents(__DIR__.'/assets/images/bon-vol-decouverte.jpg');$info=$jpg?@getimagesizefromstring($jpg):false;
 $img=$jpg&&$info&&($info[2]??0)===IMAGETYPE_JPEG&&($info['channels']??3)===3;
 if($img)$s.="q 195 0 0 300 0 0 cm /Im1 Do Q\n";else $rect(0,0,195,300,'0.29 0.43 0.56');
 $rect(0,0,195,58,'0.12 0.18 0.23');
 $text(18,34,10,'LES PLANEURS DE PUIVERT','F2','1 1 1');$text(18,19,8.5,'Aérodrome de Puivert · Aude','F1','0.85 0.88 0.90');
 $text(225,262,9,'BON DE VOL  ·  '.$i.' SUR '.max(1,(int)$x['nombre']),'F2',$sand);
 $text(225,222,30,'Vol découverte','F2',$ink);$text(225,197,14,'en planeur, pour une personne','F1',$muted);
 $s.="0.93 0.89 0.86 RG 0.8 w 225 180 m 570 180 l S\n";
 $text(225,160,8.5,'RÉFÉRENCE','F2',$muted);$code=viVoucherCode($x,$i);$text(225,141,strlen($code)>40?9:14,$code,'F2',$ink);
 $note=!empty($x['payment_simulated'])?'Bon de test, aucun règlement réel':($x['paiement']==='Payé'?'Réglé':'100 € à régler sur place');
 $text(420,160,8.5,'RÈGLEMENT','F2',$muted);$text(420,141,12,$note,'F1',$ink);
 $s.="0.93 0.89 0.86 RG 0.8 w 225 124 m 570 124 l S\n";
 $text(225,102,9.5,'Sur rendez-vous, selon la météo et les disponibilités du club.','F1',$ink);
 $text(225,87,9.5,'À présenter le jour du vol. Un bon correspond à un vol.','F1',$ink);
 $text(225,40,9,'06 15 67 76 79','F2',$blue);$text(300,40,9,'contact@planeur-puivert.fr','F1',$blue);
 $text(225,25,9,'Hameau de Campgast, 11230 Puivert','F1',$muted);
 $res='/Font << /F1 4 0 R /F2 5 0 R >>'.($img?' /XObject << /Im1 7 0 R >>':'');
 $objects=[1=>'<< /Type /Catalog /Pages 2 0 R >>',2=>'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',3=>'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 300] /Resources << '.$res.' >> /Contents 6 0 R >>',4=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',5=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',6=>'<< /Length '.strlen($s)." >>\nstream\n".$s.'endstream'];
 if($img)$objects[7]='<< /Type /XObject /Subtype /Image /Width '.$info[0].' /Height '.$info[1].' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length '.strlen($jpg)." >>\nstream\n".$jpg."\nendstream";
 $pdf="%PDF-1.4\n";$offset=[0];foreach($objects as $id=>$obj){$offset[$id]=strlen($pdf);$pdf.="$id 0 obj\n$obj\nendobj\n";}$start=strlen($pdf);$c=count($objects)+1;$pdf.="xref\n0 $c\n0000000000 65535 f \n";foreach(array_slice($offset,1) as $o)$pdf.=sprintf('%010d 00000 n ',$o)."\n";return $pdf."trailer\n<< /Size $c /Root 1 0 R >>\nstartxref\n$start\n%%EOF\n";
}
function viMailEsc($v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function viMailDate(string $date,string $time=''):string{
 $t=strtotime($date);if(!$t)return $date.($time!==''?' à '.$time:'');
 $days=['dimanche','lundi','mardi','mercredi','jeudi','vendredi','samedi'];$months=['janvier','février','mars','avril','mai','juin','juillet','août','septembre','octobre','novembre','décembre'];
 $s=$days[(int)date('w',$t)].' '.((int)date('j',$t)===1?'1er':date('j',$t)).' '.$months[(int)date('n',$t)-1];
 if($time!==''&&preg_match('/^(\d{1,2}):(\d{2})/',$time,$m))$s.=' à '.(int)$m[1].' h'.($m[2]!=='00'?' '.$m[2]:'');
 return $s;
}
function viMailRows(array $rows):string{
 $h='';foreach($rows as $k=>$v)$h.=viMailEsc($k).' : <strong>'.viMailEsc($v).'</strong><br>';
 return '<p style="margin:0 0 14px">'.$h.'</p>';
}
function viMailButton(string $url,string $label,bool $secondary=false):string{
 $st=$secondary?'background:#ffffff;border:1px solid #496e90;color:#496e90':'background:#496e90;border:1px solid #496e90;color:#ffffff';
 return '<table role="presentation" cellspacing="0" cellpadding="0" style="margin:4px 0 16px"><tr><td style="border-radius:8px;background:'.($secondary?'#ffffff':'#496e90').'"><a href="'.viMailEsc($url).'" style="display:inline-block;padding:11px 20px;font-size:15px;font-weight:bold;text-decoration:none;border-radius:8px;'.$st.'">'.viMailEsc($label).'</a></td></tr></table>';
}
function viMailBand(string $title,string $text,string $url,string $label):string{
 return '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:18px 0"><tr><td style="background:#eef3f7;border-left:4px solid #496e90;border-radius:8px;padding:16px 18px">'
 .'<div style="font-weight:bold;color:#1f2f3b;margin:0 0 4px">'.viMailEsc($title).'</div><div style="margin:0 0 12px">'.viMailEsc($text).'</div>'.viMailButton($url,$label).'</td></tr></table>';
}
function viMailHtml(string $title,string $inner,string $preheader=''):string{
 return '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.viMailEsc($title).'</title></head>'
 .'<body style="margin:0;padding:16px;background:#ffffff;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.55;color:#222222">'
 .'<div style="display:none;max-height:0;overflow:hidden;opacity:0">'.viMailEsc($preheader).'</div>'
 .'<div style="max-width:620px"><div style="padding:0 0 12px;margin:0 0 20px;border-bottom:2px solid #496e90;font-size:14px;font-weight:bold;color:#496e90">Les Planeurs de Puivert</div>'.$inner
 .'<p style="margin:18px 0 0">À bientôt,<br>L’équipe des Planeurs de Puivert</p>'
 .'<p style="margin:22px 0 0;padding-top:12px;border-top:1px solid #e3e3e3;font-size:13px;color:#666666">Aérodrome de Puivert, Hameau de Campgast, 11230 Puivert<br><a href="tel:+33615677679" style="color:#496e90;text-decoration:none">06 15 67 76 79</a> · <a href="https://planeur-puivert.fr" style="color:#496e90;text-decoration:none">planeur-puivert.fr</a></p>'
 .'</div></body></html>';
}
function viMailBody(string $plain,string $html,?string &$boundary):string{
 $boundary='puivert_'.bin2hex(random_bytes(16));
 return '--'.$boundary."\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($plain)).'--'.$boundary."\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($html)).'--'.$boundary."--\r\n";
}

