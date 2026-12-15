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
      var bg = round ? (d.colors || c.labels.map(function (_, j) { return PALETTE[j % PALETTE.length]; })) : (c.type === "line" ? color + "22" : color);
      return { label: d.label, data: d.data, borderColor: round ? "#fff" : color, backgroundColor: bg, borderWidth: round ? 2 : 2,
        tension: 0.25, pointRadius: c.labels.length > 40 ? 0 : 2, spanGaps: false, fill: false };
    });
    var fmt = function (v) { return c.money ? rps(v) : nf.format(v); };
    var valueAxis = { beginAtZero: true, ticks: { callback: function (v) { return fmt(v); }, precision: c.money ? undefined : 0 } };
    var options = {
      responsive: true, maintainAspectRatio: false, locale: "id-ID",
      plugins: {
        legend: { display: round || datasets.length > 1, position: "bottom" },
        tooltip: { callbacks: { label: function (ctx) {
          var v = ctx.parsed && typeof ctx.parsed === "object" ? (c.horizontal ? ctx.parsed.x : ctx.parsed.y) : ctx.parsed;
          return (ctx.dataset.label ? ctx.dataset.label + ": " : "") + (c.money ? rp(v) : nf.format(v));
        } } }
      }
    };
    if (!round) {
      options.indexAxis = c.horizontal ? "y" : "x";
      options.scales = c.horizontal ? { x: valueAxis } : { y: valueAxis };
    }
    new window.Chart(canvas, { type: c.type, data: { labels: c.labels, datasets: datasets }, options: options });
  }

  var tabs = [].slice.call(document.querySelectorAll(".mg-tabs [data-tab]"));
  if (!tabs.length) return;
  var keys = tabs.map(function (t) { return t.dataset.tab; });

  function load(panel) {
    if (panel.dataset.loaded) return;
    panel.dataset.loaded = "1";
    panel.innerHTML = '<div class="mg-loading"><span class="mg-spin"></span>Memuat data…</div>';
    fetch(panel.dataset.src, { headers: { "X-Requested-With": "XMLHttpRequest" } })
      .then(function (r) { if (!r.ok) throw new Error(r.status); return r.text(); })
      .then(function (html) {
        panel.innerHTML = html;
        panel.querySelectorAll("canvas[data-chart]").forEach(draw);
      })
      .catch(function () {
        panel.dataset.loaded = "";
        panel.innerHTML = '<div class="flash err">Bagian ini gagal dimuat. <button type="button" class="btn sm" data-retry>Coba lagi</button></div>';
      });
  }

  function show(k, push) {
    if (keys.indexOf(k) < 0) k = keys[0];
    tabs.forEach(function (t) { t.setAttribute("aria-selected", t.dataset.tab === k); });
    document.querySelectorAll(".mg-panel").forEach(function (p) { p.hidden = p.id !== "p-" + k; });
    load(document.getElementById("p-" + k));
    if (push) history.replaceState(null, "", "#" + k);
  }

  tabs.forEach(function (t) { t.addEventListener("click", function () { show(t.dataset.tab, true); }); });
  document.addEventListener("click", function (e) {
    var retry = e.target.closest("[data-retry]");
    if (retry) { load(retry.closest(".mg-panel")); return; }
    var keep = e.target.closest("a[data-keep-hash]");
    if (keep && location.hash) keep.href = keep.href.split("#")[0] + location.hash;
  });
  var form = document.querySelector(".mg-period");
  if (form) {
    form.addEventListener("submit", function () { if (location.hash) form.action = form.action.split("#")[0] + location.hash; });
    var per = form.querySelector("[data-periode]");
    if (per) per.addEventListener("change", function () {
      form.querySelectorAll("[data-rentang]").forEach(function (el) { el.hidden = per.value !== "rentang"; });
    });
  }
  window.addEventListener("hashchange", function () { show(location.hash.slice(1), false); });
  show((location.hash || "").slice(1), false);
})();
