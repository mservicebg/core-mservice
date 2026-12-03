(function () {
	var box = null;
	function close() {
		if (box) { box.remove(); box = null; document.removeEventListener('keydown', onKey); }
	}
	function onKey(e) { if (e.key === 'Escape') { close(); } }
	document.addEventListener('click', function (e) {
		var a = e.target.closest ? e.target.closest('a.mm-zoom') : null;
		if (!a) { return; }
		e.preventDefault();
		close();
		box = document.createElement('div');
		box.className = 'mm-lightbox';
		box.setAttribute('role', 'dialog');
		box.setAttribute('aria-label', 'Снимка');
		var img = document.createElement('img');
		img.src = a.getAttribute('href');
		img.alt = '';
		box.appendChild(img);
		box.addEventListener('click', close);
		document.body.appendChild(box);
		document.addEventListener('keydown', onKey);
	});
})();
