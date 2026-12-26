/* Bots Lab Pro — Reports and alerts, agency panel, early protection, server rules, privacy, tests, decision history and bulk actions (real data; in the free version every action shows what Bots Lab Pro would do). */
(function (w, d) {
	'use strict';
	var T = w.wpblT;
	var S = w.WPBL, F = S.F, H = S.H, C = w.WPBLCharts, esc = S.esc, ic = S.icon, D = S.D;
	var FREE = true;

	function pro() { return FREE ? '<i class="wpbl-pro-tag">PRO</i>' : ''; }
	function lockIc(n) { return ic(FREE ? 'lock' : n); }
	function upsell(route) { if (FREE && S.upsell) { S.upsell(route); return true; } return false; }

	/* Data and actions. In the free version everything shown here is an example: no request reaches the server. */
	function load(route, params) {
		// Only local presentation data for commercial cards; analytics still use the API.
        var cards = {
            telegram: {settings:{on:0,token:'',chats:'',attack:1,auto:1,woo:1,weekly:1,level:4,quiet:0,ready:false},last:[]},
            early: {on:false,active:false,mode:'monitor',ips:0,ranges:0,allow:0,writable:true,generated:0,error:''},
            auto_history: {rows:[],total:0,by:{instant:0,sweep:0,range:0,other:0},days:[],undone:0,autopilot:{on:false},threshold:85},
            server_rules: {counts:{ips:0,ua:0,paths:0,methods:0,countries:0,skipped:0},formats:{}}
        };
        if (route === 'server_rules') Object.keys({nginx:1,apache:1,cloudflare:1,iptables:1,plain:1}).forEach(function(k){cards.server_rules.formats[k]={label:k,file:'Pro',text:T('Available in Bots Lab Pro.'),size:0};});
        if (Object.prototype.hasOwnProperty.call(cards,route)) return Promise.resolve(cards[route]);
        return S.api(route, params || {}, { silent: true });
			}
	function act(route, params) {
		upsell(route); return Promise.reject({code: "pro"});
			}
	function postUrl(action, extra) {
		var q = 'action=' + action + '&nonce=' + encodeURIComponent(D.nonce);
		Object.keys(extra || {}).forEach(function (k) { if (extra[k] !== '' && extra[k] != null) q += '&' + k + '=' + encodeURIComponent(extra[k]); });
		return D.postUrl + '?' + q;
	}
	function head(icon, title, text, right) {
		return '<div class="wpbl-dx-head"><div class="wpbl-dx-title"><span class="wpbl-dx-badge">' + ic(icon) + '</span><div><h2>' + title + '</h2><p>' + text + '</p></div></div><div class="wpbl-row wpbl-gap-s">' + (right || '') + '</div></div>';
	}
	function panel(title, sub, body, right, cls) {
		return '<div class="wpbl-dx-panel ' + (cls || '') + '"><div class="wpbl-dx-ph"><div><h3>' + title + '</h3>' + (sub ? '<span>' + sub + '</span>' : '') + '</div>' + (right || '') + '</div>' + body + '</div>';
	}
	function field(label, input, help) { return '<div class="wpbl-field"><label>' + label + '</label>' + input + (help ? '<p class="wpbl-help">' + help + '</p>' : '') + '</div>'; }
	function sw(name, on, label, sub) { return '<label class="wpbl-x-sw"><span class="wpbl-toggle"><input type="checkbox" name="' + esc(name) + '"' + (+on ? ' checked' : '') + '><span class="tr"></span></span><span class="wpbl-x-sw-t"><b>' + label + '</b>' + (sub ? '<small>' + sub + '</small>' : '') + '</span></label>'; }
	function sample() { return ''; } // The free version shows the site's real data: no example band.
	function form(el) { return S.formData(el); }
	function ring(v, size, col, label) { return S.ring ? S.ring(v, size, col, label) : ''; }
	function deltaTxt(x, badUp) { return S.xDelta ? S.xDelta(x, badUp) : ''; }
	var LVL = { 1: [T('Calma'), '#16a34a'], 2: [T('Normal'), '#65a30d'], 3: [T('Elevado'), '#d97706'], 4: [T('Alto'), '#ea580c'], 5: [T('Ataque en curso'), '#dc2626'] };
	var MODE = { protect: T('Protección'), monitor: T('Monitor'), off: T('Apagado') };

	/* ================================================================ REPORTS & ALERTS */
	var rp = { days: 7, data: null, tg: null };
	S.route('reports', {
		init: function (sec) {
			sec.innerHTML = head('report', T('Informes y alertas'), T('Informes en PDF con tu marca, enviados solos cada semana o cada mes, comparación entre periodos y alertas instantáneas en Telegram cuando algo pasa.'),
				H.seg('rdays', [['7', T('7 días')], ['30', T('30 días')]], '7') + '<a class="wpbl-btn" data-rview target="_blank" rel="noopener">' + ic('eye') + T('Ver PDF') + pro() + '</a><a class="wpbl-btn primary" data-rdown>' + ic('download') + T('Descargar PDF') + pro() + '</a>') + sample() + '<div data-body><div class="wpbl-skeleton"><i></i><i></i><i></i></div></div>';
			S.bindSeg(sec, 'rdays', function (v) { rp.days = +v; links(sec); });
			links(sec);
			S.on(sec, 'click', '[data-rview], [data-rdown]', function (e) { if (FREE) { e.preventDefault(); upsell('report_pdf'); } });
			S.on(sec, 'click', '[data-rsend]', function (e, b) { S.upsell("report_send"); });
			S.on(sec, 'click', '[data-rsave]', function (e, b) { S.upsell("reports_save"); });
			S.on(sec, 'click', '[data-rlogo]', function () {
				if (upsell('reports_save')) return;
				if (!w.wp || !w.wp.media) return;
				var fr = w.wp.media({ title: T('Logo del informe'), library: { type: 'image' }, multiple: false });
				fr.on('select', function () { var a = fr.state().get('selection').first().toJSON(); rp.data.settings.logo = a.id; rp.data.logo_url = (a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url); render(sec); });
				fr.open();
			});
			S.on(sec, 'click', '[data-rlogox]', function () { if (upsell('reports_save')) return; rp.data.settings.logo = 0; rp.data.logo_url = ''; render(sec); });
			S.on(sec, 'input', '[data-rform] [name="brand"], [data-rform] [name="color"], [data-rform] [name="client"]', function () { var f = form(sec.querySelector('[data-rform]')); var cv = sec.querySelector('[data-rcover]'); if (cv) { cv.style.setProperty('--acc', f.color || '#b3f05a'); cv.querySelector('[data-rbrand]').textContent = f.brand || (+f.white ? T('Seguridad web') : 'Bots Lab Pro'); cv.querySelector('[data-rclient]').textContent = f.client ? f.client + ' · ' : ''; } });
			S.on(sec, 'click', '[data-tgsave], [data-tgtest]', function (e, b) { S.upsell("pro"); });
			if (FREE) S.on(sec, 'focusin', 'input, textarea, select', function (e, t) { if (t.closest('[data-rform], [data-tgform]')) { t.blur(); upsell('reports_save'); } });
			if (FREE) S.on(sec, 'click', '[data-rform] [data-seg] button', function () { upsell('reports_save'); });
			else { S.bindSeg(sec, 'rfreq', function () {}); S.bindSeg(sec, 'rperiod', function () {}); }
			if (FREE) S.on(sec, 'click', '[data-rform] .wpbl-toggle input, [data-tgform] .wpbl-toggle input', function (e) { e.preventDefault(); upsell('reports_save'); });
			reportsLoad(sec);
		},
		show: function (sec) { reportsLoad(sec); }
	});
	function links(sec) {
		var v = sec.querySelector('[data-rview]'), dn = sec.querySelector('[data-rdown]');
		if (v) v.href = D.free.url;
		if (dn) dn.href = D.free.url;
	}
	function reportsLoad(sec) {
		Promise.all([load('reports'), load('telegram')]).then(function (x) { rp.data = x[0]; rp.tg = x[1]; render(sec); }).catch(function () {});
	}
	function render(sec) {
		var r = rp.data, s = r.settings, p = r.preview, c = p.compare, body = sec.querySelector('[data-body]');
		var acc = s.color || '#b3f05a', sc = +p.score, scCol = sc >= 80 ? acc : sc >= 50 ? '#f59e0b' : '#ef4444';
		var k = [['requests', T('Peticiones totales'), false], ['bots', T('Peticiones de bots'), true], ['attacks', T('Peticiones de ataque'), true], ['stopped', T('Frenadas'), false], ['logins', T('Intentos de login'), true], ['dangerous', T('Amenazas nuevas'), true]];
		var lv = LVL[p.level.level] || LVL[1];
		var h = '<div class="wpbl-x-report">' +
			'<div class="wpbl-x-rcover" data-rcover style="--acc:' + esc(acc) + '"><div class="wpbl-x-rcover-band"><div class="wpbl-x-rbrand">' + (r.logo_url ? '<img src="' + esc(r.logo_url) + '" alt="">' : '<span class="wpbl-x-rmark">B</span>') + '<div><b data-rbrand>' + esc(s.brand || (+s.white ? T('Seguridad web') : 'Bots Lab Pro')) + '</b><small>' + (+s.white ? T('Seguridad web') : T('Protección antibots')) + '</small></div></div>' +
			'<div class="wpbl-x-rtitle"><h3>' + T('Informe de seguridad') + '</h3><p><span data-rclient>' + esc(s.client ? s.client + ' · ' : '') + '</span>' + esc(p.site) + ' · ' + T('Últimos') + ' ' + p.days + ' ' + T('días') + '</p></div>' +
			'<div class="wpbl-x-rscore">' + ring(sc, 104, scCol, sc) + '<small>' + T('PROTECCIÓN') + '</small></div></div>' +
			'<div class="wpbl-x-rpills"><span class="' + (p.mode === 'protect' ? 'is-ok' : 'is-warn') + '"><i></i>' + T('Cortafuegos') + ': <b>' + esc(MODE[p.mode] || p.mode) + '</b></span><span class="' + (p.autopilot ? 'is-ok' : '') + '"><i></i>' + T('Piloto automático') + ': <b>' + (p.autopilot ? T('Activo') : T('Desactivado')) + '</b></span><span style="--c:' + lv[1] + '"><i></i>' + T('Nivel de ataque ahora') + ': <b>' + esc(lv[0]) + '</b></span></div>' +
			'<div class="wpbl-x-rkpis">' + k.map(function (x) { var v = c[x[0]] || { cur: 0, prev: 0, delta: 0 }; return '<div><span>' + esc(x[1]) + '</span><b>' + F.num(v.cur) + '</b><small>' + deltaTxt(v, x[2]) + ' <em>' + T('antes') + ' ' + F.num(v.prev) + '</em></small></div>'; }).join('') + '</div>' +
			'<div class="wpbl-x-rchart" data-rchart></div>' +
			'<div class="wpbl-x-rfoot"><span>' + ic('file') + T('El PDF incluye además: ataques por tipo, países de origen, visitantes más peligrosos, bots de IA, tienda y recomendaciones.') + '</span><button class="wpbl-btn sm" data-rsend>' + ic('send') + T('Enviar ahora') + pro() + '</button></div></div>';
		/* Settings */
		h += '<div class="wpbl-grid wpbl-g2 wpbl-mt" data-rform>' +
			panel(T('Envío automático') + pro(), T('el informe llega solo a quien tú digas'),
				field(T('Frecuencia'), H.seg('rfreq', [['off', T('Desactivado')], ['weekly', T('Cada lunes')], ['monthly', T('Cada día 1')]], s.freq)) +
				field(T('Periodo del informe'), H.seg('rperiod', [['7', T('7 días')], ['30', T('30 días')]], String(s.days))) +
				field(T('Destinatarios'), '<textarea class="wpbl-textarea" rows="2" name="recipients" placeholder="cliente@empresa.com, equipo@agencia.com">' + esc(s.recipients) + '</textarea>', T('Separados por comas. Vacío = email del administrador.')) +
				(r.next ? '<div class="wpbl-x-next">' + ic('clock') + T('Próximo envío') + ': <b>' + F.dt(r.next) + '</b></div>' : '') +
				(r.history && r.history.length ? '<div class="wpbl-x-mini-h wpbl-mt">' + T('Últimos envíos') + '</div><div class="wpbl-x-rhist">' + r.history.slice(0, 5).map(function (x) { return '<div><span class="wpbl-badge ' + (+x.ok ? 'ok' : 'crit') + '">' + (+x.ok ? T('Enviado') : T('Error')) + '</span><span>' + F.dt(x.t) + ' · ' + x.days + ' ' + T('días') + '</span><small>' + esc(x.to) + '</small></div>'; }).join('') + '</div>' : '')) +
			panel(T('Marca blanca para agencias') + pro(), T('tu logo, tus colores y el nombre de tu cliente'),
				'<div class="wpbl-form wpbl-form-2">' + field(T('Nombre de tu marca'), '<input class="wpbl-input" name="brand" value="' + esc(s.brand) + '" placeholder="' + esc(T('Mi Agencia Web')) + '">') + field(T('Cliente'), '<input class="wpbl-input" name="client" value="' + esc(s.client) + '" placeholder="' + esc(T('Nombre del cliente')) + '">') + '</div>' +
				'<div class="wpbl-form wpbl-form-2">' + field(T('Color de acento'), '<div class="wpbl-x-color"><input type="color" name="color" value="' + esc(acc) + '"><code>' + esc(acc) + '</code></div>') +
				field(T('Logo'), '<div class="wpbl-x-logo">' + (r.logo_url ? '<img src="' + esc(r.logo_url) + '" alt=""><button type="button" class="wpbl-btn xs ghost" data-rlogox>' + ic('x') + '</button>' : '<span class="wpbl-help">' + T('Sin logo') + '</span>') + '<button type="button" class="wpbl-btn sm" data-rlogo>' + ic('image') + T('Elegir') + '</button></div>') + '</div>' +
				field(T('Pie del informe'), '<input class="wpbl-input" name="footer" value="' + esc(s.footer) + '" placeholder="' + esc(T('Mi Agencia Web · soporte@miagencia.com · 600 000 000')) + '">') +
				sw('white', s.white, T('Ocultar Bots Lab Pro en los informes'), T('El informe sale solo con tu marca.')) +
				'<div class="wpbl-row wpbl-mt"><button type="button" class="wpbl-btn primary" data-rsave>' + ic('check') + T('Guardar informes') + pro() + '</button></div>') + '</div>';
		h += '<div data-tg></div>';
		body.innerHTML = h;
		var tl = p.timeline || { t: [], hostile: [], stopped: [] };
		C.bars(body.querySelector('[data-rchart]'), { labels: tl.t, height: 150, series: [{ name: T('Hostil'), color: '#fca5a5', data: tl.hostile }, { name: T('Frenado'), color: '#16a34a', data: tl.stopped }], xFmt: S.xTfmt ? S.xTfmt(tl.bucket) : undefined });
		renderTg(sec);
	}
	function renderTg(sec) {
		var box = sec.querySelector('[data-tg]');
		if (!box || !rp.tg) return;
		var s = rp.tg.settings, last = rp.tg.last || {};
		var steps = [
			[T('Crea tu bot'), T('En Telegram, abre @BotFather, escribe /newbot y copia el token que te da.')],
			[T('Habla con tu bot'), T('Envíale cualquier mensaje (o añádelo a un grupo de tu equipo).')],
			[T('Consigue el ID del chat'), T('Escribe a @userinfobot (o @RawDataBot en grupos) y copia el número de «Id».')],
			[T('Pruébalo'), T('Pega los datos aquí y pulsa «Enviar prueba».')]
		];
		box.innerHTML = '<div class="wpbl-grid wpbl-g-3-2 wpbl-mt"><div class="wpbl-dx-panel wpbl-x-tg" data-tgform><div class="wpbl-dx-ph"><div><h3><span class="wpbl-x-tg-logo">' + ic('send') + '</span>' + T('Alertas de Telegram') + pro() + '</h3><span>' + T('avisos instantáneos en tu móvil, sin abrir el email') + '</span></div>' + (s.ready ? '<span class="wpbl-badge ok">' + ic('check') + T('Conectado') + '</span>' : '<span class="wpbl-badge outline">' + T('Sin conectar') + '</span>') + '</div>' +
			sw('on', s.on, T('Activar alertas de Telegram'), '') +
			'<div class="wpbl-form wpbl-form-2 wpbl-mt">' + field(T('Token del bot'), '<input class="wpbl-input mono" name="token" value="' + esc(s.token) + '" placeholder="123456789:AA…" autocomplete="off">') + field(T('ID del chat o canal'), '<input class="wpbl-input mono" name="chats" value="' + esc(s.chats) + '" placeholder="-1001234567890, @micanal">', T('Varios separados por comas.')) + '</div>' +
			'<div class="wpbl-x-mini-h wpbl-mt">' + T('Qué te avisamos') + '</div><div class="wpbl-x-tg-ev">' +
			sw('attack', s.attack, T('Ataque en curso'), T('Cuando el nivel de ataque llega al umbral. Máximo un aviso por hora.')) +
			'<div class="wpbl-x-tg-lv"><span>' + T('Avisar desde el nivel') + '</span><select class="wpbl-select sm" name="level">' + [[3, T('3 · Elevado')], [4, T('4 · Alto')], [5, T('5 · Ataque en curso')]].map(function (o) { return '<option value="' + o[0] + '"' + (+s.level === o[0] ? ' selected' : '') + '>' + o[1] + '</option>'; }).join('') + '</select></div>' +
			sw('auto', s.auto, T('Bloqueos automáticos'), T('Agrupados cada 10 minutos, nunca uno por bot.')) +
			sw('woo', s.woo, T('Fraude en la tienda'), T('Pruebas de tarjetas, bots en el checkout y pedidos falsos.')) +
			sw('weekly', s.weekly, T('Resumen semanal'), T('Cada lunes, con la comparación con la semana anterior.')) +
			sw('quiet', s.quiet, T('Horas de silencio'), T('De 23:00 a 8:00 solo se envían los avisos de ataque.')) + '</div>' +
			'<div class="wpbl-row wpbl-mt"><button type="button" class="wpbl-btn primary" data-tgsave>' + ic('check') + T('Guardar') + pro() + '</button><button type="button" class="wpbl-btn" data-tgtest>' + ic('send') + T('Enviar prueba') + pro() + '</button>' + (last.t ? '<span class="wpbl-help">' + (last.error ? ic('alert') + ' ' + esc(last.error) : T('Último mensaje') + ' ' + F.ago(last.t)) + '</span>' : '') + '</div></div>' +
			'<div class="wpbl-dx-panel"><div class="wpbl-dx-ph"><div><h3>' + T('Cómo conectarlo en 2 minutos') + '</h3><span>' + T('no necesitas conocimientos técnicos') + '</span></div></div><ol class="wpbl-x-steps">' + steps.map(function (x, i) { return '<li><span>' + (i + 1) + '</span><div><b>' + x[0] + '</b><p>' + x[1] + '</p></div></li>'; }).join('') + '</ol>' +
			'<div class="wpbl-x-tg-preview"><div class="wpbl-x-tg-msg"><b>🚨 ' + T('Ataque en curso en tu web') + '</b><span>' + T('412 peticiones hostiles en 15 minutos (lo normal: 9).') + '</span><span>• <code>185.220.101.34</code> DE · 188</span><span>' + T('El cortafuegos está en modo Protección.') + '</span><small>09:41</small></div></div></div></div>';
	}

	/* ================================================================ AGENCY */
	var ag = { data: null, filter: 'all', q: '', sort: 'risk' };
	S.route('agency', {
		init: function (sec) {
			sec.innerHTML = head('layers', T('Panel de agencia'), T('Controla 5, 50 o 100 webs desde aquí: protección, ataques, modo y piloto automático de cada una, con acciones remotas e informes con tu marca.'),
				'<button class="wpbl-btn" data-agref>' + ic('refresh') + T('Actualizar') + '</button><button class="wpbl-btn primary" data-agadd>' + ic('plus') + T('Conectar una web') + pro() + '</button>') + sample() + '<div data-body><div class="wpbl-skeleton"><i></i><i></i><i></i></div></div>';
			S.on(sec, 'click', '[data-agref]', function (e, b) { S.busy(b, 1); load('hub', { fresh: 1 }).then(function (r) { S.busy(b, 0); ag.data = r; agRender(sec); }).catch(function () { S.busy(b, 0); }); });
			S.on(sec, 'click', '[data-agadd]', function () { if (upsell('hub_add')) return; addModal(sec); });
			S.on(sec, 'click', '[data-agf]', function (e, b) { ag.filter = b.dataset.agf; sec.querySelectorAll('[data-agf]').forEach(function (x) { x.classList.toggle('is-active', x === b); }); agCards(sec); });
			S.on(sec, 'input', '[data-agq]', S.debounce(function (e, t) { ag.q = (t || e.target).value.toLowerCase(); agCards(sec); }, 200));
			S.on(sec, 'change', '[data-agsort]', function (e, t) { ag.sort = t.value; agCards(sec); });
			S.on(sec, 'click', '[data-agact]', function (e, b) { S.upsell("hub_remove"); });
			S.on(sec, 'click', '[data-agcopy]', function () { if (upsell('hub_code')) return; S.copy(ag.data.code); });
			S.on(sec, 'click', '[data-agregen]', function () { S.upsell("hub_regen"); });
			load('hub').then(function (r) { ag.data = r; agRender(sec); }).catch(function () {});
		}
	});
	function siteState(x) {
		if (x.error) return ['off', T('Sin conexión')];
		if (x.level >= 4) return ['attack', T('Ataque en curso')];
		if (x.mode !== 'protect' || x.score < 70 || (x.autopilot && !x.healthy)) return ['risk', T('Necesita atención')];
		return ['ok', T('Protegida')];
	}
	function agRender(sec) {
		var r = ag.data, t = r.totals, body = sec.querySelector('[data-body]');
		var k = function (icn, tone, l, v, s) { return '<div class="wpbl-dx-kpi tone-' + tone + '"><span class="wpbl-dx-kpi-ico">' + ic(icn) + '</span><div><span>' + l + '</span><b>' + v + '</b>' + (s ? '<small>' + s + '</small>' : '') + '</div></div>'; };
		body.innerHTML = '<div class="wpbl-x-ag-hero"><div class="wpbl-x-ag-sum"><b>' + F.num(t.sites) + '</b><span>' + (t.sites === 1 ? T('web en el panel') : T('webs en el panel')) + '</span><div class="wpbl-x-ag-bar"><i class="is-ok" style="flex:' + t.ok + '"></i><i class="is-risk" style="flex:' + t.risk + '"></i><i class="is-off" style="flex:' + t.offline + '"></i></div><div class="wpbl-x-ag-leg"><span class="is-ok">' + F.num(t.ok) + ' ' + T('protegidas') + '</span><span class="is-risk">' + F.num(t.risk) + ' ' + T('con riesgo') + '</span><span class="is-off">' + F.num(t.offline) + ' ' + T('sin conexión') + '</span></div></div>' +
			'<div class="wpbl-dx-hero-kpis">' + k('alert', 'red', T('Ataques en curso'), F.num(t.attack), T('webs con nivel alto ahora')) + k('eye', 'amber', T('En modo monitor'), F.num(t.monitor), T('no bloquean nada')) + k('ban', 'green', T('Peticiones frenadas'), F.compact(t.stopped), T('en 7 días, todas las webs')) + k('zap', 'violet', T('Bloqueos automáticos'), F.compact(t.auto), T('en 7 días')) + '</div></div>' +
			'<div class="wpbl-x-ag-tools"><div class="wpbl-dx-filter">' + [['all', T('Todas'), 'list'], ['attack', T('Ataque en curso'), 'alert'], ['risk', T('Necesitan atención'), 'eye'], ['off', T('Sin conexión'), 'x'], ['ok', T('Protegidas'), 'shieldCheck']].map(function (f) { return '<button class="' + (ag.filter === f[0] ? 'is-active' : '') + '" data-agf="' + f[0] + '">' + ic(f[2]) + f[1] + '</button>'; }).join('') + '</div>' +
			'<div class="wpbl-row wpbl-gap-s"><div class="wpbl-search">' + ic('search') + '<input class="wpbl-input" data-agq placeholder="' + esc(T('Buscar web o etiqueta…')) + '" value="' + esc(ag.q) + '"></div><select class="wpbl-select" data-agsort><option value="risk">' + T('Primero las que necesitan atención') + '</option><option value="attacks">' + T('Más ataques') + '</option><option value="name">' + T('Nombre') + '</option></select></div></div>' +
			'<div class="wpbl-x-ag-grid" data-agcards></div>' +
			'<div class="wpbl-grid wpbl-g2 wpbl-mt">' + panel(T('Conectar esta web a un panel de agencia'), T('pega este código en el panel de tu agencia (Bots Lab Pro → Agencia → Conectar una web)'),
				'<div class="wpbl-x-code"><input class="wpbl-input mono" readonly value="' + esc(r.code) + '"><button class="wpbl-btn" data-agcopy>' + ic('copy') + T('Copiar') + '</button></div><p class="wpbl-help">' + ic('lock') + ' ' + T('El código contiene una clave secreta: las peticiones van firmadas y la clave nunca viaja. Si lo compartiste por error, genera uno nuevo.') + '</p><div class="wpbl-row wpbl-gap-s"><button class="wpbl-btn sm" data-agregen>' + ic('refresh') + T('Generar código nuevo') + pro() + '</button>' + (r.seen ? '<span class="wpbl-help">' + T('Último contacto del panel') + ': ' + F.ago(r.seen) + '</span>' : '') + '</div>') +
			panel(T('Cómo funciona'), r.multisite ? T('red multisitio detectada: sus webs aparecen solas') : '', '<ol class="wpbl-x-steps"><li><span>1</span><div><b>' + T('Instala Bots Lab Pro en cada web') + '</b><p>' + T('Cada web conserva su propia protección: si el panel se cae, ninguna deja de estar protegida.') + '</p></div></li><li><span>2</span><div><b>' + T('Copia su código de conexión') + '</b><p>' + T('En la pestaña Agencia de esa web.') + '</p></div></li><li><span>3</span><div><b>' + T('Pégalo aquí') + '</b><p>' + T('Verás su estado y podrás activar la protección, el piloto automático o enviar su informe desde este panel.') + '</p></div></li></ol>') + '</div>';
		var sel = body.querySelector('[data-agsort]'); if (sel) sel.value = ag.sort;
		agCards(sec);
	}
	function agCards(sec) {
		var box = sec.querySelector('[data-agcards]');
		if (!box) return;
		var rows = ag.data.rows.filter(function (x) {
			var st = siteState(x)[0];
			if (ag.filter !== 'all' && st !== ag.filter) return false;
			if (ag.q && ((x.label || x.name || '') + ' ' + (x.site_url || x.url || '') + ' ' + (x.tags || '')).toLowerCase().indexOf(ag.q) < 0) return false;
			return true;
		});
		var ord = { attack: 0, risk: 1, off: 2, ok: 3 };
		rows.sort(function (a, b) {
			if (ag.sort === 'name') return String(a.label || a.name).localeCompare(String(b.label || b.name));
			if (ag.sort === 'attacks') return ((b.week && b.week.attacks.cur) || 0) - ((a.week && a.week.attacks.cur) || 0);
			return ord[siteState(a)[0]] - ord[siteState(b)[0]] || (a.score || 0) - (b.score || 0);
		});
		if (!rows.length) { box.innerHTML = '<div class="wpbl-dx-empty">' + ic('layers') + '<h3>' + T('Ninguna web con este filtro') + '</h3><p>' + T('Conecta tus webs con su código para verlas aquí.') + '</p></div>'; return; }
		box.innerHTML = rows.map(function (x) {
			var st = siteState(x), name = x.label || x.name || x.site_url, url = x.site_url || x.url || '';
			var host = String(url).replace(/^https?:\/\//, '').replace(/\/$/, '');
			var monoTxt = String(name || '?').replace(/[^A-Za-z0-9]/g, '').slice(0, 2).toUpperCase() || 'W';
			var head = '<div class="wpbl-x-site-h"><span class="wpbl-x-site-mono">' + esc(monoTxt) + '</span><div><b title="' + esc(name) + '">' + esc(name) + (x.self ? ' <span class="wpbl-badge accent">' + T('Esta web') + '</span>' : '') + (x.network ? ' <span class="wpbl-badge outline">' + T('Red') + '</span>' : '') + '</b><small>' + esc(host) + '</small></div><span class="wpbl-x-site-st is-' + st[0] + '"><i></i>' + st[1] + '</span></div>';
			if (x.error) {
				return '<article class="wpbl-x-site is-off">' + head + '<div class="wpbl-x-site-err">' + ic('alert') + '<p>' + esc(x.error) + '</p></div><footer><button class="wpbl-btn sm" data-agref>' + ic('refresh') + T('Reintentar') + '</button>' + (x.self || x.network ? '' : '<button class="wpbl-btn sm ghost danger" data-agact="remove" data-id="' + esc(x.id) + '">' + ic('trash') + '</button>') + '</footer></article>';
			}
			var lv = LVL[x.level] || LVL[1], wk = x.week, max = Math.max.apply(null, (x.spark || []).concat([1]));
			var scCol = x.score >= 80 ? '#16a34a' : x.score >= 50 ? '#f59e0b' : '#dc2626';
			return '<article class="wpbl-x-site is-' + st[0] + '">' + head +
				'<div class="wpbl-x-site-m"><div class="wpbl-x-site-score">' + ring(x.score, 70, scCol, x.score) + '<small>' + T('protección') + '</small></div><div class="wpbl-x-site-pills"><span class="' + (x.mode === 'protect' ? 'is-ok' : 'is-warn') + '">' + ic(x.mode === 'protect' ? 'shieldCheck' : 'eye') + esc(MODE[x.mode] || x.mode) + '</span><span class="' + (x.autopilot ? (x.healthy ? 'is-ok' : 'is-warn') : '') + '">' + ic('zap') + (x.autopilot ? T('Piloto automático') : T('Sin piloto')) + '</span><span style="--c:' + lv[1] + '" class="is-lv">' + ic('activity') + T('Nivel') + ' ' + x.level + ' · ' + esc(lv[0]) + '</span>' + (x.unlisted ? '<span class="is-warn">' + ic('alert') + F.num(x.unlisted) + ' ' + T('sin bloquear') + '</span>' : '') + (x.woo ? '<span>' + ic('cart') + 'WooCommerce</span>' : '') + '</div></div>' +
				'<div class="wpbl-x-site-k"><div><b>' + F.compact(wk.requests.cur) + '</b><span>' + T('peticiones 7 d') + '</span>' + deltaTxt(wk.requests, false) + '</div><div><b>' + F.compact(wk.attacks.cur) + '</b><span>' + T('ataques') + '</span>' + deltaTxt(wk.attacks, true) + '</div><div><b>' + F.compact(wk.stopped.cur) + '</b><span>' + T('frenadas') + '</span>' + deltaTxt(wk.stopped, false) + '</div><div><b>' + F.compact(wk.auto.cur) + '</b><span>' + T('auto') + '</span>' + deltaTxt(wk.auto, false) + '</div></div>' +
				'<div class="wpbl-x-site-spark" title="' + esc(T('Tráfico hostil, últimas 24 horas')) + '">' + (x.spark || []).map(function (v) { return '<i style="height:' + Math.max(3, v / max * 100) + '%"></i>'; }).join('') + '</div>' +
				(x.tags ? '<div class="wpbl-x-site-tags">' + String(x.tags).split(',').map(function (t) { return t.trim() ? '<span>' + esc(t.trim()) + '</span>' : ''; }).join('') + '</div>' : '') +
				'<footer><a class="wpbl-btn sm primary" href="' + esc(x.admin || '#') + '" target="_blank" rel="noopener">' + ic('ext') + T('Abrir panel') + '</a>' +
				(x.self || x.network ? '<span class="wpbl-help">' + T('v') + esc(x.version) + ' · WP ' + esc(x.wp) + '</span>' : '<div class="wpbl-x-site-acts">' + (x.mode !== 'protect' ? '<button class="wpbl-btn sm grad" data-agact="protect" data-id="' + esc(x.id) + '" title="' + esc(T('Activa el modo Protección en esa web')) + '">' + lockIc('shield') + T('Proteger') + '</button>' : '') +
				'<button class="wpbl-btn sm" data-agact="' + (x.autopilot ? 'autopilot_off' : 'autopilot_on') + '" data-id="' + esc(x.id) + '" title="' + esc(x.autopilot ? T('Desactiva el piloto automático en esa web') : T('Activa el piloto automático en esa web')) + '">' + lockIc('zap') + (x.autopilot ? T('Piloto off') : T('Piloto on')) + '</button>' +
				'<button class="wpbl-btn sm icon" data-agact="report" data-id="' + esc(x.id) + '" title="' + esc(T('Envía ahora su informe PDF a sus destinatarios')) + '">' + lockIc('mail') + '</button><button class="wpbl-btn sm icon" data-agact="edit" data-id="' + esc(x.id) + '" title="' + esc(T('Nombre y etiquetas')) + '">' + lockIc('edit') + '</button><button class="wpbl-btn sm icon ghost" data-agact="remove" data-id="' + esc(x.id) + '" title="' + esc(T('Quitar del panel')) + '">' + lockIc('trash') + '</button></div>') + '</footer></article>';
		}).join('');
	}
	function addModal(sec) {
		var m = S.modal({ title: T('Conectar una web'), body: '<p class="wpbl-muted" style="margin-top:0">' + T('En la web que quieres conectar ve a Bots Lab Pro → Agencia, copia su código de conexión y pégalo aquí.') + '</p>' + field(T('Código de conexión'), '<textarea class="wpbl-textarea mono" rows="3" data-code placeholder="BSH1.…"></textarea>') + field(T('Nombre (opcional)'), '<input class="wpbl-input" data-name placeholder="' + esc(T('Tienda de Juan')) + '">'), foot: '<button class="wpbl-btn" data-close>' + T('Cancelar') + '</button><button class="wpbl-btn primary" data-ok>' + ic('link') + T('Conectar') + '</button>' });
		m.el.querySelector('[data-ok]').onclick = function (e) {
			var b = e.currentTarget; S.busy(b, 1);
			S.upsell("hub_add");
		};
		setTimeout(function () { m.el.querySelector('[data-code]').focus(); }, 60);
	}
	function editModal(sec, id) {
		var x = ag.data.rows.filter(function (r) { return r.id === id; })[0] || {};
		var m = S.modal({ title: T('Editar web'), size: 'sm', body: field(T('Nombre'), '<input class="wpbl-input" data-name value="' + esc(x.label || x.name || '') + '">') + field(T('Etiquetas'), '<input class="wpbl-input" data-tags value="' + esc(x.tags || '') + '" placeholder="' + esc(T('cliente premium, tienda')) + '">', T('Separadas por comas, para filtrar.')), foot: '<button class="wpbl-btn" data-close>' + T('Cancelar') + '</button><button class="wpbl-btn primary" data-ok>' + T('Guardar') + '</button>' });
		m.el.querySelector('[data-ok]').onclick = function () { S.upsell("hub_rename"); };
	}

	/* ================================================================ SETTINGS: early protection, server rules, privacy */
	S.hook('settings:init', function (sec, box) {
		box.innerHTML = '<h3 class="wpbl-section-title wpbl-mt">' + ic('shield') + T('Protección avanzada y privacidad') + ' <small>' + T('carga temprana, reglas para tu servidor y herramientas RGPD') + '</small></h3>' + sample() + '<div class="wpbl-grid wpbl-g2"><div data-early></div><div data-srules></div></div><div data-priv class="wpbl-mt"></div>';
		earlyLoad(box); srulesLoad(box); privLoad(box);
		if (FREE) S.on(box, 'focusin', 'input:not([data-srfmt]), textarea, select', function (e, t) { if (!t.readOnly) { t.blur(); upsell('privacy_save'); } });
	});
	function earlyLoad(box) { load('early').then(function (r) { earlyRender(box, r); }).catch(function () {}); }
	function earlyRender(box, r) {
		var el = box.querySelector('[data-early]');
		var st = r.on ? (r.active ? ['ok', T('Activa')] : ['warn', r.mode !== 'protect' ? T('En espera: modo Protección desactivado') : T('Instalada')]) : ['outline', T('Desactivada')];
		el.innerHTML = panel(T('Protección temprana') + pro(), T('bloquea tu lista negra antes de que se carguen los plugins normales y el tema'),
			'<div class="wpbl-x-early"><div class="wpbl-x-early-flow"><span class="is-on">' + ic('globe') + T('Petición') + '</span><i></i><span class="' + (r.on ? 'is-hit' : '') + '">' + ic('zap') + T('Bots Lab Pro temprano') + '</span><i></i><span>' + ic('layers') + T('Plugins y tema') + '</span><i></i><span>' + ic('file') + T('Página') + '</span></div>' +
			'<p class="wpbl-help">' + T('Available in Bots Lab Pro.') + '</p>' +
			'<div class="wpbl-x-early-k"><div><span>' + T('Estado') + '</span><b><span class="wpbl-badge ' + st[0] + '">' + esc(st[1]) + '</span></b></div><div><span>' + T('IPs') + '</span><b>' + F.num(r.ips) + '</b></div><div><span>' + T('Rangos') + '</span><b>' + F.num(r.ranges) + '</b></div><div><span>' + T('Permitidas') + '</span><b>' + F.num(r.allow) + '</b></div></div>' +
			(r.generated ? '<p class="wpbl-help">' + T('Lista actualizada') + ' ' + F.ago(r.generated) + ' · <code>' + esc(r.mu_path) + '</code></p>' : '') +
			(r.error ? H.callout('warning', T('La lista temprana no se pudo actualizar'), esc(r.error)) : '') +
			(!r.writable ? H.callout('warning', T('Sin permisos de escritura'), T('Disponible en el plugin Pro independiente.')) : '') +
			'<ul class="wpbl-x-ticks"><li>' + ic('check') + T('Nunca bloquea a usuarios conectados ni a las IPs de administradores.') + '</li><li>' + ic('check') + T('Disponible en el plugin Pro independiente.') + '</li><li>' + ic('check') + T('Disponible en el plugin Pro independiente.') + '</li></ul>' +
			'<div class="wpbl-row wpbl-mt">' + ('<a class="wpbl-btn grad" href="' + esc(D.free.url) + '" target="_blank" rel="noopener noreferrer">' + ic('zap') + T('Protección temprana') + pro() + '</a>') + '<span class="wpbl-help">' + T('Opcional. Desactivada por defecto.') + '</span></div></div>');

	}
	var sr = { fmt: 'nginx', temp: 0, rules: 1, data: null };
	function srulesLoad(box) { load('server_rules', { temp: sr.temp, rules: sr.rules }).then(function (r) { sr.data = r; srulesRender(box); }).catch(function () {}); }
	function srulesRender(box) {
		var el = box.querySelector('[data-srules]'), r = sr.data, f = r.formats[sr.fmt], c = r.counts;
		el.innerHTML = panel(T('Reglas para tu servidor o CDN') + pro(), T('tu lista negra y tus reglas simples, listas para Nginx, Apache o Cloudflare'),
			'<div class="wpbl-x-srtabs">' + Object.keys(r.formats).map(function (k) { return '<button class="' + (k === sr.fmt ? 'is-active' : '') + '" data-srfmt="' + k + '">' + esc(r.formats[k].label) + '</button>'; }).join('') + '</div>' +
			'<div class="wpbl-x-chips"><span>' + ic('globe') + F.num(c.ips) + ' ' + T('IPs y rangos') + '</span><span>' + ic('bot') + F.num(c.ua) + ' ' + T('user-agents') + '</span><span>' + ic('route') + F.num(c.paths) + ' ' + T('rutas') + '</span>' + (c.countries ? '<span>' + ic('flag') + F.num(c.countries) + ' ' + T('países') + '</span>' : '') + (c.skipped ? '<span class="is-muted" title="' + esc(T('Reglas con condiciones que solo puede evaluar WordPress (riesgo, verificación DNS, comportamiento…)')) + '">' + F.num(c.skipped) + ' ' + T('solo en WordPress') + '</span>' : '') + '</div>' +
			'<pre class="wpbl-x-code-pre">' + esc(f.text) + '</pre>' +
			'<div class="wpbl-row wpbl-gap-s"><button class="wpbl-btn sm" data-srcopy>' + ic('copy') + T('Copiar') + pro() + '</button><a class="wpbl-btn sm primary" data-srdown href="' + (D.free.url) + '">' + ic('download') + esc(f.file) + pro() + '</a>' +
			'<label class="wpbl-x-chk"><input type="checkbox" data-srtemp' + (sr.temp ? ' checked' : '') + '>' + T('Incluir bloqueos temporales') + '</label><label class="wpbl-x-chk"><input type="checkbox" data-srrules' + (sr.rules ? ' checked' : '') + '>' + T('Incluir reglas simples') + '</label></div>' +
			'<p class="wpbl-help">' + T('Así los bots se frenan también en las páginas servidas desde caché, antes de llegar a PHP. Nunca incluye IPs permitidas ni buscadores verificados.') + '</p>');
		if (!el._b) { el._b = 1; S.on(el, 'click', '[data-srfmt]', function (e, b) { sr.fmt = b.dataset.srfmt; srulesRender(box); }); }
		el.querySelector('[data-srcopy]').onclick = function () { if (upsell('server_rules')) return; S.copy(f.text); };
		el.querySelector('[data-srdown]').onclick = function (e) { if (FREE) { e.preventDefault(); upsell('server_rules'); } };
		el.querySelector('[data-srtemp]').onchange = function (e) { if (FREE) { e.target.checked = !e.target.checked; upsell('server_rules'); return; } sr.temp = e.target.checked ? 1 : 0; srulesLoad(box); };
		el.querySelector('[data-srrules]').onchange = function (e) { if (FREE) { e.target.checked = !e.target.checked; upsell('server_rules'); return; } sr.rules = e.target.checked ? 1 : 0; srulesLoad(box); };
	}
	function privLoad(box) { load('privacy').then(function (r) { privRender(box, r); }).catch(function () {}); }
	function privRender(box, r) {
		var el = box.querySelector('[data-priv]'), s = r.settings, rt = r.retention;
		var num = function (name, val, min, max) { return '<input class="wpbl-input" type="number" name="' + name + '" min="' + min + '" max="' + max + '" value="' + esc(val) + '">'; };
		el.innerHTML = '<div class="wpbl-grid wpbl-g-3-2">' + panel(T('Privacidad y RGPD') + pro(), T('anonimización, conservación por tipo de dato y derechos de los usuarios'),
			'<div data-pform><div class="wpbl-x-mini-h">' + T('Anonimizar las IPs') + '</div>' + H.seg('panon', [['off', T('No')], ['humans', T('Visitantes legítimos')], ['all', T('Todos menos amenazas')]], s.anon) +
			'<div class="wpbl-form wpbl-form-2 wpbl-mt">' + field(T('Anonimizar pasados (días)'), num('anon_days', s.anon_days, 0, 365), T('Se borra el último bloque de la IP (x.x.x.0). Las IPs de atacantes se conservan para tu seguridad (interés legítimo).')) + '<div></div></div>' +
			'<div class="wpbl-x-mini-h wpbl-mt">' + T('Cuánto tiempo se guarda cada dato') + '</div><div class="wpbl-x-ret">' +
			[['retention_legit', rt.retention_legit, T('Tráfico normal'), 1, 365], ['retention_requests', rt.retention_requests, T('Amenazas y bloqueos'), 1, 365], ['retention_visitors', rt.retention_visitors, T('Perfiles de visitante'), 7, 730], ['auto_days', s.auto_days, T('Decisiones automáticas'), 7, 730], ['fraud_days', s.fraud_days, T('Fraude en la tienda'), 7, 730], ['logs_days', s.logs_days, T('Logs analizados'), 1, 365]].map(function (x) { return '<label><span>' + x[2] + '</span>' + num(x[0], x[1], x[3], x[4]) + '<em>' + T('días') + '</em></label>'; }).join('') + '</div>' +
			'<div class="wpbl-row wpbl-mt"><button class="wpbl-btn primary" data-psave>' + ic('check') + T('Guardar privacidad') + pro() + '</button></div></div>') +
			panel(T('Datos de una persona'), T('acceso y supresión (arts. 15 y 17 del RGPD)'),
				'<div class="wpbl-x-code"><input class="wpbl-input mono" data-pip placeholder="203.0.113.7"><button class="wpbl-btn" data-pfind>' + ic('search') + T('Buscar') + '</button></div><div data-pres></div>' +
				'<p class="wpbl-help wpbl-mt">' + T('Desde Herramientas → Exportar / Borrar datos personales de WordPress, Bots Lab Pro entrega y borra lo vinculado a la persona (controles antifraude de sus pedidos) e indica las IPs de sus pedidos y comentarios con cuántos registros técnicos tienen. Esos registros no se atribuyen ni se borran solos, porque la IP puede ser compartida: revísalos aquí.') + '</p>') + '</div>' +
			'<div class="wpbl-grid wpbl-g2 wpbl-mt">' + panel(T('Terceros que reciben datos'), T('para tu registro de actividades de tratamiento'),
				'<div class="wpbl-x-tp">' + r.transfers.map(function (x) { return '<div class="' + (x.on ? 'is-on' : '') + '"><span class="wpbl-x-tp-dot"></span><div><b>' + esc(x.name) + '</b><small>' + esc(x.what) + '</small></div><span class="wpbl-badge ' + (x.on ? (x.personal ? 'warn' : 'ok') : 'outline') + '">' + (x.on ? (x.personal ? T('Datos personales') : T('Sin datos personales')) : esc(x.when)) + '</span></div>'; }).join('') + '</div>') +
			panel(T('Texto para tu política de privacidad'), T('adáptalo y añádelo a tu página de privacidad'), '<div class="wpbl-x-policy">' + r.policy + '</div><div class="wpbl-row wpbl-gap-s wpbl-mt"><button class="wpbl-btn sm" data-pcopy>' + ic('copy') + T('Copiar texto') + '</button><a class="wpbl-btn sm" href="' + esc(r.policy_url) + '" target="_blank" rel="noopener">' + ic('ext') + T('Guía de privacidad de WordPress') + '</a></div>') + '</div>';
		if (!el._pb) { el._pb = 1; if (FREE) S.on(el, 'click', '[data-seg="panon"] button', function () { upsell('privacy_save'); }); else S.bindSeg(el, 'panon', function () {}); }
		el.querySelector('[data-psave]').onclick = function (e) {
			var b = e.currentTarget, s2 = form(el.querySelector('[data-pform]')); s2.anon = S.segValue(el, 'panon') || 'off';
			S.busy(b, 1);
			S.upsell("privacy_save");
		};
		el.querySelector('[data-pcopy]').onclick = function () { var tmp = d.createElement('div'); tmp.innerHTML = r.policy; S.copy(tmp.textContent.trim()); };
		el.querySelector('[data-pfind]').onclick = function (e) {
			var b = e.currentTarget, ip = el.querySelector('[data-pip]').value.trim(); if (!ip) return;
			if (upsell('privacy_find')) return;
			S.busy(b, 1);
			S.upsell("privacy_find");
		};
	}

	/* ================================================================ DIAGNOSTICS: self-test + simulator */
	S.hook('diagnostics:init', function (sec, box) {
		box.innerHTML = '<h3 class="wpbl-section-title wpbl-mt">' + ic('check') + T('Pruebas y compatibilidad') + ' <small>' + T('comprueba cada pieza en directo y simula cualquier petición') + '</small></h3>' + sample() + '<div data-stest></div><div data-sim class="wpbl-mt"></div>';
		testLoad(box);
		simRender(box);
	});
	function testLoad(box, b) {
		var el = box.querySelector('[data-stest]');
		if (!el.innerHTML) el.innerHTML = '<div class="wpbl-skeleton"><i></i><i></i></div>';
		load('selftest').then(function (r) { if (b) S.busy(b, 0); testRender(box, r); }).catch(function () { if (b) S.busy(b, 0); });
	}
	function testRender(box, r) {
		var el = box.querySelector('[data-stest]');
		var G = { platform: [T('Plataforma'), 'cpu'], data: [T('Base de datos'), 'db'], engine: [T('Motor de protección'), 'shield'], tasks: [T('Tareas programadas'), 'clock'], network: [T('Red'), 'net'], files: [T('Archivos'), 'file'], compat: [T('Compatibilidad'), 'layers'], shop: [T('Tienda'), 'cart'] };
		var cnt = { ok: 0, info: 0, warning: 0, critical: 0 };
		r.checks.forEach(function (c) { cnt[c.level] = (cnt[c.level] || 0) + 1; });
		var col = r.score >= 85 ? '#16a34a' : r.score >= 60 ? '#f59e0b' : '#dc2626';
		el.innerHTML = '<div class="wpbl-x-test-h"><div class="wpbl-x-test-score">' + ring(r.score, 96, col, r.score) + '</div><div class="wpbl-x-test-m"><b>' + (r.score >= 85 ? T('Todo funciona como debe') : r.score >= 60 ? T('Funciona, con detalles que mejorar') : T('Hay problemas que resolver')) + '</b><p>' + F.num(r.checks.length) + ' ' + T('comprobaciones en') + ' ' + F.num(r.ms) + ' ms · ' + F.dt(r.t) + '</p><div class="wpbl-x-chips"><span class="is-ok">' + ic('check') + F.num(cnt.ok) + ' ' + T('correctas') + '</span><span>' + ic('info') + F.num(cnt.info) + ' ' + T('informativas') + '</span><span class="is-warn">' + ic('alert') + F.num(cnt.warning) + ' ' + T('avisos') + '</span><span class="is-crit">' + ic('x') + F.num(cnt.critical) + ' ' + T('críticas') + '</span></div></div><button class="wpbl-btn" data-strun>' + ic('play') + T('Repetir pruebas') + '</button></div>' +
			'<div class="wpbl-x-test-g">' + Object.keys(G).map(function (g) {
				var list = r.checks.filter(function (c) { return c.group === g; });
				if (!list.length) return '';
				return '<div class="wpbl-x-test-col"><div class="wpbl-x-mini-h">' + ic(G[g][1]) + G[g][0] + '</div>' + list.map(function (c) { return '<div class="wpbl-x-test-i is-' + c.level + '"><span class="wpbl-x-test-ico">' + ic({ ok: 'check', info: 'info', warning: 'alert', critical: 'x' }[c.level]) + '</span><div><b>' + esc(c.title) + '</b><p>' + esc(c.text) + '</p>' + (c.fix ? '<p class="wpbl-x-fix">' + ic('zap') + esc(c.fix) + '</p>' : '') + '</div></div>'; }).join('') + '</div>';
			}).join('') + '</div>';
		el.querySelector('[data-strun]').onclick = function (e) { var b = e.currentTarget; S.busy(b, 1); testLoad(box, b); };
	}
	var UAS = [
		['chrome', T('Navegador real (Chrome)'), 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36'],
		['googlebot', 'Googlebot', 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'],
		['gptbot', 'GPTBot', 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; GPTBot/1.2; +https://openai.com/gptbot'],
		['claude', 'ClaudeBot', 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; ClaudeBot/1.0; +claudebot@anthropic.com)'],
		['ahrefs', 'AhrefsBot', 'Mozilla/5.0 (compatible; AhrefsBot/7.0; +http://ahrefs.com/robot/)'],
		['sqlmap', 'sqlmap', 'sqlmap/1.8#stable (https://sqlmap.org)'],
		['curl', 'curl', 'curl/8.5.0'],
		['python', 'Python requests', 'python-requests/2.32.3'],
		['empty', T('Sin user-agent'), '']
	];
	function simRender(box) {
		var el = box.querySelector('[data-sim]');
		el.innerHTML = '<div class="wpbl-grid wpbl-g-1-2">' + panel(T('Simulador de peticiones'), T('qué haría Bots Lab Pro con una visita, sin enviarla'),
			'<div data-simf>' + field(T('URL'), '<input class="wpbl-input mono" name="url" value="/wp-login.php">') +
			field(T('Quién la hace'), '<select class="wpbl-select" data-uapreset>' + UAS.map(function (u) { return '<option value="' + u[0] + '">' + esc(u[1]) + '</option>'; }).join('') + '</select>') +
			field(T('User-agent'), '<textarea class="wpbl-textarea mono" rows="2" name="ua">' + esc(UAS[0][2]) + '</textarea>') +
			'<div class="wpbl-form wpbl-form-2">' + field('IP', '<input class="wpbl-input mono" name="ip" value="203.0.113.10">') + field(T('Método'), '<select class="wpbl-select" name="method"><option>GET</option><option>POST</option><option>HEAD</option><option>PUT</option><option>DELETE</option></select>') + '</div>' +
			'<div class="wpbl-form wpbl-form-2">' + field(T('País (ISO)'), '<input class="wpbl-input" name="country" maxlength="2" placeholder="ES">') + field(T('Verificación DNS'), '<select class="wpbl-select" name="verified"><option value="auto">' + T('Según el user-agent') + '</option><option value="verified">' + T('Verificado') + '</option><option value="fake">' + T('Falso') + '</option></select>') + '</div>' +
			'<div class="wpbl-x-simtg"><label class="wpbl-x-chk"><input type="checkbox" name="logged">' + T('Usuario conectado') + '</label><label class="wpbl-x-chk"><input type="checkbox" name="js" checked>' + T('Ejecuta JavaScript') + '</label><label class="wpbl-x-chk"><input type="checkbox" name="datacenter">' + T('IP de datacenter') + '</label></div>' +
			'<div class="wpbl-row wpbl-mt"><button class="wpbl-btn primary" data-simrun>' + ic('play') + T('Simular') + '</button></div></div>') +
			'<div data-simres>' + panel(T('Resultado'), T('elige un caso y pulsa «Simular»'), '<div class="wpbl-x-simcases">' + [['/wp-login.php', 'python', 'POST', T('Fuerza bruta con un script')], ['/.env', 'sqlmap', 'GET', T('Escáner buscando secretos')], ['/', 'googlebot', 'GET', T('Googlebot real')], ['/', 'googlebot', 'GET', T('Googlebot falso'), 'fake'], ['/blog/', 'gptbot', 'GET', T('Rastreador de IA')], ['/tienda/?orderby=price&min_price=1', 'curl', 'GET', T('Scraper de precios')]].map(function (c, i) { return '<button class="wpbl-x-case" data-case="' + i + '">' + ic('play2') + '<span><b>' + c[3] + '</b><small>' + esc(c[2] + ' ' + c[0]) + '</small></span></button>'; }).join('') + '</div>') + '</div></div>';
		var CASES = [['/wp-login.php', 'python', 'POST'], ['/.env', 'sqlmap', 'GET'], ['/', 'googlebot', 'GET'], ['/', 'googlebot', 'GET', 'fake'], ['/blog/', 'gptbot', 'GET'], ['/tienda/?orderby=price&min_price=1', 'curl', 'GET']];
		var f = el.querySelector('[data-simf]');
		var setUA = function (k) { var u = UAS.filter(function (x) { return x[0] === k; })[0]; if (u) f.querySelector('[name="ua"]').value = u[2]; };
		el.querySelector('[data-uapreset]').onchange = function (e) { setUA(e.target.value); };
		S.on(el, 'click', '[data-case]', function (e, b) {
			var c = CASES[+b.dataset.case];
			f.querySelector('[name="url"]').value = c[0]; f.querySelector('[data-uapreset]').value = c[1]; setUA(c[1]); f.querySelector('[name="method"]').value = c[2]; f.querySelector('[name="verified"]').value = c[3] || 'auto';
			f.querySelector('[name="js"]').checked = c[1] === 'chrome';
			el.querySelector('[data-simrun]').click();
		});
		el.querySelector('[data-simrun]').onclick = function (e) {
			var b = e.currentTarget, req = form(f);
			S.busy(b, 1);
			load('simulate', { req: req }).then(function (r) { S.busy(b, 0); simResult(el, r); }).catch(function () { S.busy(b, 0); });
		};
	}
	function simResult(el, r) {
		var A = { allow: [T('Permitida'), 'ok', 'check'], block: [T('Bloqueada (403)'), 'crit', 'ban'], ban: [T('Bloqueada y baneada'), 'crit', 'ban'], challenge: [T('Desafío JavaScript'), 'warn', 'shield'], throttle: [T('Frenada (429)'), 'warn', 'clock'], log: [T('Solo registrada'), 'info', 'eye'], passed: [T('Desafío superado'), 'ok', 'check'] };
		var a = A[r.final.action] || A.allow, cx = r.context || {};
		var R = { info: 'info', pass: 'ok', allow: 'ok', match: 'warn', stop: 'info', block: 'crit', ban: 'crit', challenge: 'warn', throttle: 'warn' };
		el.querySelector('[data-simres]').innerHTML = panel(T('Resultado'), T('con tus reglas y listas actuales'),
			'<div class="wpbl-x-verdict is-' + a[1] + '">' + ic(a[2]) + '<div><b>' + esc(a[0]) + '</b><small>' + (r.final.name ? esc(r.final.name) : '') + (r.final.action !== 'allow' && !r.enforced ? ' · ' + T('en modo monitor solo se registraría') : '') + '</small></div></div>' +
			'<div class="wpbl-x-chips wpbl-mt"><span>' + H.cat(cx.category) + '</span>' + (cx.bot_name ? '<span>' + ic('bot') + esc(cx.bot_name) + '</span>' : '') + '<span>' + ic('gauge') + T('Riesgo') + ' ' + F.num(cx.risk) + '</span>' + (cx.verified && cx.verified !== 'na' ? '<span>' + ic('shieldCheck') + esc(cx.verified) + '</span>' : '') + (cx.flags && cx.flags.length ? '<span>' + H.flags(cx.flags, 3) + '</span>' : '') + '</div>' +
			'<ol class="wpbl-x-trace">' + r.steps.map(function (s) { return '<li class="is-' + (R[s.result] || 'info') + '"><i></i><span>' + esc(s.text) + '</span></li>'; }).join('') + '</ol>');
	}

	/* ================================================================ THREATS: autopilot decision history */
	var ah = { source: '', q: '', data: null };
	S.hook('threats:render', function (b) {
		var box = b.querySelector('[data-aphist]');
		if (!box) return;
		box.innerHTML = '<div class="wpbl-skeleton"><i></i></div>';
		ahLoad(box);
	});
	function ahLoad(box) { load('auto_history', { source: ah.source, q: ah.q }).then(function (r) { ah.data = r; ahRender(box); }).catch(function () { box.innerHTML = ''; }); }
	function ahRender(box) {
		var r = ah.data, SRC = { instant: [T('Al momento'), 'zap', '#7c3aed'], sweep: [T('Revisión periódica'), 'refresh', '#2563eb'], range: [T('Red completa'), 'globe', '#dc2626'], other: [T('Otro'), 'shield', '#64748b'] };
		var dk = Object.keys(r.days || {});
		var h = '<h3 class="wpbl-section-title">' + ic('history') + T('Historial de decisiones del piloto automático') + pro() + ' <small>' + T('qué bloqueó, cuándo, por qué y con qué pruebas') + '</small></h3>' +
			'<div class="wpbl-grid wpbl-g-1-2"><div class="wpbl-dx-panel"><div class="wpbl-x-ah-k"><div><b>' + F.num(r.total) + '</b><span>' + T('decisiones') + '</span></div><div><b>' + F.num(r.undone) + '</b><span>' + T('deshechas') + '</span></div><div><b>' + F.num(r.threshold) + '</b><span>' + T('umbral de riesgo') + '</span></div></div>' +
			'<div class="wpbl-x-ah-src">' + Object.keys(SRC).map(function (k) { return r.by[k] ? '<div style="--c:' + SRC[k][2] + '"><span>' + ic(SRC[k][1]) + SRC[k][0] + '</span><b>' + F.num(r.by[k]) + '</b></div>' : ''; }).join('') + '</div><div data-ahchart></div></div>' +
			'<div class="wpbl-dx-panel flush"><div class="wpbl-x-ah-tools"><div class="wpbl-dx-filter">' + [['', T('Todas')], ['instant', T('Al momento')], ['sweep', T('Revisión')], ['range', T('Redes')]].map(function (f) { return '<button class="' + (ah.source === f[0] ? 'is-active' : '') + '" data-ahsrc="' + f[0] + '">' + f[1] + '</button>'; }).join('') + '</div><div class="wpbl-search">' + ic('search') + '<input class="wpbl-input" data-ahq placeholder="' + esc(T('IP, nombre, país, ruta…')) + '" value="' + esc(ah.q) + '"></div><button class="wpbl-btn sm" data-ahundo hidden>' + ic('refresh') + T('Deshacer seleccionadas') + '</button></div>' +
			(r.rows.length ? '<div class="wpbl-x-ah-list">' + r.rows.slice(0, 120).map(function (e) {
				var src = SRC[e.source || (e.range ? 'range' : 'other')] || SRC.other;
				return '<div class="wpbl-x-ah-i' + (e.undone ? ' is-undone' : '') + '"><label class="wpbl-x-ah-chk">' + (e.active && !e.undone ? '<input type="checkbox" data-ahsel="' + esc(e.ip) + '">' : '') + '</label><span class="wpbl-x-ah-ico" style="--c:' + src[2] + '" title="' + esc(src[0]) + '">' + ic(src[1]) + '</span>' +
					'<div class="wpbl-x-ah-m"><div class="wpbl-x-ah-t"><b>' + esc(e.name || e.ip) + '</b><span class="wpbl-flag">' + F.flag(e.country) + '</span><code>' + esc(e.ip) + '</code>' + (e.range ? '<span class="wpbl-badge crit">' + F.num(e.ips) + ' IPs</span>' : '') + (e.fake ? '<span class="wpbl-badge crit">' + T('Falso buscador') + '</span>' : '') + '</div>' +
					'<div class="wpbl-x-ah-why">' + (e.why && e.why.length ? e.why.slice(0, 4).map(function (y) { return '<span>' + esc(y.label) + ' <b>+' + y.weight + '</b></span>'; }).join('') : '<span>' + T('Riesgo') + ' ' + F.num(e.risk) + '</span>') + (e.path ? '<code title="' + esc(e.path) + '">' + esc(e.path) + '</code>' : '') + '</div></div>' +
					'<div class="wpbl-x-ah-s"><span class="wpbl-x-ah-risk">' + F.num(e.risk) + '</span><small>' + F.dt(e.t) + '</small><small>' + (e.minutes ? T('durante') + ' ' + F.dur(e.minutes * 60) : T('indefinido')) + '</small>' + (e.undone ? '<span class="wpbl-badge outline">' + T('Deshecho') + '</span>' : e.active ? '<button class="wpbl-btn xs" data-ahone="' + esc(e.ip) + '">' + T('Deshacer') + pro() + '</button>' : '<span class="wpbl-badge outline">' + T('Caducado') + '</span>') + '</div></div>';
			}).join('') + '</div>' : '<div class="wpbl-dx-empty" style="border:0">' + ic('history') + '<h3>' + T('Sin decisiones todavía') + '</h3><p>' + T('Cuando el piloto automático o el bloqueo automático actúen, verás aquí cada decisión con sus pruebas.') + '</p></div>') + '</div></div>';
		box.innerHTML = h;
		C.bars(box.querySelector('[data-ahchart]'), { labels: dk, height: 120, series: [{ name: T('Bloqueos'), color: '#7c3aed', data: dk.map(function (k) { return r.days[k]; }) }], xFmt: function (x) { return String(x).slice(5); } });
		var q = box.querySelector('[data-ahq]');
		if (q) { q.addEventListener('input', S.debounce(function () { ah.q = q.value; ah.focus = 1; ahLoad(box); }, 350)); if (ah.focus) { ah.focus = 0; q.focus(); q.setSelectionRange(q.value.length, q.value.length); } }
		if (box._b) return;
		box._b = 1;
		S.on(box, 'click', '[data-ahsrc]', function (e, b) { ah.source = b.dataset.ahsrc; ahLoad(box); });
		S.on(box, 'change', '[data-ahsel]', function () { var n = box.querySelectorAll('[data-ahsel]:checked').length, u = box.querySelector('[data-ahundo]'); u.hidden = !n; u.innerHTML = ic('refresh') + T('Deshacer seleccionadas') + ' (' + n + ')' + pro(); });
		S.on(box, 'click', '[data-ahone]', function (e, b) { S.upsell("auto_undo_many"); });
		S.on(box, 'click', '[data-ahundo]', function (e, b) { S.upsell("auto_undo_many"); });
	}

	/* ================================================================ VISITORS: bulk actions + CSV */
	var BULK = [['block', T('Bloquear'), 'ban', 'danger'], ['ban', T('Bloqueo 24 h'), 'clock', ''], ['block_range', T('Bloquear sus redes'), 'globe', ''], ['watch', T('Vigilar'), 'target', ''], ['allow', T('Permitir siempre'), 'check', ''], ['unlist', T('Quitar de las listas'), 'refresh', ''], ['delete', T('Borrar registros'), 'trash', 'ghost danger']];
	S.hook('visitors:select', function (sec, ids) {
		var bb = sec.querySelector('[data-bulk]');
		if (!bb) return;
		if (!ids.length) { bb.hidden = true; bb.innerHTML = ''; return; }
		bb.hidden = false;
		bb.innerHTML = '<span><b>' + F.num(ids.length) + '</b> ' + T('seleccionados') + '</span>' + BULK.map(function (x) { return '<button class="wpbl-btn sm ' + x[3] + '" data-bk="' + x[0] + '" title="' + esc(bulkHelp(x[0])) + '">' + lockIc(x[2]) + x[1] + pro() + '</button>'; }).join('') + '<button class="wpbl-btn sm ghost" data-bkx>' + ic('x') + '</button>';
		bb._ids = ids;
		bb.querySelector('[data-bkx]').onclick = function () { sec.querySelectorAll('[data-sel], [data-selall]').forEach(function (x) { x.checked = false; }); sec.querySelectorAll('tr.is-sel').forEach(function (x) { x.classList.remove('is-sel'); }); bb.hidden = true; };
		if (bb._b) return;
		bb._b = 1;
		S.on(bb, 'click', '[data-bk]', function (e, b) { S.upsell("visitors_bulk"); });
	});
	function bulkHelp(a) {
		return {
			block: T('Añade sus IPs a la lista negra: reciben un 403 antes de que se ejecuten tu tema y el resto de plugins.'),
			ban: T('Los bloquea 24 horas; después vuelven a entrar solos.'),
			block_range: T('Corta el rango /24 de cada IP: lo más eficaz contra granjas de bots.'),
			watch: T('Los pone en seguimiento en Control de amenazas.'),
			allow: T('Lista blanca: nunca se les aplicará ninguna regla.'),
			unlist: T('Elimina cualquier bloqueo o permiso manual.'),
			'delete': T('Borra sus peticiones y perfiles registrados.')
		}[a] || '';
	}
	S.bulkHelp = bulkHelp;
	S.hook('visitors:csv', function (vf) {
		if (upsell('export')) return;
		w.location.href = postUrl('wpbl_visitors_csv', { type: vf.type, since: vf.since, q: vf.q, category: vf.category, country: vf.country });
	});

	})(window, document);
