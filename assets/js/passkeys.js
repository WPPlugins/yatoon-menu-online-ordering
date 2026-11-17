/**
 * Passkey sign-in for Yatoon customer accounts.
 * Works next to menu.js: it only touches the passkey parts of the account sheet.
 */
(function () {
  'use strict';

  var cfg = window.yatoonMenu || {};
  var __ = (window.wp && wp.i18n && wp.i18n.__) ? wp.i18n.__ : function (s) { return s; };
  var D = 'yatoon-menu-online-ordering';
  var DISMISS_KEY = 'yatoon_passkey_prompt_dismissed';
  var supported = !!(window.PublicKeyCredential && navigator.credentials && window.isSecureContext);
  var platformReady = false;
  var busy = false;
  var keys = null;

  function $(sel, root) { return (root || document).querySelector(sel); }
  function $all(sel) { return Array.prototype.slice.call(document.querySelectorAll(sel)); }

  function toBuffer(b64u) {
    var b64 = String(b64u).replace(/-/g, '+').replace(/_/g, '/');
    while (b64.length % 4) b64 += '=';
    var bin = atob(b64), out = new Uint8Array(bin.length);
    for (var i = 0; i < bin.length; i++) out[i] = bin.charCodeAt(i);
    return out.buffer;
  }
  function toB64u(buf) {
    if (!buf) return '';
    var bytes = new Uint8Array(buf), bin = '';
    for (var i = 0; i < bytes.length; i++) bin += String.fromCharCode(bytes[i]);
    return btoa(bin).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  }

  function post(action, data) {
    var body = new FormData();
    body.append('action', action);
    body.append('nonce', cfg.nonce || '');
    Object.keys(data || {}).forEach(function (k) { body.append(k, data[k]); });
    return fetch(cfg.ajaxurl, { method: 'POST', body: body, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res || !res.success) {
          var err = new Error((res && typeof res.data === 'string') ? res.data : __('Something went wrong. Please try again.', D));
          err.server = true;
          throw err;
        }
        return res.data;
      });
  }

  /** Readable name for the device the passkey was made on. */
  function deviceLabel() {
    var ua = navigator.userAgent || '';
    if (/iPhone/.test(ua)) return 'iPhone';
    if (/iPad/.test(ua) || (/Macintosh/.test(ua) && navigator.maxTouchPoints > 1)) return 'iPad';
    if (/Android/.test(ua)) return 'Android';
    if (/Macintosh|Mac OS X/.test(ua)) return 'Mac';
    if (/Windows/.test(ua)) return 'Windows';
    if (/CrOS/.test(ua)) return 'Chromebook';
    if (/Linux/.test(ua)) return 'Linux';
    return __('This device', D);
  }

  function friendlyError(err, fallback) {
    var name = err && err.name;
    if (name === 'NotAllowedError' || name === 'AbortError') return __('Passkey request was cancelled.', D);
    if (name === 'InvalidStateError') return __('This device already has a passkey for your account.', D);
    if (name === 'SecurityError') return __('Passkeys are not available on this page address.', D);
    return (err && err.server && err.message) ? err.message : fallback;
  }

  function authMessage(text, isError) {
    var el = $('#yatoon-auth-msg');
    if (!el) return;
    el.setAttribute('role', isError ? 'alert' : 'status');
    el.textContent = text;
    el.classList.toggle('is-visible', !!text);
    el.classList.toggle('error', !!isError);
    el.classList.toggle('success', !isError);
  }
  function sectionMessage(text, isError) {
    var el = $('#yatoon-passkey-msg');
    if (!el) return;
    el.textContent = text || '';
    el.classList.toggle('is-visible', !!text);
    el.classList.toggle('error', !!isError);
    el.classList.toggle('success', !!text && !isError);
  }

  function toastMessage(text, isError) {
    var el = $('#yatoon-passkey-toast-msg');
    if (!el) return;
    el.textContent = text || '';
    el.hidden = !text;
    el.classList.toggle('error', !!isError);
  }
  function closeToast() {
    var t = $('.yatoon-passkey-toast');
    if (t && t.parentNode) t.parentNode.removeChild(t);
  }
  function dismissed() {
    try { return window.localStorage.getItem(DISMISS_KEY) === '1'; } catch (e) { return false; }
  }

  // Right after a sign-in, offer a passkey once, without blocking the page.
  function showOffer() {
    if (!window.yatoonPasskeyOffer || !platformReady || dismissed() || $('.yatoon-passkey-toast')) return;
    post('yatoon_passkey_list').then(function (data) {
      if ((data.passkeys || []).length || $('.yatoon-passkey-toast')) return;
      var box = document.createElement('div');
      box.className = 'yatoon-passkey-toast';
      box.setAttribute('role', 'region');
      box.setAttribute('aria-label', __('Sign in faster next time', D));
      var text = document.createElement('div');
      text.className = 'yatoon-passkey-toast-text';
      var title = document.createElement('strong');
      title.textContent = __('Sign in faster next time', D);
      var body = document.createElement('span');
      body.textContent = __('Add a passkey to sign in with Face ID, Touch ID, or your screen lock.', D);
      var msg = document.createElement('span');
      msg.id = 'yatoon-passkey-toast-msg';
      msg.className = 'yatoon-passkey-toast-msg';
      msg.setAttribute('role', 'status');
      msg.hidden = true;
      var actions = document.createElement('div');
      actions.className = 'yatoon-passkey-toast-actions';
      var add = document.createElement('button');
      add.type = 'button';
      add.className = 'yatoon-passkey-add yatoon-passkey-toast-add';
      add.textContent = __('Add a passkey', D);
      var later = document.createElement('button');
      later.type = 'button';
      later.className = 'yatoon-passkey-dismiss yatoon-passkey-toast-later';
      later.textContent = __('Not now', D);
      actions.appendChild(add);
      actions.appendChild(later);
      text.appendChild(title);
      text.appendChild(body);
      text.appendChild(msg);
      text.appendChild(actions);
      box.appendChild(text);
      document.body.appendChild(box);
    }).catch(function () {});
  }

  /* ── Sign in ─────────────────────────────────────────────────────────── */

  function signIn(button) {
    if (busy) return;
    busy = true;
    button.classList.add('is-loading');
    button.disabled = true;
    authMessage('', false);
    var token = '';
    post('yatoon_passkey_login_options')
      .then(function (data) {
        token = data.token;
        var pk = data.publicKey;
        pk.challenge = toBuffer(pk.challenge);
        return navigator.credentials.get({ publicKey: pk });
      })
      .then(function (cred) {
        authMessage(__('Signing in...', D), false);
        return post('yatoon_passkey_login', {
          token: token,
          id: cred.id,
          clientDataJSON: toB64u(cred.response.clientDataJSON),
          authenticatorData: toB64u(cred.response.authenticatorData),
          signature: toB64u(cred.response.signature),
          userHandle: toB64u(cred.response.userHandle)
        });
      })
      .then(function () {
        // The cart and checkout fields are already kept in local storage; reload shows the account.
        window.location.reload();
      })
      .catch(function (err) {
        var msg = (err && (err.name === 'NotAllowedError' || err.name === 'AbortError'))
          ? __('No passkey was used. If you have not added one yet, sign in with your email or Google first, then add a passkey from your account.', D)
          : friendlyError(err, __('Could not sign you in.', D));
        authMessage(msg, true);
        busy = false;
        button.classList.remove('is-loading');
        button.disabled = false;
      });
  }

  /* ── Add, list, remove ───────────────────────────────────────────────── */

  function formatDate(iso) {
    if (!iso) return '';
    var d = new Date(iso);
    if (isNaN(d.getTime())) return '';
    try { return d.toLocaleDateString(document.documentElement.lang || undefined, { year: 'numeric', month: 'short', day: 'numeric' }); }
    catch (e) { return d.toDateString(); }
  }

  function render() {
    var list = $('#yatoon-passkey-list');
    var section = $('.yatoon-passkey-section');
    if (!list || !section) return;
    section.hidden = !supported;
    list.innerHTML = '';
    (keys || []).forEach(function (key) {
      var li = document.createElement('li');
      li.className = 'yatoon-passkey-item';
      var info = document.createElement('div');
      info.className = 'yatoon-passkey-info';
      var name = document.createElement('strong');
      name.textContent = key.label || __('Passkey', D);
      var meta = document.createElement('span');
      var parts = [__('Added', D) + ' ' + formatDate(key.created)];
      if (key.lastUsed) parts.push(__('Last used', D) + ' ' + formatDate(key.lastUsed));
      meta.textContent = parts.join(' · ');
      info.appendChild(name);
      info.appendChild(meta);
      var remove = document.createElement('button');
      remove.type = 'button';
      remove.className = 'yatoon-passkey-remove';
      remove.setAttribute('data-id', key.id);
      remove.textContent = __('Remove', D);
      li.appendChild(info);
      li.appendChild(remove);
      list.appendChild(li);
    });
    updatePrompt();
  }

  function updatePrompt() {
    var prompt = $('.yatoon-passkey-prompt');
    if (!prompt) return;
    var dismissed = false;
    try { dismissed = window.localStorage.getItem(DISMISS_KEY) === '1'; } catch (e) {}
    prompt.hidden = !(supported && platformReady && keys && keys.length === 0 && !dismissed);
  }

  function refresh() {
    var dash = $('#yatoon-account-dash');
    if (!supported || !dash || !dash.classList.contains('active')) return;
    post('yatoon_passkey_list').then(function (data) { keys = data.passkeys || []; render(); }).catch(function () {});
  }

  function addPasskey(button) {
    if (busy) return;
    busy = true;
    $all('.yatoon-passkey-add').forEach(function (b) { b.disabled = true; });
    sectionMessage('', false);
    var token = '';
    post('yatoon_passkey_register_options')
      .then(function (data) {
        token = data.token;
        var pk = data.publicKey;
        pk.challenge = toBuffer(pk.challenge);
        pk.user.id = toBuffer(pk.user.id);
        pk.excludeCredentials = (pk.excludeCredentials || []).map(function (c) { return { type: c.type, id: toBuffer(c.id) }; });
        return navigator.credentials.create({ publicKey: pk });
      })
      .then(function (cred) {
        return post('yatoon_passkey_register', {
          token: token,
          clientDataJSON: toB64u(cred.response.clientDataJSON),
          attestationObject: toB64u(cred.response.attestationObject),
          label: deviceLabel()
        });
      })
      .then(function (data) {
        keys = data.passkeys || [];
        render();
        var msg = __('Passkey added. Next time, tap “Sign in with a passkey”.', D);
        sectionMessage(msg, false);
        if (button && button.closest('.yatoon-passkey-prompt')) authMessage(msg, false);
        if ($('.yatoon-passkey-toast')) {
          toastMessage(msg, false);
          $all('.yatoon-passkey-toast-actions').forEach(function (a) { a.hidden = true; });
          setTimeout(closeToast, 3500);
        }
      })
      .catch(function (err) {
        var msg = friendlyError(err, __('This device could not create a passkey. Please try again or use another device.', D));
        sectionMessage(msg, true);
        if (button && button.closest('.yatoon-passkey-prompt')) authMessage(msg, true);
        toastMessage(msg, true);
      })
      .then(function () {
        busy = false;
        $all('.yatoon-passkey-add').forEach(function (b) { b.disabled = false; });
      });
  }

  function removePasskey(button) {
    // Two taps instead of a browser dialog: the first one asks, the second removes.
    if (button.getAttribute('data-confirm') !== '1') {
      button.setAttribute('data-confirm', '1');
      button.textContent = __('Tap again to remove', D);
      setTimeout(function () {
        if (button.isConnected) { button.removeAttribute('data-confirm'); button.textContent = __('Remove', D); }
      }, 4000);
      return;
    }
    button.disabled = true;
    post('yatoon_passkey_delete', { id: button.getAttribute('data-id') })
      .then(function (data) {
        keys = data.passkeys || [];
        render();
        sectionMessage(__('Passkey removed. You can still delete it from your device settings.', D), false);
      })
      .catch(function (err) { button.disabled = false; sectionMessage(err.message, true); });
  }

  /* ── Wiring ──────────────────────────────────────────────────────────── */

  function init() {
    if (!supported) return;
    $all('.yatoon-passkey-signin').forEach(function (el) { el.hidden = false; });
    var section = $('.yatoon-passkey-section');
    if (section) section.hidden = false;

    // Suggest adding a passkey only where this device can hold one.
    if (PublicKeyCredential.isUserVerifyingPlatformAuthenticatorAvailable) {
      PublicKeyCredential.isUserVerifyingPlatformAuthenticatorAvailable()
        .then(function (ok) { platformReady = !!ok; updatePrompt(); setTimeout(showOffer, 700); })
        .catch(function () {});
    }

    document.addEventListener('click', function (e) {
      var t = e.target.closest ? e.target : null;
      if (!t) return;
      var btn;
      if ((btn = t.closest('#yatoon-passkey-login'))) { e.preventDefault(); signIn(btn); return; }
      if ((btn = t.closest('.yatoon-passkey-add'))) { e.preventDefault(); addPasskey(btn); return; }
      if ((btn = t.closest('.yatoon-passkey-remove'))) { e.preventDefault(); removePasskey(btn); return; }
      if (t.closest('.yatoon-passkey-dismiss')) {
        try { window.localStorage.setItem(DISMISS_KEY, '1'); } catch (err) {}
        closeToast();
        updatePrompt();
        return;
      }
      // Load the list when the account sheet opens; menu.js fills in the signed-in state first.
      if (t.closest('#yatoon-account-btn, #yatoon-checkout-signin-btn, .yatoon-dash-tab')) {
        setTimeout(refresh, 300);
      }
    });

    var dash = $('#yatoon-account-dash');
    if (dash && window.MutationObserver) {
      var seen = false;
      new MutationObserver(function () {
        var active = dash.classList.contains('active');
        if (active && !seen) { seen = true; refresh(); }
        if (!active) { seen = false; keys = null; updatePrompt(); }
      }).observe(dash, { attributes: true, attributeFilter: ['class'] });
    }
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
