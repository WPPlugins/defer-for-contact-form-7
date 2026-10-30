/**
 * Просьба об отзыве: любое действие закрывает карточку навсегда (AJAX).
 * «Оставить отзыв» и звёзды при этом открывают wordpress.org в новой вкладке как обычно;
 * «Уже оставил» и крестик без JS работают ссылкой с nonce, с JS — без перезагрузки.
 */
(function () {
  'use strict';

  var card = document.querySelector('.cf7defer-review');
  if (!card || !window.ajaxurl) return;

  card.addEventListener('click', function (event) {
    var el = event.target.closest('[data-review-action]');
    if (!el) return;

    var action = el.getAttribute('data-review-action');
    if ('done' === action) event.preventDefault(); // ссылка-фолбэк не нужна

    var body = new URLSearchParams({
      action: 'cf7defer_review',
      _ajax_nonce: card.getAttribute('data-nonce'),
      review_action: action
    });

    fetch(window.ajaxurl, { method: 'POST', credentials: 'same-origin', body: body, keepalive: true })
      .then(function (r) { return r.json(); })
      .then(function (res) { if (res && res.success) card.remove(); })
      .catch(function () { /* карточка остаётся — действие можно повторить */ });
  });
})();
