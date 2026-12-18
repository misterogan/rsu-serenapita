@use('App\Support\Fmt', 'F')
@use('App\Services\Bpjs\PelayananReport', 'PR')
@php
  $vs = $r->f['periode'] === 'hari' ? 'kemarin' : 'periode sebelumnya';
  $k = fn (string $label, string $key, string $icon, array $x = []) => ['label' => $label, 'icon' => $icon, 'value' => F::n($kpi[$key]),
      'compare' => true, 'cur' => $kpi[$key], 'base' => $prev[$key], 'vs' => $vs] + $x;
  $srcKunjungan = 'pendaftaran SIMRS (tanggal pendaftaran), tanpa pendaftaran batal';
@endphp
<span hidden data-asof="{{ $syncedAt?->format('H:i') }}"></span>
<p class="mg-note pl-period">{{ $r->f['periode'] === 'rentang' ? PR::rangeLabel($r->from, $r->to) : PR::PERIODS[$r->f['periode']] }} · {{ PR::rangeLabel($r->from, $r->periodEnd()) }} · Penjamin {{ PR::PENJAMIN[$r->f['penjamin']] }}</p>

<div class="mg-kpis pl-kpis6">
  @include('admin.bpjs._kpi', $k('Total kunjungan', 'kunjungan', 'users', ['sub' => 'RJ '.F::n($kpi['rj']).' · IGD '.F::n($kpi['igd']).($kpi['lainnya'] ? ' · lainnya '.F::n($kpi['lainnya']) : '')]))
  @include('admin.bpjs._kpi', $k('Rawat Jalan', 'rj', 'users'))
  @include('admin.bpjs._kpi', $k('IGD', 'igd', 'alert'))
  @include('admin.bpjs._kpi', $k('RI masuk', 'masuk', 'in', ['sub' => 'admisi rawat inap']))
  @include('admin.bpjs._kpi', $k('Rujuk rawat inap', 'rujuk_ri', 'in', ['sub' => 'status periksa rujuk RI']))
  @include('admin.bpjs._kpi', ['label' => 'Sedang dirawat', 'icon' => 'bed', 'value' => F::n($kpi['dirawat']), 'note' => 'saat ini, tanpa filter periode'])
  @include('admin.bpjs._kpi', $k('Transaksi kasir', 'transaksi', 'money'))
  @include('admin.bpjs._kpi', ['label' => 'Nilai tagihan kasir', 'icon' => 'money', 'value' => F::rps($kpi['nilai'], 1), 'title' => F::rp($kpi['nilai']),
    'compare' => true, 'cur' => $kpi['nilai'], 'base' => $prev['nilai'], 'vs' => $vs])
</div>
@if($bulan)
  <p class="pl-month"><b>Bulan ini</b> ({{ PR::rangeLabel($bulan['from'], $bulan['to']) }}):
    kunjungan {{ F::n($bulan['kunjungan']) }} · RJ {{ F::n($bulan['rj']) }} · IGD {{ F::n($bulan['igd']) }} · RI masuk {{ F::n($bulan['masuk']) }}
    · rujuk RI {{ F::n($bulan['rujuk_ri']) }} · transaksi kasir {{ F::n($bulan['transaksi']) }} · tagihan {{ F::rps($bulan['nilai'], 1) }}</p>
@endif
@unless($kasirSynced)<p class="mg-note"><b>Data kasir belum tersinkron.</b></p>@endunless

<div class="pl-grid">
  @include('admin.bpjs._chart', ['title' => 'Kunjungan per cara bayar', 'chart' => $charts['carabayar'], 'src' => $srcKunjungan])
  @include('admin.bpjs._chart', ['title' => 'Jenis kunjungan', 'chart' => $charts['jenis'], 'src' => 'instalasi pendaftaran (sama dengan Laporan Kunjungan SIMRS); rawat inap ada di KPI RI masuk'])
  <div class="card mg-card pl-bpjs">
    <div class="pl-chart-h"><h2>Pasien BPJS rawat inap</h2><p class="pl-src">Sumber: Monitoring Tier, kondisi saat ini, tanpa filter</p></div>
    <div class="pl-bpjs-n">
      <div><b>{{ F::n($bpjs['aktif']) }}</b><small>sedang dirawat</small></div>
      <div class="bad"><b>{{ F::n($bpjs['atas']) }}</b><small>tagihan ≥ tier atas</small></div>
      <div class="warn"><b>{{ F::n($bpjs['antara']) }}</b><small>di antara tier bawah–atas</small></div>
    </div>
    <p class="pl-src">Tier atas = batas, tier bawah = waspada (Setting tier).@if($bpjs['inacbg']) {{ F::n($bpjs['inacbg']) }} pasien dengan estimasi INA-CBG memakai ≥ 100% dan 75–100% estimasi.@endif</p>
    <p><a class="mg-a" href="{{ route('admin.bpjs.index') }}">Buka Monitoring Tier</a></p>
  </div>
</div>
<div class="pl-grid">
  @include('admin.bpjs._chart', ['title' => 'Kunjungan harian: BPJS vs UMUM', 'chart' => $charts['harian'], 'src' => $srcKunjungan.'; ditumpuk', 'span' => true])
  @include('admin.bpjs._chart', ['title' => '10 poli/ruangan dengan kunjungan terbanyak', 'chart' => $charts['poli'], 'src' => 'ruangan pendaftaran'])
</div>
@if($charts['diagnosa'])
<div class="pl-grid">
  @include('admin.bpjs._chart', ['title' => 'Diagnosa utama pasien pulang rawat inap', 'chart' => $charts['diagnosa'], 'src' => '10 kode ICD terbanyak, menurut tanggal pulang', 'span' => true])
</div>
@endif
