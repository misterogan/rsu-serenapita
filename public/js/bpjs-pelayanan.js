/* Dasbor Pelayanan & Biaya: tab lazy (pola Dasbor manajemen) dan grafik Chart.js lokal. */
(function () {
  "use strict";
  var PALETTE = ["#2563eb", "#f97316", "#7c3aed", "#0891b2", "#db2777", "#16a34a", "#eab308", "#64748b", "#dc2626", "#0d9488"];
  var nf = new Intl.NumberFormat("id-ID");
  var rp = function (v) { return "Rp " + nf.format(Math.round(v)); };
  var rps = function (v) {
    var a = Math.abs(v), s = v < 0 ? "−" : "";
    if (a >= 1e9) return s + "Rp " + (a / 1e9).toLocaleString("id-ID", { maximumFractionDigits: 2 }) + " M";
    if (a >= 1e6) return s + "Rp " + (a / 1e6).toLocaleString("id-ID", { maximumFractionDigits: 1 }) + " jt";
    return s + rp(a);
  };

  /* Total di tengah donut: chart.center = {value, label}. */
  var centerText = { id: "centerText", afterDraw: function (chart, args, o) {
    if (!o || !o.value) return;
    var a = chart.chartArea, x = (a.left + a.right) / 2, y = (a.top + a.bottom) / 2, ctx = chart.ctx;
    var s = Math.max(14, Math.min(a.width, a.height) / 7);
    ctx.save(); ctx.textAlign = "center"; ctx.textBaseline = "middle";
    ctx.fillStyle = "#14284A"; ctx.font = "800 " + Math.round(s) + "px 'Plus Jakarta Sans', sans-serif"; ctx.fillText(o.value, x, y - s * 0.3);
    ctx.fillStyle = "#5B6878"; ctx.font = "600 " + Math.round(s * 0.42) + "px 'Plus Jakarta Sans', sans-serif"; ctx.fillText(o.label || "", x, y + s * 0.55);
    ctx.restore();
  } };

  function draw(canvas) {
    if (canvas.dataset.drawn) return;
    canvas.dataset.drawn = "1";
    if (!window.Chart) {
      canvas.parentNode.outerHTML = '<p class="mg-empty">Grafik tidak tersedia (file Chart.js belum terpasang di public/vendor/chartjs).</p>';
      return;
    }
    var c = JSON.parse(canvas.dataset.chart);
    var round = c.type === "doughnut";
    var datasets = c.datasets.map(function (d, i) {
      var color = d.color || PALETTE[i % PALETTE.length];
      var area = c.stacked && c.type === "line";
      var bg = round ? (d.colors || c.labels.map(function (_, j) { return PALETTE[j % PALETTE.length]; })) : (c.type === "line" ? color + (area ? "55" : "22") : color);
      return { label: d.label, data: d.data, borderColor: round ? "#fff" : color, backgroundColor: bg, borderWidth: round ? 2 : 2,
        tension: 0.25, pointRadius: c.labels.length > 40 ? 0 : 2, spanGaps: false, fill: area ? (i ? "-1" : "origin") : false };
    });
    var fmt = function (v) { return c.money ? rps(v) : nf.format(v); };
    var tick = { color: "#5B6878", font: { size: 11 } };
    var valueAxis = { beginAtZero: true, border: { display: false }, grid: { color: "#EEF2F6", drawTicks: false },
      ticks: Object.assign({ padding: 6, maxTicksLimit: 6, callback: function (v) { return fmt(v); }, precision: c.money ? undefined : 0 }, tick) };
    var catAxis = { border: { display: false }, grid: { display: false }, ticks: Object.assign({ autoSkipPadding: 8, maxRotation: 0 }, tick) };
    var options = {
      responsive: true, maintainAspectRatio: false, locale: "id-ID",
      interaction: { mode: round ? "nearest" : "index", intersect: round },
      plugins: {
        centerText: c.center || false,
        legend: { display: round || datasets.length > 1, position: "bottom", labels: { boxWidth: 10, boxHeight: 10, font: { size: document.body.classList.contains("monitor") ? 14 : 11 } } },
        tooltip: { callbacks: { label: function (ctx) {
          var v = ctx.parsed && typeof ctx.parsed === "object" ? (c.horizontal ? ctx.parsed.x : ctx.parsed.y) : ctx.parsed;
          return (ctx.dataset.label ? ctx.dataset.label + ": " : "") + (c.money ? rp(v) : nf.format(v));
        } } }
      }
    };
    if (round) options.cutout = "62%";
    if (!round) {
      options.indexAxis = c.horizontal ? "y" : "x";
      options.scales = c.horizontal ? { x: valueAxis, y: catAxis } : { x: catAxis, y: valueAxis };
      if (c.stacked) { options.scales.x.stacked = true; options.scales.y.stacked = true; }
    }
    new window.Chart(canvas, { type: c.type, data: { labels: c.labels, datasets: datasets }, options: options, plugins: round ? [centerText] : [] });
  }

  var tabs = [].slice.call(document.querySelectorAll(".mg-tabs [data-tab]"));
  if (!tabs.length) return;
  var form = document.querySelector("[data-filter]");
  var keys = tabs.map(function (t) { return t.dataset.tab; });

  function load(panel) {
    if (panel.dataset.loaded) return;
    panel.dataset.loaded = "1";
    var src = panel.dataset.src;
    if (window.Chart) panel.querySelectorAll("canvas").forEach(function (c) { var old = window.Chart.getChart(c); if (old) old.destroy(); });
    panel.innerHTML = '<div class="mg-loading"><span class="mg-spin"></span>Memuat data…</div>';
    fetch(src, { headers: { "X-Requested-With": "XMLHttpRequest" } })
      .then(function (r) { if (!r.ok) throw new Error(r.status); return r.text(); })
      .then(function (html) {
        if (panel.dataset.src !== src) return; /* filter sudah diganti lagi */
        panel.innerHTML = html;
        panel.querySelectorAll("canvas[data-chart]").forEach(draw);
        asof(panel);
      })
      .catch(function () {
        if (panel.dataset.src !== src) return;
        panel.dataset.loaded = "";
        panel.innerHTML = '<div class="flash err">Bagian ini gagal dimuat. <button type="button" class="btn sm" data-retry>Coba lagi</button></div>';
      });
  }

  /* Filter milik satu tab: muat ulang panelnya saja. */
  function reload(f) {
    var panel = f.closest(".mg-panel");
    var src = f.getAttribute("action") + "?" + new URLSearchParams(new FormData(f)).toString();
    if (!panel || panel.dataset.src === src) return; /* Enter memicu change dan submit sekaligus */
    panel.dataset.src = src;
    panel.dataset.loaded = "";
    load(panel);
  }

  function show(k, push) {
    if (keys.indexOf(k) < 0) k = keys[0];
    tabs.forEach(function (t) { t.setAttribute("aria-selected", t.dataset.tab === k); });
    document.querySelectorAll(".mg-panel").forEach(function (p) { p.hidden = p.id !== "p-" + k; });
    if (form) form.hidden = k === "stok"; /* stok tidak memakai periode/penjamin */
    load(document.getElementById("p-" + k));
    asof(document.getElementById("p-" + k));
    if (push) history.replaceState(null, "", "#" + k);
  }

  tabs.forEach(function (t) { t.addEventListener("click", function () { show(t.dataset.tab, true); }); });
  document.addEventListener("click", function (e) {
    var retry = e.target.closest("[data-retry]");
    if (retry) { load(retry.closest(".mg-panel")); return; }
    /* Tautan filter di dalam panel (matriks ABC × VEN, kelengkapan setting): muat ulang panelnya saja. */
    var pl = e.target.closest("a[data-panel-link]");
    if (pl && pl.closest(".mg-panel")) { e.preventDefault(); var p = pl.closest(".mg-panel"); p.dataset.src = pl.href; p.dataset.loaded = ""; load(p); return; }
    var keep = e.target.closest("a[data-keep-hash]");
    if (keep && location.hash) keep.href = keep.href.split("#")[0] + location.hash;
  });
  if (form) filters(form);
  document.addEventListener("change", function (e) { var f = e.target.closest("[data-panel-filter]"); if (f) reload(f); });
  document.addEventListener("submit", function (e) { var f = e.target.closest("[data-panel-filter]"); if (f) { e.preventDefault(); reload(f); } });
  window.addEventListener("hashchange", function () { show(location.hash.slice(1), false); });
  show((location.hash || "").slice(1), false);

  /* Mode monitor (?monitor=1): jam, "data per" dari waktu sinkron panel aktif, muat ulang berkala, rotasi antar tab. */
  var mon = document.querySelector("[data-monitor]");
  function current() { var t = tabs.filter(function (x) { return x.getAttribute("aria-selected") === "true"; })[0]; return t ? t.dataset.tab : keys[0]; }
  function asof(panel) {
    if (!mon || panel.hidden) return;
    var el = panel.querySelector("[data-asof]"), v = el && el.getAttribute("data-asof");
    mon.querySelector("[data-asof]").textContent = "Data per " + (v || "—");
  }
  if (mon) {
    var pad = function (n) { return (n < 10 ? "0" : "") + n; };
    var clock = mon.querySelector("[data-clock]");
    var tick = function () { var d = new Date(); clock.textContent = pad(d.getHours()) + ":" + pad(d.getMinutes()); };
    tick(); setInterval(tick, 10000);
    setInterval(function () {
      document.querySelectorAll(".mg-panel").forEach(function (p) { p.dataset.loaded = ""; });
      load(document.getElementById("p-" + current()));
    }, (+mon.dataset.refresh || 300) * 1000);
    if (keys.length > 1) setInterval(function () {
      show(keys[(keys.indexOf(current()) + 1) % keys.length], true);
    }, (+mon.dataset.rotate || 60) * 1000);
  }

  /* Filter: langsung diterapkan saat diubah; ruangan mengikuti instalasi; DPJP dicari lewat datalist. */
  function filters(form) {
    var submit = function () {
      form.querySelectorAll("[name]").forEach(function (el) { if (el.value === "" || (dates && dates.hidden && dates.contains(el))) el.disabled = true; });
      if (location.hash) form.action = form.action.split("#")[0] + location.hash;
      form.submit();
    };
    var dates = form.querySelector("[data-rentang]");
    var inst = form.querySelector('[data-f="instalasi"]');
    var ruang = form.querySelector('[data-f="ruangan"]');
    var dpjp = form.querySelector("[data-dpjp]");
    var dpjpId = form.querySelector('input[name="dpjp"]');
    var toggle = form.querySelector("[data-ftoggle]");

    form.addEventListener("change", function (e) {
      var t = e.target;
      if (t === dpjp) return;
      if (t.name === "periode") {
        if (dates) dates.hidden = t.value !== "rentang";
      } else if (t.type === "date" && !t.value) {
        return;
      } else if (t === inst && ruang) {
        [].forEach.call(ruang.options, function (o) {
          var off = o.value !== "" && inst.value !== "" && (o.dataset.inst || "").split(",").indexOf(inst.value) < 0;
          o.hidden = o.disabled = off;
          if (off && o.selected) ruang.value = "";
        });
      }
      submit();
    });

    if (dpjp && dpjpId) {
      var pick = function () {
        var v = dpjp.value.trim();
        if (v === "") { dpjp.classList.remove("bad"); if (dpjpId.value !== "") { dpjpId.value = ""; submit(); } return; }
        var hit = [].filter.call(document.querySelectorAll("#pl-dpjp-list option"), function (o) { return o.value === v; })[0];
        dpjp.classList.toggle("bad", !hit);
        if (hit && hit.dataset.id !== dpjpId.value) { dpjpId.value = hit.dataset.id; submit(); }
      };
      dpjp.addEventListener("change", pick);
      dpjp.addEventListener("keydown", function (e) { if (e.key === "Enter") { e.preventDefault(); pick(); } });
    }

    window.addEventListener("pageshow", function () { form.querySelectorAll("[name]").forEach(function (el) { el.disabled = false; }); });
    if (toggle) {
      var head = form.querySelector("[data-fhead]");
      var lbl = form.querySelector("[data-ftoggle-l]");
      var setOpen = function (open) {
        form.classList.remove("noanim");
        form.classList.toggle("collapsed", !open);
        var t = open ? "Sembunyikan filter" : "Tampilkan filter";
        toggle.setAttribute("aria-expanded", open ? "true" : "false");
        toggle.setAttribute("aria-label", t);
        lbl.textContent = t;
        try { localStorage.setItem(form.dataset.fkey, open ? "1" : "0"); } catch (e) {}
      };
      toggle.addEventListener("click", function (e) {
        e.stopPropagation();
        setOpen(form.classList.contains("collapsed"));
      });
      head.addEventListener("click", function () {
        if (form.classList.contains("collapsed")) setOpen(true);
      });
    }
  }
})();
