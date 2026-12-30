/* Horse & Mind – CRM (/admin/). Reads and writes through window.HMAdminData (admin-data.js):
   the in-browser demo on GitHub Pages, the real API (login + 2FA) on horseandmind.ch. */
(function () {
  'use strict';
  var app = document.getElementById('app');
  var M = window.HMAdminData;
  var CFG = window.HM_CONFIG || {};
  var LIVE = M && M.mode === 'live';

  if (!M) {
    app.innerHTML = '<div class="a-empty"><h1>CRM nicht verfügbar</h1><p>Die Datenschicht fehlt (admin-data.js).</p></div>';
    return;
  }

  /* ---------- helpers ---------- */
  var ICON = {
    back: '<path d="M15 18 9 12l6-6"/>',
    next: '<path d="m9 18 6-6-6-6"/>',
    phone: '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"/>',
    mail: '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/>',
    alert: '<path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><path d="M12 9v4M12 17h.01"/>',
    download: '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5M12 15V3"/>',
    clock: '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
    plus: '<path d="M12 5v14M5 12h14"/>',
    x: '<path d="M18 6 6 18M6 6l12 12"/>',
    search: '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/>',
    reset: '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/>',
    edit: '<path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
    trash: '<path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6"/>',
    user: '<circle cx="12" cy="8" r="4"/><path d="M4 21v-1a7 7 0 0 1 14 0v1"/>',
    logout: '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
    check: '<path d="M20 6 9 17l-5-5"/>',
    horse: '<path d="M3 21V10l9-6 9 6v11"/><path d="M9 21v-7h6v7"/>',
    tent: '<path d="M3.5 21 14 3M20.5 21 10 3M15.5 21 12 15l-3.5 6M2 21h20"/>',
    home: '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/>',
    grip: '<circle cx="9" cy="6" r="1"/><circle cx="15" cy="6" r="1"/><circle cx="9" cy="12" r="1"/><circle cx="15" cy="12" r="1"/><circle cx="9" cy="18" r="1"/><circle cx="15" cy="18" r="1"/>',
    up: '<path d="m6 15 6-6 6 6"/>',
    down: '<path d="m6 9 6 6 6-6"/>',
    columns: '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 4v16M15 4v16"/>'
  };
  function icon(name) { return '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true">' + ICON[name] + '</svg>'; }
  function esc(s) {
    return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }
  function nl2br(s) { return esc(s).replace(/\n/g, '<br>'); }

  var WD = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
  var WD_LONG = ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'];
  var MON = ['Jan.', 'Feb.', 'März', 'Apr.', 'Mai', 'Juni', 'Juli', 'Aug.', 'Sep.', 'Okt.', 'Nov.', 'Dez.'];
  function dayDiff(a, b) { return Math.round((Date.parse(a + 'T12:00:00Z') - Date.parse(b + 'T12:00:00Z')) / 86400000); }
  function fmtDay(iso) {
    var d = new Date(iso + 'T12:00:00Z'), diff = dayDiff(iso, M.today());
    var rel = diff === 0 ? 'Heute' : diff === 1 ? 'Morgen' : diff === -1 ? 'Gestern' : null;
    var abs = WD[d.getUTCDay()] + ', ' + d.getUTCDate() + '. ' + MON[d.getUTCMonth()];
    return rel ? rel + ', ' + d.getUTCDate() + '. ' + MON[d.getUTCMonth()] : abs;
  }
  // "heute 08:12", "gestern", "vor 4 Tagen", "12. Okt."
  function fmtAgo(stamp) {
    var day = stamp.slice(0, 10), diff = dayDiff(M.today(), day);
    if (diff === 0) return 'heute ' + stamp.slice(11, 16);
    if (diff === 1) return 'gestern';
    if (diff < 7) return 'vor ' + diff + ' Tagen';
    var d = new Date(day + 'T12:00:00Z');
    return d.getUTCDate() + '. ' + MON[d.getUTCMonth()];
  }
  // fmtAgo with the year on absolute dates (older than a week): "12. Okt. 2026"
  function fmtAgoYear(stamp) {
    return fmtAgo(stamp) + (dayDiff(M.today(), stamp.slice(0, 10)) >= 7 ? ' ' + stamp.slice(0, 4) : '');
  }
  // Plain date with year: "7. Dez. 2026" (for «Kontakt seit»)
  function fmtDate(stamp) { var d = new Date(stamp.slice(0, 10) + 'T12:00:00Z'); return d.getUTCDate() + '. ' + MON[d.getUTCMonth()] + ' ' + d.getUTCFullYear(); }
  function addMin(hhmm, min) {
    var t = +hhmm.slice(0, 2) * 60 + +hhmm.slice(3, 5) + min;
    return String(Math.floor(t / 60)).padStart(2, '0') + ':' + String(t % 60).padStart(2, '0');
  }
  function fullName(c) { return c ? (c.firstName + ' ' + c.lastName).trim() : 'Unbekannt'; }
  var CHF = (function () { try { return new Intl.NumberFormat('de-CH', { minimumFractionDigits: 0, maximumFractionDigits: 2 }); } catch (e) { return null; } })();
  function chf(n) { if (n == null) return ''; var s = CHF ? CHF.format(n) : String(n); if (n % 1 && !/[.,]\d\d$/.test(s)) s += '0'; return 'CHF ' + s; }
  // Boarding is billed monthly (later bexio) – not a one-off open payment.
  function isOpenPayment(b) { return b.kind !== 'pension' && b.amount > 0 && !b.paidAt && b.status === 'gebucht'; }
  function horseOf(id) { return (M.horses ? M.horses() : []).filter(function (h) { return h.id === id; })[0] || null; }

  var STATUS_LABEL = { neu: 'Neu', kontaktiert: 'Kontaktiert', gebucht: 'Gebucht', bezahlt: 'Bezahlt', abgeschlossen: 'Abgeschlossen', abgesagt: 'Abgesagt' };
  var PIPELINE = ['neu', 'kontaktiert', 'gebucht', 'bezahlt', 'abgeschlossen'];
  var KIND_LABEL = { camp: 'Camp', interest: 'Camp-Interesse', appointment: 'Termin', contact: 'Nachricht', pension: 'Pension', group: 'Gruppe', service: 'Angebot' };
  var INTEREST_LABEL = { coaching: 'Coaching für Erwachsene', kids: 'Begleitung für Kinder', camp: 'Kids Camp', reitpaedagogik: 'Reitpädagogik', wingwave: 'Wingwave', epigenetik: 'Epigenetik', anderes: 'Etwas anderes' };
  /** Tag from the guidelines; mod = is-primary, is-light, is-success, is-warning, is-danger, is-info, is-wired or '' (neutral). text = HTML */
  function tag(mod, text, ic) { return '<span class="tag' + (mod ? ' ' + mod : '') + '">' + (ic ? icon(ic) : '') + text + '</span>'; }
  var STATUS_TAG = { neu: ['is-primary'], kontaktiert: ['is-warning'], gebucht: ['is-light'], bezahlt: ['is-success', 'check'], abgeschlossen: ['is-wired'], abgesagt: ['is-danger', 'x'] };
  function pill(status) { var t = STATUS_TAG[status] || ['']; return tag(t[0], STATUS_LABEL[status], t[1]); }
  /** Initials next to a name – decoration, so hidden from screen readers. Beige = contact, rose = team. */
  function avatar(name, mod) {
    var w = String(name || '').trim().split(/\s+/), ini = (w[0] || '?').charAt(0) + (w.length > 1 ? w[w.length - 1].charAt(0) : '');
    return '<span class="avatar' + (mod ? ' ' + mod : '') + '" aria-hidden="true">' + esc(ini.toUpperCase()) + '</span>';
  }
  function progress(value, max, label) { return '<progress class="progress" value="' + (+value || 0) + '" max="' + (+max || 1) + '" aria-label="' + esc(label) + '"></progress>'; }

  function summary(b) {
    var kids = (b.childIds || []).length;
    var kidsText = kids === 1 ? '1 Kind' : kids + ' Kinder';
    if (b.kind === 'camp') {
      var c = M.camp(b.campId);
      return (c ? (c.label || c.title) : 'Camp') + ' · ' + kidsText + (b.waitlist ? ' · Warteliste' : '');
    }
    if (b.kind === 'interest') return 'Interesse am nächsten Camp · ' + kidsText;
    if (b.kind === 'service' || b.kind === 'group') { var gc = b.campId ? M.camp(b.campId) : null; return (gc ? gc.title + (gc.label ? ' ' + gc.label : '') : (b.details && b.details.product) || KIND_LABEL[b.kind]) + (b.waitlist ? ' · Warteliste' : ''); }
    if (b.kind === 'pension') { var h = horseOf(b.horseId); return 'Pension ' + (h ? h.name : '') + (b.box ? ' · ' + b.box : '') + (b.amount ? ' · ' + chf(b.amount) + '/Monat' : '') + (b.to ? ' · bis ' + fmtDay(b.to) : ''); }
    if (b.kind === 'appointment') return M.serviceLabel(b.service) + ' · ' + fmtDay(b.start.slice(0, 10)) + ', ' + b.start.slice(11);
    var interest = b.details && INTEREST_LABEL[b.details.interest];
    return interest ? 'Nachricht · ' + interest : 'Nachricht';
  }

  function row(b, opts) {
    var c = M.contact(b.contactId);
    var money = b.amount > 0 && b.kind !== 'pension' ? ' · ' + chf(b.amount) + (b.paidAt ? ' bezahlt' : '') : '';
    return '<a class="row' + (b.status === 'neu' ? ' row--new' : '') + '" href="#anfrage/' + esc(b.id) + '">' +
      '<span class="row-main"><strong>' + esc(opts && opts.title ? opts.title : fullName(c)) + '</strong><span>' + esc(summary(b) + money) + '</span></span>' +
      '<span class="row-side"><span class="is-muted">' + fmtAgo(b.createdAt) + '</span>' + (opts && opts.side ? '<span class="tag">' + esc(opts.side) + '</span>' : pill(b.status)) + '</span></a>';
  }

  function downloadCSV(name, rows) {
    var csv = rows.map(function (r) {
      return r.map(function (v) {
        v = String(v == null ? '' : v);
        return /[";\n]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v;
      }).join(';');
    }).join('\r\n');
    var blob = new Blob(['﻿' + csv], { type: 'text/csv;charset=utf-8' });
    var a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = name;
    document.body.appendChild(a); a.click(); a.remove();
    setTimeout(function () { URL.revokeObjectURL(a.href); }, 1000);
  }

  /** Empty state with a next step (never a blank screen). */
  function empty(title, text, action) {
    return '<div class="box is-raised empty" role="status"><strong>' + esc(title) + '</strong><p>' + esc(text) + '</p>' +
      (action ? '<a class="button" href="' + action[0] + '">' + esc(action[1]) + '</a>' : '') + '</div>';
  }

  function header(title, opts) {
    opts = opts || {};
    var sub = opts.sub ? '<p class="is-muted">' + opts.sub + '</p>' : '';
    return '<header class="v-head">' +
      (opts.back ? '<a class="v-back" href="' + opts.back[0] + '">' + icon('back') + esc(opts.back[1]) + '</a>' : '') +
      '<div class="v-title">' + (opts.avatar ? '<div class="v-name">' + avatar(title, 'is-large' + (opts.avatar === true ? '' : ' ' + opts.avatar)) + '<div>' : '') +
      '<h1 class="view-title" tabindex="-1">' + esc(title) + '</h1>' + (opts.avatar ? sub + '</div></div>' : '') + (opts.action || '') + '</div>' + (opts.avatar ? '' : sub) + '</header>';
  }

  /* ---------- views ---------- */
  var inboxFilter = null;
  var FILTERS = [
    ['offen', 'Offen', function (b) { return b.status !== 'abgeschlossen' && b.status !== 'abgesagt' && b.kind !== 'pension'; }],
    ['neu', 'Neu', function (b) { return b.status === 'neu'; }],
    ['kontaktiert', 'Kontaktiert', function (b) { return b.status === 'kontaktiert'; }],
    ['gebucht', 'Gebucht', function (b) { return b.status === 'gebucht'; }],
    ['bezahlt', 'Bezahlt', function (b) { return b.status === 'bezahlt'; }],
    ['erledigt', 'Erledigt', function (b) { return b.status === 'abgeschlossen' || b.status === 'abgesagt'; }],
    ['alle', 'Alle', function () { return true; }]
  ];

  /* Product and date of a booking – for the Produkt / Jahr filters and the CSV */
  function productOf(b) {
    if (b.kind === 'camp' || b.kind === 'group') { var o = b.campId ? M.camp(b.campId) : null; if (o) return o.title + (o.label ? ' ' + o.label : ''); }
    if (b.kind === 'appointment') return M.serviceLabel(b.service);
    if (b.kind === 'pension') { var h = horseOf(b.horseId); return 'Pension' + (h ? ' ' + h.name : ''); }
    if (b.kind === 'interest') return 'Camp-Interesse';
    return (b.details && b.details.product) || KIND_LABEL[b.kind] || b.kind;
  }
  function bookingDate(b) {
    if ((b.kind === 'camp' || b.kind === 'group') && b.campId) { var o = M.camp(b.campId); if (o && o.start) return o.start; }
    if (b.kind === 'appointment' && b.start) return b.start.slice(0, 10);
    if (b.kind === 'pension' && b.from) return b.from;
    return b.createdAt.slice(0, 10);
  }
  /** Sum of the amounts – without pensions (monthly) and cancelled bookings. */
  function bookingSum(rows) {
    return rows.reduce(function (n, b) { return b.kind !== 'pension' && b.status !== 'abgesagt' && b.amount > 0 ? n + b.amount : n; }, 0);
  }
  var bookingFilter = { product: '', year: '', q: '' };
  function bookingBase() {
    var q = bookingFilter.q.trim().toLowerCase();
    return M.data().bookings.filter(function (b) {
      if (bookingFilter.product && productOf(b) !== bookingFilter.product) return false;
      if (bookingFilter.year && bookingDate(b).slice(0, 4) !== bookingFilter.year) return false;
      if (q && (fullName(M.contact(b.contactId)) + ' ' + productOf(b)).toLowerCase().indexOf(q) === -1) return false;
      return true;
    });
  }

  function viewInbox() {
    var all = M.data().bookings;
    var years = {}, products = {};
    all.forEach(function (b) { years[bookingDate(b).slice(0, 4)] = 1; products[productOf(b)] = 1; });
    // reverse first: entries from the same minute keep newest-first order (sort is stable)
    var base = bookingBase().reverse().sort(function (a, b) { return b.createdAt.localeCompare(a.createdAt); });
    var current = FILTERS.filter(function (f) { return f[0] === inboxFilter; })[0] || FILTERS[0];
    var list = base.filter(current[2]);
    var chips = FILTERS.map(function (f) {
      var n = base.filter(f[2]).length;
      return '<button type="button" data-filter="' + f[0] + '" aria-pressed="' + (f === current) + '">' + f[1] + ' <span class="tag">' + n + '</span></button>';
    }).join('');
    var filtered = bookingFilter.product || bookingFilter.year || bookingFilter.q.trim();
    var html = header('Buchungen', { action: '<span class="v-actions"><button type="button" class="button" data-action="bookings-csv">' + icon('download') + 'CSV</button>' +
      '<a class="button is-primary" href="#neu">' + icon('plus') + 'Buchung</a></span>' }) +
      '<div class="tabs" role="group" aria-label="Status">' + chips + '</div>';
    if (all.length) {
      html += '<div class="b-filters"><div class="control has-icon">' + icon('search') + '<label class="sr" for="b-q">Suchen</label><input class="input" id="b-q" type="search" placeholder="Name oder Produkt" value="' + esc(bookingFilter.q) + '" autocomplete="off"></div>' +
        '<label class="inline-select"><span>Produkt</span><span class="select"><select data-b-filter="product"><option value="">Alle</option>' +
        Object.keys(products).sort(function (a, b) { return a.localeCompare(b, 'de'); }).map(function (p) { return '<option' + (bookingFilter.product === p ? ' selected' : '') + '>' + esc(p) + '</option>'; }).join('') + '</select>' + icon('down') + '</span></label>' +
        '<label class="inline-select"><span>Jahr</span><span class="select"><select data-b-filter="year"><option value="">Alle</option>' +
        Object.keys(years).sort().reverse().map(function (y) { return '<option' + (bookingFilter.year === y ? ' selected' : '') + '>' + y + '</option>'; }).join('') + '</select>' + icon('down') + '</span></label>' +
        (filtered ? '<button type="button" class="button is-text" data-action="b-filter-reset">Filter zurücksetzen</button>' : '') + '</div>';
    }
    if (!list.length) return html + (all.length ? '<p class="a-empty-line">Keine Buchungen in dieser Auswahl.</p>'
      : empty('Noch keine Buchungen', 'Anmeldungen aus den Formularen der Website erscheinen hier. Buchungen per Telefon oder WhatsApp kannst du von Hand erfassen.', ['#neu', 'Buchung erfassen']));
    var thisYear = M.today().slice(0, 4);
    html += '<div class="box is-raised list is-table bookings"><div class="list-head" aria-hidden="true"><span>Name</span><span>Buchung</span><span>Betrag</span><span>Eingang</span><span>Status</span></div>' +
      list.map(function (b) {
        var amt = b.amount > 0 ? chf(b.amount) + (b.kind === 'pension' ? '/Mt.' : '') : '–';
        var when = fmtAgo(b.createdAt) + (b.createdAt.slice(0, 4) !== thisYear && dayDiff(M.today(), b.createdAt.slice(0, 10)) >= 7 ? ' ' + b.createdAt.slice(0, 4) : '');
        return '<a class="row' + (b.status === 'neu' ? ' row--new' : '') + '" href="#anfrage/' + esc(b.id) + '"><span class="row-main"><strong>' + esc(fullName(M.contact(b.contactId))) + '</strong><span>' + esc(summary(b)) + '</span></span>' +
          '<span class="b-amt">' + esc(amt) + (b.paidAt ? ' <span class="is-muted">bezahlt</span>' : '') + '</span>' +
          '<span class="row-side"><span class="b-when">' + esc(when) + '</span>' + pill(b.status) + '</span></a>';
      }).join('') + '</div>' +
      '<p class="b-total"><strong>' + list.length + (list.length === 1 ? ' Buchung' : ' Buchungen') + ' · ' + esc(chf(bookingSum(list)) || 'CHF 0') + '</strong>' +
      ' <span class="is-muted">(ohne Pensionen und Abgesagte)</span></p>';
    return html;
  }

  function viewBooking(id) {
    var b = M.booking(id);
    if (!b) return header('Nicht gefunden', { back: ['#anfragen', 'Buchungen'] });
    var c = M.contact(b.contactId) || {};
    var html = header(fullName(c), {
      back: ['#anfragen', 'Buchungen'],
      avatar: true,
      sub: esc(KIND_LABEL[b.kind]) + ' · eingegangen ' + fmtAgo(b.createdAt) + ' · <a href="#kontakt/' + esc(c.id) + '">Kontakt</a>'
    });

    // Contact actions
    var subject = encodeURIComponent('Horse & Mind – ' + KIND_LABEL[b.kind]);
    html += '<div class="actions">' +
      (c.phone ? '<a class="button" href="tel:' + esc(c.phone.replace(/\s/g, '')) + '">' + icon('phone') + 'Anrufen</a>' : '') +
      '<a class="button" href="mailto:' + esc(c.email) + '?subject=' + subject + '">' + icon('mail') + 'E-Mail</a></div>';

    // Status
    var cancelled = b.status === 'abgesagt';
    html += '<section class="box is-raised"><h2>Status</h2>' +
      (cancelled ? '<p>' + pill('abgesagt') + '</p><button type="button" class="button is-text" data-action="status" data-status="neu">Wieder öffnen</button>'
        : '<div class="tabs is-toggle steps" role="group" aria-label="Status">' + PIPELINE.map(function (s) {
          return '<button type="button" data-action="status" data-status="' + s + '" aria-pressed="' + (b.status === s) + '">' + STATUS_LABEL[s] + '</button>';
        }).join('') + '</div><button type="button" class="button is-text is-danger" data-action="status" data-status="abgesagt">Absagen</button>') +
      '</section>';

    // Amount + paid (Zoho «Betrag»)
    if (b.kind === 'pension') html += '<section class="box is-raised"><h2>Monatspreis</h2><p>' + (b.amount ? esc(chf(b.amount)) + ' pro Monat' : 'Nicht erfasst') +
      ' · <a href="#pferd/' + esc(b.horseId) + '">beim Pferd ändern</a></p></section>';
    else html += '<section class="box is-raised"><h2>Betrag</h2><form class="pay" data-form="amount" novalidate>' +
      '<label class="sr" for="f-amount">Betrag in CHF</label><span class="pay-cur" aria-hidden="true">CHF</span>' +
      '<input class="input" id="f-amount" name="amount" inputmode="decimal" autocomplete="off" placeholder="–" value="' + esc(b.amount == null ? '' : b.amount) + '">' +
      '<button class="button is-small" type="submit">Speichern</button></form>' +
      '<div class="pay-state">' + (b.paidAt
        ? '<span class="tag is-success">' + icon('check') + 'Bezahlt ' + esc(fmtAgo(b.paidAt)) + '</span><button type="button" class="button is-text" data-action="paid" data-value="0">Doch nicht bezahlt</button>'
        : (b.amount > 0 ? '<span class="tag is-warning">Offen</span>' : '<span class="is-muted">Kein Betrag erfasst</span>') +
          '<button type="button" class="button is-primary" data-action="paid" data-value="1">' + icon('check') + 'Als bezahlt markieren</button>') + '</div></section>';

    // To-dos for this booking + one-tap follow-up
    html += tasksCard(M.tasks().filter(function (t) { return t.bookingId === b.id; }), b.id,
      '<button type="button" class="button is-text" data-action="followup">' + icon('clock') + 'Nachfassen in 3 Tagen</button>');

    // Request details
    var dl = [];
    if (b.kind === 'camp' || b.kind === 'interest') {
      var camp = M.camp(b.campId);
      dl.push(['Camp', camp ? esc(camp.title) + '<br><span class="is-muted">' + esc(camp.label) + ' · ' + esc(camp.time) + '</span>' : 'Nächstes Camp (noch kein Datum)']);
      dl.push(['Kinder', (b.childIds || []).map(function (kid) {
        var k = M.child(kid);
        if (!k) return '';
        return '<div class="kid"><strong>' + esc(k.name) + '</strong>' + (k.age ? ', ' + esc(k.age) + ' Jahre' : '') +
          (k.notes ? '<div class="message is-warning is-small">' + icon('alert') + esc(k.notes) + '</div>' : '') + '</div>';
      }).join('')]);
      if (b.kind === 'camp') {
        dl.push(['Platz', b.waitlist
          ? 'Warteliste <button type="button" class="button is-text" data-action="waitlist" data-value="0">Platz geben</button>'
          : 'Bestätigt <button type="button" class="button is-text" data-action="waitlist" data-value="1">Auf Warteliste</button>']);
      }
    }
    if (b.kind === 'pension') {
      var ph = horseOf(b.horseId);
      dl.push(['Pferd', ph ? '<a href="#pferd/' + esc(ph.id) + '">' + esc(ph.name) + '</a>' : '–']);
      if (b.box) dl.push(['Box', esc(b.box)]);
      dl.push(['Seit', b.from ? esc(fmtDay(b.from)) + ' ' + b.from.slice(0, 4) : '–']);
      if (b.to) dl.push(['Bis', esc(fmtDay(b.to)) + ' ' + b.to.slice(0, 4)]);
    }
    if (b.kind === 'appointment') {
      var dur = M.minutesOf(b.service);
      dl.push(['Angebot', esc(M.serviceLabel(b.service))]);
      dl.push(['Termin', esc(fmtDay(b.start.slice(0, 10))) + ', ' + esc(b.start.slice(11)) + '–' + esc(addMin(b.start.slice(11), dur))]);
    }
    if (b.kind === 'contact' && b.details && b.details.interest) dl.push(['Interesse', esc(INTEREST_LABEL[b.details.interest] || b.details.interest)]);
    if (b.message) dl.push(['Nachricht', '<p class="msg">' + nl2br(b.message) + '</p>']);
    var d = b.details || {};
    var consent = [d.agb ? 'AGB' : '', d.privacy ? 'Datenschutz' : ''].filter(Boolean);
    if (consent.length) dl.push(['Zugestimmt', consent.join(', ')]);
    Object.keys(d).forEach(function (k) {
      if (['agb', 'privacy', 'interest'].indexOf(k) === -1 && d[k] !== '' && d[k] != null) dl.push([esc(k), esc(d[k])]);
    });
    html += '<section class="box is-raised"><h2>Buchung</h2><dl class="dl">' + dl.map(function (x) { return '<dt>' + x[0] + '</dt><dd>' + x[1] + '</dd>'; }).join('') + '</dl></section>';

    // E-mails sent for this booking (live only)
    var mails = M.mailsOf(b.id);
    if (mails.length) {
      var MAIL_KIND = { 'camp.confirmation': 'Anmeldebestätigung', 'camp.waitlist': 'Warteliste', 'camp.interest': 'Interesse', 'appointment.confirmation': 'Terminbestätigung', 'staff.alert': 'Hinweis ans Team' };
      var MAIL_STATUS = { sent: ['Gesendet', 'is-success', 'check'], pending: ['Wird gesendet', 'is-warning'], sending: ['Wird gesendet', 'is-warning'], failed: ['Fehlgeschlagen', 'is-danger', 'x'] };
      html += '<section class="box is-raised"><h2>E-Mails</h2><ul class="mails">' + mails.map(function (m) {
        var st = MAIL_STATUS[m.status] || [m.status, ''];
        return '<li><span><strong>' + esc(MAIL_KIND[m.kind] || m.kind) + '</strong><span class="is-muted"> an ' + esc(m.to) + (m.sentAt ? ' · ' + esc(fmtAgo(m.sentAt)) : '') + '</span></span>' +
          tag(st[1], st[0], st[2]) +
          (m.status === 'failed' || (m.status === 'pending' && m.attempts > 0) ? ' <button type="button" class="button is-text" data-action="resend" data-id="' + esc(m.id) + '">Erneut senden</button>' : '') + '</li>';
      }).join('') + '</ul></section>';
    }

    // Notes
    var notes = M.notesOf(b.id).slice().reverse();
    html += '<section class="box is-raised"><h2>Notizen</h2>' +
      '<form class="note-form" data-form="note"><label class="sr" for="note-text">Neue Notiz</label>' +
      '<textarea class="textarea" id="note-text" name="text" rows="2" placeholder="Notiz hinzufügen"></textarea><button class="button" type="submit">Speichern</button></form>' +
      (notes.length ? '<ul class="notes">' + notes.map(function (n) {
        return '<li><span class="is-muted">' + fmtAgo(n.createdAt) + '</span><p>' + nl2br(n.text) + '</p></li>';
      }).join('') + '</ul>' : '') + '</section>';
    return html;
  }

  function viewAppointments() {
    var today = M.today();
    var appts = M.data().bookings.filter(function (b) { return b.kind === 'appointment' && b.status !== 'abgesagt'; });
    var upcoming = appts.filter(function (b) { return b.start.slice(0, 10) >= today; }).sort(function (a, b) { return a.start.localeCompare(b.start); });
    var html = header('Kalender', { action: '<a class="button" href="#verfuegbarkeit">' + icon('clock') + 'Verfügbarkeit</a>' });
    if (!upcoming.length) return html + empty('Keine kommenden Termine', 'Online buchbar ist ein Termin nur zu den Zeiten, die unter «Verfügbarkeit» eingetragen sind.', ['#verfuegbarkeit', 'Verfügbarkeit festlegen']);
    var byDay = {};
    upcoming.forEach(function (b) { (byDay[b.start.slice(0, 10)] = byDay[b.start.slice(0, 10)] || []).push(b); });
    Object.keys(byDay).forEach(function (day) {
      html += '<h2 class="section-title">' + esc(fmtDay(day)) + '</h2><div class="box is-raised list">' + byDay[day].map(function (b) {
        var c = M.contact(b.contactId), t = b.start.slice(11);
        return '<a class="row" href="#anfrage/' + esc(b.id) + '"><span class="row-time">' + esc(t) + '<span>' + esc(addMin(t, M.minutesOf(b.service))) + '</span></span>' +
          '<span class="row-main"><strong>' + esc(fullName(c)) + '</strong><span>' + esc(M.serviceLabel(b.service)) + '</span></span>' +
          '<span class="row-side">' + pill(b.status) + '</span></a>';
      }).join('') + '</div>';
    });
    return html;
  }

  var ORDER = [1, 2, 3, 4, 5, 6, 0];
  var draft = null; // availability being edited
  function viewAvailability() {
    if (!draft) draft = JSON.parse(JSON.stringify(M.availability()));
    var html = header('Verfügbarkeit', { back: ['#termine', 'Kalender'], sub: 'Zu diesen Zeiten können Termine online gebucht werden. Gebuchte Zeiten verschwinden automatisch.' });
    html += '<form class="box is-raised" data-form="availability"><h2>Wochenzeiten</h2><div class="week">';
    ORDER.forEach(function (wd) {
      var ranges = draft.hours[wd] || [];
      html += '<div class="wd"><span class="wd-name">' + WD_LONG[wd] + '</span><div class="wd-ranges">' +
        (ranges.length ? ranges.map(function (r, i) {
          return '<span class="range"><label class="sr" for="f-' + wd + '-' + i + '">' + WD_LONG[wd] + ' von</label><input class="input" type="time" id="f-' + wd + '-' + i + '" data-wd="' + wd + '" data-i="' + i + '" data-end="0" value="' + esc(r[0]) + '" step="900">' +
            '<span aria-hidden="true">–</span><label class="sr" for="t-' + wd + '-' + i + '">bis</label><input class="input" type="time" id="t-' + wd + '-' + i + '" data-wd="' + wd + '" data-i="' + i + '" data-end="1" value="' + esc(r[1]) + '" step="900">' +
            '<button type="button" class="button is-icon" data-action="range-del" data-wd="' + wd + '" data-i="' + i + '" aria-label="Zeit entfernen">' + icon('x') + '</button></span>';
        }).join('') : '<span class="is-muted">Nicht verfügbar</span>') +
        '</div><button type="button" class="button is-icon" data-action="range-add" data-wd="' + wd + '" aria-label="Zeit hinzufügen am ' + WD_LONG[wd] + '">' + icon('plus') + '</button></div>';
    });
    html += '</div><h2>Gesperrte Tage</h2><p class="is-muted">Ferien, Kurse oder freie Tage.</p><ul class="blocked">' +
      draft.blocked.slice().sort().map(function (d) {
        return '<li>' + esc(fmtDay(d)) + ' ' + d.slice(0, 4) + '<button type="button" class="button is-icon" data-action="block-del" data-date="' + esc(d) + '" aria-label="Sperre entfernen">' + icon('x') + '</button></li>';
      }).join('') + '</ul>' +
      '<div class="inline"><label class="sr" for="block-date">Tag sperren</label><input class="input" type="date" id="block-date" min="' + M.today() + '"><button type="button" class="button is-small" data-action="block-add">Tag sperren</button></div>' +
      '<div class="form-end"><button class="button is-primary" type="submit">Speichern</button><span class="message is-success is-small" data-saved hidden>Gespeichert</span></div></form>';
    return html;
  }

  function viewCamps() {
    var camps = M.upcomingCamps();
    var interest = M.data().bookings.filter(function (b) { return b.kind === 'interest' && b.status !== 'abgesagt' && b.status !== 'abgeschlossen'; }).length;
    var html = header('Camps');
    if (!camps.length) html += '<p class="a-empty-line">Keine kommenden Camps. Neue Daten in camps.json eintragen.</p>';
    html += '<div class="box is-raised list">' + camps.map(function (c) {
      var taken = M.seatsTaken(c.id), total = M.seatsTotal(c.id);
      var wait = M.data().bookings.filter(function (b) { return b.campId === c.id && b.waitlist && b.status !== 'abgesagt'; }).length;
      return '<a class="row row--camp" href="#camp/' + esc(c.id) + '"><span class="row-main"><strong>' + esc(c.label) + '</strong><span>' + esc(c.title) + ' · ' + esc(c.time) + '</span>' +
        (total != null ? progress(taken, total, taken + ' von ' + total + ' Plätzen belegt') : '') + '</span>' +
        '<span class="row-side"><strong class="seats">' + taken + (total != null ? '/' + total : '') + '</strong><span class="is-muted">' + (wait ? wait + ' auf Warteliste' : 'Kinder') + '</span></span></a>';
    }).join('') + '</div>';
    if (interest) html += '<p class="hint-line">' + interest + (interest === 1 ? ' Familie wartet' : ' Familien warten') + ' auf neue Camp-Daten. <a href="#anfragen" data-filter-link="offen">Ansehen</a></p>';
    return html;
  }

  function viewCamp(id) {
    var c = M.camp(id);
    if (!c) return header('Nicht gefunden', { back: ['#camps', 'Camps'] });
    var list = M.data().bookings.filter(function (b) { return b.kind === 'camp' && b.campId === id && b.status !== 'abgesagt'; });
    var total = M.seatsTotal(id), taken = M.seatsTaken(id);
    var html = header(c.label, {
      back: ['#camps', 'Camps'],
      sub: esc(c.title) + ' · ' + esc(c.time) + (c.price ? ' · CHF ' + esc(c.price) : ''),
      action: '<button type="button" class="button" data-action="camp-csv" data-id="' + esc(id) + '">' + icon('download') + 'Liste</button>'
    });
    html += '<form class="box is-raised inline" data-form="seats"><label for="seats">Plätze</label><input class="input" id="seats" name="seats" type="number" min="0" max="40" value="' + (total == null ? '' : total) + '" inputmode="numeric"><button class="button" type="submit">Speichern</button><span class="is-muted">' + taken + ' belegt</span>' + (total ? progress(taken, total, taken + ' von ' + total + ' Plätzen belegt') : '') + '</form>';
    html += campTeamCard(id);
    html += tasksCard(M.tasks().filter(function (t) { return t.offerId === id; }), id);
    function people(rows) {
      var out = [];
      rows.forEach(function (b) {
        var p = M.contact(b.contactId);
        (b.childIds || []).forEach(function (kid) {
          var k = M.child(kid);
          if (!k) return;
          out.push('<a class="row" href="#anfrage/' + esc(b.id) + '"><span class="row-main"><strong>' + esc(k.name) + (k.age ? ' <span class="is-muted">' + esc(k.age) + ' J.</span>' : '') + '</strong>' +
            '<span>' + esc(fullName(p)) + (p && p.phone ? ' · ' + esc(p.phone) : '') + '</span>' +
            (k.notes ? '<span class="message is-warning is-small">' + icon('alert') + esc(k.notes) + '</span>' : '') + '</span><span class="row-side">' + pill(b.status) + '</span></a>');
        });
      });
      return out.join('');
    }
    var confirmed = list.filter(function (b) { return !b.waitlist; }), waiting = list.filter(function (b) { return b.waitlist; });
    html += '<h2 class="section-title">Teilnehmende</h2>' + (confirmed.length ? '<div class="box is-raised list">' + people(confirmed) + '</div>' : '<p class="a-empty-line">Noch keine Anmeldungen.</p>');
    if (waiting.length) html += '<h2 class="section-title">Warteliste</h2><div class="box is-raised list">' + people(waiting) + '</div>';
    return html;
  }

  /* ---------- Kontakte: full-width table, sortable, column chooser ---------- */
  var contactQuery = '';
  // key, header label, default visible, sort type ('text' | 'num' | 'date'); name is always shown
  var CONTACT_COLS = [
    ['name', 'Name', true, 'text'],
    ['email', 'E-Mail', true, 'text'],
    ['phone', 'Telefon', true, 'text'],
    ['address', 'Adresse', true, 'text'],
    ['kids', 'Kinder', true, 'text'],
    ['bookings', 'Anfragen', true, 'num'],
    ['activity', 'Letzte Aktivität', true, 'date'],
    ['since', 'Kontakt seit', true, 'date']
  ];
  function stored(key, fallback) { try { var v = JSON.parse(localStorage.getItem(key)); return v == null ? fallback : v; } catch (e) { return fallback; } }
  function store(key, v) { try { localStorage.setItem(key, JSON.stringify(v)); } catch (e) {} }
  var contactCols = stored('hm-crm-contact-cols', CONTACT_COLS.filter(function (c) { return c[2]; }).map(function (c) { return c[0]; }));
  // 10 Dec 2026: «Kontakt seit» shown by default – also for people who saved their own column choice before
  if (!stored('hm-crm-since-on', false)) { if (contactCols.indexOf('since') === -1) { contactCols.push('since'); store('hm-crm-contact-cols', contactCols); } store('hm-crm-since-on', true); }
  var contactSort = stored('hm-crm-contact-sort', { key: 'name', dir: 'asc' });
  if (!CONTACT_COLS.some(function (c) { return c[0] === contactSort.key; })) contactSort = { key: 'name', dir: 'asc' };
  // Phones have their own choice (two lines per person), so the one for the computer stays untouched
  var phoneMq = window.matchMedia('(max-width: 899px)'), PHONE_COLS = ['address', 'activity'];
  var contactColsPhone = stored('hm-crm-contact-cols-phone', PHONE_COLS);
  function shownCols() { return phoneMq.matches ? contactColsPhone : contactCols; }
  function setShownCols(v) {
    if (phoneMq.matches) { contactColsPhone = v; store('hm-crm-contact-cols-phone', v); } else { contactCols = v; store('hm-crm-contact-cols', v); }
  }
  function colOn(key) { return key === 'name' || shownCols().indexOf(key) !== -1; }
  var contactOrder = stored('hm-crm-contact-order', []);
  /** All columns in the user's order (new or unknown keys fall back to the default position). */
  function orderedCols() {
    var keys = contactOrder.filter(function (k) { return CONTACT_COLS.some(function (c) { return c[0] === k; }); });
    CONTACT_COLS.forEach(function (c, i) { if (keys.indexOf(c[0]) === -1) keys.splice(Math.min(i, keys.length), 0, c[0]); });
    return keys.map(function (k) { return CONTACT_COLS.filter(function (c) { return c[0] === k; })[0]; });
  }
  function moveCol(key, toIndex) {
    var keys = orderedCols().map(function (c) { return c[0]; }), from = keys.indexOf(key);
    if (from === -1 || toIndex === from) return;
    keys.splice(from, 1); keys.splice(Math.max(0, Math.min(toIndex, keys.length)), 0, key);
    contactOrder = keys; store('hm-crm-contact-order', keys);
  }

  function addressOf(c) { return [c.street, [c.zip, c.city].filter(Boolean).join(' ')].filter(Boolean).join(', '); }

  /** Everything that happened with these contacts as [stamp, icon, text, href, contactId], newest first. */
  function contactEvents(onlyId) {
    var db = M.data(), owner = {}, ev = [];
    db.bookings.forEach(function (b) {
      if (onlyId && b.contactId !== onlyId) return;
      owner[b.id] = b.contactId;
      ev.push([b.createdAt, 'plus', KIND_LABEL[b.kind] + ': ' + summary(b), '#anfrage/' + b.id, b.contactId]);
      if (b.paidAt) ev.push([b.paidAt, 'check', 'Bezahlt' + (b.amount ? ' ' + chf(b.amount) : ''), '#anfrage/' + b.id, b.contactId]);
    });
    (db.notes || []).forEach(function (n) {
      var cid = owner[n.bookingId] || (n.contactId && (!onlyId || n.contactId === onlyId) ? n.contactId : null);
      if (cid) ev.push([n.createdAt, 'edit', 'Notiz: ' + n.text, n.bookingId ? '#anfrage/' + n.bookingId : null, cid]);
    });
    var MAIL = { 'camp.confirmation': 'Anmeldebestätigung', 'camp.waitlist': 'Warteliste', 'camp.interest': 'Interesse', 'appointment.confirmation': 'Terminbestätigung' };
    (db.mails || []).forEach(function (m) {
      if (owner[m.bookingId] && m.kind !== 'staff.alert' && m.sentAt) ev.push([m.sentAt, 'mail', 'E-Mail gesendet: ' + (MAIL[m.kind] || m.kind), '#anfrage/' + m.bookingId, owner[m.bookingId]]);
    });
    M.tasks().forEach(function (t) {
      var cid = (t.contactId && (!onlyId || t.contactId === onlyId) ? t.contactId : null) || owner[t.bookingId];
      if (cid) ev.push([t.doneAt || t.createdAt, t.doneAt ? 'check' : 'clock', (t.doneAt ? 'Erledigt: ' : 'Aufgabe: ') + t.title + (t.doneAt ? '' : ' (bis ' + fmtDay(t.due) + ')'), '#aufgabe/' + t.id, cid]);
    });
    return ev.sort(function (a, b) { return b[0].localeCompare(a[0]); });
  }
  /** contactId → latest event (falls back to "Kontakt erstellt"). */
  function latestActivity() {
    var out = {};
    contactEvents().forEach(function (e) { if (!out[e[4]]) out[e[4]] = e; });
    M.data().contacts.forEach(function (c) { if (!out[c.id] || out[c.id][0] < c.createdAt) out[c.id] = [c.createdAt, 'user', 'Kontakt erfasst', null, c.id]; });
    return out;
  }

  function contactRecords() {
    var latest = latestActivity(), q = contactQuery.trim().toLowerCase();
    return M.data().contacts.map(function (c) {
      var kids = M.childrenOf(c.id).map(function (k) { return k.name; });
      var act = latest[c.id];
      return { c: c, name: fullName(c), email: c.email || '', email2: c.email2 || '', phone: c.phone || '', address: addressOf(c), kids: kids.join(', '),
        bookings: M.bookingsOf(c.id).length, activity: act ? act[0] : '', activityText: act ? act[2] : '', since: c.createdAt || '' };
    }).filter(function (r) {
      return !q || [r.name, r.email, r.email2, r.phone, r.address, r.kids].join(' ').toLowerCase().indexOf(q) !== -1;
    });
  }
  function sortRecords(list) {
    var col = CONTACT_COLS.filter(function (c) { return c[0] === contactSort.key; })[0], k = col[0], dir = contactSort.dir === 'desc' ? -1 : 1;
    return list.sort(function (a, b) {
      var x = a[k], y = b[k];
      var ex = x === '' || x == null, ey = y === '' || y == null;
      if (ex !== ey) return ex ? 1 : -1; // empty values always last
      var r = col[3] === 'num' ? x - y : col[3] === 'date' ? String(x).localeCompare(String(y)) : String(x).localeCompare(String(y), 'de', { sensitivity: 'base', numeric: true });
      return (r || a.name.localeCompare(b.name, 'de')) * (r ? dir : 1);
    });
  }
  function contactCell(key, r) {
    var phone = phoneMq.matches;
    function td(cls, html) { return phone && !html ? '' : '<td class="' + cls + '">' + html + '</td>'; } // phones: no empty gaps in the line
    if (key === 'name') return '<td class="c-name"><span class="c-person">' + avatar(r.name, 'is-small') + '<a href="#kontakt/' + esc(r.c.id) + '">' + esc(r.name) + '</a>' + (r.c.example ? ' <span class="is-muted">Beispiel</span>' : '') + '</span></td>';
    if (key === 'email') return td('c-email', r.email ? '<span>' + esc(r.email) + '</span>' : '');
    if (key === 'phone') return td('c-phone', esc(r.phone));
    if (key === 'address') return td('c-address', esc(phone ? r.c.city || '' : r.address));
    if (key === 'kids') return td('c-kids', esc(r.kids));
    if (key === 'bookings') return td('c-num', r.bookings + '<span class="c-unit"> ' + (r.bookings === 1 ? 'Anfrage' : 'Anfragen') + '</span>');
    if (key === 'activity') return td('c-activity', r.activity ? '<time datetime="' + esc(r.activity) + '">' + esc(fmtAgoYear(r.activity)) + '</time>' + (phone ? '' : '<span>' + esc(r.activityText) + '</span>') : '');
    if (key === 'since') return td('c-since', r.since ? '<span class="c-unit">seit </span><time datetime="' + esc(r.since) + '">' + esc(fmtDate(r.since)) + '</time>' : '');
    return '<td></td>';
  }
  function contactTable() {
    var all = M.data().contacts.length;
    if (!all) return empty('Noch keine Kontakte', 'Kontakte entstehen mit jeder Anmeldung – oder wenn du eine Buchung von Hand erfasst.', ['#neu', 'Buchung erfassen']);
    var list = sortRecords(contactRecords());
    var cols = orderedCols().filter(function (c) { return colOn(c[0]); });
    if (phoneMq.matches) cols.sort(function (a, b) { return (b[0] === 'name') - (a[0] === 'name'); }); // the name is always line 1
    var count = '<p class="is-muted c-count" role="status">' + (list.length === all ? all + (all === 1 ? ' Kontakt' : ' Kontakte') : list.length + ' von ' + all + ' Kontakten') + '</p>';
    if (!list.length) return count + '<p class="a-empty-line">Keine Kontakte gefunden.</p>';
    var head = cols.map(function (c) {
      var on = contactSort.key === c[0];
      return '<th scope="col" class="c-h-' + c[0] + '" data-col="' + c[0] + '"' + (on ? ' aria-sort="' + (contactSort.dir === 'asc' ? 'ascending' : 'descending') + '"' : '') + '>' +
        '<button type="button" class="sort" data-action="contact-sort" data-key="' + c[0] + '">' + esc(c[1]) +
        '<svg class="icon sort-icon" viewBox="0 0 24 24" aria-hidden="true">' + (on ? (contactSort.dir === 'asc' ? '<path d="m6 15 6-6 6 6"/>' : '<path d="m6 9 6 6 6-6"/>') : '<path d="m8 9 4-4 4 4M8 15l4 4 4-4"/>') + '</svg></button></th>';
    }).join('');
    visibleIds = list.map(function (r) { return r.c.id; });
    var selHead = '<th scope="col" class="c-sel"><label class="sel-box"><input type="checkbox" data-sel-all aria-label="Alle ' + list.length + ' angezeigten Kontakte auswählen"></label></th>';
    head = selHead + head;
    return count + '<div class="table-wrap"><table class="table contacts"><caption class="sr">Kontakte, sortiert nach ' +
      esc(CONTACT_COLS.filter(function (c) { return c[0] === contactSort.key; })[0][1]) + (contactSort.dir === 'asc' ? ' aufsteigend' : ' absteigend') + '</caption>' +
      '<thead><tr>' + head + '</tr></thead><tbody>' +
      list.map(function (r) {
        var on = !!contactSel[r.c.id];
        return '<tr' + (on ? ' class="is-selected"' : '') + '><td class="c-sel"><label class="sel-box"><input type="checkbox" data-sel="' + esc(r.c.id) + '"' + (on ? ' checked' : '') + ' aria-label="' + esc(r.name) + ' auswählen"></label></td>' +
          cols.map(function (c) { return contactCell(c[0], r); }).join('') + '</tr>';
      }).join('') + '</tbody></table></div>';
  }
  var PHONE_SORTS = [['name:asc', 'Name A–Z'], ['name:desc', 'Name Z–A'], ['activity:desc', 'Letzte Aktivität'], ['since:desc', 'Neueste Kontakte'], ['bookings:desc', 'Meiste Anfragen'], ['address:asc', 'Adresse']];
  function viewContacts() {
    var html = header('Kontakte', { action: '<button type="button" class="button" data-action="contacts-csv">' + icon('download') + 'CSV</button>' });
    var cur = contactSort.key + ':' + contactSort.dir;
    var sorts = PHONE_SORTS.some(function (o) { return o[0] === cur; }) ? PHONE_SORTS : PHONE_SORTS.concat([[cur, CONTACT_COLS.filter(function (c) { return c[0] === contactSort.key; })[0][1] + (contactSort.dir === 'asc' ? ' ↑' : ' ↓')]]);
    html += '<div class="c-tools"><div class="control has-icon">' + icon('search') + '<label class="sr" for="q">Suchen</label><input class="input" id="q" type="search" placeholder="Name, E-Mail, Telefon, Ort, Kind …" value="' + esc(contactQuery) + '" autocomplete="off"></div>' +
      '<div class="field c-sort-phone"><label class="sr" for="c-sort">Sortieren</label><span class="select"><select id="c-sort" data-contact-sort>' +
      sorts.map(function (o) { return '<option value="' + o[0] + '"' + (o[0] === cur ? ' selected' : '') + '>' + esc(o[1]) + '</option>'; }).join('') + '</select>' + icon('down') + '</span></div>' +
      '<details class="dropdown is-right"><summary class="button">' + icon('columns') + 'Spalten</summary>' +
      '<fieldset class="dropdown-menu col-menu-list"><legend>Spalten anzeigen und ordnen</legend><ol class="col-items" data-col-items>' + colMenuItems() + '</ol>' +
      '<button type="button" class="button is-text" data-action="contact-cols-reset">Standard</button></fieldset></details></div>';
    html += '<div data-contact-list>' + contactTable() + '</div><div class="bulk-bar" data-bulk role="region" aria-label="Auswahl bearbeiten" hidden></div>';
    return html;
  }
  function colMenuItems() {
    var cols = orderedCols(), last = cols.length - 1;
    return cols.map(function (c, i) {
      var k = c[0];
      return '<li class="col-item" data-col="' + k + '"><span class="grip" data-grip aria-hidden="true">' + icon('grip') + '</span>' +
        '<label class="checkbox"><input type="checkbox" data-contact-col="' + k + '"' + (colOn(k) ? ' checked' : '') + (k === 'name' ? ' disabled' : '') + '> ' + esc(c[1]) + '</label>' +
        '<button type="button" class="button is-icon is-small" data-action="contact-col-move" data-key="' + k + '" data-dir="-1" aria-label="' + esc(c[1]) + ' nach vorne"' + (i === 0 ? ' disabled' : '') + '>' + icon('up') + '</button>' +
        '<button type="button" class="button is-icon is-small" data-action="contact-col-move" data-key="' + k + '" data-dir="1" aria-label="' + esc(c[1]) + ' nach hinten"' + (i === last ? ' disabled' : '') + '>' + icon('down') + '</button></li>';
    }).join('');
  }
  function refreshColMenu() { var ol = app.querySelector('[data-col-items]'); if (ol) ol.innerHTML = colMenuItems(); }
  function refreshContacts(focusKey) {
    var box = app.querySelector('[data-contact-list]');
    if (!box) return;
    box.innerHTML = contactTable();
    var sel = app.querySelector('[data-contact-sort]');
    if (sel) sel.value = contactSort.key + ':' + contactSort.dir;
    if (focusKey) { var b = box.querySelector('[data-action="contact-sort"][data-key="' + focusKey + '"]'); if (b) b.focus(); }
    syncSelection(); syncScroll();
  }
  /** Edge shadow and fade only while there is more to scroll to. */
  function syncScroll() {
    var w = app.querySelector('.table-wrap');
    if (!w) return;
    w.classList.toggle('is-scrolled', w.scrollLeft > 0);
    w.classList.toggle('has-more', w.scrollLeft + w.clientWidth < w.scrollWidth - 1);
  }
  app.addEventListener('scroll', syncScroll, true);
  window.addEventListener('resize', syncScroll);
  phoneMq.addEventListener('change', function () { refreshColMenu(); refreshContacts(); });

  /* ---------- Kontakte: bulk edit (selection + action bar + dialog) ---------- */
  var contactSel = {}, visibleIds = [], lastSel = null;
  function selectedIds() { return Object.keys(contactSel).filter(function (id) { return contactSel[id] && M.contact(id); }); }
  /** Checkboxes, header tri-state and the action bar follow contactSel (no table re-render, focus stays). */
  function syncSelection() {
    Object.keys(contactSel).forEach(function (id) { if (!M.contact(id)) delete contactSel[id]; });
    app.querySelectorAll('[data-sel]').forEach(function (i) { var on = !!contactSel[i.getAttribute('data-sel')]; i.checked = on; i.closest('tr').classList.toggle('is-selected', on); });
    var all = app.querySelector('[data-sel-all]'), n = visibleIds.filter(function (id) { return contactSel[id]; }).length;
    if (all) { all.checked = n > 0 && n === visibleIds.length; all.indeterminate = n > 0 && n < visibleIds.length; }
    var bar = app.querySelector('[data-bulk]');
    if (!bar) return;
    var ids = selectedIds(), hiddenSel = ids.length - n;
    bar.hidden = !ids.length;
    if (!ids.length) { bar.innerHTML = ''; return; }
    bar.innerHTML = '<p class="bulk-count" aria-live="polite"><strong>' + ids.length + '</strong> ausgewählt' + (hiddenSel > 0 ? ' <span class="is-muted">(' + hiddenSel + ' ausserhalb der Suche)</span>' : '') + '</p>' +
      '<div class="bulk-actions">' +
      '<button type="button" class="button is-primary" data-bulk-act="mail">' + icon('mail') + 'E-Mail</button>' +
      '<button type="button" class="button is-small" data-bulk-act="rundmail">' + icon('mail') + 'Rundmail</button>' +
      '<button type="button" class="button is-small" data-bulk-act="task">' + icon('clock') + 'Aufgabe</button>' +
      '<button type="button" class="button is-small" data-bulk-act="edit">' + icon('edit') + 'Ändern</button>' +
      '<button type="button" class="button is-small" data-bulk-act="csv">' + icon('download') + 'CSV</button>' +
      '<button type="button" class="button is-small is-danger" data-bulk-act="delete">' + icon('trash') + 'Löschen</button>' +
      '<button type="button" class="button is-icon tooltip is-left" data-bulk-act="clear" aria-label="Auswahl aufheben" data-tooltip="Auswahl aufheben">' + icon('x') + '</button></div>';
  }
  function setSel(ids, on) { ids.forEach(function (id) { if (on) contactSel[id] = true; else delete contactSel[id]; }); syncSelection(); }

  function contactsCSV(ids) {
    var rows = [['Anrede', 'Vorname', 'Nachname', 'E-Mail', 'Zweite E-Mail', 'Mobile', 'Strasse', 'PLZ', 'Ort', 'Kinder', 'Anfragen', 'Kontakt seit', 'Letzte Aktivität', 'Aktivität']];
    var latestAct = latestActivity();
    (ids ? ids.map(M.contact).filter(Boolean) : M.data().contacts).forEach(function (c) {
      var la = latestAct[c.id];
      rows.push([c.salutation || '', c.firstName, c.lastName, c.email, c.email2 || '', c.phone, c.street, c.zip, c.city,
        M.childrenOf(c.id).map(function (k) { return k.name + (k.age ? ' (' + k.age + ')' : ''); }).join(', '),
        M.bookingsOf(c.id).length, c.createdAt.slice(0, 10), la ? la[0].slice(0, 16).replace('T', ' ') : '', la ? la[2] : '']);
    });
    downloadCSV('kontakte-' + (ids ? 'auswahl-' : '') + M.today() + '.csv', rows);
  }
  /* ---------- dialogs: one shell for questions (ask) and for the bulk forms ---------- */
  function newDialog() {
    var d = document.createElement('dialog');
    d.className = 'modal';
    document.body.appendChild(d);
    d.addEventListener('click', function (e) { if (e.target === d || e.target.closest('[data-dlg-close]')) d.close(); });
    return d;
  }
  function dlgShell(title, sub, body, submitLabel, danger) {
    return '<form class="modal-card" novalidate><header class="modal-card-head"><h2 id="dlg-title">' + esc(title) + '</h2>' +
      '<button type="button" class="button is-icon" data-dlg-close aria-label="Schliessen">' + icon('x') + '</button></header>' +
      '<div class="modal-card-body">' + (sub ? '<p' + (body ? ' class="is-muted"' : '') + '>' + sub + '</p>' : '') + (body ? '<div class="form-grid">' + body + '</div>' : '') + formError() + '</div>' +
      '<footer class="modal-card-foot"><button type="button" class="button" data-dlg-close>Abbrechen</button>' +
      '<button class="button ' + (danger ? 'is-danger' : 'is-primary') + '" type="submit">' + esc(submitLabel) + '</button></footer></form>';
  }
  function showDialog(d, html) { d.innerHTML = html; d.setAttribute('aria-labelledby', 'dlg-title'); d.showModal(); }

  /** Ask before something happens. o = { title, body (plain text, blank line = new paragraph), action, danger, careful }.
      Resolves true only when the person confirms. danger = red button; danger and careful start on «Abbrechen». */
  var askDlg = null, askDone = null;
  function ask(o) {
    if (!askDlg) {
      askDlg = newDialog();
      askDlg.addEventListener('submit', function (e) { e.preventDefault(); askEnd(true); });
      askDlg.addEventListener('close', function () { askEnd(false); });
    }
    if (askDone) askEnd(false);
    return new Promise(function (resolve) {
      askDone = resolve;
      showDialog(askDlg, dlgShell(o.title, String(o.body || '').split('\n\n').map(esc).join('</p><p>'), '', o.action, o.danger));
      askDlg.querySelector(o.danger || o.careful ? '.modal-card-foot [data-dlg-close]' : 'button[type=submit]').focus();
    });
  }
  function askEnd(ok) {
    var done = askDone; askDone = null;
    if (askDlg.open) askDlg.close(); // the browser puts the focus back where it was
    if (!done) return;
    if (ok) quietUntil = Date.now() + 400; // the second half of a double click must not hit the page behind
    done(ok);
  }
  var quietUntil = 0;
  document.addEventListener('click', function (e) { if (Date.now() < quietUntil && e.detail > 1) { e.preventDefault(); e.stopPropagation(); } }, true);
  /** ask, then act – does nothing when cancelled */
  function askThen(o, fn) { ask(o).then(function (ok) { if (ok) fn(); }); }

  var bulkDlg = null;
  function bulkDialog(html, onSubmit) {
    if (!bulkDlg) {
      bulkDlg = newDialog();
      bulkDlg.addEventListener('click', function (e) {
        var dd = e.target.closest('[data-action="due-in"]');
        if (dd) { var d = new Date(M.today() + 'T12:00:00Z'); d.setUTCDate(d.getUTCDate() + +dd.getAttribute('data-days')); bulkDlg.querySelector('[name=due]').value = d.toISOString().slice(0, 10); }
      });
      bulkDlg.addEventListener('submit', function (e) { e.preventDefault(); if (bulkDlg._submit) bulkDlg._submit(e.target, values(e.target)); });
      bulkDlg.addEventListener('close', function () { var bar = app.querySelector('[data-bulk] [data-bulk-act]'); if (bar) bar.focus(); });
    }
    showDialog(bulkDlg, html);
    bulkDlg._submit = onSubmit;
    var first = bulkDlg.querySelector('input:not([type=hidden]), select, textarea');
    if (first) first.focus();
  }
  function namesLine(ids) {
    var names = ids.map(function (id) { return fullName(M.contact(id)); });
    return esc(names.slice(0, 6).join(', ') + (names.length > 6 ? ' und ' + (names.length - 6) + ' weitere' : ''));
  }
  /** Run one write per contact, then report; failures stay selected so they can be retried. */
  function runBulk(form, ids, fn, doneText) {
    var btn = form.querySelector('button[type=submit]'), box = form.querySelector('[data-error]');
    busy(btn, true); box.hidden = true;
    M.bulk(ids.map(function (id) { return function () { return fn(id); }; })).then(function (res) {
      var bad = [], ok = 0;
      res.forEach(function (r, i) { if (r.ok) ok++; else bad.push(fullName(M.contact(ids[i])) + ': ' + r.error); });
      contactSel = {};
      ids.forEach(function (id, i) { if (!res[i].ok && M.contact(id)) contactSel[id] = true; });
      render(true);
      if (!bad.length) { bulkDlg.close(); say(doneText(ok)); return; }
      busy(btn, false); btn.textContent = 'Nochmals versuchen';
      box.textContent = (ok ? doneText(ok) + '. ' : '') + 'Nicht geklappt bei ' + bad.length + ': ' + bad.slice(0, 5).join(' · ') + (bad.length > 5 ? ' …' : '');
      box.hidden = false;
      var still = ids.filter(function (id, i) { return !res[i].ok && M.contact(id); });
      ids.length = 0; Array.prototype.push.apply(ids, still);
    });
  }
  function plural(n, one, many) { return n + ' ' + (n === 1 ? one : many); }

  function bulkAction(act) {
    var ids = selectedIds();
    if (act === 'clear') { contactSel = {}; syncSelection(); var q = app.querySelector('#q'); if (q) q.focus(); return; }
    if (!ids.length) return;
    var people = ids.map(function (id) { return M.contact(id); });
    if (act === 'mail') {
      var mails = people.map(function (c) { return c.email; }).filter(Boolean);
      bulkDialog(dlgShell('E-Mail an ' + plural(mails.length, 'Kontakt', 'Kontakte'), 'Die Adressen kommen ins Bcc – so sieht niemand die anderen Empfänger.',
        '<div class="field field--wide"><label for="bulk-mails">Adressen</label><textarea class="textarea" id="bulk-mails" rows="4" readonly>' + esc(mails.join(', ')) + '</textarea></div>' +
        '<p class="field--wide"><button type="button" class="button is-small" data-copy-mails>Adressen kopieren</button> <span class="message is-success is-small" data-copied hidden>Kopiert</span></p>',
        'Im Mailprogramm öffnen'), function () {
        location.href = 'mailto:' + encodeURIComponent(CFG.email || 'info@horseandmind.ch') + '?bcc=' + mails.map(encodeURIComponent).join(',');
        bulkDlg.close();
      });
      bulkDlg.querySelector('[data-copy-mails]').addEventListener('click', function () {
        var ta = bulkDlg.querySelector('#bulk-mails'), ok = bulkDlg.querySelector('[data-copied]');
        (navigator.clipboard ? navigator.clipboard.writeText(ta.value) : Promise.reject()).catch(function () { ta.select(); document.execCommand('copy'); }).then(function () { ok.hidden = false; });
      });
      return;
    }
    if (act === 'rundmail') {
      var drafts = M.mailings().filter(function (m) { return m.status === 'draft'; });
      var opts = drafts.map(function (m) { return ['ml:' + m.id, 'Entwurf: ' + m.subject]; })
        .concat(MAIL_TEMPLATES.map(function (t) { return ['tpl:' + t.key, 'Neu: ' + t.label]; }));
      bulkDialog(dlgShell('Rundmail an ' + plural(ids.length, 'Person', 'Personen'), 'Die Auswahl wird als Empfängerliste der Rundmail gespeichert – Text, Testmail und Versand machst du danach dort.',
        '<div class="field field--wide"><label for="bulk-ml">Rundmail</label><span class="select"><select id="bulk-ml" name="target">' +
        opts.map(function (o) { return '<option value="' + esc(o[0]) + '">' + esc(o[1]) + '</option>'; }).join('') + '</select>' + icon('down') + '</span></div>',
        'Als Empfänger übernehmen'), function (form, v) {
        var tgt = String(v.target || ''), btn = form.querySelector('button[type=submit]');
        var tpl = tgt.indexOf('tpl:') === 0 ? MAIL_TEMPLATES.filter(function (t) { return 'tpl:' + t.key === tgt; })[0] : null;
        var getId = tpl ? M.createMailing({ subject: tpl.subject, preheader: tpl.preheader, body: tpl.body }).then(function (r) { return r.id; }) : Promise.resolve(tgt.slice(3));
        busy(btn, true);
        getId.then(function (mid) {
          return M.updateMailing(mid, { audience: { contactIds: ids } }).then(function () { return mid; });
        }).then(function (mid) {
          bulkDlg.close(); pickState = null; contactSel = {};
          say('Empfänger übernommen: ' + plural(ids.length, 'Person', 'Personen'));
          location.hash = '#rundmail/' + mid + '/empfaenger';
        }, function (e) {
          var box = form.querySelector('[data-error]'); box.textContent = (e && e.userMessage) || 'Etwas ist schiefgelaufen.'; box.hidden = false;
        }).finally(function () { busy(btn, false); });
      });
      return;
    }
    if (act === 'csv') { contactsCSV(ids); return; }
    if (act === 'task') {
      var team = M.team().filter(function (m) { return m.active; }), who = myTeamId();
      bulkDialog(dlgShell('Aufgabe für ' + plural(ids.length, 'Kontakt', 'Kontakte'), 'Je eine Aufgabe pro Kontakt: ' + namesLine(ids),
        field('title', 'Was ist zu tun?', 'Nachfassen', { required: true, wide: true }) +
        '<fieldset class="field field--wide"><legend>Art</legend><div class="tabs is-toggle" role="radiogroup">' +
        ['anruf', 'email', 'aufgabe', 'treffen'].map(function (k) { return '<label><input type="radio" name="type" value="' + k + '"' + (k === 'anruf' ? ' checked' : '') + '><span>' + TYPE_LABEL[k] + '</span></label>'; }).join('') + '</div></fieldset>' +
        field('due', 'Bis wann', M.today(), { type: 'date', required: true }) +
        '<div class="field quick field--wide" role="group" aria-label="Datum schnell wählen">' + [['1', 'Morgen'], ['7', 'In einer Woche']].map(function (q) { return '<button type="button" class="button is-small" data-action="due-in" data-days="' + q[0] + '">' + q[1] + '</button>'; }).join('') + '</div>' +
        '<div class="field field--wide"><label for="f-bulk-who">Wer</label><span class="select"><select id="f-bulk-who" name="assigneeId"><option value="">Niemand bestimmt</option>' +
        team.map(function (m) { return '<option value="' + esc(m.id) + '"' + (who === m.id ? ' selected' : '') + '>' + esc(m.name + (m.role ? ' · ' + m.role : '')) + '</option>'; }).join('') + '</select>' + icon('down') + '</span></div>' +
        field('notes', 'Notiz', '', { textarea: true, wide: true }),
        plural(ids.length, 'Aufgabe', 'Aufgaben') + ' erstellen'), function (form, v) {
        var box = form.querySelector('[data-error]');
        if (!v.title.trim() || !v.due) { box.textContent = 'Bitte Titel und Datum ausfüllen.'; box.hidden = false; return; }
        runBulk(form, ids, function (id) { return M.createTask({ title: v.title.trim(), type: v.type || 'aufgabe', due: v.due, contactId: id, assigneeId: v.assigneeId || null, notes: v.notes || '' }); },
          function (n) { return plural(n, 'Aufgabe', 'Aufgaben') + ' erstellt'; });
      });
      return;
    }
    if (act === 'edit') {
      bulkDialog(dlgShell(plural(ids.length, 'Kontakt', 'Kontakte') + ' ändern', 'Nur ausgefüllte Felder werden übernommen – der Rest bleibt, wie er ist. Betrifft: ' + namesLine(ids),
        '<div class="field field--wide"><label for="f-bulk-sal">Anrede</label><span class="select"><select id="f-bulk-sal" name="salutation"><option value="__keep">– nicht ändern –</option>' +
        [['Frau', 'Frau'], ['Herr', 'Herr'], ['Familie', 'Familie'], ['', 'Keine Anrede']].map(function (o) { return '<option value="' + o[0] + '">' + o[1] + '</option>'; }).join('') + '</select>' + icon('down') + '</span></div>' +
        field('street', 'Strasse', '', { wide: true }) + field('zip', 'PLZ', '', { inputmode: 'numeric' }) + field('city', 'Ort', ''),
        'Übernehmen'), function (form, v) {
        var f = {};
        if (v.salutation !== '__keep') f.salutation = v.salutation;
        ['street', 'zip', 'city'].forEach(function (k) { if (v[k].trim()) f[k] = v[k].trim(); });
        var box = form.querySelector('[data-error]');
        if (!Object.keys(f).length) { box.textContent = 'Nichts zu ändern – bitte mindestens ein Feld ausfüllen.'; box.hidden = false; return; }
        runBulk(form, ids, function (id) { return M.updateContact(id, f); }, function (n) { return plural(n, 'Kontakt', 'Kontakte') + ' geändert'; });
      });
      return;
    }
    if (act === 'delete') {
      var nb = ids.reduce(function (n, id) { return n + M.bookingsOf(id).length; }, 0);
      var nk = ids.reduce(function (n, id) { return n + M.childrenOf(id).length; }, 0);
      bulkDialog(dlgShell(plural(ids.length, 'Kontakt', 'Kontakte') + ' löschen',
        namesLine(ids) + '<br>Mitgelöscht werden auch ' + plural(nb, 'Buchung', 'Buchungen') + ', ' + plural(nk, 'Kind', 'Kinder') + ' sowie alle Notizen und Aufgaben dazu. Das lässt sich nicht rückgängig machen.',
        field('confirm', 'Zur Bestätigung die Anzahl eingeben: ' + ids.length, '', { inputmode: 'numeric', wide: true }),
        'Endgültig löschen', true), function (form, v) {
        var box = form.querySelector('[data-error]');
        if (String(v.confirm).trim() !== String(ids.length)) { box.textContent = 'Bitte gib ' + ids.length + ' ein, um das Löschen zu bestätigen.'; box.hidden = false; return; }
        // the API wants each contact's e-mail as confirmation – the typed count stands in for all of them
        runBulk(form, ids, function (id) { var c = M.contact(id); return M.deleteContact(id, c ? c.email : ''); }, function (n) { return plural(n, 'Kontakt', 'Kontakte') + ' gelöscht'; });
      });
    }
  }

  /* ---------- contact detail: every field edits in place ---------- */
  var ie = null; // open inline editor: { kind: 'contact'|'child', id, key }
  var ieSaved = null; // row that was just saved (brief highlight), same shape
  var SALUTATIONS = [['', '–'], ['Frau', 'Frau'], ['Herr', 'Herr'], ['Familie', 'Familie']];
  /** Field groups that edit together. inputs: [name, label, opts] */
  var CONTACT_IE = [
    { key: 'name', label: 'Name', inputs: [['salutation', 'Anrede', { select: SALUTATIONS }], ['firstName', 'Vorname', { autocomplete: 'off' }], ['lastName', 'Nachname', {}]],
      show: function (c) { return (c.salutation ? '<span class="is-muted">' + esc(c.salutation) + '</span> ' : '') + esc(fullName(c)); } },
    { key: 'email', label: 'E-Mail', inputs: [['email', 'E-Mail', { type: 'email', inputmode: 'email' }]],
      show: function (c) { return c.email ? '<a href="mailto:' + esc(c.email) + '">' + esc(c.email) + '</a>' : ''; } },
    { key: 'email2', label: 'Zweite E-Mail', inputs: [['email2', 'Zweite E-Mail', { type: 'email', inputmode: 'email' }]],
      show: function (c) { return c.email2 ? '<a href="mailto:' + esc(c.email2) + '">' + esc(c.email2) + '</a> <span class="is-muted">(keine Rundmails)</span>' : ''; } },
    { key: 'phone', label: 'Mobile', inputs: [['phone', 'Mobile', { type: 'tel', inputmode: 'tel' }]],
      show: function (c) { return c.phone ? '<a href="tel:' + esc(c.phone.replace(/\s/g, '')) + '">' + esc(c.phone) + '</a>' : ''; } },
    { key: 'address', label: 'Adresse', inputs: [['street', 'Strasse', { wide: true }], ['zip', 'PLZ', { inputmode: 'numeric', short: true }], ['city', 'Ort', {}]],
      show: function (c) {
        var town = [c.zip, c.city].filter(Boolean).join(' ');
        return c.street || town ? esc(c.street || '') + (c.street && town ? '<br>' : '') + esc(town) : '';
      } }
  ];
  var CHILD_IE = { key: 'child', inputs: [['name', 'Name', {}], ['age', 'Alter', { type: 'number', inputmode: 'numeric', min: 0, max: 25, short: true }], ['notes', 'Hinweise (Allergien, Gesundheit …)', { textarea: true, wide: true }]] };
  function ieIs(slot, kind, id, key) { return !!slot && slot.kind === kind && slot.id === id && slot.key === key; }

  function ieInput(inp, value, uid) {
    var name = inp[0], label = inp[1], o = inp[2], id = 'ie-' + uid + '-' + name;
    var ctl = o.select ? '<span class="select"><select id="' + id + '" name="' + name + '">' + o.select.map(function (s) { return '<option value="' + s[0] + '"' + ((value || '') === s[0] ? ' selected' : '') + '>' + s[1] + '</option>'; }).join('') + '</select>' + icon('down') + '</span>'
      : o.textarea ? '<textarea class="textarea" id="' + id + '" name="' + name + '" rows="2">' + esc(value || '') + '</textarea>'
      : '<input class="input" id="' + id + '" name="' + name + '" type="' + (o.type || 'text') + '" value="' + esc(value == null ? '' : value) + '" autocomplete="off"' +
        (o.inputmode ? ' inputmode="' + o.inputmode + '"' : '') + (o.min != null ? ' min="' + o.min + '" max="' + o.max + '"' : '') + '>';
    return '<div class="field' + (o.wide ? ' ie-wide' : '') + (o.short ? ' ie-short' : '') + '"><label for="' + id + '">' + esc(label) + '</label>' + ctl + '</div>';
  }
  function ieForm(kind, id, group, rec) {
    var uid = (kind + '-' + id + '-' + group.key).replace(/[^a-z0-9-]/gi, '');
    var one = group.inputs.length === 1;
    return '<form class="ie-form' + (one ? ' ie-form--one' : '') + '" data-form="ie" data-kind="' + kind + '" data-id="' + esc(id) + '" data-key="' + group.key + '" novalidate>' +
      '<div class="ie-fields">' + group.inputs.map(function (inp) {
        var html = ieInput(inp, rec[inp[0]], uid);
        return one ? html.replace('<label', '<label class="sr"') : html;
      }).join('') + '</div>' + formError() +
      '<div class="ie-end"><button class="button" type="submit">' + icon('check') + 'Speichern</button>' +
      '<button class="button" type="button" data-action="ie-cancel">Abbrechen</button><span class="ie-hint is-muted">Esc bricht ab</span></div></form>';
  }
  /** One editable row: label, value (links stay clickable) and a pencil button; empty values offer «Hinzufügen». */
  function ieRow(kind, id, group, rec, label, valueHtml) {
    var attrs = ' data-ie-kind="' + kind + '" data-ie-id="' + esc(id) + '" data-ie-key="' + group.key + '"';
    if (ieIs(ie, kind, id, group.key)) {
      return '<div class="ie is-editing"' + attrs + '><dt' + (kind === 'child' ? ' class="sr"' : '') + '>' + esc(label) + '</dt><dd>' + ieForm(kind, id, group, rec) + '</dd></div>';
    }
    var flash = ieIs(ieSaved, kind, id, group.key) ? ' is-saved' : '';
    return '<div class="ie' + flash + (kind === 'child' ? ' ie--kid' : '') + '"' + attrs + '><dt>' + esc(label) + '</dt><dd>' +
      (valueHtml ? '<span class="ie-val">' + valueHtml + '</span>' +
        '<button type="button" class="ie-edit" data-action="ie-open" aria-label="' + esc(label) + ' bearbeiten">' + icon('edit') + '</button>'
        : '<button type="button" class="ie-add" data-action="ie-open">' + icon('plus') + esc(label) + ' hinzufügen</button>') +
      '</dd></div>';
  }
  function kidRow(k) {
    var val = '<strong>' + esc(k.name) + '</strong>' + (k.age != null && k.age !== '' ? '<span class="is-muted">, ' + esc(k.age) + ' Jahre</span>' : '') +
      (k.notes ? '<span class="message is-warning is-small">' + icon('alert') + esc(k.notes) + '</span>' : '');
    return ieRow('child', k.id, CHILD_IE, k, k.name, val);
  }

  function viewContact(id) {
    var c = M.contact(id);
    if (!c) return header('Nicht gefunden', { back: ['#kontakte', 'Kontakte'] });
    var all = M.bookingsOf(c.id);
    var sum = all.filter(function (b) { return b.status !== 'abgesagt' && b.kind !== 'pension' && b.amount > 0; }).reduce(function (n, b) { return n + b.amount; }, 0);
    var pensionMonthly = all.filter(function (b) { return b.kind === 'pension' && b.status === 'gebucht' && b.amount > 0; }).reduce(function (n, b) { return n + b.amount; }, 0);
    var open = all.filter(isOpenPayment).reduce(function (n, b) { return n + b.amount; }, 0);
    var ev = contactEvents(c.id), last = ev[0];
    var html = header(fullName(c), { back: ['#kontakte', 'Kontakte'], avatar: true,
      sub: esc((c.salutation ? c.salutation + ' · ' : '') + 'Kontakt seit ' + fmtDate(c.createdAt)) + (c.example ? ' · Beispiel' : '') });
    html += '<div class="actions">' + (c.phone ? '<a class="button is-primary" href="tel:' + esc(c.phone.replace(/\s/g, '')) + '">' + icon('phone') + 'Anrufen</a>' : '') +
      (c.email ? '<a class="button' + (c.phone ? '' : ' is-primary') + '" href="mailto:' + esc(c.email) + '">' + icon('mail') + 'E-Mail</a>' : '') +
      '<a class="button" href="#neu/' + esc(c.id) + '">' + icon('plus') + 'Buchung</a></div>';

    // Key figures
    var kpis = [['Buchungen', String(all.length)], ['Umsatz', sum ? chf(sum) : '–']];
    if (open) kpis.push(['Offen', chf(open), 'warn']);
    if (pensionMonthly) kpis.push(['Pension', chf(pensionMonthly) + '/Mt.']);
    kpis.push(['Letzte Aktivität', last ? fmtAgo(last[0]) : fmtAgo(c.createdAt)]);
    html += '<dl class="kpis">' + kpis.map(function (k) { return '<div class="kpi' + (k[2] ? ' kpi--' + k[2] : '') + '"><dt>' + esc(k[0]) + '</dt><dd>' + esc(k[1]) + '</dd></div>'; }).join('') + '</dl>';

    // Left: who the person is (editable in place). Right: what happens with them.
    var side = '<section class="box is-raised c-profile"><h2>Angaben</h2><dl class="ie-list">' +
      CONTACT_IE.map(function (g) { return ieRow('contact', c.id, g, c, g.label, g.show(c)); }).join('') + '</dl>' +
      '<label class="checkbox"><input type="checkbox" data-nomail="' + esc(c.id) + '"' + (c.noMail ? ' checked' : '') + '> Keine Rundmails (abgemeldet)</label></section>';
    var kids = M.childrenOf(c.id);
    if (kids.length) side += '<section class="box is-raised c-kids"><h2>Kinder</h2><dl class="ie-list ie-list--kids">' + kids.map(kidRow).join('') + '</dl></section>';
    var owned = (M.horses ? M.horses() : []).filter(function (h) { return h.ownerId === c.id; });
    if (owned.length) side += '<section class="box is-raised"><div class="box-head"><h2>Pferde</h2><a class="button is-small" href="#pferd-neu/' + esc(c.id) + '">' + icon('plus') + 'Pferd</a></div><div class="box is-raised list">' + owned.map(horseRow).join('') + '</div></section>';
    side += '<p class="danger-line"><a class="button is-text" href="#kontakt-zusammenfuehren/' + esc(c.id) + '">Duplikat? Mit anderem Kontakt zusammenführen</a>' +
      '<a class="button is-text is-danger" href="#kontakt-loeschen/' + esc(c.id) + '">' + icon('trash') + 'Kontakt löschen</a></p>';

    var bookings = all.slice().sort(function (a, b) { return b.createdAt.localeCompare(a.createdAt); });
    var main = tasksCard(M.tasks().filter(function (t) { return t.contactId === c.id; }), c.id) +
      '<section class="c-block"><h2 class="section-title">Buchungen</h2>' + (bookings.length ? '<div class="box is-raised list">' + bookings.map(function (b) { return row(b, { title: KIND_LABEL[b.kind] }); }).join('') + '</div>'
        : '<p class="a-empty-line">Noch keine Buchungen. <a href="#neu/' + esc(c.id) + '">Buchung erfassen</a></p>') + '</section>' +
      timeline(c);
    return html + '<div class="c-detail"><div class="c-side">' + side + '</div><div class="c-main">' + main + '</div></div>';
  }

  /** Everything that happened with this person, newest first (Zoho «Zeitlinie»). */
  function timeline(c) {
    var ev = contactEvents(c.id);
    if (!ev.length) return '';
    return '<section class="c-block"><h2 class="section-title">Zeitlinie</h2><ol class="timeline">' + ev.slice(0, 40).map(function (e) {
      var text = '<span class="tl-text">' + esc(e[2]) + '</span>';
      return '<li><span class="tl-icon">' + icon(e[1]) + '</span><span class="tl-body">' + (e[3] ? '<a href="' + e[3] + '">' + text + '</a>' : text) +
        '<span class="is-muted">' + esc(fmtAgo(e[0])) + '</span></span></li>';
    }).join('') + '</ol></section>';
  }

  function field(name, label, value, opts) {
    opts = opts || {};
    var id = 'f-' + name.replace(/[^a-z0-9]/gi, '-');
    return '<div class="field' + (opts.wide ? ' field--wide' : '') + '"><label for="' + id + '">' + esc(label) + (opts.required ? ' <span class="req" aria-hidden="true">*</span>' : '') + '</label>' +
      (opts.textarea ? '<textarea class="textarea" id="' + id + '" name="' + esc(name) + '" rows="' + (opts.rows || 3) + '">' + esc(value) + '</textarea>'
        : '<input class="input" id="' + id + '" name="' + esc(name) + '" type="' + (opts.type || 'text') + '" value="' + esc(value == null ? '' : value) + '"' +
          (opts.required ? ' required' : '') + (opts.autocomplete ? ' autocomplete="' + opts.autocomplete + '"' : ' autocomplete="off"') +
          (opts.inputmode ? ' inputmode="' + opts.inputmode + '"' : '') + (opts.min != null ? ' min="' + opts.min + '"' : '') + (opts.max != null ? ' max="' + opts.max + '"' : '') + '>') + '</div>';
  }
  function salutationField(value) {
    return '<div class="field field--wide"><label for="f-salutation">Anrede</label><span class="select"><select id="f-salutation" name="salutation">' +
      SALUTATIONS.map(function (o) { return '<option value="' + o[0] + '"' + ((value || '') === o[0] ? ' selected' : '') + '>' + o[1] + '</option>'; }).join('') + '</select>' + icon('down') + '</span></div>';
  }
  function formError() { return '<p class="message is-danger" role="alert" data-error hidden></p>'; }
  /* Merge a duplicate into another contact (the one that stays). */
  var mergeQuery = '';
  function mergeCandidates(c) {
    var q = mergeQuery.trim().toLowerCase(), ln = (c.lastName || '').toLowerCase(), fn = (c.firstName || '').toLowerCase(), ph = (c.phone || '').replace(/\D/g, '').slice(-9);
    return M.data().contacts.filter(function (x) {
      if (x.id === c.id) return false;
      if (q) return [fullName(x), x.email, x.email2 || '', x.phone, x.city].join(' ').toLowerCase().indexOf(q) !== -1;
      return (ln && (x.lastName || '').toLowerCase() === ln && (x.firstName || '').toLowerCase().slice(0, 3) === fn.slice(0, 3)) || (ph.length === 9 && (x.phone || '').replace(/\D/g, '').slice(-9) === ph);
    }).slice(0, 20);
  }
  function mergeOptions(c) {
    var list = mergeCandidates(c);
    if (!list.length) return '<p class="is-muted">' + (mergeQuery ? 'Kein Kontakt gefunden.' : 'Kein ähnlicher Kontakt gefunden – suche nach Name oder E-Mail.') + '</p>';
    return '<div class="box is-raised list">' + list.map(function (x) {
      return '<label class="row"><input type="radio" name="into" value="' + esc(x.id) + '"><span class="row-main"><strong>' + esc(fullName(x)) + '</strong><span>' +
        esc([x.email, x.email2, x.phone, x.city].filter(Boolean).join(' · ')) + ' · ' + plural(M.bookingsOf(x.id).length, 'Buchung', 'Buchungen') + '</span></span></label>';
    }).join('') + '</div>';
  }
  function viewContactMerge(id) {
    var c = M.contact(id);
    if (!c) return header('Nicht gefunden', { back: ['#kontakte', 'Kontakte'] });
    var n = M.bookingsOf(id).length, kids = M.childrenOf(id).length;
    return header('Kontakt zusammenführen', { back: ['#kontakt/' + id, fullName(c)], sub: 'Für doppelte Einträge derselben Person.' }) +
      '<form class="box is-raised" data-form="contact-merge" data-id="' + esc(id) + '" novalidate>' +
      '<div class="message is-warning">' + icon('alert') + '<p><strong>' + esc(fullName(c)) + '</strong> · ' + esc(c.email) + ' wird in den Kontakt übernommen, den du hier wählst – mit ' + plural(n, 'Buchung', 'Buchungen') + ', ' +
      (kids === 1 ? '1 Kind' : kids + ' Kindern') + ', Notizen und Aufgaben. Kinder mit gleichem Namen werden eins. Danach ist dieser Eintrag weg.</p></div>' +
      '<p class="is-muted">Die E-Mail ' + esc(c.email) + ' wird nicht übernommen. Falls sie noch gebraucht wird: beim gewählten Kontakt als «Zweite E-Mail» eintragen.</p>' +
      '<div class="field field--wide"><label for="f-merge-q">Kontakt suchen (Name, E-Mail, Ort)</label><input class="input" id="f-merge-q" type="search" value="' + esc(mergeQuery) + '" data-merge-search autocomplete="off"></div>' +
      '<fieldset class="field field--wide"><legend data-merge-legend>' + (mergeQuery ? 'Treffer' : 'Ähnliche Kontakte') + '</legend><div data-merge-list>' + mergeOptions(c) + '</div></fieldset>' +
      formError() + '<div class="form-end"><button class="button is-primary" type="submit">Zusammenführen</button><a class="button" href="#kontakt/' + esc(id) + '">Abbrechen</a></div></form>';
  }
  function viewContactDelete(id) {
    var c = M.contact(id);
    if (!c) return header('Nicht gefunden', { back: ['#kontakte', 'Kontakte'] });
    var n = M.bookingsOf(id).length, kids = M.childrenOf(id).length;
    return header('Kontakt löschen', { back: ['#kontakt/' + id, fullName(c)] }) +
      '<form class="box is-raised" data-form="contact-delete" data-id="' + esc(id) + '" novalidate>' +
      '<div class="message is-warning">' + icon('alert') + '<p><strong>' + esc(fullName(c)) + '</strong> wird endgültig gelöscht – mit ' + (kids === 1 ? '1 Kind' : kids + ' Kindern') + ', ' + (n === 1 ? '1 Anfrage' : n + ' Anfragen') +
      ', allen Notizen und E-Mails. Das lässt sich nicht rückgängig machen.</p></div>' +
      '<p class="is-muted">Für Löschanfragen nach Datenschutzgesetz. Rechnungen in bexio sind davon nicht betroffen.</p>' +
      field('confirm', 'Zur Bestätigung die E-Mail-Adresse eingeben: ' + c.email, '', { type: 'email', inputmode: 'email', wide: true }) +
      formError() + '<div class="form-end"><button class="button is-danger" type="submit">' + icon('trash') + 'Endgültig löschen</button><a class="button" href="#kontakt/' + esc(id) + '">Abbrechen</a></div></form>';
  }

  var SERVICES = [['erstgespraech', 'Erstgespräch'], ['coaching', 'Coaching'], ['reitpaedagogik', 'Reitpädagogik']];
  var newKind = 'camp';
  function viewNewBooking(contactId) {
    var c = contactId ? M.contact(contactId) : null;
    var camps = M.upcomingCamps();
    var html = header('Buchung erfassen', { back: c ? ['#kontakt/' + c.id, fullName(c)] : ['#anfragen', 'Buchungen'], sub: 'Für Buchungen per Telefon, WhatsApp oder vor Ort.' });
    html += '<form class="box is-raised form-grid" data-form="booking-new" data-contact="' + esc(c ? c.id : '') + '" novalidate>';
    html += '<fieldset class="field field--wide"><legend>Was wurde gebucht?</legend><div class="tabs is-toggle" role="radiogroup">' +
      [['camp', 'Camp'], ['interest', 'Camp-Interesse'], ['appointment', 'Termin']].map(function (k) {
        return '<label><input type="radio" name="kind" value="' + k[0] + '"' + (newKind === k[0] ? ' checked' : '') + '><span>' + k[1] + '</span></label>';
      }).join('') + '</div></fieldset>';
    if (c) html += '<p class="field field--wide">Kontakt: <strong>' + esc(fullName(c)) + '</strong> · ' + esc(c.email) + '</p>';
    else html += salutationField('') + field('firstName', 'Vorname', '', { required: true }) + field('lastName', 'Nachname', '', { required: true }) +
      field('email', 'E-Mail', '', { type: 'email', required: true, inputmode: 'email' }) + field('phone', 'Mobile', '', { type: 'tel', inputmode: 'tel' });
    if (newKind === 'camp') {
      html += '<div class="field field--wide"><label for="f-offer">Camp</label><span class="select"><select id="f-offer" name="offer" required>' +
        (camps.length ? camps.map(function (k) { return '<option value="' + esc(k.id) + '">' + esc(k.title + ' · ' + k.label) + '</option>'; }).join('') : '<option value="">Keine kommenden Camps</option>') + '</select>' + icon('down') + '</span></div>';
    }
    if (newKind === 'appointment') {
      html += '<div class="field"><label for="f-service">Angebot</label><span class="select"><select id="f-service" name="service">' + SERVICES.map(function (sv) { return '<option value="' + sv[0] + '">' + sv[1] + '</option>'; }).join('') + '</select>' + icon('down') + '</span></div>' +
        field('day', 'Datum', '', { type: 'date', required: true }) + field('time', 'Zeit', '', { type: 'time', required: true });
    }
    if (newKind !== 'appointment') {
      var known = c ? M.childrenOf(c.id) : [];
      for (var i = 0; i < Math.max(2, known.length); i++) {
        var k = known[i] || {};
        html += '<div class="kid-row field--wide">' + field('kid' + i + 'name', 'Kind ' + (i + 1) + ' – Name', k.name || '') + field('kid' + i + 'age', 'Alter', k.age == null ? '' : k.age, { type: 'number', inputmode: 'numeric', min: 0, max: 25 }) + '</div>';
      }
    }
    html += field('amount', newKind === 'camp' ? 'Betrag CHF (leer = Camp-Preis × Kinder)' : 'Betrag CHF (optional)', '', { inputmode: 'decimal', wide: true });
    html += field('message', 'Notiz zur Buchung', '', { textarea: true, wide: true });
    if (LIVE) html += '<label class="checkbox field--wide"><input type="checkbox" name="sendMail"> Bestätigung per E-Mail an die Familie senden</label>';
    html += formError() + '<div class="form-end"><button class="button is-primary" type="submit">Buchung speichern</button></div></form>';
    return html;
  }

  function viewAccount() {
    var me = (M.me && M.me()) || {};
    var u = me.user || {};
    var others = M.users().filter(function (x) { return x.id !== u.id; });
    var html = header('Konto & Zugänge', { sub: esc(u.name || '') + ' · ' + esc(u.email || '') + (me.recoveryCodesLeft != null ? ' · ' + me.recoveryCodesLeft + ' Wiederherstellungscodes übrig' : '') });
    // Zugänge: who can log in, open invitations, invite someone
    var invites = M.invitations ? M.invitations() : [];
    html += '<section class="box is-raised"><h2>Zugänge</h2><ul class="people">' + M.users().map(function (x) {
      return '<li><span><strong>' + esc(x.name) + (x.id === u.id ? ' <span class="is-muted">(du)</span>' : '') + '</strong><span class="is-muted">' + esc(x.email) + '</span></span>' +
        '<span class="is-muted">' + (x.has2fa ? 'Zwei-Faktor aktiv' : '<span class="tag is-warning">Zwei-Faktor fehlt</span>') + (x.lastLoginAt ? ' · zuletzt ' + esc(fmtAgo(x.lastLoginAt)) : '') + '</span></li>';
    }).join('') + invites.map(function (i) {
      return '<li><span><strong>' + esc(i.name) + '</strong><span class="is-muted">' + esc(i.email) + '</span></span>' +
        '<span>' + (i.expired ? '<span class="tag is-danger">Einladung abgelaufen</span>' : '<span class="tag is-warning">Eingeladen · bis ' + esc(fmtDay(i.expiresAt.slice(0, 10))) + '</span>') +
        ' <button type="button" class="button is-text" data-action="invite-resend" data-id="' + esc(i.id) + '">Neu senden</button>' +
        ' <button type="button" class="button is-text is-danger" data-action="invite-revoke" data-id="' + esc(i.id) + '">Zurückziehen</button></span></li>';
    }).join('') + '</ul>' +
      '<form class="form-grid" data-form="invite" novalidate><h2 class="field--wide">Person einladen</h2>' +
      '<p class="field--wide is-muted">Die Person bekommt eine E-Mail mit einem persönlichen Link (7 Tage gültig) und richtet damit Passwort und Zwei-Faktor-Anmeldung selbst ein.</p>' +
      field('inviteName', 'Name', '', { required: true, autocomplete: 'off' }) + field('inviteEmail', 'E-Mail', '', { type: 'email', inputmode: 'email', required: true }) +
      formError() + '<div class="form-end"><button class="button" type="submit">' + icon('mail') + 'Einladen</button></div>' +
      '<div class="invite-link field--wide" data-invite-link hidden></div></form></section>';
    html += '<form class="box is-raised form-grid" data-form="password" novalidate><h2>Passwort ändern</h2>' +
      field('password', 'Aktuelles Passwort', '', { type: 'password', autocomplete: 'current-password', required: true }) +
      field('code', 'Code aus der App', '', { inputmode: 'numeric', autocomplete: 'one-time-code', required: true }) +
      field('newPassword', 'Neues Passwort (mind. 12 Zeichen)', '', { type: 'password', autocomplete: 'new-password', required: true, wide: true }) +
      formError() + '<div class="form-end"><button class="button" type="submit">Passwort ändern</button><span class="message is-success is-small" data-saved hidden>Gespeichert – andere Geräte sind abgemeldet</span></div></form>';
    others.forEach(function (o) {
      html += '<form class="box is-raised form-grid" data-form="reset2fa" data-id="' + esc(o.id) + '" novalidate><h2>' + esc(o.name) + ': Zwei-Faktor zurücksetzen</h2>' +
        '<p class="field--wide is-muted">Wenn ' + esc(o.name) + ' das Handy verloren hat: zurücksetzen, dann richtet ' + esc(o.name) + ' die App beim nächsten Login neu ein. Bestätige mit deinem eigenen Passwort und Code.</p>' +
        field('password', 'Dein Passwort', '', { type: 'password', autocomplete: 'current-password', required: true }) +
        field('code', 'Dein Code aus der App', '', { inputmode: 'numeric', autocomplete: 'one-time-code', required: true }) +
        formError() + '<div class="form-end"><button class="button" type="submit">Zurücksetzen</button><span class="message is-success is-small" data-saved hidden></span></div></form>';
    });
    html += '<section class="box is-raised"><div class="box-head"><h2>Daten aus Zoho</h2><a class="button is-small" href="#import">Zum Import</a></div><p class="is-muted">Kontakte und Abschlüsse einmalig übernehmen – mit Probelauf vorher.</p></section>';
    html += '<p><button type="button" class="button" data-action="logout">' + icon('logout') + 'Abmelden</button></p>';
    return html;
  }

  /** When the invitation mail could not be sent: show the link once, to pass on by hand. */
  function showInviteLink(form, r, email) {
    var box = form.querySelector('[data-invite-link]');
    if (r && r.sent) { say('Einladung an ' + email + ' gesendet'); return; }
    box.innerHTML = '<p><strong>Die E-Mail konnte nicht gesendet werden.</strong> Schick diesen Link selbst an ' + esc(email) + ' – er gilt einmal und 7 Tage:</p>' +
      '<p class="key">' + esc(r.link) + '</p><button type="button" class="button is-small" data-action="copy-link">Link kopieren</button>';
    box.hidden = false;
  }


  /* ---------- to-dos (crm-structure step 1) ---------- */
  var TYPE_LABEL = { anruf: 'Anruf', email: 'E-Mail', aufgabe: 'Aufgabe', treffen: 'Treffen' };
  function teamName(id) { var m = M.team().filter(function (x) { return x.id === id; })[0]; return m ? m.name : ''; }
  function myTeamId() {
    var me = (M.me && M.me()) || {}, uid = me.user && me.user.id;
    var m = M.team().filter(function (x) { return x.userId === uid; })[0];
    return m ? m.id : '';
  }
  function openTasks() { return M.tasks().filter(function (t) { return !t.doneAt; }); }
  function dueInfo(t) {
    var diff = dayDiff(t.due, M.today()), time = t.time ? ', ' + t.time : '';
    if (diff < 0) return ['over', 'Überfällig · ' + fmtDay(t.due)];
    if (diff === 0) return ['today', 'Heute' + time];
    if (diff === 1) return ['soon', 'Morgen' + time];
    return ['later', fmtDay(t.due) + time];
  }
  function taskContext(t) {
    if (t.bookingId) { var b = M.booking(t.bookingId); if (b) return fullName(M.contact(b.contactId)) + ' · ' + KIND_LABEL[b.kind]; }
    if (t.contactId) { var c = M.contact(t.contactId); if (c) return fullName(c); }
    if (t.horseId) { var th = horseOf(t.horseId); if (th) return th.name; }
    if (t.offerId) { var o = M.camp(t.offerId); if (o) return o.title + ' ' + o.label; }
    return '';
  }
  function taskRow(t) {
    var d = t.doneAt ? ['done', 'Erledigt ' + fmtAgo(t.doneAt)] : dueInfo(t);
    var meta = [TYPE_LABEL[t.type], taskContext(t), teamName(t.assigneeId)].filter(Boolean).join(' · ');
    return '<div class="task' + (t.doneAt ? ' task--done' : '') + '">' +
      '<button type="button" class="task-check" data-action="task-done" data-id="' + esc(t.id) + '" aria-pressed="' + !!t.doneAt + '" aria-label="' + (t.doneAt ? 'Wieder öffnen: ' : 'Erledigt: ') + esc(t.title) + '">' + icon('check') + '</button>' +
      '<a class="task-main" href="#aufgabe/' + esc(t.id) + '"><strong>' + esc(t.title) + '</strong>' + (meta ? '<span>' + esc(meta) + '</span>' : '') + '</a>' +
      (t.assigneeId && teamName(t.assigneeId) ? avatar(teamName(t.assigneeId), 'is-small is-rose') : '') +
      (d[0] === 'over' ? tag('is-danger', esc(d[1]), 'alert') : d[0] === 'today' ? tag('', esc(d[1])) : '<span class="due">' + esc(d[1]) + '</span>') + '</div>';
  }
  function taskList(list) { return '<div class="box is-raised list">' + list.map(taskRow).join('') + '</div>'; }
  function byDue(a, b) { return (a.due + (a.time || '99')).localeCompare(b.due + (b.time || '99')); }
  /** "Aufgaben" card for a booking / contact / camp page. ctx = 'b_..' | 'c_..' | camp slug */
  function tasksCard(list, ctx, extra) {
    var open = list.filter(function (t) { return !t.doneAt; }).sort(byDue);
    return '<section class="box is-raised"><div class="box-head"><h2>Aufgaben</h2><a class="button is-small" href="#aufgabe-neu/' + esc(ctx) + '">' + icon('plus') + 'Aufgabe</a></div>' +
      (open.length ? taskList(open) : '<p class="is-muted">Keine offenen Aufgaben.</p>') + (extra || '') + '</section>';
  }

  function addDay(iso, n) { var d = new Date(iso + 'T12:00:00Z'); d.setUTCDate(d.getUTCDate() + n); return d.toISOString().slice(0, 10); }
  function groupHead(title, n, extra) {
    return '<h2 class="section-title">' + esc(title) + (n ? ' <span class="tag">' + n + '</span>' : '') + (extra || '') + '</h2>';
  }
  /** Heute: left = what to act on (Fällig, Neue Buchungen), right = what to glance at (Agenda, camp, payments, Rundmail).
      Phones: one column in the order Fällig → Kalender → Neue Buchungen → rest (CSS `order`). */
  function viewToday() {
    var today = M.today(), d = new Date(today + 'T12:00:00Z');
    var open = openTasks().sort(byDue);
    var due = open.filter(function (t) { return t.due <= today; });
    var fresh = M.data().bookings.filter(function (b) { return b.status === 'neu'; })
      .sort(function (a, b) { return b.createdAt.localeCompare(a.createdAt); });
    var appts = M.data().bookings.filter(function (b) { return b.kind === 'appointment' && b.status !== 'abgesagt' && b.start; })
      .sort(function (a, b) { return a.start.localeCompare(b.start); });
    var upcoming = M.upcomingCamps();
    var html = header('Heute', { sub: WD_LONG[d.getUTCDay()] + ', ' + d.getUTCDate() + '. ' + MON[d.getUTCMonth()] + ' ' + d.getUTCFullYear(),
      action: '<a class="button is-primary" href="#aufgabe-neu">' + icon('plus') + 'Aufgabe</a>' });

    // Fällig
    var next = open.filter(function (t) { return t.due > today; })[0];
    var dueHtml = '<section class="today-block today-due">' + groupHead('Fällig', due.length) +
      (due.length ? taskList(due) : '<div class="a-done" role="status"><strong>' + icon('check') + 'Alles erledigt.</strong>' +
        (next ? '<a href="#aufgabe/' + esc(next.id) + '">Als Nächstes: ' + esc(next.title) + ' · ' + esc(fmtDay(next.due)) + '</a>' : '<span>Keine offenen Aufgaben.</span>') + '</div>') +
      '</section>';

    // Heute im Kalender (always shown) + this week
    function campsOn(day) { return upcoming.filter(function (c) { return c.start <= day && (c.end || c.start) >= day; }); }
    function apptsOn(day) { return appts.filter(function (b) { return b.start.slice(0, 10) === day; }); }
    var todayCamps = campsOn(today), todayAppts = apptsOn(today);
    var rows = todayCamps.map(function (c) {
      return '<a class="row" href="#camp/' + esc(c.id) + '"><span class="row-time">Camp</span><span class="row-main"><strong>' + esc(c.title) + '</strong><span>' + esc(c.label + (c.time ? ' · ' + c.time : '')) + '</span></span><span class="row-side">' + M.seatsTaken(c.id) + ' Kinder</span></a>';
    }).concat(todayAppts.map(function (b) {
      var t = b.start.slice(11);
      return '<a class="row" href="#anfrage/' + esc(b.id) + '"><span class="row-time">' + esc(t) + '<span>' + esc(addMin(t, M.minutesOf(b.service))) + '</span></span>' +
        '<span class="row-main"><strong>' + esc(fullName(M.contact(b.contactId))) + '</strong><span>' + esc(M.serviceLabel(b.service)) + '</span></span><span class="row-side">' + pill(b.status) + '</span></a>';
    }));
    var nextAppt = appts.filter(function (b) { return b.start.slice(0, 10) > today; })[0];
    var nextLine = nextAppt ? '<a class="row" href="#anfrage/' + esc(nextAppt.id) + '"><span class="row-main"><span>Nächster Termin</span><strong>' +
      esc(fmtDay(nextAppt.start.slice(0, 10)) + ', ' + nextAppt.start.slice(11)) + '</strong><span>' + esc(M.serviceLabel(nextAppt.service) + ' · ' + fullName(M.contact(nextAppt.contactId))) + '</span></span></a>' : '';
    var week = [];
    for (var i = 0; i < 7; i++) {
      var day = addDay(today, i), wd = new Date(day + 'T12:00:00Z'), n = apptsOn(day).length, cn = campsOn(day).length;
      var label = WD[wd.getUTCDay()] + ', ' + wd.getUTCDate() + '. ' + MON[wd.getUTCMonth()] + ': ' +
        (n ? n + (n === 1 ? ' Termin' : ' Termine') : 'keine Termine') + (cn ? ', Camp' : '');
      week.push('<li' + (i === 0 ? ' class="is-today"' : '') + '><a href="#termine" aria-label="' + esc(label) + '"><span>' + WD[wd.getUTCDay()] + '</span>' +
        '<strong>' + (n || '–') + '</strong>' + (cn ? '<i aria-hidden="true">Camp</i>' : '') + '</a></li>');
    }
    var calHtml = '<section class="today-block today-cal">' + groupHead('Heute im Kalender', rows.length) +
      '<div class="box is-raised list">' + (rows.length ? rows.join('') : '<p class="row row--empty">Heute keine Termine.</p>') + nextLine + '</div>' +
      '<h2 class="section-title is-sub">Diese Woche</h2><ol class="week-strip">' + week.join('') + '</ol></section>';

    // Neue Buchungen: every row is new → the dot marks it, the side shows the kind instead of a second «Neu»
    var newHtml = '<section class="today-block today-new">' + groupHead('Neue Buchungen', fresh.length) +
      (fresh.length ? '<div class="box is-raised list">' + fresh.slice(0, 5).map(function (b) { return row(b, { side: KIND_LABEL[b.kind] }); }).join('') + '</div>' +
        (fresh.length > 5 ? '<p><a href="#anfragen" data-filter-link="neu">Alle ' + fresh.length + ' neuen ansehen</a></p>' : '')
        : '<p class="a-empty-line">Keine neuen Buchungen.</p>') + '</section>';

    // Side: next camp, open payments, Rundmail being sent
    var side = '';
    var camp = upcoming.filter(function (c) { return c.start > today; })[0];
    if (camp) {
      var taken = M.seatsTaken(camp.id), total = M.seatsTotal(camp.id);
      side += '<section class="today-block">' + groupHead('Nächstes Camp') + '<div class="box is-raised list"><a class="row row--camp" href="#camp/' + esc(camp.id) + '"><span class="row-main"><strong>' + esc(camp.label) + '</strong><span>' + esc(camp.title) + '</span>' +
        (total != null ? progress(taken, total, taken + ' von ' + total + ' Plätzen belegt') : '') + '</span>' +
        '<span class="row-side"><strong class="seats">' + taken + (total != null ? '/' + total : '') + '</strong><span class="is-muted">Plätze</span></span></a></div></section>';
    }
    var unpaid = M.data().bookings.filter(isOpenPayment).sort(function (a, b) { return a.createdAt.localeCompare(b.createdAt); });
    if (unpaid.length) {
      var sum = unpaid.reduce(function (n, b) { return n + b.amount; }, 0);
      side += '<section class="today-block">' + groupHead('Offene Zahlungen', unpaid.length, ' <span class="is-muted">' + esc(chf(sum)) + '</span>') + '<div class="box is-raised list">' +
        unpaid.slice(0, 4).map(function (b) { return row(b); }).join('') + '</div>' +
        (unpaid.length > 4 ? '<p><a href="#anfragen" data-filter-link="gebucht">Alle ' + unpaid.length + ' ansehen</a></p>' : '') + '</section>';
    }
    var sending = (M.mailings ? M.mailings() : []).filter(function (m) { return m.status === 'queued' && m.progress && m.progress.pending > 0; });
    if (sending.length) {
      side += '<section class="today-block">' + groupHead('Rundmail wird gesendet') + '<div class="box is-raised list">' + sending.map(function (m) {
        var sent = m.progress.sent || 0;
        return '<a class="row row--camp" href="#rundmail/' + esc(m.id) + '"><span class="row-main"><strong>' + esc(m.subject) + '</strong>' +
          progress(sent, m.recipients, sent + ' von ' + m.recipients + ' gesendet') + '</span>' +
          '<span class="row-side"><strong class="seats">' + sent + '/' + m.recipients + '</strong><span class="is-muted">gesendet</span></span></a>';
      }).join('') + '</div></section>';
    }

    return html + '<div class="today"><div class="today-col today-col--act">' + dueHtml + newHtml + '</div>' +
      '<div class="today-col today-col--look">' + calHtml + side + '</div></div>';
  }

  var taskFilter = 'offen', taskPerson = '';
  function viewTasks() {
    var all = M.tasks().filter(function (t) { return !taskPerson || t.assigneeId === taskPerson; });
    var open = all.filter(function (t) { return !t.doneAt; }).sort(byDue), done = all.filter(function (t) { return t.doneAt; })
      .sort(function (a, b) { return b.doneAt.localeCompare(a.doneAt); });
    var html = header('Aufgaben', { action: '<a class="button is-primary" href="#aufgabe-neu">' + icon('plus') + 'Aufgabe</a>' });
    var team = M.team().filter(function (m) { return m.active; });
    html += '<div class="toolbar"><div class="tabs" role="group" aria-label="Filter">' +
      [['offen', 'Offen', open.length], ['erledigt', 'Erledigt', done.length]].map(function (f) {
        return '<button type="button" data-task-filter="' + f[0] + '" aria-pressed="' + (taskFilter === f[0]) + '">' + f[1] + ' <span class="tag">' + f[2] + '</span></button>';
      }).join('') + '</div>' +
      (team.length > 1 ? '<label class="inline-select"><span>Für</span><span class="select"><select data-task-person><option value="">Alle</option>' + team.map(function (m) {
        return '<option value="' + esc(m.id) + '"' + (taskPerson === m.id ? ' selected' : '') + '>' + esc(m.name) + '</option>';
      }).join('') + '</select>' + icon('down') + '</span></label>' : '') + '</div>';
    if (taskFilter === 'erledigt') {
      return html + (done.length ? taskList(done.slice(0, 50)) : '<p class="a-empty-line">Noch nichts erledigt.</p>');
    }
    if (!open.length) return html + empty('Keine offenen Aufgaben', 'Anrufe, E-Mails und To-dos mit Datum – zum Beispiel «Familie Keller zurückrufen» oder «Camp-Material einkaufen».', ['#aufgabe-neu', 'Aufgabe erfassen']);
    var groups = [['Überfällig', function (x) { return x < 0; }], ['Heute', function (x) { return x === 0; }], ['Morgen', function (x) { return x === 1; }],
      ['Diese Woche', function (x) { return x > 1 && x <= 7; }], ['Später', function (x) { return x > 7; }]];
    groups.forEach(function (g) {
      var list = open.filter(function (t) { return g[1](dayDiff(t.due, M.today())); });
      if (list.length) html += '<h2 class="section-title">' + g[0] + ' <span class="tag">' + list.length + '</span></h2>' + taskList(list);
    });
    return html;
  }

  var newTaskType = 'aufgabe';
  function viewTaskForm(param) {
    var t = /^t_/.test(param || '') ? M.tasks().filter(function (x) { return x.id === param; })[0] : null;
    if (param && /^t_/.test(param) && !t) return header('Nicht gefunden', { back: ['#aufgaben', 'Aufgaben'] });
    var presetWho = /^tm_/.test(param || '') ? param : '';
    var ctx = t ? (t.bookingId || t.contactId || t.horseId || t.offerId || '') : (presetWho ? '' : (param || ''));
    var back = presetWho ? ['#person/' + presetWho, 'Team'] : ['#aufgaben', 'Aufgaben'];
    if (/^b_/.test(ctx)) back = ['#anfrage/' + ctx, 'Buchung']; else if (/^c_/.test(ctx)) back = ['#kontakt/' + ctx, 'Kontakt']; else if (/^h_/.test(ctx)) back = ['#pferd/' + ctx, 'Pferd']; else if (ctx) back = ['#camp/' + ctx, 'Camp'];
    var type = t ? t.type : newTaskType;
    var html = header(t ? 'Aufgabe bearbeiten' : 'Neue Aufgabe', { back: back, sub: ctx ? 'Zu: ' + esc((function () {
      if (/^b_/.test(ctx)) { var b = M.booking(ctx); return b ? fullName(M.contact(b.contactId)) + ' · ' + KIND_LABEL[b.kind] : ''; }
      if (/^c_/.test(ctx)) return fullName(M.contact(ctx));
      if (/^h_/.test(ctx)) { var hh = horseOf(ctx); return hh ? hh.name : ''; }
      var o = M.camp(ctx); return o ? o.title + ' ' + o.label : '';
    })()) : '' });
    html += '<form class="box is-raised form-grid" data-form="task" data-id="' + esc(t ? t.id : '') + '" data-ctx="' + esc(ctx) + '" data-back="' + esc(back[0]) + '" novalidate>';
    html += field('title', 'Was ist zu tun?', t ? t.title : '', { required: true, wide: true });
    html += '<fieldset class="field field--wide"><legend>Art</legend><div class="tabs is-toggle" role="radiogroup">' +
      ['anruf', 'email', 'aufgabe', 'treffen'].map(function (k) { return '<label><input type="radio" name="type" value="' + k + '"' + (type === k ? ' checked' : '') + '><span>' + TYPE_LABEL[k] + '</span></label>'; }).join('') + '</div></fieldset>';
    html += field('due', 'Bis wann', t ? t.due : M.today(), { type: 'date', required: true }) + field('time', 'Zeit (optional)', t && t.time ? t.time : '', { type: 'time' });
    html += '<div class="field field--wide quick" role="group" aria-label="Datum schnell wählen">' +
      [['0', 'Heute'], ['1', 'Morgen'], ['3', 'In 3 Tagen'], ['7', 'In einer Woche']].map(function (q) { return '<button type="button" class="button is-small" data-action="due-in" data-days="' + q[0] + '">' + q[1] + '</button>'; }).join('') + '</div>';
    var team = M.team().filter(function (m) { return m.active || (t && t.assigneeId === m.id); });
    var who = t ? (t.assigneeId || '') : (presetWho || myTeamId());
    html += '<div class="field field--wide"><label for="f-assignee">Wer</label><span class="select"><select id="f-assignee" name="assigneeId"><option value="">Niemand bestimmt</option>' +
      team.map(function (m) { return '<option value="' + esc(m.id) + '"' + (who === m.id ? ' selected' : '') + '>' + esc(m.name + (m.role ? ' · ' + m.role : '')) + '</option>'; }).join('') + '</select>' + icon('down') + '</span></div>';
    html += field('notes', 'Notiz', t ? t.notes : '', { textarea: true, wide: true });
    html += formError() + '<div class="form-end"><button class="button is-primary" type="submit">' + (t ? 'Speichern' : 'Aufgabe speichern') + '</button>' +
      (t ? '<button type="button" class="button" data-action="task-toggle" data-id="' + esc(t.id) + '">' + (t.doneAt ? 'Wieder öffnen' : 'Erledigt') + '</button>' +
        '<button type="button" class="button is-text is-danger" data-action="task-delete" data-id="' + esc(t.id) + '">Löschen</button>' : '') + '</div></form>';
    return html;
  }

  /* ---------- Unzustellbare Adressen (bounces) ---------- */
  var bounceState = { text: '', report: null };
  function bounceList(title, items, open, hint) {
    if (!items.length) return '';
    return '<section class="box is-raised"><details class="fold"' + (open ? ' open' : '') + '><summary><h2>' + esc(title) + ' <span class="tag">' + items.length + '</span></h2></summary>' +
      (hint ? '<p class="is-muted">' + hint + '</p>' : '') + '<ul class="people">' +
      items.map(function (x) {
        return typeof x === 'string' ? '<li><span><span>' + esc(x) + '</span></span></li>'
          : '<li><a href="#kontakt/' + esc(x.id) + '"><strong>' + esc(x.name || x.email) + '</strong><span class="is-muted">' + esc(x.email) + '</span></a></li>';
      }).join('') + '</ul></details></section>';
  }
  function viewBounces() {
    var r = bounceState.report;
    var html = header('Unzustellbare Adressen', { back: ['#rundmails', 'Rundmails'], sub: 'Adressen, bei denen eine Rundmail zurückkam, bekommen keine Rundmails mehr.' });
    html += '<section class="box is-raised"><h2>So geht’s</h2><ol class="steps-list">' +
      '<li>In cPanel unter <strong>E-Mail → Track Delivery</strong> «Show Failures» einschalten, die Liste markieren und kopieren. Oder: den Text der Rückläufer-Mails («Mail delivery failed», «Undelivered Mail») aus dem Postfach kopieren.</li>' +
      '<li>Hier einfügen und <strong>Prüfen</strong>. Alle E-Mail-Adressen im Text werden mit den Kontakten verglichen – dabei wird nichts gespeichert.</li>' +
      '<li><strong>Markieren</strong>: die gefundenen Kontakte bekommen «Keine Rundmails» und eine Notiz. Stimmt eine Adresse doch, auf dem Kontakt den Haken wieder entfernen.</li></ol>' +
      '<p class="is-muted">Nur echte Rückläufer einfügen («User unknown», «mailbox does not exist»). Zeilen mit «outgoing mail suspension» heissen: unser Absender war gesperrt – diese Adressen sind in Ordnung. Unsere eigenen Adressen und Absender wie «mailer-daemon» werden übersprungen. Buchungsbestätigungen gehen weiterhin an alle.</p></section>';
    html += '<form class="box is-raised" data-form="bounces" novalidate><h2>Liste einfügen</h2>' +
      field('text', 'Text mit den unzustellbaren Adressen', bounceState.text, { textarea: true, wide: true, rows: 8 }) + formError() +
      '<div class="form-end"><button class="button' + (r && r.dryRun && r.mark.length ? '' : ' is-primary') + '" type="submit">Prüfen</button>' +
      (r && r.dryRun && r.mark.length ? '<button type="button" class="button is-primary" data-action="bounces-run">' + r.mark.length + (r.mark.length === 1 ? ' Kontakt' : ' Kontakte') + ' markieren</button>' : '') + '</div></form>';
    if (!r) return html;
    var head = r.dryRun ? 'Prüfung – nichts gespeichert' : 'Erledigt';
    var line = r.dryRun
      ? (r.mark.length ? r.mark.length + ' von ' + r.found + ' Adressen gehören zu Kontakten, die noch Rundmails bekommen.' : 'Keine der ' + r.found + ' Adressen muss markiert werden.')
      : r.marked + (r.marked === 1 ? ' Kontakt bekommt' : ' Kontakte bekommen') + ' keine Rundmails mehr.';
    html += '<section class="box is-raised" role="status"><h2>' + head + '</h2><p>' + esc(line) + '</p>' + (r.demo && !r.dryRun ? '<p class="is-muted">Demo: nur in diesem Browser gespeichert.</p>' : '') + '</section>';
    html += bounceList(r.dryRun ? 'Wird markiert' : 'Markiert', r.mark, true);
    html += bounceList('Schon abgemeldet', r.already, false);
    html += bounceList('Nur zweite E-Mail eines Kontakts', r.second, true, 'Rundmails gehen nur an die Haupt-E-Mail – hier ändert sich nichts. Am besten die zweite Adresse auf dem Kontakt löschen.');
    html += bounceList('Nicht im CRM', r.unknown, false);
    html += bounceList('Übersprungen', r.ignored, false, 'Eigene Adressen und Absender des Mailsystems.');
    return html;
  }

  /* ---------- Rundmail nochmals senden an alle, die sie nicht bekommen haben ---------- */
  var resendState = { id: '', text: '', report: null };
  function viewResend(id) {
    var m = mailing(id);
    if (!m) return header('Nicht gefunden', { back: ['#rundmails', 'Rundmails'] });
    if (resendState.id !== id) resendState = { id: id, text: '', report: null };
    var r = resendState.report;
    var html = header('Nicht angekommen', { back: ['#rundmail/' + encodeURIComponent(id), m.subject], sub: 'Wer «' + esc(m.subject) + '» nicht bekommen hat, weil unser Absender gesperrt war.' });
    html += '<section class="box is-raised"><h2>So geht’s</h2><ol class="steps-list">' +
      '<li>In cPanel unter <strong>E-Mail → Track Delivery</strong> «Show Failures» einschalten, die Liste markieren und kopieren. Einträge auch einzeln (Details) gehen.</li>' +
      '<li>Hier einfügen und <strong>Prüfen</strong>. Gezählt werden nur Einträge mit «outgoing mail suspension» – echte Rückläufer («User unknown») nicht. Dabei wird nichts gespeichert.</li>' +
      '<li><strong>Entwurf erstellen</strong>: ein neuer Entwurf mit demselben Text, nur an diese Personen. Dann wie immer Testmail und Senden.</li></ol>' +
      '<p class="is-muted">Das CRM zeigt diese Mails als «Gesendet», weil der Server sie zuerst angenommen und erst danach verworfen hat.</p></section>';
    html += '<form class="box is-raised" data-form="resend" data-id="' + esc(id) + '" novalidate><h2>Fehlerliste einfügen</h2>' +
      field('text', 'Text aus «Track Delivery»', resendState.text, { textarea: true, wide: true, rows: 8 }) + formError() +
      '<div class="form-end"><button class="button' + (r && r.missed.length ? '' : ' is-primary') + '" type="submit">Prüfen</button>' +
      (r && r.missed.length ? '<button type="button" class="button is-primary" data-action="resend-run" data-id="' + esc(id) + '">Entwurf an ' + r.missed.length + (r.missed.length === 1 ? ' Person' : ' Personen') + ' erstellen</button>' : '') + '</div></form>';
    if (!r) return html;
    html += '<section class="box is-raised" role="status"><h2>Prüfung – nichts gespeichert</h2><p>' +
      esc(r.missed.length ? r.missed.length + (r.missed.length === 1 ? ' Person hat' : ' Personen haben') + ' die Rundmail nicht bekommen.' : 'Niemand aus der Liste muss die Rundmail nochmals bekommen.') + '</p></section>';
    html += bounceList('Haben sie nicht bekommen', r.missed, true);
    html += bounceList('Inzwischen abgemeldet', r.unsubscribed, false, 'Bekommen keine Rundmails mehr.');
    html += bounceList('Kontakt gelöscht', r.gone, false);
    html += bounceList('Nicht Empfänger dieser Rundmail', r.other, false, 'Diese Adressen standen nicht auf der Empfängerliste – vielleicht eine andere Mail.');
    return html;
  }

  function viewMore() {
    var links = [['#termine', 'clock', 'Kalender', 'Termine und Verfügbarkeit'], ['#camps', 'tent', 'Camps', 'Daten, Plätze, Teilnehmerlisten'], ['#stall', 'horse', 'Stall', 'Unsere Pferde und Pensionäre'], ['#team', 'user', 'Team', 'Helferinnen, Rollen, Einsätze'], ['#rundmails', 'mail', 'Rundmails', 'Info-E-Mail an alle Kontakte'], ['#unzustellbar', 'mail', 'Unzustellbare Adressen', 'Rückläufer einfügen – keine Rundmails mehr an diese Adressen']];
    if (LIVE) links.push(['#konto', 'user', 'Konto & Zugänge', 'Passwort, Zwei-Faktor, Personen einladen'], ['#import', 'download', 'Zoho-Import', 'Kontakte und Abschlüsse aus Zoho – werden Buchungen'], ['#bexio', 'download', 'bexio-Import', 'Adressen aus bexio abgleichen, fehlende Kontakte ergänzen']);
    links.push(['/', 'home', 'Website', 'horseandmind.ch']);
    return header('Mehr') + '<div class="box is-raised list">' + links.map(function (l) {
      return '<a class="row" href="' + l[0] + '"><span class="row-icon">' + icon(l[1]) + '</span><span class="row-main"><strong>' + l[2] + '</strong><span>' + l[3] + '</span></span>' + icon('next') + '</a>';
    }).join('') + '</div>';
  }


  /* ---------- team (crm-structure step 3) ---------- */
  function memberOpenTasks(id) { return openTasks().filter(function (t) { return t.assigneeId === id; }); }
  function memberAssignments(id) { return M.assignments().filter(function (a) { return a.memberId === id; }); }
  function memberRow(m) {
    var as = memberAssignments(m.id).length, ts = memberOpenTasks(m.id).length;
    var meta = [m.role, m.phone].filter(Boolean).join(' · ');
    var side = [as ? as + (as === 1 ? ' Einsatz' : ' Einsätze') : '', ts ? ts + (ts === 1 ? ' Aufgabe' : ' Aufgaben') : ''].filter(Boolean).join(' · ');
    return '<a class="row" href="#person/' + esc(m.id) + '">' + avatar(m.name, 'is-rose') + '<span class="row-main"><strong>' + esc(m.name) +
      (m.userId ? ' <span class="tag">CRM-Zugang</span>' : '') + (m.active ? '' : ' <span class="tag is-wired">Inaktiv</span>') + '</strong>' +
      (meta ? '<span>' + esc(meta) + '</span>' : '') + '</span><span class="row-side"><span class="is-muted">' + esc(side) + '</span>' + icon('next') + '</span></a>';
  }
  function viewTeam() {
    var all = M.team().slice().sort(function (a, b) { return a.name.localeCompare(b.name, 'de'); });
    var active = all.filter(function (m) { return m.active; }), inactive = all.filter(function (m) { return !m.active; });
    var html = header('Team', { action: '<a class="button is-primary" href="#person-neu">' + icon('plus') + 'Person</a>',
      sub: 'Alle, die mitarbeiten – mit oder ohne CRM-Zugang. Einladen ins CRM: unter Konto &amp; Zugänge.' });
    html += active.length ? '<div class="box is-raised list">' + active.map(memberRow).join('') + '</div>'
      : empty('Noch kein Team', 'Erfasse Camp-Helferinnen, Stallhilfe und alle, die mitarbeiten – auch ohne CRM-Zugang.', ['#person-neu', 'Person erfassen']);
    if (inactive.length) html += '<h2 class="section-title">Inaktiv</h2><div class="box is-raised list">' + inactive.map(memberRow).join('') + '</div>';
    return html;
  }
  function memberForm(m) {
    m = m || {};
    return field('name', 'Name', m.name, { required: true }) + field('role', 'Rolle (z. B. Camp-Helferin, Stallhilfe)', m.role) +
      field('phone', 'Mobile', m.phone, { type: 'tel', inputmode: 'tel' }) + field('email', 'E-Mail', m.email, { type: 'email', inputmode: 'email' }) +
      field('notes', 'Notiz', m.notes, { textarea: true, wide: true });
  }
  function viewMemberNew() {
    return header('Person erfassen', { back: ['#team', 'Team'] }) +
      '<form class="box is-raised form-grid" data-form="member-new" novalidate>' + memberForm() + formError() +
      '<div class="form-end"><button class="button is-primary" type="submit">Speichern</button></div></form>';
  }
  function viewMember(id) {
    var m = M.team().filter(function (x) { return x.id === id; })[0];
    if (!m) return header('Nicht gefunden', { back: ['#team', 'Team'] });
    var html = header(m.name, { back: ['#team', 'Team'], avatar: 'is-rose', sub: esc([m.role, m.userId ? 'CRM-Zugang' : 'ohne CRM-Zugang', m.active ? '' : 'inaktiv'].filter(Boolean).join(' · ')) });
    if (m.phone || m.email) html += '<div class="actions">' + (m.phone ? '<a class="button" href="tel:' + esc(m.phone.replace(/\s/g, '')) + '">' + icon('phone') + 'Anrufen</a>' : '') +
      (m.email ? '<a class="button" href="mailto:' + esc(m.email) + '">' + icon('mail') + 'E-Mail</a>' : '') + '</div>';
    // Einsätze
    var as = memberAssignments(m.id), camps = M.upcomingCamps().filter(function (c) { return !as.some(function (a) { return a.offerId === c.id; }); });
    html += '<section class="box is-raised"><h2>Einsätze</h2>' + (as.length ? '<ul class="people">' + as.map(function (a) {
      var o = M.camp(a.offerId);
      return '<li><span><strong>' + esc(o ? o.title : a.offerId) + '</strong><span class="is-muted">' + esc((o ? o.label : '') + (a.role ? ' · ' + a.role : '')) + '</span></span>' +
        '<button type="button" class="button is-text is-danger" data-action="unassign" data-id="' + esc(a.id) + '">Entfernen</button></li>';
    }).join('') + '</ul>' : '<p class="is-muted">Noch keine Einsätze.</p>') +
      (camps.length ? '<form class="inline assign" data-form="assign" data-member="' + esc(m.id) + '" novalidate><label class="sr" for="f-offer">Camp</label><span class="select"><select id="f-offer" name="offer">' +
        camps.map(function (c) { return '<option value="' + esc(c.id) + '">' + esc(c.title + ' · ' + c.label) + '</option>'; }).join('') + '</select>' + icon('down') + '</span>' +
        '<label class="sr" for="f-arole">Aufgabe im Camp</label><input class="input" id="f-arole" name="role" type="text" placeholder="Aufgabe (optional)" autocomplete="off">' +
        '<button class="button is-small" type="submit">' + icon('plus') + 'Einteilen</button></form>' : '<p class="is-muted">' + (as.length ? 'In allen kommenden Camps eingeteilt.' : 'Keine kommenden Camps zum Einteilen.') + '</p>') + '</section>';
    // To-dos
    var ts = memberOpenTasks(m.id).sort(byDue);
    html += '<section class="box is-raised"><div class="box-head"><h2>Aufgaben</h2><a class="button is-small" href="#aufgabe-neu/' + esc(m.id) + '">' + icon('plus') + 'Aufgabe</a></div>' +
      (ts.length ? taskList(ts) : '<p class="is-muted">Keine offenen Aufgaben.</p>') + '</section>';
    // Edit
    html += '<form class="box is-raised form-grid" data-form="member-edit" data-id="' + esc(m.id) + '" novalidate><h2>Angaben</h2>' + memberForm(m) + formError() +
      '<div class="form-end"><button class="button is-primary" type="submit">Speichern</button></div></form>';
    if (!m.userId) {
      html += '<p class="danger-line">' + (m.active
        ? '<button type="button" class="button is-text" data-action="member-active" data-id="' + esc(m.id) + '" data-value="0">Deaktivieren</button>'
        : '<button type="button" class="button is-text" data-action="member-active" data-id="' + esc(m.id) + '" data-value="1">Wieder aktivieren</button>') +
        ' <button type="button" class="button is-text is-danger" data-action="member-delete" data-id="' + esc(m.id) + '">' + icon('trash') + 'Entfernen</button></p>';
    }
    return html;
  }
  /** Team card on a camp page: who is there + assign someone. */
  function campTeamCard(campId) {
    var as = M.assignments().filter(function (a) { return a.offerId === campId; });
    var team = M.team().filter(function (m) { return m.active && !as.some(function (a) { return a.memberId === m.id; }); });
    return '<section class="box is-raised"><h2>Team</h2>' + (as.length ? '<ul class="people">' + as.map(function (a) {
      var m = M.team().filter(function (x) { return x.id === a.memberId; })[0] || {};
      return '<li>' + avatar(m.name || '?', 'is-rose') + '<span><a href="#person/' + esc(a.memberId) + '"><strong>' + esc(m.name || '?') + '</strong></a><span class="is-muted">' + esc([a.role || m.role, m.phone].filter(Boolean).join(' · ')) + '</span></span>' +
        '<button type="button" class="button is-text is-danger" data-action="unassign" data-id="' + esc(a.id) + '">Entfernen</button></li>';
    }).join('') + '</ul>' : '<p class="is-muted">Noch niemand eingeteilt.</p>') +
      (team.length ? '<form class="inline assign" data-form="assign" data-offer="' + esc(campId) + '" novalidate><label class="sr" for="f-member">Person</label><span class="select"><select id="f-member" name="member">' +
        team.map(function (m) { return '<option value="' + esc(m.id) + '">' + esc(m.name + (m.role ? ' · ' + m.role : '')) + '</option>'; }).join('') + '</select>' + icon('down') + '</span>' +
        '<label class="sr" for="f-arole2">Aufgabe im Camp</label><input class="input" id="f-arole2" name="role" type="text" placeholder="Aufgabe (optional)" autocomplete="off">' +
        '<button class="button is-small" type="submit">' + icon('plus') + 'Einteilen</button></form>' : '') + '</section>';
  }


  /* ---------- stable (crm-structure step 4) ---------- */
  function boardingOf(hid) { return M.data().bookings.filter(function (b) { return b.kind === 'pension' && b.horseId === hid; }).pop() || null; }
  function horseRow(h) {
    var b = boardingOf(h.id), owner = h.ownerId ? M.contact(h.ownerId) : null;
    var meta = h.kind === 'eigen' ? [h.breed, h.bornYear ? 'Jg. ' + h.bornYear : ''].filter(Boolean).join(' · ') || 'Eigenes Pferd'
      : [owner ? fullName(owner) : 'ohne Besitzer/in', b && b.box, b && b.from ? 'seit ' + fmtDay(b.from) : ''].filter(Boolean).join(' · ');
    return '<a class="row" href="#pferd/' + esc(h.id) + '"><span class="row-icon">' + icon('horse') + '</span><span class="row-main"><strong>' + esc(h.name) + '</strong><span>' + esc(meta) + '</span></span>' +
      '<span class="row-side">' + (h.kind === 'pension' && b && b.amount ? '<span class="is-muted">' + esc(chf(b.amount)) + '/Mt.</span>' : '') + icon('next') + '</span></a>';
  }
  function viewStable() {
    var st = M.stable(), all = M.horses();
    var own = all.filter(function (h) { return h.active && h.kind === 'eigen'; }), boarders = all.filter(function (h) { return h.active && h.kind === 'pension'; });
    var former = all.filter(function (h) { return !h.active; });
    var monthly = boarders.reduce(function (n, h) { var b = boardingOf(h.id); return n + (b && b.amount ? b.amount : 0); }, 0);
    var used = st.own + st.boarders;
    var html = header('Stall', { action: '<a class="button is-primary" href="#pferd-neu">' + icon('plus') + 'Pferd</a>' });
    html += '<section class="box is-raised stable-sum"><div class="stable-num"><strong>' + used + '</strong><span>von ' + st.total + ' Plätzen belegt</span></div>' +
      progress(used, st.total, used + ' von ' + st.total + ' Plätzen belegt') +
      '<p class="is-muted">' + st.own + ' eigene · ' + st.boarders + (st.boarders === 1 ? ' Pensionär' : ' Pensionäre') + ' · ' + st.free + ' frei' + (monthly ? ' · Pension ' + esc(chf(monthly)) + '/Monat' : '') + '</p>' +
      '<form class="inline" data-form="places" novalidate><label for="f-places">Plätze total</label><input class="input" id="f-places" name="places" type="number" min="0" max="200" inputmode="numeric" value="' + st.total + '"><button class="button is-small" type="submit">Speichern</button></form></section>';
    html += '<h2 class="section-title">Pensionäre <span class="tag">' + boarders.length + '</span></h2>' +
      (boarders.length ? '<div class="box is-raised list">' + boarders.map(horseRow).join('') + '</div>' : empty('Noch keine Pensionäre', 'Erfasse Pensionspferde mit Besitzer/in, Box und Monatspreis.', ['#pferd-neu', 'Pensionär erfassen']));
    html += '<h2 class="section-title">Unsere Pferde <span class="tag">' + own.length + '</span></h2>' + (own.length ? '<div class="box is-raised list">' + own.map(horseRow).join('') + '</div>' : '<p class="a-empty-line">Keine eigenen Pferde erfasst.</p>');
    if (former.length) html += '<h2 class="section-title">Ehemalige</h2><div class="box is-raised list">' + former.map(horseRow).join('') + '</div>';
    return html;
  }
  var newHorseKind = 'pension';
  function viewHorseNew(contactId) {
    var preset = contactId ? M.contact(contactId) : null;
    if (preset) newHorseKind = 'pension';
    var st = M.stable();
    var html = header('Pferd erfassen', { back: preset ? ['#kontakt/' + preset.id, fullName(preset)] : ['#stall', 'Stall'], sub: st.free ? st.free + ' von ' + st.total + ' Plätzen frei' : 'Alle ' + st.total + ' Plätze sind belegt' });
    html += '<form class="box is-raised form-grid" data-form="horse-new" data-contact="' + esc(preset ? preset.id : '') + '" novalidate>';
    html += '<fieldset class="field field--wide"><legend>Art</legend><div class="tabs is-toggle" role="radiogroup">' +
      [['pension', 'Pensionär'], ['eigen', 'Eigenes Pferd']].map(function (k) { return '<label><input type="radio" name="hkind" value="' + k[0] + '"' + (newHorseKind === k[0] ? ' checked' : '') + '><span>' + k[1] + '</span></label>'; }).join('') + '</div></fieldset>';
    html += field('name', 'Name des Pferdes', '', { required: true }) + field('breed', 'Rasse (optional)', '') + field('bornYear', 'Geburtsjahr (optional)', '', { type: 'number', inputmode: 'numeric', min: 1980, max: 2030 });
    if (newHorseKind === 'pension') {
      html += '<h2 class="field--wide">Besitzer/in</h2>';
      if (preset) html += '<p class="field field--wide"><strong>' + esc(fullName(preset)) + '</strong> · ' + esc(preset.email) + '</p>';
      else html += salutationField('') + field('firstName', 'Vorname', '', { required: true }) + field('lastName', 'Nachname', '', { required: true }) +
        field('email', 'E-Mail', '', { type: 'email', inputmode: 'email', required: true }) + field('phone', 'Mobile', '', { type: 'tel', inputmode: 'tel' });
      html += '<h2 class="field--wide">Pension</h2>' + field('box', 'Box / Platz', '') + field('from', 'Seit', M.today(), { type: 'date', required: true }) +
        field('monthly', 'Monatspreis CHF', '', { inputmode: 'decimal' });
    }
    html += field('notes', 'Notiz (Fütterung, Eigenheiten …)', '', { textarea: true, wide: true });
    html += formError() + '<div class="form-end"><button class="button is-primary" type="submit">Speichern</button></div></form>';
    return html;
  }
  function viewHorse(id) {
    var h = horseOf(id);
    if (!h) return header('Nicht gefunden', { back: ['#stall', 'Stall'] });
    var b = h.kind === 'pension' ? boardingOf(h.id) : null, owner = h.ownerId ? M.contact(h.ownerId) : null;
    var html = header(h.name, { back: ['#stall', 'Stall'], sub: esc([h.kind === 'eigen' ? 'Eigenes Pferd' : 'Pensionär', h.breed, h.bornYear ? 'Jg. ' + h.bornYear : '', h.active ? '' : 'ehemalig'].filter(Boolean).join(' · ')) });
    if (owner) html += '<div class="actions">' + (owner.phone ? '<a class="button" href="tel:' + esc(owner.phone.replace(/\s/g, '')) + '">' + icon('phone') + 'Besitzer/in anrufen</a>' : '') +
      '<a class="button" href="#kontakt/' + esc(owner.id) + '">' + icon('user') + esc(fullName(owner)) + '</a></div>';
    if (b) {
      html += '<form class="box is-raised form-grid" data-form="boarding" data-id="' + esc(h.id) + '" novalidate><div class="box-head field--wide"><h2>Pension</h2>' + pill(b.status) + '</div>' +
        field('box', 'Box / Platz', b.box || '') + field('monthly', 'Monatspreis CHF', b.amount == null ? '' : b.amount, { inputmode: 'decimal' }) +
        field('from', 'Seit', b.from || '', { type: 'date' }) + field('to', 'Bis (leer = unbefristet)', b.to || '', { type: 'date' }) +
        formError() + '<div class="form-end"><button class="button" type="submit">Speichern</button><a class="button is-text" href="#anfrage/' + esc(b.id) + '">Buchung ansehen</a></div></form>';
    }
    html += tasksCard(M.tasks().filter(function (t) { return t.horseId === h.id; }), h.id);
    html += '<form class="box is-raised form-grid" data-form="horse-edit" data-id="' + esc(h.id) + '" novalidate><h2>Angaben</h2>' +
      field('name', 'Name', h.name, { required: true }) + field('breed', 'Rasse', h.breed) + field('bornYear', 'Geburtsjahr', h.bornYear == null ? '' : h.bornYear, { type: 'number', inputmode: 'numeric' }) +
      field('notes', 'Notiz (Fütterung, Eigenheiten …)', h.notes, { textarea: true, wide: true }) + formError() +
      '<div class="form-end"><button class="button is-primary" type="submit">Speichern</button></div></form>';
    html += '<p class="danger-line">' + (h.active
      ? '<button type="button" class="button is-text" data-action="horse-active" data-id="' + esc(h.id) + '" data-value="0">' + (h.kind === 'pension' ? 'Pension beenden (heute)' : 'Als ehemalig markieren') + '</button>'
      : '<button type="button" class="button is-text" data-action="horse-active" data-id="' + esc(h.id) + '" data-value="1">Wieder aktiv</button>') +
      ' <button type="button" class="button is-text is-danger" data-action="horse-delete" data-id="' + esc(h.id) + '">' + icon('trash') + 'Entfernen</button></p>';
    return html;
  }


  /* ---------- Zoho import (live only) ---------- */
  var importState = { status: null, report: null, loading: false, error: '' };
  function loadImportStatus() {
    importState.loading = true;
    M.importStatus().then(function (st) { importState.status = st; }, function (e) { importState.error = e.userMessage || 'Status nicht lesbar.'; })
      .then(function () { importState.loading = false; if (/^#import/.test(location.hash)) render(true); });
  }
  function reportHtml(r) {
    var b = r.bookings, c = r.contacts;
    var dl = [
      ['Zeilen gelesen', r.rows.contacts + ' Kontakte, ' + r.rows.deals + ' Abschlüsse'],
      ['Kontakte', c.new + ' neu · ' + c.merged + ' zusammengeführt (gleiche E-Mail)' + (c.alreadyImported ? ' · ' + c.alreadyImported + ' schon importiert' : '') + (c.skipped ? ' · ' + c.skipped + ' übersprungen' : '')],
      ['Kinder', String(r.children)], ['Notizen', String(r.notes)], ['Abgemeldet (keine Werbung)', String(r.optedOut)],
      ['Buchungen', (b.fromDeals + b.fromProductField) + ' (' + b.fromDeals + ' aus Abschlüssen, ' + b.fromProductField + ' aus dem Produktfeld «Fax»)' + (b.alreadyImported ? ' · ' + b.alreadyImported + ' schon importiert' : '')],
      ['Nach Art', Object.keys(b.byKind).map(function (k) { return (KIND_LABEL[k] || (k === 'service' ? 'Angebot' : k)) + ' ' + b.byKind[k]; }).join(' · ') || '–'],
      ['Nach Status', Object.keys(b.byStatus).map(function (k) { return (STATUS_LABEL[k] || k) + ' ' + b.byStatus[k]; }).join(' · ') || '–'],
      ['Warteliste', String(b.waitlist)],
      ['Camps verknüpft', r.offers.linked.join(', ') || '–'],
    ];
    var html = '<section class="box is-raised"><h2>' + (r.dryRun ? 'Probelauf – nichts gespeichert' : 'Import abgeschlossen') + '</h2><dl class="dl">' +
      dl.map(function (x) { return '<dt>' + esc(x[0]) + '</dt><dd>' + esc(x[1]) + '</dd>'; }).join('') + '</dl></section>';
    if (r.offers.created.length) html += '<section class="box is-raised"><h2>Frühere Angebote (' + r.offers.created.length + ', nur im CRM sichtbar)</h2><ul class="people">' +
      r.offers.created.map(function (o) { return '<li><span><strong>' + esc(o.title) + '</strong><span class="is-muted">' + esc((o.from ? fmtDay(o.from) + ' ' + o.from.slice(0, 4) : 'ohne Datum') + ' · ' + (o.kind === 'group' ? 'Gruppe' : 'Camp')) + '</span></span></li>'; }).join('') + '</ul></section>';
    if (r.check.length) html += '<section class="box is-raised"><h2>Bitte prüfen <span class="tag">' + r.check.length + '</span></h2><ul class="people">' +
      r.check.map(function (x) { return '<li><span><strong>' + esc(x.who) + '</strong><span class="is-muted">' + esc(x.what) + '</span></span></li>'; }).join('') + '</ul></section>';
    return html;
  }
  /** One upload step: file picker, then the mapping table (field → column, with examples). */
  function importStep(n, type, label, f, fields, enabled) {
    var html = '<section class="box is-raised' + (enabled ? '' : ' is-off') + '"><div class="box-head"><h2>' + n + '. ' + label + '</h2>' +
      (f ? (f.mappingSaved ? '<span class="tag is-success">zugeordnet</span>' : '<span class="tag is-warning">zuordnen</span>') : '') + '</div>';
    if (!enabled) return html + '<p class="is-muted">Erst möglich, wenn die Kontakte hochgeladen sind.</p></section>';
    html += '<div class="upload-line"><span class="is-muted">' + (f ? esc(f.name) + ' · ' + f.rows + ' Zeilen · ' + esc(fmtAgo(f.uploadedAt)) : 'Zoho-Export «' + label + '» als CSV') + '</span>' +
      '<label class="button is-small">' + icon('download') + '<span>' + (f ? 'Andere Datei' : 'Datei wählen') + '</span>' +
      '<input type="file" accept=".csv,text/csv" class="sr" data-upload="' + type + '" aria-label="' + label + '-Datei (CSV) wählen"></label></div>';
    if (!f) return html + '</section>';
    var cols = f.columns;
    html += '<form class="mapping" data-form="mapping" data-type="' + type + '" novalidate><p class="is-muted">Welche Spalte der Datei gehört in welches Feld? ' + (f.mappingSaved ? 'Gespeichert – du kannst sie jederzeit anpassen.' : 'Vorschlag – bitte prüfen und speichern.') + '</p>' +
      '<div class="map-table" role="table" aria-label="Zuordnung ' + label + '"><div class="map-row map-head" role="row"><span role="columnheader">Feld im CRM</span><span role="columnheader">Spalte in der Datei</span><span role="columnheader">Beispiele</span></div>' +
      fields.map(function (fd, i) {
        var chosen = f.mapping[fd.field] || '', col = cols.filter(function (c) { return c.name === chosen; })[0];
        return '<div class="map-row" role="row"><label role="cell" for="map-' + type + '-' + i + '">' + esc(fd.label) + (fd.required ? ' <span class="req" aria-hidden="true">*</span>' : '') + '</label>' +
          '<span role="cell"><span class="select"><select id="map-' + type + '-' + i + '" name="' + esc(fd.field) + '" data-map-type="' + type + '"><option value="">– nicht übernehmen –</option>' +
          cols.map(function (c) { return '<option value="' + esc(c.name) + '"' + (c.name === chosen ? ' selected' : '') + '>' + esc(c.name) + ' (' + c.filled + ')</option>'; }).join('') + '</select>' + icon('down') + '</span></span>' +
          '<span role="cell" class="map-ex is-muted" data-ex>' + esc(col ? col.examples.join(' · ') || '(leer)' : '') + '</span></div>';
      }).join('') + '</div>' + formError() +
      '<div class="form-end"><button class="button" type="submit">Zuordnung speichern</button></div></form>';
    return html + '</section>';
  }

  /* ---------- bexio address import (live only) ---------- */
  var bexioState = { status: null, report: null, loading: false, error: '' };
  function loadBexioStatus() {
    bexioState.loading = true;
    M.bexioStatus().then(function (st) { bexioState.status = st; bexioState.error = ''; }, function (e) { bexioState.error = e.userMessage || 'Status nicht lesbar.'; })
      .then(function () { bexioState.loading = false; if (/^#bexio/.test(location.hash)) render(true); });
  }
  function bexioList(title, items, line, open) {
    if (!items.length) return '';
    return '<section class="box is-raised"><details class="fold"' + (open ? ' open' : '') + '><summary><h2>' + esc(title) + ' <span class="tag">' + items.length + '</span></h2></summary><ul class="people">' +
      items.map(function (x) { return '<li><span><strong>' + esc(x.name) + '</strong><span class="is-muted">' + esc(line(x)) + '</span></span></li>'; }).join('') + '</ul></details></section>';
  }
  function bexioReportHtml(r) {
    var c = r.counts, comp = Object.keys(r.companies).map(function (k) { return k + ' ' + r.companies[k]; }).join(' · ');
    var dl = [
      ['Zeilen gelesen', String(r.rows)],
      [r.dryRun ? 'Neu ins CRM' : 'Neu im CRM', String(c.new)],
      ['Schon im CRM', c.inCrm + (c.filled ? ' (bei ' + c.filled + ' leere Felder wie Telefon oder Adresse ergänzt)' : '') + (c.alreadyLinked ? ' · ' + c.alreadyLinked + ' schon verknüpft' : '')],
      ['Doppelt in bexio', String(c.duplicateInFile)],
      ['Bitte prüfen', String(c.check)],
      ['Ohne E-Mail (nicht übernommen)', String(c.noEmail)],
      ['Firmen (nicht übernommen)', c.companies + (comp ? ' – ' + comp : '')],
      ['Notizen aus «Bemerkungen»', String(c.notes)]
    ];
    var html = '<section class="box is-raised"><h2>' + (r.dryRun ? 'Probelauf – nichts gespeichert' : 'Import abgeschlossen') + '</h2><dl class="dl">' +
      dl.map(function (x) { return '<dt>' + esc(x[0]) + '</dt><dd>' + esc(x[1]) + '</dd>'; }).join('') + '</dl>' +
      (r.dryRun && c.new ? '<p class="is-muted">Neue Kontakte bekommen künftige Rundmails an «Alle Kontakte».</p>' : '') + '</section>';
    html += bexioList('Bitte prüfen', r.check, function (x) { return (x.email || 'ohne E-Mail') + ' · ' + x.what; }, true);
    html += bexioList(r.dryRun ? 'Werden neu angelegt' : 'Neu angelegt', r['new'], function (x) { return [x.email, x.city].filter(Boolean).join(' · '); }, false);
    html += bexioList('Ohne E-Mail – nicht übernommen', r.noEmail, function (x) { return [x.city, x.phone].filter(Boolean).join(' · ') || 'keine Angaben'; }, false);
    html += bexioList('Schon im CRM', r.inCrm, function (x) { return (x.email || 'ohne E-Mail') + ' · gefunden über ' + x.how; }, false);
    return html;
  }
  function viewBexio() {
    var html = header('bexio-Import', { sub: 'Adressen aus bexio mit dem CRM abgleichen und fehlende Personen als Kontakte ergänzen.' });
    html += '<p><a class="more" href="#import">Zum Zoho-Import ›</a></p>';
    if (!LIVE) return html + empty('Nur im echten CRM', 'Der Import läuft auf horseandmind.ch – in der Demo gibt es nichts zu importieren.');
    if (!bexioState.status && !bexioState.loading && !bexioState.error) loadBexioStatus();
    html += '<section class="box is-raised"><h2>So geht’s</h2><ol class="steps-list">' +
      '<li>In bexio unter <strong>Kontakte → Exportieren</strong> die Adressen als Excel oder CSV exportieren.</li>' +
      '<li>Datei hier hochladen. Sie liegt in einem geschützten Ordner ausserhalb der Website.</li>' +
      '<li><strong>Probelauf</strong>: zeigt, wer schon im CRM ist (gleiche E-Mail), wer neu dazukommt und wen du prüfen solltest. Dabei wird nichts gespeichert.</li>' +
      '<li><strong>Import starten</strong>. Firmen und Personen ohne E-Mail werden nicht übernommen. Danach wird die Datei gelöscht; ein zweiter Import legt nichts doppelt an.</li></ol></section>';
    var st = bexioState.status;
    if (bexioState.error) html += '<p class="message is-danger">' + esc(bexioState.error) + '</p>';
    if (!st) return html + skeleton('form', true);
    var f = st.file;
    html += '<section class="box is-raised"><h2>1. Datei</h2><div class="upload-line"><span class="is-muted">' + (f ? esc(f.name) + ' · ' + f.rows + ' Zeilen · ' + esc(fmtAgo(f.uploadedAt)) : 'bexio-Export der Adressen (Excel oder CSV)') + '</span>' +
      '<label class="button is-small">' + icon('download') + '<span>' + (f ? 'Andere Datei' : 'Datei wählen') + '</span>' +
      '<input type="file" accept=".xlsx,.csv,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" class="sr" data-bexio-upload aria-label="bexio-Export wählen (Excel oder CSV)"></label></div></section>';
    html += '<section class="box is-raised"><h2>2. Probelauf und Import</h2>' +
      (st.imported ? '<p class="is-muted">Bisher mit bexio verknüpft: ' + st.imported + ' Kontakte.</p>' : '') +
      (f ? '' : '<p class="is-muted">Zuerst die Datei hochladen.</p>') +
      '<div class="form-end"><button type="button" class="button' + (bexioState.report && bexioState.report.dryRun && f ? '' : ' is-primary') + '" data-action="bexio-dry"' + (f ? '' : ' disabled') + '>Probelauf</button>' +
      (bexioState.report && bexioState.report.dryRun && f ? '<button type="button" class="button is-primary" data-action="bexio-run">Import starten</button>' : '') +
      (f ? '<button type="button" class="button is-text is-danger" data-action="bexio-file-delete">Datei entfernen</button>' : '') + '</div></section>';
    if (bexioState.report) html += bexioReportHtml(bexioState.report);
    return html;
  }

  function viewImport() {
    var html = header('Zoho-Import', { sub: 'Kontakte und Abschlüsse aus Zoho einmalig ins CRM übernehmen. Jeder Abschluss wird eine Buchung.' });
    html += '<p><a class="more" href="#bexio">Adressen aus bexio abgleichen ›</a></p>';
    if (!LIVE) return html + empty('Nur im echten CRM', 'Der Import läuft auf horseandmind.ch – in der Demo gibt es nichts zu importieren.');
    if (!importState.status && !importState.loading && !importState.error) loadImportStatus();
    html += '<section class="box is-raised"><h2>So geht’s</h2><ol class="steps-list">' +
      '<li>In Zoho <strong>Kontakte</strong> und <strong>Abschlüsse</strong> als CSV exportieren (Einstellungen → Datenadministration → Export).</li>' +
      '<li>Zuerst die <strong>Kontakte</strong> hochladen und die Spalten zuordnen, dann die <strong>Abschlüsse</strong>. Die Dateien liegen in einem geschützten Ordner ausserhalb der Website.</li>' +
      '<li><strong>Probelauf</strong> starten und den Bericht prüfen. Dabei wird nichts gespeichert.</li>' +
      '<li><strong>Import starten</strong>. Danach werden die Dateien automatisch gelöscht. Ein zweiter Import legt nichts doppelt an.</li></ol></section>';
    var st = importState.status;
    if (importState.error) html += '<p class="message is-danger">' + esc(importState.error) + '</p>';
    if (!st) return html + skeleton('form', true);
    html += importStep(1, 'contacts', 'Kontakte', st.contacts, st.fields.contacts, true);
    var contactsReady = st.contacts && st.contacts.mappingSaved;
    html += importStep(2, 'deals', 'Abschlüsse', st.deals, st.fields.deals, !!st.contacts);
    var dealsOk = !st.deals || st.deals.mappingSaved;
    var canRun = contactsReady && dealsOk;
    html += '<section class="box is-raised"><h2>3. Probelauf und Import</h2>' +
      (st.imported.contacts ? '<p class="is-muted">Bisher importiert: ' + st.imported.contacts + ' Kontakte, ' + st.imported.bookings + ' Buchungen. Ein weiterer Import legt nichts doppelt an.</p>' : '') +
      (canRun ? '' : '<p class="is-muted">' + (!st.contacts ? 'Zuerst die Kontakte hochladen.' : !contactsReady ? 'Zuerst die Zuordnung der Kontakte speichern.' : 'Zuerst die Zuordnung der Abschlüsse speichern.') + '</p>') +
      '<div class="form-end"><button type="button" class="button' + (importState.report && importState.report.dryRun && canRun ? '' : ' is-primary') + '" data-action="import-dry"' + (canRun ? '' : ' disabled') + '>Probelauf</button>' +
      (importState.report && importState.report.dryRun && canRun ? '<button type="button" class="button is-primary" data-action="import-run">Import starten</button>' : '') +
      (st.contacts || st.deals ? '<button type="button" class="button is-text is-danger" data-action="import-files-delete">Dateien entfernen</button>' : '') + '</div></section>';
    if (importState.report) html += reportHtml(importState.report);
    return html;
  }


  /* ---------- Rundmails (info mail to all contacts) ---------- */
  var MAIL_TEMPLATES = [
    { key: 'umzug', label: 'Vorlage «Umzug»', subject: 'Neue Wege, vertraute Hufe – Horse & Mind zieht um!',
      preheader: 'Ab dem 4. Januar 2027 findet ihr uns auf dem Svevatoka Hof in Eidberg bei Winterthur.',
      body: "# Neue Wege, vertraute Hufe – Horse & Mind zieht um!\n\n> Manchmal müssen wir vertraute Wege verlassen, um Raum für Neues zu schaffen.\n\nLiebe Kinder, liebe Eltern, liebe Kundinnen und Kunden\n\nDas Jahr neigt sich dem Ende zu und für Horse & Mind steht eine ganz besondere Veränderung bevor, die ich gerne mit euch teilen möchte.\n\nAm **19. Dezember 2026** verabschieden wir uns vom Binzenloo und ziehen mit unseren Pferden auf den **Svevatoka Hof in Eidberg bei Winterthur**.\n\nMit diesem Schritt geht für mich ein Herzensprojekt in Erfüllung: einen Ort mitzugestalten, an dem sich Menschen und Pferde begegnen, entfalten und gemeinsam wachsen dürfen.\n\n## 🌿 Ein Ort mit neuen Möglichkeiten\n\nMitten in der Natur entsteht ein Ort, der Raum für Entwicklung, Begegnung, Ruhe und Entdeckungen bietet.\n\nDer Svevatoka Hof bietet uns:\n- Grosszügige Weideflächen und naturnahe Umgebung\n- Pferdehaltung im vertrauten Herdenverband\n- Einen Roundpen und einen Schnitzelplatz\n- Neue Möglichkeiten für die Reitpädagogik und das pferdeunterstützte Coaching\n- Viel Raum für individuelle Erfahrungen, Bewegung und persönliche Entwicklung\n\nIch freue mich darauf, diesen Ort Schritt für Schritt mit Leben zu füllen und meine Vision von Horse & Mind weiterzuentwickeln.\n\n## 🐴 Neue Umgebung – vertraute Begleiter\n\nNatürlich ziehen auch unsere geliebten vierbeinigen Begleiter mit. Für sie beginnt ebenfalls ein spannendes neues Kapitel.\n\nDa die Pferde gemeinsam in ihrem vertrauten Herdenverband umziehen, dürfen sie die neue Umgebung miteinander entdecken und sich in ihrem eigenen Tempo einleben.\n\n## 💛 Was bleibt?\n\nAuch wenn sich unser Standort verändert, bleibt das Herz von Horse & Mind dasselbe:\n- Reitpädagogik für Kinder\n- Pferdeunterstütztes Coaching für Kinder, Jugendliche und Erwachsene\n- Individuelle Begleitung von Menschen mit ADHS und Autismus\n- Raum für Selbstvertrauen, Selbstwirksamkeit und emotionale Entwicklung\n- Ein wertschätzender Umgang mit Mensch und Pferd\n\nAuch am neuen Standort steht nicht die Leistung im Vordergrund, sondern der Mensch mit seiner ganz individuellen Persönlichkeit.\n\n## 📍 Die wichtigsten Informationen zum Umzug\n\n**Umzugstag:** Samstag, 19. Dezember 2026\n**Bisheriger Standort:** Binzenloo\n**Neuer Standort:** [Svevatoka Hof, Hulmenweg, 8405 Winterthur (Eidberg)](https://maps.app.goo.gl/A4p9aZjtK7ySLoTeA)\n**Wiederaufnahme aller Angebote:** Montag, 4. Januar 2027\n\nDie Zeit zwischen Weihnachten und Neujahr nutzen wir, um unseren Pferden die nötige Ruhe zum Ankommen und Einleben zu ermöglichen und den neuen Hof für euch vorzubereiten.\n\nAb dem 4. Januar 2027 freue ich mich, euch am neuen Standort begrüssen zu dürfen.\n\nDie genaue Anfahrtsbeschreibung, Parkplatzmöglichkeiten und alle weiteren organisatorischen Informationen erhaltet ihr rechtzeitig vor eurem ersten Besuch am Svevatoka Hof.\n\n## ✨ Abschied, Aufbruch und Vorfreude\n\nVeränderungen brauchen Mut, Vertrauen und manchmal auch ein wenig Geduld. Sie schenken uns aber auch die Möglichkeit, neue Perspektiven einzunehmen und über uns hinauszuwachsen.\n\nGenau das, was uns die Pferde in unserer täglichen Arbeit immer wieder lehren.\n\nIch möchte mich von Herzen für euer Vertrauen, eure Treue und die vielen wertvollen gemeinsamen Momente bedanken.\n\nIch freue mich unglaublich darauf, euch im neuen Jahr am Svevatoka Hof willkommen zu heissen, gemeinsam neue Erinnerungen zu schaffen und dieses besondere Kapitel mit euch zu erleben.\n\nBis dahin wünsche ich euch eine wunderschöne Adventszeit, besinnliche Weihnachten und einen guten Start in ein neues, aufregendes Jahr.\n\nVon Herzen\nManuela & die Pferde von Horse & Mind\n\n> Ein neuer Ort. Vertraute Herzen. Unzählige Möglichkeiten.\n\nManuela Pattynama\nwww.horseandmind.ch\n076 507 78 37" },
    { key: 'leer', label: 'Leere Rundmail', subject: 'Neuigkeiten von Horse & Mind', preheader: '',
      body: '# Titel\n\nLiebe Kinder, liebe Eltern, liebe Kundinnen und Kunden\n\nText …\n\nVon Herzen\nManuela' }
  ];
  var MAILING_STATUS = { draft: ['Entwurf', ''], queued: ['Wird gesendet', 'is-info'], sent: ['Gesendet', 'is-success', 'check'], cancelled: ['Gestoppt', 'is-danger', 'x'] };
  function mailing(id) { return M.mailings().filter(function (m) { return m.id === id; })[0] || null; }
  function mailingPill(m) { var s = MAILING_STATUS[m.status] || [m.status, '']; return tag(s[1], s[0], s[2]); }
  function audienceLine(a) {
    return '<strong>' + a.recipients + ' Kontakte</strong> mit E-Mail' + (a.unsubscribed ? ' · ' + a.unsubscribed + ' abgemeldet (bekommen nichts)' : '') + (a.noEmail ? ' · ' + a.noEmail + ' ohne gültige E-Mail' : '');
  }

  /** Same rules as Mailings::parse() on the server. */
  function parseMail(body) {
    var heading = '', blocks = [], group = null, m;
    function flush() { if (group) blocks.push([group[0], group[0] === 'ul' || group[0] === 'details' ? group[1] : group[1].join('\n')]); group = null; }
    String(body || '').split(/\r\n|\r|\n/).forEach(function (line) {
      var t = line.trim(), type, item;
      if (!t) { flush(); return; }
      if ((m = /^#\s+(.+)$/.exec(t))) { flush(); if (!heading && !blocks.length) heading = m[1]; else blocks.push(['h2', m[1]]); return; }
      if ((m = /^##+\s+(.+)$/.exec(t))) { flush(); blocks.push(['h2', m[1]]); return; }
      if ((m = /^[-*•]\s+(.+)$/.exec(t))) { type = 'ul'; item = m[1]; }
      else if ((m = /^>\s?(.*)$/.exec(t))) { type = 'quote'; item = m[1]; }
      else if ((m = /^\*\*([^*]+?)(?::\*\*|\*\*:)\s*(.+)$/.exec(t))) { type = 'details'; item = [m[1].trim(), m[2]]; }
      else { type = 'p'; item = t; }
      if (!group || group[0] !== type) { flush(); group = [type, []]; }
      group[1].push(item);
    });
    flush();
    return { heading: heading, blocks: blocks };
  }
  /** Close to MailLayout::html() – the test mail shows the real thing. */
  function mailPreview(m) {
    var SANS = "-apple-system,BlinkMacSystemFont,'Segoe UI',Helvetica,Arial,sans-serif", SERIF = "Georgia,'Times New Roman',serif";
    function inl(s) {
      var links = [];
      return esc(s).replace(/\[([^\]\n]+)\]\((https:\/\/[^\s()<>"]+)\)/g, function (_, t, u) { links.push('<a href="' + u + '" target="_blank" rel="noopener" style="color:#94554B;text-decoration:underline">' + t + '</a>'); return '\x01' + (links.length - 1) + '\x02'; })
        .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
        .replace(/([A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,})/g, '<a style="color:#94554B;text-decoration:none">$1</a>')
        .replace(/(^|[^\w+])((?:\+41|0)\s?\d{2}\s?\d{3}(?:\s?\d{2}){2})(?!\d)/g, '$1<a style="color:#94554B;text-decoration:none">$2</a>')
        .replace(/(^|[^\w.\/])((?:www\.)?horseandmind\.ch(?:\/[^\s<]*)?)/g, '$1<a style="color:#94554B;text-decoration:none">$2</a>')
        .replace(/\x01(\d+)\x02/g, function (_, i) { return links[+i] || ''; })
        .replace(/\n/g, '<br>');
    }
    var p = parseMail(m.body), card = '', P = 'margin:0 0 16px;font:16px/1.6 ' + SANS + ';color:#262318';
    if (p.heading) card += '<h1 style="margin:0 0 20px;font:400 28px/1.25 ' + SERIF + ';color:#262318">' + esc(p.heading) + '</h1>';
    p.blocks.forEach(function (b) {
      if (b[0] === 'h2') card += '<h2 style="margin:28px 0 12px;font:400 21px/1.3 ' + SERIF + ';color:#262318">' + inl(b[1]) + '</h2>';
      else if (b[0] === 'ul') card += '<ul style="margin:0 0 16px;padding:0 0 0 22px">' + b[1].map(function (i) { return '<li style="margin:0 0 6px;font:16px/1.6 ' + SANS + ';color:#262318">' + inl(i) + '</li>'; }).join('') + '</ul>';
      else if (b[0] === 'quote') card += '<p style="margin:0 0 20px;padding:2px 0 2px 16px;border-left:3px solid #C2847A;font:italic 18px/1.5 ' + SERIF + ';color:#94554B">' + inl(b[1]) + '</p>';
      else if (b[0] === 'details') card += '<div style="background:#FBF4F1;border:1px solid #ECDFCE;border-radius:12px;margin:4px 0 20px;padding:6px 20px">' + b[1].map(function (r, i) {
        return '<div style="padding:12px 0;' + (i ? 'border-top:1px solid #ECDFCE' : '') + '"><div style="font:600 12px/1.4 ' + SANS + ';letter-spacing:.06em;text-transform:uppercase;color:#686869;margin-bottom:2px">' + esc(r[0]) + '</div><div style="font:600 16px/1.5 ' + SANS + ';color:#262318">' + inl(r[1]) + '</div></div>';
      }).join('') + '</div>';
      else card += '<p style="' + P + '">' + inl(b[1]) + '</p>';
    });
    var logo = (CFG.base || '') + '/assets/img/logo/horseandmind-logo.svg';
    return '<!doctype html><html lang="de-CH"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="margin:0;background:#F5EAE8">' +
      '<div style="max-width:560px;margin:0 auto;padding:24px 12px"><div style="text-align:center;padding:0 0 20px"><img src="' + esc(logo) + '" width="120" alt="Horse &amp; Mind"></div>' +
      '<div style="background:#FFF;border:1px solid #ECDFCE;border-top:4px solid #C2847A;border-radius:12px;padding:28px 24px">' + card + '</div>' +
      '<p style="text-align:center;font:13px/1.6 ' + SANS + ';color:#686869;padding:20px 8px 0;margin:0">Horse &amp; Mind · Manuela Pattynama<br>Hegifeldstrasse 6B, 8404 Winterthur · horseandmind.ch<br><br>Du bekommst diese E-Mail, weil du bei Horse &amp; Mind angemeldet warst oder bist. Keine solchen E-Mails mehr? Antworte einfach mit «Abmelden».</p></div></body></html>';
  }
  function previewFrame(m) {
    return '<section class="box is-raised mail-preview-card"><div class="box-head"><h2>Vorschau</h2><span class="is-muted">Betreff: ' + esc(m.subject) + '</span></div>' +
      (m.preheader ? '<p class="is-muted">Vorschauzeile im Posteingang: ' + esc(m.preheader) + '</p>' : '') +
      '<iframe class="mail-preview" title="Vorschau der Rundmail" sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox" data-preview></iframe></section>';
  }
  function fillPreview(m) {
    var f = app.querySelector('[data-preview]');
    if (!f) return;
    f.srcdoc = mailPreview(m);
    f.onload = function () { try { f.style.height = (f.contentDocument.documentElement.scrollHeight + 4) + 'px'; } catch (e) {} };
  }

  function viewMailings() {
    var list = M.mailings(), a = M.mailingAudience();
    var html = header('Rundmails', { sub: 'Eine Info-E-Mail an alle Kontakte oder an ausgewählte Personen – zum Beispiel zum Umzug. Alle: ' + audienceLine(a) + '.' });
    html += '<section class="box is-raised"><h2>Neue Rundmail</h2><p class="is-muted">Mit einer Vorlage beginnen – den Text kannst du danach anpassen.</p><div class="actions">' +
      MAIL_TEMPLATES.map(function (t) { return '<button type="button" class="button' + (t.key === 'leer' ? '' : ' is-primary') + '" data-action="mailing-new" data-template="' + t.key + '">' + icon('plus') + esc(t.label) + '</button>'; }).join('') + '</div></section>';
    if (list.length) {
      html += '<h2 class="section-title">Bisher</h2><div class="box is-raised list">' + list.map(function (m) {
        var pr = m.progress || {}, info = m.status === 'draft' ? (m.audience && m.reach ? m.reach.recipients + ' ausgewählt · ' : '') + 'Zuletzt geändert ' + fmtAgo(m.updatedAt) : (pr.sent + ' von ' + m.recipients + ' gesendet' + (pr.failed ? ' · ' + pr.failed + ' fehlgeschlagen' : '') + (m.queuedAt ? ' · gestartet ' + fmtAgo(m.queuedAt) : ''));
        return '<a class="row" href="#rundmail/' + esc(m.id) + '"><span class="row-icon">' + icon('mail') + '</span><span class="row-main"><strong>' + esc(m.subject) + '</strong><span>' + esc(info) + '</span></span>' + mailingPill(m) + icon('next') + '</a>';
      }).join('') + '</div>';
    }
    return html;
  }

  /* The draft editor is a 4-step flow: #rundmail/<id>/<step>. Every step can be opened from the step bar;
     leaving a step saves what was changed there (text or recipients), so nothing gets lost. */
  var recipientsSeen = {}; // «Alle Kontakte» is the default: the step counts as done once it was looked at
  var MAIL_STEPS = [['text', 'Text'], ['empfaenger', 'Empfänger'], ['test', 'Testmail'], ['senden', 'Senden']];
  function mailingStep() {
    var s = location.hash.split('/')[2] || 'text';
    return MAIL_STEPS.some(function (x) { return x[0] === s; }) ? s : 'text';
  }
  function stepHref(m, s) { return '#rundmail/' + encodeURIComponent(m.id) + '/' + s; }
  function stepDone(m, s) {
    if (s === 'text') return !!(m.subject && m.body);
    if (s === 'empfaenger') return (!!m.audience || !!recipientsSeen[m.id]) && (m.reach || M.mailingAudience()).recipients > 0 && !(pickState && pickState.id === m.id && pickState.dirty);
    if (s === 'test') return !!m.tested;
    return false;
  }
  function stepBar(m, cur) {
    return '<nav class="wiz" aria-label="Schritte"><ol>' + MAIL_STEPS.map(function (s, i) {
      var on = s[0] === cur, done = !on && stepDone(m, s[0]);
      return '<li><a href="' + stepHref(m, s[0]) + '" data-step-go class="wiz-step' + (on ? ' is-current' : '') + (done ? ' is-done' : '') + '"' + (on ? ' aria-current="step"' : '') + '>' +
        '<span class="wiz-num" aria-hidden="true">' + (done ? icon('check') : i + 1) + '</span><span class="wiz-label">' + s[1] + (done ? '<span class="sr"> (erledigt)</span>' : '') + '</span></a></li>';
    }).join('') + '</ol></nav>';
  }
  function stepNav(m, cur, nextLabel, opts) {
    opts = opts || {};
    var i = MAIL_STEPS.map(function (s) { return s[0]; }).indexOf(cur), prev = MAIL_STEPS[i - 1], next = MAIL_STEPS[i + 1];
    return '<div class="wiz-nav">' + (prev ? '<a class="button" href="' + stepHref(m, prev[0]) + '" data-step-go>' + icon('back') + 'Zurück</a>' : '<span></span>') +
      (next ? (opts.disabled ? '<span class="wiz-hint is-muted">' + opts.disabled + '</span>' : '<a class="button is-primary" href="' + stepHref(m, next[0]) + '" data-step-go>' + esc(nextLabel) + icon('next') + '</a>') : '') + '</div>';
  }
  function audienceSummary(m) {
    var a = m.reach || M.mailingAudience();
    return (m.audience ? 'Ausgewählte Personen: ' : 'Alle Kontakte: ') + audienceLine(a);
  }

  function viewMailing(id) {
    var m = mailing(id);
    if (!m) return header('Nicht gefunden', { back: ['#rundmails', 'Rundmails'] });
    var a = m.reach || M.mailingAudience(), pr = m.progress || {};
    if (m.status !== 'draft') {
      var html = header(m.subject, { back: ['#rundmails', 'Rundmails'], sub: mailingPill(m) });
      var done = pr.sent + pr.failed + pr.cancelled;
      html += '<section class="box is-raised"><h2>Versand</h2>' + progress(pr.sent, m.recipients, 'Gesendet') +
        '<dl class="dl"><dt>Empfänger</dt><dd>' + m.recipients + '</dd><dt>Gesendet</dt><dd>' + pr.sent + '</dd>' +
        (pr.pending ? '<dt>Noch in der Warteschlange</dt><dd>' + pr.pending + ' <span class="is-muted">(etwa 100 pro Stunde, damit der Mailserver nicht blockiert)</span></dd>' : '') +
        (pr.failed ? '<dt>Fehlgeschlagen</dt><dd>' + pr.failed + ' <span class="is-muted">(Adresse prüfen)</span></dd>' : '') +
        (pr.cancelled ? '<dt>Gestoppt</dt><dd>' + pr.cancelled + '</dd>' : '') +
        (m.status !== 'queued' || !pr.pending ? '<dt>Rückläufer</dt><dd><a class="more" href="#unzustellbar">Unzustellbare Adressen eintragen ›</a></dd>' : '') +
        (m.status !== 'queued' || !pr.pending ? '<dt>Nicht angekommen?</dt><dd><a class="more" href="#nachsenden/' + encodeURIComponent(m.id) + '">Nochmals senden an alle, die sie nicht bekommen haben ›</a></dd>' : '') +
        (m.queuedAt ? '<dt>Gestartet</dt><dd>' + esc(fmtDay(m.queuedAt.slice(0, 10))) + ', ' + esc(m.queuedAt.slice(11, 16)) + '</dd>' : '') + '</dl>' +
        (m.status === 'queued' ? '<p><button type="button" class="button" data-action="mailing-cancel" data-id="' + esc(m.id) + '">' + icon('x') + 'Versand stoppen</button></p>' : '') +
        (done < m.recipients && m.status === 'queued' ? '<p class="is-muted">Du kannst das Fenster schliessen – der Server sendet weiter.</p>' : '') + '</section>';
      return html + previewFrame(m);
    }
    var step = mailingStep();
    var html = header('Rundmail vorbereiten', { back: ['#rundmails', 'Rundmails'], sub: mailingPill(m) + ' <span>' + esc(m.subject) + '</span>',
      action: '<button type="button" class="button is-text is-danger" data-action="mailing-delete" data-id="' + esc(m.id) + '">' + icon('trash') + 'Entwurf löschen</button>' });
    html += stepBar(m, step);

    if (step === 'text') {
      html += '<div class="wiz-split"><form class="box is-raised form-grid" data-form="mailing" data-id="' + esc(m.id) + '" novalidate>' +
        '<div class="field--wide"><h2>1. Text</h2><p class="is-muted">Was in der E-Mail steht. Die Vorschau zeigt sofort, wie sie aussieht.</p>' +
        '<p class="wiz-jump"><button type="button" class="button is-text" data-action="mailing-jump-preview">Zur Vorschau ↓</button></p></div>' +
        field('subject', 'Betreff', m.subject, { required: true, wide: true }) +
        field('preheader', 'Vorschauzeile (erscheint im Posteingang nach dem Betreff)', m.preheader, { wide: true }) +
        '<div class="field field--wide"><label for="f-body">Text <span class="req" aria-hidden="true">*</span></label><textarea id="f-body" name="body" class="textarea mail-body" rows="18" spellcheck="true">' + esc(m.body) + '</textarea></div>' +
        '<details class="field--wide mail-help"><summary>So formatierst du den Text</summary><ul>' +
        '<li><code># Titel</code> – Haupttitel (erste Zeile)</li><li><code>## Zwischentitel</code> – neuer Abschnitt, Emojis gehen 🌿</li>' +
        '<li><code>- Punkt</code> – Aufzählung</li><li><code>&gt; Satz</code> – hervorgehobener Satz</li>' +
        '<li><code>**Umzugstag:** Samstag, 19. Dezember</code> – Zeilen untereinander werden zur Info-Karte</li><li><code>**fett**</code> – fett</li><li><code>[Text](https://…)</code> – Link, z.B. zu Google Maps</li>' +
        '<li>Leerzeile = neuer Absatz. Webadresse, E-Mail und Telefonnummer werden automatisch klickbar.</li></ul></details>' +
        formError() + '<div class="form-end"><button class="button" type="submit">Speichern</button><span class="message is-success is-small" data-saved hidden>Gespeichert</span></div></form>' +
        previewFrame(m) + '</div>';
      return html + stepNav(m, step, 'Weiter: Empfänger');
    }
    if (step === 'empfaenger') {
      recipientsSeen[m.id] = true;
      return html + pickerCard(m) + stepNav(m, step, 'Weiter: Testmail');
    }
    if (step === 'test') {
      html += '<section class="box is-raised"><h2>3. Testmail an dich</h2><p>Bevor die Rundmail rausgeht, schickst du sie dir selbst – so siehst du sie genau so, wie sie ankommt. Am besten auf dem Handy und am Computer anschauen.</p>' +
        '<p class="is-muted">Nach jeder Änderung am Text braucht es eine neue Testmail.</p>' +
        '<p class="wiz-test"><button type="button" class="button' + (m.tested ? '' : ' is-primary') + '" data-action="mailing-test" data-id="' + esc(m.id) + '">' + icon('mail') + (m.tested ? 'Nochmals senden' : 'Testmail an mich senden') + '</button>' +
        (m.tested ? '<span class="tag is-success">' + icon('check') + 'Testmail gesendet</span>' : '') + '</p>' +
        stepNav(m, step, 'Weiter: Senden', { disabled: m.tested ? '' : 'Zuerst die Testmail senden.' }) + '</section>';
      return html + previewFrame(m);
    }
    // senden: summary of the three steps, each with a link back, then the confirmation
    var ok = { text: stepDone(m, 'text'), test: !!m.tested }, ready = ok.text && ok.test && a.recipients > 0;
    function row(s, label, value, good, fix) {
      return '<li class="wiz-check' + (good ? ' is-ok' : ' is-missing') + '"><span class="wiz-check-icon" aria-hidden="true">' + icon(good ? 'check' : 'x') + '</span>' +
        '<span class="wiz-check-main"><strong>' + label + '</strong><span>' + value + '</span></span><a class="button is-text" href="' + stepHref(m, s) + '" data-step-go>' + (good ? 'Ändern' : fix) + '</a></li>';
    }
    html += '<form class="box is-raised form-grid" data-form="mailing-send" data-id="' + esc(m.id) + '" novalidate><h2 class="field--wide">4. Senden</h2>' +
      '<ul class="field--wide wiz-checks">' +
      row('text', 'Betreff', esc(m.subject), ok.text, 'Text schreiben') +
      row('empfaenger', 'Empfänger', audienceSummary(m), a.recipients > 0, 'Empfänger wählen') +
      row('test', 'Testmail', m.tested ? 'gesendet und angeschaut' : 'noch nicht gesendet (nach jeder Änderung neu)', ok.test, 'Testmail senden') + '</ul>' +
      '<p class="field--wide is-muted">Jede Person bekommt eine eigene E-Mail (niemand sieht die anderen Adressen), Antworten kommen in dein Postfach. Versand in Etappen, etwa 100 pro Stunde – bei ' + a.recipients + ' Kontakten also rund ' + Math.max(1, Math.ceil(a.recipients / 100)) + ' Stunde(n). Wer mit «Abmelden» antwortet: beim Kontakt «Keine Rundmails» ankreuzen.</p>' +
      (ready ? field('confirm', 'Zur Bestätigung die Anzahl eintippen: ' + a.recipients, '', { inputmode: 'numeric', required: true }) +
        formError() + '<div class="form-end"><button class="button is-primary" type="submit">' + icon('mail') + 'Jetzt an ' + a.recipients + ' Kontakte senden</button></div>'
        : '<p class="field--wide"><strong>Noch nicht bereit:</strong> erledige zuerst, was oben fehlt.</p>') + '</form>';
    return html + stepNav(m, step);
  }

  /* Leaving a step saves what changed there; then go to the step that was clicked. */
  app.addEventListener('click', function (e) {
    var link = e.target.closest('[data-step-go]');
    if (!link || e.metaKey || e.ctrlKey || e.shiftKey) return;
    var href = link.getAttribute('href'), id = decodeURIComponent((location.hash.split('/')[1] || ''));
    var form = app.querySelector('[data-form="mailing"]'), pending = null;
    if (form && mailingDirty) {
      var v = values(form);
      if (!String(v.subject || '').trim() || !String(v.body || '').trim()) { e.preventDefault(); say('Betreff und Text dürfen nicht leer sein.', true); return; }
      pending = save(M.updateMailing(id, { subject: v.subject, preheader: v.preheader, body: v.body }), form, 'Gespeichert').then(function () { mailingDirty = false; });
    } else if (pickState && pickState.id === id && pickState.dirty && app.querySelector('[data-picker]')) {
      var ids = Object.keys(pickState.ids).filter(function (x) { return M.contact(x); });
      if (pickState.mode === 'pick' && !ids.length) { e.preventDefault(); say('Bitte wähle mindestens eine Person aus.', true); return; }
      var st = pickState;
      pending = save(M.updateMailing(id, { audience: st.mode === 'all' ? null : { contactIds: ids } }), null, 'Empfänger gespeichert').then(function () { st.dirty = false; });
    }
    if (!pending) return;
    e.preventDefault();
    pending.then(function () { if (location.hash === href) render(true); else location.hash = href; }, function () {});
  });

  app.addEventListener('change', function (e) {
    var box = e.target.closest('[data-nomail]');
    if (!box) return;
    var on = box.checked;
    save(M.updateContact(box.getAttribute('data-nomail'), { noMail: on }), null, on ? 'Bekommt keine Rundmails mehr' : 'Bekommt wieder Rundmails').then(function () { render(true); }, function () { box.checked = !on; });
  });

  /* Recipients of one Rundmail: all contacts, or picked by hand (search + filter by what they booked). */
  var pickState = null; // { id, mode: 'all'|'pick', ids: {c_1: true}, q, filter, dirty }
  function pickFor(m) {
    if (!pickState || pickState.id !== m.id) {
      var ids = {};
      ((m.audience && m.audience.contactIds) || []).forEach(function (x) { ids[x] = true; });
      pickState = { id: m.id, mode: m.audience ? 'pick' : 'all', ids: ids, q: '', filter: '', dirty: false };
    }
    return pickState;
  }
  var EMAIL_OK = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
  function pickFilters() {
    var kinds = {}, camps = {};
    M.data().bookings.forEach(function (b) { kinds[b.kind] = 1; if (b.campId) camps[b.campId] = 1; });
    var opts = [['', 'Alle Kontakte'], ['kids', 'Mit Kindern']];
    Object.keys(KIND_LABEL).forEach(function (k) { if (kinds[k]) opts.push(['kind:' + k, 'Gebucht: ' + KIND_LABEL[k]]); });
    Object.keys(camps).forEach(function (cid) { var c = M.camp(cid); opts.push(['camp:' + cid, 'Camp: ' + (c ? c.title + (c.label ? ' (' + c.label + ')' : '') : cid)]); });
    return opts;
  }
  function pickMatches(c, st) {
    if (st.q) {
      var hay = (fullName(c) + ' ' + (c.email || '') + ' ' + (c.city || '')).toLowerCase();
      if (st.q.toLowerCase().split(/\s+/).some(function (w) { return w && hay.indexOf(w) === -1; })) return false;
    }
    if (!st.filter) return true;
    if (st.filter === 'kids') return M.childrenOf(c.id).length > 0;
    var f = st.filter.split(':'), bs = M.bookingsOf(c.id);
    return bs.some(function (b) { return f[0] === 'kind' ? b.kind === f[1] : b.campId === f[1]; });
  }
  function reachable(c) { return !c.noMail && EMAIL_OK.test(String(c.email || '').trim()); }
  function pickVisible(st) {
    return M.data().contacts.filter(function (c) { return pickMatches(c, st); })
      .sort(function (a, b) { return (a.lastName + a.firstName).localeCompare(b.lastName + b.firstName, 'de'); });
  }
  function pickCount(st) {
    var n = 0, r = 0;
    M.data().contacts.forEach(function (c) { if (st.ids[c.id]) { n++; if (reachable(c)) r++; } });
    return [n, r];
  }
  function pickListHtml(st) {
    var list = pickVisible(st), cnt = pickCount(st);
    var rows = list.map(function (c) {
      var ok = reachable(c), why = c.noMail ? 'abgemeldet' : !ok ? 'keine gültige E-Mail' : '';
      var tags = M.bookingsOf(c.id).map(function (b) { return KIND_LABEL[b.kind] || b.kind; }).filter(function (x, i, a) { return a.indexOf(x) === i; }).join(' · ');
      return '<label class="pick-row' + (ok ? '' : ' is-off') + '"><input type="checkbox" data-pick-id="' + esc(c.id) + '"' + (st.ids[c.id] ? ' checked' : '') + (ok ? '' : ' disabled') + '>' +
        '<span class="pick-main"><strong>' + esc(fullName(c)) + '</strong><span class="is-muted">' + esc(c.email || '–') + (why ? ' · ' + why : '') + '</span></span>' +
        (tags ? '<span class="pick-tags is-muted">' + esc(tags) + '</span>' : '') + '</label>';
    }).join('');
    return '<p class="pick-count" aria-live="polite"><strong>' + cnt[1] + ' ausgewählt</strong>' + (cnt[0] > cnt[1] ? ' <span class="is-muted">(+' + (cnt[0] - cnt[1]) + ' ohne E-Mail oder abgemeldet – bekommen nichts)</span>' : '') +
      ' · <span class="is-muted">' + list.length + ' angezeigt</span></p>' +
      (rows ? '<div class="pick-list">' + rows + '</div>' : '<p class="a-empty-line">Niemand passt zu Suche und Filter.</p>');
  }
  function pickerCard(m) {
    var st = pickFor(m), all = M.mailingAudience();
    var html = '<section class="box is-raised" data-picker data-id="' + esc(m.id) + '"><div class="box-head"><h2>2. Empfänger</h2>' +
      (st.dirty ? '<span class="tag is-warning">nicht gespeichert</span>' : '') + '</div>' +
      '<div class="pick-mode" role="radiogroup" aria-label="Wer bekommt die Rundmail?">' +
      '<label class="checkbox"><input type="radio" name="pick-mode" value="all"' + (st.mode === 'all' ? ' checked' : '') + '> Alle Kontakte <span class="is-muted">(' + all.recipients + ' mit E-Mail)</span></label>' +
      '<label class="checkbox"><input type="radio" name="pick-mode" value="pick"' + (st.mode === 'pick' ? ' checked' : '') + '> Personen auswählen</label></div>';
    if (st.mode === 'pick') {
      html += '<div class="pick-tools"><div class="field"><label for="pick-q">Suchen</label><input class="input" id="pick-q" type="search" data-pick-search value="' + esc(st.q) + '" placeholder="Name, E-Mail, Ort" autocomplete="off"></div>' +
        '<div class="field"><label for="pick-f">Filter</label><span class="select"><select id="pick-f" data-pick-filter>' + pickFilters().map(function (o) { return '<option value="' + esc(o[0]) + '"' + (o[0] === st.filter ? ' selected' : '') + '>' + esc(o[1]) + '</option>'; }).join('') + '</select>' + icon('down') + '</span></div></div>' +
        '<div class="actions"><button type="button" class="button is-small" data-action="pick-all" aria-label="Alle angezeigten auswählen">' + icon('check') + 'Alle wählen</button>' +
        '<button type="button" class="button is-small" data-action="pick-none">' + icon('x') + 'Alle angezeigten abwählen</button></div>' +
        '<div data-pick-list>' + pickListHtml(st) + '</div>';
    }
    html += '<div class="form-end"><button type="button" class="button" data-action="pick-save" data-id="' + esc(m.id) + '">Empfänger speichern</button></div></section>';
    return html;
  }
  function refreshPick(full) {
    if (full) { render(true); return; }
    var box = app.querySelector('[data-pick-list]');
    if (box) box.innerHTML = pickListHtml(pickState);
  }
  app.addEventListener('input', function (e) {
    if (!e.target.hasAttribute || !e.target.hasAttribute('data-merge-search')) return;
    mergeQuery = e.target.value;
    var mc = M.contact(decodeURIComponent(location.hash.split('/')[1] || '')), box = app.querySelector('[data-merge-list]');
    if (mc && box) box.innerHTML = mergeOptions(mc);
    var lg = app.querySelector('[data-merge-legend]'); if (lg) lg.textContent = mergeQuery.trim() ? 'Treffer' : 'Ähnliche Kontakte';
  });
  app.addEventListener('input', function (e) {
    if (!pickState) return;
    if (e.target.matches('[data-pick-search]')) { pickState.q = e.target.value; refreshPick(); }
  });
  app.addEventListener('change', function (e) {
    if (!pickState) return;
    var t = e.target;
    if (t.matches('[data-pick-filter]')) { pickState.filter = t.value; refreshPick(); }
    else if (t.matches('input[name="pick-mode"]')) { pickState.mode = t.value; pickState.dirty = true; refreshPick(true); }
    else if (t.matches('[data-pick-id]')) {
      if (t.checked) pickState.ids[t.getAttribute('data-pick-id')] = true; else delete pickState.ids[t.getAttribute('data-pick-id')];
      pickState.dirty = true;
      // only the counter and the save button change – the list stays, so focus stays on this checkbox
      var cnt = app.querySelector('.pick-count'); if (cnt) cnt.outerHTML = pickListHtml(pickState).match(/^<p class="pick-count"[\s\S]*?<\/p>/)[0];
    }
  });
  app.addEventListener('click', function (e) {
    var t = e.target.closest('[data-action^="pick-"]');
    if (!t || !pickState) return;
    var a = t.getAttribute('data-action');
    if (a === 'pick-all' || a === 'pick-none') {
      pickVisible(pickState).forEach(function (c) { if (a === 'pick-none') delete pickState.ids[c.id]; else if (reachable(c)) pickState.ids[c.id] = true; });
      pickState.dirty = true; refreshPick();
    }
    if (a === 'pick-save') {
      var ids = Object.keys(pickState.ids).filter(function (id) { return M.contact(id); });
      if (pickState.mode === 'pick' && !ids.length) { say('Bitte wähle mindestens eine Person aus.', true); return; }
      var st = pickState;
      save(M.updateMailing(t.getAttribute('data-id'), { audience: st.mode === 'all' ? null : { contactIds: ids } }), null, 'Empfänger gespeichert')
        .then(function () { st.dirty = false; render(true); }, function () {});
    }
  });

  var mailingDirty = false, previewTimer;
  app.addEventListener('input', function (e) {
    var form = e.target.closest('[data-form="mailing"]');
    if (!form) return;
    mailingDirty = true;
    var sv = form.querySelector('[data-saved]'); if (sv) sv.hidden = true;
    clearTimeout(previewTimer);
    previewTimer = setTimeout(function () { var v = values(form); fillPreview({ subject: v.subject, preheader: v.preheader, body: v.body }); }, 300);
  });

  /* ---------- router ---------- */
  var TAB_OF = { heute: 'heute', anfragen: 'anfragen', anfrage: 'anfragen', neu: 'anfragen', aufgaben: 'aufgaben', aufgabe: 'aufgaben', 'aufgabe-neu': 'aufgaben',
    termine: 'termine', verfuegbarkeit: 'termine', camps: 'camps', camp: 'camps', kontakte: 'kontakte', kontakt: 'kontakte', 'kontakt-loeschen': 'kontakte', 'kontakt-zusammenfuehren': 'kontakte', konto: 'konto', mehr: 'mehr', team: 'team', person: 'team', 'person-neu': 'team', stall: 'stall', pferd: 'stall', 'pferd-neu': 'stall', import: 'import', bexio: 'import', rundmails: 'rundmails', rundmail: 'rundmails', unzustellbar: 'rundmails', nachsenden: 'rundmails' };
  // On phones these live behind «Mehr»
  var UNDER_MORE = { termine: 1, camps: 1, konto: 1, mehr: 1, team: 1, stall: 1, import: 1, bexio: 1, rundmails: 1 };
  var current = '';
  /** A re-render replaces the pressed button: this finds its successor again, so the keyboard keeps its place. */
  var refocus = '';
  function focusKey(el) {
    if (!el || el.tagName !== 'BUTTON' || !app.contains(el)) return '';
    return ['data-action', 'data-status', 'data-filter', 'data-task-filter', 'data-id', 'data-wd', 'data-i', 'data-date'].reduce(function (sel, k) {
      return el.hasAttribute(k) ? sel + '[' + k + '="' + CSS.escape(el.getAttribute(k)) + '"]' : sel;
    }, '');
  }
  function render(keepFocus) {
    var back = keepFocus ? focusKey(document.activeElement) || refocus : '';
    refocus = '';
    var hash = location.hash.replace(/^#/, '') || 'heute';
    var parts = hash.split('/'), route = parts[0], id = decodeURIComponent(parts[1] || '');
    if (route === 'kontakt-bearbeiten') { // old edit page: fields now edit in place on the contact
      route = 'kontakt'; hash = 'kontakt/' + parts[1];
      history.replaceState(null, '', '#' + hash);
    }
    if (route !== 'verfuegbarkeit') draft = null;
    if (hash !== current) { ie = null; ieSaved = null; }
    var views = {
      anfragen: viewInbox, anfrage: viewBooking, termine: viewAppointments, verfuegbarkeit: viewAvailability,
      camps: viewCamps, camp: viewCamp, kontakte: viewContacts, kontakt: viewContact,
      'kontakt-loeschen': viewContactDelete, 'kontakt-zusammenfuehren': viewContactMerge, neu: viewNewBooking, konto: viewAccount,
      heute: viewToday, aufgaben: viewTasks, aufgabe: viewTaskForm, 'aufgabe-neu': viewTaskForm, mehr: viewMore,
      team: viewTeam, person: viewMember, 'person-neu': viewMemberNew, stall: viewStable, pferd: viewHorse, 'pferd-neu': viewHorseNew, import: viewImport, bexio: viewBexio, rundmails: viewMailings, rundmail: viewMailing, unzustellbar: viewBounces, nachsenden: viewResend
    };
    app.innerHTML = (views[route] || viewToday)(id);
    if (route === 'rundmail' && mailing(id)) fillPreview(mailing(id));
    app.classList.toggle('is-wide', route === 'kontakte' || route === 'kontakt' || (route === 'rundmail' && mailingStep() === 'text' && !!mailing(id) && mailing(id).status === 'draft'));
    if (route === 'kontakte') syncSelection(); else if (route !== 'kontakt') contactSel = {};
    var tab = TAB_OF[route] || 'heute';
    document.querySelectorAll('.a-tabs a').forEach(function (a) {
      var t = a.getAttribute('data-tab');
      if (t === tab || (t === 'mehr' && UNDER_MORE[tab])) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current');
    });
    var dueN = openTasks().filter(function (t) { return t.due <= M.today(); }).length;
    var dueBadge = document.querySelector('[data-count-due]');
    if (dueBadge) { dueBadge.hidden = !dueN; dueBadge.textContent = dueN; dueBadge.setAttribute('aria-label', dueN + ' fällig'); }
    var n = M.data().bookings.filter(function (b) { return b.status === 'neu'; }).length;
    var badge = document.querySelector('[data-count-new]');
    badge.hidden = !n; badge.textContent = n;
    var h1 = app.querySelector('h1');
    document.title = (h1 ? h1.textContent + ' | ' : '') + 'CRM Horse & Mind';
    if (!keepFocus && hash !== current && h1) { h1.focus({ preventScroll: true }); window.scrollTo(0, 0); }
    var steps = app.querySelector('.steps'), on = steps && steps.querySelector('[aria-pressed="true"]');
    if (on && steps.scrollWidth > steps.clientWidth) steps.scrollLeft = on.offsetLeft - (steps.clientWidth - on.offsetWidth) / 2;
    if (back && document.activeElement === document.body) { var again = app.querySelector(back); if (again) again.focus({ preventScroll: true }); }
    syncScroll();
    current = hash;
  }
  window.addEventListener('hashchange', function () { if (ready) render(); });
  /* Column drag & drop: table headers (left/right) and the items in «Spalten» (up/down, grip handle).
     Pointer events, so mouse, pen and touch behave the same; a short move (< 6px) stays a click. */
  var colDrag = null;
  app.addEventListener('pointerdown', function (e) {
    if (e.button !== 0) return;
    var grip = e.target.closest('[data-grip]');
    var el = grip ? grip.closest('.col-item') : e.target.closest('.contacts th[data-col]');
    if (!el || (!grip && e.pointerType === 'touch')) return; // on touch, headers scroll; use the menu
    if (grip) e.preventDefault();
    colDrag = { el: el, key: el.getAttribute('data-col'), vertical: !!grip, x: e.clientX, y: e.clientY, active: false, target: null, id: e.pointerId };
  });
  document.addEventListener('pointermove', function (e) {
    var d = colDrag;
    if (!d || e.pointerId !== d.id) return;
    var dx = e.clientX - d.x, dy = e.clientY - d.y;
    if (!d.active) {
      if (Math.abs(d.vertical ? dy : dx) < 6) return;
      d.active = true; d.el.classList.add('is-dragging'); document.body.classList.add('is-col-dragging');
    }
    e.preventDefault();
    d.el.style.transform = d.vertical ? 'translateY(' + dy + 'px)' : 'translateX(' + dx + 'px)';
    // the other items (the dragged one follows the pointer, so it never counts as a target)
    var sibs = Array.prototype.slice.call(d.el.parentNode.children).filter(function (n) { return n !== d.el && n.hasAttribute('data-col'); });
    var pos = d.vertical ? e.clientY : e.clientX, target = sibs.length;
    for (var i = 0; i < sibs.length; i++) {
      var r = sibs[i].getBoundingClientRect(), mid = d.vertical ? r.top + r.height / 2 : r.left + r.width / 2;
      if (pos < mid) { target = i; break; }
    }
    sibs.forEach(function (n, i) { n.classList.toggle('drop-before', i === target); n.classList.toggle('drop-after', target === sibs.length && i === sibs.length - 1); });
    d.target = { before: sibs[target] ? sibs[target].getAttribute('data-col') : null, last: sibs.length ? sibs[sibs.length - 1].getAttribute('data-col') : null };
  }, { passive: false });
  function endColDrag(e, cancel) {
    var d = colDrag;
    if (!d || e.pointerId !== d.id) return;
    colDrag = null;
    if (!d.active) return;
    document.body.classList.remove('is-col-dragging');
    d.el.classList.remove('is-dragging'); d.el.style.transform = '';
    d.el.parentNode.querySelectorAll('.drop-before, .drop-after').forEach(function (n) { n.classList.remove('drop-before', 'drop-after'); });
    // swallow the click that follows a drag (it would sort the column)
    function stop(ev) { ev.stopPropagation(); ev.preventDefault(); }
    document.addEventListener('click', stop, { capture: true, once: true });
    setTimeout(function () { document.removeEventListener('click', stop, { capture: true }); }, 0);
    if (cancel || !d.target) return;
    // Visible headers can be a subset of all columns: place it before the column it was dropped on, or after the last one
    var all = orderedCols().map(function (c) { return c[0]; });
    var to = d.target.before ? all.indexOf(d.target.before) : all.indexOf(d.target.last) + 1;
    if (all.indexOf(d.key) < to) to--;
    moveCol(d.key, to); refreshColMenu(); refreshContacts();
  }
  document.addEventListener('pointerup', function (e) { endColDrag(e, false); });
  document.addEventListener('pointercancel', function (e) { endColDrag(e, true); });

  // Column chooser: close on outside click and Escape (focus back to its button)
  document.addEventListener('click', function (e) {
    app.querySelectorAll('details.dropdown[open]').forEach(function (d) { if (document.contains(e.target) && !d.contains(e.target)) d.open = false; /* re-rendered menu items are detached, not outside */ });
  });
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape' || document.querySelector('dialog[open]')) return;
    if (e.target.closest && e.target.closest('[data-form="ie"]')) { e.preventDefault(); ieClose(false); return; }
    var d = app.querySelector('details.dropdown[open]');
    if (d) { d.open = false; d.querySelector('summary').focus(); return; }
    if (selectedIds().length && app.querySelector('[data-bulk]')) bulkAction('clear');
  });
  // Re-render after data changes, but never under someone's fingers in a form.
  M.onChange(function () { if (ready && !app.querySelector('.ie.is-editing') && !/^#(verfuegbarkeit|kontakt-loeschen|kontakt-zusammenfuehren|neu|konto|aufgabe|person|pferd|import|bexio|rundmail\/)/.test(location.hash)) render(true); });

  /* ---------- saving ---------- */
  var toast = document.createElement('div');
  toast.className = 'message is-toast'; toast.setAttribute('role', 'status'); toast.hidden = true;
  document.body.appendChild(toast);
  var toastTimer;
  function say(text, isError) {
    toast.innerHTML = icon(isError ? 'alert' : 'check') + '<span>' + esc(text) + '</span>';
    toast.className = 'message is-toast' + (isError ? ' is-danger' : ''); toast.hidden = false;
    clearTimeout(toastTimer); toastTimer = setTimeout(function () { toast.hidden = true; }, isError ? 7000 : 2500);
  }
  function busy(btn, on) { if (!btn) return; btn.disabled = on; btn.classList.toggle('is-loading', on); if (on) btn.setAttribute('aria-busy', 'true'); else btn.removeAttribute('aria-busy'); }
  /** Run a write. from = the form or the button that started it: locked until the answer is there.
      On failure the German message appears in the form, else as a toast. */
  function save(promise, from, okText) {
    var form = from && from.tagName === 'FORM' ? from : null;
    var btn = form ? form.querySelector('button[type=submit]') : from;
    refocus = focusKey(document.activeElement) || (btn ? focusKey(btn) : '');
    busy(btn, true);
    var box = form && form.querySelector('[data-error]');
    if (box) box.hidden = true;
    return Promise.resolve(promise).then(function (r) {
      if (okText) say(okText);
      return r;
    }, function (e) {
      var msg = (e && e.userMessage) || 'Etwas ist schiefgelaufen.';
      if (box) { box.textContent = msg; box.hidden = false; box.scrollIntoView({ block: 'nearest' }); } else say(msg, true);
      throw e;
    }).finally(function () { busy(btn, false); });
  }
  function values(form) {
    var out = {};
    Array.prototype.forEach.call(form.elements, function (el) {
      if (!el.name || el.type === 'submit') return;
      if (el.type === 'checkbox') out[el.name] = el.checked;
      else if (el.type === 'radio') { if (el.checked) out[el.name] = el.value; }
      else out[el.name] = el.value;
    });
    return out;
  }

  /* ---------- inline editing (contact detail) ---------- */
  function ieRowEl(slot) {
    return slot && app.querySelector('.ie[data-ie-kind="' + slot.kind + '"][data-ie-key="' + slot.key + '"][data-ie-id="' + (window.CSS && CSS.escape ? CSS.escape(slot.id) : slot.id) + '"]');
  }
  function ieOpenRow(el, sure) {
    if (!el) return;
    var open = app.querySelector('.ie.is-editing');
    if (!sure && open && open !== el && ieDirty(open.querySelector('form'))) {
      askThen({ title: 'Änderung verwerfen?', body: 'Die Änderung bei «' + open.querySelector('dt').textContent + '» ist noch nicht gespeichert.', action: 'Verwerfen', danger: true }, function () { ieOpenRow(el, true); });
      return;
    }
    ie = { kind: el.getAttribute('data-ie-kind'), id: el.getAttribute('data-ie-id'), key: el.getAttribute('data-ie-key') };
    ieSaved = null;
    render(true);
    var f = ieRowEl(ie), inp = f && f.querySelector('input:not([type=hidden]), select, textarea');
    if (inp) {
      // Name group: start in the first name, not the salutation
      var first = f.querySelector('[name="firstName"]') || inp;
      first.focus();
      if (first.select && first.type !== 'number' && first.tagName !== 'SELECT') first.select();
      f.scrollIntoView({ block: 'nearest' });
    }
  }
  function ieDirty(form) {
    return !!form && Array.prototype.some.call(form.elements, function (el) { return el.name && el.value !== (el.tagName === 'SELECT' ? (el.querySelector('option[selected]') || el.options[0]).value : el.defaultValue); });
  }
  /** Close the open editor and give focus back to its row. */
  function ieClose(saved) {
    var slot = ie;
    ie = null; ieSaved = saved ? slot : null;
    render(true);
    var el = ieRowEl(slot), btn = el && el.querySelector('.ie-edit, .ie-add');
    if (btn) btn.focus();
    if (saved) setTimeout(function () { var r = ieRowEl(slot); if (r) r.classList.remove('is-saved'); if (ieSaved === slot) ieSaved = null; }, 1600);
  }
  function ieSave(form, v) {
    var kind = form.getAttribute('data-kind'), id = form.getAttribute('data-id'), key = form.getAttribute('data-key');
    if (!ieDirty(form)) { ieClose(false); return; }
    var box = form.querySelector('[data-error]');
    function fail(msg, name) {
      box.textContent = msg; box.hidden = false;
      var el = name && form.querySelector('[name="' + name + '"]');
      if (el) { el.setAttribute('aria-invalid', 'true'); el.focus(); }
    }
    Array.prototype.forEach.call(form.querySelectorAll('[aria-invalid]'), function (el) { el.removeAttribute('aria-invalid'); });
    if (kind === 'contact' && key === 'name' && !v.firstName.trim() && !v.lastName.trim()) return fail('Bitte gib einen Vor- oder Nachnamen ein.', 'firstName');
    if (kind === 'contact' && key === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v.email.trim())) return fail('Bitte gib eine gültige E-Mail-Adresse ein.', 'email');
    if (kind === 'contact' && key === 'email2' && v.email2.trim() && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v.email2.trim())) return fail('Bitte gib eine gültige E-Mail-Adresse ein.', 'email2');
    if (kind === 'child' && !v.name.trim()) return fail('Bitte gib den Namen des Kindes ein.', 'name');
    var p = kind === 'child' ? M.updateChild(id, v) : M.updateContact(id, v);
    save(p, form, 'Gespeichert').then(function () { ieClose(true); }, function () {
      var inp = form.querySelector('input, textarea'); if (inp) inp.focus();
    });
  }

  /* ---------- events ---------- */
  function bookingId() { return decodeURIComponent((location.hash.split('/')[1] || '')); }

  app.addEventListener('click', function (e) {
    var ba = e.target.closest('[data-bulk-act]');
    if (ba) { bulkAction(ba.getAttribute('data-bulk-act')); return; }
    var sel = e.target.closest('input[data-sel]');
    if (sel) {
      var sid = sel.getAttribute('data-sel'), i1 = visibleIds.indexOf(sid), i0 = visibleIds.indexOf(lastSel);
      // Shift-click selects (or clears) the whole range since the last box
      if (e.shiftKey && i0 !== -1 && i1 !== -1) setSel(visibleIds.slice(Math.min(i0, i1), Math.max(i0, i1) + 1), sel.checked);
      else setSel([sid], sel.checked);
      lastSel = sid; return;
    }
    if (e.target.closest('input[data-sel-all]')) {
      setSel(visibleIds, e.target.checked);
      return;
    }
    // A click anywhere in a contact's row opens the contact (the link on the name does it for keyboards)
    var ctr = e.target.closest('.contacts tbody tr');
    if (ctr && !e.target.closest('a, button, label, input') && !String(window.getSelection())) {
      var cl = ctr.querySelector('.c-name a');
      if (e.metaKey || e.ctrlKey) window.open(cl.href); else location.hash = cl.getAttribute('href');
      return;
    }
    var tf = e.target.closest('[data-task-filter]');
    if (tf) { taskFilter = tf.getAttribute('data-task-filter'); render(true); return; }
    var ieBtn = e.target.closest('[data-action="ie-open"], [data-action="ie-cancel"]');
    if (ieBtn) { if (ieBtn.getAttribute('data-action') === 'ie-cancel') ieClose(false); else ieOpenRow(ieBtn.closest('.ie')); return; }
    // A click on a row's empty space opens it too (not on links, not while selecting text to copy)
    var ieRowEl = e.target.closest('.ie:not(.is-editing)');
    if (ieRowEl && !e.target.closest('a, button') && !String(window.getSelection ? window.getSelection() : '')) { ieOpenRow(ieRowEl); return; }
    var t = e.target.closest('[data-action], [data-filter], [data-filter-link]');
    if (!t) return;
    if (t.hasAttribute('data-filter-link')) { inboxFilter = t.getAttribute('data-filter-link'); return; }
    if (t.hasAttribute('data-filter')) { inboxFilter = t.getAttribute('data-filter'); render(true); return; }
    var a = t.getAttribute('data-action');
    if (a === 'status') save(M.setStatus(bookingId(), t.getAttribute('data-status')), t, 'Status gespeichert').then(function () { render(true); }, function () {});
    if (a === 'waitlist') save(M.setWaitlist(bookingId(), t.getAttribute('data-value') === '1'), t, 'Gespeichert').then(function () { render(true); }, function () {});
    if (a === 'import-files-delete') askThen({ title: 'Hochgeladene Dateien löschen?', body: 'Die Dateien werden ohne Import gelöscht.', action: 'Dateien löschen', danger: true }, function () {
      save(M.importDeleteFiles(), t, 'Dateien entfernt').then(function (st) { importState.status = st; importState.report = null; render(true); }, function () {});
    });
    if (a === 'mailing-new') {
      var tp = MAIL_TEMPLATES.filter(function (x) { return x.key === t.getAttribute('data-template'); })[0];
      save(M.createMailing({ subject: tp.subject, preheader: tp.preheader, body: tp.body }), t, 'Entwurf angelegt').then(function (r) { location.hash = '#rundmail/' + r.id; }, function () {});
    }
    if (a === 'mailing-delete') {
      var dm = mailing(t.getAttribute('data-id')), dn = dm && dm.audience ? dm.audience.contactIds.length : 0;
      askThen({ title: 'Entwurf löschen?', body: '«' + (dm ? dm.subject : '') + '» wird gelöscht.' + (dn ? ' Die ausgewählten ' + dn + ' Empfängerinnen und Empfänger gehen damit auch verloren.' : '') +
        '\n\nZum Versenden nicht löschen – einfach «Senden» wählen.', action: 'Entwurf löschen', danger: true }, function () {
        save(M.deleteMailing(t.getAttribute('data-id')), t, 'Entwurf gelöscht').then(function () { location.hash = '#rundmails'; }, function () {});
      });
    }
    if (a === 'mailing-cancel') askThen({ title: 'Versand stoppen?', body: 'Wer die E-Mail schon bekommen hat, behält sie.', action: 'Versand stoppen', danger: true }, function () {
      save(M.cancelMailing(t.getAttribute('data-id')), t).then(function (r) { say('Gestoppt – ' + r.notSent + ' E-Mails nicht gesendet'); render(true); }, function () {});
    });
    if (a === 'mailing-jump-preview') { var pv = app.querySelector('.mail-preview-card'); if (pv) { pv.scrollIntoView({ behavior: 'smooth', block: 'start' }); pv.setAttribute('tabindex', '-1'); pv.focus({ preventScroll: true }); } }
    if (a === 'mailing-test') {
      var mf = app.querySelector('[data-form="mailing"]'), tid = t.getAttribute('data-id');
      var first = mailingDirty && mf ? (function () { var mv = values(mf); return M.updateMailing(tid, { subject: mv.subject, preheader: mv.preheader, body: mv.body }); })() : Promise.resolve();
      save(first.then(function () { mailingDirty = false; return M.testMailing(tid); }), t).then(function (r) {
        say(r && r.demo ? 'Demo: im Demo-Modus wird keine E-Mail gesendet' : 'Testmail an ' + r.to + ' gesendet'); render(true);
      }, function () {});
    }
    if (a === 'resend-run') {
      t.disabled = true; t.textContent = 'Wird erstellt …';
      save(M.resendMailing(resendState.id, resendState.text, 'run'), t, 'Entwurf erstellt – bitte Text prüfen, Testmail senden').then(function (r) { resendState = { id: '', text: '', report: null }; location.hash = '#rundmail/' + encodeURIComponent(r.id) + '/text'; }, function () { render(true); });
    }
    if (a === 'bounces-run') {
      var bn = plural(bounceState.report.mark.length, 'Kontakt', 'Kontakte');
      askThen({ title: bn + ' markieren?', body: bn + ' als «Keine Rundmails» markieren. Sie bekommen keine Rundmails mehr.', action: 'Markieren' }, function () {
        save(M.bounces(bounceState.text, 'run'), t).then(function (r) { bounceState.report = r; render(true); }, function () { render(true); });
      });
    }
    if (a === 'bexio-dry') {
      t.disabled = true; t.textContent = 'Probelauf läuft …';
      save(M.bexioRun('dry'), null).then(function (r) { bexioState.report = r; render(true); }, function () { render(true); });
    }
    if (a === 'bexio-run') askThen({ title: 'Jetzt importieren?', body: bexioState.report.counts['new'] + ' neue Kontakte werden gespeichert, die Datei danach gelöscht.', action: 'Importieren', careful: true }, function () {
      t.disabled = true; t.textContent = 'Import läuft …';
      save(M.bexioRun('run'), null, 'Import abgeschlossen').then(function (r) { bexioState.report = r; bexioState.status = null; loadBexioStatus(); render(true); }, function () { render(true); });
    });
    if (a === 'bexio-file-delete') askThen({ title: 'Hochgeladene Datei löschen?', body: 'Die Datei wird ohne Import gelöscht.', action: 'Datei löschen', danger: true }, function () {
      save(M.bexioDeleteFile(), t, 'Datei entfernt').then(function (st) { bexioState.status = st; bexioState.report = null; render(true); }, function () {});
    });
    if (a === 'import-refresh') { importState.status = null; importState.report = null; loadImportStatus(); render(true); }
    if (a === 'import-dry') {
      t.disabled = true; t.textContent = 'Probelauf läuft …';
      save(M.importRun('dry'), null).then(function (r) { importState.report = r; render(true); }, function () { render(true); });
    }
    if (a === 'import-run') askThen({ title: 'Jetzt importieren?', body: 'Die Daten werden gespeichert, die hochgeladenen Dateien danach gelöscht.', action: 'Importieren', careful: true }, function () {
      t.disabled = true; t.textContent = 'Import läuft …';
      save(M.importRun('run'), null, 'Import abgeschlossen').then(function (r) { importState.report = r; importState.status = null; loadImportStatus(); render(true); }, function () { render(true); });
    });
    if (a === 'horse-active') {
      var hv = t.getAttribute('data-value') === '1', hh2 = horseOf(t.getAttribute('data-id'));
      var change = hv ? { active: true } : (hh2 && hh2.kind === 'pension' && boardingOf(hh2.id) ? { to: M.today() } : { active: false });
      save(M.updateHorse(t.getAttribute('data-id'), change), t, hv ? 'Wieder aktiv' : (change.to ? 'Pension beendet' : 'Als ehemalig markiert')).then(function () { render(true); }, function () {});
    }
    if (a === 'horse-delete') askThen({ title: 'Pferd entfernen?', body: '«' + (horseOf(t.getAttribute('data-id')) || {}).name + '» wird entfernt.', action: 'Pferd entfernen', danger: true }, function () {
      save(M.deleteHorse(t.getAttribute('data-id')), t, 'Entfernt').then(function () { location.hash = '#stall'; }, function () {});
    });
    if (a === 'unassign') save(M.unassign(t.getAttribute('data-id')), t, 'Einsatz entfernt').then(function () { render(true); }, function () {});
    if (a === 'member-active') save(M.updateMember(t.getAttribute('data-id'), { active: t.getAttribute('data-value') === '1' }), t, t.getAttribute('data-value') === '1' ? 'Wieder aktiv' : 'Deaktiviert').then(function () { render(true); }, function () {});
    if (a === 'member-delete') askThen({ title: 'Person entfernen?', body: '«' + teamName(t.getAttribute('data-id')) + '» wird aus dem Team entfernt.', action: 'Person entfernen', danger: true }, function () {
      save(M.deleteMember(t.getAttribute('data-id')), t, 'Entfernt').then(function () { location.hash = '#team'; }, function () {});
    });
    if (a === 'paid') save(M.updateBooking(bookingId(), { paid: t.getAttribute('data-value') === '1' }), t, t.getAttribute('data-value') === '1' ? 'Als bezahlt markiert' : 'Zahlung zurückgesetzt').then(function () { render(true); }, function () {});
    if (a === 'task-done' || a === 'task-toggle') {
      var tk = M.tasks().filter(function (x) { return x.id === t.getAttribute('data-id'); })[0];
      if (tk) save(M.updateTask(tk.id, { done: !tk.doneAt }), t, tk.doneAt ? 'Wieder offen' : 'Erledigt').then(function () { render(true); }, function () {});
    }
    if (a === 'task-delete') askThen({ title: 'Aufgabe löschen?', body: '«' + (M.tasks().filter(function (x) { return x.id === t.getAttribute('data-id'); })[0] || {}).title + '» wird gelöscht.', action: 'Aufgabe löschen', danger: true }, function () {
      save(M.deleteTask(t.getAttribute('data-id')), t, 'Aufgabe gelöscht').then(function () { history.length > 1 ? history.back() : (location.hash = '#aufgaben'); }, function () {});
    });
    if (a === 'due-in') {
      var input = app.querySelector('#f-due');
      if (input) { var dt = new Date(M.today() + 'T12:00:00Z'); dt.setUTCDate(dt.getUTCDate() + +t.getAttribute('data-days')); input.value = dt.toISOString().slice(0, 10); }
    }
    if (a === 'followup') {
      var bk = M.booking(bookingId()), due3 = new Date(M.today() + 'T12:00:00Z'); due3.setUTCDate(due3.getUTCDate() + 3);
      save(M.createTask({ title: 'Nachfassen: ' + fullName(M.contact(bk.contactId)), type: 'anruf', due: due3.toISOString().slice(0, 10), bookingId: bk.id, assigneeId: myTeamId() }),
        null, 'Aufgabe in 3 Tagen erstellt').then(function () { render(true); }, function () {});
    }
    if (a === 'invite-resend') save(M.resendInvite(t.getAttribute('data-id')), t).then(function (r) {
      render(true);
      if (r && r.sent) say('Einladung neu gesendet'); else if (r && r.link) { var f2 = app.querySelector('[data-form="invite"]'); showInviteLink(f2, r, 'die Person'); }
    }, function () {});
    if (a === 'invite-revoke') askThen({ title: 'Einladung zurückziehen?', body: 'Der Link funktioniert dann nicht mehr.', action: 'Zurückziehen', danger: true }, function () {
      save(M.revokeInvite(t.getAttribute('data-id')), t, 'Einladung zurückgezogen').then(function () { render(true); }, function () {});
    });
    if (a === 'copy-link') {
      var key = t.parentNode.querySelector('.key');
      if (navigator.clipboard && key) navigator.clipboard.writeText(key.textContent).then(function () { t.textContent = 'Kopiert ✓'; }, function () {});
    }
    if (a === 'resend') save(M.resendMail(t.getAttribute('data-id')), t, 'E-Mail erneut gesendet').then(function () { render(true); }, function () {});
    if (a === 'logout') { M.logout().then(function () { ready = false; showLogin('Du bist abgemeldet.'); }); }
    if (a === 'range-add') {
      var wd = t.getAttribute('data-wd');
      var r = draft.hours[wd] = draft.hours[wd] || [];
      r.push(r.length ? [r[r.length - 1][1], addMin(r[r.length - 1][1], 120)] : ['09:00', '12:00']);
      render(true);
    }
    if (a === 'range-del') { draft.hours[t.getAttribute('data-wd')].splice(+t.getAttribute('data-i'), 1); render(true); }
    if (a === 'block-add') {
      var input = document.getElementById('block-date');
      if (input.value && draft.blocked.indexOf(input.value) === -1) draft.blocked.push(input.value);
      render(true);
    }
    if (a === 'block-del') { draft.blocked = draft.blocked.filter(function (d) { return d !== t.getAttribute('data-date'); }); render(true); }
    if (a === 'b-filter-reset') { bookingFilter = { product: '', year: '', q: '' }; render(true); }
    if (a === 'bookings-csv') {
      var drows = [['Name', 'E-Mail', 'Produkt', 'Art', 'Datum', 'Betrag CHF', 'Bezahlt am', 'Status', 'Warteliste', 'Quelle']];
      var curF = FILTERS.filter(function (f) { return f[0] === inboxFilter; })[0] || FILTERS[0];
      bookingBase().filter(curF[2]).forEach(function (b) {
        var c = M.contact(b.contactId) || {};
        drows.push([fullName(c), c.email || '', productOf(b), KIND_LABEL[b.kind] || b.kind, bookingDate(b), b.amount == null ? '' : b.amount, b.paidAt ? b.paidAt.slice(0, 10) : '', STATUS_LABEL[b.status], b.waitlist ? 'ja' : 'nein', b.source || '']);
      });
      downloadCSV('buchungen-' + M.today() + '.csv', drows);
    }
    if (a === 'contact-sort') {
      var sk = t.getAttribute('data-key');
      var col = CONTACT_COLS.filter(function (c) { return c[0] === sk; })[0];
      contactSort = contactSort.key === sk ? { key: sk, dir: contactSort.dir === 'asc' ? 'desc' : 'asc' } : { key: sk, dir: col[3] === 'text' ? 'asc' : 'desc' };
      store('hm-crm-contact-sort', contactSort); refreshContacts(sk);
    }
    if (a === 'contact-cols-reset') {
      setShownCols(phoneMq.matches ? PHONE_COLS : CONTACT_COLS.filter(function (c) { return c[2]; }).map(function (c) { return c[0]; }));
      contactOrder = []; store('hm-crm-contact-order', contactOrder);
      refreshColMenu(); refreshContacts();
    }
    if (a === 'contact-col-move') {
      var mk = t.getAttribute('data-key'), md = +t.getAttribute('data-dir');
      var idx = orderedCols().map(function (c) { return c[0]; }).indexOf(mk);
      moveCol(mk, idx + md); refreshColMenu(); refreshContacts();
      var again = app.querySelector('[data-action="contact-col-move"][data-key="' + mk + '"][data-dir="' + md + '"]');
      if (again && again.disabled) again = app.querySelector('[data-action="contact-col-move"][data-key="' + mk + '"]:not([disabled])');
      if (again) again.focus();
    }
    if (a === 'contacts-csv') contactsCSV(null);
    if (a === 'camp-csv') {
      var id = t.getAttribute('data-id'), camp = M.camp(id);
      var out = [['Kind', 'Alter', 'Hinweise', 'Elternteil', 'Mobile', 'E-Mail', 'Status', 'Warteliste', 'Betrag Buchung', 'Bezahlt']];
      M.data().bookings.filter(function (b) { return b.kind === 'camp' && b.campId === id && b.status !== 'abgesagt'; }).forEach(function (b) {
        var p = M.contact(b.contactId) || {};
        (b.childIds || []).forEach(function (kid) {
          var k = M.child(kid) || {};
          out.push([k.name, k.age, k.notes, fullName(p), p.phone, p.email, STATUS_LABEL[b.status], b.waitlist ? 'ja' : 'nein', b.amount == null ? '' : b.amount, b.paidAt ? b.paidAt.slice(0, 10) : 'nein']);
        });
      });
      downloadCSV('camp-' + (camp ? camp.start : id) + '.csv', out);
    }
  });

  app.addEventListener('change', function (e) {
    var cc = e.target.getAttribute && e.target.getAttribute('data-contact-col');
    if (cc) {
      setShownCols(CONTACT_COLS.map(function (c) { return c[0]; }).filter(function (k) { return k === cc ? e.target.checked : colOn(k); }));
      refreshContacts(); return;
    }
    if (e.target.hasAttribute && e.target.hasAttribute('data-contact-sort')) {
      var sv = e.target.value.split(':'); contactSort = { key: sv[0], dir: sv[1] };
      store('hm-crm-contact-sort', contactSort); refreshContacts(); return;
    }
    var bfk = e.target.getAttribute && e.target.getAttribute('data-b-filter');
    if (bfk) { bookingFilter[bfk] = e.target.value; render(true); return; }
    var mt = e.target.getAttribute && e.target.getAttribute('data-map-type');
    if (mt && importState.status) {
      var fileInfo = importState.status[mt], cc = fileInfo && fileInfo.columns.filter(function (c) { return c.name === e.target.value; })[0];
      var exCell = e.target.closest('.map-row').querySelector('[data-ex]');
      if (exCell) exCell.textContent = cc ? (cc.examples.join(' · ') || '(leer)') : '';
      return;
    }
    if (e.target.hasAttribute && e.target.hasAttribute('data-bexio-upload') && e.target.files && e.target.files[0]) {
      var blab = e.target.closest('label'), bspan = blab && blab.querySelector('span'); if (bspan) bspan.textContent = 'Lädt …';
      save(M.bexioUpload(e.target.files[0]), null, 'Datei hochgeladen').then(function (st) { bexioState.status = st; bexioState.report = null; render(true); }, function () { render(true); });
      return;
    }
    var up = e.target.getAttribute && e.target.getAttribute('data-upload');
    if (up && e.target.files && e.target.files[0]) {
      var lab = e.target.closest('label'), span = lab && lab.querySelector('span'); if (span) span.textContent = 'Lädt …';
      save(M.importUpload(up, e.target.files[0]), null, 'Datei hochgeladen').then(function (st) { importState.status = st; importState.report = null; render(true); }, function () { render(true); });
      return;
    }
    if (e.target.name === 'kind' && e.target.closest('[data-form="booking-new"]')) { newKind = e.target.value; render(true); }
    if (e.target.hasAttribute('data-task-person')) { taskPerson = e.target.value; render(true); }
    if (e.target.name === 'hkind' && e.target.closest('[data-form="horse-new"]')) { newHorseKind = e.target.value; render(true); }
  });

  var bookingSearchTimer;
  app.addEventListener('input', function (e) {
    if (e.target.id === 'b-q') {
      bookingFilter.q = e.target.value; clearTimeout(bookingSearchTimer);
      bookingSearchTimer = setTimeout(function () { render(true); var i = app.querySelector('#b-q'); if (i) { i.focus(); i.setSelectionRange(i.value.length, i.value.length); } }, 250);
      return;
    }
    if (e.target.id === 'q') {
      contactQuery = e.target.value;
      refreshContacts();
      return;
    }
    if (e.target.matches('input[type=time][data-wd]')) {
      var t = e.target;
      draft.hours[t.getAttribute('data-wd')][+t.getAttribute('data-i')][+t.getAttribute('data-end')] = t.value;
    }
  });

  app.addEventListener('submit', function (e) {
    var f = e.target.getAttribute('data-form');
    if (!f) return;
    e.preventDefault();
    var form = e.target, v = values(form);
    if (f === 'ie') { ieSave(form, v); return; }
    if (f === 'note') {
      if (!v.text.trim()) return;
      save(M.addNote(bookingId(), v.text), form, 'Notiz gespeichert').then(function () { render(true); }, function () {});
    }
    if (f === 'resend') {
      save(M.resendMailing(form.getAttribute('data-id'), v.text, 'dry'), form).then(function (r) { resendState.text = v.text; resendState.report = r; render(true); var o = app.querySelector('[role=status]'); if (o) o.scrollIntoView({ block: 'nearest' }); }, function () {});
    }
    if (f === 'bounces') {
      save(M.bounces(v.text, 'dry'), form).then(function (r) { bounceState.text = v.text; bounceState.report = r; render(true); var o = app.querySelector('[role=status]'); if (o) o.scrollIntoView({ block: 'nearest' }); }, function () {});
    }
    if (f === 'mapping') {
      var mp = {}; Array.prototype.forEach.call(form.querySelectorAll('select[name]'), function (sel) { mp[sel.name] = sel.value; });
      save(M.importMapping(form.getAttribute('data-type'), mp), form, 'Zuordnung gespeichert').then(function (st) { importState.status = st; importState.report = null; render(true); }, function () {});
    }
    if (f === 'places') save(M.setStablePlaces(v.places), form, 'Plätze gespeichert').then(function () { render(true); }, function () {});
    if (f === 'horse-new') {
      var hc = form.getAttribute('data-contact');
      var hb = { name: v.name, kind: v.hkind || 'pension', breed: v.breed || '', bornYear: v.bornYear || '', notes: v.notes || '' };
      if (hb.kind === 'pension') {
        if (hc) hb.contactId = hc; else ['salutation', 'firstName', 'lastName', 'email', 'phone'].forEach(function (k) { hb[k] = v[k] || ''; });
        hb.box = v.box || ''; hb.from = v.from || ''; hb.monthly = v.monthly || '';
      }
      var go = function (force) {
        if (force) hb.force = true;
        return save(M.createHorse(hb), form, 'Pferd erfasst').then(function (r) { location.hash = r && r.id ? '#pferd/' + r.id : '#stall'; }, function (err) {
          if (!force && /Trotzdem erfassen/.test(err.userMessage || '')) askThen({ title: 'Trotzdem erfassen?', body: err.userMessage.replace(/\s*Trotzdem erfassen\?\s*$/, ''), action: 'Trotzdem erfassen', careful: true }, function () { go(true); });
        });
      };
      go(false);
    }
    if (f === 'horse-edit') save(M.updateHorse(form.getAttribute('data-id'), { name: v.name, breed: v.breed, bornYear: v.bornYear, notes: v.notes }), form, 'Gespeichert').then(function () { render(true); }, function () {});
    if (f === 'boarding') save(M.updateHorse(form.getAttribute('data-id'), { box: v.box, monthly: v.monthly, from: v.from, to: v.to }), form, 'Pension gespeichert').then(function () { render(true); }, function () {});
    if (f === 'member-new') {
      save(M.createMember({ name: v.name, role: v.role, phone: v.phone, email: v.email, notes: v.notes }), form, 'Person gespeichert').then(function (r) { location.hash = r && r.id ? '#person/' + r.id : '#team'; }, function () {});
    }
    if (f === 'member-edit') {
      save(M.updateMember(form.getAttribute('data-id'), { name: v.name, role: v.role, phone: v.phone, email: v.email, notes: v.notes }), form, 'Gespeichert').then(function () { render(true); }, function () {});
    }
    if (f === 'assign') {
      var mid = form.getAttribute('data-member') || v.member, oid = form.getAttribute('data-offer') || v.offer;
      save(M.assign(mid, oid, v.role), form, 'Eingeteilt').then(function () { render(true); }, function () {});
    }
    if (f === 'amount') save(M.updateBooking(bookingId(), { amount: v.amount.trim() }), form, 'Betrag gespeichert').then(function () { render(true); }, function () {});
    if (f === 'seats') save(M.setSeats(bookingId(), v.seats), form, 'Plätze gespeichert').then(function () { render(true); }, function () {});
    if (f === 'mailing') {
      save(M.updateMailing(form.getAttribute('data-id'), { subject: v.subject, preheader: v.preheader, body: v.body }), form, 'Gespeichert').then(function () { mailingDirty = false; render(true); }, function () {});
    }
    if (f === 'mailing-send') {
      var mid = form.getAttribute('data-id'), mm = mailing(mid), n = (mm && mm.reach ? mm.reach : M.mailingAudience()).recipients;
      if (pickState && pickState.dirty) { var eb0 = form.querySelector('[data-error]'); eb0.textContent = 'Bitte zuerst die Auswahl der Empfänger speichern.'; eb0.hidden = false; return; }
      if (String(v.confirm).trim() !== String(n)) { var eb = form.querySelector('[data-error]'); eb.textContent = 'Bitte gib zur Bestätigung ' + n + ' ein.'; eb.hidden = false; return; }
      askThen({ title: 'Rundmail jetzt senden?', body: '«' + mm.subject + '» geht an ' + n + ' Kontakte. Das lässt sich nicht rückgängig machen (nur noch nicht gesendete kannst du stoppen).', action: 'An ' + n + ' Kontakte senden', careful: true }, function () {
        save(M.sendMailing(mid, n), form).then(function (r) {
          say(r && r.demo ? 'Demo: als gesendet markiert – es wurden keine E-Mails verschickt' : 'Versand gestartet – ' + r.recipients + ' E-Mails, etwa ' + r.hours + ' Std.');
          render(true);
        }, function () {});
      });
    }
    if (f === 'contact-merge') {
      var into = form.querySelector('input[name="into"]:checked');
      if (!into) { var eb = form.querySelector('[data-error]'); eb.textContent = 'Bitte wähle den Kontakt, der bleiben soll.'; eb.hidden = false; return; }
      var keepC = M.contact(into.value), dupC = M.contact(form.getAttribute('data-id'));
      askThen({ title: 'Kontakte zusammenführen?', body: fullName(dupC) + ' (' + dupC.email + ') wird in ' + fullName(keepC) + ' (' + keepC.email + ') übernommen. Das lässt sich nicht rückgängig machen.', action: 'Zusammenführen', danger: true }, function () {
        save(M.mergeContact(form.getAttribute('data-id'), into.value), form, 'Zusammengeführt').then(function () { mergeQuery = ''; location.hash = '#kontakt/' + into.value; render(); }, function () {});
      });
    }
    if (f === 'contact-delete') {
      save(M.deleteContact(form.getAttribute('data-id'), v.confirm), form, 'Kontakt gelöscht').then(function () { location.hash = '#kontakte'; render(); }, function () {});
    }
    if (f === 'booking-new') {
      var preset = form.getAttribute('data-contact');
      var body = { kind: v.kind, message: v.message || '', sendMail: !!v.sendMail };
      if ((v.amount || '').trim()) body.amount = v.amount.trim();
      if (preset) body.contactId = preset;
      else ['salutation', 'firstName', 'lastName', 'email', 'phone'].forEach(function (k) { body[k] = v[k] || ''; });
      if (v.kind === 'camp') body.offer = v.offer;
      if (v.kind === 'appointment') { body.service = v.service; body.start = (v.day || '') + 'T' + (v.time || ''); }
      if (v.kind !== 'appointment') {
        body.children = [];
        for (var i = 0; i < 6; i++) if (v['kid' + i + 'name'] && v['kid' + i + 'name'].trim()) body.children.push({ name: v['kid' + i + 'name'].trim(), age: v['kid' + i + 'age'] || '', notes: '' });
      }
      save(M.createBooking(body), form, 'Buchung gespeichert').then(function (r) {
        location.hash = r && r.id ? '#anfrage/' + r.id : '#anfragen';
        if (r && r.waitlist) say('Gespeichert – das Camp ist voll, die Buchung steht auf der Warteliste.');
      }, function () {});
    }
    if (f === 'task') {
      var tid = form.getAttribute('data-id'), ctx = form.getAttribute('data-ctx');
      var body2 = { title: v.title, type: v.type || 'aufgabe', due: v.due, time: v.time || '', assigneeId: v.assigneeId || '', notes: v.notes || '' };
      if (!tid && ctx) { if (/^b_/.test(ctx)) body2.bookingId = ctx; else if (/^c_/.test(ctx)) body2.contactId = ctx; else if (/^h_/.test(ctx)) body2.horseId = ctx; else body2.offerId = ctx; }
      if (!v.title.trim()) { var eb = form.querySelector('[data-error]'); eb.textContent = 'Was ist zu tun? Bitte gib einen Titel ein.'; eb.hidden = false; return; }
      save(tid ? M.updateTask(tid, body2) : M.createTask(body2), form, tid ? 'Aufgabe gespeichert' : 'Aufgabe erstellt').then(function () {
        newTaskType = 'aufgabe';
        location.hash = /^b_/.test(ctx) ? '#anfrage/' + ctx : /^c_/.test(ctx) ? '#kontakt/' + ctx : /^h_/.test(ctx) ? '#pferd/' + ctx : ctx ? '#camp/' + ctx : (form.getAttribute('data-back') || '#aufgaben');
      }, function () {});
    }
    if (f === 'invite') {
      var em = (v.inviteEmail || '').trim();
      save(M.invite((v.inviteName || '').trim(), em), form).then(function (r) {
        render(true);
        var f3 = app.querySelector('[data-form="invite"]');
        if (r && !r.sent) { f3.elements.inviteName.value = v.inviteName; f3.elements.inviteEmail.value = em; }
        showInviteLink(f3, r, em);
      }, function () {});
    }
    if (f === 'password') {
      save(M.changePassword(v.password, v.code, v.newPassword), form).then(function () { form.reset(); form.querySelector('[data-saved]').hidden = false; }, function () {});
    }
    if (f === 'reset2fa') {
      save(M.reset2fa(form.getAttribute('data-id'), v.password, v.code), form).then(function (r) {
        form.reset(); var s3 = form.querySelector('[data-saved]'); s3.textContent = (r && r.message) || 'Zurückgesetzt'; s3.hidden = false;
      }, function () {});
    }
    if (f === 'availability') {
      var bad = Object.keys(draft.hours).some(function (wd) {
        return draft.hours[wd].some(function (r) { return !r[0] || !r[1] || r[0] >= r[1]; });
      });
      if (bad) { say('Bitte prüfe die Zeiten: «von» muss vor «bis» liegen.', true); return; }
      save(M.setAvailability(draft), form, 'Verfügbarkeit gespeichert').then(function () {
        draft = null; render(true);
        var s = app.querySelector('[data-saved]'); if (s) s.hidden = false;
      }, function () {});
    }
  });

  var skip = document.querySelector('[data-skip]');
  if (skip) skip.addEventListener('click', function (e) {
    e.preventDefault();
    var h = app.querySelector('h1') || app;
    if (!h.hasAttribute('tabindex')) h.setAttribute('tabindex', '-1');
    h.focus();
  });

  /* ---------- start ---------- */
  var ready = false;
  var top = document.querySelector('.a-top-actions');
  if (!LIVE) {
    // Demo reset (header)
    var reset = document.createElement('button');
    reset.type = 'button'; reset.className = 'a-link';
    reset.innerHTML = icon('reset') + '<span>Zurücksetzen</span>';
    reset.className += ' tooltip is-below is-left'; reset.setAttribute('data-tooltip', 'Beispieldaten wiederherstellen');
    reset.addEventListener('click', function () {
      askThen({ title: 'Demo zurücksetzen?', body: 'Alle Demo-Daten werden gelöscht und die Beispiele wiederhergestellt.', action: 'Zurücksetzen', danger: true }, function () { M.reset(); location.hash = '#anfragen'; render(); });
    });
    top.insertBefore(reset, top.lastElementChild);
  } else {
    document.querySelectorAll('.a-demo').forEach(function (b) { b.hidden = true; });
    var acct = document.createElement('a');
    acct.className = 'a-link'; acct.href = '#konto';
    acct.innerHTML = icon('user') + '<span>Konto</span>';
    top.insertBefore(acct, top.lastElementChild);
    var side = document.querySelector('.a-side-foot');
    if (side) side.insertAdjacentHTML('afterbegin', '<a class="a-side-link" href="#konto">' + icon('user') + '<span>Konto</span></a>');
    M.onSessionEnd(function () { ready = false; showLogin('Deine Sitzung ist abgelaufen. Bitte melde dich wieder an.'); });
  }

  /** Loading shapes, chosen from the address: today, list, detail or form. noTitle = the page already has its header. */
  function skeleton(kind, noTitle) {
    function sk(c) { return '<span class="has-skeleton ' + c + '"></span>'; }
    function rep(n, h) { return new Array(n + 1).join(h); }
    function box(h) { return '<div class="box is-raised">' + h + '</div>'; }
    var rows = function (n) { return box(rep(n, '<div class="sk-row">' + sk('') + sk('') + '</div>')); };
    var form = box(rep(4, sk('sk-line is-short') + sk('sk-field')));
    var body = kind === 'heute' ? '<div class="sk-cols is-today">' + rows(5) + rows(3) + '</div>'
      : kind === 'detail' ? '<div class="sk-cols is-detail">' + box(rep(6, sk('sk-line'))) + rows(4) + '</div>'
      : kind === 'form' ? form : sk('sk-tabs') + rows(7);
    return '<div class="sk-view" role="status"><span class="sr">Wird geladen …</span>' + (noTitle ? '' : sk('sk-title')) + body + '</div>';
  }
  function skeletonFor(route) {
    if (/^(heute|)$/.test(route)) return 'heute';
    if (/^(anfrage|kontakt|pferd|person|camp|rundmail)$/.test(route)) return 'detail';
    return /^(neu|aufgabe|aufgabe-neu|pferd-neu|person-neu|kontakt-loeschen|kontakt-zusammenfuehren|verfuegbarkeit|import|bexio|konto|unzustellbar|nachsenden)$/.test(route) ? 'form' : 'list';
  }
  app.innerHTML = skeleton(skeletonFor(location.hash.replace(/^#/, '').split('/')[0]));

  function start() {
    ready = true;
    document.body.classList.remove('is-login');
    document.body.classList.add('is-ready');
    render();
  }

  /* ---------- login (live only) ---------- */
  /** The logo above the box: the CRM around it is hidden here. */
  function loginLogo() { return '<p class="login-logo" aria-hidden="true">' + document.querySelector('.a-brand').innerHTML + '</p>'; }
  function showLogin(notice, email) {
    document.body.classList.add('is-login', 'is-ready');
    document.title = 'Anmelden | CRM Horse & Mind';
    app.innerHTML = '<div class="login">' + loginLogo() + '<h1 class="view-title" tabindex="-1">Anmelden</h1>' + (notice ? '<p class="is-muted" role="status">' + esc(notice) + '</p>' : '') +
      '<form class="box is-raised" data-login="password" novalidate>' +
      field('email', 'E-Mail', email || '', { type: 'email', inputmode: 'email', autocomplete: 'username', required: true }) +
      field('password', 'Passwort', '', { type: 'password', autocomplete: 'current-password', required: true }) +
      formError() + '<div class="form-end"><button class="button is-primary" type="submit">Weiter</button></div></form>' +
      (M.resetRequest ? '<button type="button" class="button is-text login-forgot" data-login-action="forgot">Passwort vergessen?</button>' : '') + '</div>';
    app.querySelector(email ? '#f-password' : 'h1').focus();
  }
  /* «Passwort vergessen?»: link by e-mail, then new password + code from the app */
  function showForgot(email) {
    document.title = 'Passwort vergessen | CRM Horse & Mind';
    app.innerHTML = '<div class="login">' + loginLogo() + '<h1 class="view-title" tabindex="-1">Passwort vergessen</h1>' +
      '<p class="is-muted">Du bekommst eine E-Mail mit einem Link (eine Stunde gültig). Für das neue Passwort brauchst du danach den Code aus deiner Authenticator-App.</p>' +
      '<form class="box is-raised" data-login="forgot" novalidate>' +
      field('email', 'E-Mail', email || '', { type: 'email', inputmode: 'email', autocomplete: 'username', required: true }) +
      formError() + '<div class="form-end"><button class="button is-primary" type="submit">Link senden</button></div></form>' +
      '<button type="button" class="button is-text login-forgot" data-login-action="back">Zurück zur Anmeldung</button></div>';
    app.querySelector('h1').focus();
  }
  function showResetPassword(token) {
    document.body.classList.add('is-login', 'is-ready');
    document.title = 'Neues Passwort | CRM Horse & Mind';
    app.innerHTML = '<div class="login">' + loginLogo() + '<h1 class="view-title" tabindex="-1">Neues Passwort</h1>' +
      '<form class="box is-raised" data-login="reset" data-token="' + esc(token) + '" novalidate>' +
      field('password', 'Neues Passwort (mind. 12 Zeichen)', '', { type: 'password', autocomplete: 'new-password', required: true }) +
      field('password2', 'Neues Passwort wiederholen', '', { type: 'password', autocomplete: 'new-password', required: true }) +
      field('code', '6-stelliger Code aus der Authenticator-App', '', { inputmode: 'numeric', autocomplete: 'one-time-code', required: true }) +
      formError() + '<div class="form-end"><button class="button is-primary" type="submit">Passwort speichern</button></div></form>' +
      '<button type="button" class="button is-text login-forgot" data-login-action="back">Zur Anmeldung</button></div>';
    app.querySelector('h1').focus();
  }
  app.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-login-action]');
    if (!b) return;
    var mail = app.querySelector('#f-email');
    if (b.getAttribute('data-login-action') === 'forgot') showForgot(mail && mail.value.trim());
    else showLogin();
  });
  function showCode(setup) {
    var html = '<div class="login">' + loginLogo() + '<h1 class="view-title" tabindex="-1">Code eingeben</h1>';
    if (setup) {
      html += '<section class="box is-raised"><h2>Authenticator-App einrichten</h2><p>Füge in der Authenticator-App einen neuen Eintrag hinzu:</p>' +
        '<p><a class="button" href="' + esc(setup.uri) + '">Auf diesem Handy: in der App öffnen</a></p>' +
        '<p class="is-muted">Am Computer: QR-Code mit der App scannen.</p><div class="qr" data-qr role="img" aria-label="QR-Code für die Authenticator-App"></div>' +
        '<p class="is-muted">Oder in der App «Schlüssel eingeben»:</p><p class="key">' + esc(setup.secret.replace(/(.{4})/g, '$1 ').trim()) + '</p>' +
        '<h2>Wiederherstellungscodes</h2><p>Jetzt im Passwort-Manager speichern – sie werden nur dieses eine Mal angezeigt:</p><ol class="codes">' +
        setup.recoveryCodes.map(function (c) { return '<li>' + esc(c) + '</li>'; }).join('') + '</ol></section>';
    }
    html += '<form class="box is-raised" data-login="code" novalidate>' +
      field('code', setup ? 'Code aus der App (zur Bestätigung)' : '6-stelliger Code aus der App – oder ein Wiederherstellungscode', '', { inputmode: 'numeric', autocomplete: 'one-time-code', required: true }) +
      formError() + '<div class="form-end"><button class="button is-primary" type="submit">Anmelden</button></div></form></div>';
    app.innerHTML = html;
    if (setup) drawQr(app.querySelector('[data-qr]'), setup.uri);
    app.querySelector('#f-code').focus();
  }
  /** QR code for the app entry; the generator (MIT) is the one the setup page uses, loaded only when needed. */
  function drawQr(el, uri) {
    if (!el) return;
    var draw = function () { var q = window.qrcode(0, 'M'); q.addData(uri); q.make(); el.innerHTML = q.createSvgTag(5, 2); };
    if (window.qrcode) return draw();
    var sc = document.createElement('script');
    sc.src = (CFG.base || '') + '/api/qrcode.js';
    sc.onload = draw;
    sc.onerror = function () { el.hidden = true; };
    document.head.appendChild(sc);
  }
  app.addEventListener('submit', function (e) {
    var step = e.target.getAttribute('data-login');
    if (!step) return;
    e.preventDefault();
    var form = e.target, v = values(form);
    if (step === 'password') {
      save(M.login(v.email, v.password), form).then(function (r) { showCode(r && r.setup); }, function () {});
    } else if (step === 'forgot') {
      save(M.resetRequest(v.email), form).then(function (r) {
        form.outerHTML = '<div class="box is-raised"><p role="status">' + esc((r && r.message) || 'Die E-Mail ist unterwegs.') + '</p><p class="is-muted">Nichts angekommen? Schau im Spam-Ordner nach.</p></div>';
      }, function () {});
    } else if (step === 'reset') {
      var box = form.querySelector('[data-error]');
      if (v.password !== v.password2) { box.textContent = 'Die beiden Passwörter sind nicht gleich.'; box.hidden = false; return; }
      save(M.resetConfirm(form.getAttribute('data-token'), v.password, v.code), form).then(function (r) {
        showLogin(r.message, r.email);
      }, function () {});
    } else {
      save(M.totp(v.code), form).then(function () { start(); }, function (err) {
        // the half-login expired (10 min) → back to the first step
        if (err && /zuerst mit E-Mail/.test(err.userMessage || '')) showLogin(err.userMessage);
      });
    }
  });

  // Link from the «Passwort vergessen?» mail: /admin/#passwort=<token> (fragment: never sent to the server)
  var resetToken = LIVE && (location.hash.match(/^#passwort=([A-Za-z0-9_-]{20,})$/) || [])[1];
  if (resetToken) {
    history.replaceState(null, '', location.pathname); // token out of the address bar and history
    showResetPassword(resetToken);
  } else {
    M.init().then(function (state) { if (state === 'login') showLogin(); else start(); });
  }
})();
