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
    logout: '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>'
  };
  function icon(name) { return '<svg class="i" viewBox="0 0 24 24" aria-hidden="true">' + ICON[name] + '</svg>'; }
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
  function addMin(hhmm, min) {
    var t = +hhmm.slice(0, 2) * 60 + +hhmm.slice(3, 5) + min;
    return String(Math.floor(t / 60)).padStart(2, '0') + ':' + String(t % 60).padStart(2, '0');
  }
  function fullName(c) { return c ? (c.firstName + ' ' + c.lastName).trim() : 'Unbekannt'; }

  var STATUS_LABEL = { neu: 'Neu', kontaktiert: 'Kontaktiert', gebucht: 'Gebucht', bezahlt: 'Bezahlt', abgeschlossen: 'Abgeschlossen', abgesagt: 'Abgesagt' };
  var PIPELINE = ['neu', 'kontaktiert', 'gebucht', 'bezahlt', 'abgeschlossen'];
  var KIND_LABEL = { camp: 'Camp', interest: 'Camp-Interesse', appointment: 'Termin', contact: 'Nachricht' };
  var INTEREST_LABEL = { coaching: 'Coaching für Erwachsene', kids: 'Begleitung für Kinder', camp: 'Kids Camp', reitpaedagogik: 'Reitpädagogik', wingwave: 'Wingwave', epigenetik: 'Epigenetik', anderes: 'Etwas anderes' };
  function pill(status) { return '<span class="pill pill--' + status + '">' + STATUS_LABEL[status] + '</span>'; }

  function summary(b) {
    var kids = (b.childIds || []).length;
    var kidsText = kids === 1 ? '1 Kind' : kids + ' Kinder';
    if (b.kind === 'camp') {
      var c = M.camp(b.campId);
      return (c ? c.label : 'Camp') + ' · ' + kidsText + (b.waitlist ? ' · Warteliste' : '');
    }
    if (b.kind === 'interest') return 'Interesse am nächsten Camp · ' + kidsText;
    if (b.kind === 'appointment') return M.serviceLabel(b.service) + ' · ' + fmtDay(b.start.slice(0, 10)) + ', ' + b.start.slice(11);
    var interest = b.details && INTEREST_LABEL[b.details.interest];
    return interest ? 'Nachricht · ' + interest : 'Nachricht';
  }

  function row(b, opts) {
    var c = M.contact(b.contactId);
    return '<a class="row' + (b.status === 'neu' ? ' row--new' : '') + '" href="#anfrage/' + esc(b.id) + '">' +
      '<span class="row-main"><strong>' + esc(opts && opts.title ? opts.title : fullName(c)) + '</strong><span>' + esc(summary(b)) + '</span></span>' +
      '<span class="row-side"><span class="a-muted">' + fmtAgo(b.createdAt) + '</span>' + pill(b.status) + '</span></a>';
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
    return '<div class="empty" role="status"><strong>' + esc(title) + '</strong><p>' + esc(text) + '</p>' +
      (action ? '<a class="btn btn--sm" href="' + action[0] + '">' + esc(action[1]) + '</a>' : '') + '</div>';
  }

  function header(title, opts) {
    opts = opts || {};
    return '<header class="v-head">' +
      (opts.back ? '<a class="v-back" href="' + opts.back[0] + '">' + icon('back') + esc(opts.back[1]) + '</a>' : '') +
      '<div class="v-title"><h1 tabindex="-1">' + esc(title) + '</h1>' + (opts.action || '') + '</div>' +
      (opts.sub ? '<p class="a-muted">' + opts.sub + '</p>' : '') + '</header>';
  }

  /* ---------- views ---------- */
  var inboxFilter = null;
  var FILTERS = [
    ['offen', 'Offen', function (b) { return b.status !== 'abgeschlossen' && b.status !== 'abgesagt'; }],
    ['neu', 'Neu', function (b) { return b.status === 'neu'; }],
    ['kontaktiert', 'Kontaktiert', function (b) { return b.status === 'kontaktiert'; }],
    ['gebucht', 'Gebucht', function (b) { return b.status === 'gebucht'; }],
    ['bezahlt', 'Bezahlt', function (b) { return b.status === 'bezahlt'; }],
    ['erledigt', 'Erledigt', function (b) { return b.status === 'abgeschlossen' || b.status === 'abgesagt'; }]
  ];

  function viewInbox() {
    // reverse first: entries from the same minute keep newest-first order (sort is stable)
    var all = M.data().bookings.slice().reverse().sort(function (a, b) { return b.createdAt.localeCompare(a.createdAt); });
    var current = FILTERS.filter(function (f) { return f[0] === inboxFilter; })[0] || FILTERS[0];
    var list = all.filter(current[2]);
    var chips = FILTERS.map(function (f) {
      var n = all.filter(f[2]).length;
      return '<button type="button" class="chip" data-filter="' + f[0] + '" aria-pressed="' + (f === current) + '">' + f[1] + ' <span>' + n + '</span></button>';
    }).join('');
    return header('Anfragen', { action: '<a class="btn btn--sm" href="#neu">' + icon('plus') + 'Buchung</a>' }) +
      '<div class="chips" role="group" aria-label="Filter">' + chips + '</div>' +
      (list.length ? '<div class="list list--table"><div class="list-head" aria-hidden="true"><span>Name</span><span>Anfrage</span><span>Eingang</span><span>Status</span></div>' + list.map(function (b) { return row(b); }).join('') + '</div>'
        : all.length ? '<p class="a-empty-line">Keine Anfragen in dieser Ansicht.</p>'
        : empty('Noch keine Anfragen', 'Anmeldungen aus den Formularen der Website erscheinen hier. Buchungen per Telefon oder WhatsApp kannst du von Hand erfassen.', ['#neu', 'Buchung erfassen']));
  }

  function viewBooking(id) {
    var b = M.booking(id);
    if (!b) return header('Nicht gefunden', { back: ['#anfragen', 'Anfragen'] });
    var c = M.contact(b.contactId) || {};
    var html = header(fullName(c), {
      back: ['#anfragen', 'Anfragen'],
      sub: esc(KIND_LABEL[b.kind]) + ' · eingegangen ' + fmtAgo(b.createdAt) + ' · <a href="#kontakt/' + esc(c.id) + '">Kontakt</a>'
    });

    // Status
    var cancelled = b.status === 'abgesagt';
    html += '<section class="card"><h2>Status</h2>' +
      (cancelled ? '<p>' + pill('abgesagt') + '</p><button type="button" class="btn-text" data-action="status" data-status="neu">Wieder öffnen</button>'
        : '<div class="steps" role="group" aria-label="Status">' + PIPELINE.map(function (s) {
          return '<button type="button" data-action="status" data-status="' + s + '" aria-pressed="' + (b.status === s) + '">' + STATUS_LABEL[s] + '</button>';
        }).join('') + '</div><button type="button" class="btn-text btn-text--danger" data-action="status" data-status="abgesagt">Absagen</button>') +
      '</section>';

    // Contact actions
    var subject = encodeURIComponent('Horse & Mind – ' + KIND_LABEL[b.kind]);
    html += '<div class="actions">' +
      (c.phone ? '<a class="btn" href="tel:' + esc(c.phone.replace(/\s/g, '')) + '">' + icon('phone') + 'Anrufen</a>' : '') +
      '<a class="btn btn--ghost" href="mailto:' + esc(c.email) + '?subject=' + subject + '">' + icon('mail') + 'E-Mail</a></div>';

    // Request details
    var dl = [];
    if (b.kind === 'camp' || b.kind === 'interest') {
      var camp = M.camp(b.campId);
      dl.push(['Camp', camp ? esc(camp.title) + '<br><span class="a-muted">' + esc(camp.label) + ' · ' + esc(camp.time) + '</span>' : 'Nächstes Camp (noch kein Datum)']);
      dl.push(['Kinder', (b.childIds || []).map(function (kid) {
        var k = M.child(kid);
        if (!k) return '';
        return '<div class="kid"><strong>' + esc(k.name) + '</strong>' + (k.age ? ', ' + esc(k.age) + ' Jahre' : '') +
          (k.notes ? '<div class="note-warn">' + icon('alert') + esc(k.notes) + '</div>' : '') + '</div>';
      }).join('')]);
      if (b.kind === 'camp') {
        dl.push(['Platz', b.waitlist
          ? 'Warteliste <button type="button" class="btn-text" data-action="waitlist" data-value="0">Platz geben</button>'
          : 'Bestätigt <button type="button" class="btn-text" data-action="waitlist" data-value="1">Auf Warteliste</button>']);
      }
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
    html += '<section class="card"><h2>Anfrage</h2><dl class="dl">' + dl.map(function (x) { return '<dt>' + x[0] + '</dt><dd>' + x[1] + '</dd>'; }).join('') + '</dl></section>';

    // E-mails sent for this booking (live only)
    var mails = M.mailsOf(b.id);
    if (mails.length) {
      var MAIL_KIND = { 'camp.confirmation': 'Anmeldebestätigung', 'camp.waitlist': 'Warteliste', 'camp.interest': 'Interesse', 'appointment.confirmation': 'Terminbestätigung', 'staff.alert': 'Hinweis ans Team' };
      var MAIL_STATUS = { sent: ['Gesendet', 'gebucht'], pending: ['Wird gesendet', 'kontaktiert'], sending: ['Wird gesendet', 'kontaktiert'], failed: ['Fehlgeschlagen', 'abgesagt'] };
      html += '<section class="card"><h2>E-Mails</h2><ul class="mails">' + mails.map(function (m) {
        var st = MAIL_STATUS[m.status] || [m.status, 'neu'];
        return '<li><span><strong>' + esc(MAIL_KIND[m.kind] || m.kind) + '</strong><span class="a-muted"> an ' + esc(m.to) + (m.sentAt ? ' · ' + esc(fmtAgo(m.sentAt)) : '') + '</span></span>' +
          '<span class="pill pill--' + st[1] + '">' + st[0] + '</span>' +
          (m.status === 'failed' || (m.status === 'pending' && m.attempts > 0) ? ' <button type="button" class="btn-text" data-action="resend" data-id="' + esc(m.id) + '">Erneut senden</button>' : '') + '</li>';
      }).join('') + '</ul></section>';
    }

    // Notes
    var notes = M.notesOf(b.id).slice().reverse();
    html += '<section class="card"><h2>Notizen</h2>' +
      '<form class="note-form" data-form="note"><label class="sr" for="note-text">Neue Notiz</label>' +
      '<textarea id="note-text" name="text" rows="2" placeholder="Notiz hinzufügen"></textarea><button class="btn" type="submit">Speichern</button></form>' +
      (notes.length ? '<ul class="notes">' + notes.map(function (n) {
        return '<li><span class="a-muted">' + fmtAgo(n.createdAt) + '</span><p>' + nl2br(n.text) + '</p></li>';
      }).join('') + '</ul>' : '') + '</section>';
    return html;
  }

  function viewAppointments() {
    var today = M.today();
    var appts = M.data().bookings.filter(function (b) { return b.kind === 'appointment' && b.status !== 'abgesagt'; });
    var upcoming = appts.filter(function (b) { return b.start.slice(0, 10) >= today; }).sort(function (a, b) { return a.start.localeCompare(b.start); });
    var html = header('Termine', { action: '<a class="btn btn--ghost btn--sm" href="#verfuegbarkeit">' + icon('clock') + 'Verfügbarkeit</a>' });
    if (!upcoming.length) return html + empty('Keine kommenden Termine', 'Online buchbar ist ein Termin nur zu den Zeiten, die unter «Verfügbarkeit» eingetragen sind.', ['#verfuegbarkeit', 'Verfügbarkeit festlegen']);
    var byDay = {};
    upcoming.forEach(function (b) { (byDay[b.start.slice(0, 10)] = byDay[b.start.slice(0, 10)] || []).push(b); });
    Object.keys(byDay).forEach(function (day) {
      html += '<h2 class="group">' + esc(fmtDay(day)) + '</h2><div class="list">' + byDay[day].map(function (b) {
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
    var html = header('Verfügbarkeit', { back: ['#termine', 'Termine'], sub: 'Zu diesen Zeiten können Termine online gebucht werden. Gebuchte Zeiten verschwinden automatisch.' });
    html += '<form class="card" data-form="availability"><h2>Wochenzeiten</h2><div class="week">';
    ORDER.forEach(function (wd) {
      var ranges = draft.hours[wd] || [];
      html += '<div class="wd"><span class="wd-name">' + WD_LONG[wd] + '</span><div class="wd-ranges">' +
        (ranges.length ? ranges.map(function (r, i) {
          return '<span class="range"><label class="sr" for="f-' + wd + '-' + i + '">' + WD_LONG[wd] + ' von</label><input type="time" id="f-' + wd + '-' + i + '" data-wd="' + wd + '" data-i="' + i + '" data-end="0" value="' + esc(r[0]) + '" step="900">' +
            '<span aria-hidden="true">–</span><label class="sr" for="t-' + wd + '-' + i + '">bis</label><input type="time" id="t-' + wd + '-' + i + '" data-wd="' + wd + '" data-i="' + i + '" data-end="1" value="' + esc(r[1]) + '" step="900">' +
            '<button type="button" class="icon-btn" data-action="range-del" data-wd="' + wd + '" data-i="' + i + '" aria-label="Zeit entfernen">' + icon('x') + '</button></span>';
        }).join('') : '<span class="a-muted">Nicht verfügbar</span>') +
        '</div><button type="button" class="icon-btn" data-action="range-add" data-wd="' + wd + '" aria-label="Zeit hinzufügen am ' + WD_LONG[wd] + '">' + icon('plus') + '</button></div>';
    });
    html += '</div><h2>Gesperrte Tage</h2><p class="a-muted">Ferien, Kurse oder freie Tage.</p><ul class="blocked">' +
      draft.blocked.slice().sort().map(function (d) {
        return '<li>' + esc(fmtDay(d)) + ' ' + d.slice(0, 4) + '<button type="button" class="icon-btn" data-action="block-del" data-date="' + esc(d) + '" aria-label="Sperre entfernen">' + icon('x') + '</button></li>';
      }).join('') + '</ul>' +
      '<div class="inline"><label class="sr" for="block-date">Tag sperren</label><input type="date" id="block-date" min="' + M.today() + '"><button type="button" class="btn btn--ghost btn--sm" data-action="block-add">Tag sperren</button></div>' +
      '<div class="form-end"><button class="btn" type="submit">Speichern</button><span class="saved" data-saved hidden>Gespeichert</span></div></form>';
    return html;
  }

  function viewCamps() {
    var camps = M.upcomingCamps();
    var interest = M.data().bookings.filter(function (b) { return b.kind === 'interest' && b.status !== 'abgesagt' && b.status !== 'abgeschlossen'; }).length;
    var html = header('Camps');
    if (!camps.length) html += '<p class="a-empty-line">Keine kommenden Camps. Neue Daten in camps.json eintragen.</p>';
    html += '<div class="list">' + camps.map(function (c) {
      var taken = M.seatsTaken(c.id), total = M.seatsTotal(c.id);
      var wait = M.data().bookings.filter(function (b) { return b.campId === c.id && b.waitlist && b.status !== 'abgesagt'; }).length;
      var pct = total ? Math.min(100, Math.round(taken / total * 100)) : 0;
      return '<a class="row row--camp" href="#camp/' + esc(c.id) + '"><span class="row-main"><strong>' + esc(c.label) + '</strong><span>' + esc(c.title) + ' · ' + esc(c.time) + '</span>' +
        (total != null ? '<span class="bar" role="img" aria-label="' + taken + ' von ' + total + ' Plätzen belegt"><span style="width:' + pct + '%"></span></span>' : '') + '</span>' +
        '<span class="row-side"><strong class="seats">' + taken + (total != null ? '/' + total : '') + '</strong><span class="a-muted">' + (wait ? wait + ' auf Warteliste' : 'Kinder') + '</span></span></a>';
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
      action: '<button type="button" class="btn btn--ghost btn--sm" data-action="camp-csv" data-id="' + esc(id) + '">' + icon('download') + 'Liste</button>'
    });
    html += '<form class="card inline" data-form="seats"><label for="seats">Plätze</label><input id="seats" name="seats" type="number" min="0" max="40" value="' + (total == null ? '' : total) + '" inputmode="numeric"><button class="btn btn--sm" type="submit">Speichern</button><span class="a-muted">' + taken + ' belegt</span></form>';
    function people(rows) {
      var out = [];
      rows.forEach(function (b) {
        var p = M.contact(b.contactId);
        (b.childIds || []).forEach(function (kid) {
          var k = M.child(kid);
          if (!k) return;
          out.push('<a class="row" href="#anfrage/' + esc(b.id) + '"><span class="row-main"><strong>' + esc(k.name) + (k.age ? ' <span class="a-muted">' + esc(k.age) + ' J.</span>' : '') + '</strong>' +
            '<span>' + esc(fullName(p)) + (p && p.phone ? ' · ' + esc(p.phone) : '') + '</span>' +
            (k.notes ? '<span class="note-warn">' + icon('alert') + esc(k.notes) + '</span>' : '') + '</span><span class="row-side">' + pill(b.status) + '</span></a>');
        });
      });
      return out.join('');
    }
    var confirmed = list.filter(function (b) { return !b.waitlist; }), waiting = list.filter(function (b) { return b.waitlist; });
    html += '<h2 class="group">Teilnehmende</h2>' + (confirmed.length ? '<div class="list">' + people(confirmed) + '</div>' : '<p class="a-empty-line">Noch keine Anmeldungen.</p>');
    if (waiting.length) html += '<h2 class="group">Warteliste</h2><div class="list">' + people(waiting) + '</div>';
    return html;
  }

  var contactQuery = '';
  function viewContacts() {
    var db = M.data();
    var q = contactQuery.trim().toLowerCase();
    var list = db.contacts.filter(function (c) {
      if (!q) return true;
      var kids = M.childrenOf(c.id).map(function (k) { return k.name; }).join(' ');
      return (fullName(c) + ' ' + c.email + ' ' + c.phone + ' ' + c.city + ' ' + kids).toLowerCase().indexOf(q) !== -1;
    }).sort(function (a, b) { return fullName(a).localeCompare(fullName(b), 'de'); });
    var html = header('Kontakte', { action: '<button type="button" class="btn btn--ghost btn--sm" data-action="contacts-csv">' + icon('download') + 'CSV</button>' });
    html += '<div class="search">' + icon('search') + '<label class="sr" for="q">Suchen</label><input id="q" type="search" placeholder="Name, E-Mail, Kind …" value="' + esc(contactQuery) + '" autocomplete="off"></div>';
    html += '<div class="list list--table"><div class="list-head" aria-hidden="true"><span>Name</span><span>E-Mail · Kinder</span><span>Anfragen</span><span></span></div><div data-contact-list>' + contactRows(list) + '</div></div>';
    return html;
  }
  function contactRows(list) {
    if (!list.length) return M.data().contacts.length ? '<p class="a-empty-line">Keine Kontakte gefunden.</p>'
      : empty('Noch keine Kontakte', 'Kontakte entstehen mit jeder Anmeldung – oder wenn du eine Buchung von Hand erfasst.', ['#neu', 'Buchung erfassen']);
    return list.map(function (c) {
      var kids = M.childrenOf(c.id).map(function (k) { return k.name; });
      var n = M.bookingsOf(c.id).length;
      return '<a class="row" href="#kontakt/' + esc(c.id) + '"><span class="row-main"><strong>' + esc(fullName(c)) + '</strong><span>' + esc(c.email) + (kids.length ? ' · ' + esc(kids.join(', ')) : '') + '</span></span>' +
        '<span class="row-side"><span class="a-muted">' + n + (n === 1 ? ' Anfrage' : ' Anfragen') + '</span>' + icon('next') + '</span></a>';
    }).join('');
  }

  function viewContact(id) {
    var c = M.contact(id);
    if (!c) return header('Nicht gefunden', { back: ['#kontakte', 'Kontakte'] });
    var html = header(fullName(c), { back: ['#kontakte', 'Kontakte'], sub: 'Kontakt seit ' + fmtAgo(c.createdAt) + (c.example ? ' · Beispiel' : ''),
      action: '<a class="btn btn--ghost btn--sm" href="#kontakt-bearbeiten/' + esc(c.id) + '">' + icon('edit') + 'Bearbeiten</a>' });
    html += '<div class="actions">' + (c.phone ? '<a class="btn" href="tel:' + esc(c.phone.replace(/\s/g, '')) + '">' + icon('phone') + 'Anrufen</a>' : '') +
      '<a class="btn btn--ghost" href="mailto:' + esc(c.email) + '">' + icon('mail') + 'E-Mail</a>' +
      '<a class="btn btn--ghost" href="#neu/' + esc(c.id) + '">' + icon('plus') + 'Buchung</a></div>';
    var addr = [c.street, [c.zip, c.city].filter(Boolean).join(' ')].filter(Boolean).join(', ');
    html += '<section class="card"><h2>Angaben</h2><dl class="dl">' +
      '<dt>E-Mail</dt><dd>' + esc(c.email) + '</dd>' +
      (c.phone ? '<dt>Mobile</dt><dd>' + esc(c.phone) + '</dd>' : '') +
      (addr ? '<dt>Adresse</dt><dd>' + esc(addr) + '</dd>' : '') + '</dl></section>';
    var kids = M.childrenOf(c.id);
    if (kids.length) {
      html += '<section class="card"><h2>Kinder</h2>' + kids.map(function (k) {
        return '<div class="kid"><strong>' + esc(k.name) + '</strong>' + (k.age ? ', ' + esc(k.age) + ' Jahre' : '') + (k.notes ? '<div class="note-warn">' + icon('alert') + esc(k.notes) + '</div>' : '') + '</div>';
      }).join('') + '</section>';
    }
    var bookings = M.bookingsOf(c.id).slice().reverse().sort(function (a, b) { return b.createdAt.localeCompare(a.createdAt); });
    html += '<h2 class="group">Anfragen</h2><div class="list">' + bookings.map(function (b) { return row(b, { title: KIND_LABEL[b.kind] }); }).join('') + '</div>';
    html += '<p class="danger-line"><a class="btn-text btn-text--danger" href="#kontakt-loeschen/' + esc(c.id) + '">' + icon('trash') + 'Kontakt löschen</a></p>';
    return html;
  }

  function field(name, label, value, opts) {
    opts = opts || {};
    var id = 'f-' + name.replace(/[^a-z0-9]/gi, '-');
    return '<div class="field' + (opts.wide ? ' field--wide' : '') + '"><label for="' + id + '">' + esc(label) + (opts.required ? ' <span class="req" aria-hidden="true">*</span>' : '') + '</label>' +
      (opts.textarea ? '<textarea id="' + id + '" name="' + esc(name) + '" rows="3">' + esc(value) + '</textarea>'
        : '<input id="' + id + '" name="' + esc(name) + '" type="' + (opts.type || 'text') + '" value="' + esc(value == null ? '' : value) + '"' +
          (opts.required ? ' required' : '') + (opts.autocomplete ? ' autocomplete="' + opts.autocomplete + '"' : ' autocomplete="off"') +
          (opts.inputmode ? ' inputmode="' + opts.inputmode + '"' : '') + (opts.min != null ? ' min="' + opts.min + '"' : '') + (opts.max != null ? ' max="' + opts.max + '"' : '') + '>') + '</div>';
  }
  function formError() { return '<p class="form-error" role="alert" data-error hidden></p>'; }

  function viewContactEdit(id) {
    var c = M.contact(id);
    if (!c) return header('Nicht gefunden', { back: ['#kontakte', 'Kontakte'] });
    var html = header('Kontakt bearbeiten', { back: ['#kontakt/' + id, fullName(c)] });
    html += '<form class="card form-grid" data-form="contact-edit" data-id="' + esc(id) + '" novalidate><h2>Angaben</h2>' +
      field('firstName', 'Vorname', c.firstName, { required: true }) + field('lastName', 'Nachname', c.lastName, { required: true }) +
      field('email', 'E-Mail', c.email, { type: 'email', required: true, inputmode: 'email', wide: true }) + field('phone', 'Mobile', c.phone, { type: 'tel', inputmode: 'tel' }) +
      field('street', 'Strasse', c.street, { wide: true }) + field('zip', 'PLZ', c.zip, { inputmode: 'numeric' }) + field('city', 'Ort', c.city) +
      formError() + '<div class="form-end"><button class="btn" type="submit">Speichern</button><a class="btn btn--ghost" href="#kontakt/' + esc(id) + '">Abbrechen</a></div></form>';
    M.childrenOf(id).forEach(function (k) {
      html += '<form class="card form-grid" data-form="child-edit" data-id="' + esc(k.id) + '" novalidate><h2>Kind</h2>' +
        field('name', 'Name', k.name, { required: true }) + field('age', 'Alter', k.age, { type: 'number', inputmode: 'numeric', min: 0, max: 25 }) +
        field('notes', 'Hinweise (Allergien, Gesundheit …)', k.notes, { textarea: true, wide: true }) +
        formError() + '<div class="form-end"><button class="btn btn--ghost" type="submit">Kind speichern</button><span class="saved" data-saved hidden>Gespeichert</span></div></form>';
    });
    return html;
  }

  function viewContactDelete(id) {
    var c = M.contact(id);
    if (!c) return header('Nicht gefunden', { back: ['#kontakte', 'Kontakte'] });
    var n = M.bookingsOf(id).length, kids = M.childrenOf(id).length;
    return header('Kontakt löschen', { back: ['#kontakt/' + id, fullName(c)] }) +
      '<form class="card" data-form="contact-delete" data-id="' + esc(id) + '" novalidate>' +
      '<p><strong>' + esc(fullName(c)) + '</strong> wird endgültig gelöscht – mit ' + (kids === 1 ? '1 Kind' : kids + ' Kindern') + ', ' + (n === 1 ? '1 Anfrage' : n + ' Anfragen') +
      ', allen Notizen und E-Mails. Das lässt sich nicht rückgängig machen.</p>' +
      '<p class="a-muted">Für Löschanfragen nach Datenschutzgesetz. Rechnungen in bexio sind davon nicht betroffen.</p>' +
      field('confirm', 'Zur Bestätigung die E-Mail-Adresse eingeben: ' + c.email, '', { type: 'email', inputmode: 'email', wide: true }) +
      formError() + '<div class="form-end"><button class="btn btn--danger" type="submit">' + icon('trash') + 'Endgültig löschen</button><a class="btn btn--ghost" href="#kontakt/' + esc(id) + '">Abbrechen</a></div></form>';
  }

  var SERVICES = [['erstgespraech', 'Erstgespräch'], ['coaching', 'Coaching'], ['reitpaedagogik', 'Reitpädagogik']];
  var newKind = 'camp';
  function viewNewBooking(contactId) {
    var c = contactId ? M.contact(contactId) : null;
    var camps = M.upcomingCamps();
    var html = header('Buchung erfassen', { back: c ? ['#kontakt/' + c.id, fullName(c)] : ['#anfragen', 'Anfragen'], sub: 'Für Buchungen per Telefon, WhatsApp oder vor Ort.' });
    html += '<form class="card form-grid" data-form="booking-new" data-contact="' + esc(c ? c.id : '') + '" novalidate>';
    html += '<fieldset class="field field--wide"><legend>Was wurde gebucht?</legend><div class="seg" role="radiogroup">' +
      [['camp', 'Camp'], ['interest', 'Camp-Interesse'], ['appointment', 'Termin']].map(function (k) {
        return '<label><input type="radio" name="kind" value="' + k[0] + '"' + (newKind === k[0] ? ' checked' : '') + '><span>' + k[1] + '</span></label>';
      }).join('') + '</div></fieldset>';
    if (c) html += '<p class="field field--wide">Kontakt: <strong>' + esc(fullName(c)) + '</strong> · ' + esc(c.email) + '</p>';
    else html += field('firstName', 'Vorname', '', { required: true }) + field('lastName', 'Nachname', '', { required: true }) +
      field('email', 'E-Mail', '', { type: 'email', required: true, inputmode: 'email' }) + field('phone', 'Mobile', '', { type: 'tel', inputmode: 'tel' });
    if (newKind === 'camp') {
      html += '<div class="field field--wide"><label for="f-offer">Camp</label><select id="f-offer" name="offer" required>' +
        (camps.length ? camps.map(function (k) { return '<option value="' + esc(k.id) + '">' + esc(k.title + ' · ' + k.label) + '</option>'; }).join('') : '<option value="">Keine kommenden Camps</option>') + '</select></div>';
    }
    if (newKind === 'appointment') {
      html += '<div class="field"><label for="f-service">Angebot</label><select id="f-service" name="service">' + SERVICES.map(function (sv) { return '<option value="' + sv[0] + '">' + sv[1] + '</option>'; }).join('') + '</select></div>' +
        field('day', 'Datum', '', { type: 'date', required: true }) + field('time', 'Zeit', '', { type: 'time', required: true });
    }
    if (newKind !== 'appointment') {
      var known = c ? M.childrenOf(c.id) : [];
      for (var i = 0; i < Math.max(2, known.length); i++) {
        var k = known[i] || {};
        html += '<div class="kid-row field--wide">' + field('kid' + i + 'name', 'Kind ' + (i + 1) + ' – Name', k.name || '') + field('kid' + i + 'age', 'Alter', k.age == null ? '' : k.age, { type: 'number', inputmode: 'numeric', min: 0, max: 25 }) + '</div>';
      }
    }
    html += field('message', 'Notiz zur Buchung', '', { textarea: true, wide: true });
    if (LIVE) html += '<label class="check field--wide"><input type="checkbox" name="sendMail"> Bestätigung per E-Mail an die Familie senden</label>';
    html += formError() + '<div class="form-end"><button class="btn" type="submit">Buchung speichern</button></div></form>';
    return html;
  }

  function viewAccount() {
    var me = (M.me && M.me()) || {};
    var u = me.user || {};
    var others = M.users().filter(function (x) { return x.id !== u.id; });
    var html = header('Konto', { sub: esc(u.name || '') + ' · ' + esc(u.email || '') + (me.recoveryCodesLeft != null ? ' · ' + me.recoveryCodesLeft + ' Wiederherstellungscodes übrig' : '') });
    html += '<form class="card form-grid" data-form="password" novalidate><h2>Passwort ändern</h2>' +
      field('password', 'Aktuelles Passwort', '', { type: 'password', autocomplete: 'current-password', required: true }) +
      field('code', 'Code aus der App', '', { inputmode: 'numeric', autocomplete: 'one-time-code', required: true }) +
      field('newPassword', 'Neues Passwort (mind. 12 Zeichen)', '', { type: 'password', autocomplete: 'new-password', required: true, wide: true }) +
      formError() + '<div class="form-end"><button class="btn" type="submit">Passwort ändern</button><span class="saved" data-saved hidden>Gespeichert – andere Geräte sind abgemeldet</span></div></form>';
    others.forEach(function (o) {
      html += '<form class="card form-grid" data-form="reset2fa" data-id="' + esc(o.id) + '" novalidate><h2>' + esc(o.name) + ': Zwei-Faktor zurücksetzen</h2>' +
        '<p class="field--wide a-muted">Wenn ' + esc(o.name) + ' das Handy verloren hat: zurücksetzen, dann richtet ' + esc(o.name) + ' die App beim nächsten Login neu ein. Bestätige mit deinem eigenen Passwort und Code.</p>' +
        field('password', 'Dein Passwort', '', { type: 'password', autocomplete: 'current-password', required: true }) +
        field('code', 'Dein Code aus der App', '', { inputmode: 'numeric', autocomplete: 'one-time-code', required: true }) +
        formError() + '<div class="form-end"><button class="btn btn--ghost" type="submit">Zurücksetzen</button><span class="saved" data-saved hidden></span></div></form>';
    });
    html += '<p><button type="button" class="btn btn--ghost" data-action="logout">' + icon('logout') + 'Abmelden</button></p>';
    return html;
  }

  /* ---------- router ---------- */
  var TAB_OF = { anfragen: 'anfragen', anfrage: 'anfragen', neu: 'anfragen', termine: 'termine', verfuegbarkeit: 'termine', camps: 'camps', camp: 'camps', kontakte: 'kontakte', kontakt: 'kontakte', 'kontakt-bearbeiten': 'kontakte', 'kontakt-loeschen': 'kontakte', konto: 'konto' };
  var current = '';
  function render(keepFocus) {
    var hash = location.hash.replace(/^#/, '') || 'anfragen';
    var parts = hash.split('/'), route = parts[0], id = decodeURIComponent(parts[1] || '');
    if (route !== 'verfuegbarkeit') draft = null;
    var views = {
      anfragen: viewInbox, anfrage: viewBooking, termine: viewAppointments, verfuegbarkeit: viewAvailability,
      camps: viewCamps, camp: viewCamp, kontakte: viewContacts, kontakt: viewContact,
      'kontakt-bearbeiten': viewContactEdit, 'kontakt-loeschen': viewContactDelete, neu: viewNewBooking, konto: viewAccount
    };
    app.innerHTML = (views[route] || viewInbox)(id);
    document.querySelectorAll('.a-tabs a').forEach(function (a) {
      if (a.getAttribute('data-tab') === (TAB_OF[route] || 'anfragen')) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current');
    });
    var n = M.data().bookings.filter(function (b) { return b.status === 'neu'; }).length;
    var badge = document.querySelector('[data-count-new]');
    badge.hidden = !n; badge.textContent = n;
    var h1 = app.querySelector('h1');
    document.title = (h1 ? h1.textContent + ' | ' : '') + 'CRM Horse & Mind';
    if (!keepFocus && hash !== current && h1) { h1.focus({ preventScroll: true }); window.scrollTo(0, 0); }
    var steps = app.querySelector('.steps'), on = steps && steps.querySelector('[aria-pressed="true"]');
    if (on && steps.scrollWidth > steps.clientWidth) steps.scrollLeft = on.offsetLeft - (steps.clientWidth - on.offsetWidth) / 2;
    current = hash;
  }
  window.addEventListener('hashchange', function () { if (ready) render(); });
  // Re-render after data changes, but never under someone's fingers in a form.
  M.onChange(function () { if (ready && !/^#(verfuegbarkeit|kontakt-bearbeiten|kontakt-loeschen|neu|konto)/.test(location.hash)) render(true); });

  /* ---------- saving ---------- */
  var toast = document.createElement('div');
  toast.className = 'toast'; toast.setAttribute('role', 'status'); toast.hidden = true;
  document.body.appendChild(toast);
  var toastTimer;
  function say(text, isError) {
    toast.textContent = text; toast.className = 'toast' + (isError ? ' toast--error' : ''); toast.hidden = false;
    clearTimeout(toastTimer); toastTimer = setTimeout(function () { toast.hidden = true; }, isError ? 7000 : 2500);
  }
  /** Run a write; on success optionally re-render, on failure show the German message (in the form if given). */
  function save(promise, form, okText) {
    var btn = form && form.querySelector('button[type=submit]');
    if (btn) btn.disabled = true;
    var box = form && form.querySelector('[data-error]');
    if (box) box.hidden = true;
    return Promise.resolve(promise).then(function (r) {
      if (okText) say(okText);
      return r;
    }, function (e) {
      var msg = (e && e.userMessage) || 'Etwas ist schiefgelaufen.';
      if (box) { box.textContent = msg; box.hidden = false; box.scrollIntoView({ block: 'nearest' }); } else say(msg, true);
      throw e;
    }).finally(function () { if (btn) btn.disabled = false; });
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

  /* ---------- events ---------- */
  function bookingId() { return decodeURIComponent((location.hash.split('/')[1] || '')); }

  app.addEventListener('click', function (e) {
    var t = e.target.closest('[data-action], [data-filter], [data-filter-link]');
    if (!t) return;
    if (t.hasAttribute('data-filter-link')) { inboxFilter = t.getAttribute('data-filter-link'); return; }
    if (t.hasAttribute('data-filter')) { inboxFilter = t.getAttribute('data-filter'); render(true); return; }
    var a = t.getAttribute('data-action');
    if (a === 'status') save(M.setStatus(bookingId(), t.getAttribute('data-status')), null, 'Status gespeichert').then(function () { render(true); }, function () {});
    if (a === 'waitlist') save(M.setWaitlist(bookingId(), t.getAttribute('data-value') === '1'), null, 'Gespeichert').then(function () { render(true); }, function () {});
    if (a === 'resend') save(M.resendMail(t.getAttribute('data-id')), null, 'E-Mail erneut gesendet').then(function () { render(true); }, function () {});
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
    if (a === 'contacts-csv') {
      var rows = [['Vorname', 'Nachname', 'E-Mail', 'Mobile', 'Strasse', 'PLZ', 'Ort', 'Kinder', 'Anfragen', 'Kontakt seit']];
      M.data().contacts.forEach(function (c) {
        rows.push([c.firstName, c.lastName, c.email, c.phone, c.street, c.zip, c.city,
          M.childrenOf(c.id).map(function (k) { return k.name + (k.age ? ' (' + k.age + ')' : ''); }).join(', '),
          M.bookingsOf(c.id).length, c.createdAt.slice(0, 10)]);
      });
      downloadCSV('kontakte-' + M.today() + '.csv', rows);
    }
    if (a === 'camp-csv') {
      var id = t.getAttribute('data-id'), camp = M.camp(id);
      var out = [['Kind', 'Alter', 'Hinweise', 'Elternteil', 'Mobile', 'E-Mail', 'Status', 'Warteliste']];
      M.data().bookings.filter(function (b) { return b.kind === 'camp' && b.campId === id && b.status !== 'abgesagt'; }).forEach(function (b) {
        var p = M.contact(b.contactId) || {};
        (b.childIds || []).forEach(function (kid) {
          var k = M.child(kid) || {};
          out.push([k.name, k.age, k.notes, fullName(p), p.phone, p.email, STATUS_LABEL[b.status], b.waitlist ? 'ja' : 'nein']);
        });
      });
      downloadCSV('camp-' + (camp ? camp.start : id) + '.csv', out);
    }
  });

  app.addEventListener('change', function (e) {
    if (e.target.name === 'kind' && e.target.closest('[data-form="booking-new"]')) { newKind = e.target.value; render(true); }
  });

  app.addEventListener('input', function (e) {
    if (e.target.id === 'q') {
      contactQuery = e.target.value;
      var all = M.data().contacts.slice();
      var q = contactQuery.trim().toLowerCase();
      var list = all.filter(function (c) {
        var kids = M.childrenOf(c.id).map(function (k) { return k.name; }).join(' ');
        return !q || (fullName(c) + ' ' + c.email + ' ' + c.phone + ' ' + c.city + ' ' + kids).toLowerCase().indexOf(q) !== -1;
      }).sort(function (a, b) { return fullName(a).localeCompare(fullName(b), 'de'); });
      app.querySelector('[data-contact-list]').innerHTML = contactRows(list);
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
    if (f === 'note') {
      if (!v.text.trim()) return;
      save(M.addNote(bookingId(), v.text), form, 'Notiz gespeichert').then(function () { render(true); }, function () {});
    }
    if (f === 'seats') save(M.setSeats(bookingId(), v.seats), form, 'Plätze gespeichert').then(function () { render(true); }, function () {});
    if (f === 'contact-edit') {
      var cid = form.getAttribute('data-id');
      save(M.updateContact(cid, v), form, 'Kontakt gespeichert').then(function () { location.hash = '#kontakt/' + cid; }, function () {});
    }
    if (f === 'child-edit') {
      save(M.updateChild(form.getAttribute('data-id'), v), form, 'Gespeichert').then(function () { var s2 = form.querySelector('[data-saved]'); if (s2) s2.hidden = false; }, function () {});
    }
    if (f === 'contact-delete') {
      save(M.deleteContact(form.getAttribute('data-id'), v.confirm), form, 'Kontakt gelöscht').then(function () { location.hash = '#kontakte'; render(); }, function () {});
    }
    if (f === 'booking-new') {
      var preset = form.getAttribute('data-contact');
      var body = { kind: v.kind, message: v.message || '', sendMail: !!v.sendMail };
      if (preset) body.contactId = preset;
      else ['firstName', 'lastName', 'email', 'phone'].forEach(function (k) { body[k] = v[k] || ''; });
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
    reset.title = 'Beispieldaten wiederherstellen';
    reset.addEventListener('click', function () {
      if (confirm('Alle Demo-Daten löschen und die Beispiele wiederherstellen?')) { M.reset(); location.hash = '#anfragen'; render(); }
    });
    top.insertBefore(reset, top.lastElementChild);
  } else {
    document.querySelectorAll('.a-badge').forEach(function (b) { b.hidden = true; });
    var acct = document.createElement('a');
    acct.className = 'a-link'; acct.href = '#konto';
    acct.innerHTML = icon('user') + '<span>Konto</span>';
    top.insertBefore(acct, top.lastElementChild);
    var side = document.querySelector('.a-side-foot');
    if (side) side.insertAdjacentHTML('afterbegin', '<a class="a-side-link" href="#konto">' + icon('user') + '<span>Konto</span></a>');
    M.onSessionEnd(function () { ready = false; showLogin('Deine Sitzung ist abgelaufen. Bitte melde dich wieder an.'); });
  }

  function start() {
    ready = true;
    document.body.classList.remove('is-login');
    document.body.classList.add('is-ready');
    render();
  }

  /* ---------- login (live only) ---------- */
  function showLogin(notice) {
    document.body.classList.add('is-login', 'is-ready');
    document.title = 'Anmelden | CRM Horse & Mind';
    app.innerHTML = '<div class="login"><h1 tabindex="-1">Anmelden</h1>' + (notice ? '<p class="a-muted">' + esc(notice) + '</p>' : '') +
      '<form class="card" data-login="password" novalidate>' +
      field('email', 'E-Mail', '', { type: 'email', inputmode: 'email', autocomplete: 'username', required: true }) +
      field('password', 'Passwort', '', { type: 'password', autocomplete: 'current-password', required: true }) +
      formError() + '<div class="form-end"><button class="btn" type="submit">Weiter</button></div></form></div>';
    app.querySelector('h1').focus();
  }
  function showCode(setup) {
    var html = '<div class="login"><h1 tabindex="-1">Code eingeben</h1>';
    if (setup) {
      html += '<section class="card"><h2>Authenticator-App neu einrichten</h2><p>Deine Zwei-Faktor-Anmeldung wurde zurückgesetzt. Füge in der App einen neuen Eintrag hinzu – «Schlüssel eingeben»:</p>' +
        '<p class="key">' + esc(setup.secret.replace(/(.{4})/g, '$1 ').trim()) + '</p><p><a href="' + esc(setup.uri) + '">Auf dem Handy: direkt in der App öffnen</a></p>' +
        '<h2>Wiederherstellungscodes</h2><p>Jetzt im Passwort-Manager speichern – sie werden nur dieses eine Mal angezeigt:</p><ol class="codes">' +
        setup.recoveryCodes.map(function (c) { return '<li>' + esc(c) + '</li>'; }).join('') + '</ol></section>';
    }
    html += '<form class="card" data-login="code" novalidate>' +
      field('code', setup ? 'Code aus der App (zur Bestätigung)' : '6-stelliger Code aus der App – oder ein Wiederherstellungscode', '', { inputmode: 'numeric', autocomplete: 'one-time-code', required: true }) +
      formError() + '<div class="form-end"><button class="btn" type="submit">Anmelden</button></div></form></div>';
    app.innerHTML = html;
    app.querySelector('#f-code').focus();
  }
  app.addEventListener('submit', function (e) {
    var step = e.target.getAttribute('data-login');
    if (!step) return;
    e.preventDefault();
    var form = e.target, v = values(form);
    if (step === 'password') {
      save(M.login(v.email, v.password), form).then(function (r) { showCode(r && r.setup); }, function () {});
    } else {
      save(M.totp(v.code), form).then(function () { start(); }, function (err) {
        // the half-login expired (10 min) → back to the first step
        if (err && /zuerst mit E-Mail/.test(err.userMessage || '')) showLogin(err.userMessage);
      });
    }
  });

  M.init().then(function (state) { if (state === 'login') showLogin(); else start(); });
})();
