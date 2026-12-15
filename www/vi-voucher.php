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
 $text=function($x,$y,$size,$v,$font='F1',$c='0.09 0.20 0.28')use(&$s,$enc){$s.="$c rg BT /$font $size Tf 1 0 0 1 $x $y Tm (".$enc($v).") Tj ET\n";};
 $rect(0,0,595,300,'0.98 0.98 0.96');$rect(0,0,195,300,'0.08 0.24 0.34');
 $text(23,267,10,'LES PLANEURS','F2','1 1 1');$text(23,250,10,'DE PUIVERT','F2','1 1 1');
 $s.="0.78 0.86 0.90 RG 0.8 w 23 235 m 172 235 l S\n";
 // Minimal glider silhouette, original vector artwork.
 $s.="0.95 0.97 0.98 rg 23 157 m 88 168 l 102 183 l 106 183 l 111 168 l 174 157 l 174 152 l 111 158 l 108 132 l 127 125 l 127 121 l 104 126 l 82 121 l 82 125 l 101 132 l 99 158 l 23 152 l h f\n";
 $text(23,47,10,'AÉRODROME DE PUIVERT','F1','1 1 1');$text(23,30,9,'AUDE  /  OCCITANIE','F1','0.78 0.86 0.90');
 $text(220,267,10,'BON DE VOL  /  '.$i.' SUR '.(int)$x['nombre'],'F2');
 $text(220,222,29,'Vol d’initiation','F3');$text(220,192,25,'en planeur','F3');
 $text(220,165,12,'1 personne  •  20 à 30 minutes');
 $s.="0.75 0.80 0.82 RG 0.7 w 220 150 m 570 150 l S\n";
 $text(220,132,9,'RÉFÉRENCE DU BON','F2');$code=viVoucherCode($x,$i);$text(220,114,strlen($code)>46?8:11,$code,'F1');
 $note=!empty($x['payment_simulated'])?'BON DE TEST — aucun règlement réel':($x['paiement']==='Payé'?'Règlement reçu':'100 € à régler sur place');
 $text(220,90,10,$note,'F2');$text(220,66,9,'Sur rendez-vous, selon la météo et les disponibilités du club.');$text(220,50,9,'Présenter ce bon le jour du vol. Un bon = un vol.');$text(220,29,9,'06 15 67 76 79  |  Hameau de Campgast, 11230 Puivert');
 $objects=[1=>'<< /Type /Catalog /Pages 2 0 R >>',2=>'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',3=>'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 300] /Resources << /Font << /F1 4 0 R /F2 5 0 R /F3 6 0 R >> >> /Contents 7 0 R >>',4=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',5=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',6=>'<< /Type /Font /Subtype /Type1 /BaseFont /Times-Roman /Encoding /WinAnsiEncoding >>',7=>'<< /Length '.strlen($s)." >>\nstream\n".$s.'endstream'];
 $pdf="%PDF-1.4\n";$offset=[0];foreach($objects as $id=>$obj){$offset[$id]=strlen($pdf);$pdf.="$id 0 obj\n$obj\nendobj\n";}$start=strlen($pdf);$pdf.="xref\n0 8\n0000000000 65535 f \n";foreach(array_slice($offset,1) as $o)$pdf.=sprintf('%010d 00000 n ',$o)."\n";return $pdf."trailer\n<< /Size 8 /Root 1 0 R >>\nstartxref\n$start\n%%EOF\n";
}
