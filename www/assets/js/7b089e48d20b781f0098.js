
(function(){
  var VIEWS=["accueil","initiation","club","histoire","performances","briefing","tarifs","photos","membres","rejoindre","reservation","pack","mentions-legales","confidentialite","cookies","report-bug"];
  var $=function(s,r){return (r||document).querySelector(s)};
  var $$=function(s,r){return Array.prototype.slice.call((r||document).querySelectorAll(s))};

  function toast(msg){var t=$("#toast");t.textContent=msg;t.hidden=false;clearTimeout(toast.t);toast.t=setTimeout(function(){t.hidden=true},2600)}

  function show(){
    var h=(location.hash||"").replace("#","");
    if(h==="meteo"){location.replace("#membres&tab=meteo");return;}
    if(h.startsWith("membres&")){h="membres"}
    if(h==="reserver-vol"){h="reservation"}
    if(h==="pack-3"||h==="pack-6"){h="pack"}
    if(VIEWS.indexOf(h)<0){h="accueil"}
    VIEWS.forEach(function(v){$("#v-"+v).hidden=(v!==h)});
    $$("[data-nav]").forEach(function(a){if(a.getAttribute("data-nav")===h||(a.getAttribute("data-nav")==="club"&&["histoire","performances","briefing"].includes(h))){a.setAttribute("aria-current","page")}else{a.removeAttribute("aria-current")}});
    window.scrollTo(0,0);
  }
  window.addEventListener("hashchange",show);show();

  $$("[data-scroll]").forEach(function(a){a.addEventListener("click",function(e){
    e.preventDefault();var el=document.getElementById(a.getAttribute("data-scroll"));if(el){el.scrollIntoView({behavior:"smooth",block:"start"})}
  })});

  function copyText(text,okMsg){
    function fallback(){
      var ta=document.createElement("textarea");ta.value=text;ta.style.position="fixed";ta.style.opacity="0";document.body.appendChild(ta);ta.select();
      var ok=false;try{ok=document.execCommand("copy")}catch(e){}
      document.body.removeChild(ta);toast(ok?okMsg:"Sélectionnez le texte pour le copier.");
    }
    try{navigator.clipboard.writeText(text).then(function(){toast(okMsg)},fallback)}catch(e){fallback()}
  }
  $$("[data-copy]").forEach(function(b){b.addEventListener("click",function(){copyText(b.getAttribute("data-copy"),"Copié dans le presse-papiers")})});

  /* Réservation : URL du déploiement Apps Script (voir guide). */
  
  var booking=null, sending=false;
  var form=$("#bookForm");
  form.addEventListener("input",function(){if(sending)return;booking=null;$("#payCard").hidden=true;});
  var bookingDraftRef="";
  form.addEventListener("submit",async function(e){
    e.preventDefault();
    if(sending||!form.reportValidity())return;
    var v=function(id){return $("#b-"+id).value.trim()};
    if(!normalizedBookingPhone()){alert("Numéro de téléphone invalide. Pour la France, saisissez 9 chiffres, avec ou sans le 0 initial.");return;}
    booking={reference:bookingDraftRef||"PV-"+Date.now().toString(36).toUpperCase()+"-"+Math.random().toString(36).slice(2,8).toUpperCase(),prenom:v("prenom"),nom:v("nom"),tel:normalizedBookingPhone(),email:v("mail"),nombre:v("nb"),dispo:"",poids:v("poids"),message:v("msg"),abandon_consent:"0"};
    bookingDraftRef=booking.reference;
    sending=true;const submit=form.querySelector("button[type=submit]");submit.disabled=true;
    try{await window.puivertReserve(Object.assign({},booking,{mode:"Non choisi"}));}catch(err){alert(err.message||"Impossible d’enregistrer votre demande.");return;}finally{sending=false;submit.disabled=false;}
    $("#totalVol").textContent=(100*Number(booking.nombre))+" €";
    form.hidden=true;$("#bookingStep").hidden=true;$("#payCard").hidden=false;$("#payMsg").hidden=true;
    $("#payCard").scrollIntoView({behavior:"smooth",block:"nearest"});
  });
  async function sendBooking(mode){
    if(!booking||sending)return; sending=true;
    var msg=$("#payMsg"), btn=$("#sendRequest"), controls=[...form.elements,...$("#bookingModes").querySelectorAll("input")];
    btn.disabled=true;btn.textContent="Envoi de votre demande…";controls.forEach(c=>c.disabled=true);msg.hidden=true;
    try{if(mode==='HelloAsso'){const result=await window.ppqSandboxCheckout('vi',booking.nombre,booking);location.assign(result.url);return;}await window.puivertReserve(Object.assign({},booking,{mode:'Non choisi'}));var result=await window.puivertReserveMode({reference:booking.reference,mode:mode});
      $("#bookingRef").textContent=result.reference;
      const success=$("#bookingSuccess");success.querySelector('.stepno').textContent=result.confirmed?(result.simulated?'RÉSERVATION CONFIRMÉE SANS RÈGLEMENT':'RÉSERVATION CONFIRMÉE'):'DEMANDE TRANSMISE AU CLUB';success.querySelector('h2').textContent=result.confirmed?'Votre vol est confirmé !':'Votre demande a bien été envoyée !';const paragraphs=success.querySelectorAll('p');paragraphs[1].textContent=result.confirmed?'Merci pour votre confiance. Retrouvez vos bons de vol et choisissez vos disponibilités grâce au lien personnel envoyé par e-mail.':'Merci pour votre confiance. Le club vous contactera pour organiser votre vol.';paragraphs[2].textContent=result.confirmed?(result.mail_status==='accepted'?'Votre e-mail de confirmation a été transmis au serveur de messagerie.':'Votre réservation est confirmée. Si vous ne recevez pas le lien de disponibilités, contactez le club.'):'Vous recevrez un e-mail lorsque le club aura confirmé votre réservation.';
      $("#bookingPaymentNote").textContent=result.simulated?'Aucun règlement bancaire enregistré.':'Règlement prévu sur place en espèces. Aucun paiement effectué.';
      booking=null;form.hidden=true;$("#payCard").hidden=true;$("#bookingSuccess").hidden=false;$("#bookingSuccess").focus({preventScroll:true});$("#bookingSuccess").scrollIntoView({behavior:"smooth",block:"center"});
    }catch(e){msg.textContent=e.message||"Impossible d'envoyer la demande. Veuillez réessayer.";msg.hidden=false;}
    finally{sending=false;btn.disabled=false;updateBookingPayButton();controls.forEach(c=>c.disabled=false);}
  }
  $("#editBooking").addEventListener("click",function(){if(sending)return;$("#payCard").hidden=true;form.hidden=false;$("#bookingStep").hidden=false;form.scrollIntoView({behavior:"smooth",block:"start"});});
  function updateBookingPayButton(){$("#sendRequest").textContent=$("input[name=bookingMode]:checked").value==='HelloAsso'?'Payer avec HelloAsso (test)':'Confirmer et payer sur place';}
  $("#bookingModes").addEventListener('change',updateBookingPayButton);
  $("#sendRequest").addEventListener("click",function(){sendBooking($("input[name=bookingMode]:checked").value)});
  $("#newBooking").addEventListener("click",function(){booking=null;bookingDraftRef="";form.reset();$("#bookingModes").querySelector("input").checked=true;updateBookingPayButton();$("#bookingSuccess").hidden=true;form.hidden=false;$("#bookingStep").hidden=false;$("#payCard").hidden=true;form.scrollIntoView({behavior:"smooth",block:"center"});});

  /* Photos */
  var SLOTS=[
    ["Les planeurs sur la plateforme","wide"],["Décollage remorqué",""],["Lancement au treuil",""],
    ["En vol au-dessus de l'Aude",""],["Briefing du matin",""],["Le simulateur de vol","wide"],
    ["Atterrissage",""],["Ambiance du club",""]
  ];
  var gal=$("#gallery");
  [{"src": "assets/images/310672b7a037e51a68e0.jpg", "title": "Décollage à Puivert"}, {"src": "assets/images/d8acbbbdfbc5fad0fdfe.webp", "title": "ASK 13 en vol"}, {"src": "assets/images/681792ad4def997e8709.webp", "title": "ASW28 en vol"}, {"src": "assets/images/8a47e184206978c6957c.webp", "title": "Au-dessus du Quercorb"}, {"src": "assets/images/4ba091931ab2a8031ca7.webp", "title": "Au-dessus des nuages"}, {"src": "assets/images/c15f2f78331549a5babb.jpg", "title": "Vol au-dessus des forêts"}].forEach(function(item,i){var f=document.createElement("figure");f.className="tile";var im=document.createElement("img");im.dataset.siteImage="gallery-extra-"+i;im.src=item.src;im.alt=item.title;im.loading="lazy";im.style.cssText="width:100%;aspect-ratio:4/3;object-fit:cover;display:block";var c=document.createElement("figcaption");c.dataset.siteText="gallery-extra-"+i;c.textContent=item.title;f.append(im,c);gal.appendChild(f);});
  $("#photoInput").addEventListener("change",function(e){
    var files=Array.prototype.slice.call(e.target.files||[]);
    var placeholders=$$(".tile",gal).filter(function(t){return !$("img",t)});
    files.forEach(function(file,i){
      if(!/^image\//.test(file.type)){return}
      var url=URL.createObjectURL(file);
      var tile=placeholders[i];
      if(!tile){tile=document.createElement("figure");tile.className="tile";tile.innerHTML="<figcaption>"+"<small>Votre photo</small></figcaption>";gal.appendChild(tile)}
      var old=$("svg.ph",tile);if(old){old.remove()}
      var img=document.createElement("img");img.src=url;img.alt=file.name;
      img.addEventListener("click",function(){openLb(url)});
      tile.insertBefore(img,tile.firstChild);
      var cap=$("figcaption",tile);if(cap){cap.innerHTML=file.name.replace(/[<>&]/g,"")+"<small>Votre photo</small>"}
    });
    e.target.value="";
  });

  $("#yr").textContent=new Date().getFullYear();
})();
