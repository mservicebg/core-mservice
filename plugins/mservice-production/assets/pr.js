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

// Жива себестойност във формата на продукта: от вече записаните редове и от новите, преди запис.
(function () {
	var box = document.getElementById('pr-live');
	var data = document.getElementById('pr-costs');
	if (!box || !data) { return; }
	var costs = {};
	try { costs = JSON.parse(data.textContent || '{}'); } catch (e) { costs = {}; }
	var form = box.closest('form');
	if (!form) { return; }
	function num(v) { v = String(v || '').replace(/\s/g, '').replace(',', '.'); var n = parseFloat(v); return isFinite(n) ? n : 0; }
	function ceilCents(v) { return Math.ceil(+(v * 100).toFixed(6)) / 100; }
	function money(v) { return v.toFixed(2).replace('.', ',') + ' €'; }
	function lookup(raw) {
		raw = String(raw || '').trim();
		if (!raw) { return null; }
		var m = raw.match(/^П#(\d+)/);
		if (m) { return costs['pers:' + m[1]] || false; }
		m = raw.match(/^Модел#(\d+)/);
		if (m) { return costs['model:' + m[1]] || false; }
		m = raw.match(/^Продукт#(\d+)/);
		if (m) { return costs['prod:' + m[1]] || false; }
		return costs['sku:' + raw.toUpperCase()] || false;
	}
	function calc() {
		var sum = 0, bad = 0, unknown = [];
		form.querySelectorAll('input[name^="qty["]').forEach(function (q) {
			var id = (q.name.match(/\[(\d+)\]/) || [])[1];
			var del = form.querySelector('input[name="del[' + id + ']"]');
			if (del && del.checked) { return; }
			var rate = form.querySelector('input[name="lab_rate[' + id + ']"]');
			if (rate) { // ред труд: минути × ставка/60
				sum += num(q.value) * num(rate.value) / 60;
				if (num(rate.value) <= 0) { bad++; }
				return;
			}
			sum += num(q.value) * parseFloat(q.getAttribute('data-cost') || '0');
			if (q.getAttribute('data-bad') === '1') { bad++; }
		});
		form.querySelectorAll('input[name^="add_ref["]').forEach(function (r) {
			var i = (r.name.match(/\[(\d+)\]/) || [])[1];
			var qv = form.querySelector('input[name="add_qty[' + i + ']"]');
			var hit = lookup(r.value);
			if (hit === null) { return; }
			if (hit === false) { unknown.push(r.value.trim()); return; }
			sum += num(qv ? qv.value : 0) * hit[0];
			if (hit[2]) { bad++; }
		});
		form.querySelectorAll('input[name^="labor_min["]').forEach(function (m) {
			var i = (m.name.match(/\[(\d+)\]/) || [])[1];
			var rt = form.querySelector('input[name="labor_rate[' + i + ']"]');
			var mins = num(m.value);
			if (mins <= 0) { return; }
			sum += mins * num(rt ? rt.value : 0) / 60;
			if (!rt || num(rt.value) <= 0) { bad++; }
		});
		var cost = ceilCents(sum);
		var mk = Math.max(0, num((form.querySelector('input[name="markup"]') || {}).value));
		document.getElementById('pr-live-cost').value = money(cost);
		document.getElementById('pr-live-sug').value = money(ceilCents(cost * (1 + mk / 100)));
		var note = [];
		if (bad) { note.push('Непълна: ' + bad + ' ' + (bad === 1 ? 'ред е без цена' : 'реда са без цена') + ' (смятат се като 0).'); }
		if (unknown.length) { note.push('Не е намерено в списъка: ' + unknown.join(', ') + ' (не се брои).'); }
		document.getElementById('pr-live-note').textContent = note.join(' ');
		box.setAttribute('data-sug', ceilCents(cost * (1 + mk / 100)).toFixed(2));
	}
	form.addEventListener('input', calc);
	form.addEventListener('change', calc);
	document.getElementById('pr-use-sug').addEventListener('click', function () {
		var f = form.querySelector('input[name="final"]');
		if (f) { f.value = (box.getAttribute('data-sug') || '0').replace('.', ','); }
	});
	calc();
})();

// AI снимки: "И трите" = трите сцени една след друга (всяка е отделна заявка, за да не изтича времето на хостинга)
(function () {
  var all = document.querySelector('.pr-gen-all');
  if (!all) { return; }
  all.hidden = false;
  var form = all.form, box = form.querySelector('.pr-gen-status');
  var names = ['Студио', 'Живот (UGC)', 'Детайл / подарък'];
  all.addEventListener('click', function () {
    var ref = form.querySelector('input[name="ref_image"]');
    if (!form.checkValidity()) { form.reportValidity(); return; }
    var btns = form.querySelectorAll('button');
    btns.forEach(function (b) { b.disabled = true; });
    var okN = 0, i = 0;
    box.textContent = '';
    function line(t) { var d = document.createElement('div'); d.textContent = t; box.appendChild(d); return d; }
    function next() {
      if (i >= 3) {
        line(okN + ' от 3 готови. Презареждане…');
        setTimeout(function () { window.location.reload(); }, okN ? 800 : 4000);
        return;
      }
      var n = ++i, row = line('Генерира се: ' + names[n - 1] + '… (до 2 мин.)');
      var fd = new FormData(form);
      fd.set('scene', String(n)); fd.set('pr_ajax', '1');
      fetch(form.getAttribute('action'), { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (j) { if (j && j.ok) { okN++; row.textContent = '✓ ' + names[n - 1]; } else { row.textContent = '✗ ' + names[n - 1] + ': ' + ((j && j.msg) || 'грешка'); } })
        .catch(function () { row.textContent = '✗ ' + names[n - 1] + ': връзката прекъсна (възможно е да е изтекло времето на хостинга)'; })
        .then(next);
    }
    next();
  });
})();
