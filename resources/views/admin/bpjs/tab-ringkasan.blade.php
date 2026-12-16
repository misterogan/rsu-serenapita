@use('App\Support\Fmt', 'F')
<div class="mg-h"><h2>Tagihan kasir</h2></div>
<div class="mg-kpis">
  @include('admin.bpjs._kpi', ['label' => 'Transaksi', 'icon' => 'users', 'value' => F::n($kasir['transaksi']), 'sub' => 'dari '.F::n($kasir['pembayaran']).' nomor pembayaran', 'compare' => true, 'cur' => $kasir['transaksi'], 'base' => $kasirPrev['transaksi']])
  @include('admin.bpjs._kpi', ['label' => 'Nilai tagihan', 'icon' => 'money', 'value' => F::rps($kasir['nilai']), 'compare' => true, 'cur' => $kasir['nilai'], 'base' => $kasirPrev['nilai']])
  @include('admin.bpjs._kpi', ['label' => 'Dijamin penjamin', 'icon' => 'money', 'value' => F::rps($kasir['dijamin']), 'compare' => true, 'cur' => $kasir['dijamin'], 'base' => $kasirPrev['dijamin']])
</div>
<p class="mg-note">Sesuai menu Kasir &gt; Informasi Pasien Sudah Bayar; diskon per item umum belum termasuk.
  @if($r->f['ruangan'] || $r->f['kelas'] || $r->f['dpjp']) Filter ruangan, kelas, dan DPJP tidak berlaku untuk tagihan kasir.@endif
  @unless($kasirSynced) <b>Data kasir belum tersinkron.</b>@endunless</p>
<div class="pl-grid">
  @include('admin.bpjs._chart', ['title' => 'Nilai tagihan kasir per cara bayar', 'chart' => $charts['kasirCarabayar'], 'src' => 'pembayaran kasir SIMRS (tanggal pembayaran), tanpa pembayaran batal'])
  @include('admin.bpjs._chart', ['title' => 'Nilai tagihan kasir per instalasi', 'chart' => $charts['kasirInstalasi'], 'src' => 'instalasi akhir; Farmasi = pembayaran tanpa pendaftaran'])
</div>

<div class="mg-h"><h2>Pelayanan</h2></div>
<div class="mg-kpis">
  @include('admin.bpjs._kpi', ['label' => 'Kunjungan', 'icon' => 'users', 'value' => F::n($kpi['kunjungan']), 'pasien' => $kpi['kunjunganPasien'], 'compare' => true, 'cur' => $kpi['kunjungan'], 'base' => $prev['kunjungan']])
  @include('admin.bpjs._kpi', ['label' => 'Masuk rawat inap', 'icon' => 'in', 'value' => F::n($kpi['masuk']), 'pasien' => $kpi['masukPasien'], 'compare' => true, 'cur' => $kpi['masuk'], 'base' => $prev['masuk']])
  @include('admin.bpjs._kpi', ['label' => 'Total kunjungan pulang', 'icon' => 'out', 'value' => F::n($kpi['pulangTotal']), 'pasien' => $kpi['pulangTotalPasien'], 'compare' => true, 'cur' => $kpi['pulangTotal'], 'base' => $prev['pulangTotal']])
  @include('admin.bpjs._kpi', ['label' => 'Pulang rawat jalan & IGD', 'icon' => 'out', 'value' => F::n($kpi['pulangRj']), 'pasien' => $kpi['pulangRjPasien'], 'compare' => true, 'cur' => $kpi['pulangRj'], 'base' => $prev['pulangRj']])
  @include('admin.bpjs._kpi', ['label' => 'Pulang rawat inap', 'icon' => 'out', 'value' => F::n($kpi['pulang']), 'pasien' => $kpi['pulangPasien'], 'compare' => true, 'cur' => $kpi['pulang'], 'base' => $prev['pulang']])
  @include('admin.bpjs._kpi', ['label' => 'Sedang dirawat', 'icon' => 'bed', 'value' => F::n($kpi['dirawat']), 'pasien' => $kpi['dirawatPasien'], 'note' => 'saat ini, tanpa filter periode'])
  @include('admin.bpjs._kpi', ['label' => 'Rata-rata lama rawat (rawat inap)', 'icon' => 'clock', 'value' => $kpi['alos'] !== null ? F::n($kpi['alos'], 1).' hari' : '—', 'compare' => true, 'cur' => $kpi['alos'], 'base' => $prev['alos'], 'upGood' => false])
  @include('admin.bpjs._kpi', ['label' => 'Total tagihan pulang rawat inap', 'icon' => 'money', 'value' => F::rps($kpi['tagihan']), 'compare' => true, 'cur' => $kpi['tagihan'], 'base' => $prev['tagihan'], 'upGood' => false])
  @include('admin.bpjs._kpi', ['label' => 'Rata-rata tagihan per kunjungan pulang rawat inap', 'icon' => 'money', 'value' => $kpi['rata'] !== null ? F::rps($kpi['rata']) : '—', 'compare' => true, 'cur' => $kpi['rata'], 'base' => $prev['rata'], 'upGood' => false])
  @include('admin.bpjs._kpi', ['label' => 'Meninggal (rawat inap)', 'icon' => 'heart', 'value' => F::n($kpi['meninggal']), 'compare' => true, 'cur' => $kpi['meninggal'], 'base' => $prev['meninggal'], 'upGood' => false])
  @if($kpi['bor'] !== null)
    @include('admin.bpjs._kpi', ['label' => 'BOR periode', 'icon' => 'pct', 'value' => F::n($kpi['bor'], 1).'%', 'compare' => true, 'cur' => $kpi['bor'], 'base' => $prev['bor']])
  @else
    @include('admin.bpjs._kpi', ['label' => 'BOR periode', 'icon' => 'pct', 'value' => '—', 'note' => $beds ? 'hanya tanpa filter ruangan/kelas' : 'jumlah tempat tidur belum tersinkron'])
  @endif
</div>
@include('admin.bpjs._pulang-note')

<div class="pl-grid">
  @include('admin.bpjs._chart', ['title' => 'Kunjungan per hari per instalasi', 'chart' => $charts['kunjungan'], 'src' => 'pendaftaran SIMRS (tanggal pendaftaran), tanpa pendaftaran batal'])
  @include('admin.bpjs._chart', ['title' => 'Kunjungan pulang per instalasi', 'chart' => $charts['pulangInstalasi'], 'src' => 'instalasi pendaftaran, per pendaftaran unik'])
  @include('admin.bpjs._chart', ['title' => 'Masuk vs pulang rawat inap per hari', 'chart' => $charts['masukPulang'], 'src' => 'admisi SIMRS (tanggal admisi dan tanggal pulang)'])
  @include('admin.bpjs._chart', ['title' => 'Jumlah pasien dirawat per hari (sensus)', 'chart' => $charts['sensus'], 'src' => 'dihitung dari tanggal admisi dan tanggal pulang; masuk dan pulang di hari yang sama dihitung 1 hari'.($beds ? ' · '.$beds.' tempat tidur aktif' : '')])
</div>
