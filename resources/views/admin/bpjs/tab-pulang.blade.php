@use('App\Support\Fmt', 'F')
@use('App\Services\Bpjs\PelayananReport', 'PR')
<div class="mg-kpis">
  @include('admin.bpjs._kpi', ['label' => 'Total kunjungan pulang', 'icon' => 'out', 'value' => F::n($kpi['pulangTotal']), 'pasien' => $kpi['pulangTotalPasien']])
  @include('admin.bpjs._kpi', ['label' => 'Pulang rawat jalan & IGD', 'icon' => 'users', 'value' => F::n($kpi['pulangRj']), 'pasien' => $kpi['pulangRjPasien']])
  @include('admin.bpjs._kpi', ['label' => 'Pulang rawat inap', 'icon' => 'bed', 'value' => F::n($kpi['pulang']), 'pasien' => $kpi['pulangPasien']])
</div>
@include('admin.bpjs._pulang-note')

<div class="pl-grid">
  @include('admin.bpjs._chart', ['title' => 'Kunjungan pulang per instalasi', 'chart' => $charts['instalasi'], 'src' => 'instalasi pendaftaran, per pendaftaran unik'])
  @include('admin.bpjs._chart', ['title' => 'Pulang rawat inap per ruangan', 'chart' => $charts['ruangan'], 'src' => 'ruangan rawat inap terakhir pada admisi'])
  @include('admin.bpjs._chart', ['title' => 'Pulang rawat inap per kelas', 'chart' => $charts['kelas'], 'src' => 'kelas pelayanan pada admisi'])
  @include('admin.bpjs._chart', ['title' => 'Pulang rawat inap per DPJP (10 terbanyak)', 'chart' => $charts['dpjp'], 'src' => 'DPJP pada admisi', 'tall' => true])
  @include('admin.bpjs._chart', ['title' => 'Cara keluar rawat inap', 'chart' => $charts['cara'], 'src' => 'data pasien pulang SIMRS'])
  @include('admin.bpjs._chart', ['title' => 'Sebaran tagihan pulang rawat inap', 'chart' => $charts['tagihan'], 'src' => 'total tindakan + obat/alkes per pendaftaran'])
  @include('admin.bpjs._chart', ['title' => 'Status tier saat pulang rawat inap (BPJS)', 'chart' => $charts['status'], 'src' => 'estimasi INA-CBG bila ada, selain itu tier RS per kelas; hanya pasien BPJS'])
</div>

<div class="card mg-card">
  <div class="mg-h"><h2>10 diagnosa utama terbanyak (rawat inap)</h2>
    <a class="btn sm" href="{{ route('admin.bpjs.pelayanan.export', ['diagnosa'] + $q) }}">Unduh CSV</a></div>
  <div style="overflow-x:auto"><table class="mg-tbl"><thead><tr><th>Kode</th><th>Diagnosa</th><th class="r">Jumlah</th><th class="r">Rata-rata tagihan</th><th class="r">Rata-rata lama rawat</th></tr></thead><tbody>
  @forelse($diagnosa as $d)
    <tr><td>{{ $d['kode'] ?? '—' }}</td><td>{{ $d['nama'] }}</td><td class="r">{{ F::n($d['jumlah']) }}</td><td class="r">{{ F::rp($d['rata_tagihan']) }}</td><td class="r">{{ F::n($d['rata_lama'], 1) }} hari</td></tr>
  @empty
    <tr><td colspan="5" class="mg-empty">Tidak ada data untuk filter ini.</td></tr>
  @endforelse
  </tbody></table></div>
  <p class="mg-note pl-src">Sumber berurutan: koreksi diagnosa, resume medis rawat inap, lalu diagnosa utama pada morbiditas pasien.</p>
</div>

<div class="card mg-card">
  <div class="mg-h"><h2>Daftar pulang rawat inap ({{ F::n($total) }})</h2>
    <a class="btn sm" href="{{ route('admin.bpjs.pelayanan.export', ['pulang'] + $q) }}">Unduh CSV</a></div>
  @if($total > count($rows))<p class="mg-note">Menampilkan {{ count($rows) }} terbaru; unduh CSV untuk semua.</p>@endif
  <div style="overflow-x:auto"><table class="mg-tbl"><thead><tr>
    <th>ID pendaftaran</th><th>Tgl pulang</th><th>Ruangan</th><th>Kelas</th><th>DPJP</th><th>Diagnosa</th><th class="r">Hari</th><th class="r">Tagihan</th><th>Status</th>
  </tr></thead><tbody>
  @forelse($rows as $p)
    <tr>
      <td>{{ $p['pendaftaran_id'] }}</td>
      <td>{{ \Illuminate\Support\Carbon::parse($p['tgl_pulang'])->translatedFormat('d M Y') }}</td>
      <td>{{ $p['ruangan_ranap_nama'] }}</td><td>{{ $p['kelas_ranap_nama'] }}</td><td>{{ $p['dpjp_nama'] }}</td>
      <td>@if($p['diag_kode'] || $p['diag_nama'])<b>{{ $p['diag_kode'] }}</b> {{ $p['diag_nama'] }}@else<span class="mg-note">—</span>@endif</td>
      <td class="r">{{ $p['lama_rawat_hari'] }}</td><td class="r">{{ F::rp($p['total']) }}</td>
      <td>@if($p['status_tier'])<span class="pl-dot" style="background:{{ PR::STATUS_COLORS[$p['status_tier']] ?? '#9ca3af' }}"></span>{{ PR::STATUS_LABELS[$p['status_tier']] ?? $p['status_tier'] }}@else<span class="mg-note">—</span>@endif</td>
    </tr>
  @empty
    <tr><td colspan="9" class="mg-empty">Tidak ada data untuk filter ini.</td></tr>
  @endforelse
  </tbody></table></div>
</div>
