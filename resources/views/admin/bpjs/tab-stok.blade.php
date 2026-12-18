@use('App\Support\Fmt', 'F')
@use('App\Services\Bpjs\StokReport', 'SR')
@use('App\Services\Bpjs\StokStatus', 'SS')
@php
  $cfg = config('serenapita.stok');
  $qty = fn ($v) => F::n($v, fmod((float) $v, 1.0) == 0.0 ? 0 : 2);
  $semua = $f['ruangan'] === 'semua';
  $tabUrl = route('admin.bpjs.pelayanan.tab', 'stok');
  $link = fn (array $set) => $tabUrl.'?'.http_build_query(array_filter(array_merge($sq, $set), fn ($v) => $v !== null && $v !== ''));
  $rp = fn ($v) => $v === null ? '—' : F::rps($v, 1);
  $fresh = ($syncedAt ? 'Data per '.($syncedAt->isToday() ? $syncedAt->format('H:i') : $syncedAt->translatedFormat('d M Y H:i')) : 'Belum pernah sinkron')
      .' · '.($stale ? 'belum diperbarui lebih dari '.SR::STALE_MINUTES.' menit' : 'diperbarui tiap '.SR::SYNC_EVERY_MINUTES.' menit');
@endphp
<span hidden data-asof="{{ $syncedAt?->format('H:i') }}"></span>
@if($stale)
  <div class="flash err" role="status">{{ $syncedAt ? 'Data stok belum diperbarui lebih dari '.SR::STALE_MINUTES.' menit; angka di bawah mungkin sudah berubah.' : 'Data stok belum pernah disinkronkan dari SIMRS.' }}</div>
@endif

<form class="card st-bar" method="get" action="{{ route('admin.bpjs.pelayanan.tab', 'stok') }}" data-panel-filter data-noload>
  <div class="pl-row">
    <fieldset>
      <legend class="pl-lbl">Ruangan</legend>
      <div class="pl-seg">@foreach(SR::RUANGAN as $k => $label)<label><input type="radio" name="ruangan" value="{{ $k }}" @checked($f['ruangan'] === $k)><span>{{ $label }}</span></label>@endforeach</div>
    </fieldset>
    <div><label class="pl-lbl" for="st-jenis">Jenis</label>
      <select class="pl-ctl" id="st-jenis" name="jenis"><option value="">Semua</option>@foreach($jenisOptions as $j)<option value="{{ $j }}" @selected($f['jenis'] === $j)>{{ $j }}</option>@endforeach</select></div>
    <div><label class="pl-lbl" for="st-status">Status</label>
      <select class="pl-ctl" id="st-status" name="status"><option value="">Semua</option>@foreach(SS::LABELS as $k => $label)<option value="{{ $k }}" @selected($f['status'] === $k)>{{ $label }}</option>@endforeach</select></div>
    <div><label class="pl-lbl" for="st-abc">ABC</label>
      <select class="pl-ctl" id="st-abc" name="abc"><option value="">Semua</option>@foreach(SR::ABC as $k => $label)<option value="{{ $k }}" @selected(($f['abc'] ?? null) === $k)>{{ $label }}</option>@endforeach</select></div>
    <div><label class="pl-lbl" for="st-ven">VEN</label>
      <select class="pl-ctl" id="st-ven" name="ven"><option value="">Semua</option>@foreach(SR::VEN as $k => $label)<option value="{{ $k }}" @selected(($f['ven'] ?? null) === $k)>{{ $label }}</option>@endforeach</select></div>
    <div><label class="pl-lbl" for="st-cek">Kelengkapan</label>
      <select class="pl-ctl" id="st-cek" name="cek"><option value="">Semua</option>@foreach(SR::CEK as $k => $label)<option value="{{ $k }}" @selected(($f['cek'] ?? null) === $k)>{{ $label }}</option>@endforeach</select></div>
    <div><label class="pl-lbl" for="st-cari">Cari nama / kode</label>
      <input class="pl-ctl" type="search" id="st-cari" name="cari" value="{{ $f['cari'] }}" maxlength="100" placeholder="Ketik lalu Enter" autocomplete="off"></div>
    <label class="st-check"><input type="checkbox" name="alert" value="1" @checked($f['alert'])> High alert saja</label>
  </div>
  <div class="pl-info"><span>Stok Total, Dipesan, Tersedia, Min, dan Maks sama dengan layar Informasi Stok SIMRS. Status dihitung dari stok tersedia dan rata-rata pemakaian {{ $cfg['pemakaian_hari'] }} hari terakhir.</span>
    <span class="badge pl-fresh {{ $stale ? 'warn' : 'ok' }}">{{ $fresh }}{{ $lastError ? ' · sinkron terakhir gagal' : '' }}</span></div>
</form>

@php
  $catatan = array_filter([
    $rupiah['batch_tidak_wajar'] ? F::n($rupiah['batch_tidak_wajar']).' batch ED tidak wajar' : null,
    $rupiah['batch_tanpa_harga'] ? F::n($rupiah['batch_tanpa_harga']).' batch tanpa obat/harga di data stok' : null,
  ]);
@endphp
<div class="mg-kpis">
  @include('admin.bpjs._kpi', ['label' => 'Nilai persediaan', 'value' => $rp($rupiah['persediaan']), 'title' => F::rp($rupiah['persediaan']), 'icon' => 'money',
    'note' => 'stok total × harga netto'.($rupiah['tanpa_harga'] ? '; '.F::n($rupiah['tanpa_harga']).' obat tanpa harga' : '')])
  @include('admin.bpjs._kpi', ['label' => 'Nilai sudah kedaluwarsa', 'value' => $rp($rupiah['kedaluwarsa']), 'title' => F::rp($rupiah['kedaluwarsa']), 'icon' => 'alert',
    'note' => $catatan ? implode('; ', $catatan).' tidak dihitung' : 'batch ED < hari ini'])
  @include('admin.bpjs._kpi', ['label' => 'Nilai kedaluwarsa ≤ '.SR::ED_DEKAT_HARI.' hari', 'value' => $rp($rupiah['ed90']), 'title' => F::rp($rupiah['ed90']), 'icon' => 'clock',
    'note' => 'batch ED 0–'.SR::ED_DEKAT_HARI.' hari lagi'])
  @include('admin.bpjs._kpi', ['label' => 'Nilai tidak bergerak', 'value' => $rp($rupiah['tidak_bergerak']), 'title' => F::rp($rupiah['tidak_bergerak']), 'icon' => 'money',
    'note' => 'tidak ada pemakaian '.$cfg['pemakaian_hari'].' hari'])
  @include('admin.bpjs._kpi', ['label' => 'Hari persediaan', 'value' => $rupiah['hari'] === null ? '—' : F::n($rupiah['hari'], 1).' hari', 'icon' => 'clock',
    'note' => 'nilai persediaan ÷ nilai pemakaian per hari'.($semua ? ' (tanpa mutasi Gudang)' : '')])
</div>

<div class="card mg-card st-vital">
  <div class="mg-h"><h2>Obat Vital perlu tindakan ({{ F::n(count($vital)) }})</h2></div>
  @if($vital)
  <div class="st-tbl"><table class="mg-tbl"><thead><tr>
    <th>Ruangan</th><th>Nama</th><th class="r">Tersedia</th><th class="r">Min</th><th>Sisa hari</th><th class="r">Tersedia Gudang</th><th class="r">Saran kasar</th>
  </tr></thead><tbody>
  @foreach(array_slice($vital, 0, SR::MAX_ROWS) as $s)
    <tr><td>{{ $s['ruangan_nama'] }}</td><td><b>{{ $s['nama'] }}</b></td><td class="r"><b>{{ $qty($s['tersedia']) }}</b> {{ $s['satuan'] }}</td>
      <td class="r">{{ $s['min_stok'] ? $qty($s['min_stok']) : '—' }}</td>
      <td><span class="badge st-b st-{{ $s['status'] }}">{{ $s['status_label'] }}@if($s['sisa_hari'] !== null && $s['status'] !== SS::HABIS) · {{ F::n(floor($s['sisa_hari'] * 10) / 10, 1) }} hari @endif</span>
        @if($s['tindakan'])<span class="st-tag {{ $s['tindakan'] === SS::MUTASI ? 'mut' : 'ada' }}">{{ $s['tindakan'] }}</span>@endif</td>
      <td class="r">{{ $qty($s['stok_gudang']) }}</td><td class="r">{{ $s['saran'] > 0 ? F::n($s['saran']) : '—' }}</td></tr>
  @endforeach
  </tbody></table></div>
  @else
  <p class="mg-empty">Tidak ada obat Vital yang habis, di bawah minimal, atau kritis untuk filter ini.</p>
  @endif
  <p class="mg-note pl-src">VEN = Vital (setting SIMRS) dengan status Habis, Di bawah minimal, atau Kritis; urut dari sisa hari terkecil.</p>
</div>

<div class="mg-kpis">
  @include('admin.bpjs._kpi', ['label' => 'Vital habis', 'value' => F::n($kpi['vital_habis']), 'icon' => 'alert', 'note' => 'VEN Vital, tersedia 0'])
  @include('admin.bpjs._kpi', ['label' => 'Habis', 'value' => F::n($kpi['habis']), 'icon' => 'alert', 'note' => 'tersedia 0, masih dipakai'])
  @include('admin.bpjs._kpi', ['label' => 'Di bawah minimal', 'value' => F::n($kpi['minimal']), 'icon' => 'alert', 'note' => 'tersedia < stok minimal SIMRS'])
  @include('admin.bpjs._kpi', ['label' => 'Kritis', 'value' => F::n($kpi['kritis']), 'icon' => 'alert', 'note' => 'cukup < '.$cfg['kritis_hari'].' hari'])
  @include('admin.bpjs._kpi', ['label' => 'Waspada', 'value' => F::n($kpi['waspada']), 'icon' => 'clock', 'note' => 'cukup '.$cfg['kritis_hari'].'–'.$cfg['waspada_hari'].' hari'])
  @include('admin.bpjs._kpi', ['label' => 'Batch sudah kedaluwarsa', 'value' => F::n($kpi['lewat']), 'icon' => 'alert', 'note' => 'masih ada sisa stok'])
  @include('admin.bpjs._kpi', ['label' => 'Kedaluwarsa < 30 hari', 'value' => F::n($kpi['lt30']), 'icon' => 'clock', 'note' => 'batch'])
</div>

<div class="pl-grid">
  @include('admin.bpjs._chart', ['title' => 'Status stok', 'chart' => $charts['statusDonut'], 'src' => 'jumlah obat/alkes, ruangan terpilih'])
  @include('admin.bpjs._chart', ['title' => 'Nilai persediaan per kelas ABC', 'chart' => $charts['abcPersediaan'], 'src' => 'stok total × harga netto; kelas dari nilai pemakaian'])
  @include('admin.bpjs._chart', ['title' => 'Status stok per ruangan', 'chart' => $charts['status'], 'src' => 'jumlah obat/alkes; selalu semua ruangan'])
</div>

@php $abcSrc = 'nilai pemakaian '.$cfg['pemakaian_hari'].' hari = qty × harga; '.($semua ? 'semua ruangan pelayanan, tanpa mutasi keluar Gudang' : ($f['ruangan'] === 'gudang' ? 'Gudang = mutasi keluar' : 'ruangan terpilih')); @endphp
<div class="pl-grid">
  @include('admin.bpjs._chart', ['title' => 'ABC: jumlah obat per kelas', 'chart' => $abc['charts']['jumlah'], 'src' => $abcSrc])
  @include('admin.bpjs._chart', ['title' => 'ABC: nilai pemakaian per kelas', 'chart' => $abc['charts']['nilai'], 'src' => $abcSrc])
</div>
<div class="pl-grid">
  <div class="card mg-card">
    <div class="mg-h"><h2>Matriks ABC × VEN (jumlah obat)</h2></div>
    <table class="mg-tbl st-mx"><thead><tr><th></th>@foreach(SR::VEN as $v => $vl)<th>{{ $v === '-' ? '—' : $vl }}</th>@endforeach</tr></thead><tbody>
    @foreach($abc['matrix'] as $k => $cols)
      <tr><th>Kelas {{ $k }}</th>@foreach($cols as $v => $n)<td>@if($n)<a href="{{ $link(['abc' => $k, 'ven' => $v]) }}" data-panel-link @class(['on' => ($f['abc'] ?? null) === $k && ($f['ven'] ?? null) === $v]) title="Tampilkan di tabel">{{ F::n($n) }}</a>@else — @endif</td>@endforeach</tr>
    @endforeach
    </tbody></table>
    <p class="mg-note pl-src">A = obat penyerap ≤ 80% nilai pemakaian kumulatif, B = sampai 95%, C = sisanya (termasuk tanpa pemakaian/harga). Klik angka untuk memfilter tabel.
      @if(($f['abc'] ?? null) || ($f['ven'] ?? null))<a href="{{ $link(['abc' => null, 'ven' => null]) }}" data-panel-link>Hapus filter ABC/VEN</a>@endif</p>
  </div>
  <div class="card mg-card">
    <div class="mg-h"><h2>10 nilai pemakaian terbesar</h2></div>
    <table class="mg-tbl"><thead><tr><th>Nama</th><th>ABC</th><th>VEN</th><th class="r">Nilai {{ $cfg['pemakaian_hari'] }} hari</th><th class="r">% total</th></tr></thead><tbody>
    @forelse($abc['top'] as $o)
      <tr><td><b>{{ $o['nama'] }}</b></td><td>{{ $o['abc'] }}</td><td>{{ SR::VEN[$o['ven_key']] }}</td><td class="r" title="{{ F::rp($o['nilai']) }}">{{ $rp($o['nilai']) }}</td>
        <td class="r">{{ F::pf($o['nilai'], $abc['total']) }}%</td></tr>
    @empty
      <tr><td colspan="5" class="mg-empty">Tidak ada pemakaian bernilai untuk filter ini.</td></tr>
    @endforelse
    </tbody></table>
  </div>
</div>

<div class="card mg-card">
  <div class="mg-h"><h2>Kelengkapan setting</h2></div>
  <div class="st-cek">
    <a href="{{ $link(['cek' => ($f['cek'] ?? null) === 'nol_setting' ? null : 'nol_setting']) }}" data-panel-link @class(['on' => ($f['cek'] ?? null) === 'nol_setting'])>
      <b>{{ F::n($cek['nol_setting']) }}</b>obat dipakai {{ $cfg['pemakaian_hari'] }} hari terakhir tetapi min dan maks = 0</a>
    <a href="{{ $link(['cek' => ($f['cek'] ?? null) === 'ganda' ? null : 'ganda']) }}" data-panel-link @class(['on' => ($f['cek'] ?? null) === 'ganda'])>
      <b>{{ F::n($cek['ganda']) }}</b>obat dengan setting rak ganda di SIMRS (sync terakhir)</a>
  </div>
  <p class="mg-note pl-src">Klik untuk memfilter tabel ke obat-obat itu; klik lagi untuk menghapus filter.</p>
</div>

@if($tren['charts'])
<div class="pl-grid">
  @include('admin.bpjs._chart', ['title' => 'Tren nilai persediaan', 'chart' => $tren['charts']['nilai'], 'src' => 'snapshot harian 23:50'])
  @include('admin.bpjs._chart', ['title' => 'Tren jumlah Vital habis', 'chart' => $tren['charts']['vital'], 'src' => 'snapshot harian 23:50'])
</div>
@else
<div class="card mg-card"><div class="mg-h"><h2>Tren</h2></div>
  <p class="mg-note">{{ $tren['sejak'] ? 'Data tren mulai dikumpulkan sejak '.$tren['sejak']->translatedFormat('d M Y').' ('.$tren['jumlah'].' hari); grafik tampil setelah '.SR::TREN_MIN_HARI.' hari.' : 'Data tren mulai dikumpulkan setelah snapshot harian pertama (pukul 23:50).' }}</p>
</div>
@endif

<div class="card mg-card">
  <div class="mg-h"><h2>Stok obat dan alkes ({{ F::n($total) }})</h2>
    <a class="btn sm" href="{{ route('admin.bpjs.pelayanan.export', ['stok'] + $sq) }}">Unduh CSV</a></div>
  @if($total > count($rows))<p class="mg-note">Menampilkan {{ count($rows) }} teratas menurut status dan sisa hari; unduh CSV untuk semua.</p>@endif
  <div class="st-tbl"><table class="mg-tbl"><thead><tr>
    <th>Kode</th><th>Nama</th><th>Jenis</th><th>VEN</th><th>ABC</th><th class="r">Stok Total</th><th class="r">Dipesan</th><th class="r">Tersedia</th><th class="r">Min</th><th class="r">Maks</th>
    <th class="r">Pemakaian/hari</th><th>Sisa hari</th><th class="r">Tersedia Gudang</th><th class="r">Saran kasar</th><th class="r">Nilai stok</th>
  </tr></thead><tbody>
  @forelse($rows as $s)
    <tr>
      <td>{{ $s['kode'] }}</td>
      <td><b>{{ $s['nama'] }}</b>@if($semua)<span class="st-sub">{{ $s['ruangan_nama'] }}</span>@endif
        @if($s['is_highalert'] || $s['is_narcotic'])<span class="st-sub">{{ implode(' · ', array_filter([$s['is_highalert'] ? 'High alert' : null, $s['is_narcotic'] ? 'Narkotika' : null])) }}</span>@endif</td>
      <td>{{ $s['jenis'] ?? '—' }}</td>
      <td>{{ $s['ven'] ?? '—' }}</td>
      <td>{{ $s['abc'] }}</td>
      <td class="r">{{ $qty($s['stok']) }} {{ $s['satuan'] }}</td>
      <td class="r">{{ $s['dipesan'] ? $qty($s['dipesan']) : '—' }}</td>
      <td class="r"><b>{{ $qty($s['tersedia']) }}</b></td>
      <td class="r">{{ $s['min_stok'] ? $qty($s['min_stok']) : '—' }}</td>
      <td class="r">{{ $s['maks_stok'] ? $qty($s['maks_stok']) : '—' }}</td>
      <td class="r">{{ $s['per_hari'] > 0 ? F::n($s['per_hari'], $s['per_hari'] < 1 ? 2 : 1) : '—' }}</td>
      <td><span class="badge st-b st-{{ $s['status'] }}">{{ $s['status_label'] }}@if($s['sisa_hari'] !== null && $s['status'] !== SS::HABIS) · {{ F::n(floor($s['sisa_hari'] * 10) / 10, 1) }} hari @endif</span>
        @if($s['tindakan'])<span class="st-tag {{ $s['tindakan'] === SS::MUTASI ? 'mut' : 'ada' }}">{{ $s['tindakan'] }}</span>@endif</td>
      <td class="r">{{ $qty($s['stok_gudang']) }}</td>
      <td class="r">{{ $s['saran'] > 0 ? F::n($s['saran']) : '—' }}</td>
      <td class="r">{{ $s['nilai'] !== null ? F::n($s['nilai']) : '—' }}</td>
    </tr>
  @empty
    <tr><td colspan="15" class="mg-empty">Tidak ada data untuk filter ini.</td></tr>
  @endforelse
  </tbody>
  @if($total)
  <tfoot><tr>
    <th colspan="5">Total ({{ F::n($total) }} item)</th>
    <th class="r">Total Stok {{ $qty($totals['stok']) }}</th><th class="r">{{ $qty($totals['dipesan']) }}</th><th class="r">Total Tersedia {{ $qty($totals['tersedia']) }}</th>
    <th colspan="6"></th><th class="r">{{ F::n($totals['nilai']) }}</th>
  </tr></tfoot>
  @endif
  </table></div>
  <p class="mg-note pl-src">Total dihitung dari semua baris sesuai filter (termasuk yang tidak ditampilkan). Per obat sama dengan layar Informasi Stok SIMRS. Total bisa lebih kecil dari SIMRS karena obat dengan setting rak dobel tampil 2x di SIMRS; di sini dihitung 1x ({{ F::n($cek['ganda']) }} obat). Nilai stok = Stok Total × harga netto yang dipakai SIMRS.
    Saran kasar = maks(pemakaian per hari × {{ $cfg['saran_hari'] }}, stok minimal) − stok tersedia Farmasi Central dan Gudang. "Bisa mutasi" bila stok tersedia Gudang cukup untuk {{ $cfg['kritis_hari'] }} hari pemakaian Farmasi Central (dan kekurangan dari stok minimal).</p>
</div>

<div class="card mg-card">
  <div class="mg-h"><h2>Kedaluwarsa dan mendekati ({{ F::n($batchTotal) }} batch)</h2>
    <a class="btn sm" href="{{ route('admin.bpjs.pelayanan.export', ['kedaluwarsa'] + $sq) }}">Unduh CSV</a></div>
  @if($batchTotal > count($batches))<p class="mg-note">Menampilkan {{ count($batches) }} dengan tanggal terlama; unduh CSV untuk semua.</p>@endif
  <div class="st-tbl"><table class="mg-tbl"><thead><tr><th>Obat</th><th>Ruangan</th><th>No. batch</th><th>Kedaluwarsa</th><th class="r">Sisa</th><th>Kelompok</th></tr></thead><tbody>
  @forelse($batches as $b)
    <tr><td><b>{{ $b['nama'] }}</b></td><td>{{ $b['ruangan_nama'] }}</td><td>{{ $b['nobatch'] ?? '—' }}</td>
      <td>{{ \Illuminate\Support\Carbon::parse($b['tglkadaluarsa'])->translatedFormat('d M Y') }}</td><td class="r">{{ $qty($b['sisa']) }} {{ $b['satuan'] }}</td>
      <td><span class="badge st-b {{ ['lewat' => 'st-kritis', 'lt30' => 'st-waspada', 'lt90' => 'st-diam'][$b['kelompok_id']] }}">{{ $b['kelompok'] }}</span></td></tr>
  @empty
    <tr><td colspan="6" class="mg-empty">Tidak ada batch yang kedaluwarsa atau mendekati untuk filter ini.</td></tr>
  @endforelse
  </tbody></table></div>
  <p class="mg-note pl-src">Perkiraan, cek di kartu stok. Filter status tidak berlaku di tabel ini.</p>
</div>
