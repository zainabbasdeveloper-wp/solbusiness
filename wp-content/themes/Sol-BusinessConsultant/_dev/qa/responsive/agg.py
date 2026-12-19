import json,sys,collections,re
d=json.load(open(sys.argv[1],encoding='utf-8'))
B='https://solbusinessconsultant.com.au'
agg=collections.defaultdict(lambda: collections.defaultdict(set))  # issue -> key -> set(page@w)
errs=collections.Counter()
def norm(sel): return re.sub(r'#[\w-]*\d[\w-]*','#id',sel)
for u,v in d.items():
    p=u.replace(B,'')
    for e in v['errors']:
        if 'not implemented' in e: continue
        errs[e[:100]]+=1
    for m in v['widths']:
        w=m['w']; tag=f"{p}@{w}"
        if m['docW']>w: agg['page wider than screen'][f"docW {m['docW']}"].add(tag)
        for o in m['overflow']: agg['element sticks out'][norm(o['sel'])].add(tag)
        for o in m['textOverflow']: agg['text overflows box'][norm(o['sel'])+' :: '+o['text'][:30]].add(tag)
        for o in m['textOverlap']: agg['text overlaps text'][norm(o['aSel'])+' X '+norm(o['bSel'])].add(tag)
        for o in m.get('tinyTargets',{}).get('samples',[]): agg['small tap target'][norm(o['sel'])+f" ({o['w']}x{o['h']})"].add(tag)
        for o in m['smallText']['samples']: agg['small text'][norm(o['sel'])+f" {o['fs']}px"].add(tag)
        for o in m['images']: agg['image '+o['issue']][norm(o['sel'])].add(tag)
        for o in m.get('widgetCover',[]): agg['floating widget covers content'][norm(o['widget'])+' OVER '+norm(o['covers'])+' :: '+o['text'][:25]].add(tag)
        for o in m['fixedOverlap']: agg['floating widgets overlap each other'][' X '.join(map(norm,o))].add(tag)
        if m['longestLine'].get('chars',0)>110: agg['very long text lines'][norm(m['longestLine']['sel'])].add(tag)
        if m.get('h1Visible') is False: agg['H1 below first screen'][''].add(tag)
        if not m['viewportMeta']: agg['no viewport meta'][''].add(tag)
for k,v in agg.items():
    print(f"\n### {k}: {len(v)} distinct")
    for key,tags in sorted(v.items(), key=lambda x:-len(x[1]))[:12]:
        ws=sorted({int(t.split('@')[1]) for t in tags}); pages={t.split('@')[0] for t in tags}
        print(f"  [{len(pages)}p w={ws[0]}-{ws[-1]}] {key[:170]}  e.g. {sorted(pages)[0]}")
print('\nJS errors:',errs.most_common(8))
