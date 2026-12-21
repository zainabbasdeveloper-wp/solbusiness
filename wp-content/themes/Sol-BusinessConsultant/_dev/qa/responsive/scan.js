// Responsive scanner: loads every URL at mobile + desktop widths and measures layout problems.
const NPX = process.env.PUPPET;
const puppeteer = require(NPX);
const fs = require('fs');
const [,, urlFile, outFile, onlyN] = process.argv;
let urls = fs.readFileSync(urlFile, 'utf8').split(/\r?\n/).filter(Boolean);
if (onlyN) urls = urls.slice(0, +onlyN);
const INJECT = process.env.INJECT_CSS ? fs.readFileSync(process.env.INJECT_CSS, 'utf8') : '';
const INJECT_JS = process.env.INJECT_JS ? fs.readFileSync(process.env.INJECT_JS, 'utf8') : '';
const GROUPS = [
  { mobile: true,  widths: [[320,568],[360,740],[375,667],[390,844],[414,896]] },
  { mobile: false, widths: [[768,1024],[820,1180],[1024,768],[1280,800],[1366,768],[1440,900],[1920,1080],[2560,1440]] },
];
const MOBILE_UA = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36';

async function measure() {
  const W = innerWidth, H = innerHeight, out = {w: W};
  const vis = el => { const cs = getComputedStyle(el); if (cs.display==='none'||cs.visibility==='hidden'||+cs.opacity===0) return false; const r = el.getBoundingClientRect(); return r.width>1 && r.height>1; };
  const path = el => { const p=[]; for (let e=el; e && e.nodeType===1 && p.length<4; e=e.parentElement){ let s=e.tagName.toLowerCase(); if(e.id) {s+='#'+e.id; p.unshift(s); break;} const c=[...e.classList].filter(x=>!/^(is-|has-|wp-|elementor-element-)/.test(x)).slice(0,2); if(c.length) s+='.'+c.join('.'); p.unshift(s);} return p.join(' > '); };
  const hiddenByAncestor = el => { for (let e=el; e; e=e.parentElement){ const cs=getComputedStyle(e); if (cs.display==='none'||cs.visibility==='hidden'||+cs.opacity===0) return true; const d=e.parentElement; if (d && d.tagName==='DETAILS' && !d.open && e.tagName!=='SUMMARY') return true; } return false; };
  const clipsX = el => { const ox = getComputedStyle(el).overflowX; return ox!=='visible'; };
  const isFixed = el => { for (let e=el; e && e!==document.body; e=e.parentElement){ const p=getComputedStyle(e).position; if (p==='fixed'||p==='sticky') return true; } return false; };
  const sx = scrollX, sy = scrollY;
  out.docW = document.documentElement.scrollWidth; out.bodyW = document.body.scrollWidth;
  out.viewportMeta = !!document.querySelector('meta[name=viewport]');
  // 1. elements sticking out horizontally (not clipped by a non-root ancestor)
  const all = [...document.body.querySelectorAll('*')];
  const off = [];
  for (const el of all) {
    if (/^(SCRIPT|STYLE|NOSCRIPT|BR|svg|path)$/i.test(el.tagName)) continue;
    const r = el.getBoundingClientRect(); if (r.width<3||r.height<3) continue;
    if (r.right <= W+1 && r.left >= -1) continue;
    if (hiddenByAncestor(el)) continue;
    let clipped = false;
    for (let a=el.parentElement; a && a!==document.body && a!==document.documentElement; a=a.parentElement){ if (clipsX(a)) { const ar=a.getBoundingClientRect(); if (ar.right<=W+1 && ar.left>=-1) {clipped=true;break;} } }
    if (clipped) continue;
    const cs = getComputedStyle(el); if (cs.position==='fixed' && (r.left>=W || r.right<=0)) continue; // off-canvas drawers
    const tr = cs.transform; if (r.left >= W-1 || r.right <= 1) continue; // fully off-screen (drawers, sliders)
    off.push({el, sel: path(el), left: Math.round(r.left), right: Math.round(r.right)});
  }
  out.overflow = off.filter(o => !off.some(p => p.el!==o.el && p.el.contains(o.el))).slice(0,8).map(({sel,left,right})=>({sel,left,right}));
  // 2. text overflowing its own box
  const textOver = [];
  for (const el of all) {
    if (!el.childNodes.length || ![...el.childNodes].some(n=>n.nodeType===3&&n.textContent.trim().length>1)) continue;
    const cs = getComputedStyle(el); if (cs.display==='inline'||cs.display==='contents') continue;
    if (!vis(el) || hiddenByAncestor(el)) continue;
    if (el.scrollWidth > el.clientWidth + 2 && el.clientWidth>0 && !/^(PRE|CODE|TEXTAREA|SELECT|INPUT|TABLE)$/.test(el.tagName) && cs.overflowX!=='auto' && cs.overflowX!=='scroll') {
      textOver.push({sel: path(el), text: el.textContent.trim().slice(0,60), box: el.clientWidth, need: el.scrollWidth, clip: cs.overflowX!=='visible' || cs.textOverflow==='ellipsis'});
    }
  }
  out.textOverflow = textOver.slice(0,10);
  // 3. small text + 7. long lines
  let small = [], longest = {chars:0};
  const tw = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
  const textRects = [];
  let n;
  while ((n = tw.nextNode())) {
    const t = n.textContent.trim(); if (t.length < 2) continue;
    const el = n.parentElement; if (!el || /^(SCRIPT|STYLE|NOSCRIPT|OPTION|TEXTAREA)$/.test(el.tagName)) continue;
    const rg = document.createRange(); rg.selectNodeContents(n); const r = rg.getBoundingClientRect();
    if (r.width < 2 || r.height < 2) continue;
    if (hiddenByAncestor(el)) continue;
    const cs = getComputedStyle(el); const fs = parseFloat(cs.fontSize);
    // ignore screen-reader-only
    const er = el.getBoundingClientRect(); if (er.width<=2 && er.height<=2) continue;
    if (cs.clip && cs.clip!=='auto' && cs.position==='absolute') continue;
    if (fs < (W<768?12:11) && t.length>2) small.push({sel: path(el), fs, text: t.slice(0,40)});
    if (el.closest('p, li') && W>=1024) { const blk = el.closest('p, li'); const br = blk.getBoundingClientRect(); const chars = br.width / (fs*0.5); if (chars > longest.chars && t.length>80) longest = {chars: Math.round(chars), sel: path(blk), px: Math.round(br.width)}; }
    textRects.push({r: {l:r.left+sx, t:r.top+sy, rr:r.right+sx, b:r.bottom+sy}, el, fixed: isFixed(el), t: t.slice(0,40)});
  }
  out.smallText = {count: small.length, samples: small.slice(0,5)};
  out.longestLine = longest;
  // 5. text overlapping other text (non-fixed, different elements)
  const nf = textRects.filter(x=>!x.fixed).sort((a,b)=>a.r.t-b.r.t);
  const overlaps = [];
  for (let i=0;i<nf.length && overlaps.length<8;i++){
    const A = nf[i];
    for (let j=i+1;j<nf.length;j++){
      const Bx = nf[j]; if (Bx.r.t >= A.r.b) break;
      if (A.el===Bx.el || A.el.contains(Bx.el) || Bx.el.contains(A.el)) continue;
      const iw = Math.min(A.r.rr,Bx.r.rr)-Math.max(A.r.l,Bx.r.l), ih = Math.min(A.r.b,Bx.r.b)-Math.max(A.r.t,Bx.r.t);
      if (iw<=2||ih<=2) continue;
      const areaS = Math.min((A.r.rr-A.r.l)*(A.r.b-A.r.t),(Bx.r.rr-Bx.r.l)*(Bx.r.b-Bx.r.t));
      if (iw*ih > 0.25*areaS) overlaps.push({a: A.t, b: Bx.t, aSel: path(A.el), bSel: path(Bx.el), y: Math.round(A.r.t)});
    }
  }
  out.textOverlap = overlaps;
  // 4. tap targets (mobile)
  if (W < 768) {
    const tiny = [];
    for (const el of document.querySelectorAll('a[href], button, input:not([type=hidden]), select, textarea, [role=button], summary')) {
      if (!vis(el) || hiddenByAncestor(el)) continue;
      const cs = getComputedStyle(el); const r = el.getBoundingClientRect();
      if (cs.display==='inline' && el.closest('p, li, td, label, figcaption, small, span') && el.tagName==='A') continue; // inline text links exempt (WCAG 2.5.8)
      if (r.right < 0 || r.left > W) continue; // off-screen (honeypot fields)
      if (el.type==='checkbox'||el.type==='radio') { if (r.width<16) tiny.push({sel:path(el), w:Math.round(r.width), h:Math.round(r.height), text:(el.getAttribute('aria-label')||el.name||'').slice(0,30)}); continue; }
      if (r.width < 24 || r.height < 24) tiny.push({sel: path(el), w: Math.round(r.width), h: Math.round(r.height), text: (el.textContent.trim()||el.getAttribute('aria-label')||'').slice(0,30)});
    }
    out.tinyTargets = {count: tiny.length, samples: tiny.slice(0,6)};
  }
  // 6. images
  const imgs = [];
  for (const im of document.images) {
    if (!vis(im) || hiddenByAncestor(im)) continue;
    const r = im.getBoundingClientRect(); const cs = getComputedStyle(im);
    if (im.complete && im.naturalWidth===0 && im.currentSrc) { imgs.push({sel:path(im), issue:'broken', src: im.currentSrc.slice(-60)}); continue; }
    if (!im.naturalWidth) continue;
    const nat = im.naturalWidth/im.naturalHeight, ren = r.width/r.height;
    if (!/cover|contain|scale-down|none/.test(cs.objectFit) && Math.abs(nat-ren)/nat > 0.04) imgs.push({sel:path(im), issue:'stretched', nat: nat.toFixed(2), ren: ren.toFixed(2), src: im.currentSrc.slice(-50)});
    const need = r.width * Math.min(devicePixelRatio, 2);
    if (im.naturalWidth < need*0.75 && r.width > 120 && !/\.svg/i.test(im.currentSrc)) imgs.push({sel:path(im), issue:'blurry', natural: im.naturalWidth, shown: Math.round(r.width), dpr: devicePixelRatio, src: im.currentSrc.slice(-50)});
  }
  out.images = imgs.slice(0,8);
  // 8. h1 in first viewport
  window.scrollTo(0,0);
  const h1 = document.querySelector('h1'); if (h1) { const r = h1.getBoundingClientRect(); out.h1Top = Math.round(r.top + scrollY); out.h1Visible = (r.top + scrollY) < H*0.85; }
  // 9. fixed elements in first view
  const fixedEls = [];
  for (const el of all) { const cs = getComputedStyle(el); if (cs.position!=='fixed') continue; if (!vis(el) || hiddenByAncestor(el)) continue; const r = el.getBoundingClientRect(); if (r.right<=0||r.left>=W||r.bottom<=0||r.top>=H) continue; if (r.width*r.height < 200) continue; fixedEls.push({sel:path(el), x:Math.round(r.left), y:Math.round(r.top), w:Math.round(r.width), h:Math.round(r.height)}); }
  const topFixed = fixedEls.filter(f => !fixedEls.some(g => g!==f && g.x<=f.x && g.y<=f.y && g.x+g.w>=f.x+f.w && g.y+g.h>=f.y+f.h && (g.w*g.h>f.w*f.h)));
  out.fixed = topFixed;
  out.fixedCover = Math.round(100*topFixed.reduce((s,f)=>s+Math.max(0,Math.min(f.x+f.w,W)-Math.max(f.x,0))*Math.max(0,Math.min(f.y+f.h,H)-Math.max(f.y,0)),0)/(W*H));
  const fo = [];
  for (let i=0;i<topFixed.length;i++) for (let j=i+1;j<topFixed.length;j++){ const a=topFixed[i], b=topFixed[j]; const iw=Math.min(a.x+a.w,b.x+b.w)-Math.max(a.x,b.x), ih=Math.min(a.y+a.h,b.y+b.h)-Math.max(a.y,b.y); if (iw>4&&ih>4) fo.push([a.sel,b.sel]); }
  out.fixedOverlap = fo;
  // 10. floating (fixed) widgets covering real content, checked at 3 scroll positions
  const cover = [];
  const docH = document.documentElement.scrollHeight;
  for (const yy of [0, docH]) {
    window.scrollTo(0, yy); await new Promise(r=>setTimeout(r,250));
    const fx = [];
    for (const el of all) { const cs = getComputedStyle(el); if (cs.position!=='fixed') continue; if (!vis(el) || hiddenByAncestor(el)) continue; const r = el.getBoundingClientRect(); if (r.width*r.height > W*H*0.3 || r.width*r.height < 300) continue; if (r.top < 2 && r.width > W*0.9) continue; if (/cookie|consent|sol-cc/i.test(el.className+' '+el.id)) continue; if (cs.pointerEvents==='none') continue; fx.push({el, r}); }
    const outer = fx.filter(f => !fx.some(g => g!==f && g.el.contains(f.el)));
    for (const el of document.querySelectorAll('a[href], button, input:not([type=hidden]), select, textarea, h1, h2, h3, p, li')) {
      if (outer.some(f=>f.el.contains(el)) || isFixed(el) || !vis(el) || hiddenByAncestor(el)) continue;
      const r = el.getBoundingClientRect(); if (r.bottom<0||r.top>H) continue;
      for (const f of outer) { const iw=Math.min(r.right,f.r.right)-Math.max(r.left,f.r.left), ih=Math.min(r.bottom,f.r.bottom)-Math.max(r.top,f.r.top);
        if (iw>6 && ih>6) { cover.push({widget: path(f.el), covers: path(el), text: (el.textContent||'').trim().slice(0,40), scroll: yy}); break; } }
      if (cover.length>=6) break;
    }
  }
  window.scrollTo(0,0);
  out.widgetCover = cover;
  return out;
}

async function scrollThrough(page) {
  await page.evaluate(async () => { const H = document.documentElement.scrollHeight; for (let y=0; y<H; y+=innerHeight*0.8) { window.scrollTo(0,y); await new Promise(r=>setTimeout(r,60)); } window.scrollTo(0,0); await new Promise(r=>setTimeout(r,300)); });
}

(async () => {
  const browser = await puppeteer.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: 'new', protocolTimeout: 90000, args: ['--no-sandbox','--hide-scrollbars'] });
  const results = {};
  let idx = 0;
  async function worker() {
    while (idx < urls.length) {
      const url = urls[idx++]; results[url] = {errors: [], widths: []};
      const errs = results[url].errors;
      const onErr = e => errs.push(String(e.message||e).slice(0,160));
      for (const g of GROUPS) {
        const page = await browser.newPage();
        page.setDefaultNavigationTimeout(60000);
        page.on('pageerror', onErr);
        page.on('dialog', d => { errs.push('DIALOG: '+d.message().slice(0,120)); d.dismiss().catch(()=>{}); });
        try {
          const [w0,h0] = g.widths[0];
          await page.setUserAgent(g.mobile ? MOBILE_UA : 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36');
          await page.setViewport({width:w0, height:h0, isMobile:g.mobile, hasTouch:g.mobile, deviceScaleFactor: g.mobile?3:1});
          const u = url + (url.includes('?')?'&':'?') + 'qa_resp=' + Date.now();
          await page.goto(u, {waitUntil: 'networkidle2'});
          if (INJECT) await page.addStyleTag({content: INJECT});
          if (INJECT_JS) await page.evaluate(INJECT_JS);
          await scrollThrough(page);
          for (const [w,h] of g.widths) {
            await page.setViewport({width:w, height:h, isMobile:g.mobile, hasTouch:g.mobile, deviceScaleFactor: g.mobile?3:(w>=1920?1:1)});
            await new Promise(r=>setTimeout(r,450));
            const m = await page.evaluate(measure);
            m.h = h; results[url].widths.push(m);
          }
        } catch (e) { errs.push('SCAN: '+String(e.message).slice(0,160)); }
        await Promise.race([page.close().catch(()=>{}), new Promise(r=>setTimeout(r,5000))]);
      }
      process.stdout.write(`${idx}/${urls.length} ${url}\n`);
    }
  }
  await Promise.all(Array.from({length:+(process.env.WORKERS||3)},worker));
  await browser.close();
  fs.writeFileSync(outFile, JSON.stringify(results, null, 1));
})();
