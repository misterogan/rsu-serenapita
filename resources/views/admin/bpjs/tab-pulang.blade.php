@use('App\Support\Fmt', 'F')
@use('App\Services\Bpjs\PelayananReport', 'PR')
<div class="pl-grid">
  @include('admin.bpjs._chart', ['title' => 'Pasien pulang per ruangan', 'chart' => $charts['ruangan'], 'src' => 'ruangan rawat inap terakhir pada admisi'])
  @include('admin.bpjs._chart', ['title' => 'Pasien pulang per kelas', 'chart' => $charts['kelas'], 'src' => 'kelas pelayanan pada admisi'])
  @include('admin.bpjs._chart', ['title' => 'Pasien pulang per DPJP (10 terbanyak)', 'chart' => $charts['dpjp'], 'src' => 'DPJP pada admisi', 'tall' => true])
  @include('admin.bpjs._chart', ['title' => 'Cara keluar', 'chart' => $charts['cara'], 'src' => 'data pasien pulang SIMRS'])
  @include('admin.bpjs._chart', ['title' => 'Sebaran tagihan pasien pulang', 'chart' => $charts['tagihan'], 'src' => 'total tindakan + obat/alkes per pendaftaran'])
  @include('admin.bpjs._chart', ['title' => 'Status tier saat pulang (BPJS)', 'chart' => $charts['status'], 'src' => 'estimasi INA-CBG bila ada, selain itu tier RS per kelas; hanya pasien BPJS'])
</div>

<div class="card mg-card">
  <div class="mg-h"><h2>10 diagnosa utama terbanyak</h2>
    <a class="btn sm" href="{{ route('admin.bpjs.pelayanan.export', ['diagnosa'] + $q) }}">Unduh CSV</a></div>
  <div style="overflow-x:auto"><table class="mg-tbl"><thead><tr><th>Kode</th><th>Diagnosa</th><th class="r">Jumlah</th><th class="r">Rata-rata tagihan</th><th class="r">Rata-rata lama rawat</th></tr></thead><tbody>
  @forelse($diagnosa as $d)
    <tr><td>{{ $d['kode'] }}</td><td>{{ $d['nama'] }}</td><td class="r">{{ F::n($d['jumlah']) }}</td><td class="r">{{ F::rp($d['rata_tagihan']) }}</td><td class="r">{{ F::n($d['rata_lama'], 1) }} hari</td></tr>
  @empty
    <tr><td colspan="5" class="mg-empty">Tidak ada data untuk filter ini.</td></tr>
  @endforelse
  </tbody></table></div>
  <p class="mg-note pl-src">Sumber: diagnosa dengan kasus "utama"; bila tidak ada, diagnosa pertama yang dicatat.</p>
</div>

<div class="card mg-card">
  <div class="mg-h"><h2>Daftar pasien pulang ({{ F::n($total) }})</h2>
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
      <td>@if($p['diag_kode'])<b>{{ $p['diag_kode'] }}</b> {{ $p['diag_nama'] }}@else<span class="mg-note">—</span>@endif</td>
      <td class="r">{{ $p['lama_rawat_hari'] }}</td><td class="r">{{ F::rp($p['total']) }}</td>
      <td>@if($p['status_tier'])<span class="pl-dot" style="background:{{ PR::STATUS_COLORS[$p['status_tier']] ?? '#9ca3af' }}"></span>{{ PR::STATUS_LABELS[$p['status_tier']] ?? $p['status_tier'] }}@else<span class="mg-note">—</span>@endif</td>
    </tr>
  @empty
    <tr><td colspan="9" class="mg-empty">Tidak ada data untuk filter ini.</td></tr>
  @endforelse
  </tbody></table></div>
</div>
