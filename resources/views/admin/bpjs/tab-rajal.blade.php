@use('App\Support\Fmt', 'F')
<div class="mg-kpis">
  @include('admin.bpjs._kpi', ['label' => 'Kunjungan rawat jalan', 'icon' => 'users', 'value' => F::n($rj), 'pasien' => $rjPasien, 'note' => 'tanpa pendaftaran batal'])
  @include('admin.bpjs._kpi', ['label' => 'Kunjungan IGD', 'icon' => 'alert', 'value' => F::n($igd), 'pasien' => $igdPasien, 'note' => 'tanpa pendaftaran batal'])
  @include('admin.bpjs._kpi', ['label' => 'Median tagihan per kunjungan', 'icon' => 'money', 'value' => $median !== null ? F::rp($median) : '—', 'note' => 'rawat jalan + IGD'])
  @include('admin.bpjs._kpi', ['label' => 'IGD lanjut rawat inap', 'icon' => 'in', 'value' => $igd ? F::pf($igdRanap, $igd).'%' : '—', 'note' => F::n($igdRanap).' dari '.F::n($igd).' kunjungan IGD'])
</div>

<div class="pl-grid">
  @include('admin.bpjs._chart', ['title' => 'Kunjungan per poli', 'chart' => $charts['poli'], 'src' => 'ruangan pendaftaran (poli/IGD)', 'tall' => true])
  @include('admin.bpjs._chart', ['title' => 'Kunjungan rawat jalan & IGD per hari', 'chart' => $charts['harian'], 'src' => 'tanggal pendaftaran'])
</div>

<div class="card mg-card">
  <div class="mg-h"><h2>Per poli</h2><a class="btn sm" href="{{ route('admin.bpjs.pelayanan.export', ['poli'] + $q) }}">Unduh CSV</a></div>
  <div style="overflow-x:auto"><table class="mg-tbl"><thead><tr><th>Poli / ruangan</th><th class="r">Kunjungan</th><th class="r">Median tagihan</th><th class="r">P90 tagihan</th></tr></thead><tbody>
  @forelse($poli as $p)
    <tr><td>{{ $p['poli'] }}</td><td class="r">{{ F::n($p['kunjungan']) }}</td><td class="r">{{ F::rp($p['median']) }}</td><td class="r">{{ F::rp($p['p90']) }}</td></tr>
  @empty
    <tr><td colspan="4" class="mg-empty">Tidak ada data untuk filter ini.</td></tr>
  @endforelse
  </tbody></table></div>
</div>
