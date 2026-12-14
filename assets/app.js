(function () {
  'use strict';

  // Sidebar on small screens.
  var toggle = document.querySelector('.nav-toggle');
  var sidebar = document.getElementById('sidebar');
  var backdrop = document.querySelector('.sidebar-backdrop');
  function setMenu(open) {
    sidebar.classList.toggle('open', open);
    backdrop.hidden = !open;
    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
  }
  if (toggle && sidebar && backdrop) {
    toggle.addEventListener('click', function () { setMenu(!sidebar.classList.contains('open')); });
    backdrop.addEventListener('click', function () { setMenu(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setMenu(false); });
  }

  // Confirm destructive actions.
  document.querySelectorAll('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (ev) {
      if (!window.confirm(f.getAttribute('data-confirm'))) ev.preventDefault();
    });
  });

  document.querySelectorAll('button[data-confirm]').forEach(function (b) {
    b.addEventListener('click', function (ev) {
      if (!window.confirm(b.getAttribute('data-confirm'))) ev.preventDefault();
    });
  });

  // Filters apply as soon as a dropdown changes.
  document.querySelectorAll('form[data-autosubmit] select, form[data-autosubmit] input[type=checkbox]').forEach(function (el) {
    el.addEventListener('change', function () { el.form.submit(); });
  });

  // Encoding form: fill details from the master list, preview status, warn about duplicates.
  var form = document.getElementById('encode-form');
  if (!form) return;
  var nameInput = document.getElementById('personnel_name');
  var idInput = document.getElementById('personnel_id');
  var periodSel = document.getElementById('period_id');
  var dateInput = document.getElementById('date_submitted');
  var preview = document.getElementById('status-preview');
  var warn = document.getElementById('dup-warning');
  var saveBtn = document.getElementById('save-btn');
  var excludeId = form.getAttribute('data-exclude-id') || '';
  var options = Array.prototype.slice.call(document.querySelectorAll('#personnel-options option'));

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
        var sel = document.getElementById(p[0]);
        if (sel) sel.value = opt.getAttribute(p[1]) || '';
      });
      var sum = document.getElementById('pdetails');
      if (sum) sum.textContent = opt.getAttribute('data-summary') || 'taken from the master list';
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
    preview.textContent = late ? 'Late (' + days + ' day' + (days === 1 ? '' : 's') + ' after deadline)' : 'On-Time';
    preview.className = 'badge ' + (late ? 'badge-late' : 'badge-ontime');
  }

  var pending = null;
  function checkDuplicate() {
    var pid = idInput.value, per = periodSel.value;
    warn.hidden = true;
    saveBtn.disabled = false;
    if (!pid || !per) return;
    if (pending) pending.abort && pending.abort();
    var ctrl = window.AbortController ? new AbortController() : null;
    pending = ctrl;
    fetch('api.php?personnel_id=' + encodeURIComponent(pid) + '&period_id=' + encodeURIComponent(per) + '&exclude_id=' + encodeURIComponent(excludeId),
      { credentials: 'same-origin', signal: ctrl ? ctrl.signal : undefined })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (data.duplicate) {
          warn.className = 'alert alert-error span-2';
          warn.innerHTML = '';
          warn.appendChild(document.createTextNode('Already logged: this employee has ' + data.duplicate.tracking_no +
            ' for this period, received ' + data.duplicate.date_submitted + (data.duplicate.encoder ? ' (encoded by ' + data.duplicate.encoder + ')' : '') + '. '));
          var a = document.createElement('a');
          a.href = 'encode.php?id=' + data.duplicate.id;
          a.textContent = 'Open existing record';
          warn.appendChild(a);
          warn.hidden = false;
          saveBtn.disabled = true;
        } else if (data.same_name) {
          warn.className = 'alert alert-warning span-2';
          warn.textContent = 'Heads up: another master-list entry named ' + data.same_name.full_name + ' already has ' +
            data.same_name.tracking_no + ' for this period. Check that this is a different person.';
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
})();
