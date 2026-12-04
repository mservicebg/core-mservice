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
		if (t.layout === 'row' || kind === 'qr') {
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

	/* ---------- Директен печат (QZ Tray): етикетът се рисува върху платно и се праща като растерна картинка, така кирилицата и QR работят без шрифтове в принтера ---------- */
	function printerCfg() {
		var el = document.getElementById('ml-printer'), c = {};
		try { c = JSON.parse(el ? el.textContent : '{}') || {}; } catch (e) { c = {}; }
		return c;
	}
	function mmPx(mm, dpi) { return Math.round(mm * dpi / 25.4); }
	function wrapText(ctx, text, maxW) {
		var words = String(text).split(/\s+/), lines = [], cur = '', i, w;
		for (i = 0; i < words.length; i++) {
			w = words[i];
			while (ctx.measureText(w).width > maxW && w.length > 1) {
				var k = w.length;
				while (k > 1 && ctx.measureText(w.slice(0, k)).width > maxW) { k--; }
				if (cur) { lines.push(cur); cur = ''; }
				lines.push(w.slice(0, k)); w = w.slice(k);
			}
			if (!cur) { cur = w; } else if (ctx.measureText(cur + ' ' + w).width <= maxW) { cur += ' ' + w; } else { lines.push(cur); cur = w; }
		}
		if (cur) { lines.push(cur); }
		return lines;
	}
	function drawText(ctx, d, t, box, dpi) {
		var parts = [], fs = Math.round(mmPx(t.title_mm, dpi) * 0.9), minFs = mmPx(2.0, dpi), lines, total, ratio;
		for (; fs >= minFs; fs -= 1) {
			parts = [];
			ctx.font = 'bold ' + fs + 'px Arial, Helvetica, sans-serif';
			var long1 = false;
			String(d.title || '').split(/\s+/).forEach(function (w) { if (ctx.measureText(w).width > box.w) { long1 = true; } });
			if (long1 && fs > minFs) { continue; }
			lines = wrapText(ctx, d.title || '', box.w).slice(0, 3);
			parts.push({ font: ctx.font, lines: lines, lh: Math.round(fs * 1.1) });
			if (t.sub && d.sub) { var f2 = Math.max(minFs, Math.round(fs * 0.85)); ctx.font = f2 + 'px Arial, Helvetica, sans-serif'; parts.push({ font: ctx.font, lines: wrapText(ctx, d.sub, box.w).slice(0, 1), lh: Math.round(f2 * 1.1) }); }
			if (t.text && d.text) { var f3 = Math.max(minFs, Math.round(fs * 0.75)); ctx.font = f3 + 'px Arial, Helvetica, sans-serif'; parts.push({ font: ctx.font, lines: wrapText(ctx, d.text, box.w).slice(0, 2), lh: Math.round(f3 * 1.15) }); }
			total = 0; parts.forEach(function (p) { total += p.lines.length * p.lh; });
			if (total <= box.h) { break; }
		}
		var y = box.y + (box.vc ? Math.max(0, Math.round((box.h - total) / 2)) : 0);
		ctx.textBaseline = 'top'; ctx.fillStyle = '#000';
		parts.forEach(function (p) { ctx.font = p.font; p.lines.forEach(function (ln) { if (y + p.lh <= box.y + box.h + 2) { ctx.fillText(ln, box.x, y); } y += p.lh; }); });
	}
	function qrMatrix(txt) { return window.MMQR ? window.MMQR.matrix(txt) : null; }
	function drawQr(ctx, txt, box) {
		var m = qrMatrix(txt); if (!m) { return; }
		var n = m.length, tot = n + 4, px = Math.max(1, Math.floor(Math.min(box.w, box.h) / tot)), size = tot * px;
		var x0 = Math.round(box.x + (box.w - size) / 2) + 2 * px, y0 = Math.round(box.y + (box.h - size) / 2) + 2 * px, r, c;
		ctx.fillStyle = '#000';
		for (r = 0; r < n; r++) { for (c = 0; c < n; c++) { if (m[r][c]) { ctx.fillRect(x0 + c * px, y0 + r * px, px, px); } } }
	}
	function drawBar(ctx, txt, box) {
		var w = code128(txt); if (!w) { return; }
		var tot = 20, i; for (i = 0; i < w.length; i++) { tot += parseInt(w.charAt(i), 10); }
		var px = Math.max(1, Math.floor(box.w / tot)), x = box.x + Math.round((box.w - tot * px) / 2) + 10 * px, bar = true, n;
		ctx.fillStyle = '#000';
		for (i = 0; i < w.length; i++) { n = parseInt(w.charAt(i), 10); if (bar) { ctx.fillRect(x, box.y, n * px, box.h); } x += n * px; bar = !bar; }
	}
	// Връща { w, h, rowBytes, bytes } където бит 1 = черна точка.
	function renderLabel(d, t, dpi, ox, oy, margin) {
		var W = Math.ceil(mmPx(t.w, dpi) / 8) * 8, H = mmPx(t.h, dpi), m = mmPx(margin > 0 ? margin : 3, dpi);
		var cv = document.createElement('canvas'); cv.width = W; cv.height = H;
		var ctx = cv.getContext('2d'); ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, W, H);
		var kind = d.code ? kindOf(t, d) : 'none', tb = { x: m, y: m, w: W - 2 * m, h: H - 2 * m };
		if (kind === 'bar') {
			var bh = Math.round(H * 0.32);
			tb.h = H - 3 * m - bh;
			drawBar(ctx, d.code, { x: m, y: H - m - bh, w: W - 2 * m, h: bh });
		} else if (kind === 'qr') {
			if (true) {
				var side = Math.min(H - 2 * m, Math.round(W * 0.42));
				tb.w = W - side - 2 * m - 8; tb.vc = true;
				drawQr(ctx, d.code, { x: W - m - side, y: Math.round((H - side) / 2), w: side, h: side });
			} else {
				var s2 = Math.min(Math.round(H * 0.45), W - 2 * m);
				tb.h = H - 3 * m - s2;
				drawQr(ctx, d.code, { x: Math.round((W - s2) / 2), y: H - m - s2, w: s2, h: s2 });
			}
		}
		drawText(ctx, d, t, tb, dpi);
		var img = ctx.getImageData(0, 0, W, H).data, rb = W / 8, bytes = new Uint8Array(rb * H), x, y, v;
		ox = ox | 0; oy = oy | 0;
		for (y = 0; y < H; y++) {
			for (x = 0; x < W; x++) {
				var sx = x - ox, sy = y - oy;
				if (sx < 0 || sy < 0 || sx >= W || sy >= H) { continue; }
				v = img[(sy * W + sx) * 4 + 3] > 0 && (img[(sy * W + sx) * 4] + img[(sy * W + sx) * 4 + 1] + img[(sy * W + sx) * 4 + 2]) / 3 < 128;
				if (v) { bytes[y * rb + (x >> 3)] |= (0x80 >> (x & 7)); }
			}
		}
		// Празните редове най-отдолу не се пращат: така картинката никога не стига до края на етикета и не прелива към следващия.
		var last = H - 1;
		while (last > 0) { var any = false, q; for (q = 0; q < rb; q++) { if (bytes[last * rb + q]) { any = true; break; } } if (any) { break; } last--; }
		var keep = Math.min(H, last + 1);
		return { w: W, h: keep, rowBytes: rb, bytes: bytes.subarray(0, keep * rb), fullH: H };
	}
	function strBytes(s) { var a = [], i; for (i = 0; i < s.length; i++) { a.push(s.charCodeAt(i) & 255); } return a; }
	function toB64(arr) { var s = '', i, ch = 0x8000; for (i = 0; i < arr.length; i += ch) { s += String.fromCharCode.apply(null, arr.subarray ? arr.subarray(i, i + ch) : arr.slice(i, i + ch)); } return btoa(s); }
	// Връща масив от байтове с команда за принтера.
	function buildJob(img, cfg, copies) {
		var n = Math.min(200, Math.max(1, copies | 0 || 1)), out = [], i;
		if (cfg.lang === 'zpl') {
			var hex = '', hx = '0123456789ABCDEF', b, total = img.bytes.length, bytes = img.bytes;
			for (i = 0; i < total; i++) { b = cfg.invert ? (bytes[i] ^ 255) : bytes[i]; hex += hx.charAt(b >> 4) + hx.charAt(b & 15); }
			return strBytes('~SD' + (cfg.dark * 2) + '\n^XA^PW' + img.w + (cfg.qmode === 'none' ? '' : '^LL' + (img.fullH + (cfg.ly | 0))) + '^LH0,0^PR' + cfg.speed + '^PON^FO0,0^GFA,' + total + ',' + total + ',' + img.rowBytes + ',' + hex + '^FS^PQ' + n + ',0,1,N^XZ\n');
		}
		// EPL2: в GW бит 0 = черна точка, затова обръщаме; „Обърни цветовете“ връща обратно.
		var data = new Uint8Array(img.bytes.length);
		for (i = 0; i < data.length; i++) { data[i] = cfg.invert ? img.bytes[i] : (img.bytes[i] ^ 255); }
		var gapDots = mmPx(cfg.gap, cfg.dpi), head = 'N\nq' + img.w + (cfg.qmode === 'none' ? '' : '\nQ' + (img.fullH + (cfg.ly | 0)) + ',' + (cfg.qmode === 'cont' ? 0 : gapDots)) + '\nD' + cfg.dark + '\nS' + cfg.speed + '\nGW0,0,' + img.rowBytes + ',' + img.h + ',';
		out = strBytes('\n' + head);
		for (i = 0; i < data.length; i++) { out.push(data[i]); }
		strBytes('\nP' + n + '\n').forEach(function (c) { out.push(c); });
		return out;
	}
	var qzReady = null;
	function qzConnect() {
		if (!window.qz) { return Promise.reject(new Error('Не е заредена библиотеката на QZ Tray (липсва интернет или е блокирана).')); }
		if (!qzReady) {
			var sg = printerCfg().sign;
			if (sg && window.fetch) {
				// Подписани заявки: QZ Tray вижда сертификата на сайта и позволява „Remember this decision“.
				qz.security.setCertificatePromise(function (resolve, reject) {
					fetch(sg.cert, { credentials: 'same-origin' }).then(function (r) { return r.ok ? r.text() : Promise.reject(new Error('cert')); }).then(resolve, reject);
				});
				qz.security.setSignatureAlgorithm('SHA512');
				qz.security.setSignaturePromise(function (toSign) {
					return function (resolve, reject) {
						fetch(sg.url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: 'request=' + encodeURIComponent(toSign) + '&_wpnonce=' + encodeURIComponent(sg.nonce) })
							.then(function (r) { return r.ok ? r.text() : Promise.reject(new Error('sign')); }).then(resolve, reject);
					};
				});
			} else {
				qz.security.setCertificatePromise(function (resolve) { resolve(); });
				qz.security.setSignatureAlgorithm('SHA512');
				qz.security.setSignaturePromise(function () { return function (resolve) { resolve(); }; });
			}
		}
		if (qz.websocket.isActive()) { return Promise.resolve(); }
		return qz.websocket.connect({ retries: 1, delay: 1 }).then(function () { qzReady = true; }, function () {
			throw new Error('Няма връзка с QZ Tray. Стартирай програмата на компютъра с принтера и опитай пак.');
		});
	}
	function qzFind() { return qzConnect().then(function () { return qz.printers.find(); }); }
	function qzRaw(cfg, text) {
		if (!cfg.printer) { return Promise.reject(new Error('Не е избран принтер.')); }
		var arr = new Uint8Array(strBytes(text));
		return qzConnect().then(function () { return qz.print(qz.configs.create(cfg.printer, { jobName: 'Mservice принтер' }), [{ type: 'raw', format: 'base64', data: toB64(arr) }]); });
	}
	function qzPrintMany(list, t, cfg) {
		if (!cfg.printer) { return Promise.reject(new Error('Не е избран принтер — модул „Етикети“ → Принтер.')); }
		var all = [];
		list.forEach(function (it) {
			if (it.n > 0) { var b = buildJob(renderLabel(it.d, t, cfg.dpi, cfg.ox, cfg.oy, cfg.margin), cfg, it.n); for (var k = 0; k < b.length; k++) { all.push(b[k]); } }
		});
		if (!all.length) { return Promise.reject(new Error('Няма етикети за печат.')); }
		var arr = new Uint8Array(all);
		return qzConnect().then(function () {
			return qz.print(qz.configs.create(cfg.printer, { jobName: 'Mservice етикети' }), [{ type: 'raw', format: 'base64', data: toB64(arr) }]);
		});
	}
	function qzPrint(d, t, copies, cfg) { return qzPrintMany([{ d: d, n: copies }], t, cfg); }

	function open(d) {
		var batch = Array.isArray(d), items = batch ? d : [d];
		d = items[0] || {};
		var ts = templates();
		if (!ts.length) { alert('Няма шаблони за етикети.'); return; }
		var pcfg = printerCfg(), ov = document.createElement('div');
		ov.className = 'ml-overlay';
		var last = store('ml_tpl'), idx = 0, i;
		for (i = 0; i < ts.length; i++) { if (ts[i].id === last) { idx = i; } }
		var opts = ts.map(function (t, k) { return '<option value="' + k + '">' + esc(t.name + ' (' + t.w + '×' + t.h + ' мм)') + '</option>'; }).join('');
		ov.innerHTML = '<div class="ml-box" role="dialog" aria-label="Печат на етикет"><h3>' + esc(batch ? 'Етикети: ' + items.length + ' избрани' : 'Етикет: ' + (d.title || '') + (d.sub ? ' · ' + d.sub : '')) + '</h3>' +
			'<div class="ml-form"><label>Шаблон<select class="mfd-field" id="ml-t">' + opts + '</select></label>' +
			(batch ? '' : '<label>Брой<input class="mfd-field" id="ml-c" type="number" min="1" max="200" step="1" value="1"></label>') + '</div>' +
			(batch ? '<table class="ml-items"><tbody>' + items.map(function (x, k) { return '<tr><td>' + esc((x.title || '') + (x.sub ? ' · ' + x.sub : '')) + '</td><td><input class="mfd-field ml-n" type="number" min="0" max="200" step="1" value="1" data-i="' + k + '" aria-label="Брой"></td></tr>'; }).join('') + '</tbody></table>' : '') +
			'<div class="ml-prev" id="ml-p"></div><p class="mm-hint" id="ml-h"></p>' +
			'<div class="ml-act">' + (pcfg.mode === 'qz' ? '<button class="mfd-btn" id="ml-direct" type="button">Печат на принтера</button> <button class="mfd-btn mm-alt" id="ml-print" type="button">Печат през браузъра</button>' : '<button class="mfd-btn" id="ml-print" type="button">Печат</button>') + ' <button class="mfd-btn mm-alt" id="ml-close" type="button">Затвори</button></div>' +
			'<p class="mm-hint" id="ml-st" role="status"></p><p class="mm-hint">' + (pcfg.mode === 'qz' ? 'Директният печат ползва QZ Tray и принтера от модул „Етикети“ → Принтер.' : 'В прозореца за печат избери принтера и хартия с размера на етикета.') + ' Шаблоните се настройват в модул „Етикети“.</p></div>';
		document.body.appendChild(ov);
		var st = ov.querySelector('#ml-t'), sc = ov.querySelector('#ml-c') || { value: '1' }, pv = ov.querySelector('#ml-p'), hint = ov.querySelector('#ml-h');
		st.value = String(idx);
		function cur() { return ts[parseInt(st.value, 10) || 0]; }
		function list() {
			if (!batch) { return [{ d: d, n: Math.min(200, Math.max(1, parseInt(sc.value, 10) || 1)) }]; }
			var out = [];
			[].forEach.call(ov.querySelectorAll('.ml-n'), function (inp) { out.push({ d: items[parseInt(inp.getAttribute('data-i'), 10)], n: Math.min(200, Math.max(0, parseInt(inp.value, 10) || 0)) }); });
			return out;
		}
		function total(l) { return l.reduce(function (a, x) { return a + x.n; }, 0); }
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
		var dir = ov.querySelector('#ml-direct');
		if (dir) {
			dir.addEventListener('click', function () {
				var t = cur(), l = list(), n = total(l), stat = ov.querySelector('#ml-st');
				if (!n) { stat.textContent = 'Няма етикети за печат.'; return; }
				if (n > 500) { stat.textContent = 'Най-много 500 етикета наведнъж.'; return; }
				store('ml_tpl', t.id); dir.disabled = true; stat.textContent = 'Изпращане към принтера…';
				qzPrintMany(l, t, pcfg).then(function () { stat.textContent = 'Изпратено: ' + n + ' бр.'; dir.disabled = false; }, function (e) { stat.textContent = 'Грешка: ' + (e && e.message ? e.message : e); dir.disabled = false; });
			});
		}
		ov.querySelector('#ml-print').addEventListener('click', function () {
			var t = cur(), l = list(), n = total(l);
			if (!n || n > 500) { ov.querySelector('#ml-st').textContent = n ? 'Най-много 500 етикета наведнъж.' : 'Няма етикети за печат.'; return; }
			store('ml_tpl', t.id);
			var style = document.getElementById('ml-style');
			if (!style) { style = document.createElement('style'); style.id = 'ml-style'; document.head.appendChild(style); }
			style.textContent = '@page{size:' + t.w + 'mm ' + t.h + 'mm;margin:0}';
			var box = document.getElementById('ml-print-box');
			if (!box) { box = document.createElement('div'); box.id = 'ml-print-box'; document.body.appendChild(box); }
			var html = '', k;
			l.forEach(function (it) { for (k = 0; k < it.n; k++) { html += labelHtml(it.d, t); } });
			box.innerHTML = html;
			window.print();
		});
		draw();
	}
	document.addEventListener('click', function (e) {
		var b = e.target.closest ? e.target.closest('button.ml-batch') : null;
		if (!b) { return; }
		var g = b.getAttribute('data-group'), picked = [];
		[].forEach.call(document.querySelectorAll('input.ml-pick'), function (c) {
			if (c.checked && c.getAttribute('data-group') === g) { try { picked.push(JSON.parse(c.getAttribute('data-ml') || '{}')); } catch (x) { /* ignore */ } }
		});
		if (!picked.length) { window.alert('Маркирайте поне един ред.'); return; }
		open(picked);
	});
	function syncBatch(g) {
		var n = 0;
		[].forEach.call(document.querySelectorAll('input.ml-pick'), function (c) { if (c.checked && c.getAttribute('data-group') === g) { n++; } });
		[].forEach.call(document.querySelectorAll('button.ml-batch'), function (b) { if (b.getAttribute('data-group') === g) { b.textContent = b.getAttribute('data-label') + (n ? ' (' + n + ')' : ''); } });
	}
	document.addEventListener('change', function (e) {
		var c = e.target;
		if (!c || !c.classList) { return; }
		if (c.classList.contains('ml-pickall')) {
			var g = c.getAttribute('data-group');
			[].forEach.call(document.querySelectorAll('input.ml-pick'), function (x) { if (x.getAttribute('data-group') === g) { x.checked = c.checked; } });
			syncBatch(g);
		} else if (c.classList.contains('ml-pick')) { syncBatch(c.getAttribute('data-group')); }
	});
	window.MSLabels = { qzPrintMany: qzPrintMany, qzRaw: qzRaw, open: open, labelHtml: labelHtml, renderLabel: renderLabel, buildJob: buildJob, qzPrint: qzPrint };
	function formCfg(f) {
		var g = function (n) { return f.elements[n]; }, c = printerCfg();
		['mode', 'lang', 'printer'].forEach(function (k) { c[k] = g(k).value; });
		['dpi', 'dark', 'speed', 'ox', 'oy'].forEach(function (k) { c[k] = parseInt(g(k).value, 10) || 0; });
		c.gap = parseFloat(g('gap').value) || 0; c.margin = parseFloat(g('margin').value) || 3; c.ly = parseInt(g('ly').value, 10) || 0; c.qmode = g('qmode').value; c.invert = g('invert').checked ? 1 : 0;
		return c;
	}
	var pf = document.getElementById('ml-pform');
	if (pf) {
		var stat = document.getElementById('ml-pstat'), say = function (m) { stat.textContent = m; };
		document.getElementById('ml-find').addEventListener('click', function () {
			say('Свързване с QZ Tray…');
			qzFind().then(function (list) {
				var dl = document.getElementById('ml-plist'); dl.innerHTML = '';
				list = [].concat(list || []);
				list.forEach(function (n) { var o = document.createElement('option'); o.value = n; dl.appendChild(o); });
				var zebra = list.filter(function (n) { return /zebra|zdesigner|2844/i.test(n); });
				if (zebra.length && !pf.elements.printer.value) { pf.elements.printer.value = zebra[0]; }
				say('Намерени принтери: ' + (list.length ? list.join(', ') : 'няма') + '. Не забравяй да натиснеш „Запази“.');
			}, function (e) { say('Грешка: ' + (e && e.message ? e.message : e)); });
		});
		document.getElementById('ml-cal').addEventListener('click', function () {
			if (!window.confirm('Принтерът ще изкара 2–3 етикета, за да измери ролката. Зареди етикети и продължи?')) { return; }
			say('Калибриране…');
			qzRaw(formCfg(pf), '\nxa\n').then(function () { say('Командата е изпратена. Изчакай принтера да спре, после натисни Feed — трябва да излезе точно един етикет.'); }, function (e) { say('Грешка: ' + (e && e.message ? e.message : e)); });
		});
		document.getElementById('ml-txt').addEventListener('click', function () {
			var c = formCfg(pf);
			say('Печат на текстов тест…');
			qzRaw(c, '\nN\nq' + (Math.ceil(Math.round(40 * c.dpi / 25.4) / 8) * 8) + '\nA20,20,0,3,1,1,N,"TEST 123"\nP1\n').then(function () { say('Изпратено.'); }, function (e) { say('Грешка: ' + (e && e.message ? e.message : e)); });
		});
		document.getElementById('ml-test').addEventListener('click', function () {
			var ts = templates(), c = formCfg(pf), t = null, i;
			for (i = 0; i < ts.length; i++) { if (ts[i].w === 40 && ts[i].h === 30) { t = ts[i]; break; } }
			t = t || ts[0];
			if (!t) { say('Няма шаблон.'); return; }
			say('Печат на тест…');
			qzPrint({ title: 'Химикалка - BLOP-013', sub: 'БЯЛ', text: 'MP-BLOP-013-БЯЛ', code: 'MM000123' }, t, 1, c).then(function () { say('Тестът е изпратен (шаблон „' + t.name + '“).'); }, function (e) { say('Грешка: ' + (e && e.message ? e.message : e)); });
		});
	}
	document.addEventListener('click', function (e) {
		var a = e.target.closest ? e.target.closest('a.ml-open') : null;
		if (!a) { return; }
		e.preventDefault();
		var d = {};
		try { d = JSON.parse(a.getAttribute('data-ml') || '{}') || {}; } catch (x) { d = {}; }
		open(d);
	});
})();
