<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\SimrsStok;
use App\Models\SimrsStokBatch;
use App\Models\User;
use App\Services\Bpjs\StokReport;
use App\Services\Bpjs\StokStatus;
use Database\Seeders\DashboardBpjsRoleSeeder;
use Database\Seeders\DashboardStokRoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StokDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-15 10:00:00');
        $this->seed([DashboardBpjsRoleSeeder::class, DashboardStokRoleSeeder::class]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function user(string $role, array $permissions = []): User
    {
        $r = Role::firstOrCreate(['name' => $role], ['permissions' => $permissions]);

        return User::create(['name' => $role, 'email' => md5($role).'@test.id', 'password' => 'rahasia-12345', 'role_id' => $r->id,
            'is_active' => true, 'must_change_password' => false]);
    }

    protected function item(int $ruangan, int $obat, string $nama, float $stok, float $pakai, array $x = []): void
    {
        $tersedia = $stok - ($x['dipesan'] ?? 0);
        SimrsStok::create($x + StokStatus::evaluate($tersedia, $pakai, $x['min_stok'] ?? 0) + ['tersedia' => $tersedia, 'ruangan_id' => $ruangan,
            'ruangan_nama' => [9 => 'FARMASI CENTRAL', 25 => 'GUDANG FARMASI', 14 => 'LABORATORIUM'][$ruangan], 'obatalkes_id' => $obat,
            'kode' => 'K'.$obat, 'nama' => $nama, 'jenis' => 'Obat', 'satuan' => 'Tablet', 'stok' => $stok, 'pakai_30hari' => $pakai, 'synced_at' => '2026-12-15 09:50:00']);
    }

    protected function seedStok(): void
    {
        $this->item(9, 1, 'Amlodipin', 100, 60, ['dipesan' => 10, 'harga' => 1000]); // tersedia 90 = 45 hari
        $this->item(9, 2, 'Bisoprolol', 5, 60);                                    // 2,5 hari; gudang cukup
        $this->item(25, 2, 'Bisoprolol', 20, 0, ['dipesan' => 6]);                 // tersedia 14 = 2 × 7
        $this->item(9, 3, 'Captopril', 0, 30, ['is_highalert' => true]);           // habis; gudang kurang
        $this->item(25, 3, 'Captopril', 10, 30, ['dipesan' => 4]);                 // stok total 10 cukup, tersedia 6 tidak
        $this->item(9, 6, 'Ranitidin', 50, 30, ['min_stok' => 60]);                // 50 hari tapi di bawah minimal; gudang kosong
        $this->item(9, 4, 'Diazepam', 8, 0, ['jenis' => 'Psikotropika']);          // tidak bergerak
        $this->item(14, 5, 'Reagen', 10, 30);                                      // waspada, Laboratorium
        $batch = fn (int $r, int $o, string $nama, string $no, string $tgl) => SimrsStokBatch::create(['ruangan_id' => $r, 'obatalkes_id' => $o, 'nama' => $nama,
            'nobatch' => $no, 'tglkadaluarsa' => $tgl, 'sisa' => 3, 'synced_at' => '2026-12-15 09:50:00']);
        $batch(9, 1, 'Amlodipin', 'LEWAT', '2026-12-14');
        $batch(9, 1, 'Amlodipin', 'HARIINI', '2026-12-15');
        $batch(9, 1, 'Amlodipin', 'H29', '2027-01-13');
        $batch(9, 1, 'Amlodipin', 'H30', '2027-01-14');
        $batch(9, 1, 'Amlodipin', 'H90', '2027-03-15');
        $batch(9, 1, 'Amlodipin', 'H91', '2027-03-16');
        $batch(25, 3, 'Captopril', 'GUDANG', '2026-11-01');
    }

    protected function report(array $q = []): StokReport
    {
        return StokReport::fromRequest(Request::create('/', 'GET', $q));
    }

    public function test_akses_role_stok_saja(): void
    {
        $u = $this->user(DashboardStokRoleSeeder::NAME);
        $this->actingAs($u)->get('/admin')->assertRedirect(url('admin/stok'));
        $this->get('/admin/stok')->assertRedirect(route('admin.bpjs.pelayanan').'#stok');
        $this->get(route('admin.bpjs.pelayanan'))->assertOk()->assertSee('data-tab="stok"', false)
            ->assertDontSee('data-tab="ringkasan"', false)->assertDontSee('data-tab="klaim"', false)->assertDontSee('data-fkey', false)->assertDontSee('Monitoring tier');
        $this->get(route('admin.bpjs.pelayanan.tab', 'stok'))->assertOk();
        $this->get(route('admin.bpjs.pelayanan.export', 'stok'))->assertOk();
        $this->get(route('admin.bpjs.pelayanan.export', 'kedaluwarsa'))->assertOk();
        foreach (['ringkasan', 'pulang', 'biaya', 'rajal', 'tier', 'klaim'] as $tab) {
            $this->get(route('admin.bpjs.pelayanan.tab', $tab))->assertForbidden();
        }
        foreach (['pulang', 'diagnosa', 'poli', 'klaim'] as $report) {
            $this->get(route('admin.bpjs.pelayanan.export', $report))->assertForbidden();
        }
        foreach ([route('admin.bpjs.index'), route('admin.bpjs.show', 1), route('admin.bpjs.tier')] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->put(route('admin.bpjs.tier.update'))->assertForbidden();
    }

    public function test_akses_role_bpjs_dan_lainnya(): void
    {
        $this->actingAs($this->user(DashboardBpjsRoleSeeder::NAME))->get(route('admin.bpjs.pelayanan'))->assertOk()
            ->assertSee('data-tab="stok"', false)->assertSee('data-tab="ringkasan"', false);
        $this->get(route('admin.bpjs.pelayanan.tab', 'stok'))->assertOk();

        $this->actingAs($this->user('Bpjs tanpa stok', ['bpjs']))->get(route('admin.bpjs.pelayanan'))->assertOk()->assertDontSee('data-tab="stok"', false);
        $this->get(route('admin.bpjs.pelayanan.tab', 'stok'))->assertForbidden();
        $this->get(route('admin.bpjs.pelayanan.export', 'stok'))->assertForbidden();
        $this->get('/admin/stok')->assertForbidden();

        $this->actingAs($this->user('Humas', ['news']))->get(route('admin.bpjs.pelayanan'))->assertForbidden();
        $this->get(route('admin.bpjs.pelayanan.tab', 'stok'))->assertForbidden();
    }

    public function test_seeder_bpjs_menambah_stok_tanpa_menghapus_izin_lain(): void
    {
        Role::where('name', DashboardBpjsRoleSeeder::NAME)->first()->update(['permissions' => ['bpjs', 'feedback']]);
        $this->seed(DashboardBpjsRoleSeeder::class);
        $this->assertSame(['bpjs', 'feedback', 'stok'], Role::where('name', DashboardBpjsRoleSeeder::NAME)->first()->permissions);
        $this->assertSame(['stok'], Role::where('name', DashboardStokRoleSeeder::NAME)->first()->permissions);
    }

    public function test_tabel_urutan_tindakan_dan_saran(): void
    {
        $this->seedStok();
        $rows = collect($this->report()->rows());
        $this->assertSame(['Captopril', 'Ranitidin', 'Bisoprolol', 'Amlodipin', 'Diazepam'], $rows->pluck('nama')->all());
        $this->assertSame(['habis', 'minimal', 'kritis', 'aman', 'diam'], $rows->pluck('status')->all());
        $this->assertSame(['perlu pengadaan', 'perlu pengadaan', 'bisa mutasi', null, null], $rows->pluck('tindakan')->all()); // gudang tersedia 6 < 7; 0; 14 >= 2 × 7
        $this->assertSame([24, 10, 41, 0, 0], $rows->pluck('saran')->all());         // 30−6, 60−50, 60−19, 60−90, tanpa pemakaian
        $this->assertSame([6.0, 0.0, 14.0], $rows->take(3)->pluck('stok_gudang')->all());
        $this->assertSame([100000.0, null], $rows->where('nama', 'Amlodipin')->pluck('nilai')->merge($rows->where('nama', 'Diazepam')->pluck('nilai'))->all());
        $this->assertSame(['Ranitidin'], array_column($this->report(['status' => 'minimal'])->rows(), 'nama'));

        $this->assertSame(8, count($this->report(['ruangan' => 'semua'])->rows()));
        $this->assertSame(2, count($this->report(['ruangan' => 'gudang'])->rows()));
        $this->assertSame(['Captopril'], array_column($this->report(['alert' => 1])->rows(), 'nama'));
        $this->assertSame(['Bisoprolol'], array_column($this->report(['cari' => 'k2'])->rows(), 'nama'));
        $this->assertSame(['Diazepam'], array_column($this->report(['jenis' => 'Psikotropika'])->rows(), 'nama'));
        $this->assertSame(['Bisoprolol'], array_column($this->report(['status' => 'kritis'])->rows(), 'nama'));
        $this->assertSame('central', $this->report(['ruangan' => ['x'], 'status' => 'ngawur'])->f['ruangan']);
    }

    public function test_kpi_grafik_dan_kelompok_kedaluwarsa(): void
    {
        $this->seedStok();
        $d = $this->report(['status' => 'aman'])->data();                            // KPI tidak terpengaruh filter status
        $this->assertSame(['habis' => 1, 'minimal' => 1, 'kritis' => 1, 'waspada' => 0, 'lewat' => 1, 'lt30' => 2, 'vital_habis' => 0], $d['kpi']);
        $this->assertSame(['stok' => 100.0, 'dipesan' => 10.0, 'tersedia' => 90.0, 'nilai' => 100000.0], $d['totals']);   // total ikut filter: hanya Amlodipin
        $this->assertSame(['LEWAT' => 'lewat', 'HARIINI' => 'lt30', 'H29' => 'lt30', 'H30' => 'lt90', 'H90' => 'lt90'],
            array_column($d['batches'], 'kelompok_id', 'nobatch'));
        $this->assertCount(3, $d['charts']['status']['labels']);
        $this->assertArrayNotHasKey('pakai', $d['charts']);                          // diganti analisis ABC
        $this->assertSame(['stok' => 163.0, 'dipesan' => 10.0, 'tersedia' => 153.0, 'nilai' => 100000.0], $this->report()->data()['totals']);
        $this->assertSame(2, $this->report(['ruangan' => 'semua'])->data()['kpi']['lewat']);
    }

    public function test_halaman_tidak_memakai_koneksi_simrs_dan_memberi_peringatan(): void
    {
        $this->seedStok();
        $conn = [];
        DB::listen(function ($q) use (&$conn) {
            $conn[$q->connectionName] = true;
        });
        $this->actingAs($this->user(DashboardStokRoleSeeder::NAME));
        $this->get(route('admin.bpjs.pelayanan'))->assertOk();
        $url = route('admin.bpjs.pelayanan.tab', ['stok', 'ruangan' => 'semua']);
        $this->get($url)->assertOk()->assertSee('Data per 09:50')->assertSee('bisa mutasi')->assertSee('perlu pengadaan')
            ->assertSee('Saran kasar')->assertSee('cek di kartu stok')->assertSee('Di bawah minimal')->assertSee('Total Stok')->assertSee('Total Tersedia')->assertSee('LABORATORIUM')->assertDontSee('belum diperbarui')
            ->assertSee('Nilai persediaan')->assertSee('Obat Vital perlu tindakan')->assertSee('Matriks ABC')->assertSee('Kelengkapan setting')
            ->assertSee('Data tren mulai dikumpulkan')->assertSee('dihitung 1x')->assertDontSee('dijumlahkan apa adanya');
        $csv = $this->get(route('admin.bpjs.pelayanan.export', ['stok', 'status' => 'kritis']))->streamedContent();
        $this->assertStringContainsString('data per 2026-12-15 09:50', $csv);
        $this->assertStringContainsString('Bisoprolol', $csv);
        $this->assertStringNotContainsString('Amlodipin', $csv);
        $this->assertStringContainsString('LEWAT', $this->get(route('admin.bpjs.pelayanan.export', 'kedaluwarsa'))->streamedContent());
        $this->assertArrayNotHasKey('simrs_ro', $conn);

        Carbon::setTestNow('2026-12-15 10:21:00');
        $this->get($url)->assertSee('belum diperbarui lebih dari 30 menit');
        SimrsStok::query()->delete();
        $this->get($url)->assertOk()->assertSee('belum pernah disinkronkan');
    }
}
