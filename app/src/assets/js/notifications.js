/**
 * EstateHub notifications: unread badge polling and read actions.
 */
(function () {
  'use strict';

  const root = document.querySelector('[data-notif-root]');
  if (!root) return;

  const api = root.getAttribute('data-notif-api') || '';
  const token = window.ehCsrfToken ? window.ehCsrfToken() : '';
  const badge = root.querySelector('[data-notif-badge]');
  const readAllBtn = root.querySelector('[data-notif-read-all]');

  function paint(count) {
    if (!badge) return;
    const n = Number(count) || 0;
    badge.textContent = String(n);
    badge.hidden = n <= 0;
  }

  function post(action, id) {
    const body = new URLSearchParams();
    body.set('action', action);
    body.set('csrf_token', token);
    if (id) body.set('id', String(id));
    return fetch(api, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded',
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'application/json'
      },
      body: body.toString(),
      credentials: 'same-origin',
      keepalive: true
    }).then(function (r) { return r.json(); });
  }

  function refresh() {
    if (!api) return;
    fetch(api + '?action=count', {
      headers: { 'Accept': 'application/json' },
      credentials: 'same-origin'
    })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (data && typeof data.unread !== 'undefined') paint(data.unread);
      })
      .catch(function () { /* keep the last count */ });
  }

  // Mark a notification read when the user opens it. The link still navigates.
  document.querySelectorAll('[data-notif-id]').forEach(function (el) {
    el.addEventListener('click', function () {
      const id = el.getAttribute('data-notif-id');
      if (id) post('read', id).catch(function () {});
    });
  });

  if (readAllBtn) {
    readAllBtn.addEventListener('click', function (ev) {
      ev.preventDefault();
      post('read_all').then(function () {
        paint(0);
        document.querySelectorAll('.eh-notif-item.is-unread, .eh-notif-row.is-unread').forEach(function (item) {
          item.classList.remove('is-unread');
        });
      }).catch(function () {});
    });
  }

  setInterval(refresh, 30000);
  window.ehNotificationsRefresh = refresh;
})();
