import hashlib, json, shutil, socket, subprocess, sys, tempfile, time
from pathlib import Path
from datetime import date, timedelta
import requests
from bs4 import BeautifulSoup
root=Path(sys.argv[1]).resolve() if len(sys.argv)>1 else Path(__file__).resolve().parents[1]
assert not Path('/etc/fpdual/config.php').exists()
count=0
def check(ok,msg):
 global count
 assert ok,msg
 count+=1;print('OK',msg,flush=True)
with socket.socket() as sock:
 sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
with tempfile.TemporaryDirectory() as td:
 work=Path(td)/'app';shutil.copytree(root,work);data=Path(td)/'data';data.mkdir();shutil.copy(work/'tests/fixture.json',data/'seed.json')
 pw='Test-Password-2026!';ph=subprocess.check_output(['php','-r','echo password_hash($argv[1],PASSWORD_DEFAULT);',pw],text=True)
 (work/'config.php').write_text("<?php return ['data_dir'=>"+repr(str(data))+",'admin_email'=>'admin@example.org','admin_password_hash'=>"+repr(ph)+",'public_url'=>'https://example.org','https_required'=>false,'mail_mode'=>'test'];")
 with open(Path(td)/'server.log','w+') as log:
  srv=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t',str(work)],stdout=log,stderr=log);time.sleep(.4)
  try:
   base=f'http://127.0.0.1:{port}/index.php';a=requests.Session();c='2026-2027';g='g1'
   def db():return json.loads((data/'data.json').read_text())
   def get(s,v,**kw):return s.get(base,params={'v':v,**kw},timeout=10)
   def post(s,action,expect=200,**kw):
    csrf=BeautifulSoup(get(s,'login').text,'html.parser').select_one('input[name=csrf]')['value'];r=s.post(base,data={'action':action,'csrf':csrf,**kw},timeout=10);check(r.status_code==expect,action+' HTTP '+str(expect)+((' recibido '+str(r.status_code)+' '+BeautifulSoup(r.text,'html.parser').get_text(' ',strip=True)[:350]) if r.status_code!=expect else ''));return r
   post(a,'login',email='admin@example.org',password=pw)
   d=db();e1,e2=list(d['companies'])[:2]
   d['courses'][c]['groups']['g2']=dict(d['courses'][c]['groups'][g],name='Grupo reservado')
   day=(date.today()-timedelta(days=2)).isoformat();closed=(date.today()-timedelta(days=1)).isoformat();month=day[:7]
   for gid in [g,'g2']:d['courses'][c]['groups'][gid].update(start=day,end=closed,hours=12)
   d['links'][c][e1].update(group=g,confirmed=2);d['links'][c][e2].update(group='g2',confirmed=1)
   d['students'][c]['A01'].update(name='Alumno Alfa HTTP',company=e1,tutor='t1')
   d['students'][c]['A02'].update(name='Alumno Beta HTTP',group='g2',company=e2,tutor='t2')
   d['companies'][e1]['tutors']={'t1':{'name':'Tutor empresa','email':'bt@example.org','phone':'','position':''}}
   d['accounts']={'teacher':{'name':'Docente','email':'teacher@example.org','hash':ph,'role':'tutor','grants':{c:[g]}},'cotutor':{'name':'Cotutor','email':'cotutor@example.org','hash':ph,'role':'tutor','grants':{c:[g]}},'company':{'email':'company@example.org','hash':ph,'role':'company','company':e1},'bt':{'name':'Tutor empresa','email':'bt@example.org','hash':ph,'role':'business_tutor','company':e1,'business_tutor':'t1'}}
   d['cotutor_roles']={c:{g:{'cotutor':{'role':'cotutor'}}}}
   d['feoe_calendar']={c:{'groups':{g:{'week':{str(i):360 for i in range(1,8)}},'g2':{'week':{str(i):360 for i in range(1,8)}}},'closed_days':{closed:'Festivo ficticio'}}}
   archived, own, foreign, common, replaced, corrupt, missing = [ch*24 for ch in 'abcdef0']
   payload=b'prueba documental ficticia'
   digest=hashlib.sha256(payload).hexdigest()
   def doc(company,student,name,**extra):
    return dict(course=c,company=company,student=student,shared=True,category='Plan formativo',name=name,size=len(payload),sha256=digest,at='2026-01-01T10:00:00+00:00',by='admin',review_state='Validado',**extra)
   d['docs']={
    archived:doc(e1,'A01','ARCHIVO_RESERVADO.pdf',assignment_archived_at='2026-01-01'),
    own:doc(e1,'A01','PROPIO.pdf'),
    foreign:doc(e2,'A02','AJENO.pdf'),
    common:doc('','','COMUN.pdf',scope='course_common'),
    replaced:doc('','','COMUN_ANTERIOR.pdf',scope='course_common',replaced_by=common),
    corrupt:doc(e1,'A01','ALTERADO.pdf'),
    missing:doc(e1,'A01','AUSENTE.pdf'),
   }
   (data/'data.json').write_text(json.dumps(d))
   (data/'files').mkdir(exist_ok=True)
   for fid in [archived,own,foreign,common,replaced]:(data/'files'/fid).write_bytes(payload)
   (data/'files'/corrupt).write_bytes(b'contenido alterado')
   sessions={}
   for role in ['teacher','cotutor','company','bt']:
    s=requests.Session();post(s,'login',email=role+'@example.org',password=pw);sessions[role]=s
   for role,s in [('admin',a),*sessions.items()]:
    r=get(s,'fc_export',c=c,student='A01',month=month);check(r.status_code==200 and 'Alumno Alfa HTTP' in r.text and 'Alumno Beta HTTP' not in r.text,role+' informe propio')
    r=get(s,'fc_print',c=c,student='A01',month=month);check(r.status_code==200 and 'Parte mensual de asistencia FEOE' in r.text,role+' parte imprimible')
    if role!='admin':
     check(get(s,'fc_export',c=c,student='A02',month=month).status_code==403,role+' informe ajeno denegado')
     check(get(s,'fc_print',c=c,student='A02',month=month).status_code==403,role+' impresion ajena denegada')
   for role in ['teacher','cotutor']:
    s=sessions[role];check(get(s,'fc_group_export',c=c,g=g).status_code==200,role+' grupo autorizado');check(get(s,'fc_group_export',c=c,g='g2').status_code==403,role+' grupo ajeno')
   for role in ['company','bt']:
    s=sessions[role];check(get(s,'fc_group_export',c=c,g=g).status_code==403,role+' informe colectivo denegado');check(get(s,'download',id=archived).status_code==403,role+' documento archivado denegado')
   bt=sessions['bt'];check('ARCHIVO_RESERVADO.pdf' not in get(bt,'business_tutor',c=c).text,'metadatos archivados no visibles')
   # Exercise actual valid document IDs; a rejection must not merely be caused by invalid syntax.
   for role,s in [('admin',a),*sessions.items()]:
    r=get(s,'download',id=own);check(r.status_code==200 and r.content==payload,role+' descarga propia exacta')
    r=get(s,'download',id=common);check(r.status_code==200 and r.content==payload,role+' documento comun vigente')
    if role!='admin':
     check(get(s,'download',id=foreign).status_code==403,role+' descarga de grupo o empresa ajena denegada')
     r=get(s,'integrity',c=c,filecheck=1);check('Integridad física de documentos' not in r.text and 'Centro de administración técnica' not in r.text,role+' diagnostico tecnico no accesible')
    if role in ['company','bt']:
     check(get(s,'download',id=replaced).status_code==403,role+' documento comun sustituido denegado')
    check(get(s,'download',id=corrupt).status_code==409,role+' contenido alterado bloqueado')
    check(get(s,'download',id=missing).status_code==409,role+' documento ausente bloqueado')
   for fid in [archived,replaced]:
    r=get(a,'download',id=fid);check(r.status_code==200 and r.content==payload,'administrador conserva version historica')
   check(get(requests.Session(),'download',id=own).status_code==403,'descarga anonima denegada')

   post(bt,'at_save',expect=409,c=c,student='A01',day=closed,status='Asistencia',minutes=360,note='')
   post(bt,'at_save',expect=409,c=c,student='A01',day=day,status='Asistencia',minutes=361,note='')
   post(bt,'at_save',expect=403,c=c,student='A02',day=day,status='Asistencia',minutes=360,note='')
   post(sessions['company'],'at_save',expect=403,c=c,student='A01',day=day,status='Asistencia',minutes=360,note='')
   post(bt,'at_save',c=c,student='A01',day=day,status='Asistencia',minutes=360,note='')
   check(db()['attendance'][c]['A01'][day]['minutes']==360,'asistencia valida persistida')
   post(sessions['teacher'],'fc_closed',expect=403,c=c,day=day,reason='No autorizado')
   post(sessions['teacher'],'fc_student',expect=403,c=c,student='A02',day=day,minutes=0,reason='No autorizado')
   post(bt,'fc_student',expect=403,c=c,student='A01',day=day,minutes=0,reason='No autorizado')
   # E5: valid PDF headers and controlled fixtures; no real certificates or people.
   pdf=b'%PDF-1.4\n% Fictitious document for HTTP test\n%%EOF\n'
   pdfid, badpdf, cv1, cv2, cvprivate = [ch*24 for ch in '12345']
   d=db()
   for fid in [pdfid,badpdf]:
    d['docs'][fid]=doc(e1,'A01','PLAN_FICTICIO.pdf')
    d['docs'][fid].update(sha256=hashlib.sha256(pdf).hexdigest(),size=len(pdf))
   for fid in [pdfid,cv1,cv2,cvprivate]:(data/'files'/fid).write_bytes(pdf)
   (data/'files'/badpdf).write_bytes(pdf+b'changed')
   def agreement(ref,shared):
    return {'start':'2026-09-01','end':'2027-08-31','reference':ref,'kind':'Convenio','previous':'','verified':True,'shared':shared,'name':'CONVENIO_FICTICIO.pdf','sha256':hashlib.sha256(pdf).hexdigest(),'size':len(pdf),'at':'2026-09-01T10:00:00+00:00','actor':'admin','note':''}
   d['agreements']={e1:{cv1:agreement('Convenio propio',True),cvprivate:agreement('Convenio interno',False)},e2:{cv2:agreement('Convenio ajeno',True)}}
   (data/'data.json').write_text(json.dumps(d))
   for role,s in [('admin',a),('teacher',sessions['teacher']),('company',sessions['company'])]:
    r=get(s,'cv_download',e=e1,id=cv1);check(r.status_code==200 and r.content==pdf,role+' convenio propio descargable')
   check(get(sessions['company'],'cv_download',e=e2,id=cv2).status_code==403,'empresa no descarga convenio ajeno')
   check(get(sessions['company'],'cv_download',e=e1,id=cvprivate).status_code==403,'empresa no descarga convenio interno')
   check(get(bt,'cv_download',e=e1,id=cv1).status_code==403,'tutor empresarial sin permiso de convenio')
   fields={'c':c,'signers[]':'bt','paper':'yes','note':'Prueba ficticia'}
   post(a,'pf_create',expect=409,doc=badpdf,**fields)
   post(a,'pf_create',doc=pdfid,**fields)
   d=db();pid=next(k for k,v in d['signature_requests'].items() if v['doc']==pdfid)
   check(d['signature_requests'][pid]['original_hash']==hashlib.sha256(pdf).hexdigest(),'circuito conserva huella original')
   r=get(bt,'pf_download',request=pid);check(r.status_code==200 and r.content==pdf,'tutor firmante descarga original')
   check(get(sessions['company'],'pf_download',request=pid).status_code==403,'empresa no firmante no descarga circuito')
   check(get(bt,'pf_download',request=pid,which='candidate').status_code==403,'candidato reservado al centro')
   (data/'files'/pdfid).write_bytes(pdf+b'alterado')
   check(get(bt,'pf_download',request=pid).status_code==409,'original alterado bloqueado en portafirmas')
   post(bt,'pf_submit',expect=409,c=c,request=pid,method='paper')
   (data/'files'/pdfid).write_bytes(pdf)
   post(a,'pf_cancel',c=c,request=pid)
   check(db()['signature_requests'][pid]['state']=='Cancelado','cancelación conserva circuito y original')
   # E4: individual schedule and recovery, preserving the original attendance.
   future=(date.today()+timedelta(days=2)).isoformat()
   week={'w'+str(i):'240' for i in range(1,8)}
   post(a,'fc_pattern',c=c,student='A01',start=day,end=closed,reason='Horario individual ficticio',**week)
   check(db()['feoe_calendar'][c]['students']['A01']['pattern']['week'][str(date.fromisoformat(day).isoweekday())]==240,'patrón individual persistido')
   post(a,'fc_student',expect=409,c=c,student='A01',day=closed,minutes=120,reason='Festivo')
   post(a,'fc_pattern',c=c,student='A01',remove='yes',reason='Restaurar grupo')
   check('pattern' not in db()['feoe_calendar'][c]['students']['A01'] and db()['attendance'][c]['A01'][day]['minutes']==360,'restaurar patrón conserva asistencia previa')
   post(bt,'fc_recovery_request',expect=409,c=c,student='A01',day='2099-01-01',minutes=120,reason='Fuera de curso')
   post(bt,'fc_recovery_request',c=c,student='A01',day=future,minutes=120,reason='Recuperación ficticia')
   d=db();rid=next(iter(d['feoe_recovery'][c]['A01']))
   check(future not in (d['feoe_calendar'][c]['students']['A01'] or {}).get('days',{}),'solicitar recuperación no modifica calendario')
   post(bt,'fc_recovery_request',expect=409,c=c,student='A01',day=future,minutes=120,reason='Duplicada')
   post(a,'fc_recovery_review',c=c,student='A01',record=rid,decision='Aprobada',note='Acuerdo ficticio')
   d=db();check(d['feoe_calendar'][c]['students']['A01']['days'][future]['minutes']==120 and future not in d['attendance'][c]['A01'],'aprobar recuperación programa horas sin registrarlas como realizadas')
   post(a,'fc_recovery_review',expect=409,c=c,student='A01',record=rid,decision='Aprobada',note='Duplicada')
   # Collective allocation: use the revision actually rendered by the server.
   teacher=sessions['teacher'];cotutor=sessions['cotutor'];company_session=sessions['company']
   def revision(session):
    page=get(session,'teacher',c=c,g=g,p='assignments')
    form=BeautifulSoup(page.text,'html.parser').select_one('form:has(input[name=action][value=group_assign])')
    assert page.status_code==200 and form is not None,'assignment form available'
    return form.select_one('input[name=revision]')['value']
   def assignment(session,rev,rows,expect=200):
    fields={'c':c,'group':g,'revision':rev,'confirm':'yes'}
    for sid,company,site,tutor in rows:
     for key,val in [('company',company),('site',site),('tutor',tutor)]:fields[f'assign[{sid}][{key}]']=val
    return post(session,'group_assign',expect=expect,**fields)
   rev=revision(teacher)
   previous=db()['students'][c]
   assignment(teacher,rev,[('A03',e1,'','t1'),('A04',e1,'','t1')],409)
   check(db()['students'][c]==previous,'sobrecupo colectivo no guarda ninguna fila')
   assignment(teacher,rev,[('A03',e1,'inexistente','t1')],400)
   check(db()['students'][c]==previous,'centro inexistente no modifica alumnado')
   assignment(teacher,rev,[('A03',e2,'','')],409)
   assignment(teacher,rev,[('A02',e1,'','t1')],403)
   check(db()['students'][c]==previous,'grupo incompatible o ajeno no modifica alumnado')
   assignment(teacher,rev,[('A03',e1,'','t1')])
   check(db()['students'][c]['A03']['company']==e1,'asignación autorizada ocupa última plaza')
   assignment(cotutor,rev,[('A04',e1,'','t1')],409)
   check(not db()['students'][c]['A04']['company'],'revisión obsoleta de cotutor no modifica alumnado')
   assignment(cotutor,revision(cotutor),[('A03','','',''),('A04',e1,'','t1')])
   check(not db()['students'][c]['A03']['company'] and db()['students'][c]['A04']['company']==e1,'liberación y reasignación conjunta respeta capacidad final')
   # Restriction and capacity changes are isolated fixture setup, not production edits.
   d=db();d['students'][c]['A03']['feoe_mobility']={'transport':'public','preferred':'Arona','restriction':'municipality'}
   d['companies'][e1]['sites']={'s1':{'name':'Sede ficticia','detail':'Alcalá','municipality':'Guía de Isora'}}
   d['links'][c][e1]['confirmed']=3
   (data/'data.json').write_text(json.dumps(d))
   assignment(teacher,revision(teacher),[('A03',e1,'s1','t1')],409)
   check(not db()['students'][c]['A03']['company'],'restricción territorial exclusiva impide asignación')
   # Alternative group: acceptance is not confirmation; global capacity applies to both groups.
   d=db();d['links'][c][e1]['requested']=5
   (data/'data.json').write_text(json.dumps(d))
   post(a,'bp_capacity',c=c,e=e1,total='3',note='Pacto ficticio')
   post(a,'ba_propose',c=c,e=e1,**{'from':g,'to':'g2','places':'1','note':'Alternativa formativa ficticia','confirm':'yes'})
   d=db();aid=next(iter(d['placement_alternatives'][c][e1]))
   check(d['placement_alternatives'][c][e1][aid]['state']=='Propuesta','alternativa registrada sin confirmar')
   post(company_session,'ba_answer',c=c,e=e1,id=aid,answer='Aceptada')
   d=db();check(d['placement_alternatives'][c][e1][aid]['state']=='Aceptada' and not any(k.split('~')[0]==e1 and v['group']=='g2' for k,v in d['links'][c].items()),'aceptación empresarial no crea colaboración operativa')
   post(a,'ba_confirm',expect=409,c=c,e=e1,id=aid,confirm='yes')
   check(db()['placement_alternatives'][c][e1][aid]['state']=='Aceptada','capacidad pactada impide confirmar alternativa')
   post(a,'bp_capacity',c=c,e=e1,total='4',note='Ampliación ficticia pactada')
   post(a,'ba_confirm',c=c,e=e1,id=aid,confirm='yes')
   d=db();alt=d['placement_alternatives'][c][e1][aid]
   check(alt['state']=='Confirmada' and d['links'][c][alt['link']]['confirmed']==1 and d['links'][c][alt['link']]['group']=='g2','alternativa confirmada en grupo de destino')
   check(d['links'][c][e1]['confirmed']==3 and d['students'][c]['A01']['company']==e1 and d['students'][c]['A04']['company']==e1,'alternativa conserva plazas y alumnos de origen')
   post(a,'ba_confirm',expect=400,c=c,e=e1,id=aid,confirm='yes')
   check(db()['links'][c][alt['link']]['confirmed']==1,'confirmación repetida no duplica plazas')
   # Placement pool: directory-only and zero-place links must not appear.
   d=db()
   for mid,name in [('ZERO','FICTICIA SIN PLAZAS'),('OTHER','FICTICIA OTRO CURSO'),('PENDING','FICTICIA OFERTA PENDIENTE'),('REJECT','FICTICIA RECHAZADA'),('FULL','FICTICIA REORIENTADA'),('ASSIGNED','FICTICIA ASIGNACION SIN CONFIRMAR')]:
    d['companies'][mid]=dict(d['companies'][e1],name=name,trade_name='',nif='',emails='',directory_state='')
   for mid in ['ZERO','REJECT','FULL','ASSIGNED']:
    d['links'][c][mid]=dict(d['links'][c][e1],group=g,requested=0,confirmed=0)
   d['links']['2025-2026']={'OTHER':dict(d['links'][c][e1],group=g,requested=3,confirmed=3)}
   at='2026-09-01T10:00:00+00:00'
   for mid in ['PENDING','REJECT','FULL']:
    d.setdefault('directory_offers',{}).setdefault(c,{})[mid]=[{'group_interest':g,'requested':2,'at':at}]
   d.setdefault('placement_decisions',{}).setdefault(c,{})['REJECT']={g:{'state':'No aceptada','offer_at':at}}
   d['placement_decisions'][c]['FULL']={g:{'state':'Reorientada','offer_at':at}}
   d['students'][c]['A03']['company']='ASSIGNED'
   (data/'data.json').write_text(json.dumps(d))
   def pool(session,**filters):
    r=get(session,'placement_pool',c=c,**filters);check(r.status_code==200,'bolsa accesible')
    return BeautifulSoup(r.text,'html.parser').select_one('#placement-pool-table').get_text(' ',strip=True)
   for session in [a,teacher]:
    txt=pool(session,g=g)
    check(all(name not in txt for name in ['FICTICIA SIN PLAZAS','FICTICIA OTRO CURSO','FICTICIA RECHAZADA','FICTICIA REORIENTADA']),'bolsa excluye vínculos vacíos, otros cursos y ofertas cerradas')
    check('FICTICIA OFERTA PENDIENTE' in txt and 'FICTICIA ASIGNACION SIN CONFIRMAR' in txt,'bolsa conserva oferta activa y asignación existente aun sin confirmación')
   txt=pool(a,g='g2');check('FICTICIA OFERTA PENDIENTE' not in txt and 'FICTICIA ASIGNACION SIN CONFIRMAR' not in txt,'filtro de grupo no mezcla plazas')
   check(get(teacher,'placement_pool',c=c,g='g2').status_code==403,'docente no accede a bolsa de otro grupo')
   check('ZERO' in db()['companies'] and 'ZERO' in db()['links'][c],'filtrado no elimina empresas ni vínculos históricos')
   # Planner: preview, permissions, two segments, closures, existing attendance and stale revisions.
   d=db();d['students'][c]['A03'].update(company='',name='Alumno ficticio tercero');(data/'data.json').write_text(json.dumps(d))
   plan=get(a,'calendar_planning',c=c,g=g)
   check(plan.status_code==200 and 'Previsualizar planificación' in plan.text,'planificador administrador')
   check(get(teacher,'teacher',c=c,g=g,p='planning').status_code==200,'planificador docente')
   fields={'c':c,'g':g,'mode':'pattern','reason':'Acuerdo de prueba','template_name':'Plantilla ficticia','students[]':['A01','A03']}
   for i,(start,end) in enumerate([('2027-01-11','2027-01-15'),('2027-01-25','2027-01-29')]):
    fields[f'segments[{i}][start]']=start;fields[f'segments[{i}][end]']=end
    for k in range(1,8):fields[f'segments[{i}][w{k}]']='6:00' if k in [1,3,5] else '0:00'
   bad=dict(fields);bad['students[]']=['A02'];post(teacher,'fc_plan_preview',expect=403,**bad)
   before=db()['feoe_calendar'][c]['students']
   preview=post(a,'fc_plan_preview',**fields)
   check(db()['feoe_calendar'][c]['students']==before,'previsualización no guarda calendario')
   def planner_token(page):
    return BeautifulSoup(page.text,'html.parser').select_one('form:has(input[name=action][value=fc_plan_apply]) input[name=token]')['value']
   token=planner_token(preview)
   post(a,'fc_plan_apply',c=c,g=g,token=token,confirm='yes')
   d=db();p=d['feoe_calendar'][c]['students']['A01']['pattern']
   check(len(p['segments'])==2 and d['feoe_calendar'][c]['students']['A03']['pattern']['segments']==p['segments'],'planificación colectiva por tramos')
   check(d['attendance'][c]['A01'][day]['minutes']==360,'asistencia anterior intacta')
   check(any(t['name']=='Plantilla ficticia' for t in d['feoe_calendar'][c]['templates'][g].values()),'plantilla reusable guardada')
   before=db()['feoe_calendar'][c]['students']
   preview=post(a,'fc_plan_preview',c=c,g=g,mode='days',reason='Excepción ficticia',day_duration='3:30',**{'students[]':'A03','dates[]':'2027-01-12'})
   token=planner_token(preview);post(a,'fc_plan_apply',c=c,g=g,token=token,confirm='yes')
   check(db()['feoe_calendar'][c]['students']['A03']['days']['2027-01-12']['minutes']==210,'excepción fechada guardada')
   preview=post(a,'fc_plan_preview',c=c,g=g,mode='restore',reason='Volver al grupo',**{'students[]':'A03'})
   token=planner_token(preview);d=db();d['feoe_calendar'][c]['students']['A03']['days']['2027-01-12']['minutes']=120;(data/'data.json').write_text(json.dumps(d))
   post(a,'fc_plan_apply',expect=409,c=c,g=g,token=token,confirm='yes')
   check(db()['feoe_calendar'][c]['students']['A03']['pattern']['segments']==p['segments'],'revisión obsoleta no modifica patrón')
   # Company quality: use saved synthetic proposal, never call a paid API.
   d=db();d['companies'][e1].update(website='',phone='922111111',zone='Alcalá',municipality='',locality='',postal_code='')
   (data/'data.json').write_text(json.dumps(d))
   quality=get(a,'directory_quality');check(quality.status_code==200 and 'Revisión inteligente de fichas empresariales' in quality.text,'calidad de directorio accesible al administrador')
   check(get(teacher,'directory_quality').status_code==403,'calidad global reservada al administrador')
   check(get(a,'directory',c=c,mode='master',e=e1).status_code==200,'ficha principal reorganizada')
   post(a,'aq_step',expect=409,e=e1,confirm='yes')
   post(teacher,'aq_step',expect=403,e=e1,confirm='yes')
   # PHP generates the real revision from the isolated fixture.
   rev=subprocess.check_output(['php','-r','require $argv[1]."/lib.php";define("FPDUAL_ENTRY",true);require $argv[1]."/panels.php";$d=json_decode(file_get_contents($argv[2]),true);echo aq_snapshot($d["companies"][$argv[3]]);',str(work),str(data/'data.json'),e1],text=True)
   d=db();d['directory_quality']={e1:{'state':'Pendiente de revisión','snapshot':rev,'at':int(time.time()),'source':'https://example.invalid/company','patch':{'website':'https://example.invalid','phone':'922222222'},'note':'Datos ficticios'}}
   (data/'data.json').write_text(json.dumps(d))
   post(a,'aq_apply',expect=409,e=e1,revision=rev,confirm='yes',**{'fields[]':'phone'})
   post(a,'aq_apply',e=e1,revision=rev,confirm='yes',**{'fields[]':'website'})
   d=db();check(d['companies'][e1]['website']=='https://example.invalid' and d['companies'][e1]['phone']=='922111111','solo campo ausente aprobado se incorpora')
   check(d['directory_verification'][e1]['website']['source']=='https://example.invalid/company','fuente por campo conservada')
   check(d['directory_quality'][e1]['state']=='Pendiente de revisión' and 'website' not in d['directory_quality'][e1]['patch'],'aprobación parcial conserva propuestas restantes')
   rev=d['directory_quality'][e1]['snapshot'];d['directory_quality'][e1]['patch']['sector']='Servicios ficticios';d['companies'][e1]['sector']=''
   (data/'data.json').write_text(json.dumps(d))
   rev=subprocess.check_output(['php','-r','require $argv[1]."/lib.php";define("FPDUAL_ENTRY",true);require $argv[1]."/panels.php";$d=json_decode(file_get_contents($argv[2]),true);echo aq_snapshot($d["companies"][$argv[3]]);',str(work),str(data/'data.json'),e1],text=True)
   d=db();d['directory_quality'][e1]['snapshot']=rev;(data/'data.json').write_text(json.dumps(d))
   res=post(a,'aq_apply_json',e=e1,revision=rev,confirm='yes',all_fields='yes').json()
   check('sector' in res['applied'] and 'phone' in res['blocked'],'aprobación en bloque guarda dato válido y conserva conflicto')
   check(db()['companies'][e1]['phone']=='922111111','aprobación masiva no sobrescribe contacto')
   # Manual proposal operations: no provider or network access.
   d=db();rev=d['directory_quality'][e1]['snapshot']
   post(teacher,'aq_discard_fields',expect=403,e=e1,revision=rev,proposal_field='phone',confirm='yes')
   post(a,'aq_discard_fields',expect=409,e=e1,revision='obsolete',proposal_field='phone',confirm='yes')
   post(a,'aq_discard_fields',e=e1,revision=rev,proposal_field='phone',confirm='yes')
   d=db();check(d['directory_quality'][e1]['state']=='Revisada' and d['directory_quality'][e1]['discarded_fields'][0]['field']=='phone','descarte individual conserva trazabilidad')
   d['companies'][e1]['sector']=''
   (data/'data.json').write_text(json.dumps(d))
   rev=subprocess.check_output(['php','-r','require $argv[1]."/lib.php";define("FPDUAL_ENTRY",true);require $argv[1]."/panels.php";$d=json_decode(file_get_contents($argv[2]),true);echo aq_snapshot($d["companies"][$argv[3]]);',str(work),str(data/'data.json'),e1],text=True)
   d=db();d['directory_quality'][e1]={'state':'Pendiente de revisión','snapshot':rev,'at':int(time.time()),'source':'https://example.invalid/company','patch':{'sector':'Incorrecto','phone':'922222222'}}
   (data/'data.json').write_text(json.dumps(d))
   post(a,'aq_correct_field',expect=400,e=e1,revision=rev,proposal_field='sector',corrected_value='Asesoría',corrected_source='javascript:alert(1)',confirm='yes')
   post(a,'aq_correct_field',e=e1,revision=rev,proposal_field='sector',corrected_value='Asesoría',corrected_source='https://example.invalid/contacto',confirm='yes')
   d=db();check(d['companies'][e1]['sector']=='Asesoría' and d['directory_quality'][e1]['patch']=={'phone':'922222222'},'corrección manual incorpora solo campo elegido')
   check(d['directory_quality'][e1]['manual_corrections'][0]['original']=='Incorrecto','corrección conserva valor original')
   # Regression: postal catalogue with trailing space after reversing article.
   (work/'postal-tenerife.csv').write_text('codigo_postal,municipio_nombre,entidad_singular_nombre,nucleo_nombre\n38650,Arona,Cristianos (Los),Los Cristianos\n38686,Guía de Isora,Alcalá,Alcalá\n',encoding='utf-8')
   d=db();ent=d['companies'][e1]
   fields={k:ent.get(k,'') for k in ['name','trade_name','nif','sector','emails','phone','contact','address','website']}
   fields.update(c=c,e=e1,kind=ent.get('kind','Empresa'),municipality='Arona',locality='Los Cristianos ',postal_code='38650')
   post(a,'profile',**fields)
   ent=db()['companies'][e1];check(ent['municipality']=='Arona' and ent['locality']=='Los Cristianos' and ent['postal_code']=='38650','guardar localidad con artículo y espacio residual')
   fields['locality']='Alcalá';post(a,'profile',expect=400,**fields)
   check(db()['companies'][e1]['locality']=='Los Cristianos','ubicación incompatible no se guarda')
   # Local enrichment must persist missing location without OpenAI, preserving contact.
   d=db();d['companies'][e1].update(zone='Alcalá',municipality='',locality='',postal_code='')
   (data/'data.json').write_text(json.dumps(d))
   local=post(a,'aq_step',e=e1,confirm='yes',mode='local').json()
   ent=db()['companies'][e1]
   check(local['filled']==3 and ent['municipality']=='Guía de Isora' and ent['locality']=='Alcalá' and ent['postal_code']=='38686','completa ubicación inequívoca sin API')
   check(ent['phone']=='922111111','normalización local conserva teléfono')
   d=db();rev=subprocess.check_output(['php','-r','require $argv[1]."/lib.php";define("FPDUAL_ENTRY",true);require $argv[1]."/panels.php";$d=json_decode(file_get_contents($argv[2]),true);echo aq_snapshot($d["companies"][$argv[3]]);',str(work),str(data/'data.json'),e1],text=True)
   d['directory_quality'][e1]={'version':2,'state':'Sin datos adicionales','snapshot':rev,'at':int(time.time()),'patch':[]}
   (data/'data.json').write_text(json.dumps(d))
   def quality_ids(f):
    return [x['value'] for x in BeautifulSoup(get(a,'directory_quality',filter=f).text,'html.parser').select('[data-aq-item]')]
   check(e1 in quality_ids('processed') and e1 not in quality_ids('unreviewed'),'filtros separan procesadas de pendientes')
   check(e1 in quality_ids('all'),'filtro todas conserva la ficha')
   (work/'postal-tenerife.csv').unlink()
   # Mandatory completion for newly invited company (no actual email).
   d=db();newid='ONBOARD';d['companies'][newid]={'name':'Empresa nueva ficticia','kind':'Empresa','zone':'','sites':{},'tutors':{}}
   import secrets
   token=secrets.token_hex(32);d['invites']=d['invites'] if isinstance(d['invites'],dict) else {};d['invites'][hashlib.sha256(token.encode()).hexdigest()]={'email':'onboard@example.invalid','company':newid,'role':'company','expires':int(time.time())+3600}
   (data/'data.json').write_text(json.dumps(d))
   newco=requests.Session()
   post(newco,'activate',token=token,password=pw,repeat=pw)
   check('Completar ficha empresarial' in get(newco,'portal').text,'invitación obliga a completar ficha antes del portal')
   check('Completar ficha empresarial' in get(newco,'messages').text,'no permite saltar paso por URL')
   post(newco,'company_complete_save',name='Empresa nueva ficticia')
   check(not db()['companies'][newid].get('nif'),'guardado incompleto no modifica ficha')
   post(newco,'company_complete_save',name='Empresa nueva ficticia',nif='B12345678',contact='Responsable ficticio',emails='onboard@example.invalid',phone='922111112',sector='Servicios',address='Calle Ficticia 1',municipality='Arona',locality='Los Cristianos',postal_code='38650')
   check(db()['companies'][newid]['address']=='Calle Ficticia 1','datos obligatorios persistidos sin exigir web')
   check('Completar ficha empresarial' not in get(newco,'select_course').text,'desbloqueo tras completar datos')
   # Territorial research: no paid provider; prepare, check permissions and persist.
   check(get(a,'territorial_prospecting').status_code==200,'prospección territorial accesible')
   check(get(teacher,'territorial_prospecting').status_code==403,'prospección territorial reservada a administración')
   post(a,'tp_create',expect=400,municipality='Arona',locality='Los Cristianos',sector='Asesorías',profile='advisory',budget=7,confirm='yes')
   post(a,'tp_create',municipality='Arona',locality='Los Cristianos',sector='Asesorías',profile='advisory',budget=20,confirm='yes')
   d=db();job=next(iter(d['territorial_prospecting'].values()))
   check(len(job['plan'])==8 and job['budget']==20 and job['history']==[],'plan persistido sin consumo API')
   post(a,'tp_step',expect=400,job=job['id'],revision=job['revision'])
   post(a,'tp_step',expect=409,job=job['id'],revision=job['revision'],confirm='yes')
   check(next(iter(db()['territorial_prospecting'].values()))['history']==[],'sin clave no se consume presupuesto')
   post(a,'tp_create',expect=409,municipality='Arona',locality='',sector='ETT',profile='ett',budget=20,confirm='yes')
   # Seed a synthetic cited candidate and test actual import without a provider.
   d=db();owner=next(iter(d['territorial_prospecting']));candidate={'name':'Prospección territorial ficticia SL','trade_name':'','nif':'','zone':'Arona · Los Cristianos','municipality':'Arona','locality':'Los Cristianos','postal_code':'38650','address':'Calle de prueba 99','sector':'Asesoría','phone':'922333333','emails':'info@prospect-example.invalid','website':'https://prospect-example.invalid','source':'https://prospect-example.invalid/contacto','kind':'Empresa','contact':''}
   d['territorial_prospecting'][owner]['rows']={'fake':{'data':candidate,'sources':[candidate['source']],'duplicates':[],'related':[],'verified':False,'imported':False}}
   (data/'data.json').write_text(json.dumps(d))
   d=db();d['territorial_prospecting'][owner]['rows']['fake']['data']['emails']='';(data/'data.json').write_text(json.dumps(d))
   post(a,'tp_import',job=job['id'],revision=job['revision'],confirm='yes',**{'selected[]':'fake'})
   d=db();check(not any(e['name']==candidate['name'] for e in d['companies'].values()),'impide importar empresa sin correo')
   d['territorial_prospecting'][owner]['rows']['fake']['data']['emails']=candidate['emails'];job=d['territorial_prospecting'][owner];(data/'data.json').write_text(json.dumps(d))
   post(a,'tp_import',job=job['id'],revision=job['revision'],confirm='yes',**{'selected[]':'fake'})
   d=db();record=next(e for e in d['companies'].values() if e['name']==candidate['name'])
   check(record['research_source']==candidate['source'] and record['sites'] and record['map'],'importación territorial con fuente, mapa y centro de trabajo')
   check(d['territorial_prospecting'][owner]['rows']['fake']['imported'],'candidata importada queda registrada')
   post(a,'tp_discard',job=job['id'],confirm='yes')
   check(not db()['territorial_prospecting'],'descartar explícitamente cierra investigación')
   # Change only the isolated fixture, preserving the existing password hash.
   before=db();before['accounts']['company']['company']=e2
   (data/'data.json').write_text(json.dumps(before))
   r=get(sessions['company'],'download',id=own)
   check(r.url.endswith('?v=login') and r.content!=payload,'cambio de empresa invalida sesion HTTP existente')
   before=db();del before['accounts']['teacher'];(data/'data.json').write_text(json.dumps(before))
   r=get(sessions['teacher'],'download',id=own)
   check(r.url.endswith('?v=login') and r.content!=payload,'revocacion docente invalida sesion HTTP existente')
   log.seek(0);errors=log.read();check(not any(x in errors for x in ('PHP Fatal error','PHP Warning','PHP Parse error')),'sin errores PHP')
  except Exception:
   log.seek(0);print(log.read()[-12000:],flush=True);raise
  finally:srv.terminate();srv.wait(timeout=5)
print('TOTAL',count)
