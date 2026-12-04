(function () {
	var lightbox = null;
	var tip = null;
	var canHover = window.matchMedia && window.matchMedia('(hover: hover)').matches;

	function closeBox() {
		if (lightbox) { lightbox.remove(); lightbox = null; document.removeEventListener('keydown', onKey); }
	}
	function onKey(e) { if (e.key === 'Escape') { closeBox(); } }

	function hideTip() {
		if (tip) { tip.remove(); tip = null; }
	}
	function placeTip(e) {
		if (!tip) { return; }
		var w = tip.offsetWidth, h = tip.offsetHeight, pad = 18;
		var x = e.clientX + pad, y = e.clientY + pad;
		if (x + w > window.innerWidth - 8) { x = e.clientX - w - pad; }
		if (y + h > window.innerHeight - 8) { y = window.innerHeight - h - 8; }
		tip.style.left = Math.max(8, x) + 'px';
		tip.style.top = Math.max(8, y) + 'px';
	}

	// Голяма снимка при посочване с курсора (само там, където има курсор).
	if (canHover) {
		document.addEventListener('mouseover', function (e) {
			var a = e.target.closest ? e.target.closest('a.mm-zoom') : null;
			if (!a || lightbox) { return; }
			hideTip();
			tip = document.createElement('div');
			tip.className = 'mm-tip';
			var img = document.createElement('img');
			img.alt = '';
			img.onload = function () { placeTip(e); };
			img.src = a.getAttribute('href');
			tip.appendChild(img);
			document.body.appendChild(tip);
			placeTip(e);
		});
		document.addEventListener('mousemove', placeTip);
		document.addEventListener('mouseout', function (e) {
			var a = e.target.closest ? e.target.closest('a.mm-zoom') : null;
			if (a) { hideTip(); }
		});
	}

	// Щракване (и на телефон): цял екран. Esc или щракване навън го затваря.
	document.addEventListener('click', function (e) {
		var a = e.target.closest ? e.target.closest('a.mm-zoom') : null;
		if (!a) { return; }
		e.preventDefault();
		hideTip();
		closeBox();
		lightbox = document.createElement('div');
		lightbox.className = 'mm-lightbox';
		lightbox.setAttribute('role', 'dialog');
		lightbox.setAttribute('aria-label', 'Снимка');
		var img = document.createElement('img');
		img.src = a.getAttribute('href');
		img.alt = '';
		lightbox.appendChild(img);
		lightbox.addEventListener('click', closeBox);
		document.body.appendChild(lightbox);
		document.addEventListener('keydown', onKey);
	});
})();


(function () {
	var f = document.querySelector('.wh-camfile');
	if (!f) { return; }
	f.addEventListener('change', function () { if (f.files && f.files.length) { f.form.submit(); } });
})();
