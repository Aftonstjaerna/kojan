"""Ger ut en ny version: python3 release.py 1.2.0
Bygger webbdelen, höjer app- och programversionen om deras kod har ändrats, och skriver signerade paket till dist/."""
import json,sys,os,re,glob,gzip,base64,hashlib,subprocess
R=os.path.dirname(os.path.abspath(__file__)); os.chdir(R); run=lambda *a:subprocess.run(a,check=True)
S=json.load(open('version.json')) if os.path.exists('version.json') else {'n':0}
if len(sys.argv)>1: S['n']+=1; S['v']=sys.argv[1]; json.dump(S,open('version.json','w'))
st=json.load(open('byggt.json')) if os.path.exists('byggt.json') else {}
def h(fs): return hashlib.sha256(b''.join(f.encode()+open(f,'rb').read() for f in sorted(fs))).hexdigest()
def pack(files,prefix,n,v,out):
    b=gzip.compress(json.dumps({k:base64.b64encode(open(p,'rb').read()).decode() for k,p in files.items()}).encode(),9,mtime=0); sha=hashlib.sha256(b).hexdigest()
    sig=subprocess.run(['openssl','dgst','-sha256','-sign','nycklar/uppdatering.key'],input=f'{prefix}|{n}|{v}|{sha}'.encode(),capture_output=True,check=True).stdout
    head={'n':n,'v':v,'sha':sha,'sig':base64.b64encode(sig).decode(),'php':'7.4'}; open(out,'wb').write(json.dumps(head).encode()+b'\n'+b); return head
# Android
K='android/java/se/kojan/app/K.java'; src=lambda:h([f for f in glob.glob('android/**/*',recursive=True) if os.path.isfile(f) and '/out/' not in f and f!=K])+hashlib.sha256(re.sub(r'VERSION = \d+','',open(K).read()).encode()).hexdigest()
s=src()
if s!=st.get('android') or not os.path.exists('server/app/Kojan.apk'):
    if st.get('android'): t=open(K).read(); open(K,'w').write(re.sub(r'VERSION = (\d+)',lambda m:f'VERSION = {int(m[1])+1}',t))
    run('bash','android/build.sh'); st['android']=s
# datorprogrammet
D=[f for f in glob.glob('desktop/kod/*') if not f.endswith('version.json')]; s=h(D); V='desktop/kod/version.json'
if s!=st.get('desk'):
    n=(json.load(open(V))['n'] if os.path.exists(V) else 1)+1; json.dump({'n':n},open(V,'w')); st['desk']=s; pack({os.path.basename(f):f for f in D+[V]},'kojan-dator',n,S['v'],'server/app/dator.kojan')
run('node','build.mjs'); os.makedirs('dist',exist_ok=True)
F={os.path.relpath(f,'server'):f for f in glob.glob('server/**/*',recursive=True)+['server/.htaccess'] if os.path.isfile(f)}; assert not any(k.startswith(('data_','config')) for k in F)
head=pack(F,'kojan',S['n'],S['v'],'dist/uppdatering.kojan'); json.dump({'n':head['n'],'v':head['v']},open('dist/version.json','w')); json.dump(st,open('byggt.json','w')); print('Klar:',S,len(F),'filer',os.path.getsize('dist/uppdatering.kojan')//1024,'kB')
