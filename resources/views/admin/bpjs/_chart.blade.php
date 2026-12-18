{{-- Satu grafik: $title, $chart (labels/datasets), $src (keterangan sumber), opsional $tall, $span (2 kolom di layar lebar). Tinggi kartu seragam per baris grid. --}}
@php
  $hasData = !empty($chart['labels']) && collect($chart['datasets'] ?? [])->contains(fn ($d) => collect($d['data'] ?? [])->filter(fn ($v) => $v)->isNotEmpty());
@endphp
<div class="card mg-card pl-chart{{ !empty($span) ? ' pl-span2' : '' }}">
  <div class="pl-chart-h">
    <h2>{{ $title }}</h2>
    <p class="pl-src">Sumber: {{ $src }}</p>
  </div>
  @if($hasData)
    <div class="pl-canvas{{ !empty($tall) ? ' tall' : '' }}"><canvas role="img" aria-label="{{ $title }}" data-chart="{{ json_encode($chart) }}"></canvas></div>
  @else
    <p class="mg-empty pl-canvas">Tidak ada data untuk filter ini.</p>
  @endif
</div>
