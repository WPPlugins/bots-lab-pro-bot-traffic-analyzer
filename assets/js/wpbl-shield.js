/* Bots Lab Pro views */
(function (w, d) {
	'use strict';
	var T = w.wpblT;
	var S = w.WPBL, F = S.F, H = S.H, C = w.WPBLCharts, esc = S.esc, ic = S.icon, D = S.D;
	var COL = { humans: '#00b894', good: '#257de0', bad: '#f47230', blocked: '#6a4ce2' };
	var meta = null;

	/* ---- Extension points (other scripts add panels to these views) ---- */
	var hooks = {};
	S.hook = function (name, fn) { (hooks[name] = hooks[name] || []).push(fn); };
	S.emit = function (name) { var a = [].slice.call(arguments, 1); (hooks[name] || []).forEach(function (fn) { try { fn.apply(null, a); } catch (e) { if (w.console) console.error(e); } }); };

	/* ---- Shared: danger badge, SEO badge, time on site ---- */
	function dnsToast(r) {
		var v = +r.verified, M = {
			ok: T('Identidad confirmada por DNS.'), ptr_foreign: T('Falso: su DNS inverso pertenece a otro dominio.'), fwd_mismatch: T('Falso: el nombre oficial no apunta a esta IP.'), no_ptr: T('Falso: sin DNS inverso en varias comprobaciones.'),
			dns_error: T('El DNS no respondió. No se marca como falso; se reintentará.'), fwd_error: T('No se pudo completar la comprobación. No se marca como falso; se reintentará.'), no_ptr_pending: T('Sin DNS inverso por ahora. Hacen falta varias comprobaciones antes de marcarlo como falso.')
		};
		if (!+D.shield.dns_verify) M.dns_error = M.fwd_error = M.no_ptr_pending = T('El DNS no permitió confirmarlo. No se marca como falso; puedes volver a intentarlo más tarde.');
		S.toast((M[r.reason] || T('Verificación hecha')) + (r.rdns ? ' (' + r.rdns + ')' : ''), v === 3 ? 'warn' : undefined);
	}
	function danger(risk, verified) {
		var lv = +verified === 3 ? 'high' : H.level(risk);
		var L = { high: T('Peligroso'), medium: T('Sospechoso'), low: T('Riesgo bajo'), safe: T('Inofensivo') }[lv];
		var I = { high: 'alert', medium: 'alert', low: 'info', safe: 'shieldCheck' }[lv];
		return '<span class="wpbl-danger ' + lv + ('" title="' + T('Riesgo') + ' ') + (+risk || 0) + '/100">' + ic(I) + L + '</span>';
	}
	function seoBadge(cat, verified) {
		if (cat === 'search' || cat === 'ads') return '<span class="wpbl-badge ' + (+verified === 3 ? 'crit' : 'accent') + ('" title="' + T('Rastreador de buscador: afecta a tu posicionamiento') + '">') + ic('search') + (+verified === 3 ? T('Falso buscador') : T('Posicionamiento (SEO)')) + '</span>';
		if (cat === 'seo') return ('<span class="wpbl-badge warn" title="' + T('Herramienta SEO de terceros (Ahrefs, Semrush…). No afecta a Google.') + '">') + ic('search') + (T('Herramienta SEO') + '</span>');
		if (cat === 'ai') return '<span class="wpbl-badge" style="background:#ede9fe;color:#5b21b6">' + ic('sparkle') + 'IA</span>';
		return '';
	}
	function online(tLast, now) { return now - tLast < 300; }
	function onSite(tSession, tLast) { return F.dur(Math.max(0, tLast - tSession)); }
	function exportBtn(scope, label) {
		return '<a class="wpbl-btn" href="' + D.postUrl + '?action=wpbl_ai_export&scope=' + scope + '&days=7&nonce=' + D.nonce + ('" title="' + T('Descarga un archivo con todos los datos útiles y un prompt listo para pegar en ChatGPT, Claude o cualquier IA') + '">') + ic('sparkle') + (label || T('Exportar para análisis IA')) + '</a>';
	}

	/* ---- Actions modal ---- */
	/* Risk ring (SVG) */
	function ring(value, size, color, label) {
		var r = size / 2 - 5, c = 2 * Math.PI * r, v = Math.max(0, Math.min(100, +value || 0));
		return '<span class="wpbl-ring" style="width:' + size + 'px;height:' + size + 'px"><svg viewBox="0 0 ' + size + ' ' + size + '"><circle cx="' + size / 2 + '" cy="' + size / 2 + '" r="' + r + '" class="bg"/><circle cx="' + size / 2 + '" cy="' + size / 2 + '" r="' + r + '" class="fg" style="stroke:' + color + ';stroke-dasharray:' + (c * v / 100).toFixed(1) + ' ' + c.toFixed(1) + '"/></svg><span><b>' + (label != null ? label : Math.round(v)) + '</b></span></span>';
	}
	function riskColor(risk, verified) { var lv = +verified === 3 ? 'high' : H.level(risk); return { high: '#ef4444', medium: '#f59e0b', low: '#3b82f6', safe: '#10b981' }[lv]; }
	S.ring = ring;
	S.riskColor = riskColor;

	function actions(v, after) {
		var name = H.name(v), net = v.ip.indexOf(':') >= 0 ? v.ip + ' (/64)' : v.ip.split('.').slice(0, 3).join('.') + '.0/24';
		var verifiedSearch = +v.verified === 2;
		var FREE = !!D.free, FREE_OK = { details: 1, verify: 1 };
		var lv = +v.verified === 3 ? 'high' : H.level(v.risk);
		var tile = function (k, tone, icn, t, sub) {
			var pro = FREE && !FREE_OK[k];
			return '<button type="button" class="wpbl-am-tile tone-' + tone + (pro ? ' is-pro' : '') + '" data-a="' + k + '"><span class="wpbl-am-ico">' + ic(icn) + '</span><span class="wpbl-am-txt"><b>' + t + '</b><small>' + sub + '</small></span>' +
				(pro ? '<span class="wpbl-am-pro">' + ic('lock') + 'PRO</span>' : '<span class="wpbl-am-go">' + ic('play') + '</span>') + '</button>';
		};
		var sec = function (title, sub, tiles) { return tiles ? '<div class="wpbl-am-sec"><div class="wpbl-am-h"><b>' + title + '</b><span>' + sub + '</span></div><div class="wpbl-am-grid">' + tiles + '</div></div>' : ''; };
		var body = '<div class="wpbl-am">' +
			'<div class="wpbl-am-hero is-' + lv + '">' + H.avatar(v) + '<div class="wpbl-am-id"><div class="wpbl-am-name">' + esc(name) + ' ' + H.verified(v.verified) + '</div>' +
			'<div class="wpbl-am-chips">' + danger(v.risk, v.verified) + H.cat(v.category) + seoBadge(v.category, v.verified) + '</div>' +
			'<div class="wpbl-am-meta"><span class="wpbl-flag">' + F.flag(v.country) + '</span><code>' + esc(v.ip) + '</code><span>' + T('Red') + ' <code>' + esc(net) + '</code></span></div></div>' +
			'<div class="wpbl-am-risk">' + ring(v.risk, 66, riskColor(v.risk, v.verified)) + '<small>' + T('riesgo') + '</small></div></div>' +
			(FREE ? '<div class="wpbl-am-free">' + ic('lock') + '<div><b>' + T('Acciones bloqueadas en la versión gratuita') + '</b><span>' + T('Bots Lab Pro - Bot Traffic Analyzer solo analiza. Bloquear, expulsar, permitir o vigilar a este visitante es de Bots Lab Pro: pulsa cualquier acción para ver lo que haría.') + '</span></div><a class="wpbl-btn sm" href="' + esc(D.free.url) + '" target="_blank" rel="noopener">' + ic('shield') + T('Conseguir Pro') + '</a></div>' : '') +
			(verifiedSearch ? H.callout('ok', T('Buscador verificado'), (T('Es') + ' ') + esc(name) + (' ' + T('real (DNS confirmado). Bloquearlo dañaría tu posicionamiento, por eso las acciones de bloqueo están desactivadas.'))) : '') +
			sec(T('Investigar'), T('Entiende qué hace antes de decidir'),
				tile('details', 'blue', 'eye', T('Ver detalles completos'), T('Qué ha hecho desde que entró, tiempo en la web, consumo, sesiones y riesgo.')) +
				tile('verify', 'sky', 'shieldCheck', T('Verificar DNS ahora'), T('Consulta su IP en el DNS de tu servidor para comprobar si es quien dice ser (Google, Bing…) y su proveedor.')) +
				tile(v.watched ? 'unwatch' : 'watch', 'violet', 'target', v.watched ? T('Dejar de investigar') : T('Investigar y monitorear'), v.watched ? T('Quitar del seguimiento.') : T('Lo pone en seguimiento en Control de amenazas, con tus notas y toda su actividad nueva.'))) +
			(verifiedSearch ? '' : sec(T('Cortar el acceso'), T('Se aplica antes de que se ejecuten tu tema y el resto de plugins'),
				tile('kick', 'amber', 'x', T('Cerrar su sesión'), T('Lo expulsa ya: invalida su pase y le corta el acceso 30 minutos.')) +
				tile('ban', 'orange', 'clock', T('Bloqueo temporal…'), T('Elige la duración: 1 h, 24 h, 7 días o 30 días.')) +
				tile('block', 'red', 'ban', T('Bloquear indefinidamente'), T('Lista negra permanente para esta IP (hasta que lo quites).')) +
				tile('block_range', 'crimson', 'globe', T('Bloquear toda su red'), (T('Corta el rango') + ' ') + esc(net) + (' ' + T('(útil contra granjas de bots).'))))) +
			sec(T('Confianza'), T('Para servicios e integraciones tuyas'),
				tile('allow', 'green', 'check', T('Permitir siempre'), T('Lista blanca: nunca se le aplicará ninguna regla.')) +
				(v.listed ? tile('unlist', 'teal', 'refresh', T('Quitar de las listas'), T('Elimina el bloqueo o permiso manual.')) : '')) +
			'<div data-extra></div></div>';
		var m = S.modal({ title: (T('Acciones sobre') + ' ') + name, body: body, size: 'lg' });
		m.el.classList.add('wpbl-am-modal');
		S.on(m.el, 'click', '[data-a]', function (e, b) {
            var a = b.dataset.a;
            if (a === 'details') { m.close(); visitor(v.id); return; }
            if (a !== 'verify') { S.upsell('act_' + a); return; }
            S.api('visitor_verify', {id:v.id}).then(function(res){dnsToast(res); if(after) after('verify');});
        });
	}
	S.actions = actions;

	/* ---- Top bar: mode switch ---- */
	function bar(mode) {
		var el = d.getElementById('wpbl-bar-right');
		el.innerHTML = ('<span class="wpbl-pill wpbl-small">' + T('Tu IP:') + ' <b class="mono">') + esc(D.yourIp) + '</b></span>' +
			('<div class="wpbl-mode" title="' + T('Monitor: registra y simula sin bloquear. Protección: aplica las reglas.') + '">') +
			[['off', T('Off')], ['monitor', T('Monitor')], ['protect', T('Protección')]].map(function (m) {
				return '<button type="button" data-mode="' + m[0] + '" class="' + (m[0] === mode ? 'is-active' : '') + '"><i></i>' + m[1] + '</button>';
			}).join('') + '</div>';
		S.on(el, 'click', '[data-mode]', function(e,b){
            var mode=b.dataset.mode;
            if(mode==='protect'){S.upsell('mode');return;}
            S.api('analysis_settings',{mode:mode,rdns:D.shield.rdns_enrich?1:0}).then(function(){D.shield.mode=mode;bar(mode);});
        });
	}

	/* ================= OVERVIEW ================= */
	var ov = { range: '24h' };
	S.route('overview', {
		init: function (sec) {
			sec.innerHTML = ('<div class="wpbl-head"><div><h2>' + T('Tráfico y bots') + '</h2><p>' + T('Quién visita tu web, qué bots son legítimos y cuáles no.') + '</p></div><div class="wpbl-row">') +
				H.seg('range', [['1h', T('1 h')], ['24h', T('24 h')], ['7d', T('7 días')], ['30d', T('30 días')]], ov.range) +
				('<button class="wpbl-btn icon" data-r title="' + T('Actualizar') + '">') + ic('refresh') + '</button></div></div><div data-diagnote></div><div data-body><div class="wpbl-skeleton"><i></i><i></i></div></div>';
			sec.querySelector('[data-diagnote]').insertAdjacentHTML('beforebegin', '<div data-apnote style="margin-bottom:16px">' + H.callout('info', T('Piloto automático'), esc(T('Bloquea automáticamente las nuevas amenazas y las redes atacantes para mantener tu web protegida sin intervención manual.')), '<span class="wpbl-badge accent">PRO</span> ' + '<button type="button" class="wpbl-btn sm grad" data-goap>' + T('Conseguir Pro') + '</button>') + '</div>');
			S.on(sec, 'click', '[data-goap]', function (e, bt) { S.upsell("autopilot"); });
			S.api('diagnostics', {}, { silent: true }).then(function (r) {
				var sm = r.summary, bad = r.checks.filter(function (c) { return c.level === 'critical' || c.level === 'warning'; });
				if (!bad.length) return;
				sec.querySelector('[data-diagnote]').innerHTML = '<div style="margin-bottom:16px">' + H.callout(sm.critical ? 'critical' : 'warning', sm.critical ? T('El diagnóstico ha encontrado problemas') : T('El diagnóstico tiene puntos a revisar'), bad.slice(0, 3).map(function (c) { return esc(c.title); }).join(' · '), '<button type="button" class="wpbl-btn sm" data-godiag>' + T('Ver diagnóstico') + '</button>') + '</div>';
			}).catch(function () {});
			S.on(sec, 'click', '[data-godiag]', function () { S.go('diagnostics'); });
			S.bindSeg(sec, 'range', function (v) { ov.range = v; load(sec, 1); });
			S.on(sec, 'click', '[data-r]', function () { load(sec, 1); });
			S.on(sec, 'click', '[data-vid]', function (e, t) { visitor(t.dataset.vid); });
			S.on(sec, 'click', '[data-hidecache]', function () { try { localStorage.setItem('wpbl_cache_note', '1'); } catch (e) {} var n = sec.querySelector('[data-cachenote]'); if (n) n.remove(); });
			sec.refreshThreats = S.dashboardThreats && S.dashboardThreats(sec);
			load(sec);
			S.poll(function () { if (S.current() === 'overview') load(sec); }, 60000);
		},
		show: function (sec) { if (sec.refreshThreats) sec.refreshThreats(); load(sec); }
	});
	function delta(cur, prev, goodUp) {
		cur = +cur || 0; prev = +prev || 0;
		if (!prev) return '';
		var p = ((cur - prev) / prev) * 100;
		return '<span class="wpbl-delta ' + (Math.abs(p) < 1 ? 'neutral' : (p > 0 ? 'up' : 'down')) + (goodUp ? ' good' : '') + '">' + (p > 0 ? '▲ ' : '▼ ') + F.num(Math.abs(p), 0) + ('%</span> ' + T('vs. periodo anterior'));
	}
	function kpi(label, icn, val, foot, spark, color) {
		return '<div class="wpbl-card wpbl-kpi"><div class="wpbl-kpi-label">' + ic(icn) + esc(label) + '</div><div class="wpbl-kpi-value">' + val + '</div><div class="wpbl-kpi-foot">' + (foot || '') + '</div>' + (spark ? '<div class="wpbl-spark" data-spark="' + spark + '" data-c="' + color + '"></div>' : '') + '</div>';
	}
	function load(sec, fresh) {
		var body = sec.querySelector('[data-body]');
		S.api('shield_overview', { range: ov.range, fresh: fresh ? 1 : 0 }, { silent: !fresh }).then(function (r) {
			var k = r.kpi, p = r.prev, sys = r.system, tot = +k.total || 0;
			bar(sys.mode);
			var botPct = tot ? ((+k.good_bots + +k.bad_bots) / tot) * 100 : 0;
			var h = '';
			if (!D.shield.wizard_done) h += H.callout('info', T('Configura Bots Lab Pro en 1 minuto'), T('Ahora estás en modo Monitor: se registra todo y no se bloquea nada. El asistente te deja la protección configurada paso a paso, sin conocimientos técnicos.'), ('<button class="wpbl-btn sm grad" onclick="WPBL.wizard()">' + T('Abrir asistente') + '</button>')) + '<div class="wpbl-mt"></div>';
			if (sys.disabled_const) h += H.callout('critical', T('Análisis de tráfico desactivado'), T('El análisis está desactivado por la configuración del sitio.'));
			else if (sys.mode === 'monitor' && D.shield.wizard_done) h += H.callout('info', T('Modo monitor'), T('La protección activa está disponible únicamente en el plugin Pro independiente.'));
			else if (sys.mode === 'off') h += H.callout('warning', T('Cortafuegos apagado'), T('No se registra ni se filtra tráfico.'));
			var cacheSeen = false; try { cacheSeen = localStorage.getItem('wpbl_cache_note') === '1'; } catch (e) {}
			if (sys.page_cache && !cacheSeen) h += '<div class="wpbl-mt" data-cachenote>' + H.callout('info', T('Caché de página detectada'), T('Las páginas servidas desde caché no pasan por PHP y no se registran. Bots y ataques (que suelen pedir URLs no cacheadas) sí se ven.'), ('<button class="wpbl-btn sm ghost" data-hidecache>' + T('Entendido') + '</button>')) + '</div>';
			h += '<div class="wpbl-grid wpbl-g6 wpbl-mt">' +
				kpi(T('Peticiones'), 'activity', F.compact(tot), delta(tot, p.total), 'tot', COL.good) +
				kpi(T('Visitantes únicos'), 'users', F.compact(k.visitors), F.num(k.ips) + (' ' + T('IPs ·') + ' ') + F.num(k.countries) + (' ' + T('países'))) +
				kpi(T('Humanos'), 'user', F.compact(k.humans), F.pct(tot ? k.humans / tot * 100 : 0, 0) + (' ' + T('del tráfico')), 'humans', COL.humans) +
				kpi(T('Bots'), 'bot', F.pct(botPct, 0), F.compact(k.good_bots) + (' ' + T('buenos ·') + ' ') + F.compact(k.bad_bots) + ' ' + T('otros'), 'bad', COL.bad) +
				kpi(sys.mode === 'protect' ? T('Bloqueadas') : T('Se bloquearían'), 'ban', F.compact(sys.mode === 'protect' ? k.blocked : k.simulated), F.num(k.passed) + (' ' + T('desafíos superados')), 'blocked', COL.blocked) +
				kpi(T('Peligrosos'), 'alert', F.num(r.dangerous), F.num(r.fake) + (' ' + T('buscadores falsos ·') + ' ') + F.num(r.verified) + ' ' + T('verificados')) +
				'</div>';
			h += ('<div class="wpbl-grid wpbl-g-2-1 wpbl-mt"><div class="wpbl-card"><div class="wpbl-card-head"><h3>' + T('Tráfico por tipo') + '</h3><div class="wpbl-right wpbl-legend"><span><i style="background:') + COL.humans + ('"></i>' + T('Humanos') + '</span><span><i style="background:') + COL.good + ('"></i>' + T('Bots buenos') + '</span><span><i style="background:') + COL.bad + ('"></i>' + T('Otros bots') + '</span><span><i style="background:') + COL.blocked + ('"></i>' + T('Bloq./simul.') + '</span></div></div><div class="wpbl-card-body"><div class="wpbl-chart" data-c="tl"></div></div></div>') +
				('<div class="wpbl-card"><div class="wpbl-card-head"><h3>' + T('Por categoría') + '</h3></div><div class="wpbl-card-body"><div class="wpbl-donut-wrap"><div class="wpbl-chart" data-c="donut" style="position:relative"></div><div class="wpbl-grow" data-c="catlist"></div></div></div></div></div>');
			h += '<div class="wpbl-grid wpbl-g3 wpbl-mt">' +
				('<div class="wpbl-card"><div class="wpbl-card-head"><h3>' + T('Bots más activos') + '</h3></div><div class="wpbl-card-body" data-c="bots"></div></div>') +
				('<div class="wpbl-card"><div class="wpbl-card-head"><h3>' + T('Amenazas') + '</h3><span class="wpbl-sub">' + T('riesgo ≥ 50') + '</span></div><div class="wpbl-card-body" data-c="threats"></div></div>') +
				('<div class="wpbl-card"><div class="wpbl-card-head"><h3>' + T('Países') + '</h3></div><div class="wpbl-card-body" data-c="countries"></div></div></div>');
			h += ('<div class="wpbl-grid wpbl-g-2-1 wpbl-mt"><div class="wpbl-card"><div class="wpbl-card-head"><h3>' + T('Horas de acceso') + '</h3><span class="wpbl-sub">' + T('bots (hora local, últimos 7 días mín.)') + '</span><div class="wpbl-right">') + H.seg('heat', [['bots', T('Bots')], ['humans', T('Humanos')]], 'bots') + '</div></div><div class="wpbl-card-body" data-c="heat"></div></div>' +
				('<div class="wpbl-card"><div class="wpbl-card-head"><h3>' + T('Reglas que más actúan') + '</h3></div><div class="wpbl-card-body" data-c="rules"></div></div></div>');
			h += ('<div class="wpbl-grid wpbl-g3 wpbl-mt"><div class="wpbl-card"><div class="wpbl-card-head"><h3>' + T('URLs más pedidas') + '</h3></div><div class="wpbl-card-body" data-c="paths"></div></div>') +
				('<div class="wpbl-card"><div class="wpbl-card-head"><h3>' + T('Humanos: navegadores y dispositivos') + '</h3></div><div class="wpbl-card-body" data-c="br"></div></div>') +
				('<div class="wpbl-card"><div class="wpbl-card-head"><h3>' + T('Respuestas y rendimiento') + '</h3></div><div class="wpbl-card-body" data-c="perf"></div></div></div>');
			body.innerHTML = h;
			var q = function (n) { return body.querySelector('[data-c="' + n + '"]'); };
			var tl = r.timeline, bucket = r.bucket;
			C.bars(q('tl'), {
				labels: tl.t, stacked: true, height: 240,
				series: [{ name: T('Humanos'), color: COL.humans, data: tl.humans }, { name: T('Bots buenos'), color: COL.good, data: tl.good }, { name: T('Otros bots'), color: COL.bad, data: tl.bad }],
				xFmt: function (t) { return F.dt(t, bucket >= 86400 ? 'day' : (bucket >= 10800 ? 'day' : 'time')); },
				tipTitle: function (t, i) { return F.dt(t) + ' · ' + F.num(tl.blocked[i] + tl.simulated[i]) + (' ' + T('bloq./simul.')); }
			});
			body.querySelectorAll('[data-spark]').forEach(function (s) {
				var key = s.dataset.spark, data = key === 'tot' ? tl.t.map(function (_, i) { return tl.humans[i] + tl.good[i] + tl.bad[i]; }) : key === 'blocked' ? tl.blocked.map(function (v, i) { return v + tl.simulated[i]; }) : tl[key];
				C.spark(s, data, s.dataset.c);
			});
			// Categories (fixed palette order; small ones -> Otros)
			var order = ['search', 'tool', 'human', 'seo', 'social', 'monitor', 'ai', 'scanner'], map = {}, other = 0;
			r.categories.forEach(function (c) { if (order.indexOf(c.category) >= 0) map[c.category] = +c.hits; else other += +c.hits; });
			var items = order.filter(function (c) { return map[c]; }).map(function (c) { return { label: H.catLabel(c), value: map[c], color: H.catColor(c) }; });
			if (other) items.push({ label: T('Otros'), value: other, color: '#8a94a6' });
			C.donut(q('donut'), { items: items, center: { value: F.compact(tot), label: T('peticiones') } });
			q('catlist').innerHTML = H.bars(r.categories.slice(0, 8).map(function (c) { return { label: H.catLabel(c.category), value: +c.hits, color: H.catColor(c.category), ins: { type: 'category', value: c.category }, pre: '<i style="width:8px;height:8px;border-radius:2px;background:' + H.catColor(c.category) + '"></i>' }; }));
			q('bots').innerHTML = r.bots.length ? '<table class="wpbl-table compact"><tbody>' + r.bots.slice(0, 8).map(function (b) {
				return '<tr class="clickable" data-ins-type="bot" data-ins-value="' + esc(b.name) + '"><td><div class="who"><span><strong>' + esc(H.name({ bot_name: b.name }) || '—') + '</strong><small>' + H.catLabel(b.category) + ' · ' + F.num(b.ips) + (' ' + T('IPs') + '</small></span></div></td><td>') + H.verified(b.verified) + '</td><td class="r wpbl-num"><b>' + F.compact(b.hits) + '</b></td></tr>';
			}).join('') + '</tbody></table>' : H.empty(T('Sin bots todavía'), '');
			q('threats').innerHTML = r.threats.length ? '<table class="wpbl-table compact"><tbody>' + r.threats.map(function (t) {
				return '<tr class="clickable" data-vid="' + t.id + '"><td><div class="who"><span class="wpbl-flag">' + F.flag(t.country) + '</span><span><strong class="mono">' + esc(t.ip) + '</strong><small>' + esc(H.name(t)) + '</small></span></div></td><td>' + H.risk(t.risk) + '</td></tr>';
			}).join('') + '</tbody></table>' : H.empty(T('Sin amenazas'), T('Nada con riesgo alto en este periodo.'), 'shieldCheck');
			q('countries').innerHTML = r.countries.length ? H.bars(r.countries.slice(0, 10).map(function (c) { return { label: F.country(c.country), value: +c.hits, ins: { type: 'country', value: c.country }, pre: '<span class="wpbl-flag">' + F.flag(c.country) + '</span>', display: F.compact(c.hits) + ' · ' + F.pct(c.hits ? c.bots / c.hits * 100 : 0, 0) + (' ' + T('bots')) }; })) : H.empty(T('Sin datos de país'), T('Sube una base GeoLite2 en Ajustes o usa Cloudflare.'), 'globe');
			var heat = function (k) {
				var data = [0, 1, 2, 3, 4, 5, 6].map(function () { return new Array(24).fill(0); });
				r.heat.forEach(function (x) { data[+x.d][+x.h] = +x[k]; });
				C.heat(q('heat'), { rows: [T('Lun'), T('Mar'), T('Mié'), T('Jue'), T('Vie'), T('Sáb'), T('Dom')], data: data, color: k === 'bots' ? [244, 114, 48] : [0, 150, 120] });
			};
			heat('bots');
			S.bindSeg(q('heat').parentNode, 'heat', heat);
			q('rules').innerHTML = r.rules.length ? H.bars(r.rules.map(function (x) { return { label: x.name, value: +x.hits, color: COL.blocked, display: F.num(x.hits) + (+x.simulated ? (' ' + T('(sim.)')) : '') }; })) : H.empty(T('Ninguna regla ha actuado'), '');
			q('paths').innerHTML = H.bars(r.paths.slice(0, 10).map(function (x) { return { label: x.path, value: +x.hits, ins: { type: 'path', value: x.path }, color: +x.s404 > x.hits / 2 ? '#ec4647' : '#257de0', display: F.compact(x.hits) + ' · ' + F.pct(x.hits ? x.bots / x.hits * 100 : 0, 0) + (' ' + T('bots')) }; }));
			q('br').innerHTML = ('<div class="wpbl-label">' + T('Navegadores') + '</div>') + H.bars(r.browsers.map(function (x) { return { label: x.name, value: +x.visitors, color: COL.humans }; })) + ('<div class="wpbl-label wpbl-mt">' + T('Sistemas') + '</div>') + H.bars(r.os.map(function (x) { return { label: x.name, value: +x.visitors, color: COL.humans }; })) + ('<div class="wpbl-label wpbl-mt">' + T('Dispositivos') + '</div>') + H.bars(r.devices.map(function (x) { return { label: { desktop: T('Escritorio'), mobile: T('Móvil'), tablet: T('Tablet') }[x.name] || x.name, value: +x.visitors, color: COL.humans }; }));
			var st = {}; r.status.forEach(function (s) { st[s.s] = (+s.bots) + (+s.humans); });
			q('perf').innerHTML = H.kv([[T('2xx correctas'), F.num(st[2] || 0)], [T('3xx redirecciones'), F.num(st[3] || 0)], [T('4xx errores cliente'), F.num(st[4] || 0)], ['404', F.num(k.s404)], [T('5xx errores servidor'), F.num(k.s5xx)], [T('Tiempo medio PHP'), F.num(k.avg_rt) + ' ms'], [T('CPU-tiempo gastado en bots'), F.pct(k.sum_rt ? k.bot_rt / k.sum_rt * 100 : 0, 0)], [T('Tráfico IA'), F.num(k.ai) + (' ' + T('peticiones'))], [T('Verificaciones pendientes'), F.num(r.pending)], [T('Reglas activas'), F.num(sys.rules_active)], [T('IPs bloqueadas / permitidas'), F.num(sys.blocked_ips) + ' / ' + F.num(sys.allowed_ips)]]);
		}).catch(function (e) { body.innerHTML = H.callout('critical', T('No se pudo cargar'), esc(e.message)); });
	}

	/* ================= VISITORS ================= */
	var vf = { type: '', since: '7d', q: '', category: '', country: '', sort: 'risk', dir: 'desc', page: 1 }; // Free: the most dangerous first (their detail is visible)
	S.route('visitors', {
		init: function (sec) {
			var cats = Object.keys(D.categories).map(function (k) { return '<option value="' + k + '">' + esc(D.categories[k].label) + '</option>'; }).join('');
			sec.innerHTML = ('<div class="wpbl-head"><div><h2>' + T('Visitantes') + '</h2><p>' + T('Cada combinación de IP + navegador/bot, con su historial, sesiones, país y riesgo. Haz clic en una fila para ver todo y actuar.') + '</p></div>') + '<div class="wpbl-row">' + exportBtn('bots', T('Exportar bots para IA')) + '<button class="wpbl-btn" data-csv title="' + T('Descarga los visitantes de la lista, con todos sus datos, en un CSV para Excel') + '">' + ic('download') + T('Exportar CSV') + (D.free ? '<i class="wpbl-pro-tag">PRO</i>' : '') + '</button></div></div>' +
				'<div class="wpbl-card"><div class="wpbl-toolbar"><div class="wpbl-chips" data-types>' + [['', T('Todos')], ['human', T('Humanos')], ['bot', T('Bots')], ['good', T('Bots buenos')], ['bad', T('Bots malos')], ['dangerous', T('Peligrosos')], ['suspicious', T('Sospechosos')], ['verified', T('Verificados')], ['fake', T('Falsos')], ['blocked', T('Bloqueados')], ['datacenter', T('Datacenter')], ['online', T('En la web ahora')], ['ai', T('Bots de IA')], ['watched', T('Vigilados')]].map(function (t) { return '<button type="button" class="wpbl-chip' + (t[0] === vf.type ? ' is-active' : '') + '" data-t="' + t[0] + '">' + t[1] + '</button>'; }).join('') + '</div></div>' +
				'<div class="wpbl-toolbar"><div class="wpbl-search">' + ic('search') + ('<input class="wpbl-input" data-q placeholder="' + T('IP, user-agent, bot, hostname, ASN…') + '"></div><select class="wpbl-select" data-cat><option value="">' + T('Todas las categorías') + '</option>') + cats + ('</select><input class="wpbl-input" data-country placeholder="' + T('País (ES)') + '" style="width:90px"><select class="wpbl-select" data-since><option value="24h">' + T('24 h') + '</option><option value="7d" selected>' + T('7 días') + '</option><option value="30d">' + T('30 días') + '</option><option value="all">' + T('Todo') + '</option></select><span class="wpbl-right wpbl-muted wpbl-small" data-total></span></div><div class="wpbl-bulkbar" data-bulk hidden></div><div data-list></div></div>');
			S.on(sec, 'click', '[data-t]', function (e, b) { sec.querySelectorAll('[data-t]').forEach(function (x) { x.classList.toggle('is-active', x === b); }); vf.type = b.dataset.t; vf.page = 1; list(sec); });
			sec.querySelector('[data-q]').addEventListener('input', S.debounce(function (e) { vf.q = e.target.value; vf.page = 1; list(sec); }, 350));
			sec.querySelector('[data-country]').addEventListener('input', S.debounce(function (e) { vf.country = e.target.value; vf.page = 1; list(sec); }, 400));
			sec.querySelector('[data-cat]').addEventListener('change', function (e) { vf.category = e.target.value; vf.page = 1; list(sec); });
			sec.querySelector('[data-since]').addEventListener('change', function (e) { vf.since = e.target.value; vf.page = 1; list(sec); });
			S.on(sec, 'click', 'th[data-sort]', function (e, th) { vf.dir = vf.sort === th.dataset.sort && vf.dir === 'desc' ? 'asc' : 'desc'; vf.sort = th.dataset.sort; list(sec); });
			S.on(sec, 'click', 'tr[data-vid]', function (e, tr) { if (!e.target.closest('[data-vact]') && !e.target.closest('.wpbl-chk')) visitor(tr.dataset.vid); });
			S.on(sec, 'change', '[data-sel], [data-selall]', function (e, cb) {
				var box = sec.querySelector('[data-list]');
				if (cb.hasAttribute('data-selall')) box.querySelectorAll('[data-sel]').forEach(function (x) { x.checked = cb.checked; });
				var ids = [].map.call(box.querySelectorAll('[data-sel]:checked'), function (x) { return +x.dataset.sel; });
				box.querySelectorAll('tr[data-vid]').forEach(function (tr) { var c = tr.querySelector('[data-sel]'); tr.classList.toggle('is-sel', !!(c && c.checked)); });
				S.emit('visitors:select', sec, ids, box._rows || {});
			});
			S.on(sec, 'click', '[data-csv]', function (e, b) { S.emit('visitors:csv', vf, b); });
			S.on(sec, 'click', '[data-vact]', function (e, b) { e.stopPropagation(); var box = sec.querySelector('[data-list]'); actions(box._rows[b.dataset.vact], function () { list(sec); }); });
			S.on(sec, 'click', '[data-page]', function (e, b) { vf.page = +b.dataset.page; list(sec); });
			list(sec);
		},
		show: function (sec) { list(sec); }
	});
	function th(key, label, cls) { return '<th class="sortable ' + (cls || '') + (vf.sort === key ? ' sorted' + (vf.dir === 'asc' ? ' asc' : '') : '') + '" data-sort="' + key + '">' + label + '</th>'; }
	function list(sec) {
		var box = sec.querySelector('[data-list]');
		S.api('visitors', vf).then(function (r) {
			sec.querySelector('[data-total]').textContent = F.num(r.total) + (' ' + T('visitantes'));
			if (!r.rows.length) { box.innerHTML = H.empty(T('Sin visitantes con estos filtros'), T('Los datos aparecen en cuanto llegan visitas a la web (en modo Monitor o Protección).'), 'users'); return; }
			var now = Date.now() / 1000;
			box._rows = {};
			box.innerHTML = '<table class="wpbl-table fit compact"><colgroup><col style="width:38px"><col style="width:29%"><col style="width:17%"><col style="width:13%">' + ('<col style="width:9%"><col style="width:15%"><col style="width:15%"></colgroup><thead><tr><th class="wpbl-chk"><input type="checkbox" data-selall title="' + T('Seleccionar todos') + '"></th><th>' + T('Visitante') + '</th><th>' + T('Tipo y origen') + '</th>') + th('risk', T('Riesgo')) + th('hits', T('Actividad'), 'r') + th('last_seen', T('Conexión')) + ('<th class="r">' + T('Opciones') + '</th></tr></thead><tbody>') +
				r.rows.map(function (v) {
					box._rows[v.id] = v;
					var lv = +v.verified === 3 ? 'high' : H.level(v.risk);
					return '<tr class="clickable is-' + lv + '" data-vid="' + v.id + '"><td class="wpbl-chk"><input type="checkbox" data-sel="' + v.id + '"' + '' + '></td><td><div class="who">' + H.avatar(v) + '<div class="wpbl-cellstack"><div class="l1">' + esc(H.name(v)) + ' ' + H.verified(v.verified) + '</div><div class="l2 wpbl-trunc" title="' + esc(v.ua) + '">' + esc(v.ua || T('(sin user-agent)')) + '</div></div></div></td>' +
						'<td><div class="wpbl-cellstack"><div class="l1">' + H.cat(v.category) + seoBadge(v.category, v.verified) + '</div><div class="l2"><span class="wpbl-flag">' + F.flag(v.country) + '</span><span class="mono">' + esc(v.ip) + '</span>' + (+v.datacenter ? '<span class="wpbl-badge outline">DC</span>' : '') + '</div></div></td>' +
						'<td><div class="wpbl-cellstack">' + danger(v.risk, v.verified) + H.risk(v.risk) + '</div></td>' +
						'<td class="r"><div class="wpbl-cellstack" style="align-items:flex-end"><div class="l1">' + F.num(v.hits) + '</div><div class="l2">' + F.num(v.sessions) + (' ' + T('ses. ·') + ' ') + F.num(v.pages_404) + ' 404</div></div></td>' +
						'<td><div class="wpbl-cellstack"><div class="l1">' + (online(v.t_last, now) ? ('<span class="wpbl-live-dot"></span>' + T('En la web')) : F.ago(v.t_last)) + ('</div><div class="l2">' + T('Desde') + ' ') + F.dt(v.t_first, 'day') + '</div></div></td>' +
						'<td class="r"><div class="wpbl-rowbtns">' + (v.listed === 'block' ? ('<span class="wpbl-badge crit">' + T('Bloqueado') + '</span>') : v.listed === 'allow' ? ('<span class="wpbl-badge ok">' + T('Permitido') + '</span>') : '') + '<button class="wpbl-btn xs primary" data-vact="' + v.id + ('">' + T('Acciones') + '</button></div></td></tr>');
				}).join('') + '</tbody></table>' + pager(r);
			S.emit('visitors:select', sec, [], box._rows);
		});
	}
	function pager(r) {
		var pages = Math.max(1, Math.ceil(r.total / r.per));
		return ('<div class="wpbl-pager"><span>' + T('Página') + ' ') + r.page + ' ' + T('de') + ' ' + pages + '</span><span class="wpbl-right">' + (r.page > 1 ? '<button class="wpbl-btn sm" data-page="' + (r.page - 1) + ('">' + T('← Anterior') + '</button>') : '') + (r.page < pages ? '<button class="wpbl-btn sm" data-page="' + (r.page + 1) + ('">' + T('Siguiente →') + '</button>') : '') + '</span></div>';
	}

	/* ---- Visitor drawer ---- */
	function visitor(id) {
		var dr = S.drawer(('<h3>' + T('Cargando…') + '</h3>'), '<div class="wpbl-skeleton"><i></i><i></i></div>');
		S.api('visitor', { id: id }).then(function (r) {
			var v = r.visitor, off = r.tz_offset;
			dr.querySelector('.wpbl-drawer-head .wpbl-grow').innerHTML = '<div class="wpbl-id">' + H.avatar(v) + '<div><h3>' + esc(H.name(v)) + ' ' + H.verified(v.verified) + '</h3><div class="wpbl-row wpbl-gap-s wpbl-mt" style="margin-top:6px">' + danger(v.risk, v.verified) + H.cat(v.category) + seoBadge(v.category, v.verified) + H.risk(v.risk) + (r.listed ? '<span class="wpbl-badge ' + (r.listed === 'block' ? 'crit' : 'ok') + '">' + (r.listed === 'block' ? T('Bloqueado') : T('Permitido')) + '</span>' : '') + '</div></div></div>';
			var tm = r.times, cs = r.consumption, isOn = online(tm.last, tm.now);
			var lv = +v.verified === 3 ? 'high' : H.level(v.risk);
			var verdict = lv === 'high' ? H.callout('critical', T('Visitante peligroso'), (+v.verified === 3 ? (T('Se hace pasar por un buscador pero su DNS no es de Google/Bing.') + ' ') : '') + (T('Recomendado: bloquearlo. Señales:') + ' ') + r.flags.filter(function (f) { return f.weight > 0; }).map(function (f) { return esc(f.label); }).join(', ')) :
				lv === 'medium' ? H.callout('warning', T('Visitante sospechoso'), T('Tiene señales raras. Puedes ponerlo en seguimiento o aplicarle un desafío.')) :
				(v.category === 'search' || v.category === 'ads') ? H.callout('ok', T('Rastreador de posicionamiento'), T('Es un buscador') + (+v.verified === 2 ? (' ' + T('verificado por DNS')) : '') + '. ' + T('Déjalo pasar: rastrea tu web para que aparezcas en los resultados.')) :
				H.callout('ok', T('Sin peligro aparente'), v.is_bot == 1 ? T('Bot conocido sin comportamiento malicioso.') : T('Se comporta como una persona normal.'));
			var b = verdict + (r.watch ? '<div class="wpbl-mt">' + H.callout('info', (T('En seguimiento desde') + ' ') + F.dt(r.watch.since), esc(r.watch.note || T('Sin nota'))) + '</div>' : '') +
				'<div class="wpbl-grid wpbl-g4 wpbl-mt">' +
				'<div class="wpbl-card wpbl-kpi"><div class="wpbl-kpi-label">' + ic('clock') + (T('Conexión actual') + '</div><div class="wpbl-kpi-value" style="font-size:20px">') + (isOn ? T('En la web') : F.ago(tm.last)) + ('</div><div class="wpbl-kpi-foot">' + T('Entró a las') + ' ') + F.dt(tm.session, 'time') + (' ' + T('· lleva') + ' ') + onSite(tm.session, tm.last) + '</div></div>' +
				'<div class="wpbl-card wpbl-kpi"><div class="wpbl-kpi-label">' + ic('activity') + (T('Peticiones') + '</div><div class="wpbl-kpi-value" style="font-size:20px">') + F.num(v.hits) + '</div><div class="wpbl-kpi-foot">' + F.num(v.session_hits) + (' ' + T('en esta sesión ·') + ' ') + F.num(v.sessions) + (' ' + T('sesiones') + '</div></div>') +
				'<div class="wpbl-card wpbl-kpi"><div class="wpbl-kpi-label">' + ic('cpu') + (T('Consumo de servidor') + '</div><div class="wpbl-kpi-value" style="font-size:20px">') + F.dur(cs.rt_total / 1000) + ('</div><div class="wpbl-kpi-foot">' + T('de CPU PHP ·') + ' ') + F.pct(cs.share_rt, 1) + (' ' + T('del total en 24 h') + '</div></div>') +
				'<div class="wpbl-card wpbl-kpi"><div class="wpbl-kpi-label">' + ic('gauge') + (T('Peso en el tráfico') + '</div><div class="wpbl-kpi-value" style="font-size:20px">') + F.pct(cs.share_req, 1) + '</div><div class="wpbl-kpi-foot">' + F.num(cs.req_24h) + (' ' + T('peticiones en 24 h ·') + ' ') + cs.rt_avg + (' ' + T('ms de media') + '</div></div></div>') +
				('<div class="wpbl-card wpbl-mt"><div class="wpbl-card-head"><h3>' + T('Lo que ha hecho desde que entró') + '</h3><span class="wpbl-sub">' + T('sesión actual ·') + ' ') + r.current.length + (' ' + T('peticiones ·') + ' ') + onSite(tm.session, tm.last) + '</span></div><div class="wpbl-card-body tight"><table class="wpbl-table fit compact"><colgroup><col style="width:90px"><col><col style="width:150px"><col style="width:70px"></colgroup><tbody>' + r.current.slice().reverse().slice(0, 150).map(function (q) { return '<tr><td class="wpbl-small">' + F.dt(q.t, 'time') + ':' + ('0' + new Date(q.t * 1000).getUTCSeconds()).slice(-2) + '</td><td><span class="mono wpbl-small">' + esc(q.method) + '</span> <span class="wpbl-path">' + esc(q.path + (q.qs ? '?' + q.qs : '')) + '</span></td><td>' + H.status(q.status) + ' ' + H.action(q.action, +q.simulated) + '</td><td class="r wpbl-num wpbl-small">' + q.rt_ms + ' ms</td></tr>'; }).join('') + '</tbody></table></div></div>' +
				'<div class="wpbl-ua wpbl-mt">' + esc(v.ua || T('(sin user-agent)')) + '</div>';
			b += '<div class="wpbl-grid wpbl-g2 wpbl-mt"><div class="wpbl-card wpbl-card-body">' + H.kv([
				['IP', '<span class="mono">' + esc(v.ip) + '</span> <a href="#" data-copy="' + esc(v.ip) + '">' + ic('copy') + '</a>', 1],
				[T('País'), F.flag(v.country) + ' ' + esc(F.country(v.country)), 1],
				[T('ASN / proveedor'), v.asn || '—'], [T('Hostname (rDNS)'), v.rdns || '—'],
				[T('IP de datacenter'), +v.datacenter ? T('Sí') : T('No')], [T('Ejecuta JavaScript'), +v.js_ok ? T('Sí (señal humana)') : T('No / desconocido')],
				[T('Navegador / SO'), [v.browser, v.os, v.device].filter(Boolean).join(' · ') || '—'],
				[T('Red /24'), r.network.cidr + ' (' + r.network.ips + (' ' + T('IPs vistas)'))]
			]) + '</div><div class="wpbl-card wpbl-card-body">' + H.kv([
				[T('Primera visita'), F.dt(tm.first, 'sec')], [T('Última visita'), F.dt(tm.last, 'sec') + ' (' + F.ago(tm.last) + ')'], [T('Sesión actual desde'), F.dt(tm.session, 'sec')],
				[T('Peticiones'), F.num(v.hits)], [T('Sesiones'), F.num(v.sessions)], [T('Errores 404'), F.num(v.pages_404)], [T('Intentos de login'), F.num(v.login_posts)],
				[T('Bloqueos aplicados'), F.num(v.blocked)], [T('CPU PHP total'), F.num(cs.rt_total) + (' ' + T('ms (máx.') + ' ') + cs.rt_max + (' ' + T('ms)'))], [T('Errores generados'), F.num(cs.errors)], [T('Última URL'), '<span class="wpbl-path">' + esc(v.last_path) + '</span> ' + H.status(v.last_status), 1]
			]) + '</div></div>';
			b += ('<div class="wpbl-grid wpbl-g2 wpbl-mt"><div class="wpbl-card"><div class="wpbl-card-head"><h3>' + T('Señales de riesgo') + '</h3></div><div class="wpbl-card-body">') + (r.flags.length ? '<div class="wpbl-flags">' + r.flags.map(function (f) { return '<div class="f ' + (f.weight < 0 ? 'neg' : 'pos') + '"><span>' + esc(f.label) + '</span><b>' + (f.weight > 0 ? '+' : '') + f.weight + '</b></div>'; }).join('') + '</div>' : ('<p class="wpbl-muted" style="margin:0">' + T('Ninguna señal sospechosa.') + '</p>')) + '</div></div>' +
				('<div class="wpbl-card"><div class="wpbl-card-head"><h3>' + T('Horas de acceso') + '</h3><span class="wpbl-sub">' + T('hora local') + '</span></div><div class="wpbl-card-body"><div class="wpbl-chart" data-h></div></div></div></div>');
			b += ('<div class="wpbl-card wpbl-mt"><div class="wpbl-card-head"><h3>' + T('Actividad diaria (30 días)') + '</h3></div><div class="wpbl-card-body"><div class="wpbl-chart" data-days></div></div></div>');
			b += ('<div class="wpbl-grid wpbl-g2 wpbl-mt"><div class="wpbl-card"><div class="wpbl-card-head"><h3>' + T('Sesiones') + '</h3></div><div class="wpbl-card-body"><div class="wpbl-timeline">') + r.sessions.map(function (s) { return '<div class="s"><span class="wpbl-muted">' + F.dt(s.start) + '</span><span class="wpbl-trunc"><span class="wpbl-path">' + esc(s.entry) + '</span> → <span class="wpbl-path">' + esc(s.exit) + '</span></span><b class="wpbl-num">' + s.hits + (' ' + T('pet. ·') + ' ') + F.dur(s.end - s.start) + '</b></div>'; }).join('') + '</div></div></div>' +
				('<div class="wpbl-card"><div class="wpbl-card-head"><h3>' + T('URLs visitadas') + '</h3></div><div class="wpbl-card-body">') + H.bars(r.paths.map(function (p) { return { label: p.path, value: +p.n, ins: { type: 'path', value: p.path } }; })) + ('<div class="wpbl-label wpbl-mt">' + T('Códigos de respuesta') + '</div><div class="wpbl-row wpbl-gap-s" style="margin-top:6px">') + r.statuses.map(function (s) { return '<span class="wpbl-badge outline">' + H.status(s.status) + ' × ' + F.num(s.n) + '</span>'; }).join('') + '</div></div></div></div>';
			if (r.siblings.length) b += ('<div class="wpbl-card wpbl-mt"><div class="wpbl-card-head"><h3>' + T('Otros user-agents desde esta IP') + '</h3></div><div class="wpbl-card-body tight"><table class="wpbl-table compact"><tbody>') + r.siblings.map(function (s) { return '<tr class="clickable" data-sib="' + s.id + '"><td>' + esc(H.name(s)) + '<div class="wpbl-small wpbl-muted wpbl-trunc" style="max-width:500px">' + esc(s.ua) + '</div></td><td>' + H.risk(s.risk) + '</td><td class="r">' + F.num(s.hits) + '</td></tr>'; }).join('') + '</tbody></table></div></div>';
			b += ('<div class="wpbl-card wpbl-mt"><div class="wpbl-card-head"><h3>' + T('Últimas peticiones') + '</h3></div><div class="wpbl-card-body tight"><div class="wpbl-table-wrap" style="max-height:420px"><table class="wpbl-table compact"><thead><tr><th>' + T('Hora') + '</th><th>' + T('Método') + '</th><th>URL</th><th>' + T('Código') + '</th><th>' + T('Acción') + '</th><th class="r">ms</th></tr></thead><tbody>') + r.requests.map(function (q) { return '<tr><td class="wpbl-nowrap wpbl-small">' + F.dt(F.utc(q.ts), 'sec') + '</td><td class="mono">' + esc(q.method) + '</td><td><span class="wpbl-path" title="' + esc(q.path + (q.qs ? '?' + q.qs : '')) + '">' + esc(q.path + (q.qs ? '?' + q.qs : '')) + '</span></td><td>' + H.status(q.status) + '</td><td>' + H.action(q.action, +q.simulated) + (q.rule ? '<div class="wpbl-small wpbl-muted">' + esc(q.rule) + '</div>' : '') + '</td><td class="r wpbl-num">' + q.rt_ms + '</td></tr>'; }).join('') + '</tbody></table></div></div></div>';
			dr.querySelector('.wpbl-drawer-body').innerHTML = b;
            function paginateRows(container, size) {
                if (!container) return;
                var items = Array.from(container.children), page = 1, total = Math.ceil(items.length / size);
                if (total <= 1) return;
                var nav = d.createElement('div'); nav.className = 'wpbl-pager';
                var host = container.tagName === 'TBODY' ? container.closest('table') : container;
                host.insertAdjacentElement('afterend', nav);
                function draw() { items.forEach(function(el,i){el.style.display = i >= (page-1)*size && i < page*size ? '' : 'none';}); nav.innerHTML = pager({page:page,total:items.length,per:size}); }
                S.on(nav,'click','[data-page]',function(e,bt){page=+bt.dataset.page;draw();}); draw();
            }
            paginateRows(dr.querySelector('.wpbl-timeline'),20);
            paginateRows(dr.querySelector('[data-sib]') && dr.querySelector('[data-sib]').parentNode,20);

			var foot = '<button class="wpbl-btn primary" data-allact>' + ic('zap') + (T('Acciones…') + '</button>') + (+v.verified === 2 ? '' : '<button class="wpbl-btn danger" data-do="block">' + ic('ban') + (T('Bloquear') + '</button><button class="wpbl-btn" data-do="kick">') + ic('x') + (T('Cerrar sesión') + '</button>')) + '<button class="wpbl-btn" data-do="' + (r.watch ? 'unwatch' : 'watch') + '">' + ic('target') + (r.watch ? T('Dejar de vigilar') : T('Vigilar')) + '</button><span class="wpbl-right"></span><button class="wpbl-btn ghost" data-do="verify" title="' + esc(T('Consulta la IP de este visitante en el DNS de tu servidor.')) + '">' + ic('shieldCheck') + (T('Verificar DNS') + '</button><button class="wpbl-btn ghost" data-do="reset">' + T('Reiniciar riesgo') + '</button><button class="wpbl-btn ghost danger" data-do="delete">') + ic('trash') + '</button>';
			var f = d.createElement('div'); f.className = 'wpbl-drawer-foot'; f.innerHTML = foot; dr.appendChild(f);
			var hrs = []; for (var i = 0; i < 24; i++) hrs.push(i + 'h');
			C.bars(dr.querySelector('[data-h]'), { labels: hrs, height: 150, series: [{ name: T('Peticiones'), color: H.catColor(v.category), data: r.hours }] });
			C.bars(dr.querySelector('[data-days]'), { labels: r.days.map(function (x) { return x.d.slice(5); }), height: 150, series: [{ name: T('Peticiones'), color: '#257de0', data: r.days.map(function (x) { return +x.n; }) }] });
			S.on(dr, 'click', '[data-copy]', function (e, a) { e.preventDefault(); S.copy(a.dataset.copy); });
			S.on(dr, 'click', '[data-sib]', function (e, t) { visitor(t.dataset.sib); });
			S.on(dr, 'click', '[data-allact]', function () { var x = {}; for (var k in v) x[k] = v[k]; x.watched = !!r.watch; x.listed = r.listed; actions(x, function (a) { if (a !== 'details') visitor(id); }); });
			S.on(dr, 'click', '[data-do]', function(e,b){
                var a=b.dataset.do;
                if(a!=='verify'){S.upsell('act_'+a);return;}
                S.api('visitor_verify',{id:id}).then(function(res){dnsToast(res);visitor(id);});
            });
		});
	}
	S.visitor = visitor;

	/* ================= LIVE TRAFFIC ================= */
	var tf = { type: '', q: '' }, lastId = 0, paused = false, feedRows = {};
	S.route('traffic', {
		init: function (sec) {
			sec.innerHTML = ('<div class="wpbl-head"><div><h2><span class="wpbl-live-dot"></span> ' + T('Tráfico en vivo') + '</h2><p>' + T('Cada petición que llega a WordPress, actualizada cada 5 segundos. Pulsa una fila para ver qué está haciendo ese visitante o usa') + ' <b>' + T('Acciones') + '</b>.</p></div><div class="wpbl-row">') + exportBtn('all') + '<button class="wpbl-btn" data-pause>' + ic('pause') + (T('Pausar') + '</button></div></div><div data-pulse></div><div class="wpbl-card"><div class="wpbl-toolbar">') + H.seg('type', [['', T('Todo')], ['human', T('Humanos')], ['bot', T('Bots')], ['actions', T('Con acción')], ['blocked', T('Bloqueadas')], ['simulated', T('Simuladas')], ['errors', T('Errores')]], '') + '<div class="wpbl-search wpbl-right">' + ic('search') + ('<input class="wpbl-input" data-q placeholder="' + T('IP, URL, bot…') + '"></div></div>') +
				('<table class="wpbl-table fit compact"><colgroup><col style="width:27%"><col style="width:30%"><col style="width:17%"><col style="width:12%"><col style="width:14%"></colgroup><thead><tr><th>' + T('Visitante') + '</th><th>' + T('Qué está haciendo') + '</th><th>' + T('Conexión') + '</th><th>' + T('Riesgo') + '</th><th class="r">' + T('Opciones') + '</th></tr></thead><tbody data-rows></tbody></table></div>');
			S.bindSeg(sec, 'type', function (v) { tf.type = v; reset(sec); });
			sec.querySelector('[data-q]').addEventListener('input', S.debounce(function (e) { tf.q = e.target.value; reset(sec); }, 350));
			S.on(sec, 'click', '[data-pause]', function (e, b) { paused = !paused; b.innerHTML = paused ? ic('play') + T('Reanudar') : ic('pause') + T('Pausar'); S.emit('traffic:pause', paused); });
			S.trafficPaused = function () { return paused; };
			S.emit('traffic:init', sec, sec.querySelector('[data-pulse]'));
			S.on(sec, 'click', '[data-act]', function (e, b) { e.stopPropagation(); var r = feedRows[b.dataset.act]; actions({ id: r.visitor_id, ip: r.ip, bot_name: r.bot_name, browser: r.browser, os: r.os, category: r.category, risk: r.risk, verified: r.verified, watched: r.watched, listed: r.listed }, function () { reset(sec); }); });
			S.on(sec, 'click', 'tr[data-vid]', function (e, tr) { if (!e.target.closest('[data-act]')) visitor(tr.dataset.vid); });
			reset(sec);
			S.poll(function () { if (!paused && S.current() === 'traffic') feed(sec, true); }, 5000);
		}
	});
	function reset(sec) { lastId = 0; feedRows = {}; sec.querySelector('[data-rows]').innerHTML = ''; feed(sec, false); }
	function trafficRow(q, now) {
		feedRows[q.id] = q;
		var lv = +q.verified === 3 ? 'high' : H.level(q.risk);
		var on = online(+q.t_last, now);
		return '<tr class="clickable is-' + lv + '" data-vid="' + q.visitor_id + '">' +
			'<td><div class="who">' + H.avatar(q) + '<div class="wpbl-cellstack"><div class="l1">' + esc(H.name(q)) + ' ' + H.verified(q.verified) + (q.watched ? '<span class="wpbl-badge" style="background:#ede9fe;color:#5b21b6">' + ic('target') + (T('Vigilado') + '</span>') : '') + '</div><div class="l2"><span class="wpbl-flag">' + F.flag(q.country) + '</span><span class="mono">' + esc(q.ip) + '</span>' + '<span data-ins-type="category" data-ins-value="' + esc(q.category) + '" class="clickable">' + H.cat(q.category) + '</span>' + seoBadge(q.category, q.verified) + (q.listed === 'block' ? ('<span class="wpbl-badge crit">' + T('Bloqueado') + '</span>') : '') + '</div></div></div></td>' +
			'<td><div class="wpbl-cellstack"><div class="l1"><span class="mono wpbl-small">' + esc(q.method) + '</span>' + H.status(q.status) + H.action(q.action, +q.simulated) + '</div><span class="wpbl-path clickable" data-ins-type="path" data-ins-value="' + esc(q.path) + '" title="' + esc(q.path + (q.qs ? '?' + q.qs : '')) + '">' + esc(q.path + (q.qs ? '?' + q.qs : '')) + '</span>' + (q.rule ? ('<div class="l2">' + T('Regla:') + ' ') + esc(q.rule) + '</div>' : '') + '</div></td>' +
			'<td><div class="wpbl-cellstack"><div class="l1">' + F.dt(+q.t, 'sec') + '</div><div class="l2">' + (on ? ('<span class="wpbl-live-dot"></span>' + T('En la web')) : (T('Visto') + ' ') + F.ago(+q.t_last)) + ('</div><div class="l2">' + T('Lleva') + ' ') + onSite(+q.t_session, +q.t_last) + ' · ' + F.num(q.session_hits) + (' ' + T('pet. en esta sesión') + '</div></div></td>') +
			'<td><div class="wpbl-cellstack">' + danger(q.risk, q.verified) + H.risk(q.risk) + '</div></td>' +
			'<td class="r"><div class="wpbl-rowbtns"><button class="wpbl-btn xs" data-vd="' + q.visitor_id + '">' + ic('eye') + (T('Detalles') + '</button><button class="wpbl-btn xs primary" data-act="') + q.id + ('">' + T('Acciones') + '</button></div></td></tr>');
	}
	function feed(sec, incremental) {
		// The live feed retains the latest 200 requests for browser performance.
		S.api('requests', { type: tf.type, q: tf.q, after: incremental ? lastId : 0 }, { silent: true }).then(function (r) {
			var tb = sec.querySelector('[data-rows]');
			if (!r.rows.length) { if (!incremental) tb.innerHTML = '<tr><td colspan="5">' + H.empty(T('Sin peticiones todavía'), T('Aparecerán aquí en cuanto alguien visite la web.')) + '</td></tr>'; return; }
			if (!incremental || tb.querySelector('.wpbl-empty')) tb.innerHTML = '';
			r.rows.forEach(function (q) { lastId = Math.max(lastId, +q.id); });
			tb.insertAdjacentHTML('afterbegin', r.rows.map(function (q) { return trafficRow(q, r.now); }).join(''));
			while (tb.children.length > 200) tb.lastElementChild.remove();
		});
	}

	/* ================= THREAT CONTROL ================= */
	var thSec = null;
	S.route('threats', {
		init: function (sec) {
			thSec = sec;
			sec.innerHTML = ('<div class="wpbl-head"><div><h2>' + T('Control de amenazas') + '</h2><p>' + T('Solo lo peligroso. Sigue los pasos de arriba abajo: cada caja corta de raíz un tipo de amenaza con un clic. Nada de esto bloquea a Google ni a tus visitantes reales.') + '</p></div><div class="wpbl-row">') + exportBtn('threats', T('Exportar amenazas para IA')) + '<button class="wpbl-btn icon" data-r>' + ic('refresh') + '</button></div></div><div data-body><div class="wpbl-skeleton"><i></i><i></i></div></div>';
			S.on(sec, 'click', '[data-r]', loadThreats);
			S.on(sec, 'click', '[data-step]', function (e, b) { S.upsell("threat_step"); });
			S.on(sec, 'click', '[data-ap]', function (e, b) { S.upsell("autopilot"); });
			S.on(sec, 'click', '[data-tact]', function (e, b) { e.stopPropagation(); actions(sec._rows[b.dataset.tact], loadThreats); });
			S.on(sec, 'click', 'tr[data-vid]', function (e, tr) { if (!e.target.closest('[data-tact]')) visitor(tr.dataset.vid); });
			S.on(sec, 'click', '[data-godiag2]', function () { S.go('diagnostics'); });
			S.on(sec, 'click', '[data-unwatch]', function (e, b) { S.upsell("visitor_action"); });
			loadThreats();
		},
		show: function () { loadThreats(); }
	});
	function loadThreats() { S.api('threats').then(renderThreats); }
	function renderThreats(r) {
		var b = thSec.querySelector('[data-body]'), c = r.counts;
		var pct = r.score, circ = 2 * Math.PI * 42, col = pct >= 80 ? '#16a34a' : pct >= 50 ? '#f59e0b' : '#dc2626';
		var h = apCard(r.autopilot || {}) + '<div class="wpbl-grid wpbl-g-1-2"><div class="wpbl-card wpbl-card-body wpbl-score-card"><div class="wpbl-score"><div class="wpbl-ring"><svg viewBox="0 0 96 96"><circle cx="48" cy="48" r="42" fill="none" stroke="#eef1f6" stroke-width="9"/><circle cx="48" cy="48" r="42" fill="none" stroke="' + col + '" stroke-width="9" stroke-linecap="round" stroke-dasharray="' + (circ * pct / 100).toFixed(1) + ' ' + circ.toFixed(1) + '"/></svg><b>' + (r.score_available ? pct + '%' : '—') + ('</b></div><div><h3 style="font-size:16px">' + T('Tráfico de bajo riesgo') + '</h3><p class="wpbl-muted" style="margin:4px 0 0">') + (r.score_available ? T('Porcentaje de peticiones registradas con riesgo inferior a 50 en 7 días. No mide la protección del sitio.') : T('Sin datos suficientes.')) + '</p></div></div></div>' +
			'<div class="wpbl-grid wpbl-g4">' + [['alert', T('Peligrosos (30 días)'), c.dangerous, '#dc2626'], ['ban', T('Sin bloquear'), c.unlisted, '#f59e0b'], ['globe', T('Redes atacantes'), c.ranges, '#6a4ce2'], ['target', T('En seguimiento'), c.watched, '#257de0']].map(function (k) { return '<div class="wpbl-card wpbl-kpi"><div class="wpbl-kpi-label">' + ic(k[0]) + k[1] + '</div><div class="wpbl-kpi-value" style="color:' + k[3] + '">' + F.num(k[2]) + '</div></div>'; }).join('') + '</div></div>';
		h += '<h3 class="wpbl-section-title">' + ic('shieldCheck') + (T('Protección paso a paso') + ' <small>' + T('Funciones disponibles en el plugin Pro independiente') + '</small></h3><div class="wpbl-steps">') + r.steps.map(function (st, i) {
			var warn = st.safe ? '' : st.text;
			return '<div class="wpbl-step ' + st.level + (st.done ? ' done' : '') + '"><span class="num">' + (st.done ? ic('check') : i + 1) + '</span><div><h4>' + esc(st.title) + (st.optional ? (' <span class="wpbl-badge outline">' + T('Opcional') + '</span>') : '') + '</h4><p>' + esc(st.text) + '</p><div class="meta">' + esc(st.meta) + '</div>' + (st.items && Object.keys(st.items).length ? '<div class="wpbl-row wpbl-gap-s wpbl-mt">' + Object.keys(st.items).map(function (n) { return '<span class="wpbl-badge outline mono">' + esc(n) + ' · ' + st.items[n] + (' ' + T('IPs') + '</span>'); }).join('') + '</div>' : '') + '</div>' +
				(st.pro ? '<button class="wpbl-btn grad" data-step="' + st.key + '">' + ic('lock') + T('Activar con Pro') + '</button>' : st.done && !st.repeat ? '<span class="wpbl-badge ok">' + ic(st.auto ? 'zap' : 'check') + ((st.auto ? T('Automático') : T('Hecho')) + '</span>') : '<button class="wpbl-btn ' + (st.level === 'critical' ? 'grad' : 'primary') + '" data-step="' + st.key + '"' + (warn ? ' data-warn="' + esc(warn) + '"' : '') + '>' + (st.repeat ? T('Crear regla') : T('Aplicar')) + '</button>') + '</div>';
		}).join('') + '</div>';
		h += '<div data-intel></div>';
		h += '<div data-auto></div>';
		h += '<div data-aphist></div>';
		h += '<div data-sav></div>';
		thSec._rows = {};
		h += '<h3 class="wpbl-section-title">' + ic('alert') + (T('Visitantes peligrosos y sospechosos') + '</h3><div class="wpbl-card"><div class="wpbl-card-head"><h3>' + T('Listado') + '</h3><span class="wpbl-sub">') + F.num(r.rows.length) + (' ' + T('en los últimos 30 días · sin buscadores verificados') + '</span>') + (r.rows.length > 8 ? ('<div class="wpbl-right"><button type="button" class="wpbl-btn sm icon wpbl-expand" data-expand title="' + T('Ampliar / reducir la lista') + '">') + ic('download') + '</button></div>' : '') + '</div><div class="wpbl-scrollbox" data-scroll>';
		h += r.rows.length ? ('<table class="wpbl-table fit compact"><colgroup><col style="width:32%"><col style="width:26%"><col style="width:14%"><col style="width:13%"><col style="width:15%"></colgroup><thead><tr><th>' + T('Visitante') + '</th><th>' + T('Qué ha hecho') + '</th><th>' + T('Riesgo') + '</th><th>' + T('Última vez') + '</th><th class="r">' + T('Opciones') + '</th></tr></thead><tbody>') + r.rows.map(function (v) {
			thSec._rows[v.id] = v;
			var lv = +v.verified === 3 ? 'high' : H.level(v.risk);
			return '<tr class="clickable is-' + lv + '" data-vid="' + v.id + '"><td><div class="who">' + H.avatar(v) + '<div class="wpbl-cellstack"><div class="l1">' + esc(H.name(v)) + ' ' + H.verified(v.verified) + (v.watched ? ('<span class="wpbl-badge" style="background:#ede9fe;color:#5b21b6">' + T('Vigilado') + '</span>') : '') + '</div><div class="l2"><span class="wpbl-flag">' + F.flag(v.country) + '</span><span class="mono">' + esc(v.ip) + '</span>' + H.cat(v.category) + '</div></div></div></td>' +
				'<td><div class="wpbl-cellstack"><div class="l1">' + H.flags(v.flags, 2) + '</div><div class="l2">' + F.num(v.hits) + (' ' + T('pet. ·') + ' ') + F.num(v.pages_404) + ' 404 · ' + F.num(v.login_posts) + ' logins</div></div></td>' +
				'<td><div class="wpbl-cellstack">' + danger(v.risk, v.verified) + H.risk(v.risk) + '</div></td>' +
				'<td class="wpbl-small">' + F.ago(F.utc(v.last_seen)) + '</td>' +
				'<td class="r"><div class="wpbl-rowbtns">' + (v.listed === 'block' ? ('<span class="wpbl-badge crit">' + T('Bloqueado') + '</span>') : '') + '<button class="wpbl-btn xs primary" data-tact="' + v.id + ('">' + T('Acciones') + '</button></div></td></tr>');
		}).join('') + '</tbody></table>' : H.empty(T('Ninguna amenaza activa'), T('No hay visitantes peligrosos en los últimos 30 días.'), 'shieldCheck');
		h += '</div></div>';
		h += '<h3 class="wpbl-section-title">' + ic('target') + (T('Investigación y seguimiento') + '</h3><div class="wpbl-card"><div class="wpbl-card-head"><h3>' + T('Visitantes vigilados') + '</h3><span class="wpbl-sub">' + T('visitantes que has marcado para vigilar · usa "Acciones → Investigar y monitorear"') + '</span></div><div class="wpbl-card-body">') +
			(r.watch.length ? '<div class="wpbl-stack">' + r.watch.map(function (w2) {
				var v = w2.visitor || {}, st = w2.stats || {};
				return '<div class="wpbl-card wpbl-card-body" style="box-shadow:none"><div class="wpbl-row between"><div class="wpbl-row">' + (v.id ? H.avatar(v) : '') + '<div><b>' + esc(v.id ? H.name(v) : w2.ip) + '</b> <span class="mono wpbl-small">' + esc(w2.ip) + '</span> ' + (v.risk != null ? danger(v.risk, v.verified) : '') + (w2.listed === 'block' ? (' <span class="wpbl-badge crit">' + T('Bloqueado') + '</span>') : '') + ('<div class="wpbl-small wpbl-muted">' + T('Vigilado desde') + ' ') + F.dt(w2.info.since) + (w2.info.note ? ' · “' + esc(w2.info.note) + '”' : '') + '</div></div></div><div class="wpbl-row">' + (v.id ? '<button class="wpbl-btn sm" data-vid2="' + v.id + ('">' + T('Ver todo') + '</button><button class="wpbl-btn sm primary" data-tact="') + v.id + ('">' + T('Acciones') + '</button>') : '') + '<button class="wpbl-btn sm ghost" data-unwatch="' + (v.id || 0) + ('">' + T('Dejar de vigilar') + '</button></div></div>') +
					'<div class="wpbl-grid wpbl-g4 wpbl-mt">' + [[T('Peticiones desde que lo vigilas'), F.num(st.n)], [T('Errores 404'), F.num(st.s404)], [T('Acciones del cortafuegos'), F.num(st.acted)], [T('Última actividad'), st.last ? F.ago(F.utc(st.last)) : '—']].map(function (k) { return '<div><div class="wpbl-small wpbl-muted">' + k[0] + '</div><b>' + k[1] + '</b></div>'; }).join('') + '</div>' +
					(w2.last.length ? '<div class="wpbl-mt wpbl-small">' + w2.last.map(function (q) { return '<div class="wpbl-row wpbl-gap-s"><span class="wpbl-muted">' + F.dt(F.utc(q.ts), 'sec') + '</span><span class="mono">' + esc(q.method) + '</span><span class="wpbl-path" style="max-width:420px">' + esc(q.path) + '</span>' + H.status(q.status) + '</div>'; }).join('') + '</div>' : '') + '</div>';
			}).join('') + '</div>' : ('<p class="wpbl-muted" style="margin:0">' + T('Todavía no vigilas a nadie.') + '</p>')) + '</div></div>';
		b.innerHTML = h;
		thSec._rows = thSec._rows || {};
		r.watch.forEach(function (w2) { if (w2.visitor && w2.visitor.id) { var x = w2.visitor; x.ip = w2.ip; x.watched = true; x.listed = w2.listed; thSec._rows[x.id] = thSec._rows[x.id] || x; } });
		S.on(b, 'click', '[data-vid2]', function (e, bt) { visitor(bt.dataset.vid2); });
		var ex = b.querySelector('[data-expand]');
		if (ex) ex.onclick = function () { var sb = b.querySelector('[data-scroll]'); var open = sb.classList.toggle('is-open'); ex.classList.toggle('is-open', open); ex.title = open ? T('Reducir la lista') : T('Ampliar la lista'); if (!open) sb.scrollTop = 0; };
		setBadge(r.badge);
		loadAuto(b.querySelector('[data-auto]'));
		loadSavings(b.querySelector('[data-sav]'));
		S.emit('threats:render', b, r);
	}

	/* ---- Autopilot ---- */
	function proLink(label) { return '<a class="wpbl-btn grad" href="' + esc(D.free.url) + '" target="_blank" rel="noopener noreferrer">' + ic('lock') + esc(label) + '</a>'; }
	function apCard() {
		return '<div class="wpbl-ap off"><div class="wpbl-ap-ico">' + ic('zap') + '</div><div class="wpbl-ap-txt"><h3>' + T('Piloto automático') + ' <span class="wpbl-badge outline">PRO</span></h3><p>' + T('Protección automática disponible en el plugin Pro independiente.') + '</p></div><div class="wpbl-ap-act">' + proLink(T('Ver Pro')) + '</div></div>';
	}

	function setBadge(n) {
		var el = d.querySelector('[data-badge]');
		if (!el || n == null) return;
		el.textContent = n > 999 ? '999+' : F.num(n);
		el.hidden = !n;
	}
	S.setBadge = setBadge;

	/* ---- Automation ---- */
	function loadAuto(box) {
		if (!box) return;
		var features = [['Bloqueo automático','Umbral de riesgo y duración del bloqueo'], ['Buscadores falsos','Protección contra suplantaciones'], ['Avisos por email','Frecuencia y destinatarios configurables en Pro']];
		box.innerHTML = '<h3 class="wpbl-section-title">' + ic('zap') + T('Protección automática') + ' <i class="wpbl-pro-tag">PRO</i></h3><div class="wpbl-grid wpbl-g2"><div class="wpbl-card wpbl-card-body">' + features.map(function(f){return '<div class="wpbl-toggle-row"><div><strong>' + esc(T(f[0])) + '</strong><p>' + esc(T(f[1])) + '</p></div><span class="wpbl-badge outline">PRO</span></div>';}).join('') + '<div class="wpbl-row wpbl-mt">' + proLink(T('Ver Pro')) + '</div></div><div class="wpbl-card"><div class="wpbl-card-head"><h3>' + T('Bloqueos automáticos') + '</h3></div><div class="wpbl-card-body">' + H.empty(T('Disponible en Pro'), T('Esta edición únicamente analiza tráfico.'), 'shieldCheck') + '</div></div></div>';
	}

	/* ---- Resource savings ---- */
	var savRange = '7d';
	function loadSavings(box) {
		if (!box) return;
		if (!box.innerHTML) box.innerHTML = '<div class="wpbl-skeleton"><i></i></div>';
		S.api('savings', { range: savRange }, { silent: true }).then(function (r) { renderSavings(box, r); }).catch(function (e) { box.innerHTML = H.callout('warning', T('No se pudo calcular el ahorro'), esc(e.message)); });
	}
	function renderSavings(box, r) {
		var sv = r.saved, pt = r.potential, bl = r.baseline, tot = r.total, sim = r.mode !== 'protect';
		var main = sim ? pt : sv;
		var cpu = function (ms) { return ms >= 3600000 ? F.num(ms / 3600000, 1) + ' h' : ms >= 60000 ? F.num(ms / 60000, 1) + ' min' : F.num(ms / 1000, 1) + ' s'; };
		var memTot = function (kb) { return F.bytes(kb * 1024); };
		var share = function (a, b) { return b ? F.pct(a / (b + a) * 100, 1) : '—'; };
		var tile = function (icn, label, val, foot, color) { return '<div class="wpbl-card wpbl-kpi"><div class="wpbl-kpi-label">' + ic(icn) + label + '</div><div class="wpbl-kpi-value"' + (color ? ' style="color:' + color + '"' : '') + '>' + val + '</div><div class="wpbl-kpi-foot">' + foot + '</div></div>'; };
		var h = '<h3 class="wpbl-section-title">' + ic('zap') + (T('Ahorro de recursos') + ' ') + (sim ? ('<span class="wpbl-badge info">' + T('Estimación: aún estás en modo monitor') + '</span>') : ('<span class="wpbl-badge ok">' + T('Ahorro real') + '</span>')) + ('</h3><div class="wpbl-sav-head"><p class="wpbl-muted wpbl-small">' + T('Cada petición bloqueada es una página que WordPress no tiene que generar. Calculado con el coste medio real medido en tu servidor.') + '</p>') + H.seg('sav', [['24h', T('24 h')], ['7d', T('7 días')], ['30d', T('30 días')]], savRange) + '</div>';
		if (sim && pt.requests) h += H.callout('info', T('Esto es lo que ahorrarías'), (T('En modo monitor no se bloquea nada. Si activas Protección, dejarías de servir') + ' ') + F.num(pt.requests) + (' ' + T('peticiones de bots y atacantes en este periodo.')), ('<button class="wpbl-btn sm grad" data-step="protect">' + T('Activar protección') + '</button>')) + '<div class="wpbl-mt"></div>';
		h += '<div class="wpbl-grid wpbl-g6">' +
			tile('ban', T('Peticiones evitadas'), F.compact(main.requests), share(main.requests, tot.requests - main.requests) + (' ' + T('de todo el tráfico ·') + ' ') + F.num(main.ips) + (' ' + T('IPs')), '#6a4ce2') +
			tile('cpu', T('Tiempo de CPU ahorrado'), cpu(main.cpu_ms), (sim ? T('potencial') : F.compact(r.per_day.cpu_ms / 1000) + (' ' + T('s/día'))) + ' · ' + share(main.cpu_ms, tot.cpu_ms) + (' ' + T('del total')), '#257de0') +
			tile('db', T('Consultas MySQL evitadas'), F.compact(main.queries), (sim ? T('potencial') : F.compact(r.per_day.queries) + T('/día')) + ' · ' + share(main.queries, tot.queries) + (' ' + T('del total')), '#00b894') +
			tile('mem', T('Memoria PHP no usada'), memTot(main.mem_kb), (T('acumulada ·') + ' ') + F.bytes(main.mem_per_req_kb * 1024) + (' ' + T('menos por petición')), '#f47230') +
			tile('activity', T('Peticiones/día evitadas'), F.compact(sim ? main.requests / Math.max(1, { '24h': 1, '7d': 7, '30d': 30 }[savRange]) : r.per_day.requests), T('media diaria')) +
			tile('gauge', T('Coste medio de una página'), F.num(bl.rt_ms, 0) + ' ms', F.bytes(bl.mem_kb * 1024) + (' ' + T('RAM ·') + ' ') + F.num(bl.queries, 0) + ' ' + T('consultas')) +
			'</div>';
		h += ('<div class="wpbl-grid wpbl-g-2-1 wpbl-mt"><div class="wpbl-card"><div class="wpbl-card-head"><h3>' + T('Peticiones bloqueadas en el tiempo') + '</h3><div class="wpbl-right wpbl-legend"><span><i style="background:#6a4ce2"></i>' + T('Bloqueadas') + '</span><span><i style="background:#257de0"></i>' + T('Simuladas') + '</span></div></div><div class="wpbl-card-body"><div class="wpbl-chart" data-st></div></div></div>') +
			('<div class="wpbl-card"><div class="wpbl-card-head"><h3>' + T('CPU ahorrada por periodo') + '</h3></div><div class="wpbl-card-body"><div class="wpbl-chart" data-sc></div></div></div></div>');
		var A = { block: T('Bloqueo'), ban: T('Ban'), challenge: T('Desafío'), throttle: T('Freno (429)') };
		h += '<div class="wpbl-grid wpbl-g3 wpbl-mt">' +
			('<div class="wpbl-card"><div class="wpbl-card-head"><h3>' + T('Qué reglas ahorran más') + '</h3></div><div class="wpbl-card-body">') + (r.by_rule.length ? H.bars(r.by_rule.map(function (x) { return { label: x.name || (x.rule_id == 0 ? T('Lista negra / ban manual') : T('Regla #') + x.rule_id), value: +x.n, color: '#6a4ce2', display: F.compact(x.n) + ' · ' + cpu(x.n * bl.rt_ms) }; })) : ('<p class="wpbl-muted" style="margin:0">' + T('Todavía nada bloqueado.') + '</p>')) + '</div></div>' +
			('<div class="wpbl-card"><div class="wpbl-card-head"><h3>' + T('Por tipo de visitante y acción') + '</h3></div><div class="wpbl-card-body">') + H.bars(r.by_cat.map(function (x) { return { label: H.catLabel(x.category), value: +x.n, ins: { type: 'category', value: x.category }, color: H.catColor(x.category), display: F.compact(x.n) }; })) + '<div class="wpbl-row wpbl-gap-s wpbl-mt">' + r.by_action.map(function (x) { return '<span class="wpbl-badge outline">' + (A[x.action] || x.action) + (+x.simulated ? (' ' + T('(sim.)')) : '') + ': ' + F.num(x.n) + '</span>'; }).join('') + '</div></div></div>' +
			('<div class="wpbl-card"><div class="wpbl-card-head"><h3>' + T('Mayores ahorros por visitante') + '</h3></div><div class="wpbl-card-body">') + (r.top.length ? H.bars(r.top.map(function (x) { return { label: (x.bot_name || x.browser || '') + ' ' + x.ip, value: +x.n, pre: '<span class="wpbl-flag">' + F.flag(x.country) + '</span>', color: '#ec4647', display: F.compact(x.n) + ' · ' + cpu(x.n * bl.rt_ms) }; })) : ('<p class="wpbl-muted" style="margin:0">' + T('Sin datos.') + '</p>')) + '</div></div></div>';
		var stillRt = r.still.reduce(function (a, x) { return a + (+x.rt || 0); }, 0);
		h += ('<div class="wpbl-card wpbl-mt"><div class="wpbl-card-head"><h3>' + T('Lo que aún te cuestan los bots que dejas pasar') + '</h3><span class="wpbl-sub">') + cpu(stillRt) + ' de CPU (' + share(stillRt, tot.cpu_ms - stillRt) + (' ' + T('del total) · aquí está tu margen de ahorro') + '</span></div><div class="wpbl-card-body tight"><table class="wpbl-table fit compact"><thead><tr><th>' + T('Tipo') + '</th><th class="r">' + T('Peticiones') + '</th><th class="r">CPU</th><th class="r">' + T('Consultas MySQL') + '</th><th class="r">' + T('RAM media') + '</th><th>' + T('Consejo') + '</th></tr></thead><tbody>') +
			r.still.map(function (x) {
				var tip = { search: T('Necesarios para el SEO: no tocar.'), ads: T('Necesarios si usas anuncios.'), ai: T('Bloquéalos en el paso "Crawlers de IA" si no te aportan.'), seo: T('Frénalos con la regla "Frenar herramientas SEO".'), tool: T('Bloquea scripts en el paso "Frenar scrapers" (revisa webhooks).'), bot: T('Activa "Bloquear bots no identificados".'), scanner: T('Deberían estar bloqueados: activa el escudo básico.'), social: T('Útiles para compartir enlaces.'), monitor: T('Tus servicios de monitorización.'), feed: T('Lectores RSS de tus suscriptores.'), archiver: T('Opcional: archivo de la web.') }[x.category] || '';
				return '<tr class="clickable" data-ins-type="category" data-ins-value="' + esc(x.category) + '"><td>' + H.cat(x.category) + '</td><td class="r wpbl-num">' + F.num(x.n) + '</td><td class="r wpbl-num">' + cpu(+x.rt) + '</td><td class="r wpbl-num">' + F.compact(x.q) + '</td><td class="r wpbl-num">' + F.bytes((+x.mem || 0) * 1024) + '</td><td class="wpbl-small wpbl-muted">' + tip + '</td></tr>';
			}).join('') + '</tbody></table></div><div class="wpbl-card-foot">' + T('Cálculo: peticiones bloqueadas × coste medio de una página servida') + ' (' + F.num(bl.rt_ms, 0) + (' ' + T('ms,') + ' ') + F.bytes(bl.mem_kb * 1024) + ', ' + F.num(bl.queries, 1) + (' ' + T('consultas; medido sobre') + ' ') + F.num(bl.samples) + (' ' + T('peticiones') + ' ') + (bl.source === 'bots' ? T('de bots') : 'reales') + (T(') menos lo que costó responder con el bloqueo. Las métricas de memoria y consultas se miden desde la versión 2.2.') + '</div></div>');
		box.innerHTML = h;
		var tl = r.timeline, fx = function (t) { return F.dt(t, r.bucket >= 86400 ? 'day' : (r.bucket >= 21600 ? 'day' : 'time')); };
		C.bars(box.querySelector('[data-st]'), { labels: tl.t, stacked: true, height: 210, xFmt: fx, tipTitle: function (t) { return F.dt(t); }, series: [{ name: T('Bloqueadas'), color: '#6a4ce2', data: tl.blocked }, { name: T('Simuladas'), color: '#257de0', data: tl.simulated }] });
		C.bars(box.querySelector('[data-sc]'), { labels: tl.t, height: 210, xFmt: fx, tipTitle: function (t) { return F.dt(t); }, yFmt: function (v) { return F.num(v, v < 10 ? 1 : 0) + ' s'; }, series: [{ name: T('CPU ahorrada'), color: '#257de0', data: tl.cpu, fmt: function (v) { return F.num(v, 1) + ' s'; } }] });
		if (!box._bound) { box._bound = 1; S.bindSeg(box, 'sav', function (v) { savRange = v; loadSavings(box); }); }
	}

	/* ================= RULES ================= */
	var rulesSec = null;
	S.route('rules', {
		init: function (sec) {
			rulesSec = sec;
			sec.innerHTML = ('<div class="wpbl-head"><div><h2>' + T('Reglas') + '</h2><p>' + T('Se evalúan en orden de prioridad; la primera acción final (permitir, bloquear, desafío, frenar, banear) gana. Los buscadores verificados, robots.txt y sitemaps siempre pasan en modo SEO seguro.') + '</p></div><div class="wpbl-row"><button class="wpbl-btn" data-reset>' + T('Restaurar reglas recomendadas') + '</button><a class="wpbl-btn" href="') + D.postUrl + '?action=wpbl_rules_export&nonce=' + D.nonce + '">' + ic('download') + (T('Exportar') + '</a><button class="wpbl-btn" data-import>') + ic('upload') + (T('Importar') + '</button><button class="wpbl-btn grad" data-new>') + ic('plus') + (T('Nueva regla') + '</button></div></div><div data-body></div>');
			S.on(sec, 'click', '[data-new]', function () { newRule(); });
			S.on(sec, 'click', '[data-dup]', function (e, b) {
				var r = meta.rules.filter(function (x) { return x.id == b.dataset.dup; })[0]; if (!r) return;
				editor({ name: r.name + ' (' + T('copia') + ')', description: r.description, enabled: 0, priority: r.priority, match_type: r.match_type, action: r.action, param: r.param, conditions: JSON.parse(JSON.stringify(r.conditions)) });
			});
			S.on(sec, 'click', '[data-restore]', function (e, b) { S.upsell("rule_restore"); });
			S.on(sec, 'click', '[data-edit]', function (e, b) { editor(meta.rules.filter(function (r) { return r.id == b.dataset.edit; })[0]); });
			S.on(sec, 'click', '[data-del]', function (e, b) { S.upsell("rule_delete"); });
			S.on(sec, 'change', '[data-tog]', function (e, i) { S.upsell("rule_toggle"); });
			S.on(sec, 'click', '[data-reset]', function () { S.upsell("rules_reset"); });
			S.on(sec, 'click', '[data-import]', function () { S.upsell("rules_import"); });
			loadRules();
		},
		show: function () { loadRules(); }
	});
	function loadRules() { S.api('rules').then(function (r) { meta = r; renderRules(); }); }
	function condText(c) {
		var f = meta.fields[c.f] || { label: c.f }, o = meta.operators[c.o] || c.o, v = c.v;
		if (Array.isArray(v)) v = v.map(function (x) { return f.options && f.options[x] ? f.options[x] : x; }).join(', ');
		else if (c.o === 'is') v = v ? T('sí') : T('no');
		else if (f.options && f.options[v]) v = f.options[v];
		return '<span class="wpbl-cond"><b>' + esc(f.label) + '</b> ' + esc(o) + (v !== '' && v != null ? ' <code>' + esc(v) + '</code>' : '') + '</span>';
	}
	function renderRules() {
		var groups = { seo: 'SEO', security: T('Seguridad'), quality: T('Calidad de tráfico'), performance: T('Rendimiento'), content: T('Contenido / IA'), custom: T('Tus reglas') };
		var b = rulesSec.querySelector('[data-body]');
		if (meta.mode !== 'protect') b.innerHTML = H.callout('info', T('Las reglas están en simulación'), (T('Estás en modo') + ' ') + (meta.mode === 'monitor' ? T('Monitor') : T('Off')) + T(': las coincidencias se registran como "Bloquearía" sin bloquear a nadie.'));
		else b.innerHTML = '';
		var gl = (meta.guard || []).filter(function (g) { return !g.restored && g.t > Date.now() / 1000 - 7 * 86400; });
		if (gl.length) b.innerHTML += '<div class="wpbl-mt">' + H.callout('warning', T('Reglas desactivadas automáticamente por seguridad'), T('Empezaron a bloquear tráfico legítimo (personas reales o buscadores verificados), así que se han apagado solas. Revísalas antes de reactivarlas.') +
			'<div class="wpbl-stack wpbl-mt">' + gl.map(function (g) { return '<div class="wpbl-row between"><span><b>' + esc(g.name) + '</b> · ' + F.num(g.legit) + ' ' + T('peticiones legítimas') + ' (' + F.num(g.legit_ips) + ' IPs) · ' + F.ago(g.t) + '</span><span class="wpbl-row"><button type="button" class="wpbl-btn sm" data-edit="' + g.id + '">' + T('Revisar') + '</button><button type="button" class="wpbl-btn sm" data-restore="' + g.id + '">' + T('Reactivar igualmente') + '</button></span></div>'; }).join('') + '</div>') + '</div>';
		b.innerHTML += '<div class="wpbl-card wpbl-mt">' + meta.rules.map(function (r) {
			var a = meta.actions[r.action] || { short: r.action };
			return '<div class="wpbl-rule' + (r.enabled ? '' : ' is-off') + '">' + '<label class="wpbl-toggle"><input type="checkbox" data-tog="' + r.id + '"' + (r.enabled ? ' checked' : '') + (r.locked ? ' disabled' : '') + '><span class="tr"></span></label>' +
				'<div><div class="wpbl-rule-name">' + esc(r.name) + ' <span class="wpbl-badge outline">' + esc(groups[r.tag] || r.tag) + '</span>' + (r.locked ? ' <span class="wpbl-badge ok">' + ic('lock') + (T('Protegida') + '</span>') : '') + '</div>' + (r.description ? '<div class="wpbl-rule-desc">' + esc(r.description) + '</div>' : '') + '<div class="wpbl-rule-conds"><span class="wpbl-badge">#' + r.priority + '</span>' + r.conditions.map(condText).join('<span class="wpbl-faint wpbl-small">' + (r.match_type === 'any' ? T('O') : T('Y')) + '</span>') + '</div></div>' +
				'<div class="wpbl-rule-meta"><span class="wpbl-act ' + r.action + '">' + esc(a.short) + (r.param ? ' ' + r.param + (r.action === 'ban' ? ' min' : ' s') : '') + '</span><div class="hits"><b>' + F.compact(r.hits) + '</b>' + (r.last_hit ? F.ago(F.utc(r.last_hit)) : T('sin coincidencias')) + '</div>' + (r.locked ? '' : '<button class="wpbl-btn sm icon" data-dup="' + r.id + ('" title="' + T('Duplicar') + '">') + ic('copy') + '</button><button class="wpbl-btn sm icon" data-edit="' + r.id + ('" title="' + T('Editar') + '">') + ic('edit') + '</button>' + (r.preset ? '' : '<button class="wpbl-btn sm icon danger" data-del="' + r.id + ('" title="' + T('Borrar') + '">') + ic('trash') + '</button>')) + '</div></div>';
		}).join('') + '</div>';
	}
	/* New rule: from scratch or from one of your templates. */
	function newRule() {
		var tpl = meta.templates || [];
		if (!tpl.length) { editor(null); return; }
		var m = S.modal({
			title: T('Nueva regla'),
			body: '<div class="wpbl-stack"><button type="button" class="wpbl-card wpbl-card-body wpbl-pick" style="text-align:left;cursor:pointer;display:flex;flex-direction:column;gap:4px;width:100%;border:1px solid var(--wpbl-border)" data-blank><b>' + T('Empezar desde cero') + '</b><span class="wpbl-help">' + T('Regla vacía con el constructor de condiciones.') + '</span></button>' +
				'<div class="wpbl-label wpbl-mt">' + T('Tus plantillas') + '</div>' + tpl.map(function (t) { return '<div class="wpbl-card wpbl-card-body wpbl-row between"><div><b>' + esc(t.name) + '</b><div class="wpbl-help">' + t.conditions.map(condText).join(' ') + '</div></div><div class="wpbl-row"><button type="button" class="wpbl-btn sm primary" data-use="' + esc(t.key) + '">' + T('Usar') + '</button><button type="button" class="wpbl-btn sm icon ghost danger" data-tdel="' + esc(t.key) + '" title="' + T('Borrar') + '">' + ic('trash') + '</button></div></div>'; }).join('') + '</div>'
		});
		S.on(m.el, 'click', '[data-blank]', function () { m.close(); editor(null); });
		S.on(m.el, 'click', '[data-use]', function (e, b) { var t = tpl.filter(function (x) { return x.key === b.dataset.use; })[0]; m.close(); editor({ name: t.name, description: t.description, enabled: 1, priority: t.priority, match_type: t.match_type, action: t.action, param: t.param, conditions: JSON.parse(JSON.stringify(t.conditions)) }); });
		S.on(m.el, 'click', '[data-tdel]', function (e, b) { S.upsell("tpl_delete"); });
	}
	function editor(rule) {
		rule = rule || { name: '', description: '', enabled: 1, priority: 100, match_type: 'all', action: 'block', param: 0, conditions: [{ f: 'user_agent', o: 'contains', v: '' }] };
		var fieldOpts = Object.keys(meta.fields).map(function (k) { return '<option value="' + k + '">' + esc(meta.fields[k].label) + '</option>'; }).join('');
		var actOpts = Object.keys(meta.actions).map(function (k) { return '<option value="' + k + '"' + (k === rule.action ? ' selected' : '') + '>' + esc(meta.actions[k].label) + '</option>'; }).join('');
		var m = S.modal({
			title: rule.id ? T('Editar regla') : T('Nueva regla'),
			body: ('<div class="wpbl-form"><div class="wpbl-form wpbl-form-2"><div class="wpbl-field"><label>' + T('Nombre') + '</label><input class="wpbl-input" name="name" value="') + esc(rule.name) + ('"></div><div class="wpbl-field"><label>' + T('Prioridad (menor = antes)') + '</label><input class="wpbl-input" type="number" name="priority" value="') + rule.priority + '"></div></div>' +
				('<div class="wpbl-field"><label>' + T('Descripción') + '</label><input class="wpbl-input" name="description" value="') + esc(rule.description) + '"></div>' +
				('<div class="wpbl-field"><div class="wpbl-row between"><label>' + T('Condiciones') + '</label>') + H.seg('match', [['all', T('Todas (Y)')], ['any', T('Cualquiera (O)')]], rule.match_type) + '</div><div class="wpbl-builder" data-conds></div><button type="button" class="wpbl-btn sm" data-addc style="align-self:flex-start">' + ic('plus') + (T('Añadir condición') + '</button></div>') +
				('<div class="wpbl-form wpbl-form-2"><div class="wpbl-field"><label>' + T('Acción') + '</label><select class="wpbl-select" name="action">') + actOpts + ('</select></div><div class="wpbl-field" data-pwrap><label data-plabel>' + T('Parámetro') + '</label><input class="wpbl-input" type="number" name="param" value="') + (rule.param || '') + '"></div></div>' +
				H.toggle('enabled', rule.enabled, T('Regla activa')) + '<div class="wpbl-test" data-test hidden></div></div>',
			foot: '<button class="wpbl-btn" data-testbtn>' + ic('target') + (T('Probar con tráfico real') + '</button><button class="wpbl-btn ghost" data-tplsave>' + ic('copy') + T('Guardar como plantilla') + '</button><span class="wpbl-grow"></span><button class="wpbl-btn" data-close>' + T('Cancelar') + '</button><button class="wpbl-btn primary" data-save>' + T('Guardar') + '</button>')
		});
		var root = m.el, conds = root.querySelector('[data-conds]'), match = rule.match_type;
		S.bindSeg(root, 'match', function (v) { match = v; });
		function valInput(c) {
			var f = meta.fields[c.f];
			if (c.o === 'empty' || c.o === 'not_empty') return '<span class="wpbl-muted wpbl-small">—</span>';
			if (c.o === 'is') return '<select class="wpbl-select" data-v><option value="1"' + (c.v ? ' selected' : '') + ('>' + T('Sí') + '</option><option value="0"') + (!c.v ? ' selected' : '') + ('>' + T('No') + '</option></select>');
			if (f.options && (c.o === 'in' || c.o === 'not_in')) {
				var sel = Array.isArray(c.v) ? c.v : [c.v];
				return '<select class="wpbl-select" data-v multiple size="3">' + Object.keys(f.options).map(function (k) { return '<option value="' + esc(k) + '"' + (sel.indexOf(k) >= 0 ? ' selected' : '') + '>' + esc(f.options[k]) + '</option>'; }).join('') + '</select>';
			}
			if (f.options) return '<select class="wpbl-select" data-v>' + Object.keys(f.options).map(function (k) { return '<option value="' + esc(k) + '"' + (c.v === k ? ' selected' : '') + '>' + esc(f.options[k]) + '</option>'; }).join('') + '</select>';
			return '<input class="wpbl-input mono" data-v value="' + esc(Array.isArray(c.v) ? c.v.join(', ') : c.v) + '" placeholder="' + esc(f.hint || '') + '">';
		}
		function row(c) {
			var f = meta.fields[c.f];
			if (f.ops.indexOf(c.o) < 0) c.o = f.ops[0];
			var div = d.createElement('div'); div.className = 'wpbl-builder-row';
			div.innerHTML = '<select class="wpbl-select" data-f>' + fieldOpts + '</select><select class="wpbl-select" data-o>' + f.ops.map(function (o) { return '<option value="' + o + '"' + (o === c.o ? ' selected' : '') + '>' + esc(meta.operators[o]) + '</option>'; }).join('') + '</select><div data-vw>' + valInput(c) + '</div><button type="button" class="wpbl-btn sm icon ghost" data-rm>' + ic('x') + '</button>';
			div.querySelector('[data-f]').value = c.f;
			div.querySelector('[data-f]').onchange = function (e) { var n = { f: e.target.value, o: '', v: '' }; n.o = meta.fields[n.f].ops[0]; div.replaceWith(row(n)); };
			div.querySelector('[data-o]').onchange = function (e) { c.o = e.target.value; c.v = read(div).v; div.querySelector('[data-vw]').innerHTML = valInput(c); };
			div.querySelector('[data-rm]').onclick = function () { div.remove(); };
			return div;
		}
		function read(div) {
			var c = { f: div.querySelector('[data-f]').value, o: div.querySelector('[data-o]').value, v: '' };
			var vi = div.querySelector('[data-v]');
			if (vi) c.v = vi.multiple ? Array.prototype.filter.call(vi.options, function (o) { return o.selected; }).map(function (o) { return o.value; }) : vi.value;
			if (c.o === 'is') c.v = c.v === '1';
			return c;
		}
		rule.conditions.forEach(function (c) { conds.appendChild(row(JSON.parse(JSON.stringify(c)))); });
		root.querySelector('[data-addc]').onclick = function () { conds.appendChild(row({ f: 'path', o: 'contains', v: '' })); };
		var act = root.querySelector('[name="action"]'), pw = root.querySelector('[data-pwrap]');
		var syncP = function () { var a = meta.actions[act.value]; pw.style.visibility = a.param ? 'visible' : 'hidden'; root.querySelector('[data-plabel]').textContent = a.param ? T('Duración') + ' (' + a.param + ')' : ''; };
		act.onchange = syncP; syncP();
		function collect() {
			var o = S.formData(root.querySelector('.wpbl-form'));
			o.id = rule.id || 0; o.match_type = match;
			o.conditions = Array.prototype.map.call(conds.children, read);
			return o;
		}
		root.querySelector('[data-testbtn]').onclick = function (e) {
			var btn = e.currentTarget, box = root.querySelector('[data-test]');
			S.busy(btn, 1);
			S.api('rule_test', collect()).then(function (r) {
                box.hidden = false; box.innerHTML = esc(T('Peticiones analizadas')) + ': ' + F.num(r.total) + ' · ' + esc(T('Coincidencias')) + ': ' + F.num(r.matched) + ' · ' + esc(T('Datos no disponibles')) + ': ' + F.num(r.unknown) + '<br>' + esc(T('Todos los registros almacenados. Los datos del perfil corresponden a su estado actual. No se aplica ninguna regla.'));
            }).finally(function () { S.busy(btn, 0); });
		};
		root.querySelector('[data-tplsave]').onclick = function (e) {
			S.upsell("tpl_save");
		};
		root.querySelector('[data-save]').onclick = function (e) {
			S.upsell("rule_save");
		};
	}

	/* ================= IP LISTS ================= */
	S.route('lists', {
		init: function (sec) {
			sec.innerHTML = ('<div class="wpbl-head"><div><h2>' + T('Listas de IP') + '</h2><p>' + T('Lista blanca (siempre permitidas) y lista negra (siempre bloqueadas, también bans temporales). Admite IPs sueltas y rangos CIDR (IPv4 e IPv6).') + '</p></div></div>') +
				('<div class="wpbl-grid wpbl-g-1-2"><div class="wpbl-card wpbl-card-body"><div class="wpbl-form"><div class="wpbl-field"><label>' + T('IPs o rangos (uno por línea)') + '</label><textarea class="wpbl-textarea mono" name="cidr" placeholder="203.0.113.7\n198.51.100.0/24"></textarea></div><div class="wpbl-field"><label>' + T('Lista') + '</label>') + H.seg('list', [['block', T('Bloquear')], ['allow', T('Permitir')]], 'block') + ('</div><div class="wpbl-field"><label>' + T('Caducidad') + '</label><select class="wpbl-select" name="minutes"><option value="0">' + T('Permanente') + '</option><option value="60">' + T('1 hora') + '</option><option value="1440">' + T('24 horas') + '</option><option value="10080">' + T('7 días') + '</option><option value="43200">' + T('30 días') + '</option></select></div><div class="wpbl-field"><label>' + T('Motivo') + '</label><input class="wpbl-input" name="reason"></div><button class="wpbl-btn primary" data-add>') + ic('plus') + (T('Añadir') + '</button><p class="wpbl-help">Tu IP (') + esc(D.yourIp) + (T(') nunca se puede bloquear.') + '</p></div></div>') +
				'<div class="wpbl-card"><div class="wpbl-toolbar">' + H.seg('show', [['', T('Todas')], ['block', T('Bloqueadas')], ['allow', T('Permitidas')]], '') + '<div class="wpbl-search wpbl-right">' + ic('search') + ('<input class="wpbl-input" data-q placeholder="' + T('Buscar…') + '"></div></div><div data-rows></div></div></div>');
			var show = '', q = '', page = 1;
			var load = function () {
				S.api('lists', { list: show, q: q, page: page }).then(function (r) {
					var box = sec.querySelector('[data-rows]');
					if (!r.rows.length) { box.innerHTML = H.empty(T('Lista vacía'), '', 'list'); return; }
					box.innerHTML = ('<div class="wpbl-table-wrap"><table class="wpbl-table compact"><thead><tr><th>' + T('IP / rango') + '</th><th>' + T('Lista') + '</th><th>' + T('Motivo') + '</th><th>' + T('Caduca') + '</th><th class="r">' + T('Impactos') + '</th><th></th></tr></thead><tbody>') + r.rows.map(function (x) { return '<tr><td class="mono">' + esc(x.cidr) + '</td><td>' + (x.list === 'block' ? ('<span class="wpbl-badge crit">' + T('Bloqueada') + '</span>') : ('<span class="wpbl-badge ok">' + T('Permitida') + '</span>')) + '</td><td class="wpbl-small">' + esc(x.reason) + '</td><td class="wpbl-small">' + (x.expires_at ? F.dt(F.utc(x.expires_at)) : T('Nunca')) + '</td><td class="r">' + F.num(x.hits) + '</td><td class="r"><button class="wpbl-btn xs danger" data-rm="' + x.id + ('">' + T('Quitar') + '</button></td></tr>'); }).join('') + '</tbody></table></div>' + pager(r);
				});
			};
			S.bindSeg(sec, 'show', function (v) { show = v; page = 1; load(); });
			S.bindSeg(sec, 'list', function () {});
			sec.querySelector('[data-q]').addEventListener('input', S.debounce(function (e) { q = e.target.value; page = 1; load(); }, 300));
			S.on(sec, 'click', '[data-rm]', function (e, b) { S.upsell("list_remove"); });
			S.on(sec, 'click', '[data-add]', function (e, btn) { S.upsell("list_add"); });
			S.on(sec, 'click', '[data-page]', function(e,bt){page=+bt.dataset.page;load();});
			load();
		}
	});

	/* ================= LOG ANALYZER ================= */
	var job = null, lf = { cls: '', q: '', page: 1, sort: 'hits' };
	S.route('logs', {
		init: function (sec) {
			sec.innerHTML = ('<div class="wpbl-head"><div><h2>' + T('Analizar logs del servidor') + '</h2><p>' + T('Sube el access.log de Apache/Nginx/LiteSpeed (también .gz). Se separan humanos y bots por comportamiento: si cargan CSS/JS, ritmo, 404, intentos de login, rutas de ataque y verificación DNS de buscadores.') + '</p></div></div>') +
				'<div class="wpbl-grid wpbl-g-2-1"><div class="wpbl-drop" data-drop>' + ic('upload') + ('<h4>' + T('Arrastra tu log aquí o haz clic') + '</h4><p>' + T('access.log, *.log, *.gz · hasta 1 GB (se sube por partes)') + '</p><input type="file" hidden data-file></div>') +
				('<div class="wpbl-card wpbl-card-body"><div class="wpbl-field"><label>' + T('O analiza un log que ya está en el servidor') + '</label><input class="wpbl-input mono" data-path placeholder="/var/log/nginx/access.log"><div data-sugg class="wpbl-chips"></div><button class="wpbl-btn" data-usepath style="align-self:flex-start">' + T('Analizar ruta') + '</button></div></div></div>') +
				('<div data-progress class="wpbl-mt"></div><div class="wpbl-card wpbl-mt"><div class="wpbl-card-head"><h3>' + T('Análisis anteriores') + '</h3></div><div class="wpbl-card-body tight" data-jobs></div></div><div data-result class="wpbl-mt"></div>');
			var drop = sec.querySelector('[data-drop]'), file = sec.querySelector('[data-file]');
			drop.onclick = function () { file.click(); };
			file.onchange = function () { if (file.files[0]) upload(sec, file.files[0]); };
			['dragover', 'dragenter'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('over'); }); });
			['dragleave', 'drop'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('over'); }); });
			drop.addEventListener('drop', function (e) { if (e.dataTransfer.files[0]) upload(sec, e.dataTransfer.files[0]); });
			S.on(sec, 'click', '[data-usepath]', function () { var p = sec.querySelector('[data-path]').value.trim(); if (p) S.api('log_path', { path: p }).then(function (j) { run(sec, j.id); }); });
			S.on(sec, 'click', '[data-sp]', function (e, b) { sec.querySelector('[data-path]').value = b.dataset.sp; });
			S.on(sec, 'click', '[data-job]', function (e, b) { openJob(sec, +b.dataset.job); });
			S.on(sec, 'click', '[data-jdel]', function (e, b) { e.stopPropagation(); S.api('log_delete', { job: b.dataset.jdel }).then(function () { jobs(sec); }); });
			jobs(sec);
		}
	});
	function jobs(sec) {
		S.api('log_jobs').then(function (r) {
			sec.querySelector('[data-sugg]').innerHTML = r.suggested.map(function (s) { return '<button class="wpbl-chip" data-sp="' + esc(s.path) + '">' + esc(s.path) + ' · ' + F.bytes(s.size) + '</button>'; }).join('');
			var b = sec.querySelector('[data-jobs]');
			b.innerHTML = r.jobs.length ? '<table class="wpbl-table compact"><tbody>' + r.jobs.map(function (j) { return '<tr class="clickable" data-job="' + j.id + '"><td>' + ic('file') + ' <b>' + esc(j.name) + '</b></td><td class="wpbl-small">' + F.bytes(j.size) + ' · ' + F.num(j.lines) + (' ' + T('líneas') + '</td><td>') + (j.status === 'done' ? ('<span class="wpbl-badge ok">' + T('Listo') + '</span>') : j.status === 'error' ? '<span class="wpbl-badge crit" title="' + esc(j.error) + ('">' + T('Error') + '</span>') : '<span class="wpbl-badge info">' + j.pct + '%</span>') + '</td><td class="wpbl-small">' + F.dt(F.utc(j.created)) + '</td><td class="r"><button class="wpbl-btn xs ghost danger" data-jdel="' + j.id + '">' + ic('trash') + '</button></td></tr>'; }).join('') + '</tbody></table>' : ('<p class="wpbl-muted" style="padding:0 18px">' + T('Todavía no has analizado ningún log.') + '</p>');
		});
	}
	function progress(sec, pct, text) {
		sec.querySelector('[data-progress]').innerHTML = '<div class="wpbl-card wpbl-card-body"><div class="wpbl-row between"><b>' + esc(text) + '</b><span class="wpbl-num">' + F.num(pct, 0) + '%</span></div><div class="wpbl-progress wpbl-mt"><i style="width:' + pct + '%"></i></div></div>';
	}
	function upload(sec, f) {
		var name = f.name, isGz = /\.gz$/i.test(name), CH = 1024 * 1024;
		var stream = null;
		if (isGz && w.DecompressionStream) { stream = f.stream().pipeThrough(new DecompressionStream('gzip')); name = name.replace(/\.gz$/i, ''); }
		S.api('log_start', { name: name, size: stream ? f.size * 8 : f.size }).then(function (r) {
			var jobId = r.job, sent = 0;
			var send = function (blob) { return S.api('log_chunk', { job: jobId, chunk: new File([blob], 'c.log') }); };
			var done = function () { progress(sec, 100, T('Subida completa, preparando…')); S.api('log_finish', { job: jobId }).then(function () { run(sec, jobId); }); };
			if (stream) {
				var reader = stream.getReader(), buf = [], len = 0;
				var pump = function () {
					return reader.read().then(function (x) {
						if (x.value) { buf.push(x.value); len += x.value.length; }
						if (len >= CH || (x.done && len)) {
							var blob = new Blob(buf); buf = []; sent += len; len = 0;
							progress(sec, 50, (T('Descomprimiendo y subiendo…') + ' ') + F.bytes(sent));
							return send(blob).then(function () { return x.done ? done() : pump(); });
						}
						return x.done ? done() : pump();
					});
				};
				pump().catch(function (e) { S.toast(e.message, 'err'); });
			} else {
				var next = function () {
					if (sent >= f.size) return done();
					var blob = f.slice(sent, sent + CH);
					send(blob).then(function () { sent += blob.size; progress(sec, sent / f.size * 100, (T('Subiendo') + ' ') + F.bytes(sent) + ' ' + T('de') + ' ' + F.bytes(f.size)); next(); });
				};
				next();
			}
		});
	}
	function run(sec, id) {
		S.api('log_process', { job: id }, { silent: true }).then(function (p) {
			if (!p) return;
			if (p.status === 'error') { progress(sec, 0, (T('Error:') + ' ') + p.error); return; }
			if (p.status === 'done') { sec.querySelector('[data-progress]').innerHTML = ''; jobs(sec); openJob(sec, id); return; }
			progress(sec, p.pct, (p.status === 'finalizing' ? (T('Clasificando visitantes y verificando buscadores…') + ' ') : (T('Analizando…') + ' ')) + F.num(p.lines) + (' ' + T('líneas')));
			run(sec, id);
		}).catch(function (e) { progress(sec, 0, (T('Error:') + ' ') + e.message); });
	}
	function openJob(sec, id) {
		job = id; lf = { cls: '', q: '', page: 1, sort: 'hits' };
		var box = sec.querySelector('[data-result]');
		S.api('log_summary', { job: id }).then(function (r) {
			var s = r.summary;
			if (!s) { box.innerHTML = H.callout('info', T('Análisis en curso'), T('Vuelve en unos segundos.')); run(sec, id); return; }
			var t = s.totals, cls = {}; s.by_cls.forEach(function (c) { cls[c.cls] = c; });
			var g = function (k, f) { return cls[k] ? +cls[k][f] : 0; };
			var CL = { human: [T('Humanos'), COL.humans], bot: [T('Bots'), COL.good], suspicious: [T('Sospechosos'), '#f2a600'], malicious: [T('Maliciosos'), '#ec4647'] };
			var h = '<div class="wpbl-head"><div><h2>' + esc(r.job.name) + '</h2><p>' + F.num(t.hits) + (' ' + T('peticiones de') + ' ') + F.num(t.ips) + (' ' + T('IPs ·') + ' ') + F.dt(+t.first_ts) + ' → ' + F.dt(+t.last_ts) + ' · ' + F.bytes(t.bytes) + ' ' + T('servidos') + '</p></div><a class="wpbl-btn" href="' + D.postUrl + '?action=wpbl_log_export&job=' + id + '&nonce=' + D.nonce + '">' + ic('download') + 'CSV</a></div>';
			h += '<div class="wpbl-grid wpbl-g4">' + Object.keys(CL).map(function (k) { return '<div class="wpbl-card wpbl-kpi"><div class="wpbl-kpi-label"><i style="width:9px;height:9px;border-radius:3px;background:' + CL[k][1] + '"></i>' + CL[k][0] + '</div><div class="wpbl-kpi-value">' + F.num(g(k, 'visitors')) + ('<small>' + T('visitantes') + '</small></div><div class="wpbl-kpi-foot">') + F.compact(g(k, 'hits')) + ' peticiones (' + F.pct(t.hits ? g(k, 'hits') / t.hits * 100 : 0, 0) + ')</div></div>'; }).join('') + '</div>';
			if (s.suggest.length) h += '<div class="wpbl-stack wpbl-mt">' + s.suggest.map(function (x) {
				var SG = { block_malicious: [(T('Bloquear') + ' ') + x.count + (' ' + T('IPs maliciosas')), 'malicious'], fake_search: [x.count + (' ' + T('bots se hacen pasar por buscadores (DNS falso)')), 'malicious'], login_brute: [x.count + (' ' + T('IPs con fuerza bruta en el login')), 'malicious'], ai: [F.num(x.count) + (' ' + T('peticiones de crawlers de IA. Puedes bloquearlos en Reglas.')), ''] }[x.type];
				return '<div class="wpbl-sug"><span class="wpbl-sug-icon" style="background:#fef2f2;color:#dc2626">' + ic('alert') + '</span><span class="wpbl-grow">' + esc(SG[0]) + '</span>' + (SG[1] ? '<button class="wpbl-btn sm danger" data-bulkcls="' + SG[1] + ('">' + T('Bloquear todas') + '</button>') : '') + '</div>';
			}).join('') + '</div>';
			h += ('<div class="wpbl-grid wpbl-g-2-1 wpbl-mt"><div class="wpbl-card"><div class="wpbl-card-head"><h3>' + T('Horas de actividad') + '</h3><div class="wpbl-right wpbl-legend">') + Object.keys(CL).map(function (k) { return '<span><i style="background:' + CL[k][1] + '"></i>' + CL[k][0] + '</span>'; }).join('') + ('</div></div><div class="wpbl-card-body"><div class="wpbl-chart" data-lh></div></div></div><div class="wpbl-card"><div class="wpbl-card-head"><h3>' + T('Bots principales') + '</h3></div><div class="wpbl-card-body">') + H.bars(s.bots.map(function (b) { return { label: b.name, value: +b.hits, color: H.catColor(b.category) }; })) + '</div></div></div>';
			h += '<div class="wpbl-card wpbl-mt"><div class="wpbl-toolbar">' + H.seg('cls', [['', T('Todos')], ['human', T('Humanos')], ['bot', T('Bots')], ['suspicious', T('Sospechosos')], ['malicious', T('Maliciosos')]], '') + '<div class="wpbl-search">' + ic('search') + ('<input class="wpbl-input" data-lq placeholder="' + T('IP, UA, bot…') + '"></div><span class="wpbl-right wpbl-row"><button class="wpbl-btn sm danger" data-bulk="block">' + T('Bloquear selección') + '</button><button class="wpbl-btn sm" data-bulk="ban">' + T('Banear 24 h') + '</button><button class="wpbl-btn sm" data-bulk="allow">' + T('Permitir') + '</button></span></div><div data-lrows></div></div>');
			box.innerHTML = h;
			var labels = []; for (var i = 0; i < 24; i++) labels.push(i + 'h');
			C.bars(box.querySelector('[data-lh]'), { labels: labels, stacked: true, height: 200, series: Object.keys(CL).map(function (k) { return { name: CL[k][0], color: CL[k][1], data: s.hours[k] || new Array(24).fill(0) }; }) });
			S.bindSeg(box, 'cls', function (v) { lf.cls = v; lf.page = 1; rows(box); });
			box.querySelector('[data-lq]').addEventListener('input', S.debounce(function (e) { lf.q = e.target.value; lf.page = 1; rows(box); }, 350));
			S.on(box, 'click', '[data-page]', function (e, b) { lf.page = +b.dataset.page; rows(box); });
			S.on(box, 'click', '[data-bulk]', function (e, b) { S.upsell("log_bulk"); });
			S.on(box, 'click', '[data-bulkcls]', function (e, b) { S.upsell("log_bulk"); });
			S.on(box, 'change', '[data-all]', function (e, c) { box.querySelectorAll('[data-sel]').forEach(function (x) { x.checked = c.checked; }); });
			rows(box);
		});
	}
	function rows(box) {
		var o = { job: job }; for (var k in lf) o[k] = lf[k];
		S.api('log_results', o).then(function (r) {
			var b = box.querySelector('[data-lrows]');
			var CLS = { human: ('<span class="wpbl-badge ok">' + T('Humano') + '</span>'), bot: ('<span class="wpbl-badge info">' + T('Bot') + '</span>'), suspicious: ('<span class="wpbl-badge warn">' + T('Sospechoso') + '</span>'), malicious: ('<span class="wpbl-badge crit">' + T('Malicioso') + '</span>') };
			b.innerHTML = ('<div class="wpbl-table-wrap"><table class="wpbl-table compact"><thead><tr><th><input type="checkbox" data-all></th><th>' + T('Visitante') + '</th><th>' + T('Clase') + '</th><th>' + T('Riesgo') + '</th><th class="r">' + T('Pet.') + '</th><th class="r">' + T('Páginas / recursos') + '</th><th class="r">404</th><th class="r">' + T('Máx/min') + '</th><th class="r">' + T('Sesiones') + '</th><th>' + T('Motivos') + '</th></tr></thead><tbody>') + r.rows.map(function (x) {
				return '<tr><td><input type="checkbox" data-sel value="' + x.id + '"></td><td><div class="who">' + H.avatar(x) + '<span style="min-width:0"><strong class="mono">' + (x.country ? F.flag(x.country) + ' ' : '') + esc(x.ip) + '</strong><small title="' + esc(x.ua) + '">' + esc(x.bot_name || [x.browser, x.os].filter(Boolean).join(' · ') || x.ua) + '</small></span></div></td><td>' + (CLS[x.cls] || '') + '</td><td>' + H.risk(x.score) + '</td><td class="r wpbl-num">' + F.num(x.hits) + '</td><td class="r wpbl-num">' + F.num(x.pages) + ' / ' + F.num(x.assets) + '</td><td class="r wpbl-num">' + F.num(x.s404) + '</td><td class="r wpbl-num">' + F.num(x.max_rpm) + '</td><td class="r wpbl-num">' + F.num(x.sessions) + '</td><td>' + H.flags(x.reasons, 2) + '</td></tr>';
			}).join('') + '</tbody></table></div>' + pager(r);
		});
	}

	/* ================= SETTINGS ================= */
	S.route('settings', {
		init: function (sec) {
			var s = D.shield, mm = D.mmdb || {};
			var dbRow = function (k, label) { return '<div class="wpbl-toggle-row"><div><strong>' + label + '</strong><p>' + (mm[k] ? esc(mm[k].type) + ' · ' + F.bytes(mm[k].size) : T('No instalada')) + '</p></div><div class="wpbl-row"><button class="wpbl-btn sm" data-mmdb="' + k + '">' + ic('upload') + (T('Subir .mmdb') + '</button>') + (mm[k] ? '<button class="wpbl-btn sm danger" data-mmdel="' + k + ('">' + T('Quitar') + '</button>') : '') + '</div></div>'; };
			var promoLink = function () { return '<a class="wpbl-btn sm grad" href="' + esc(D.free.url) + '" target="_blank" rel="noopener noreferrer">Pro</a>'; };
			var promoField = function (title) { return '<div class="wpbl-field wpbl-mt"><label>' + title + '</label><div class="wpbl-input">' + T('Disponible en el plugin Pro independiente.') + '</div>' + promoLink() + '</div>'; };
			var tr = function (name, title, text) { return '<div class="wpbl-toggle-row"><div><strong>' + title + '</strong><p>' + text + '</p></div>' + H.toggle(name, +s[name]) + '</div>'; };
			sec.innerHTML = ('<div class="wpbl-head"><div><h2>' + T('Ajustes de Bots Lab Pro') + '</h2><p>' + T('¿Primera vez? Usa el asistente: te hace 8 preguntas sencillas y lo deja todo configurado.') + '</p></div><div class="wpbl-row"><button class="wpbl-btn grad" data-wiz>') + ic('sparkle') + (T('Asistente de configuración') + '</button><button class="wpbl-btn primary" data-save>' + T('Guardar ajustes') + '</button></div></div>') + (s.wizard_done ? '' : H.callout('info', T('Te recomendamos empezar por el asistente'), T('Explica cada opción con palabras sencillas y elige por ti la configuración más segura para tu tipo de web.'), ('<button class="wpbl-btn sm grad" data-wiz>' + T('Empezar') + '</button>')) + '<div class="wpbl-mt"></div>') + '<form class="wpbl-grid wpbl-g2" onsubmit="return false"><div class="wpbl-card wpbl-card-body">' +
				('<div class="wpbl-field"><label>' + T('Modo') + '</label><select class="wpbl-select" name="mode"><option value="monitor">' + T('Monitor (registra y simula)') + '</option><option value="off">' + T('Desactivado') + '</option></select>' + promoLink() + '</div>') +
				('<div class="wpbl-field wpbl-mt"><label for="wpbl-admin-menu-position">' + T('Posición del menú de administración') + '</label><select class="wpbl-select" id="wpbl-admin-menu-position" name="admin_menu_position"><option value="80">' + T('Estándar: junto a Ajustes (predeterminada)') + '</option><option value="26">' + T('Intermedia: después de Comentarios') + '</option><option value="3">' + T('Superior: debajo de Escritorio') + '</option></select><p class="wpbl-help">' + T('Elige la ubicación del acceso al plugin en el menú lateral de WordPress. El cambio se aplica al guardar los ajustes.') + '</p></div>') +
				tr('seo_safe', T('Modo SEO seguro'), T('Googlebot, Bingbot y demás buscadores (verificados o en verificación), robots.txt y sitemaps nunca se bloquean.')) +
				tr('exempt_logged_in', T('No bloquear usuarios conectados'), T('Editores, clientes, etc. se registran pero no se bloquean. Los administradores ni se registran.')) +
				tr('auto_allow_admin_ip', T('Permitir IPs de administradores'), T('La IP desde la que inicias sesión como admin queda permitida 30 días.')) +
				tr('js_beacon', T('Señal JavaScript pasiva'), T('La señal opcional usa sessionStorage y envía el indicador webdriver al propio sitio para mejorar el análisis. Actívala solo si dispones de la base legal o consentimiento necesario.')) +
				tr('dns_verify', T('Verificar buscadores automáticamente (DNS)'), T('Opcional: consulta en el resolvedor DNS de tu servidor la IP de los visitantes que dicen ser Google, Bing, etc. para detectar falsos buscadores. Desactivado, no se envía ninguna IP para esta comprobación.')) +
				tr('rdns_enrich', T('Detectar IPs de datacenter (rDNS)'), T('Opcional: envía IP de visitantes al resolvedor DNS de tu servidor para identificar redes de centros de datos.')) +
				'<div class="wpbl-toggle-row"><div><strong>' + T('Desactivar reglas que bloqueen tráfico legítimo') + '</strong><p>' + T('Disponible en el plugin Pro independiente.') + '</p></div>' + promoLink() + '</div>' +
				tr('honeypot', T('Trampa para bots (honeypot)'), T('Enlace invisible para personas y prohibido en robots.txt. Solo lo siguen scrapers que ignoran las normas.')) +
				promoField(T('Dificultad del desafío')) +
				promoField(T('Mensaje de la página de bloqueo')) +
				('<div class="wpbl-field wpbl-mt"><label>' + T('Rutas excluidas (nunca filtradas, una por línea)') + '</label><textarea class="wpbl-textarea mono" name="excluded_paths" placeholder="/wp-json/mi-webhook/">') + esc(s.excluded_paths) + '</textarea></div>' + ('<div class="wpbl-field wpbl-mt"><label>' + T('Rutas que no se registran (una por línea)') + '</label><textarea class="wpbl-textarea mono" name="ignored_paths" placeholder="/wp-json/mi-analitica/v1/collect">') + esc(s.ignored_paths || '') + ('</textarea><p class="wpbl-help">' + T('Se siguen filtrando, pero no se guardan. Ideal para tus propios endpoints de analítica o latidos, que llenan la base de datos sin aportar nada.') + '</p></div>') + '</div>' +
				('<div class="wpbl-stack"><div class="wpbl-card wpbl-card-body"><div class="wpbl-field"><label>' + T('Origen de la IP del visitante') + '</label><select class="wpbl-select" name="ip_source"><option value="auto">' + T('Automático (seguro: Cloudflare / proxy local)') + '</option><option value="remote_addr">REMOTE_ADDR</option><option value="cloudflare">' + T('Cloudflare (CF-Connecting-IP)') + '</option><option value="x_forwarded_for">' + T('X-Forwarded-For') + '</option><option value="x_real_ip">' + T('X-Real-IP') + '</option></select><p class="wpbl-help">' + T('Tu IP detectada:') + ' <b class="mono">') + esc(D.yourIp) + ('</b>. Si no coincide con tu IP real, revisa este ajuste.</p></div><div class="wpbl-field wpbl-mt"><label>' + T('Proxies de confianza (IP/CIDR)') + '</label><textarea class="wpbl-textarea mono" name="trusted_proxies">') + esc(s.trusted_proxies) + '</textarea></div></div>' +
				('<div class="wpbl-card wpbl-card-body"><div class="wpbl-label">' + T('Geolocalización') + '</div><p class="wpbl-help">' + T('Cabeceras de Cloudflare/servidor se usan siempre. Para más precisión sube GeoLite2-Country/ASN (MaxMind) o DB-IP Lite (.mmdb, gratuitas).') + '</p>') + dbRow('country', T('Base de países')) + dbRow('asn', T('Base de ASN / proveedor')) +
				('<div class="wpbl-field wpbl-mt"><label>' + T('Proveedor') + '</label><select class="wpbl-select" name="geo_provider"><option value="local">' + T('Local (privado)') + '</option><option value="api">' + T('Local + ip-api.com en segundo plano (envía IPs a un tercero)') + '</option></select></div>' +
				'<div class="wpbl-field wpbl-mt"><label>' + T('Clave de ip-api para HTTPS') + '</label><div class="wpbl-x-secret"><input class="wpbl-input mono" type="password" name="geo_api_key" autocomplete="new-password" spellcheck="false" value="' + esc(s.geo_api_key || '') + '"><button type="button" class="wpbl-btn sm" data-reveal aria-label="' + esc(T('Mostrar')) + '" title="' + esc(T('Mostrar')) + '">' + ic('eye') + '</button></div><p class="wpbl-help">' + T('La API externa requiere una clave de ip-api compatible con HTTPS. Sin clave se utiliza solo la geolocalización local.') + '</p></div></div>') +
				'<div class="wpbl-card wpbl-card-body"><div class="wpbl-label">' + T('Datos y consumo de base de datos') + '</div><p class="wpbl-help">' + T('Las amenazas, reglas aplicadas, errores y accesos al login se guardan siempre completos. Estos ajustes solo reducen lo que se guarda del tráfico normal.') + '</p>' +
				'<div class="wpbl-form wpbl-form-2 wpbl-mt"><div class="wpbl-field"><label>' + T('Guardar amenazas y bloqueos (días)') + '</label><input class="wpbl-input" type="number" min="1" max="180" name="retention_requests" value="' + s.retention_requests + '"></div><div class="wpbl-field"><label>' + T('Guardar tráfico normal (días)') + '</label><input class="wpbl-input" type="number" min="1" max="180" name="retention_legit" value="' + s.retention_legit + '"></div>' +
				'<div class="wpbl-field"><label>' + T('Guardar visitantes (días)') + '</label><input class="wpbl-input" type="number" min="7" max="365" name="retention_visitors" value="' + s.retention_visitors + '"></div><div class="wpbl-field"><label>' + T('Límite de peticiones guardadas') + '</label><select class="wpbl-select" name="max_rows">' + [[100000, '100.000'], [250000, '250.000'], [500000, '500.000'], [1000000, '1 ' + T('millón')], [2500000, '2,5 ' + T('millones')], [5000000, '5 ' + T('millones')], [0, T('Sin límite')]].map(function (o) { return '<option value="' + o[0] + '">' + o[1] + '</option>'; }).join('') + '</select></div>' +
				'<div class="wpbl-field"><label>' + T('Muestreo del tráfico normal') + '</label><select class="wpbl-select" name="sample_legit">' + [[100, T('Guardar todo (100%)')], [50, T('1 de cada 2 (50%)')], [25, T('1 de cada 4 (25%)')], [10, T('1 de cada 10 (10%)')], [5, T('1 de cada 20 (5%)')], [1, T('1 de cada 100 (1%)')]].map(function (o) { return '<option value="' + o[0] + '">' + o[1] + '</option>'; }).join('') + '</select><small class="wpbl-help">' + T('Las cifras siguen siendo correctas: cada petición guardada cuenta por las que representa.') + '</small></div>' +
				'<div class="wpbl-field"><label>' + T('Registrar') + '</label><select class="wpbl-select" name="log_requests"><option value="all">' + T('Todas las peticiones') + '</option><option value="suspicious">' + T('Solo bots, errores y sospechosas (menos carga)') + '</option></select></div></div>' +
				'<div class="wpbl-label wpbl-mt">' + T('Modo de emergencia') + '</div><p class="wpbl-help">' + T('En la versión Pro permite reducir escrituras durante una avalancha. Esta versión solo analiza tráfico.') + '</p>' +
				'<div class="wpbl-form wpbl-form-2">' + promoField(T('Activación')) + promoField(T('Avalancha: peticiones guardadas por minuto')) + '</div>' +
				'<div data-dbu class="wpbl-mt"></div>' +
				tr('delete_on_uninstall', T('Borrar datos al desinstalar'), T('Elimina tablas y ajustes al borrar el plugin.')) + ('<div class="wpbl-row wpbl-mt"><button type="button" class="wpbl-btn sm danger" data-purge="requests">' + T('Vaciar peticiones') + '</button><button type="button" class="wpbl-btn sm danger" data-purge="all">' + T('Vaciar todo') + '</button></div></div>') +
				H.callout('info', T('Desactivar el análisis'), T('Elige Desactivado en el ajuste Modo y guarda los cambios.')) + '</div></form>';
			['admin_menu_position', 'mode', 'ip_source', 'geo_provider', 'log_requests', 'sample_legit', 'max_rows'].forEach(function (n) { sec.querySelector('[name="' + n + '"]').value = s[n]; });
			dbUsage(sec.querySelector('[data-dbu]'));
			if (!sec._rv) { sec._rv = 1; S.on(sec, 'click', '[data-reveal]', function (e, b) { var i = b.parentNode.querySelector('input'); var show = i.type === 'password'; i.type = show ? 'text' : 'password'; b.classList.toggle('is-on', show); b.title = show ? T('Ocultar') : T('Mostrar'); b.setAttribute('aria-label', b.title); }); }
			sec.insertAdjacentHTML('beforeend', '<div data-setx></div>');
			S.emit('settings:init', sec, sec.querySelector('[data-setx]'));
			S.on(sec, 'click', '[data-wiz]', function () { wizard(sec); });
			(function () {
				var langs = D.languages || { es_ES: 'Español' }, cur = D.language || 'auto';
				var opts = '<option value="auto">' + T('Automático (idioma de WordPress)') + '</option>' + Object.keys(langs).map(function (k) { return '<option value="' + esc(k) + '"' + (k === cur ? ' selected' : '') + '>' + esc(langs[k]) + '</option>'; }).join('');
				var html = '<div class="wpbl-card wpbl-card-body wpbl-lang"><div class="wpbl-lang-ico">' + S.icon('globe') + '</div><div class="wpbl-lang-txt"><b>' + T('Idioma del plugin') + '</b><p>' + T('Elige en qué idioma se muestra Bots Lab Pro, aunque WordPress esté en otro.') + '</p></div><select class="wpbl-select" data-lang>' + opts + '</select></div>';
				sec.querySelector('.wpbl-head').insertAdjacentHTML('afterend', html);
				var sel = sec.querySelector('[data-lang]'); sel.value = cur;
				sel.addEventListener('change', function () {
					sel.disabled = true;
					S.api('set_language', { language: sel.value }).then(function () { S.toast(T('Idioma guardado')); setTimeout(function () { location.reload(); }, 400); }).catch(function () { sel.disabled = false; });
				});
			})();
			S.on(sec, 'click', '[data-save]', function (e, btn) { S.api("analysis_settings",{settings:S.formData(sec.querySelector("form"))}).then(function(r){D.shield=r.settings;S.toast(T("Hecho"));location.reload();}); });
			S.on(sec, 'click', '[data-mmdb]', function (e, b) { var i=document.createElement("input");i.type="file";i.accept=".mmdb";i.onchange=function(){if(i.files[0])S.api("mmdb_upload",{kind:b.dataset.mmdb,file:i.files[0]}).then(function(){location.reload();});};i.click(); });
			S.on(sec, 'click', '[data-mmdel]', function (e, b) { S.api("mmdb_delete",{kind:b.dataset.mmdel}).then(function(){location.reload();}); });
			S.on(sec, 'click', '[data-purge]', function (e, b) { if (!w.confirm(b.dataset.purge === 'all' ? T('¿Borrar todos los datos de análisis, incluidos los logs importados y las métricas del servidor?') : T('¿Borrar las peticiones registradas?'))) return; S.busy(b, 1); S.api('purge_data', {scope:b.dataset.purge, confirm:1}).then(function(){location.reload();}).finally(function(){S.busy(b,0);}); });
		}
	});



	/* Database footprint and writes generated by Bots Lab Pro. */
	function dbUsage(box) {
		if (!box) return;
		S.api('db_usage').then(function (u) {
			var t = u.tables || {}, size = 0;
			Object.keys(t).forEach(function (k) { size += +t[k].bytes || 0; });
			var em = u.emergency || {};
			var emBox = em.active ? H.callout('warning', T('Modo de emergencia activo'), (em.until ? T('Se desactiva solo a las') + ' ' + F.dt(em.until) + '. ' : '') + T('Solo se guarda una muestra mínima del tráfico normal y 1 de cada 10 golpes de IPs ya bloqueadas.') + (em.setting === 'auto' ? ' <button type="button" class="wpbl-btn sm" data-em="stop">' + T('Desactivar ahora') + '</button>' : '')) : '';
			box.innerHTML = emBox + '<div class="wpbl-label">' + T('Impacto de Bots Lab Pro en tu base de datos') + '</div>' + H.kv([
				[T('Espacio ocupado'), F.bytes(size)],
				[T('Peticiones guardadas'), t.bot_requests && t.bot_requests.rows != null ? '≈ ' + F.num(t.bot_requests.rows) : T('No disponible')],
				[T('Escrituras en la última hora'), F.num(u.hour.writes) + ' (' + F.num(Math.round(u.hour.writes / 60)) + ' ' + T('por minuto') + ')'],
				[T('Escrituras en 24 h'), F.num(u.day.writes)],
				[T('Escrituras evitadas por el muestreo (24 h)'), F.num(u.day.avoided)],
				[T('Pico de filas por minuto (24 h)'), F.num(u.peak_min)]
			]);
			S.on(box, 'click', '[data-em]', function () { S.upsell("emergency"); });
		}).catch(function () { box.innerHTML = ''; });
	}

	/* ================= DIAGNOSTICS ================= */
	var diagSec;
	S.route('diagnostics', {
		init: function (sec) {
			diagSec = sec;
			sec.innerHTML = '<div class="wpbl-head"><div><h2>' + T('Diagnóstico') + '</h2><p>' + T('Comprueba en un vistazo si Bots Lab Pro puede proteger bien tu web en este hosting y qué conviene ajustar.') + '</p></div><button class="wpbl-btn" data-rediag>' + ic('refresh') + T('Volver a comprobar') + '</button></div><div data-body></div>';
			sec.insertAdjacentHTML('beforeend', '<div data-diagx></div>');
			S.emit('diagnostics:init', sec, sec.querySelector('[data-diagx]'));
			S.on(sec, 'click', '[data-rediag]', function () { diag(); });
			S.on(sec, 'click', '[data-dgo]', function (e, b) { S.upsell("shield_mode"); });
			diag();
		},
		show: function () { diag(); }
	});
	function diag() {
		var b = diagSec.querySelector('[data-body]');
		S.api('diagnostics', {}, { silent: true }).then(function (r) {
			var G = { ip: T('IP y Cloudflare'), seo: T('Buscadores y SEO'), protect: T('Protección'), data: T('Registro y tareas'), host: T('Tu hosting') };
			var L = { ok: 'ok', info: 'info', warning: 'warning', critical: 'critical' };
			var sm = r.summary, lvl = sm.critical ? 'critical' : sm.warning ? 'warning' : 'ok';
			var h = '<div class="wpbl-hero is-' + lvl + '"><span class="wpbl-hero-icon">' + ic(lvl === 'ok' ? 'check' : 'alert') + '</span><div><h2>' + (lvl === 'ok' ? T('Todo listo: Bots Lab Pro funciona correctamente') : lvl === 'warning' ? T('Funciona, con algunos puntos a revisar') : T('Hay problemas que conviene resolver')) + '</h2><p>' + sm.ok + ' ' + T('correctos') + ' · ' + sm.warning + ' ' + T('a revisar') + ' · ' + sm.critical + ' ' + T('críticos') + '</p></div></div>';
			Object.keys(G).forEach(function (g) {
				var list = r.checks.filter(function (c) { return c.group === g; });
				if (!list.length) return;
				h += '<div class="wpbl-section-title wpbl-mt">' + G[g] + '</div><div class="wpbl-stack">' + list.map(function (c) {
					return H.callout(L[c.level], c.title, esc(c.text) + (c.fix ? '<span style="display:block;margin-top:6px"><b>' + T('Cómo resolverlo:') + '</b> ' + esc(c.fix) + '</span>' : ''), c.action ? '<button type="button" class="wpbl-btn sm" data-dgo="' + esc(c.action) + '">' + (c.action === 'protect' ? T('Activar Protección') : T('Ir a Ajustes')) + '</button>' : '');
				}).join('') + '</div>';
			});
			b.innerHTML = h;
		});
	}

	/* ================= INSIGHT: info + actions for any URL / country / type / bot ================= */
	function prefixOf(path) {
		var m = path.match(/^\/wp-json\/[^\/]+\/(?:v\d+\/)?/);
		if (m) return m[0];
		var parts = path.replace(/\/+$/, '').split('/');
		return parts.length > 2 ? parts.slice(0, -1).join('/') + '/' : path;
	}
	function scopeCond(type, value, match) {
		if (type === 'path') return match === 'prefix' ? { f: 'path', o: 'starts_with', v: value } : { f: 'path', o: 'eq', v: value };
		if (type === 'country') return { f: 'country', o: 'in', v: [value] };
		if (type === 'category') return { f: 'category', o: 'in', v: [value] };
		return { f: 'bot_name', o: 'eq', v: value };
	}
	function insightTitle(type, value) {
		if (type === 'path') return value;
		if (type === 'country') return F.flag(value) + ' ' + F.country(value);
		if (type === 'category') return H.catLabel(value);
		return value;
	}
	function insightActions(r) {
		var t = r.type, v = r.value, k = r.kpi, total = +k.total || 1, botsPct = (+k.bots || 0) / total * 100;
		var bad = 0; r.cats.forEach(function (c) { if (['tool', 'bot', 'scanner'].indexOf(c.category) >= 0) bad += +c.n; });
		var badPct = bad / total * 100, scope = scopeCond(t, v, r.match), label = t === 'path' ? (r.match === 'prefix' ? T('todas las URL que empiezan por') + ' ' + v : T('esta URL')) : insightTitle(t, v);
		var A = [];
		var rule = function (key, color, icon, title, sub, name, conds, action, param, rec, warn) { A.push({ key: key, color: color, icon: icon, title: title, sub: sub, rec: rec, warn: warn, rule: { name: name, description: T('Creada desde el panel de investigación.'), enabled: 1, priority: action === 'allow' ? 3 : 90, match_type: 'all', conditions: conds, action: action, param: param || 0 } }); };
		if (t === 'path') {
			var ex = r.extra || {};
			if (ex.owner === 'plugin' && botsPct < 30) A.push({ key: 'ignore', color: 'green', icon: 'zap', title: T('Es de un plugin mío: dejar de registrarla'), sub: T('No se guarda cada petición. Reduce las escrituras en la base de datos.'), rec: true, list: 'ignored' });
			rule('bad', 'red', 'ban', T('Bloquear scripts y bots sin identificar aquí'), T('curl, python, escáneres y bots desconocidos. Buscadores, redes sociales y personas siguen entrando.'), T('Sin scripts en') + ' ' + v, [scope, { f: 'category', o: 'in', v: ['tool', 'bot', 'scanner'] }], 'block', 0, badPct >= 20);
			rule('allbots', 'red', 'shield', T('Bloquear todos los bots aquí'), T('Los buscadores verificados siguen pasando siempre. Corta IA, herramientas SEO, previsualizaciones y monitores.'), T('Sin bots en') + ' ' + v, [scope, { f: 'is_bot', o: 'is', v: true }], 'block', 0, botsPct >= 80 && ex.owner !== 'plugin', T('Revisa la lista de bots de abajo: si alguno es tuyo (monitor, app, integración), permítelo antes.'));
			rule('throttle', 'amber', 'clock', T('Frenar a quien abuse'), T('Más de 30 peticiones por minuto a') + ' ' + label + ' → ' + T('429 durante 60 s.'), T('Freno en') + ' ' + v, [scope, { f: 'rate_1m', o: 'gt', v: 30 }], 'throttle', 60, false);
			rule('challenge', 'violet', 'shieldCheck', T('Desafío a visitantes sospechosos'), T('Riesgo ≥ 40: las personas pasan en un segundo, los bots no.'), T('Desafío en') + ' ' + v, [scope, { f: 'risk', o: 'gte', v: 40 }], 'challenge', 0, false);
			if (/^\/wp-json\//.test(v) && ex.owner === 'core') rule('logged', 'red', 'lock', T('Solo para usuarios conectados'), T('Cierra esta parte de la API REST a visitantes anónimos. Algunas apps, Jetpack o integraciones la usan: pruébalo antes.'), T('API privada') + ' ' + v, [scope, { f: 'logged_in', o: 'is', v: false }, { f: 'verified', o: 'not_in', v: ['verified'] }], 'block', 0, botsPct >= 85, T('Puede romper integraciones que leen tu contenido por la API.'));
			A.push(ex.excluded ? { key: 'unexclude', color: 'blue', icon: 'refresh', title: T('Volver a filtrar esta URL'), sub: T('Ahora mismo está excluida de todos los filtros') + ' (' + ex.excluded + ').', list: 'excluded', remove: ex.excluded } : { key: 'exclude', color: 'blue', icon: 'check', title: T('Es mía: no filtrarla nunca'), sub: T('Para webhooks, pasarelas de pago o tus propias apps. Nunca se le aplicará ninguna regla.'), list: 'excluded' });
			if (ex.ignored) A.push({ key: 'unignore', color: 'blue', icon: 'refresh', title: T('Volver a registrarla'), sub: T('Ahora mismo no se guarda en el registro') + ' (' + ex.ignored + ').', list: 'ignored', remove: ex.ignored });
			else if (!(ex.owner === 'plugin' && botsPct < 30)) A.push({ key: 'ignore', color: 'green', icon: 'zap', title: T('Dejar de registrarla'), sub: T('No ocupa espacio en el registro de peticiones.'), list: 'ignored' });
		} else if (t === 'country') {
			rule('cbots', 'red', 'ban', T('Bloquear los bots de este país'), T('Las personas de ese país siguen entrando. Los buscadores verificados también.'), T('Sin bots de') + ' ' + v, [scope, { f: 'is_bot', o: 'is', v: true }], 'block', 0, botsPct >= 70);
			rule('cchal', 'violet', 'shieldCheck', T('Desafío a todo el tráfico de este país'), T('Cada visitante nuevo tiene que pasar un desafío invisible de un segundo.'), T('Desafío a') + ' ' + v, [scope], 'challenge', 0, false);
			rule('cthr', 'amber', 'clock', T('Frenar a quien abuse desde este país'), T('Más de 30 peticiones por minuto → 429.'), T('Freno a') + ' ' + v, [scope, { f: 'rate_1m', o: 'gt', v: 30 }], 'throttle', 60, false);
			rule('cblock', 'red', 'globe', T('Bloquear el país entero'), T('Nadie de ese país podrá entrar (excepto buscadores verificados).'), T('País bloqueado') + ' ' + v, [scope], 'block', 0, false, T('Solo si no tienes ningún visitante real de ese país.'));
		} else if (t === 'category') {
			if (v === 'search' || v === 'ads' || v === 'human') A.push({ key: 'none', color: 'green', icon: 'check', title: v === 'human' ? T('Son personas') : T('Necesarios para tu posicionamiento'), sub: v === 'human' ? T('No hay nada que bloquear aquí.') : T('El modo SEO seguro los deja pasar siempre. Bloquearlos te haría perder posiciones.'), info: true });
			else {
				rule('kblock', 'red', 'ban', T('Bloquear este tipo de visitante'), T('Todos los') + ' ' + H.catLabel(v) + ' ' + T('reciben un 403.'), T('Bloquear') + ' ' + H.catLabel(v), [scope], 'block', 0, ['tool', 'bot', 'scanner'].indexOf(v) >= 0);
				rule('kthr', 'amber', 'clock', T('Frenarlos'), T('Pueden entrar, pero a más de 20 peticiones por minuto reciben 429.'), T('Frenar') + ' ' + H.catLabel(v), [scope, { f: 'rate_1m', o: 'gt', v: 20 }], 'throttle', 120, ['ai', 'seo'].indexOf(v) >= 0);
				rule('kchal', 'violet', 'shieldCheck', T('Desafío JavaScript'), T('Los bots no pueden pasarlo: en la práctica es un bloqueo que no afecta a personas.'), T('Desafío a') + ' ' + H.catLabel(v), [scope], 'challenge', 0, false);
			}
		} else {
			rule('bblock', 'red', 'ban', T('Bloquear este bot'), T('Todas las peticiones de') + ' ' + v + ' ' + T('reciben un 403, venga de la IP que venga.'), T('Bloquear') + ' ' + v, [scope], 'block', 0, badPct >= 50);
			rule('bthr', 'amber', 'clock', T('Frenar este bot'), T('A más de 20 peticiones por minuto recibe 429 (los bots legítimos bajan el ritmo).'), T('Frenar') + ' ' + v, [scope, { f: 'rate_1m', o: 'gt', v: 20 }], 'throttle', 120, false);
			rule('ballow', 'green', 'check', T('Permitir siempre este bot'), T('Ninguna regla le afectará. Úsalo para tus monitores, apps o integraciones.'), T('Permitir') + ' ' + v, [scope], 'allow', 0, false, T('Cualquiera puede copiar el nombre de un bot: úsalo solo si es tuyo.'));
		}
		// Only one recommendation: the first (most specific) one.
		var seen = false;
		A.forEach(function (x) { if (x.rec && !seen) { seen = true; } else { x.rec = false; } });
		return A;
	}
	function insight(type, value, match, range) {
		match = match || 'exact'; range = range || '7d';
		var orig = value, cur = { r: null, acts: [] };
		var m = S.modal({ title: T('Investigar y actuar'), size: 'lg', body: '<div class="wpbl-skeleton"><i></i><i></i></div>' });
		var load = function () {
			value = match === 'prefix' && type === 'path' ? prefixOf(orig) : orig;
			S.api('insight', { type: type, value: value, match: match, range: range }).then(function (r) { render(r); }).catch(function () { m.close(); });
		};
		var render = function (r) {
			var k = r.kpi, total = +k.total || 0, bots = +k.bots || 0, perDay = total / r.days;
			var tl = { path: T('URL'), country: T('País'), category: T('Tipo de visitante'), bot: T('Bot') }[type];
			var h = '<div class="wpbl-row between" style="margin-bottom:14px"><div style="min-width:0"><div class="wpbl-small wpbl-muted">' + esc(tl) + '</div><div style="font-size:17px;font-weight:700;overflow-wrap:anywhere" class="' + (type === 'path' ? 'mono' : '') + '">' + (type === 'country' ? insightTitle(type, value) : esc(insightTitle(type, r.value))) + '</div></div><div class="wpbl-row">' +
				(type === 'path' && prefixOf(orig) !== orig ? H.seg('ins-match', [['exact', T('Solo esta URL')], ['prefix', T('Todo') + ' ' + prefixOf(orig) + '*']], match) : '') + H.seg('ins-range', [['24h', '24 h'], ['7d', T('7 días')], ['30d', T('30 días')]], range) + '</div></div>';
			if (!total) {
				h += H.empty(T('Sin peticiones en este periodo'), T('Prueba con un periodo más largo.'), 'activity');
			} else {
				h += '<div class="wpbl-grid wpbl-g4">' +
					'<div class="wpbl-card wpbl-kpi is-accent"><div class="wpbl-kpi-label">' + T('Peticiones') + '</div><div class="wpbl-kpi-value">' + F.compact(total) + '</div><div class="wpbl-kpi-foot">' + F.pct(r.share, 1) + ' ' + T('de toda la web') + ' · ' + F.compact(perDay) + T('/día') + '</div></div>' +
					'<div class="wpbl-card wpbl-kpi"><div class="wpbl-kpi-label">' + T('Bots') + '</div><div class="wpbl-kpi-value">' + F.pct(bots / total * 100, 0) + '</div><div class="wpbl-kpi-foot">' + F.num(k.humans) + ' ' + T('de personas') + ' · ' + F.num(k.ips) + ' IPs</div></div>' +
					'<div class="wpbl-card wpbl-kpi"><div class="wpbl-kpi-label">' + T('Consumo de servidor') + '</div><div class="wpbl-kpi-value">' + F.dur((+k.rt || 0) / 1000) + '</div><div class="wpbl-kpi-foot">' + F.pct(r.share_rt, 1) + ' ' + T('de la CPU PHP') + ' · ' + F.num(k.avg_rt) + ' ms ' + T('de media') + (+k.q ? ' · ' + F.compact(k.q) + ' ' + T('consultas') : '') + '</div></div>' +
					'<div class="wpbl-card wpbl-kpi"><div class="wpbl-kpi-label">' + T('Ya frenadas') + '</div><div class="wpbl-kpi-value">' + F.compact((+k.blocked || 0) + (+k.simulated || 0)) + '</div><div class="wpbl-kpi-foot">' + F.num(k.blocked) + ' ' + T('bloqueadas') + ' · ' + F.num(k.simulated) + ' ' + T('simuladas') + ' · ' + F.num(k.s404) + ' 404</div></div></div>';
				var ex = r.extra || {};
				if (ex.owner === 'plugin') h += '<div class="wpbl-mt">' + H.callout('info', T('Endpoint de un plugin de tu web'), T('Lo registra el plugin') + ' «' + esc(ex.namespace) + '». ' + T('Si es tuyo (analítica, latidos, tracking) y lo usan sobre todo personas, lo mejor es dejar de registrarlo.')) + '</div>';
				if (ex.owner === 'core') h += '<div class="wpbl-mt">' + H.callout('info', T('API pública de WordPress'), T('Los scrapers la usan para copiar tu contenido de golpe. Las apps y algunas integraciones también: mira abajo quién la pide.')) + '</div>';
				if (ex.owner === 'ajax') h += '<div class="wpbl-mt">' + H.callout('warning', T('admin-ajax.php es compartido'), T('Lo usan muchos plugins para el carrito, formularios o búsquedas. No lo bloquees entero: actúa solo sobre los bots que abusan.')) + '</div>';
				if (r.rules.length) h += '<div class="wpbl-mt">' + H.callout('ok', T('Ya tienes reglas que le afectan'), r.rules.map(function (x) { return '<b>' + esc(x.name) + '</b> (' + esc(x.action) + (+x.enabled ? '' : ', ' + T('desactivada')) + ')'; }).join(' · ')) + '</div>';
				h += '<h3 class="wpbl-section-title">' + ic('zap') + T('Tomar acciones') + ' <small>' + T('Simulación de impacto; protección disponible en el plugin Pro independiente.') + '</small></h3><div class="wpbl-ins-acts">' +
					insightActions(r).map(function (a, i) { return '<button type="button" class="wpbl-actbox ' + a.color + (a.rec ? ' is-rec' : '') + '" data-ia="' + i + '"' + (a.info ? ' disabled' : '') + '><span class="ai">' + ic(a.icon) + '</span><span><b>' + esc(a.title) + (a.rec ? ' <span class="wpbl-badge accent">' + T('Recomendado') + '</span>' : '') + '</b><small>' + esc(a.sub) + '</small></span></button>'; }).join('') + '</div><div data-iprev></div>';
				h += '<h3 class="wpbl-section-title">' + ic('users') + T('Quién lo pide') + '</h3><div class="wpbl-card"><div class="wpbl-scrollbox" style="max-height:330px"><table class="wpbl-table fit compact"><colgroup><col style="width:42%"><col style="width:18%"><col style="width:13%"><col style="width:12%"><col style="width:15%"></colgroup><thead><tr><th>' + T('Visitante') + '</th><th>' + T('Riesgo') + '</th><th class="r">' + T('Peticiones') + '</th><th class="r">CPU</th><th class="r">' + T('Opciones') + '</th></tr></thead><tbody>' +
					r.top.map(function (x) { return '<tr class="is-' + (+x.verified === 3 ? 'high' : H.level(x.risk)) + '"><td><div class="who">' + H.avatar(x) + '<div class="wpbl-cellstack"><div class="l1">' + esc(H.name(x)) + ' ' + H.verified(x.verified) + '</div><div class="l2"><span class="wpbl-flag">' + F.flag(x.country) + '</span><span class="mono">' + esc(x.ip) + '</span>' + H.cat(x.category) + (x.listed === 'block' ? '<span class="wpbl-badge crit">' + T('Bloqueado') + '</span>' : '') + '</div></div></div></td><td>' + danger(x.risk, x.verified) + '</td><td class="r wpbl-num">' + F.num(x.n) + '</td><td class="r wpbl-num wpbl-small">' + F.dur((+x.rt || 0) / 1000) + '</td><td class="r"><div class="wpbl-rowbtns"><button class="wpbl-btn xs" data-ivd="' + x.id + '">' + T('Ver') + '</button><button class="wpbl-btn xs primary" data-iact="' + x.id + '">' + T('Acciones') + '</button></div></td></tr>'; }).join('') + '</tbody></table></div></div>';
				h += '<div class="wpbl-grid wpbl-g2 wpbl-mt"><div class="wpbl-card"><div class="wpbl-card-head"><h3>' + T('Por tipo de visitante') + '</h3></div><div class="wpbl-card-body">' + H.bars(r.cats.map(function (c) { return { label: H.catLabel(c.category), value: +c.n, color: H.catColor(c.category), display: F.compact(c.n) + ' · ' + F.num(c.ips) + ' IPs', ins: type !== 'category' ? { type: 'category', value: c.category } : null }; })) + '</div></div>' +
					'<div class="wpbl-card"><div class="wpbl-card-head"><h3>' + (type === 'path' ? T('Bots que la piden') : T('URLs más pedidas')) + '</h3></div><div class="wpbl-card-body">' + (type === 'path' ? (r.bots.length ? H.bars(r.bots.map(function (b) { return { label: H.name({ bot_name: b.name }), value: +b.n, color: H.catColor(b.category), post: +b.verified === 2 ? ' ✓' : (+b.verified === 3 ? ' ⚠' : ''), display: F.compact(b.n), ins: { type: 'bot', value: b.name } }; })) : '<p class="wpbl-muted" style="margin:0">' + T('Ningún bot identificado.') + '</p>') : H.bars(r.paths.map(function (pp) { return { label: pp.path, value: +pp.n, color: '#161616', display: F.compact(pp.n), ins: { type: 'path', value: pp.path } }; }))) + '</div></div></div>';
				h += '<div class="wpbl-card wpbl-mt"><div class="wpbl-card-head"><h3>' + T('A qué horas') + '</h3><span class="wpbl-sub">' + T('hora local') + '</span></div><div class="wpbl-card-body"><div class="wpbl-chart" data-ih></div></div></div>';
			}
			m.el.querySelector('.wpbl-modal-body').innerHTML = h;
			if (total) {
				var hrs = []; for (var i = 0; i < 24; i++) hrs.push(i + 'h');
				C.bars(m.el.querySelector('[data-ih]'), { labels: hrs, stacked: true, height: 160, series: [{ name: T('Personas'), color: '#00b894', data: r.hours }, { name: T('Bots'), color: '#f47230', data: r.hours_b }] });
			}
			cur.r = r; cur.acts = total ? insightActions(r) : [];
		};
		S.on(m.el, 'click', '[data-ia]', function (e, b) {
				var a = cur.acts[+b.dataset.ia], prev = m.el.querySelector('[data-iprev]');
				if (!a || a.info) return;
				if (a.list && a.list !== 'ignored') { S.upsell('rules'); return; }
				if (a.list) {
					S.busy(b, 1);
					S.api('path_list', { list: a.list, path: a.remove || value, remove: a.remove ? 1 : 0 }).then(function (res) { D.shield = res.settings; S.toast(T('Hecho')); load(); });
					return;
				}
				prev.innerHTML = '<div class="wpbl-ins-preview">' + T('Comprobando el efecto con tu tráfico real…') + '</div>';
				S.api('rule_test', a.rule).then(function (r) { prev.textContent = T('Peticiones analizadas') + ': ' + F.num(r.total) + ' · ' + T('Coincidencias') + ': ' + F.num(r.matched) + ' · ' + T('Datos no disponibles') + ': ' + F.num(r.unknown); }).catch(function () { prev.textContent = T('Error'); });
			});
		S.on(m.el, 'click', '[data-ivd]', function (e, b) { m.close(); visitor(b.dataset.ivd); });
		S.on(m.el, 'click', '[data-iact]', function (e, b) { var x = (cur.r ? cur.r.top : []).filter(function (z) { return z.id == b.dataset.iact; })[0]; if (x) actions(x, load); });
		S.bindSeg(m.el, 'ins-match', function (vv) { match = vv; load(); });
		S.bindSeg(m.el, 'ins-range', function (vv) { range = vv; load(); });
		load();
	}
	S.insight = insight;
	d.addEventListener('click', function (e) {
		var el = e.target.closest('[data-ins-type]');
		if (!el || e.target.closest('button[data-act],button[data-vact],button[data-tact]')) return;
		e.preventDefault(); e.stopPropagation();
		insight(el.dataset.insType, el.dataset.insValue);
	}, true);

	/* ---- Setup wizard (for zero-experience users) ---- */
	function wizard(settingsSec) {
		var Q = [
			{ k: 'ip_source', t: T('¿Tu web pasa por Cloudflare u otro proxy/CDN?'), h: T('Es importante para ver la IP real de cada visitante. Si no lo sabes, deja "No lo sé": lo detectamos de forma segura.'), o: [['auto', T('No lo sé'), T('Detección automática y segura.'), 1], ['cloudflare', T('Sí, Cloudflare'), T('Usaremos la IP que envía Cloudflare.')], ['remote_addr', T('No, conexión directa'), T('Servidor sin proxy delante.')], ['x_forwarded_for', T('Otro proxy / balanceador'), T('Usaremos X-Forwarded-For (configura los proxies de confianza después).')]] },
			{ k: 'log_requests', t: T('¿Qué quieres registrar?'), h: T('Elige qué peticiones se guardan en la base de datos.'), o: [['all', T('Todas las peticiones'), '', 1], ['suspicious', T('Solo bots, errores y sospechosas (menos carga)'), '']] },
			{ k: 'sample_legit', t: T('¿Cuánto tráfico normal quieres guardar?'), h: T('El muestreo reduce el uso de la base de datos.'), o: [[100, T('Guardar todo (100%)'), '', 1], [50, '50%', ''], [10, '10%', '']] },
			{ k: 'dns_verify', t: T('¿Quieres verificar automáticamente los buscadores por DNS?'), h: T('Consulta en el DNS de tu servidor la IP de quien dice ser Google, Bing, etc. Es opcional y puedes cambiarlo después en Ajustes.'), o: [['0', T('No verificar automáticamente'), '', 1], ['1', T('Verificar buscadores por DNS'), '']] },
			{ k: 'rdns_enrich', t: T('¿Quieres enriquecer las IP mediante DNS inverso?'), h: T('Consulta DNS opcional para identificar redes de centros de datos.'), o: [['0', T('No consultar DNS adicional'), '', 1], ['1', T('Consulta DNS opcional'), '']] },
			{ k: 'js_beacon', t: T('¿Quieres activar la señal JavaScript?'), h: T('Actívala solo con la base legal o consentimiento necesario. Usa sessionStorage y envía el indicador webdriver a tu sitio.'), o: [['0', T('No enviar señales JavaScript'), '', 1], ['1', T('Enviar señal JavaScript'), '']] },
			{ k: 'retention_legit', t: T('¿Cuántos días quieres guardar el tráfico normal?'), h: T('Puedes modificar la retención después en Ajustes.'), o: [[7, T('7 días'), '', 1], [30, T('30 días'), ''], [90, T('90 días'), '']] },
			{ k: 'mode', t: T('¿Quieres iniciar el análisis?'), h: T('La versión gratuita nunca bloquea tráfico.'), o: [['monitor', T('Activar análisis'), '', 1], ['off', T('Desactivado'), '']] }
		];
		var ans = {}, i = 0;
		Q.forEach(function (q) { q.o.forEach(function (o) { if (o[3]) ans[q.k] = o[0]; }); });
		var m = S.modal({ title: T('Asistente de configuración'), size: 'lg', body: '<div data-w></div>', foot: ('<button class="wpbl-btn" data-prev>' + T('← Atrás') + '</button><span class="wpbl-grow"></span><button class="wpbl-btn primary" data-next>' + T('Siguiente →') + '</button>') });
		var draw = function () {
			var q = Q[i];
			m.el.querySelector('[data-w]').innerHTML = '<div class="wpbl-wiz-steps">' + Q.map(function (_, k) { return '<i class="' + (k <= i ? 'on' : '') + '"></i>'; }).join('') + ('</div><div class="wpbl-small wpbl-muted">' + T('Paso') + ' ') + (i + 1) + ' ' + T('de') + ' ' + Q.length + '</div><h3 style="font-size:18px;margin-top:4px">' + esc(q.t) + '</h3><p class="wpbl-muted" style="margin:6px 0 0">' + esc(q.h) + '</p><div class="wpbl-choices">' + q.o.map(function (o) { return '<label class="wpbl-choice">' + (o[3] ? ('<span class="rec">' + T('Recomendado') + '</span>') : '') + '<input type="radio" name="w" value="' + esc(o[0]) + '"' + (String(ans[q.k]) === String(o[0]) ? ' checked' : '') + '><b>' + esc(o[1]) + '</b><small>' + esc(o[2]) + '</small></label>'; }).join('') + '</div>';
			m.el.querySelector('[data-prev]').style.visibility = i ? 'visible' : 'hidden';
			m.el.querySelector('[data-next]').textContent = i === Q.length - 1 ? T('Aplicar configuración') : T('Siguiente →');
		};
		S.on(m.el, 'change', 'input[name="w"]', function (e, inp) { ans[Q[i].k] = inp.value; });
		m.el.querySelector('[data-prev]').onclick = function () { if (i) { i--; draw(); } };
		m.el.querySelector('[data-next]').onclick = function (e) {
			if (i < Q.length - 1) { i++; draw(); return; }
			var btn = e.currentTarget; S.busy(btn, 1);
			ans.wizard_done = 1;
			S.api('analysis_settings', {settings:ans}).then(function (r) { D.shield=r.settings; S.toast(T('Hecho')); location.reload(); }).catch(function () { S.busy(btn, 0); });
		};
		draw();
	}
	S.wizard = wizard;

	d.addEventListener(T('DOMContentLoaded'), function () { bar(D.shield.mode); S.start(D.shield.wizard_done ? 'overview' : 'overview'); });
})(window, document);
