<?php

namespace Tests\Feature;

use App\Models\BpjsSnapshot;
use App\Models\BpjsSnapshotHourly;
use App\Models\BpjsTierSetting;
use App\Models\Role;
use App\Models\SyncLog;
use App\Models\User;
use App\Services\Bpjs\SimrsBpjsRepository;
use Database\Seeders\BpjsTierSettingSeeder;
use Database\Seeders\DashboardBpjsRoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use RuntimeException;
use Tests\TestCase;

/** Dasbor hanya membaca snapshot; SIMRS diganti repository tiruan, tidak ada koneksi ke simrs_ro. */
class BpjsDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $bpjs;
    protected User $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([DashboardBpjsRoleSeeder::class, BpjsTierSettingSeeder::class]);
        $this->admin = $this->makeUser('admin-bpjs@test.id', Role::firstOrCreate(['name' => Role::ADMIN], ['permissions' => []]));
        $this->bpjs = $this->makeUser('bpjs@test.id', Role::where('name', DashboardBpjsRoleSeeder::NAME)->firstOrFail());
        $this->other = $this->makeUser('humas-bpjs@test.id', Role::create(['name' => 'Staf uji BPJS', 'permissions' => ['dashboard', 'news']]));
    }

    protected function makeUser(string $email, Role $role): User
    {
        return User::create(['name' => $email, 'email' => $email, 'password' => 'rahasia-12345', 'role_id' => $role->id, 'is_active' => true, 'must_change_password' => false]);
    }

    protected function fakeSimrs(?array $data): void
    {
        $this->app->instance(SimrsBpjsRepository::class, new class($data) extends SimrsBpjsRepository
        {
            public function __construct(private ?array $data) {}

            public function configured(): bool
            {
                return true;
            }

            public function fetch(): array
            {
                return $this->data ?? throw new RuntimeException('koneksi ditolak');
            }
        });
    }

    protected function patient(int $pid, int $kelas = 3, string $admisi = '2026-12-10 10:00'): array
    {
        return ['pendaftaran_id' => $pid, 'pasienadmisi_id' => $pid + 1000, 'no_rekam_medik' => 'RM'.$pid, 'nama_pasien' => 'TN. Budi Santoso',
            'ruangan_nama' => 'Mawar', 'kelaspelayanan_id' => $kelas, 'kelaspelayanan_nama' => 'KELAS '.$kelas, 'klsrawat' => '3',
            'nama_pegawai' => 'dr. A', 'tgl_admisi' => $admisi];
    }

    public function test_role_access(): void
    {
        $this->get(route('admin.bpjs.index'))->assertRedirect();
        $this->actingAs($this->other)->get(route('admin.bpjs.index'))->assertForbidden();
        $this->actingAs($this->bpjs)->get(route('admin.bpjs.index'))->assertOk()->assertSee('Dasbor BPJS');
        $this->actingAs($this->admin)->get(route('admin.bpjs.index'))->assertOk();

        // Role BPJS: tidak bisa membuka setting tier maupun menu lain; masuk backoffice langsung ke dasbor BPJS.
        $this->actingAs($this->bpjs)->get(route('admin.bpjs.tier'))->assertForbidden();
        $this->actingAs($this->bpjs)->put(route('admin.bpjs.tier.update'), ['tier' => []])->assertForbidden();
        $this->actingAs($this->bpjs)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($this->bpjs)->get('/admin')->assertRedirect(url('admin/bpjs'));
        $this->actingAs($this->admin)->get(route('admin.bpjs.tier'))->assertOk()->assertSee('KELAS UTAMA (NICU)');
    }

    public function test_sync_builds_snapshot_and_dashboard_shows_it(): void
    {
        Carbon::setTestNow('2026-12-15 08:10');
        $this->fakeSimrs([
            'patients' => [$this->patient(1), $this->patient(2, 1, '2026-11-01 07:00'), $this->patient(3, 4)],
            'items' => [
                ['pendaftaran_id' => 1, 'jenis' => 'tindakan', 'kelompok' => 'Kamar', 'jumlah' => 5_000_000],
                ['pendaftaran_id' => 1, 'jenis' => 'obat', 'kelompok' => 'Obat', 'jumlah' => 3_000_000],
                ['pendaftaran_id' => 2, 'jenis' => 'tindakan', 'kelompok' => null, 'jumlah' => 1_000_000],
            ],
            'estimasi' => [1002 => 2_000_000.0],
        ]);
        $this->artisan('bpjs:sync')->assertSuccessful();

        $s1 = BpjsSnapshot::where('pendaftaran_id', 1)->first();
        $this->assertSame(['tier', 'merah', 'B.S.'], [$s1->pembanding, $s1->status, $s1->inisial]); // 8 jt >= batas kelas 3
        $this->assertSame(8_000_000.0, $s1->total);
        $this->assertSame('Kamar', $s1->rincian[0]['kelompok']);
        $s2 = BpjsSnapshot::where('pendaftaran_id', 2)->first();
        $this->assertSame(['inacbg', 'hijau', true], [$s2->pembanding, $s2->status, $s2->perlu_cek]); // 50% estimasi, rawat 44 hari
        $this->assertSame('abu', BpjsSnapshot::where('pendaftaran_id', 3)->value('status')); // VIP belum ada batas
        $this->assertSame(3, BpjsSnapshotHourly::count());

        $this->actingAs($this->bpjs)->get(route('admin.bpjs.index'))->assertOk()
            ->assertSee('RM1')->assertSee('B.S.')->assertDontSee('Budi')->assertSee('tier sementara RS')->assertDontSee('Data belum diperbarui');
        $this->actingAs($this->bpjs)->get(route('admin.bpjs.show', 1))->assertOk()->assertSee('Kamar');
        $this->actingAs($this->bpjs)->get(route('admin.bpjs.show', 999))->assertNotFound();
    }

    public function test_discharged_patient_keeps_hourly_history_and_old_history_is_purged(): void
    {
        Carbon::setTestNow('2026-12-15 08:00');
        BpjsSnapshotHourly::create(['pendaftaran_id' => 9, 'jam' => '2026-09-01 08:00', 'total' => 1]); // > 90 hari
        $this->fakeSimrs(['patients' => [$this->patient(1), $this->patient(2)], 'items' => [], 'estimasi' => []]);
        $this->artisan('bpjs:sync')->assertSuccessful();

        Carbon::setTestNow('2026-12-15 09:05');
        $this->fakeSimrs(['patients' => [$this->patient(1)], 'items' => [], 'estimasi' => []]);
        $this->artisan('bpjs:sync')->assertSuccessful();

        $this->assertSame([1], BpjsSnapshot::pluck('pendaftaran_id')->all());
        $this->assertSame(1, BpjsSnapshotHourly::where('pendaftaran_id', 2)->count()); // pasien pulang: riwayat tetap ada
        $this->assertSame(2, BpjsSnapshotHourly::where('pendaftaran_id', 1)->count()); // jam 08 dan 09
        $this->assertSame(0, BpjsSnapshotHourly::where('pendaftaran_id', 9)->count());
    }

    public function test_failed_sync_keeps_old_snapshot_and_dashboard_warns_when_stale(): void
    {
        Carbon::setTestNow('2026-12-15 08:00');
        $this->fakeSimrs(['patients' => [$this->patient(1)], 'items' => [], 'estimasi' => []]);
        $this->artisan('bpjs:sync')->assertSuccessful();

        Carbon::setTestNow('2026-12-15 08:20');
        $this->fakeSimrs(null);
        $this->artisan('bpjs:sync')->assertFailed();

        $this->assertSame(1, BpjsSnapshot::count());
        $this->assertFalse(SyncLog::latest('id')->first()->ok);
        $this->actingAs($this->bpjs)->get(route('admin.bpjs.index'))->assertOk()->assertSee('Data belum diperbarui')->assertSee('RM1');
    }

    public function test_admin_updates_tier_with_validation(): void
    {
        $t = BpjsTierSetting::where('kelaspelayanan_id', 4)->first();
        $this->actingAs($this->admin)->put(route('admin.bpjs.tier.update'), ['tier' => [$t->id => ['waspada' => 9000, 'batas' => 8000]]])
            ->assertSessionHasErrors('tier');
        $this->actingAs($this->admin)->put(route('admin.bpjs.tier.update'), ['tier' => [$t->id => ['waspada' => 8000, 'batas' => 9000]]])
            ->assertRedirect(route('admin.bpjs.tier'));
        $this->assertSame(9000.0, $t->fresh()->batas);
        $this->assertSame(9_560_621.0, BpjsTierSetting::where('kelaspelayanan_id', 1)->value('batas') * 1.0);
    }
}
