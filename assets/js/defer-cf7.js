(function () {
	'use strict';

	var cfg = window.cf7deferLazyCf7;
	if (!cfg || !cfg.cf7) {
		return;
	}

	var loading = false;
	var loaded = false;
	var pendingForm = null;

	function loadScript(src, done) {
		if (!src) {
			done();
			return;
		}
		var s = document.createElement('script');
		s.src = src;
		s.async = false;
		s.onload = done;
		s.onerror = done;
		document.head.appendChild(s);
	}

	function initForms() {
		if (!window.wpcf7 || typeof window.wpcf7.init !== 'function') {
			return;
		}
		var forms = document.querySelectorAll('.wpcf7-form');
		for (var i = 0; i < forms.length; i++) {
			if (!forms[i].wpcf7) {
				window.wpcf7.init(forms[i]);
			}
		}
	}

	function triggerLoad() {
		if (loading || loaded) {
			return;
		}
		loading = true;
		removeListeners();

		loadScript(cfg.swv, function () {
			loadScript(cfg.cf7, function () {
				loaded = true;
				loading = false;
				initForms();
				if (pendingForm) {
					var form = pendingForm;
					pendingForm = null;
					form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
				}
			});
		});
	}

	function onInteract(e) {
		if (e.target && e.target.closest && e.target.closest('.wpcf7-form')) {
			triggerLoad();
		}
	}

	function onSubmit(e) {
		if (loaded) {
			return;
		}
		var form = e.target;
		if (!form || !form.matches || !form.matches('.wpcf7-form')) {
			return;
		}
		e.preventDefault();
		e.stopImmediatePropagation();
		pendingForm = form;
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
