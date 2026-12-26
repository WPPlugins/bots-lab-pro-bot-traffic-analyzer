/* Bots Lab Pro — AI crawler control and WooCommerce protection. */
(function (w, d) {
	'use strict';
	var T = w.wpblT;
	var S = w.WPBL, F = S.F, H = S.H, C = w.WPBLCharts, esc = S.esc, ic = S.icon, D = S.D;
	var FREE = !!D.free;
	var PERIOD = { '24h': T('las últimas 24 horas'), '7d': T('los últimos 7 días'), '30d': T('los últimos 30 días') };

	function pro() { return FREE ? '<i class="wpbl-pro-tag">PRO</i>' : ''; }
	function upsell(route) { if (FREE && S.upsell) { S.upsell(route); return true; } return false; }
	function kpi(icon, tone, label, value, sub) { return '<div class="wpbl-dx-kpi tone-' + tone + '"><span class="wpbl-dx-kpi-ico">' + ic(icon) + '</span><div><span>' + esc(label) + '</span><b>' + value + '</b>' + (sub ? '<small>' + sub + '</small>' : '') + '</div></div>'; }
	function head(icon, title, text, period) {
		return '<div class="wpbl-dx-head"><div class="wpbl-dx-title"><span class="wpbl-dx-badge">' + ic(icon) + '</span><div><h2>' + title + '</h2><p>' + text + '</p></div></div>' +
			'<div class="wpbl-row wpbl-gap-s">' + H.seg('period', [['24h', T('24 h')], ['7d', T('7 días')], ['30d', T('30 días')]], period) + '<button class="wpbl-btn" data-reload>' + ic('refresh') + T('Actualizar') + '</button></div></div><div data-body><div class="wpbl-skeleton"><i></i><i></i><i></i></div></div>';
	}
	function ago(t) { return t ? F.ago(t) : '—'; }
	function pct(n, of) { return of ? Math.round(n / of * 100) : 0; }
	function pctTxt(n, of) { if (!of || !n) return '0%'; var p = n / of * 100; return (p < 1 ? '<1' : Math.round(p)) + '%'; }
	function bar(n, max, c) { return '<div class="wpbl-dx-target-bar"><i style="width:' + Math.max(2, pct(n, max)) + '%;background:' + c + '"></i></div>'; }
	function dl(v, badUp) { return S.xDelta ? S.xDelta({ delta: v }, badUp) : ''; }
	function cpu(ms) { ms = +ms || 0; return ms >= 3600000 ? F.num(ms / 3600000, 1) + ' h' : ms >= 60000 ? F.num(ms / 60000, 1) + ' min' : F.num(ms / 1000, 1) + ' s'; }
	function sw(name, on, label, sub, attrs) { return '<label class="wpbl-x-sw"><span class="wpbl-toggle"><input type="checkbox" ' + (attrs || '') + ' name="' + esc(name) + '"' + (on ? ' checked' : '') + '><span class="tr"></span></span><span class="wpbl-x-sw-t"><b>' + label + pro() + '</b>' + (sub ? '<small>' + sub + '</small>' : '') + '</span></label>'; }
	/* Free version: figures that only Bots Lab Pro calculates are shown blurred, as an example. */
	function pv(v) { return v; } // Real figures in both versions.
	function exBand() { return ''; }
		function money(n, cur) { try { return new Intl.NumberFormat(D.locale || 'es-ES', { style: 'currency', currency: cur || 'EUR', maximumFractionDigits: 0 }).format(+n || 0); } catch (e) { return F.num(n) + ' ' + (cur || ''); } }

	/* ================================================================ AI crawlers */
	var PUR = {
		training: { l: T('Entrenar modelos de IA'), s: T('Entrenamiento'), i: 'cpu', c: '#7c3aed', d: T('Copian tu contenido para entrenar sus modelos. No te envían visitas a cambio.') },
		search: { l: T('Buscadores con IA'), s: T('Búsqueda IA'), i: 'search', c: '#2563eb', d: T('Indexan tu web para responder en buscadores con IA. Pueden citarte y enviarte visitas.') },
		assistant: { l: T('Asistentes que leen por un usuario'), s: T('Asistente'), i: 'user', c: '#0891b2', d: T('Leen una página en el momento en que alguien se lo pide a ChatGPT, Claude, Alexa…') },
		data: { l: T('Recopilación de datos'), s: T('Datos'), i: 'db', c: '#ea580c', d: T('Crean bases de datos de la web que luego venden o ceden a empresas de IA.') }
	};
	var TYPES = {
		content: { l: T('Artículos y páginas'), i: 'file', c: '#2563eb' },
		product: { l: T('Productos'), i: 'cart', c: '#9333ea' },
		archive: { l: T('Categorías y listados'), i: 'list', c: '#0d9488' },
		media: { l: T('Imágenes y archivos'), i: 'image', c: '#64748b' },
		feed: { l: T('Sitemaps y feeds'), i: 'route', c: '#0891b2' },
		api: { l: T('API de WordPress'), i: 'code', c: '#ea580c' },
		home: { l: T('Portada'), i: 'globe', c: '#161616' },
		rules: { l: T('robots.txt y llms.txt'), i: 'shield', c: '#16a34a' }
	};
	var MODES = [['allow', T('Permitir'), 'check'], ['limit', T('Limitar'), 'clock'], ['block', T('Bloquear'), 'ban']];
	var ai = { period: '7d', data: null, pol: null, filter: 'all' };

	S.route('ai', {
		init: function (sec) {
			sec.innerHTML = head('sparkle', T('Control de bots de IA'), T('Qué empresas de inteligencia artificial leen tu web, para qué usan tu contenido, cuánto te cuestan y cuántas visitas te devuelven. Decide quién entra, quién va despacio y quién no.'), ai.period);
			S.bindSeg(sec, 'period', function (v) { ai.period = v; aiLoad(sec); });
			S.on(sec, 'click', '[data-reload]', function () { aiLoad(sec, 1); });
			S.on(sec, 'click', '[data-aimode]', function (e) { e.preventDefault(); S.upsell('ai_save'); });
			S.on(sec, 'click', '[data-pfilter]', function (e, b) { ai.filter = b.dataset.pfilter; aiCards(sec); sec.querySelectorAll('[data-pfilter]').forEach(function (x) { x.classList.toggle('is-active', x === b); }); });
			S.on(sec, 'click', '[data-addpath]', function (e) { e.preventDefault(); S.upsell('ai_save'); });
			S.on(sec, 'focusin', '[data-proinput]', function (e, t) { if (FREE) { t.blur(); upsell('ai_save'); } });
			S.on(sec, 'click', '[data-copyrobots]', function () { if (upsell('ai_save')) return; S.copy(ai.data.robots || ''); });
			S.on(sec, 'click', '[data-copyllms]', function () { if (upsell('ai_llms')) return; var p = sec.querySelector('[data-llmspre]'); S.copy(p ? p.textContent : ''); });
			S.on(sec, 'click', '[name="ai_paths"]', function (e) { e.preventDefault(); S.upsell('ai_save'); });
			S.on(sec, 'click', '[name="ai_limit"]', function (e) { e.preventDefault(); S.upsell('ai_save'); });
			S.on(sec, 'click', '[data-botlimit]', function (e) { e.preventDefault(); S.upsell('ai_save'); });
			S.on(sec, 'click', '[name="tdm_policy"], [name="llms_text"]', function (e) { e.preventDefault(); S.upsell('ai_save'); });
			S.on(sec, 'click', '[name="ai_robots"], [name="spoof"], [name="tdm"], [name="noai"], [name="llms"]', function (e) { e.preventDefault(); S.upsell('ai_save'); });
			S.on(sec, 'click', '[data-aisave]', function (e, b) { S.upsell("ai_save"); });
			S.on(sec, 'click', '[data-airefresh]', function (e, b) { S.upsell("ai_verify_refresh"); });
			S.on(sec, 'click', '[data-llmsgen]', function (e) { e.preventDefault(); S.upsell('ai_save'); });
						aiLoad(sec);
		},
		show: function (sec) { aiLoad(sec); }
	});

	function dirty(sec) { var b = sec.querySelector('[data-savebar]'); if (b) b.classList.add('is-dirty'); }
	function aiSet(r) {
		ai.data = r;
		ai.pol = JSON.parse(JSON.stringify(r.policy || {}));
		['bots', 'purposes', 'limits'].forEach(function (k) { ai.pol[k] = ai.pol[k] && !Array.isArray(ai.pol[k]) ? ai.pol[k] : {}; });
	}
	function aiLoad(sec, fresh) { S.api('ai', { period: ai.period, fresh: fresh ? 1 : 0 }).then(function (r) { aiSet(r); aiRender(sec, r); }).catch(function () {}); }
	function catalogPurpose(k) { var all = (ai.data.bots || []).concat(ai.data.absent || []); for (var i = 0; i < all.length; i++) if (all[i].key === k) return all[i].purpose; return ''; }
	function modeOf(k) { var p = catalogPurpose(k); return (ai.pol.bots && ai.pol.bots[k]) || (p && ai.pol.purposes && ai.pol.purposes[p]) || ai.pol.default || 'allow'; }
	function seg(k, cur) {
		return '<div class="wpbl-pol' + (FREE ? ' is-free' : '') + '">' + MODES.map(function (m) { return '<button type="button" class="is-' + m[0] + (m[0] === cur ? ' is-on' : '') + '" data-aimode="' + m[0] + '" data-key="' + esc(k) + '">' + ic(m[2]) + m[1] + '</button>'; }).join('') + (FREE ? '<i class="wpbl-pro-tag">PRO</i>' : '') + '</div>';
	}
	function mono(name) { var n = String(name || '?').replace(/[^A-Za-z0-9]/g, ''); return esc(n.charAt(0).toUpperCase() + (n.charAt(1) || '').toLowerCase()); }

	function verifyPanel(v) {
		var rows = (v && v.sources) || [];
				return '<div class="wpbl-dx-panel" data-verify><div class="wpbl-dx-ph"><div><h3>' + T('Verificación de identidad') + pro() + '</h3><span>' + T('Las empresas de IA publican desde qué IPs rastrean. Un «GPTBot» o un «ClaudeBot» desde otra IP es un suplantador.') + '</span></div><button class="wpbl-btn sm" data-airefresh>' + ic('refresh') + T('Actualizar listas') + '</button></div>' +
			'<div class="wpbl-x-verify">' + rows.map(function (r) {
				var st = r.state === 'verified' ? '<span class="wpbl-badge ok">' + ic('shieldCheck') + F.num(r.ranges) + ' ' + T('rangos') + '</span>' : r.state === 'error' ? '<span class="wpbl-badge warn" title="' + esc(r.error) + '">' + ic('alert') + T('Sin descargar') + '</span>' : '<span class="wpbl-badge info">' + ic('clock') + T('Pendiente') + '</span>';
				return '<div class="wpbl-x-verify-r"><span class="wpbl-ai-mono sm">' + mono(r.company) + '</span><div><b>' + esc(r.name) + '</b><small>' + (r.updated ? T('Actualizada') + ' ' + F.ago(r.updated) : T('Se descarga una vez al día')) + '</small></div>' + st + '</div>';
			}).join('') + '</div>' +
			'<div class="wpbl-x-verify-ft">' +
			'<div>' + ic('globe') + '<span><b>' + T('DNS inverso confirmado') + '</b>' + esc(((v && v.dns) || ['Amazonbot', 'Applebot', 'CCBot', 'Gemini Deep Research']).join(', ')) + ' · ' + T('se comprueban igual que Google o Bing: la IP debe resolver a un dominio de su empresa y volver a la misma IP.') + '</span></div>' +
			'<div>' + ic('list') + '<span><b>' + T('Catálogo de rastreadores actualizado cada día') + '</b>' + (v && v.catalog && v.catalog.count ? F.num(v.catalog.count) + ' ' + T('rastreadores de IA nuevos reconocidos además de los integrados') + (v.catalog.updated ? ' · ' + T('actualizado') + ' ' + F.ago(v.catalog.updated) : '') : T('Se descarga con las listas oficiales: los rastreadores de IA que aparezcan se reconocen sin esperar a una actualización del plugin.')) + '</span></div>' +
			'<div>' + ic('info') + '<span><b>' + T('Sin lista ni DNS, no hay prueba') + '</b>' + T('Los rastreadores que no publican sus IPs se reconocen solo por su nombre. Bloquéalos o limítalos si no te interesan: un suplantador recibe lo mismo que el original.') + '</span></div></div>' +
			(FREE ? '<p class="wpbl-x-sample">' + ic('eye') + T('Las listas oficiales de IPs de cada empresa se descargan y comprueban cada día en Bots Lab Pro.') + '</p>' : '') + '</div>';
	}

	function aiRender(sec, r) {
				var body = sec.querySelector('[data-body]'), t = r.totals, h = '', rf = r.referrals || { visits: 0, companies: {}, pages: [], timeline: [] };
		var maxP = Math.max.apply(null, Object.keys(PUR).map(function (k) { return r.purposes[k] || 0; }).concat([1]));

		/* Hero */
		h += '<div class="wpbl-dx-hero"><div class="wpbl-dx-expo">' + S.ring(Math.min(100, t.share), 150, '#b3f05a', (t.share < 1 && t.share > 0 ? '<1' : Math.round(t.share)) + '%') +
			'<div class="wpbl-dx-expo-l"><b>' + T('De tu tráfico') + '</b><span>' + T('son rastreadores de IA') + '</span></div></div>' +
			'<div class="wpbl-dx-hero-main"><span class="wpbl-dx-tag"><i></i>' + T('Bots de IA') + ' · ' + esc(PERIOD[ai.period]) + '</span>' +
			'<p class="wpbl-dx-lead">' + (t.bots ? (T('En') + ' ' + esc(PERIOD[ai.period]) + ', <b>' + F.num(t.bots) + ' ' + (t.bots === 1 ? T('rastreador de IA') : T('rastreadores de IA')) + '</b> ' + T('de') + ' <b>' + F.num(t.companies) + ' ' + (t.companies === 1 ? T('empresa') : T('empresas')) + '</b> ' + T('leyeron') + ' <b>' + F.num(t.pages) + ' ' + T('páginas') + '</b> ' + T('de tu web en') + ' <b>' + F.num(t.hits) + ' ' + T('peticiones') + '</b>' + (FREE ? '.' : ' ' + dl(t.delta, true) + '. ' + T('A cambio, los asistentes de IA te enviaron') + ' <b>' + F.num(t.sent) + ' ' + T('visitas') + '</b>.')) : T('Ningún rastreador de IA ha visitado tu web en este periodo. Puedes dejar preparada tu política para cuando lleguen.')) + '</p>' +
			'<div class="wpbl-dx-chips">' + Object.keys(PUR).map(function (k) { return '<button class="' + (k === 'training' ? 'is-amber' : 'is-ok') + '" data-pfilter="' + k + '">' + ic(PUR[k].i) + '<b>' + F.num(r.purposes[k] || 0) + '</b> ' + esc(PUR[k].s) + '</button>'; }).join('') + (t.spoof ? '<span class="is-red">' + ic('alert') + '<b>' + F.num(t.spoof) + '</b> ' + T('de suplantadores') + '</span>' : '') + '</div></div>' +
			'<div class="wpbl-dx-hero-kpis">' + kpi('activity', 'violet', T('Peticiones'), F.num(t.hits), pctTxt(t.hits, t.all) + ' ' + T('de todo el tráfico')) + kpi('cpu', 'blue', T('Coste de servidor'), pv(cpu(t.rt)), pv(F.pct(t.rt_share, 1) + ' ' + T('del tiempo de PHP'))) +
			kpi('trend', 'green', T('Visitas que te envían'), pv(F.num(t.sent)), pv(F.num(t.sent_visitors) + ' ' + T('personas'))) + kpi('ban', 'red', T('Bloqueadas o frenadas'), F.num(t.blocked + t.limited), pctTxt(t.blocked + t.limited, t.hits) + ' ' + T('de sus peticiones')) + '</div></div>';

		/* Value exchange + referrals */
		var ex = r.exchange || [], exMax = Math.max.apply(null, ex.map(function (x) { return Math.max(x.crawled, x.sent); }).concat([1]));
		var co = Object.keys(rf.companies || {}), coMax = co.length ? rf.companies[co[0]] : 1;
		h += '<div class="wpbl-grid wpbl-g-3-2 wpbl-mt"><div class="wpbl-dx-panel"><div class="wpbl-dx-ph"><div><h3>' + T('Lo que se llevan frente a lo que te devuelven') + pro() + '</h3><span>' + T('peticiones de sus rastreadores y visitas que llegan desde sus asistentes') + '</span></div></div>' +
			(ex.length ? '<div class="wpbl-x-ex"><div class="wpbl-x-ex-h"><span>' + T('Empresa') + '</span><span>' + T('Se llevan') + '</span><span>' + T('Te envían') + '</span><span>' + T('Balance') + '</span></div>' + ex.map(function (x) {
				var verdict = x.sent && x.ratio >= 0 && x.ratio <= 20 ? ['ok', T('Te compensa')] : x.sent ? ['warn', '1 ' + T('visita cada') + ' ' + F.num(x.ratio) + ' ' + T('pet.')] : x.crawled ? ['crit', T('Solo se lleva')] : ['ok', T('Solo te envía')];
				return '<div class="wpbl-x-ex-r"><span class="wpbl-x-ex-co"><span class="wpbl-ai-mono sm">' + mono(x.company) + '</span>' + esc(x.company) + '</span><span class="wpbl-x-ex-b"><i class="is-take" style="width:' + Math.max(x.crawled ? 3 : 0, x.crawled / exMax * 100) + '%"></i><b>' + F.compact(x.crawled) + '</b></span><span class="wpbl-x-ex-b"><i class="is-give" style="width:' + Math.max(x.sent ? 3 : 0, x.sent / exMax * 100) + '%"></i><b>' + F.compact(x.sent) + '</b></span><span><span class="wpbl-badge ' + verdict[0] + '">' + esc(verdict[1]) + '</span></span></div>';
			}).join('') + '</div>' + exBand() : S.xEmpty('scale', T('Sin datos todavía'), T('Cuando los rastreadores de IA visiten tu web verás lo que se llevan y lo que te devuelven.'))) + '</div>' +
			'<div class="wpbl-dx-panel"><div class="wpbl-dx-ph"><div><h3>' + T('Visitas que te envían las IA') + pro() + '</h3><span>' + T('personas que llegan desde ChatGPT, Perplexity, Gemini, Copilot…') + '</span></div></div>' +
			'<div class="wpbl-x-ref-k"><div><b>' + F.num(rf.visits) + '</b><span>' + T('visitas') + '</span></div><div><b>' + F.num(rf.visitors) + '</b><span>' + T('personas') + '</span></div><div><b>' + (t.hits && rf.visits ? '1:' + F.num(Math.round(t.hits / rf.visits)) : '—') + '</b><span>' + T('visita por petición de IA') + '</span></div></div>' +
			(co.length ? '<div class="wpbl-x-ref-co">' + co.slice(0, 6).map(function (c) { return '<div><span>' + esc(c) + '</span><i style="width:' + Math.max(3, rf.companies[c] / coMax * 100) + '%"></i><b>' + F.num(rf.companies[c]) + '</b></div>'; }).join('') + '</div>' : S.xEmpty('trend', T('Todavía no ha llegado nadie desde un asistente de IA'), T('En cuanto ChatGPT, Perplexity o Gemini te citen y alguien haga clic, lo verás aquí.'))) +
			(rf.pages && rf.pages.length ? '<div class="wpbl-x-mini-h wpbl-mt">' + T('Páginas por las que entran') + '</div><ul class="wpbl-ai-top">' + rf.pages.slice(0, 4).map(function (p) { return '<li><code class="wpbl-dpath">' + esc(p.path) + '</code><b>' + F.num(p.visits) + '</b></li>'; }).join('') + '</ul>' : '') + exBand() + '</div></div>';

		/* Purposes + per purpose policy */
		h += '<div class="wpbl-dx-panel wpbl-mt"><div class="wpbl-dx-ph"><div><h3>' + T('Para qué usan tu contenido') + '</h3><span>' + T('decide de una vez para cada uso: se aplica a todos sus rastreadores, salvo los que configures uno a uno') + '</span></div></div><div class="wpbl-dx-tiles wpbl-dx-tiles-4">' +
			Object.keys(PUR).map(function (k) { var p = PUR[k], n = r.purposes[k] || 0, pm = ai.pol.purposes && ai.pol.purposes[k]; return '<div class="wpbl-dx-tile" style="--c:' + p.c + '"><div class="wpbl-dx-tile-top"><span class="wpbl-dx-tile-ico">' + ic(p.i) + '</span><span class="wpbl-dx-tile-pct">' + pctTxt(n, t.hits) + '</span></div><b class="wpbl-dx-tile-n">' + F.num(n) + '</b><div class="wpbl-dx-tile-l">' + esc(p.l) + '</div>' + bar(n, maxP, p.c).replace('wpbl-dx-target-bar', 'wpbl-dx-tile-bar') + '<small>' + esc(p.d) + '</small><div class="wpbl-x-purpose-pol" data-aicard>' + seg('p:' + k, pm || '') + (pm ? '' : '<small class="wpbl-help">' + T('Sin regla para todo el grupo') + '</small>') + '</div></div>'; }).join('') + '</div></div>';

		/* When + what */
		var tk = Object.keys(r.types || {}), maxT = tk.length ? r.types[tk[0]] : 1;
		h += '<div class="wpbl-grid wpbl-g-3-2 wpbl-mt"><div class="wpbl-dx-panel"><div class="wpbl-dx-ph"><div><h3>' + T('Cuándo leen tu web') + '</h3><span>' + (r.bucket >= 86400 ? T('por día') : T('por hora')) + '</span></div></div><div data-aitl></div><div class="wpbl-x-mini-h wpbl-mt">' + T('Horas del día en que más rastrean') + pro() + '</div><div data-aihours></div></div>' +
			'<div class="wpbl-dx-panel"><div class="wpbl-dx-ph"><div><h3>' + T('Qué contenido se llevan') + '</h3><span>' + T('peticiones por tipo de contenido') + '</span></div></div>' +
			(tk.length ? '<div class="wpbl-dx-targets">' + tk.map(function (k) { var m = TYPES[k] || TYPES.content; return '<div class="wpbl-dx-target" style="--c:' + m.c + '"><span class="wpbl-dx-rank">' + ic(m.i) + '</span><div class="wpbl-dx-target-m"><div class="wpbl-dx-target-top"><span>' + esc(m.l) + '</span><b>' + F.num(r.types[k]) + '</b></div>' + bar(r.types[k], maxT, m.c) + '</div></div>'; }).join('') + '</div>' : '<p class="wpbl-help">' + T('Sin datos todavía') + '</p>') + '</div></div>';

		/* Crawlers + policy */
		h += '<div class="wpbl-dx-listhead"><div><h3>' + T('Rastreadores de IA') + ' <span>' + F.num(r.bots.length) + '</span></h3><p>' + T('Elige qué hace cada uno: permitir, limitar su velocidad o bloquearlo. Un rastreador permitido sigue pasando por todas tus reglas de seguridad.') + '</p></div>' +
			'<div class="wpbl-dx-filter"><button class="is-active" data-pfilter="all">' + ic('list') + T('Todos') + '</button>' + Object.keys(PUR).map(function (k) { return '<button data-pfilter="' + k + '">' + ic(PUR[k].i) + esc(PUR[k].s) + '</button>'; }).join('') + '</div></div>' +
			'<div class="wpbl-ai-grid" data-aicards></div>';

		/* Absent */
		if (r.absent && r.absent.length) {
			h += '<div class="wpbl-dx-panel wpbl-mt"><div class="wpbl-dx-ph"><div><h3>' + T('Aún no han visitado tu web') + ' <span class="wpbl-x-count">' + F.num(r.absent.length) + '</span></h3><span>' + T('puedes decidir ya qué harán cuando lleguen') + '</span></div></div><div class="wpbl-ai-absent">' +
				r.absent.map(function (b) { return '<div class="wpbl-ai-row" data-aicard data-purpose="' + b.purpose + '" data-mode="' + modeOf(b.key) + '"><span class="wpbl-ai-mono sm">' + mono(b.company) + '</span><div class="wpbl-ai-row-m"><b>' + esc(b.name) + '</b><small>' + esc(b.company) + ' · ' + esc(PUR[b.purpose].s) + (b.robots_only ? ' · ' + T('solo robots.txt') : '') + '</small></div>' + seg(b.key, modeOf(b.key)) + '</div>'; }).join('') + '</div></div>';
		}

		/* Content + robots */
		var prefixes = {};
		r.bots.forEach(function (b) { (b.top || []).forEach(function (p) { var m = String(p.path).match(/^\/[^\/]+\//); if (m && !/^\/wp-/.test(m[0])) prefixes[m[0]] = (prefixes[m[0]] || 0) + p.hits; }); });
		var pk = Object.keys(prefixes).sort(function (a, b) { return prefixes[b] - prefixes[a]; }).slice(0, 8);
		var sample = '# Bots Lab Pro – AI crawlers\nUser-agent: GPTBot\nDisallow: /\n\nUser-agent: CCBot\nDisallow: /\n\nUser-agent: ClaudeBot\nDisallow: /tienda/';
		h += '<div class="wpbl-grid wpbl-g2 wpbl-mt"><div class="wpbl-dx-panel"><div class="wpbl-dx-ph"><div><h3>' + T('Contenido protegido') + pro() + '</h3><span>' + T('zonas de tu web que ningún rastreador de IA puede leer') + '</span></div></div>' +
			'<textarea class="wpbl-textarea mono" rows="5" name="ai_paths" data-proinput placeholder="/tienda/&#10;/cursos/&#10;/area-privada/">' + esc(ai.pol.paths || '') + '</textarea>' +
			(pk.length ? '<div class="wpbl-ai-quick"><span>' + T('Lo que más leen:') + '</span>' + pk.map(function (p) { return '<button type="button" class="wpbl-chip" data-addpath="' + esc(p) + '">' + ic('plus') + esc(p) + '</button>'; }).join('') + '</div>' : '') +
			'<div class="wpbl-ai-limit"><label>' + T('Velocidad para los rastreadores en «Limitar»') + pro() + '</label><div class="wpbl-row wpbl-gap-s"><input class="wpbl-input" type="number" min="1" max="600" name="ai_limit" data-proinput value="' + (+ai.pol.limit || 20) + '"><span class="wpbl-help">' + T('peticiones por minuto en total para cada rastreador, sumando todas sus IPs; el resto recibe «vuelve más tarde» (429). Cada rastreador puede tener su propio límite en su ficha.') + '</span></div></div>' +
			'<div class="wpbl-x-why">' + ic('info') + '<span><b>' + T('Por qué el límite es por rastreador y no por IP') + '</b>' + T('Los rastreadores de IA reparten su trabajo entre decenas o cientos de IPs: un límite por IP casi nunca se alcanzaría. Por eso el contador es conjunto: con 20 pet./min, GPTBot puede hacer 20 peticiones por minuto en total, vengan de una IP o de cincuenta.') + '</span></div>' +
			'<div class="wpbl-ai-limit"><label>' + T('Rastreadores de IA que no están en la lista') + pro() + '</label>' + seg('*', ai.pol.default || 'allow') + '</div>' +
			sw('spoof', +ai.pol.spoof, T('Bloquear suplantadores'), T('Bloquea a quien usa el nombre de un rastreador verificable (GPTBot, ClaudeBot, PerplexityBot, Applebot, CCBot, Amazonbot…) desde una IP que no es oficial o que no supera la comprobación DNS.')) + '</div>' +
			'<div class="wpbl-dx-panel"><div class="wpbl-dx-ph"><div><h3>' + T('robots.txt para IA') + pro() + '</h3><span>' + T('las mismas reglas, escritas para los rastreadores que respetan robots.txt') + '</span></div>' + (r.robots_url ? '<a class="wpbl-btn sm" href="' + esc(r.robots_url) + '" target="_blank" rel="noopener">' + ic('ext') + T('Ver') + '</a>' : '') + '</div>' +
			'<div class="wpbl-x-why is-amber">' + ic('alert') + '<span><b>' + T('robots.txt es una petición, no un bloqueo') + '</b>' + T('Los rastreadores serios (OpenAI, Google, Anthropic, Apple…) lo respetan, pero nada obliga a un bot malicioso a leerlo. Lo que de verdad lo frena es el cortafuegos: las opciones Bloquear y Limitar de esta página se aplican a cada petición, lo respeten o no.') + '</span></div>' +
			'<label class="wpbl-toggle"><input type="checkbox" name="ai_robots"' + (+ai.pol.robots ? ' checked' : '') + '><span class="tr"></span><span class="tl">' + T('Añadir estas directivas a mi robots.txt') + '</span></label>' +
			'<pre class="wpbl-ai-robots">' + esc(r.robots || T('# Ningún rastreador bloqueado todavía: no hace falta añadir nada.')) + '</pre>' +
			'<div class="wpbl-row wpbl-gap-s"><button type="button" class="wpbl-btn sm" data-copyrobots>' + ic('copy') + T('Copiar') + pro() + '</button><span class="wpbl-help">' + T('Se actualiza al guardar la política.') + '</span></div></div></div>';

		/* Legal signals + llms.txt + verification */
		h += '<div class="wpbl-grid wpbl-g3 wpbl-mt"><div class="wpbl-dx-panel"><div class="wpbl-dx-ph"><div><h3>' + T('Derechos sobre tu contenido') + pro() + '</h3><span>' + T('señales legales que leen las empresas de IA') + '</span></div></div>' +
			sw('tdm', +ai.pol.tdm, T('Reserva de minería de textos y datos (UE)'), T('Publica TDMRep (cabecera, meta y /.well-known/tdmrep.json): la reserva de derechos del art. 4 de la Directiva 2019/790.')) +
			'<div class="wpbl-field wpbl-mt"><label>' + T('URL de tu política de licencias (opcional)') + '</label><input class="wpbl-input" name="tdm_policy" data-proinput value="' + esc(ai.pol.tdm_policy || '') + '" placeholder="https://…/licencia-ia/"></div>' +
			sw('noai', +ai.pol.noai, T('Etiquetas «noai» y «noimageai»'), T('Pide a las plataformas que lo respetan que no usen tus textos ni tus imágenes para IA.')) + '</div>' +
			'<div class="wpbl-dx-panel"><div class="wpbl-dx-ph"><div><h3>llms.txt' + pro() + '</h3><span>' + T('la ficha de tu web para los asistentes de IA') + '</span></div>' + (r.llms_url ? '<a class="wpbl-btn sm" href="' + esc(r.llms_url) + '" target="_blank" rel="noopener">' + ic('ext') + T('Ver') + '</a>' : '') + '</div>' +
			sw('llms', +ai.pol.llms, T('Publicar /llms.txt'), T('Se genera solo con tus páginas, artículos recientes y tu política de IA.')) +
			'<pre class="wpbl-ai-robots wpbl-x-llms" data-llmspre>' + esc(r.llms_live || '') + '</pre>' +
			'<details class="wpbl-x-details"><summary>' + T('Escribir mi propio llms.txt') + '</summary><textarea class="wpbl-textarea mono" rows="6" name="llms_text" data-proinput placeholder="' + esc(T('Déjalo vacío para usar el generado automáticamente.')) + '">' + esc(ai.pol.llms_text || '') + '</textarea></details>' +
			'<div class="wpbl-row wpbl-gap-s wpbl-mt"><button type="button" class="wpbl-btn sm" data-llmsgen>' + ic('refresh') + T('Vista previa') + pro() + '</button><button type="button" class="wpbl-btn sm" data-copyllms>' + ic('copy') + T('Copiar') + pro() + '</button></div></div>' +
			verifyPanel(r.verify) + '</div>';

		/* History */
		var hist = (ai.pol.history || []);
				h += '<div class="wpbl-dx-panel wpbl-mt"><div class="wpbl-dx-ph"><div><h3>' + T('Historial de la política') + pro() + '</h3><span>' + T('qué se cambió, cuándo y quién') + '</span></div></div>' +
			(hist.length ? '<div class="wpbl-x-hist">' + hist.slice(0, 8).map(function (x) { return '<div class="wpbl-x-hist-r"><span class="wpbl-x-hist-dot"></span><div><b>' + F.dt(x.t) + (x.user ? ' · ' + esc(x.user) : '') + '</b><div class="wpbl-x-hist-c">' + (x.changes || []).map(function (c) { return '<span>' + esc(c) + '</span>'; }).join('') + '</div></div></div>'; }).join('') + '</div>' : '<p class="wpbl-help">' + T('Cada vez que guardes la política quedará anotado aquí.') + '</p>') + '</div>';

		h += '<div class="wpbl-ai-savebar" data-savebar><div>' + ic('shield') + '<span><b>' + T('Política de bots de IA') + pro() + '</b>' + (r.policy && +r.policy.configured ? T('Guardada. Se aplica antes de que se ejecuten el tema y los demás plugins.') : T('Todavía sin configurar: todos los rastreadores de IA pasan por tus reglas normales.')) + (r.mode !== 'protect' ? ' ' + T('En modo monitor solo se simula.') : '') + '</span></div><button class="wpbl-btn primary" data-aisave>' + ic('check') + T('Guardar política') + '</button></div>';

		body.innerHTML = h;
		C.bars(body.querySelector('[data-aitl]'), { labels: r.timeline.t, stacked: true, height: 230, series: Object.keys(PUR).map(function (k) { return { name: PUR[k].s, color: PUR[k].c, data: r.timeline[k] }; }), xFmt: S.xTfmt(r.bucket) });
		var hl = []; for (var i = 0; i < 24; i++) hl.push(i + 'h');
		C.bars(body.querySelector('[data-aihours]'), { labels: hl, height: 120, series: [{ name: T('Peticiones'), color: '#7c3aed', data: r.hours || [] }] });
		aiCards(sec);
	}

	function aiCards(sec) {
		var r = ai.data, box = sec.querySelector('[data-aicards]');
		if (!box) return;
		var list = r.bots.filter(function (b) { return ai.filter === 'all' || b.purpose === ai.filter; });
		if (!list.length) { box.innerHTML = '<div class="wpbl-dx-empty">' + ic('sparkle') + '<h3>' + T('Ningún rastreador de IA de este tipo') + '</h3><p>' + T('Cuando visiten tu web aparecerán aquí con todo lo que leen.') + '</p></div>'; return; }
		var maxH = Math.max.apply(null, list.map(function (b) { return b.hits; }));
		box.innerHTML = list.map(function (b) {
			var p = PUR[b.purpose] || PUR.data, m = modeOf(b.key), known = b.key.indexOf('other:') !== 0;
			var types = Object.keys(b.types || {}).slice(0, 4);
			var vbadge = b.verify === 'verified' ? (b.spoof_ips ? '<span class="wpbl-badge crit" title="' + T('Peticiones desde IPs que no son oficiales') + '">' + ic('alert') + F.num(b.spoof_ips) + ' ' + T('suplantadores') + '</span>' : '<span class="wpbl-badge ok">' + ic('shieldCheck') + T('IPs oficiales') + '</span>') : '';
			return '<article class="wpbl-ai-card" data-aicard data-mode="' + m + '"><div class="wpbl-ai-card-h"><span class="wpbl-ai-mono">' + mono(b.company) + '</span><div class="wpbl-ai-card-id"><b>' + esc(b.name) + '</b><small>' + esc(b.company) + ' ' + vbadge + '</small></div><span class="wpbl-dpill" style="--c:' + p.c + '">' + ic(p.i) + esc(p.s) + '</span></div>' +
				'<div class="wpbl-dx-stats"><div>' + ic('activity') + '<b>' + F.num(b.hits) + '</b><span>' + T('peticiones') + ' ' + dl(b.delta, true) + '</span></div><div>' + ic('file') + '<b>' + F.num(b.pages) + '</b><span>' + T('páginas') + '</span></div><div>' + ic('cpu') + '<b>' + pv(cpu(b.rt)) + '</b><span>' + T('de PHP') + '</span></div><div>' + ic('trend') + '<b>' + pv(F.num(b.sent)) + '</b><span>' + T('visitas de vuelta') + '</span></div></div>' +
				'<div class="wpbl-ai-share">' + bar(b.hits, maxH, p.c) + '</div>' +
				(types.length ? '<div class="wpbl-dx-pills">' + types.map(function (k) { var tm = TYPES[k] || TYPES.content; return '<span class="wpbl-dpill" style="--c:' + tm.c + '">' + ic(tm.i) + esc(tm.l) + '<b>' + F.num(b.types[k]) + '</b></span>'; }).join('') + '</div>' : '') +
				(b.top && b.top.length ? '<ul class="wpbl-ai-top">' + b.top.slice(0, 4).map(function (x) { return '<li><code class="wpbl-dpath">' + esc(x.path) + '</code><b>' + F.num(x.hits) + '</b></li>'; }).join('') + '</ul>' : '') +
				'<footer class="wpbl-ai-card-f">' + (known ? seg(b.key, m) + (m === 'limit' ? '<div class="wpbl-x-botlimit"><input class="wpbl-input sm" type="number" min="1" max="600" data-proinput data-botlimit="' + esc(b.key) + '" value="' + esc((ai.pol.limits && ai.pol.limits[b.key]) || '') + '" placeholder="' + (+ai.pol.limit || 20) + '" title="' + esc(T('Total por minuto, sumando todas sus IPs')) + '"><span>' + T('pet./min en total') + '</span></div>' : '') : '<span class="wpbl-help">' + (+b.ext ? T('Reconocido por el catálogo diario: sigue la política de su uso') + ' (' + esc(p.l) + ').' : T('Rastreador sin catalogar: sigue la opción «no están en la lista».')) + '</span>') +
				(b.blocked + b.limited ? '<small>' + F.num(b.blocked) + ' ' + T('bloqueadas') + ' · ' + F.num(b.limited) + ' ' + T('frenadas') + '</small>' : '<small>' + T('Última visita') + ' ' + ago(b.last) + ' · ' + F.num(b.ips) + ' IPs</small>') + '</footer></article>';
		}).join('');
	}

	/* ================================================================ WooCommerce */
	var WT = {
		price: { l: T('Consultas masivas de precios'), s: T('Precios'), i: 'search', c: '#2563eb', d: T('Piden precios y variaciones de productos sin parar, normalmente para vigilarte desde la competencia.') },
		scrape: { l: T('Copia del catálogo'), s: T('Catálogo'), i: 'copy', c: '#0891b2', d: T('Recorren todas tus fichas de producto para llevarse fotos, textos y precios.') },
		search: { l: T('Abuso de búsquedas y filtros'), s: T('Búsquedas'), i: 'filter', c: '#7c3aed', d: T('Combinan búsquedas, filtros y órdenes sin fin: cargan mucho la base de datos.') },
		checkout: { l: T('Pagos automatizados'), s: T('Pagos'), i: 'lock', c: '#dc2626', d: T('Intentan pagar una y otra vez: pruebas de tarjetas robadas o pedidos falsos.') },
		coupon: { l: T('Pruebas de cupones'), s: T('Cupones'), i: 'key', c: '#e11d48', d: T('Prueban códigos de descuento uno detrás de otro hasta acertar.') },
		ajax: { l: T('Abuso de AJAX'), s: T('AJAX'), i: 'zap', c: '#ea580c', d: T('Llaman en bucle a los puntos AJAX de la tienda y de WordPress, gastando servidor.') },
		cart: { l: T('Carritos automatizados'), s: T('Carrito'), i: 'cart', c: '#9333ea', d: T('Añaden y quitan productos de forma automática: bloquean stock o preparan fraudes.') },
		stock: { l: T('Acaparamiento de stock'), s: T('Stock'), i: 'box', c: '#b45309', d: T('Añaden cantidades enormes al carrito para dejar sin existencias los productos más buscados.') },
		account: { l: T('Cuentas falsas y abuso del acceso'), s: T('Cuentas'), i: 'user', c: '#0d9488', d: T('Crean cuentas en masa o prueban contraseñas en «Mi cuenta» y en recuperar contraseña.') },
		review: { l: T('Spam de reseñas y comentarios'), s: T('Reseñas'), i: 'send', c: '#be185d', d: T('Envían reseñas y comentarios automáticos con enlaces o para hundir tus productos.') }
	};
	var WK = ['price', 'scrape', 'search', 'checkout', 'coupon', 'ajax', 'cart', 'stock', 'account', 'review'];
	var FR = {
		carding: { l: T('Prueba de tarjetas'), i: 'card', c: '#dc2626' },
		trap: { l: T('Bot en el checkout'), i: 'bot', c: '#7c3aed' },
		fast: { l: T('Checkout demasiado rápido'), i: 'zap', c: '#ea580c' },
		velocity: { l: T('Demasiados pedidos'), i: 'activity', c: '#b45309' },
		disposable: { l: T('Email desechable'), i: 'mail', c: '#0891b2' },
		notoken: { l: T('Pedido sin pasar por el formulario'), i: 'alert', c: '#d97706' },
		carding_watch: { l: T('Pagos fallidos vigilados'), i: 'eye', c: '#64748b' },
		carding_known: { l: T('Cliente conocido con pagos fallidos'), i: 'user', c: '#16a34a' }
	};
	var woo = { period: '7d', data: null, set: null, fraud: null, filter: 'all', sel: {} };

	S.route('woo', {
		init: function (sec) {
			sec.innerHTML = head('cart', T('Protección WooCommerce'), T('Bots que vigilan tus precios, copian tu catálogo, prueban cupones o tarjetas robadas, acaparan stock, crean cuentas falsas y abusan del carrito. Con límites pensados para no frenar nunca a tus clientes ni a tus pasarelas de pago.'), woo.period);
			S.bindSeg(sec, 'period', function (v) { woo.period = v; wooLoad(sec); });
			S.on(sec, 'click', '[data-reload]', function () { wooLoad(sec, 1); });
			S.on(sec, 'click', '[data-wfilter]', function (e, b) { woo.filter = b.dataset.wfilter; sec.querySelectorAll('[data-wfilter]').forEach(function (x) { x.classList.toggle('is-active', x.dataset.wfilter === woo.filter); }); wooRows(sec); var t = sec.querySelector('[data-woff]'); if (t && b.closest('.wpbl-dx-tile')) t.scrollIntoView({ behavior: 'smooth', block: 'start' }); });
			S.on(sec, 'click', '[data-wact]', function (e, b) { var v = woo.data.offenders[+b.dataset.wact]; if (v && v.id) S.actions(v, function () { wooLoad(sec); }); });
			S.on(sec, 'click', '[data-wopen]', function (e, b) { var v = woo.data.offenders[+b.dataset.wopen]; if (v && v.id && S.openDossier) S.openDossier(v.id); });
			S.on(sec, 'focusin', '[data-proinput]', function (e, t) { if (FREE) { t.blur(); upsell('woo_save'); } });
			S.on(sec, 'click', '[data-wmode], [data-wpreset]', function () { upsell('woo_save'); });
			S.on(sec, 'click', '[data-wesc]', function (e) { e.preventDefault(); S.upsell('woo_save'); });
			S.on(sec, 'change', '[data-wsel], [data-wselall]', function (e, cb) {
				var box = sec.querySelector('[data-wrows]');
				if (cb.hasAttribute('data-wselall')) box.querySelectorAll('[data-wsel]').forEach(function (x) { x.checked = cb.checked; });
				var n = box.querySelectorAll('[data-wsel]:checked').length, bb = sec.querySelector('[data-wbulk]');
				if (bb) { bb.hidden = !n; bb.querySelector('[data-wn]').textContent = F.num(n); }
			});
			S.on(sec, 'click', '[data-wbulkdo]', function (e, b) { S.upsell("visitors_bulk"); });
			S.on(sec, 'click', '[data-fblock]', function (e, b) { S.upsell("list_add"); });
			S.on(sec, 'click', '[data-wset]', function (e) { e.preventDefault(); S.upsell('woo_save'); });
			S.on(sec, 'click', '[data-wmode]', function (e) { e.preventDefault(); S.upsell('woo_save'); });
			S.on(sec, 'click', '[data-wesc]', function (e) { e.preventDefault(); S.upsell('woo_save'); });
			S.on(sec, 'click', '[data-wpreset]', function (e) { e.preventDefault(); S.upsell('woo_save'); });
			S.on(sec, 'click', '[data-fsel]', function (e) { e.preventDefault(); S.upsell('woo_save'); });
			S.on(sec, 'click', '[data-fset]', function (e) { e.preventDefault(); S.upsell('woo_save'); });
			S.on(sec, 'click', '[data-wsave]', function (e, b) { S.upsell("woo_save"); });
						wooLoad(sec);
		},
		show: function (sec) { wooLoad(sec); }
	});

	/* Same presets as the server (used when the data does not bring them). */
	function wooPresets() {
		var out = {}, f = { conservative: [2, 1], balanced: [1, 1], strict: [0.6, 2] };
		Object.keys(f).forEach(function (n) {
			out[n] = {};
			WK.forEach(function (k) { var d = (woo.set.types || {})[k] || { limit: 10, window: 10, ban: 60 }; out[n][k] = { on: 1, limit: Math.max(2, Math.ceil(d.limit * f[n][0])), window: d.window, ban: Math.round(d.ban * f[n][1]) }; });
		});
		return out;
	}
	/* Re-render after a local settings change, keeping the scroll position and the dirty savebar. */
	function dirtyRender(sec) {
		var y = w.scrollY;
		wooRender(sec, woo.data, 1);
		w.scrollTo(0, y);
		var sb = sec.querySelector('[data-savebar]'); if (sb) sb.classList.add('is-dirty');
	}
	function wooSet(r) {
		woo.data = r;
		woo.set = JSON.parse(JSON.stringify(r.settings));
		if (!woo.set.mode) woo.set.mode = +woo.set.configured ? 'protect' : 'monitor';
		if (!woo.set.escalate) woo.set.escalate = 'progressive';
		woo.fraud = r.fraud ? JSON.parse(JSON.stringify(r.fraud.settings)) : { carding: 1, max_failed: 3, window: 60, ban: 1440, trap: 1, min_seconds: 3, velocity: 1, max_orders: 5, disposable: 0, notoken: 'log' };
	}
	function wooLoad(sec, fresh) { S.api('woo', { period: woo.period, fresh: fresh ? 1 : 0 }).then(function (r) { wooSet(r); wooRender(sec, r); }).catch(function () {}); }

	function fraudPanel(r) {
		var f = woo.fraud, fp = r.fraud || { log: [], week: 0, by: {} }, log = fp.log || [];
				var row = function (key, icon, title, text, inputs) { return '<div class="wpbl-woo-frow' + (+f[key] ? ' is-on' : '') + '" data-frow><span class="wpbl-woo-ico" style="--c:' + FR[key === 'trap' ? 'trap' : key === 'carding' ? 'carding' : key === 'velocity' ? 'velocity' : 'disposable'].c + '">' + ic(icon) + '</span><div class="wpbl-woo-ftxt"><b>' + title + pro() + '</b><small>' + text + '</small>' + (inputs ? '<div class="wpbl-woo-fin">' + inputs + '</div>' : '') + '</div><label class="wpbl-toggle"><input type="checkbox" data-fset="' + key + '"' + (+f[key] ? ' checked' : '') + '><span class="tr"></span></label></div>'; };
		var num = function (k, min, max, suf) { return '<span><input class="wpbl-input sm" type="number" min="' + min + '" max="' + max + '" data-proinput data-fset="' + k + '" value="' + esc(f[k]) + '">' + suf + '</span>'; };
		return '<div class="wpbl-grid wpbl-g-3-2 wpbl-mt"><div class="wpbl-dx-panel"><div class="wpbl-dx-ph"><div><h3>' + T('Escudo antifraude del checkout') + pro() + '</h3><span>' + T('para pruebas de tarjetas y pedidos falsos en el propio pago') + '</span></div></div><div class="wpbl-woo-fraud">' +
			row('carding', 'card', T('Bloquear la prueba de tarjetas'), T('Se bloquea la IP con varios pagos fallidos que además se hacen como una prueba de tarjetas (importes muy pequeños, intentos con segundos de diferencia, el mismo carrito con datos distintos) o que llegan a muchos más fallos. Solo dejan de contar los de una cuenta de cliente con pedidos pagados; un email conocido solo baja algo el riesgo, porque cualquiera puede escribirlo, y la IP nunca prueba que alguien sea cliente.'), num('max_failed', 2, 50, ' ' + T('pagos fallidos')) + num('window', 5, 1440, ' ' + T('min')) + num('ban', 5, 43200, ' ' + T('min de bloqueo'))) +
			row('trap', 'bot', T('Trampa invisible para bots'), T('Un campo oculto que solo rellenan los bots, y un tiempo mínimo para completar el pago.'), num('min_seconds', 0, 60, ' ' + T('segundos mínimos')) +
				'<span class="wpbl-woo-fsel">' + T('Pedido sin la marca de tiempo del formulario') + ' <select class="wpbl-select sm" data-fsel="notoken"' + (FREE ? ' data-proinput' : '') + '><option value="log"' + (f.notoken !== 'refuse' ? ' selected' : '') + '>' + T('Solo registrar (recomendado)') + '</option><option value="refuse"' + (f.notoken === 'refuse' ? ' selected' : '') + '>' + T('Rechazar en modo Protección') + '</option></select></span>' +
				'<small class="wpbl-woo-fnote">' + T('El checkout clásico siempre incluye esa marca: un pedido sin ella no viene de la página de pago. Algunos checkouts personalizados no la incluyen; revisa el registro antes de rechazar.') + '</small>') +
			row('velocity', 'activity', T('Límite de pedidos por IP'), T('Nadie hace decenas de pedidos en una hora desde la misma conexión.'), num('max_orders', 1, 100, ' ' + T('pedidos por hora'))) +
			row('disposable', 'mail', T('Rechazar emails desechables'), T('Mailinator, 10minutemail, Yopmail y otros buzones de usar y tirar.'), '') +
			'<p class="wpbl-help wpbl-mt">' + ic('info') + ' ' + T('Los clientes con pedidos anteriores y los gestores de la tienda nunca se ven afectados. En modo monitor solo se registra.') + '</p></div></div>' +
			'<div class="wpbl-dx-panel"><div class="wpbl-dx-ph"><div><h3>' + T('Intentos de fraude frenados') + '</h3><span>' + F.num(fp.week || 0) + ' ' + T('en 7 días') + '</span></div></div>' +
			(log.length ? '<div class="wpbl-x-flog">' + log.slice(0, 10).map(function (e) { var m = FR[e.type] || FR.trap; return '<div class="wpbl-x-flog-r"><span class="wpbl-x-flog-ico" style="--c:' + m.c + '">' + ic(m.i) + '</span><div><b>' + esc(m.l) + '</b><small><span class="wpbl-flag">' + F.flag(e.country) + '</span><code>' + esc(e.ip) + '</code> · ' + esc(e.detail) + '</small></div><div class="wpbl-x-flog-s">' + (+e.acted ? '<span class="wpbl-badge ok">' + T('Frenado') + '</span>' : (e.type === 'carding_known' || e.type === 'carding_watch' || e.type === 'notoken' ? '<span class="wpbl-badge info">' + T('Anotado') + '</span>' : '<span class="wpbl-badge outline">' + T('Simulado') + '</span>')) + '<small>' + F.ago(e.t) + '</small></div></div>'; }).join('') + '</div>' : '<div class="wpbl-dx-empty" style="border:0">' + ic('shieldCheck') + '<h3>' + T('Ningún intento todavía') + '</h3><p>' + T('Aquí verás cada prueba de tarjetas o pedido falso que se frene.') + '</p></div>') + '</div></div>';
	}

	function ordersPanel(r) {
		var o = r.orders || {};
		if (!o.available) return '';
		var test = o.testing || [];
		return '<div class="wpbl-dx-panel wpbl-mt"><div class="wpbl-dx-ph"><div><h3>' + T('Pagos fallidos y pruebas de tarjetas') + pro() + '</h3><span>' + T('pedidos con pago fallido en') + ' ' + esc(PERIOD[woo.period]) + '</span></div></div>' +
			'<div class="wpbl-x-orders"><div class="wpbl-x-ok"><span>' + ic('card') + '</span><div><b>' + F.num(o.failed) + '</b><small>' + T('pagos fallidos') + '</small></div></div><div class="wpbl-x-ok is-red"><span>' + ic('alert') + '</span><div><b>' + money(o.failed_total, o.currency) + '</b><small>' + T('en pagos fallidos') + '</small></div></div><div class="wpbl-x-ok"><span>' + ic('gauge') + '</span><div><b>' + F.pct(o.rate, 1) + '</b><small>' + T('de los pagos fallan') + '</small></div></div><div class="wpbl-x-ok is-green"><span>' + ic('check') + '</span><div><b>' + F.num(o.paid) + '</b><small>' + money(o.paid_total, o.currency) + ' ' + T('cobrados') + '</small></div></div><div class="wpbl-x-ok' + (test.length ? ' is-red' : ' is-green') + '"><span>' + ic('target') + '</span><div><b>' + F.num(test.length) + '</b><small>' + T('IPs probando tarjetas') + '</small></div></div></div>' +
			(o.ips && o.ips.length ? '<div class="wpbl-table-wrap wpbl-mt"><table class="wpbl-table compact"><thead><tr><th>IP</th><th class="r">' + T('Fallidos') + '</th><th class="r">' + T('Máx. en 1 hora') + '</th><th class="r">' + T('Emails distintos') + '</th><th class="r">' + T('Importe') + '</th><th>' + T('Último') + '</th><th>' + T('Estado') + '</th><th></th></tr></thead><tbody>' +
				o.ips.slice(0, 12).map(function (x) { var hot = x.burst >= 3 || x.emails >= 3; return '<tr class="' + (hot ? 'is-high' : '') + '"><td><code>' + esc(x.ip) + '</code>' + (hot ? ' <span class="wpbl-badge crit">' + T('Prueba de tarjetas') + '</span>' : '') + '</td><td class="r"><b>' + F.num(x.failed) + '</b></td><td class="r">' + F.num(x.burst) + '</td><td class="r">' + F.num(x.emails) + '</td><td class="r">' + money(x.total, o.currency) + '</td><td class="wpbl-small">' + F.ago(x.last) + '</td><td>' + (x.listed === 'block' ? '<span class="wpbl-dstate is-blocked">' + ic('ban') + T('Bloqueado') + '</span>' : '<span class="wpbl-dstate is-open">' + ic('alert') + T('Puede volver') + '</span>') + '</td><td class="r">' + (x.listed === 'block' ? '' : '<button class="wpbl-btn xs danger" data-fblock="' + esc(x.ip) + '">' + ic(FREE ? 'lock' : 'ban') + T('Bloquear') + pro() + '</button>') + '</td></tr>'; }).join('') + '</tbody></table></div>' : '<p class="wpbl-help wpbl-mt">' + T('Ningún pago fallido en este periodo.') + '</p>') + exBand() + '</div>';
	}

	function wooRender(sec, r) {
				var body = sec.querySelector('[data-body]'), t = r.totals, h = '';
		var on = WK.filter(function (k) { return woo.set.types[k] && +woo.set.types[k].on; }).length;
		if (!r.active) h += H.callout('info', T('WooCommerce no está activo en esta web'), T('El módulo analiza igualmente las rutas típicas de una tienda. La protección empieza a funcionar sola en cuanto actives WooCommerce.'));
		var exp = t.share, o = r.orders || {};
		h += '<div class="wpbl-dx-hero' + (r.active ? '' : ' wpbl-mt') + '"><div class="wpbl-dx-expo">' + S.ring(exp, 150, exp > 50 ? '#ef4444' : exp > 20 ? '#f59e0b' : '#b3f05a', exp + '%') +
			'<div class="wpbl-dx-expo-l"><b>' + T('Tráfico automático') + '</b><span>' + T('de las peticiones a tu tienda') + '</span></div></div>' +
			'<div class="wpbl-dx-hero-main"><span class="wpbl-dx-tag"><i></i>' + T('Tienda') + ' · ' + esc(PERIOD[woo.period]) + '</span>' +
			'<p class="wpbl-dx-lead">' + (t.hits ? (T('En') + ' ' + esc(PERIOD[woo.period]) + ', ' + T('tu tienda recibió') + ' <b>' + F.num(t.hits) + ' ' + T('peticiones') + '</b> ' + (FREE ? '' : dl(t.delta, false) + ' ') + T('de') + ' <b>' + F.num(t.ips) + ' IPs</b>. <b>' + F.num(t.offenders) + ' ' + (t.offenders === 1 ? T('IP superó') : T('IPs superaron')) + '</b> ' + T('los límites de uso normal de una tienda.') + (o.available && o.failed && !FREE ? ' <b>' + F.num(o.failed) + ' ' + T('pagos fallidos') + '</b> (' + money(o.failed_total, o.currency) + ').' : '')) : T('Todavía no hay actividad de tienda registrada en este periodo.')) + '</p>' +
			'<div class="wpbl-dx-chips">' + (t.offenders ? '<button class="is-red" data-wfilter="all">' + ic('alert') + '<b>' + F.num(t.offenders) + '</b> ' + T('IPs sospechosas') + '</button>' : '<span class="is-ok">' + ic('shieldCheck') + T('Ninguna IP por encima de los límites') + '</span>') +
			'<span class="' + (on ? 'is-ok' : 'is-amber') + '">' + ic('shield') + (on ? F.num(on) + ' ' + T('protecciones activas') : T('Protección sin activar')) + '</span>' + (o.testing && o.testing.length && !FREE ? '<span class="is-red">' + ic('card') + '<b>' + F.num(o.testing.length) + '</b> ' + T('IPs probando tarjetas') + '</span>' : '') + '</div></div>' +
			'<div class="wpbl-dx-hero-kpis">' + kpi('cart', 'violet', T('Peticiones a la tienda'), F.num(t.hits), F.num(t.ips) + ' ' + T('IPs distintas')) + kpi('bot', 'amber', T('Automáticas'), F.num(t.bot), F.num(t.bot_ips) + ' ' + T('IPs de bots')) +
			kpi('cpu', 'blue', T('Servidor gastado en bots'), pv(cpu(t.bot_rt)), pv(t.rt ? Math.round(t.bot_rt / t.rt * 100) + '% ' + T('del de la tienda') : '—')) + kpi('ban', 'green', T('Frenadas'), F.num(t.stopped), T('peticiones paradas')) + '</div></div>';

		var maxT = Math.max.apply(null, WK.map(function (k) { return (r.types[k] || {}).hits || 0; }).concat([1]));
		h += '<div class="wpbl-dx-panel wpbl-mt"><div class="wpbl-dx-ph"><div><h3>' + T('Qué están haciendo en tu tienda') + '</h3><span>' + T('pulsa un tipo para ver quién lo hace') + '</span></div></div><div class="wpbl-dx-tiles wpbl-dx-tiles-5">' +
			WK.map(function (k) { var m = WT[k], x = r.types[k] || { hits: 0, offenders: 0, ips: 0, bot: 0, delta: 0 }, st = woo.set.types[k] || {}; return '<div class="wpbl-dx-tile is-click" style="--c:' + m.c + '" data-wfilter="' + k + '"><div class="wpbl-dx-tile-top"><span class="wpbl-dx-tile-ico">' + ic(m.i) + '</span><span class="wpbl-dx-tile-pct' + (x.offenders ? ' is-red' : '') + '">' + (x.offenders ? F.num(x.offenders) + ' ' + (x.offenders === 1 ? T('sospechosa') : T('sospechosas')) : (+st.on ? T('Protegido') : T('Sin límite'))) + '</span></div><b class="wpbl-dx-tile-n">' + (x.sample ? pv(F.num(x.hits)) + pro() : F.num(x.hits) + ' ' + (!FREE && (x.hits || x.prev) ? dl(x.delta, true) : '')) + '</b><div class="wpbl-dx-tile-l">' + esc(m.l) + '</div>' + bar(x.hits, maxT, m.c).replace('wpbl-dx-target-bar', 'wpbl-dx-tile-bar') + '<small>' + esc(m.d) + '</small><small class="wpbl-woo-meta">' + F.num(x.ips) + (x.ips === 1 ? ' IP · ' : ' IPs · ') + F.num(x.bot) + ' ' + T('de bots') + '</small></div>'; }).join('') + '</div></div>';

		h += ordersPanel(r);
		h += fraudPanel(r);

		var cc = r.countries || [], cmax = cc.length ? cc[0].hits : 1;
		h += '<div class="wpbl-grid wpbl-g-3-2 wpbl-mt"><div class="wpbl-dx-panel"><div class="wpbl-dx-ph"><div><h3>' + T('Cuándo ocurre') + '</h3><span>' + (r.bucket >= 86400 ? T('por día') : T('por hora')) + '</span></div></div><div data-wtl></div></div>' +
			'<div class="wpbl-dx-panel"><div class="wpbl-dx-ph"><div><h3>' + T('De dónde vienen los bots') + pro() + '</h3><span>' + T('peticiones automáticas por país') + '</span></div></div>' +
			(cc.length ? '<div class="wpbl-x-cc">' + cc.map(function (x) { return '<div class="wpbl-x-cc-row"><span class="wpbl-flag">' + F.flag(x.country) + '</span><span class="wpbl-x-cc-n">' + esc(F.country(x.country)) + '</span><span class="wpbl-x-cc-bar"><i style="width:' + Math.max(3, x.hits / cmax * 100) + '%"></i></span><b>' + F.compact(x.hits) + '</b></div>'; }).join('') + '</div>' : S.xEmpty('globe', T('Sin datos de país todavía'), T('Llegan con las cabeceras de Cloudflare o con una base de geolocalización (Ajustes).'))) +
			'<div class="wpbl-x-mini-h wpbl-mt">' + T('Horas de más actividad') + '</div><div data-whours></div></div></div>';

		h += '<div class="wpbl-dx-listhead" data-woff><div><h3>' + T('IPs sospechosas') + ' <span>' + F.num(r.offenders.length) + '</span></h3><p>' + T('Han superado al menos una vez el límite de uso normal. Ordenadas de más a menos peligrosas. Selecciona varias para actuar en bloque.') + '</p></div>' +
			'<div class="wpbl-dx-filter"><button class="is-active" data-wfilter="all">' + ic('list') + T('Todas') + '</button>' + WK.map(function (k) { return '<button data-wfilter="' + k + '">' + ic(WT[k].i) + esc(WT[k].s) + '</button>'; }).join('') + '</div></div>' +
			'<div class="wpbl-bulkbar" data-wbulk hidden><span><b data-wn>0</b> ' + T('seleccionadas') + '</span><button class="wpbl-btn sm danger" data-wbulkdo="block">' + ic(FREE ? 'lock' : 'ban') + T('Bloquear') + pro() + '</button><button class="wpbl-btn sm" data-wbulkdo="ban">' + ic(FREE ? 'lock' : 'clock') + T('Bloquear 24 h') + pro() + '</button><button class="wpbl-btn sm" data-wbulkdo="block_range">' + ic(FREE ? 'lock' : 'globe') + T('Bloquear sus redes') + pro() + '</button><button class="wpbl-btn sm" data-wbulkdo="watch">' + ic(FREE ? 'lock' : 'target') + T('Vigilar') + pro() + '</button></div>' +
			'<div class="wpbl-dx-panel flush" data-wrows></div>';

		/* Quick setup: module mode, presets and how the limits respond */
		var wm = woo.set.mode === 'protect' ? 'protect' : 'monitor', we = woo.set.escalate === 'ban' ? 'ban' : 'progressive';
		var PRE = [
			{ k: 'conservative', i: 'shieldCheck', l: T('Conservador'), d: T('Límites el doble de amplios. Ideal para empezar: solo frena abusos muy claros.'), tag: T('Recomendado para empezar') },
			{ k: 'balanced', i: 'shield', l: T('Equilibrado'), d: T('Los límites recomendados para una tienda normal.') },
			{ k: 'strict', i: 'lock', l: T('Estricto'), d: T('Límites más ajustados y bloqueos más largos, para tiendas muy atacadas.') }
		];
		h += '<div class="wpbl-dx-panel wpbl-mt wpbl-wq"><div class="wpbl-dx-ph"><div><h3>' + T('Configuración rápida') + pro() + '</h3><span>' + T('elige cómo actúa la protección de la tienda y un punto de partida para los límites') + '</span></div></div>' +
			'<div class="wpbl-wq-grid"><div class="wpbl-wq-mode"><div class="wpbl-x-mini-h">' + T('Modo de la protección de la tienda') + '</div>' +
			'<div class="wpbl-wq-seg"><button type="button" data-wmode="monitor" class="' + (wm === 'monitor' ? 'is-active' : '') + '">' + ic('eye') + '<b>' + T('Monitor') + '</b><span>' + T('Registra lo que haría sin frenar a nadie') + '</span></button>' +
			'<button type="button" data-wmode="protect" class="' + (wm === 'protect' ? 'is-active' : '') + '">' + ic('shield') + '<b>' + T('Proteger') + '</b><span>' + T('Aplica los límites de verdad') + '</span></button></div>' +
			'<p class="wpbl-wq-note">' + ic('info') + '<span>' + (wm === 'monitor' ? T('Empieza en Monitor: revisa durante unos días quién habría superado los límites y pasa a Proteger cuando estés tranquilo.') : (r.mode !== 'protect' ? T('La tienda está en Proteger, pero el cortafuegos general sigue en modo Monitor: hasta que lo cambies todo se simula.') : T('Los límites se aplican. Los clientes con sesión iniciada nunca se cuentan.'))) + '</span></p>' +
			'<div class="wpbl-x-mini-h wpbl-mt">' + T('Qué pasa al superar un límite') + '</div>' +
			'<div class="wpbl-wq-esc' + (we === 'progressive' ? ' is-prog' : '') + '"><label class="wpbl-toggle"><input type="checkbox" data-wesc' + (we === 'progressive' ? ' checked' : '') + '><span class="tr"></span><span class="tl">' + T('Respuesta progresiva (recomendado)') + '</span></label>' +
			'<ol><li><i>1</i><div><b>' + T('Primer exceso: se frena') + '</b><span>' + T('Recibe «vuelve más tarde» (429) durante la ventana del límite.') + '</span></div></li>' +
			'<li><i>2</i><div><b>' + T('Reincidencia: desafío') + '</b><span>' + T('Las páginas piden una comprobación invisible de navegador; las llamadas de la tienda se frenan más tiempo.') + '</span></div></li>' +
			'<li><i>3</i><div><b>' + T('Abuso confirmado: bloqueo temporal') + '</b><span>' + T('Durante los minutos de la columna «Bloqueo». Los avisos se olvidan tras 24 horas sin excesos.') + '</span></div></li></ol>' +
			(we === 'ban' ? '<p class="wpbl-wq-warn">' + ic('alert') + T('Bloqueo directo: cualquier exceso bloquea la IP al momento.') + '</p>' : '') + '</div></div>' +
			'<div class="wpbl-wq-pre"><div class="wpbl-x-mini-h">' + T('Punto de partida para los límites') + '</div>' +
			PRE.map(function (x) { return '<button type="button" class="wpbl-wq-card' + (woo.set.preset === x.k ? ' is-active' : '') + '" data-wpreset="' + x.k + '"><span class="wpbl-wq-ico">' + ic(x.i) + '</span><div><b>' + esc(x.l) + (x.tag ? ' <em>' + esc(x.tag) + '</em>' : '') + '</b><span>' + esc(x.d) + '</span></div><i class="wpbl-wq-radio"></i></button>'; }).join('') +
			'<p class="wpbl-wq-note">' + ic('info') + '<span>' + T('Aplica el punto de partida y ajusta abajo lo que quieras. Nada cambia hasta que guardes.') + '</span></p></div></div></div>';

		/* Settings */
		h += '<div class="wpbl-dx-panel wpbl-mt"><div class="wpbl-dx-ph"><div><h3>' + T('Límites de protección') + pro() + '</h3><span>' + (we === 'progressive' ? T('por IP. Al superarlo: primero se frena, si repite se desafía y si insiste se bloquea el tiempo indicado.') : T('por IP. Al superarlo, esa IP queda bloqueada el tiempo indicado.')) + '</span></div></div><div class="wpbl-woo-set">' +
			'<div class="wpbl-woo-sh"><span></span><span>' + T('Protección') + '</span><span>' + T('Máximo') + '</span><span>' + T('En') + '</span><span>' + T('Bloqueo') + '</span></div>' +
			WK.map(function (k) { var m = WT[k], s = woo.set.types[k] || { on: 0, limit: 10, window: 10, ban: 60 }; return '<div class="wpbl-woo-row' + (+s.on ? ' is-on' : '') + '" data-wrow><div class="wpbl-woo-name"><span class="wpbl-woo-ico" style="--c:' + m.c + '">' + ic(m.i) + '</span><b>' + esc(m.l) + '</b></div>' +
				'<label class="wpbl-toggle"><input type="checkbox" data-wset="' + k + '" data-f="on"' + (+s.on ? ' checked' : '') + '><span class="tr"></span></label>' +
				'<div class="wpbl-woo-in"><input class="wpbl-input sm" type="number" min="1" data-proinput data-wset="' + k + '" data-f="limit" value="' + s.limit + '"><span>' + T('peticiones') + '</span></div>' +
				'<div class="wpbl-woo-in"><input class="wpbl-input sm" type="number" min="1" max="60" data-proinput data-wset="' + k + '" data-f="window" value="' + s.window + '"><span>' + T('min') + '</span></div>' +
				'<div class="wpbl-woo-in"><input class="wpbl-input sm" type="number" min="1" data-proinput data-wset="' + k + '" data-f="ban" value="' + s.ban + '"><span>' + T('min') + '</span></div></div>'; }).join('') + '</div>' +
			'<div class="wpbl-grid wpbl-g2 wpbl-mt"><div><label class="wpbl-label">' + T('Nunca filtrar (pasarelas de pago, webhooks, integraciones)') + pro() + '</label><textarea class="wpbl-textarea mono" rows="5" data-proinput data-wset="safe">' + esc(woo.set.safe) + '</textarea></div>' +
			'<div class="wpbl-woo-safe"><label class="wpbl-toggle"><input type="checkbox" data-wset="humans"' + (+woo.set.humans ? ' checked' : '') + '><span class="tr"></span><span class="tl">' + T('Más margen a los compradores reales') + '</span></label>' +
			'<ul>' + [T('Clientes con sesión iniciada: nunca se cuentan.'), T('Las compras anteriores desde la misma IP no dan margen ni eximen: oficinas, universidades, wifis públicas, VPN y operadores móviles comparten una IP entre muchas personas.'), T('Pasarelas de pago y webhooks de la lista (Stripe, WooPayments, PayPal, Square, Mollie…): nunca se cuentan.'), T('Buscadores y servicios verificados: nunca se cuentan.'), T('Compradores reales: triple de margen en precios, catálogo, búsquedas y AJAX, doble en carrito y pago. Se reconocen por varias señales (sesión de la tienda, carrito, cabeceras de navegador, JavaScript, desafío superado), nunca solo por JavaScript.')].map(function (x) { return '<li>' + ic('check') + esc(x) + '</li>'; }).join('') + '</ul></div></div></div>';

		h += '<div class="wpbl-ai-savebar" data-savebar><div>' + ic('cart') + '<span><b>' + T('Protección de la tienda') + pro() + '</b>' + (+woo.set.configured ? (woo.set.mode === 'protect' ? T('Guardada. Se aplica antes de que se ejecuten el tema y los demás plugins.') : T('Guardada en modo Monitor: solo registra lo que haría.')) : T('Todavía sin activar: solo se analiza.')) + (r.mode !== 'protect' && woo.set.mode === 'protect' ? ' ' + T('En modo monitor solo se simula.') : '') + '</span></div><button class="wpbl-btn primary" data-wsave>' + ic('check') + T('Guardar protección') + '</button></div>';

		body.innerHTML = h;
		C.bars(body.querySelector('[data-wtl]'), { labels: r.timeline.t, stacked: true, height: 220, series: WK.map(function (k) { return { name: WT[k].s, color: WT[k].c, data: r.timeline[k] || [] }; }), xFmt: S.xTfmt(r.bucket) });
		var hl = []; for (var i = 0; i < 24; i++) hl.push(i + 'h');
		C.bars(body.querySelector('[data-whours]'), { labels: hl, height: 110, series: [{ name: T('Peticiones'), color: '#9333ea', data: r.hours || [] }] });
		wooRows(sec);
	}

	function wooRows(sec) {
		var r = woo.data, box = sec.querySelector('[data-wrows]'), bb = sec.querySelector('[data-wbulk]');
		if (!box) return;
		if (bb) bb.hidden = true;
		var rows = r.offenders.map(function (v, i) { v._i = i; return v; }).filter(function (v) { return woo.filter === 'all' || (v.types && v.types[woo.filter]); });
		if (!rows.length) { box.innerHTML = '<div class="wpbl-dx-empty" style="border:0">' + ic('shieldCheck') + '<h3>' + T('Nadie por encima de los límites') + '</h3><p>' + T('Ninguna IP ha usado tu tienda de forma anormal en este periodo.') + '</p></div>'; return; }
		box.innerHTML = '<div class="wpbl-table-wrap"><table class="wpbl-table"><thead><tr><th class="wpbl-chk"><input type="checkbox" data-wselall></th><th>' + T('Visitante') + '</th><th>' + T('Qué hace') + '</th><th>' + T('Pico') + '</th><th>' + T('Coste') + '</th><th>' + T('Riesgo') + '</th><th>' + T('Estado') + '</th><th></th></tr></thead><tbody>' +
			rows.map(function (v) {
				var tk = Object.keys(v.types || {}).filter(function (k) { return WT[k]; });
				var ok = Object.keys(v.over || {}).filter(function (k) { return WT[k]; }).sort(function (a, b) { return v.over[b].peak / v.over[b].limit - v.over[a].peak / v.over[a].limit; });
				var o = ok.length ? v.over[ok[0]] : null;
				var blk = v.listed === 'block';
				return '<tr><td class="wpbl-chk">' + (v.id ? '<input type="checkbox" data-wsel="' + v.id + '"' + '' + '>' : '') + '</td><td><div class="who">' + H.avatar(v) + '<span style="min-width:0"><strong>' + esc(H.name(v)) + (v.human ? ' <span class="wpbl-badge ok">' + T('Navegador real') + '</span>' : '') + (+v.datacenter ? ' <span class="wpbl-badge outline">DC</span>' : '') + '</strong><small class="mono">' + (v.country ? F.flag(v.country) + ' ' : '') + esc(v.ip) + '</small></span></div></td>' +
					'<td><div class="wpbl-dx-pills">' + tk.map(function (k) { return '<span class="wpbl-dpill" style="--c:' + WT[k].c + '">' + ic(WT[k].i) + esc(WT[k].s) + '<b>' + F.num(v.types[k]) + '</b></span>'; }).join('') + '</div></td>' +
					'<td>' + (o ? '<b>' + F.num(o.peak) + '</b> <span class="wpbl-help">' + T('en') + ' ' + o.window + ' min · ' + T('límite') + ' ' + F.num(o.limit) + '</span>' : '—') + '</td>' +
					'<td class="wpbl-small">' + cpu(v.rt) + '</td>' +
					'<td>' + H.risk(v.risk) + '</td>' +
					'<td>' + (blk ? '<span class="wpbl-dstate is-blocked">' + ic('ban') + T('Bloqueado') + '</span>' : '<span class="wpbl-dstate is-open">' + ic('alert') + T('Entra libremente') + '</span>') + '</td>' +
					'<td class="r"><div class="wpbl-row wpbl-gap-s" style="justify-content:flex-end">' + (v.id ? '<button class="wpbl-btn sm" data-wact="' + v._i + '">' + ic(FREE ? 'lock' : 'shield') + T('Acciones') + pro() + '</button><button class="wpbl-btn sm wpbl-dx-open" data-wopen="' + v._i + '">' + T('Expediente') + '</button>' : '') + '</div></td></tr>';
			}).join('') + '</tbody></table></div>';
	}
})(window, document);
