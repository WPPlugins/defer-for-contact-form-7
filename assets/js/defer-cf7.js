(function () {
	'use strict';

	var cfg = window.cf7deferLazyCf7;
	if (!cfg || !cfg.cf7) {
		return;
	}

	var FORM_SELECTOR = '.wpcf7 > form, .wpcf7-form';
	var loading = false;
	var loaded = false;
	var pendingForm = null;
	var pendingSubmitter = null;

	/**
	 * Грузит скрипт. Если captureReady — перехватывает обработчики DOMContentLoaded,
	 * которые скрипт регистрирует при выполнении, и вызывает их сразу после загрузки:
	 * CF7 index.js создаёт wpcf7.init/submit и инициализирует формы именно внутри
	 * DOMContentLoaded, а при ленивой загрузке это событие уже давно прошло.
	 */
	function loadScript(src, captureReady, done) {
		if (!src) {
			done();
			return;
		}

		var captured = [];
		var origAdd = document.addEventListener;

		if (captureReady) {
			document.addEventListener = function (type, listener, options) {
				if ('DOMContentLoaded' === type && listener) {
					captured.push(listener);
					return;
				}
				return origAdd.call(document, type, listener, options);
			};
		}

		function finish() {
			if (captureReady) {
				document.addEventListener = origAdd;
				var evt = new Event('DOMContentLoaded');
				for (var i = 0; i < captured.length; i++) {
					try {
						if ('function' === typeof captured[i]) {
							captured[i].call(document, evt);
						} else if (captured[i] && 'function' === typeof captured[i].handleEvent) {
							captured[i].handleEvent(evt);
						}
					} catch (err) {
						if (window.console) {
							window.console.error(err);
						}
					}
				}
			}
			done();
		}

		var s = document.createElement('script');
		s.src = src;
		s.async = false;
		s.onload = finish;
		s.onerror = finish;
		document.body.appendChild(s);
	}

	function cf7Ready() {
		return !!(window.wpcf7 && 'function' === typeof window.wpcf7.init && 'function' === typeof window.wpcf7.submit);
	}

	/**
	 * Инициализирована ли форма самим CF7. Признак — свойство form.wpcf7, которое
	 * ставит wpcf7.init(). Класс/атрибут «init» не годится: CF7 выводит его уже
	 * в серверной разметке.
	 */
	function isInited(f) {
		return !!(f.wpcf7 && f.wpcf7.id);
	}

	/**
	 * Ждём, пока CF7 сам инициализирует формы. Штатный CF7 делает это синхронно в
	 * DOMContentLoaded, но темы/оптимизаторы переносят init в requestAnimationFrame
	 * (например, ради forced reflow). Ждём до ~1 с; если форма так и осталась без
	 * init — инициализируем её сами (только её, чтобы не было двойных обработчиков).
	 */
	function whenFormsReady(done) {
		var tries = 0;
		(function check() {
			var forms = document.querySelectorAll(FORM_SELECTOR);
			var all = cf7Ready();
			for (var i = 0; all && i < forms.length; i++) {
				if (!isInited(forms[i])) {
					all = false;
				}
			}
			if (all || tries++ > 30) {
				if (cf7Ready()) {
					for (var j = 0; j < forms.length; j++) {
						if (!isInited(forms[j])) {
							try {
								window.wpcf7.init(forms[j]);
							} catch (err) {
								// Ошибка одной (например, скрытой) формы не должна ломать остальные.
							}
						}
					}
				}
				done();
				return;
			}
			setTimeout(check, 33);
		})();
	}

	function submitPending() {
		if (!pendingForm) {
			return;
		}
		var form = pendingForm;
		var submitter = pendingSubmitter;
		pendingForm = null;
		pendingSubmitter = null;

		if (cf7Ready() && isInited(form)) {
			window.wpcf7.submit(form, submitter ? { submitter: submitter } : {});
		}
		// Если CF7 так и не инициализировался — НЕ отправляем нативно: форма
		// остаётся на месте, повторный клик уйдёт в обычный обработчик.
	}

	function triggerLoad() {
		if (loading || loaded) {
			return;
		}
		loading = true;
		removeListeners();

		loadScript(cfg.swv, false, function () {
			loadScript(cfg.cf7, true, function () {
				whenFormsReady(function () {
					loaded = true;
					loading = false;
					submitPending();
				});
			});
		});
	}

	function onInteract(e) {
		if (e.target && e.target.closest && e.target.closest(FORM_SELECTOR)) {
			triggerLoad();
		}
	}

	function onSubmit(e) {
		var form = e.target;
		if (!form || !form.matches || !form.matches(FORM_SELECTOR)) {
			return;
		}
		// CF7 готов — его собственный обработчик submit всё сделает сам.
		if (loaded && cf7Ready() && isInited(form)) {
			return;
		}
		e.preventDefault();
		e.stopImmediatePropagation();
		pendingForm = form;
		pendingSubmitter = e.submitter || null;
		triggerLoad();
	}

	function removeListeners() {
		document.removeEventListener('focusin', onInteract, true);
		document.removeEventListener('pointerdown', onInteract, true);
		document.removeEventListener('mouseover', onInteract, true);
	}

	document.addEventListener('focusin', onInteract, true);
	document.addEventListener('pointerdown', onInteract, true);
	document.addEventListener('mouseover', onInteract, true);
	document.addEventListener('submit', onSubmit, true);
})();
