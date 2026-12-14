/* Приемане със сканиране: четец (въвеждане от клавиатура + Enter) и камера (BarcodeDetector, а ако има файл jsQR.min.js - и той). */
(function () {
	var dataEl = document.getElementById('mm-rcv-data');
	var input = document.getElementById('mm-scan-in');
	if (!dataEl || !input) { return; }
	var catalog = {};
	try { catalog = JSON.parse(dataEl.textContent) || {}; } catch (e) { catalog = {}; }
	var tbody = document.querySelector('#mm-rcv-table tbody');
	var emptyMsg = document.getElementById('mm-rcv-empty');
	var msg = document.getElementById('mm-scan-msg');
	var submit = document.getElementById('mm-rcv-submit');
	var lines = [], byId = {};

	function say(t, err) { msg.textContent = t; msg.className = 'mm-scan-msg' + (err ? ' err' : ''); }
	function beep() {
		try {
			var AC = window.AudioContext || window.webkitAudioContext, a = new AC(), o = a.createOscillator();
			o.frequency.value = 880; o.connect(a.destination); o.start(); setTimeout(function () { o.stop(); a.close(); }, 90);
		} catch (e) { /* без звук */ }
		try { if (navigator.vibrate) { navigator.vibrate(40); } } catch (e2) { /* без вибрация */ }
	}
	function cell(tr, child, cls) { var td = document.createElement('td'); if (cls) { td.className = cls; } td.appendChild(child); tr.appendChild(td); return td; }
	function render() {
		tbody.textContent = '';
		lines.forEach(function (l, i) {
			var tr = document.createElement('tr');
			cell(tr, document.createTextNode(l.item.name + (l.item.variant ? ' · ' + l.item.variant : '')));
			cell(tr, document.createTextNode(l.item.sku));
			var q = document.createElement('input');
			q.className = 'mfd-field mm-rcv-qty'; q.name = 'qty[' + l.item.id + ']'; q.value = l.qty; q.setAttribute('inputmode', 'decimal'); q.setAttribute('aria-label', 'Количество');
			q.addEventListener('input', function () { l.qty = q.value; });
			var wrap = document.createElement('span'); wrap.appendChild(q); wrap.appendChild(document.createTextNode(' ' + l.item.unit));
			cell(tr, wrap, 'num');
			var c = document.createElement('input');
			c.className = 'mfd-field mm-rcv-cost'; c.name = 'cost[' + l.item.id + ']'; c.value = l.cost; c.setAttribute('inputmode', 'decimal'); c.setAttribute('aria-label', 'Цена');
			c.addEventListener('input', function () { l.cost = c.value; });
			cell(tr, c, 'num');
			var x = document.createElement('button');
			x.type = 'button'; x.className = 'mfd-btn mm-alt'; x.textContent = 'Махни';
			x.addEventListener('click', function () { lines.splice(i, 1); delete byId[l.item.id]; render(); });
			cell(tr, x);
			tbody.appendChild(tr);
		});
		emptyMsg.style.display = lines.length ? 'none' : '';
		submit.disabled = !lines.length;
	}
	// Четецът пише като клавиатура: при включена БГ подредба латиницата излиза кирилица (ММ000182 вместо MM000182).
	function fixKey(k) {
		if (catalog[k]) { return k; }
		var P={'А':'A','Б':'B','Ц':'C','Д':'D','Е':'E','Ф':'F','Г':'G','Х':'H','И':'I','Й':'J','К':'K','Л':'L','М':'M','Н':'N','О':'O','П':'P','Я':'Q','Р':'R','С':'S','Т':'T','У':'U','Ж':'V','В':'W','Ь':'X','Ъ':'Y','З':'Z','Ч':'4','Ш':'[','Щ':']'};
		var t = k.replace(/[А-Я]/g, function (c) { return P[c] || c; });
		return catalog[t] ? t : k;
	}
	function add(code) {
		var key = fixKey(String(code || '').trim().toUpperCase());
		if (!key) { return false; }
		var item = catalog[key];
		if (!item) { say('Непознат код: ' + key, true); return false; }
		var l = byId[item.id];
		if (l) { l.qty = String((parseFloat(String(l.qty).replace(',', '.')) || 0) + 1); }
		else { l = { item: item, qty: '1', cost: item.cost || '' }; byId[item.id] = l; lines.push(l); }
		say('Добавено: ' + item.name + (item.variant ? ' · ' + item.variant : '') + ' (' + l.qty + ')');
		beep();
		render();
		return true;
	}
	window.MMScanAdd = add;

	input.addEventListener('keydown', function (e) {
		if (e.key === 'Enter') { e.preventDefault(); if (add(input.value)) { input.value = ''; } input.focus(); }
	});
	// Четците често пращат код + Enter много бързо; полето държи фокуса след всяко добавяне.
	document.getElementById('mm-rcv-table').closest('form').addEventListener('submit', function (e) {
		if (!lines.length) { e.preventDefault(); return; }
		for (var i = 0; i < lines.length; i++) {
			var q = parseFloat(String(lines[i].qty).replace(',', '.')), c = parseFloat(String(lines[i].cost).replace(',', '.'));
			if (!(q > 0) || !(c > 0)) { e.preventDefault(); say('Попълнете количество и цена за всеки ред.', true); return; }
		}
	});

	/* Камера */
	var camBtn = document.getElementById('mm-cam-btn');
	camBtn.addEventListener('click', function () {
		var ov = document.createElement('div'), video = document.createElement('video'), note = document.createElement('div'), close = document.createElement('button');
		ov.className = 'mm-cam-overlay'; note.className = 'mm-cam-msg'; close.type = 'button'; close.className = 'mfd-btn'; close.textContent = 'Затвори камерата';
		video.setAttribute('playsinline', ''); video.muted = true;
		ov.appendChild(video); ov.appendChild(note); ov.appendChild(close); document.body.appendChild(ov);
		var stream = null, timer = null, last = '', lastAt = 0, det = null, canvas = null;
		function stop() { if (timer) { clearInterval(timer); } if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); } ov.remove(); input.focus(); }
		close.addEventListener('click', stop);
		if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) { note.textContent = 'Камерата изисква https и разрешение в браузъра.'; return; }
		if (window.BarcodeDetector) { try { det = new window.BarcodeDetector({ formats: ['qr_code', 'code_128'] }); } catch (e) { det = null; } }
		if (!det && !window.jsQR) { note.textContent = 'Този браузър не чете кодове от камера. Ползвайте Chrome на Android или баркод четец.'; return; }
		function got(v) {
			var now = Date.now();
			if (v === last && now - lastAt < 1800) { return; }
			last = v; lastAt = now;
			if (add(v)) { note.textContent = msg.textContent; }
			else { note.textContent = msg.textContent; }
		}
		navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false }).then(function (s) {
			stream = s; video.srcObject = s; return video.play();
		}).then(function () {
			note.textContent = 'Насочете камерата към QR кода на етикета.';
			timer = setInterval(function () {
				if (!video.videoWidth) { return; }
				if (det) {
					det.detect(video).then(function (r) { if (r && r.length) { got(r[0].rawValue); } }).catch(function () { /* кадърът не е готов */ });
				} else {
					canvas = canvas || document.createElement('canvas');
					canvas.width = video.videoWidth; canvas.height = video.videoHeight;
					var ctx = canvas.getContext('2d'); ctx.drawImage(video, 0, 0);
					var img = ctx.getImageData(0, 0, canvas.width, canvas.height), res = window.jsQR(img.data, img.width, img.height);
					if (res && res.data) { got(res.data); }
				}
			}, 250);
		}).catch(function () { note.textContent = 'Няма достъп до камерата. Разрешете я в браузъра (адресът трябва да е https).'; });
	});
	render();
})();
