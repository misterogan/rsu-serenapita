{{-- Kartu KPI: $label, $value (sudah diformat), opsional $cur/$prev untuk naik/turun %, $note. --}}
@php $d = isset($prev) && $prev !== null && isset($cur) && $cur !== null ? \App\Support\Fmt::delta($cur, $prev) : null; @endphp
<div class="mg-kpi">
  <small>{{ $label }}</small><b>{{ $value }}</b>
  <span>
    @if($d !== null)
      <em class="pl-delta {{ $d > 0 ? 'up' : ($d < 0 ? 'down' : '') }}">{{ $d > 0 ? '▲' : ($d < 0 ? '▼' : '■') }} {{ \App\Support\Fmt::n(abs($d), 1) }}%</em> vs periode sebelumnya
    @elseif(isset($prev))
      <em class="pl-delta">—</em> vs periode sebelumnya
    @else
      {{ $note ?? '' }}
    @endif
  </span>
</div>
