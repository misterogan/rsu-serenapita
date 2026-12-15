@use('App\Support\Fmt', 'F')
<div class="mg-kpis">
  @include('admin.bpjs._kpi', ['label' => 'Kunjungan', 'value' => F::n($kpi['kunjungan']), 'cur' => $kpi['kunjungan'], 'prev' => $prev['kunjungan']])
  @include('admin.bpjs._kpi', ['label' => 'Masuk rawat inap', 'value' => F::n($kpi['masuk']), 'cur' => $kpi['masuk'], 'prev' => $prev['masuk']])
  @include('admin.bpjs._kpi', ['label' => 'Pulang rawat inap', 'value' => F::n($kpi['pulang']), 'cur' => $kpi['pulang'], 'prev' => $prev['pulang']])
  @include('admin.bpjs._kpi', ['label' => 'Sedang dirawat', 'value' => F::n($kpi['dirawat']), 'note' => 'saat ini, tanpa filter periode'])
  @include('admin.bpjs._kpi', ['label' => 'Rata-rata lama rawat', 'value' => $kpi['alos'] !== null ? F::n($kpi['alos'], 1).' hari' : '—', 'cur' => $kpi['alos'], 'prev' => $prev['alos']])
  @include('admin.bpjs._kpi', ['label' => 'Total tagihan pasien pulang', 'value' => F::rps($kpi['tagihan']), 'cur' => $kpi['tagihan'], 'prev' => $prev['tagihan']])
  @include('admin.bpjs._kpi', ['label' => 'Rata-rata tagihan per pasien pulang', 'value' => $kpi['rata'] !== null ? F::rps($kpi['rata']) : '—', 'cur' => $kpi['rata'], 'prev' => $prev['rata']])
  @include('admin.bpjs._kpi', ['label' => 'Meninggal', 'value' => F::n($kpi['meninggal']), 'cur' => $kpi['meninggal'], 'prev' => $prev['meninggal']])
  @if($kpi['bor'] !== null)
    @include('admin.bpjs._kpi', ['label' => 'BOR periode', 'value' => F::n($kpi['bor'], 1).'%', 'cur' => $kpi['bor'], 'prev' => $prev['bor']])
  @else
    @include('admin.bpjs._kpi', ['label' => 'BOR periode', 'value' => '—', 'note' => $beds ? 'hanya tanpa filter ruangan/kelas' : 'jumlah tempat tidur belum tersinkron'])
  @endif
</div>

<div class="pl-grid">
  @include('admin.bpjs._chart', ['title' => 'Kunjungan per hari per instalasi', 'chart' => $charts['kunjungan'], 'src' => 'pendaftaran SIMRS (tanggal pendaftaran), tanpa pendaftaran batal'])
  @include('admin.bpjs._chart', ['title' => 'Masuk vs pulang rawat inap per hari', 'chart' => $charts['masukPulang'], 'src' => 'admisi SIMRS (tanggal admisi dan tanggal pulang)'])
  @include('admin.bpjs._chart', ['title' => 'Jumlah pasien dirawat per hari (sensus)', 'chart' => $charts['sensus'], 'src' => 'dihitung dari tanggal admisi dan tanggal pulang; masuk dan pulang di hari yang sama dihitung 1 hari'.($beds ? ' · '.$beds.' tempat tidur aktif' : '')])
</div>
