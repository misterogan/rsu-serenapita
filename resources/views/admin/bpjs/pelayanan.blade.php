@extends('layouts.admin', ['current' => $full ? 'bpjs' : 'stok', 'wide' => true, 'monitor' => $monitor])
@use('App\Services\Bpjs\PelayananReport', 'PR')
@section('title', $full ? 'Dasbor Pelayanan & Biaya' : 'Stok Obat')
@section('content')
@php $monUrl = route('admin.bpjs.pelayanan', ['monitor' => 1]); @endphp
@if($monitor)
<div class="mon-bar" data-monitor data-refresh="{{ (int) ($monitorCfg['refresh_detik'] ?? 300) }}" data-rotate="{{ (int) ($monitorCfg['rotasi_detik'] ?? 60) }}">
  <b data-clock>{{ now()->format('H:i') }}</b><span data-asof>Data per —</span>
  <a href="{{ route('admin.bpjs.pelayanan') }}">Keluar mode monitor</a>
</div>
@elseif($full)
<x-admin-head module="bpjs" desc="Pasien datang, dirawat, dan pulang; biayanya; dan siapa yang perlu perhatian. Data dari salinan lokal SIMRS, bukan langsung dari SIMRS.">
  <a class="btn sm" href="{{ $monUrl }}">Mode monitor</a>
  <a class="btn sm" href="{{ route('admin.bpjs.index') }}">Monitoring tier</a>
  @if($isAdmin)<a class="btn sm" href="{{ route('admin.bpjs.tier') }}">Setting tier</a>@endif
</x-admin-head>
@else
<x-admin-head module="stok" desc="Obat dan alkes yang habis atau segera habis, dan batch yang mendekati kedaluwarsa. Data dari salinan lokal SIMRS, bukan langsung dari SIMRS.">
  <a class="btn sm" href="{{ $monUrl }}">Mode monitor</a>
</x-admin-head>
@endif

@if($full && !$monitor)
@php
  $f = $r->f;
  $fields = ['instalasi' => 'Instalasi', 'ruangan' => 'Ruangan', 'kelas' => 'Kelas', 'dpjp' => 'DPJP'];
  $without = fn (array $keys) => route('admin.bpjs.pelayanan', array_diff_key($q, array_flip($keys)));
  $chips = [];
  if ($f['periode'] !== 'bulan') {
      $chips[] = ['Periode', $f['periode'] === 'rentang' ? PR::rangeLabel($r->from, $r->to) : PR::PERIODS[$f['periode']], $without(['periode', 'dari', 'sampai'])];
  }
  if ($f['penjamin'] !== $penjaminDefault) {
      $chips[] = ['Penjamin', PR::PENJAMIN[$f['penjamin']], $without(['penjamin'])];
  }
  foreach ($fields as $k => $label) {
      if ($f[$k] !== null) {
          $chips[] = [$label, $options[$k][$f[$k]] ?? '#'.$f[$k], $without([$k])];
      }
  }
  $ruInst = $options['ruanganInstalasi'] ?? [];
  $dpjpNames = array_count_values($options['dpjp']);
  $dpjpLabel = fn ($id, $nama) => ($dpjpNames[$nama] ?? 0) > 1 ? $nama.' #'.$id : $nama;
  $cmp = $r->hasComparison();
  $warn = $stale;
  $info = 'Periode '.PR::rangeLabel($r->from, $r->periodEnd()).' · '.($cmp ? 'dibanding '.PR::rangeLabel($r->prevFrom, $r->prevTo)
      : 'pembanding belum tersedia (data SIMRS mulai '.\Carbon\Carbon::parse(PR::DATA_SINCE)->translatedFormat('j M Y').')');
  $fresh = ($syncedAt ? 'Data per '.($syncedAt->isToday() ? $syncedAt->format('H:i') : $syncedAt->translatedFormat('d M Y H:i')) : 'Belum pernah sinkron')
      .' · '.($warn ? 'belum diperbarui lebih dari '.$staleMinutes.' menit' : 'diperbarui tiap '.PR::SYNC_EVERY_MINUTES.' menit')
      .($lastError ? ' · sinkron terakhir gagal' : '');
  $freshShort = $syncedAt ? 'Data per '.($syncedAt->isToday() ? $syncedAt->format('H:i') : $syncedAt->translatedFormat('d M H:i')) : 'Belum sinkron';
  $summary = [$f['periode'] === 'rentang' ? PR::rangeLabel($r->from, $r->to) : PR::PERIODS[$f['periode']], PR::PENJAMIN[$f['penjamin']]];
  foreach ($fields as $k => $label) {
      if ($f[$k] !== null) $summary[] = $options[$k][$f[$k]] ?? '#'.$f[$k];
  }
@endphp
@endif

<style>
  .pl-fbar{position:sticky;top:62px;z-index:15;padding:14px 16px;margin-bottom:18px;box-shadow:0 4px 14px rgba(20,40,74,.06)}
  .pl-fbar fieldset,.st-bar fieldset{border:0;margin:0;padding:0;min-width:0}
  .pl-lbl{display:block;font-size:12px;font-weight:600;color:var(--muted);margin:0 0 4px;padding:0}
  .pl-row{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end}
  .pl-row+.pl-row{margin-top:12px}
  .pl-push{margin-left:auto}
  .pl-r2{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}
  .pl-ctl{display:block;width:100%;height:38px;padding:0 10px;border:1px solid var(--line);border-radius:5px;background:var(--surface);font-size:14px}
  .pl-ctl:focus,.pl-seg input:focus-visible+span{outline:2px solid var(--sky);outline-offset:-1px}
  .pl-ctl.bad{border-color:var(--red)}
  .pl-dates{display:flex;gap:12px}.pl-dates .pl-ctl{width:160px}
  .pl-seg{display:inline-flex;height:38px;border:1px solid var(--line);border-radius:5px;overflow:hidden;background:var(--surface);max-width:100%;overflow-x:auto}
  .pl-seg label{position:relative;display:flex;flex:0 0 auto}
  .pl-seg input{position:absolute;opacity:0;width:1px;height:1px}
  .pl-seg span{display:flex;align-items:center;padding:0 13px;font-size:13px;font-weight:600;color:var(--muted);cursor:pointer;border-left:1px solid var(--line);white-space:nowrap}
  .pl-seg label:first-child span{border-left:0}
  .pl-seg span:hover{background:var(--soft);color:var(--ink)}
  .pl-seg input:checked+span{background:var(--blue);color:#fff}
  .pl-chips{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-top:12px}
  .pl-chip{display:inline-flex;align-items:center;gap:6px;height:28px;padding:0 8px 0 11px;border:1px solid var(--line);border-radius:14px;background:var(--soft);font-size:12px;font-weight:600;color:var(--ink);text-decoration:none}
  .pl-chip b{font-size:15px;line-height:1;color:var(--muted)}.pl-chip:hover b{color:var(--red)}
  .pl-reset{font-size:12px;font-weight:700}
  .pl-info{display:flex;flex-wrap:wrap;gap:6px 12px;align-items:center;justify-content:space-between;margin-top:12px;padding-top:10px;border-top:1px solid var(--line);font-size:12px;color:var(--muted)}
  .pl-fresh{font-weight:600}.pl-fresh.ok{background:#E6F4EE;color:var(--green)}.pl-fresh.warn{background:#FBF0DC;color:var(--amber)}
  .pl-fbar{transition:padding .2s ease}
  .pl-fbar.collapsed{padding-top:7px;padding-bottom:7px}
  .pl-fhead{display:flex;align-items:center;gap:10px;min-height:30px}
  .pl-fhead-t{font-size:12px;font-weight:700;color:var(--muted)}
  .pl-sum{display:none;flex:1 1 auto;min-width:0;align-items:center;gap:8px;overflow:hidden;white-space:nowrap}
  .pl-sum-txt{min-width:0;overflow:hidden;text-overflow:ellipsis;font-size:13px;font-weight:600;color:var(--ink)}
  .pl-sum .badge{flex:0 0 auto}
  .pl-fbar.collapsed .pl-fhead{cursor:pointer}
  .pl-fbar.collapsed .pl-sum{display:flex}
  .pl-fbar.collapsed .pl-fhead-t{display:none}
  .pl-ftoggle{margin-left:auto;flex:0 0 auto;display:inline-flex;align-items:center;gap:6px}
  .pl-ftoggle svg{width:15px;height:15px;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linejoin:round}
  .pl-body{display:grid;grid-template-rows:1fr;transition:grid-template-rows .2s ease}
  .pl-body>div{min-height:0;overflow:hidden;padding-top:10px}
  .pl-fbar.collapsed .pl-body{grid-template-rows:0fr}
  .pl-fbar.collapsed .pl-body>div{visibility:hidden;transition:visibility 0s .2s}
  .pl-fbar.noanim,.pl-fbar.noanim .pl-body,.pl-fbar.noanim .pl-body>div{transition:none}
  @media (prefers-reduced-motion:reduce){.pl-fbar,.pl-body,.pl-body>div{transition:none!important}}
  .pl-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,340px),1fr));gap:16px;margin-bottom:16px;align-items:stretch}
  .pl-grid>.mg-card{margin:0}
  .pl-chart{display:flex;flex-direction:column}
  .pl-chart-h{margin-bottom:10px}.pl-chart-h h2{margin:0;font-size:15px}
  .pl-src{margin:2px 0 0;font-size:11.5px;color:var(--muted)}
  .pl-canvas{position:relative;flex:1 1 0;min-height:260px;margin:0}.pl-canvas.tall{min-height:340px}
  p.pl-canvas{display:flex;align-items:center;justify-content:center}
  .pl-kpi{border-top-color:var(--blue)}
  .pl-kpi-h{display:flex;justify-content:space-between;align-items:flex-start;gap:8px}
  .pl-ico{flex:0 0 auto;width:20px;height:20px;fill:none;stroke:var(--sky);stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}
  .pl-kpi b{font-size:26px}
  .pl-kpi em{display:inline;margin:0}
  .pl-delta{font-style:normal;font-weight:700}.pl-delta.good{color:var(--green)}.pl-delta.bad{color:var(--red)}.pl-delta.na{font-weight:600;color:var(--amber)}
  .pl-dot{display:inline-block;width:10px;height:10px;border-radius:50%;margin-right:4px;vertical-align:middle}
  .mg-tabs{overflow-x:auto;white-space:nowrap}
  .st-bar{padding:14px 16px;margin-bottom:18px}
  .st-bar .pl-ctl{width:auto;min-width:170px;max-width:100%}
  .st-check{display:flex;align-items:center;gap:7px;height:38px;font-size:13px;font-weight:600}
  .st-habis{background:#991B1B;color:#fff}.st-kritis{background:#DC2626;color:#fff}.st-waspada{background:#FBF0DC;color:#8A5200}.st-aman{background:#E6F4EE;color:#1B6B4D}.st-diam{background:var(--soft);color:var(--muted)}
  .st-tag{display:block;width:max-content;margin-top:3px;font-size:11px;font-weight:700}.st-tag.mut{color:var(--blue)}.st-tag.ada{color:var(--red)}
  .st-sub{display:block;font-size:11.5px;font-weight:400;color:var(--muted)}
  .st-tbl{max-height:640px;overflow:auto}.st-tbl th{position:sticky;top:0;background:var(--surface);z-index:1}
  .st-mx td,.st-mx th{text-align:center}.st-mx th:first-child{text-align:left}.st-mx a{display:block;font-weight:700;text-decoration:none}.st-mx a.on{outline:2px solid var(--sky);border-radius:4px}
  .st-cek{display:flex;flex-wrap:wrap;gap:14px}.st-cek a{flex:1;min-width:220px;padding:12px 14px;border:1px solid var(--line);border-radius:6px;text-decoration:none;color:inherit}.st-cek a b{display:block;font-size:22px}.st-cek a.on{border-color:var(--sky)}
  .st-vital{border-left:4px solid #991B1B}
  .pl-period{margin:0 0 10px}
  .pl-month{margin:-6px 0 16px;padding:8px 12px;border:1px dashed var(--line);border-radius:6px;font-size:13px;color:var(--muted)}.pl-month b{color:var(--ink)}
  .pl-bpjs-n{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin:6px 0 12px}
  .pl-bpjs-n div{padding:12px;border:1px solid var(--line);border-radius:6px;border-top:3px solid var(--sky)}
  .pl-bpjs-n div.bad{border-top-color:var(--red)}.pl-bpjs-n div.warn{border-top-color:var(--amber)}
  .pl-bpjs-n b{display:block;font-size:30px;line-height:1.1}.pl-bpjs-n small{font-size:12px;color:var(--muted);font-weight:600}
  .mon-bar{position:fixed;top:10px;right:16px;z-index:30;display:flex;align-items:center;gap:12px;padding:6px 12px;background:var(--surface);border:1px solid var(--line);border-radius:8px;box-shadow:0 4px 14px rgba(20,40,74,.12);font-size:14px}
  .mon-bar b{font-size:22px;letter-spacing:.02em}.mon-bar span{color:var(--muted);font-weight:600}.mon-bar a{font-size:12px;font-weight:700}
  body.monitor .mg-tabs{padding-right:330px}
  @media (max-width:900px){.pl-r2{grid-template-columns:repeat(2,minmax(0,1fr))}}
  @media (max-width:640px){
    .pl-fbar{padding:10px 12px}
    .pl-ftoggle-l{display:none}
    .pl-r2{grid-template-columns:1fr}
    .pl-push{margin-left:0}
    .st-bar .pl-ctl{width:100%}
    .pl-row>*{width:100%}.pl-dates .pl-ctl{width:100%}.pl-dates>div{flex:1}
  }
</style>

@if($full && !$monitor)
<form class="card pl-fbar" method="get" action="{{ route('admin.bpjs.pelayanan') }}" data-filter data-noload data-fkey="bpjs.pelayanan.filter.{{ auth()->id() }}">
  <div class="pl-fhead" data-fhead>
    <span class="pl-fhead-t">Filter</span>
    <div class="pl-sum">
      <span class="pl-sum-txt" title="{{ implode(' · ', $summary) }}">{{ implode(' · ', $summary) }}</span>
      <span class="badge pl-fresh {{ $warn ? 'warn' : 'ok' }}">{{ $freshShort }}</span>
    </div>
    <button type="button" class="btn sm pl-ftoggle" data-ftoggle aria-expanded="true" aria-controls="pl-body" aria-label="Sembunyikan filter">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 5h18l-7 8v5l-4 2v-7z"/></svg><span class="pl-ftoggle-l" data-ftoggle-l>Sembunyikan filter</span>
    </button>
  </div>
  <div class="pl-body" id="pl-body"><div>
  <div class="pl-rows">
    <div class="pl-row">
      <fieldset>
        <legend class="pl-lbl">Periode</legend>
        <div class="pl-seg">@foreach(PR::PERIODS as $k => $label)<label><input type="radio" name="periode" value="{{ $k }}" @checked($f['periode'] === $k)><span>{{ $k === 'rentang' ? 'Rentang' : $label }}</span></label>@endforeach</div>
      </fieldset>
      <div class="pl-dates" data-rentang @if($f['periode'] !== 'rentang') hidden @endif>
        <div><label class="pl-lbl" for="pl-dari">Dari</label><input class="pl-ctl" type="date" id="pl-dari" name="dari" value="{{ $r->from->toDateString() }}"></div>
        <div><label class="pl-lbl" for="pl-sampai">Sampai</label><input class="pl-ctl" type="date" id="pl-sampai" name="sampai" value="{{ $r->to->toDateString() }}"></div>
      </div>
      <fieldset class="pl-push">
        <legend class="pl-lbl">Penjamin</legend>
        <div class="pl-seg">@foreach(PR::PENJAMIN as $k => $label)<label><input type="radio" name="penjamin" value="{{ $k }}" @checked($f['penjamin'] === $k)><span>{{ $label }}</span></label>@endforeach</div>
      </fieldset>
    </div>
    <div class="pl-row pl-r2">
      @foreach(['instalasi', 'ruangan', 'kelas'] as $k)
        <div>
          <label class="pl-lbl" for="pl-{{ $k }}">{{ $fields[$k] }}</label>
          <select class="pl-ctl" id="pl-{{ $k }}" name="{{ $k }}" data-f="{{ $k }}">
            <option value="">Semua</option>
            @foreach($options[$k] as $id => $nama)
              @php $inst = $k === 'ruangan' ? ($ruInst[$id] ?? []) : null; $off = $inst !== null && $f['instalasi'] && !in_array($f['instalasi'], $inst, true); @endphp
              <option value="{{ $id }}" @selected($f[$k] === $id) @if($inst !== null) data-inst="{{ implode(',', $inst) }}" @endif @if($off) hidden disabled @endif>{{ $nama }}</option>
            @endforeach
          </select>
        </div>
      @endforeach
      <div>
        <label class="pl-lbl" for="pl-dpjp">DPJP / dokter</label>
        <input class="pl-ctl" id="pl-dpjp" list="pl-dpjp-list" placeholder="Ketik nama dokter…" autocomplete="off" data-dpjp
          value="{{ $f['dpjp'] !== null ? $dpjpLabel($f['dpjp'], $options['dpjp'][$f['dpjp']] ?? '#'.$f['dpjp']) : '' }}">
        <input type="hidden" name="dpjp" value="{{ $f['dpjp'] }}">
        <datalist id="pl-dpjp-list">@foreach($options['dpjp'] as $id => $nama)<option value="{{ $dpjpLabel($id, $nama) }}" data-id="{{ $id }}"></option>@endforeach</datalist>
      </div>
    </div>
    <noscript><p><button class="btn sm pri">Terapkan</button></p></noscript>
  </div>

  @if($chips)
    <div class="pl-chips" aria-label="Filter aktif">
      @foreach($chips as [$label, $val, $url])
        <a class="pl-chip" href="{{ $url }}" data-keep-hash aria-label="Hapus filter {{ $label }}: {{ $val }}">{{ $label }}: {{ $val }} <b aria-hidden="true">×</b></a>
      @endforeach
      <a class="pl-reset" href="{{ route('admin.bpjs.pelayanan') }}" data-keep-hash>Reset semua</a>
    </div>
  @endif

  <div class="pl-info">
    <span>{{ $info }}</span>
    <span class="badge pl-fresh {{ $warn ? 'warn' : 'ok' }}" role="status" @if($lastError) title="Sinkron terakhir gagal {{ $lastError->created_at->translatedFormat('d M H:i') }}" @endif>{{ $fresh }}</span>
  </div>
  </div></div>
</form>
<script>
  /* Pasang status awal sebelum tampil agar tidak berkedip; default: tersembunyi di HP, tampil di desktop. */
  (function (f) {
    var v = null;
    try { v = localStorage.getItem(f.dataset.fkey); } catch (e) {}
    var hide = v === null ? window.matchMedia("(max-width:640px)").matches : v === "0";
    if (!hide) return;
    f.classList.add("collapsed", "noanim");
    var b = f.querySelector("[data-ftoggle]");
    b.setAttribute("aria-expanded", "false"); b.setAttribute("aria-label", "Tampilkan filter");
    f.querySelector("[data-ftoggle-l]").textContent = "Tampilkan filter";
  })(document.currentScript.previousElementSibling);
</script>
@endif

<nav class="mg-tabs" role="tablist" aria-label="Bagian dasbor">
  @foreach($tabs as $k => $label)<button type="button" role="tab" id="t-{{ $k }}" aria-controls="p-{{ $k }}" data-tab="{{ $k }}" aria-selected="false">{{ $label }}</button>@endforeach
</nav>
@foreach($tabs as $k => $label)
  <section class="mg-panel" id="p-{{ $k }}" role="tabpanel" aria-labelledby="t-{{ $k }}" hidden data-src="{{ route('admin.bpjs.pelayanan.tab', [$k] + ($k === 'stok' ? [] : $q)) }}"></section>
@endforeach
@endsection

@push('scripts')
<script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}"></script>
<script src="{{ asset('js/bpjs-pelayanan.js') }}?v=5"></script>
@endpush
