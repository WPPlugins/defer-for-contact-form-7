/**
 * Окно «Спасибо за обновление»: крестик (.notice-dismiss добавляет WordPress для
 * is-dismissible) запоминает закрытие для этой версии в user meta через AJAX.
 */
(function () {
  'use strict';

  document.addEventListener('click', function (e) {
    var cfg = window.cf7deferUpdateNotice;
    if (!cfg || !e.target || !e.target.closest) return;
    if (!e.target.closest('.cf7defer-update-notice .notice-dismiss')) return;

    var body = new FormData();
    body.append('action', cfg.action);
    body.append('nonce', cfg.nonce);
    fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body }).catch(function () {});
  });
})();
