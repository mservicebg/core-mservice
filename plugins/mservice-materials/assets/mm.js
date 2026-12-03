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

/* Етикети: Code128-B баркод + печат през браузъра (Zebra LP 2844 с драйвер: размерът на етикета се настройва тук). */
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
	function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
	function store(k, v) { try { if (v === undefined) { return window.localStorage.getItem(k); } window.localStorage.setItem(k, v); } catch (e) { return null; } return null; }

	function qrSvg(txt) {
		var m = window.MMQR ? window.MMQR.matrix(txt) : null;
		if (!m) { return { svg: '', modules: 0 }; }
		var n = m.length, q = 2, r, c, rects = '';
		for (r = 0; r < n; r++) { for (c = 0; c < n; c++) { if (m[r][c]) { rects += '<rect x="' + (c + q) + '" y="' + (r + q) + '" width="1.02" height="1.02"/>'; } } }
		var t = n + 2 * q;
		return { svg: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' + t + ' ' + t + '" shape-rendering="crispEdges" fill="#000">' + rects + '</svg>', modules: t };
	}
	function labelHtml(d, wmm, hmm, mode) {
		if (mode === 'qr') {
			var side = Math.min(hmm - 3, wmm * 0.5), qr = qrSvg(d.code);
			return '<div class="mm-lbl mm-lbl-row" style="width:' + wmm + 'mm;height:' + hmm + 'mm">' +
				'<div class="mm-lbl-txt"><div class="mm-lbl-name">' + esc(d.name) + '</div>' +
				(d.variant ? '<div class="mm-lbl-var">' + esc(d.variant) + '</div>' : '') +
				'<div class="mm-lbl-sku">' + esc(d.sku) + '</div></div>' +
				'<div class="mm-lbl-qr" style="width:' + side + 'mm;height:' + side + 'mm">' + qr.svg + '</div></div>';
		}
		var b = barcodeSvg(d.code);
		var bh = Math.max(6, Math.round(hmm * 0.38));
		return '<div class="mm-lbl" style="width:' + wmm + 'mm;height:' + hmm + 'mm">' +
			'<div class="mm-lbl-name">' + esc(d.name) + '</div>' +
			(d.variant ? '<div class="mm-lbl-var">' + esc(d.variant) + '</div>' : '') +
			'<div class="mm-lbl-bc" style="height:' + bh + 'mm">' + b.svg + '</div>' +
			'<div class="mm-lbl-sku">' + esc(d.sku) + '</div></div>';
	}

	function open(d) {
		var ov = document.createElement('div');
		ov.className = 'mm-lbl-overlay';
		var w = parseFloat(store('mm_lbl_w')) || 50, h = parseFloat(store('mm_lbl_h')) || 30, c = 1, mode = store('mm_lbl_m') === 'bar' ? 'bar' : 'qr';
		ov.innerHTML = '<div class="mm-lbl-box" role="dialog" aria-label="Печат на етикет">' +
			'<h3>Етикет: ' + esc(d.name + (d.variant ? ' · ' + d.variant : '')) + '</h3>' +
			'<div class="mm-lbl-form"><label>Ширина (мм)<input class="mfd-field" id="mm-lw" type="number" min="20" max="110" step="1" value="' + w + '"></label>' +
			'<label>Височина (мм)<input class="mfd-field" id="mm-lh" type="number" min="15" max="200" step="1" value="' + h + '"></label>' +
			'<label>Брой етикети<input class="mfd-field" id="mm-lc" type="number" min="1" max="200" step="1" value="1"></label>' +
			'<label>Код<select class="mfd-field" id="mm-lm"><option value="qr">QR код</option><option value="bar">Баркод</option></select></label></div>' +
			'<div class="mm-lbl-prev" id="mm-lp"></div><p class="mm-hint" id="mm-lw-hint"></p>' +
			'<div class="mm-lbl-act"><button class="mfd-btn" id="mm-lprint" type="button">Печат</button> <button class="mfd-btn mm-alt" id="mm-lclose" type="button">Затвори</button></div>' +
			'<p class="mm-hint">В прозореца за печат избери принтера и размера на хартията, равен на етикета. Кодът е номерът на варианта (MM + 6 цифри) и се чете от екрана „Приемане със сканиране“.</p></div>';
		document.body.appendChild(ov);
		var iw = ov.querySelector('#mm-lw'), ih = ov.querySelector('#mm-lh'), ic = ov.querySelector('#mm-lc'), im = ov.querySelector('#mm-lm'), pv = ov.querySelector('#mm-lp'), hint = ov.querySelector('#mm-lw-hint');
		function size() {
			w = Math.min(110, Math.max(20, parseFloat(iw.value) || 50));
			h = Math.min(200, Math.max(15, parseFloat(ih.value) || 30));
			c = Math.min(200, Math.max(1, parseInt(ic.value, 10) || 1));
			mode = im.value === 'bar' ? 'bar' : 'qr';
		}
		function draw() {
			size();
			pv.innerHTML = labelHtml(d, w, h, mode);
			var m = mode === 'bar' ? barcodeSvg(d.code).modules : qrSvg(d.code).modules, mm = m ? (mode === 'bar' ? (w - 3) : Math.min(h - 3, w * 0.5)) / m : 0;
			hint.textContent = mm && mm < 0.25 ? 'Кодът е прекалено гъст за 203 dpi (най-малкият елемент ' + mm.toFixed(2) + ' мм). Увеличи етикета.' : '';
		}
		function close() { ov.remove(); document.removeEventListener('keydown', key); }
		function key(e) { if (e.key === 'Escape') { close(); } }
		im.value = mode;
		[iw, ih, ic, im].forEach(function (el) { el.addEventListener('input', draw); });
		ov.querySelector('#mm-lclose').addEventListener('click', close);
		ov.addEventListener('click', function (e) { if (e.target === ov) { close(); } });
		document.addEventListener('keydown', key);
		ov.querySelector('#mm-lprint').addEventListener('click', function () {
			size(); store('mm_lbl_w', String(w)); store('mm_lbl_h', String(h)); store('mm_lbl_m', mode);
			var st = document.getElementById('mm-lbl-style');
			if (!st) { st = document.createElement('style'); st.id = 'mm-lbl-style'; document.head.appendChild(st); }
			st.textContent = '@page{size:' + w + 'mm ' + h + 'mm;margin:0}';
			var box = document.getElementById('mm-lbl-print');
			if (!box) { box = document.createElement('div'); box.id = 'mm-lbl-print'; document.body.appendChild(box); }
			var html = '', i;
			for (i = 0; i < c; i++) { html += labelHtml(d, w, h, mode); }
			box.innerHTML = html;
			window.print();
		});
		draw();
	}

	document.addEventListener('click', function (e) {
		var a = e.target.closest ? e.target.closest('a.mm-label-btn') : null;
		if (!a) { return; }
		e.preventDefault();
		open({ name: a.getAttribute('data-name') || '', variant: a.getAttribute('data-var') || '', sku: a.getAttribute('data-sku') || '', code: a.getAttribute('data-code') || '' });
	});
})();
