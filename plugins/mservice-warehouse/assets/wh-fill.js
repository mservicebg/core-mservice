/* „Напълни кутия“: скенер (клавиатура + Enter) -> показва наличност и колко е разположено -> въвеждаш бройки за кутията. */
(function () {
	var dataEl = document.getElementById('wh-fl-data');
	var code = document.getElementById('wh-fl-code');
	if (!dataEl || !code) { return; }
	var D = {}; try { D = JSON.parse(dataEl.textContent) || {}; } catch (e) { D = {}; }
	var C = D.cat || {}, KEY = 'wh_fill_v1_' + D.loc;
	var qty = document.getElementById('wh-fl-qty'), qw = document.getElementById('wh-fl-qwrap'), msg = document.getElementById('wh-fl-msg');
	var curE = document.getElementById('wh-fl-cur'), tb = document.querySelector('#wh-fl-tbl tbody'), ff = document.getElementById('wh-fl-fields');
	var form = ff.closest('form'), S = {}, cur = null;

	function load() { try { var v = localStorage.getItem(KEY); if (v) { S = JSON.parse(v) || {}; } } catch (e) { S = {}; } }
	function save() { try { localStorage.setItem(KEY, JSON.stringify(S)); } catch (e) { /* няма памет */ } }
	function num(s) { var n = parseFloat(String(s).replace(/\s/g, '').replace(',', '.')); return isFinite(n) ? n : NaN; }
	function fmt(n) { return (Math.round(n * 10000) / 10000).toString().replace('.', ','); }
	function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
	function beep() { try { var a = new (window.AudioContext || window.webkitAudioContext)(), o = a.createOscillator(); o.frequency.value = 220; o.connect(a.destination); o.start(); setTimeout(function () { o.stop(); a.close(); }, 250); } catch (e) { /* без звук */ } }
	function byId(id) { var k; for (k in C) { if (C[k].id === id) { return C[k]; } } return null; }
	// Четецът пише като клавиатура: при включена БГ подредба латиницата излиза кирилица (ММ000182 вместо MM000182).
	function fixKey(k) {
		if (C[k]) { return k; }
		var P = {'А':'A','Б':'B','Ц':'C','Д':'D','Е':'E','Ф':'F','Г':'G','Х':'H','И':'I','Й':'J','К':'K','Л':'L','М':'M','Н':'N','О':'O','П':'P','Я':'Q','Р':'R','С':'S','Т':'T','У':'U','Ж':'V','В':'W','Ь':'X','Ъ':'Y','З':'Z','Ч':'4','Ш':'[','Щ':']'};
		var t = k.replace(/[А-Я]/g, function (c) { return P[c] || c; });
		return C[t] ? t : k;
	}
	function render() {
		var h = '', ids = Object.keys(S);
		ids.forEach(function (id) {
			var it = byId(parseInt(id, 10)); if (!it) { return; }
			h += '<tr><td><div class="mm-title">' + esc(it.name) + (it.variant ? ' <span class="mm-var">' + esc(it.variant) + '</span>' : '') + '</div><div class="mm-meta"><span class="mfd-badge">' + esc(it.sku) + '</span></div></td>' +
				'<td class="num"><strong>' + fmt(S[id]) + '</strong> ' + esc(it.unit) + '</td><td><button type="button" class="mm-pill" data-rm="' + id + '">Махни</button></td></tr>';
		});
		tb.innerHTML = h || '<tr><td colspan="3" class="mm-hint">Още няма сканирани артикули.</td></tr>';
	}
	function pending(id) { return S[id] ? S[id] : 0; }
	function ask(it) {
		cur = it;
		var free = it.stock - it.placed - pending(it.id);
		curE.innerHTML = '<strong>' + esc(it.name) + (it.variant ? ' · ' + esc(it.variant) : '') + '</strong> (' + esc(it.sku) + ')<br>В системата: <strong>' + fmt(it.stock) + ' ' + esc(it.unit) + '</strong> · вече разположени: ' + fmt(it.placed) + ' (в тази кутия: ' + fmt(it.here) + ')' + (pending(it.id) ? ' · сканирани сега: ' + fmt(pending(it.id)) : '') +
			' · <strong>неразположени: ' + fmt(free > 0 ? free : 0) + '</strong>';
		qw.style.display = '';
		qty.value = free > 0 ? fmt(free) : '1';
		qty.focus(); qty.select();
	}
	function done() { cur = null; qw.style.display = 'none'; curE.textContent = ''; code.value = ''; code.focus(); }
	code.addEventListener('keydown', function (ev) {
		if (ev.key !== 'Enter') { return; }
		ev.preventDefault();
		var k = fixKey(code.value.trim().toUpperCase()); if (!k) { return; }
		msg.textContent = '';
		var it = C[k];
		if (!it) { beep(); msg.textContent = 'Непознат код: ' + k; code.value = ''; return; }
		code.value = ''; ask(it);
	});
	qty.addEventListener('keydown', function (ev) {
		if (ev.key === 'Escape') { done(); return; }
		if (ev.key !== 'Enter') { return; }
		ev.preventDefault();
		var q = num(qty.value);
		if (!cur || !(q > 0)) { beep(); msg.textContent = 'Въведи количество над 0.'; return; }
		msg.textContent = '';
		S[cur.id] = pending(cur.id) + q; save(); render(); done();
	});
	tb.addEventListener('click', function (ev) {
		var b = ev.target.closest ? ev.target.closest('[data-rm]') : null; if (!b) { return; }
		delete S[b.getAttribute('data-rm')]; save(); render(); code.focus();
	});
	form.addEventListener('submit', function (ev) {
		var h = '';
		Object.keys(S).forEach(function (id) { h += '<input type="hidden" name="q[' + id + ']" value="' + S[id] + '">'; });
		ff.innerHTML = h;
		if (!h) { ev.preventDefault(); msg.textContent = 'Още няма сканирани артикули.'; }
		else { try { localStorage.removeItem(KEY); } catch (e) { /* ok */ } }
	});
	load(); render(); code.focus();
})();
