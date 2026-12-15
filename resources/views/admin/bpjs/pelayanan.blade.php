@extends('layouts.admin', ['current' => 'bpjs'])
@use('App\Services\Bpjs\PelayananReport', 'PR')
@section('title', 'Dasbor Pelayanan & Biaya')
@section('content')
<x-admin-head module="bpjs" desc="Pasien datang, dirawat, dan pulang; biayanya; dan siapa yang perlu perhatian. Data dari salinan lokal SIMRS, bukan langsung dari SIMRS.">
  <a class="btn sm" href="{{ route('admin.bpjs.index') }}">Monitoring tier</a>
  @if($isAdmin)<a class="btn sm" href="{{ route('admin.bpjs.tier') }}">Setting tier</a>@endif
</x-admin-head>

@php
  $f = $r->f;
  $fields = ['instalasi' => 'Instalasi', 'ruangan' => 'Ruangan', 'kelas' => 'Kelas', 'dpjp' => 'DPJP'];
  $without = fn (array $keys) => route('admin.bpjs.pelayanan', array_diff_key($q, array_flip($keys)));
  $chips = [];
  if ($f['periode'] !== 'bulan') {
      $chips[] = ['Periode', $f['periode'] === 'rentang' ? PR::rangeLabel($r->from, $r->to) : PR::PERIODS[$f['periode']], $without(['periode', 'dari', 'sampai'])];
  }
  if ($f['penjamin'] !== 'bpjs') {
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
@endphp

<style>
  .pl-fbar{position:sticky;top:62px;z-index:15;padding:14px 16px;margin-bottom:18px;box-shadow:0 4px 14px rgba(20,40,74,.06)}
  .pl-fbar fieldset{border:0;margin:0;padding:0;min-width:0}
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
  .pl-ftoggle{display:none}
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
  @media (max-width:900px){.pl-r2{grid-template-columns:repeat(2,minmax(0,1fr))}}
  @media (max-width:640px){
    .pl-fbar{padding:10px 12px}
    .pl-ftoggle{display:inline-flex}
    .pl-fbar:not(.open) .pl-rows{display:none}
    .pl-rows{margin-top:12px}
    .pl-r2{grid-template-columns:1fr}
    .pl-push{margin-left:0}
    .pl-row>*{width:100%}.pl-dates .pl-ctl{width:100%}.pl-dates>div{flex:1}
  }
</style>

<form class="card pl-fbar" method="get" action="{{ route('admin.bpjs.pelayanan') }}" data-filter data-noload>
  <button type="button" class="btn sm pl-ftoggle" data-ftoggle aria-expanded="false" aria-controls="pl-rows">Filter ({{ count($chips) }} aktif)</button>
  <div class="pl-rows" id="pl-rows">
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
</form>

<nav class="mg-tabs" role="tablist" aria-label="Bagian dasbor">
  @foreach($tabs as $k => $label)<button type="button" role="tab" id="t-{{ $k }}" aria-controls="p-{{ $k }}" data-tab="{{ $k }}" aria-selected="false">{{ $label }}</button>@endforeach
</nav>
@foreach($tabs as $k => $label)
  <section class="mg-panel" id="p-{{ $k }}" role="tabpanel" aria-labelledby="t-{{ $k }}" hidden data-src="{{ route('admin.bpjs.pelayanan.tab', [$k] + $q) }}"></section>
@endforeach
@endsection

@push('scripts')
<script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}"></script>
<script src="{{ asset('js/bpjs-pelayanan.js') }}?v=2"></script>
@endpush
