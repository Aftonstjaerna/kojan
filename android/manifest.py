"""Skriver AndroidManifest.xml i Androids binära format, med attribut som är nyare än SDK:n som finns här."""
import struct,sys,re,subprocess
NS='http://schemas.android.com/apk/res/android'
EXTRA={'foregroundServiceType':0x01010599}
def attrs(jar):
    o=subprocess.run(['javap','-constants','-cp',jar,'android.R$attr'],capture_output=True,text=True).stdout
    return {**{m[1]:int(m[2]) for m in re.finditer(r'int (\w+) = (-?\d+);',o)},**EXTRA}
def build(tree,ids):
    names=[];pool={}
    def walk(t):
        for k in t[1]:
            if k.startswith('a:') and k[2:] not in names: names.append(k[2:])
        for c in t[2]: walk(c)
    walk(tree); names.sort(key=lambda n:ids[n]); strs=list(names)
    for i,n in enumerate(names): pool['@'+n]=i
    def s(x):
        if x not in pool: pool[x]=len(strs); strs.append(x)
        return pool[x]
    body=b''; NO=0xffffffff; line=1
    def chunk(t,hs,data): return struct.pack('<HHI',t,hs,8+len(data))+data
    pre,uri=s('android'),s(NS); body+=chunk(0x100,16,struct.pack('<IIII',line,NO,pre,uri))
    def el(t):
        nonlocal body
        tag,at,ch=t; L=[]
        for k,v in at.items():
            a=k.startswith('a:'); n=k[2:] if a else k; raw=NO
            if isinstance(v,bool): ty,d=0x12,0xffffffff if v else 0
            elif isinstance(v,tuple): ty,d=v
            elif isinstance(v,int): ty,d=0x10,v
            else: d=raw=s(v); ty=3
            L.append((ids[n] if a else 1<<40,struct.pack('<IIIHBBI',uri if a else NO,pool['@'+n] if a else s(n),raw,8,0,ty,d&0xffffffff)))
        L.sort(key=lambda x:x[0]); nm=s(tag)
        body+=chunk(0x102,16,struct.pack('<IIIIHHHHHH',line,NO,NO,nm,20,20,len(L),0,0,0)+b''.join(x[1] for x in L))
        for c in ch: el(c)
        body+=chunk(0x103,16,struct.pack('<IIII',line,NO,NO,nm))
    el(tree); body+=chunk(0x101,16,struct.pack('<IIII',line,NO,pre,uri))
    off=[];data=b''
    for x in strs: off.append(len(data)); e=x.encode('utf-16le'); data+=struct.pack('<H',len(x))+e+b'\0\0'
    data+=b'\0'*(-len(data)%4); sp=chunk(1,28,struct.pack('<IIIII',len(strs),0,0,28+4*len(strs),0)+struct.pack('<%dI'%len(off),*off)+data)
    rm=chunk(0x180,8,struct.pack('<%dI'%len(names),*[ids[n] for n in names]))
    return struct.pack('<HHI',3,8,8+len(sp+rm+body))+sp+rm+body
if __name__=='__main__':
    jar,rjava,out,vc,vn=sys.argv[1:]; ids=attrs(jar); R=open(rjava).read()
    def ref(t,n): return (1,int(re.search(r'class %s \{.*?int %s=(0x\w+);'%(t,n),R,re.S)[1],16))
    P='android.permission.'; perm=lambda n,**k:('uses-permission',{'a:name':P+n,**{'a:'+a:b for a,b in k.items()}},[]); A=lambda n:('action',{'a:name':n},[]); C=lambda n:('category',{'a:name':'android.intent.category.'+n},[]); I='android.intent.action.'
    t=('manifest',{'package':'se.kojan.app','a:versionCode':int(vc),'a:versionName':vn,'platformBuildVersionCode':34,'platformBuildVersionName':'14'},[
     ('uses-sdk',{'a:minSdkVersion':29,'a:targetSdkVersion':34},[]),
     *[perm(x) for x in 'INTERNET ACCESS_NETWORK_STATE WAKE_LOCK RECEIVE_BOOT_COMPLETED VIBRATE POST_NOTIFICATIONS FOREGROUND_SERVICE FOREGROUND_SERVICE_REMOTE_MESSAGING USE_EXACT_ALARM RECORD_AUDIO MODIFY_AUDIO_SETTINGS ACCESS_COARSE_LOCATION ACCESS_FINE_LOCATION REQUEST_IGNORE_BATTERY_OPTIMIZATIONS REQUEST_INSTALL_PACKAGES UPDATE_PACKAGES_WITHOUT_USER_ACTION'.split()], perm('SCHEDULE_EXACT_ALARM',maxSdkVersion=32),
     *[('uses-feature',{'a:name':'android.hardware.'+x,'a:required':False},[]) for x in ('microphone','location','location.gps','touchscreen')],
     ('queries',{},[('intent',{},[A('android.media.action.IMAGE_CAPTURE')]),('intent',{},[A(I+'VIEW'),('data',{'a:scheme':'https'},[])])]),
     ('application',{'a:label':ref('string','app'),'a:icon':ref('mipmap','icon'),'a:theme':ref('style','T'),'a:allowBackup':False,'a:hardwareAccelerated':True,'a:supportsRtl':True},[
      ('activity',{'a:name':'se.kojan.app.MainActivity','a:exported':True,'a:launchMode':2,'a:configChanges':(0x11,0x1fb0),'a:windowSoftInputMode':(0x11,0x10)},[
       ('intent-filter',{},[A(I+'MAIN'),C('LAUNCHER')]),
       ('intent-filter',{},[A(I+'VIEW'),C('DEFAULT'),C('BROWSABLE'),('data',{'a:scheme':'kojan','a:host':'join'},[])]),
       ('intent-filter',{},[A(I+'SEND'),A(I+'SEND_MULTIPLE'),C('DEFAULT'),('data',{'a:mimeType':'*/*'},[])])]),
      ('service',{'a:name':'se.kojan.app.SyncService','a:exported':False,'a:foregroundServiceType':(0x11,0x200)},[]),
      ('receiver',{'a:name':'se.kojan.app.Receiver','a:exported':False},[('intent-filter',{},[A(I+'BOOT_COMPLETED'),A(I+'MY_PACKAGE_REPLACED')])]),
     ])])
    open(out,'wb').write(build(t,ids))
