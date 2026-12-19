#!/usr/bin/env python3
"""
SOL site check: one run tests every page in the live sitemap for the problems that audits,
cold emails and Search Console have raised. Ends with a PASS/WARN/FAIL report.

    python -I _dev/qa/site_check.py                       # live site
    python -I _dev/qa/site_check.py --base https://staging.example --out report.md
    python -I _dev/qa/site_check.py --no-screens          # skip the headless Chrome banner check

Needs only Python 3.9+. The banner check also needs Google Chrome installed.
Run it before every push and after every git pull on the server.
"""
import argparse
import concurrent.futures as cf
import html as htmllib
import json
import os
import re
import shutil
import subprocess
import sys
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request
from collections import defaultdict

UA = 'SOL-site-check/1.0 (+quality check)'

# ---------------------------------------------------------------- facts that must match everywhere
FACTS = {
    'brand': 'SOL Business Consultant',
    'phones_allowed': {'0414 395 319', '0460 003 494'},
    'main_phone_schema': '+61460003494',            # matches Google Business Profile
    'hours_allowed': ['8:30 AM - 5:30 PM', '8:30 AM – 5:30 PM', '8:30am', '8:30 am', '5:30 PM', '5:30pm', '5:30 pm'],
    'abn': '20 662 022 522',
    'lang': 'en-AU',
    'gbp_url': 'https://maps.google.com/?cid=9872512046781652330',
    'same_as': ['facebook.com/profile.php?id=100088278522605', 'linkedin.com/company/sol-business-consultant'],
}

# Visible text that must never appear (phrase -> why).
BANNED = {
    'Sol Business Consultant': 'brand must be spelled SOL',
    '12 learning modules': 'the course has 25 modules',
    '12-module': 'the course has 25 modules',
    'prices incl. GST': 'packages are +GST; only courses are incl. GST',
    'Hello world': 'default WordPress post',
    'Lorem ipsum': 'placeholder text',
    '46.250.242.208': 'old server address',
    'Search Engine Optimization': 'use Australian spelling (Optimisation)',
    'Rank higher on Google': 'unsubstantiated claim',
    'guaranteed registration': 'outcomes cannot be guaranteed',
    'guarantee approval': 'outcomes cannot be guaranteed',
    'Mon–Fri 9:00 AM': 'business hours are 8:30 AM - 5:30 PM',
    'Monday-Friday 9 AM': 'business hours are 8:30 AM - 5:30 PM',
    '9 AM-5 PM': 'business hours are 8:30 AM - 5:30 PM',
    '9am-5pm': 'business hours are 8:30 AM - 5:30 PM',
}

# Matched with exact capitals (so "SOL Business Consultant" does not match "Sol Business Consultant").
CASE_SENSITIVE = {'Sol Business Consultant', 'Sol Services'}
BANNED['Sol Services'] = 'brand must be spelled SOL'
# Other organisations' hours we quote on purpose (e.g. the NDIS Commission's phone line).
HOURS_ALLOWED_CONTEXT = ('Commission', '1800 035 544')

# Pairs of statements that contradict each other if both appear anywhere on the site.
CONTRADICTIONS = [
    ('lifetime access', '6-month access', 'training access period: lifetime vs 6 months'),
    ('lifetime access', '6 months of access', 'training access period: lifetime vs 6 months'),
]

# Old addresses that must forward (301) somewhere that loads.
MUST_REDIRECT = [
    '/hello-world/', '/services/bookkeeping-bas-lodgement/', '/services/business-personal-loan-support/',
    '/courses/', '/courses/ndis-support-coordinator-training-level-1/', '/term_conditions/',
    '/enrolment-payment/', '/products/', '/resources/',
]
# Pages that must be noindex.
MUST_NOINDEX = ['/cart/', '/my-account/', '/category/uncategorized/', '/sol-service-payment-form/', '/after-payment/']
# Hosts that must 301 to the one canonical origin.
HOST_VARIANTS = ['http://solbusinessconsultant.com.au/', 'https://www.solbusinessconsultant.com.au/', 'http://www.solbusinessconsultant.com.au/']
# Files that must not be downloadable (developer data, version disclosure).
MUST_BLOCK = ['/wp-content/themes/Sol-BusinessConsultant/_dev/COPY-TODO.json',
              '/wp-content/themes/Sol-BusinessConsultant/_dev/build/source-data.json',
              '/wp-content/themes/Sol-BusinessConsultant/seed/site.json',
              '/readme.html', '/wp-config.php.bak', '/.env', '/.git/config']
SECURITY_HEADERS = ['x-content-type-options', 'referrer-policy', 'x-frame-options', 'strict-transport-security']

TITLE_MAX, DESC_MIN, DESC_MAX = 60, 70, 155


# ---------------------------------------------------------------- http
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k):
        return None


_opener_noredir = urllib.request.build_opener(NoRedirect)


def fetch(url, follow=True, timeout=40, method='GET'):
    """Returns (status, headers dict lower-case, body str, final_url). Never raises."""
    req = urllib.request.Request(url, headers={'User-Agent': UA, 'Accept': 'text/html,*/*'}, method=method)
    opener = urllib.request.build_opener() if follow else _opener_noredir
    for attempt in range(3):
        try:
            with opener.open(req, timeout=timeout) as r:
                body = r.read().decode('utf-8', 'replace') if method == 'GET' else ''
                return r.status, {k.lower(): v for k, v in r.headers.items()}, body, r.geturl()
        except urllib.error.HTTPError as e:
            body = ''
            try:
                body = e.read().decode('utf-8', 'replace')
            except Exception:
                pass
            return e.code, {k.lower(): v for k, v in (e.headers or {}).items()}, body, url
        except Exception as e:  # timeouts, resets
            if attempt == 2:
                return 0, {}, str(e), url
            time.sleep(2 * (attempt + 1))


def bust(url):
    return url + ('&' if '?' in url else '?') + 'qa=' + str(int(time.time()))


# ---------------------------------------------------------------- html helpers
def visible_text(h):
    h = re.sub(r'<(script|style|noscript|template|svg)\b.*?</\1>', ' ', h, flags=re.S | re.I)
    h = re.sub(r'<[^>]*\baria-hidden="true"[^>]*>.*?</[a-z0-9]+>', ' ', h, flags=re.S)
    t = re.sub(r'<[^>]+>', ' ', h)
    return re.sub(r'\s+', ' ', htmllib.unescape(t)).strip()


def meta(h, attr, name):
    m = re.search(r'<meta[^>]+%s=["\']%s["\'][^>]*>' % (attr, re.escape(name)), h, re.I)
    if not m:
        return None
    c = re.search(r'content=["\']([^"\']*)["\']', m.group(0), re.I)
    return htmllib.unescape(c.group(1)) if c else ''


def tag_text(s):
    return re.sub(r'\s+', ' ', htmllib.unescape(re.sub(r'<[^>]+>', ' ', s))).strip()


def jsonld_nodes(h):
    nodes, errors = [], []
    for b in re.findall(r'<script[^>]+application/ld\+json[^>]*>(.*?)</script>', h, re.S | re.I):
        try:
            d = json.loads(b)
        except Exception as e:
            errors.append(str(e)[:80])
            continue
        stack = [d]
        while stack:
            x = stack.pop()
            if isinstance(x, list):
                stack.extend(x)
            elif isinstance(x, dict):
                nodes.append(x)
                stack.extend(v for v in x.values() if isinstance(v, (list, dict)))
    return nodes, errors


# ---------------------------------------------------------------- report
class Report:
    def __init__(self):
        self.items = []  # (level, area, url, message)

    def add(self, level, area, url, msg):
        self.items.append((level, area, url, msg))

    def count(self, level):
        return sum(1 for i in self.items if i[0] == level)

    def markdown(self, base, pages, started):
        out = ['# SOL site check', '',
               f'- Site: {base}', f'- Pages checked: {pages}',
               f'- Run: {time.strftime("%Y-%m-%d %H:%M")} ({int(time.time() - started)}s)',
               f'- Result: **{self.count("FAIL")} fail, {self.count("WARN")} warn, {self.count("PASS")} pass**', '']
        for level in ('FAIL', 'WARN', 'PASS'):
            rows = [i for i in self.items if i[0] == level]
            if not rows:
                continue
            out += [f'## {level} ({len(rows)})', '', '| Area | Page | Detail |', '|---|---|---|']
            for _, area, url, msg in sorted(rows, key=lambda r: (r[1], r[2])):
                out.append(f'| {area} | {url.replace(base, "") or "/"} | {msg.replace("|", "/")} |')
            out.append('')
        return '\n'.join(out)


# ---------------------------------------------------------------- checks
def sitemap_urls(base, rep):
    st, _, body, _ = fetch(bust(base + '/sitemap_index.xml'))
    if st != 200 or '<sitemapindex' not in body:
        rep.add('FAIL', 'Sitemap', base + '/sitemap_index.xml', f'sitemap index not loading (HTTP {st})')
        return []
    urls = []
    for sm in re.findall(r'<loc>([^<]+)</loc>', body):
        s2, _, b2, _ = fetch(bust(sm.strip()))
        if s2 != 200:
            rep.add('FAIL', 'Sitemap', sm, f'child sitemap HTTP {s2}')
            continue
        urls += [u.strip() for u in re.findall(r'<loc>([^<]+)</loc>', b2) if not re.search(r'\.(jpe?g|png|webp|gif|svg)$', u)]
    rep.add('PASS', 'Sitemap', base + '/sitemap_index.xml', f'{len(urls)} URLs in sitemap')
    return sorted(set(urls))


def check_robots(base, rep):
    st, _, body, _ = fetch(base + '/robots.txt')
    if st != 200:
        rep.add('FAIL', 'Robots', base + '/robots.txt', f'HTTP {st}')
        return
    if 'sitemap_index.xml' not in body:
        rep.add('FAIL', 'Robots', base + '/robots.txt', 'sitemap_index.xml not listed')
    if re.search(r'^Disallow:\s*/\s*$', body, re.M):
        rep.add('FAIL', 'Robots', base + '/robots.txt', 'Disallow: / blocks the whole site')
    if 'add-to-cart' not in body:
        rep.add('WARN', 'Robots', base + '/robots.txt', 'add-to-cart URLs not blocked')
    rep.add('PASS', 'Robots', base + '/robots.txt', 'robots.txt loads and lists the sitemap')


def check_hosts_and_headers(base, rep):
    for v in HOST_VARIANTS:
        st, hd, _, _ = fetch(v, follow=False)
        loc = hd.get('location', '')
        if st not in (301, 308) or not loc.startswith(('https://solbusinessconsultant.com.au', 'https://www.solbusinessconsultant.com.au')):
            rep.add('FAIL', 'HTTPS', v, f'should 301 to the https site, got {st} {loc}')
    for p in MUST_BLOCK:
        st, _, body, _ = fetch(base + p, follow=False)
        rep.add('FAIL' if st == 200 and body.strip() else 'PASS', 'Exposed files', base + p,
                'publicly downloadable: block it in nginx' if st == 200 and body.strip() else f'not public ({st})')
    st, hd, _, _ = fetch(bust(base + '/'))
    missing = [h for h in SECURITY_HEADERS if h not in hd]
    rep.add('FAIL' if missing else 'PASS', 'Security', base + '/', ('missing headers: ' + ', '.join(missing)) if missing else 'security headers present')


def check_redirects(base, rep):
    for p in MUST_REDIRECT:
        st, hd, _, _ = fetch(base + p, follow=False)
        if st not in (301, 308):
            rep.add('FAIL', 'Redirects', base + p, f'old address should 301, got {st}')
            continue
        st2, _, _, final = fetch(urllib.parse.urljoin(base + p, hd.get('location', '')))
        rep.add('PASS' if st2 == 200 else 'FAIL', 'Redirects', base + p, f'301 -> {final.replace(base, "")} ({st2})')
    for p in MUST_NOINDEX:
        st, hd, body, _ = fetch(bust(base + p))
        robots = (meta(body, 'name', 'robots') or '') + ' ' + hd.get('x-robots-tag', '')
        if st == 200 and 'noindex' not in robots:
            rep.add('FAIL', 'Indexing', base + p, 'should be noindex')
        else:
            rep.add('PASS', 'Indexing', base + p, f'noindex or not served ({st})')


def check_page(url, base):
    """Returns (findings list, page data dict)."""
    f = []
    st, hd, h, final = fetch(bust(url))
    data = {'url': url, 'status': st}
    if st != 200:
        f.append(('FAIL', 'Status', f'HTTP {st}'))
        return f, data
    if final.split('?')[0].rstrip('/') != url.rstrip('/'):
        f.append(('FAIL', 'Status', f'sitemap URL redirects to {final}'))

    title_m = re.search(r'<title[^>]*>(.*?)</title>', h, re.S | re.I)
    title = tag_text(title_m.group(1)) if title_m else ''
    desc = meta(h, 'name', 'description') or ''
    data.update(title=title, desc=desc)
    if not title:
        f.append(('FAIL', 'Title', 'missing'))
    elif len(title) > TITLE_MAX:
        f.append(('FAIL', 'Title', f'{len(title)} chars (max {TITLE_MAX}): {title}'))
    if not desc:
        f.append(('FAIL', 'Description', 'missing'))
    elif len(desc) > DESC_MAX:
        f.append(('FAIL', 'Description', f'{len(desc)} chars (max {DESC_MAX})'))
    elif len(desc) < DESC_MIN:
        f.append(('WARN', 'Description', f'only {len(desc)} chars: {desc}'))

    h1s = [tag_text(x) for x in re.findall(r'<h1\b[^>]*>(.*?)</h1>', h, re.S | re.I)]
    if len(h1s) != 1:
        f.append(('FAIL', 'H1', f'{len(h1s)} H1 tags: {h1s[:3]}'))
    elif len(h1s[0]) < 8:
        f.append(('WARN', 'H1', f'very short H1: {h1s[0]}'))

    canon = re.search(r'<link[^>]+rel=["\']canonical["\'][^>]*href=["\']([^"\']+)', h, re.I)
    if not canon:
        f.append(('FAIL', 'Canonical', 'missing'))
    elif canon.group(1).rstrip('/') != url.rstrip('/'):
        f.append(('WARN', 'Canonical', f'points elsewhere: {canon.group(1)}'))

    robots = meta(h, 'name', 'robots') or ''
    if 'noindex' in robots:
        f.append(('FAIL', 'Indexing', 'page is in the sitemap but noindex'))

    lang = re.search(r'<html[^>]*\blang=["\']([^"\']+)', h, re.I)
    if not lang or lang.group(1) != FACTS['lang']:
        f.append(('FAIL', 'Language', f'html lang is {lang.group(1) if lang else "missing"}, should be {FACTS["lang"]}'))

    if re.search(r'<meta[^>]+name=["\']generator["\']', h, re.I):
        f.append(('FAIL', 'Security', 'generator meta tag shows software versions'))
    if not re.search(r'<meta[^>]+name=["\']viewport["\']', h, re.I):
        f.append(('FAIL', 'Mobile', 'no viewport meta tag'))

    for prop in ('og:title', 'og:description', 'og:image', 'og:url'):
        if not meta(h, 'property', prop):
            f.append(('FAIL', 'Social', f'{prop} missing'))
    ogt = meta(h, 'property', 'og:type') or ''
    is_post = '/product/' not in url and bool(re.search(r'"@type":"Article"|"@type":"BlogPosting"', h))
    if ogt == 'article' and not is_post:
        f.append(('WARN', 'Social', 'og:type article on a page that is not a blog post'))
    tw = meta(h, 'name', 'twitter:description')
    if tw is not None and len(tw) < 50:
        f.append(('WARN', 'Social', f'short X/Twitter description: {tw}'))

    # images
    imgs = re.findall(r'<img\b[^>]*>', h, re.I)
    no_alt = [i for i in imgs if not re.search(r'\balt=', i, re.I)]
    if no_alt:
        f.append(('WARN', 'Images', f'{len(no_alt)} image(s) without alt attribute'))
    http_src = re.findall(r'\b(?:src|href)=["\']http://[^"\']+', h)
    if http_src:
        f.append(('FAIL', 'HTTPS', f'insecure http:// links/resources: {http_src[:2]}'))

    # JSON-LD
    nodes, errors = jsonld_nodes(h)
    for e in errors:
        f.append(('FAIL', 'Schema', f'invalid JSON-LD: {e}'))
    data['schema_types'] = sorted({str(n.get('@type')) for n in nodes if n.get('@type')})

    # visible text checks
    text = visible_text(h)
    data['text'] = text
    for phrase, why in BANNED.items():
        # Phrases with capitals (brand spelling) are matched exactly; others ignore case.
        hit = phrase in text if phrase in CASE_SENSITIVE else phrase.lower() in text.lower()
        if hit:
            f.append(('FAIL', 'Wording', f'"{phrase}" ({why})'))
    phones = set(re.findall(r'\b0[45]\d{2} ?\d{3} ?\d{3}\b', text))
    phones = {re.sub(r'(\d{4}) ?(\d{3}) ?(\d{3})', r'\1 \2 \3', p) for p in phones}
    bad = phones - FACTS['phones_allowed']
    if bad:
        f.append(('FAIL', 'NAP', f'unknown phone number(s): {sorted(bad)}'))
    hours = set()
    for m in re.finditer(r'\b\d{1,2}(?::\d\d)?\s?[AaPp]\.?[Mm]\.?\s?[-–]\s?\d{1,2}(?::\d\d)?\s?[AaPp]\.?[Mm]\.?', text):
        if not any(c in text[max(0, m.start() - 160):m.start()] for c in HOURS_ALLOWED_CONTEXT):
            hours.add(m.group(0))
    odd = [x for x in hours if not x.replace('–', '-').replace(' ', '').lower().startswith('8:30am-5:30pm')]
    odd = [x for x in odd if not re.match(r'(8:30|12|3)', x)]  # booking time slots
    if odd:
        f.append(('WARN', 'NAP', f'other opening hours on page: {sorted(odd)[:3]}'))
    if 'Optimization' in text and '/search-engine-optimization/' not in text:
        f.append(('WARN', 'Spelling', 'US spelling "Optimization" in visible text'))

    # links (collected for a site-wide broken link pass)
    data['links'] = set()
    for href in re.findall(r'<a\b[^>]*\bhref=["\']([^"\'#]+)', h, re.I):
        href = htmllib.unescape(href)
        u = urllib.parse.urljoin(url, href)
        if u.startswith(base) and not re.search(r'add-to-cart|/wp-admin|/wp-login|\?|/feed/|mailto:|tel:', u):
            data['links'].add(u.split('#')[0])
    return f, data


def check_site_facts(pages, rep, base):
    home = next((p for p in pages if p['url'].rstrip('/') == base), None)
    # duplicates
    for key in ('title', 'desc'):
        seen = defaultdict(list)
        for p in pages:
            if p.get(key):
                seen[p[key]].append(p['url'])
        for val, urls in seen.items():
            if len(urls) > 1:
                rep.add('FAIL' if key == 'title' else 'WARN', 'Duplicate', urls[0], f'same {key} on {len(urls)} pages: {", ".join(u.replace(base, "") for u in urls[:4])}')
    # contradictions across the whole site
    alltext = ' '.join(p.get('text', '') for p in pages).lower()
    for a, b, why in CONTRADICTIONS:
        if a in alltext and b in alltext:
            wa = [p['url'] for p in pages if a in p.get('text', '').lower()][:3]
            wb = [p['url'] for p in pages if b in p.get('text', '').lower()][:3]
            rep.add('FAIL', 'Contradiction', wb[0] if wb else base, f'{why}. "{a}": {[u.replace(base, "") for u in wa]}; "{b}": {[u.replace(base, "") for u in wb]}')
    # business schema on home
    if home:
        st, _, h, _ = fetch(bust(base + '/'))
        nodes, _ = jsonld_nodes(h)
        biz = [n for n in nodes if any(t in str(n.get('@type')) for t in ('ProfessionalService', 'LocalBusiness'))]
        if not biz:
            rep.add('FAIL', 'Schema', base + '/', 'no ProfessionalService/LocalBusiness schema')
        else:
            b = biz[0]
            same = ' '.join(b.get('sameAs') or [])
            problems = []
            if b.get('telephone') != FACTS['main_phone_schema']:
                problems.append(f'telephone {b.get("telephone")} (should be {FACTS["main_phone_schema"]})')
            if FACTS['gbp_url'] not in same:
                problems.append('Google Business Profile missing from sameAs')
            for s in FACTS['same_as']:
                if s not in same:
                    problems.append(f'{s} missing from sameAs')
            if FACTS['abn'] not in json.dumps(b):
                problems.append('ABN missing')
            rep.add('FAIL' if problems else 'PASS', 'Schema', base + '/', '; '.join(problems) or 'business schema matches Google profile (phone, ABN, sameAs)')
        web = [n for n in nodes if n.get('@type') == 'WebSite']
        if web and web[0].get('name') != FACTS['brand']:
            rep.add('FAIL', 'Schema', base + '/', f'WebSite name is {web[0].get("name")}')
        h1 = re.search(r'<h1\b[^>]*>(.*?)</h1>', h, re.S)
        if h1 and not re.search(r'NDIS|consult', tag_text(h1.group(1)), re.I):
            rep.add('FAIL', 'H1', base + '/', f'home H1 has no search term: {tag_text(h1.group(1))}')


def check_links(pages, base, rep, workers):
    targets = set()
    for p in pages:
        targets |= p.get('links', set())
    known = {p['url'].rstrip('/') for p in pages}
    todo = sorted(u for u in targets if u.rstrip('/') not in known)
    bad = []

    def one(u):
        st, hd, _, _ = fetch(u, follow=False, method='GET')
        if st in (301, 302, 307, 308):
            st2, _, _, fin = fetch(urllib.parse.urljoin(u, hd.get('location', '')))
            return u, st, st2, fin
        return u, st, st, u

    with cf.ThreadPoolExecutor(workers) as ex:
        for u, st, st2, fin in ex.map(one, todo):
            if st2 >= 400 or st2 == 0:
                bad.append(u)
                src = next((p['url'] for p in pages if u in p.get('links', set())), base)
                rep.add('FAIL', 'Broken link', src, f'{u.replace(base, "")} -> {st2}')
            elif st in (301, 302, 307, 308):
                src = next((p['url'] for p in pages if u in p.get('links', set())), base)
                rep.add('WARN', 'Link redirect', src, f'internal link {u.replace(base, "")} redirects ({st}) to {fin.replace(base, "")}')
    rep.add('PASS', 'Links', base, f'{len(targets)} internal links checked, {len(bad)} broken')


def check_screens(base, rep):
    chrome = None
    for c in [os.environ.get('CHROME', ''), r'C:\Program Files\Google\Chrome\Application\chrome.exe',
              r'C:\Program Files (x86)\Google\Chrome\Application\chrome.exe', shutil.which('google-chrome') or '',
              shutil.which('chromium') or '', '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome']:
        if c and os.path.exists(c):
            chrome = c
            break
    if not chrome:
        rep.add('WARN', 'Screens', base + '/', 'Chrome not found: banner check skipped')
        return
    st, _, h, _ = fetch(bust(base + '/'))
    if st != 200:
        return
    probe = ("<script>addEventListener('load',()=>setTimeout(()=>{var c=document.querySelector('.sol-cookie');if(c)c.remove();"
             "var h=document.querySelector('.sol-sh');if(!h){parent.document.body.setAttribute('data-'+innerWidth+'x'+innerHeight,'{}');return}"
             "var q=s=>{var e=h.querySelector(s);return e?Math.round(e.getBoundingClientRect().bottom):-1};"
             "var o={vw:innerWidth,vh:innerHeight,btns:q('.sol-sh__btns'),ticks:q('.sol-sh__ticks'),ox:document.documentElement.scrollWidth>innerWidth+1};"
             "try{parent.document.body.setAttribute('data-'+innerWidth+'x'+innerHeight,JSON.stringify(o))}catch(e){}},2500));</script>")
    h = h.replace('<head>', '<head><base href="%s/">' % base, 1).replace('</body>', probe + '</body>')
    sizes = [(360, 640), (390, 664), (412, 780), (768, 950), (1024, 680), (1366, 657), (1440, 760), (1920, 960)]
    tmp = tempfile.mkdtemp()
    open(os.path.join(tmp, 'home.html'), 'w', encoding='utf-8').write(h)
    frames = ''.join(f'<iframe src="home.html" width="{w}" height="{hh}" style="border:0"></iframe>' for w, hh in sizes)
    open(os.path.join(tmp, 'grid.html'), 'w', encoding='utf-8').write(f'<html><body>{frames}</body></html>')
    try:
        out = subprocess.run([chrome, '--headless=new', '--disable-gpu', '--hide-scrollbars', '--allow-file-access-from-files',
                              '--virtual-time-budget=12000', '--window-size=2600,1200', '--dump-dom',
                              'file:///' + os.path.join(tmp, 'grid.html').replace('\\', '/')],
                             capture_output=True, text=True, timeout=120).stdout
    except Exception as e:
        rep.add('WARN', 'Screens', base + '/', f'Chrome run failed: {e}')
        return
    body = re.search(r'<body([^>]*)>', out)
    got = dict(re.findall(r'data-(\d+x\d+)="([^"]*)"', body.group(1) if body else ''))
    for w, hh in sizes:
        raw = got.get(f'{w}x{hh}')
        if not raw:
            rep.add('WARN', 'Screens', base + '/', f'{w}x{hh}: no measurement')
            continue
        try:
            o = json.loads(htmllib.unescape(raw))
        except ValueError:
            rep.add('WARN', 'Screens', base + '/', f'{w}x{hh}: unreadable measurement')
            continue
        if not o:
            rep.add('FAIL', 'Screens', base + '/', f'{w}x{hh}: banner not found')
            continue
        msgs, level = [], 'PASS'
        if o['btns'] > hh:
            level = 'FAIL'
            msgs.append(f'buttons below the first screen ({o["btns"]}px > {hh}px)')
        elif o['ticks'] > hh and w >= 360:
            level = 'WARN'
            msgs.append(f'ticks just below the first screen ({o["ticks"]}px)')
        if o['ox']:
            level = 'FAIL'
            msgs.append('page scrolls sideways')
        rep.add(level, 'Screens', base + '/', f'{w}x{hh}: ' + ('; '.join(msgs) or f'buttons at {o["btns"]}px, ticks at {o["ticks"]}px, no sideways scroll'))


# ---------------------------------------------------------------- main
def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--base', default='https://solbusinessconsultant.com.au')
    ap.add_argument('--out', default='site-check-report.md')
    ap.add_argument('--workers', type=int, default=6)
    ap.add_argument('--no-screens', action='store_true')
    ap.add_argument('--no-links', action='store_true')
    a = ap.parse_args()
    base = a.base.rstrip('/')
    started = time.time()
    rep = Report()

    check_robots(base, rep)
    check_hosts_and_headers(base, rep)
    check_redirects(base, rep)
    urls = sitemap_urls(base, rep)

    pages = []
    with cf.ThreadPoolExecutor(a.workers) as ex:
        for url, (findings, data) in zip(urls, ex.map(lambda u: check_page(u, base), urls)):
            pages.append(data)
            for level, area, msg in findings:
                rep.add(level, area, url, msg)
            if not findings:
                rep.add('PASS', 'Page', url, 'all page checks passed')
            print(f'  {len(pages):3}/{len(urls)} {url.replace(base, "") or "/"} {"OK" if not findings else str(len(findings)) + " issue(s)"}', flush=True)

    check_site_facts(pages, rep, base)
    if not a.no_links:
        check_links(pages, base, rep, a.workers)
    if not a.no_screens:
        try:
            check_screens(base, rep)
        except Exception as e:  # never lose the report because of the browser step
            rep.add('WARN', 'Screens', base + '/', f'banner check error: {e}')

    md = rep.markdown(base, len(pages), started)
    open(a.out, 'w', encoding='utf-8').write(md)
    print(f'\n{rep.count("FAIL")} FAIL, {rep.count("WARN")} WARN, {rep.count("PASS")} PASS  ->  {a.out}')
    sys.exit(1 if rep.count('FAIL') else 0)


if __name__ == '__main__':
    main()
