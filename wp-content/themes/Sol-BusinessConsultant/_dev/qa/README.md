# SOL site check

One command tests every page in the live sitemap and writes a PASS / WARN / FAIL report.
Run it **before every push and after every `git pull` on the server**. A release is done only
when the report shows **0 FAIL**.

```
python -I _dev/qa/site_check.py --out site-check-report.md
```

Options: `--base <url>` (another copy of the site), `--no-screens` (skip the Chrome banner check),
`--no-links` (skip the broken-link pass). Exit code is 1 when anything fails.

## What it checks

| Area | Checks |
|---|---|
| Crawl | robots.txt lists the sitemap and blocks add-to-cart; every sitemap URL loads (200, no redirect, not noindex) |
| Hosts | http and www forward (301) to https://solbusinessconsultant.com.au |
| Security | nosniff, Referrer-Policy, X-Frame-Options, HSTS headers; no generator (version) tags; no http:// resources |
| Titles | present, max 60 characters, unique; brand spelled "SOL" |
| Descriptions | present, 70–155 characters, flagged when duplicated |
| Headings | exactly one H1 per page; home H1 contains a search term |
| Language | `<html lang="en-AU">`; Australian spelling |
| Social | og:title, og:description, og:image, og:url; og:type article only on posts; X description not a stub |
| Schema | JSON-LD parses; business schema has the support phone, ABN, Google Maps, Facebook and LinkedIn; WebSite name |
| Facts (NAP) | only the two real phone numbers; hours 8:30 AM - 5:30 PM; banned wording (wrong module count, "Sol", hello world, old server IP, guarantee claims, US spelling) |
| Contradictions | statements that can't both be true anywhere on the site (e.g. lifetime vs 6-month access) |
| Old addresses | retired URLs 301 to a page that loads; cart / account / uncategorized are noindex |
| Links | every internal link: broken (4xx/5xx) or redirecting |
| Screens | home banner on 8 screen sizes (phones to 1920): buttons above the fold, no sideways scroll |

## Keeping it current

When a fact changes (a phone number, hours, module count, a new old-address redirect), update
the `FACTS`, `BANNED`, `CONTRADICTIONS` or `MUST_REDIRECT` lists at the top of `site_check.py`
in the same commit.

## Structured data (`schema/validate.py`)

Checks the JSON-LD of every page against the schema.org vocabulary, Google's required fields and the page itself
(title, description, prices, FAQs and listed items must match what visitors see). Usage is at the top of the file.
