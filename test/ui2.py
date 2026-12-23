import json,time,requests,threading,base64,random,sqlite3,glob
from playwright.sync_api import sync_playwright
exec(open('/tmp/t/api_test.py').read().split('n=0\ndef t')[0]); ids=json.load(open('/tmp/t/ids.json')); errs=[]
A=U();A.p('login',{'login':'mikael','pass':'hemligt123'});E=U();E.p('login',{'login':'ella','pass':'lösenord99'});H=U();print('hugo',H.p('login',{'login':'hugo','pass':'lösenord99'})[0])
# bakgrundstjänsten: ska inte väckas i onödan, men direkt av meddelanden
s=H.g('poll',since=0,hold=0,nf=1,i='bg')[1]; print('nf1 första',s['seq'],s['me']==ids['H'],len(s['n'])); res={}
def w(): r=H.g('poll',since=s['seq'],hold=20,nf=1,i='bg')[1]; res['t']=time.time(); res['r']=r
th=threading.Thread(target=w);th.start();time.sleep(.6);A.op('li','stilla1',{'list':'lista-handla','text':'x'},new=1);A.p('typing',{'c':'familjechatten'});time.sleep(1);print('väcks inte av inköpslistan:','t' not in res);t0=time.time();A.op('msg','ropmsg1',{'chat':'familjechatten','text':'Hej Hugo'},new=1);th.join();print('notis på %.0f ms'%((res['t']-t0)*1000),res['r']['n'])
A.rm('stilla1'); A.op('shout','shout11',{'text':'Maten är klar!','emoji':'🍽️','to':[]},new=1); print('ropa',H.g('poll',since=res['r']['seq'],hold=0,nf=1,i='bg')[1]['n'])
with sync_playwright() as p:
    br=p.chromium.launch(); mob=dict(viewport={'width':392,'height':850},device_scale_factor=2,has_touch=True,is_mobile=True,locale='sv-SE',timezone_id='Europe/Stockholm')
    inv=A.p('adduser',{'login':'morfar','name':'Morfar','role':'adult','color':'#4E8F2E'})[1]['invite']
    c=br.new_context(**mob,user_agent='Mozilla/5.0 (Linux; Android 15; SM-S921B) AppleWebKit/537.36 Chrome/140 Mobile Safari/537.36'); g=c.new_page(); g.on('pageerror',lambda e:errs.append(str(e))); g.goto(B+'#/join/'+inv); g.wait_for_selector('text=Öppna i appen',timeout=8000); g.screenshot(path='/tmp/t/x_join.png'); print(g.locator('a.pri').get_attribute('href')); g.get_by_text('Fortsätt i webbläsaren').click(); g.wait_for_timeout(200); g.screenshot(path='/tmp/t/x_join2.png')
    # låtsas-Android
    c=br.new_context(**mob); img=base64.b64encode(open('/tmp/t/b2.jpg','rb').read()).decode()
    c.add_init_script('window.__log=[];const D=atob("%s");window.KojanApp={ready(){__log.push("ready")},seq(n){},login(){__log.push("login")},logout(){__log.push("logout")},theme(c,d){__log.push("theme "+c+d)},notifOk:()=>true,askNotif(){},batteryOk:()=>false,battery(){},notifSettings(){},changeServer(){},device:()=>"Samsung Galaxy, appen",version:()=>1,dark:()=>!!window.__d,rem(s){window.__rem=s},open(){},read:(n,o)=>btoa(D.slice(o,o+393216))};'%img)
    g=c.new_page(); g.on('pageerror',lambda e:errs.append(str(e))); g.goto(B); g.get_by_label('Användarnamn').fill('hugo'); g.get_by_label('Lösenord').fill('lösenord99'); g.get_by_role('button',name='Logga in').click(); g.wait_for_selector('.hero'); g.get_by_role('button',name='Jag är med').click(); g.wait_for_timeout(500); g.screenshot(path='/tmp/t/x_barn.png'); print(g.evaluate('__log'),'larm',g.evaluate('__rem.length'))
    g.evaluate('window.__d=1;kojanDark()'); g.wait_for_timeout(100); print('mörkt:',g.evaluate('document.documentElement.dataset.dark'))
    n0=len([1 for k,v in A.items().items() if v['k']=='photo']); g.evaluate('kojanShared([{n:0,name:"Solnedgång.jpg",mime:"image/jpeg"}],"")'); g.wait_for_timeout(300); g.screenshot(path='/tmp/t/x_dela.png'); g.get_by_role('dialog').get_by_text('Bilder',exact=True).click(); g.wait_for_timeout(2000); print('delad bild +',len([1 for k,v in A.items().items() if v['k']=='photo'])-n0)
    print('barnet ser inte admin:',g.goto(B+'#/admin') is None, g.get_by_text('Bara för admin').count())
    g.goto(B+'#/hem'); g.get_by_role('button',name='Ropa',exact=True).click(); g.wait_for_timeout(300); g.screenshot(path='/tmp/t/x_ropa.png'); g.evaluate('kojanBack()')
    # ändra bara en gång i en serie
    g.goto(B+'#/kalender'); g.locator('.ev',has_text='Fotboll').first.click(); g.get_by_role('button',name='Ändra').click(); g.get_by_label('Vad händer?').fill('Match!'); g.get_by_role('button',name='Spara').click(); g.get_by_role('button',name='Bara den här').click(); g.wait_for_timeout(500); it=A.items(); ev=it['ev1x']['d']; print('serie:',ev['title'],ev.get('ex'),[v['d']['start'] for v in it.values() if v['d'].get('title')=='Match!']); g.screenshot(path='/tmp/t/x_kal.png')
    # mycket innehåll
    db=sqlite3.connect(glob.glob('/tmp/t/srv/data_*/kojan.sqlite')[0],timeout=20); q=int(db.execute("select v from meta where k='seq'").fetchone()[0]); now=int(time.time()*1000); f=[r[0] for r in db.execute("select id from files where thumb=1")]; R=[]
    for i in range(4000): q+=1; R.append((f'mm{i:06}','msg',random.choice([ids['S'],ids['E'],ids['H']]),'familjechatten',json.dumps({'chat':'familjechatten','text':f'Meddelande nummer {i}'}),now-(4000-i)*6e4,now,q,q,0))
    for i in range(3000): q+=1; R.append((f'pp{i:06}','photo',ids['S'],None,json.dumps({'file':random.choice(f),'taken':now-i*7e6,'album':''}),now,now,q,q,0))
    for i in range(800): q+=1; R.append((f'ee{i:06}','event',ids['S'],None,json.dumps({'title':f'Händelse {i}','start':time.strftime('%Y-%m-%dT10:00',time.localtime(time.time()+(i-600)*43200)),'end':time.strftime('%Y-%m-%dT11:00',time.localtime(time.time()+(i-600)*43200)),'who':[]}),now,now,q,q,0))
    db.executemany('insert into items values(?,?,?,?,?,?,?,?,?,?)',R); db.execute("update meta set v=? where k='seq'",(q,)); db.commit()
    g.evaluate("location.hash='#/hem'"); g.wait_for_timeout(1500); t=time.time(); g.reload(); g.wait_for_selector('.hero'); g.wait_for_timeout(1500); print('start med 3000 bilder: %.0f ms'%((time.time()-t)*1000))
    for h,s in [('bilder','.grid button'),('kalender','.cd'),('chatt/familjechatten','.bub'),('hem','.hero')]:
        t=time.time(); g.evaluate("h=>location.hash=h",'#/'+h); g.wait_for_selector(s); g.evaluate('new Promise(r=>requestAnimationFrame(()=>setTimeout(r)))'); print(h,'%.0f ms'%((time.time()-t)*1000))
    g.evaluate("location.hash='#/chatt/familjechatten'"); g.wait_for_selector('.bub'); 
    for _ in range(4): g.evaluate("document.querySelector('.msgs').scrollTop=-1e7"); g.wait_for_timeout(700)
    print('äldre meddelanden laddade:',g.locator('.bub').count())
    # ny server
    import subprocess,shutil; shutil.rmtree('/tmp/t/srv2',ignore_errors=True); shutil.copytree('/home/claude/kojan/server','/tmp/t/srv2'); P=subprocess.Popen(['php','-S','localhost:8124'],cwd='/tmp/t/srv2',stderr=subprocess.DEVNULL); time.sleep(1); g=br.new_context(**mob).new_page(); g.goto('http://localhost:8124/'); g.wait_for_selector('text=Bygg er koja'); g.screenshot(path='/tmp/t/x_setup.png'); P.kill()
print('FEL',errs)
