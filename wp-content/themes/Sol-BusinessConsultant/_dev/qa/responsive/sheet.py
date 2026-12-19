import sys
from PIL import Image
# usage: sheet.py in.png out_prefix strip_h per_sheet
src, pre, sh, per = sys.argv[1], sys.argv[2], int(sys.argv[3]), int(sys.argv[4])
import glob
parts = sorted(glob.glob(src.replace('.png','.part*.png')), key=lambda f:int(f.split('.part')[1].split('.')[0])) or [src]
ims=[Image.open(f).convert('RGB') for f in parts]; w=ims[0].size[0]; h=sum(i.size[1] for i in ims)
im=Image.new('RGB',(w,h)); y=0
for i in ims: im.paste(i,(0,y)); y+=i.size[1]
strips = [im.crop((0, y, w, min(y+sh, h))) for y in range(0, h, sh)]
for i in range(0, len(strips), per):
    grp = strips[i:i+per]; gap = 12
    out = Image.new('RGB', (len(grp)*w + (len(grp)-1)*gap, sh), (255, 0, 255))
    for j, s in enumerate(grp): out.paste(s, (j*(w+gap), 0))
    out.save(f"{pre}-{i//per+1}.png")
print(len(strips), 'strips', (len(strips)+per-1)//per, 'sheets')
