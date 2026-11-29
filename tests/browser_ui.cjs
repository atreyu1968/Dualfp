'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs'),os=require('node:os'),path=require('node:path');
const {spawn,execFileSync}=require('node:child_process');
const net=require('node:net');
const {chromium}=require('playwright');
const root=path.resolve(__dirname,'..');
const check=(ok,message)=>{assert.ok(ok,message);console.log('OK '+message);};
(async()=>{
 assert.ok(!fs.existsSync('/etc/fpdual/config.php'),'Never run against production');
 const tmp=fs.mkdtempSync(path.join(os.tmpdir(),'dualfp-browser-'));
 let server,browser;
 try{
  const app=path.join(tmp,'app'),data=path.join(tmp,'data');fs.cpSync(root,app,{recursive:true,filter:p=>!['.git','node_modules'].includes(path.basename(p))});fs.mkdirSync(data);
  fs.copyFileSync(path.join(root,'tests/fixture.json'),path.join(data,'seed.json'));
  fs.writeFileSync(path.join(app,'postal-tenerife.csv'),'codigo_postal,municipio_nombre,entidad_singular_nombre,nucleo_nombre\n38650,Arona,Cristianos (Los),Los Cristianos\n38686,Guía de Isora,Alcalá,Alcalá\n');
  const password='Fictitious-UI-test-2026!';
  const hash=execFileSync('php',['-r','echo password_hash($argv[1],PASSWORD_DEFAULT);',password],{encoding:'utf8'});
  fs.writeFileSync(path.join(app,'config.php'),"<?php return ['data_dir'=>"+JSON.stringify(data)+",'admin_email'=>'admin@example.invalid','admin_password_hash'=>"+"'"+hash+"'"+",'public_url'=>'https://example.invalid','https_required'=>false,'mail_mode'=>'test'];");
  execFileSync('php',['-r',`require $argv[1].'/lib.php';$d=seed(json_decode(file_get_contents($argv[2].'/seed.json'),true));$c=$d['settings']['active'];$d['settings']['public']=true;$d['settings']['registration']=true;$d['settings']['privacy']='Aviso ficticio';$d['settings']['external']='https://example.invalid/empleo';$d['companies']['T1']['ever_assigned']=true;$d['links'][$c]['T1']['confirmed']=2;$d['students'][$c]['A01']['name']='Alumno ficticio';$d['students'][$c]['A01']['company']='T1';$d['students'][$c]['A01']['tutor']='bt1';$d['companies']['T1']['tutors']['bt1']=['name'=>'Tutor ficticio','email'=>'bt@example.invalid','phone'=>'','position'=>''];$d['accounts']=['teacher'=>['role'=>'tutor','name'=>'Docente ficticio','email'=>'teacher@example.invalid','hash'=>$argv[3],'grants'=>[$c=>['g1']]],'company'=>['role'=>'company','email'=>'company@example.invalid','hash'=>$argv[3],'company'=>'T1'],'bt'=>['role'=>'business_tutor','name'=>'Tutor ficticio','email'=>'bt@example.invalid','hash'=>$argv[3],'company'=>'T1','business_tutor'=>'bt1']];save_db($argv[2],$d);`,app,data,hash]);
  const port=await new Promise((resolve,reject)=>{const s=net.createServer();s.on('error',reject);s.listen(0,'127.0.0.1',()=>{const p=s.address().port;s.close(()=>resolve(p));});});
  const base='http://127.0.0.1:'+port+'/index.php';let logs='';
  server=spawn('php',['-S','127.0.0.1:'+port,'-t',app]);server.stderr.on('data',d=>logs+=d);
  for(let i=0;i<50;i++){try{if((await fetch(base+'?v=landing')).ok)break;}catch{}await new Promise(r=>setTimeout(r,100));}
  browser=await chromium.launch({headless:true});
  const errors=[];
  const context=await browser.newContext({viewport:{width:1440,height:900}});const page=await context.newPage();page.on('pageerror',e=>errors.push(String(e)));
  const visit=async(p,v)=>{const r=await p.goto(base+'?v='+v);check(r?.status()===200,'Página '+v+' responde');};
  await visit(page,'landing');
  check(await page.locator('#hours').inputValue()==='300','Simulador inicia en 300 horas');
  await page.locator('#num').fill('2');
  check((await page.locator('#amount').innerText()).replace(/[^0-9]/g,'')==='210000','Simulador recalcula importe orientativo');
  const faq=page.locator('details[name=landing-faq]');await faq.nth(0).locator('summary').click();await faq.nth(1).locator('summary').click();
  check(await page.locator('details[name=landing-faq][open]').count()===1&&await faq.nth(1).evaluate(e=>e.open),'FAQ mantiene una sección abierta');
  check(await page.locator('#empleo').count()===1,'Portal de empleo conservado');
  const login=async(p,who)=>{await visit(p,'login');await p.locator('input[name=email]').fill(who+'@example.invalid');await p.locator('input[name=password]').fill(password);await Promise.all([p.waitForNavigation(),p.locator('form:has(input[name=action][value=login]) button[type=submit], form:has(input[name=action][value=login]) button:not([type])').first().click()]);check(await p.locator('#main-sidebar').count()===1,who+' accede al panel ('+p.url()+') '+(await p.locator('body').innerText()).slice(0,200));};
  for(const [who,view] of [['admin','dashboard'],['teacher','teacher'],['company','portal'],['bt','business_tutor']]){
   const ctx=await browser.newContext({viewport:{width:1440,height:900}});const p=await ctx.newPage();p.on('pageerror',e=>errors.push(who+': '+e));await login(p,who);await visit(p,view+'&c=2026-2027');
   if(who==='admin'||who==='company')check(await p.locator('.side-external').getAttribute('href')==='https://example.invalid/empleo',who+' enlace de empleo');
   const groups=p.locator('.side-nav-group');check(await groups.count()>0,who+' secciones del menú');
   check(await p.locator('.side-nav-group[open]').count()===1,who+' una sección abierta');
   if(await groups.count()>1){const next=p.locator('.side-nav-group:not([open])').first();await next.locator('summary').click();check(await p.locator('.side-nav-group[open]').count()===1,who+' acordeón exclusivo');}
   await p.setViewportSize({width:390,height:844});const menu=p.locator('#menu-toggle');
   await p.locator('#main-sidebar[inert]').waitFor({state:'attached'});
   check(await menu.getAttribute('aria-expanded')==='false',who+' menú móvil cerrado y no enfocable');
   await menu.click();await p.locator('#main-sidebar:not([inert])').waitFor({state:'attached'});
   check(await menu.getAttribute('aria-expanded')==='true',who+' menú móvil abierto');
   await p.keyboard.press('Escape');
   check(await menu.getAttribute('aria-expanded')==='false'&&await menu.evaluate(e=>document.activeElement===e),who+' Escape cierra y recupera foco');
   await p.setViewportSize({width:1440,height:900});await p.locator('#main-sidebar:not([inert])').waitFor({state:'attached'});
   if(who==='admin'){
    await visit(p,'calendar_planning&c=2026-2027&g=g1');
    const planner=p.locator('form:has(input[name=action][value=fc_plan_preview])');
    check(await planner.count()===1,'Planificador colectivo visible');
    await planner.locator('[data-fc-select]').click();check(await planner.locator('input[name="students[]"]:checked').count()===1,'Seleccionar alumnado registrado');
    await planner.locator('[name="segments[0][start]"]').fill('2027-01-11');await planner.locator('[name="segments[0][end]"]').fill('2027-01-15');
    for(let i=1;i<=7;i++)await planner.locator('[name="segments[0][w'+i+']"]').fill(i===1?'6:30':'0:00');
    check((await planner.locator('[data-fc-segment-total]').first().innerText()).includes('6 h 30 min'),'Cálculo visual de horas y minutos');
    await planner.locator('[name=mode]').selectOption('days');
    await planner.locator('[data-fc-month]').selectOption('2027-01');
    check(await planner.locator('[data-fc-month-panel]:visible').count()===1,'Calendario mensual filtra mes');
    await planner.locator('input[name="dates[]"][value="2027-01-12"]').check();
    check(await planner.locator('input[name="dates[]"]:checked').count()===1,'Jornada seleccionable');
    await planner.locator('[name=mode]').selectOption('pattern');
    await planner.locator('[name=reason]').fill('Prueba visual ficticia');
    await Promise.all([p.waitForNavigation(),planner.locator('button[type=submit]').click()]);
    check(await p.locator('form:has(input[name=action][value=fc_plan_apply])').count()===1,'Previsualización real sin guardar');
    await visit(p,'assistant');
    const setup=p.locator('form:has(input[name=action][value=ai_save])');
    await setup.locator('[name=provider]').selectOption('openai');await setup.locator('[name=model]').fill('gpt-4.1-mini');await setup.locator('[name=api_key]').fill('sk-fictitious-ui-test-only');
    await Promise.all([p.waitForNavigation(),setup.locator('button').last().click()]);
    await visit(p,'directory&mode=master&e=T1&c=2026-2027');
    const profile=p.locator('form:has(input[name=action][value=profile])');
    const cascade=profile.locator('.location-cascade');
    await cascade.locator('[name=municipality]').selectOption('Arona');
    await cascade.locator('[name=locality]').selectOption({label:'Los Cristianos'});
    check(await cascade.locator('[name=postal_code]').inputValue()==='38650','Desplegables ofrecen localidad y código postal canónicos');
    await Promise.all([p.waitForNavigation(),profile.locator('button[type=submit]').click()]);
    check(await p.locator('form:has(input[name=action][value=profile]) .location-cascade [name=locality]').inputValue()==='Los Cristianos','Guardar selección real de Los Cristianos sin HTTP 400');
    await visit(p,'directory_quality');
    const quality=p.locator('[data-aq-root]');check(await quality.count()===1,'Revisión inteligente de fichas visible');
    await quality.locator('[data-aq-select]').click();check(await quality.locator('[data-aq-item]:checked').count()===2,'Selección de fichas incompletas');
    await quality.locator('[data-aq-clear]').click();
    await quality.locator('[data-aq-item]').first().check();
    await quality.locator('[data-aq-consent]').check();
    let aqRequests=0,aqTarget='';const endpoint=p.url();
    const aqMock=async route=>{const req=route.request();if(req.method()==='POST'&&new URLSearchParams(req.postData()||'').get('action')==='aq_step'){aqRequests++;aqTarget=req.url();await route.fulfill({status:200,contentType:'application/json',body:JSON.stringify({state:'Pendiente de revisión',fields:2})});}else await route.continue();};
    await p.route('**/*',aqMock);
    await quality.locator('[data-aq-start]').click();
    await quality.locator('[data-aq-status]').filter({hasText:'Lote finalizado'}).waitFor({state:'visible'});
    check(aqRequests===1&&aqTarget===endpoint,'Lote procesa una ficha en ruta correcta, sin API real');
    check((await quality.locator('[data-aq-time]').innerText()).includes('2 campos propuestos'),'Lote muestra campos y finalización reales');
    await p.unroute('**/*',aqMock);
    // More than one page: all filter results, not just visible checkboxes.
    const dbPath=path.join(data,'data.json'),beforeQuality=fs.readFileSync(dbPath,'utf8'),bulk=JSON.parse(beforeQuality);
    for(let i=0;i<32;i++)bulk.companies['QA'+i]={name:'Empresa ficticia de prueba '+String(i).padStart(2,'0'),zone:'Arona',kind:'Empresa',sites:[],tutors:[]};
    fs.writeFileSync(dbPath,JSON.stringify(bulk));
    await visit(p,'directory_quality');
    const global=p.locator('[data-aq-root]'),ids=[];
    await global.locator('[data-aq-master]').check();
    check(await global.locator('[data-aq-item]:checked').count()===30,'Selección global marca página visible');
    check((await global.locator('[data-aq-count]').innerText()).includes('34 fichas seleccionadas'),'Selección global incluye otras páginas');
    const mockGlobal=async route=>{const req=route.request(),b=new URLSearchParams(req.postData()||'');if(req.method()==='POST'&&b.get('action')==='aq_step'){ids.push(b.get('e'));await route.fulfill({status:200,contentType:'application/json',body:JSON.stringify({state:'Revisada',fields:0,skipped:true})});}else await route.continue();};
    await p.route('**/*',mockGlobal);
    await global.locator('[data-aq-consent]').check();await global.locator('[data-aq-start]').click();
    await global.locator('[data-aq-status]').filter({hasText:'Lote finalizado'}).waitFor({state:'visible',timeout:30000});
    check(ids.length===34&&new Set(ids).size===34,'Procesa dos bloques completos sin repetir fichas ni consumir API');
    await p.unroute('**/*',mockGlobal);fs.writeFileSync(dbPath,beforeQuality);
    await visit(p,'web_prospecting');
    const form=p.locator('form:has(input[name=action][value=aw_search])'),button=form.locator('button').last();
    await form.locator('[name=sector]').fill('Asesoría ficticia');await form.locator('[name=zone]').fill('Alcalá');await form.locator('[name=limit]').fill('5');await form.locator('[name=confirm]').check();
    let requests=0,release,success=false;const targets=[];const gate=new Promise(r=>release=r);
    const expectedUrl=p.url();
    // Intercept all prospecting POSTs, including wrong paths, so the test cannot consume API.
    await p.route('**/*',async route=>{
     const req=route.request();
     if(req.method()==='POST'&&new URLSearchParams(req.postData()||'').get('action')==='aw_search'){
      requests++;targets.push(req.url());await gate;
      if(success)await route.fulfill({status:303,headers:{location:base+'?v=web_prospecting'}});
      else await route.fulfill({status:503,contentType:'text/html',body:'<section class="error-card"><h1>Servicio no disponible</h1><p>Fallo simulado sin API real</p></section>'});
     }else await route.continue();
    });
    try{
     await button.click();await form.locator('[data-ai-wait]:not([hidden])').waitFor({state:'visible'});
     check(await button.isDisabled(),'Prospección muestra actividad y bloquea reenvío');
     await form.locator('[data-ai-elapsed]').filter({hasText:/^[1-9][0-9]* s$/}).waitFor({state:'visible',timeout:8000});check(true,'Cronómetro de consulta avanza');
     check(requests===1&&targets[0]===expectedUrl,'Una sola petición simulada al endpoint real, no al campo action');
    }finally{release();}
    await form.locator('.ai-wait-error').waitFor({state:'visible'});
    check((await form.locator('[data-ai-detail]').innerText()).includes('Fallo simulado')&&!await button.isDisabled(),'Error visible y formulario recuperado sin reenvío automático');
    success=true;
    await Promise.all([p.waitForNavigation(),button.click()]);
    check(p.url()===base+'?v=web_prospecting'&&requests===2&&targets[1]===expectedUrl,'Redirección 303 devuelve al listado sin reenviar POST');
    await visit(p,'territorial_prospecting');
    const tf=p.locator('form:has(input[name=action][value=tp_create])');
    await tf.locator('[name=municipality]').selectOption('Arona');await tf.locator('[name=locality]').fill('Los Cristianos');
    await tf.locator('[name=sector]').fill('Asesorías');await tf.locator('[name=profile]').selectOption('advisory');await tf.locator('[name=budget]').fill('8');await tf.locator('[name=confirm]').check();
    await Promise.all([p.waitForNavigation(),tf.locator('button[type=submit]').click()]);
    const tr=p.locator('[data-tp-root]');check(await tr.count()===1,'Investigación territorial preparada');
    let tpCalls=0;const tpMock=async route=>{const req=route.request(),b=new URLSearchParams(req.postData()||'');if(req.method()==='POST'&&b.get('action')==='tp_step'){tpCalls++;await route.fulfill({status:200,contentType:'application/json',body:JSON.stringify({state:'Finalizada',done:1,budget:8,new:2,known:1,verified:0,revision:'test',next:'',stop:true})});}else await route.continue();};
    await p.route('**/*',tpMock);
    await tr.locator('[data-tp-confirm]').check();await tr.locator('[data-tp-start]').click();
    await tr.locator('[data-tp-status]').filter({hasText:'Finalizada'}).waitFor({state:'visible'});
    check(tpCalls===1&&(await tr.locator('[data-tp-count]').innerText()).includes('2 nuevas'),'Avance territorial visible y presupuesto respetado sin API');
    await p.unroute('**/*',tpMock);
   }
   await ctx.close();
  }
  check(errors.length===0,'Sin excepciones JavaScript: '+errors.join('; '));
  check(!/PHP (Fatal error|Warning|Parse error)/.test(logs),'Sin errores PHP en navegación');
 }finally{if(browser)await browser.close();if(server){server.kill();await new Promise(r=>server.once('exit',r));}fs.rmSync(tmp,{recursive:true,force:true});}
})().catch(e=>{console.error(e);process.exitCode=1;});
