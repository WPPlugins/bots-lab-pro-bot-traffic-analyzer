/* Bots Lab Pro — Threat intelligence (attack level, comparison, attack types, origin, heat map, campaigns) and the live traffic pulse. */
(function (w, d) {
	'use strict';
	var T = w.wpblT;
	var S = w.WPBL, F = S.F, H = S.H, C = w.WPBLCharts, esc = S.esc, ic = S.icon, D = S.D;

	var LV = {
		1: { l: T('Calma'), c: '#16a34a', d: T('Casi sin tráfico hostil. Todo tranquilo.') },
		2: { l: T('Normal'), c: '#65a30d', d: T('El ruido de fondo habitual de cualquier web.') },
		3: { l: T('Elevado'), c: '#d97706', d: T('Más tráfico hostil de lo habitual. Conviene vigilar.') },
		4: { l: T('Alto'), c: '#ea580c', d: T('Mucho más tráfico hostil de lo normal: probablemente un ataque.') },
		5: { l: T('Ataque en curso'), c: '#dc2626', d: T('Avalancha de peticiones hostiles ahora mismo.') }
	};
	var CMP = [
		['requests', T('Peticiones'), 'activity', false],
		['bots', T('De bots'), 'bot', true],
		['attacks', T('Peticiones de ataque'), 'alert', true],
		['stopped', T('Frenadas'), 'ban', false],
		['logins', T('Intentos de login'), 'key', true],
		['dangerous', T('Amenazas nuevas'), 'target', true],
		['hostile_ips', T('IPs hostiles'), 'globe', true],
		['auto', T('Bloqueos automáticos'), 'zap', false]
	];
	var DAYS = { 1: T('24 h'), 7: T('7 días'), 30: T('30 días') };
	var ti = { days: 7, data: null, box: null, timer: null };
	var FREE = !!D.free;

	/* Data source. In the free version these panels are an example: no request reaches the server. */
	function get(route, params) {
		return S.api(route, params || {}, { silent: true });
			}
	function sampleBand() { return ''; } // Real data in both versions.

	function emptyBox(icon, title, text) { return '<div class="wpbl-x-empty">' + ic(icon) + '<b>' + esc(title) + '</b>' + (text ? '<span>' + text + '</span>' : '') + '</div>'; }
	S.xEmpty = emptyBox;
	function tfmt(b) { return function (x) { if (b >= 86400) return F.dt(x, 'day'); if (b >= 21600) return F.dt(x, 'day') + ' ' + F.dt(x, 'time').slice(0, 2) + 'h'; return F.dt(x, 'time'); }; }
	S.xTfmt = tfmt;
	function beh(k) { return (S.BEH && S.BEH[k]) || { l: k, i: 'alert', c: '#64748b', g: 'noise' }; }
	function delta(x, badUp) {
		var dl = +x.delta || 0;
		if (!dl) return '<span class="wpbl-x-delta is-flat">= 0%</span>';
		var bad = badUp ? dl > 0 : dl < 0;
		return '<span class="wpbl-x-delta ' + (bad ? 'is-bad' : 'is-good') + '">' + (dl > 0 ? '▲ +' : '▼ ') + F.num(dl) + '%</span>';
	}
	S.xDelta = delta;

	function gauge(level, size) {
		size = size || 132;
		var r = size / 2 - 10, c = Math.PI * r, v = Math.max(1, Math.min(5, level)), p = (v - 0.5) / 5;
		var col = LV[v].c;
		return '<svg class="wpbl-x-gauge" viewBox="0 0 ' + size + ' ' + (size / 2 + 12) + '" width="' + size + '" height="' + (size / 2 + 12) + '"><path d="M10,' + (size / 2) + ' A' + r + ',' + r + ' 0 0 1 ' + (size - 10) + ',' + (size / 2) + '" fill="none" stroke="#eef1f6" stroke-width="12" stroke-linecap="round"/>' +
			'<path d="M10,' + (size / 2) + ' A' + r + ',' + r + ' 0 0 1 ' + (size - 10) + ',' + (size / 2) + '" fill="none" stroke="' + col + '" stroke-width="12" stroke-linecap="round" stroke-dasharray="' + (c * p).toFixed(1) + ' ' + c.toFixed(1) + '" class="wpbl-x-gauge-fg"/>' +
			'<text x="' + size / 2 + '" y="' + (size / 2 - 4) + '" text-anchor="middle" font-size="26" font-weight="800" fill="' + col + '">' + v + '</text><text x="' + size / 2 + '" y="' + (size / 2 + 10) + '" text-anchor="middle" font-size="9" fill="#64748b">/ 5</text></svg>';
	}
	S.xGauge = gauge;

	/* ================= Threat control: intelligence panels ================= */
	S.hook('threats:render', function (b) {
		var box = b.querySelector('[data-intel]');
		if (!box) return;
		ti.box = box;
		if (ti.data) render(ti.data); else box.innerHTML = '<div class="wpbl-skeleton"><i></i><i></i></div>';
		load();
		if (!ti.timer) ti.timer = S.poll(function () { if (S.current() === 'threats' && ti.box && d.body.contains(ti.box)) live(); }, 30000);
	});
	function load() {
		get('threat_intel', { days: ti.days }).then(function (r) { ti.data = r; render(r); }).catch(function () {});
	}
	function live() {
		get('threat_intel', { days: ti.days }).then(function (r) {
			ti.data = r;
			var lv = ti.box.querySelector('[data-xlevel]');
			if (lv) lv.outerHTML = levelCard(r.level); else render(r);
		}).catch(function () {});
	}

	function levelCard(L) {
		var m = LV[L.level] || LV[1], max = Math.max.apply(null, L.per_min.concat([1]));
		var kinds = Object.keys(L.kinds || {});
		return '<div class="wpbl-x-level lv-' + L.level + '" data-xlevel style="--c:' + m.c + '">' +
			'<div class="wpbl-x-level-g">' + gauge(L.level) + '<b>' + esc(m.l) + '</b></div>' +
			'<div class="wpbl-x-level-m"><div class="wpbl-x-level-h"><span class="wpbl-x-pulse"></span>' + T('Nivel de ataque ahora') + '<small>' + T('últimos 15 minutos · se actualiza solo') + '</small></div>' +
			'<p>' + esc(m.d) + ' ' + (L.usual ? T('Ahora') + ' <b>' + F.num(L.now) + '</b> ' + T('peticiones hostiles; lo normal en 15 minutos es') + ' <b>' + F.num(L.usual, 1) + '</b>' + (L.ratio > 1.2 ? ' (<b>×' + F.num(L.ratio, 1) + '</b>)' : '') + '.' : T('Ahora') + ' <b>' + F.num(L.now) + '</b> ' + T('peticiones hostiles.')) + '</p>' +
			'<div class="wpbl-x-minbars">' + L.per_min.map(function (v, i) { return '<i' + (v ? '' : ' class="is-zero"') + ' style="height:' + Math.max(4, v / max * 100) + '%" title="' + (14 - i ? T('hace') + ' ' + (14 - i) + ' min' : T('ahora')) + ': ' + v + '"></i>'; }).join('') + '</div>' +
			'<div class="wpbl-x-level-k"><span>' + ic('globe') + '<b>' + F.num(L.ips) + '</b> ' + T('IPs') + '</span><span>' + ic('ban') + '<b>' + F.num(L.stopped) + '</b> ' + T('frenadas') + '</span>' + (kinds.length ? '<span>' + ic(beh(kinds[0]).i) + esc(beh(kinds[0]).l) + '</span>' : '') + (L.mode !== 'protect' ? '<span class="is-warn">' + ic('eye') + T('Modo monitor: no se bloquea') + '</span>' : '') + '</div></div>' +
			'<div class="wpbl-x-level-top"><div class="wpbl-x-mini-h">' + T('Quién ataca ahora') + '</div>' + (L.top.length ? L.top.slice(0, 4).map(function (t) { return '<div class="wpbl-x-top-row"><span class="wpbl-flag">' + F.flag(t.country) + '</span><code>' + esc(t.ip) + '</code><b>' + F.num(t.n) + '</b>' + (t.listed === 'block' ? '<span class="wpbl-badge crit">' + T('Bloqueada') + '</span>' : '') + '</div>'; }).join('') : '<div class="wpbl-x-top-row"><span class="wpbl-help">' + T('Nadie en este momento.') + '</span></div>') + '</div></div>';
	}

	function render(r) {
		var box = ti.box;
		if (!box) return;
		var c = r.compare, h = '';
		h += '<h3 class="wpbl-section-title">' + ic('activity') + T('Inteligencia de amenazas') + ' <small>' + T('qué está pasando, de dónde viene y cómo evoluciona') + '</small></h3>';
		h += sampleBand() + levelCard(r.level);
		/* Comparison */
		h += '<div class="wpbl-dx-panel wpbl-mt"><div class="wpbl-dx-ph"><div><h3>' + T('Comparación con el periodo anterior') + '</h3><span>' + T('cada cifra frente a los') + ' ' + esc(DAYS[r.days]) + ' ' + T('anteriores') + '</span></div>' + H.seg('tidays', [['1', T('24 h')], ['7', T('7 días')], ['30', T('30 días')]], String(r.days)) + '</div><div class="wpbl-x-cmp">' +
			CMP.map(function (k) { var x = c[k[0]] || { cur: 0, prev: 0, delta: 0 }; return '<div class="wpbl-x-cmp-i"><span class="wpbl-x-cmp-ico">' + ic(k[2]) + '</span><div><span>' + esc(k[1]) + '</span><b>' + F.num(x.cur) + '</b><small>' + delta(x, k[3]) + ' <em>' + T('antes') + ' ' + F.num(x.prev) + '</em></small></div></div>'; }).join('') + '</div></div>';
		/* Timeline + attack types */
		var types = r.types || [], tmax = types.length ? types[0].hits : 1;
		h += '<div class="wpbl-grid wpbl-g-3-2 wpbl-mt"><div class="wpbl-dx-panel"><div class="wpbl-dx-ph"><div><h3>' + T('Tráfico hostil y frenado') + '</h3><span>' + (r.timeline.bucket >= 86400 ? T('por día') : r.timeline.bucket >= 21600 ? T('cada 6 horas') : T('por hora')) + '</span></div><div class="wpbl-legend"><span><i style="background:#fca5a5"></i>' + T('Hostil') + '</span><span><i style="background:#16a34a"></i>' + T('Frenado') + '</span></div></div><div data-xtl></div></div>' +
			'<div class="wpbl-dx-panel"><div class="wpbl-dx-ph"><div><h3>' + T('Qué intentan hacer') + '</h3><span>' + T('cada petición hostil, clasificada') + '</span></div></div>' +
			(types.length ? '<div class="wpbl-dx-targets">' + types.slice(0, 6).map(function (t) { var m = beh(t.key); return '<div class="wpbl-dx-target" style="--c:' + m.c + '" title="' + esc(t.paths.join('\n')) + '"><span class="wpbl-dx-rank">' + ic(m.i) + '</span><div class="wpbl-dx-target-m"><div class="wpbl-dx-target-top"><span>' + esc(m.l) + '</span><b>' + F.num(t.hits) + '</b></div><div class="wpbl-dx-target-bar"><i style="width:' + Math.max(2, t.hits / tmax * 100) + '%;background:' + m.c + '"></i></div><small class="wpbl-x-sub">' + (t.stopped ? F.num(t.stopped) + ' ' + T('frenadas') + ' · ' : '') + esc(t.paths.slice(0, 2).join(' · ')) + '</small></div></div>'; }).join('') + '</div>' : '<div class="wpbl-dx-empty" style="border:0">' + ic('shieldCheck') + '<h3>' + T('Sin ataques en este periodo') + '</h3></div>') + '</div></div>';
		/* Origin */
		var cc = r.countries || [], cmax = cc.length ? cc[0].hits : 1, nets = r.networks || [];
		h += '<div class="wpbl-grid wpbl-g3 wpbl-mt"><div class="wpbl-dx-panel"><div class="wpbl-dx-ph"><div><h3>' + T('Desde dónde atacan') + '</h3><span>' + T('países por peticiones hostiles') + '</span></div></div>' +
			(cc.length ? '<div class="wpbl-x-cc">' + cc.slice(0, 8).map(function (x) { return '<div class="wpbl-x-cc-row" data-ins-type="country" data-ins-value="' + esc(x.country) + '"><span class="wpbl-flag">' + F.flag(x.country) + '</span><span class="wpbl-x-cc-n">' + esc(F.country(x.country)) + '<small>' + F.num(x.ips) + ' IPs</small></span><span class="wpbl-x-cc-bar"><i style="width:' + Math.max(3, x.hits / cmax * 100) + '%"></i></span><b>' + F.compact(x.hits) + '</b></div>'; }).join('') + '</div>' : emptyBox('globe', T('Sin datos de país todavía'), T('Llegan con las cabeceras de Cloudflare o con una base de geolocalización (Ajustes).'))) + '</div>' +
			'<div class="wpbl-dx-panel"><div class="wpbl-dx-ph"><div><h3>' + T('Proveedores de los atacantes') + '</h3><span>' + T('redes (ASN) con más IPs hostiles') + '</span></div></div>' +
			(nets.length ? '<div class="wpbl-x-nets">' + nets.slice(0, 7).map(function (n) { return '<div class="wpbl-x-net"><span class="wpbl-x-net-ico' + (+n.dc ? ' is-dc' : '') + '">' + ic(+n.dc ? 'db' : 'net') + '</span><div><b title="' + esc(n.asn) + '">' + esc(n.asn) + '</b><small>' + F.num(n.ips) + ' IPs · ' + F.compact(n.hits) + ' ' + T('peticiones') + (+n.dc ? ' · ' + T('datacenter') : '') + '</small></div><span class="wpbl-x-net-r">' + H.risk(n.risk) + '</span></div>'; }).join('') + '</div>' : emptyBox('net', T('Sin datos de proveedor todavía'), T('Activa «Detectar IPs de datacenter» o sube una base ASN en Ajustes.'))) + '</div>' +
			'<div class="wpbl-dx-panel"><div class="wpbl-dx-ph"><div><h3>' + T('Cuándo atacan') + '</h3><span>' + T('día de la semana y hora (hora local)') + '</span></div></div><div data-xheat></div></div></div>';
		/* Campaigns */
		var cp = r.campaigns;
		if (cp && cp.totals) {
			var tt = cp.totals;
			h += '<div class="wpbl-x-camp wpbl-mt"><div class="wpbl-x-camp-ico">' + ic('users') + '</div><div class="wpbl-x-camp-m"><b>' + T('Detección de bots coordinados') + '</b><p>' + (tt.campaigns ? F.num(tt.campaigns) + ' ' + (tt.campaigns === 1 ? T('campaña coordinada') : T('campañas coordinadas')) + ' · ' + F.num(tt.ips) + ' ' + T('IPs que actúan juntas') + ' · ' + F.num(tt.open || 0) + ' ' + T('aún sin bloquear') + '.' : T('No hay grupos de IPs actuando de forma coordinada en este periodo.')) + '</p>' +
				(cp.top && cp.top.length ? '<div class="wpbl-x-camp-list">' + cp.top.map(function (k) { var bk = Object.keys(k.behaviour || {})[0]; return '<span>' + ic(bk ? beh(bk).i : 'target') + esc(bk ? beh(bk).l : '#' + k.id) + ' · ' + F.num(k.ips) + ' IPs</span>'; }).join('') + '</div>' : '') + '</div><button class="wpbl-btn" data-gointel>' + T('Ver campañas') + ' →</button></div>';
		}
		box.innerHTML = h;
		C.bars(box.querySelector('[data-xtl]'), { labels: r.timeline.t, height: 330, series: [{ name: T('Hostil'), color: '#fca5a5', data: r.timeline.hostile }, { name: T('Frenado'), color: '#16a34a', data: r.timeline.stopped }], xFmt: tfmt(r.timeline.bucket) });
		var data = []; for (var i = 0; i < 7; i++) data.push(new Array(24).fill(0));
		(r.heat || []).forEach(function (x) { if (data[+x.d]) data[+x.d][+x.h] = +x.n; });
		C.heat(box.querySelector('[data-xheat]'), { rows: [T('Lun'), T('Mar'), T('Mié'), T('Jue'), T('Vie'), T('Sáb'), T('Dom')], data: data, color: [220, 38, 38], valueLabel: T('Peticiones hostiles') });
		if (!box._b) {
			box._b = 1;
			S.bindSeg(box, 'tidays', function (v) { ti.days = +v; load(); });
			S.on(box, 'click', '[data-gointel]', function () { S.go('dossier'); setTimeout(function () { var x = d.querySelector('[data-view="dossier"] [data-intel], [data-view="dossier"] .wpbl-intel'); if (x) x.scrollIntoView({ behavior: 'smooth' }); }, 400); });
			S.on(box, 'click', '[data-ins-type]', function (e, el) { if (S.insight) S.insight(el.dataset.insType, el.dataset.insValue); });
		}
	}

	/* ================= Live traffic: pulse ================= */
	var pl = { box: null, paused: false, data: null };
	S.hook('traffic:init', function (sec, box) {
		pl.box = box;
		box.innerHTML = '<div class="wpbl-x-pulse-card"><div class="wpbl-skeleton"><i></i></div></div>';
		pulse();
		S.poll(function () { if (!pl.paused && S.current() === 'traffic') pulse(); }, 10000);
	});
	S.hook('traffic:pause', function (p) { pl.paused = p; var b = pl.box && pl.box.querySelector('[data-xlive]'); if (b) b.classList.toggle('is-paused', p); });
	function pulse() {
		get('traffic_pulse').then(function (r) { pl.data = r; drawPulse(r); }).catch(function () {});
	}
	function drawPulse(r) {
		var t = r.timeline, o = r.online, sum = function (a) { return a.reduce(function (x, y) { return x + y; }, 0); };
		var hostile = sum(t.hostile), stopped = sum(t.stopped), total = sum(t.total);
		var kp = function (icn, tone, label, val, sub) { return '<div class="wpbl-x-pk tone-' + tone + '"><span>' + ic(icn) + '</span><div><small>' + label + '</small><b>' + val + '</b>' + (sub ? '<em>' + sub + '</em>' : '') + '</div></div>'; };
		var lab = []; for (var i = 29; i >= 0; i--) lab.push(r.now - i * 60);
		var maxP = r.paths.length ? +r.paths[0].n : 1;
		pl.box.innerHTML = sampleBand() + '<div class="wpbl-x-pulse-card"><div class="wpbl-x-pulse-h"><div class="wpbl-x-live' + (pl.paused ? ' is-paused' : '') + '" data-xlive><i></i>' + T('En directo') + '</div><span>' + T('últimos 30 minutos · se actualiza cada 10 segundos') + '</span></div>' +
			'<div class="wpbl-x-pks">' + kp('activity', 'blue', T('Peticiones por minuto'), F.num(r.rpm, 1), F.num(total) + ' ' + T('en 30 min')) + kp('user', 'green', T('Personas en la web'), F.num(o.humans), T('últimos 5 minutos')) + kp('bot', 'amber', T('Bots en la web'), F.num(o.bots), o.danger ? F.num(o.danger) + ' ' + T('peligrosos') : T('ninguno peligroso')) +
			kp('alert', 'red', T('Hostiles'), F.num(hostile), total ? Math.round(hostile / total * 100) + '% ' + T('del tráfico') : '—') + kp('ban', 'violet', T('Frenadas'), F.num(stopped), r.mode === 'protect' ? T('modo Protección') : T('modo monitor: 0 reales')) + '</div>' +
			'<div class="wpbl-x-pulse-b"><div class="wpbl-x-pulse-chart" data-xpc></div><div class="wpbl-x-pulse-side"><div class="wpbl-x-mini-h">' + T('Lo más pedido ahora') + '</div>' +
			(r.paths.length ? r.paths.slice(0, 5).map(function (p) { return '<div class="wpbl-x-pp" data-ins-type="path" data-ins-value="' + esc(p.path) + '"><span class="wpbl-x-pp-bar" style="width:' + Math.max(4, p.n / maxP * 100) + '%"></span><code>' + esc(p.path) + '</code><b>' + F.num(p.n) + '</b></div>'; }).join('') : '<p class="wpbl-help">' + T('Sin visitas en los últimos 5 minutos.') + '</p>') +
			(r.countries.length ? '<div class="wpbl-x-ccs">' + r.countries.slice(0, 6).map(function (c) { return '<span title="' + esc(F.country(c.country)) + '">' + F.flag(c.country) + ' <b>' + F.num(c.n) + '</b></span>'; }).join('') + '</div>' : '') + '</div></div></div>';
		C.bars(pl.box.querySelector('[data-xpc]'), { labels: lab, stacked: true, height: 150, series: [{ name: T('Personas'), color: '#00b894', data: t.humans }, { name: T('Bots'), color: '#f59e0b', data: t.bots.map(function (v, i) { return Math.max(0, v - t.hostile[i]); }) }, { name: T('Hostiles'), color: '#ef4444', data: t.hostile }], xFmt: function (x) { return F.dt(x, 'time'); } });
		if (!pl.box._b) { pl.box._b = 1; S.on(pl.box, 'click', '[data-ins-type]', function (e, el) { if (S.insight) S.insight(el.dataset.insType, el.dataset.insValue); }); }
	}
	})(window, document);
