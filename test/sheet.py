import sys
from PIL import Image
o,h,*f=sys.argv[1:]; h=int(h); I=[Image.open(x+'.png').convert('RGB') for x in f]; I=[i.resize((i.width*h//i.height,h)) for i in I]; W=sum(i.width+12 for i in I); c=Image.new('RGB',(W,h),(128,128,128)); x=0
for i in I: c.paste(i,(x,0)); x+=i.width+12
c.save(o)
