(function () {
	var lightbox = null, tip = null;
	var canHover = window.matchMedia && window.matchMedia('(hover: hover)').matches;

	function closeBox() {
		if (lightbox) { lightbox.remove(); lightbox = null; document.removeEventListener('keydown', onKey); }
	}
	function onKey(e) { if (e.key === 'Escape') { closeBox(); } }
	function hideTip() { if (tip) { tip.remove(); tip = null; } }
	function placeTip(e) {
		if (!tip) { return; }
		var w = tip.offsetWidth, h = tip.offsetHeight, pad = 18;
		var x = e.clientX + pad, y = e.clientY + pad;
		if (x + w > window.innerWidth - 8) { x = e.clientX - w - pad; }
		if (y + h > window.innerHeight - 8) { y = window.innerHeight - h - 8; }
		tip.style.left = Math.max(8, x) + 'px';
		tip.style.top = Math.max(8, y) + 'px';
	}

	// Голяма снимка при посочване с курсора (само където има курсор).
	if (canHover) {
		document.addEventListener('mouseover', function (e) {
			var a = e.target.closest ? e.target.closest('a.pt-zoom') : null;
			if (!a || lightbox) { return; }
			hideTip();
			tip = document.createElement('div');
			tip.className = 'pt-tip';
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
			if (e.target.closest && e.target.closest('a.pt-zoom')) { hideTip(); }
		});
	}

	// Клик/докосване: голяма снимка върху страницата (затваря се с клик или Esc).
	document.addEventListener('click', function (e) {
		var a = e.target.closest ? e.target.closest('a.pt-zoom') : null;
		if (!a) { return; }
		e.preventDefault();
		hideTip();
		closeBox();
		lightbox = document.createElement('div');
		lightbox.className = 'pt-lightbox';
		var img = document.createElement('img');
		img.alt = '';
		img.src = a.getAttribute('href');
		lightbox.appendChild(img);
		lightbox.addEventListener('click', closeBox);
		document.body.appendChild(lightbox);
		document.addEventListener('keydown', onKey);
	});
})();
