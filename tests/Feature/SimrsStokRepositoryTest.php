<?php

namespace Tests\Feature;

use App\Models\SimrsStok;
use App\Models\SimrsStokBatch;
use App\Models\SyncLog;
use App\Services\Bpjs\SimrsStokRepository;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Query dan sync stok dijalankan ke tiruan tabel SIMRS di SQLite (bukan ke simrs_ro sungguhan). */
class SimrsStokRepositoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-15 10:00:00');
        config(['database.connections.simrs_ro' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('simrs_ro');
        $db = DB::connection('simrs_ro');
        foreach ([
            'infostokobatalkes_v' => 'ruangan_id, ruangan_nama, obatalkes_id, obatalkes_kode, obatalkes_nama, jenisobatalkes_nama, satuankecil_nama,
                qty_stok, qty_dipesan, qty_tersedia, min_stok, max_stok, harganetto_ygdipakai',
            'stokobatalkes_t' => 'ruangan_id, obatalkes_id, nobatch, tglkadaluarsa, qtystok_in, qtystok_out, tglstok_out, is_active, is_deleted',
            'obatalkes_m' => 'obatalkes_id, obatalkes_nama, is_highalert, is_narcotic, is_deleted, ven',
            'lookup_m' => 'lookup_id, lookup_name',
        ] as $name => $cols) {
            $db->statement("CREATE TABLE $name ($cols)");
        }
        $db->table('lookup_m')->insert([['lookup_id' => 12, 'lookup_name' => 'Esensial'], ['lookup_id' => 13, 'lookup_name' => 'Vital']]);
        $obat = fn ($id, $nama, $del = 0, $ven = null) => ['obatalkes_id' => $id, 'obatalkes_nama' => $nama, 'is_highalert' => (int) ($id === 1),
            'is_narcotic' => 0, 'is_deleted' => $del, 'ven' => $ven];
        $db->table('obatalkes_m')->insert([$obat(1, 'Parasetamol', 0, '12'), $obat(2, 'Obat dihapus', 1), $obat(3, 'Kosong lama'), $obat(4, 'Habis dipakai'),
            $obat(5, 'Kosong diam'), $obat(6, 'Di bawah minimal')]);
        // Angka stok view SENGAJA berbeda dari saldo stokobatalkes_t: yang dipakai harus angka view.
        $this->viewRow(9, 1, 'Parasetamol', 40, 5, 35, 0, 100, 500);
        $this->viewRow(25, 1, 'Parasetamol', 200, 0, 200, 0, 0, 500);
        $this->viewRow(9, 4, 'Habis dipakai', 0, 0, 0);
        $this->viewRow(9, 5, 'Kosong diam', 0, 0, 0);
        $this->viewRow(9, 6, 'Di bawah minimal', 20, 0, 20, 30);
        $this->stok(9, 1, 100, 0, null, 'A1', '2027-06-01', false);       // batch induk: is_active = false setelah dipakai
        $this->stok(9, 1, 0, 60, '2026-12-10 08:00:00', 'A1', '2027-06-01');
        $this->stok(9, 1, 0, 10, '2026-10-01 08:00:00', 'A1', '2027-06-01', true, true); // di luar 30 hari, tetap mengurangi saldo
        $this->stok(9, 1, 5, null, null, 'A2', '2026-12-20');
        $this->stok(9, 1, 5, 0, null, 'A3', '20270-01-01');                // salah ketik tahun
        $this->stok(9, 2, 50, 0, null, 'B1', '2026-01-01');
        $this->stok(9, 3, 10, 10, '2026-01-01 08:00:00', 'C1', '2026-02-01');
        $this->stok(9, 4, 30, 30, '2026-12-01 08:00:00', 'D1', '2026-12-31');
        $this->stok(25, 1, 200, 0, null, null, null);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function viewRow(int $ruangan, int $obat, string $nama, $stok, $dipesan, $tersedia, $min = 0, $max = 0, $harga = null): void
    {
        DB::connection('simrs_ro')->table('infostokobatalkes_v')->insert(['ruangan_id' => $ruangan, 'ruangan_nama' => [9 => 'FARMASI CENTRAL', 25 => 'GUDANG FARMASI'][$ruangan],
            'obatalkes_id' => $obat, 'obatalkes_kode' => 'K'.$obat, 'obatalkes_nama' => $nama, 'jenisobatalkes_nama' => 'Obat', 'satuankecil_nama' => 'Tablet',
            'qty_stok' => $stok, 'qty_dipesan' => $dipesan, 'qty_tersedia' => $tersedia, 'min_stok' => $min, 'max_stok' => $max, 'harganetto_ygdipakai' => $harga]);
    }

    protected function stok(int $ruangan, int $obat, $in, $out, ?string $tglOut, ?string $batch, ?string $exp, bool $active = true, bool $deleted = false): void
    {
        DB::connection('simrs_ro')->table('stokobatalkes_t')->insert(['ruangan_id' => $ruangan, 'obatalkes_id' => $obat, 'nobatch' => $batch, 'tglkadaluarsa' => $exp,
            'qtystok_in' => $in, 'qtystok_out' => $out, 'tglstok_out' => $tglOut, 'is_active' => (int) $active, 'is_deleted' => (int) $deleted]);
    }

    protected function bindRepo(): void
    {
        $this->app->bind(SimrsStokRepository::class, fn () => new class extends SimrsStokRepository
        {
            public function configured(): bool
            {
                return true;
            }

            protected function prepare(Connection $db): void
            {
            }
        });
    }

    public function test_angka_stok_dari_view_dan_pemakaian_dari_stokobatalkes(): void
    {
        $this->bindRepo();
        $this->artisan('simrs:sync-stok')->assertSuccessful();

        $s = SimrsStok::where(['ruangan_id' => 9, 'obatalkes_id' => 1])->firstOrFail();
        $this->assertSame([40.0, 5.0, 35.0, null, 100.0, 500.0], [$s->stok, $s->dipesan, $s->tersedia, $s->min_stok, $s->maks_stok, $s->harga]);
        $this->assertSame(60.0, $s->pakai_30hari);                                     // 10 di luar 30 hari tidak dihitung
        $this->assertSame(2.0, $s->per_hari);
        $this->assertSame(17.5, $s->sisa_hari);                                        // dari tersedia, bukan stok total
        $this->assertSame('aman', $s->status);
        $this->assertSame(['FARMASI CENTRAL', 'K1', 'Obat', 'Tablet', 'Esensial', true], [$s->ruangan_nama, $s->kode, $s->jenis, $s->satuan, $s->ven, $s->is_highalert]);

        $gudang = SimrsStok::where('ruangan_id', 25)->firstOrFail();
        $this->assertSame('diam', $gudang->status);
        $this->assertNull($gudang->sisa_hari);
        $this->assertSame('habis', SimrsStok::where('obatalkes_id', 4)->value('status'));
        $this->assertSame('diam', SimrsStok::where('obatalkes_id', 5)->value('status'));        // baris view tetap ikut
        $this->assertSame('minimal', SimrsStok::where('obatalkes_id', 6)->value('status'));
        $this->assertSame(0, SimrsStok::whereIn('obatalkes_id', [2, 3])->count());              // tidak ada di view
        $this->assertSame(260.0, (float) SimrsStok::sum('stok'));                                // sama dengan total view
        $this->assertEqualsCanonicalizing([['A1', 30.0], ['A2', 5.0]], SimrsStokBatch::get()->map(fn ($b) => [$b->nobatch, $b->sisa])->all());
    }

    public function test_baris_ganda_view_tidak_dijumlahkan(): void
    {
        $this->bindRepo();
        // konfigrak_m dobel: qty sama di kedua baris, min/maks berbeda
        $this->viewRow(9, 1, 'Parasetamol', 40, 5, 35, 10, 80, 500);
        $this->viewRow(9, 1, 'Parasetamol', 40, 5, 35, 0, 0, 500);
        $this->artisan('simrs:sync-stok')->assertSuccessful();

        $s = SimrsStok::where(['ruangan_id' => 9, 'obatalkes_id' => 1])->firstOrFail();
        $this->assertSame([40.0, 5.0, 35.0, 10.0, 100.0], [$s->stok, $s->dipesan, $s->tersedia, $s->min_stok, $s->maks_stok]);
        $this->assertSame(5, SimrsStok::count());
        $this->assertSame(260.0, (float) SimrsStok::sum('stok'));
        $this->assertStringContainsString('2 baris ganda view', SyncLog::latest('id')->value('message'));

        $this->artisan('simrs:sync-stok')->assertSuccessful();                          // tetap dicatat walau sync sebelumnya < 1 jam
        $this->assertSame(2, SyncLog::where('message', 'like', '%baris ganda%')->count());
    }

    public function test_lebih_dari_1000_baris_view_tersimpan_semua(): void
    {
        $db = DB::connection('simrs_ro');
        $db->table('infostokobatalkes_v')->delete();
        $view = $obat = $batch = [];
        for ($i = 1; $i <= 1205; $i++) {
            $id = 1000 + $i;
            $view[] = ['ruangan_id' => 9, 'ruangan_nama' => 'FARMASI CENTRAL', 'obatalkes_id' => $id, 'obatalkes_kode' => 'K'.$id, 'obatalkes_nama' => 'Obat '.$id,
                'jenisobatalkes_nama' => 'Obat', 'satuankecil_nama' => 'Tablet', 'qty_stok' => 1, 'qty_dipesan' => 0, 'qty_tersedia' => 1, 'min_stok' => 0, 'max_stok' => 0, 'harganetto_ygdipakai' => null];
            $obat[] = ['obatalkes_id' => $id, 'obatalkes_nama' => 'Obat '.$id, 'is_highalert' => 0, 'is_narcotic' => 0, 'is_deleted' => 0, 'ven' => null];
            if ($i <= 1100) {
                $batch[] = ['ruangan_id' => 9, 'obatalkes_id' => $id, 'nobatch' => 'X'.$id, 'tglkadaluarsa' => '2027-06-01', 'qtystok_in' => 1, 'qtystok_out' => 0,
                    'tglstok_out' => null, 'is_active' => 1, 'is_deleted' => 0];
            }
        }
        foreach (['infostokobatalkes_v' => $view, 'obatalkes_m' => $obat, 'stokobatalkes_t' => $batch] as $table => $rows) {
            foreach (array_chunk($rows, 50) as $chunk) {
                $db->table($table)->insert($chunk);
            }
        }
        $this->bindRepo();
        $this->artisan('simrs:sync-stok')->assertSuccessful();

        $this->assertSame(1205, SimrsStok::count());
        $this->assertSame(1205.0, (float) SimrsStok::sum('stok'));
        $this->assertSame(1102, SimrsStokBatch::count());                               // 1100 + 2 batch bawaan setUp
        $this->assertStringContainsString('1205 baris view dibaca, 1205 saldo stok dan 1102 batch', SyncLog::latest('id')->value('message'));
    }

    public function test_sync_mengganti_isi_penuh_dan_gagal_mempertahankan_data_lama(): void
    {
        $this->bindRepo();
        $this->artisan('simrs:sync-stok')->assertSuccessful();
        $this->artisan('simrs:sync-stok')->assertSuccessful();
        $n = SimrsStok::count();
        $this->assertSame(5, $n);
        $this->assertSame(1, SyncLog::where('message', 'like', 'Stok SIMRS: %')->count());

        DB::connection('simrs_ro')->table('infostokobatalkes_v')->delete();            // 0 baris = gagal
        $this->artisan('simrs:sync-stok')->assertFailed();
        $this->assertSame($n, SimrsStok::count());
        $this->assertSame(2, SimrsStokBatch::count());
        $this->assertFalse(SyncLog::latest('id')->first()->ok);

        DB::connection('simrs_ro')->statement('DROP TABLE infostokobatalkes_v');
        $this->artisan('simrs:sync-stok')->assertFailed();
        $this->assertSame($n, SimrsStok::count());
    }
}
