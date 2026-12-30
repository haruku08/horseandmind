/* Horse & Mind – CRM data layer (/admin/).
   One interface for both worlds:
   - demo (GitHub Pages, apiBase "mock"): wraps window.HMMock.crm (localStorage, example data)
   - live (horseandmind.ch): the PHP API at the same origin (/api) – login with password + 2FA,
     snapshot GET /api/admin/data kept in memory, every write goes to the server and reloads.
   Reads are synchronous (from memory); writes return Promises. Errors carry a German message. */
(function () {
  'use strict';
  var CFG = window.HM_CONFIG || {};
  var TZ = CFG.timezone || 'Europe/Zurich';
  var MOCK = window.HMMock && window.HMMock.crm;
  var MONTHS = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
  var DEFAULT_MINUTES = { erstgespraech: 30, coaching: 60, reitpaedagogik: 60 };

  function today() {
    try { return new Intl.DateTimeFormat('en-CA', { timeZone: TZ }).format(new Date()); }
    catch (e) { return new Date().toISOString().slice(0, 10); }
  }
  function minutesOf(service) {
    var s = (CFG.services || []).filter(function (x) { return x.id === service; })[0];
    return (s && s.minutes) || DEFAULT_MINUTES[service] || 60;
  }
  function serviceLabel(id) {
    var s = (CFG.services || []).filter(function (x) { return x.id === id; })[0];
    return s ? s.label : id;
  }
  function formatRange(start, end) {
    if (!start) return '';
    end = end || start;
    var a = start.split('-').map(Number), b = end.split('-').map(Number);
    if (a[0] === b[0] && a[1] === b[1]) return a[2] + '.–' + b[2] + '. ' + MONTHS[b[1] - 1] + ' ' + b[0];
    if (a[0] === b[0]) return a[2] + '. ' + MONTHS[a[1] - 1] + ' – ' + b[2] + '. ' + MONTHS[b[1] - 1] + ' ' + b[0];
    return a[2] + '. ' + MONTHS[a[1] - 1] + ' ' + a[0] + ' – ' + b[2] + '. ' + MONTHS[b[1] - 1] + ' ' + b[0];
  }
  function fail(message) { var e = new Error(message); e.userMessage = message; return e; }
  /** Run writes one after another; never rejects. → [{ ok: true } | { ok: false, error: 'German message' }] */
  function sequence(fns) {
    var out = [];
    return fns.reduce(function (p, fn) {
      return p.then(function () { return Promise.resolve().then(fn).then(function () { out.push({ ok: true }); }, function (e) { out.push({ ok: false, error: (e && e.userMessage) || 'Etwas ist schiefgelaufen.' }); }); });
    }, Promise.resolve()).then(function () { return out; });
  }

  /* ---------- demo: the in-browser mock ---------- */
  if (MOCK) {
    var later = function (fn) { return function () { var args = arguments; return new Promise(function (resolve, reject) { try { resolve(fn.apply(null, args)); } catch (e) { reject(e.userMessage ? e : fail(e.message)); } }); }; };
    window.HMAdminData = {
      mode: 'demo',
      init: function () { return Promise.resolve('ready'); },
      me: function () { return { user: { id: 'u_demo', name: 'Manuela (Demo)', email: 'demo@example.ch' } }; },
      users: function () { return []; },
      today: today, minutesOf: minutesOf, serviceLabel: serviceLabel, camp: MOCK.camp,
      upcomingCamps: function () { return CFG.camps || []; },
      data: MOCK.data, contact: MOCK.contact, booking: MOCK.booking, childrenOf: MOCK.childrenOf, child: MOCK.child,
      bookingsOf: MOCK.bookingsOf, notesOf: MOCK.notesOf, seatsTaken: MOCK.seatsTaken, seatsTotal: MOCK.seatsTotal,
      availability: MOCK.availability,
      mailsOf: function () { return []; },
      tasks: MOCK.tasks, team: MOCK.team, assignments: MOCK.assignments,
      createMember: later(MOCK.createMember), updateMember: later(MOCK.updateMember), deleteMember: later(MOCK.deleteMember),
      assign: later(MOCK.assign), unassign: later(MOCK.unassign),
      horses: MOCK.horses, stable: MOCK.stable, createHorse: later(MOCK.createHorse), updateHorse: later(MOCK.updateHorse),
      deleteHorse: later(MOCK.deleteHorse), setStablePlaces: later(MOCK.setStablePlaces),
      createTask: later(MOCK.createTask), updateTask: later(MOCK.updateTask), deleteTask: later(MOCK.deleteTask),
      setStatus: later(MOCK.setStatus), setWaitlist: later(MOCK.setWaitlist), addNote: later(MOCK.addNote), updateBooking: later(MOCK.updateBooking), deleteBooking: later(MOCK.deleteBooking),
      setSeats: later(MOCK.setSeats), setAvailability: later(MOCK.setAvailability),
      updateContact: later(MOCK.updateContact), updateChild: later(MOCK.updateChild),
      createBooking: later(MOCK.createBooking), deleteContact: later(MOCK.deleteContact), mergeContact: later(MOCK.mergeContact), bounces: later(MOCK.bounces),
      resendMail: function () { return Promise.reject(fail('Im Demo-Modus werden keine E-Mails gesendet.')); },
      bulk: sequence,
      mailings: MOCK.mailings, mailingAudience: MOCK.mailingAudience,
      createMailing: later(MOCK.createMailing), updateMailing: later(MOCK.updateMailing), deleteMailing: later(MOCK.deleteMailing),
      testMailing: later(MOCK.testMailing), sendMailing: later(MOCK.sendMailing), resendMailing: later(MOCK.resendMailing), cancelMailing: later(MOCK.cancelMailing),
      reset: MOCK.reset, onChange: MOCK.onChange
    };
    return;
  }

  /* ---------- live: the PHP API ---------- */
  var BASE = (CFG.base || '') + '/api';
  var snap = null, me = null, listeners = [], onLogout = null;

  function api(method, path, body) {
    var headers = { 'Accept': 'application/json' };
    if (body !== undefined) headers['Content-Type'] = 'application/json';
    if (me && me.csrf && method !== 'GET') headers['X-CSRF-Token'] = me.csrf;
    return fetch(BASE + path, { method: method, headers: headers, credentials: 'same-origin', cache: 'no-store', body: body === undefined ? undefined : JSON.stringify(body) })
      .catch(function () { throw fail('Keine Verbindung zum Server – die Änderung wurde nicht gespeichert. Bitte versuch es nochmals.'); })
      .then(function (res) {
        return res.json().catch(function () { return {}; }).then(function (data) {
          if (res.ok) return data;
          if (res.status === 401 && path.indexOf('/auth/') !== 0) { me = null; snap = null; if (onLogout) onLogout(); }
          throw fail(data.error || 'Etwas ist schiefgelaufen (' + res.status + ').');
        });
      });
  }
  function load() {
    return api('GET', '/admin/data').then(function (d) { snap = d; listeners.forEach(function (fn) { fn(); }); return d; });
  }
  var batching = 0; // inside bulk(): no reload after each write, one at the end
  function write(method, path, body) { return api(method, path, body).then(function (r) { return batching ? r : load().then(function () { return r; }); }); }
  function byId(list, id) { return (list || []).filter(function (x) { return x.id === id; })[0] || null; }
  function offer(id) { return snap ? byId(snap.offers, id) : null; }

  // Reload when the tab comes back (someone else may have changed something).
  document.addEventListener('visibilitychange', function () { if (!document.hidden && me) load().catch(function () {}); });

  window.HMAdminData = {
    mode: 'live',
    /** 'ready' (logged in, data loaded) or 'login' */
    init: function () {
      return api('GET', '/auth/me').then(function (m) { me = m; return load().then(function () { return 'ready'; }); }, function () { return 'login'; });
    },
    onSessionEnd: function (fn) { onLogout = fn; },
    login: function (email, password) { return api('POST', '/auth/login', { email: email, password: password }); },
    resetRequest: function (email) { return api('POST', '/auth/password-reset', { email: email }); },
    resetConfirm: function (token, password, code) { return api('POST', '/auth/password-reset/confirm', { token: token, password: password, code: code }); },
    totp: function (code) { return api('POST', '/auth/totp', { code: code }).then(function (m) { me = m; return load(); }); },
    logout: function () { return api('POST', '/auth/logout', {}).catch(function () {}).then(function () { me = null; snap = null; }); },
    me: function () { return me; },
    users: function () { return (snap && snap.users) || []; },
    invitations: function () { return (snap && snap.invitations) || []; },
    invite: function (name, email) { return write('POST', '/admin/invitations', { name: name, email: email }); },
    resendInvite: function (id) { return write('POST', '/admin/invitations/' + encodeURIComponent(id) + '/resend', {}); },
    revokeInvite: function (id) { return write('DELETE', '/admin/invitations/' + encodeURIComponent(id), {}); },
    changePassword: function (password, code, newPassword) { return api('POST', '/admin/password', { password: password, code: code, newPassword: newPassword }); },
    reset2fa: function (userId, password, code) { return write('POST', '/admin/users/' + encodeURIComponent(userId) + '/reset-2fa', { password: password, code: code }); },

    today: today, minutesOf: minutesOf, serviceLabel: serviceLabel,
    /** Camp as the screens expect it: from the build config, else from the database (also past camps). */
    camp: function (id) {
      var c = (CFG.camps || []).filter(function (x) { return x.id === id; })[0];
      if (c) return c;
      var o = offer(id);
      return o ? { id: o.id, title: o.title, start: o.start, end: o.end, time: o.time || '', price: o.price, seats: o.seats, label: formatRange(o.start, o.end) } : null;
    },
    upcomingCamps: function () {
      var t = today();
      return ((snap && snap.offers) || []).filter(function (o) { return o.type === 'camp' && o.end >= t; })
        .map(function (o) { return window.HMAdminData.camp(o.id); });
    },
    data: function () { return snap || { contacts: [], children: [], bookings: [], notes: [], offers: [], mails: [], availability: { hours: {}, blocked: [] } }; },
    contact: function (id) { return byId(snap && snap.contacts, id); },
    booking: function (id) { return byId(snap && snap.bookings, id); },
    child: function (id) { return byId(snap && snap.children, id); },
    childrenOf: function (cid) { return ((snap && snap.children) || []).filter(function (k) { return k.contactId === cid; }); },
    bookingsOf: function (cid) { return ((snap && snap.bookings) || []).filter(function (b) { return b.contactId === cid; }); },
    notesOf: function (bid) { return ((snap && snap.notes) || []).filter(function (n) { return n.bookingId === bid; }); },
    mailsOf: function (bid) { return ((snap && snap.mails) || []).filter(function (m) { return m.bookingId === bid; }); },
    tasks: function () { return (snap && snap.tasks) || []; },
    team: function () { return (snap && snap.team) || []; },
    assignments: function () { return (snap && snap.assignments) || []; },
    horses: function () { return (snap && snap.horses) || []; },
    stable: function () { return (snap && snap.stable) || { total: 0, own: 0, boarders: 0, free: 0 }; },
    createHorse: function (f) { return write('POST', '/admin/horses', f); },
    updateHorse: function (id, f) { return write('PATCH', '/admin/horses/' + encodeURIComponent(id), f); },
    deleteHorse: function (id) { return write('DELETE', '/admin/horses/' + encodeURIComponent(id), {}); },
    setStablePlaces: function (n) { return write('PATCH', '/admin/stable', { places: n }); },
    importStatus: function () { return api('GET', '/admin/import/zoho'); },
    /** Upload a Zoho CSV export as it is (text/csv body). */
    importUpload: function (type, file) {
      return fetch(BASE + '/admin/import/zoho/upload?type=' + encodeURIComponent(type), {
        method: 'POST', credentials: 'same-origin', cache: 'no-store', body: file,
        headers: { 'Content-Type': 'text/csv', 'Accept': 'application/json', 'X-CSRF-Token': (me && me.csrf) || '' }
      }).catch(function () { throw fail('Keine Verbindung zum Server – die Datei wurde nicht hochgeladen.'); })
        .then(function (res) { return res.json().catch(function () { return {}; }).then(function (d) { if (res.ok) return d; throw fail(d.error || 'Hochladen fehlgeschlagen (' + res.status + ').'); }); });
    },
    importDeleteFiles: function () { return api('DELETE', '/admin/import/zoho/files', {}); },
    importMapping: function (type, mapping) { return api('PUT', '/admin/import/zoho/mapping', { type: type, mapping: mapping }); },
    importRun: function (mode) { return mode === 'run' ? write('POST', '/admin/import/zoho', { mode: 'run' }) : api('POST', '/admin/import/zoho', { mode: 'dry' }); },
    bexioStatus: function () { return api('GET', '/admin/import/bexio'); },
    /** Upload the bexio address export as it is (CSV or Excel). */
    bexioUpload: function (file) {
      var xlsx = /\.xlsx$/i.test(file.name || '');
      return fetch(BASE + '/admin/import/bexio/upload', {
        method: 'POST', credentials: 'same-origin', cache: 'no-store', body: file,
        headers: { 'Content-Type': xlsx ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'text/csv', 'Accept': 'application/json', 'X-CSRF-Token': (me && me.csrf) || '' }
      }).catch(function () { throw fail('Keine Verbindung zum Server – die Datei wurde nicht hochgeladen.'); })
        .then(function (res) { return res.json().catch(function () { return {}; }).then(function (d) { if (res.ok) return d; throw fail(d.error || 'Hochladen fehlgeschlagen (' + res.status + ').'); }); });
    },
    bexioDeleteFile: function () { return api('DELETE', '/admin/import/bexio/file', {}); },
    bexioRun: function (mode) { return mode === 'run' ? write('POST', '/admin/import/bexio', { mode: 'run' }) : api('POST', '/admin/import/bexio', { mode: 'dry' }); },
    /** Unzustellbare Adressen: pasted text → dry run report, or «run» = mark them «Keine Rundmails». */
    bounces: function (text, mode) { return mode === 'run' ? write('POST', '/admin/bounces', { text: text, mode: 'run' }) : api('POST', '/admin/bounces', { text: text, mode: 'dry' }); },
    createMember: function (f) { return write('POST', '/admin/team', f); },
    updateMember: function (id, f) { return write('PATCH', '/admin/team/' + encodeURIComponent(id), f); },
    deleteMember: function (id) { return write('DELETE', '/admin/team/' + encodeURIComponent(id), {}); },
    assign: function (memberId, offerId, role) { return write('POST', '/admin/team/' + encodeURIComponent(memberId) + '/assignments', { offerId: offerId, role: role || '' }); },
    unassign: function (id) { return write('DELETE', '/admin/assignments/' + encodeURIComponent(id), {}); },
    createTask: function (f) { return write('POST', '/admin/tasks', f); },
    updateTask: function (id, f) { return write('PATCH', '/admin/tasks/' + encodeURIComponent(id), f); },
    deleteTask: function (id) { return write('DELETE', '/admin/tasks/' + encodeURIComponent(id), {}); },
    seatsTaken: function (id) { var o = offer(id); return o ? o.seatsTaken : 0; },
    seatsTotal: function (id) { var o = offer(id); return o ? o.seats : null; },
    availability: function () {
      var a = (snap && snap.availability) || { hours: {}, blocked: [] };
      return { hours: Array.isArray(a.hours) ? {} : a.hours, blocked: a.blocked || [] };
    },

    setStatus: function (id, status) { return write('PATCH', '/admin/bookings/' + encodeURIComponent(id), { status: status }); },
    setWaitlist: function (id, wait) { return write('PATCH', '/admin/bookings/' + encodeURIComponent(id), { waitlist: !!wait }); },
    updateBooking: function (id, fields) { return write('PATCH', '/admin/bookings/' + encodeURIComponent(id), fields); },
    deleteBooking: function (id) { return write('DELETE', '/admin/bookings/' + encodeURIComponent(id), {}); },
    addNote: function (id, text) { return write('POST', '/admin/bookings/' + encodeURIComponent(id) + '/notes', { text: text }); },
    setSeats: function (campId, seats) { return write('PATCH', '/admin/offers/' + encodeURIComponent(campId), { seats: seats === '' ? null : seats }); },
    setAvailability: function (a) { return write('PUT', '/admin/availability', { hours: a.hours, blocked: a.blocked }); },
    updateContact: function (id, fields) { return write('PATCH', '/admin/contacts/' + encodeURIComponent(id), fields); },
    updateChild: function (id, fields) { return write('PATCH', '/admin/children/' + encodeURIComponent(id), fields); },
    createBooking: function (fields) { return write('POST', '/admin/bookings', fields); },
    mergeContact: function (id, intoId) { return write('POST', '/admin/contacts/' + encodeURIComponent(id) + '/merge', { into: intoId }); },
    deleteContact: function (id, confirmEmail) { return write('DELETE', '/admin/contacts/' + encodeURIComponent(id), { confirm: confirmEmail }); },
    resendMail: function (id) { return write('POST', '/admin/mails/' + encodeURIComponent(id) + '/resend', {}); },
    mailings: function () { return (snap && snap.mailings) || []; },
    mailingAudience: function () { return (snap && snap.mailingAudience) || { recipients: 0, unsubscribed: 0, noEmail: 0 }; },
    createMailing: function (f) { return write('POST', '/admin/mailings', f); },
    updateMailing: function (id, f) { return write('PATCH', '/admin/mailings/' + encodeURIComponent(id), f); },
    deleteMailing: function (id) { return write('DELETE', '/admin/mailings/' + encodeURIComponent(id), {}); },
    testMailing: function (id) { return write('POST', '/admin/mailings/' + encodeURIComponent(id) + '/test', {}); },
    resendMailing: function (id, text, mode) { return mode === 'run' ? write('POST', '/admin/mailings/' + encodeURIComponent(id) + '/resend', { text: text, mode: 'run' }) : api('POST', '/admin/mailings/' + encodeURIComponent(id) + '/resend', { text: text, mode: 'dry' }); },
    sendMailing: function (id, confirmCount) { return write('POST', '/admin/mailings/' + encodeURIComponent(id) + '/send', { confirm: confirmCount }); },
    cancelMailing: function (id) { return write('POST', '/admin/mailings/' + encodeURIComponent(id) + '/cancel', {}); },

    reset: null,
    /** Several writes in a row (bulk edit) with a single reload at the end. */
    bulk: function (fns) {
      batching++;
      return sequence(fns).then(function (res) { batching--; return load().catch(function () {}).then(function () { return res; }); });
    },
    onChange: function (fn) { listeners.push(fn); }
  };
})();
