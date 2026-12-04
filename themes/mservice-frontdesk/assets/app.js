(function () {
	var b = document.querySelector('.mfd-burger');
	var s = document.getElementById('mfd-side');
	if (!b || !s) { return; }
	function set(open) {
		document.body.classList.toggle('mfd-nav-open', open);
		b.setAttribute('aria-expanded', open ? 'true' : 'false');
	}
	b.addEventListener('click', function () { set(!document.body.classList.contains('mfd-nav-open')); });
	document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { set(false); } });
	s.addEventListener('click', function (e) { if (e.target.closest && e.target.closest('a')) { set(false); } });
})();

(function () {
	var cfg = window.MFD_PWA;
	if (cfg && 'serviceWorker' in navigator) {
		window.addEventListener('load', function () { navigator.serviceWorker.register(cfg.sw, { scope: cfg.scope }).catch(function () {}); });
	}
	var btn = document.getElementById('mfd-install'), ev = null;
	window.addEventListener('beforeinstallprompt', function (e) { e.preventDefault(); ev = e; if (btn) { btn.hidden = false; } });
	window.addEventListener('appinstalled', function () { ev = null; if (btn) { btn.hidden = true; } });
	if (btn) {
		btn.addEventListener('click', function () {
			if (!ev) { return; }
			ev.prompt();
			ev.userChoice.then(function () { ev = null; btn.hidden = true; });
		});
	}
})();
