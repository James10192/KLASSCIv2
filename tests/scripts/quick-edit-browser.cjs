// Chromium réel, HTML Blade généré par PoidsListeEtudiantsTest.
// Serveur local isolé : seules les réponses HTTP métier sont simulées.
// Ne pas assimiler ces captures à une recette d'instance LWS.
const fs = require('node:fs');
const path = require('node:path');
const http = require('node:http');
const assert = require('node:assert/strict');
const puppeteer = require('puppeteer-core');

const dir = process.env.QUICK_EDIT_BROWSER_FIXTURES;
const output = process.env.QUICK_EDIT_BROWSER_OUTPUT;
if (!dir || !output || !process.env.CHROME_PATH) throw Error('Recette non configurée');
fs.mkdirSync(output, {recursive:true});
const read = name => fs.readFileSync(path.join(dir,name),'utf8');
const meta = JSON.parse(read('meta.json'));
const originalOrigin = new URL(meta.student.edit_url).origin;
const studentPath = new URL(meta.student.edit_url).pathname;
const inscriptionPath = new URL(meta.inscription.edit_url).pathname;
const studentUpdate = studentPath.replace(/\/edit$/,'');
const inscriptionUpdate = inscriptionPath.replace(/\/edit$/,'');
let origin, historyRequests=0, saveRequests=0, eligibleRequests=0, classRequests=0, transferRequests=0, creationPlacesRequests=0, allCreationPlacesRequests=0, duplicateRequests=0, feeRequests=0;
const eligiblePath=new URL(meta.eligible_url).pathname;
const report=[];
const rewrite = html => html.split(originalOrigin).join(origin).split(originalOrigin.replaceAll('/', '\\/')).join(origin);
const json = (res, data, code=200) => {res.writeHead(code, {'Content-Type':'application/json'});res.end(JSON.stringify(data));};
const html = (res, body) => {res.writeHead(200, {'Content-Type':'text/html; charset=utf-8'});res.end(body);};
const escape = s=>String(s).replace(/&/g,'&amp;').replace(/'/g,'&#39;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
const css = ['/vendor/bootstrap.css','/vendor/select2.css','/vendor/fontawesome.css','/css/nextadmin.css','/css/dashboard-moderne.css','/css/modal-z-index-fix.css','/css/modal-force-fix.css','/css/form-interaction-fix.css','/css/etudiants-index.css','/css/quick-edit-student.css','/css/reinscription-bulk-modal.css','/css/inscription-create.css','/css/adaptive-modal.css','/css/modal-premium-select.css'];
const pickerMarkup=()=>read('premium-template.html')+'<style>'+read('au-select.css')+'</style><script>'+read('au-select.js')+'</script><script src="/js/modal-premium-select.js"></script>';
const server = http.createServer((req,res)=>{
 const url = new URL(req.url,origin);
 if (url.pathname === '/nouveautes') {
   return html(res,'<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'+css.map(p=>'<link rel="stylesheet" href="'+p+'">').join('')+'<style>[x-cloak]{display:none!important}</style></head><body>'+rewrite(read('nouveautes.html'))+'<script src="/vendor/bootstrap.js"></script><script defer src="/vendor/alpine.js"></script></body></html>');
 }
 if (url.pathname === '/') {
   const payload = {...meta.student, edit_url:origin+studentPath};
   return html(res,'<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="test">'+css.map(p=>'<link rel="stylesheet" href="'+p+'">').join('')+'</head><body><main class="p-3"><button type="button" class="btn btn-primary btn-open-edit-modal" data-student=\''+escape(JSON.stringify(payload))+'\'>Modifier le dossier de test</button></main>'+rewrite(read('modal.html'))+pickerMarkup()+'<script src="/vendor/jquery.js"></script><script src="/vendor/bootstrap.js"></script><script src="/vendor/select2.js"></script><script defer src="/vendor/alpine.js"></script><script src="/js/quick-edit-student.js"></script></body></html>');
 }
 if (url.pathname === '/creation') {
   const content=rewrite(read('creation-content.html'));
   const template=content.includes('id="km-premium-select-template"')?'':read('premium-template.html');
   return html(res,'<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="test">'+css.map(p=>'<link rel="stylesheet" href="'+p+'">').join('')+'<style>[x-cloak]{display:none!important}'+read('au-select.css')+'</style><script src="/vendor/jquery.js"></script><script src="/vendor/bootstrap.js"></script><script src="/js/debug-helper.js"></script></head><body>'+content+template+'<script>'+read('au-select.js')+'</script><script src="/js/modal-premium-select.js"></script><script src="/js/inscriptions/duplicate-cards.js"></script><script>'+rewrite(read('creation-page.js'))+'</script><script defer src="/vendor/alpine.js"></script></body></html>');
 }
 if (url.pathname === '/modals') {
   const ids=['exportModal','bulkReinscriptionModal','classeSelectorModal','transfertConfirmationModal','duplicateModal'];
   const markup=ids.map(id=>rewrite(read(id+'.html'))).join('');
   const config=rewrite(read('export-config.js')+'\n'+read('bulk-config.js'));
   // Extract the canonical factory rather than boot the entire unrelated index page.
   const indexJs=fs.readFileSync(path.resolve('public/js/etudiants-index.js'),'utf8');
   const factory=indexJs.slice(indexJs.indexOf('    function exportModal() {'));
   return html(res,'<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="test">'+css.map(p=>'<link rel="stylesheet" href="'+p+'">').join('')+'<style>[x-cloak]{display:none!important}</style></head><body><main class="p-3">'+ids.filter(id=>id!=='classeSelectorModal').map(id=>'<button type="button" data-bs-toggle="modal" data-bs-target="#'+id+'">'+id+'</button>').join('')+'<form id="inscriptionForm">'+rewrite(read('class-fields.html'))+'<input type="hidden" id="annee_universitaire_id" name="annee_universitaire_id" value="1"><button type="submit">Enregistrer</button></form></main>'+markup+pickerMarkup()+'<script src="/vendor/jquery.js"></script><script src="/vendor/bootstrap.js"></script><script src="/js/reinscription-bulk-modal.js"></script><script>'+config+'\n'+factory+'\nwindow.debugLog=window.debugWarn=window.debugError=()=>{};</script><script>'+read('class-selector.js')+'</script><script src="/js/inscriptions/duplicate-cards.js"></script><script defer src="/vendor/alpine.js"></script></body></html>');
 }
 if (url.pathname.endsWith('/inscriptions/getClasses')) {classRequests++;return json(res,[{id:17,name:'Classe recette',filiere_name:'Génie civil',niveau_name:'BTS 2',places_disponibles:12,places_totales:30},{id:18,name:'Classe complète',filiere_name:'Informatique',niveau_name:'BTS 1',places_disponibles:0,places_totales:30}]);}
 if (url.pathname.includes('/inscriptions/check-transfert/')) {transferRequests++;return json(res,{success:true,necessite_confirmation:true,niveau_nom:'BTS 2'});}
 if (url.pathname === eligiblePath) {eligibleRequests++;return json(res,{students:[{id:17,nom_complet:'Étudiant de test',matricule:'RECETTE17',classe:'Classe recette',fiche_complete:true}]});}
 if (url.pathname.endsWith('/reinscription/api/classes-list')) return json(res,{classes:[{id:17,name:'Classe recette',filiere:'Informatique',niveau:'BTS 2'}]});
 if (url.pathname.endsWith('/reinscription/api/bulk-preview')) {req.resume();return json(res,{success:true,data:{rows:[{etudiant_id:17,nom_complet:'Étudiant de test',matricule:'RECETTE17',classe_origine:'BTS 1',moyenne:12.5,decision:'passage',solde_restant:0,peut_reinscrire:true,fiche_complete:true,target_classe_id:17,suggested_classes:[{id:17,name:'Classe recette',filiere:'Informatique',niveau:'BTS 2'}]}]}});}
 if (url.pathname === studentPath && url.searchParams.get('fragment')==='1') return html(res,rewrite(read('student.html')));
 if (url.pathname === inscriptionPath && url.searchParams.get('fragment')==='1') return html(res,rewrite(read('inscription.html')));
 if (url.pathname.endsWith('/all-inscriptions')) {historyRequests++;return json(res,{success:true,inscriptions:[{...meta.inscription,edit_url:origin+inscriptionPath}]});}
 if (url.pathname.endsWith('/matricule-config/mode-info')) return json(res,{mode:'manuel'});
 if (url.pathname.endsWith('/matricule-config/check')) return json(res,{exists:false});
 if (url.pathname.endsWith('/available-places')) {if(url.pathname.includes('/17/')){allCreationPlacesRequests++;if(url.searchParams.get('annee_universitaire_id')==='1')creationPlacesRequests++;}return json(res,{available_places:12,capacity:30,annee_universitaire_id:url.searchParams.get('annee_universitaire_id')});}
 if (url.pathname.endsWith('/inscriptions/duplicates') || url.pathname.endsWith('/inscriptions/check-duplicates')) {duplicateRequests++;return json(res,{duplicates:[{full_name:'Dossier de recette',matricule:'RECETTE17',score:88,confidence:'probable',show_url:'/esbtp/etudiants/17'}]});}
 if (url.pathname.includes('/inscriptions/frais-by-classe/')) {feeRequests++;return json(res,{success:true,frais:[],has_unconfigured_fees:false});}
 if (url.pathname.endsWith('/parents/search')) return json(res,{items:[],pagination:{more:false}});
 if (req.method==='POST' && [studentUpdate,inscriptionUpdate].includes(url.pathname)) {
   req.resume();req.on('end',()=>{saveRequests++;if(saveRequests%2===1)json(res,{success:false,errors:{observations:['Erreur simulée de validation.']}},422);else json(res,{success:true,message:'Enregistré (simulation).'});});
   return;
 }
 const relative=url.pathname.replace(/^\/+/,'');
 const isVendor=relative.startsWith('vendor/') && !relative.slice(7).includes('/');
 if (/^images\/nouveautes\/[a-zA-Z0-9_/-]+\.(png|webp|jpe?g)$/.test(relative)) {
   const asset=path.resolve('public',relative);
   if(fs.existsSync(asset)) {
     res.writeHead(200,{'Content-Type':'image/'+path.extname(asset).slice(1).replace(/^jpg$/,'jpeg')});
     return fs.createReadStream(asset).pipe(res);
   }
 }
 const root=isVendor?dir:path.resolve('public');
 const file=path.resolve(root,relative);
 if (file.startsWith(path.resolve(root)+path.sep) && /\.(css|js|woff2)$/.test(file) && fs.existsSync(file)) {
   res.writeHead(200,{'Content-Type':file.endsWith('.css')?'text/css':file.endsWith('.woff2')?'font/woff2':'application/javascript'});return fs.createReadStream(file).pipe(res);
 }
 res.writeHead(404);res.end();
});
async function main(){
 await new Promise(resolve=>server.listen(0,'127.0.0.1',resolve));
 origin='http://127.0.0.1:'+server.address().port;
 const browser=await puppeteer.launch({executablePath:process.env.CHROME_PATH,headless:true,args:['--no-sandbox','--disable-setuid-sandbox']});
 try {
  for(const width of [320,390,768,1440]){
   const page=await browser.newPage();const errors=[],failedRequests=[];
   page.on('requestfailed',r=>failedRequests.push({url:r.url(),error:r.failure()?.errorText}));
   page.on('response',r=>{if(r.status()>=400&&!['stylesheet','font','image'].includes(r.request().resourceType()))failedRequests.push({url:r.url(),status:r.status()});});
   try {
    await page.setViewport({width,height:width<768?844:1000,deviceScaleFactor:1});
    await page.setRequestInterception(true);
    page.on('request',r=>{if(r.url().startsWith(origin+'/')||r.url().startsWith('data:'))r.continue();else r.abort();});
    page.on('pageerror',e=>errors.push(e.stack||String(e)));
    await page.goto(origin+'/nouveautes',{waitUntil:'networkidle0'});
    await page.evaluate(()=>new Promise(resolve=>{
     const dialog=document.getElementById('whatsNewModal');
     dialog.addEventListener('shown.bs.modal',()=>resolve(true),{once:true});
     bootstrap.Modal.getOrCreateInstance(dialog).show();
    }));
    const modal='#whatsNewModal';
    await page.waitForSelector(modal+' section',{visible:true});
    const bounds=await page.$eval(modal+' .modal-content',e=>e.getBoundingClientRect().toJSON());
    assert(bounds.left>=-1&&bounds.right<=width+1,'Nouveautés hors écran à '+width);
    await page.screenshot({path:path.join(output,width+'-nouveautes.png')});
    if(await page.$$eval(modal+' section',items=>items.length>1)){
     await page.click(modal+' button[x-show="i < n - 1"]');
     await page.waitForFunction(()=>document.querySelectorAll('#whatsNewModal section')[1].offsetWidth>0);
     await page.screenshot({path:path.join(output,width+'-nouveautes-suite.png')});
    }
    await page.click('#whatsNewCloseBtn');
    await page.waitForSelector(modal,{hidden:true});
    await page.goto(origin+'/',{waitUntil:'networkidle0'});
    const before=historyRequests;
    await page.evaluate(()=>{window.__quickEditShown=false;document.getElementById('etudiantEditModal').addEventListener('shown.bs.modal',()=>window.__quickEditShown=true,{once:true});});
    await page.click('.btn-open-edit-modal');
    await page.waitForSelector('#quick-edit-form-host #editEtudiantForm',{visible:true});
    await page.waitForFunction(()=>document.querySelector('#quick-edit-form-host #nationalite')?.closest('.km-premium-select'));
    await page.waitForFunction(()=>[...document.querySelectorAll('#quick-edit-form-host select')].every(e=>e.closest('.au-select')));
    await page.waitForFunction(()=>[...document.querySelectorAll('#quick-edit-form-host .km-premium-select')].every(root=>{
      const native=root.querySelector('select');
      const data=Alpine.$data(root);
      return data.$refs.native===native && data.rawOptions.length===new Set(Array.from(native.options,o=>o.value)).size && data.currentValue===native.value;
    }));
    const nationalityTrigger='#quick-edit-form-host .km-premium-select:has(#nationalite) .au-select-trigger';
    await page.click(nationalityTrigger);
    await page.waitForSelector('#quick-edit-form-host .km-premium-select:has(#nationalite) .au-select-menu',{visible:true});
    await page.waitForSelector('#quick-edit-form-host .km-premium-select:has(#nationalite) .au-select-option:not(.au-select-option--placeholder)',{visible:true});
    await page.screenshot({path:path.join(output,width+'-nationalite-picker.png')});
    const nationaliteBefore=await page.$eval('#quick-edit-form-host #nationalite',e=>e.value);
    await page.type('#quick-edit-form-host .km-premium-select:has(#nationalite) .au-select-search input','ivoirienne');
    await page.waitForFunction(()=>{const p=document.querySelector('#quick-edit-form-host .km-premium-select:has(#nationalite)');const options=Alpine.$data(p).filteredOptions.filter(o=>!o.placeholder);return options.length===1&&options[0].value==='Ivoirienne';});
    const nationaliteMenu='#quick-edit-form-host .km-premium-select:has(#nationalite) .au-select-menu';
    await page.waitForFunction(sel=>{const visible=[...document.querySelectorAll(sel+' .au-select-option:not(.au-select-option--placeholder)')].filter(e=>e.getClientRects().length);return visible.length===1&&visible[0].textContent.toLowerCase().includes('ivoirienne');},{},nationaliteMenu);
    await page.screenshot({path:path.join(output,width+'-nationalite-search.png')});
    await page.click(nationaliteMenu+' .au-select-search-clear');
    await page.type(nationaliteMenu+' input','beninoise');
    await page.waitForFunction(sel=>[...document.querySelectorAll(sel+' .au-select-option:not(.au-select-option--placeholder)')].some(e=>e.textContent.includes('Béninoise')&&e.getClientRects().length),{},nationaliteMenu);
    await page.click(nationaliteMenu+' .au-select-search-clear');
    await page.type(nationaliteMenu+' input','zzzzintrouvable');
    await page.waitForSelector(nationaliteMenu+' .au-select-empty',{visible:true});
    assert.equal(await page.$eval('#quick-edit-form-host #nationalite',e=>e.value),nationaliteBefore,'La recherche seule ne modifie pas la valeur');
    await page.keyboard.press('Escape');
    await page.waitForFunction(()=>!document.querySelector('#quick-edit-form-host .km-premium-select:has(#nationalite) .au-select-trigger')?.classList.contains('au-select-trigger--open'));
    await page.waitForFunction(sel=>document.activeElement===document.querySelector(sel),{},nationalityTrigger);
    assert(await page.$eval('#etudiantEditModal',e=>e.classList.contains('show')),'Escape ne doit fermer que le menu');
    // Sélection réelle au clavier après recherche et retour au déclencheur.
    await page.keyboard.press('Enter');
    await page.waitForFunction(sel=>document.activeElement===document.querySelector(sel+' input'),{},nationaliteMenu);
    await page.keyboard.down('Control');
    await page.keyboard.press('a');
    await page.keyboard.up('Control');
    await page.keyboard.type('beninoise');
    await page.waitForFunction(sel=>[...document.querySelectorAll(sel+' .au-select-option:not(.au-select-option--placeholder)')].some(e=>e.dataset.optionValue==='Béninoise'),{},nationaliteMenu);
    await page.keyboard.press('Enter');
    await page.waitForFunction(sel=>document.activeElement===document.querySelector(sel)&&document.querySelector('#quick-edit-form-host #nationalite').value==='Béninoise',{},nationalityTrigger);
    assert.equal(await page.$eval('#quick-edit-form-host #editEtudiantForm',form=>new FormData(form).get('nationalite')),'Béninoise');
    await page.screenshot({path:path.join(output,width+'-nationalite-keyboard.png')});
    // Rétablir la nationalité initiale sans modifier la fixture.
    await page.click(nationalityTrigger);
    const initialNationality=await page.evaluate((sel,value)=>sel+' .au-select-option[data-option-value="'+CSS.escape(value)+'"]',nationaliteMenu,nationaliteBefore);
    await page.waitForSelector(initialNationality,{visible:true});
    await page.click(initialNationality);
    await page.waitForFunction(value=>document.querySelector('#quick-edit-form-host #nationalite').value===value,{},nationaliteBefore);
    await page.waitForFunction(()=>window.__quickEditShown===true);
    await page.evaluate(()=>document.fonts.ready);
    await page.evaluate(()=>document.querySelector('#etudiantEditModal .modal-body').scrollTop=0);
    const matriculeGeometry=await page.$eval('#quick-edit-form-host #matriculeInput',e=>({width:e.getBoundingClientRect().width,group:e.parentElement.getBoundingClientRect().width}));
    assert(matriculeGeometry.width>=matriculeGeometry.group-2,'Le matricule doit conserver sa largeur de lecture');
    const personalGrid=await page.$eval('#quick-edit-form-host .eqe-personal-fields',e=>getComputedStyle(e).gridTemplateColumns.split(' ').length);
    assert.equal(personalGrid,width<768?1:width<1100?2:3,'Grille adaptative des informations personnelles');
    const positions=await page.evaluate(()=>['#nationalite','#telephone','#email_personnel'].map(sel=>{const e=document.querySelector('#quick-edit-form-host '+sel);const r=(e.closest('.au-select')||e).getBoundingClientRect();return {left:r.left,top:r.top};}));
    if(width>=1100)assert(Math.abs(positions[0].top-positions[1].top)<5&&Math.abs(positions[1].top-positions[2].top)<5,'Nationalité, téléphone et email doivent partager une ligne sur desktop');
    await page.screenshot({path:path.join(output,width+'-student.png')});
    const previousSex=await page.$eval('#quick-edit-form-host #sexe',e=>e.value);
    await page.click('#quick-edit-form-host .km-premium-select:has(#sexe) .au-select-trigger');
    await page.waitForFunction(()=>document.querySelector('#quick-edit-form-host .km-premium-select:has(#sexe) .au-select-trigger').getAttribute('aria-expanded')==='true');
    const otherSex='#quick-edit-form-host .km-premium-select:has(#sexe) .au-select-option:not(.au-select-option--active):not(.au-select-option--placeholder)';
    await page.waitForSelector(otherSex,{visible:true});
    await page.click(otherSex);
    await page.waitForFunction(previous=>document.querySelector('#quick-edit-form-host #sexe').value!==previous,{},previousSex);
    assert.equal(await page.$eval('#quick-edit-form-host #editEtudiantForm',form=>new FormData(form).get('sexe')),await page.$eval('#quick-edit-form-host #sexe',e=>e.value));
    await page.click('#add-new-parent');
    await page.waitForSelector('#new-parent-card .km-premium-select .au-select-trigger',{visible:true});
    await page.waitForFunction(()=>{const root=document.querySelector('#new-parent-card .km-premium-select');return root && Alpine.$data(root).rawOptions.length>=4;});
    const parentPicker='#new-parent-card .km-premium-select';
    await page.click(parentPicker+' .au-select-trigger');
    await page.waitForSelector(parentPicker+' .au-select-option:not(.au-select-option--placeholder)',{visible:true});
    await page.screenshot({path:path.join(output,width+'-parent-picker.png')});
    await page.click(parentPicker+' .au-select-option:not(.au-select-option--placeholder)');
    await page.waitForFunction(()=>document.querySelector('#new-parent-card select[name="new_parent[relation]"]').value!=='');
    assert.equal(await page.$eval('#quick-edit-form-host #editEtudiantForm',form=>new FormData(form).get('new_parent[relation]')),await page.$eval('#new-parent-card select[name="new_parent[relation]"]',e=>e.value));
    await page.evaluate(()=>document.querySelector('#new-parent-card').scrollIntoView({block:'start'}));
    await page.screenshot({path:path.join(output,width+'-parent-card.png')});
    await page.evaluate(()=>document.querySelector('#etudiantEditModal .modal-body').scrollTop=0);
    const geometry=await page.evaluate(()=>{
     const m=document.querySelector('#etudiantEditModal .modal-dialog').getBoundingClientRect();
     const f=document.querySelector('#etudiantEditModal .modal-footer').getBoundingClientRect();
     const b=document.querySelector('#etudiantEditModal .modal-body');
     return {left:m.left,right:m.right,footerBottom:f.bottom,viewportWidth:innerWidth,viewportHeight:innerHeight,bodyHeight:b.clientHeight,bodyWidth:b.clientWidth,scrollWidth:b.scrollWidth};
    });
    assert(geometry.left>=-1&&geometry.right<=width+1,'Modal hors écran à '+width);
    if(width<768) assert(Math.abs(geometry.left)<=1&&Math.abs(geometry.right-width)<=1,'Le modal mobile doit remplir toute la largeur à '+width);
    assert(geometry.footerBottom<=geometry.viewportHeight+1&&geometry.bodyHeight>0,'Footer ou corps hors écran à '+width);
    assert(geometry.scrollWidth<=geometry.bodyWidth+2,'Débordement horizontal à '+width);
    assert.equal(historyRequests,before,'Historique chargé trop tôt');
    await page.evaluate(()=>{const e=document.querySelector('#quick-edit-form-host #nom');e.value+=' TEST';e.dispatchEvent(new Event('input',{bubbles:true}));});
    await page.click('[data-quick-section="inscriptions"]');
    await page.waitForFunction(()=>document.querySelector('#quick-edit-status').textContent.includes('non')||document.querySelector('#quick-edit-status').textContent.includes('pas'));
    assert.equal(historyRequests,before,'Changement d’onglet malgré saisie non sauvegardée');
    await page.click('#quick-edit-discard');
    await page.waitForSelector('.eqe-history article .eqe-history-identity',{visible:true});
    assert.equal(historyRequests,before+1);
    assert.equal(await page.evaluate(()=>document.querySelectorAll('#quick-edit-form-host .eqe-history-state').length),1);
    const historyHeight=await page.$eval('#etudiantEditModal .modal-content',e=>e.getBoundingClientRect().height);
    const expectedHeight=width<768?844:820;
    assert(Math.abs(historyHeight-expectedHeight)<=3,'Hauteur instable de l’espace de travail : '+historyHeight+' / '+expectedHeight);
    await page.screenshot({path:path.join(output,width+'-history.png')});
    await page.click('.eqe-history article button');
    await page.waitForSelector('#quick-edit-form-host form[data-places-info-target]',{visible:true});
    await page.waitForFunction(()=>document.querySelector('#quick-edit-form-host #inscription-academic-section')?.dataset.mode==='lmd');
    await page.waitForFunction(()=>[...document.querySelectorAll('#quick-edit-form-host select')].every(e=>e.closest('.au-select')));
    await page.waitForFunction(()=>{
      const native=document.querySelector('#quick-edit-form-host #classe_id');
      const picker=native?.closest('.km-premium-select');
      return picker && Alpine.$data(picker).currentValue===native.value && native.value!=='';
    });
    await page.evaluate(()=>document.querySelector('#etudiantEditModal .modal-body').scrollTop=0);
    await page.screenshot({path:path.join(output,width+'-lmd.png')});
    const cascade=await page.$eval('#quick-edit-form-host #niveau_id',e=>({initial:e.value,bts:[...e.options].find(o=>o.value&& !['Licence','Master','Doctorat'].includes(o.dataset.type))?.value}));
    assert(cascade.bts,'Fixture BTS nécessaire au test de cascade');
    const niveauPicker='#quick-edit-form-host .km-premium-select:has(#niveau_id)';
    async function chooseLevel(value){
      await page.click(niveauPicker+' .au-select-trigger');
      const selector=await page.evaluate((root,v)=>root+' .au-select-option[data-option-value="'+CSS.escape(v)+'"]',niveauPicker,value);
      await page.waitForSelector(selector,{visible:true});
      await page.click(selector);
      await page.waitForFunction(v=>{
        const native=document.querySelector('#quick-edit-form-host #niveau_id');
        return native.value===v && Alpine.$data(native.closest('.km-premium-select')).currentValue===v;
      },{},value);
      assert.equal(await page.$eval('#quick-edit-form-host form[data-places-info-target]',form=>new FormData(form).get('niveau_id')),value,'Le niveau choisi doit être soumis');
    }
    await chooseLevel(cascade.bts);
    await page.waitForFunction(()=>document.querySelector('#quick-edit-form-host #inscription-academic-section').dataset.mode==='bts'&&!document.querySelector('#quick-edit-form-host .ins-bts-fieldset .au-select-trigger').matches(':disabled'));
    assert(await page.$eval('#quick-edit-form-host #classe_id',e=>[...e.options].every(o=>!o.value||o.dataset.systeme!=='LMD')));
    await page.screenshot({path:path.join(output,width+'-bts-picker.png')});
    await chooseLevel(cascade.initial);
    await page.waitForFunction(()=>document.querySelector('#quick-edit-form-host #inscription-academic-section').dataset.mode==='lmd');
    assert(await page.$eval('#quick-edit-form-host #classe_id',e=>[...e.options].every(o=>!o.value||o.dataset.systeme==='LMD')));
    await page.screenshot({path:path.join(output,width+'-lmd-return.png')});
    // Recharger le formulaire canonique sans envoyer le changement de cursus.
    await page.click('#quick-edit-discard');
    await page.waitForFunction(()=>{const c=document.querySelector('#quick-edit-form-host #classe_id');return document.querySelector('#quick-edit-form-host #inscription-academic-section')?.dataset.mode==='lmd' && c?.value && c.closest('.km-premium-select') && Alpine.$data(c.closest('.km-premium-select')).currentValue===c.value;});

    await page.evaluate(()=>{const e=document.querySelector('#quick-edit-form-host textarea[name="observations"]');e.value='Recette navigateur';e.dispatchEvent(new Event('input',{bubbles:true}));});
    // Soumission du vrai formulaire, sans dépendre d'une valeur de test éventuellement
    // soumise à une validation native de l'établissement : le backend est simulé ici.
    await page.evaluate(()=>document.querySelector('#quick-edit-form-host form[data-places-info-target]').dispatchEvent(new Event('submit',{bubbles:true,cancelable:true})));
    await page.waitForFunction(()=>document.querySelector('#quick-edit-status').textContent.includes('Erreur simulée'));
    assert.equal(await page.$eval('#quick-edit-form-host textarea[name="observations"]',e=>e.value),'Recette navigateur');
    await page.evaluate(()=>document.querySelector('#quick-edit-form-host form[data-places-info-target]').dispatchEvent(new Event('submit',{bubbles:true,cancelable:true})));
    await page.waitForSelector('.eqe-history article',{visible:true});
    await page.waitForFunction(()=>document.querySelector('#quick-edit-status').textContent.includes('Enregistré'));
    await page.click('.eqe-history article button');
    await page.waitForSelector('#quick-edit-form-host [data-quick-student]',{visible:true});
    await page.evaluate(()=>{const e=document.querySelector('#quick-edit-form-host textarea[name="observations"]');e.value='Saisie à protéger';e.dispatchEvent(new Event('input',{bubbles:true}));document.querySelector('[data-quick-student]').click();});
    await page.waitForFunction(()=>document.querySelector('#quick-edit-status').textContent.includes('pas enregistrées'));
    assert.equal(await page.$eval('#quick-edit-form-host textarea[name="observations"]',e=>e.value),'Saisie à protéger');
    await page.click('#quick-edit-discard');
    await page.waitForSelector('#quick-edit-form-host #editEtudiantForm',{visible:true});
    assert.equal(page.url(),origin+'/');
    assert.deepEqual(errors,[],'Erreurs JavaScript : '+errors.join('; '));
    // Les autres modales utilisent leurs vrais templates et scripts, sans mutations de données.
    await page.goto(origin+'/modals',{waitUntil:'networkidle0'});
    const modalGeometries={};
    async function openModal(id){
     await page.evaluate(id=>{window.__modalShown=false;document.getElementById(id).addEventListener('shown.bs.modal',()=>window.__modalShown=true,{once:true});},id);
     await page.click('[data-bs-target="#'+id+'"]');
     await page.waitForFunction(()=>window.__modalShown===true);
    }
    async function captureModal(id){
     await page.evaluate(()=>document.fonts.ready);
     const g=await page.$eval('#'+id,e=>{const d=e.querySelector('.modal-dialog').getBoundingClientRect();const c=e.querySelector('.modal-content').getBoundingClientRect();return {left:d.left,right:d.right,bottom:c.bottom,top:c.top,width:innerWidth,height:innerHeight};});
     assert(g.left>=-1&&g.right<=width+1&&g.bottom<=g.height+1,id+' hors écran '+width);
     if(width<768){assert(Math.abs(g.left)<=1&&Math.abs(g.right-width)<=1,id+' doit remplir la largeur '+width);assert(Math.abs(g.bottom-g.height)<=2,id+' doit atteindre le bas '+width);}
     modalGeometries[id]=g;
     await page.screenshot({path:path.join(output,width+'-'+id+'.png')});
    }
    async function closeModal(id){
     await page.evaluate(id=>bootstrap.Modal.getInstance(document.getElementById(id)).hide(),id);
     await page.waitForFunction(id=>getComputedStyle(document.getElementById(id)).display==='none',{},id);
    }
    await openModal('exportModal');await captureModal('exportModal');
    // La sélection vide ne doit jamais déclencher un export global.
    await page.evaluate(()=>{const d=Alpine.$data(document.getElementById('exportModal'));d.selectedClassIds=[];});
    await page.waitForFunction(()=>{const buttons=[...document.querySelectorAll('#exportModal .export-format-buttons button')];return buttons.length===2&&buttons.every(b=>b.disabled);});
    await closeModal('exportModal');
    const beforeEligible=eligibleRequests;
    const configuredEligible=await page.$eval('#bulkReinscriptionModal',e=>Alpine.$data(e).studentsUrl);
    assert.equal(new URL(configuredEligible,origin).href,origin+eligiblePath,'La configuration Blade doit viser le serveur de recette');
    await openModal('bulkReinscriptionModal');
    await page.waitForSelector('#bulkReinscriptionModal .brm-student-row',{visible:true});
    assert.equal(eligibleRequests,beforeEligible+1,'Le chargement différé doit interroger la route Laravel réelle une fois');
    await captureModal('bulkReinscriptionModal');
    await page.click('#bulkReinscriptionModal .brm-student-row input');
    await page.click('#bulkReinscriptionModal .brm-modal-footer .brm-btn--primary');
    await page.waitForSelector('#bulkReinscriptionModal .brm-result-card',{visible:true});
    await page.screenshot({path:path.join(output,width+'-bulk-diagnostic.png')});
    await page.click('#bulkReinscriptionModal .brm-result-card .brm-dd-trigger');
    await page.waitForSelector('#bulkReinscriptionModal .brm-result-card .brm-dd-menu',{visible:true});
    await page.screenshot({path:path.join(output,width+'-bulk-decision-picker.png')});
    const decision='#bulkReinscriptionModal .brm-result-card .brm-stat .brm-dd';
    const lastDecision=decision+' .brm-dd-menu .brm-dd-item:last-child';
    await page.$eval(lastDecision,e=>e.scrollIntoView({block:'nearest',inline:'nearest'}));
    await page.waitForFunction(sel=>{const e=document.querySelector(sel),r=e.getBoundingClientRect();return e.contains(document.elementFromPoint(r.x+r.width/2,r.y+r.height/2));},{},lastDecision);
    await page.screenshot({path:path.join(output,width+'-bulk-decision-scroll.png')});
    await page.click(lastDecision);
    await page.waitForFunction(sel=>document.querySelector(sel+' .brm-dd-trigger').textContent.includes('Redoublement'),{},decision);
    await page.click(decision+' .brm-dd-trigger');
    await page.click(decision+' .brm-dd-menu .brm-dd-item:first-child');
    await page.waitForFunction(sel=>document.querySelector(sel+' .brm-dd-trigger').textContent.includes('Auto'),{},decision);
    await closeModal('bulkReinscriptionModal');
    const beforeClasses=classRequests, beforeTransfer=transferRequests, beforePlaces=creationPlacesRequests;
    await openModal('classeSelectorModal');
    await page.waitForSelector('#classeSelectorModal .km-premium-select .au-select-trigger',{visible:true});
    await page.click('#classeSelectorModal .km-premium-select .au-select-trigger');
    await page.waitForSelector('#classeSelectorModal .au-select-menu',{visible:true});
    await page.screenshot({path:path.join(output,width+'-class-picker.png')});
    await page.click('#classeSelectorModal .au-select-option[data-option-value="filiere"]');
    await page.waitForFunction(()=>document.getElementById('classe_search_filter').value==='filiere');
    const query='#classe_search_query';
    await page.type(query,'introuvable');
    await page.waitForFunction(()=>document.getElementById('km-classes-status').textContent.includes('Aucune classe'));
    await page.$eval(query,e=>{e.value='';e.dispatchEvent(new Event('input',{bubbles:true}));});
    const rows=width<992?'#km-class-mobile article':'#classes-table-body tr';
    await page.waitForFunction(sel=>document.querySelectorAll(sel).length===2,{},rows);
    const classStates=await page.evaluate(sel=>[...document.querySelectorAll(sel)].map(row=>{
      const button=row.querySelector('button');
      return {text:row.textContent,disabled:button?.matches(':disabled')===true};
    }),rows);
    assert.equal(classStates.filter(row=>row.disabled).length,1,'Une seule classe doit être indisponible');
    assert(classStates.some(row=>row.text.includes('Classe complète')&&row.disabled),'La classe complète doit être désactivée');
    assert(classStates.some(row=>row.text.includes('Classe recette')&&!row.disabled),'La classe disponible doit rester sélectionnable');
    await page.type(query,'genie civil');
    await page.waitForFunction(sel=>document.querySelectorAll(sel).length===1&&document.querySelector(sel).textContent.includes('Classe recette'),{},rows);
    assert.equal(classRequests,beforeClasses+1,'Les filtres restent locaux');
    const classButton=rows+' button';
    await page.waitForSelector(classButton,{visible:true});
    const cardLayout=await page.$eval('#km-class-mobile',e=>!e.hidden&&getComputedStyle(e).display!=='none');
    assert.equal(cardLayout,width<992,'La tablette doit utiliser les cartes, pas un tableau tronqué');
    const classAction=await page.$eval(classButton,e=>{
      const rect=e.getBoundingClientRect(), body=e.closest('.modal-body').getBoundingClientRect();
      return {left:rect.left,right:rect.right,bodyLeft:body.left,bodyRight:body.right,height:rect.height,
        clickable:e.contains(document.elementFromPoint(rect.x+rect.width/2,rect.y+rect.height/2))};
    });
    assert(classAction.left>=classAction.bodyLeft-1&&classAction.right<=classAction.bodyRight+1&&classAction.clickable,'Action de sélection entièrement visible et cliquable');
    if(width<992) assert(classAction.height>=44,'Cible tactile de sélection');
    await captureModal('classeSelectorModal');
    await page.click(classButton);
    await page.waitForSelector('#transfertConfirmationModal.show',{visible:true});
    await page.waitForFunction(()=>document.getElementById('transfert-niveau-nom').textContent==='BTS 2');
    await captureModal('transfertConfirmationModal');
    await page.click('#transfert_oui');
    await page.waitForSelector('#etablissement_origine_input',{visible:true});
    await page.type('#etablissement_origine_input','Lycée de recette');
    await page.screenshot({path:path.join(output,width+'-transfert-origine.png')});
    await page.click('#confirmer-transfert-btn');
    await page.waitForFunction(()=>document.getElementById('available-places-info').textContent.includes('12'));
    assert.equal(transferRequests,beforeTransfer+1,'Un seul contrôle transfert');
    assert.equal(creationPlacesRequests,beforePlaces+1,'Un seul contrôle capacité');
    const creationPayload=await page.$eval('#inscriptionForm',form=>Object.fromEntries(new FormData(form)));
    assert.equal(creationPayload.classe_id,'17');
    assert.equal(creationPayload.est_transfert,'1');
    assert.equal(creationPayload.etablissement_origine,'Lycée de recette');
    assert.equal(await page.url(),origin+'/modals','Aucun rechargement lors du choix');
    await page.screenshot({path:path.join(output,width+'-creation-classe.png')});
    await page.evaluate(()=>{
      const host=document.getElementById('duplicate-modal-content');
      window.klassciRenderDuplicateCards(host,[{full_name:'<b>texte</b>',matricule:'TEST001',score:88,show_url:'javascript:alert(1)'}]);
      if(host.querySelector('.dupe-name b')||host.querySelector('.mark-duplicate').dataset.showUrl!=='#')throw Error('Le contenu serveur doit rester du texte et les URLs locales');
      window.klassciRenderDuplicateCards(host,[{full_name:'Dossier de test',score:88,show_url:location.origin+'//example.invalid/fiche'}]);
      const destination=host.querySelector('.mark-duplicate').dataset.showUrl;
      if(new URL(destination,location.href).origin!==location.origin)throw Error('Le chemin double slash ne doit pas changer d’origine au clic');
      window.klassciRenderDuplicateCards(host,[{full_name:'Dossier de test',score:88,show_url:'https://example.invalid/fiche'}]);
      if(host.querySelector('.mark-duplicate').dataset.showUrl!=='#')throw Error('Origine externe refusee');
      window.klassciRenderDuplicateCards(host,[{full_name:'Dossier de test',matricule:'TEST001',date_naissance:'2004-05-15',sexe:'F',score:88,confidence:'probable',breakdown:{nom:40,prenoms:35,date:13},show_url:'/esbtp/etudiants/17'}]);
    });
    assert.equal(await page.$eval('#duplicate-modal-content .view-duplicate',e=>e.dataset.showUrl),origin+'/esbtp/etudiants/17','La fiche locale doit rester accessible');
    await openModal('duplicateModal');
    await page.waitForSelector('#duplicateModal .dupe-card',{visible:true});
    await captureModal('duplicateModal');await closeModal('duplicateModal');
    assert.deepEqual(errors,[],'Erreurs JavaScript modales : '+errors.join('; '));
    // Nouveau document : contenu complet de création réellement rendu par Laravel,
    // pas le mini-formulaire de /modals. Aucun POST réel n'est envoyé.
    // Isoler la nouvelle inscription de la classe memorisee dans /modals.
    await page.evaluate(()=>{
      sessionStorage.removeItem('inscription_classe_id');
      sessionStorage.removeItem('inscription_classe_label');
    });
    const initialClasses=classRequests, initialFees=feeRequests, initialPlaces=allCreationPlacesRequests;
    await page.goto(origin+'/creation',{waitUntil:'networkidle0'});
    assert.equal(await page.$eval('#classe_id',e=>e.value),'','Nouvelle inscription sans classe memorisee');
    assert.equal(await page.$eval('#classe_display',e=>e.value),'');
    assert.equal(classRequests,initialClasses,'Aucun catalogue avant ouverture du selecteur');
    assert.equal(feeRequests,initialFees,'Aucun frais avant selection');
    assert.equal(allCreationPlacesRequests,initialPlaces,'Aucun controle capacite avant selection');
    await page.waitForSelector('#inscriptionForm #nom-field',{visible:true});
    assert(await page.$eval('#inscriptionForm',form=>form.querySelectorAll('input,select,textarea').length>20),'Le formulaire complet est attendu');
    await page.screenshot({path:path.join(output,width+'-creation-formulaire.png')});
    const beforeDup=duplicateRequests;
    await page.type('#nom-field','RECETTE');
    await page.type('#prenoms-field','Etudiant');
    await page.waitForSelector('#show-duplicates-modal',{visible:true});
    assert.equal(duplicateRequests,beforeDup+1,'La saisie rapide déclenche un seul contrôle doublon');
    await page.click('#show-duplicates-modal');
    await page.waitForSelector('#duplicateModal.show .dupe-card',{visible:true});
    assert.equal(await page.$eval('#duplicateModal .view-duplicate',button=>button.dataset.showUrl),origin+'/esbtp/etudiants/17');
    await page.screenshot({path:path.join(output,width+'-creation-doublon.png')});
    await page.click('#continue-with-duplicate');
    await page.waitForSelector('#duplicateModal',{hidden:true});
    assert.equal(await page.$eval('#duplicate_override',e=>e.value),'1');
    const fullClasses=classRequests, fullTransfer=transferRequests, fullPlaces=allCreationPlacesRequests, fullFees=feeRequests;
    await page.click('#selectClasseBtn');
    await page.waitForSelector('#classeSelectorModal.show .km-premium-select .au-select-trigger',{visible:true});
    await page.click('#classeSelectorModal .km-premium-select .au-select-trigger');
    await page.waitForSelector('#classeSelectorModal .au-select-option[data-option-value="filiere"]',{visible:true});
    await page.click('#classeSelectorModal .au-select-option[data-option-value="filiere"]');
    await page.type('#classe_search_query','genie civil');
    await page.waitForFunction(sel=>document.querySelectorAll(sel).length===1&&document.querySelector(sel).textContent.includes('Classe recette'),{},rows);
    assert.equal(classRequests,fullClasses+1,'Filtrage local dans le formulaire complet');
    await page.click(classButton);
    await page.waitForSelector('#transfertConfirmationModal.show',{visible:true});
    await page.click('#transfert_oui');
    await page.waitForSelector('#etablissement_origine_input',{visible:true});
    await page.type('#etablissement_origine_input','Lycée de recette');
    await page.click('#confirmer-transfert-btn');
    await page.waitForFunction(()=>document.getElementById('available-places-info').textContent.includes('12')&&document.getElementById('fraisContainer').textContent.includes('Aucun frais configuré'));
    const fullPayload=await page.$eval('#inscriptionForm',form=>Object.fromEntries(new FormData(form)));
    assert.equal(fullPayload.nom,'RECETTE');
    assert.equal(fullPayload.prenoms,'Etudiant');
    assert.equal(fullPayload.classe_id,'17');
    assert.equal(fullPayload.est_transfert,'1');
    assert.equal(fullPayload.etablissement_origine,'Lycée de recette');
    assert.equal(fullPayload.duplicate_override,'1');
    assert.equal(transferRequests,fullTransfer+1);
    assert.equal(allCreationPlacesRequests,fullPlaces+1);
    assert.equal(feeRequests,fullFees+1,'Un seul chargement des frais');
    assert.equal(page.url(),origin+'/creation','Pas de rechargement intégral');
    await page.$eval('#classe_display',e=>e.scrollIntoView({block:'center'}));
    await page.screenshot({path:path.join(output,width+'-creation-formulaire-classe.png')});
    assert.deepEqual(errors,[],'Erreurs JavaScript formulaire complet : '+errors.join('; '));
    report.push({width,geometry,historyLazy:true,dirtyGuard:true,lmd:true,validation422:true,save:true,modalGeometries,creationComplete:true});
   }catch(e){await page.screenshot({path:path.join(output,width+'-failure.png')}).catch(()=>{});report.push({width,error:String(e),stack:e.stack,pageErrors:errors,failedRequests});console.error('Recette '+width+'px :',e);}finally{await page.close();}
  }
  assert(report.length===4&&report.every(r=>!r.error),'Au moins une largeur a échoué : '+report.filter(r=>r.error).map(r=>r.width+'px '+r.error).join('; '));
 }finally{fs.writeFileSync(path.join(output,'report.json'),JSON.stringify(report,null,2));await browser.close();}
}
main().catch(e=>{console.error(e);process.exitCode=1;}).finally(()=>server.close());
