@extends('layouts.admin', ['current' => 'bpjs'])
@use('App\Services\Bpjs\PelayananReport', 'PR')
@section('title', 'Dasbor Pelayanan & Biaya')
@section('content')
<x-admin-head module="bpjs" desc="Pasien datang, dirawat, dan pulang; biayanya; dan siapa yang perlu perhatian. Data dari salinan lokal SIMRS, bukan langsung dari SIMRS.">
  <a class="btn sm" href="{{ route('admin.bpjs.index') }}">Monitoring tier</a>
  @if($isAdmin)<a class="btn sm" href="{{ route('admin.bpjs.tier') }}">Setting tier</a>@endif
</x-admin-head>

<style>
  .pl-filters{display:flex;flex-wrap:wrap;gap:8px 12px;align-items:flex-end}
  .pl-filters label{display:flex;flex-direction:column;font-size:.8rem;gap:2px}
  .pl-filters select,.pl-filters input{max-width:220px}
  .pl-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,340px),1fr));gap:16px;margin-bottom:16px}
  .pl-grid>.mg-card{margin:0}
  .pl-canvas{position:relative;height:260px}.pl-canvas.tall{height:340px}
  .pl-src{margin:6px 0 0;font-size:.75rem}
  .pl-delta{font-style:normal;font-weight:600}.pl-delta.up{color:#16a34a}.pl-delta.down{color:#dc2626}
  .pl-dot{display:inline-block;width:10px;height:10px;border-radius:50%;margin-right:4px;vertical-align:middle}
  .mg-tabs{overflow-x:auto;white-space:nowrap}
  @media (max-width:640px){.pl-filters select,.pl-filters input{max-width:none;width:100%}.pl-filters label{flex:1 1 45%}}
</style>

<form class="card mg-period" method="get" action="{{ route('admin.bpjs.pelayanan') }}" data-noload>
  <div class="pl-filters">
    <label>Periode
      <select name="periode" data-periode>@foreach(PR::PERIODS as $k => $label)<option value="{{ $k }}" @selected($r->f['periode'] === $k)>{{ $label }}</option>@endforeach</select></label>
    <label data-rentang @if($r->f['periode'] !== 'rentang') hidden @endif>Dari <input type="date" name="dari" value="{{ $r->from->toDateString() }}"></label>
    <label data-rentang @if($r->f['periode'] !== 'rentang') hidden @endif>Sampai <input type="date" name="sampai" value="{{ $r->to->toDateString() }}"></label>
    <label>Penjamin
      <select name="penjamin">@foreach(PR::PENJAMIN as $k => $label)<option value="{{ $k }}" @selected($r->f['penjamin'] === $k)>{{ $label }}</option>@endforeach</select></label>
    @foreach(['instalasi' => 'Instalasi', 'ruangan' => 'Ruangan', 'kelas' => 'Kelas', 'dpjp' => 'DPJP / dokter'] as $key => $label)
      <label>{{ $label }}
        <select name="{{ $key }}"><option value="">Semua</option>@foreach($options[$key] as $id => $nama)<option value="{{ $id }}" @selected($r->f[$key] === $id)>{{ $nama }}</option>@endforeach</select></label>
    @endforeach
    <button class="btn sm pri">Terapkan</button>
    <a class="btn sm" href="{{ route('admin.bpjs.pelayanan') }}" data-keep-hash>Reset</a>
  </div>
  <div class="mg-meta">
    Periode {{ $r->from->translatedFormat('d M Y') }} – {{ $r->to->translatedFormat('d M Y') }}
    · pembanding {{ $r->prevFrom->translatedFormat('d M Y') }} – {{ $r->prevTo->translatedFormat('d M Y') }}
    · Data per {{ $syncedAt ? $syncedAt->translatedFormat('d M Y H:i') : '-' }}
  </div>
</form>

@include('admin.bpjs._fresh')

<nav class="mg-tabs" role="tablist" aria-label="Bagian dasbor">
  @foreach($tabs as $k => $label)<button type="button" role="tab" id="t-{{ $k }}" aria-controls="p-{{ $k }}" data-tab="{{ $k }}" aria-selected="false">{{ $label }}</button>@endforeach
</nav>
@foreach($tabs as $k => $label)
  <section class="mg-panel" id="p-{{ $k }}" role="tabpanel" aria-labelledby="t-{{ $k }}" hidden data-src="{{ route('admin.bpjs.pelayanan.tab', [$k] + $q) }}"></section>
@endforeach
@endsection

@push('scripts')
<script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}"></script>
<script src="{{ asset('js/bpjs-pelayanan.js') }}?v=1"></script>
@endpush
