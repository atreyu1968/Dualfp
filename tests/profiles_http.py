import json, shutil, socket, subprocess, sys, tempfile, time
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
    csrf=BeautifulSoup(get(s,'login').text,'html.parser').select_one('input[name=csrf]')['value'];r=s.post(base,data={'action':action,'csrf':csrf,**kw},timeout=10);check(r.status_code==expect,action+' HTTP '+str(expect));return r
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
   d['docs']={'archived':{'course':c,'company':e1,'student':'A01','shared':True,'category':'Prueba','name':'ARCHIVO_RESERVADO.pdf','assignment_archived_at':'2026-01-01'}}
   (data/'data.json').write_text(json.dumps(d))
   (data/'files').mkdir(exist_ok=True);(data/'files'/'archived').write_bytes(b'prueba')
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
    s=sessions[role];check(get(s,'fc_group_export',c=c,g=g).status_code==403,role+' informe colectivo denegado');check(get(s,'download',id='archived').status_code==403,role+' documento archivado denegado')
   bt=sessions['bt'];check('ARCHIVO_RESERVADO.pdf' not in get(bt,'business_tutor',c=c).text,'metadatos archivados no visibles')
   post(bt,'at_save',expect=409,c=c,student='A01',day=closed,status='Asistencia',minutes=360,note='')
   post(bt,'at_save',expect=409,c=c,student='A01',day=day,status='Asistencia',minutes=361,note='')
   post(bt,'at_save',expect=403,c=c,student='A02',day=day,status='Asistencia',minutes=360,note='')
   post(sessions['company'],'at_save',expect=403,c=c,student='A01',day=day,status='Asistencia',minutes=360,note='')
   post(bt,'at_save',c=c,student='A01',day=day,status='Asistencia',minutes=360,note='')
   check(db()['attendance'][c]['A01'][day]['minutes']==360,'asistencia valida persistida')
   post(sessions['teacher'],'fc_closed',expect=403,c=c,day=day,reason='No autorizado')
   post(sessions['teacher'],'fc_student',expect=403,c=c,student='A02',day=day,minutes=0,reason='No autorizado')
   post(bt,'fc_student',expect=403,c=c,student='A01',day=day,minutes=0,reason='No autorizado')
   log.seek(0);errors=log.read();check(not any(x in errors for x in ('PHP Fatal error','PHP Warning','PHP Parse error')),'sin errores PHP')
  finally:srv.terminate();srv.wait(timeout=5)
print('TOTAL',count)
