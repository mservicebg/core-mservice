/* Mservice Labels: общ прозорец за печат на етикети. Всеки модул подава данни през ml_button(); шаблоните се настройват в модул „Етикети“. */
(function () {
	var P = ['212222','222122','222221','121223','121322','131222','122213','122312','132212','221213','221312','231212','112232','122132','122231','113222','123122','123221','223211','221132','221231','213212','223112','312131','311222','321122','321221','312212','322112','322211','212123','212321','232121','111323','131123','131321','112313','132113','132311','211313','231113','231311','112133','112331','132131','113123','113321','133121','313121','211331','231131','213113','213311','213131','311123','311321','331121','312113','312311','332111','314111','221411','431111','111224','111422','121124','121421','141122','141221','112214','112412','122114','122411','142112','142211','241211','221114','413111','241112','134111','111242','121142','121241','114212','124112','124211','411212','421112','421211','212141','214121','412121','111143','111341','131141','114113','114311','411113','411311','113141','114131','311141','411131','211412','211214','211232','2331112'];
	function code128(txt) {
		var v = [104], sum = 104, i, w = '';
		for (i = 0; i < txt.length; i++) {
			var c = txt.charCodeAt(i) - 32;
			if (c < 0 || c > 94) { return null; }
			v.push(c); sum += c * (i + 1);
		}
		v.push(sum % 103); v.push(106);
		for (i = 0; i < v.length; i++) { w += P[v[i]]; }
		return w;
	}
	function barcodeSvg(txt) {
		var w = code128(txt);
		if (!w) { return { svg: '', modules: 0 }; }
		var x = 10, bars = '', bar = true, i, n;
		for (i = 0; i < w.length; i++) {
			n = parseInt(w.charAt(i), 10);
			if (bar) { bars += '<rect x="' + x + '" y="0" width="' + n + '" height="100"/>'; }
			x += n; bar = !bar;
		}
		var total = x + 10;
		return { svg: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' + total + ' 100" preserveAspectRatio="none" fill="#000">' + bars + '</svg>', modules: total };
	}
	function qrSvg(txt) {
		var m = window.MMQR ? window.MMQR.matrix(txt) : null;
		if (!m) { return { svg: '', modules: 0 }; }
		var n = m.length, q = 2, r, c, rects = '';
		for (r = 0; r < n; r++) { for (c = 0; c < n; c++) { if (m[r][c]) { rects += '<rect x="' + (c + q) + '" y="' + (r + q) + '" width="1.02" height="1.02"/>'; } } }
		var t = n + 2 * q;
		return { svg: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' + t + ' ' + t + '" shape-rendering="crispEdges" fill="#000">' + rects + '</svg>', modules: t };
	}
	function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
	function store(k, v) { try { if (v === undefined) { return window.localStorage.getItem(k); } window.localStorage.setItem(k, v); } catch (e) { return null; } return null; }
	function templates() {
		var el = document.getElementById('ml-templates'), t = [];
		try { t = JSON.parse(el ? el.textContent : '[]') || []; } catch (e) { t = []; }
		return t;
	}
	function kindOf(t, d) {
		// Баркодът (Code128) не поддържа кирилица и е лош за дълги стойности: тогава се ползва QR.
		if (t.code === 'bar' && (!code128(d.code || '') || String(d.code).length > 20)) { return 'qr'; }
		return t.code;
	}
	function labelHtml(d, t) {
		var kind = d.code ? kindOf(t, d) : 'none', w = t.w, h = t.h;
		var txt = '<div class="ml-name" style="font-size:' + t.title_mm + 'mm">' + esc(d.title || '') + '</div>' +
			(t.sub && d.sub ? '<div class="ml-sub">' + esc(d.sub) + '</div>' : '') +
			(t.text && d.text ? '<div class="ml-text">' + esc(d.text) + '</div>' : '');
		var base = '<div class="ml-lbl%S%" style="width:' + w + 'mm;height:' + h + 'mm">';
		if (kind === 'none') { return base.replace('%S%', ' ml-col') + txt + '</div>'; }
		if (t.layout === 'row' || kind === 'qr' && t.layout !== 'col') {
			var side = Math.min(h - 3, w * 0.5), c = kind === 'qr' ? qrSvg(d.code) : barcodeSvg(d.code);
			if (kind === 'bar') { return base.replace('%S%', ' ml-col') + '<div class="ml-txt">' + txt + '</div><div class="ml-bar" style="height:' + Math.max(6, Math.round(h * 0.38)) + 'mm">' + c.svg + '</div></div>'; }
			return base.replace('%S%', ' ml-row') + '<div class="ml-txt">' + txt + '</div><div class="ml-qr" style="width:' + side + 'mm;height:' + side + 'mm">' + c.svg + '</div></div>';
		}
		if (kind === 'qr') {
			var s2 = Math.min(h * 0.5, w - 3);
			return base.replace('%S%', ' ml-col') + '<div class="ml-txt">' + txt + '</div><div class="ml-qr ml-qr-c" style="width:' + s2 + 'mm;height:' + s2 + 'mm">' + qrSvg(d.code).svg + '</div></div>';
		}
		return base.replace('%S%', ' ml-col') + '<div class="ml-txt">' + txt + '</div><div class="ml-bar" style="height:' + Math.max(6, Math.round(h * 0.38)) + 'mm">' + barcodeSvg(d.code).svg + '</div></div>';
	}
	function density(d, t) {
		var kind = d.code ? kindOf(t, d) : 'none';
		if (kind === 'none') { return 0; }
		var side = (t.layout === 'row' ? Math.min(t.h - 3, t.w * 0.5) : (kind === 'qr' ? Math.min(t.h * 0.5, t.w - 3) : t.w - 3));
		var mods = kind === 'qr' ? qrSvg(d.code).modules : barcodeSvg(d.code).modules;
		return mods ? side / mods : 0;
	}

	function open(d) {
		var ts = templates();
		if (!ts.length) { alert('Няма шаблони за етикети.'); return; }
		var ov = document.createElement('div');
		ov.className = 'ml-overlay';
		var last = store('ml_tpl'), idx = 0, i;
		for (i = 0; i < ts.length; i++) { if (ts[i].id === last) { idx = i; } }
		var opts = ts.map(function (t, k) { return '<option value="' + k + '">' + esc(t.name + ' (' + t.w + '×' + t.h + ' мм)') + '</option>'; }).join('');
		ov.innerHTML = '<div class="ml-box" role="dialog" aria-label="Печат на етикет"><h3>' + esc('Етикет: ' + (d.title || '') + (d.sub ? ' · ' + d.sub : '')) + '</h3>' +
			'<div class="ml-form"><label>Шаблон<select class="mfd-field" id="ml-t">' + opts + '</select></label>' +
			'<label>Брой<input class="mfd-field" id="ml-c" type="number" min="1" max="200" step="1" value="1"></label></div>' +
			'<div class="ml-prev" id="ml-p"></div><p class="mm-hint" id="ml-h"></p>' +
			'<div class="ml-act"><button class="mfd-btn" id="ml-print" type="button">Печат</button> <button class="mfd-btn mm-alt" id="ml-close" type="button">Затвори</button></div>' +
			'<p class="mm-hint">В прозореца за печат избери принтера и хартия с размера на етикета. Шаблоните се настройват в модул „Етикети“.</p></div>';
		document.body.appendChild(ov);
		var st = ov.querySelector('#ml-t'), sc = ov.querySelector('#ml-c'), pv = ov.querySelector('#ml-p'), hint = ov.querySelector('#ml-h');
		st.value = String(idx);
		function cur() { return ts[parseInt(st.value, 10) || 0]; }
		function draw() {
			var t = cur();
			pv.innerHTML = labelHtml(d, t);
			var m = density(d, t);
			hint.textContent = m && m < 0.25 ? 'Кодът е прекалено гъст за 203 dpi (най-малкият елемент ' + m.toFixed(2) + ' мм). Ползвайте по-голям етикет или по-кратка стойност.' : '';
		}
		function close() { ov.remove(); document.removeEventListener('keydown', key); }
		function key(e) { if (e.key === 'Escape') { close(); } }
		st.addEventListener('change', draw);
		ov.querySelector('#ml-close').addEventListener('click', close);
		ov.addEventListener('click', function (e) { if (e.target === ov) { close(); } });
		document.addEventListener('keydown', key);
		ov.querySelector('#ml-print').addEventListener('click', function () {
			var t = cur(), n = Math.min(200, Math.max(1, parseInt(sc.value, 10) || 1));
			store('ml_tpl', t.id);
			var style = document.getElementById('ml-style');
			if (!style) { style = document.createElement('style'); style.id = 'ml-style'; document.head.appendChild(style); }
			style.textContent = '@page{size:' + t.w + 'mm ' + t.h + 'mm;margin:0}';
			var box = document.getElementById('ml-print-box');
			if (!box) { box = document.createElement('div'); box.id = 'ml-print-box'; document.body.appendChild(box); }
			var html = '', k;
			for (k = 0; k < n; k++) { html += labelHtml(d, t); }
			box.innerHTML = html;
			window.print();
		});
		draw();
	}
	window.MSLabels = { open: open, labelHtml: labelHtml };
	document.addEventListener('click', function (e) {
		var a = e.target.closest ? e.target.closest('a.ml-open') : null;
		if (!a) { return; }
		e.preventDefault();
		var d = {};
		try { d = JSON.parse(a.getAttribute('data-ml') || '{}') || {}; } catch (x) { d = {}; }
		open(d);
	});
})();
