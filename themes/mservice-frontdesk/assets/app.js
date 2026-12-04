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

(function () {
	var nav = document.querySelector('.mfd-nav');
	if (!nav) { return; }
	var favBox = document.getElementById('mfd-fav'), favS = document.getElementById('mfd-fav-s'), restBox = document.getElementById('mfd-rest'), favH = document.getElementById('mfd-fav-h'), restH = document.getElementById('mfd-rest-h');
	function place(el, box) {
		var o = parseInt(el.getAttribute('data-order'), 10), kids = box.children, i;
		for (i = 0; i < kids.length; i++) { if (parseInt(kids[i].getAttribute('data-order'), 10) > o) { box.insertBefore(el, kids[i]); return; } }
		box.appendChild(el);
	}
	function sections() {
		var any = favBox.children.length + favS.children.length > 0;
		favH.hidden = !any;
		restH.hidden = !(any && restBox.children.length);
	}
	function setStar(star, on) {
		star.classList.toggle('is-fav', on);
		star.setAttribute('aria-pressed', on ? 'true' : 'false');
		star.textContent = on ? '\u2605' : '\u2606';
	}
	function toggleScreen(row, on) {
		var key = row.getAttribute('data-key'), old = favS.querySelector('[data-key="' + key + '"]');
		if (old) { old.remove(); }
		if (on) {
			var a = document.createElement('a');
			a.className = 'sub mfd-favscreen' + (row.querySelector('a.sub.is-on') ? ' is-on' : '');
			a.href = row.getAttribute('data-href');
			a.setAttribute('data-key', key);
			a.setAttribute('data-order', row.getAttribute('data-order'));
			a.textContent = row.getAttribute('data-label');
			place(a, favS);
		}
	}
	nav.addEventListener('click', function (e) {
		var star = e.target.closest ? e.target.closest('.mfd-star') : null;
		if (!star) { return; }
		e.preventDefault(); e.stopPropagation();
		var row = star.closest('.mfd-subrow'), mod = star.closest('.mfd-mod'), on = !star.classList.contains('is-fav'), key;
		setStar(star, on);
		if (row) { key = row.getAttribute('data-key'); toggleScreen(row, on); } else { key = mod.getAttribute('data-mod'); place(mod, on ? favBox : restBox); }
		sections();
		var fd = new FormData();
		fd.append('action', 'mfd_fav'); fd.append('_wpnonce', nav.getAttribute('data-nonce')); fd.append('module', key); fd.append('on', on ? '1' : '');
		if (window.fetch) { fetch(nav.getAttribute('data-fav-url'), { method: 'POST', credentials: 'same-origin', body: fd }).catch(function () {}); }
	});
})();
