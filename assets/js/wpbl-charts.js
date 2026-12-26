/*!
 * WPBL Charts – tiny dependency-free SVG charts (line/area, bars, donut, heatmap, sparkline).
 * No CDN, no external library: nothing can fail to load or be blocked by CSP.
 */
(function (w) {
	'use strict';

	/* Translations: Spanish is the original; wpblData.i18n carries the strings of the user's language. */
	var T = w.wpblT = w.wpblT || function (s) {
		var d = w.wpblData && w.wpblData.i18n;
		return d && Object.prototype.hasOwnProperty.call(d, s) ? d[s] : s;
	};

	var NS = 'http://www.w3.org/2000/svg';

	function el(tag, attrs, parent) {
		var n = document.createElementNS(NS, tag);
		if (attrs) {
			for (var k in attrs) {
				if (attrs[k] !== undefined && attrs[k] !== null) n.setAttribute(k, attrs[k]);
			}
		}
		if (parent) parent.appendChild(n);
		return n;
	}

	function esc(s) {
		return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}

	/* ---------- Tooltip (singleton) ---------- */
	var tip = null;
	function tipShow(html, x, y) {
		if (!tip) {
			tip = document.createElement('div');
			tip.className = 'wpbl-tip';
			document.body.appendChild(tip);
		}
		tip.innerHTML = html;
		tip.classList.add('on');
		var r = tip.getBoundingClientRect();
		var left = x + 14, top = y + 14;
		if (left + r.width > window.innerWidth - 8) left = x - r.width - 14;
		if (top + r.height > window.innerHeight - 8) top = y - r.height - 14;
		tip.style.left = Math.max(8, left) + 'px';
		tip.style.top = Math.max(8, top) + 'px';
	}
	function tipHide() {
		if (tip) tip.classList.remove('on');
	}
	function tipRows(title, rows) {
		var h = '<div class="t">' + esc(title) + '</div>';
		rows.forEach(function (r) {
			h += '<div class="r"><span><i style="background:' + esc(r.color || '#94a3b8') + '"></i>' + esc(r.name) + '</span><b>' + esc(r.value) + '</b></div>';
		});
		return h;
	}

	/* ---------- Scales ---------- */
	function niceMax(v) {
		if (!isFinite(v) || v <= 0) return 1;
		var exp = Math.pow(10, Math.floor(Math.log10(v)));
		var f = v / exp;
		var nf = f <= 1 ? 1 : f <= 1.2 ? 1.2 : f <= 1.5 ? 1.5 : f <= 2 ? 2 : f <= 2.5 ? 2.5 : f <= 3 ? 3 : f <= 4 ? 4 : f <= 5 ? 5 : f <= 6 ? 6 : f <= 8 ? 8 : 10;
		return nf * exp;
	}

	function defaultFmt(v) {
		if (v == null || !isFinite(v)) return '—';
		var a = Math.abs(v);
		if (a >= 1e9) return (v / 1e9).toFixed(1).replace(/\.0$/, '') + 'G';
		if (a >= 1e6) return (v / 1e6).toFixed(1).replace(/\.0$/, '') + 'M';
		if (a >= 1e4) return (v / 1e3).toFixed(0) + 'k';
		if (a >= 1e3) return (v / 1e3).toFixed(1).replace(/\.0$/, '') + 'k';
		if (a < 10 && a % 1 !== 0) return v.toFixed(2).replace(/0$/, '');
		return String(Math.round(v * 10) / 10);
	}

	/* ---------- Responsive mount ---------- */
	function mount(container, render) {
		if (!container) return;
		if (container._srmRO) container._srmRO.disconnect();
		var last = 0;
		var draw = function () {
			var wdt = container.clientWidth;
			if (!wdt || wdt === last) return;
			last = wdt;
			container.innerHTML = '';
			try {
				render(wdt);
			} catch (e) {
				container.innerHTML = ('<div class="wpbl-chart-empty">' + T('Chart error') + '</div>');
				if (w.console) console.error(e);
			}
		};
		draw();
		if (w.ResizeObserver) {
			var t = null;
			container._srmRO = new ResizeObserver(function () {
				clearTimeout(t);
				t = setTimeout(draw, 60);
			});
			container._srmRO.observe(container);
		}
	}

	function empty(container, text, h) {
		container.innerHTML = '<div class="wpbl-chart-empty" style="min-height:' + (h || 160) + 'px">' + esc(text || T('Sin datos todavía')) + '</div>';
	}

	/* ==========================================================
	 * Line / area chart (single y-axis; multi-series allowed)
	 * opts: { x:[], series:[{name,color,data,area,dash,hidden}], height, yMax, yMin,
	 *         yFmt, xFmt, tipTitle, refs:[{y,label,color}], stacked, emptyText }
	 * ========================================================== */
	function line(container, opts) {
		var H = opts.height || 220;
		var xs = opts.x || [];
		var series = (opts.series || []).filter(function (s) { return !s.hidden; });
		var hasData = xs.length > 1 && series.some(function (s) { return (s.data || []).some(function (v) { return v != null; }); });
		if (!hasData) return empty(container, opts.emptyText, H);
		var yFmt = opts.yFmt || defaultFmt;
		var xFmt = opts.xFmt || function (v) { return v; };

		mount(container, function (W) {
			var m = { l: 46, r: 14, t: 12, b: 26 };
			var iw = W - m.l - m.r, ih = H - m.t - m.b;
			var n = xs.length;

			// Stack if requested.
			var drawn = series.map(function (s) { return { s: s, base: null, top: s.data.slice() }; });
			if (opts.stacked) {
				var acc = new Array(n).fill(0);
				drawn.forEach(function (d) {
					d.base = acc.slice();
					d.top = d.s.data.map(function (v, i) { acc[i] += (v || 0); return acc[i]; });
				});
			}
			var maxV = 0, minV = Infinity;
			drawn.forEach(function (d) { d.top.forEach(function (v) { if (v != null) { maxV = Math.max(maxV, v); minV = Math.min(minV, v); } }); });
			(opts.refs || []).forEach(function (r) { if (r.y != null) maxV = Math.max(maxV, r.y); });
			var yMax = opts.yMax != null ? opts.yMax : niceMax(maxV * 1.08);
			var yMin = opts.yMin != null ? opts.yMin : 0;
			if (yMax <= yMin) yMax = yMin + 1;

			var X = function (i) { return m.l + (n === 1 ? iw / 2 : (i / (n - 1)) * iw); };
			var Y = function (v) { return m.t + ih - ((Math.max(yMin, Math.min(yMax, v)) - yMin) / (yMax - yMin)) * ih; };

			var svg = el('svg', { viewBox: '0 0 ' + W + ' ' + H, height: H, role: 'img', 'aria-label': opts.ariaLabel || '' });
			container.appendChild(svg);

			// Grid + y labels.
			var g = el('g', { class: 'grid' }, svg);
			var ga = el('g', { class: 'axis' }, svg);
			var ticks = 4;
			for (var k = 0; k <= ticks; k++) {
				var v = yMin + (yMax - yMin) * (k / ticks);
				var yy = Math.round(Y(v)) + 0.5;
				el('line', { x1: m.l, x2: W - m.r, y1: yy, y2: yy }, g);
				var tx = el('text', { x: m.l - 8, y: yy + 4, 'text-anchor': 'end' }, ga);
				tx.textContent = yFmt(v, true);
			}
			// X labels.
			var xt = Math.min(n, Math.max(2, Math.floor(iw / 110)));
			for (var j = 0; j < xt; j++) {
				var idx = Math.round((j / (xt - 1)) * (n - 1));
				var t2 = el('text', { x: X(idx), y: H - 6, 'text-anchor': j === 0 ? 'start' : j === xt - 1 ? 'end' : 'middle' }, ga);
				t2.textContent = xFmt(xs[idx], 'axis');
			}

			// Defs for gradients.
			var defs = el('defs', null, svg);
			var uid = 'g' + Math.random().toString(36).slice(2, 8);

			drawn.forEach(function (d, si) {
				var s = d.s;
				var segs = [], cur = [];
				d.top.forEach(function (v, i) {
					if (s.data[i] == null) { if (cur.length) segs.push(cur); cur = []; return; }
					cur.push(i);
				});
				if (cur.length) segs.push(cur);

				if (s.area || opts.stacked) {
					var gid = uid + si;
					var lg = el('linearGradient', { id: gid, x1: 0, y1: 0, x2: 0, y2: 1 }, defs);
					el('stop', { offset: '0%', 'stop-color': s.color, 'stop-opacity': opts.stacked ? 0.55 : 0.22 }, lg);
					el('stop', { offset: '100%', 'stop-color': s.color, 'stop-opacity': opts.stacked ? 0.35 : 0.02 }, lg);
					segs.forEach(function (sg) {
						var p = '';
						sg.forEach(function (i, q) { p += (q ? 'L' : 'M') + X(i).toFixed(1) + ',' + Y(d.top[i]).toFixed(1); });
						for (var q = sg.length - 1; q >= 0; q--) {
							var i = sg[q];
							p += 'L' + X(i).toFixed(1) + ',' + Y(d.base ? d.base[i] : yMin).toFixed(1);
						}
						el('path', { d: p + 'Z', fill: 'url(#' + gid + ')', stroke: 'none' }, svg);
					});
				}
				segs.forEach(function (sg) {
					var p = '';
					sg.forEach(function (i, q) { p += (q ? 'L' : 'M') + X(i).toFixed(1) + ',' + Y(d.top[i]).toFixed(1); });
					if (sg.length === 1) {
						el('circle', { cx: X(sg[0]), cy: Y(d.top[sg[0]]), r: 3, fill: s.color }, svg);
					} else {
						el('path', { d: p, fill: 'none', stroke: s.color, 'stroke-width': s.width || 2, 'stroke-linejoin': 'round', 'stroke-linecap': 'round', 'stroke-dasharray': s.dash ? '5 4' : null }, svg);
					}
				});
			});

			// Reference lines (thresholds, capacity…).
			(opts.refs || []).forEach(function (r) {
				if (r.y == null || r.y > yMax || r.y < yMin) return;
				var yy = Y(r.y);
				el('line', { class: 'ref', x1: m.l, x2: W - m.r, y1: yy, y2: yy, stroke: r.color || '#94a3b8' }, svg);
				if (r.label) {
					var tl = el('text', { class: 'ref-label', x: W - m.r - 2, y: yy - 4, 'text-anchor': 'end', fill: r.color || '#64748b' }, svg);
					tl.textContent = r.label;
				}
			});

			// Hover layer.
			var hx = el('line', { class: 'xhair', y1: m.t, y2: m.t + ih, x1: -10, x2: -10 }, svg);
			var dots = drawn.map(function (d) { return el('circle', { r: 4, fill: d.s.color, stroke: '#fff', 'stroke-width': 2, cx: -10, cy: -10 }, svg); });
			var hit = el('rect', { x: m.l, y: m.t, width: iw, height: ih, fill: 'transparent' }, svg);
			var move = function (ev) {
				var rect = svg.getBoundingClientRect();
				var px = (ev.clientX - rect.left) * (W / rect.width);
				var i = Math.round(((px - m.l) / iw) * (n - 1));
				i = Math.max(0, Math.min(n - 1, i));
				hx.setAttribute('x1', X(i)); hx.setAttribute('x2', X(i));
				var rows = [];
				drawn.forEach(function (d, si) {
					var v = d.s.data[i];
					if (v == null) { dots[si].setAttribute('cx', -10); return; }
					dots[si].setAttribute('cx', X(i)); dots[si].setAttribute('cy', Y(d.top[i]));
					rows.push({ name: d.s.name, color: d.s.color, value: (d.s.fmt || yFmt)(v) });
				});
				if (opts.extraTip) rows = rows.concat(opts.extraTip(i) || []);
				tipShow(tipRows(opts.tipTitle ? opts.tipTitle(xs[i], i) : xFmt(xs[i], 'tip'), rows), ev.clientX, ev.clientY);
			};
			hit.addEventListener('mousemove', move);
			hit.addEventListener('mouseleave', function () {
				tipHide();
				hx.setAttribute('x1', -10); hx.setAttribute('x2', -10);
				dots.forEach(function (d) { d.setAttribute('cx', -10); });
			});
		});
	}

	/* ==========================================================
	 * Vertical bars (stacked or single), band scale.
	 * opts: { labels:[], series:[{name,color,data}], height, stacked, yFmt, tipTitle(i), xFmt(label,i) }
	 * ========================================================== */
	function bars(container, opts) {
		var H = opts.height || 220;
		var labels = opts.labels || [];
		var series = (opts.series || []).filter(function (s) { return !s.hidden; });
		var total = 0;
		series.forEach(function (s) { (s.data || []).forEach(function (v) { total += v || 0; }); });
		if (!labels.length || total <= 0) return empty(container, opts.emptyText, H);
		var yFmt = opts.yFmt || defaultFmt;

		mount(container, function (W) {
			var m = { l: 46, r: 10, t: 12, b: 26 };
			var iw = W - m.l - m.r, ih = H - m.t - m.b;
			var n = labels.length;
			var sums = labels.map(function (_, i) {
				return opts.stacked ? series.reduce(function (a, s) { return a + (s.data[i] || 0); }, 0) : Math.max.apply(null, series.map(function (s) { return s.data[i] || 0; }));
			});
			var yMax = opts.yMax || niceMax(Math.max.apply(null, sums) * 1.08);
			var band = iw / n;
			var bw = Math.max(2, Math.min(38, band * (n > 40 ? 0.78 : 0.66)));
			var Y = function (v) { return m.t + ih - (v / yMax) * ih; };

			var svg = el('svg', { viewBox: '0 0 ' + W + ' ' + H, height: H, role: 'img' });
			container.appendChild(svg);
			var g = el('g', { class: 'grid' }, svg);
			var ga = el('g', { class: 'axis' }, svg);
			for (var k = 0; k <= 4; k++) {
				var v = yMax * (k / 4);
				var yy = Math.round(Y(v)) + 0.5;
				el('line', { x1: m.l, x2: W - m.r, y1: yy, y2: yy }, g);
				var t = el('text', { x: m.l - 8, y: yy + 4, 'text-anchor': 'end' }, ga);
				t.textContent = yFmt(v, true);
			}
			var step = Math.max(1, Math.ceil(n / Math.max(2, Math.floor(iw / 64))));
			labels.forEach(function (lb, i) {
				if (i % step !== 0) return;
				var tt = el('text', { x: m.l + band * i + band / 2, y: H - 6, 'text-anchor': 'middle' }, ga);
				tt.textContent = opts.xFmt ? opts.xFmt(lb, i) : lb;
			});

			var hl = el('rect', { x: -100, y: m.t, width: band, height: ih, fill: '#0f172a', opacity: 0.04, rx: 4 }, svg);
			labels.forEach(function (lb, i) {
				var x = m.l + band * i + (band - bw) / 2;
				var acc = 0;
				series.forEach(function (s, si) {
					var val = s.data[i] || 0;
					if (val <= 0) return;
					var y0 = opts.stacked ? Y(acc) : Y(0);
					acc += val;
					var y1 = opts.stacked ? Y(acc) : Y(val);
					var h = Math.max(1, y0 - y1);
					// 2px surface gap between stacked segments.
					var gap = opts.stacked && acc !== val ? 2 : 0;
					el('rect', { x: x, y: y1, width: bw, height: Math.max(1, h - gap), rx: Math.min(3, bw / 3), fill: s.color }, svg);
				});
			});
			var hit = el('rect', { x: m.l, y: m.t, width: iw, height: ih, fill: 'transparent' }, svg);
			hit.addEventListener('mousemove', function (ev) {
				var rect = svg.getBoundingClientRect();
				var px = (ev.clientX - rect.left) * (W / rect.width);
				var i = Math.max(0, Math.min(n - 1, Math.floor((px - m.l) / band)));
				hl.setAttribute('x', m.l + band * i);
				var rows = series.map(function (s) { return { name: s.name, color: s.color, value: (s.fmt || yFmt)(s.data[i] || 0) }; });
				if (opts.stacked && series.length > 1) rows.push({ name: T('Total'), color: 'transparent', value: yFmt(sums[i]) });
				tipShow(tipRows(opts.tipTitle ? opts.tipTitle(labels[i], i) : labels[i], rows), ev.clientX, ev.clientY);
				if (opts.onHover) opts.onHover(i);
			});
			hit.addEventListener('mouseleave', function () { tipHide(); hl.setAttribute('x', -100); });
			if (opts.onClick) {
				hit.style.cursor = 'pointer';
				hit.addEventListener('click', function (ev) {
					var rect = svg.getBoundingClientRect();
					var px = (ev.clientX - rect.left) * (W / rect.width);
					opts.onClick(Math.max(0, Math.min(n - 1, Math.floor((px - m.l) / band))));
				});
			}
		});
	}

	/* ==========================================================
	 * Donut. opts: { items:[{label,value,color}], size, center:{value,label}, fmt }
	 * ========================================================== */
	function donut(container, opts) {
		var items = (opts.items || []).filter(function (i) { return i.value > 0; });
		var size = opts.size || 170;
		var total = items.reduce(function (a, b) { return a + b.value; }, 0);
		if (!total) return empty(container, opts.emptyText, size);
		var fmt = opts.fmt || defaultFmt;
		container.innerHTML = '';
		container.style.height = size + 'px';
		var svg = el('svg', { viewBox: '0 0 ' + size + ' ' + size, width: size, height: size, role: 'img' });
		container.appendChild(svg);
		var cx = size / 2, cy = size / 2, R = size / 2 - 4, r = R * 0.64;
		var a0 = -Math.PI / 2;
		items.forEach(function (it) {
			var frac = it.value / total;
			var a1 = a0 + frac * Math.PI * 2;
			var path;
			if (frac >= 0.9999) {
				path = 'M' + cx + ',' + (cy - R) + 'A' + R + ',' + R + ' 0 1 1 ' + (cx - 0.01) + ',' + (cy - R) + 'L' + (cx - 0.01) + ',' + (cy - r) + 'A' + r + ',' + r + ' 0 1 0 ' + cx + ',' + (cy - r) + 'Z';
			} else {
				var large = a1 - a0 > Math.PI ? 1 : 0;
				var p = function (rad, a) { return (cx + rad * Math.cos(a)).toFixed(2) + ',' + (cy + rad * Math.sin(a)).toFixed(2); };
				path = 'M' + p(R, a0) + 'A' + R + ',' + R + ' 0 ' + large + ' 1 ' + p(R, a1) + 'L' + p(r, a1) + 'A' + r + ',' + r + ' 0 ' + large + ' 0 ' + p(r, a0) + 'Z';
			}
			var seg = el('path', { d: path, fill: it.color, stroke: '#fff', 'stroke-width': 2 }, svg);
			seg.addEventListener('mousemove', function (ev) {
				tipShow(tipRows(it.label, [{ name: fmt(it.value), color: it.color, value: Math.round(frac * 1000) / 10 + '%' }]), ev.clientX, ev.clientY);
			});
			seg.addEventListener('mouseleave', tipHide);
			if (opts.onClick) { seg.style.cursor = 'pointer'; seg.addEventListener('click', function () { opts.onClick(it); }); }
			a0 = a1;
		});
		if (opts.center) {
			var c = document.createElement('div');
			c.className = 'wpbl-donut-center';
			c.innerHTML = '<div><b>' + esc(opts.center.value) + '</b><small>' + esc(opts.center.label) + '</small></div>';
			container.appendChild(c);
		}
	}

	/* ==========================================================
	 * Heatmap (rows × 24 hours). Sequential single hue.
	 * opts: { rows:[label], data:[[...24]], color:[r,g,b], fmt, tipTitle(r,h) }
	 * ========================================================== */
	function heat(container, opts) {
		var rows = opts.rows || [];
		var data = opts.data || [];
		var max = 0;
		data.forEach(function (r) { r.forEach(function (v) { max = Math.max(max, v || 0); }); });
		if (!max) return empty(container, opts.emptyText, 180);
		var rgb = opts.color || [37, 125, 224];
		var fmt = opts.fmt || defaultFmt;
		var h = '<div class="wpbl-heat"><div></div>';
		for (var c = 0; c < 24; c++) h += '<div class="hl">' + (c % 3 === 0 ? c : '') + '</div>';
		rows.forEach(function (lb, ri) {
			h += '<div class="lbl">' + esc(lb) + '</div>';
			for (var hh = 0; hh < 24; hh++) {
				var v = (data[ri] && data[ri][hh]) || 0;
				var a = v ? (0.12 + 0.88 * Math.pow(v / max, 0.7)) : 0;
				h += '<div class="c" data-r="' + ri + '" data-h="' + hh + '" data-v="' + v + '" style="' + (v ? 'background:rgba(' + rgb.join(',') + ',' + a.toFixed(3) + ')' : '') + '"></div>';
			}
		});
		h += '</div><div class="wpbl-heat-scale wpbl-mt"><span>' + esc(opts.lowLabel || T('Menos')) + '</span>';
		[0.12, 0.35, 0.6, 0.85, 1].forEach(function (a) { h += '<i style="background:rgba(' + rgb.join(',') + ',' + a + ')"></i>'; });
		h += '<span>' + esc(opts.highLabel || T('Más')) + '</span></div>';
		container.innerHTML = h;
		container.querySelectorAll('.c').forEach(function (cell) {
			cell.addEventListener('mousemove', function (ev) {
				var r = +cell.dataset.r, hr = +cell.dataset.h;
				tipShow(tipRows(opts.tipTitle ? opts.tipTitle(r, hr) : rows[r] + ' ' + hr + ':00', [{ name: opts.valueLabel || T('Peticiones'), color: 'rgb(' + rgb.join(',') + ')', value: fmt(+cell.dataset.v) }]), ev.clientX, ev.clientY);
			});
			cell.addEventListener('mouseleave', tipHide);
		});
	}

	/* ---------- Sparkline ---------- */
	function spark(container, data, color) {
		data = (data || []).map(function (v) { return v == null ? null : +v; });
		var vals = data.filter(function (v) { return v != null; });
		if (vals.length < 2) { container.innerHTML = ''; return; }
		var W = 92, H = 34, max = Math.max.apply(null, vals), min = Math.min.apply(null, vals);
		if (max === min) { max += 1; min -= 1; }
		var X = function (i) { return (i / (data.length - 1)) * (W - 2) + 1; };
		var Y = function (v) { return H - 2 - ((v - min) / (max - min)) * (H - 4); };
		var p = '', started = false;
		data.forEach(function (v, i) {
			if (v == null) return;
			p += (started ? 'L' : 'M') + X(i).toFixed(1) + ',' + Y(v).toFixed(1);
			started = true;
		});
		container.innerHTML = '';
		var svg = el('svg', { viewBox: '0 0 ' + W + ' ' + H, width: W, height: H, 'aria-hidden': 'true' });
		el('path', { d: p + 'L' + X(data.length - 1) + ',' + H + 'L' + X(0) + ',' + H + 'Z', fill: color, opacity: 0.1 }, svg);
		el('path', { d: p, fill: 'none', stroke: color, 'stroke-width': 1.75, 'stroke-linejoin': 'round', 'stroke-linecap': 'round' }, svg);
		container.appendChild(svg);
	}

	w.WPBLCharts = { line: line, bars: bars, donut: donut, heat: heat, spark: spark, fmt: defaultFmt, tipShow: tipShow, tipHide: tipHide, esc: esc };
})(window);
