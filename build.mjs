#!/usr/bin/env node
// Horse & Mind – tiny static site builder. No dependencies: `node build.mjs`.
//
// src/layout.html          shared page frame (header, footer)
// src/pages/**/index.html  one file per page; URL = folder path
// src/data/*.json          camp dates and site settings
// src/assets, src/static   copied as-is (static/ goes to the site root)
//
// Page files start with a meta comment:
//   <!--meta {"title": "...", "description": "...", "nav": "camps"} -->
// and may use these tokens:
//   {{camps:list:<camp-id>}}  upcoming dates of one camp as cards
//   {{camps:band}}            homepage teaser for the next camp
//   {{camps:options}}         <option>s for the booking form
//   {{ph:Label|class}}        image placeholder (swap for a real <img> later)
//   {{year}}

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { execFileSync } from 'node:child_process';

const root = path.dirname(fileURLToPath(import.meta.url));
const src = path.join(root, 'src');
const out = path.join(root, 'dist');

const site = JSON.parse(fs.readFileSync(path.join(src, 'data/site.json'), 'utf8'));
const { camps: realCamps } = JSON.parse(fs.readFileSync(path.join(src, 'data/camps.json'), 'utf8'));
const layouts = {
  site: fs.readFileSync(path.join(src, 'layout.html'), 'utf8'),
  admin: fs.readFileSync(path.join(src, 'layout-admin.html'), 'utf8')
};
const buildId = Date.now().toString(36);

// SITE_ENV=production → indexable. Anything else (staging, local) → noindex everywhere,
// robots.txt blocks all crawlers and Apache sends X-Robots-Tag, so test copies never land in Google.
const ENV = process.env.SITE_ENV || 'development';

// BASE_PATH (e.g. "/horseandmind") serves the site from a subfolder, as on GitHub Pages.
// Root links in HTML (href/src/action) and CSS url()s get the prefix; scripts read it from HM_CONFIG.base.
const BASE = (process.env.BASE_PATH || '').replace(/\/+$/, '');
const withBase = (text) => (BASE ? text.replace(/(\s(?:href|src|action)=")\/(?!\/)/g, `$1${BASE}/`) : text);
const PROD = ENV === 'production';

// apiBase "mock": demo backend in the browser (src/assets/js/mock-api.js) plus example camp dates.
// API_BASE overrides site.json (GitHub Pages sets API_BASE=mock so the preview keeps the demo).
if (process.env.API_BASE !== undefined) site.apiBase = process.env.API_BASE;
const MOCK = site.apiBase === 'mock';
// Line drawing from the logo (horse + profile), inlined in the header so it takes the text colour.
const LOGO_MARK = fs.readFileSync(path.join(src, 'assets/img/logo/horseandmind-mark.svg'), 'utf8').trim();
// Camp price from camps.json; while it is not confirmed (price null) a placeholder shows.
const campPrice = (c) => (c.price ? `CHF ${c.price}` : '[PREIS CAMP]');
if (MOCK && PROD) throw new Error('site.json apiBase is "mock" – the demo backend must not go live. Set a real apiBase (or "" for Zoho) first.');
const camps = MOCK
  ? realCamps.concat(JSON.parse(fs.readFileSync(path.join(src, 'data/camps.mock.json'), 'utf8')).camps)
  : realCamps;
const year = new Date().getFullYear();

// "Today" in Swiss time, as YYYY-MM-DD, so a camp disappears the day after it ends.
const today = new Intl.DateTimeFormat('en-CA', { timeZone: site.timezone }).format(new Date());

const MONTHS = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
const esc = (s) => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

function parts(iso) { const [y, m, d] = iso.split('-').map(Number); return { y, m, d }; }
export function formatRange(start, end) {
  const a = parts(start), b = parts(end);
  if (a.y === b.y && a.m === b.m) return `${a.d}.–${b.d}. ${MONTHS[b.m - 1]} ${b.y}`;
  if (a.y === b.y) return `${a.d}. ${MONTHS[a.m - 1]} – ${b.d}. ${MONTHS[b.m - 1]} ${b.y}`;
  return `${a.d}. ${MONTHS[a.m - 1]} ${a.y} – ${b.d}. ${MONTHS[b.m - 1]} ${b.y}`;
}
function shortRange(start, end) {
  const a = parts(start), b = parts(end);
  const p = (n) => String(n).padStart(2, '0');
  return `${p(a.d)}.${p(a.m)}.–${p(b.d)}.${p(b.m)}.${String(b.y).slice(2)}`;
}

function campState(c) {
  if (c.status === 'full') return { chip: 'Ausgebucht', cls: 'full', cta: 'Auf die Warteliste', wait: true };
  if (c.status === 'waitlist') return { chip: 'Warteliste', cls: 'wait', cta: 'Auf die Warteliste', wait: true };
  if (typeof c.seatsLeft === 'number') {
    if (c.seatsLeft <= 0) return { chip: 'Ausgebucht', cls: 'full', cta: 'Auf die Warteliste', wait: true };
    const label = c.seatsLeft === 1 ? 'Noch 1 Platz frei' : `Noch ${c.seatsLeft} Plätze frei`;
    return { chip: label, cls: c.seatsLeft <= 3 ? 'few' : 'open', cta: 'Anmelden', wait: false };
  }
  return { chip: 'Plätze frei', cls: 'open', cta: 'Anmelden', wait: false };
}

const upcoming = camps
  .filter((c) => c.end >= today)
  .sort((a, b) => a.start.localeCompare(b.start));

function bookingUrl(c, wait) {
  return `/buchung/${c.camp}/?datum=${encodeURIComponent(c.id)}${wait ? '&amp;warteliste=1' : ''}`;
}

function campList(campId) {
  const list = upcoming.filter((c) => c.camp === campId);
  const empty = `<div class="dates-empty" data-dates-empty${list.length ? ' hidden' : ''}>
  <p><strong>Neue Daten folgen bald.</strong> Trag dich unverbindlich ein – du erfährst als Erste:r, wann das nächste Camp stattfindet.</p>
  <p style="margin-top:14px"><a class="btn" href="/buchung/${campId}/?interesse=1">Interesse melden</a></p>
</div>`;
  const cards = list.map((c) => {
    const s = campState(c);
    return `<div class="date" data-id="${c.id}" data-end="${c.end}">
  <div class="date-main">
    <span class="date-when">${formatRange(c.start, c.end)}</span>
    <span class="date-meta">${esc(c.season)} · ${esc(c.time)} · ${campPrice(c)}</span>
  </div>
  <span class="chip chip--${s.cls}">${s.chip}</span>
  <a class="btn${s.wait ? ' btn--outline' : ''}" href="${bookingUrl(c, s.wait)}">${s.cta}</a>
</div>`;
  }).join('\n');
  return `<div class="dates" data-dates>\n${cards}\n${empty}\n</div>`;
}

function campBand() {
  const c = upcoming.find((x) => x.status !== 'full');
  if (!c) {
    return `<div class="band">
  <div class="band-info">
    <p class="eyebrow">Kids Camp</p>
    <h2>Das Land der Gefühle</h2>
    <p>Neue Daten folgen bald – melde dein Interesse, dann erfährst du es zuerst.</p>
  </div>
  <div class="band-action"><a class="btn btn--light" href="/kids/land-der-gefuehle/">Mehr zum Camp</a></div>
</div>`;
  }
  const s = campState(c);
  return `<div class="band" data-end="${c.end}">
  <div class="band-info">
    <p class="eyebrow">Nächstes Kids Camp</p>
    <h2>${esc(c.title)}</h2>
    <p>${formatRange(c.start, c.end)} · ${esc(c.time)} · ${campPrice(c)} · Winterthur</p>
  </div>
  <div class="band-action">
    <span class="chip chip--${s.cls}">${s.chip}</span>
    <a class="btn btn--light" href="${bookingUrl(c, s.wait)}">${s.wait ? 'Auf die Warteliste' : 'Jetzt anmelden'}</a>
  </div>
</div>`;
}

function campOptions(campId) {
  const list = upcoming.filter((c) => !campId || c.camp === campId);
  const opts = list.map((c) => {
    const s = campState(c);
    const suffix = s.wait ? ' (Warteliste)' : '';
    const p2 = (n) => String(n).padStart(2, '0');
    const a = parts(c.start), b = parts(c.end);
    const zoho = `${c.title.replace(/^Das /, '')} ${a.m === b.m ? p2(a.d) + '.' : p2(a.d) + '.' + p2(a.m) + '.'}-${p2(b.d)}.${p2(b.m)}.${String(b.y).slice(2)}`;
    return `<option value="${c.id}" data-zoho="${esc(zoho)}" data-end="${c.end}" data-wait="${s.wait ? 1 : 0}" data-label="${esc(formatRange(c.start, c.end))}" data-meta="${esc(`${c.time} · ${campPrice(c)} · ${s.chip}`)}">${esc(c.title)} ${shortRange(c.start, c.end)}${suffix}</option>`;
  });
  opts.push('<option value="interesse" data-label="Nächstes Camp" data-meta="Unverbindlich – wir melden uns, sobald die Daten stehen">Interesse fürs nächste Camp (unverbindlich)</option>');
  return opts.join('\n');
}

// Photo slots: {{ph:Label|class}} shows a placeholder until a photo named after the label
// exists in src/assets/img/photos/ (e.g. "Kinder mit Pferden" → kinder-mit-pferden.jpg).
// Alt texts come from src/data/photos.json (falls back to the label).
const PHOTO_DIR = path.join(src, 'assets/img/photos');
const photoAlts = fs.existsSync(path.join(src, 'data/photos.json')) ? JSON.parse(fs.readFileSync(path.join(src, 'data/photos.json'), 'utf8')) : {};
const slug = (t) => t.toLowerCase().replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
const missingPhotos = new Set();
let photoIndex = 0; // reset per page; the first image on a page loads eagerly (it's above the fold)
let pagePhoto = null; // first photo of the current page → og:image and schema.org primaryImageOfPage

// Pixel size of a JPEG/PNG without dependencies (width/height attributes avoid layout shift; og:image size).
const sizeCache = new Map();
function imageSize(file) {
  if (sizeCache.has(file)) return sizeCache.get(file);
  let size = null;
  try {
    const b = fs.readFileSync(file);
    if (b[0] === 0x89 && b[1] === 0x50) size = { w: b.readUInt32BE(16), h: b.readUInt32BE(20) };
    else if (b[0] === 0xff && b[1] === 0xd8) {
      let i = 2;
      while (i < b.length) {
        if (b[i] !== 0xff) { i++; continue; }
        const marker = b[i + 1];
        if (marker >= 0xc0 && marker <= 0xcf && ![0xc4, 0xc8, 0xcc].includes(marker)) { size = { h: b.readUInt16BE(i + 5), w: b.readUInt16BE(i + 7) }; break; }
        i += 2 + b.readUInt16BE(i + 2);
      }
    }
  } catch { /* unknown format → no size */ }
  sizeCache.set(file, size);
  return size;
}

function placeholder(arg) {
  const [label, cls] = arg.split('|');
  const name = slug(label);
  const file = ['webp', 'jpg', 'jpeg', 'png'].map((ext) => `${name}.${ext}`).find((f) => fs.existsSync(path.join(PHOTO_DIR, f)));
  const first = photoIndex++ === 0;
  if (file) {
    const alt = photoAlts[name] || label;
    const load = first ? 'fetchpriority="high"' : 'loading="lazy"';
    const size = imageSize(path.join(PHOTO_DIR, file));
    const dims = size ? ` width="${size.w}" height="${size.h}"` : '';
    if (!pagePhoto) pagePhoto = { url: `/assets/img/photos/${file}`, alt, ...(size || {}) };
    return `<figure class="ph has-photo${cls ? ' ' + cls : ''}"><img src="/assets/img/photos/${file}" alt="${esc(alt)}"${dims} ${load} decoding="async"></figure>`;
  }
  missingPhotos.add(name);
  return `<div class="ph${cls ? ' ' + cls : ''}" role="img" aria-label="Foto folgt: ${esc(label)}"><span class="ph-label" aria-hidden="true">Foto: ${esc(label)}</span></div>`;
}

// [PLACEHOLDER] text (facts we don't know yet) gets highlighted and reported by the build.
const TBD = /\[([A-ZÄÖÜ]{3}[^\]\n<>"]*)\]/g;

function renderTokens(html) {
  return html
    .replace(/\{\{camps:list:([a-z0-9-]+)\}\}/g, (_, id) => campList(id))
    .replace(/\{\{camps:band\}\}/g, () => campBand())
    .replace(/\{\{camps:options(?::([a-z0-9-]+))?\}\}/g, (_, id) => campOptions(id))
    .replace(/\{\{ph:([^}]+)\}\}/g, (_, a) => placeholder(a))
    .replace(/\{\{year\}\}/g, String(year))
    .replace(TBD, (all) => `<span class="tbd">${all}</span>`);
}

// FAQ blocks (<details class="faq"><summary>Q</summary><div class="faq-a">A</div></details>) → FAQPage schema
function faqsIn(html) {
  const text = (h) => h.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim()
    .replace(/&amp;/g, '&').replace(/&nbsp;/g, ' ').replace(/\s+([.,;:!?)])/g, '$1');
  return [...html.matchAll(/<details class="faq">\s*<summary>([\s\S]*?)<\/summary>\s*<div class="faq-a">([\s\S]*?)<\/div>\s*<\/details>/g)]
    .map((m) => ({ q: text(m[1]), a: text(m[2]) }));
}

function walk(dir) {
  return fs.readdirSync(dir, { withFileTypes: true }).flatMap((e) => {
    const p = path.join(dir, e.name);
    return e.isDirectory() ? walk(p) : [p];
  });
}

function copyDir(from, to) {
  if (!fs.existsSync(from)) return;
  for (const file of walk(from)) {
    const dest = path.join(to, path.relative(from, file));
    fs.mkdirSync(path.dirname(dest), { recursive: true });
    fs.copyFileSync(file, dest);
  }
}

// ---- structured data (schema.org) ----
// One business entity, referenced by @id from every page, plus page-specific
// parts: breadcrumbs everywhere, Person on /ueber-uns/, Event per upcoming camp.
const BIZ_ID = site.siteUrl + '/#business';
const PERSON_ID = site.siteUrl + '/ueber-uns/#manuela';
const SITE_ID = site.siteUrl + '/#website';
const abs = (u) => (/^https?:/.test(u) ? u : site.siteUrl + u);
const biz = site.business || {};
const P = site.person || {};
const offerList = (site.offers && site.offers.list) || [];
const serviceId = (o) => site.siteUrl + o.url + '#angebot';
const business = {
  '@type': 'ProfessionalService',
  '@id': BIZ_ID,
  name: biz.name || 'Horse & Mind',
  ...(biz.alternateName ? { alternateName: biz.alternateName } : {}),
  description: biz.description || site.summary,
  url: site.siteUrl + '/',
  ...(site.email ? { email: site.email } : {}),
  ...(site.telephone ? { telephone: site.telephone } : {}),
  logo: { '@type': 'ImageObject', url: abs('/assets/img/logo/apple-touch-icon.png') },
  image: [abs('/assets/img/og-image.jpg'), abs('/assets/img/photos/hero-herbst-2023.jpg')],
  founder: { '@id': PERSON_ID },
  employee: { '@id': PERSON_ID },
  address: { '@type': 'PostalAddress', ...site.address },
  hasMap: 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(`Horse & Mind, ${site.address.streetAddress}, ${site.address.postalCode} ${site.address.addressLocality}`),
  areaServed: site.areaServed.map((name) => ({ '@type': /^Kanton/.test(name) ? 'AdministrativeArea' : 'City', name })),
  ...(site.telephone || site.email ? { contactPoint: { '@type': 'ContactPoint', contactType: 'customer service', availableLanguage: 'German', ...(site.telephone ? { telephone: site.telephone } : {}), ...(site.email ? { email: site.email } : {}) } } : {}),
  knowsAbout: biz.knowsAbout || ['Pferdegestütztes Coaching', 'Reitpädagogik', 'Wingwave', 'Epigenetik', 'Coaching für Kinder'],
  knowsLanguage: biz.languages || ['de'],
  ...(offerList.length ? { hasOfferCatalog: {
    '@type': 'OfferCatalog',
    name: 'Angebote von Horse & Mind',
    itemListElement: offerList.map((o) => ({ '@type': 'Offer', itemOffered: { '@type': 'Service', '@id': serviceId(o), name: o.name, url: site.siteUrl + o.url } }))
  } } : {}),
  sameAs: site.sameAs
};
const person = {
  '@type': 'Person',
  '@id': PERSON_ID,
  name: P.name || 'Manuela Pattynama',
  jobTitle: P.jobTitle || 'Coach für pferdegestütztes Coaching',
  ...(P.description ? { description: P.description } : {}),
  ...(P.image ? { image: abs(P.image) } : {}),
  worksFor: { '@id': BIZ_ID },
  url: site.siteUrl + '/ueber-uns/',
  ...(P.knowsAbout ? { knowsAbout: P.knowsAbout } : {}),
  knowsLanguage: 'de',
  ...(P.credentials && P.credentials.length ? { hasCredential: P.credentials.map((name) => ({ '@type': 'EducationalOccupationalCredential', name })) } : {}),
  ...(P.memberOf && P.memberOf.length ? { memberOf: P.memberOf.map((o) => ({ '@type': 'Organization', ...o })) } : {}),
  ...(P.sameAs && P.sameAs.length ? { sameAs: P.sameAs } : {})
};
const website = {
  '@type': 'WebSite',
  '@id': SITE_ID,
  url: site.siteUrl + '/',
  name: 'Horse & Mind',
  ...(biz.alternateName ? { alternateName: biz.alternateName } : {}),
  inLanguage: 'de-CH',
  publisher: { '@id': BIZ_ID }
};
function serviceFor(o, meta) {
  return {
    '@type': 'Service',
    '@id': serviceId(o),
    name: o.name,
    serviceType: o.serviceType,
    description: meta.description,
    url: site.siteUrl + o.url,
    provider: { '@id': BIZ_ID },
    areaServed: business.areaServed,
    availableLanguage: 'de',
    audience: { '@type': 'PeopleAudience', audienceType: o.audience, ...(o.minAge ? { suggestedMinAge: o.minAge } : {}) },
    ...(o.price ? { offers: { '@type': 'Offer', price: o.price, priceCurrency: 'CHF', url: site.siteUrl + o.url } } : {})
  };
}
// site.json → venue: course location (Svevatoka Hof since 13 Dec 2026); null = none shown.
const venue = site.venue ? {
  '@type': 'Place',
  name: site.venue.name,
  address: { '@type': 'PostalAddress', ...site.venue.address }
} : null;

// Swiss UTC offset on a given day, e.g. "+02:00" in summer.
function zurichOffset(isoDate) {
  const name = new Intl.DateTimeFormat('en-US', { timeZone: site.timezone, timeZoneName: 'longOffset' })
    .formatToParts(new Date(isoDate + 'T12:00:00Z')).find((p) => p.type === 'timeZoneName').value;
  return name === 'GMT' ? '+00:00' : name.replace('GMT', '');
}

function campEvent(c, pageUrl) {
  const days = Math.round((Date.parse(c.end) - Date.parse(c.start)) / 86400000) + 1;
  const [from, to] = c.time.split(/[–-]/).map((t) => t.trim().replace('.', ':'));
  const s = campState(c);
  return {
    '@type': 'Event',
    name: `Kids Camp «${c.title}»`,
    startDate: `${c.start}T${from}${zurichOffset(c.start)}`,
    endDate: `${c.end}T${to}${zurichOffset(c.end)}`,
    eventStatus: 'https://schema.org/EventScheduled',
    eventAttendanceMode: 'https://schema.org/OfflineEventAttendanceMode',
    ...(venue ? { location: venue } : {}),
    organizer: { '@id': BIZ_ID },
    image: site.siteUrl + '/assets/img/og-image.jpg',
    description: `${c.season}, ${days} ${days === 1 ? 'Vormittag' : 'Vormittage'} mit Pferden, Kinder-Yoga und kreativen Übungen in Winterthur.`,
    offers: {
      '@type': 'Offer', ...(c.price ? { price: c.price, priceCurrency: 'CHF' } : {}), url: pageUrl,
      availability: s.wait ? 'https://schema.org/SoldOut' : 'https://schema.org/InStock'
    }
  };
}

function breadcrumbs(url, title) {
  if (url === '/') return null;
  const segs = url.split('/').filter(Boolean);
  const items = [{ name: 'Startseite', url: '/' }];
  let acc = '/';
  segs.forEach((seg, i) => {
    acc += seg + '/';
    const known = pageTitles.get(acc);
    if (i === segs.length - 1) items.push({ name: title, url: acc });
    else if (known) items.push({ name: known, url: acc });
  });
  return {
    '@type': 'BreadcrumbList',
    itemListElement: items.map((it, i) => ({ '@type': 'ListItem', position: i + 1, name: it.name, item: site.siteUrl + it.url }))
  };
}

function jsonldFor(url, meta, faqs, photo, modified) {
  const short = crumb(meta.title);
  const pageId = site.siteUrl + url + '#webpage';
  const graph = [business, person, website];
  const bc = meta.noindex ? null : breadcrumbs(url, short);
  const pageType = url === '/ueber-uns/' ? 'ProfilePage' : url === '/kontakt/' ? 'ContactPage' : 'WebPage';
  const offer = offerList.find((o) => o.url === url);
  graph.push({
    '@type': pageType,
    '@id': pageId,
    url: site.siteUrl + url,
    name: meta.title,
    ...(meta.description ? { description: meta.description } : {}),
    inLanguage: 'de-CH',
    isPartOf: { '@id': SITE_ID },
    about: { '@id': offer ? serviceId(offer) : url === '/ueber-uns/' ? PERSON_ID : BIZ_ID },
    ...(url === '/ueber-uns/' ? { mainEntity: { '@id': PERSON_ID } } : {}),
    ...(photo ? { primaryImageOfPage: { '@type': 'ImageObject', url: abs(photo.url), ...(photo.w ? { width: photo.w, height: photo.h } : {}), caption: photo.alt } } : {}),
    ...(bc ? { breadcrumb: { '@id': site.siteUrl + url + '#breadcrumb' } } : {}),
    ...(modified ? { dateModified: modified } : {})
  });
  if (bc) graph.push({ '@id': site.siteUrl + url + '#breadcrumb', ...bc });
  if (offer) graph.push(serviceFor(offer, meta));
  const campId = url.match(/^\/kids\/([a-z0-9-]+)\/$/)?.[1];
  if (campId) for (const c of upcoming.filter((x) => x.camp === campId)) graph.push(campEvent(c, site.siteUrl + url));
  if (faqs.length) graph.push({
    '@type': 'FAQPage',
    '@id': site.siteUrl + url + '#faq',
    isPartOf: { '@id': pageId },
    mainEntity: faqs.map((f) => ({ '@type': 'Question', name: f.q, acceptedAnswer: { '@type': 'Answer', text: f.a } }))
  });
  return JSON.stringify({ '@context': 'https://schema.org', '@graph': graph }).replace(/</g, '\\u003c');
}

// Main navigation with mega menus (apple.com-style flyouts). Items with `links` open a full-width
// panel: every page of that area with a one-line description, plus a photo that links to the area.
const MENU = [
  { key: 'erwachsene', label: 'Erwachsene', href: '/pferdeunterstuetztes-coaching/', photo: 'coaching', photoAlt: 'Manuela mit zwei Pferden auf einem Feldweg', links: [
    ['Pferdegestütztes Coaching', '/pferdeunterstuetztes-coaching/', 'Das Pferd als Co-Coach – Überblick'],
    ['Ruhe im Chaos', '/ruhe-im-chaos/', 'Für Eltern neurodivergenter Kinder'],
    ['Wingwave', '/wing-wave/', 'Kurzzeitcoaching bei Stress und Blockaden'],
    ['Epigenetik', '/epigenetik/', 'Was du selbst in der Hand hast']] },
  { key: 'kids', label: 'Kids', href: '/kids/', photo: 'kinder-mit-pferden', photoAlt: 'Ein Mädchen umarmt lachend das Pony Starlett', links: [
    ['Alle Kids-Angebote', '/kids/', 'Was passt zu deinem Kind?'],
    ['In der Ruhe liegt die Kraft', '/kids/in-der-ruhe-liegt-die-kraft-mit-pferden/', 'Einzelbegleitung mit den Pferden'],
    ['Reitpädagogik', '/kids/reitpaedagogik/', 'Ab 5 Jahren, in kleinen Gruppen'],
    ['Kids Camp', '/kids/land-der-gefuehle/', 'Das Land der Gefühle – Daten und Anmeldung']] },
  { key: 'camps', label: 'Camps', href: '/kids/land-der-gefuehle/' },
  { key: 'ueber', label: 'Über mich', href: '/ueber-uns/', photo: 'manuela-mit-pferd', photoAlt: 'Manuela Pattynama mit zwei Pferden', links: [
    ['Manuela Pattynama', '/ueber-uns/', 'Mein Weg zu den Pferden'],
    ['Kursort', '/ueber-uns/kursort-svevatoka-hof-winterthur/', 'Svevatoka Hof, Winterthur-Eidberg'],
    ['Partner', '/ueber-uns/meine-partner/', 'Mit wem ich zusammenarbeite']] },
  { key: 'kontakt', label: 'Kontakt', href: '/kontakt/' }
];

function navItems(url, meta) {
  const current = (k) => (meta.nav === k || (k === 'kontakt' && url === '/kontakt/') ? ' aria-current="page"' : '');
  return MENU.map((m) => {
    if (!m.links) return `<div class="nav-item"><a class="nav-link" href="${m.href}"${current(m.key)}>${esc(m.label)}</a></div>`;
    const links = m.links.map(([label, href, desc]) =>
      `<li><a href="${href}"${href === url ? ' aria-current="page"' : ''}><span class="mega-title">${esc(label)}</span><span class="mega-desc">${esc(desc)}</span></a></li>`).join('');
    const photoFile = ['jpg', 'webp', 'jpeg', 'png'].map((e) => `${m.photo}.${e}`).find((f) => fs.existsSync(path.join(PHOTO_DIR, f)));
    const feature = photoFile
      ? `<a class="mega-feature" href="${m.href}" tabindex="-1" aria-hidden="true"><img src="/assets/img/photos/${photoFile}" alt="" loading="lazy" decoding="async"><span>${esc(m.label)} entdecken</span></a>`
      : '';
    return `<div class="nav-item has-mega" data-mega>
      <a class="nav-link" href="${m.href}"${current(m.key)} aria-haspopup="true" aria-expanded="false">${esc(m.label)}</a>
      <div class="mega" id="mega-${m.key}"><div class="wrap mega-inner">
        <p class="mega-kicker">${esc(m.label)}</p>
        <ul class="mega-links">${links}</ul>
        ${feature}
      </div></div>
    </div>`;
  }).join('\n      ');
}

// Breadcrumb trail in the footer (the same path as the BreadcrumbList schema)
function crumbTrail(url, meta) {
  if (url === '/' || meta.noindex) return '';
  const segs = url.split('/').filter(Boolean);
  const items = ['<li><a href="/">Horse &amp; Mind</a></li>'];
  let acc = '/';
  segs.forEach((seg, i) => {
    acc += seg + '/';
    const name = i === segs.length - 1 ? crumb(meta.title) : pageTitles.get(acc);
    if (!name) return;
    items.push(i === segs.length - 1 ? `<li><span aria-current="page">${esc(name)}</span></li>` : `<li><a href="${acc}">${esc(name)}</a></li>`);
  });
  return `<ol class="crumbs" aria-label="Pfad">${items.join('')}</ol>`;
}

// Last change of a page, from git (needs full history in CI: fetch-depth 0).
function lastmod(file) {
  try {
    return execFileSync('git', ['log', '-1', '--format=%cs', '--', file], { cwd: root, encoding: 'utf8' }).trim() || null;
  } catch { return null; }
}

const clientConfig = JSON.stringify({
  apiBase: site.apiBase, apiForms: site.apiForms || null, zohoBackup: site.zohoBackup || [], services: site.services, timezone: site.timezone, email: site.email, zoho: site.zoho,
  gaId: PROD && site.analytics ? site.analytics.gaId : null,   // Analytics only loads on the live site
  consentBanner: !!site.analytics,                             // the banner also shows on previews
  base: BASE,
  camps: upcoming.map((c) => ({ id: c.id, title: c.title, start: c.start, end: c.end, time: c.time, price: c.price, seats: c.seats ?? null, label: formatRange(c.start, c.end) }))
}).replace(/</g, '\\u003c');

const demoBar = MOCK
  ? '<div class="demo-bar" role="note">Demo: Buchungen werden nur in diesem Browser gespeichert. <a href="/admin/">Zum CRM</a></div>'
  : '';
const mockScript = MOCK ? `<script src="/assets/js/mock-api.js?v=${buildId}" defer></script>` : '';

// ---- build ----
fs.rmSync(out, { recursive: true, force: true });
fs.mkdirSync(out, { recursive: true });
copyDir(path.join(src, 'assets'), path.join(out, 'assets'));
copyDir(path.join(src, 'static'), out);
// Booking API entry point (api/public → dist/api). The PHP code itself lives outside the web root
// on the server (/data/horseand/app, deployed separately). Not part of the demo (GitHub Pages).
if (!MOCK) copyDir(path.join(root, 'api/public'), path.join(out, 'api'));

const pagesDir = path.join(src, 'pages');
const pages = walk(pagesDir).filter((f) => f.endsWith('.html')).map((file) => {
  const raw = fs.readFileSync(file, 'utf8');
  const m = raw.match(/^<!--meta\s+([\s\S]*?)-->\s*/);
  if (!m) throw new Error(`Missing <!--meta {...} --> in ${file}`);
  const rel = path.relative(pagesDir, path.dirname(file)).split(path.sep).join('/');
  return { file, raw, body: raw.slice(m[0].length), meta: JSON.parse(m[1]), rel, url: '/' + (rel ? rel + '/' : '') };
}).filter((p) => !p.meta.disabled); // "disabled": true in the page meta = page kept in src/ but not built
const crumb = (t) => t.split(' | ')[0].split(' – ')[0];
const pageTitles = new Map(pages.map((p) => [p.url, crumb(p.meta.title)]));

// Search engine ownership checks (Google Search Console meta-tag method, Bing Webmaster Tools), live site only
const siteVerification = [
  ...((site.searchConsole && site.searchConsole.verification) || []).map((t) => `<meta name="google-site-verification" content="${esc(t)}">`),
  ...(site.bingVerification ? [`<meta name="msvalidate.01" content="${esc(site.bingVerification)}">`] : [])
].join('\n');

const indexed = [];
const unfinished = [];
const tbd = [];
for (const { file, body, meta, rel, url } of pages) {
  photoIndex = 0;
  pagePhoto = null;
  const content = renderTokens(body);
  const faqs = faqsIn(content);
  const modified = meta.noindex ? null : lastmod(file);
  // Link previews: the page's own first photo; the homepage keeps the designed og-image with the logo.
  const og = url !== '/' && pagePhoto ? pagePhoto
    : { url: '/assets/img/og-image.jpg', alt: 'Horse & Mind – pferdegestütztes Coaching in Winterthur', ...(imageSize(path.join(src, 'assets/img/og-image.jpg')) || {}) };
  const navKeys = ['erwachsene', 'kids', 'camps', 'ueber'];
  const vars = {
    logo_mark: LOGO_MARK,
    title: esc(meta.title),
    description: esc(meta.description || ''),
    canonical: site.siteUrl + url,
    site_url: site.siteUrl,
    verification: PROD ? siteVerification : '',
    robots: !PROD ? 'noindex, nofollow' : meta.noindex ? 'noindex, follow' : 'index, follow',
    build_id: buildId,
    year: String(year),
    jsonld: jsonldFor(url, meta, faqs, pagePhoto, modified),
    og_image: site.siteUrl + og.url,
    og_image_alt: esc(og.alt),
    og_image_size: og.w ? `<meta property="og:image:width" content="${og.w}">\n<meta property="og:image:height" content="${og.h}">` : '',
    config_json: clientConfig,
    demo_bar: demoBar,
    nav_items: navItems(url, meta),
    crumbs: crumbTrail(url, meta),
    mock_script: mockScript,
    content
  };
  for (const k of navKeys) vars['nav_' + k] = meta.nav === k ? ' aria-current="page"' : '';
  const html = layouts[meta.layout || 'site'].replace(/\{\{(\w+)\}\}/g, (all, k) => (k in vars ? vars[k] : all));
  const dest = path.join(out, rel, 'index.html');
  fs.mkdirSync(path.dirname(dest), { recursive: true });
  fs.writeFileSync(dest, withBase(html));
  if (/class="todo"/.test(body)) unfinished.push(url);
  for (const m of body.matchAll(TBD)) tbd.push(`${url} ${m[0]}`);
  if (!meta.noindex) indexed.push({ url, meta, lastmod: modified, faqs });
}

indexed.sort((a, b) => a.url.localeCompare(b.url));
fs.writeFileSync(path.join(out, 'sitemap.xml'),
  `<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n${indexed.map((p) => `  <url><loc>${site.siteUrl}${p.url}</loc>${p.lastmod ? `<lastmod>${p.lastmod}</lastmod>` : ''}</url>`).join('\n')}\n</urlset>\n`);

// llms.txt: a plain summary for AI assistants and answer engines (llmstxt.org).
const llmsGroups = [
  ['Angebot', (u) => !/^\/(ueber-uns|kontakt|termin|impressum|datenschutz|agb|cookies)\//.test(u) && u !== '/'],
  ['Über Horse & Mind', (u) => /^\/(ueber-uns|kontakt|termin)\//.test(u)],
  ['Rechtliches', (u) => /^\/(impressum|datenschutz|agb|cookies)\//.test(u)]
];
const campLines = upcoming.map((c) => `- ${c.title}: ${formatRange(c.start, c.end)}, ${c.time} Uhr, ${campPrice(c)} (${campState(c).chip})`);
// FAQ answers from all pages, grouped by page – quotable answers for assistants.
const faqLines = indexed.filter((p) => p.faqs.length).flatMap((p) => [
  `### ${p.url === '/' ? 'Allgemein' : crumb(p.meta.title)} (${site.siteUrl}${p.url})`, '',
  ...p.faqs.map((f) => `- **${f.q}** ${f.a.replace(/\s*Mehr dazu$/, '')}`), ''
]);
const offerLines = offerList.map((o) => {
  return `- [${o.name}](${site.siteUrl}${o.url}) – ${o.serviceType}. Für: ${o.audience}. Preis: ${o.price ? 'CHF ' + o.price : 'auf Anfrage'}.`;
});
const llms = [
  '# Horse & Mind',
  '',
  `> ${site.summary}`,
  '',
  ...(P.description ? [P.description, ''] : []),
  `- Inhaberin: ${P.name || 'Manuela Pattynama'}${P.credentials && P.credentials.length ? ' (' + P.credentials.join(', ') + ')' : ''}`,
  ...(P.memberOf && P.memberOf.length ? [`- Mitglied: ${P.memberOf.map((o) => o.name).join(', ')}`] : []),
  `- Adresse: ${site.address.streetAddress}, ${site.address.postalCode} ${site.address.addressLocality}, Schweiz`,
  ...(site.venue ? [`- Kursort: ${site.venue.name}, ${site.venue.address.streetAddress}, ${site.venue.address.postalCode} ${site.venue.address.addressLocality}`] : []),
  `- Region: ${site.areaServed.join(', ')}`,
  ...(site.telephone ? [`- Telefon: ${site.telephone}`] : []),
  ...(site.email ? [`- E-Mail: ${site.email}`] : []),
  `- Sprache: Deutsch`,
  `- Einstieg: kostenloses Erstgespräch (30 Minuten am Telefon), online buchen: ${site.siteUrl}/termin/`,
  ...(site.sameAs.length ? [`- Social Media: ${site.sameAs.join(', ')}`] : []),
  '',
  ...(offerLines.length ? ['## Angebote im Überblick', '', ...offerLines, ''] : []),
  '## Nächste Kids Camps',
  '',
  ...(campLines.length ? campLines : ['- Neue Daten folgen bald. Interesse melden: ' + site.siteUrl + '/kids/land-der-gefuehle/']),
  '',
  ...llmsGroups.flatMap(([h, test]) => {
    const list = indexed.filter((p) => test(p.url));
    return list.length ? [`## ${h}`, '', ...list.map((p) => `- [${p.meta.title.split(' | ')[0]}](${site.siteUrl}${p.url}): ${p.meta.description || ''}`), ''] : [];
  }),
  ...(faqLines.length ? ['## Häufige Fragen', '', ...faqLines] : [])
].join('\n');
fs.writeFileSync(path.join(out, 'llms.txt'), llms);

if (BASE) {
  for (const f of walk(path.join(out, 'assets/css'))) {
    fs.writeFileSync(f, fs.readFileSync(f, 'utf8').replace(/url\("\/(?!\/)/g, `url("${BASE}/`));
  }
}
// GitHub Pages serves /404.html for unknown paths (Apache uses the ErrorDocument in .htaccess)
if (fs.existsSync(path.join(out, '404/index.html'))) fs.copyFileSync(path.join(out, '404/index.html'), path.join(out, '404.html'));

if (!PROD) {
  fs.writeFileSync(path.join(out, 'robots.txt'), 'User-agent: *\nDisallow: /\n');
  fs.appendFileSync(path.join(out, '.htaccess'), '\n# Not production: keep this copy out of search engines\n<IfModule mod_headers.c>\n  Header always set X-Robots-Tag "noindex, nofollow"\n</IfModule>\n');
}

if (!fs.existsSync(path.join(src, 'assets/img/og-image.jpg'))) console.warn('⚠ Missing src/assets/img/og-image.jpg (social preview image, 1200×630).');
if (unfinished.length) console.warn(`⚠ ${unfinished.length} pages still contain "Inhalt folgt"/todo boxes:\n  ${unfinished.join('\n  ')}`);

if (tbd.length) console.warn(`⚠ ${tbd.length} [PLACEHOLDER] facts still open:\n  ${tbd.join('\n  ')}`);
if (missingPhotos.size) console.warn(`⚠ ${missingPhotos.size} photo slots still empty (put files in src/assets/img/photos/): ${[...missingPhotos].join(', ')}`);
console.log(`[${ENV}${PROD ? '' : ' – noindex, robots blocked'}] Built ${indexed.length} indexed pages (+ noindex pages) into dist/ · upcoming camps: ${upcoming.length} · today ${today}`);
