const puppeteer = require(process.env.PUPPET); const fs=require('fs');
const [,, outDir, ...specs] = process.argv; // spec: url|width|height|mobile|full
const INJECT = process.env.INJECT_CSS ? fs.readFileSync(process.env.INJECT_CSS,'utf8') : '';
const INJECT_JS = process.env.INJECT_JS ? fs.readFileSync(process.env.INJECT_JS,'utf8') : '';
(async()=>{ const b = await puppeteer.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:'new',args:['--hide-scrollbars']});
 const p = await b.newPage();
 for (const s of specs) { const [url,w,h,mob,full,name,js] = s.split('|');
  await p.setUserAgent(mob==='1'?'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36':'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36');
  await p.setViewport({width:+w,height:+h,isMobile:mob==='1',hasTouch:mob==='1',deviceScaleFactor:1});
  await p.goto(url+(url.includes('?')?'&':'?')+'qa='+Date.now(),{waitUntil:'networkidle2',timeout:60000});
  if (INJECT) await p.addStyleTag({content:INJECT});
  if (INJECT_JS) await p.evaluate(INJECT_JS);
  await p.evaluate(async()=>{const H=document.documentElement.scrollHeight;for(let y=0;y<H;y+=600){scrollTo(0,y);await new Promise(r=>setTimeout(r,50));}scrollTo(0,0);await new Promise(r=>setTimeout(r,400));});
  if (js) await p.evaluate(js);
  if (full!=='1') { await p.screenshot({path:`${outDir}/${name}.png`}); }
  else { const H = await p.evaluate(()=>document.documentElement.scrollHeight); let k=0;
    for (let y=0;y<H;y+=8000){ await p.screenshot({path:`${outDir}/${name}.part${k++}.png`, clip:{x:0,y,width:+w,height:Math.min(8000,H-y)}, captureBeyondViewport:true}); }
    console.log(name,'height',H,'parts',k); }
  console.log(name);
 } await b.close(); })();
