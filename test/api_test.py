import requests,time,threading,json,io
from PIL import Image
B='http://localhost:8123/'; 
class U:
    def __init__(s): s.s=requests.Session(); s.s.headers['X-Kojan']='1'
    def g(s,a,**p): r=s.s.get(B+'api.php',params={'a':a,**p}); return r.status_code,r.json()
    def p(s,a,d={},**q): r=s.s.post(B+'api.php',params={'a':a,**q},data=json.dumps(d)); return r.status_code,r.json()
    def op(s,k,i,d,**x): c,r=s.p('ops',{'ops':[{'id':i,'k':k,'d':d,**x}]}); return r['res'][0]
    def rm(s,i): return s.p('ops',{'ops':[{'id':i,'del':1}]})[1]['res'][0]
    def items(s): return {x['id']:x for x in s.g('poll',since=0,hold=0)[1]['items'] if 'k' in x}
    def up(s,b,name,mime): 
        i=s.p('upload',{'name':name,'mime':mime,'size':len(b)})[1]['id']
        for o in range(0,len(b),65536): r=s.s.post(B+'api.php',params={'a':'chunk','id':i,'off':o},data=b[o:o+65536]); assert r.ok,r.text
        return i
n=0
def t(name,c):
    global n; n+=1; print(('OK  ' if c else 'FEL ')+name); 
A=U(); t('setup krävs',A.g('state')[1]['setup'])
t('setup',A.p('setup',{'family':'Familjen Ek','name':'Mikael','login':'mikael','pass':'hemligt123','color':'#1668B8'})[0]==200)
t('setup går inte två gånger',U().p('setup',{'family':'X','name':'x','login':'hacker','pass':'hemligt123'})[0]==403)
t('utan inloggning nekas',U().g('poll',since=0)[0]==401)
r=requests.post(B+'api.php?a=login',data='{}'); t('CSRF-skydd',r.status_code==403)
us={}
for l,nm,ro,c in [('sara','Sara','adult','#CF1F8A'),('ella','Ella','child','#7A4FC9'),('hugo','Hugo','child','#D9541E')]:
    s,r=A.p('adduser',{'login':l,'name':nm,'role':ro,'color':c}); u=U(); s2,r2=u.p('join',{'t':r['invite'],'pass':'lösenord99','device':'Test'}); assert s2==200,(r2); u.id=r['id']; us[l]=u
    if l=='sara': t('inbjudan bara en gång',U().p('join',{'t':r['invite'],'pass':'lösenord99'})[0]==404)
S,E,H=us['sara'],us['ella'],us['hugo']; A.id=A.g('state')[1]['me']['id']
t('barn kan inte skapa användare',E.p('adduser',{'login':'x1','name':'x','role':'admin'})[0]==403)
t('vuxen (ej admin) kan inte skapa användare',S.p('adduser',{'login':'x2','name':'x','role':'admin'})[0]==403)
t('barn kan inte göra sig till admin','error' in E.op('user',E.id,{'role':'admin'}) or E.g('state')[1]['me']['role']=='child')
t('barn kan inte ändra familjen','error' in E.op('family','family',{'approve':0}))
dm='dm-'+'-'.join(sorted([E.id,H.id])); t('barnens egen chatt','item' in E.op('chat',dm,{'dm':1,'members':[E.id,H.id]},new=1))
E.op('msg','hemligtmsg',{'chat':dm,'text':'Vad ska vi köpa till pappa?'},new=1)
t('Hugo ser den','hemligtmsg' in H.items()); t('admin ser den INTE','hemligtmsg' not in A.items() and dm not in A.items())
t('admin kan inte skriva in sig','error' in A.op('msg','intrang1',{'chat':dm,'text':'hej'},new=1)); t('admin söker inget',A.g('search',q='pappa')[1]['items']==[])
f=E.up(b'x'*200000,'hemlig.txt','text/plain'); E.op('msg','filmsg1',{'chat':dm,'file':{'id':f,'name':'hemlig.txt','mime':'text/plain','size':200000}},new=1)
t('fil: Hugo når',H.s.get(B+'file.php?id='+f).status_code==200); t('fil: admin nekas',A.s.get(B+'file.php?id='+f).status_code==404); t('fil: utloggad nekas',requests.get(B+'file.php?id='+f).status_code==401)
r=H.s.get(B+'file.php?id='+f,headers={'Range':'bytes=100-199'}); t('delhämtning',r.status_code==206 and len(r.content)==100)
E.rm('filmsg1'); t('borttagen fil är borta',H.s.get(B+'file.php?id='+f).status_code==404)
t('kan inte ändra andras meddelande','error' in H.op('msg','hemligtmsg',{'text':'x'})); H.op('msg','hemligtmsg',{'r.'+H.id:'❤️','r.'+E.id:'👎'}); t('bara egen reaktion',E.items()['hemligtmsg']['d']['r']=={H.id:'❤️'})
E.op('msg','hemligtmsg',{'chat':dm,'text':'Vad ska vi köpa till pappa?'},new=1); t('dubbelsänt = en gång',not E.items()['hemligtmsg']['d'].get('edited'))
A.op('wish','onskan1',{'uid':A.id,'title':'Kaffekvarn'},new=1); E.op('claim','claim-onskan1',{'wish':'onskan1'})
q0=S.g('poll',since=0,hold=0)[1]['seq']; t('Sara ser köpet','claim-onskan1' in S.items()); t('den som önskar ser det inte','claim' not in json.dumps(A.g('poll',since=0,hold=0)[1])+json.dumps(A.g('poll',since=1,hold=0)[1]))
E.op('note','privat1',{'title':'Dagbok','text':'x','private':1},new=1); t('privat anteckning','privat1' not in A.items() and 'privat1' in E.items())
E.op('hw','laxa1',{'subject':'Matte','title':'s 34','due':'2026-12-28'},new=1); t('syskon ser inte läxor','laxa1' not in H.items() and 'laxa1' in S.items())
A.op('chore','syssla1',{'title':'Disk','who':[E.id],'days':[0,1,2,3,4,5,6],'points':10},new=1); d=time.strftime('%Y-%m-%d'); c=f'cd-syssla1-{d}-{E.id}'
r=E.op('cdone',c,{'chore':'syssla1','date':d,'uid':E.id,'ok':1,'points':9999}); t('barn kan inte godkänna sig själv',r['item']['d']['ok']==0 and r['item']['d']['points']==10); t('...inte i efterhand heller','error' in E.op('cdone',c,{'ok':1})); t('vuxen godkänner',S.op('cdone',c,{'ok':1})['item']['d']['ok']==1)
t('barn kan inte betala ut','error' in E.op('pay','pay123',{'uid':E.id,'points':-500},new=1)); t('barn kan inte skapa sysslor','error' in H.op('chore','sys2',{'title':'x','who':[E.id]},new=1))
# direktsynk
seq=H.g('poll',since=0,hold=0)[1]['seq']; res={}
def w(): r=H.g('poll',since=seq,hold=20,nf=2,i='a'); res['t']=time.time(); res['r']=r
th=threading.Thread(target=w); th.start(); time.sleep(1.5); t0=time.time(); A.op('event','handelse1',{'title':'Julafton','start':'2026-12-24T15:00','end':'2026-12-24T16:00','who':[],'remind':60},new=1); th.join(); ms=(res['t']-t0)*1000
t(f'ny händelse når Hugo på {ms:.0f} ms',ms<600 and res['r'][1]['items'][0]['id']=='handelse1' and res['r'][1]['n'][0]['title']=='Nytt i kalendern'); print('     påminnelser',res['r'][1]['rem'][:1])
c=[]
def many(u,k): 
    for i in range(25): c.append('item' in u.op('li',f'vara{k}x{i}',{'list':'lista-handla','text':f'v{k}{i}'},new=1))
T=[threading.Thread(target=many,args=(u,k)) for k,u in enumerate([A,S,E,H])]; t0=time.time(); [x.start() for x in T]; [x.join() for x in T]; t(f'100 samtidiga ändringar på {time.time()-t0:.1f} s',all(c) and len(c)==100 and sum(k.startswith('vara') for k in A.items())==100)
for i in list(A.items()): 
    if i.startswith('vara'): A.rm(i)
k=A.g('account')[1]['ics']; r=requests.get(B+'ics.php?k='+k); t('ics',r.ok and 'SUMMARY:Julafton' in r.text and 'DTSTART:20261224T140000Z' in r.text)
import glob,re; dd=glob.glob('srv/data_*')[0].split('/')[1]; t('användarnamn oberoende av skiftläge',U().p('login',{'login':'MIKAEL','pass':'hemligt123'})[0]==200)
codes=[U().p('login',{'login':'sara','pass':'fel'})[0] for _ in range(12)]; t('spärr vid gissning',codes[-1]==429)
import subprocess; import sqlite3
sqlite3.connect('srv/'+dd+'/kojan.sqlite').execute('delete from tries').connection.commit()
A.p('edituser',{'id':H.id,'active':False}); t('avstängd loggas ut',H.g('poll',since=0)[0]==401); A.p('edituser',{'id':H.id,'active':True}); t('admin kan inte låsa ute sig',A.p('edituser',{'id':A.id,'role':'child'})[0]==400)
b=A.s.get(B+'api.php?a=backup'); t('säkerhetskopia',b.content[:6]==b'SQLite'); t('barn får ingen säkerhetskopia',E.g('backup')[0]==403)
json.dump({k:v for k,v in [('A',A.id),('S',S.id),('E',E.id),('H',H.id),('dm',dm)]},open('ids.json','w'))
