@use('App\Support\Fmt', 'F')
@php $tgl = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->translatedFormat('d M Y') : '—'; @endphp
<p class="mg-note">Hanya kunjungan rawat inap BPJS yang pulang dalam periode, dihitung per pendaftaran (filter penjamin diabaikan di tab ini).
  <a class="btn sm" href="{{ route('admin.bpjs.pelayanan.export', ['klaim'] + $q) }}">Unduh CSV</a></p>

<div class="mg-kpis">
  @include('admin.bpjs._kpi', ['label' => 'Tanpa diagnosa', 'icon' => 'alert', 'value' => F::n(count($tanpaDiagnosa)), 'note' => 'koreksi, resume, dan morbiditas kosong'])
  @include('admin.bpjs._kpi', ['label' => 'Tanpa SEP', 'icon' => 'alert', 'value' => F::n(count($tanpaSep)), 'note' => 'pulang rawat inap'])
  @include('admin.bpjs._kpi', ['label' => 'Naik kelas', 'icon' => 'bed', 'value' => F::n(count($naikKelas)), 'note' => 'kelas rawat di atas hak kelas'])
  @include('admin.bpjs._kpi', ['label' => 'Dirawat > 30 hari', 'icon' => 'clock', 'value' => F::n(count($lama)), 'note' => 'belum pulang, saat ini'])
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
