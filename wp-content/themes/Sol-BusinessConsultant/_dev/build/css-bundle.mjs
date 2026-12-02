/**
 * One stylesheet instead of six (v2.29.0): assets/css/sol-core.min.css.
 * Run after changing any of the files below:  node _dev/build/css-bundle.mjs
 * The first line records a checksum of the source files. If a source file changes and this isn't re-run,
 * the theme notices the mismatch and loads the six separate files instead (inc/setup.php, sol_core_css()).
 */
import { readFileSync, writeFileSync } from 'node:fs';
import { createHash } from 'node:crypto';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

export const PARTS = ['sol.css', 'sol-hero.css', 'sol-nav.css', 'sol-sections.css', 'sol-sticky.css', 'sol-footer.css'];
const dir = join(dirname(fileURLToPath(import.meta.url)), '../../assets/css');

/** Comments out, whitespace shortened. Strings are left exactly as they are. */
function minify(css) {
  let out = '';
  for (let i = 0; i < css.length; i++) {
    const c = css[i];
    if (c === '"' || c === "'") {
      const j = css.indexOf(c, i + 1);
      out += css.slice(i, j + 1);
      i = j;
    } else if (c === '/' && css[i + 1] === '*') {
      i = css.indexOf('*/', i + 2) + 1;
    } else if (/\s/.test(c)) {
      while (/\s/.test(css[i + 1] || '')) i++;
      out += ' ';
    } else {
      out += c;
    }
  }
  return out.replace(/ ?([{};,>]) ?/g, '$1').replace(/;}/g, '}').trim();
}

const sources = PARTS.map((f) => readFileSync(join(dir, f), 'utf8').replace(/\r\n/g, '\n'));
const sum = createHash('md5').update(sources.join('\n')).digest('hex');
const body = sources.map((s, i) => `/* ${PARTS[i]} */\n${minify(s)}`).join('\n');
writeFileSync(join(dir, 'sol-core.min.css'), `/* sol-core ${sum} — built by _dev/build/css-bundle.mjs from ${PARTS.join(', ')} */\n${body}\n`);
const before = sources.reduce((n, s) => n + s.length, 0);
console.log(`sol-core.min.css: ${PARTS.length} files, ${before} → ${body.length} bytes, checksum ${sum}`);
