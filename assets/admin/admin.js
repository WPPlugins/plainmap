/*
 * The Maps screen's editor: reads the pasted rows or a chosen CSV file in the browser (nothing is uploaded),
 * matches names to regions, reports what did not match, builds the colour ramp and draws the same map visitors get.
 * The form is printed by the server; this script fills its two hidden fields (rows and colours) before it is sent.
 * The server cleans every field again.
 */
(function (g) {
	"use strict";

	var cfg = g.PlainmapAdmin;
	var $ = function (s, r) {
		return (r || document).querySelector(s);
	};
	var $$ = function (s, r) {
		return [].slice.call((r || document).querySelectorAll(s));
	};
	var norm = function (s) {
		return String(s).toLowerCase().normalize("NFD").replace(/[\u0300-\u036f]/g, "").replace(/[^a-z0-9]/g, "");
	};
	var S = cfg.strings;
	var form = $("#plainmap-form");
	if (!form) return;

	/* ---------- colour: OKLCH ramps, built the same way for a brand colour as the ready ramps were ---------- */
	var cube = function (x) {
		return x * x * x;
	};
	var toLin = function (c) {
		c /= 255;
		return c <= 0.04045 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
	};
	var toSrgb = function (c) {
		return 255 * (c <= 0.0031308 ? 12.92 * c : 1.055 * Math.pow(c, 1 / 2.4) - 0.055);
	};
	function hexToOk(hex) {
		var n = hex.replace("#", "");
		var r = toLin(parseInt(n.substr(0, 2), 16));
		var g2 = toLin(parseInt(n.substr(2, 2), 16));
		var b = toLin(parseInt(n.substr(4, 2), 16));
		var l = Math.cbrt(0.4122214708 * r + 0.5363325363 * g2 + 0.0514459929 * b);
		var m = Math.cbrt(0.2119034982 * r + 0.6806995451 * g2 + 0.1073969566 * b);
		var s = Math.cbrt(0.0883024619 * r + 0.2817188376 * g2 + 0.6299787005 * b);
		var L = 0.2104542553 * l + 0.793617785 * m - 0.0040720468 * s;
		var a = 1.9779984951 * l - 2.428592205 * m + 0.4505937099 * s;
		var bb = 0.0259040371 * l + 0.7827717662 * m - 0.808675766 * s;
		return { L: L, C: Math.sqrt(a * a + bb * bb), h: ((Math.atan2(bb, a) * 180) / Math.PI + 360) % 360 };
	}
	function okToRgb(L, C, h) {
		// reduce chroma until the colour fits the screen
		for (var k = 0; k < 40; k++) {
			var a = C * Math.cos((h * Math.PI) / 180);
			var b = C * Math.sin((h * Math.PI) / 180);
			var l = cube(L + 0.3963377774 * a + 0.2158037573 * b);
			var m = cube(L - 0.1055613458 * a - 0.0638541728 * b);
			var s = cube(L - 0.0894841775 * a - 1.291485548 * b);
			var rgb = [4.0767416621 * l - 3.3077115913 * m + 0.2309699292 * s, -1.2684380046 * l + 2.6097574011 * m - 0.3413193965 * s, -0.0041960863 * l - 0.7034186147 * m + 1.707614701 * s];
			if (
				rgb.every(function (v) {
					return v >= -0.0005 && v <= 1.0005;
				})
			)
				return rgb.map(function (v) {
					return Math.max(0, Math.min(255, Math.round(toSrgb(Math.max(0, Math.min(1, v))))));
				});
			C *= 0.94;
		}
		return [128, 128, 128];
	}
	var hex = function (c) {
		return (
			"#" +
			c
				.map(function (v) {
					return ("0" + v.toString(16)).slice(-2);
				})
				.join("")
		);
	};
	var STOPS_L = [0.85, 0.785, 0.715, 0.635, 0.55, 0.44, 0.33];
	var STOPS_C = [0.4, 0.6, 0.8, 0.95, 1, 0.9, 0.72];
	function brandRamp(hexColour) {
		var o = hexToOk(hexColour);
		var C = o.C < 0.02 ? 0 : Math.min(o.C, 0.2);
		return STOPS_L.map(function (L, i) {
			return hex(okToRgb(L, C * STOPS_C[i], o.h));
		});
	}

	/* ---------- reading what was pasted ---------- */
	function lookup(type) {
		return (g.PlainmapMatch && g.PlainmapMatch[type]) || {};
	}
	function splitLine(line, d) {
		var out = [];
		var cur = "";
		var q = false;
		for (var i = 0; i < line.length; i++) {
			var ch = line[i];
			// a quote opens a quoted cell only at the start of a cell; inside a cell (5" wide) it is just a quote
			if (ch === '"' && (q || cur === "")) {
				if (q && line[i + 1] === '"') {
					cur += '"';
					i++;
				} else q = !q;
			} else if (ch === d && !q) {
				out.push(cur);
				cur = "";
			} else cur += ch;
		}
		out.push(cur);
		return out.map(function (s) {
			return s.trim();
		});
	}
	function toNumber(s) {
		s = String(s).replace(/[\s\u00a0$\u20ac\u00a3\u00a5%]/g, "");
		if (!s || !/[0-9]/.test(s)) return NaN;
		if (/^\(.*\)$/.test(s)) s = "-" + s.slice(1, -1);
		if (/^-?\d{1,3}(,\d{3})+(\.\d+)?$/.test(s)) s = s.replace(/,/g, "");
		else if (/^-?\d+,\d{1,2}$/.test(s)) s = s.replace(",", ".");
		return /^-?\d*\.?\d+$/.test(s) ? parseFloat(s) : NaN;
	}
	function parse(text, type) {
		var lines = text.replace(/^\uFEFF/, "").split(/\r?\n/).filter(function (l) {
			return l.trim();
		});
		var out = { rows: [], problems: [], read: 0, tooMany: false, pre: "", suf: "", secondCol: false };
		if (lines.length > cfg.maxRows + 1) {
			out.tooMany = true;
			return out;
		}
		if (!lines.length) return out;
		var sample = lines.slice(0, 6).join("\n");
		var count = function (c) {
			return sample.split(c).length - 1;
		};
		var delim = count("\t") ? "\t" : count(";") >= Math.max(1, count(",")) ? ";" : ",";
		var table = lines.map(function (l) {
			return splitLine(l, delim);
		});
		// "Texas,1,200": thousands that were not quoted
		table = table.map(function (f) {
			if (delim === "," && f.length > 2 && /^-?\d{1,3}$/.test(f[1])) {
				var j = 2;
				var s = f[1];
				while (j < f.length && /^\d{3}(\.\d+)?$/.test(f[j])) s += f[j++];
				if (j > 2) return [f[0], s].concat(f.slice(j));
			}
			return f;
		});
		var valueIdx = function (f) {
			if (f.length > 1 && !isNaN(toNumber(f[1]))) return 1;
			for (var j = 2; j < f.length; j++) if (!isNaN(toNumber(f[j]))) return j;
			return -1;
		};
		// a header row has no number in it, or starts with the map type's own column name (a label such as "2024" is a number)
		var colName = cfg.types[type] ? norm(cfg.types[type].column) : "";
		if (table.length && table[0].length > 1 && (valueIdx(table[0]) < 0 || (colName && norm(table[0][0]) === colName))) table.shift();
		var lk = lookup(type);
		var byKey = {};
		var order = [];
		var syms = { pct: 0, usd: 0, eur: 0, gbp: 0 };
		out.read = table.length;
		table.forEach(function (f) {
			var vi = valueIdx(f);
			var nameRaw = vi > 1 ? f.slice(0, vi).join(", ") : f[0];
			var key = lk[norm(nameRaw)] || lk[norm(f[0])];
			var shown = nameRaw || S.blank;
			if (!key) {
				out.problems.push({ name: shown, why: S.unknown });
				return;
			}
			if (vi < 0) {
				out.problems.push({ name: shown, why: S.noNumber });
				return;
			}
			if (vi > 1) out.secondCol = true;
			var raw = f[vi];
			var row = { k: key, v: toNumber(raw) };
			var link = f[vi + 1] || "";
			if (link) {
				if (g.Plainmap.safeUrl(link)) row.l = link;
				else out.problems.push({ name: shown, why: S.badLink, soft: true });
			}
			if (f[vi + 2]) row.t = f[vi + 2];
			if (key in byKey) out.problems.push({ name: shown, why: S.twice, soft: true });
			else order.push(key);
			byKey[key] = row;
			if (/%/.test(raw)) syms.pct++;
			if (/\$/.test(raw)) syms.usd++;
			if (/\u20ac/.test(raw)) syms.eur++;
			if (/\u00a3/.test(raw)) syms.gbp++;
		});
		out.rows = order.map(function (k) {
			return byKey[k];
		});
		var n = Math.max(1, out.rows.length);
		out.pre = syms.usd > n / 2 ? "$" : syms.eur > n / 2 ? "\u20ac" : syms.gbp > n / 2 ? "\u00a3" : "";
		out.suf = syms.pct > n / 2 ? "%" : "";
		return out;
	}
	function decimalsOf(rows) {
		var most = 0;
		rows.forEach(function (r) {
			var s = String(Math.round(r.v * 1e6) / 1e6);
			var p = s.indexOf(".");
			if (p >= 0) most = Math.max(most, s.length - p - 1);
		});
		return Math.min(2, most);
	}

	/* ---------- the form ---------- */
	var paste = $("#plainmap-paste");
	var report = $("#plainmap-report");
	var preview = $("#plainmap-preview");
	var rowsField = $("#plainmap-rows");
	var colorsField = $("#plainmap-colors");
	var touched = { prefix: $("#plainmap-prefix").value !== "", suffix: $("#plainmap-suffix").value !== "" };
	var map = null;
	var lastType = "";
	var parsed = null;

	var val = function (name) {
		var e = $('[name="' + name + '"]', form);
		return e ? e.value : "";
	};
	var checked = function (name) {
		var e = $('[name="' + name + '"]:checked', form);
		return e ? e.value : "";
	};

	function currentColors() {
		var id = checked("plainmap_ramp");
		return id === "brand" ? brandRamp(val("plainmap_brand")) : cfg.ramps[id] || cfg.ramps.teal;
	}

	function renderReport(p) {
		report.textContent = "";
		var line = function (text, cls) {
			var el = document.createElement("p");
			el.textContent = text;
			if (cls) el.className = cls;
			report.appendChild(el);
			return el;
		};
		if (p.tooMany) {
			line(S.tooMany.replace("%s", cfg.maxRows), "plainmap-bad");
			return;
		}
		if (!p.read) {
			line(S.nothing);
			return;
		}
		var hard = p.problems.filter(function (x) {
			return !x.soft;
		});
		var text = p.rows.length ? S.matched.replace("%1$s", p.rows.length).replace("%2$s", p.read) : S.noneMatched;
		if (p.secondCol) text += " " + S.secondCol;
		line(text, p.rows.length && !hard.length ? "plainmap-good" : "plainmap-bad");
		if (p.problems.length) {
			var ul = document.createElement("ul");
			p.problems.slice(0, 12).forEach(function (x) {
				var li = document.createElement("li");
				var b = document.createElement("b");
				b.textContent = x.name;
				li.appendChild(b);
				li.appendChild(document.createTextNode(": " + x.why));
				ul.appendChild(li);
			});
			if (p.problems.length > 12) {
				var more = document.createElement("li");
				more.textContent = S.moreRows.replace("%s", p.problems.length - 12);
				ul.appendChild(more);
			}
			if (hard.length) line(S.problems);
			report.appendChild(ul);
		}
	}

	function update(fromPaste) {
		var type = checked("plainmap_type");
		var t = cfg.types[type];
		var p = (parsed = parse(paste.value, type));
		if (fromPaste) {
			if (!touched.prefix && p.pre) $("#plainmap-prefix").value = p.pre;
			if (!touched.suffix && p.suf) $("#plainmap-suffix").value = p.suf;
		}
		renderReport(p);
		var rows = p.tooMany ? [] : p.rows;
		rowsField.value = JSON.stringify(rows);
		$("#plainmap-rows-set").value = p.tooMany ? "" : "1"; // too many rows: keep what is stored
		$("#plainmap-colors-set").value = "1";
		var colors = currentColors();
		colorsField.value = JSON.stringify(colors);
		$("#plainmap-brand-chip").style.background = "linear-gradient(90deg," + brandRamp(val("plainmap_brand")).join(",") + ")";
		$("#plainmap-brand-note").textContent = checked("plainmap_ramp") === "brand" ? S.brandNote : "";

		var dec = val("plainmap_decimals");
		var values = {};
		var links = {};
		var notes = {};
		rows.forEach(function (r) {
			values[r.k] = r.v;
			if (r.l) links[r.k] = r.l;
			if (r.t) notes[r.k] = r.t;
		});
		var shape = g.Plainmap.shapes[type];
		if (!shape) return;
		var c = {
			shape: shape,
			colors: colors,
			steps: checked("plainmap_scale") === "steps",
			mode: checked("plainmap_click") === "link" ? "link" : "tip",
			noun: t.noun,
			plural: t.plural,
			column: t.column,
			title: val("plainmap_title"),
			caption: val("plainmap_caption"),
			legend: val("plainmap_legend"),
			none: val("plainmap_none"),
			fmt: g.Plainmap.numberFormatter({ pre: val("plainmap_prefix"), suf: val("plainmap_suffix"), dec: dec === "auto" ? decimalsOf(rows) : +dec, fix: dec !== "auto", ts: cfg.separators.ts, ds: cfg.separators.ds }),
			values: values,
			links: links,
			notes: notes,
			i18n: g.PlainmapI18n || {},
		};
		if (!map) {
			preview.classList.add("plainmap");
			// a click on a linked region must not carry the owner away from unsaved work
			map = g.Plainmap.create(preview, { navigate: function () {} });
		}
		map.show(c);
		lastType = type;
		$("#plainmap-preview-note").textContent = S.previewNote;
	}

	var timer = null;
	var later = function (fromPaste) {
		clearTimeout(timer);
		timer = setTimeout(function () {
			update(fromPaste);
		}, 90);
	};
	paste.addEventListener("input", function () {
		later(true);
	});
	form.addEventListener("change", function (e) {
		var n = e.target.name;
		if (n === "plainmap_type") {
			update(true);
			return;
		}
		if (n === "plainmap_brand") {
			var r = $('[name="plainmap_ramp"][value="brand"]', form);
			if (r) r.checked = true;
		}
		update(false);
	});
	form.addEventListener("input", function (e) {
		var n = e.target.name;
		if (n === "plainmap_prefix") touched.prefix = true;
		if (n === "plainmap_suffix") touched.suffix = true;
		if (n === "plainmap_brand") {
			var r = $('[name="plainmap_ramp"][value="brand"]', form);
			if (r) r.checked = true;
		}
		if (e.target !== paste) later(false);
	});
	$("#plainmap-clear").addEventListener("click", function () {
		paste.value = "";
		update(true);
		paste.focus();
	});
	$("#plainmap-example").addEventListener("click", function () {
		var t = cfg.types[checked("plainmap_type")];
		paste.value = t.example || "";
		update(true);
		paste.focus();
	});
	$("#plainmap-file").addEventListener("change", function (e) {
		var f = e.target.files[0];
		if (!f) return;
		if (f.size > 2e6) {
			report.textContent = S.tooLarge;
			return;
		}
		var rd = new FileReader();
		rd.onload = function () {
			var text = String(rd.result);
			if (text.indexOf("\u0000") > -1) {
				report.textContent = S.notCsv;
				return;
			}
			paste.value = text;
			update(true);
			var note = document.createElement("p");
			note.textContent = S.readFile.replace("%s", f.name);
			report.insertBefore(note, report.firstChild);
		};
		rd.onerror = function () {
			report.textContent = S.unreadable;
		};
		rd.readAsText(f);
		e.target.value = "";
	});
	form.addEventListener("submit", function () {
		clearTimeout(timer);
		update(false);
	});

	// an add-on's own source shows its controls only while it is the chosen source
	var panels = [].slice.call(form.querySelectorAll("[data-plainmap-source]"));
	var showSource = function () {
		var now = checked("plainmap_source");
		panels.forEach(function (p) {
			p.hidden = p.getAttribute("data-plainmap-source") !== now;
		});
	};
	form.addEventListener("change", function (e) {
		if (e.target.name === "plainmap_source") showSource();
	});
	showSource();

	update(false);
	$("#plainmap-save").disabled = false; // printed disabled; a save needs the rows this script has just filled in
	// an outline that arrives after this script draws the preview when it lands
	document.addEventListener("plainmap:shape", function () {
		update(false);
	});
})(window);
