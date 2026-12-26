/* Server monitor views */
(function (w, d) {
	'use strict';
	var T = w.wpblT;
	var S = w.WPBL, F = S.F, H = S.H, C = w.WPBLCharts, esc = S.esc, ic = S.icon, D = S.D;
	var USED = '#257de0', CACHE = '#00b894', OTHER = '#6a4ce2';

	function bar(st) {
		var el = d.getElementById('wpbl-bar-right');
		el.innerHTML = '<span class="wpbl-pill live is-' + esc(st ? st.level : 'unknown') + '"><i></i>' + esc(st ? st.label : '—') + '</span><button class="wpbl-btn sm" data-collect>' + ic('refresh') + (T('Tomar muestra') + '</button>');
		el.querySelector('[data-collect]').onclick = function (e) {
			S.busy(e.currentTarget, 1);
			S.api('server_collect').then(function (r) { render(r); S.toast(T('Muestra guardada')); });
		};
	}
	function cap(title, icon, pct, value, total, parts, figs, marks, note) {
		return '<div class="wpbl-card wpbl-cap"><div class="wpbl-cap-top"><span class="wpbl-cap-icon">' + ic(icon) + '</span><div class="wpbl-grow"><div class="wpbl-cap-title">' + esc(title) + '</div><div class="wpbl-cap-value">' + (pct == null ? '—' : F.num(pct, 1) + '<small>%</small>') + '</div></div><div class="wpbl-right wpbl-small wpbl-muted" style="text-align:right">' + value + '<br>' + T('de') + ' ' + total + '</div></div>' + parts + '<div class="wpbl-cap-figs">' + figs.map(function (f) { return '<div><small>' + esc(f[0]) + '</small><b>' + f[1] + '</b></div>'; }).join('') + '</div>' + (note ? '<div class="wpbl-help">' + note + '</div>' : '') + '</div>';
	}

	/* ===== OVERVIEW ===== */
	var ovSec = null;
	S.route('overview', {
		init: function (sec) {
			ovSec = sec;
			sec.innerHTML = '<div data-body><div class="wpbl-skeleton"><i></i><i></i></div></div>';
			load();
			var s = +D.server.liveRefresh || 0;
			if (s) S.poll(function () { if (S.current() === 'overview') load(); }, s * 1000);
		},
		show: function () { load(); }
	});
	function load() { S.api('server_snapshot', {}, { silent: true }).then(render).catch(function (e) { ovSec.querySelector('[data-body]').innerHTML = H.callout('critical', T('Error'), esc(e.message)); }); }
	function render(r) {
		bar(r.status);
		if (!ovSec) return;
		var b = ovSec.querySelector('[data-body]');
		if (!r.memory) { b.innerHTML = H.empty(T('Sin datos todavía'), T('Pulsa "Tomar muestra" arriba.'), 'gauge'); return; }
		var m = r.memory, c = r.cpu, k = r.disk, q = r.mysql, o = r.opcache, t = r.thresholds, av = r.avail || {};
		var NA = '<span class="wpbl-muted" title="' + T('Este hosting no expone este dato') + '">' + T('No disponible') + '</span>';
		var na = function (v, fn) { return v == null ? NA : fn(v); };
		var lvl = r.status.level;
		var h = '<div class="wpbl-hero is-' + lvl + '"><span class="wpbl-hero-icon">' + ic(lvl === 'ok' ? 'check' : 'alert') + '</span><div><h2>' + (lvl === 'ok' ? T('Todo funciona con holgura') : lvl === 'warning' ? T('Algunos recursos están altos') : T('Recursos al límite')) + ('</h2><p>' + T('Última muestra') + ' ') + esc(r.collected) + (' ' + T('· cada') + ' ') + r.interval + (' ' + T('min ·') + ' ') + esc(r.meta.server || '') + (' ' + T('· PHP') + ' ') + esc(r.php.version) + '</p></div><div class="wpbl-right">' + (r.status.issues || []).map(function (i) { return '<span class="wpbl-pill is-' + i[1] + '"><i></i>' + esc(i[2]) + '</span>'; }).join('') + '</div></div>';
		h += '<div class="wpbl-grid wpbl-g3">';
		var sys = m.system;
		h += cap(m.label + (' ' + T('(usada vs disponible)')), 'mem', m.pct, F.bytes(m.used), F.bytes(m.total),
			H.meter(m.source === 'system' ? [{ value: sys.used, color: USED, label: T('En uso') }, { value: Math.min(sys.cached, sys.available), color: CACHE, label: T('Caché (liberable)') }] : [{ value: m.used, color: USED }], m.total, [{ pct: t.memory_warning }, { pct: t.memory_critical, crit: 1 }]) +
			(m.source === 'system' ? '<div class="wpbl-meter-legend"><span><i style="background:' + USED + ('"></i>' + T('En uso') + '</span><span><i style="background:') + CACHE + ('"></i>' + T('Caché liberable') + '</span></div>') : ''),
			[[T('Disponible'), F.bytes(m.free)], [T('Swap usada'), m.swap.total ? F.bytes(m.swap.used) + ' / ' + F.bytes(m.swap.total) : T('Sin swap')], [T('PHP (petición)'), F.bytes(m.php.peak) + ' / ' + (m.php.limit ? F.bytes(m.php.limit) : '∞')]]);
		h += cap('CPU', 'cpu', c.pct, c.load[0] == null ? T('carga no disponible') : F.num(c.load[0], 2) + ' ' + T('carga'), c.cores + (' ' + T('núcleos')),
			(c.pct == null ? '' : H.meter([{ value: c.pct || 0, color: USED }], 100)) + (c.per_core == null ? '' : H.meter([{ value: c.per_core, color: OTHER }], Math.max(t.load_critical, c.per_core), [{ pct: t.load_warning / Math.max(t.load_critical, c.per_core) * 100 }])),
			[[T('Carga 1/5/15'), c.load[0] == null ? NA : c.load.map(function (x) { return F.num(x, 2); }).join(' · ')], [T('Por núcleo'), na(c.per_core, function (v) { return F.num(v, 2); })], [T('Procesos'), c.procs[1] == null ? NA : c.procs[0] + ' / ' + c.procs[1]]],
			null, (c.model ? esc(c.model) + ' · ' : '') + (c.uptime ? T('encendido') + ' ' + F.dur(c.uptime) : '') + (c.avg_pct != null ? (' ' + T('· media del intervalo') + ' ') + F.pct(c.avg_pct) : ''));
		h += cap(T('Disco'), 'disk', k.pct, k.pct == null ? NA : F.bytes(k.used), k.pct == null ? '—' : F.bytes(k.total), k.pct == null ? '' : H.meter([{ value: k.used, color: USED }], k.total, [{ pct: t.disk_warning }, { pct: t.disk_critical, crit: 1 }]),
			[[T('Libre'), k.pct == null ? NA : F.bytes(k.free)], [T('Base de datos'), F.bytes(q.size)], [T('Libre %'), na(k.pct, function (v) { return F.pct(100 - v); })]], null, '<span class="wpbl-forecast"></span>');
		h += cap(T('Conexiones MySQL'), 'db', q.max ? q.connections / q.max * 100 : null, q.connections == null ? NA : F.num(q.connections) + ' ' + T('abiertas'), q.max == null ? '—' : F.num(q.max) + (' ' + T('máx.')),
			q.max ? H.meter([{ value: q.connections, color: USED }, { value: Math.max(0, q.max_used - q.connections), color: '#c7d2fe', label: T('Pico histórico') }], q.max) : '',
			[[T('Pico histórico'), na(q.max_used, F.num)], [T('Ejecutando'), na(q.running, F.num)], [T('Consultas/s'), na(q.qps, function (v) { return F.num(v, 1); })]], null, esc(q.version) + (q.slow != null ? ' · ' + F.num(q.slow) + ' ' + T('lentas') : ''));
		h += cap(T('Buffer pool InnoDB'), 'layers', q.pool_total ? q.pool_used / q.pool_total * 100 : null, q.pool_total == null ? NA : F.bytes(q.pool_used), q.pool_total == null ? '—' : F.bytes(q.pool_total), q.pool_total ? H.meter([{ value: q.pool_used, color: USED }], q.pool_total) : '',
			[[T('Acierto caché'), q.pool_hit != null ? F.pct(q.pool_hit, 2) : NA], [T('Tablas tmp en disco'), na(q.tmp_disk, F.compact)], [T('Conex. fallidas'), na(q.aborted, F.compact)]]);
		h += o ? cap(T('OPcache'), 'zap', o.total ? (o.used + o.wasted) / o.total * 100 : null, F.bytes(o.used + o.wasted), F.bytes(o.total),
			H.meter([{ value: o.used, color: USED }, { value: o.wasted, color: '#f47230', label: T('Desperdiciada') }], o.total),
			[[T('Aciertos'), o.hit != null ? F.pct(o.hit, 1) : '—'], [T('Scripts'), F.num(o.scripts) + ' / ' + F.num(o.max_keys)], [T('Reinicios'), F.num(o.restarts)]])
			: '<div class="wpbl-card wpbl-cap">' + H.callout('warning', T('OPcache desactivado'), T('Pídele a tu hosting que lo active: reduce mucho la CPU de PHP.')) + '</div>';
		h += ('</div><div class="wpbl-grid wpbl-g2 wpbl-mt"><div class="wpbl-card"><div class="wpbl-card-head"><h3>' + T('Memoria en detalle') + '</h3></div><div class="wpbl-card-body">') + H.kv([
			[T('Fuente principal'), m.label], [T('RAM total del sistema'), F.bytes(sys.total)], [T('En uso (sin caché)'), F.bytes(sys.used)], [T('Disponible'), F.bytes(sys.available)], [T('Caché + buffers'), F.bytes(sys.cached)], [T('Libre real'), F.bytes(sys.free)],
			m.cgroup.limit ? [T('Contenedor: uso / límite'), F.bytes(m.cgroup.usage) + ' / ' + F.bytes(m.cgroup.limit)] : null,
			[T('Swap'), m.swap.total ? F.bytes(m.swap.used) + ' / ' + F.bytes(m.swap.total) : T('Sin swap')],
			[T('PHP memory_limit'), m.php.limit ? F.bytes(m.php.limit) : T('Ilimitado')], [T('WP_MEMORY_LIMIT / MAX'), F.bytes(m.php.wp_limit) + ' / ' + F.bytes(m.php.wp_max)], [T('Pico de esta petición PHP'), F.bytes(m.php.peak)]
		]) + ('</div></div><div class="wpbl-card"><div class="wpbl-card-head"><h3>' + T('Red y umbrales') + '</h3></div><div class="wpbl-card-body">') + H.kv([
			[T('Red entrante'), na(r.net.rx, F.rate), 1], [T('Red saliente'), na(r.net.tx, F.rate), 1],
			[T('Memoria: aviso / crítico'), t.memory_warning + '% / ' + t.memory_critical + '%'], [T('Carga por núcleo: aviso / crítico'), t.load_warning + ' / ' + t.load_critical], [T('Disco: aviso / crítico'), t.disk_warning + '% / ' + t.disk_critical + '%'],
			[T('PHP max_execution_time'), r.php.max_exec + ' s'], ['SAPI', r.php.sapi], [T('MySQL encendido'), na(q.uptime, F.dur), 1]
		]) + '</div></div></div>';
		var AVL = { memory: T('Memoria del sistema'), cpu: T('Uso de CPU'), load: T('Carga media'), disk: T('Disco'), mysql: T('Estado de MySQL'), innodb: T('Buffer pool InnoDB'), opcache: 'OPcache', net: T('Tráfico de red'), procs: T('Procesos del servidor'), swap: T('Swap'), cgroup: T('Límite del contenedor') };
		var avKeys = Object.keys(AVL).filter(function (x) { return av[x]; });
		var okN = avKeys.filter(function (x) { return av[x].ok; }).length;
		h += '<div class="wpbl-grid wpbl-g2 wpbl-mt"><div class="wpbl-card"><div class="wpbl-card-head"><h3>' + T('Qué puede medir este servidor') + '</h3><span class="wpbl-sub">' + okN + ' ' + T('de') + ' ' + avKeys.length + ' ' + T('disponibles') + '</span></div><div class="wpbl-card-body">' +
			'<p class="wpbl-help">' + T('En hostings compartidos algunos datos están ocultos. Se muestran como "No disponible", nunca como cero.') + '</p><div class="wpbl-stack wpbl-mt">' +
			avKeys.map(function (x) { var a = av[x]; return '<div class="wpbl-row between"><span>' + esc(AVL[x]) + '</span>' + (a.ok ? '<span class="wpbl-badge ok">' + ic('check') + T('Disponible') + '</span>' : '<span class="wpbl-badge outline" title="' + esc(a.why) + '">' + T('No disponible') + '</span>') + '</div>' + (a.ok ? '' : '<div class="wpbl-help" style="margin-top:-4px">' + esc(a.why) + '</div>'); }).join('') + '</div></div></div>' +
			'<div class="wpbl-card" data-procs><div class="wpbl-card-head"><h3>' + T('Qué está consumiendo ahora') + '</h3><button type="button" class="wpbl-btn sm" data-procbtn>' + ic('activity') + T('Analizar procesos') + '</button></div><div class="wpbl-card-body" data-procbody><p class="wpbl-help">' + T('Mide durante medio segundo qué programas (PHP, MySQL, servidor web…) usan más CPU y memoria, y qué consultas MySQL están en marcha.') + '</p></div></div></div>';
		b.innerHTML = h;
		var pb = b.querySelector('[data-procbtn]');
		if (pb) pb.onclick = function () { procs(b.querySelector('[data-procbody]'), pb); };
		S.api('server_history', { range: '7d' }, { silent: true }).then(function (hh) {
			var f = hh.forecast.disk, el = b.querySelector('.wpbl-forecast');
			if (el && f) el.textContent = f.per_day > 0 ? (T('Crece') + ' ') + F.bytes(f.per_day) + '/' + T('día') + ' · ' + T('lleno en') + ' ~' + F.num(f.days_to_full) + (' ' + T('días')) : T('Sin crecimiento apreciable');
		});
	}

	function procs(box, btn) {
		S.busy(btn, 1);
		S.api('server_procs').then(function (r) {
			S.busy(btn, 0);
			var p = r.procs, q = r.queries, h = '';
			if (!p) h += H.callout('info', T('Procesos no disponibles'), T('Tu hosting no deja ver los procesos del servidor (es normal en hosting compartido).'));
			else {
				var maxR = Math.max.apply(null, p.list.map(function (x) { return x.rss; }).concat([1]));
				h += '<div class="wpbl-table-wrap"><table class="wpbl-table compact"><thead><tr><th>' + T('Programa') + '</th><th class="r">' + T('Procesos') + '</th><th class="r">CPU</th><th class="r">' + T('Memoria') + '</th><th style="width:30%"></th></tr></thead><tbody>' +
					p.list.map(function (x) { return '<tr><td class="mono">' + esc(x.name) + '</td><td class="r">' + F.num(x.procs) + '</td><td class="r">' + (p.measured ? F.pct(x.cpu, 1) : '—') + '</td><td class="r">' + F.bytes(x.rss) + '</td><td>' + H.meter([{ value: x.rss, color: USED }], maxR) + '</td></tr>'; }).join('') + '</tbody></table></div>' +
					'<p class="wpbl-help wpbl-mt">' + F.num(p.visible) + ' ' + T('procesos visibles. La CPU es el porcentaje de toda la máquina medido durante 0,4 s. Si tu hosting solo te deja ver tus procesos, la lista se limita a ellos.') + '</p>';
			}
			if (q === null) h += '<p class="wpbl-help wpbl-mt">' + T('Consultas MySQL en curso: tu usuario no tiene permiso para verlas.') + '</p>';
			else if (q.length) h += '<div class="wpbl-label wpbl-mt">' + T('Consultas MySQL en curso') + '</div><div class="wpbl-table-wrap"><table class="wpbl-table compact"><tbody>' + q.map(function (x) { return '<tr><td class="r wpbl-nowrap">' + F.num(x.time) + ' s</td><td class="wpbl-small wpbl-muted">' + esc(x.state) + '</td><td class="mono wpbl-small" style="word-break:break-all">' + esc(x.sql) + '</td></tr>'; }).join('') + '</tbody></table></div>';
			else h += '<p class="wpbl-help wpbl-mt">' + T('No hay consultas MySQL lentas en marcha ahora mismo.') + '</p>';
			box.innerHTML = h;
		}).catch(function () { S.busy(btn, 0); });
	}

	/* ===== HISTORY ===== */
	var hr = '24h';
	S.route('history', {
		init: function (sec) {
			sec.innerHTML = ('<div class="wpbl-head"><div><h2>' + T('Histórico y consumo') + '</h2><p>' + T('Cada gráfico tiene un solo eje; las líneas discontinuas marcan capacidad o umbrales.') + '</p></div>') + H.seg('r', [['6h', T('6 h')], ['24h', T('24 h')], ['7d', T('7 días')], ['30d', T('30 días')], ['90d', T('90 días')]], hr) + '</div><div data-b></div>';
			S.bindSeg(sec, 'r', function (v) { hr = v; hist(sec); });
			hist(sec);
		}
	});
	function compareBlock(c) {
		if (!c || !c.samples || !c.samples[1]) return '<div class="wpbl-help wpbl-mt">' + T('La comparativa con el periodo anterior aparecerá cuando haya datos suficientes.') + '</div>';
		var L = [['mem_pct', T('Memoria'), 'pct'], ['cpu_pct', 'CPU', 'pct'], ['load_core', T('Carga por núcleo'), 'n2'], ['disk_pct', T('Disco'), 'pct'], ['mysql_conn', T('Conexiones MySQL'), 'n0'], ['mysql_qps', T('Consultas MySQL/s'), 'n1'], ['net_rx', T('Red entrante'), 'rate'], ['net_tx', T('Red saliente'), 'rate']];
		var fm = function (v, k) { return v == null ? '—' : k === 'pct' ? F.pct(v, 1) : k === 'rate' ? F.rate(v) : F.num(v, k === 'n2' ? 2 : k === 'n1' ? 1 : 0); };
		var delta = function (a, b) {
			if (a == null || b == null || !b) return '<span class="wpbl-muted">—</span>';
			var d = (a - b) / Math.abs(b) * 100, up = d > 0;
			if (Math.abs(d) < 3) return '<span class="wpbl-badge outline">' + T('igual') + '</span>';
			return '<span class="wpbl-badge ' + (up ? 'warn' : 'ok') + '">' + (up ? '▲ +' : '▼ ') + F.num(d, 0) + '%</span>';
		};
		return '<div class="wpbl-card wpbl-mt"><div class="wpbl-card-head"><h3>' + T('Comparado con el periodo anterior') + '</h3><span class="wpbl-sub">' + T('mismo número de horas justo antes') + '</span></div><div class="wpbl-card-body tight"><div class="wpbl-table-wrap"><table class="wpbl-table compact"><thead><tr><th>' + T('Recurso') + '</th><th class="r">' + T('Media ahora') + '</th><th class="r">' + T('Media antes') + '</th><th class="r">' + T('Cambio') + '</th><th class="r">' + T('Pico ahora') + '</th><th class="r">' + T('Pico antes') + '</th></tr></thead><tbody>' +
			L.map(function (x) { var m = c.metrics[x[0]] || {}, cu = m.cur || {}, pv = m.prev || {}; if (!m.cur && !m.prev) return ''; return '<tr><td>' + x[1] + '</td><td class="r"><b>' + fm(cu.avg, x[2]) + '</b></td><td class="r">' + fm(pv.avg, x[2]) + '</td><td class="r">' + delta(cu.avg, pv.avg) + '</td><td class="r">' + fm(cu.max, x[2]) + '</td><td class="r">' + fm(pv.max, x[2]) + '</td></tr>'; }).join('') + '</tbody></table></div></div></div>';
	}
	function hist(sec) {
		var b = sec.querySelector('[data-b]');
		b.innerHTML = '<div class="wpbl-skeleton"><i></i><i></i></div>';
		S.api('server_history', { range: hr }).then(function (r) {
			var s = r.series, st = r.stats, th = (D.server.settings.thresholds || {});
			if (!s.t.length) { b.innerHTML = H.empty(T('Sin muestras en este periodo'), ''); return; }
			var xf = function (t, mode) { return F.dt(t, mode === 'axis' ? (hr === '6h' || hr === '24h' ? 'time' : 'day') : null, 0); };
			var stat = function (k, fm) { var x = st[k]; return x ? (T('media') + ' ') + fm(x.avg) + (' ' + T('· p95') + ' ') + fm(x.p95) + (' ' + T('· máx') + ' ') + fm(x.max) + (x.peak ? ' (' + F.dt(x.peak, null, 0) + ')' : '') : ''; };
			var card = function (id, title, sub) { return '<div class="wpbl-card"><div class="wpbl-card-head"><h3>' + title + '</h3><span class="wpbl-sub">' + sub + '</span></div><div class="wpbl-card-body"><div class="wpbl-chart" data-c="' + id + '"></div></div></div>'; };
			var pc = function (v) { return F.pct(v, 1); };
			var f = r.forecast;
			b.innerHTML = '<div class="wpbl-grid wpbl-g4">' +
				['mem_pct', 'cpu_pct', 'load_core', 'disk_pct'].map(function (k, i) { var x = st[k]; return '<div class="wpbl-card wpbl-kpi"><div class="wpbl-kpi-label">' + [T('Memoria media'), T('CPU media'), T('Carga/núcleo media'), T('Disco')][i] + '</div><div class="wpbl-kpi-value">' + (x ? (k === 'load_core' ? F.num(x.avg, 2) : F.pct(x.avg)) : '—') + '</div><div class="wpbl-kpi-foot">' + (x ? T('pico') + ' ' + (k === 'load_core' ? F.num(x.max, 2) : F.pct(x.max)) : '') + (k === 'disk_pct' && f.disk ? ' · ' + (f.disk.per_day > 0 ? '+' + F.bytes(f.disk.per_day) + '/' + T('día') : T('estable')) : '') + '</div></div>'; }).join('') + '</div>' +
				compareBlock(r.compare) +
				'<div class="wpbl-grid wpbl-g2 wpbl-mt">' + card('mem', T('Memoria usada vs total'), stat('mem_pct', pc)) + card('cpu', T('Uso de CPU'), stat('cpu_pct', pc)) + card('load', T('Carga por núcleo'), stat('load_core', function (v) { return F.num(v, 2); })) + card('disk', T('Disco'), stat('disk_pct', pc)) + card('mysql', T('Conexiones MySQL vs máximo'), stat('mysql_conn', function (v) { return F.num(v, 0); })) + card('qps', T('Consultas MySQL por segundo'), stat('mysql_qps', function (v) { return F.num(v, 1); })) + card('netrx', T('Red entrante'), stat('net_rx', F.rate)) + card('nettx', T('Red saliente'), stat('net_tx', F.rate)) + '</div>' +
				('<div class="wpbl-card wpbl-mt"><div class="wpbl-card-head"><h3>' + T('Perfil por hora del día') + '</h3><span class="wpbl-sub">' + T('media de memoria % según la hora: ¿cuándo se consume más?') + '</span></div><div class="wpbl-card-body"><div class="wpbl-chart" data-c="prof"></div></div></div>');
			var q = function (id) { return b.querySelector('[data-c="' + id + '"]'); };
			var last = function (a) { for (var i = a.length - 1; i >= 0; i--) if (a[i] != null) return a[i]; return 0; };
			C.line(q('mem'), { x: s.t, xFmt: xf, height: 200, yFmt: function (v) { return F.bytes(v, 0); }, series: [{ name: T('Usada'), color: USED, data: s.mem_used, area: 1, fmt: F.bytes }], refs: [{ y: last(s.mem_total), label: (T('Total') + ' ') + F.bytes(last(s.mem_total)), color: '#64748b' }] });
			C.line(q('cpu'), { x: s.t, xFmt: xf, height: 200, yMax: 100, yFmt: function (v) { return F.num(v, 0) + '%'; }, series: [{ name: 'CPU', color: USED, data: s.cpu_pct, area: 1 }], emptyText: T('Disponible a partir de la siguiente muestra') });
			C.line(q('load'), { x: s.t, xFmt: xf, height: 200, yFmt: function (v) { return F.num(v, 2); }, series: [{ name: T('Carga/núcleo'), color: OTHER, data: s.load_core, area: 1 }], refs: [{ y: +th.load_warning || 2, label: T('Aviso'), color: '#b45309' }] });
			C.line(q('disk'), { x: s.t, xFmt: xf, height: 200, yMax: 100, yFmt: function (v) { return F.num(v, 0) + '%'; }, series: [{ name: T('Disco'), color: USED, data: s.disk_pct, area: 1 }], refs: [{ y: +th.disk_critical || 92, label: T('Crítico'), color: '#dc2626' }] });
			C.line(q('mysql'), { x: s.t, xFmt: xf, height: 200, series: [{ name: T('Conexiones'), color: USED, data: s.mysql_conn, area: 1 }], refs: [{ y: last(s.mysql_max), label: (T('Máximo') + ' ') + last(s.mysql_max), color: '#64748b' }] });
			C.line(q('qps'), { x: s.t, xFmt: xf, height: 200, series: [{ name: T('Consultas/s'), color: OTHER, data: s.mysql_qps, area: 1 }] });
			C.line(q('netrx'), { x: s.t, xFmt: xf, height: 180, yFmt: function (v) { return F.bytes(v, 0); }, series: [{ name: T('Entrada'), color: CACHE, data: s.net_rx, area: 1, fmt: F.rate }] });
			C.line(q('nettx'), { x: s.t, xFmt: xf, height: 180, yFmt: function (v) { return F.bytes(v, 0); }, series: [{ name: T('Salida'), color: '#f47230', data: s.net_tx, area: 1, fmt: F.rate }] });
			var hrs = []; for (var i = 0; i < 24; i++) hrs.push(i + 'h');
			C.bars(q('prof'), { labels: hrs, height: 180, series: [{ name: T('Memoria media %'), color: USED, data: r.profile.mem, fmt: pc }] });
		});
	}

	/* ===== DATABASE / WP ===== */
	S.route('database', {
		init: function (sec) {
			sec.innerHTML = ('<div class="wpbl-head"><div><h2>' + T('Base de datos y WordPress') + '</h2><p>' + T('Qué ocupa espacio y qué ralentiza la web.') + '</p></div><button class="wpbl-btn" data-f>') + ic('refresh') + (T('Recalcular') + '</button></div><div data-b><div class="wpbl-skeleton"><i></i></div></div>');
			var load = function (fresh) {
				S.api('server_details', { fresh: fresh ? 1 : 0 }).then(function (r) {
					var p = r.php, wp = r.wp, db = r.db;
					var h = r.tips.length ? '<div class="wpbl-stack">' + r.tips.map(function (t) { return H.callout(t.level === 'critical' ? 'critical' : t.level === 'warning' ? 'warning' : 'info', t.title, esc(t.text)); }).join('') + '</div>' : H.callout('ok', T('Sin recomendaciones'), T('Configuración en buen estado.'));
					h += ('<div class="wpbl-grid wpbl-g3 wpbl-mt"><div class="wpbl-card"><div class="wpbl-card-head"><h3>' + T('WordPress') + '</h3></div><div class="wpbl-card-body">') + H.kv([[T('Versión'), wp.version], [T('Tema'), wp.theme], [T('Plugins activos'), wp.plugins], [T('Usuarios'), F.num(wp.users)], [T('Caché de objetos'), wp.object_cache ? T('Sí') : T('No')], [T('Caché de página'), wp.page_cache ? T('Sí') : T('No')], [T('Opciones autocargadas'), F.bytes(wp.autoload)], [T('Transients (caducados)'), F.num(wp.transients) + ' (' + F.num(wp.expired) + ')'], [T('Revisiones'), F.num(wp.revisions)], [T('Borradores auto / papelera'), F.num(wp.autodrafts) + ' / ' + F.num(wp.trash)], [T('Comentarios spam'), F.num(wp.spam)], [T('Postmeta huérfanos'), F.num(wp.orphan_meta)], [T('Eventos cron (atrasados)'), F.num(wp.cron_events) + ' (' + F.num(wp.cron_overdue) + ')'], [T('Uploads'), F.bytes(wp.uploads_size) + ' · ' + F.num(wp.uploads_files) + ' ' + T('archivos') + (wp.uploads_partial ? (' ' + T('(parcial)')) : '')], ['WP_DEBUG', wp.debug ? T('Activo') : T('No')], [T('Zona horaria'), wp.timezone]]) + '</div></div>' +
						'<div class="wpbl-card"><div class="wpbl-card-head"><h3>PHP</h3></div><div class="wpbl-card-body">' + H.kv([[T('Versión'), p.version + ' (' + p.sapi + ')'], [T('Sistema'), p.os + ' ' + p.arch], ['memory_limit', p.memory_limit], ['max_execution_time', p.max_execution + ' s'], ['max_input_vars', p.max_input_vars], ['upload_max_filesize', p.upload_max], ['post_max_size', p.post_max], ['display_errors', p.display_errors ? T('On') : T('Off')], [T('Funciones deshabilitadas'), p.disabled_funcs]]) + '<div class="wpbl-row wpbl-gap-s wpbl-mt">' + Object.keys(p.extensions).map(function (e) { return '<span class="wpbl-badge ' + (p.extensions[e] ? 'ok' : 'outline') + '">' + esc(e) + '</span>'; }).join('') + '</div></div></div>' +
						('<div class="wpbl-card"><div class="wpbl-card-head"><h3>' + T('Opciones autocargadas más pesadas') + '</h3></div><div class="wpbl-card-body">') + H.bars(wp.autoload_top.map(function (a) { return { label: a.name, value: +a.size, display: F.bytes(a.size) }; })) + '</div></div></div>' +
						('<div class="wpbl-card wpbl-mt"><div class="wpbl-card-head"><h3>' + T('Tablas') + '</h3><span class="wpbl-sub">') + db.table_count + (' ' + T('tablas ·') + ' ') + F.bytes(db.total) + ' · ' + F.bytes(db.overhead) + (' ' + T('fragmentado') + '</span></div><div class="wpbl-card-body tight"><div class="wpbl-table-wrap"><table class="wpbl-table compact"><thead><tr><th>' + T('Tabla') + '</th><th>' + T('Motor') + '</th><th class="r">' + T('Filas') + '</th><th class="r">' + T('Datos') + '</th><th class="r">' + T('Índices') + '</th><th class="r">' + T('Fragmentado') + '</th><th style="width:30%">' + T('Peso') + '</th></tr></thead><tbody>') + db.tables.map(function (t) { var sz = +t.data + +t.idx; return '<tr><td class="mono">' + esc(t.name) + '</td><td>' + esc(t.engine) + '</td><td class="r">' + F.num(t.rows_n) + '</td><td class="r">' + F.bytes(t.data) + '</td><td class="r">' + F.bytes(t.idx) + '</td><td class="r">' + F.bytes(t.free) + '</td><td>' + H.meter([{ value: sz, color: USED }], db.total) + '</td></tr>'; }).join('') + '</tbody></table></div></div></div>';
					sec.querySelector('[data-b]').innerHTML = h;
				});
			};
			S.on(sec, 'click', '[data-f]', function () { load(1); });
			load(0);
		}
	});

	/* ===== ALERTS ===== */
	S.route('alerts', {
		init: function (sec) {
			S.api('server_alerts').then(function (r) {
				sec.innerHTML = ('<div class="wpbl-head"><div><h2>' + T('Alertas') + '</h2><p>' + T('Se generan cuando un recurso supera los umbrales de Ajustes.') + '</p></div></div><div class="wpbl-card">') + (r.alerts.length ? ('<table class="wpbl-table"><thead><tr><th>' + T('Fecha') + '</th><th>' + T('Nivel') + '</th><th>' + T('Recurso') + '</th><th>' + T('Mensaje') + '</th><th>' + T('Email') + '</th></tr></thead><tbody>') + r.alerts.map(function (a) { return '<tr><td class="wpbl-nowrap">' + esc(a.created_at) + '</td><td><span class="wpbl-badge ' + (a.level === 'critical' ? 'crit' : 'warn') + '">' + (a.level === 'critical' ? T('Crítico') : T('Aviso')) + '</span></td><td>' + esc(a.type) + '</td><td>' + esc(a.message) + '</td><td>' + (+a.notified ? T('Enviado') : '—') + '</td></tr>'; }).join('') + '</tbody></table>' : H.empty(T('Sin alertas'), T('Todo dentro de los umbrales.'), 'check')) + '</div>';
			});
		}
	});

	/* ===== SETTINGS ===== */
	S.route('settings', {
		init: function (sec) {
			var s = D.server.settings || {}, t = s.thresholds || {}, e = s.email || {};
			var n = function (name, label, val, step) { return '<div class="wpbl-field"><label>' + label + '</label><input class="wpbl-input" type="number" step="' + (step || 1) + '" name="' + name + '" value="' + esc(val) + '"></div>'; };
			var RES = [['memory', T('Memoria %'), 1], ['cpu', T('CPU %'), 1], ['load', T('Carga por núcleo'), 0.1], ['disk', T('Disco %'), 1], ['mysql', T('Conexiones MySQL %'), 1], ['swap', T('Swap %'), 1]];
			var tx = function (name, label, val) { return '<div class="wpbl-field"><label>' + label + '</label><input class="wpbl-input" name="' + name + '" value="' + esc(val || '') + '"></div>'; };
			sec.innerHTML = ('<div class="wpbl-head"><div><h2>' + T('Ajustes del monitor') + '</h2></div><button class="wpbl-btn primary" data-save>' + T('Guardar') + '</button></div><form class="wpbl-grid wpbl-g2" onsubmit="return false">') +
				('<div class="wpbl-card wpbl-card-body"><div class="wpbl-label">' + T('Umbrales de alerta por recurso') + '</div><p class="wpbl-help">' + T('Activa o desactiva cada recurso y elige a partir de qué valor avisa. Los recursos que tu hosting no expone se ignoran.') + '</p><div class="wpbl-table-wrap wpbl-mt"><table class="wpbl-table compact"><thead><tr><th>' + T('Recurso') + '</th><th>' + T('Alertar') + '</th><th>' + T('Aviso') + '</th><th>' + T('Crítico') + '</th></tr></thead><tbody>') +
				RES.map(function (x) { var on = t[x[0] + '_on'] == null ? 1 : +t[x[0] + '_on']; return '<tr><td>' + x[1] + '</td><td>' + H.toggle(x[0] + '_on', on) + '</td><td><input class="wpbl-input" style="max-width:110px" type="number" step="' + x[2] + '" name="' + x[0] + '_warning" value="' + esc(t[x[0] + '_warning']) + '"></td><td><input class="wpbl-input" style="max-width:110px" type="number" step="' + x[2] + '" name="' + x[0] + '_critical" value="' + esc(t[x[0] + '_critical']) + '"></td></tr>'; }).join('') + '</tbody></table></div>' +
				('<div class="wpbl-label wpbl-mt-l">' + T('Recogida de datos') + '</div><div class="wpbl-form wpbl-form-2 wpbl-mt"><div class="wpbl-field"><label>' + T('Intervalo') + '</label><select class="wpbl-select" name="collection_interval">') + [1, 3, 5, 10, 15].map(function (v) { return '<option value="' + v + '"' + (+s.collection_interval === v ? ' selected' : '') + ('>' + T('Cada') + ' ') + v + ' min</option>'; }).join('') + ('</select></div><div class="wpbl-field"><label>' + T('Refresco en vivo') + '</label><select class="wpbl-select" name="live_refresh_seconds">') + [0, 5, 10, 15, 30, 60].map(function (v) { return '<option value="' + v + '"' + (+s.live_refresh_seconds === v ? ' selected' : '') + '>' + (v ? v + ' s' : T('Desactivado')) + '</option>'; }).join('') + '</select></div>' + n('retention_days', T('Retención (días)'), s.retention_days || 90) + n('display_days', T('Detalle completo (días)'), s.display_days || 30) + '</div><div class="wpbl-mt">' + H.toggle('widget_enabled', s.widget_enabled, T('Widget en el Escritorio')) + '</div></div>' +
				('<div class="wpbl-card wpbl-card-body"><div class="wpbl-label">' + T('Avisos por email') + '</div><div class="wpbl-stack wpbl-mt">') + H.toggle('enabled', e.enabled, T('Activar emails')) + tx('recipients', T('Destinatarios (separados por coma)'), e.recipients) + tx('from_name', T('Nombre del remitente'), e.from_name) + '<div class="wpbl-row">' + H.toggle('critical_enabled', e.critical_enabled, T('Críticos')) + H.toggle('warning_enabled', e.warning_enabled, T('Avisos')) + H.toggle('daily_digest', e.daily_digest, T('Resumen diario')) + H.toggle('weekly_digest', e.weekly_digest, T('Resumen semanal')) + '</div>' + n('cooldown_minutes', T('Espera entre emails (min)'), e.cooldown_minutes || 60) + tx('subject_critical', T('Asunto crítico'), e.subject_critical) + tx('subject_warning', T('Asunto aviso'), e.subject_warning) + tx('subject_daily', T('Asunto diario'), e.subject_daily) + tx('subject_weekly', T('Asunto semanal'), e.subject_weekly) + '</div></div></form>';
            var cards=sec.querySelectorAll('form > .wpbl-card');if(cards.length>1){var c=cards[1];c.querySelectorAll('input,select').forEach(function(i){i.disabled=true;i.removeAttribute('name');});var a=document.createElement('a');a.className='wpbl-btn sm grad';a.href=D.free.url;a.target='_blank';a.rel='noopener';a.textContent='Pro';c.appendChild(a);}
			S.on(sec, 'click', '[data-save]', function (ev, btn) { S.api("server_analysis_settings",{settings:S.formData(sec.querySelector("form"))}).then(function(r){D.server.settings=r.settings;location.reload();}); });
		}
	});

	d.addEventListener('DOMContentLoaded', function () { S.start('overview'); });
})(window, document);
