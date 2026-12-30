/* Horse & Mind – demo backend (apiBase "mock").
   Answers the booking API from site.js and serves the CRM at /admin/.
   Data lives in this browser's localStorage only. The data model mirrors the planned
   database (contacts, children, bookings with status + flexible details, notes),
   so a real backend can replace this file without touching the pages. */
(function () {
  'use strict';
  var KEY = 'hm-demo-v1';
  var CFG = window.HM_CONFIG || {};
  var TZ = CFG.timezone || 'Europe/Zurich';
  var STATUSES = ['neu', 'kontaktiert', 'gebucht', 'bezahlt', 'abgeschlossen', 'abgesagt'];
  // Durations are examples until the real ones are known (site.json → services)
  var DEMO_MINUTES = { erstgespraech: 15, coaching: 60, reitpaedagogik: 60 };

  /* ---------- dates (Swiss time, as YYYY-MM-DD / HH:MM strings) ---------- */
  function today() {
    try { return new Intl.DateTimeFormat('en-CA', { timeZone: TZ }).format(new Date()); }
    catch (e) { return new Date().toISOString().slice(0, 10); }
  }
  function addDays(iso, n) {
    var d = new Date(iso + 'T12:00:00Z');
    d.setUTCDate(d.getUTCDate() + n);
    return d.toISOString().slice(0, 10);
  }
  function weekday(iso) { return new Date(iso + 'T12:00:00Z').getUTCDay(); } // 0 = Sunday
  function toMin(hhmm) { var p = hhmm.split(':'); return +p[0] * 60 + +p[1]; }
  function toHHMM(min) { return String(Math.floor(min / 60)).padStart(2, '0') + ':' + String(min % 60).padStart(2, '0'); }
  function stamp(daysAgo, hhmm) { return addDays(today(), -daysAgo) + 'T' + (hhmm || '09:00'); }
  function nowStamp() {
    var t = new Intl.DateTimeFormat('de-CH', { timeZone: TZ, hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).format(new Date());
    return today() + 'T' + t;
  }

  function uid(prefix) { return prefix + '_' + Math.random().toString(36).slice(2, 10); }
  function minutesOf(service) {
    var s = (CFG.services || []).filter(function (x) { return x.id === service; })[0];
    return (s && s.minutes) || DEMO_MINUTES[service] || 60;
  }
  function serviceLabel(id) {
    var s = (CFG.services || []).filter(function (x) { return x.id === id; })[0];
    return s ? s.label : id;
  }
  function camp(id) { return (CFG.camps || []).filter(function (c) { return c.id === id; })[0] || null; }

  /* ---------- storage ---------- */
  var memory = null; // used when localStorage is blocked (private mode)
  function read() {
    try {
      var raw = localStorage.getItem(KEY);
      if (raw) { var parsed = JSON.parse(raw); if (parsed && parsed.v === 1) return upgrade(parsed); }
    } catch (e) { /* fall through */ }
    if (memory) return memory;
    var fresh = upgrade(seed());
    write(fresh);
    return fresh;
  }
  // Demo data saved before the to-do module (Dec 2026) gets the new lists.
  function upgrade(db) {
    if (!db.amountsV) {
      db.bookings.forEach(function (b) {
        var c = camp(b.campId);
        if (b.amount === undefined) b.amount = b.kind === 'camp' && c && c.price ? c.price * (b.childIds || []).length : null;
        if (b.paidAt === undefined) b.paidAt = b.status === 'bezahlt' ? b.createdAt : null;
      });
      db.amountsV = 1;
    }
    if (!db.team) db.team = demoTeam();
    if (!db.horses) {
      var owner = db.contacts.filter(function (c) { return c.lastName === 'Keller'; })[0];
      db.horses = [
        { id: 'h_demo1', name: 'Starlett', kind: 'eigen', ownerId: null, bornYear: null, breed: '', notes: '', active: true },
        { id: 'h_demo2', name: 'Zappa', kind: 'eigen', ownerId: null, bornYear: null, breed: '', notes: '', active: true },
        { id: 'h_demo3', name: 'Icara', kind: 'eigen', ownerId: null, bornYear: null, breed: '', notes: '', active: true }
      ];
      if (owner) {
        db.horses.push({ id: 'h_demo4', name: 'Fiona', kind: 'pension', ownerId: owner.id, bornYear: 2014, breed: 'Haflinger', notes: 'Beispiel', active: true });
        db.bookings.push({ id: 'b_demo_p', kind: 'pension', status: 'gebucht', contactId: owner.id, horseId: 'h_demo4', box: 'Box 4', from: addDays(today(), -120), to: null,
          amount: 650, paidAt: null, childIds: [], createdAt: stamp(120), source: 'admin', message: '', details: {} });
      }
      db.stablePlaces = 9;
    }
    if (!db.assignments) db.assignments = (CFG.camps || [])[0] ? [{ id: 'as_demo1', memberId: 'tm_demo2', offerId: CFG.camps[0].id, role: 'Begleitung' }] : [];
    if (!db.tasks) db.tasks = demoTasks(db);
    if (!db.mailings) db.mailings = [];
    return db;
  }
  function demoTeam() {
    return [
      { id: 'tm_demo1', name: 'Manuela', role: 'Leitung', email: '', phone: '', active: true, userId: 'u_demo' },
      { id: 'tm_demo2', name: 'Lena', role: 'Camp-Helferin', email: '', phone: '', active: true, userId: null }
    ];
  }
  function demoTasks(db) {
    var b = db.bookings || [];
    var c1 = b.filter(function (x) { return x.kind === 'contact'; })[0] || {}, c2 = b.filter(function (x) { return x.kind === 'camp' && x.status === 'neu'; })[0] || {};
    return [
      { id: uid('t'), title: 'Zurückrufen wegen Wingwave', type: 'anruf', due: addDays(today(), -1), time: null, doneAt: null, contactId: c1.contactId || null, bookingId: c1.id || null, offerId: null, assigneeId: 'tm_demo1', notes: '', createdAt: stamp(2) },
      { id: uid('t'), title: 'Anmeldung bestätigen', type: 'email', due: today(), time: '10:00', doneAt: null, contactId: c2.contactId || null, bookingId: c2.id || null, offerId: null, assigneeId: 'tm_demo1', notes: '', createdAt: stamp(1) },
      { id: uid('t'), title: 'Material fürs Camp einkaufen', type: 'aufgabe', due: addDays(today(), 4), time: null, doneAt: null, contactId: null, bookingId: null, offerId: (CFG.camps || [])[0] ? CFG.camps[0].id : null, assigneeId: 'tm_demo2', notes: 'Malsachen, Pferdebürsten', createdAt: stamp(1) }
    ];
  }
  function write(db) {
    memory = db;
    try { localStorage.setItem(KEY, JSON.stringify(db)); } catch (e) { /* memory only */ }
  }
  function change(fn) { var db = read(); var out = fn(db); write(db); return out; }

  /* ---------- example data ---------- */
  function seed() {
    var c1 = (CFG.camps || [])[0], c2 = (CFG.camps || [])[1] || c1;
    var db = {
      v: 1,
      contacts: [], children: [], bookings: [], notes: [],
      campSeats: {},
      availability: {
        // weekday (0 = Sunday) → time ranges. Example hours until Manuela sets her own.
        hours: { 1: [], 2: [['13:30', '17:30']], 3: [['13:30', '17:30']], 4: [], 5: [['09:00', '12:00'], ['13:30', '17:00']], 6: [['09:00', '12:00']], 0: [] },
        blocked: []
      }
    };
    function contact(first, last, email, phone, city, daysAgo) {
      var c = { id: uid('c'), firstName: first, lastName: last, email: email, phone: phone, street: '', zip: '', city: city, createdAt: stamp(daysAgo), example: true };
      db.contacts.push(c); return c;
    }
    function child(contact, name, age, notes) {
      var k = { id: uid('k'), contactId: contact.id, name: name, age: age, notes: notes || '' };
      db.children.push(k); return k;
    }
    function booking(b) {
      b.id = uid('b'); b.example = true;
      b.details = b.details || {};
      db.bookings.push(b); return b;
    }
    function note(b, text, daysAgo) { db.notes.push({ id: uid('n'), bookingId: b.id, text: text, createdAt: stamp(daysAgo, '18:10') }); }

    var keller = contact('Sandra', 'Keller', 'sandra.keller@example.ch', '+41 79 111 22 33', 'Winterthur', 21);
    var meier = contact('Thomas', 'Meier', 'thomas.meier@example.ch', '+41 78 222 33 44', 'Seuzach', 3);
    var brunner = contact('Lea', 'Brunner', 'lea.brunner@example.ch', '+41 76 333 44 55', 'Winterthur', 1);
    var frei = contact('Nadine', 'Frei', 'nadine.frei@example.ch', '+41 79 444 55 66', 'Elgg', 40);
    var huber = contact('Marco', 'Huber', 'marco.huber@example.ch', '', 'Wiesendangen', 0);
    var steiner = contact('Julia', 'Steiner', 'julia.steiner@example.ch', '+41 77 555 66 77', 'Winterthur', 9);

    var mia = child(keller, 'Mia', 8, 'Leichte Pollenallergie');
    var noah = child(keller, 'Noah', 6);
    var elin = child(brunner, 'Elin', 9);
    var tim = child(steiner, 'Tim', 7, 'Hat etwas Angst vor grossen Tieren');

    if (c1) {
      var b1 = booking({ kind: 'camp', status: 'bezahlt', contactId: keller.id, campId: c1.id, childIds: [mia.id, noah.id], waitlist: false, createdAt: stamp(21, '20:41'), source: 'web:kids-camp', message: 'Die beiden möchten gerne zusammen in eine Gruppe.', details: { agb: true, privacy: true } });
      note(b1, 'Rechnung verschickt.', 18);
      note(b1, 'Zahlung eingegangen.', 12);
      booking({ kind: 'camp', status: 'neu', contactId: brunner.id, campId: c1.id, childIds: [elin.id], waitlist: false, createdAt: stamp(1, '07:55'), source: 'web:kids-camp', message: '', details: { agb: true, privacy: true } });
    }
    if (c2) {
      var b3 = booking({ kind: 'camp', status: 'kontaktiert', contactId: steiner.id, campId: c2.id, childIds: [tim.id], waitlist: false, createdAt: stamp(9, '21:15'), source: 'web:kids-camp', message: 'Tim ist eher schüchtern.', details: { agb: true, privacy: true } });
      note(b3, 'Telefoniert: Tim darf am ersten Tag mit Mama kommen.', 7);
    }
    var b4 = booking({ kind: 'appointment', status: 'gebucht', contactId: meier.id, service: 'erstgespraech', start: nextSlotDate(db, 2) + 'T14:00', createdAt: stamp(3, '12:30'), source: 'web:termin', message: 'Unser Sohn (10) hat seit dem Schulwechsel oft Bauchweh vor der Schule.', details: {} });
    note(b4, 'Rückruf am Abend gewünscht.', 2);
    booking({ kind: 'appointment', status: 'abgeschlossen', contactId: frei.id, service: 'coaching', start: addDays(today(), -14) + 'T09:00', createdAt: stamp(40, '19:02'), source: 'web:termin', message: '', details: {} });
    booking({ kind: 'contact', status: 'neu', contactId: huber.id, createdAt: stamp(0, '08:12'), source: 'web:kontakt', message: 'Guten Tag, bieten Sie Wingwave auch für Prüfungsangst an? Meine Tochter macht im Frühling die Gymi-Prüfung.', details: { interest: 'wingwave' } });
    return db;
  }
  // Next day (≥ n days from today) that has opening hours – keeps the example appointment realistic
  function nextSlotDate(db, n) {
    for (var i = n; i < n + 14; i++) {
      var d = addDays(today(), i);
      if ((db.availability.hours[weekday(d)] || []).length) return d;
    }
    return addDays(today(), n);
  }

  /* ---------- shared logic ---------- */
  function contactBookings(db, contactId) { return db.bookings.filter(function (b) { return b.contactId === contactId; }); }
  function active(b) { return b.status !== 'abgesagt'; }

  function seatsTaken(db, campId) {
    return db.bookings.filter(function (b) { return b.kind === 'camp' && b.campId === campId && !b.waitlist && active(b); })
      .reduce(function (n, b) { return n + (b.childIds || []).length; }, 0);
  }
  function seatsTotal(db, campId) {
    if (db.campSeats[campId] != null) return db.campSeats[campId];
    var c = camp(campId);
    return c && c.seats != null ? c.seats : null;
  }

  function freeSlots(db, service, days) {
    var dur = minutesOf(service), out = [], start = addDays(today(), 1);
    var taken = db.bookings.filter(function (b) { return b.kind === 'appointment' && active(b) && b.start; });
    for (var i = 0; i < days; i++) {
      var date = addDays(start, i), slots = [];
      if (db.availability.blocked.indexOf(date) === -1) {
        (db.availability.hours[weekday(date)] || []).forEach(function (r) {
          for (var t = toMin(r[0]); t + dur <= toMin(r[1]); t += 30) {
            var clash = taken.some(function (b) {
              if (b.start.slice(0, 10) !== date) return false;
              var bs = toMin(b.start.slice(11)), be = bs + minutesOf(b.service);
              return t < be && bs < t + dur;
            });
            if (!clash) slots.push(toHHMM(t));
          }
        });
      }
      out.push({ date: date, slots: slots });
    }
    return out;
  }

  // Find a contact by email (case-insensitive) or create one; newer form data fills the fields
  function upsertContact(db, f) {
    var email = String(f.email || '').trim().toLowerCase();
    var c = db.contacts.filter(function (x) { return x.email.toLowerCase() === email; })[0];
    if (!c) { c = { id: uid('c'), email: email, createdAt: nowStamp() }; db.contacts.push(c); }
    ['firstName', 'lastName', 'phone', 'street', 'zip', 'city'].forEach(function (k) {
      if (f[k] && String(f[k]).trim()) c[k] = String(f[k]).trim();
      else if (c[k] == null) c[k] = '';
    });
    return c;
  }
  function upsertChild(db, contactId, k) {
    var name = String(k.name || '').trim();
    var found = db.children.filter(function (x) { return x.contactId === contactId && x.name.toLowerCase() === name.toLowerCase(); })[0];
    if (!found) { found = { id: uid('k'), contactId: contactId, name: name, age: null, notes: '' }; db.children.push(found); }
    if (k.age) found.age = +k.age;
    if (k.notes) found.notes = String(k.notes).trim();
    return found;
  }

  var EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
  function userError(message) { var e = new Error(message); e.userMessage = message; return e; }
  function invalid(f) {
    if (!f.firstName || !f.lastName) return 'Bitte gib deinen Vor- und Nachnamen an.';
    if (!EMAIL.test(String(f.email || ''))) return 'Bitte prüfe deine E-Mail-Adresse.';
    return null;
  }
  // Everything the form sent that has no column of its own goes into details
  var CORE = ['firstName', 'lastName', 'email', 'phone', 'street', 'zip', 'city', 'message', 'source', 'children', 'date', 'camp', 'service', 'start'];
  function extras(f) {
    var d = {};
    Object.keys(f).forEach(function (k) {
      if (CORE.indexOf(k) === -1) d[k] = f[k] === 'on' ? true : f[k];
    });
    return d;
  }

  /* ---------- booking API (same contract as the real backend) ---------- */
  function respond(status, body) {
    return new Promise(function (resolve) {
      setTimeout(function () { resolve({ ok: status < 400, status: status, body: body }); }, 350);
    });
  }

  function handle(method, path, f) {
    var url = new URL(path, 'https://x');
    var p = url.pathname;
    if (method === 'GET' && p === '/slots') {
      var days = Math.min(+url.searchParams.get('days') || 21, 60);
      return respond(200, { days: freeSlots(read(), url.searchParams.get('service'), days) });
    }
    if (method !== 'POST') return respond(404, { error: 'Unbekannte Anfrage.' });
    var err = invalid(f || {});
    if (err) return respond(400, { error: err });

    if (p === '/bookings/camp') {
      return respond.apply(null, change(function (db) {
        var c = upsertContact(db, f);
        var kids = (f.children || []).map(function (k) { return upsertChild(db, c.id, k); });
        if (!kids.length) return [400, { error: 'Bitte gib mindestens ein Kind an.' }];
        var interest = f.date === 'interesse';
        var total = interest ? null : seatsTotal(db, f.date);
        var wait = !interest && total != null && seatsTaken(db, f.date) + kids.length > total;
        db.bookings.push({
          id: uid('b'), kind: interest ? 'interest' : 'camp', status: 'neu', contactId: c.id,
          campId: interest ? null : f.date, childIds: kids.map(function (k) { return k.id; }), waitlist: wait,
          amount: !interest && camp(f.date) && camp(f.date).price ? camp(f.date).price * kids.length : null, paidAt: null,
          createdAt: nowStamp(), source: f.source || '', message: f.message || '', details: extras(f)
        });
        if (interest) return [201, { message: 'Danke! Wir melden uns, sobald die nächsten Camp-Daten feststehen.' }];
        if (wait) return [201, { message: 'Danke! Das Camp ist leider voll – du stehst auf der Warteliste. Wir melden uns, sobald ein Platz frei wird.' }];
        return [201, { message: 'Danke! Deine Anmeldung ist angekommen. Wir melden uns mit der Bestätigung.' }];
      }));
    }
    if (p === '/bookings/appointment') {
      return respond.apply(null, change(function (db) {
        var date = String(f.start || '').slice(0, 10), time = String(f.start || '').slice(11);
        var day = freeSlots(db, f.service, 60).filter(function (d) { return d.date === date; })[0];
        if (!day || day.slots.indexOf(time) === -1) return [409, { error: 'Diese Zeit ist leider nicht mehr frei. Bitte wähle eine andere.' }];
        var c = upsertContact(db, f);
        db.bookings.push({
          id: uid('b'), kind: 'appointment', status: 'gebucht', contactId: c.id, service: f.service, start: f.start,
          createdAt: nowStamp(), source: f.source || '', message: f.message || '', details: extras(f)
        });
        return [201, { message: 'Danke! Dein Termin ist eingetragen.' }];
      }));
    }
    if (p === '/contact') {
      return respond.apply(null, change(function (db) {
        var c = upsertContact(db, f);
        db.bookings.push({
          id: uid('b'), kind: 'contact', status: 'neu', contactId: c.id,
          createdAt: nowStamp(), source: f.source || '', message: f.message || '', details: extras(f)
        });
        return [201, { message: 'Danke für deine Nachricht! Ich melde mich so bald wie möglich.' }];
      }));
    }
    return respond(404, { error: 'Unbekannte Anfrage.' });
  }

  /* ---------- Rundmails ---------- */
  function mailingAudience(db, pick) {
    var seen = {}, n = 0, out = 0, none = 0;
    db.contacts.forEach(function (c) {
      if (pick && pick.indexOf(c.id) === -1) return;
      var e = String(c.email || '').trim().toLowerCase();
      if (c.noMail) { out++; return; }
      if (!EMAIL.test(e)) { none++; return; }
      if (!seen[e]) { seen[e] = 1; n++; }
    });
    return { recipients: n, unsubscribed: out, noEmail: none };
  }
  function draftMailing(db, id) {
    var m = db.mailings.filter(function (x) { return x.id === id; })[0];
    if (!m) throw userError('Diese Rundmail gibt es nicht.');
    if (m.status !== 'draft') throw userError('Diese Rundmail wurde schon gesendet und kann nicht mehr geändert werden.');
    return m;
  }
  function mailingInput(m, f, all) {
    if (all || f.subject !== undefined) { var s = String(f.subject || '').trim(); if (!s) throw userError('Bitte gib einen Betreff ein.'); if (s.length > 150) throw userError('Der Betreff ist zu lang (max. 150 Zeichen).'); m.subject = s; }
    if (all || f.preheader !== undefined) { var p = String(f.preheader || '').trim(); if (p.length > 200) throw userError('Die Vorschauzeile ist zu lang (max. 200 Zeichen).'); m.preheader = p; }
    if (all || f.body !== undefined) { var b = String(f.body || '').replace(/\s+$/, ''); if (!b) throw userError('Der Text ist leer.'); if (b.length > 20000) throw userError('Der Text ist zu lang.'); m.body = b; }
    m.updatedAt = nowStamp();
    return m;
  }

  /* ---------- CRM functions (used by /admin/) ---------- */
  var crm = {
    STATUSES: STATUSES,
    today: today,
    minutesOf: minutesOf,
    serviceLabel: serviceLabel,
    camp: camp,
    data: read,
    contact: function (id) { return read().contacts.filter(function (c) { return c.id === id; })[0] || null; },
    booking: function (id) { return read().bookings.filter(function (b) { return b.id === id; })[0] || null; },
    childrenOf: function (contactId) { return read().children.filter(function (k) { return k.contactId === contactId; }); },
    child: function (id) { return read().children.filter(function (k) { return k.id === id; })[0] || null; },
    bookingsOf: function (contactId) { return contactBookings(read(), contactId); },
    notesOf: function (bookingId) { return read().notes.filter(function (n) { return n.bookingId === bookingId; }); },
    seatsTaken: function (campId) { return seatsTaken(read(), campId); },
    seatsTotal: function (campId) { return seatsTotal(read(), campId); },
    setStatus: function (id, status) {
      if (STATUSES.indexOf(status) === -1) return;
      change(function (db) { db.bookings.forEach(function (b) { if (b.id === id) { b.status = status; if (status === 'bezahlt' && !b.paidAt) b.paidAt = nowStamp(); } }); });
    },
    updateBooking: function (id, f) {
      change(function (db) {
        var b = db.bookings.filter(function (x) { return x.id === id; })[0];
        if (!b) throw userError('Diese Buchung gibt es nicht.');
        if (f.amount !== undefined) {
          var a = String(f.amount).replace(/['’\sCHF]/g, '').replace(',', '.');
          if (a !== '' && !/^\d{1,7}(\.\d{1,2})?$/.test(a)) throw userError('Bitte gib einen Betrag in CHF ein, z. B. 360 oder 360.50.');
          b.amount = a === '' ? null : +a;
        }
        if (f.status !== undefined) b.status = f.status;
        if (f.paid !== undefined) {
          if (f.paid) { b.paidAt = b.paidAt || nowStamp(); if (['neu', 'kontaktiert', 'gebucht'].indexOf(b.status) !== -1) b.status = 'bezahlt'; }
          else { b.paidAt = null; if (b.status === 'bezahlt') b.status = 'gebucht'; }
        } else if (f.status === 'bezahlt' && !b.paidAt) b.paidAt = nowStamp();
      });
    },
    setWaitlist: function (id, wait) {
      change(function (db) { db.bookings.forEach(function (b) { if (b.id === id) b.waitlist = !!wait; }); });
    },
    addNote: function (bookingId, text) {
      text = String(text || '').trim();
      if (!text) return;
      change(function (db) { db.notes.push({ id: uid('n'), bookingId: bookingId, text: text, createdAt: nowStamp() }); });
    },
    setSeats: function (campId, seats) {
      change(function (db) { db.campSeats[campId] = seats === '' || seats == null ? null : Math.max(0, +seats); });
    },
    availability: function () { return read().availability; },
    setAvailability: function (a) { change(function (db) { db.availability = a; }); },
    // Same rules + messages as the real admin API (AdminRecords.php); errors are thrown with userMessage.
    updateContact: function (id, fields) {
      change(function (db) {
        var c = db.contacts.filter(function (x) { return x.id === id; })[0];
        if (!c) throw userError('Diesen Kontakt gibt es nicht.');
        if (fields.email !== undefined) {
          var email = String(fields.email).trim().toLowerCase();
          if (!EMAIL.test(email)) throw userError('Bitte gib eine gültige E-Mail-Adresse ein.');
          var other = db.contacts.filter(function (x) { return x.id !== id && x.email.toLowerCase() === email; })[0];
          if (other) throw userError('Diese E-Mail gehört schon zu ' + (other.firstName + ' ' + other.lastName).trim() + '.');
          fields.email = email;
        }
        if (fields.email2 !== undefined) {
          var email2 = String(fields.email2).trim().toLowerCase();
          if (email2 && !EMAIL.test(email2)) throw userError('Bitte gib eine gültige E-Mail-Adresse ein.');
          var other2 = email2 && db.contacts.filter(function (x) { return x.id !== id && (x.email.toLowerCase() === email2 || (x.email2 || '') === email2); })[0];
          if (other2) throw userError('Diese E-Mail gehört schon zu ' + (other2.firstName + ' ' + other2.lastName).trim() + '.');
          if (email2 && email2 === (fields.email || c.email).toLowerCase()) throw userError('Die zweite E-Mail ist gleich wie die Haupt-E-Mail.');
          fields.email2 = email2;
        }
        if (fields.noMail !== undefined) c.noMail = !!fields.noMail;
        ['salutation', 'firstName', 'lastName', 'email', 'email2', 'phone', 'street', 'zip', 'city'].forEach(function (k) {
          if (fields[k] !== undefined) c[k] = String(fields[k]).trim();
        });
      });
    },
    updateChild: function (id, fields) {
      change(function (db) {
        var k = db.children.filter(function (x) { return x.id === id; })[0];
        if (!k) throw userError('Dieses Kind gibt es nicht.');
        if (fields.name !== undefined) {
          if (!String(fields.name).trim()) throw userError('Bitte gib den Namen des Kindes ein.');
          k.name = String(fields.name).trim();
        }
        if (fields.age !== undefined) {
          if (fields.age !== '' && (isNaN(+fields.age) || +fields.age < 0 || +fields.age > 25)) throw userError('Bitte gib ein Alter zwischen 0 und 25 ein.');
          k.age = fields.age === '' ? null : +fields.age;
        }
        if (fields.notes !== undefined) k.notes = String(fields.notes).trim();
      });
    },
    createBooking: function (f) {
      return change(function (db) {
        var c;
        if (f.contactId) {
          c = db.contacts.filter(function (x) { return x.id === f.contactId; })[0];
          if (!c) throw userError('Diesen Kontakt gibt es nicht.');
        } else {
          var err = invalid(f);
          if (err) throw userError(err);
          c = upsertContact(db, f);
          if (f.salutation) c.salutation = f.salutation;
        }
        var kids = f.kind === 'appointment' ? [] : (f.children || []).filter(function (k) { return k.name; }).map(function (k) { return upsertChild(db, c.id, k); });
        if (f.kind === 'camp' && !kids.length) throw userError('Bitte gib mindestens ein Kind an.');
        if (f.kind === 'camp' && !camp(f.offer)) throw userError('Bitte wähle ein Camp aus der Liste.');
        if (f.kind === 'appointment' && !/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(f.start || '')) throw userError('Bitte wähle Angebot, Datum und Zeit.');
        var total = f.kind === 'camp' ? seatsTotal(db, f.offer) : null;
        var wait = f.kind === 'camp' && total != null && seatsTaken(db, f.offer) + kids.length > total;
        var b = {
          id: uid('b'), kind: f.kind, status: f.kind === 'interest' ? 'neu' : 'gebucht', contactId: c.id,
          campId: f.kind === 'camp' ? f.offer : null, childIds: kids.map(function (k) { return k.id; }), waitlist: wait,
          service: f.kind === 'appointment' ? f.service : undefined, start: f.kind === 'appointment' ? f.start : undefined,
          createdAt: nowStamp(), source: 'admin', message: f.message || '', details: {},
          amount: f.amount !== undefined && f.amount !== '' ? +String(f.amount).replace(',', '.') : (f.kind === 'camp' && camp(f.offer) && camp(f.offer).price ? camp(f.offer).price * kids.length : null), paidAt: null
        };
        db.bookings.push(b);
        return { id: b.id, contactId: c.id, waitlist: wait };
      });
    },
    assignments: function () { return read().assignments; },
    horses: function () { return read().horses; },
    stable: function () {
      var db = read(), own = db.horses.filter(function (h) { return h.active && h.kind === 'eigen'; }).length, b = db.horses.filter(function (h) { return h.active && h.kind === 'pension'; }).length;
      return { total: db.stablePlaces, own: own, boarders: b, free: Math.max(0, db.stablePlaces - own - b) };
    },
    setStablePlaces: function (n) { if (isNaN(+n) || +n < 0) throw userError('Bitte gib die Anzahl Plätze ein (0–200).'); change(function (db) { db.stablePlaces = +n; }); },
    createHorse: function (f) {
      return change(function (db) {
        if (!String(f.name || '').trim()) throw userError('Bitte gib den Namen des Pferdes ein.');
        var used = db.horses.filter(function (h) { return h.active; }).length;
        if (db.stablePlaces && used >= db.stablePlaces && !f.force) throw userError('Alle ' + db.stablePlaces + ' Plätze sind belegt. Trotzdem erfassen?');
        var ownerId = null;
        if (f.kind === 'pension') {
          if (!f.from) throw userError('Bitte gib an, seit wann das Pferd bei uns ist.');
          if (f.contactId) ownerId = f.contactId;
          else { var err = invalid(f); if (err) throw userError('Bitte gib Vor- und Nachname und die E-Mail der Besitzerin / des Besitzers an.'); var oc = upsertContact(db, f); if (f.salutation) oc.salutation = f.salutation; ownerId = oc.id; }
        }
        var h = { id: uid('h'), name: String(f.name).trim(), kind: f.kind || 'pension', ownerId: ownerId, bornYear: f.bornYear ? +f.bornYear : null, breed: f.breed || '', notes: f.notes || '', active: true };
        db.horses.push(h);
        var bid = null;
        if (ownerId) {
          bid = uid('b');
          db.bookings.push({ id: bid, kind: 'pension', status: 'gebucht', contactId: ownerId, horseId: h.id, box: f.box || null, from: f.from, to: null,
            amount: f.monthly ? +String(f.monthly).replace(',', '.') : null, paidAt: null, childIds: [], createdAt: nowStamp(), source: 'admin', message: '', details: {} });
        }
        return { id: h.id, bookingId: bid };
      });
    },
    updateHorse: function (id, f) {
      change(function (db) {
        var h = db.horses.filter(function (x) { return x.id === id; })[0];
        if (!h) throw userError('Dieses Pferd gibt es nicht.');
        ['name', 'breed', 'notes'].forEach(function (k) { if (f[k] !== undefined) h[k] = String(f[k]).trim(); });
        if (f.bornYear !== undefined) h.bornYear = f.bornYear ? +f.bornYear : null;
        if (f.active !== undefined) h.active = !!f.active;
        var b = db.bookings.filter(function (x) { return x.horseId === id && x.kind === 'pension'; }).pop();
        if (b) {
          if (f.box !== undefined) b.box = f.box || null;
          if (f.from !== undefined) b.from = f.from;
          if (f.monthly !== undefined) b.amount = f.monthly === '' ? null : +String(f.monthly).replace(',', '.');
          if (f.to !== undefined) {
            if (f.to && b.from && f.to < b.from) throw userError('«Bis» liegt vor «seit».');
            b.to = f.to || null;
            if (f.to && f.to <= today()) { b.status = 'abgeschlossen'; h.active = false; }
          }
        }
      });
    },
    deleteHorse: function (id) {
      change(function (db) {
        if (db.bookings.some(function (b) { return b.horseId === id; }) || db.tasks.some(function (t) { return t.horseId === id; })) throw userError('Dieses Pferd hat eine Pension oder Aufgaben – stattdessen als ehemalig markieren.');
        db.horses = db.horses.filter(function (h) { return h.id !== id; });
      });
    },
    createMember: function (f) {
      return change(function (db) {
        if (!String(f.name || '').trim()) throw userError('Bitte gib den Namen ein.');
        var m = { id: uid('tm'), name: String(f.name).trim(), role: f.role || '', email: f.email || '', phone: f.phone || '', notes: f.notes || '', active: true, userId: null };
        db.team.push(m);
        return { id: m.id };
      });
    },
    updateMember: function (id, f) {
      change(function (db) {
        var m = db.team.filter(function (x) { return x.id === id; })[0];
        if (!m) throw userError('Diese Person gibt es nicht.');
        if (f.active === false && m.userId) throw userError('Personen mit CRM-Zugang bleiben aktiv.');
        if (f.name !== undefined && !String(f.name).trim()) throw userError('Bitte gib den Namen ein.');
        ['name', 'role', 'email', 'phone', 'notes'].forEach(function (k) { if (f[k] !== undefined) m[k] = String(f[k]).trim(); });
        if (f.active !== undefined) m.active = !!f.active;
      });
    },
    deleteMember: function (id) {
      change(function (db) {
        var m = db.team.filter(function (x) { return x.id === id; })[0];
        var used = db.tasks.some(function (t) { return t.assigneeId === id; }) || db.assignments.some(function (a) { return a.memberId === id; });
        if (!m || m.userId || used) throw userError('Diese Person hat Aufgaben oder Einsätze (oder einen CRM-Zugang) – stattdessen deaktivieren.');
        db.team = db.team.filter(function (x) { return x.id !== id; });
      });
    },
    assign: function (memberId, offerId, role) {
      return change(function (db) {
        if (!camp(offerId)) throw userError('Bitte wähle ein Camp oder eine Gruppe.');
        if (db.assignments.some(function (a) { return a.memberId === memberId && a.offerId === offerId; })) throw userError('Diese Person ist hier schon eingeteilt.');
        var a = { id: uid('as'), memberId: memberId, offerId: offerId, role: role || '' };
        db.assignments.push(a);
        return { id: a.id };
      });
    },
    unassign: function (id) { change(function (db) { db.assignments = db.assignments.filter(function (a) { return a.id !== id; }); }); },
    tasks: function () { return read().tasks; },
    team: function () { return read().team; },
    createTask: function (f) {
      return change(function (db) {
        if (!String(f.title || '').trim()) throw userError('Was ist zu tun? Bitte gib einen Titel ein.');
        if (!/^\d{4}-\d{2}-\d{2}$/.test(f.due || '')) throw userError('Bitte gib ein Datum an, bis wann es erledigt sein soll.');
        var b = f.bookingId ? db.bookings.filter(function (x) { return x.id === f.bookingId; })[0] : null;
        var t = { id: uid('t'), title: String(f.title).trim(), type: f.type || 'aufgabe', due: f.due, time: f.time || null, doneAt: null,
          contactId: f.contactId || (b ? b.contactId : null), bookingId: f.bookingId || null, offerId: f.offerId || null, horseId: f.horseId || null,
          assigneeId: f.assigneeId || null, notes: f.notes || '', createdAt: nowStamp() };
        db.tasks.push(t);
        return { id: t.id };
      });
    },
    updateTask: function (id, f) {
      change(function (db) {
        var t = db.tasks.filter(function (x) { return x.id === id; })[0];
        if (!t) throw userError('Diese Aufgabe gibt es nicht.');
        if (f.title !== undefined) { if (!String(f.title).trim()) throw userError('Was ist zu tun? Bitte gib einen Titel ein.'); t.title = String(f.title).trim(); }
        ['type', 'due', 'notes', 'contactId', 'bookingId', 'offerId', 'horseId', 'assigneeId'].forEach(function (k) { if (f[k] !== undefined) t[k] = f[k] || (k === 'notes' ? '' : null); });
        if (f.time !== undefined) t.time = f.time || null;
        if (f.done !== undefined) t.doneAt = f.done ? (t.doneAt || nowStamp()) : null;
      });
    },
    deleteTask: function (id) { change(function (db) { db.tasks = db.tasks.filter(function (x) { return x.id !== id; }); }); },
    /* Rundmails (demo: nothing is sent) */
    mailings: function () {
      var db = read();
      return db.mailings.slice().reverse().map(function (m) {
        return Object.assign({}, m, { audience: m.audience || null, reach: mailingAudience(db, m.audience ? m.audience.contactIds : null) });
      });
    },
    mailingAudience: function () { return mailingAudience(read()); },
    createMailing: function (f) {
      return change(function (db) {
        var m = mailingInput({ id: uid('ml'), status: 'draft', recipients: 0, progress: { sent: 0, pending: 0, failed: 0, cancelled: 0 }, tested: false, queuedAt: null, createdAt: nowStamp() }, f, true);
        db.mailings.push(m);
        return { id: m.id };
      });
    },
    updateMailing: function (id, f) {
      change(function (db) {
        var m = draftMailing(db, id);
        if (f.audience !== undefined) {
          if (f.audience === null) m.audience = null;
          else {
            var ids = (f.audience.contactIds || []).filter(function (x, i, a) { return a.indexOf(x) === i; });
            if (!ids.length) throw userError('Bitte wähle mindestens eine Person aus.');
            m.audience = { contactIds: ids };
          }
        }
        if (f.subject !== undefined || f.preheader !== undefined || f.body !== undefined) mailingInput(m, f, false).tested = false;
      });
    },
    deleteMailing: function (id) { change(function (db) { draftMailing(db, id); db.mailings = db.mailings.filter(function (m) { return m.id !== id; }); }); },
    testMailing: function (id) { return change(function (db) { draftMailing(db, id).tested = true; return { ok: true, to: 'demo@example.ch', demo: true }; }); },
    sendMailing: function (id, confirmCount) {
      return change(function (db) {
        var m = draftMailing(db, id), n = mailingAudience(db, m.audience ? m.audience.contactIds : null).recipients;
        if (!m.tested) throw userError('Bitte schick dir zuerst eine Testmail und schau sie an.');
        if (+confirmCount !== n) throw userError('Zur Bestätigung bitte die Anzahl Empfängerinnen und Empfänger eingeben (' + n + ').');
        m.status = 'sent'; m.recipients = n; m.queuedAt = nowStamp(); m.progress = { sent: n, pending: 0, failed: 0, cancelled: 0 };
        return { ok: true, recipients: n, hours: Math.round(n / 10) / 10, demo: true };
      });
    },
    // Same as POST /admin/mailings/{id}/resend (demo: every contact with e-mail counts as a recipient of the sent mail).
    resendMailing: function (id, text, mode) {
      text = String(text || '').replace(/\r/g, '');
      if (!text.trim()) throw userError('Bitte füge die Fehlerliste aus «Track Delivery» ein.');
      var SUSP = /outgoing mail suspension|enforce_mail_permissions|has exceeded the max (emails|defers)/i, RE = /[a-z0-9._%+'-]+@[a-z0-9.-]+\.[a-z]{2,}/g;
      var entries = /^\s*Event\s*:/mi.test(text) ? text.split(/^(?=\s*Event\s*:)/mi) : text.split('\n'), found = [];
      entries.forEach(function (e) {
        if (!SUSP.test(e)) return;
        var sm = /Sender\s+(\S+@\S+)\s+has an outgoing/i.exec(e), sender = sm ? sm[1].toLowerCase().replace(/\.$/, '') : '';
        var rm = /^\s*Recipient\s*:\s*(.+)$/mi.exec(e);
        ((rm ? rm[1] : e).toLowerCase().match(RE) || []).forEach(function (a) { if (a !== sender && found.indexOf(a) === -1) found.push(a); });
      });
      if (!found.length) throw userError('Im Text steht keine Zeile mit «outgoing mail suspension». Bitte in «Track Delivery» die Fehler (Failures) kopieren.');
      var run = mode === 'run';
      return (run ? change : function (fn) { return fn(read()); })(function (db) {
        var m = db.mailings.filter(function (x) { return x.id === id; })[0];
        if (!m) throw userError('Diese Rundmail gibt es nicht.');
        if (m.status === 'draft') throw userError('Diese Rundmail wurde noch nicht gesendet.');
        var r = { dryRun: !run, demo: true, found: found.length, missed: [], unsubscribed: [], gone: [], other: [] };
        found.forEach(function (a) {
          var c = db.contacts.filter(function (x) { return (x.email || '').toLowerCase() === a; })[0];
          if (!c) { r.other.push(a); return; }
          var row = { id: c.id, name: (c.firstName + ' ' + c.lastName).trim(), email: c.email };
          if (c.noMail) r.unsubscribed.push(row); else r.missed.push(row);
        });
        if (run) {
          if (!r.missed.length) throw userError('Niemand aus der Liste muss die Rundmail nochmals bekommen.');
          var n = { id: uid('ml'), status: 'draft', subject: m.subject, preheader: m.preheader, body: m.body, audience: { contactIds: r.missed.map(function (x) { return x.id; }) },
            recipients: 0, progress: { sent: 0, pending: 0, failed: 0, cancelled: 0 }, tested: false, queuedAt: null, createdAt: nowStamp(), updatedAt: nowStamp() };
          db.mailings.push(n); r.id = n.id;
        }
        return r;
      });
    },
    cancelMailing: function () { throw userError('Diese Rundmail wird gerade nicht gesendet.'); },
    // Same as POST /admin/bounces: every address in the text matched against the contacts.
    bounces: function (text, mode) {
      text = String(text || '');
      if (!text.trim()) throw userError('Bitte füge die Liste mit den unzustellbaren Adressen ein.');
      if (/outgoing mail suspension|enforce_mail_permissions|has exceeded the max (emails|defers)/i.test(text)) throw userError('Diese Liste enthält Mails, die unser eigener Server wegen einer Sperre des Absenders nicht verschickt hat («outgoing mail suspension»). Diese Adressen sind in Ordnung – bitte nur echte Rückläufer einfügen (z. B. «User unknown», «mailbox does not exist»).');
      var found = (text.toLowerCase().match(/[a-z0-9._%+'-]+@[a-z0-9.-]+\.[a-z]{2,}/g) || []).map(function (a) { return a.replace(/^[.'-]+|[.'-]+$/g, ''); })
        .filter(function (a, i, all) { return all.indexOf(a) === i; });
      if (!found.length) throw userError('Im eingefügten Text ist keine E-Mail-Adresse zu finden.');
      var run = mode === 'run';
      return (run ? change : function (fn) { return fn(read()); })(function (db) {
        var r = { dryRun: !run, demo: true, found: found.length, mark: [], already: [], second: [], unknown: [], ignored: [], marked: 0 };
        found.forEach(function (a) {
          var main = db.contacts.filter(function (c) { return (c.email || '').toLowerCase() === a; })[0];
          var sec = !main && db.contacts.filter(function (c) { return (c.email2 || '').toLowerCase() === a; })[0];
          var row = function (c) { return { id: c.id, name: (c.firstName + ' ' + c.lastName).trim(), email: a }; };
          if (/@horseandmind\.ch$/.test(a) || /^(mailer-daemon|postmaster|no-?reply|do-?not-?reply|bounces?|abuse|root|cpanel|exim)[^@]*@/.test(a)) r.ignored.push(a);
          else if (main) { if (main.noMail || r.mark.some(function (x) { return x.id === main.id; })) r.already.push(row(main)); else r.mark.push(row(main)); }
          else if (sec) r.second.push(row(sec));
          else r.unknown.push(a);
        });
        if (run) r.mark.forEach(function (x) { db.contacts.filter(function (c) { return c.id === x.id; })[0].noMail = true; r.marked++; });
        return r;
      });
    },
    // Same as POST /admin/contacts/{id}/merge: everything moves to «into», children with the same name become one.
    mergeContact: function (id, intoId) {
      change(function (db) {
        var from = db.contacts.filter(function (x) { return x.id === id; })[0], into = db.contacts.filter(function (x) { return x.id === intoId; })[0];
        if (!from || !into) throw userError('Diesen Kontakt gibt es nicht.');
        if (from === into) throw userError('Bitte einen anderen Kontakt wählen.');
        db.children.filter(function (k) { return k.contactId === id; }).forEach(function (k) {
          var same = db.children.filter(function (x) { return x.contactId === intoId && x.name.toLowerCase() === k.name.toLowerCase(); })[0];
          if (!same) { k.contactId = intoId; return; }
          if (same.age == null) same.age = k.age;
          if (!same.notes) same.notes = k.notes;
          db.bookings.forEach(function (b) { if (b.childIds) b.childIds = b.childIds.map(function (c) { return c === k.id ? same.id : c; }).filter(function (c, i, a) { return a.indexOf(c) === i; }); });
          db.children = db.children.filter(function (x) { return x !== k; });
        });
        db.bookings.forEach(function (b) { if (b.contactId === id) b.contactId = intoId; });
        db.notes.forEach(function (n) { if (n.contactId === id) n.contactId = intoId; });
        db.tasks.forEach(function (t) { if (t.contactId === id) t.contactId = intoId; });
        (db.horses || []).forEach(function (h) { if (h.ownerId === id) h.ownerId = intoId; });
        ['firstName', 'lastName', 'phone', 'street', 'zip', 'city', 'salutation'].forEach(function (k) { if (!into[k] && from[k]) into[k] = from[k]; });
        db.contacts = db.contacts.filter(function (x) { return x.id !== id; });
      });
    },
    deleteContact: function (id, confirmEmail) {
      change(function (db) {
        var c = db.contacts.filter(function (x) { return x.id === id; })[0];
        if (!c) throw userError('Diesen Kontakt gibt es nicht.');
        if (String(confirmEmail || '').trim().toLowerCase() !== c.email.toLowerCase()) throw userError('Zur Bestätigung bitte die E-Mail-Adresse des Kontakts eingeben.');
        var bookingIds = db.bookings.filter(function (b) { return b.contactId === id; }).map(function (b) { return b.id; });
        db.notes = db.notes.filter(function (n) { return bookingIds.indexOf(n.bookingId) === -1 && n.contactId !== id; });
        db.bookings = db.bookings.filter(function (b) { return b.contactId !== id; });
        db.children = db.children.filter(function (k) { return k.contactId !== id; });
        db.contacts = db.contacts.filter(function (x) { return x.id !== id; });
        db.tasks = db.tasks.filter(function (t) { return t.contactId !== id && bookingIds.indexOf(t.bookingId) === -1; });
        (db.horses || []).forEach(function (h) { if (h.ownerId === id) { h.ownerId = null; h.active = false; } });
      });
    },
    // Same rules as AdminRecords::deleteBooking: contact + children stay, notes move to the contact,
    // open to-dos go, finished ones stay on the contact.
    deleteBooking: function (id) {
      change(function (db) {
        var b = db.bookings.filter(function (x) { return x.id === id; })[0];
        if (!b) throw userError('Diese Buchung gibt es nicht.');
        db.notes.forEach(function (n) { if (n.bookingId === id) { n.bookingId = null; n.contactId = b.contactId; } });
        db.tasks = db.tasks.filter(function (t) { return t.bookingId !== id || t.doneAt; });
        db.tasks.forEach(function (t) { if (t.bookingId === id) { t.bookingId = null; t.contactId = t.contactId || b.contactId; } });
        db.bookings = db.bookings.filter(function (x) { return x.id !== id; });
      });
    },
    reset: function () { try { localStorage.removeItem(KEY); } catch (e) { /* ignore */ } memory = null; return read(); },
    onChange: function (fn) { window.addEventListener('storage', function (e) { if (e.key === KEY) fn(); }); }
  };

  window.HMMock = {
    request: handle,
    seatsLeft: function (campId) {
      var db = read(), total = seatsTotal(db, campId);
      return total == null ? null : total - seatsTaken(db, campId);
    },
    crm: crm
  };
})();
