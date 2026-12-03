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
