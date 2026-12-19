# Responsive check (v2.42.0)

Loads every page at 13 screen widths (320, 360, 375, 390, 414 as phones; 768, 820, 1024, 1280, 1366, 1440, 1920, 2560)
and reports: sideways scrolling, elements sticking out, text overflowing its box, text overlapping text, text under 12px
on phones, tap targets under 24px, stretched or broken images, very long lines on big screens, floating buttons that
cover page buttons (first screen and page end) or each other.

Needs Node, Google Chrome and `puppeteer-core` (`npm i puppeteer-core` in any folder; point PUPPET at it).

    PUPPET=/path/to/node_modules/puppeteer-core WORKERS=2 node scan.js urls.txt result.json
    python agg.py result.json

`urls.txt`: one URL per line (the sitemap URLs plus /cart/, /checkout/, /my-account/, a 404 and a search).
Keep WORKERS at 2: more parallel tabs make the live server slow down and pages time out.

Known false alarms: "image blurry" for srcset images (naturalWidth is density-corrected), "text overlaps text" for a
link that wraps onto two lines, the home hero's tightly set display lines, and the radio inside a clickable resource card.

Screenshots: `node shots.js outdir "URL|width|height|mobile(1/0)|fullpage(1/0)|name"`, then `python sheet.py`
to lay a long page out as side-by-side strips. Set INJECT_CSS / INJECT_JS to try a fix on the live page first.
