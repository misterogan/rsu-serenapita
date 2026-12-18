{{-- Kartu KPI: $label, $value (sudah diformat), opsional $title (tooltip angka penuh), opsional $icon, $note, $pasien (jumlah orang unik; null = belum tersinkron), $sub (teks di bawah angka).
     Pembanding: 'compare' => true dengan $cur/$base; $upGood false bila naik itu buruk (tagihan, lama rawat); opsional $vs (teks pembanding, default "periode sebelumnya"). --}}
@php
  $cmp = !empty($compare);
  $ok = $cmp && $r->hasComparison();
  $d = $ok && isset($cur, $base) ? \App\Support\Fmt::delta($cur, $base) : null;
  $tone = $d === null || $d == 0 ? '' : ((($d > 0) === ($upGood ?? true)) ? 'good' : 'bad');
  $paths = [
    'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8"/>',
    'in' => '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><path d="m10 17 5-5-5-5M15 12H3"/>',
    'out' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5M21 12H9"/>',
    'bed' => '<path d="M2 4v16M2 8h18a2 2 0 0 1 2 2v10M2 17h20"/><path d="M6 8v9"/>',
    'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    'money' => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/>',
    'heart' => '<path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1-1.1a5.5 5.5 0 0 0-7.8 7.8L12 21l8.8-8.6a5.5 5.5 0 0 0 0-7.8z"/>',
    'alert' => '<path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4M12 17h.01"/>',
    'pct' => '<path d="M19 5 5 19"/><circle cx="6.5" cy="6.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/>',
  ];
@endphp
<div class="mg-kpi pl-kpi">
  <div class="pl-kpi-h">
    <small>{{ $label }}</small>
    @if(!empty($icon) && isset($paths[$icon]))<svg class="pl-ico" viewBox="0 0 24 24" aria-hidden="true">{!! $paths[$icon] !!}</svg>@endif
  </div>
  <b{!! isset($title) ? ' title="'.e($title).'"' : '' !!}>{{ $value }}</b>
  @isset($pasien)<span>dari {{ \App\Support\Fmt::n($pasien) }} pasien</span>@endisset
  @isset($sub)<span>{{ $sub }}</span>@endisset
  <span>
    @if($cmp && !$ok)
      <em class="pl-delta na">pembanding belum tersedia</em>
    @elseif($d !== null)
      <em class="pl-delta {{ $tone }}">{{ $d > 0 ? '▲' : ($d < 0 ? '▼' : '■') }} {{ \App\Support\Fmt::n(abs($d), 1) }}%</em> vs {{ $vs ?? 'periode sebelumnya' }}
    @elseif($cmp)
      <em class="pl-delta">—</em> vs {{ $vs ?? 'periode sebelumnya' }}
    @else
      {{ $note ?? '' }}
    @endif
  </span>
</div>
