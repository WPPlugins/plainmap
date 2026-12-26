/*
 * The map a visitor sees: plain SVG drawn from an outline file, coloured by value, with a legend, a tooltip,
 * a sortable table view and keyboard use. No libraries, no requests to any server.
 *
 * The server prints each map as a box holding a plain table (so the numbers exist without this script and for
 * search engines). This script reads that table and the box's data-plainmap settings, then replaces the box's
 * contents with the map. Another script can listen for the "plainmap:ready" and "plainmap:select" events that
 * the box dispatches (both bubble).
 */
(function (g) {
	"use strict";

	var NS = "http://www.w3.org/2000/svg";
	var seq = 0;
	var shapes = (g.PlainmapShapes = g.PlainmapShapes || {});

	/* ---------- small helpers ---------- */

	function esc(s) {
		return String(s).replace(/[&<>"']/g, function (c) {
			return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
		});
	}
	// Only web, mail and same-site addresses are ever followed or shown as links.
	function safeUrl(u) {
		u = String(u || "").trim();
		return /^(https?:\/\/|mailto:|\/(?![\/\\])|\.\.?\/|#)/i.test(u) ? u : "";
	}
	function sprintf(tpl, args) {
		return String(tpl).replace(/%(\d)\$s|%s/g, function (m, n) {
			return args[n ? n - 1 : 0];
		});
	}
	function rgbOf(h) {
		h = h.replace("#", "");
		return [0, 2, 4].map(function (i) {
			return parseInt(h.substr(i, 2), 16);
		});
	}
	function css(c) {
		return "rgb(" + c.map(Math.round).join(",") + ")";
	}
	function at(ramp, t) {
		t = Math.max(0, Math.min(1, t)) * (ramp.length - 1);
		var i = Math.min(ramp.length - 2, Math.floor(t));
		var f = t - i;
		var a = ramp[i];
		var b = ramp[i + 1];
		return [a[0] + (b[0] - a[0]) * f, a[1] + (b[1] - a[1]) * f, a[2] + (b[2] - a[2]) * f];
	}
	// Digits grouped in threes with the site's separators; decimals fixed.
	function numberFormatter(o) {
		var dec = o.dec || 0;
		var f = function (v) {
			var neg = v < 0;
			var s = Math.abs(v).toFixed(dec).split(".");
			s[0] = s[0].replace(/\B(?=(\d{3})+(?!\d))/g, o.ts);
			return (neg ? "-" : "") + o.pre + s.join(dec ? o.ds : "") + o.suf;
		};
		f.o = o;
		return f;
	}
	// The same format with at most `dec` decimals (all of them when the owner fixed the decimals), and without its suffix when `bare` (a range or a scale prints the unit once).
	function fmtAt(f, dec, bare) {
		var o = f.o;
		return o ? numberFormatter({ pre: o.pre, suf: bare ? "" : o.suf, dec: o.fix ? o.dec : Math.min(dec, o.dec || 0), ts: o.ts, ds: o.ds }) : f;
	}

	// The largest sub-path decides where a region "is" (France has Guiana, the US has islands).
	function geom(d) {
		var best = null;
		d.split("M").forEach(function (sp) {
			var n = sp.match(/-?\d*\.?\d+/g);
			if (!n || n.length < 4) return;
			var x0 = 1e9, y0 = 1e9, x1 = -1e9, y1 = -1e9;
			for (var i = 0; i + 1 < n.length; i += 2) {
				var x = +n[i], y = +n[i + 1];
				if (x < x0) x0 = x;
				if (x > x1) x1 = x;
				if (y < y0) y0 = y;
				if (y > y1) y1 = y;
			}
			var a = (x1 - x0) * (y1 - y0);
			if (!best || a > best.a) best = { a: a, x0: x0, y0: y0, x1: x1, y1: y1 };
		});
		best = best || { a: 0, x0: 0, y0: 0, x1: 0, y1: 0 };
		best.cx = (best.x0 + best.x1) / 2;
		best.cy = (best.y0 + best.y1) / 2;
		return best;
	}
	// The outline carries its frame (bb: the land that is more than a speck). A region that has a figure but lies outside it
	// (a Pacific island) widens the frame just enough to take it in. The frame is padded evenly and widened to the stage's aspect.
	function frame(sh, shown) {
		var b = sh.bb || { x: 0, y: 0, w: sh.w, h: sh.h };
		var x0 = b.x, y0 = b.y, x1 = b.x + b.w, y1 = b.y + b.h;
		shown.forEach(function (g) {
			x0 = Math.min(x0, g.x0);
			y0 = Math.min(y0, g.y0);
			x1 = Math.max(x1, g.x1);
			y1 = Math.max(y1, g.y1);
		});
		var pad = Math.max(x1 - x0, y1 - y0) * 0.03;
		var w = x1 - x0 + 2 * pad;
		var h = y1 - y0 + 2 * pad;
		var a = Math.max(1.5, Math.min(2.3, w / h));
		var x = x0 - pad;
		var y = y0 - pad;
		if (w / h < a) {
			x -= (h * a - w) / 2;
			w = h * a;
		} else {
			y -= (w / a - h) / 2;
			h = w / a;
		}
		return { vb: [x, y, w, h], aspect: a };
	}

	/* ---------- the map ---------- */

	function create(host, hooks) {
		hooks = hooks || {};
		var doc = host.ownerDocument;
		var win = doc.defaultView || g;
		var id = ++seq;
		var cfg = null;
		var shape = null;
		var regs = [];
		var byId = {};
		var paths = {};
		var ramp = [];
		var st = { sel: null, cur: null, view: "map", sort: "value", dir: -1, parked: false };

		function node(tag, attrs) {
			var e = doc.createElementNS(NS, tag);
			for (var k in attrs) e.setAttribute(k, attrs[k]);
			return e;
		}

		host.className = (host.className.replace(/\bplainmap-on\b/g, "") + " plainmap-on").trim();
		host.innerHTML =
			'<div class="plainmap-head"><div class="plainmap-heading"><p class="plainmap-title"></p><p class="plainmap-caption"></p></div>' +
			'<div class="plainmap-views" role="group"><button type="button" class="plainmap-view" data-view="map"></button><button type="button" class="plainmap-view" data-view="table"></button></div></div>' +
			'<div class="plainmap-stage" tabindex="-1">' +
			'<div class="plainmap-mapview"><svg class="plainmap-svg" role="group" tabindex="-1"></svg><div class="plainmap-tip" hidden></div></div>' +
			'<div class="plainmap-tableview" hidden></div></div>' +
			'<div class="plainmap-foot"><div class="plainmap-legend"></div></div>';
		var stage = host.querySelector(".plainmap-stage");
		var svg = host.querySelector(".plainmap-svg");
		var tip = host.querySelector(".plainmap-tip");
		var mapview = host.querySelector(".plainmap-mapview");
		var tableview = host.querySelector(".plainmap-tableview");
		var legend = host.querySelector(".plainmap-legend");
		var elTitle = host.querySelector(".plainmap-title");
		var elCap = host.querySelector(".plainmap-caption");
		var views = host.querySelector(".plainmap-views");
		var live = doc.createElement("div");
		live.className = "plainmap-live";
		live.setAttribute("role", "status");
		host.appendChild(live);

		var gRegs = node("g", {});
		var gOv = node("g", { class: "plainmap-ov" });
		var hovO = node("path", { class: "plainmap-o plainmap-o-out" });
		var hovI = node("path", { class: "plainmap-o plainmap-o-in" });
		var selO = node("path", { class: "plainmap-o plainmap-o-out plainmap-o-sel" });
		var selI = node("path", { class: "plainmap-o plainmap-o-in plainmap-o-sel" });
		var defs = node("defs", {});
		var pat = node("pattern", { id: "plainmap-hatch-" + id, width: 9, height: 9, patternUnits: "userSpaceOnUse", patternTransform: "rotate(45)" });
		pat.appendChild(node("rect", { width: 9, height: 9, class: "plainmap-hatch-bg" }));
		pat.appendChild(node("line", { x1: 0, y1: 0, x2: 0, y2: 9, class: "plainmap-hatch-ln" }));
		defs.appendChild(pat);
		[hovO, hovI, selO, selI].forEach(function (p) {
			gOv.appendChild(p);
		});
		svg.appendChild(defs);
		svg.appendChild(gRegs);
		svg.appendChild(gOv);

		function t(key) {
			return (cfg.i18n && cfg.i18n[key]) || key;
		}
		function valueOf(rid) {
			var v = cfg.values[rid];
			return v == null ? null : v;
		}
		function none() {
			return cfg.none || t("noData");
		}
		function count(n) {
			// the page prints the phrase with WordPress's plural forms; the Maps screen's preview has none and joins the words
			return cfg.count && n === cfg.countN ? cfg.count : n + " " + (n === 1 ? cfg.noun : cfg.plural);
		}
		// A whole number carries no decimals even when the other figures do (the table keeps them aligned).
		function fig(v, bare) {
			return fmtAt(cfg.fmt, v % 1 ? 9 : 0, bare)(v);
		}
		function label(r) {
			var v = valueOf(r.id);
			var s = r.name + ", " + (v == null ? none() : fig(v));
			if (cfg.notes[r.id]) s += ", " + cfg.notes[r.id];
			return s;
		}
		function linkOf(rid) {
			return cfg.mode === "link" ? safeUrl(cfg.links[rid]) : "";
		}

		/* ---- the shape ---- */
		// The frame follows the figures: a region outside the outline's own frame is taken in when it has one.
		function fit() {
			var fr = frame(
				shape,
				regs
					.filter(function (r) {
						return valueOf(r.id) != null;
					})
					.map(function (r) {
						return r.g;
					})
			);
			var vb = fr.vb
				.map(function (v) {
					return Math.round(v * 10) / 10;
				})
				.join(" ");
			if (svg.getAttribute("viewBox") === vb) return;
			svg.setAttribute("viewBox", vb);
			stage.style.setProperty("--plainmap-aspect", fr.aspect.toFixed(3));
		}
		function build() {
			gRegs.textContent = "";
			regs = [];
			byId = {};
			paths = {};
			shape.r.forEach(function (row) {
				var r = { id: row[0], name: row[1], d: row[2] };
				r.g = geom(r.d);
				regs.push(r);
				byId[r.id] = r;
				var p = node("path", { class: "plainmap-reg", d: r.d, role: "button", tabindex: "-1" });
				p.setAttribute("data-id", r.id);
				paths[r.id] = p;
				gRegs.appendChild(p);
			});
			st.sel = null;
			st.cur = null;
			setOv(hovO, hovI, null);
			setOv(selO, selI, null);
		}
		function setOv(o, i, rid) {
			var d = rid && byId[rid] ? byId[rid].d : "";
			o.setAttribute("d", d);
			i.setAttribute("d", d);
		}

		/* ---- colour ---- */
		function stats() {
			var ids = Object.keys(cfg.values).filter(function (k) {
				return byId[k] && cfg.values[k] != null;
			});
			var xs = ids.map(function (k) {
				return cfg.values[k];
			});
			var min = Math.min.apply(0, xs);
			var max = Math.max.apply(0, xs);
			var o = { ids: ids, min: min, max: max, span: max - min, n: xs.length, cuts: [], ranges: [], ints: xs.every(function (x) { return x % 1 === 0; }) };
			if (cfg.steps && o.n && o.span) {
				// Five classes with about the same number of regions in each, so one big figure does not wash out the rest.
				var sorted = xs.slice().sort(function (a, b) {
					return a - b;
				});
				var uniq = sorted.filter(function (x, i) {
					return !i || x !== sorted[i - 1];
				});
				var cuts =
					uniq.length <= 5
						? uniq.slice(0, -1)
						: [1, 2, 3, 4].map(function (k) {
								return sorted[Math.ceil((sorted.length * k) / 5) - 1];
						  });
				o.cuts = cuts.filter(function (c, i) {
					return c < max && (!i || c !== cuts[i - 1]);
				});
				var r = o.cuts.map(function () {
					return null;
				}).concat([null]);
				xs.forEach(function (x) {
					var i = o.cuts.filter(function (c) {
						return c < x;
					}).length;
					r[i] = r[i] ? [Math.min(r[i][0], x), Math.max(r[i][1], x)] : [x, x];
				});
				o.ranges = r.filter(Boolean);
				o.cuts = o.cuts.slice(0, o.ranges.length - 1);
			}
			return o;
		}
		function tOf(v, s) {
			if (!s.span) return 0.7;
			if (!cfg.steps) return (v - s.min) / s.span;
			var i = s.cuts.filter(function (c) {
				return c < v;
			}).length;
			return s.ranges.length > 1 ? i / (s.ranges.length - 1) : 0.7;
		}
		function colourOf(rid, s) {
			var v = valueOf(rid);
			return v == null ? null : css(at(ramp, tOf(v, s)));
		}

		function paint() {
			var s = stats();
			ramp = cfg.colors.map(rgbOf);
			regs.forEach(function (r) {
				var p = paths[r.id];
				var c = colourOf(r.id, s);
				var has = valueOf(r.id) != null;
				var link = linkOf(r.id);
				p.style.fill = c || "url(#plainmap-hatch-" + id + ")";
				if (c) p.style.setProperty("--plainmap-c", c);
				else p.style.removeProperty("--plainmap-c");
				p.setAttribute("aria-label", label(r));
				p.setAttribute("role", link ? "link" : "button");
				if (link) p.removeAttribute("aria-pressed");
				else p.setAttribute("aria-pressed", String(st.sel === r.id));
				p.classList.toggle("is-nodata", !has);
				r.nav = has;
			});
			elTitle.textContent = cfg.title;
			elTitle.hidden = !cfg.title;
			elCap.textContent = cfg.caption || "";
			elCap.hidden = !cfg.caption;
			views.setAttribute("aria-label", t("showAs"));
			[].forEach.call(views.querySelectorAll("button"), function (b) {
				var v = b.getAttribute("data-view");
				b.textContent = t(v === "map" ? "mapView" : "tableView");
				b.setAttribute("aria-pressed", String(st.view === v));
			});
			drawLegend(s);
			marks();
			svg.setAttribute("aria-label", sprintf(t("mapLabel"), [cfg.title || cfg.legend || cfg.plural, count(s.n), cfg.plural]));
			if (!st.cur || !byId[st.cur] || !byId[st.cur].nav) st.cur = centreMost();
			rove();
		}
		// A region too small to see is drawn with a thick stroke in its own colour: a dot.
		function marks() {
			var m = svg.getScreenCTM();
			if (!m) return;
			regs.forEach(function (r) {
				paths[r.id].classList.toggle("is-tiny", r.nav && Math.max(r.g.x1 - r.g.x0, r.g.y1 - r.g.y0) * m.a < 6);
			});
		}
		function centreMost() {
			var cx = shape.w / 2, cy = shape.h / 2, best = null, bd = 1e12;
			regs.forEach(function (r) {
				if (!r.nav) return;
				var d = Math.pow(r.g.cx - cx, 2) + Math.pow(r.g.cy - cy, 2);
				if (d < bd) {
					bd = d;
					best = r.id;
				}
			});
			return best;
		}
		function rove() {
			regs.forEach(function (r) {
				paths[r.id].setAttribute("tabindex", r.id === st.cur && r.nav && !st.parked ? "0" : "-1");
			});
		}

		function drawLegend(s) {
			var h = '<div class="plainmap-lt">' + esc(cfg.legend || cfg.title) + "</div>";
			if (!s.n) h += '<div class="plainmap-note">' + esc(t("noFigures")) + "</div>";
			else if (!s.span) h += '<div class="plainmap-steps"><div><i style="background:' + css(at(ramp, 0.7)) + '"></i>' + esc(fig(s.min)) + "</div></div>";
			else if (cfg.steps) {
				h += '<div class="plainmap-steps">';
				s.ranges.forEach(function (rg, i) {
					var c = css(at(ramp, s.ranges.length > 1 ? i / (s.ranges.length - 1) : 0.7));
					h += '<div><i style="background:' + c + '"></i>' + (rg[0] === rg[1] ? esc(fig(rg[0])) : esc(fig(rg[0], 1)) + "&ndash;" + esc(fig(rg[1]))) + "</div>";
				});
				h += "</div>";
			} else {
				var pw = Math.pow(10, Math.floor(Math.log(s.span) / Math.LN10) - 1);
				var q = s.ints ? Math.max(1, pw) : pw;
				var ticks = [0, 0.25, 0.5, 0.75, 1].map(function (k) {
					return k === 0 ? s.min : k === 1 ? s.max : Math.round((s.min + s.span * k) / q) * q;
				});
				// the decimals the spread can tell apart; the unit once, on the last tick
				var dp = Math.max(0, 1 - Math.floor(Math.log(s.span) / Math.LN10));
				h += '<div class="plainmap-bar" style="background:linear-gradient(90deg,' + ramp.map(css).join(",") + ')"></div><div class="plainmap-ends">' + ticks.map(function (x, i) {
					return "<span>" + esc(fmtAt(cfg.fmt, dp, i < 4)(x)) + "</span>";
				}).join("") + "</div>";
			}
			h += '<div class="plainmap-none"><i></i>' + esc(none()) + "</div>";
			legend.innerHTML = h;
		}

		/* ---- tooltip ---- */
		function showTip(r, e) {
			var v = valueOf(r.id);
			var note = cfg.notes[r.id];
			var o = cfg.fmt.o || {};
			var unit = cfg.legend && !o.pre && !o.suf ? ' <span class="plainmap-tu">' + esc(cfg.legend) + "</span>" : "";
			var shown = v == null ? '<span class="plainmap-fig plainmap-fig-none">' + esc(none()) + "</span>" : '<span class="plainmap-fig">' + esc(fig(v)) + "</span>" + unit;
			tip.innerHTML = '<b class="plainmap-tn">' + esc(r.name) + "</b><span>" + shown + "</span>" + (note ? '<span class="plainmap-tnote">' + esc(note) + "</span>" : "");
			tip.hidden = false;
			var box = mapview.getBoundingClientRect();
			var tw = tip.offsetWidth, th = tip.offsetHeight, x, y;
			var mouse = e && e.clientX != null && e.type !== "focus" && e.pointerType !== "touch";
			if (mouse) {
				x = e.clientX - box.left + 14;
				y = e.clientY - box.top + 16;
				if (x + tw > box.width - 4) x = e.clientX - box.left - tw - 14;
				if (y + th > box.height - 4) y = e.clientY - box.top - th - 12;
			} else {
				var bb = paths[r.id].getBoundingClientRect();
				x = bb.left + bb.width / 2 - box.left - tw / 2;
				y = bb.top - box.top - th - 6;
				if (y < 4) y = bb.bottom - box.top + 6;
				x = Math.min(x, box.width - tw - 4);
				y = Math.min(y, box.height - th - 4); // neither above nor below fits on a small map: stay inside it
			}
			tip.style.transform = "translate(" + Math.max(4, Math.round(x)) + "px," + Math.max(4, Math.round(y)) + "px)";
		}
		function hideTip() {
			tip.hidden = true;
		}
		function hover(rid, e) {
			if (!byId[rid]) return;
			setOv(hovO, hovI, rid);
			showTip(byId[rid], e);
		}
		function leave() {
			setOv(hovO, hovI, null);
			if (st.sel && byId[st.sel]) showTip(byId[st.sel], null);
			else hideTip();
		}

		/* ---- selection ---- */
		function select(rid) {
			st.sel = rid && st.sel !== rid ? rid : null;
			regs.forEach(function (r) {
				if (!linkOf(r.id)) paths[r.id].setAttribute("aria-pressed", String(st.sel === r.id));
			});
			setOv(selO, selI, st.sel);
			if (st.view === "table") markRows();
			if (st.sel) {
				var r = byId[st.sel], v = valueOf(r.id);
				live.textContent = sprintf(t("selected"), [r.name]) + " " + (v == null ? none() : fig(v));
				showTip(r, null);
			} else {
				live.textContent = t("cleared");
				hideTip();
			}
			emit("plainmap:select", { region: st.sel, name: st.sel ? byId[st.sel].name : null });
		}
		function emit(name, detail) {
			var ev;
			try {
				ev = new win.CustomEvent(name, { bubbles: true, detail: detail });
			} catch (x) {
				return;
			}
			host.dispatchEvent(ev);
		}
		// What a click or Enter on a region does: follow its link in link mode, otherwise pin its tooltip.
		function activate(rid, e) {
			var url = linkOf(rid);
			if (url) {
				if (hooks.navigate) hooks.navigate(url);
				else if (e && (e.ctrlKey || e.metaKey)) win.open(url, "_blank", "noopener");
				else win.location.assign(url);
				return;
			}
			select(rid);
		}

		/* ---- pointer ---- */
		function regionAt(el) {
			var p = el && el.closest && el.closest(".plainmap-reg");
			return p ? p.getAttribute("data-id") : null;
		}
		// A fingertip is wider than Rhode Island: on touch, a tap near a tiny region with a figure goes to it.
		function snap(e) {
			var m = svg.getScreenCTM();
			if (!m) return regionAt(e.target);
			var k = m.a, px = (e.clientX - m.e) / k, py = (e.clientY - m.f) / k, pad = 14 / k, best = null, bd = 1e12;
			regs.forEach(function (r) {
				var q = r.g;
				if (r.nav && px >= q.x0 - pad && px <= q.x1 + pad && py >= q.y0 - pad && py <= q.y1 + pad && (q.x1 - q.x0) * k < 26 && (q.y1 - q.y0) * k < 26) {
					var d = Math.pow(px - q.cx, 2) + Math.pow(py - q.cy, 2);
					if (d < bd) {
						bd = d;
						best = r.id;
					}
				}
			});
			return best || regionAt(e.target);
		}
		svg.addEventListener("pointermove", function (e) {
			if (e.pointerType === "touch") return;
			var rid = regionAt(e.target);
			if (rid) hover(rid, e);
			else leave();
		});
		svg.addEventListener("pointerleave", function (e) {
			if (e.pointerType !== "touch") leave();
		});
		svg.addEventListener("click", function (e) {
			var rid = e.pointerType === "touch" ? snap(e) : regionAt(e.target);
			if (rid) {
				st.cur = rid;
				rove();
				if (e.pointerType === "touch" && !linkOf(rid)) {
					select(rid);
					hover(rid, e);
				} else activate(rid, e);
			} else if (st.sel) select(null);
		});

		/* ---- keyboard ---- */
		host.addEventListener("focusin", function (e) {
			if (st.parked && e.target !== stage) {
				st.parked = false;
				rove();
			}
		});
		svg.addEventListener("focusin", function (e) {
			var rid = regionAt(e.target);
			if (!rid) return;
			st.cur = rid;
			rove();
			hover(rid, { type: "focus" });
		});
		svg.addEventListener("focusout", function () {
			leave();
		});
		host.addEventListener("keydown", function (e) {
			if (e.key === "Escape") {
				if (st.sel) {
					select(null);
					e.preventDefault();
					return;
				}
				if (host.contains(doc.activeElement) && doc.activeElement !== stage) {
					st.parked = true;
					rove();
					stage.focus();
					leave();
					e.preventDefault();
				}
				return;
			}
			var rid = regionAt(e.target);
			if (!rid || e.target.closest("svg") !== svg) return;
			if (e.key === "Enter" || e.key === " ") {
				e.preventDefault();
				activate(rid, e);
				return;
			}
			var dirs = { ArrowRight: [1, 0], ArrowLeft: [-1, 0], ArrowDown: [0, 1], ArrowUp: [0, -1] };
			var d = dirs[e.key];
			if (!d) return;
			e.preventDefault();
			var me = byId[rid].g, best = null, bs = 1e12;
			regs.forEach(function (r) {
				if (!r.nav || r.id === rid) return;
				var dx = r.g.cx - me.cx, dy = r.g.cy - me.cy;
				var along = dx * d[0] + dy * d[1];
				var across = Math.abs(dx * d[1] - dy * d[0]);
				if (along <= 0.5) return;
				var sc = along + across * 2.2;
				if (sc < bs) {
					bs = sc;
					best = r.id;
				}
			});
			if (best) {
				st.cur = best;
				rove();
				paths[best].focus();
			}
		});

		/* ---- table view ---- */
		function rows() {
			var list = regs.filter(function (r) {
				return valueOf(r.id) != null;
			});
			var key = st.sort, dir = st.dir;
			list.sort(function (a, b) {
				if (key === "name") return dir * (a.name < b.name ? -1 : a.name > b.name ? 1 : 0);
				var d = dir * (valueOf(a.id) - valueOf(b.id));
				return d || (a.name < b.name ? -1 : 1);
			});
			return list;
		}
		function drawTable() {
			var list = rows(), s = stats();
			var withNotes = list.some(function (r) {
				return cfg.notes[r.id];
			});
			var sortBtn = function (k, text, ascWord, descWord) {
				var on = st.sort === k;
				return (
					'<th scope="col"' + (k === "value" ? ' class="plainmap-num"' : "") + ' aria-sort="' + (on ? (st.dir === 1 ? "ascending" : "descending") : "none") + '"><button type="button" data-sort="' + k + '">' +
					esc(text) + (on ? '<span class="plainmap-arrow" aria-hidden="true">' + esc(st.dir === 1 ? ascWord : descWord) + "</span>" : "") + "</button></th>"
				);
			};
			var h =
				'<table class="plainmap-table"><caption>' + esc(sprintf(t("tableCaption"), [cfg.title || cfg.legend || cfg.plural, count(s.n)])) + "</caption><thead><tr>" +
				sortBtn("name", cfg.column, t("aToZ"), t("zToA")) + sortBtn("value", cfg.legend || cfg.title || t("figure"), t("lowFirst"), t("highFirst")) +
				(withNotes ? '<th scope="col">' + esc(t("note")) + "</th>" : "") + "</tr></thead><tbody>";
			list.forEach(function (r) {
				var c = colourOf(r.id, s), link = linkOf(r.id);
				var name = link ? '<a href="' + esc(link) + '">' + esc(r.name) + "</a>" : '<button type="button" class="plainmap-rowbtn" aria-pressed="' + (st.sel === r.id) + '">' + esc(r.name) + "</button>";
				h += '<tr data-id="' + esc(r.id) + '"' + (st.sel === r.id ? ' class="is-sel"' : "") + '><th scope="row"><i' + (c ? ' style="background:' + c + '"' : "") + "></i>" + name + '</th><td class="plainmap-num">' + esc(cfg.fmt(valueOf(r.id))) + "</td>" + (withNotes ? "<td>" + esc(cfg.notes[r.id] || "") + "</td>" : "") + "</tr>";
			});
			tableview.innerHTML = h + "</tbody></table>";
		}
		function markRows() {
			[].forEach.call(tableview.querySelectorAll("tbody tr"), function (tr) {
				var on = tr.getAttribute("data-id") === st.sel;
				tr.classList.toggle("is-sel", on);
				var b = tr.querySelector("button");
				if (b) b.setAttribute("aria-pressed", String(on));
			});
		}
		tableview.addEventListener("click", function (e) {
			var b = e.target.closest("button");
			if (!b) return;
			if (b.getAttribute("data-sort")) {
				var k = b.getAttribute("data-sort");
				if (st.sort === k) st.dir = -st.dir;
				else {
					st.sort = k;
					st.dir = k === "name" ? 1 : -1;
				}
				drawTable();
				var nb = tableview.querySelector('[data-sort="' + k + '"]');
				if (nb) nb.focus();
				return;
			}
			var tr = b.closest("tr");
			if (tr) select(tr.getAttribute("data-id"));
		});
		views.addEventListener("click", function (e) {
			var b = e.target.closest("button");
			if (b) api.view(b.getAttribute("data-view"));
		});
		if (g.ResizeObserver) {
			new g.ResizeObserver(function () {
				if (cfg) marks();
				if (cfg && st.sel && byId[st.sel] && !tip.hidden) showTip(byId[st.sel], null);
			}).observe(stage);
		}

		/* ---- public ---- */
		var api = {
			show: function (c) {
				var fresh = !shape || c.shape !== shape;
				cfg = c;
				if (fresh) {
					shape = c.shape;
					build();
					hideTip();
				}
				if (st.sel && !byId[st.sel]) st.sel = null;
				fit();
				paint();
				if (st.view === "table") drawTable();
			},
			view: function (v) {
				st.view = v;
				mapview.hidden = v === "table";
				tableview.hidden = v !== "table";
				stage.classList.toggle("is-table", v === "table");
				[].forEach.call(views.querySelectorAll("button"), function (b) {
					b.setAttribute("aria-pressed", String(b.getAttribute("data-view") === v));
				});
				if (v === "table") {
					drawTable();
					hideTip();
				} else if (st.sel) showTip(byId[st.sel], null);
			},
			select: function (rid) {
				if (rid == null || byId[rid]) {
					if (rid != null && st.sel === rid) return;
					select(rid);
				}
			},
			selected: function () {
				return st.sel;
			},
			focus: function () {
				var p = st.cur && paths[st.cur];
				if (p) p.focus();
			},
			fills: function () {
				var o = {};
				regs.forEach(function (r) {
					o[r.id] = paths[r.id].style.fill;
				});
				return o;
			},
			stage: stage,
		};
		return api;
	}

	/* ---------- reading the server's box ---------- */

	function readBox(box) {
		var raw;
		try {
			raw = JSON.parse(box.getAttribute("data-plainmap"));
		} catch (x) {
			return null;
		}
		var shape = shapes[raw.type];
		if (!shape) return null;
		var values = {}, links = {}, notes = {};
		[].forEach.call(box.querySelectorAll("tr[data-region]"), function (tr) {
			var k = tr.getAttribute("data-region");
			var v = parseFloat(tr.getAttribute("data-value"));
			if (isNaN(v)) return;
			values[k] = v;
			if (tr.hasAttribute("data-link")) links[k] = tr.getAttribute("data-link");
			if (tr.hasAttribute("data-note")) notes[k] = tr.getAttribute("data-note");
		});
		return {
			shape: shape,
			colors: raw.colors,
			steps: !!raw.steps,
			mode: raw.click === "link" ? "link" : "tip",
			noun: raw.noun,
			plural: raw.plural,
			column: raw.column,
			count: raw.count || "",
			countN: raw.countN,
			title: raw.title || "",
			caption: raw.caption || "",
			legend: raw.legend || "",
			none: raw.none || "",
			fmt: numberFormatter(raw.fmt),
			values: values,
			links: links,
			notes: notes,
			i18n: g.PlainmapI18n || {},
		};
	}

	function init(root, hooks) {
		root = root || document;
		var boxes = [].slice.call(root.querySelectorAll(".plainmap[data-plainmap]:not(.plainmap-on)"));
		boxes.forEach(function (box) {
			var cfg = readBox(box);
			if (!cfg) return; // its outline has not arrived yet: init runs again when it does
			var m = create(box, hooks);
			m.show(cfg);
			box.plainmap = m;
			try {
				box.dispatchEvent(new g.CustomEvent("plainmap:ready", { bubbles: true, detail: { map: m } }));
			} catch (x) {
				/* an old browser without CustomEvent keeps the map, not the event */
			}
		});
	}
	// The outline file may arrive after this script (a cache plugin that delays scripts, a deferred load):
	// init runs again whenever an outline arrives and once the page has finished loading.
	function start() {
		init(document);
	}
	if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", start);
	else start();
	document.addEventListener("plainmap:shape", function () {
		init(document);
	});
	g.addEventListener("load", function () {
		init(document);
	});

	g.Plainmap = { init: init, create: create, numberFormatter: numberFormatter, safeUrl: safeUrl, shapes: shapes };
})(window);
