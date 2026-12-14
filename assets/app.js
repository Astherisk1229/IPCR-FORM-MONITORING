(function () {
  'use strict';

  // ---------------------------------------------------------------------------
  // Page behaviours. initPage runs on first load and again after every in-place page swap.
  // ---------------------------------------------------------------------------
  function initPage(root) {
    // Filters and selects marked data-autosubmit apply as soon as they change.
    root.querySelectorAll('form[data-autosubmit] select, form[data-autosubmit] input[type=checkbox]').forEach(function (el) {
      el.addEventListener('change', function () { submitForm(el.form); });
    });
    var focus = root.querySelector('[autofocus]');
    if (focus) focus.focus();
    initEncode(root);
  }

  function submitForm(form, submitter) {
    if (form.requestSubmit) form.requestSubmit(submitter);
    else form.submit();
  }

  // Encoding form: fill details from the master list, preview status, warn about duplicates.
  function initEncode(root) {
    var form = root.querySelector('#encode-form');
    if (!form) return;
    var nameInput = form.querySelector('#personnel_name');
    var idInput = form.querySelector('#personnel_id');
    var periodSel = form.querySelector('#period_id');
    var dateInput = form.querySelector('#date_submitted');
    var preview = form.querySelector('#status-preview');
    var warn = form.querySelector('#dup-warning');
    var saveBtn = form.querySelector('#save-btn');
    var excludeId = form.getAttribute('data-exclude-id') || '';
    var options = Array.prototype.slice.call(root.querySelectorAll('#personnel-options option'));

    function findOption(value) {
      for (var i = 0; i < options.length; i++) if (options[i].value === value) return options[i];
      return null;
    }

    function onName() {
      var opt = findOption(nameInput.value);
      var prev = idInput.value;
      idInput.value = opt ? opt.getAttribute('data-id') : '';
      if (opt && opt.getAttribute('data-id') !== prev) {
        [['municipality_id', 'data-municipality'], ['team_id', 'data-team'], ['position_id', 'data-position']].forEach(function (p) {
          var sel = form.querySelector('#' + p[0]);
          if (sel) sel.value = opt.getAttribute(p[1]) || '';
        });
        var sum = form.querySelector('#pdetails');
        if (sum) sum.textContent = opt.getAttribute('data-summary') || 'from the master list';
      }
      checkDuplicate();
    }

    function updatePreview() {
      var opt = periodSel.options[periodSel.selectedIndex];
      var deadline = opt ? opt.getAttribute('data-deadline') : '';
      var d = dateInput.value;
      if (!deadline || !d) { preview.textContent = '—'; preview.className = ''; return; }
      var late = d > deadline;
      var days = late ? Math.round((new Date(d) - new Date(deadline)) / 86400000) : 0;
      preview.textContent = late ? 'Late (' + days + ' day' + (days === 1 ? '' : 's') + ')' : 'On-Time';
      preview.className = 'badge ' + (late ? 'badge-late' : 'badge-ontime');
    }

    var pending = null;
    function checkDuplicate() {
      var pid = idInput.value, per = periodSel.value;
      warn.hidden = true;
      saveBtn.disabled = false;
      if (!pid || !per) return;
      if (pending && pending.abort) pending.abort();
      var ctrl = window.AbortController ? new AbortController() : null;
      pending = ctrl;
      fetch('api.php?personnel_id=' + encodeURIComponent(pid) + '&period_id=' + encodeURIComponent(per) + '&exclude_id=' + encodeURIComponent(excludeId),
        { credentials: 'same-origin', signal: ctrl ? ctrl.signal : undefined })
        .then(function (r) { return r.json(); })
        .then(function (data) {
          if (data.duplicate) {
            warn.className = 'alert alert-error span-2';
            warn.innerHTML = '';
            warn.appendChild(document.createTextNode('Already logged: ' + data.duplicate.tracking_no + ', received ' + data.duplicate.date_submitted + '. '));
            var a = document.createElement('a');
            a.href = 'encode.php?id=' + data.duplicate.id;
            a.textContent = 'Open it';
            warn.appendChild(a);
            warn.hidden = false;
            saveBtn.disabled = true;
          } else if (data.same_name) {
            warn.className = 'alert alert-warning span-2';
            warn.textContent = 'Another person named ' + data.same_name.full_name + ' already has ' +
              data.same_name.tracking_no + ' for this period. Check this is a different person.';
            warn.hidden = false;
          }
        })
        .catch(function () { /* the server still blocks duplicates on save */ });
    }

    nameInput.addEventListener('input', onName);
    nameInput.addEventListener('change', onName);
    periodSel.addEventListener('change', function () { updatePreview(); checkDuplicate(); });
    dateInput.addEventListener('input', updatePreview);
    dateInput.addEventListener('change', updatePreview);
    updatePreview();
    if (idInput.value) checkDuplicate();
  }

  // ---------------------------------------------------------------------------
  // Sidebar on small screens.
  // ---------------------------------------------------------------------------
  var toggle = document.querySelector('.nav-toggle');
  var sidebar = document.getElementById('sidebar');
  var backdrop = document.querySelector('.sidebar-backdrop');
  function setMenu(open) {
    if (!sidebar) return;
    sidebar.classList.toggle('open', open);
    backdrop.hidden = !open;
    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
  }
  if (toggle && sidebar && backdrop) {
    toggle.addEventListener('click', function () { setMenu(!sidebar.classList.contains('open')); });
    backdrop.addEventListener('click', function () { setMenu(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setMenu(false); });
  }

  // ---------------------------------------------------------------------------
  // In-place navigation: links and forms load the next page with fetch and swap only the
  // main content and the sidebar highlight, so the screen never goes blank and CSS/JS are
  // not loaded again. Anything that is not a normal app page falls back to a full load.
  // ---------------------------------------------------------------------------
  var main = document.querySelector('main.container');
  var canSwap = !!(main && sidebar && window.fetch && window.DOMParser && window.history && history.pushState);
  var bar = document.createElement('div');
  bar.className = 'loadbar';
  document.body.appendChild(bar);
  var current = null;

  function sameApp(url) {
    return url.origin === location.origin && /\.php$|\/$/.test(url.pathname) &&
      !/(export|report|logout|login|api)\.php$/.test(url.pathname) && !url.searchParams.has('template');
  }

  function load(url, opts, push) {
    if (current) current.abort();
    var ctrl = new AbortController();
    current = ctrl;
    var timer = setTimeout(function () { document.body.classList.add('loading'); }, 120);
    opts = opts || {};
    opts.credentials = 'same-origin';
    opts.signal = ctrl.signal;
    opts.headers = { 'X-Requested-With': 'fetch' };
    return fetch(url, opts).then(function (res) {
      var type = res.headers.get('Content-Type') || '';
      if (type.indexOf('text/html') === -1) throw new Error('not a page');
      return res.text().then(function (html) {
        var doc = new DOMParser().parseFromString(html, 'text/html');
        var newMain = doc.querySelector('main.container');
        var newNav = doc.querySelector('#sidebar .sidenav');
        if (!newMain || !newNav) throw new Error('not an app page');
        main.innerHTML = newMain.innerHTML;
        sidebar.querySelector('.sidenav').innerHTML = newNav.innerHTML;
        document.title = doc.title;
        var csrf = doc.querySelector('meta[name=csrf-token]');
        var mine = document.querySelector('meta[name=csrf-token]');
        if (csrf && mine) mine.setAttribute('content', csrf.getAttribute('content'));
        var finalUrl = res.url || url;
        if (push) history.pushState({ swap: true }, '', finalUrl);
        else history.replaceState({ swap: true }, '', finalUrl);
        setMenu(false);
        if (!main.querySelector('[autofocus]')) window.scrollTo(0, 0);
        initPage(main);
        document.dispatchEvent(new CustomEvent('page:load'));
      });
    }).catch(function (err) {
      if (err && err.name === 'AbortError') return;
      // Downloads, sign-in pages and errors: let the browser do a normal load.
      if (!opts.method || opts.method === 'GET') location.href = url;
      else throw err;
    }).then(function () {
      clearTimeout(timer);
      document.body.classList.remove('loading');
      if (current === ctrl) current = null;
    }, function (err) {
      clearTimeout(timer);
      document.body.classList.remove('loading');
      throw err;
    });
  }

  if (canSwap) {
    history.replaceState({ swap: true }, '', location.href);

    document.addEventListener('click', function (e) {
      if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
      var a = e.target.closest('a[href]');
      if (!a || a.target || a.hasAttribute('download')) return;
      var url = new URL(a.href, location.href);
      if (!sameApp(url)) return;
      if (url.pathname === location.pathname && url.search === location.search && url.hash) return; // in-page anchor
      e.preventDefault();
      load(url.href, null, true);
    });

    document.addEventListener('submit', function (e) {
      var form = e.target;
      var submitter = e.submitter || null;
      var ask = (submitter && submitter.getAttribute('data-confirm')) || form.getAttribute('data-confirm');
      if (ask && !window.confirm(ask)) { e.preventDefault(); return; }
      if (e.defaultPrevented || form.target) return;
      var action = (submitter && submitter.getAttribute('formaction')) || form.getAttribute('action');
      var url = new URL(action || location.href, location.href);
      if (!sameApp(url)) return;
      e.preventDefault();
      var data;
      try { data = new FormData(form, submitter); } catch (err) {
        data = new FormData(form);
        if (submitter && submitter.name) data.append(submitter.name, submitter.value);
      }
      if ((form.getAttribute('method') || 'get').toLowerCase() === 'get') {
        url.search = new URLSearchParams(data).toString();
        load(url.href, null, true);
      } else {
        if (submitter) submitter.disabled = true;
        load(url.href, { method: 'POST', body: data }, true).catch(function () {
          // Not re-sent automatically: the save may have gone through. Say so and let the user check.
          if (submitter) submitter.disabled = false;
          var msg = document.createElement('div');
          msg.className = 'alert alert-error';
          msg.setAttribute('role', 'alert');
          msg.textContent = 'Could not reach the server. Check your connection, then reload the page to see whether it was saved.';
          main.insertBefore(msg, main.firstChild);
          window.scrollTo(0, 0);
        });
      }
    });

    window.addEventListener('popstate', function () { load(location.href, null, false); });
  } else {
    // No in-place navigation: still confirm destructive actions.
    document.addEventListener('submit', function (e) {
      var ask = (e.submitter && e.submitter.getAttribute('data-confirm')) || e.target.getAttribute('data-confirm');
      if (ask && !window.confirm(ask)) e.preventDefault();
    });
  }

  initPage(document);
})();
