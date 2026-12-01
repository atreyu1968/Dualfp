'use strict';
const $=id=>document.getElementById(id);const amount=$('amount');if(amount){const calc=()=>{const hours=Math.min(2000,Math.max(0,Number($('hours').value)||0));const n=Math.min(100,Math.max(0,Math.floor(Number($('num').value)||0)));amount.textContent=(hours*n*Number(amount.dataset.rate)).toLocaleString('es-ES',{style:'currency',currency:'EUR'});};$('hours').addEventListener('input',calc);$('num').addEventListener('input',calc);calc();}
const cs=$('course-switch');if(cs)cs.addEventListener('change',()=>{location.href='index.php?'+new URLSearchParams({v:cs.dataset.view,c:cs.value});});
const search=$('search'),status=$('status-filter');
const municipality=$('municipality-filter'),siteSearch=$('site-search'),letter=$('dir-letter');
function directoryNorm(s){return String(s??'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().trim();}
function directorySiteMatch(row){
 if(!municipality&&!siteSearch)return true;
 const m=municipality?.value??'',q=directoryNorm(siteSearch?.value??'');if(!m&&!q)return true;
 let loc=[];try{loc=JSON.parse(row.dataset.locations||'[]');}catch{return false;}
 return loc.some(s=>(!m||(m==='__unknown'?!s.municipality:s.municipality===m))&&(!q||directoryNorm([s.name,s.detail,s.municipality].join(' ')).includes(q)));
}
if(search||status||municipality||siteSearch||letter){
 const rows=[...document.querySelectorAll('#directory tbody tr, #teacher-directory > [data-locations]')];
 const filter=()=>{let n=0;for(const row of rows){row.hidden=!(directoryNorm(row.textContent).includes(directoryNorm(search?.value??''))&&(!status?.value||(row.dataset.status||'').split('|').includes(status.value))&&directorySiteMatch(row)&&(!letter?.value||(()=>{const first=(row.dataset.name||'').trim().toUpperCase().charAt(0);const normalized=first==='Ñ'?'Ñ':directoryNorm(first).toUpperCase();return letter.value==='#'?!/^[A-ZÑ]$/.test(normalized):normalized===letter.value;})()));if(!row.hidden)n++;}
 const count=$('directory-count');if(count)count.textContent=n+' de '+rows.length+(letter?' empresas':' colaboraciones');};
 for(const el of [search,status,municipality,siteSearch,letter])if(el)el.addEventListener(el.tagName==='SELECT'?'change':'input',filter);filter();
}
const menu=document.getElementById('menu-toggle');if(menu){
 const mobile=matchMedia('(max-width:900px)'),sidebar=document.getElementById('main-sidebar');
 function setMenu(open,restore=false){open=!!open&&mobile.matches;document.body.classList.toggle('nav-open',open);menu.setAttribute('aria-expanded',String(open));menu.setAttribute('aria-label',open?'Cerrar menú':'Abrir menú');if(sidebar)sidebar.inert=mobile.matches&&!open;if(restore)menu.focus();}
 document.body.classList.add('nav-enhanced');setMenu(false);
 menu.addEventListener('click',()=>setMenu(!document.body.classList.contains('nav-open')));
 document.addEventListener('keydown',e=>{if(e.key==='Escape'&&document.body.classList.contains('nav-open'))setMenu(false,true);});
 document.querySelector('.shell')?.addEventListener('click',()=>{if(document.body.classList.contains('nav-open'))setMenu(false,true);});
 mobile.addEventListener('change',()=>setMenu(false));
}

/* Preparación local de correo: no realiza envíos. */
const mcTemplate=$('mc-template');
if(mcTemplate){
 const rows=[...document.querySelectorAll('#mc-table tbody tr')], checks=()=>rows.map(r=>r.querySelector('input[type=checkbox]'));
 const normalize=s=>s.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase();
 const tally=()=>{$('mc-count').textContent=checks().filter(c=>c.checked&&!c.disabled).length+' seleccionadas';};
 const apply=()=>{const kind=mcTemplate.selectedOptions[0].dataset.kind;
 for(const r of rows){const ok=r.dataset.kind===kind&&(!$('mc-zone').value||r.dataset.zone===$('mc-zone').value)&&(!$('mc-sector').value||r.dataset.sector===$('mc-sector').value)&&(!$('mc-group').value||r.dataset.group===$('mc-group').value)&&(!$('mc-pending').checked||r.dataset.pending==='yes')&&normalize(r.textContent).includes(normalize($('mc-search').value));r.hidden=!ok;const c=r.querySelector('input[type=checkbox]');c.disabled=!ok;if(!ok)c.checked=false;}tally();};
 for(const id of ['mc-template','mc-zone','mc-sector','mc-group','mc-pending'])$(id).addEventListener('change',apply);
 $('mc-search').addEventListener('input',apply);
 $('mc-select').addEventListener('click',()=>{for(const c of checks())if(!c.disabled)c.checked=true;tally();});
 $('mc-reset').addEventListener('click',()=>{for(const c of checks())c.checked=false;tally();});
 for(const c of checks())c.addEventListener('change',tally);apply();
}
for(const btn of document.querySelectorAll('[data-copy]'))btn.addEventListener('click',async()=>{
 const el=$(btn.dataset.copy),status=$('mc-copy-status');if(!el)return;
 try{await navigator.clipboard.writeText(el.value);if(status)status.textContent='Copiado al portapapeles.';}
 catch{el.focus();el.select();if(status)status.textContent='Texto seleccionado. Pulse Ctrl+C para copiar.';}
});

// Individual record directory filters.
{const table=document.getElementById('record-list');if(table){const q=document.getElementById('record-search'),g=document.getElementById('record-group'),st=document.getElementById('record-state'),count=document.getElementById('record-count');const rows=[...table.querySelectorAll('tbody tr')];const run=()=>{let n=0;for(const row of rows){row.hidden=!(directoryNorm(row.textContent).includes(directoryNorm(q?.value??''))&&(!g?.value||row.dataset.group===g.value)&&(!st?.value||row.dataset.state===st.value));if(!row.hidden)n++;}if(count)count.textContent=n+' de '+rows.length+' registros';};for(const el of [q,g,st])if(el)el.addEventListener(el.tagName==='SELECT'?'change':'input',run);run();}}

/* Selección del directorio: copia local, sin envío. */
{
 const table=$('directory'), panel=$('dir-selection');
 if(table&&panel){
  const checks=()=>[...table.querySelectorAll('.dir-select')];
  const visible=()=>checks().filter(c=>!c.closest('tr').hidden);
  const chosen=()=>checks().filter(c=>c.checked);
  const ids=()=>[...new Set(chosen().map(c=>c.value))];
  const mails=()=>[...new Set(chosen().flatMap(c=>JSON.parse(c.dataset.emails||'[]')))];
  const refresh=()=>{
   const selected=chosen(), emails=mails();
   $('dir-count').textContent=ids().length+' empresas · '+emails.length+' correos únicos · '+new Set(selected.filter(c=>JSON.parse(c.dataset.emails||'[]').length===0).map(c=>c.value)).size+' sin correo utilizable';
   $('dir-emails').value=emails.join($('dir-separator').value==='comma'?', ':$('dir-separator').value==='line'?'\n':'; ');
   $('dir-copy').disabled=!emails.length;
   if($('dir-trash'))$('dir-trash').disabled=!selected.length;
   const all=$('dir-all');all.checked=visible().length>0&&visible().every(c=>c.checked);all.indeterminate=visible().some(c=>c.checked)&&!all.checked;
  };
  $('dir-all').addEventListener('change',e=>{visible().forEach(c=>c.checked=e.target.checked);refresh();});
  $('dir-select-visible').addEventListener('click',()=>{visible().forEach(c=>c.checked=true);refresh();});
  $('dir-select-all').addEventListener('click',()=>{checks().forEach(c=>c.checked=true);refresh();});
  $('dir-clear').addEventListener('click',()=>{checks().forEach(c=>c.checked=false);refresh();});
  for(const c of checks())c.addEventListener('change',()=>{checks().filter(x=>x.value===c.value).forEach(x=>x.checked=c.checked);refresh();});
  for(const el of [search,status,municipality,siteSearch,letter])if(el)el.addEventListener(el.tagName==='SELECT'?'change':'input',()=>{checks().filter(c=>c.closest('tr').hidden).forEach(c=>c.checked=false);refresh();});
  $('dir-separator').addEventListener('change',refresh);
  $('dir-copy').addEventListener('click',async()=>{const el=$('dir-emails');try{await navigator.clipboard.writeText(el.value);$('dir-copy-status').textContent='Copiado. Pegue las direcciones en CCO.';}catch{el.focus();el.select();$('dir-copy-status').textContent='Pulse Ctrl+C para copiar.';}});
  const form=$('dir-trash-form');if(form)form.addEventListener('submit',e=>{const selected=ids();if(!selected.length||selected.length>1000||!confirm('¿Enviar '+selected.length+' empresas a la papelera del directorio general? Afecta a todos los cursos.')){e.preventDefault();return;}/* Selected checkboxes are associated with the form through their native form attribute. */});

  refresh();
 }
}

for(const f of document.querySelectorAll('.dir-single-trash'))f.addEventListener('submit',e=>{if(!confirm('¿Enviar esta empresa a la papelera del directorio general? Afecta a todos los cursos.'))e.preventDefault();});

{const select=document.getElementById('pc-select-visible'),clear=document.getElementById('pc-clear-selection'),count=document.getElementById('pc-selection-count');if(select&&clear&&count){const boxes=[...document.querySelectorAll('#directory input[name="selected[]"]')];const update=()=>{count.textContent=boxes.filter(b=>b.checked).length+' de 50 seleccionadas';};select.addEventListener('click',()=>{let n=boxes.filter(b=>b.checked).length;for(const b of boxes){if(n>=50)break;if(!b.checked&&!b.closest('tr').hidden){b.checked=true;n++;}}update();});clear.addEventListener('click',()=>{boxes.forEach(b=>b.checked=false);update();});boxes.forEach(b=>b.addEventListener('change',()=>{if(boxes.filter(x=>x.checked).length>50)b.checked=false;update();}));update();}}

// Submit the course selector directly; retain the button as a no-JS fallback.
(function(){const el=document.getElementById('top-course-select');if(!el||!el.form)return;const go=el.form.querySelector('.top-course-go');if(go)go.hidden=true;el.addEventListener('change',()=>el.form.requestSubmit());})();

// Dependent location selectors scoped to their own form.
document.querySelectorAll('.location-cascade').forEach(box=>{const cat=JSON.parse(box.dataset.catalogue||'{}'),m=box.querySelector('[name=municipality]'),l=box.querySelector('[name=locality]'),p=box.querySelector('[name=postal_code]');if(!m||!l||!p)return;function fill(sel,values,label){sel.replaceChildren(new Option(label,''),...values.map(v=>new Option(v,v)));}function postcodes(){const codes=cat[m.value]?.[l.value]||[];fill(p,codes,'Seleccione código postal');if(codes.length===1)p.value=codes[0];}m.addEventListener('change',()=>{fill(l,Object.keys(cat[m.value]||{}),'Seleccione localidad');postcodes();});l.addEventListener('change',postcodes);});

(function(){const el=document.getElementById('top-role-select');if(!el||!el.form)return;const b=el.form.querySelector('.top-role-go');if(b)b.hidden=true;el.addEventListener('change',()=>el.form.requestSubmit());})();

(function(){const q=document.getElementById('company-student-search');if(q)q.addEventListener('input',()=>document.querySelectorAll('#company-student-table tbody tr').forEach(r=>r.hidden=!r.textContent.toLocaleLowerCase('es').includes(q.value.toLocaleLowerCase('es'))));})();

(function(){const q=document.getElementById('message-search');if(q)q.addEventListener('input',()=>document.querySelectorAll('.message-thread').forEach(t=>t.hidden=!t.textContent.toLocaleLowerCase('es').includes(q.value.toLocaleLowerCase('es'))));})();

(function(){const e=document.getElementById('top-group-select');if(e)e.addEventListener('change',()=>e.form.requestSubmit());})();

(function(){const q=document.getElementById('shared-search');if(q)q.addEventListener('input',()=>document.querySelectorAll('#shared-list tbody tr').forEach(r=>r.hidden=!r.textContent.toLocaleLowerCase('es').includes(q.value.toLocaleLowerCase('es'))));})();

(function(){const box=document.getElementById('ga-editor');if(!box)return;const data=JSON.parse(box.dataset.companies||'{}'),rows=[...box.querySelectorAll('tbody tr')],filter=document.getElementById('ga-filter'),warning=document.getElementById('ga-warning');const sel=(r,k)=>r.querySelector('[data-ga-field="'+k+'"]');function fill(s,items){if(!s)return;s.replaceChildren(new Option('Sin indicar',''),...Object.entries(items||{}).map(([k,v])=>new Option(v,k)));}function refresh(){const counts=Object.fromEntries(Object.entries(data).map(([k,v])=>[k,v.used]));for(const r of rows){const old=r.dataset.gaOriginal,now=sel(r,'company')?.value??old;if(old!==now){if(Object.hasOwn(counts,old))counts[old]--;if(Object.hasOwn(counts,now))counts[now]++;}r.hidden=filter?.value==='pending'?!!now:filter?.value==='assigned'?!now:false;}let bad=[];for(const [k,v] of Object.entries(data)){const n=counts[k];for(const el of document.querySelectorAll('[data-ga-used]'))if(el.dataset.gaUsed===k)el.textContent=n;for(const el of document.querySelectorAll('[data-ga-free]'))if(el.dataset.gaFree===k)el.textContent=v.capacity-n;if(n>v.capacity)bad.push(v.name);}if(warning)warning.textContent=bad.length?'Capacidad superada: '+bad.join(', ')+'. Revise las asignaciones antes de guardar.':'Disponibilidad actualizada según los cambios pendientes de guardar.';}for(const r of rows)sel(r,'company')?.addEventListener('change',()=>{const v=data[sel(r,'company').value];fill(sel(r,'site'),v?.sites);fill(sel(r,'tutor'),v?.tutors);refresh();});filter?.addEventListener('change',refresh);refresh();})();

(function(){const box=document.getElementById('ga-editor'),company=document.getElementById('ga-bulk-company');if(!box||!company)return;const data=JSON.parse(box.dataset.companies||'{}'),rows=[...box.querySelectorAll('tbody tr')],site=document.getElementById('ga-bulk-site'),tutor=document.getElementById('ga-bulk-tutor'),status=document.getElementById('ga-selected');const pick=r=>r.querySelector('[data-ga-pick]'),sel=(r,k)=>r.querySelector('[data-ga-field="'+k+'"]');function fill(s,items){s.replaceChildren(new Option('Sin indicar',''),...Object.entries(items||{}).map(([k,v])=>new Option(v,k)));}function report(){status.textContent=rows.filter(r=>pick(r).checked&&!r.hidden).length+' visibles seleccionados';}company.addEventListener('change',()=>{fill(site,data[company.value]?.sites);fill(tutor,data[company.value]?.tutors);});document.getElementById('ga-select-visible').addEventListener('click',()=>{rows.forEach(r=>pick(r).checked=!r.hidden);report();});document.getElementById('ga-clear').addEventListener('click',()=>{rows.forEach(r=>pick(r).checked=false);report();});rows.forEach(r=>pick(r).addEventListener('change',report));document.getElementById('ga-filter').addEventListener('change',report);document.getElementById('ga-bulk-apply').addEventListener('click',()=>{const chosen=rows.filter(r=>pick(r).checked&&!r.hidden);if(!chosen.length){status.textContent='Seleccione al menos un alumno visible';return;}const target=company.value;if(target){let projected=rows.filter(r=>!chosen.includes(r)&&sel(r,'company').value===target).length+chosen.length;const external=data[target].used-rows.filter(r=>r.dataset.gaOriginal===target).length;if(projected+external>data[target].capacity){status.textContent='No hay plazas suficientes para la selección';return;}}for(const r of chosen){const s=sel(r,'company');s.value=target;s.dispatchEvent(new Event('change'));sel(r,'site').value=site.value;sel(r,'tutor').value=tutor.value;pick(r).checked=false;}status.textContent=chosen.length+' cambios preparados, pendientes de guardar';});report();})();

(function(){
 const box=document.getElementById('ga-editor'),generate=document.getElementById('ga-suggest'),apply=document.getElementById('ga-suggest-apply'),out=document.getElementById('ga-suggestion-result');if(!box||!generate||!apply||!out)return;
 const data=JSON.parse(box.dataset.companies||'{}'),rows=[...box.querySelectorAll('tbody tr')],sel=(r,k)=>r.querySelector('[data-ga-field="'+k+'"]');let plan=[],snapshot='';
 const state=()=>JSON.stringify(rows.map(r=>['company','site','tutor'].map(k=>sel(r,k).value)));
 function free(){const n=Object.fromEntries(Object.entries(data).map(([k,v])=>[k,v.capacity-v.used]));for(const r of rows){const old=r.dataset.gaOriginal,now=sel(r,'company').value;if(old!==now){if(Object.hasOwn(n,old))n[old]++;if(Object.hasOwn(n,now))n[now]--;}}return n;}
 function render(msg){out.replaceChildren();const p=document.createElement('p');p.textContent=msg;out.append(p);if(!plan.length)return;const table=document.createElement('table'),head=table.createTHead().insertRow();for(const t of ['Alumno/a','Empresa','Centro','Motivo']){const th=document.createElement('th');th.textContent=t;head.append(th);}const body=table.createTBody();for(const x of plan){const tr=body.insertRow();for(const t of [x.row.cells[1].textContent,data[x.company].name,data[x.company].sites[x.site]||'Por confirmar',x.reason])tr.insertCell().textContent=t;}out.append(table);}
 generate.addEventListener('click',()=>{plan=[];snapshot=state();const available=free(),pending=rows.filter(r=>!r.dataset.gaOriginal&&!sel(r,'company').value),fallback=document.getElementById('ga-suggest-fallback').checked;const candidates=new Map();
 for(const row of pending){const options=[];for(const [id,v] of Object.entries(data)){if(available[id]<=0)continue;let best=null;for(const loc of v.locations||[]){const mobility=JSON.parse(row.dataset.gaMobility||'{}'),preferred=(mobility.preferred||'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().replace(/[^a-z0-9]+/g,' ').trim(),target=preferred||row.dataset.gaMunicipality;const same=!!target&&target===loc.municipality;if(mobility.restriction==='municipality'&&!same)continue;const exact=same&&row.dataset.gaMunicipality===loc.municipality&&!!row.dataset.gaLocality&&row.dataset.gaLocality===loc.locality;const score=exact?3:same?2:0;if(!best||score>best.score)best={company:id,site:score>0?loc.site:'',score,reason:exact?'Misma localidad':same?(preferred?'Municipio preferido':'Mismo municipio'):'Ubicación no coincidente o desconocida; revisar'};}if(best&&(best.score||fallback))options.push(best);}options.sort((a,b)=>b.score-a.score||data[a.company].name.localeCompare(data[b.company].name,'es'));candidates.set(row,options);}
 // Constrained students first; allocate known geographic matches before fallback.
 pending.sort((a,b)=>candidates.get(a).filter(x=>x.score).length-candidates.get(b).filter(x=>x.score).length);
 const done=new Set();for(const phase of [1,0]){if(phase===0&&!fallback)continue;for(const row of pending){if(done.has(row))continue;const best=candidates.get(row).find(x=>(phase?x.score>0:true)&&available[x.company]>0);if(!best)continue;available[best.company]--;done.add(row);plan.push({...best,row});}}
 apply.disabled=!plan.length;render(plan.length+' propuestas · '+(pending.length-plan.length)+' pendientes sin propuesta. Revise las ubicaciones antes de trasladarlas.');
 });
 apply.addEventListener('click',()=>{if(state()!==snapshot){plan=[];apply.disabled=true;render('El listado ha cambiado. Genere una nueva propuesta.');return;}const n=plan.length;for(const x of plan){const s=sel(x.row,'company');s.value=x.company;s.dispatchEvent(new Event('change'));sel(x.row,'site').value=x.site;}plan=[];apply.disabled=true;render(n+' propuestas trasladadas al listado. Revise y confirme con Guardar todas las asignaciones.');});
})();

(function(){const q=document.getElementById('ga-geo-search');if(!q)return;const norm=s=>s.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase();q.addEventListener('input',()=>document.querySelectorAll('#ga-geo-sites tbody tr').forEach(r=>r.hidden=!norm(r.textContent).includes(norm(q.value))));})();

(function(){const q=document.getElementById('ga-geo-search');if(!q)return;for(const b of document.querySelectorAll('[data-ga-region]'))b.addEventListener('click',()=>{q.value=b.dataset.gaRegion;q.dispatchEvent(new Event('input'));q.scrollIntoView({block:'nearest'});});})();


// Progressive enhancement: keep the current menu section expanded, never hide links without JS.
(function(){
 const nav=document.querySelector('.sidebar nav');if(!nav)return;
 const labels=[...nav.children].filter(el=>el.classList.contains('navlabel'));if(!labels.length)return;
 const groups=[];
 for(const label of labels){
  const group=document.createElement('details');group.className='side-nav-group';group.setAttribute('name','dualfp-sidebar-sections');
  const summary=document.createElement('summary');summary.textContent=label.textContent;group.append(summary);
  const links=document.createElement('div');links.className='side-nav-links';group.append(links);
  let next=label.nextElementSibling;
  while(next&&!next.classList.contains('navlabel')&&!next.classList.contains('side-nav-group')){const following=next.nextElementSibling;links.append(next);next=following;}
  label.replaceWith(group);groups.push(group);
 }
 const selected=[...groups].reverse().find(g=>g.querySelector('a.selected,[aria-current="page"]'))||groups[0];
 selected.open=true;
 for(const group of groups)group.addEventListener('toggle',()=>{if(group.open)for(const other of groups)if(other!==group&&other.open)other.open=false;});
})();

(function(){for(const root of document.querySelectorAll('.fc-months')){const select=root.querySelector('.fc-month-select');if(!select)continue;const update=()=>{for(const panel of root.querySelectorAll('.fc-month'))panel.hidden=panel.dataset.month!==select.value;};select.addEventListener('change',update);update();}})();

/* Feedback while waiting for an authorized AI request; never retry automatically. */
for(const form of document.querySelectorAll('form')){
 const action=form.querySelector('input[name="action"]')?.value;
 if(!['aw_search','au_search'].includes(action))continue;
 const panel=form.querySelector('[data-ai-wait]'),submit=form.querySelector('button[type="submit"],button:not([type])');
 if(!panel||!submit)continue;
 const status=panel.querySelector('[data-ai-status]'),elapsed=panel.querySelector('[data-ai-elapsed]'),detail=panel.querySelector('[data-ai-detail]'),bar=panel.querySelector('progress');
 let busy=false;
 form.addEventListener('submit',async e=>{
  e.preventDefault();if(busy)return;busy=true;
  const data=new URLSearchParams(new FormData(form)),start=performance.now(),original=submit.textContent;
  panel.hidden=false;bar.hidden=false;panel.classList.remove('ai-wait-error');status.textContent=action==='aw_search'?'Prospección en curso…':'Verificación en curso…';detail.textContent='Esperando la respuesta de la IA y sus fuentes. No se conoce el porcentaje real de avance. No repita la solicitud.';elapsed.textContent='0 s';
  submit.disabled=true;submit.textContent='Consultando IA…';
  const timer=setInterval(()=>{elapsed.textContent=Math.floor((performance.now()-start)/1000)+' s';},1000);
  let navigating=false;
  try{
   // The hidden input named "action" shadows HTMLFormElement.action.
   // Resolve the attribute itself, not the named property, against the current document.
   const endpoint=new URL(form.getAttribute('action')||location.href,location.href);
   if(endpoint.origin!==location.origin)throw new Error('Invalid local form endpoint');
   const response=await fetch(endpoint.href,{method:'POST',body:data,credentials:'same-origin',redirect:'follow',cache:'no-store'});
   if(response.ok&&response.redirected&&new URL(response.url).origin===location.origin){
    status.textContent='Respuesta recibida. Abriendo resultados…';navigating=true;location.assign(response.url);return;
   }
   let msg='HTTP '+response.status;
   try{const doc=new DOMParser().parseFromString(await response.text(),'text/html');const p=doc.querySelector('.error-card h1 + p');if(p)msg+=' · '+p.textContent.slice(0,500);}catch{}
   status.textContent='No se pudo confirmar la consulta';detail.textContent=msg+'. Compruebe los resultados y el consumo de API antes de repetir.';
  }catch{status.textContent='Conexión interrumpida';detail.textContent='No se sabe si el proveedor procesó la solicitud. Compruebe los resultados y el consumo de API antes de repetir.';}
  finally{clearInterval(timer);if(!navigating){busy=false;submit.disabled=false;submit.textContent=original;bar.hidden=true;panel.classList.add('ai-wait-error');}}
 });
}


/* Calendar planner: progressive enhancement, server preview is authoritative. */
for(const root of document.querySelectorAll('.fc-planner')){
 const form=root.closest('form'),mode=form.querySelector('[name="mode"]'),month=root.querySelector('[data-fc-month]');
 const updateMode=()=>{for(const panel of root.querySelectorAll('[data-fc-mode]')){panel.hidden=panel.dataset.fcMode!==mode.value;if(!panel.hidden)panel.open=true;}};
 const updateMonth=()=>{for(const panel of root.querySelectorAll('[data-fc-month-panel]'))panel.hidden=panel.dataset.fcMonthPanel!==month.value;};
 const duration=v=>{const m=/^(\d{1,2}):([0-5]\d)$/.exec(v);return m?Math.min(720,Number(m[1])*60+Number(m[2])):0;};
 const fmt=m=>Math.floor(m/60)+' h '+String(m%60).padStart(2,'0')+' min';
 const updateHours=()=>{let sum=0;for(let j=0;j<6;j++){let n=0;for(let k=1;k<=7;k++)n+=duration(form.elements.namedItem('segments['+j+'][w'+k+']').value);root.querySelectorAll('[data-fc-segment-total]')[j].textContent='Horas semanales: '+fmt(n);const start=form.elements.namedItem('segments['+j+'][start]').value,end=form.elements.namedItem('segments['+j+'][end]').value;if(!start||!end||start>end)continue;const d=new Date(start+'T12:00:00Z'),last=new Date(end+'T12:00:00Z');for(let i=0;i<366&&d<=last;i++,d.setUTCDate(d.getUTCDate()+1)){const iso=d.toISOString().slice(0,10),k=d.getUTCDay()||7;if(!root.querySelector('input[name="dates[]"][value="'+iso+'"]:disabled'))sum+=duration(form.elements.namedItem('segments['+j+'][w'+k+']').value);}}root.querySelector('[data-fc-estimate]').textContent='Estimación del patrón sin excepciones individuales: '+fmt(sum)+'. La revisión del servidor calcula las horas definitivas.';};
 root.querySelector('[data-fc-select]').addEventListener('click',()=>{const list=[...root.querySelectorAll('input[name="students[]"]')],all=list.every(x=>x.checked);for(const x of list)x.checked=!all;});
 mode.addEventListener('change',updateMode);month.addEventListener('change',updateMonth);root.addEventListener('input',e=>{if(e.target.name?.startsWith('segments['))updateHours();});updateMode();updateMonth();updateHours();
}


/* Global selection; sequential requests in blocks of 20. No automatic retries. */
for(const root of document.querySelectorAll('[data-aq-root]')){
 const start=root.querySelector('[data-aq-start]');if(!start)continue;
 const stop=root.querySelector('[data-aq-stop]'),consent=root.querySelector('[data-aq-consent]'),progress=root.querySelector('[data-aq-progress]'),bar=progress.querySelector('progress'),status=root.querySelector('[data-aq-status]'),elapsed=root.querySelector('[data-aq-time]'),mode=root.querySelector('[data-aq-mode]'),retry=root.querySelector('[data-aq-retry]'),count=root.querySelector('[data-aq-count]');
 const list=()=>[...root.querySelectorAll('[data-aq-item]')];const all=JSON.parse(root.dataset.aqAll||'[]');let running=false,halt=false,selected=new Map(list().filter(x=>x.checked).map(x=>[x.value,x.dataset.name]));
 const master=root.querySelector('[data-aq-master]');function sync(){list().forEach(x=>x.checked=selected.has(x.value));if(master){master.checked=all.length>0&&all.every(x=>selected.has(x.id));master.indeterminate=!master.checked&&selected.size>0;}count.textContent=selected.size+' fichas seleccionadas · '+Math.ceil(selected.size/20)+' bloques de hasta 20.';}if(master)master.addEventListener('change',()=>{if(running){sync();return;}selected=master.checked?new Map(all.map(x=>[x.id,x.name])):new Map();sync();});
 list().forEach(x=>x.addEventListener('change',()=>{if(x.checked)selected.set(x.value,x.dataset.name);else selected.delete(x.value);sync();}));
 root.querySelector('[data-aq-select]')?.addEventListener('click',()=>{if(!running){list().forEach(x=>selected.set(x.value,x.dataset.name));sync();}});
 root.querySelector('[data-aq-select-all]')?.addEventListener('click',()=>{if(!running){selected=new Map(all.map(x=>[x.id,x.name]));sync();}});
 root.querySelector('[data-aq-clear]')?.addEventListener('click',()=>{if(!running){selected.clear();sync();}});
 root.addEventListener('aq-revision',e=>{const target=all.find(x=>x.id===e.detail.id);if(target)target.revision=e.detail.revision;});
 sync();stop.addEventListener('click',()=>{halt=true;stop.disabled=true;});
 const approve=root.querySelector('[data-aq-approve]'),approveConsent=root.querySelector('[data-aq-approve-confirm]'),approveResult=root.querySelector('[data-aq-approve-result]');
 approve?.addEventListener('click',async()=>{
  if(running)return;if(!approveConsent.checked){approveResult.textContent='Confirme la revisión de las fuentes.';return;}
  const targets=all.filter(x=>selected.has(x.id)&&x.revision);
  if(!targets.length){approveResult.textContent='No hay propuestas vigentes entre las fichas seleccionadas. Recargue el listado de propuestas pendientes.';return;}
  running=true;approve.disabled=true;start.disabled=true;let done=0,applied=0,issues=0;const messages=[];
  try{for(const t of targets){
   const b=new URLSearchParams({action:'aq_apply_json',csrf:root.dataset.csrf,e:t.id,revision:t.revision,confirm:'yes',all_fields:'yes'});
   const response=await fetch(location.href,{method:'POST',body:b,credentials:'same-origin',cache:'no-store',redirect:'error'});const r=await response.json();
   if(!response.ok&&![400,409].includes(response.status))throw new Error(r.error||'HTTP '+response.status);
   done++;applied+=(r.applied||[]).length;issues+=Object.keys(r.blocked||{}).length+(r.error?1:0);
   if(r.error||Object.keys(r.blocked||{}).length)messages.push(t.name+': '+(r.error||Object.values(r.blocked).join(' · ')));
   if(r.revision)t.revision=r.remaining?r.revision:'';
   const row=list().find(x=>x.value===t.id)?.closest('.aq-record');if(row&&r.state)row.querySelector('[data-aq-row-status]').textContent=r.state;if(row){const form=row.querySelector('form:has([name=action][value=aq_apply])');if(form){if(r.revision)form.querySelector('[name=revision]').value=r.revision;for(const k of r.applied||[]){const x=[...form.querySelectorAll('input[name="fields[]"]')].find(x=>x.value===k);if(x)x.closest('tr').remove();}if(r.remaining===0)form.hidden=true;}}
   approveResult.textContent=done+'/'+targets.length+' fichas · '+applied+' campos guardados · '+issues+' incidencias.';
  }}catch(e){messages.push('Cola detenida: '+e.message+'; no se repite automáticamente.');}
  finally{running=false;approve.disabled=false;start.disabled=false;approveConsent.checked=false;approveResult.textContent=done+'/'+targets.length+' fichas · '+applied+' campos guardados · '+issues+' incidencias. '+messages.join(' | ')+' Recargue para consultar las propuestas restantes.';}
 });
 start.addEventListener('click',async()=>{
  if(running)return;const items=[...selected];progress.hidden=false;
  if(!consent.checked||!items.length){status.textContent='Seleccione fichas y autorice la operación.';return;}
  running=true;halt=false;start.disabled=true;stop.disabled=false;consent.disabled=true;mode.disabled=true;retry.disabled=true;list().forEach(x=>x.disabled=true);bar.max=items.length;bar.value=0;
  let completed=0,proposed=0,filled=0,failed=false,begin=Date.now();const tick=setInterval(()=>elapsed.textContent='Tiempo total: '+Math.floor((Date.now()-begin)/1000)+' s',500);
  try{
   for(let offset=0;offset<items.length&&!halt&&!failed;offset+=20){
    const block=items.slice(offset,offset+20),number=Math.floor(offset/20)+1,total=Math.ceil(items.length/20);
    for(const [id,name] of block){
     if(halt)break;const ts=Date.now();status.textContent='Bloque '+number+'/'+total+' · Analizando '+(completed+1)+'/'+items.length+': '+name;
     const body=new URLSearchParams({action:'aq_step',csrf:root.dataset.csrf,e:id,confirm:'yes',mode:mode.value,retry:retry.checked?'yes':'no'});
     const response=await fetch(location.href,{method:'POST',body,credentials:'same-origin',cache:'no-store',redirect:'error'});let result;
     try{result=await response.json();}catch{throw new Error('Respuesta no confirmada (HTTP '+response.status+'). Compruebe el consumo antes de repetir.');}
     if(!response.ok)throw new Error(result.error||'HTTP '+response.status);
     completed++;proposed+=Number(result.fields)||0;filled+=Number(result.filled)||0;bar.value=completed;const row=list().find(x=>x.value===id)?.closest('.aq-record')?.querySelector('[data-aq-row-status]');if(row)row.textContent=result.state;
     status.textContent='Bloque '+number+'/'+total+' · '+completed+'/'+items.length+' · '+name+' · '+result.state;
     if(result.stop){failed=true;status.textContent+=' · '+(result.note||'Error de consulta');break;}
     if(completed<items.length&&!halt&&!result.skipped){const until=ts+16000;while(!halt&&Date.now()<until){status.textContent='Bloque '+number+'/'+total+' · '+completed+'/'+items.length+' · Siguiente consulta en '+Math.ceil((until-Date.now())/1000)+' s';await new Promise(r=>setTimeout(r,500));}}
    }
   }
  }catch(e){failed=true;status.textContent='Cola detenida: '+e.message;}
  finally{clearInterval(tick);running=false;stop.disabled=true;start.disabled=false;consent.disabled=false;mode.disabled=false;retry.disabled=false;list().forEach(x=>x.disabled=false);elapsed.textContent='Procesadas en esta ejecución: '+completed+'/'+items.length+' · '+filled+' campos completados directamente · '+proposed+' campos propuestos. Recargue la página para revisar los resultados guardados.';if(!failed)status.textContent=halt?'Lote detenido por el usuario.':'Lote finalizado.';}
 });
}

/* Individual approval uses the same server validator and keeps errors beside the proposal. */
for(const form of document.querySelectorAll('form')){
 if(form.querySelector('[name=action]')?.value!=='aq_apply')continue;
 const fields=()=>[...form.querySelectorAll('input[name="fields[]"]')],result=form.querySelector('[data-aq-apply-result]'),submit=form.querySelector('button[type=submit]');
 form.querySelector('[data-aq-fields-all]')?.addEventListener('click',()=>fields().forEach(x=>x.checked=true));
 form.querySelector('[data-aq-fields-none]')?.addEventListener('click',()=>fields().forEach(x=>x.checked=false));
 form.addEventListener('submit',async e=>{
  e.preventDefault();if(submit.disabled)return;if(!fields().some(x=>x.checked)){result.textContent='Marque al menos un dato propuesto.';return;}
  const body=new URLSearchParams(new FormData(form));body.set('action','aq_apply_json');submit.disabled=true;
  try{const response=await fetch(location.href,{method:'POST',body,credentials:'same-origin',cache:'no-store',redirect:'error'});const r=await response.json();
   result.textContent=(r.error||((r.applied||[]).length+' campos incorporados.'))+' '+Object.entries(r.blocked||{}).map(([k,v])=>k+': '+v).join(' · ');
   if(r.revision){form.querySelector('[name=revision]').value=r.revision;form.dispatchEvent(new CustomEvent('aq-revision',{bubbles:true,detail:{id:form.querySelector('[name=e]').value,revision:r.remaining?r.revision:''}}));}
   for(const k of r.applied||[]){const x=fields().find(x=>x.value===k);if(x)x.closest('tr').remove();}
   if(r.remaining===0){submit.hidden=true;form.querySelector('[name=confirm]').disabled=true;}
   else form.querySelector('[name=confirm]').checked=false;
  }catch{result.textContent='No se pudo confirmar el resultado. Recargue la ficha antes de repetir.';}
  finally{submit.disabled=false;}
 });
}


/* Territorial research: one persisted API request at a time; stop after current. */
for(const root of document.querySelectorAll('[data-tp-root]')){
 const start=root.querySelector('[data-tp-start]'),stop=root.querySelector('[data-tp-stop]'),confirm=root.querySelector('[data-tp-confirm]'),progress=root.querySelector('[data-tp-progress]'),status=root.querySelector('[data-tp-status]'),count=root.querySelector('[data-tp-count]');let running=false,halt=false,revision=root.dataset.revision,refreshRequired=false;
 stop.addEventListener('click',()=>{halt=true;stop.disabled=true;});
 start.addEventListener('click',async()=>{
  if(running)return;if(refreshRequired){location.reload();return;}if(!confirm.checked){status.textContent='Autorice las peticiones restantes.';return;}
  running=true;halt=false;start.disabled=true;stop.disabled=false;confirm.disabled=true;
  try{while(!halt){
   const b=new URLSearchParams({action:'tp_step',csrf:root.dataset.csrf,job:root.dataset.job,revision,confirm:'yes'});
   const previous=status.textContent;let sec=0;status.textContent='Consultando: '+previous;
   const tick=setInterval(()=>{sec++;count.textContent='Tiempo de la petición: '+sec+' s';},1000);
   let r;try{const res=await fetch(location.href,{method:'POST',body:b,credentials:'same-origin',cache:'no-store',redirect:'error'});r=await res.json();if(!res.ok)throw new Error(r.error||'HTTP '+res.status);}finally{clearInterval(tick);}
   revision=r.revision||revision;progress.value=r.done;count.textContent=r.done+'/'+r.budget+' peticiones · '+r.new+' nuevas · '+r.known+' conocidas · '+r.verified+' comprobadas · '+(r.ready??0)+' con contacto completo · '+(r.missing??0)+' pendientes de contacto';
   if(r.stop){status.textContent=r.state+(r.last?.note?' · '+r.last.note:'')+'. Actualizando resultados guardados…';refreshRequired=true;location.reload();break;}
   status.textContent=r.next||'Siguiente fase';
   if(r.wait){for(let i=r.wait;i>0&&!halt;i--){count.textContent='Intervalo de API: '+i+' s';await new Promise(resolve=>setTimeout(resolve,1000));}}
  }}catch(e){refreshRequired=true;confirm.checked=false;status.textContent='Conexión interrumpida: '+e.message+'. No se repetirá la consulta. Pulse Actualizar resultados guardados para comprobar el estado y el consumo.';}
  finally{running=false;stop.disabled=true;start.disabled=false;confirm.disabled=false;if(halt&&!refreshRequired){refreshRequired=true;location.reload();}if(refreshRequired){start.textContent='Actualizar resultados guardados';confirm.checked=false;confirm.disabled=true;}}
 });
}
for(const button of document.querySelectorAll('[data-tp-select]'))button.addEventListener('click',()=>{const fields=[...button.closest('form').querySelectorAll('input[name="selected[]"]')],all=fields.every(x=>x.checked);fields.forEach(x=>x.checked=!all);});

/* Public source candidate page selection: never selects hidden or imported rows. */
for(const button of document.querySelectorAll('[data-ps-select]')){
 button.addEventListener('click',()=>{
  const form=button.closest('form');if(!form)return;
  for(const item of form.querySelectorAll('input[name="references[]"]:not(:disabled), input[name="professional_ids[]"]:not(:disabled), input[name="result_ids[]"]:not(:disabled), input[name="discovery_company_ids[]"]:not(:disabled), input[name="discovery_research_ids[]"]:not(:disabled), input[name="discovery_pairs[]"]:not(:disabled), input[name="discovery_create_ids[]"]:not(:disabled)'))item.checked=button.dataset.psSelect==='all';
 });
}


// Label printing uses a dedicated read-only POST, never the directory trash form.
for(const form of document.querySelectorAll('form[data-label-kind]')){
 const kind=form.dataset.labelKind;
 const rows=()=>[...document.querySelectorAll(kind==='student'?'#student-filtered-list tbody tr[data-label-id]':'#directory tbody tr')].filter(r=>!r.hidden);
 const box=r=>r.querySelector(kind==='student'?'.student-label-check':'.dir-select');
 const status=form.querySelector('[data-label-status]');
 const all=form.querySelector('[data-label-select-all]'),none=form.querySelector('[data-label-clear]');
 if(all)all.addEventListener('click',()=>{rows().forEach(r=>{const c=box(r);if(c)c.checked=true;});});
 if(none)none.addEventListener('click',()=>{rows().forEach(r=>{const c=box(r);if(c)c.checked=false;});});
 form.addEventListener('submit',e=>{
  const selected=form.elements.label_scope.value==='selected';
  const ids=[...new Set(rows().map(r=>{const c=box(r);return c&&(!selected||c.checked)?c.value:'';}).filter(Boolean))];
  if(!ids.length||ids.length>1000){e.preventDefault();status.textContent=ids.length?'Máximo 1.000 etiquetas por descarga. Reduzca los filtros.':'No hay fichas visibles que cumplan la selección.';return;}
  form.elements.label_ids.value=JSON.stringify(ids);
  status.textContent=ids.length+' etiquetas preparadas para descargar.';
 });
}
