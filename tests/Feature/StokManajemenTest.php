<?php

namespace Tests\Feature;

use App\Models\SimrsStok;
use App\Models\SimrsStokBatch;
use App\Models\StokSnapshotHarian;
use App\Services\Bpjs\StokReport;
use App\Services\Bpjs\StokStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Tampilan manajemen tab Stok Obat: kartu rupiah, Vital, ABC, kelengkapan, snapshot. Semua dari tabel lokal. */
class StokManajemenTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-15 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function item(int $ruangan, int $obat, float $stok, float $pakai, array $x = []): void
    {
        SimrsStok::create($x + StokStatus::evaluate($stok, $pakai, $x['min_stok'] ?? 0) + ['tersedia' => $stok, 'ruangan_id' => $ruangan,
            'ruangan_nama' => [9 => 'FARMASI CENTRAL', 25 => 'GUDANG FARMASI', 14 => 'LABORATORIUM'][$ruangan], 'obatalkes_id' => $obat,
            'kode' => 'K'.$obat, 'nama' => 'Obat '.$obat, 'jenis' => 'Obat', 'satuan' => 'Tablet', 'stok' => $stok, 'pakai_30hari' => $pakai,
            'synced_at' => '2026-12-15 09:50:00']);
    }

    protected function batch(int $ruangan, int $obat, string $ed, float $sisa): void
    {
        SimrsStokBatch::create(['ruangan_id' => $ruangan, 'obatalkes_id' => $obat, 'nama' => 'Obat '.$obat, 'nobatch' => 'B'.$obat.$ed,
            'tglkadaluarsa' => $ed, 'sisa' => $sisa, 'synced_at' => '2026-12-15 09:50:00']);
    }

    protected function report(array $q = []): StokReport
    {
        return StokReport::fromRequest(Request::create('/', 'GET', $q));
    }

    public function test_abc_batas_80_dan_95_persen(): void
    {
        $this->assertSame([1 => 'A', 2 => 'A', 3 => 'B', 4 => 'C', 5 => 'C'], StokReport::classify([3 => 15, 1 => 50, 4 => 5, 2 => 30, 5 => 0]));
        $this->assertSame([1 => 'A', 2 => 'B'], StokReport::classify([1 => 85, 2 => 15]));                     // satu obat 85% → A
        $this->assertSame([1 => 'A', 2 => 'A', 3 => 'B', 4 => 'B', 5 => 'C'], StokReport::classify([1 => 50, 2 => 30, 3 => 10, 4 => 6, 5 => 4]));
        $this->assertSame([1 => 'C'], StokReport::classify([1 => 0]));

        // Dari data: nilai = pakai × harga per obat
        $this->item(9, 1, 10, 50, ['harga' => 1000]);   // 50.000
        $this->item(9, 2, 10, 30, ['harga' => 1000]);   // 30.000 → kumulatif 80% = A
        $this->item(9, 3, 10, 15, ['harga' => 1000]);   // kumulatif 95% = B
        $this->item(9, 4, 10, 5, ['harga' => 1000]);    // C
        $this->item(9, 5, 10, 99);                      // tanpa harga → C
        $rows = array_column($this->report()->rows(), 'abc', 'obatalkes_id');
        $this->assertSame([1 => 'A', 2 => 'A', 3 => 'B', 4 => 'C', 5 => 'C'], array_replace(array_fill_keys([1, 2, 3, 4, 5], null), $rows));
        $abc = $this->report()->abc();
        $this->assertSame(['V' => 0, 'E' => 0, 'N' => 0, '-' => 2], $abc['matrix']['A']);
        $this->assertSame([2, 1, 2], $abc['charts']['jumlah']['datasets'][0]['data']);
        $this->assertSame([80000.0, 15000.0, 5000.0], $abc['charts']['nilai']['datasets'][0]['data']);
        $this->assertSame(['Obat 1', 'Obat 2', 'Obat 3', 'Obat 4'], array_column($abc['top'], 'nama'));
        $this->assertSame([3], array_column($this->report(['abc' => 'B'])->rows(), 'obatalkes_id'));
    }

    public function test_semua_tidak_menghitung_mutasi_gudang_tapi_filter_gudang_tetap(): void
    {
        $this->item(9, 1, 100, 30, ['harga' => 1000]);    // pemakaian Central 30.000
        $this->item(25, 1, 200, 30, ['harga' => 1000]);   // mutasi keluar Gudang → Central (30.000), sudah terhitung di Central
        $this->item(14, 2, 10, 6, ['harga' => 500]);      // Laboratorium 3.000

        $semua = $this->report(['ruangan' => 'semua']);
        $this->assertSame(33000.0, $semua->abc()['total']);
        // persediaan 100k + 200k + 5k = 305k; pemakaian per hari 33.000 / 30 = 1.100 → 277,3 hari
        $this->assertSame(305000.0, $semua->rupiah()['persediaan']);
        $this->assertSame(277.3, $semua->rupiah()['hari']);

        $gudang = $this->report(['ruangan' => 'gudang']);
        $this->assertSame(30000.0, $gudang->abc()['total']);
        $this->assertSame(200.0, $gudang->rupiah()['hari']);   // 200k / (30k / 30)
        $this->assertSame(100.0, $this->report()->rupiah()['hari']);

        $this->artisan('stok:snapshot')->assertSuccessful();
        $this->assertSame(277.3, StokSnapshotHarian::where('ruangan_id', 0)->value('hari_persediaan'));
    }

    public function test_nilai_kedaluwarsa_dibatasi_stok_dan_abaikan_ed_tidak_wajar(): void
    {
        $this->item(9, 1, 5, 0, ['harga' => 100]);
        $this->batch(9, 1, '2026-12-01', 3);
        $this->batch(9, 1, '2026-11-01', 4);      // lewat 7 > stok 5 → 5 × 100 = 500
        $this->batch(9, 1, '2027-01-10', 2);      // ED 90: sisa stok setelah lewat 0 → 0
        $this->item(9, 2, 10, 0, ['harga' => 50]);
        $this->batch(9, 2, '2026-12-14', 2);      // lewat 2 × 50 = 100
        $this->batch(9, 2, '2027-03-15', 3);      // tepat 90 hari: 3 × 50 = 150
        $this->batch(9, 2, '2027-03-16', 3);      // 91 hari: tidak dihitung, bukan tidak wajar
        $this->batch(9, 2, '1999-12-31', 9);      // tidak wajar
        $this->batch(9, 2, '2047-01-01', 9);      // > 20 tahun: tidak wajar
        $this->batch(9, 2, '2026-12-01', 0);      // sisa 0: diabaikan, tidak dicatat
        $this->batch(9, 3, '2026-12-01', 5);      // obat tidak ada di simrs_stok
        $this->item(9, 4, 10, 0);                 // harga kosong
        $this->batch(9, 4, '2026-12-01', 5);
        $this->batch(25, 2, '2026-12-01', 5);     // ruangan lain: tidak ikut filter Central

        $r = $this->report()->rupiah();
        $this->assertSame(600.0, $r['kedaluwarsa']);
        $this->assertSame(150.0, $r['ed90']);
        $this->assertSame(2, $r['batch_tidak_wajar']);
        $this->assertSame(2, $r['batch_tanpa_harga']);
        $this->assertSame(1, $r['tanpa_harga']);
        $this->assertSame(1000.0, $r['persediaan']);   // 500 + 500; obat tanpa harga tidak dihitung
        $this->assertSame(1000.0, $r['tidak_bergerak']);
        $this->assertNull($r['hari']);
    }

    public function test_panel_vital_dan_kpi_vital_habis(): void
    {
        $this->item(9, 1, 0, 30, ['ven' => ' VITAL ']);                // habis
        $this->item(9, 2, 5, 60, ['ven' => 'Vital']);                  // kritis 2,5 hari
        $this->item(9, 3, 5, 0, ['ven' => 'vital', 'min_stok' => 10]); // di bawah minimal, sisa hari kosong → terakhir
        $this->item(9, 4, 1, 60, ['ven' => 'Vital', 'min_stok' => 10]);// di bawah minimal 0,5 hari
        $this->item(9, 5, 0, 30, ['ven' => 'Esensial']);               // bukan Vital
        $this->item(9, 6, 0, 30, ['ven' => 'Vitalitas']);              // tidak persis "Vital"
        $this->item(9, 7, 100, 30, ['ven' => 'Vital']);                // aman
        $this->item(25, 1, 40, 0, ['ven' => 'Vital']);                 // Gudang, tidak bergerak

        $vital = $this->report(['status' => 'aman', 'abc' => 'A'])->vital();   // filter tabel tidak berlaku
        $this->assertSame([1, 4, 2, 3], array_column($vital, 'obatalkes_id'));
        $this->assertSame(40.0, $vital[0]['stok_gudang']);
        $this->assertSame(1, $this->report()->data()['kpi']['vital_habis']);
        $this->assertSame([], $this->report(['ruangan' => 'gudang'])->vital());
        $this->assertSame('-', StokReport::venKey(null));
        $this->assertSame('V', StokReport::venKey(' V.i-tal '));
        $this->assertSame('E', StokReport::venKey('Essensial'));
        $this->assertSame('N', StokReport::venKey('Non-Esensial.'));
        $this->assertSame('N', StokReport::venKey('non essensial'));
        $this->assertSame('-', StokReport::venKey('Essential'));
    }

    public function test_kelengkapan_setting_dan_filter(): void
    {
        $this->item(9, 1, 10, 30);                                            // dipakai, min & maks 0
        $this->item(9, 2, 10, 30, ['min_stok' => 5]);
        $this->item(9, 3, 10, 0);                                             // tidak dipakai
        $this->item(9, 4, 10, 30, ['maks_stok' => 50, 'setting_ganda' => 1]);
        $this->assertSame(['nol_setting' => 1, 'ganda' => 1], $this->report()->kelengkapan());
        $this->assertSame([1], array_column($this->report(['cek' => 'nol_setting'])->rows(), 'obatalkes_id'));
        $this->assertSame([4], array_column($this->report(['cek' => 'ganda'])->rows(), 'obatalkes_id'));
    }

    public function test_snapshot_upsert_tidak_dobel_dan_tren_setelah_7_hari(): void
    {
        $this->item(9, 1, 10, 30, ['harga' => 100, 'ven' => 'Vital']);
        $this->item(9, 2, 0, 30, ['harga' => 100, 'ven' => 'Vital']);
        $this->item(25, 1, 10, 0, ['harga' => 100]);
        $this->item(14, 3, 10, 0, ['harga' => 100]);

        $this->artisan('stok:snapshot')->assertSuccessful();
        $this->artisan('stok:snapshot')->assertSuccessful();
        $this->assertSame(4, StokSnapshotHarian::count());   // Central, Gudang, Laboratorium, 0 = semua
        $this->assertEqualsCanonicalizing([0, 9, 14, 25], StokSnapshotHarian::pluck('ruangan_id')->all());
        $c = StokSnapshotHarian::where('ruangan_id', 9)->first();
        $this->assertSame(1000.0, $c->nilai_persediaan);
        $this->assertSame(1, (int) $c->jumlah_vital_habis);
        $this->assertSame(1, (int) $c->jumlah_habis);

        SimrsStok::where('ruangan_id', 9)->where('obatalkes_id', 2)->update(['stok' => 20, 'tersedia' => 20, 'status' => StokStatus::AMAN]);
        $this->artisan('stok:snapshot')->assertSuccessful();
        $this->assertSame(4, StokSnapshotHarian::count());
        $this->assertSame(3000.0, StokSnapshotHarian::where('ruangan_id', 9)->value('nilai_persediaan'));
        $this->assertSame(0, (int) StokSnapshotHarian::where('ruangan_id', 9)->value('jumlah_vital_habis'));

        $tren = $this->report()->tren();
        $this->assertNull($tren['charts']);
        $this->assertSame('2026-12-15', $tren['sejak']->toDateString());
        for ($i = 1; $i <= 6; $i++) {
            Carbon::setTestNow(Carbon::parse('2026-12-15 23:50')->addDays($i));
            $this->artisan('stok:snapshot')->assertSuccessful();
        }
        $this->assertSame(28, StokSnapshotHarian::count());
        $this->assertCount(7, $this->report()->tren()['charts']['nilai']['labels']);
    }

    public function test_snapshot_kosong_tidak_membuat_baris(): void
    {
        $this->artisan('stok:snapshot')->assertSuccessful();
        $this->assertSame(0, StokSnapshotHarian::count());
    }
}
