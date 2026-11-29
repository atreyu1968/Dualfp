import json, re, shutil, socket, subprocess, sys, tempfile, time
from pathlib import Path
import requests
from bs4 import BeautifulSoup
root=Path(sys.argv[1]).resolve() if len(sys.argv)>1 else Path(__file__).resolve().parents[1]
assert not Path('/etc/fpdual/config.php').exists(),'Solo entorno de prueba aislado'
count=0
def check(ok,msg):
 global count
 assert ok,msg
 count+=1;print('OK',msg,flush=True)
with socket.socket() as sock:
 sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
with tempfile.TemporaryDirectory() as td:
 work=Path(td)/'app';shutil.copytree(root,work);data=Path(td)/'data';data.mkdir();(data/'seed.json').write_text('[]')
 pw='Test-Password-2026!';ph=subprocess.check_output(['php','-r','echo password_hash($argv[1],PASSWORD_DEFAULT);',pw],text=True)
 def config(mode):
  (work/'config.php').write_text("<?php return ['data_dir'=>"+repr(str(data))+",'admin_email'=>'admin@example.org','admin_password_hash'=>"+repr(ph)+",'public_url'=>'https://example.org','https_required'=>false,'mail_mode'=>"+repr(mode)+"];")
 config('resend')
 with open(Path(td)/'server.log','w+') as log:
  srv=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t',str(work)],stdout=log,stderr=log);time.sleep(.4)
  try:
   base=f'http://127.0.0.1:{port}/index.php';a=requests.Session();p=requests.Session();c='2026-2027';g='g1'
   def db():return json.loads((data/'data.json').read_text())
   def get(s,v,**kw):return s.get(base,params={'v':v,**kw},timeout=5)
   def post(s,action,expect=200,**kw):
    csrf=BeautifulSoup(get(s,'login').text,'html.parser').select_one('input[name=csrf]')['value'];r=s.post(base,data={'action':action,'csrf':csrf,**kw},timeout=5);check(r.status_code==expect,action+' HTTP '+str(expect));return r
   def settings(privacy,mode='auto',reg='yes',public='yes'):
    return post(a,'settings',center='Centro prueba',contact='admin@example.org',tutor='Tutor',privacy=privacy,reference='2025/2026',boc='',external='',active=c,rate='3.5',public=public,registration=reg,interest_mode=mode)
   def submit(mail,name,expect=200):
    return post(p,'interest',expect=expect,c=c,group=g,name=name,zone='Zona',sector='Servicios',contact='Responsable',email=mail,phone='',requested=2,notes='Consulta',consent='yes',campaign_optin='yes')
   post(a,'login',email='admin@example.org',password=pw)
   settings('');check('Introduzca el aviso de protección de datos' in get(a,'settings').text,'diagnóstico de privacidad ausente')
   check('El registro no está disponible' in get(p,'landing').text,'sin privacidad no se publica el registro')
   submit('manual@example.org','Manual prueba',403)
   settings('Aviso ficticio de prueba');check(db()['settings']['public'] and not db()['settings']['registration'],'publicación independiente del registro de cuentas')
   page=get(p,'landing').text;check('El registro no está disponible' in page and 'Enviar manifestación de interés' not in page,'sin Resend no se ofrece registro ni formulario genérico')
   check('name="campaign_optin"' not in page,'sin casilla de campañas en modo manual')
   submit('manual@example.org','Manual prueba');rid=next(iter(db()['interest_requests']));r=db()['interest_requests'][rid]
   check(r['manual_review'] and not r['verified_at'] and not r['optin'] and not r['token'],'solicitud manual no simula verificación ni consentimiento')
   check(not (data/'mail-test.jsonl').exists() and not db()['companies'],'sin correo ni ficha creada')
   check('Pendiente de revisión manual' in get(a,'interests',c=c).text,'estado visible en bandeja administrativa');check('Pendiente de revisión manual' in get(a,'interests',c=c,record=rid).text,'estado visible en ficha')
   post(a,'pc_approve',expect=400,id=rid,kind='Empresa');post(p,'pc_manual_review',expect=403,id=rid,confirmed='yes',review_note='Ficticio')
   post(a,'pc_manual_review',expect=400,id=rid,confirmed='no',review_note='Ficticio')
   post(a,'pc_manual_review',id=rid,confirmed='yes',review_note='Contacto telefónico ficticio para prueba')
   check(db()['interest_requests'][rid]['reviewed_at'] and not db()['interest_requests'][rid]['verified_at'],'revisión manual separada de verificación')
   post(a,'pc_approve',id=rid,existing='',kind='Empresa');d=db();eid=next(iter(d['companies']))
   check(not any(k.split('~')[0]==eid for k in d['links'][c]) and not d['accounts'] and not d['campaign_permissions'],'aprobación sin cuentas vinculaciones ni permisos');check(any(r['group_interest']==g and r['requested']==2 for r in d['directory_offers'][c][eid].values()),'oferta manual independiente')
   check(d['interest_evidence'][rid]['reviewed_at'] and not d['interest_evidence'][rid]['optin'],'evidencia manual sin consentimiento de campañas')
   config('test');settings('Aviso ficticio','manual',reg='no');submit('manual2@example.org','Manual segundo');check(not (data/'mail-test.jsonl').exists(),'manual explícito no envía aunque correo disponible')
   settings('Aviso ficticio','auto',reg='no');check('name="campaign_optin"' not in get(p,'landing').text,'portada sin formulario antiguo')
   submit('auto@example.org','Auto prueba');d=db();rid=next(k for k,v in d['interest_requests'].items() if v['email']=='auto@example.org');msg=json.loads((data/'mail-test.jsonl').read_text().splitlines()[-1]);token=re.search(r'[?&]t=([a-f0-9]+)',msg['body']).group(1)
   check(d['interest_requests'][rid]['token']!=token and not d['interest_requests'][rid]['manual_review'],'token hash y flujo automático')
   post(p,'pc_verify',token=token,campaign_optin='yes');post(a,'pc_approve',id=rid,kind='Empresa',existing='');d=db();eid=next(k for k,v in d['companies'].items() if v['emails']=='auto@example.org');check(d['campaign_permissions'][eid]['auto@example.org']['allowed'],'doble confirmación automática conserva permiso')
   settings('Aviso ficticio',public='no',reg='no');check('Enviar manifestación de interés' not in get(p,'landing').text,'portada sin formulario antiguo')
   settings('Aviso ficticio','auto',reg='yes',public='yes');page=get(p,'landing').text;check('Solicitar registro de empresa' in page and 'Enviar manifestación de interés' not in page,'registro sustituye formulario en portada');check('portal de empleo especializado' in page,'portal de empleo conservado');check(get(p,'register').status_code==200 and 'Enviar solicitud' in get(p,'register').text,'solicitud de registro accesible');
   d=db();origin=next(iter(d['companies']));invite='a'*64
   import hashlib
   d['first_invites']={hashlib.sha256(invite.encode()).hexdigest():{'company':origin,'email':'invited@example.org','course':c,'expires':int(time.time())+3600,'renewal':False}}
   (data/'data.json').write_text(json.dumps(d))
   check('name="invite"' in get(p,'register',invite=invite).text,'registro conserva invitacion')
   args=dict(name='Invitada',nif='B12345678',contact='Responsable',group=g,requested=2,consent='yes',invite=invite,phone='922111112',sector='Servicios',address='Calle Ficticia 1',municipality='Arona',locality='Los Cristianos',postal_code='38650')
   incomplete=dict(args);incomplete.pop('address')
   post(p,'register',expect=400,email='invited@example.org',**incomplete)
   check(not db()['registrations'],'solicitud tokenizada incompleta no se registra')
   incomplete.pop('invite')
   post(p,'register',expect=400,email='ordinary@example.org',**incomplete)
   check(not db()['registrations'],'solicitud pública incompleta no se registra')
   post(p,'register',expect=403,email='wrong@example.org',**args)
   post(p,'register',email='invited@example.org',**args)
   d=db();rid=next(k for k,v in d['registrations'].items() if v['email']=='invited@example.org')
   check(d['registrations'][rid]['origin_company']==origin,'solicitud vinculada a empresa de origen')
   msg=json.loads((data/'mail-test.jsonl').read_text().splitlines()[-1]);token=re.search(r'[?&]t=([a-f0-9]+)',msg['body']).group(1)
   post(p,'verify',token=token,password=pw,repeat=pw)
   post(a,'approve_registration',expect=409,rid=rid,existing='')
   n=len(db()['companies']);post(a,'approve_registration',rid=rid,existing=origin)
   check(len(db()['companies'])==n,'aprobacion reutiliza ficha sin duplicar')
   check(db()['companies'][origin]['address']=='Calle Ficticia 1','datos ausentes de ficha vinculada recuperados desde registro')
   ordinary=dict(args);ordinary.pop('invite')
   post(p,'register',email='ordinary@example.org',**ordinary)
   d=db();newrid=next(k for k,v in d['registrations'].items() if v['email']=='ordinary@example.org')
   check(d['registrations'][newrid]['address']=='Calle Ficticia 1' and d['registrations'][newrid]['postal_code']=='38650','registro público completo conserva domicilio y CP')
   log.seek(0);errors=log.read();check(not any(x in errors for x in ('PHP Fatal error','PHP Warning','PHP Parse error')),'sin errores PHP')
  finally:srv.terminate();srv.wait(timeout=5)
print('TOTAL',count)
