{{-- Satu grafik: $title, $chart (labels/datasets), $src (keterangan sumber), opsional $tall. --}}
@php
  $hasData = !empty($chart['labels']) && collect($chart['datasets'] ?? [])->contains(fn ($d) => collect($d['data'] ?? [])->filter(fn ($v) => $v)->isNotEmpty());
@endphp
<div class="card mg-card pl-chart">
  <div class="mg-h"><h2>{{ $title }}</h2></div>
  @if($hasData)
    <div class="pl-canvas{{ !empty($tall) ? ' tall' : '' }}"><canvas role="img" aria-label="{{ $title }}" data-chart="{{ json_encode($chart) }}"></canvas></div>
  @else
    <p class="mg-empty">Tidak ada data untuk filter ini.</p>
  @endif
  <p class="mg-note pl-src">Sumber: {{ $src }}</p>
</div>
