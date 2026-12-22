"""Check JSON-LD against the schema.org vocabulary, Google's required fields and the page itself.

  curl -o vocab.jsonld https://schema.org/version/latest/schemaorg-current-https.jsonld
  python validate.py vocab.jsonld live urls.txt      # fetch pages and check them
  python validate.py vocab.jsonld file new.json      # [{url, blocks:[...]}], no page comparison
"""
import collections, html, json, re, sys, urllib.request
from concurrent.futures import ThreadPoolExecutor
sys.stdout.reconfigure(encoding='utf8')
S = 'schema:'
G = {n['@id']: n for n in json.load(open(sys.argv[1], encoding='utf8'))['@graph']}
ids = lambda v: [x['@id'] for x in (v if isinstance(v, list) else [v] if v else [])]

def supers(t, seen=None):
    seen = set() if seen is None else seen
    if t not in seen:
        seen.add(t)
        for p in ids(G.get(t, {}).get('rdfs:subClassOf')):
            supers(p, seen)
    return seen

GOOGLE = {  # required by Google's docs (or by our own standard)
    'Product': ['name', 'image', 'offers', 'description', 'brand'], 'BreadcrumbList': ['itemListElement'], 'Course': ['name', 'description', 'provider'],
    'BlogPosting': ['headline', 'image', 'datePublished', 'dateModified', 'author', 'description'], 'FAQPage': ['mainEntity'], 'Service': ['name', 'description', 'provider'],
    'WebSite': ['name', 'url'], 'ProfessionalService': ['name', 'address', 'telephone', 'logo', 'url'], 'WebPage': ['name', 'url', 'inLanguage', 'description'],
    'CollectionPage': ['name', 'url', 'inLanguage', 'description'], 'Question': ['name', 'acceptedAnswer'], 'ListItem': ['position'],
}

def check(o, path, err, defs, refs):
    if isinstance(o, list):
        for i, x in enumerate(o): check(x, f'{path}[{i}]', err, defs, refs)
        return
    if not isinstance(o, dict): return
    if '@graph' in o:
        return check(o['@graph'], path + '@graph', err, defs, refs)
    if '@type' not in o:
        if '@id' in o: refs.add(o['@id'])
        else: err.append(f'{path}: object without @type')
        return
    ts = o['@type'] if isinstance(o['@type'], list) else [o['@type']]
    if '@id' in o: defs.add(o['@id'])
    sup = set()
    for t in ts:
        if S + t not in G: err.append(f'{path}: unknown type {t}')
        sup |= supers(S + t)
        for f in GOOGLE.get(t, []):
            if o.get(f) in (None, '', []) and not (f == 'description' and 'SearchResultsPage' in ts): err.append(f'{path}: {t} without {f}')
    for k, v in o.items():
        if k[0] == '@' or k == 'query-input': continue
        p = G.get(S + k)
        if not p: err.append(f'{path}: unknown property {k}'); continue
        if not set(ids(p.get('schema:domainIncludes'))) & sup: err.append(f'{path}: {k} is not a property of {ts}')
        if v in (None, '', []): err.append(f'{path}: {k} is empty')
        rng = set(ids(p.get('schema:rangeIncludes')))
        for x in (v if isinstance(v, list) else [v]):
            if isinstance(x, dict) and '@type' in x:
                xt = x['@type'] if isinstance(x['@type'], list) else [x['@type']]
                if not any(supers(S + t) & rng for t in xt): err.append(f'{path}: {k} does not accept {xt}')
            if isinstance(x, str) and re.search(r'&(amp|#\d+|quot|ndash);|<[a-z]+[ >]', x): err.append(f'{path}: {k} has HTML in it: {x[:60]}')
            if k in ('url', 'item', 'image', 'contentUrl') and isinstance(x, str) and not x.startswith('https://'): err.append(f'{path}: {k} not absolute https: {x}')
            if k == 'inLanguage' and x != 'en-AU': err.append(f'{path}: inLanguage {x}')
        check(v, f'{path}.{k}', err, defs, refs)
    if 'BreadcrumbList' in ts or 'ItemList' in ts:
        l = o.get('itemListElement', [])
        if 'BreadcrumbList' in ts and len(l) < 2: err.append(f'{path}: breadcrumb needs 2+ steps')
        if [x.get('position') for x in l] != list(range(1, len(l) + 1)): err.append(f'{path}: positions wrong')

text = lambda s: re.sub(r'\s+', ' ', html.unescape(re.sub(r'<[^>]+>', ' ', s))).strip()

def fetch(u):
    for _ in range(3):
        try:
            return urllib.request.urlopen(urllib.request.Request(u, headers={'User-Agent': 'Mozilla/5.0 schema-check'}), timeout=60).read().decode('utf8', 'replace')
        except urllib.error.HTTPError as e:
            return e.read().decode('utf8', 'replace')
        except Exception as e: last = e
    return f'ERR {last}'

def run(u, blocks, h=None):
    err, defs, refs, nodes = [], set(), set(), []
    for b in blocks:
        check(b, '', err, defs, refs); nodes += b.get('@graph', [b])
    ty = [t for n in nodes for t in (n['@type'] if isinstance(n['@type'], list) else [n['@type']])]
    for t in ('Organization', 'WebSite', 'Product', 'FAQPage', 'BreadcrumbList', 'Service', 'BlogPosting', 'Course'):
        if ty.count(t) > 1: err.append(f'{ty.count(t)}x {t}')
    for r in refs - defs:
        if r != u: err.append(f'broken @id link {r}')
    if h is not None:
        vis = text(re.sub(r'<(script|style|svg)\b.*?</\1>', ' ', h, flags=re.S)); squash = lambda s: re.sub(r'\W+', '', s)
        sv = squash(vis)
        page = next((n for n in nodes if any(t in ('WebPage', 'CollectionPage') for t in ([n['@type']] if isinstance(n['@type'], str) else n['@type']))), None)
        title = text(re.search(r'<title>(.*?)</title>', h, re.S)[1])
        m = re.search(r'<meta name="description" content="([^"]*)"', h); m = text(m[1]) if m else ''
        if page:
            if page['name'] != title: err.append(f'name {page["name"]!r} != title {title!r}')
            if page.get('description', '') != m: err.append(f'description differs: {page.get("description")!r} / {m!r}')
        for n in nodes:
            if n['@type'] == 'FAQPage':
                for q in n['mainEntity']:
                    if squash(q['name']) not in sv or squash(q['acceptedAnswer']['text']) not in sv: err.append(f'FAQ not on page: {q["name"]}')
            if n['@type'] in ('Product', 'Course', 'Service'):
                of = n.get('offers', []); of = of if isinstance(of, list) else [of]
                for o in of:
                    ps = o.get('priceSpecification'); p = o.get('price') or (ps[0] if isinstance(ps, list) else ps)['price']
                    f = float(p)
                    if not any(x in vis.replace('$ ', '$') for x in (f'${f:,.2f}', f'${f:,.0f}' if f == int(f) else '\0')): err.append(f'price {p} not on page ({o.get("name", n["name"])})')
            if n['@type'] == 'ItemList':
                for x in n['itemListElement']:
                    if x['url'] not in h: err.append(f'listed item not linked on page: {x["url"]}')
            for t in n.get('teaches', []):
                if squash(t) not in sv: err.append(f'outcome not on page: {t}')
        if 'sol_business_admin' in h: err.append('login name in page source')
    return u, ty, err

mode, src = sys.argv[2], sys.argv[3]
if mode == 'file':
    res = [run(p['url'], p['blocks']) for p in json.load(open(src, encoding='utf8'))]
else:
    def one(u):
        h = fetch(u); bl = []
        for b in re.findall(r'<script[^>]*application/ld\+json[^>]*>(.*?)</script>', h, re.S):
            try: bl.append(json.loads(b))
            except ValueError as e: return u, [], [f'INVALID JSON {e}']
        return run(u, bl, h) if bl else (u, [], ['NO JSON-LD ' + h[:60]])
    with ThreadPoolExecutor(5) as ex: res = list(ex.map(one, [l.strip() for l in open(src) if l.strip()]))
bad = 0
for u, ty, err in res:
    if err:
        bad += 1; print(u); [print('   -', e) for e in dict.fromkeys(err)]
print(f'\n{len(res)} pages, {len(res) - bad} clean, {bad} with findings')
print(dict(collections.Counter(t for r in res for t in set(r[1]))))
