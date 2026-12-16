@use('App\Support\Fmt', 'F')
@php $tgl = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->translatedFormat('d M Y') : '—'; @endphp
<p class="mg-note">Hanya BPJS: rawat inap yang pulang dalam periode, dihitung per pendaftaran. Kecuali "Belum ada pembayaran kasir", yang mengikuti filter penjamin dan juga memuat kunjungan tanpa rawat inap.
  <a class="btn sm" href="{{ route('admin.bpjs.pelayanan.export', ['klaim'] + $q) }}">Unduh CSV</a></p>

<div class="mg-kpis">
  @include('admin.bpjs._kpi', ['label' => 'Tanpa diagnosa', 'icon' => 'alert', 'value' => F::n(count($tanpaDiagnosa)), 'note' => 'koreksi, resume, dan morbiditas kosong'])
  @include('admin.bpjs._kpi', ['label' => 'Tanpa SEP', 'icon' => 'alert', 'value' => F::n(count($tanpaSep)), 'note' => 'pulang rawat inap'])
  @include('admin.bpjs._kpi', ['label' => 'Naik kelas', 'icon' => 'bed', 'value' => F::n(count($naikKelas)), 'note' => 'kelas rawat di atas hak kelas'])
  @include('admin.bpjs._kpi', ['label' => 'Dirawat > 30 hari', 'icon' => 'clock', 'value' => F::n(count($lama)), 'note' => 'belum pulang, saat ini'])
  @include('admin.bpjs._kpi', ['label' => 'Belum ada pembayaran kasir', 'icon' => 'money', 'value' => $kasirSynced ? F::n(count($belumBayar)) : '—', 'note' => $kasirSynced ? 'penjamin: '.$r::PENJAMIN[$r->f['penjamin']] : 'data kasir belum tersinkron'])
</div>

<div class="pl-grid">
  @foreach(['tanpaDiagnosa' => 'Tanpa diagnosa', 'tanpaSep' => 'Tanpa SEP', 'naikKelas' => 'Naik kelas'] as $key => $title)
    <div class="card mg-card">
      <div class="mg-h"><h2>{{ $title }} ({{ count($$key) }})</h2></div>
      <div style="overflow-x:auto;max-height:420px"><table class="mg-tbl"><thead><tr><th>ID pendaftaran</th><th>Ruangan</th>@if($key === 'naikKelas')<th>Kelas / hak</th>@endif<th>Tgl pulang</th></tr></thead><tbody>
      @forelse($$key as $p)
        <tr><td>{{ $p['pendaftaran_id'] }}</td><td>{{ $p['ruangan_ranap_nama'] }}</td>
          @if($key === 'naikKelas')<td>{{ $p['kelas_ranap_nama'] }} / hak {{ $p['hak_kelas'] }}</td>@endif
          <td>{{ $tgl($p['tgl_pulang']) }}</td></tr>
      @empty
        <tr><td colspan="4" class="mg-empty">Tidak ada.</td></tr>
      @endforelse
      </tbody></table></div>
    </div>
  @endforeach
</div>

<div class="card mg-card">
  <div class="mg-h"><h2>Belum ada pembayaran kasir @if($kasirSynced)({{ F::n(count($belumBayar)) }})@endif</h2>
    @if($kasirSynced)<a class="btn sm" href="{{ route('admin.bpjs.pelayanan.export', ['belumbayar'] + $q) }}">Unduh CSV</a>@endif</div>
  <p class="mg-note">Penjamin: {{ $r::PENJAMIN[$r->f['penjamin']] }}. Kunjungan tanpa rawat inap menurut tanggal pendaftaran, rawat inap menurut tanggal pulang; tidak termasuk yang batal.
    @if($kasirSynced && count($belumBayar) > 500) Ditampilkan 500 terlama; selengkapnya di CSV.@endif</p>
  <div style="overflow-x:auto;max-height:420px"><table class="mg-tbl"><thead><tr><th>ID pendaftaran</th><th>Instalasi</th><th>Ruangan</th><th>Cara bayar</th><th>Tanggal</th><th>Status</th><th class="r">Tagihan berjalan</th></tr></thead><tbody>
  @forelse($kasirSynced ? array_slice($belumBayar, 0, 500) : [] as $p)
    <tr><td>{{ $p['pendaftaran_id'] }}</td><td>{{ $p['instalasi'] ?? '—' }}</td><td>{{ $p['ruangan'] ?? '—' }}</td><td>{{ $p['carabayar'] ?? '—' }}</td><td>{{ $tgl($p['tanggal']) }}</td>
      <td>{{ $p['status'] }}</td><td class="r">{{ F::rp($p['total']) }}</td></tr>
  @empty
    <tr><td colspan="7" class="mg-empty">{{ $kasirSynced ? 'Tidak ada.' : 'Data kasir belum tersinkron.' }}</td></tr>
  @endforelse
  </tbody></table></div>
</div>

<div class="card mg-card">
  <div class="mg-h"><h2>Dirawat lebih dari 30 hari, belum pulang ({{ count($lama) }})</h2></div>
  <div style="overflow-x:auto"><table class="mg-tbl"><thead><tr><th>ID pendaftaran</th><th>Ruangan</th><th>Kelas</th><th>DPJP</th><th>Tgl admisi</th><th class="r">Hari</th></tr></thead><tbody>
  @forelse($lama as $p)
    <tr><td>{{ $p['pendaftaran_id'] }}</td><td>{{ $p['ruangan_ranap_nama'] }}</td><td>{{ $p['kelas_ranap_nama'] }}</td><td>{{ $p['dpjp_nama'] }}</td>
      <td>{{ $tgl($p['tgl_admisi']) }}</td><td class="r">{{ $p['hari'] }}</td></tr>
  @empty
    <tr><td colspan="6" class="mg-empty">Tidak ada.</td></tr>
  @endforelse
  </tbody></table></div>
</div>
