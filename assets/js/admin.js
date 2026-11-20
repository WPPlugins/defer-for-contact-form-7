/** RowanWeb dialogs: text-only DOM, Cancel focus, Escape and focus restoration. */
(function () {
  'use strict';
  var root = document.querySelector('.cf7defer-wrap');
  if (!root || typeof HTMLDialogElement === 'undefined') return;
  var cfg = window.cf7deferAdmin || {};
  var active = false;
  function confirmDialog(target) {
    active = true;
    var previous = document.activeElement;
    var dialog = document.createElement('dialog');
    dialog.className = 'cf7defer-dialog';
    dialog.setAttribute('aria-labelledby', 'cf7defer-dialog-title');
    dialog.setAttribute('aria-describedby', 'cf7defer-dialog-text');
    var title = document.createElement('h2');
    title.id = 'cf7defer-dialog-title';
    title.textContent = target.getAttribute('data-cf7defer-confirm');
    var text = document.createElement('p');
    text.id = 'cf7defer-dialog-text';
    text.textContent = target.getAttribute('data-confirm-text') || '';
    var actions = document.createElement('div');
    actions.className = 'cf7defer-dialog__actions';
    var cancel = document.createElement('button');
    cancel.type = 'button';
    cancel.className = 'button';
    cancel.textContent = cfg.cancel || 'Cancel';
    var accept = document.createElement('button');
    accept.type = 'button';
    accept.className = 'button button-primary';
    accept.textContent = target.getAttribute('data-confirm-ok') || cfg.confirm || 'Continue';
    actions.append(cancel, accept);
    dialog.append(title, text, actions);
    root.appendChild(dialog);
    return new Promise(function (resolve) {
      var yes = false;
      accept.addEventListener('click', function () { yes = true; dialog.close(); });
      cancel.addEventListener('click', function () { dialog.close(); });
      dialog.addEventListener('click', function (e) { if (e.target === dialog) { var r = dialog.getBoundingClientRect(); if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) dialog.close(); } });
      dialog.addEventListener('close', function () {
        dialog.remove();
        active = false;
        if (previous && previous.isConnected) previous.focus();
        resolve(yes);
      }, { once: true });
      dialog.showModal();
      cancel.focus();
    });
  }
  root.addEventListener('click', function (event) {
    var link = event.target.closest('a[data-cf7defer-confirm]');
    if (!link || event.defaultPrevented) return;
    // Modified clicks must not bypass the confirmation for a data-changing URL.
    event.preventDefault();
    if (active) return;
    confirmDialog(link).then(function (yes) { if (yes) window.location.assign(link.href); });
  });
  root.addEventListener('submit', function (event) {
    var form = event.target;
    if (!form.matches('form[data-cf7defer-confirm]') || form.dataset.cf7deferConfirmed === '1') return;
    event.preventDefault();
    if (active) return;
    var submitter = event.submitter;
    confirmDialog(form).then(function (yes) {
      if (!yes) return;
      form.dataset.cf7deferConfirmed = '1';
      try { form.requestSubmit(submitter || undefined); }
      finally { delete form.dataset.cf7deferConfirmed; }
    });
  });
})();
