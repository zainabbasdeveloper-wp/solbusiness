/**
 * Meeting points, 1 Dec 2026 (v2.27.0).
 * - "Australian" is removed from the copy. It stays only where it is part of a legal or official name
 *   (PROTECTED). inc/wording.php applies the same rule to text typed in WordPress (Yoast, post titles).
 * - Phone 0414 395 319 (contact page, footer, forms); support 0460 003 494 (header top bar).
 *   Numbers are shown from 0; tel: links and WhatsApp keep +61, which dials from anywhere.
 * - Home banner tagline: the first line of the hero text.
 */
const PHONE = '0414 395 319';
const SUPPORT = '0460 003 494';
const TAGLINE = 'You bring the vision. We build the backbone.';

const PROTECTED = 'Consumer Law|Privacy|privacy|Human Rights|Information Commissioner|Eastern|Business Number|Dollar|dollars|law\\b|tax requirement|e-commerce requirements';

/** Reworded by hand, because just dropping the word would read badly. Whole strings or parts of them. */
const PARTS = [
  ['Australian-owned', 'Locally owned'],
  ['ABN-registered Australian business', 'ABN-registered business'],
  ['Australian business support', 'Independent business support'],
  ['Australian contact', 'Local contact'],
  ['Australian service providers', 'Service providers'],
  ['delivered by one Australian team', 'delivered by one team'],
  ['Built for Australian NDIS Providers and Growing Businesses', 'Built for NDIS Providers and Growing Businesses'],
  ['Specialists in Australian NDIS providers', 'Specialists in NDIS providers'],
  ['stored on Australian-based servers', 'stored on servers based in Australia'],
  ['Australian-Hosted Data', 'Data Hosted in Australia'],
  ['The Australian Laws We Follow', 'The Laws We Follow'],
  ['how Australians search', 'how your customers search'],
  ['Australian audiences', 'the right audience'],
  ['for [Australian Businesses]', 'for [Growing Businesses]'],
  ['Digital Marketing That Grows [Australian Businesses]', 'Digital Marketing That Grows [Your Business]'],
  ['Australian businesses choose SOL', 'Businesses choose SOL'],
  ['for Australian Businesses', 'for Small Businesses'],
];

export function plainWording(t) {
  for (const [a, b] of PARTS) t = t.split(a).join(b);
  t = t.replace(new RegExp(`\\b([Aa])n Australian (?!${PROTECTED})(?=[^aeiouAEIOUN])`, 'g'), '$1 ');
  t = t.replace(new RegExp(`(^|[.!?]\\s+)Australian (?!${PROTECTED})([a-z])`, 'g'), (m, p, c) => p + c.toUpperCase());
  return t.replace(new RegExp(`Australian (?!${PROTECTED})`, 'g'), '');
}

const numbers = (t, n) => t
  .replace(/\+61 ?460 ?003 ?494/g, (m) => (m.includes(' ') ? n : m))
  .replace(/tel:\+61460003494/g, 'tel:+61' + n.replace(/ /g, '').slice(1));

const deep = (v, fn) => {
  if (typeof v === 'string') return fn(v);
  if (Array.isArray(v)) return v.map((x) => deep(x, fn));
  if (v && typeof v === 'object') return Object.fromEntries(Object.entries(v).map(([k, x]) => [k, deep(x, fn)]));
  return v;
};

export function applyMeeting(seed) {
  let n = 0;
  const run = (item, number) => deep(item, (t) => {
    const x = numbers(plainWording(t), number);
    if (x !== t) n++;
    return x;
  });
  for (const g of ['pages', 'services', 'blocks', 'posts', 'products', 'courses']) {
    seed[g] = seed[g].map((it) => run(it, it.path === 'support-and-availability' ? SUPPORT : PHONE));
  }
  seed.options = run(seed.options, PHONE);
  seed.options.phone = PHONE;
  seed.options.phone_link = '+61414395319';

  const contact = seed.pages.find((p) => p.path === 'contact').fields.page_sections[0];
  contact.info_cards.splice(1, 0, { icon: 'headset', label: 'Support', value: SUPPORT, url: 'tel:+61460003494' });
  for (const path of ['home', 'home-new']) {
    const hero = seed.pages.find((p) => p.path === path).fields.page_sections[0];
    if (hero.style === 'showcase') hero.text = `${TAGLINE}\n${hero.text}`;
  }
  return n;
}

export function meetingProblems(seed) {
  const out = [];
  const scan = (v, where) => {
    if (typeof v === 'string') {
      const bad = v.match(new RegExp(`.{0,20}Australian(?! (?:${PROTECTED})).{0,20}`));
      if (bad) out.push(`${where}: ${bad[0]}`);
      if (/\+61 \d/.test(v)) out.push(`${where}: +61 shown`);
    } else if (v && typeof v === 'object') for (const [k, x] of Object.entries(v)) scan(x, `${where}/${k}`);
  };
  for (const g of ['options', 'pages', 'services', 'blocks', 'posts', 'products', 'courses']) scan(seed[g], g);
  return out;
}
