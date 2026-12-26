/* Bots Lab Pro — Threat dossiers: what the dangerous bots do on your site, explained. */
(function (w, d) {
	'use strict';
	var T = w.wpblT;
	var S = w.WPBL, F = S.F, H = S.H, C = w.WPBLCharts, esc = S.esc, ic = S.icon, D = S.D;
	var FREE = !!D.free;

	/* What each behaviour means, in plain words. */
	var B = {
		payload: { l: T('Inyecta código malicioso'), i: 'zap', c: '#dc2626', g: 'attack', d: T('Envía SQL, scripts o rutas trucadas para tomar el control de la web o robar datos.') },
		probe: { l: T('Busca archivos vulnerables'), i: 'search', c: '#ea580c', g: 'attack', d: T('Prueba rutas como .env, wp-config, copias de seguridad o puertas traseras para encontrar un punto débil.') },
		login: { l: T('Ataca tu login'), i: 'key', c: '#e11d48', g: 'attack', d: T('Envía usuarios y contraseñas al formulario de acceso para entrar en tu web.') },
		login_page: { l: T('Ronda la página de acceso'), i: 'lock', c: '#f43f5e', g: 'attack', d: T('Abre la página de acceso, normalmente justo antes de un ataque de contraseñas.') },
		xmlrpc: { l: T('Ataca por XML-RPC'), i: 'zap', c: '#be123c', g: 'attack', d: T('Usa xmlrpc.php para probar cientos de contraseñas en una sola petición o lanzar ataques.') },
		users: { l: T('Busca tus usuarios'), i: 'users', c: '#c2410c', g: 'attack', d: T('Saca la lista de usuarios de tu web para luego atacar sus contraseñas.') },
		admin: { l: T('Intenta entrar al administrador'), i: 'shield', c: '#b45309', g: 'attack', d: T('Pide páginas de /wp-admin sin haber iniciado sesión.') },
		form: { l: T('Envía formularios'), i: 'send', c: '#7c3aed', g: 'spam', d: T('Manda datos a tus formularios: spam en comentarios y contacto o pruebas automáticas.') },
		cart: { l: T('Toca el carrito y el pago'), i: 'cart', c: '#9333ea', g: 'spam', d: T('Añade productos o abre el pago de forma automática: fraude, pruebas de tarjetas o bloqueo de stock.') },
		search: { l: T('Hace búsquedas en tu web'), i: 'search', c: '#a855f7', g: 'spam', d: T('Lanza búsquedas internas en masa: cargan la base de datos o meten spam.') },
		content: { l: T('Copia tu contenido'), i: 'copy', c: '#2563eb', g: 'scrape', d: T('Recorre tus páginas y descarga su contenido: textos, precios o productos.') },
		api: { l: T('Lee tu API'), i: 'code', c: '#0891b2', g: 'scrape', d: T('Descarga datos directamente de la API de WordPress.') },
		feed: { l: T('Lee el sitemap y los feeds'), i: 'list', c: '#0d9488', g: 'scrape', d: T('Usa el sitemap o el RSS para descubrir todas tus páginas de golpe.') },
		asset: { l: T('Descarga archivos e imágenes'), i: 'image', c: '#64748b', g: 'scrape', d: T('Descarga imágenes, estilos y otros archivos, gastando ancho de banda.') },
		notfound: { l: T('Pide páginas que no existen'), i: 'alert', c: '#94a3b8', g: 'noise', d: T('Prueba direcciones inventadas: errores 404 que gastan recursos del servidor.') }
	};
	var G = {
		attack: { l: T('Ataques'), c: '#dc2626' },
		spam: { l: T('Spam y fraude'), c: '#7c3aed' },
		scrape: { l: T('Copia de contenido'), c: '#2563eb' },
		noise: { l: T('Páginas inexistentes'), c: '#94a3b8' }
	};
	S.BEH = B;
	S.BEHG = G;
	var PERIOD = { '24h': T('las últimas 24 horas'), '7d': T('los últimos 7 días'), '30d': T('los últimos 30 días') };
	var st = { period: '7d', filter: 'all', data: null };

	function bm(k) { return B[k] || B.content; }
	function pill(k, n) { var m = bm(k); return '<span class="wpbl-dpill" style="--c:' + m.c + '">' + ic(m.i) + esc(m.l) + (n != null ? '<b>' + F.num(n) + '</b>' : '') + '</span>'; }
	function lc(t) { return t.charAt(0).toLowerCase() + t.slice(1); }
	function dur(s) { s = +s || 0; return s < 1 ? T('menos de 1 s') : F.dur(s); }
	function when(t) { return t ? F.dt(t) : '—'; }
	function ago(t) { return t ? F.ago(t) : '—'; }

	/* "Busca archivos vulnerables y ataca tu login" */
	function verdict(v, beh) {
		var keys = Object.keys(beh || {}).filter(function (k) { return k !== 'asset'; }).sort(function (a, b) { return beh[b] - beh[a]; });
		var att = keys.filter(function (k) { return bm(k).g === 'attack'; });
		var pick = (att.length ? att : keys).slice(0, 2).map(function (k) { return lc(bm(k).l); });
		var txt = pick.length ? pick.join(T(' y ')) : T('visita tu web');
		txt = txt.charAt(0).toUpperCase() + txt.slice(1);
		if (+v.verified === 3) txt = T('Se hace pasar por') + ' ' + esc(H.name(v)) + ' · ' + txt;
		return txt;
	}

	function status(b) {
		var p = b.period || b.totals || {};
		if (+b.listed || /block|ban/.test(b.last_action || '') && +p.blocked) return '<span class="wpbl-dstate is-blocked">' + ic('ban') + T('Bloqueado') + '</span>';
		if (+p.blocked) return '<span class="wpbl-dstate is-partial">' + ic('shield') + T('Frenado en parte') + '</span>';
		return '<span class="wpbl-dstate is-open">' + ic('alert') + T('Entra libremente') + '</span>';
	}

	/* ------------------------------------------------------------ Page */
	var ring = function (v, size, color, label) { return S.ring(v, size, color, label); };
	var GORDER = ['attack', 'spam', 'scrape', 'noise'];

	S.route('dossier', {
		init: function (sec, params) {
			sec.innerHTML = '<div class="wpbl-dx-head"><div class="wpbl-dx-title"><span class="wpbl-dx-badge">' + ic('target') + '</span><div><h2>' + T('Expedientes de amenazas') + '</h2><p>' + T('Todo lo que hacen en tu web los bots peligrosos: cuántas veces entran, cuánto tiempo se quedan, qué páginas visitan y qué intentan, explicado paso a paso.') + '</p></div></div>' +
				'<div class="wpbl-row wpbl-gap-s">' + H.seg('period', [['24h', T('24 h')], ['7d', T('7 días')], ['30d', T('30 días')]], st.period) + '<button class="wpbl-btn" data-reload>' + ic('refresh') + T('Actualizar') + '</button></div></div><div data-body><div class="wpbl-skeleton"><i></i><i></i><i></i></div></div>';
			S.bindSeg(sec, 'period', function (v) { st.period = v; load(sec); });
			S.on(sec, 'click', '[data-reload]', function () { load(sec); });
			S.on(sec, 'click', '[data-dfilter] button', function (e, b) { st.filter = b.dataset.v; b.parentNode.querySelectorAll('button').forEach(function (x) { x.classList.toggle('is-active', x === b); }); cards(sec); });
			S.on(sec, 'click', '[data-dossier]', function (e, b) { e.stopPropagation(); open(+b.dataset.dossier); });
			S.on(sec, 'click', '[data-dact]', function (e, b) { e.stopPropagation(); var v = find(+b.dataset.dact); if (v) S.actions(v, function () { load(sec); }); });
			S.on(sec, 'click', '.wpbl-dx-card', function (e, c) { if (!e.target.closest('button, a')) open(+c.dataset.id); });
			S.on(sec, 'click', '[data-gofilter]', function (e, b) { var f = sec.querySelector('[data-dfilter] button[data-v="' + b.dataset.gofilter + '"]'); if (f) { f.click(); sec.querySelector('[data-cards]').scrollIntoView({ behavior: 'smooth', block: 'start' }); } });
			load(sec, params);
		},
		show: function (sec, params) { load(sec, params); }
	});

	function find(id) { return st.data && st.data.bots.filter(function (b) { return +b.id === id; })[0]; }
	var requestId = 0;
	function load(sec, params) {
		var id = ++requestId, filter = params && params.dashboardFilter;
		if (filter) {
			st.period = '7d';
			st.filter = filter;
			sec.querySelectorAll('[data-seg="period"] button').forEach(function (b) { b.classList.toggle('is-active', b.dataset.v === st.period); });
		}
		S.api('dossier', { period: st.period }).then(function (r) {
			if (id !== requestId) return;
			st.data = r;
			render(sec, r);
			var cards = sec.querySelector('[data-cards]');
			if (filter && cards && S.current() === 'dossier') cards.scrollIntoView({ block: 'start' });
		}).catch(function () {});
	}
	function icoKpi(icon, tone, label, value, sub) { return '<div class="wpbl-dx-kpi tone-' + tone + '"><span class="wpbl-dx-kpi-ico">' + ic(icon) + '</span><div><span>' + esc(label) + '</span><b>' + value + '</b>' + (sub ? '<small>' + sub + '</small>' : '') + '</div></div>'; }

	function threatHero(r) {
		var t = r.totals;
		var exposed = t.hits ? Math.round((t.hits - t.blocked) / t.hits * 100) : 0;
		var ecol = exposed > 50 ? '#ef4444' : exposed > 10 ? '#f59e0b' : '#22c55e';
		var monitor = r.mode !== 'protect';

		/* Hero */
		return '<div class="wpbl-dx-hero">' +
			'<div class="wpbl-dx-expo">' + ring(exposed, 150, ecol, exposed + '%') + '<div class="wpbl-dx-expo-l"><b>' + T('Exposición') + '</b><span>' + T('de su tráfico entra sin bloquear') + '</span></div></div>' +
			'<div class="wpbl-dx-hero-main"><div class="wpbl-dx-tag"><i></i>' + T('Informe de amenazas') + ' · ' + esc(PERIOD[r.period]) + '</div>' +
			'<p class="wpbl-dx-lead">' + T('En') + ' ' + esc(PERIOD[r.period]) + ', <b>' + F.num(t.bots) + ' ' + (t.bots === 1 ? T('bot peligroso') : T('bots peligrosos')) + '</b> ' + T('entraron') + ' <b>' + F.num(t.hits) + ' ' + T('veces') + '</b> ' + T('en tu web, pasaron') + ' <b>' + dur(t.time) + '</b> ' + T('dentro y visitaron') + ' <b>' + F.num(t.pages) + ' ' + T('páginas') + '</b>.</p>' +
			'<div class="wpbl-dx-chips">' +
			(t.attack ? '<button type="button" class="is-red" data-gofilter="attack">' + ic('zap') + '<b>' + F.num(t.attack) + '</b> ' + T('intentos de ataque') + '</button>' : '') +
			(t.open ? '<button type="button" class="is-red" data-gofilter="open">' + ic('alert') + '<b>' + F.num(t.open) + '</b> ' + T('siguen entrando libremente') + '</button>' : '<span class="is-ok">' + ic('shieldCheck') + T('Todos están bloqueados o frenados') + '</span>') +
			(monitor && t.would ? '<span class="is-amber">' + ic('shield') + '<b>' + F.num(t.would) + '</b> ' + T('peticiones se habrían bloqueado en modo Protección') + '</span>' : '') +
			'</div></div>' +
			'<div class="wpbl-dx-hero-kpis">' +
			icoKpi('activity', 'red', T('Accesos'), F.num(t.hits), T('peticiones de bots peligrosos')) +
			icoKpi('clock', 'amber', T('Tiempo dentro'), dur(t.time), F.num(t.sessions) + ' ' + T('visitas')) +
			icoKpi('ban', 'green', T('Bloqueadas'), F.num(t.blocked), t.hits ? Math.round(t.blocked / t.hits * 100) + '% ' + T('del total') : '') +
			icoKpi('cpu', 'violet', T('Servidor consumido'), dur(t.rt / 1000), T('tiempo de CPU para atenderlos')) +
			'</div></div>';

	}

	S.dashboardThreats = function (sec) {
		var panel = document.createElement('div'), pending = false;
		panel.style.marginBottom = '16px';
		panel.innerHTML = '<div class="wpbl-skeleton"><i></i><i></i></div>';
		sec.prepend(panel);
		function refresh() {
			if (pending) return;
			pending = true;
			S.api('dossier', { period: '7d' }, { silent: true }).then(function (r) {
				panel.innerHTML = r.bots.length ? threatHero(r) : '<div class="wpbl-dx-empty">' + ic('shieldCheck') + '<h3>' + T('Ningún bot peligroso en este periodo') + '</h3><p>' + T('Cuando un bot con riesgo alto o un buscador falso visite tu web, aquí verás todo lo que hace.') + '</p></div>';
				panel.hidden = false;
			}).catch(function () { panel.hidden = true; }).then(function () { pending = false; });
		}
		S.on(panel, 'click', '[data-gofilter]', function (e, b) {
			S.go('dossier', { dashboardFilter: b.dataset.gofilter });
		});
		S.on(sec, 'click', '[data-r]', refresh);
		S.poll(function () { if (S.current() === 'overview') refresh(); }, 60000);
		refresh();
		return refresh;
	};

	function render(sec, r) {
		var body = sec.querySelector('[data-body]'), t = r.totals;
		if (!r.bots.length) {
			body.innerHTML = '<div class="wpbl-dx-empty">' + ic('shieldCheck') + '<h3>' + T('Ningún bot peligroso en este periodo') + '</h3><p>' + T('Cuando un bot con riesgo alto o un buscador falso visite tu web, aquí verás todo lo que hace.') + '</p></div>';
			return;
		}
		var h = threatHero(r);
		/* What they do */
		var beh = Object.keys(r.behaviour).filter(function (k) { return r.behaviour[k] > 0; });
		var total = beh.reduce(function (a, k) { return a + r.behaviour[k]; }, 0) || 1;
		var gsum = {}; beh.forEach(function (k) { var g = bm(k).g; gsum[g] = (gsum[g] || 0) + r.behaviour[k]; });
		h += '<div class="wpbl-dx-panel wpbl-mt"><div class="wpbl-dx-ph"><div><h3>' + T('Qué están haciendo') + '</h3><span>' + T('cada petición, clasificada') + '</span></div></div>' +
			'<div class="wpbl-dx-comp">' + GORDER.filter(function (g) { return gsum[g]; }).map(function (g) { var p = gsum[g] / total * 100; return '<i style="width:' + p + '%;background:' + G[g].c + '" title="' + esc(G[g].l) + '"></i>'; }).join('') + '</div>' +
			'<div class="wpbl-dx-comp-l">' + GORDER.filter(function (g) { return gsum[g]; }).map(function (g) { var pc = gsum[g] / total * 100; return '<span><i style="background:' + G[g].c + '"></i>' + esc(G[g].l) + ' <b>' + (pc < 1 ? '<1' : Math.round(pc)) + '%</b></span>'; }).join('') + '</div>' +
			'<div class="wpbl-dx-tiles">' + beh.map(function (k) {
				var m = bm(k), n = r.behaviour[k], p = n / total * 100;
				return '<div class="wpbl-dx-tile" style="--c:' + m.c + '"><div class="wpbl-dx-tile-top"><span class="wpbl-dx-tile-ico">' + ic(m.i) + '</span><span class="wpbl-dx-tile-pct">' + (p < 1 ? '<1' : Math.round(p)) + '%</span></div><b class="wpbl-dx-tile-n">' + F.num(n) + '</b><div class="wpbl-dx-tile-l">' + esc(m.l) + '</div><div class="wpbl-dx-tile-bar"><i style="width:' + Math.max(3, p) + '%"></i></div><small>' + esc(m.d) + '</small></div>';
			}).join('') + '</div></div>';

		/* When */
		h += '<div class="wpbl-grid wpbl-g2 wpbl-mt"><div class="wpbl-dx-panel"><div class="wpbl-dx-ph"><div><h3>' + T('Cuándo actúan') + '</h3><span>' + (r.bucket >= 86400 ? T('por día') : T('por hora')) + '</span></div></div><div data-dtl></div><div class="wpbl-dx-comp-l">' +
			GORDER.map(function (g) { return '<span><i style="background:' + G[g].c + '"></i>' + esc(G[g].l) + '</span>'; }).join('') + '</div></div>' +
			'<div class="wpbl-dx-panel"><div class="wpbl-dx-ph"><div><h3>' + T('Mapa de calor') + '</h3><span>' + T('día de la semana y hora (hora local)') + '</span></div></div><div data-dheat></div></div></div>';

		/* Targets + origin */
		var pmax = Math.max.apply(null, r.paths.map(function (p) { return p.n; }).concat([1]));
		h += '<div class="wpbl-grid wpbl-g-3-2 wpbl-mt"><div class="wpbl-dx-panel"><div class="wpbl-dx-ph"><div><h3>' + T('Páginas que más atacan') + '</h3><span>' + T('dónde se concentran y qué intentan en cada una') + '</span></div></div><div class="wpbl-dx-targets">' +
			r.paths.map(function (p, i) {
				var m = bm(p.beh);
				return '<div class="wpbl-dx-target" style="--c:' + m.c + '"><span class="wpbl-dx-rank">' + (i + 1) + '</span><div class="wpbl-dx-target-m"><div class="wpbl-dx-target-top"><code>' + esc(p.path) + '</code><b>' + F.num(p.n) + '</b></div><div class="wpbl-dx-target-bar"><i style="width:' + Math.max(2, p.n / pmax * 100) + '%"></i></div><div class="wpbl-dx-target-sub">' + pill(p.beh) + '<span>' + F.num(p.bots) + ' ' + (p.bots === 1 ? T('bot') : T('bots')) + ' · ' + ago(p.last) + '</span></div></div></div>';
			}).join('') + '</div></div>' +
			'<div class="wpbl-dx-panel"><div class="wpbl-dx-ph"><div><h3>' + T('Desde dónde atacan') + '</h3><span>' + T('países y redes de origen') + '</span></div></div>' + origin(r) + '</div></div>';

		/* Coordinated attacks (Bot Intelligence) */
		h += '<div data-intel></div>';

		/* Dossiers */
		h += '<div class="wpbl-dx-listhead" data-cards-anchor><div><h3>' + T('Expedientes') + ' <span>' + F.num(r.bots.length) + '</span></h3><p>' + T('Ordenados de más a menos peligroso. Pulsa un expediente para ver todo lo que ha hecho, visita a visita y petición a petición.') + '</p></div>' +
			'<div class="wpbl-dx-filter" data-dfilter>' + [['all', T('Todos'), 'list'], ['open', T('Entran libremente'), 'alert'], ['attack', T('Atacan'), 'zap'], ['spam', T('Spam y fraude'), 'send'], ['scrape', T('Copian contenido'), 'copy'], ['fake', T('Buscadores falsos'), 'search']].map(function (o) { return '<button type="button" data-v="' + o[0] + '" class="' + (st.filter === o[0] ? 'is-active' : '') + '">' + ic(o[2]) + o[1] + '</button>'; }).join('') + '</div></div>' +
			'<div class="wpbl-dx-grid" data-cards></div>';
		body.innerHTML = h;
		intel(sec.querySelector('[data-intel]'));

		var tl = r.timeline;
		C.bars(body.querySelector('[data-dtl]'), { labels: tl.t, stacked: true, height: 230, series: GORDER.map(function (g) { return { name: G[g].l, color: G[g].c, data: tl[g] }; }), xFmt: function (x) { return F.dt(x, r.bucket >= 86400 ? 'day' : 'time'); } });
		if (r.heat) C.heat(body.querySelector('[data-dheat]'), { rows: [T('Lun'), T('Mar'), T('Mié'), T('Jue'), T('Vie'), T('Sáb'), T('Dom')], data: r.heat, color: [220, 38, 38] });
		cards(sec);
	}

	function origin(r) {
		var c = r.countries, keys = Object.keys(c), tot = keys.reduce(function (a, k) { return a + c[k]; }, 0) || 1, nets = Object.keys(r.networks || {});
		return '<div class="wpbl-dx-origin">' + (keys.length ? keys.map(function (k) {
			var p = c[k] / tot * 100;
			return '<div class="wpbl-dx-ctry"><span class="wpbl-dx-flag">' + (k === '—' ? ic('globe') : F.flag(k)) + '</span><div class="wpbl-dx-ctry-m"><div><b>' + esc(k === '—' ? T('Desconocido') : F.country(k)) + '</b><span>' + F.num(c[k]) + ' · ' + Math.round(p) + '%</span></div><div class="wpbl-dx-target-bar"><i style="width:' + Math.max(2, p) + '%;background:#dc2626"></i></div></div></div>';
		}).join('') : '') + '</div>' +
			'<div class="wpbl-dx-nets"><div class="wpbl-dx-sub">' + ic('net') + T('Redes con varios atacantes') + '</div>' + (nets.length ? nets.map(function (n) { return '<div class="wpbl-dx-net"><code>' + esc(n) + '</code><span>' + F.num(r.networks[n]) + ' ' + T('IPs peligrosas') + '</span></div>'; }).join('') : '<p class="wpbl-muted" style="margin:6px 0 0">' + T('Cada bot viene de una red distinta.') + '</p>') + '</div>';
	}

	function match(b) {
		var p = b.period, f = st.filter;
		if (f === 'all') return true;
		if (f === 'open') return !+b.listed && !+p.blocked;
		if (f === 'fake') return +b.verified === 3;
		return Object.keys(p.beh).some(function (k) { return bm(k).g === f && k !== 'asset'; });
	}

	function cards(sec) {
		var box = sec.querySelector('[data-cards]');
		if (!box || !st.data) return;
		var list = st.data.bots.filter(match);
		box.innerHTML = list.length ? list.map(card).join('') : '<div class="wpbl-dx-empty" style="grid-column:1/-1">' + ic('shieldCheck') + '<h3>' + T('Ningún bot en este filtro') + '</h3></div>';
		box.querySelectorAll('[data-spark]').forEach(function (s) { var b = find(+s.dataset.spark); if (b) C.spark(s, b.period.spark, S.riskColor(b.risk, b.verified)); });
	}

	function comp(beh) {
		var keys = Object.keys(beh).filter(function (k) { return k !== 'asset'; }).sort(function (a, b) { return beh[b] - beh[a]; });
		var tot = keys.reduce(function (a, k) { return a + beh[k]; }, 0) || 1;
		return '<div class="wpbl-dx-comp sm">' + keys.map(function (k) { return '<i style="width:' + (beh[k] / tot * 100) + '%;background:' + bm(k).c + '" title="' + esc(bm(k).l) + ' · ' + F.num(beh[k]) + '"></i>'; }).join('') + '</div>';
	}

	function card(b) {
		var p = b.period, lv = +b.verified === 3 ? 'high' : H.level(b.risk), col = S.riskColor(b.risk, b.verified);
		var keys = Object.keys(p.beh).filter(function (k) { return k !== 'asset'; }).sort(function (x, y) { return p.beh[y] - p.beh[x]; }).slice(0, 3);
		return '<article class="wpbl-dx-card is-' + lv + '" data-id="' + b.id + '">' +
			'<header class="wpbl-dx-card-h">' + H.avatar(b) + '<div class="wpbl-dx-card-id"><b>' + esc(H.name(b)) + ' ' + H.verified(b.verified) + '</b><small><span class="wpbl-flag">' + F.flag(b.country) + '</span><code>' + esc(b.ip) + '</code></small>' + (b.asn ? '<small class="wpbl-dx-asn">' + esc(String(b.asn).slice(0, 40)) + '</small>' : '') + '</div>' + ring(b.risk, 54, col) + '</header>' +
			'<div class="wpbl-dx-verdict">' + ic('alert') + '<span>' + verdict(b, p.beh) + '</span></div>' +
			'<div class="wpbl-dx-stats">' +
			'<div>' + ic('activity') + '<b>' + F.num(p.hits) + '</b><span>' + T('accesos') + '</span></div>' +
			'<div>' + ic('clock') + '<b>' + dur(p.time) + '</b><span>' + T('dentro de la web') + '</span></div>' +
			'<div>' + ic('file') + '<b>' + F.num(p.pages) + '</b><span>' + T('páginas') + '</span></div>' +
			'<div>' + ic('route') + '<b>' + F.num(p.sessions) + '</b><span>' + T('visitas') + '</span></div></div>' +
			comp(p.beh) +
			'<div class="wpbl-dx-pills">' + keys.map(function (k) { return pill(k, p.beh[k]); }).join('') + '</div>' +
			'<div class="wpbl-dx-spark" data-spark="' + b.id + '"></div>' +
			'<footer class="wpbl-dx-card-f"><div>' + status(b) + '<small>' + T('Primera vez') + ' ' + ago(p.first) + ' · ' + T('última') + ' ' + ago(p.last) + '</small></div>' +
			'<div class="wpbl-row wpbl-gap-s"><button type="button" class="wpbl-btn sm" data-dact="' + b.id + '">' + ic(FREE ? 'lock' : 'shield') + T('Acciones') + (FREE ? ' <em class="wpbl-pro-tag">PRO</em>' : '') + '</button><button type="button" class="wpbl-btn sm wpbl-dx-open" data-dossier="' + b.id + '">' + T('Ver expediente') + ic('play') + '</button></div></footer>' +
			'</article>';
	}

	/* ------------------------------------------------------------ Dossier */
	function open(id) {
		var dr = S.drawer('<h3>' + T('Cargando expediente…') + '</h3>', '<div class="wpbl-skeleton"><i></i><i></i><i></i></div>');
		dr.classList.add('wpbl-drawer-wide');
		S.api('dossier_bot', { id: id }).then(function (r) { full(dr, r); }).catch(function () { S.closeDrawer(); });
	}

	function story(r) {
		var v = r.visitor, t = r.totals, beh = r.behaviour, out = [];
		var name = esc(H.name(v));
		out.push(['clock', '', T('Llegó por primera vez el') + ' <b>' + when(t.first) + '</b>' + (v.country ? ' ' + T('desde') + ' <b>' + esc(F.country(v.country)) + '</b>' : '') + (v.asn ? ' (' + esc(v.asn) + ')' : '') + '. ' + T('Su última petición fue') + ' <b>' + ago(t.last) + '</b>.']);
		if (+v.verified === 3) out.push(['alert', 'red', T('Dice ser') + ' <b>' + name + '</b>, ' + T('pero la comprobación DNS demuestra que es falso: se hace pasar por un buscador para que no lo bloquees.')]);
		out.push(['route', '', T('Ha entrado') + ' <b>' + F.num(t.hits) + ' ' + T('veces') + '</b> ' + T('en') + ' <b>' + F.num(t.sessions) + ' ' + (t.sessions === 1 ? T('visita') : T('visitas distintas')) + '</b> ' + T('y ha pasado') + ' <b>' + dur(t.time) + '</b> ' + T('dentro de tu web') + (t.sessions > 1 ? ' (' + T('la visita más larga duró') + ' ' + dur(t.longest) + ')' : '') + '. ' + T('Ha recorrido') + ' <b>' + F.num(t.pages) + ' ' + T('páginas distintas') + '</b>.']);
		var keys = Object.keys(beh).filter(function (k) { return k !== 'asset'; }).sort(function (a, b) { return beh[b] - beh[a]; }).slice(0, 4);
		if (keys.length) out.push(['zap', 'red', T('Lo que más hace:') + ' ' + keys.map(function (k) { return '<b>' + esc(lc(bm(k).l)) + '</b> (' + F.num(beh[k]) + ')'; }).join(', ') + '.']);
		if (t.errors) out.push(['x', '', T('El servidor le respondió con error') + ' <b>' + F.num(t.errors) + ' ' + T('veces') + '</b> ' + T('(páginas inexistentes, accesos denegados…).')]);
		if (t.blocked) out.push(['shieldCheck', 'ok', T('Bots Lab Pro ha bloqueado o frenado') + ' <b>' + F.num(t.blocked) + '</b> ' + T('de sus peticiones.')]);
		else if (r.listed) out.push(['shieldCheck', 'ok', T('Está en tu lista de bloqueo: sus próximas visitas se cortarán antes de que se ejecuten tu tema y el resto de plugins.')]);
		else out.push(['alert', 'red', T('Ninguna de sus peticiones ha sido bloqueada: sigue entrando libremente.') + (t.would ? ' ' + T('En modo Protección se habrían bloqueado') + ' <b>' + F.num(t.would) + '</b>.' : '')]);
		if (r.network.dangerous > 1) out.push(['net', 'red', T('Su red') + ' <code>' + esc(r.network.net) + '</code> ' + T('tiene') + ' <b>' + F.num(r.network.dangerous - 1) + ' ' + T('IPs peligrosas más') + '</b>: ' + T('probablemente es una granja de bots.')]);
		out.push(['cpu', '', T('Consumo de tu servidor:') + ' <b>' + dur(t.rt / 1000) + '</b> ' + T('de tiempo de procesamiento para atenderlo.')]);
		return out.map(function (x) { return '<li class="' + (x[1] ? 'is-' + x[1] : '') + '"><span>' + ic(x[0]) + '</span><p>' + x[2] + '</p></li>'; }).join('');
	}

	function full(dr, r) {
		var v = r.visitor, t = r.totals, lv = +v.verified === 3 ? 'high' : H.level(v.risk), col = S.riskColor(v.risk, v.verified);
		dr.querySelector('.wpbl-drawer-head .wpbl-grow').innerHTML = '<div class="wpbl-id"><div><h3>' + T('Expediente') + ' · ' + esc(H.name(v)) + '</h3></div></div>';
		var tabs = [['what', T('Qué hace'), 'zap'], ['visits', T('Visitas'), 'route'], ['pages', T('Páginas'), 'file'], ['log', T('Petición a petición'), 'list'], ['hours', T('Horario'), 'clock']];
		var h = '<div class="wpbl-dx-dhero is-' + lv + '">' +
			'<div class="wpbl-dx-dhero-id">' + H.avatar(v) + '<div><div class="wpbl-dx-dname">' + esc(H.name(v)) + ' ' + H.verified(v.verified) + '</div>' +
			'<div class="wpbl-dx-dmeta"><span class="wpbl-flag">' + F.flag(v.country) + '</span><code>' + esc(v.ip) + '</code>' + (v.asn ? '<span>' + esc(v.asn) + '</span>' : '') + (v.rdns ? '<span>' + esc(v.rdns) + '</span>' : '') + '</div>' +
			'<div class="wpbl-dx-dverdict">' + verdict(v, r.behaviour) + '</div></div></div>' +
			'<div class="wpbl-dx-dhero-risk">' + ring(v.risk, 96, col) + '<span>' + T('riesgo') + '</span></div></div>' +
			'<div class="wpbl-dx-dkpis">' +
			icoKpi('activity', 'red', T('Accesos'), F.num(t.hits)) + icoKpi('route', 'blue', T('Visitas'), F.num(t.sessions)) + icoKpi('clock', 'amber', T('Tiempo dentro'), dur(t.time)) + icoKpi('clock', 'amber', T('Visita más larga'), dur(t.longest)) +
			icoKpi('file', 'blue', T('Páginas'), F.num(t.pages)) + icoKpi('x', 'red', T('Errores'), F.num(t.errors)) + icoKpi('ban', 'green', T('Bloqueadas'), F.num(t.blocked)) + icoKpi('cpu', 'violet', T('Servidor'), dur(t.rt / 1000)) + '</div>' +
			actionBar(v, r) +
			'<div class="wpbl-dx-story"><div class="wpbl-dx-sub">' + ic('file') + T('Lo que ha pasado') + '</div><ul>' + story(r) + '</ul></div>' +
			'<div class="wpbl-dtabs">' + tabs.map(function (x, i) { return '<button type="button" data-dtab="' + x[0] + '" class="' + (i ? '' : 'is-active') + '">' + ic(x[2]) + x[1] + '</button>'; }).join('') + '</div>' +
			'<div data-dpanel="what">' + panelWhat(r) + '</div>' +
			'<div data-dpanel="visits" hidden>' + panelVisits(r) + '</div>' +
			'<div data-dpanel="pages" hidden>' + panelPages(r) + '</div>' +
			'<div data-dpanel="log" hidden>' + panelLog(r) + '</div>' +
			'<div data-dpanel="hours" hidden><div class="wpbl-dx-panel"><div class="wpbl-dx-ph"><div><h3>' + T('A qué hora entra (hora local)') + '</h3></div></div><div data-dhours></div></div></div>';
		var bodyEl = dr.querySelector('.wpbl-drawer-body');
		bodyEl.innerHTML = h;
		bodyEl.querySelectorAll('[data-dtab]').forEach(function (b) {
			b.addEventListener('click', function () {
				bodyEl.querySelectorAll('[data-dtab]').forEach(function (x) { x.classList.toggle('is-active', x === b); });
				bodyEl.querySelectorAll('[data-dpanel]').forEach(function (p) { p.hidden = p.dataset.dpanel !== b.dataset.dtab; });
				if (b.dataset.dtab === 'hours') C.bars(bodyEl.querySelector('[data-dhours]'), { labels: r.hours.map(function (_, i) { return i + 'h'; }), height: 220, series: [{ name: T('Peticiones'), color: '#dc2626', data: r.hours }] });
			});
		});
		bodyEl.querySelectorAll('[data-qa]').forEach(function (b) { b.addEventListener('click', function () { quick(b.dataset.qa, v, r, dr); }); });
		var more = bodyEl.querySelector('[data-qmore]');
		if (more) more.addEventListener('click', function () { S.actions(v, function () { S.closeDrawer(); }); });
		var log = bodyEl.querySelector('[data-logq]');
		if (log) log.addEventListener('input', function () { var q = log.value.toLowerCase(); bodyEl.querySelectorAll('[data-dlog] tr').forEach(function (tr) { tr.hidden = q && tr.textContent.toLowerCase().indexOf(q) < 0; }); });
	}

	function actionBar(v, r) {
		if (+v.verified === 2) return H.callout('ok', T('Buscador verificado'), T('Es un buscador real: bloquearlo dañaría tu posicionamiento.'));
		var A = [['block', 'ban', T('Bloquear'), 'red'], ['block_range', 'globe', T('Bloquear su red'), 'crimson'], ['ban', 'clock', T('Bloquear 24 h'), 'orange'], ['kick', 'x', T('Expulsar ahora'), 'amber'], ['watch', 'eye', T('Vigilar'), 'violet']];
		return '<div class="wpbl-dx-act' + (FREE ? ' is-free' : '') + '"><div class="wpbl-dx-act-l">' + ic(FREE ? 'lock' : 'shield') + '<div><b>' + (FREE ? T('Acciones de Bots Lab Pro') : T('Actúa sobre este bot')) + '</b><span>' + (FREE ? T('La versión gratuita solo analiza. Pulsa una acción para ver lo que haría.') : (r.listed ? T('Ya está en tu lista de bloqueo.') : T('Todo se puede deshacer en Listas IP.'))) + '</span></div></div>' +
			'<div class="wpbl-dx-act-b">' + A.map(function (a) { return '<button type="button" class="tone-' + a[3] + '" data-qa="' + a[0] + '">' + ic(FREE ? 'lock' : a[1]) + '<span>' + a[2] + '</span>' + (FREE ? '<em class="wpbl-pro-tag">PRO</em>' : '') + '</button>'; }).join('') +
			'<button type="button" class="is-more" data-qmore>' + T('Más acciones…') + '</button></div></div>';
	}

	function quick(k) { S.upsell('act_' + k); }

	function panelWhat(r) {
		var beh = r.behaviour, keys = Object.keys(beh).sort(function (a, b) { return beh[b] - beh[a]; }), total = keys.reduce(function (a, k) { return a + beh[k]; }, 0) || 1;
		var h = '<div class="wpbl-dx-tiles">' + keys.map(function (k) {
			var m = bm(k), p = beh[k] / total * 100;
			return '<div class="wpbl-dx-tile" style="--c:' + m.c + '"><div class="wpbl-dx-tile-top"><span class="wpbl-dx-tile-ico">' + ic(m.i) + '</span><span class="wpbl-dx-tile-pct">' + (p < 1 ? '<1' : Math.round(p)) + '%</span></div><b class="wpbl-dx-tile-n">' + F.num(beh[k]) + '</b><div class="wpbl-dx-tile-l">' + esc(m.l) + '</div><div class="wpbl-dx-tile-bar"><i style="width:' + Math.max(3, p) + '%"></i></div><small>' + esc(m.d) + '</small></div>';
		}).join('') + '</div>';
		if (r.attempts.length) {
			h += '<div class="wpbl-dx-panel wpbl-mt"><div class="wpbl-dx-ph"><div><h3>' + T('Lo que intentó exactamente') + '</h3><span>' + T('peticiones de ataque con sus datos') + '</span></div></div><div class="wpbl-dx-attempts">' +
				r.attempts.map(function (a) { return '<div class="wpbl-dx-attempt" style="--c:' + bm(a.beh).c + '"><div class="wpbl-dx-attempt-h">' + pill(a.beh) + '<span>' + when(a.t) + '</span>' + H.status(a.status) + '</div><code>' + esc(a.method) + ' ' + esc(a.path) + '<span class="wpbl-dqs">?' + esc(a.qs) + '</span></code></div>'; }).join('') + '</div></div>';
		}
		var rules = Object.keys(r.rules || {});
		if (rules.length) h += '<div class="wpbl-dx-panel wpbl-mt"><div class="wpbl-dx-ph"><div><h3>' + T('Reglas que ha activado') + '</h3></div></div><div class="wpbl-dx-pills">' + rules.map(function (n) { return '<span class="wpbl-dx-rule">' + ic('shield') + esc(n) + '<b>' + F.num(r.rules[n]) + '</b></span>'; }).join('') + '</div></div>';
		return h;
	}

	function panelVisits(r) {
		if (!r.sessions.length) return '<div class="wpbl-dx-empty">' + ic('route') + '<h3>' + T('Sin visitas registradas') + '</h3></div>';
		var max = Math.max.apply(null, r.sessions.map(function (s) { return s.hits; }).concat([1]));
		return '<div class="wpbl-dvisits">' + r.sessions.map(function (s, i) {
			var keys = Object.keys(s.beh).filter(function (k) { return k !== 'asset'; }).slice(0, 4);
			return '<div class="wpbl-dvisit"><div class="wpbl-dvisit-dot"></div><div class="wpbl-dvisit-body"><div class="wpbl-dvisit-top"><b>' + T('Visita') + ' ' + (r.sessions.length - i) + '</b><span>' + when(s.start) + '</span>' + (s.blocked ? '<span class="wpbl-dstate is-blocked">' + ic('ban') + F.num(s.blocked) + ' ' + T('bloqueadas') + '</span>' : '') + '</div>' +
				'<div class="wpbl-dvisit-stats"><span>' + ic('clock') + dur(s.dur) + '</span><span>' + ic('activity') + F.num(s.hits) + ' ' + T('peticiones') + '</span><span>' + ic('file') + F.num(s.pages) + ' ' + T('páginas') + '</span></div>' +
				'<div class="wpbl-dx-target-bar"><i style="width:' + Math.max(2, s.hits / max * 100) + '%;background:#dc2626"></i></div>' +
				'<div class="wpbl-dvisit-path">' + ic('route') + '<code>' + esc(s.entry) + '</code>' + (s.exit !== s.entry ? ' → <code>' + esc(s.exit) + '</code>' : '') + '</div>' +
				'<div class="wpbl-dx-pills">' + keys.map(function (k) { return pill(k, s.beh[k]); }).join('') + '</div></div></div>';
		}).join('') + '</div>';
	}

	function panelPages(r) {
		return '<div class="wpbl-dx-panel flush"><table class="wpbl-table compact"><thead><tr><th>' + T('Página') + '</th><th>' + T('Qué hace') + '</th><th class="num">' + T('Veces') + '</th><th>' + T('Respuesta') + '</th><th>' + T('Última vez') + '</th></tr></thead><tbody>' +
			r.pages.map(function (p) { return '<tr><td><code class="wpbl-dpath">' + esc(p.methods.join('/')) + ' ' + esc(p.path) + '</code></td><td>' + pill(p.beh) + '</td><td class="num"><b>' + F.num(p.n) + '</b></td><td>' + p.status.map(function (c) { return H.status(c); }).join(' ') + '</td><td class="wpbl-muted">' + ago(p.last) + '</td></tr>'; }).join('') +
			'</tbody></table></div>';
	}

	function panelLog(r) {
		return '<div class="wpbl-dx-logbar"><span class="wpbl-dx-search">' + ic('search') + '<input data-logq placeholder="' + esc(T('Filtrar por ruta, código o acción…')) + '"></span><span class="wpbl-muted">' + F.num(r.events.length) + ' ' + T('últimas peticiones') + '</span></div>' +
			'<div class="wpbl-dx-panel flush"><table class="wpbl-table compact"><thead><tr><th>' + T('Hora') + '</th><th>' + T('Petición') + '</th><th>' + T('Qué es') + '</th><th>' + T('Respuesta') + '</th><th>' + T('Resultado') + '</th><th class="num">' + T('Tiempo') + '</th></tr></thead><tbody data-dlog>' +
			r.events.map(function (e) {
				return '<tr><td class="wpbl-muted" style="white-space:nowrap">' + when(e.t) + '</td><td><code class="wpbl-dpath">' + esc(e.method) + ' ' + esc(e.path) + (e.qs ? '<span class="wpbl-dqs">?' + esc(e.qs) + '</span>' : '') + '</code>' + (e.rule ? '<small class="wpbl-muted" style="display:block">' + T('Regla') + ': ' + esc(e.rule) + '</small>' : '') + '</td><td>' + pill(e.beh) + '</td><td>' + H.status(e.status) + '</td><td>' + H.action(e.action || 'allow', +e.sim) + '</td><td class="num wpbl-muted">' + F.num(e.rt) + ' ms</td></tr>';
			}).join('') + '</tbody></table></div>';
	}

	/* ============================================================ Coordinated attacks */
	var it = { data: null };
	S.openDossier = open;

	function campTitle(c) {
		var keys = Object.keys(c.behaviour || {}).filter(function (k) { return k !== 'asset' && k !== 'notfound'; });
		var top = keys[0] || 'content';
		var map = {
			login: T('Ataque distribuido contra tu login'), xmlrpc: T('Ataque distribuido por XML-RPC'), login_page: T('Ataque distribuido contra tu login'),
			probe: T('Escaneo coordinado de archivos vulnerables'), payload: T('Inyección de código desde muchas IPs'), users: T('Búsqueda coordinada de tus usuarios'),
			admin: T('Asalto coordinado al administrador'), form: T('Spam coordinado en formularios'), cart: T('Fraude coordinado en el carrito'), search: T('Búsquedas masivas coordinadas'),
			content: T('Copia coordinada de tu contenido'), api: T('Extracción coordinada por la API'), feed: T('Rastreo coordinado de tu web')
		};
		return map[top] || T('Ataque coordinado');
	}
	function sigChips(c) {
		var out = [];
		if (c.signals.paths.length) out.push(['route', T('Mismas URLs'), c.signals.paths.length]);
		if (c.signals.ua) out.push(['bot', T('Mismo user-agent'), c.signals.ua]);
		if (c.signals.net.length) out.push(['net', T('Misma red'), c.signals.net.length]);
		if (c.signals.asn) out.push(['globe', T('Mismo proveedor'), '']);
		if (c.fake) out.push(['alert', T('Buscadores falsos'), c.fake]);
		return out.map(function (x) { return '<span class="wpbl-cp-sig">' + ic(x[0]) + esc(x[1]) + (x[2] !== '' ? '<b>' + F.num(x[2]) + '</b>' : '') + '</span>'; }).join('');
	}
	function campState(c) {
		if (!c.open) return '<span class="wpbl-dstate is-blocked">' + ic('ban') + T('Todas bloqueadas') + '</span>';
		if (c.open < c.ips) return '<span class="wpbl-dstate is-partial">' + ic('shield') + F.num(c.open) + ' ' + T('de') + ' ' + F.num(c.ips) + ' ' + T('sin bloquear') + '</span>';
		return '<span class="wpbl-dstate is-open">' + ic('alert') + T('Ninguna bloqueada') + '</span>';
	}

	function intel(box) {
		if (!box) return;
		box.innerHTML = '<div class="wpbl-dx-listhead"><div><h3>' + T('Ataques coordinados') + '</h3><p>' + T('Buscando IPs que actúan juntas…') + '</p></div></div><div class="wpbl-skeleton"><i></i></div>';
		S.api('intel', { period: st.period }).then(function (r) { it.data = r; intelRender(box, r); }).catch(function () { box.innerHTML = ''; });
	}

	function intelRender(box, r) {
		var list = r.campaigns || [];
		var h = '<div class="wpbl-dx-listhead"><div><h3>' + T('Ataques coordinados') + ' <span>' + F.num(list.length) + '</span></h3><p>' + T('IPs distintas que atacan las mismas URLs, usan el mismo navegador o vienen de la misma red. Cada grupo es una sola amenaza y se puede cortar de una vez.') + '</p></div></div>';
		if (!list.length) {
			box.innerHTML = h + '<div class="wpbl-cp-none">' + ic('shieldCheck') + '<div><b>' + T('Ningún ataque coordinado en este periodo') + '</b><span>' + T('Las IPs peligrosas que hay actúan cada una por su cuenta.') + '</span></div></div>';
			return;
		}
		h += '<div class="wpbl-cp-grid">' + list.map(function (c, i) {
			var nets = c.nets.slice(0, 3).map(function (n) { return '<code>' + esc(n.net) + '</code>'; }).join(' ');
			var keys = Object.keys(c.behaviour || {}).filter(function (k) { return k !== 'asset'; }).slice(0, 3);
			return '<article class="wpbl-cp-card' + (c.open ? ' is-open' : '') + '" data-camp="' + i + '"><div class="wpbl-cp-h"><span class="wpbl-cp-ico">' + ic('users') + '<b>' + F.num(c.ips) + '</b></span><div class="wpbl-cp-id"><b>' + esc(campTitle(c)) + '</b><small>' + F.num(c.ips) + ' ' + T('IPs') + ' · ' + F.num(c.hits) + ' ' + T('peticiones') + ' · ' + T('desde') + ' ' + ago(c.first) + '</small>' + confBadge(c) + '</div>' + ring(c.risk, 50, S.riskColor(c.risk, c.fake ? 3 : 0)) + '</div>' +
				'<div class="wpbl-cp-sigs">' + sigChips(c) + '</div>' +
				(keys.length ? '<div class="wpbl-dx-pills">' + keys.map(function (k) { return pill(k, c.behaviour[k]); }).join('') + '</div>' : '') +
				(c.paths.length ? '<ul class="wpbl-ai-top">' + c.paths.slice(0, 3).map(function (p) { return '<li><code class="wpbl-dpath">' + esc(p.path) + '</code><b>' + F.num(p.ips) + ' IPs</b></li>'; }).join('') + '</ul>' : '') +
				'<footer class="wpbl-dx-card-f"><div>' + campState(c) + (nets ? '<small>' + T('Redes') + ': ' + nets + '</small>' : '') + '</div><div class="wpbl-row wpbl-gap-s">' +
				(c.open ? '<button class="wpbl-btn sm' + (FREE ? '' : ' danger') + '" data-cact="' + i + '">' + ic(FREE ? 'lock' : 'ban') + T('Bloquear todas') + (FREE ? '<i class="wpbl-pro-tag">PRO</i>' : '') + '</button>' : '') +
				'<button class="wpbl-btn sm wpbl-dx-open" data-copen="' + i + '">' + T('Ver campaña') + ic('play') + '</button></div></footer></article>';
		}).join('') + '</div>';
		box.innerHTML = h;
		if (!box.dataset.bound) {
			box.dataset.bound = 1;
			box.addEventListener('click', function (e) {
				var a = e.target.closest('[data-cact]'), o = e.target.closest('[data-copen]'), c = e.target.closest('[data-camp]');
				if (a) { e.stopPropagation(); campAct(it.data.campaigns[+a.dataset.cact], 'block_ips', box); return; }
				if (o || (c && !e.target.closest('button, a'))) campOpen(it.data.campaigns[+(o || c).dataset[o ? 'copen' : 'camp']], box);
			});
		}
	}

	/* How sure the detection is that the group acts together (score 0-100 from the server). */
	var CONF = { high: [T('Coordinación muy probable'), 'is-high'], medium: [T('Coordinación probable'), 'is-med'], low: [T('Posible coincidencia'), 'is-low'] };
	var EVID = {
		paths: T('Piden las mismas URLs poco habituales'),
		ua: T('Comparten un user-agent poco común'),
		net: T('Salen de la misma red'),
		multi: T('Varias IPs coinciden en más de una señal'),
		risk: T('Riesgo alto en la mayoría'),
		time: T('Empezaron casi a la vez'),
		attack: T('La mayor parte de su tráfico son ataques'),
		fake: T('Algunas se hacen pasar por buscadores'),
		net_only: T('Solo comparten red: pueden ser vecinos del mismo proveedor (hosting compartido, operador móvil) y no una campaña')
	};
	function confBadge(c) {
		if (c.confidence == null) return '';
		var x = CONF[c.level] || CONF.medium;
		return '<span class="wpbl-cp-conf ' + x[1] + '" title="' + esc(T('Confianza de la detección')) + '"><i style="--p:' + (+c.confidence) + '"></i>' + esc(x[0]) + ' · ' + F.num(c.confidence) + '%</span>';
	}
	function campAct(c, what, box) {
		if (FREE && S.upsell) { S.upsell('intel_action'); return; }
		var n = what === 'block_nets' ? c.nets.filter(function (x) { return x.ips >= 2; }).length : c.open;
		var msg = what === 'block_nets' ? T('Se bloquearán sus redes completas (/24) con 2 o más IPs atacantes:') + ' <b>' + F.num(n) + '</b>. ' + T('Tu propia red nunca se incluye.') : T('Se añadirán a tu lista de bloqueo las IPs de esta campaña que aún entran:') + ' <b>' + F.num(n) + '</b>. ' + T('Nunca se incluyen tu IP ni buscadores verificados.');
		if (c.level === 'low') msg = '<b>' + T('Confianza baja:') + '</b> ' + T('estas IPs podrían no tener relación entre sí. Revisa la campaña antes de bloquearla entera.') + '<br><br>' + msg;
		S.confirm(msg, { title: what === 'block_nets' ? T('Bloquear las redes de la campaña') : T('Bloquear toda la campaña'), ok: T('Bloquear'), danger: true }).then(function (ok) {
			if (!ok) return;
			S.upsell("intel_action");
		});
	}

	function campOpen(c, box) {
		if (!c) return;
		var dr = S.drawer('<h3>' + T('Campaña') + ' · ' + esc(campTitle(c)) + '</h3>', '');
		dr.classList.add('wpbl-drawer-wide');
		var span = Math.max(0, c.last - c.first), keys = Object.keys(c.behaviour || {}).filter(function (k) { return k !== 'asset'; });
		var why = [];
		if (c.confidence != null) why.push(['target', c.level === 'low' ? '' : 'red', '<b>' + esc((CONF[c.level] || CONF.medium)[0]) + ' (' + F.num(c.confidence) + '%).</b> ' + (c.evidence || []).map(function (k) { return EVID[k]; }).filter(Boolean).join(' · ') + '.']);
		if (c.signals.paths.length) why.push(['route', 'red', T('Atacan las mismas URLs poco habituales:') + ' ' + c.signals.paths.slice(0, 4).map(function (p) { return '<code>' + esc(p) + '</code>'; }).join(', ') + (c.signals.paths.length > 4 ? '…' : '') + '. ' + T('Visitantes normales no piden estas direcciones a la vez.')]);
		if (c.signals.ua) why.push(['bot', 'red', T('Usan exactamente el mismo user-agent desde IPs distintas: es la firma de una misma herramienta repartida en varios servidores.')]);
		if (c.signals.net.length) why.push(['net', 'red', T('Varias IPs vienen de la misma red:') + ' ' + c.signals.net.slice(0, 4).map(function (n) { return '<code>' + esc(n) + '</code>'; }).join(', ') + '. ' + T('Típico de granjas de bots en un mismo proveedor.')]);
		if (c.signals.asn) why.push(['globe', '', T('La mayoría salen del mismo proveedor:') + ' <b>' + esc(c.signals.asn) + '</b>.']);
		if (c.fake) why.push(['alert', 'red', '<b>' + F.num(c.fake) + '</b> ' + T('de ellas se hacen pasar por buscadores (Google, Bing…) y la comprobación DNS lo desmiente.')]);
		why.push(c.open ? ['alert', 'red', '<b>' + F.num(c.open) + ' ' + T('de') + ' ' + F.num(c.ips) + '</b> ' + T('IPs siguen entrando libremente.')] : ['shieldCheck', 'ok', T('Todas las IPs de la campaña están bloqueadas.')]);

		var h = '<div class="wpbl-dx-dhero is-high"><div class="wpbl-dx-dhero-id"><span class="wpbl-cp-ico lg">' + ic('users') + '<b>' + F.num(c.ips) + '</b></span><div><div class="wpbl-dx-dname">' + esc(campTitle(c)) + '</div>' +
			'<div class="wpbl-dx-dmeta"><span>' + F.num(c.ips) + ' IPs</span><span>' + F.num(c.hits) + ' ' + T('peticiones') + '</span><span>' + T('del') + ' ' + when(c.first) + ' ' + T('al') + ' ' + when(c.last) + '</span></div>' +
			'<div class="wpbl-cp-sigs dark">' + sigChips(c) + '</div></div></div><div class="wpbl-dx-dhero-risk">' + ring(c.risk, 96, S.riskColor(c.risk, c.fake ? 3 : 0)) + '<span>' + T('riesgo') + '</span></div></div>' +
			'<div class="wpbl-dx-dkpis">' + icoKpi('users', 'red', T('IPs'), F.num(c.ips)) + icoKpi('activity', 'red', T('Peticiones'), F.num(c.hits)) + icoKpi('net', 'violet', T('Redes'), F.num(c.nets.length)) + icoKpi('globe', 'blue', T('Países'), F.num(Object.keys(c.countries || {}).length)) +
			icoKpi('clock', 'amber', T('Duración'), dur(span)) + icoKpi('route', 'blue', T('URLs'), F.num(c.paths.length)) + icoKpi('alert', 'red', T('Sin bloquear'), F.num(c.open)) + icoKpi('bot', 'amber', T('User-agents'), F.num(c.uas.length)) + '</div>' +
			'<div class="wpbl-dx-act' + (FREE ? ' is-free' : '') + '"><div class="wpbl-dx-act-l">' + ic(FREE ? 'lock' : 'shield') + '<div><b>' + (FREE ? T('Cortar la campaña es de Bots Lab Pro') : T('Corta la campaña entera')) + '</b>' + (FREE ? T('Pulsa una acción para ver lo que haría.') : T('Todo se puede deshacer en Listas IP.')) + '</div></div><div class="wpbl-dx-act-b">' +
			'<button class="tone-red" data-ca="block_ips">' + ic('ban') + T('Bloquear las') + ' ' + F.num(c.open || c.ips) + ' IPs' + (FREE ? '<i class="wpbl-pro-tag">PRO</i>' : '') + '</button>' +
			'<button data-ca="block_nets">' + ic('net') + T('Bloquear sus redes') + (FREE ? '<i class="wpbl-pro-tag">PRO</i>' : '') + '</button></div></div>' +
			'<div class="wpbl-dx-story"><div class="wpbl-dx-sub">' + ic('target') + T('Por qué sabemos que actúan juntas') + '</div><ul>' + why.map(function (x) { return '<li class="' + (x[1] ? 'is-' + x[1] : '') + '"><span>' + ic(x[0]) + '</span><p>' + x[2] + '</p></li>'; }).join('') + '</ul></div>' +
			(keys.length ? '<div class="wpbl-dx-panel wpbl-mt"><div class="wpbl-dx-ph"><div><h3>' + T('Qué hacen') + '</h3></div></div><div class="wpbl-dx-pills">' + keys.map(function (k) { return pill(k, c.behaviour[k]); }).join('') + '</div></div>' : '') +
			'<div class="wpbl-grid wpbl-g2 wpbl-mt"><div class="wpbl-dx-panel flush"><div class="wpbl-dx-ph" style="padding:18px 18px 0"><div><h3>' + T('URLs atacadas') + '</h3></div></div><div class="wpbl-table-wrap"><table class="wpbl-table"><thead><tr><th>URL</th><th class="r">IPs</th><th class="r">' + T('Peticiones') + '</th></tr></thead><tbody>' +
			c.paths.map(function (p) { return '<tr><td><code class="wpbl-dpath">' + esc(p.path) + '</code></td><td class="r">' + F.num(p.ips) + '</td><td class="r">' + F.num(p.hits) + '</td></tr>'; }).join('') + '</tbody></table></div></div>' +
			'<div class="wpbl-dx-panel"><div class="wpbl-dx-sub">' + ic('net') + T('Redes') + '</div>' + c.nets.map(function (n) { return '<div class="wpbl-dx-net"><code>' + esc(n.net) + '</code><span>' + F.num(n.ips) + ' IPs</span></div>'; }).join('') +
			(c.asns.length ? '<div class="wpbl-dx-sub wpbl-mt">' + ic('globe') + T('Proveedores (ASN)') + '</div>' + c.asns.map(function (n) { return '<div class="wpbl-dx-net"><code>' + esc(n.asn) + '</code><span>' + F.num(n.ips) + ' IPs</span></div>'; }).join('') : '') +
			'<div class="wpbl-dx-sub wpbl-mt">' + ic('bot') + T('User-agents') + '</div>' + c.uas.map(function (u) { return '<div class="wpbl-cp-ua"><code>' + (u.ua ? esc(u.ua) : '<i>' + T('sin user-agent') + '</i>') + '</code><span>' + F.num(u.ips) + ' IPs</span></div>'; }).join('') + '</div></div>' +
			'<div class="wpbl-dx-panel flush wpbl-mt"><div class="wpbl-dx-ph" style="padding:18px 18px 0"><div><h3>' + T('IPs de la campaña') + '</h3><span>' + F.num(c.ips) + ' · ' + T('pulsa una para ver su expediente') + '</span></div></div><div class="wpbl-table-wrap"><table class="wpbl-table"><thead><tr><th>' + T('Visitante') + '</th><th>' + T('Red') + '</th><th class="r">' + T('Peticiones') + '</th><th>' + T('Riesgo') + '</th><th>' + T('Estado') + '</th></tr></thead><tbody>' +
			c.members.map(function (m) { return '<tr' + (m.id ? ' class="wpbl-cp-mem" data-mem="' + m.id + '"' : '') + '><td><div class="who">' + H.avatar(m) + '<span style="min-width:0"><strong>' + esc(H.name(m)) + ' ' + H.verified(m.verified) + '</strong><small class="mono">' + (m.country ? F.flag(m.country) + ' ' : '') + esc(m.ip) + '</small></span></div></td><td><code class="wpbl-dpath">' + esc(m.net) + '</code></td><td class="r">' + F.num(m.hits) + '</td><td>' + H.risk(m.risk) + '</td><td>' + (+m.blocked ? '<span class="wpbl-dstate is-blocked">' + ic('ban') + T('Bloqueado') + '</span>' : '<span class="wpbl-dstate is-open">' + ic('alert') + T('Entra libremente') + '</span>') + '</td></tr>'; }).join('') + '</tbody></table></div></div>';
		dr.querySelector('.wpbl-drawer-body').innerHTML = h;
		dr.querySelectorAll('[data-ca]').forEach(function (b) { b.addEventListener('click', function () { campAct(c, b.dataset.ca, box); }); });
		dr.querySelectorAll('[data-mem]').forEach(function (tr) { tr.addEventListener('click', function () { open(+tr.dataset.mem); }); });
	}
})(window, document);
