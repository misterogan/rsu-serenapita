@use('App\Support\Fmt', 'F')
<div class="mg-kpis">
  @include('admin.bpjs._kpi', ['label' => 'Kunjungan', 'icon' => 'users', 'value' => F::n($kpi['kunjungan']), 'compare' => true, 'cur' => $kpi['kunjungan'], 'base' => $prev['kunjungan']])
  @include('admin.bpjs._kpi', ['label' => 'Masuk rawat inap', 'icon' => 'in', 'value' => F::n($kpi['masuk']), 'compare' => true, 'cur' => $kpi['masuk'], 'base' => $prev['masuk']])
  @include('admin.bpjs._kpi', ['label' => 'Pulang rawat inap', 'icon' => 'out', 'value' => F::n($kpi['pulang']), 'compare' => true, 'cur' => $kpi['pulang'], 'base' => $prev['pulang']])
  @include('admin.bpjs._kpi', ['label' => 'Sedang dirawat', 'icon' => 'bed', 'value' => F::n($kpi['dirawat']), 'note' => 'saat ini, tanpa filter periode'])
  @include('admin.bpjs._kpi', ['label' => 'Rata-rata lama rawat', 'icon' => 'clock', 'value' => $kpi['alos'] !== null ? F::n($kpi['alos'], 1).' hari' : '—', 'compare' => true, 'cur' => $kpi['alos'], 'base' => $prev['alos'], 'upGood' => false])
  @include('admin.bpjs._kpi', ['label' => 'Total tagihan pasien pulang', 'icon' => 'money', 'value' => F::rps($kpi['tagihan']), 'compare' => true, 'cur' => $kpi['tagihan'], 'base' => $prev['tagihan'], 'upGood' => false])
  @include('admin.bpjs._kpi', ['label' => 'Rata-rata tagihan per pasien pulang', 'icon' => 'money', 'value' => $kpi['rata'] !== null ? F::rps($kpi['rata']) : '—', 'compare' => true, 'cur' => $kpi['rata'], 'base' => $prev['rata'], 'upGood' => false])
  @include('admin.bpjs._kpi', ['label' => 'Meninggal', 'icon' => 'heart', 'value' => F::n($kpi['meninggal']), 'compare' => true, 'cur' => $kpi['meninggal'], 'base' => $prev['meninggal'], 'upGood' => false])
  @if($kpi['bor'] !== null)
    @include('admin.bpjs._kpi', ['label' => 'BOR periode', 'icon' => 'pct', 'value' => F::n($kpi['bor'], 1).'%', 'compare' => true, 'cur' => $kpi['bor'], 'base' => $prev['bor']])
  @else
    @include('admin.bpjs._kpi', ['label' => 'BOR periode', 'icon' => 'pct', 'value' => '—', 'note' => $beds ? 'hanya tanpa filter ruangan/kelas' : 'jumlah tempat tidur belum tersinkron'])
  @endif
</div>

<div class="pl-grid">
  @include('admin.bpjs._chart', ['title' => 'Kunjungan per hari per instalasi', 'chart' => $charts['kunjungan'], 'src' => 'pendaftaran SIMRS (tanggal pendaftaran), tanpa pendaftaran batal'])
  @include('admin.bpjs._chart', ['title' => 'Masuk vs pulang rawat inap per hari', 'chart' => $charts['masukPulang'], 'src' => 'admisi SIMRS (tanggal admisi dan tanggal pulang)'])
  @include('admin.bpjs._chart', ['title' => 'Jumlah pasien dirawat per hari (sensus)', 'chart' => $charts['sensus'], 'src' => 'dihitung dari tanggal admisi dan tanggal pulang; masuk dan pulang di hari yang sama dihitung 1 hari'.($beds ? ' · '.$beds.' tempat tidur aktif' : '')])
</div>
