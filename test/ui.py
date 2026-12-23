import json,time,sys,random,math
from playwright.sync_api import sync_playwright
from PIL import Image,ImageDraw,ImageFilter
ids=json.load(open('ids.json')); B='http://localhost:8123/'
random.seed(4)
for i in range(9): # påhittade landskap
    w,h=(1200,900) if i%3 else (900,1200); im=Image.new('RGB',(w,h)); d=ImageDraw.Draw(im); a=[(255,180,120),(120,180,230),(240,200,160),(90,120,180),(250,150,130)][i%5]
    for y in range(h): d.line([(0,y),(w,y)],fill=tuple(int(c*(1-y/h*.45)) for c in a))
    d.ellipse([w*.6,h*.12,w*.6+130,h*.12+130],fill=(255,240,200))
    for k in range(4): 
        p=[(x,h*(.45+k*.13)+math.sin(x/(90+40*k)+i*2+k)*50) for x in range(0,w+20,20)]; d.polygon(p+[(w,h),(0,h)],fill=(30+k*8+i*6,70-k*10+i*3,80-k*10))
    im.save(f'b{i}.jpg',quality=88)
errs=[]
with sync_playwright() as p:
    br=p.chromium.launch(args=['--use-fake-device-for-media-stream','--use-fake-ui-for-media-stream'])
    def ctx(login,pw,**k):
        c=br.new_context(locale='sv-SE',timezone_id='Europe/Stockholm',**k); g=c.new_page(); g.on('pageerror',lambda e:errs.append(login+': '+str(e))); g.on('console',lambda m:m.type=='error' and errs.append(login+' console: '+m.text)); g.goto(B); g.get_by_label('Användarnamn').fill(login); g.get_by_label('Lösenord').fill(pw); g.get_by_role('button',name='Logga in').click(); g.wait_for_selector('.hero'); return g
    mob=dict(viewport={'width':392,'height':850},device_scale_factor=2,has_touch=True,is_mobile=True)
    a=ctx('mikael','hemligt123',**mob); e=ctx('ella','lösenord99',viewport={'width':1280,'height':820}); a.screenshot(path='s_ny.png')
    a.get_by_role('button',name='Jag är med').click(); e.get_by_role('button',name='Jag är med').click()
    ev=lambda g,js:g.evaluate(js)
    # innehåll via appens eget api
    seed='''async([ids])=>{const n=o=>fetch('api.php?a=ops',{method:'POST',headers:{'X-Kojan':'1'},body:JSON.stringify({ops:o})}).then(r=>r.json());const d=(k)=>{const x=new Date();x.setDate(x.getDate()+k);return x.toISOString().slice(0,10)};const E=(i,t,w,k,h,c,x={})=>({id:'ev'+i+'x',k:'event',new:1,d:{title:t,who:w,start:d(k)+'T'+h,end:d(k)+'T'+h,cat:c,remind:60,...x}});
    const r=await n([E(1,'Fotbollsträning',[ids.H],0,'18:00','⚽',{repeat:'week',place:'Konstgräset'}),E(2,'Hämta granen',[ids.A,ids.S],0,'16:30','🎄'),E(3,'Tandläkaren',[ids.E],6,'10:15','🦷'),E(4,'Fjällen',[],9,'00:00','✈️',{allday:1,end:d(13)+'T00:00',countdown:1}),E(5,'Gitarrlektion',[ids.E],1,'11:00','🎵'),
    {id:'meal-'+d(0),k:'meal',d:{title:'Tacos',cook:ids.S,note:'Hugo rostar brödet'}},{id:'recept1x',k:'recipe',new:1,d:{title:'Köttfärssås',emoji:'🍝',ingr:'500 g köttfärs\\n1 gul lök\\n1 burk krossade tomater\\nSpaghetti'}},
    ...['Mjölk','Tomater','Kaffe','Köttfärs','Tortillabröd','Diskmedel','Glass','Bananer','Ost'].map((t,i)=>({id:'li'+i+'xx',k:'li',new:1,d:{list:'lista-handla',text:t,done:i==7?1:0}})),{id:'pack1x',k:'list',new:1,d:{name:'Packa till fjällen',emoji:'🎒'}},
    {id:'anteckn1',k:'note',new:1,d:{title:'Wifi i stugan',text:'Nät: Fjällbo\\nKod: snöstorm12',color:'#FFD966',pin:1}},{id:'anteckn2',k:'note',new:1,d:{title:'Skostorlekar',text:'Ella 38\\nHugo 41',color:'#9BD5F5'}},{id:'sys3x',k:'chore',new:1,d:{title:'Rasta Bosse',emoji:'🐶',who:[ids.E,ids.H],rot:1,days:[0,1,2,3,4,5,6],points:5}},{id:'sys4x',k:'chore',new:1,d:{title:'Ta ut soporna',emoji:'🗑️',who:[ids.A],days:[0,1,2,3,4,5,6],points:0}},
    {id:'status-'+ids.A,k:'status',d:{emoji:'🏠',text:'Hemma'}}]);return JSON.stringify(r.res.filter(x=>x.error))}'''
    print('seed',ev(a,'async x=>('+seed+')(x)' if 0 else seed) if 0 else a.evaluate(seed,[ids]))
    e.evaluate('''async ids=>{const n=o=>fetch('api.php?a=ops',{method:'POST',headers:{'X-Kojan':'1'},body:JSON.stringify({ops:o})}).then(r=>r.json());await n([{id:'status-'+ids.E,k:'status',d:{emoji:'🚌',text:'På väg hem'}},...['Hej allihop!','Kan någon hämta mig vid stationen?','Tåget är inne 16.42 🚆'].map((t,i)=>({id:'m'+i+'ella',k:'msg',new:1,d:{chat:'familjechatten',text:t}}))])}''',ids)
    a.wait_for_timeout(900); a.screenshot(path='s_hem.png')
    # chatt mellan två enheter
    a.get_by_role('navigation',name='Meny').get_by_text('Chatt').click(); a.wait_for_timeout(300); a.screenshot(path='s_chattar.png'); a.locator('.row',has_text='Tåget').click(); e.goto(B+'#/chatt/familjechatten'); e.wait_for_timeout(500)
    a.get_by_role('textbox',name='Meddelande').fill('Jag kommer!'); e.wait_for_selector('text=skriver',timeout=3000); print('skriver-indikator ok'); t=time.time(); a.get_by_role('button',name='Skicka',exact=True).click(); e.locator('.bub',has_text='Jag kommer!').wait_for(); print('chatt fram på %.0f ms'%((time.time()-t)*1000))
    with a.expect_file_chooser() as fc: a.get_by_role('button',name='Skicka bild, fil').click(); a.get_by_role('button',name='Bild eller film').click()
    fc.value.set_files('b1.jpg'); e.locator('.im img').wait_for(timeout=8000); print('bild i chatten ok')
    e.get_by_role('button',name='Skicka bild, fil').click(); e.get_by_role('button',name='Omröstning').click(); e.get_by_placeholder('Vad ska vi göra').fill('Film ikväll?'); e.get_by_placeholder('Svar 1').fill('Ensam hemma'); e.get_by_placeholder('Svar 2').fill('Karl-Bertil'); e.get_by_role('dialog').get_by_role('button',name='Skicka').click()
    a.locator('.poll button',has_text='Karl').click(); e.locator('.poll button',has_text='Ensam').click(); a.wait_for_timeout(500)
    m=e.locator('.msg',has_text='Jag kommer!'); m.hover(); m.locator('.mact').click(); e.get_by_role('dialog').get_by_text('❤️').click(); a.locator('.rs').wait_for()
    a.get_by_role('button',name='Spela in röst').click(); a.wait_for_timeout(1500); a.get_by_role('button',name='Skicka',exact=True).click(); e.locator('.bub audio').wait_for(timeout=8000); print('röst ok'); a.wait_for_timeout(600); a.screenshot(path='s_chatt.png'); e.screenshot(path='d_chatt.png')
    # bilder
    a.goto(B+'#/bilder'); a.wait_for_timeout(300)
    with a.expect_file_chooser() as fc: a.get_by_role('button',name='Ladda upp').click()
    fc.value.set_files([f'b{i}.jpg' for i in range(9)]); a.wait_for_timeout(250); a.locator('.grid button').nth(8).wait_for(timeout=30000); a.wait_for_timeout(500); a.screenshot(path='s_bilder.png')
    a.locator('.grid button').nth(2).click(); a.wait_for_timeout(700); a.get_by_role('button',name='Gilla').click(); a.wait_for_timeout(300); a.screenshot(path='s_visa.png'); assert a.evaluate('kojanBack()'); a.wait_for_timeout(100)
    for h,n in [('kalender','s_kal'),('mat','s_mat'),('listor/lista-handla','s_handla'),('sysslor','s_sysslor'),('mer','s_mer'),('anteckningar','s_ant'),('onskelistor','s_onska'),('skola','s_skola'),('laget','s_laget'),('filer','s_filer'),('installningar/utseende','s_utseende'),('admin','s_admin')]:
        a.goto(B+'#/'+h); a.wait_for_timeout(350); a.screenshot(path=n+'.png')
    o=a.evaluate("document.documentElement.scrollWidth"); print('bredd',o)
    a.goto(B+'#/kalender'); a.get_by_role('button',name='Ny händelse').click(); a.wait_for_timeout(300); a.screenshot(path='s_form.png'); a.evaluate('kojanBack()')
    a.goto(B+'#/admin'); a.get_by_role('button',name='Lägg till').click(); a.get_by_label('Namn',exact=True).last.fill('Mormor Åsa'); a.get_by_role('button',name='Skapa och bjud in').click(); a.locator('.qr svg').wait_for(); a.wait_for_timeout(300); a.screenshot(path='s_qr.png'); a.evaluate('kojanBack()')
    for h in ['hem','kalender','bilder']: e.goto(B+'#/'+h); e.wait_for_timeout(500); e.screenshot(path='d_'+h+'.png')
    # offline
    a.goto(B+'#/listor/lista-handla'); a.wait_for_timeout(500); a.context.set_offline(True); a.get_by_placeholder('Lägg till vara').fill('Havregryn, Lax'); a.keyboard.press('Enter'); a.wait_for_timeout(800); a.screenshot(path='s_off.png'); a.reload(); a.wait_for_timeout(1500); print('offline efter omstart:',a.locator('text=Havregryn').count()); a.context.set_offline(False); e.goto(B+'#/listor/lista-handla'); e.locator('text=Havregryn').wait_for(timeout=20000); print('offline skickat när nätet kom tillbaka')
    a.evaluate("fetch('api.php?a=ops',{method:'POST',headers:{'X-Kojan':'1'},body:JSON.stringify({ops:[{id:'pref-%s',k:'pref',d:{auto:0,theme:'kvall'}}]})})"%ids['A']); a.goto(B+'#/hem'); a.wait_for_timeout(700); a.screenshot(path='s_natt.png')
print('FEL:',*errs,sep='\n  ')
