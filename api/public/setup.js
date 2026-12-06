// One-time admin setup (see app/src/Setup.php). Nothing is stored in the browser:
// the setup code, password and 2FA key live only in this page's memory and vanish on reload.
(function () {
  'use strict';
  var base = location.pathname.replace(/setup\.html$/, '');
  var $ = function (id) { return document.getElementById(id); };
  var state = { setupCode: '', email: '', password: '', codes: [] };
  // Invitation link: /api/setup.html#invite=<token> (fragment = never sent to the server or in logs).
  var invite = (location.hash.match(/invite=([A-Za-z0-9_-]+)/) || [])[1] || '';
  if (invite) history.replaceState(null, '', location.pathname); // keep the token out of the address bar and history
  function auth(body) { if (invite) body.inviteToken = invite; else body.setupCode = state.setupCode; return body; }

  function post(path, body) {
    return fetch(base + path, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body),
      credentials: 'omit',
      cache: 'no-store'
    }).then(function (res) {
      return res.json().catch(function () { return {}; }).then(function (data) {
        if (res.ok) return data;
        var msg = data.error || 'Etwas ist schiefgelaufen.';
        if (res.status === 404 && !invite) msg = 'Der Einrichtungscode stimmt nicht, oder die Einrichtung ist abgeschaltet.';
        throw new Error(msg);
      });
    });
  }

  function showError(form, text) {
    var box = form.querySelector('.msg.err');
    box.textContent = text;
    box.hidden = !text;
  }

  function busy(form, on) {
    form.querySelector('button[type=submit]').disabled = on;
  }

  $('step1').addEventListener('submit', function (e) {
    e.preventDefault();
    var f = e.target;
    showError(f, '');
    var data = {
      setupCode: $('setupCode').value.trim(),
      name: $('name').value.trim(),
      email: invite ? state.email : $('email').value.trim(),
      password: $('password').value
    };
    if ((!invite && !data.setupCode) || !data.name || !data.email || !data.password) return showError(f, 'Bitte fülle alle Felder aus.');
    if (invite) { delete data.setupCode; data.inviteToken = invite; }
    if (data.password.length < 12) return showError(f, 'Das Passwort muss mindestens 12 Zeichen lang sein.');
    if (data.password !== $('password2').value) return showError(f, 'Die beiden Passwörter sind nicht gleich.');
    busy(f, true);
    post('_setup/admin', data).then(function (r) {
      state = { setupCode: data.setupCode || '', email: data.email, password: data.password, codes: r.recoveryCodes };
      var qr = qrcode(0, 'M');
      qr.addData(r.uri);
      qr.make();
      $('qr').innerHTML = qr.createSvgTag(5, 2);
      $('key').textContent = r.secret.replace(/(.{4})/g, '$1 ').trim();
      $('otpLink').href = r.uri;
      var list = $('codes');
      list.textContent = '';
      r.recoveryCodes.forEach(function (c) {
        var li = document.createElement('li');
        li.textContent = c;
        list.appendChild(li);
      });
      $('password').value = '';
      $('password2').value = '';
      f.hidden = true;
      $('step2').hidden = false;
      $('step2').scrollIntoView();
    }).catch(function (err) { showError(f, err.message); })
      .then(function () { busy(f, false); });
  });

  $('copyCodes').addEventListener('click', function () {
    var text = 'Horse & Mind CRM – Wiederherstellungscodes für ' + state.email + '\n' + state.codes.join('\n');
    var btn = this;
    (navigator.clipboard ? navigator.clipboard.writeText(text) : Promise.reject())
      .then(function () { btn.textContent = 'Kopiert ✓'; })
      .catch(function () { btn.textContent = 'Bitte von Hand abschreiben'; });
  });

  $('step3').addEventListener('submit', function (e) {
    e.preventDefault();
    var f = e.target;
    showError(f, '');
    if (!$('saved').checked) return showError(f, 'Bitte speichere zuerst die Wiederherstellungscodes und setze das Häkchen.');
    var code = $('code').value.replace(/\s+/g, '');
    if (!/^\d{6}$/.test(code)) return showError(f, 'Bitte gib den 6-stelligen Code aus der App ein.');
    busy(f, true);
    post('_setup/confirm', auth({ email: state.email, password: state.password, code: code }))
      .then(function (r) {
        $('step2').hidden = true;
        $('doneMsg').textContent = r.message;
        $('done').hidden = false;
        if (invite) { $('doneCode').hidden = true; $('doneInvite').hidden = false; $('next').hidden = true; $('toCrm').hidden = false; }
        state.password = '';
        state.codes = [];
        $('qr').textContent = '';
        $('key').textContent = '';
        $('codes').textContent = '';
      })
      .catch(function (err) { showError(f, err.message); })
      .then(function () { busy(f, false); });
  });

  $('next').addEventListener('click', function () {
    ['name', 'email', 'password', 'password2', 'code'].forEach(function (id) { $(id).value = ''; });
    $('saved').checked = false;
    $('copyCodes').textContent = 'Codes kopieren';
    $('done').hidden = true;
    $('step1').hidden = false;
    $('name').focus();
  });

  // Invitation: greet the person, fixed e-mail, no setup code.
  if (invite) {
    $('codeField').hidden = true;
    $('emailField').hidden = true;
    $('title').textContent = 'Willkommen im Horse & Mind CRM';
    $('sub').textContent = 'Du wurdest eingeladen. Wähle dein Passwort und verbinde deine Authenticator-App.';
    post('_setup/invite', { inviteToken: invite }).then(function (r) {
      state.email = r.email;
      $('emailShown').textContent = r.email;
      $('emailFixed').hidden = false;
      if (r.name && !$('name').value) $('name').value = r.name;
    }).catch(function (err) {
      $('step1').hidden = true;
      $('inviteError').textContent = err.message;
      $('inviteError').hidden = false;
    });
  }
})();
