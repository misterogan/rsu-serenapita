@use('App\Support\Fmt', 'F')
<div class="pl-grid">
  @include('admin.bpjs._chart', ['title' => 'Tagihan per kelompok INA-CBG', 'chart' => $charts['kelompok'], 'src' => 'rincian tagihan pulang rawat inap dalam periode', 'tall' => true])
  @include('admin.bpjs._chart', ['title' => 'Rata-rata tagihan per kunjungan pulang rawat inap per minggu', 'chart' => $charts['mingguan'], 'src' => 'pulang rawat inap, dikelompokkan per minggu (Senin) tanggal pulang'])
</div>

<div class="pl-grid">
  <div class="card mg-card">
    <div class="mg-h"><h2>Porsi kelompok INA-CBG</h2></div>
    <table class="mg-tbl"><thead><tr><th>Kelompok</th><th class="r">Nilai</th><th class="r">%</th></tr></thead><tbody>
    @forelse($kelompok as $k)
      <tr><td>{{ $k['kelompok'] }}</td><td class="r">{{ F::rp($k['nilai']) }}</td><td class="r">{{ F::n($k['persen'], 1) }}%</td></tr>
    @empty
      <tr><td colspan="3" class="mg-empty">Tidak ada data untuk filter ini.</td></tr>
    @endforelse
    </tbody></table>
  </div>
  <div class="card mg-card">
    <div class="mg-h"><h2>Sebaran tagihan pulang rawat inap per kelas</h2></div>
    <table class="mg-tbl"><thead><tr><th>Kelas</th><th class="r">Kunjungan</th><th class="r">Median</th><th class="r">P75</th><th class="r">P90</th></tr></thead><tbody>
    @forelse($kelas as $k)
      <tr><td>{{ $k['kelas'] }}</td><td class="r">{{ F::n($k['jumlah']) }}</td><td class="r">{{ F::rp($k['median']) }}</td><td class="r">{{ F::rp($k['p75']) }}</td><td class="r">{{ F::rp($k['p90']) }}</td></tr>
    @empty
      <tr><td colspan="5" class="mg-empty">Tidak ada data untuk filter ini.</td></tr>
    @endforelse
    </tbody></table>
    <p class="mg-note pl-src">Bisa dipakai sebagai bahan menilai angka tier per kelas.</p>
  </div>
</div>

<div class="pl-grid">
  @foreach(['tindakan' => '10 tindakan dengan nilai terbesar', 'obat' => '10 obat/alkes dengan nilai terbesar'] as $key => $title)
    <div class="card mg-card">
      <div class="mg-h"><h2>{{ $title }}</h2></div>
      <table class="mg-tbl"><thead><tr><th>Item</th><th class="r">Qty</th><th class="r">Nilai</th></tr></thead><tbody>
      @forelse($$key as $it)
        <tr><td>{{ $it['nama'] }}</td><td class="r">{{ F::n($it['qty']) }}</td><td class="r">{{ F::rp($it['nilai']) }}</td></tr>
      @empty
        <tr><td colspan="3" class="mg-empty">Tidak ada data untuk filter ini.</td></tr>
      @endforelse
      </tbody></table>
      <p class="mg-note pl-src">Sumber: rekap harian per tanggal layanan. Filter ruangan, kelas, dan DPJP tidak berlaku di tabel ini.</p>
    </div>
  @endforeach
</div>
