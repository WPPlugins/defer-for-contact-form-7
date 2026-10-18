/**
 * Ловушка времени для форм Contact Form 7.
 *
 * На каждом сабмите пишет в скрытое поле cf7defer_elapsed, сколько секунд прошло с
 * начала загрузки страницы. Меряем в браузере (performance.now() отсчитывается от
 * начала навигации), поэтому результат не зависит ни от кэша страниц, ни от того,
 * что оптимизатор отложил запуск этого скрипта до первого действия посетителя.
 *
 * Слушаем submit в capture-фазе на document — раньше обработчиков CF7 и Pro-капчи,
 * так что значение попадает в отправку при любом пути сабмита.
 */
(function () {
  'use strict';

  function elapsedSeconds() {
    if (window.performance && typeof window.performance.now === 'function') {
      return (window.performance.now() / 1000).toFixed(1);
    }
    return '';
  }

  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!form || !form.classList || !form.classList.contains('wpcf7-form')) return;

    var inputs = form.querySelectorAll('input[name="cf7defer_elapsed"]');
    var value = elapsedSeconds();
    for (var i = 0; i < inputs.length; i++) inputs[i].value = value;
  }, true);
})();
