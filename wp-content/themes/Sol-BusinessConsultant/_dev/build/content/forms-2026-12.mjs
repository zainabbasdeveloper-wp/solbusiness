/**
 * Every service page has an enquiry form (v2.30.0).
 * - Easy Compliance, NDIS Packages, Marketing Packages, Pricing and the Training Academy had none: each gets the
 *   service enquiry form, with its own heading. The page name is recorded with each enquiry.
 * - Social Media Marketing used the general contact form, so its enquiries arrived without a service: it now uses
 *   the service enquiry form like the other service pages.
 */
const FORMS = {
  'easy-compliance': {
    heading: 'See Easy Compliance With Your Own Documents',
    text: 'Tell us how you manage policies, registers and audits today. We will show you how Easy Compliance fits and what setup looks like for your organisation.',
  },
  'ndis-packages': {
    heading: 'Not Sure Which NDIS Package Fits?',
    text: 'Share your registration groups and where you are up to. We will recommend a package and confirm what is included before any paid work starts.',
  },
  'marketing-packages': {
    heading: 'Ask About a Marketing Package',
    text: 'Tell us about your business and goals. We will recommend a package, or a custom mix of website, SEO, Google Ads and social media.',
  },
  pricing: {
    heading: 'Ask About Pricing or a Custom Quote',
    text: 'Need a package adjusted, several services together, or a payment plan? Send us the details and we will reply within one business day.',
  },
  'training-2': {
    variant: 'training',
    heading: 'Questions About the Training?',
    text: 'Enrolling a team, choosing a level, or need an invoice for your organisation? Send us a message and the training team will reply.',
  },
};

const form = (f) => ({
  acf_fc_layout: 'service_enquiry',
  section_id: 'intake-form',
  form_variant: f.variant || 'contact',
  heading: f.heading,
  text: f.text,
});

export function applyServiceForms(seed) {
  let n = 0;
  for (const [path, f] of Object.entries(FORMS)) {
    const page = seed.pages.find((p) => p.path === path);
    if (!page) throw new Error(`Service forms: page ${path} not found`);
    const rows = page.fields.page_sections;
    if (rows.some((r) => r.acf_fc_layout === 'service_enquiry')) continue;
    // Before the closing call to action when the page ends with one, otherwise at the end.
    const at = rows.length && rows[rows.length - 1].acf_fc_layout === 'cta_banner' ? rows.length - 1 : rows.length;
    rows.splice(at, 0, form(f));
    n++;
  }
  const social = seed.services.find((s) => s.path === 'services/social-media-marketing');
  const i = social.fields.page_sections.findIndex((r) => r.acf_fc_layout === 'contact');
  if (i >= 0) {
    social.fields.page_sections[i] = { acf_fc_layout: 'service_enquiry', section_id: 'intake-form', form_variant: 'contact' };
    n++;
  }
  // Online booking (v2.31.0): the Book a Consultation page now books a real time.
  const book = seed.pages.find((p) => p.path === 'book-consultation');
  for (const r of book.fields.page_sections) {
    if (r.acf_fc_layout === 'page_header' && !/confirmation email/.test(r.text)) {
      r.text = 'Pick a time that suits you and share a few details. You’ll get a confirmation email straight away, with a calendar invite.';
      n++;
    }
    if (r.acf_fc_layout === 'contact' && r.heading === 'Request a consultation') {
      r.heading = 'Book a consultation';
      r.intro = 'Choose a time below (Melbourne time). If none of them suit, tell us your preferred day and we’ll arrange one.';
      n++;
    }
  }
  // The only service page with its form switched off (the form hides itself without this).
  if (!social.fields.show_enquiry) {
    social.fields.show_enquiry = true;
    n++;
  }
  return n;
}

/** Service-type pages without an enquiry form fail the build. */
export function serviceFormProblems(seed) {
  const out = [];
  const has = (p) => p.fields.page_sections.some((r) => r.acf_fc_layout === 'service_enquiry');
  for (const s of seed.services) {
    if (!s.fields.show_enquiry) out.push(`${s.path} (form switched off)`);
    else if (!has(s) && s.path !== 'services/ndis-registration') out.push(s.path); // NDIS Registration: added by the template
  }
  for (const path of Object.keys(FORMS)) if (!has(seed.pages.find((p) => p.path === path))) out.push(path);
  return out;
}
