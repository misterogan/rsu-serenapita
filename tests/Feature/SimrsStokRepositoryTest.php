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
            'stokobatalkes_t' => 'ruangan_id, obatalkes_id, nobatch, tglkadaluarsa, qtystok_in, qtystok_out, tglstok_out, is_active, is_deleted',
            'obatalkes_m' => 'obatalkes_id, obatalkes_kode, obatalkes_nama, minimalstok, is_highalert, is_narcotic, is_deleted, jenisobatalkes_id, satuankecil_id',
            'ruangan_m' => 'ruangan_id, ruangan_nama',
            'jenisobatalkes_m' => 'jenisobatalkes_id, jenisobatalkes_nama',
            'satuanunit_m' => 'satuanunit_id, satuanunit_nama',
        ] as $name => $cols) {
            $db->statement("CREATE TABLE $name ($cols)");
        }
        $db->table('ruangan_m')->insert([['ruangan_id' => 9, 'ruangan_nama' => 'FARMASI CENTRAL'], ['ruangan_id' => 25, 'ruangan_nama' => 'GUDANG FARMASI']]);
        $db->table('jenisobatalkes_m')->insert(['jenisobatalkes_id' => 1, 'jenisobatalkes_nama' => 'Obat']);
        $db->table('satuanunit_m')->insert(['satuanunit_id' => 1, 'satuanunit_nama' => 'Tablet']);
        $obat = fn ($id, $nama, $del = 0) => ['obatalkes_id' => $id, 'obatalkes_kode' => 'K'.$id, 'obatalkes_nama' => $nama, 'minimalstok' => 0, 'is_highalert' => 0,
            'is_narcotic' => 0, 'is_deleted' => $del, 'jenisobatalkes_id' => 1, 'satuankecil_id' => 1];
        $db->table('obatalkes_m')->insert([$obat(1, 'Parasetamol'), $obat(2, 'Obat dihapus', 1), $obat(3, 'Kosong lama'), $obat(4, 'Habis dipakai')]);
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

    public function test_saldo_tanpa_filter_is_active_dan_is_deleted(): void
    {
        $this->bindRepo();
        $this->artisan('simrs:sync-stok')->assertSuccessful();

        $s = SimrsStok::where(['ruangan_id' => 9, 'obatalkes_id' => 1])->firstOrFail();
        $this->assertSame(40.0, $s->stok);              // 110 − 70; bila disaring is_active menjadi minus
        $this->assertSame(60.0, $s->pakai_30hari);
        $this->assertSame(2.0, $s->per_hari);
        $this->assertSame(20.0, $s->sisa_hari);
        $this->assertSame('aman', $s->status);
        $this->assertSame(['FARMASI CENTRAL', 'K1', 'Obat', 'Tablet'], [$s->ruangan_nama, $s->kode, $s->jenis, $s->satuan]);
        $this->assertNull($s->minimalstok);
        $this->assertSame(0, SimrsStok::where('stok', '<', 0)->count());

        $gudang = SimrsStok::where('ruangan_id', 25)->firstOrFail();
        $this->assertSame('diam', $gudang->status);
        $this->assertNull($gudang->sisa_hari);
        $this->assertSame('habis', SimrsStok::where('obatalkes_id', 4)->value('status'));
        $this->assertSame(0, SimrsStok::whereIn('obatalkes_id', [2, 3])->count());      // dihapus di master; kosong tanpa pemakaian
        $this->assertEqualsCanonicalizing([['A1', 30.0], ['A2', 5.0]], SimrsStokBatch::get()->map(fn ($b) => [$b->nobatch, $b->sisa])->all());
    }

    public function test_sync_mengganti_isi_penuh_dan_gagal_mempertahankan_data_lama(): void
    {
        $this->bindRepo();
        $this->artisan('simrs:sync-stok')->assertSuccessful();
        $this->artisan('simrs:sync-stok')->assertSuccessful();
        $n = SimrsStok::count();
        $this->assertSame(3, $n);
        $this->assertSame(1, SyncLog::where('message', 'like', 'Stok SIMRS: %')->count());

        DB::connection('simrs_ro')->table('stokobatalkes_t')->delete();                // 0 baris = gagal
        $this->artisan('simrs:sync-stok')->assertFailed();
        $this->assertSame($n, SimrsStok::count());
        $this->assertSame(2, SimrsStokBatch::count());
        $this->assertFalse(SyncLog::latest('id')->first()->ok);

        DB::connection('simrs_ro')->statement('DROP TABLE stokobatalkes_t');
        $this->artisan('simrs:sync-stok')->assertFailed();
        $this->assertSame($n, SimrsStok::count());
    }
}
