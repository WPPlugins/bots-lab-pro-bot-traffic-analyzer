/* Bots Lab Pro - Bot Traffic Analyzer: complete analysis, every action explains what Bots Lab Pro would do. */
(function (w, d) {
	'use strict';
	var S = w.WPBL, D = S.D, esc = S.esc, ic = S.icon;
	var FREE = D.free || {};
	var T = w.wpblT || function (s) { return s; };

	/*
	 * What each locked action does and what the user gets with it: [title, what it does, result].
	 */
	var ACT = {
		act_block: [T('Bloquear visitante'), T('Bloquea al visitante: su IP entra en la lista negra y recibe un 403 antes de que se ejecuten tu tema y el resto de plugins.'), T('Deja de entrar y de consumir tu servidor al instante. Se deshace con un clic.')],
		act_ban: [T('Bloqueo temporal'), T('Bloquea al visitante 1 hora, 24 horas, 7 días o 30 días.'), T('Cortas un abuso puntual sin listas eternas: al acabar el plazo vuelve a entrar solo.')],
		act_block_range: [T('Bloquear red'), T('Bloquea su red: corta el rango /24 completo desde el que ataca.'), T('Frenas de golpe las granjas de bots que cambian de IP en cada visita.')],
		act_kick: [T('Cerrar sesión'), T('Expulsa al visitante ya: invalida su pase y le corta el acceso 30 minutos.'), T('Paras un scraper o un ataque en curso sin bloquearlo para siempre.')],
		act_watch: [T('Investigar y vigilar'), T('Pone al visitante en seguimiento con tus notas.'), T('Ves toda su actividad nueva en Control de amenazas y decides con datos.')],
		act_unwatch: [T('Dejar de vigilar'), T('Quita al visitante del seguimiento.'), T('Tu lista de vigilancia queda limpia.')],
		act_allow: [T('Permitir siempre'), T('Pone al visitante en la lista blanca: ninguna regla le afecta nunca.'), T('Tus servicios, integraciones y socios nunca se bloquean por error.')],
		act_unlist: [T('Quitar de las listas'), T('Elimina cualquier bloqueo o permiso manual de esa IP.'), T('Corriges una decisión en un segundo.')],
		bulk_block: [T('Bloquear seleccionados'), T('Bloquea de una vez a todos los visitantes que marques.'), T('Limpias un ataque de decenas de IPs en un solo clic.')],
		bulk_ban: [T('Bloqueo de 24 h en bloque'), T('Bloquea 24 horas a todos los seleccionados.'), T('Frenas un pico de abuso sin decisiones permanentes.')],
		bulk_block_range: [T('Bloquear sus redes'), T('Corta el rango /24 de cada IP seleccionada.'), T('Lo más eficaz contra redes de bots: dejan de volver con otra IP.')],
		bulk_watch: [T('Vigilar seleccionados'), T('Pone en seguimiento a todos los que marques.'), T('Investigas un grupo sospechoso sin perder ninguno de vista.')],
		bulk_allow: [T('Permitir seleccionados'), T('Añade a la lista blanca a todos los marcados.'), T('Tus integraciones quedan a salvo de cualquier regla.')],
		bulk_unlist: [T('Quitar de las listas'), T('Elimina el bloqueo o permiso manual de los seleccionados.'), T('Deshaces decisiones en bloque.')],
		bulk_delete: [T('Borrar registros'), T('Borra las peticiones y perfiles de los seleccionados.'), T('Mantienes la base de datos limpia y cumples solicitudes de borrado.')],
		mode: [T('Activar el modo Protección'), T('Activa la protección automática de las reglas: lo que hoy solo se simula pasa a aplicarse.'), T('Los bots peligrosos se bloquean, frenan o desafían en tiempo real; buscadores y visitas reales siguen entrando.')],
		auto: [T('Activar piloto automático'), T('Activa la protección automática: cada amenaza nueva y cada red atacante se bloquea sola en menos de 5 minutos.'), T('Tu web sigue protegida aunque no entres en meses, con un resumen semanal.')],
		auto_undo_many: [T('Deshacer decisiones'), T('Deshace uno o varios bloqueos del piloto automático.'), T('Control total sobre cada decisión automática.')],
		step: [T('Aplicar recomendación'), T('Resuelve cada amenaza detectada con un botón.'), T('Tu nivel de protección sube al momento.')],
		wizard: [T('Asistente de configuración'), T('Deja la web protegida paso a paso en un minuto.'), T('Protección completa sin conocimientos técnicos.')],
		rules: [T('Reglas del cortafuegos'), T('Activa más de 20 reglas recomendadas y crea las tuyas por ruta, país, red, agente o riesgo.'), T('Cada regla bloquea, frena, desafía o banea en tiempo real.')],
		test: [T('Probar reglas con tráfico real'), T('Prueba cualquier regla contra las visitas reales antes de activarla.'), T('Sabes exactamente a quién afectaría: cero falsos positivos.')],
		lists: [T('Listas de bloqueo y permitidos'), T('Bloquea o permite IPs, redes y países, con caducidad opcional.'), T('Se aplican antes de que se ejecuten tu tema y el resto de plugins, y se deshacen con un clic.')],
		emergency: [T('Modo emergencia'), T('Ante un ataque masivo solo pasan visitas legítimas y buscadores verificados.'), T('La web aguanta el ataque sin caerse.')],
		settings: [T('Configuración de la protección'), T('Ajusta el modo SEO seguro, la retención, los avisos y la protección del login.'), T('Bots Lab Pro a la medida de tu web.')],
		data: [T('Gestión de datos'), T('Limpia los datos y carga tu base de geolocalización.'), T('Bloqueo por país y ciudad con total precisión.')],
		alerts: [T('Alertas del servidor'), T('Te avisa por email cuando CPU, memoria, disco o base de datos superan tus umbrales.'), T('Te enteras antes que tus clientes.')],
		export: [T('Exportar datos'), T('Exporta visitantes en CSV, logs, reglas y un informe listo para cualquier IA.'), T('Tus datos en Excel o en tu herramienta favorita.')],
		ai_save: [T('Política de bots de IA'), T('Permite, limita o bloquea cada rastreador de IA o cada uso (entrenamiento, búsqueda, asistentes, datos).'), T('Decides quién se lleva tu contenido y quién te envía visitas.')],
		ai_llms: [T('llms.txt y señales legales'), T('Publica llms.txt, la reserva TDMRep de la UE y las etiquetas noai.'), T('Dejas constancia legal de tus derechos y presentas tu web a los asistentes de IA.')],
		woo_save: [T('Protección de la tienda'), T('Activa límites por IP para precios, catálogo, cupones, carrito, stock, cuentas y reseñas, y el escudo antifraude del checkout.'), T('Frenas la prueba de tarjetas y los pedidos falsos sin molestar a tus clientes.')],
		report_pdf: [T('Informe PDF'), T('Genera el informe de seguridad en PDF con tu marca.'), T('Un documento profesional para ti o para tus clientes.')],
		reports_save: [T('Informes automáticos'), T('Envía el informe solo cada semana o cada mes, con tu logo, tus colores y el nombre de tu cliente.'), T('Demuestras tu trabajo sin mover un dedo.')],
		report_send: [T('Enviar informe'), T('Envía ahora el informe PDF a los destinatarios.'), T('Tu cliente lo tiene en su bandeja en segundos.')],
		telegram_save: [T('Alertas de Telegram'), T('Avisa al instante en Telegram de ataques, bloqueos y fraude en la tienda.'), T('Te enteras en el móvil, estés donde estés.')],
		telegram_test: [T('Alertas de Telegram'), T('Envía un mensaje de prueba a tu chat.'), T('Compruebas en segundos que todo llega.')],
		hub_add: [T('Panel de agencia'), T('Conecta tus webs con un código y contrólalas desde aquí.'), T('5, 50 o 100 webs protegidas desde una sola pantalla.')],
		hub_act: [T('Acción remota'), T('Activa la protección, el piloto automático o envía el informe de otra web sin entrar en ella.'), T('Gestionas toda tu cartera en minutos.')],
		hub_remove: [T('Panel de agencia'), T('Quita una web del panel.'), T('Tu panel siempre ordenado.')],
		hub_rename: [T('Panel de agencia'), T('Pon nombre y etiquetas a cada web.'), T('Filtras por cliente o tipo de web.')],
		hub_regen: [T('Código de conexión'), T('Genera un código nuevo e invalida el anterior.'), T('Control total sobre quién gestiona esta web.')],
		hub_code: [T('Código de conexión'), T('Copia el código para conectar esta web a un panel de agencia.'), T('Tu agencia la gestiona sin pedirte contraseñas.')],
		early_toggle: [T('Protección temprana'), T('Bloquea tu lista negra antes de que se carguen los plugins normales y el tema.'), T('Un bot bloqueado cuesta una fracción de una visita normal.')],
		server_rules: [T('Reglas para servidor y CDN'), T('Exporta tus bloqueos para Nginx, Apache, Cloudflare o iptables.'), T('Los bots se frenan también en las páginas cacheadas, antes de llegar a PHP.')],
		privacy_save: [T('Privacidad y RGPD'), T('Anonimiza IPs y decide cuánto se guarda cada tipo de dato.'), T('Cumples el RGPD sin perder seguridad.')],
		privacy_find: [T('Datos de una persona'), T('Encuentra, exporta o borra todo lo guardado de una IP.'), T('Respondes a solicitudes de acceso o borrado en un minuto.')],
		privacy_erase: [T('Borrar datos de una persona'), T('Borra todo lo guardado de una IP.'), T('Cumples el derecho de supresión.')],
		locked: [T('Ver el detalle de todos los bots'), T('La versión gratuita muestra el detalle completo de todos los bots.'), T('Ves IP, agente, red, rutas y sesiones de cada uno, y los bloqueas con un clic.')],
		pro: [T('Disponible en Bots Lab Pro'), T('La versión gratuita analiza tu web por completo. Para actuar sobre lo que encuentra necesitas Bots Lab Pro.'), T('Protección real, automática y con informes.')]
	};
	var MAP = {
		visitor_action: 'act_block', log_bulk: 'bulk_block', visitors_bulk: 'bulk_block', list_add: 'lists', list_remove: 'lists',
		rule_save: 'rules', rule_delete: 'rules', rule_toggle: 'rules', rule_restore: 'rules', rules_reset: 'rules', rules_import: 'rules', tpl_save: 'rules', tpl_delete: 'rules',
		shield_mode: 'mode', autopilot: 'auto', auto_save: 'auto', auto_undo: 'auto_undo_many', auto_test: 'auto',
		threat_step: 'step', wizard_apply: 'wizard', shield_settings: 'settings', mmdb_upload: 'data', mmdb_delete: 'data', server_settings: 'alerts',
		pro_locked: 'locked', visitor: 'locked', ai_verify_refresh: 'ai_save', woo_fraud_save: 'woo_save', hub: 'hub_add', hub_code: 'hub_code'
	};
	function info(route) {
		var k = ACT[route] ? route : (MAP[route] || '');
		return ACT[k] || ACT.pro;
	}
	S.proInfo = info;

	var open = null;
	function upsell(route) {
		if (open && d.body.contains(open.el)) return;
		var i = info(route);
		var perks = [T('Bloqueo antes de que se ejecuten tu tema y tus plugins'), T('Piloto automático: protección sin entrar'), T('Informes PDF con tu marca y alertas en Telegram'), T('Panel de agencia para todas tus webs'), T('Buscadores verificados: tu SEO siempre a salvo')];
		var body = '<div class="wpbl-up"><div class="wpbl-up-ico">' + ic('lock') + '</div>' +
			'<div class="wpbl-up-what"><span>' + esc(T('Qué hace')) + '</span><p>' + esc(i[1]) + '</p></div>' +
			'<div class="wpbl-up-what is-get"><span>' + esc(T('Qué obtienes')) + '</span><p>' + esc(i[2]) + '</p></div>' +
			'<ul class="wpbl-up-list">' + perks.map(function (p) { return '<li>' + ic('check') + esc(p) + '</li>'; }).join('') + '</ul>' +
			'<p class="wpbl-up-note">' + esc(T('La versión Pro se distribuye por separado.')) + '</p></div>';
		var m = S.modal({
			title: i[0], size: 'sm', body: body,
			foot: '<button type="button" class="wpbl-btn" data-close>' + esc(T('Seguir analizando')) + '</button><a class="wpbl-btn grad" href="' + esc(FREE.url) + '" target="_blank" rel="noopener">' + ic('shield') + 'Available in Bots Lab Pro</a>',
			onClose: function () { open = null; }
		});
		m.el.classList.add('wpbl-up-modal');
		open = m;
		m.el.querySelector('a.wpbl-btn.grad').addEventListener('click', function () { m.close(); });
	}

	/* Hover explanation on every locked action: what it does and what you get. */
	function keyOf(el) {
		var ds = el.dataset || {};
		if (ds.a) return 'act_' + ds.a;
		if (ds.bk) return 'bulk_' + ds.bk;
		if (ds.wbulkdo) return 'bulk_' + ds.wbulkdo;
		if (ds.agact) return ds.agact === 'remove' ? 'hub_remove' : ds.agact === 'edit' ? 'hub_rename' : 'hub_act';
		var simple = { aimode: 'ai_save', aisave: 'ai_save', copyrobots: 'ai_save', airefresh: 'ai_save', llmsgen: 'ai_llms', copyllms: 'ai_llms', wsave: 'woo_save', fblock: 'act_block', step: 'step', ap: 'auto', mode: 'mode', early: 'early_toggle', srcopy: 'server_rules', srdown: 'server_rules', rsend: 'report_send', rdown: 'report_pdf', rview: 'report_pdf', rsave: 'reports_save', rlogo: 'reports_save', tgtest: 'telegram_test', tgsave: 'telegram_save', psave: 'privacy_save', pfind: 'privacy_find', csv: 'export', ahone: 'auto_undo_many', ahundo: 'auto_undo_many', agadd: 'hub_add', agregen: 'hub_regen', agcopy: 'hub_code', wact: 'act_block', unlock: 'locked' };
		for (var k in simple) if (Object.prototype.hasOwnProperty.call(ds, k)) return simple[k];
		return el.querySelector && el.querySelector('.wpbl-pro-tag') ? 'pro' : '';
	}
	var hint = null, hintFor = null;
	var HSEL = '[data-a], [data-bk], [data-wbulkdo], [data-agact], [data-aimode], [data-aisave], [data-copyrobots], [data-airefresh], [data-llmsgen], [data-copyllms], [data-wsave], [data-fblock], [data-step], [data-ap], #wpbl-bar-right [data-mode], [data-early], [data-srcopy], [data-srdown], [data-rsend], [data-rdown], [data-rview], [data-rsave], [data-tgtest], [data-tgsave], [data-psave], [data-pfind], [data-csv], [data-ahone], [data-ahundo], [data-agadd], [data-agregen], [data-agcopy], .wpbl-am-tile.is-pro';
	d.addEventListener('mouseover', function (e) {
		var el = e.target.closest && e.target.closest(HSEL);
		if (!el || el === hintFor) return;
		if (el.matches('[data-a="details"], [data-a="verify"]')) return;
		var k = keyOf(el);
		if (!k || !ACT[k]) return;
		var i = ACT[k];
		if (!hint) { hint = d.createElement('div'); hint.className = 'wpbl-lockhint'; d.body.appendChild(hint); }
		hint.innerHTML = '<span class="k">' + ic('lock') + ' Bots Lab Pro</span><b>' + esc(i[0]) + '</b>' + esc(i[1]) + '<em>→ ' + esc(i[2]) + '</em>';
		hintFor = el;
		var r = el.getBoundingClientRect(), hw = 320, hh = hint.offsetHeight;
		hint.style.left = Math.max(8, Math.min(w.innerWidth - hw - 8, r.left + r.width / 2 - hw / 2)) + 'px';
		hint.style.top = Math.max(8, r.bottom + 10 + hh > w.innerHeight ? r.top - 10 - hh : r.bottom + 10) + 'px';
		hint.classList.add('on');
	});
	d.addEventListener('mouseout', function (e) {
		if (!hintFor) return;
		var to = e.relatedTarget;
		if (to && hintFor.contains(to)) return;
		if (e.target.closest && e.target.closest(HSEL) === hintFor) { hintFor = null; if (hint) hint.classList.remove('on'); }
	});
	d.addEventListener('scroll', function () { if (hint) hint.classList.remove('on'); hintFor = null; }, true);
	S.upsell = upsell;
	/* Exports */
	d.addEventListener('click', function (e) {
		var a = e.target.closest && e.target.closest('a[href*="action=wpbl_log_export"], a[href*="action=wpbl_rules_export"], a[href*="action=wpbl_ai_export"], a[href*="action=wpbl_visitors_csv"], a[href*="action=wpbl_report_pdf"], a[href*="action=wpbl_server_rules"]');
		if (a) { e.preventDefault(); e.stopPropagation(); upsell('export'); }
	}, true);

	function welcome() {
		if (!D.welcomePending) return;
		var previous = d.activeElement, closed = false;
		var m = S.modal({
			title: T('Bienvenido a Bots Lab Pro'),
			body: '<div class="wpbl-welcome-hero"><div class="wpbl-welcome-symbol">' + ic('activity') + '</div><div class="wpbl-welcome-eyebrow">' + esc(T('ANÁLISIS DE TRÁFICO REAL')) + '</div><h2>' + esc(T('Tu análisis acaba de empezar')) + '</h2><p>' + esc(T('El plugin necesita recibir visitas reales antes de ofrecer estadísticas representativas. Los datos no se generan de forma retroactiva.')) + '</p></div>' +
				'<div class="wpbl-welcome-steps">' + [
					['01', T('Recopilación'), T('Registra las peticiones que llegan a tu web mientras el análisis está activo.')],
					['02', T('Identificación'), T('Distingue visitantes, bots y señales de riesgo a medida que llegan.')],
					['03', T('Resultados'), T('Consulta los gráficos y perfiles cuando haya suficiente tráfico.')]
				].map(function (x) { return '<div><span>' + x[0] + '</span><strong>' + esc(x[1]) + '</strong><p>' + esc(x[2]) + '</p></div>'; }).join('') + '</div>' +
				'<div class="wpbl-welcome-note">' + ic('clock') + '<div><strong>' + esc(T('Dale tiempo al análisis')) + '</strong><p>' + esc(T('Vuelve dentro de unas horas. En webs con poco tráfico puede ser necesario esperar más. Puedes cerrar este panel: el análisis continúa en segundo plano si está activo. Esta edición no bloquea visitas.')) + '</p></div></div>',
			foot: '<button type="button" class="wpbl-btn primary" data-close data-welcome-ok>' + esc(T('Entendido, ir al panel')) + '</button>',
			onClose: function () { if (closed) return; closed = true; D.welcomePending = false; S.api('welcome_dismiss').catch(function () {}); d.removeEventListener('keydown', trap); if (previous && previous.focus) previous.focus(); }
		});
		m.el.classList.add('wpbl-welcome');
		var dialog = m.el.querySelector('[role="dialog"]');
		dialog.setAttribute('aria-label', T('Bienvenido a Bots Lab Pro'));
		m.el.querySelector('.wpbl-modal-head button').setAttribute('aria-label', T('Cerrar'));
		function trap(e) { if (e.key !== 'Tab') return; var buttons = dialog.querySelectorAll('button'); var first = buttons[0], last = buttons[buttons.length - 1]; if (e.shiftKey && d.activeElement === first) { e.preventDefault(); last.focus(); } else if (!e.shiftKey && d.activeElement === last) { e.preventDefault(); first.focus(); } }
		d.addEventListener('keydown', trap);
		m.el.querySelector('[data-welcome-ok]').focus();
	}
	function boot() { banner(); welcome(); if (typeof S.wizard === 'function') S.wizard = function () { upsell('wizard_apply'); }; }

	/* Free banner on top of the panel */
	function banner() {
		var main = d.querySelector('.wpbl-main');
		if (!main || main.querySelector('.wpbl-free-banner')) return;
		var b = d.createElement('div');
		b.className = 'wpbl-free-banner';
		b.innerHTML = '<div class="wpbl-fb-ico">' + ic('eye') + '</div><div class="wpbl-fb-txt"><b>' + esc(T('Bots Lab Pro - Bot Traffic Analyzer: análisis completo, sin bloqueo.')) + '</b> ' +
			esc(T('Se analizan todas las visitas de tu web, pero ningún bot está siendo bloqueado.')) +
			'</div><a class="wpbl-btn sm grad" href="' + esc(FREE.url) + '" target="_blank" rel="noopener">' + ic('shield') + esc(T('Protege tu web con Pro')) + '</a>';
		main.insertBefore(b, main.firstChild);
	}


	if (d.readyState === 'loading') d.addEventListener('DOMContentLoaded', boot); else setTimeout(boot, 0);
	w.addEventListener('load', function () { if (typeof S.wizard === 'function') S.wizard = function () { upsell('wizard_apply'); }; banner(); });
})(window, document);
