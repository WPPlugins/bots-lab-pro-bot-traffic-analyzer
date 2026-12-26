/*!
 * WPBL core – API client, router, formatting, UI primitives (toasts, drawer, modal, confirm).
 * Vanilla JS, no jQuery needed.
 */
(function (w, d) {
	'use strict';
	var T = w.wpblT;

	var D = w.wpblData || {};
	var C = w.WPBLCharts;
	var esc = C.esc;

	var ICON = {
		check: '<path d="M20 6L9 17l-5-5"/>',
		x: '<path d="M18 6L6 18M6 6l12 12"/>',
		alert: '<path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><path d="M12 9v4M12 17h.01"/>',
		info: '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/>',
		shield: '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
		shieldCheck: '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M9 12l2 2 4-4"/>',
		bot: '<rect x="3" y="11" width="18" height="10" rx="2"/><circle cx="12" cy="5" r="2"/><path d="M12 7v4M8 16h.01M16 16h.01"/>',
		user: '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
		globe: '<circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>',
		search: '<circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/>',
		refresh: '<path d="M23 4v6h-6M1 20v-6h6"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/>',
		plus: '<path d="M12 5v14M5 12h14"/>',
		trash: '<path d="M3 6h18M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6M10 11v6M14 11v6M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>',
		edit: '<path d="M12 20h9M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4z"/>',
		ban: '<circle cx="12" cy="12" r="10"/><path d="M4.93 4.93l14.14 14.14"/>',
		zap: '<path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/>',
		clock: '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
		download: '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3"/>',
		upload: '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M17 8l-5-5-5 5M12 3v12"/>',
		play: '<path d="M5 3l14 9-14 9V3z"/>',
		pause: '<path d="M6 4h4v16H6zM14 4h4v16h-4z"/>',
		eye: '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>',
		cpu: '<rect x="4" y="4" width="16" height="16" rx="2"/><rect x="9" y="9" width="6" height="6"/><path d="M9 1v3M15 1v3M9 20v3M15 20v3M20 9h3M20 14h3M1 9h3M1 14h3"/>',
		mem: '<rect x="2" y="6" width="20" height="12" rx="2"/><path d="M6 10v4M10 10v4M14 10v4M18 10v4"/>',
		disk: '<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/><path d="M3 12c0 1.66 4 3 9 3s9-1.34 9-3"/>',
		db: '<ellipse cx="12" cy="6" rx="8" ry="3"/><path d="M4 6v6c0 1.66 3.58 3 8 3s8-1.34 8-3V6M4 12v6c0 1.66 3.58 3 8 3s8-1.34 8-3v-6"/>',
		net: '<path d="M5 12.55a11 11 0 0 1 14.08 0M1.42 9a16 16 0 0 1 21.16 0M8.53 16.11a6 6 0 0 1 6.95 0M12 20h.01"/>',
		layers: '<path d="M12 2L2 7l10 5 10-5-10-5zM2 17l10 5 10-5M2 12l10 5 10-5"/>',
		filter: '<path d="M22 3H2l8 9.46V19l4 2v-8.54L22 3z"/>',
		ext: '<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6M15 3h6v6M10 14L21 3"/>',
		lock: '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
		target: '<circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/>',
		file: '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/>',
		copy: '<rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
		map: '<path d="M1 6v16l7-4 8 4 7-4V2l-7 4-8-4-7 4z"/><path d="M8 2v16M16 6v16"/>',
		activity: '<path d="M22 12h-4l-3 9L9 3l-3 9H2"/>',
		sparkle: '<path d="M12 3l1.9 5.8L20 11l-6.1 2.2L12 19l-1.9-5.8L4 11l6.1-2.2z"/>',
		gauge: '<path d="M12 14l4-4"/><path d="M3.34 19a10 10 0 1 1 17.32 0"/>',
		users: '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
		send: '<path d="m22 2-7 20-4-9-9-4z"/><path d="M22 2 11 13"/>',
		cart: '<circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/>',
		code: '<path d="m16 18 6-6-6-6M8 6l-6 6 6 6"/>',
		list: '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
		image: '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-5-5L5 21"/>',
		key: '<circle cx="7.5" cy="15.5" r="5.5"/><path d="m21 2-9.6 9.6M15.5 7.5l3 3L22 7l-3-3"/>',
		route: '<circle cx="6" cy="19" r="3"/><path d="M9 19h8.5a3.5 3.5 0 0 0 0-7h-11a3.5 3.5 0 0 1 0-7H15"/><circle cx="18" cy="5" r="3"/>',
		bell: '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
		mail: '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 6-10 7L2 6"/>',
		chart: '<path d="M3 3v18h18"/><path d="M7 15l4-4 3 3 6-7"/>',
		card: '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/>',
		link: '<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>',
		server: '<rect x="2" y="3" width="20" height="8" rx="2"/><rect x="2" y="13" width="20" height="8" rx="2"/><path d="M6 7h.01M6 17h.01"/>',
		history: '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5M12 7v5l4 2"/>',
		flag: '<path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"/><path d="M4 22v-7"/>',
		scale: '<path d="M12 3v18M5 7h14M3 13l2-6 2 6a2.5 2.5 0 0 1-4 0zM17 13l2-6 2 6a2.5 2.5 0 0 1-4 0zM8 21h8"/>',
		report: '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 18v-3M12 18v-6M16 18v-4"/>',
		palette: '<circle cx="13.5" cy="6.5" r="1.5"/><circle cx="17.5" cy="10.5" r="1.5"/><circle cx="8.5" cy="7.5" r="1.5"/><circle cx="6.5" cy="12.5" r="1.5"/><path d="M12 2a10 10 0 0 0 0 20c1.1 0 2-.9 2-2 0-.5-.2-1-.5-1.3-.3-.4-.5-.8-.5-1.3 0-1.1.9-2 2-2h2.3A5.7 5.7 0 0 0 22 9.7C22 5.5 17.5 2 12 2z"/>',
		play2: '<circle cx="12" cy="12" r="10"/><path d="m10 8 6 4-6 4z"/>',
		box: '<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><path d="M3.3 7 12 12l8.7-5M12 22V12"/>',
		trend: '<path d="m23 6-9.5 9.5-5-5L1 18"/><path d="M17 6h6v6"/>'
	};
	function icon(name, cls) {
		return '<svg class="' + (cls || '') + '" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' + (ICON[name] || '') + '</svg>';
	}

	/* ---------------- API ---------------- */
	function api(route, data, opts) {
		opts = opts || {};
		var fd = new FormData();
		fd.append('action', 'wpbl_api');
		fd.append('route', route);
		fd.append('nonce', D.nonce);
		if (data) {
			Object.keys(data).forEach(function (k) {
				var v = data[k];
				if (v === undefined || v === null) return;
				if (v instanceof Blob) fd.append(k, v, v.name || 'blob');
				else if (typeof v === 'object') fd.append(k, JSON.stringify(v));
				else fd.append(k, v);
			});
		}
		return fetch(D.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
			.then(function (r) {
				return r.text().then(function (txt) {
					var j = null;
					try { j = JSON.parse(txt); } catch (e) {
						throw new Error(r.status === 413 ? T('El servidor rechazó el envío (archivo demasiado grande).') : T('Respuesta no válida del servidor') + ' (' + r.status + ').');
					}
					if (!j.success) {
						var msg = (j.data && j.data.message) || T('Error');
						if (j.data && j.data.code === 'nonce') msg += ' ↻';
						var err = new Error(msg);
						err.code = j.data && j.data.code;
						err.route = (j.data && j.data.route) || route;
						throw err;
					}
					return j.data;
				});
			})
			.catch(function (e) {
				// Free version: a Pro feature explains what it would do instead of an error.
				if (e && /^pro/.test(e.code || '') && w.WPBL && w.WPBL.upsell) { w.WPBL.upsell(e.code === 'pro_locked' ? 'locked' : e.route); throw e; }
				if (!opts.silent) toast(e.message || T('Error de red'), 'err');
				throw e;
			});
	}

	/* ---------------- Formatting ---------------- */
	var LOC = D.locale || 'es-ES';
	var nf = new Intl.NumberFormat(LOC);
	var regionNames = null;
	try { regionNames = new Intl.DisplayNames([LOC, 'es'], { type: 'region' }); } catch (e) {}

	var F = {
		num: function (n, dec) {
			if (n == null || n === '' || isNaN(n)) return '—';
			n = +n;
			return dec != null ? new Intl.NumberFormat(LOC, { minimumFractionDigits: dec, maximumFractionDigits: dec }).format(n) : nf.format(Math.round(n));
		},
		compact: function (n) {
			if (n == null || isNaN(n)) return '—';
			try { return new Intl.NumberFormat(LOC, { notation: 'compact', maximumFractionDigits: 1 }).format(+n); } catch (e) { return C.fmt(+n); }
		},
		pct: function (n, dec) { return n == null || isNaN(n) ? '—' : F.num(n, dec == null ? 1 : dec) + '%'; },
		bytes: function (b, dec) {
			b = +b || 0;
			if (b <= 0) return '0 B';
			var u = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'], i = 0;
			while (b >= 1024 && i < u.length - 1) { b /= 1024; i++; }
			return F.num(b, i === 0 ? 0 : (dec == null ? (b >= 100 ? 0 : 1) : dec)) + ' ' + u[i];
		},
		rate: function (bps) { return F.bytes(bps) + '/s'; },
		dur: function (s) {
			s = Math.max(0, Math.round(+s || 0));
			if (s < 60) return s + ' s';
			if (s < 3600) return Math.floor(s / 60) + ' min' + (s % 60 ? ' ' + (s % 60) + ' s' : '');
			if (s < 86400) return Math.floor(s / 3600) + ' h ' + Math.floor((s % 3600) / 60) + ' min';
			return Math.floor(s / 86400) + ' d ' + Math.floor((s % 86400) / 3600) + ' h';
		},
		/* UTC "Y-m-d H:i:s" -> epoch */
		utc: function (s) {
			if (!s) return 0;
			if (typeof s === 'number') return s;
			var m = String(s).match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2}):(\d{2})/);
			return m ? Date.UTC(+m[1], +m[2] - 1, +m[3], +m[4], +m[5], +m[6]) / 1000 : 0;
		},
		/* Format an epoch in site local time (offset seconds). */
		dt: function (epoch, mode, off) {
			epoch = +epoch;
			if (!epoch || !isFinite(epoch)) return '—';
			// wp_localize_script sends numbers as strings: always coerce.
			off = off == null ? (+D.tzOffset || 0) : (+off || 0);
			var dd = new Date((epoch + off) * 1000);
			var p = function (n) { return (n < 10 ? '0' : '') + n; };
			var months = T('ene,feb,mar,abr,may,jun,jul,ago,sep,oct,nov,dic').split(',');
			var hm = p(dd.getUTCHours()) + ':' + p(dd.getUTCMinutes());
			var day = dd.getUTCDate() + ' ' + months[dd.getUTCMonth()];
			if (mode === 'time') return hm;
			if (mode === 'day') return day;
			if (mode === 'sec') return day + ' ' + hm + ':' + p(dd.getUTCSeconds());
			return day + ', ' + hm;
		},
		ago: function (epoch) {
			epoch = +epoch;
			if (!epoch || !isFinite(epoch)) return '—';
			var s = Math.round(Date.now() / 1000 - epoch);
			if (s < 45) return T('ahora');
			var ago = function (v) { return T('hace %s').replace('%s', v); };
			if (s < 3600) return ago(Math.round(s / 60) + ' min');
			if (s < 86400) return ago(Math.round(s / 3600) + ' h');
			if (s < 86400 * 30) return ago(Math.round(s / 86400) + ' d');
			return F.dt(epoch, 'day');
		},
		flag: function (cc) {
			cc = String(cc || '').toUpperCase();
			if (cc === 'T1') return '🧅';
			if (!/^[A-Z]{2}$/.test(cc)) return '🌐';
			return String.fromCodePoint(127397 + cc.charCodeAt(0), 127397 + cc.charCodeAt(1));
		},
		country: function (cc) {
			cc = String(cc || '').toUpperCase();
			if (!cc) return T('Desconocido');
			if (cc === 'T1') return T('Red Tor');
			try { return regionNames ? regionNames.of(cc) : cc; } catch (e) { return cc; }
		}
	};

	/* ---------------- Domain renderers ---------------- */
	var CATS = D.categories || {};
	var H = {
		cat: function (c) {
			var m = CATS[c] || { label: c || '—', color: '#8a94a6' };
			return '<span class="wpbl-badge"><i class="dot" style="background:' + esc(m.color) + '"></i>' + esc(m.label) + '</span>';
		},
		catLabel: function (c) { return (CATS[c] || { label: c }).label; },
		catColor: function (c) { return (CATS[c] || { color: '#8a94a6' }).color; },
		level: function (r) { r = +r || 0; return r >= 75 ? 'high' : r >= 50 ? 'medium' : r >= 25 ? 'low' : 'safe'; },
		levelLabel: function (r) { return { high: T('Peligroso'), medium: T('Sospechoso'), low: T('Bajo'), safe: T('Seguro') }[H.level(r)]; },
		risk: function (r) {
			r = +r || 0;
			var lv = H.level(r);
			return '<span class="wpbl-risk ' + lv + '" title="' + H.levelLabel(r) + '"><span class="bar"><i style="width:' + Math.max(4, r) + '%"></i></span>' + r + '</span>';
		},
		verified: function (v) {
			v = +v;
			if (v === 2) return ('<span class="wpbl-badge ok" title="' + T('DNS inverso confirmado') + '">') + icon('shieldCheck') + (T('Verificado') + '</span>');
			if (v === 3) return ('<span class="wpbl-badge crit" title="' + T('Dice ser un buscador pero su DNS no coincide') + '">') + icon('alert') + (T('Falso') + '</span>');
			if (v === 1 && !+(D.shield || {}).dns_verify) return '<span class="wpbl-badge outline">' + T('Sin verificar') + '</span>';
			if (v === 1) return '<span class="wpbl-badge info">' + icon('clock') + (T('Verificando') + '</span>');
			if (v === 5 && !+(D.shield || {}).dns_verify) return '<span class="wpbl-badge warn" title="' + T('El DNS no permitió confirmarlo. No se marca como falso; puedes volver a intentarlo más tarde.') + '">' + icon('clock') + T('Sin confirmar') + '</span>';
			if (v === 5) return ('<span class="wpbl-badge warn" title="' + T('El DNS no respondió. No se considera falso: se vuelve a comprobar cada 15 minutos.') + '">') + icon('clock') + (T('Sin confirmar') + '</span>');
			if (v === 4) return ('<span class="wpbl-badge outline" title="' + T('Este bot no publica método de verificación DNS') + '">' + T('No verificable') + '</span>');
			return '';
		},
		action: function (a, sim) {
			var L = { allow: T('Permitido'), block: T('Bloqueado'), ban: T('Baneado'), challenge: T('Desafío'), throttle: T('Frenado'), log: T('Registrado'), passed: T('Desafío superado') };
			if (sim) L = { allow: T('Permitido'), block: T('Bloquearía'), ban: T('Banearía'), challenge: T('Desafiaría'), throttle: T('Frenaría'), log: T('Registrado'), passed: T('Superado') };
			return '<span class="wpbl-act ' + esc(a) + (sim ? ' sim' : '') + '" title="' + (sim ? T('Simulado (modo monitor)') : '') + '">' + esc(L[a] || a) + '</span>';
		},
		status: function (s) {
			s = +s || 0;
			return '<span class="wpbl-status s' + Math.floor(s / 100) + '">' + (s || '—') + '</span>';
		},
		avatar: function (row) {
			var cat = row.category || (row.is_bot == 1 ? 'bot' : 'human');
			var col = H.catColor(cat);
			var ic = cat === 'human' ? 'user' : (cat === 'scanner' ? 'alert' : (cat === 'search' ? 'search' : 'bot'));
			return '<span class="wpbl-av" style="background:' + esc(col) + '">' + icon(ic) + '</span>';
		},
		name: function (row) {
			if (row.bot_name) return T(row.bot_name);
			var b = [row.browser, row.os].filter(Boolean).join(' · ');
			return b || T('Visitante');
		},
		flags: function (list, max) {
			var FL = D.flags || {};
			list = list || [];
			if (typeof list === 'string') list = list.split(',').filter(Boolean);
			var out = list.slice(0, max || 3).map(function (f) {
				var m = FL[f] || { label: f, weight: 0 };
				return '<span class="wpbl-badge ' + (m.weight < 0 ? 'ok' : (m.weight >= 40 ? 'crit' : 'warn')) + '">' + esc(m.label) + '</span>';
			}).join(' ');
			if (list.length > (max || 3)) out += ' <span class="wpbl-badge outline">+' + (list.length - (max || 3)) + '</span>';
			return out;
		},
		empty: function (title, text, ic) {
			return '<div class="wpbl-empty">' + icon(ic || 'activity') + '<h4>' + esc(title) + '</h4>' + (text ? '<p>' + text + '</p>' : '') + '</div>';
		},
		callout: function (type, title, text, extra) {
			var ic = { info: 'info', warning: 'alert', critical: 'alert', ok: 'check' }[type] || 'info';
			return '<div class="wpbl-callout is-' + type + '">' + icon(ic) + '<div class="wpbl-grow">' + (title ? '<strong>' + esc(title) + '</strong>' : '') + '<p>' + text + '</p></div>' + (extra ? '<div class="wpbl-right">' + extra + '</div>' : '') + '</div>';
		},
		meter: function (parts, total, marks) {
			// parts: [{value,color,label}], marks: [{pct, crit}]
			total = +total || 0;
			var h = '<div class="wpbl-meter-track">';
			parts.forEach(function (p) {
				var pc = total ? Math.max(0, Math.min(100, (p.value / total) * 100)) : 0;
				if (pc > 0) h += '<i style="width:' + pc.toFixed(2) + '%;background:' + esc(p.color) + '" title="' + esc(p.label || '') + '"></i>';
			});
			(marks || []).forEach(function (m) {
				if (m.pct > 0 && m.pct < 100) h += '<span class="mk' + (m.crit ? ' crit' : '') + '" style="left:' + m.pct + '%" title="' + esc(m.label || '') + '"></span>';
			});
			return h + '</div>';
		},
		bars: function (items, opts) {
			opts = opts || {};
			var max = Math.max.apply(null, items.map(function (i) { return +i.value || 0; }).concat([1]));
			return '<div class="wpbl-bars">' + items.map(function (it, i) {
				var ins = it.ins ? ' data-ins-type="' + esc(it.ins.type) + '" data-ins-value="' + esc(it.ins.value) + '" title="' + esc(T('Ver detalles y tomar acciones')) + '"' : '';
				return '<div class="it' + (opts.click || it.ins ? ' clickable' : '') + '" data-i="' + i + '"' + ins + '><span class="fill" style="width:' + ((+it.value / max) * 100).toFixed(1) + '%;background:' + esc(it.color || '#257de0') + '"></span><span class="lbl">' + (it.pre || '') + '<span>' + esc(it.label) + '</span>' + (it.post || '') + '</span><b>' + esc(it.display != null ? it.display : F.num(it.value)) + (it.ins ? '<span class="go">→</span>' : '') + '</b></div>';
			}).join('') + '</div>';
		},
		kv: function (rows) {
			return '<div class="wpbl-kv">' + rows.filter(Boolean).map(function (r) { return '<div><span>' + esc(r[0]) + '</span><b>' + (r[2] ? r[1] : esc(r[1])) + '</b></div>'; }).join('') + '</div>';
		},
		toggle: function (name, checked, label, disabled) {
			return '<label class="wpbl-toggle"><input type="checkbox" name="' + esc(name) + '"' + (checked ? ' checked' : '') + (disabled ? ' disabled' : '') + '><span class="tr"></span>' + (label ? '<span class="tl">' + esc(label) + '</span>' : '') + '</label>';
		},
		seg: function (name, options, current) {
			return '<div class="wpbl-seg" data-seg="' + esc(name) + '">' + options.map(function (o) {
				return '<button type="button" data-v="' + esc(o[0]) + '" class="' + (String(o[0]) === String(current) ? 'is-active' : '') + '">' + esc(o[1]) + '</button>';
			}).join('') + '</div>';
		}
	};

	/* ---------------- Toasts ---------------- */
	function toast(msg, type) {
		var box = d.querySelector('.wpbl-toasts');
		if (!box) { box = d.createElement('div'); box.className = 'wpbl-toasts'; d.body.appendChild(box); }
		var t = d.createElement('div');
		t.className = 'wpbl-toast ' + (type || 'ok');
		t.innerHTML = icon(type === 'err' ? 'x' : (type === 'warn' ? 'alert' : 'check')) + '<span>' + esc(msg) + '</span>';
		box.appendChild(t);
		setTimeout(function () { t.style.opacity = '0'; t.style.transition = 'opacity .3s'; }, type === 'err' ? 6000 : 3200);
		setTimeout(function () { t.remove(); }, type === 'err' ? 6400 : 3600);
	}

	/* ---------------- Drawer ---------------- */
	var drawerEl = null, overlayEl = null;
	function drawer(titleHtml, bodyHtml, footHtml) {
		closeDrawer(true);
		overlayEl = d.createElement('div');
		overlayEl.className = 'wpbl-overlay';
		drawerEl = d.createElement('aside');
		drawerEl.className = 'wpbl-drawer';
		drawerEl.setAttribute('role', 'dialog');
		drawerEl.innerHTML = '<div class="wpbl-drawer-head"><div class="wpbl-grow">' + titleHtml + ('</div><button type="button" class="wpbl-btn icon ghost" data-close title="' + T('Cerrar') + '">') + icon('x') + '</button></div><div class="wpbl-drawer-body">' + bodyHtml + '</div>' + (footHtml ? '<div class="wpbl-drawer-foot">' + footHtml + '</div>' : '');
		d.body.appendChild(overlayEl);
		d.body.appendChild(drawerEl);
		requestAnimationFrame(function () { overlayEl.classList.add('on'); drawerEl.classList.add('on'); });
		overlayEl.addEventListener('click', function () { closeDrawer(); });
		drawerEl.querySelector('[data-close]').addEventListener('click', function () { closeDrawer(); });
		return drawerEl;
	}
	function closeDrawer(instant) {
		var a = drawerEl, b = overlayEl;
		drawerEl = overlayEl = null;
		if (!a) return;
		C.tipHide();
		if (instant) { a.remove(); b.remove(); return; }
		a.classList.remove('on'); b.classList.remove('on');
		setTimeout(function () { a.remove(); b.remove(); }, 260);
	}

	/* ---------------- Modal ---------------- */
	function modal(o) {
		var wrap = d.createElement('div');
		wrap.className = 'wpbl-modal-wrap';
		wrap.innerHTML = '<div class="wpbl-modal ' + (o.size || '') + '" role="dialog" aria-modal="true"><div class="wpbl-modal-head"><h3 class="wpbl-grow">' + esc(o.title || '') + '</h3><button type="button" class="wpbl-btn icon ghost sm" data-close>' + icon('x') + '</button></div><div class="wpbl-modal-body">' + (o.body || '') + '</div>' + (o.foot ? '<div class="wpbl-modal-foot">' + o.foot + '</div>' : '') + '</div>';
		d.body.appendChild(wrap);
		requestAnimationFrame(function () { wrap.classList.add('on'); });
		var close = function () { wrap.classList.remove('on'); setTimeout(function () { wrap.remove(); }, 180); d.removeEventListener('keydown', onKey); if (o.onClose) o.onClose(); };
		var onKey = function (e) { if (e.key === 'Escape') close(); };
		d.addEventListener('keydown', onKey);
		wrap.addEventListener('mousedown', function (e) { if (e.target === wrap) close(); });
		wrap.querySelectorAll('[data-close]').forEach(function (b) { b.addEventListener('click', close); });
		return { el: wrap, close: close };
	}
	function confirmBox(text, o) {
		o = o || {};
		return new Promise(function (resolve) {
			var done = false;
			var m = modal({
				title: o.title || T('¿Seguro?'), size: 'sm', body: '<p style="margin:0;color:var(--wpbl-text-2)">' + text + '</p>',
				foot: ('<button type="button" class="wpbl-btn" data-close>' + T('Cancelar') + '</button><button type="button" class="wpbl-btn ') + (o.danger ? 'danger solid' : 'primary') + '" data-ok>' + esc(o.ok || T('Confirmar')) + '</button>',
				onClose: function () { if (!done) resolve(false); }
			});
			m.el.querySelector('[data-ok]').addEventListener('click', function () { done = true; resolve(true); m.close(); });
			setTimeout(function () { var b = m.el.querySelector('[data-ok]'); if (b) b.focus(); }, 50);
		});
	}

	/* ---------------- Router (hash based) ---------------- */
	var views = {}, current = null;
	function route(name, handler) { views[name] = { handler: handler, ready: false }; }
	function go(name, params) {
		var app = d.getElementById('wpbl-app');
		if (!app) return;
		if (!views[name] || !app.querySelector('.wpbl-view[data-view="' + name + '"]')) {
			var first = app.querySelector('.wpbl-view[data-view]');
			name = first ? first.dataset.view : Object.keys(views)[0];
		}
		current = name;
		app.querySelectorAll('.wpbl-tab').forEach(function (t) { t.classList.toggle('is-active', t.dataset.tab === name); t.setAttribute('aria-selected', t.dataset.tab === name); });
		app.querySelectorAll('.wpbl-view').forEach(function (v) { v.hidden = v.dataset.view !== name; });
		var sec = app.querySelector('.wpbl-view[data-view="' + name + '"]');
		var v = views[name];
		try {
			if (!v.ready) { v.ready = true; v.handler.init(sec, params || {}); }
			else if (v.handler.show) v.handler.show(sec, params || {});
		} catch (e) {
			sec.innerHTML = H.callout('critical', T('Error al cargar esta sección'), esc(e.message));
			if (w.console) console.error(e);
		}
		if (location.hash.slice(1) !== name) history.replaceState(null, '', '#' + name);
		C.tipHide();
		if (tabFit) tabFit();
	}
	/* One-row tab bar: the tabs that do not fit go into a "More" menu, recalculated on resize. */
	var tabFit = null;
	function tabBar(app) {
		var nav = app.querySelector('.wpbl-tabs');
		if (!nav) return;
		var tabs = [].slice.call(nav.querySelectorAll('.wpbl-tab[data-tab]'));
		var more = d.createElement('div');
		more.className = 'wpbl-tabmore';
		more.innerHTML = '<button type="button" class="wpbl-tabmore-btn" aria-haspopup="true" aria-expanded="false"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="5" cy="12" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/></svg><span></span><svg class="wpbl-tabmore-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m6 9 6 6 6-6"/></svg></button><div class="wpbl-tabmore-menu" role="menu" hidden></div>';
		nav.appendChild(more);
		var btn = more.firstChild, menu = more.lastChild, label = btn.querySelector('span');
		function close() { menu.hidden = true; btn.setAttribute('aria-expanded', 'false'); }
		btn.addEventListener('click', function (e) { e.stopPropagation(); menu.hidden = !menu.hidden; btn.setAttribute('aria-expanded', menu.hidden ? 'false' : 'true'); });
		d.addEventListener('click', function (e) { if (!more.contains(e.target)) close(); });
		d.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
		menu.addEventListener('click', function (e) { if (e.target.closest('.wpbl-tab')) close(); });
		function state() {
			var act = menu.querySelector('.wpbl-tab.is-active');
			btn.classList.toggle('is-active', !!act);
			label.textContent = act ? act.querySelector('span').textContent : T('Más');
		}
		tabFit = function () {
			tabs.forEach(function (t) { nav.insertBefore(t, more); });
			more.hidden = false;
			var cs = getComputedStyle(nav), room = nav.clientWidth - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight);
			var gap = parseFloat(cs.columnGap || cs.gap) || 0;
			var widths = tabs.map(function (t) { return t.getBoundingClientRect().width; });
			var total = widths.reduce(function (a, b) { return a + b + gap; }, 0) - gap;
			if (total <= room) { more.hidden = true; state(); return; }
			label.textContent = T('Más');
			var keep = tabs.slice(), moreW = more.getBoundingClientRect().width + gap;
			var active = nav.querySelector('.wpbl-tab.is-active');
			for (var i = keep.length - 1; i >= 0 && total + moreW > room; i--) {
				if (keep[i] === active) continue;
				total -= widths[i] + gap;
				menu.insertBefore(keep[i], menu.firstChild);
			}
			state();
		};
		var raf;
		w.addEventListener('resize', function () { cancelAnimationFrame(raf); raf = requestAnimationFrame(tabFit); });
		tabFit();
	}

	function start(defaultTab) {
		var app = d.getElementById('wpbl-app');
		app.querySelectorAll('.wpbl-tab').forEach(function (t) {
			t.addEventListener('click', function () { go(t.dataset.tab); });
		});
		tabBar(app);
		w.addEventListener('hashchange', function () { var h = location.hash.slice(1); if (h && h !== current && views[h] && app.querySelector('.wpbl-view[data-view="' + h + '"]')) go(h); });
		var h = location.hash.slice(1);
		go(views[h] ? h : defaultTab);
	}

	/* ---------------- Small helpers ---------------- */
	function debounce(fn, ms) { var t; return function () { var a = arguments, s = this; clearTimeout(t); t = setTimeout(function () { fn.apply(s, a); }, ms); }; }
	function on(root, evt, sel, fn) {
		root.addEventListener(evt, function (e) {
			var t = e.target.closest(sel);
			if (t && root.contains(t)) fn.call(t, e, t);
		});
	}
	function busy(btn, state) { if (!btn) return; btn.disabled = !!state; btn.classList.toggle('is-loading', !!state); }
	function segValue(root, name) { var b = root.querySelector('[data-seg="' + name + T('"] .is-active')); return b ? b.dataset.v : null; }
	function bindSeg(root, name, cb) {
		on(root, 'click', '[data-seg="' + name + T('"] button'), function (e, b) {
			b.parentNode.querySelectorAll('button').forEach(function (x) { x.classList.toggle('is-active', x === b); });
			cb(b.dataset.v);
		});
	}
	function formData(form) {
		var o = {};
		form.querySelectorAll('[name]').forEach(function (i) {
			if (i.type === 'checkbox') o[i.name] = i.checked ? 1 : 0;
			else if (i.type === 'radio') { if (i.checked) o[i.name] = i.value; }
			else o[i.name] = i.value;
		});
		return o;
	}
	function copy(text) {
		if (navigator.clipboard) navigator.clipboard.writeText(text).then(function () { toast(T('Copiado')); });
	}
	/* Refresh only while the tab is visible */
	function poll(fn, ms) {
		var id = setInterval(function () { if (!d.hidden) fn(); }, ms);
		return function () { clearInterval(id); };
	}

	w.WPBL = {
		D: D, api: api, F: F, H: H, icon: icon, esc: esc, toast: toast, drawer: drawer, closeDrawer: closeDrawer,
		modal: modal, confirm: confirmBox, route: route, go: go, start: start, debounce: debounce, on: on,
		busy: busy, segValue: segValue, bindSeg: bindSeg, formData: formData, copy: copy, poll: poll,
		current: function () { return current; }
	};
})(window, document);
