<?php

namespace Tests\Feature;

use App\Console\Commands\SimrsSyncKunjunganCommand;
use App\Models\Role;
use App\Models\Setting;
use App\Models\SimrsItemHarian;
use App\Models\SimrsKunjungan;
use App\Models\SimrsPembayaran;
use App\Models\SyncLog;
use App\Models\User;
use App\Services\Bpjs\PelayananReport;
use App\Services\Bpjs\SimrsKunjunganRepository;
use Database\Seeders\BpjsTierSettingSeeder;
use Database\Seeders\DashboardBpjsRoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/** Dasbor Pelayanan hanya membaca tabel lokal; SIMRS diganti repository tiruan, tidak ada koneksi ke simrs_ro. */
class PelayananDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $bpjs;
    protected User $other;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-15 10:00:00');
        $this->seed([DashboardBpjsRoleSeeder::class, BpjsTierSettingSeeder::class]);
        $mk = fn (string $email, Role $role) => User::create(['name' => $email, 'email' => $email, 'password' => 'rahasia-12345',
            'role_id' => $role->id, 'is_active' => true, 'must_change_password' => false]);
        $this->admin = $mk('admin-pl@test.id', Role::firstOrCreate(['name' => Role::ADMIN], ['permissions' => []]));
        $this->bpjs = $mk('bpjs-pl@test.id', Role::where('name', DashboardBpjsRoleSeeder::NAME)->firstOrFail());
        $this->other = $mk('humas-pl@test.id', Role::create(['name' => 'Staf uji pelayanan', 'permissions' => ['dashboard']]));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function visit(int $id, string $tgl, array $x = []): void
    {
        SimrsKunjungan::create($x + [
            'pendaftaran_id' => $id, 'tgl_pendaftaran' => $tgl, 'instalasi_id' => 1, 'instalasi_nama' => 'Rawat Jalan',
            'ruangan_daftar_id' => 11, 'ruangan_daftar_nama' => 'Poli Dalam', 'carabayar_id' => 6, 'carabayar_nama' => 'BPJS',
            'dokter_id' => 71, 'dokter_nama' => 'dr. Poli', 'total' => 100000, 'synced_at' => '2026-12-15 09:55:00',
        ]);
    }

    protected function ranap(int $id, string $tgl, int $admisi, ?string $pulang, array $x = []): void
    {
        $this->visit($id, $tgl, $x + [
            'instalasi_id' => 3, 'instalasi_nama' => 'Rawat Inap', 'pasienadmisi_id' => $admisi, 'tgl_admisi' => $tgl, 'tgl_pulang' => $pulang,
            'ruangan_ranap_id' => 21, 'ruangan_ranap_nama' => 'Mawar', 'kelas_ranap_id' => 3, 'kelas_ranap_nama' => 'KELAS 3',
            'dpjp_id' => 81, 'dpjp_nama' => 'dr. DPJP', 'ada_sep' => true, 'diag_kode' => 'A09', 'diag_nama' => 'Diare',
        ]);
    }

    /** Data tiruan Desember 2026 (hari ini 15 Des) + pembanding November. */
    protected function seedVisits(): void
    {
        $this->visit(1, '2026-12-02 08:00:00');
        $this->visit(2, '2026-12-03 08:00:00', ['is_batal' => true]);
        $this->ranap(3, '2026-12-05 08:00:00', 30, '2026-12-08 10:00:00', ['instalasi_id' => 2, 'instalasi_nama' => 'IGD', 'lama_rawat_hari' => 3, 'total' => 5000000,
            'status_tier' => 'kuning', 'rincian' => [['kelompok' => 'Kamar', 'total' => 3000000], ['kelompok' => 'Obat', 'total' => 2000000]]]);
        $this->ranap(4, '2026-12-10 09:00:00', 40, '2026-12-10 17:00:00', ['lama_rawat_hari' => 1, 'total' => 1000000, 'is_meninggal' => true,
            'status_tier' => 'hijau', 'ada_sep' => false, 'diag_kode' => null, 'diag_nama' => null, 'naik_kelas' => true, 'kelas_ranap_id' => 1, 'hak_kelas' => '2']);
        $this->ranap(5, '2026-11-28 10:00:00', 50, null, ['total' => 2500000]);
        $this->visit(6, '2026-12-04 08:00:00', ['carabayar_id' => 5, 'carabayar_nama' => 'Umum']);
        $this->visit(7, '2026-11-20 08:00:00');
        Setting::put(SimrsSyncKunjunganCommand::BED_SETTING, 10);
    }

    protected function report(array $q = []): PelayananReport
    {
        return PelayananReport::fromRequest(Request::create('/', 'GET', $q));
    }

    public function test_access_403_and_200(): void
    {
        $this->get(route('admin.bpjs.pelayanan'))->assertRedirect();
        $this->actingAs($this->other)->get(route('admin.bpjs.pelayanan'))->assertForbidden();
        $this->actingAs($this->other)->get(route('admin.bpjs.pelayanan.tab', 'ringkasan'))->assertForbidden();
        $this->actingAs($this->other)->get(route('admin.bpjs.pelayanan.export', 'pulang'))->assertForbidden();
        $this->actingAs($this->bpjs)->get(route('admin.bpjs.pelayanan'))->assertOk()->assertSee('Ringkasan Pasien')->assertSee('Ringkasan Obat');
        $this->actingAs($this->admin)->get(route('admin.bpjs.pelayanan'))->assertOk()->assertSee('Setting tier');
        $this->actingAs($this->bpjs)->get(route('admin.bpjs.pelayanan.tab', 'tidakada'))->assertNotFound();
        $this->actingAs($this->bpjs)->get('/admin')->assertRedirect(url('admin/bpjs'));
    }

    public function test_menu_hanya_dua_tab_dan_tab_tersembunyi_tetap_ada_routenya(): void
    {
        $html = $this->actingAs($this->bpjs)->get(route('admin.bpjs.pelayanan'))->assertOk()->getContent();
        $this->assertSame(2, substr_count($html, 'data-tab="'));
        $this->assertStringContainsString('data-tab="pasien"', $html);
        $this->assertStringContainsString('data-tab="stok"', $html);
        foreach (['ringkasan', 'pulang', 'biaya', 'rajal', 'tier', 'klaim'] as $tab) {
            $this->assertStringNotContainsString('data-tab="'.$tab.'"', $html);
            $this->assertStringNotContainsString('tab/'.$tab, $html);
            $this->actingAs($this->bpjs)->get(route('admin.bpjs.pelayanan.tab', $tab))->assertOk();   // kode dan route tidak dihapus
        }
    }

    public function test_ringkasan_pasien_donut_cara_bayar_sama_dengan_total_kunjungan(): void
    {
        $this->seedVisits();
        $this->visit(8, '2026-12-12 09:00:00', ['instalasi_id' => 2, 'instalasi_nama' => 'IGD', 'carabayar_id' => 9, 'carabayar_nama' => 'Asuransi', 'status_periksa' => '433']);
        $r = PelayananReport::fromRequest(Request::create('/', 'GET'), null, 'semua');
        $d = $r->ringkasanPasien();

        $this->assertSame(5, $d['kpi']['kunjungan']);                                   // 1, 3, 4, 6, 8 (2 batal, 5 & 7 November)
        $this->assertSame([3, 1, 1], $d['charts']['carabayar']['datasets'][0]['data']); // BPJS, UMUM, Lainnya
        $this->assertSame($d['kpi']['kunjungan'], array_sum($d['charts']['carabayar']['datasets'][0]['data']));
        $this->assertSame($d['kpi']['kunjungan'], array_sum($d['charts']['jenis']['datasets'][0]['data']));
        $this->assertSame(['rj' => 2, 'igd' => 2, 'lainnya' => 1, 'daftar_ri' => 1, 'masuk' => 2, 'rujuk_ri' => 1],
            array_intersect_key($d['kpi'], array_flip(['rj', 'igd', 'lainnya', 'daftar_ri', 'masuk', 'rujuk_ri'])));
        $this->assertSame('5', $d['charts']['carabayar']['center']['value']);
        $this->assertStringStartsWith('BPJS — 3 (60%)', $d['charts']['carabayar']['labels'][0]);
        $this->assertSame(['BPJS', 'UMUM', 'Lainnya'], array_column($d['charts']['harian']['datasets'], 'label'));
        $this->assertSame(0, $d['prev']['kunjungan']);                                  // 1–15 Nov: kunjungan 7 (20 Nov) di luar

        $tab = fn (array $q = []) => $this->actingAs($this->bpjs)->get(route('admin.bpjs.pelayanan.tab', ['pasien'] + $q))->assertOk();
        $tab()->assertSee('Penjamin Semua')->assertSee('Diagnosa utama pasien pulang rawat inap')->assertSee('tagihan ≥ tier atas')
            ->assertSee('di antara tier bawah–atas')->assertSee('vs periode sebelumnya')->assertDontSee('Bulan ini</b>', false);
        $tab(['periode' => 'hari'])->assertSee('vs kemarin')->assertSee('Bulan ini</b>', false);
        $tab(['penjamin' => 'bpjs'])->assertSee('Penjamin BPJS');
    }

    public function test_mode_monitor_tanpa_sidebar_dan_periode_hari_ini(): void
    {
        $this->actingAs($this->bpjs)->get(route('admin.bpjs.pelayanan'))->assertOk()
            ->assertSee('id="side"', false)->assertSee('Mode monitor')->assertSee('data-filter', false);
        $mon = $this->actingAs($this->bpjs)->get(route('admin.bpjs.pelayanan', ['monitor' => 1]))->assertOk()
            ->assertDontSee('id="side"', false)->assertDontSee('class="top"', false)->assertDontSee('data-filter', false)
            ->assertSee('class="monitor"', false)->assertSee('data-monitor', false)->assertSee('Keluar mode monitor');
        $this->assertStringContainsString('tab/pasien?periode=hari', $mon->getContent());
        $bulan = $this->actingAs($this->bpjs)->get(route('admin.bpjs.pelayanan', ['monitor' => 1, 'periode' => 'bulan']))->assertOk()->getContent();
        $this->assertStringContainsString('tab/pasien?periode=bulan', $bulan);
    }

    public function test_kpi_masuk_pulang_sensus_alos(): void
    {
        $this->seedVisits();
        $r = $this->report();
        $this->assertSame('2026-12-01', $r->from->toDateString());
        $this->assertSame('2026-12-31', $r->to->toDateString());
        $this->assertSame('2026-11-01', $r->prevFrom->toDateString());   // month-to-date: 1–15 Nov
        $this->assertSame('2026-11-15', $r->prevTo->toDateString());

        $k = $r->kpis($r->from, $r->to);
        $this->assertSame(3, $k['kunjungan']);   // 1, 3, 4 (batal, Umum, November tidak dihitung)
        $this->assertSame(2, $k['masuk']);
        $this->assertSame(2, $k['pulang']);
        $this->assertSame(2.0, $k['alos']);
        $this->assertSame(6000000.0, $k['tagihan']);
        $this->assertEquals(3000000, $k['rata']);
        $this->assertSame(1, $k['meninggal']);
        $this->assertSame(1, $r->nowInpatient());

        $c = $r->census();
        $this->assertSame(1, $c['2026-12-01']);   // hanya admisi 50
        $this->assertSame(2, $c['2026-12-05']);
        $this->assertSame(2, $c['2026-12-07']);
        $this->assertSame(1, $c['2026-12-08']);   // pulang 8 Des tidak dihitung di hari pulang
        $this->assertSame(2, $c['2026-12-10']);   // masuk & pulang di hari yang sama = 1 hari
        $this->assertSame(1, $c['2026-12-15']);
        $this->assertArrayNotHasKey('2026-12-16', $c); // setelah hari ini tidak ikut
        $this->assertSame(12.7, $k['bor']);       // 19 hari rawat / (10 TT x 15 hari)

        $this->assertSame(0, $r->kpis($r->prevFrom, $r->prevTo)['kunjungan']); // 5 (28 Nov) dan 7 (20 Nov) di luar 1–15 Nov
        $nov = $this->report(['periode' => 'bulanlalu']);
        $prev = $nov->kpis($nov->from, $nov->to);
        $this->assertSame(2, $prev['kunjungan']); // 5 dan 7
        $this->assertSame(1, $prev['masuk']);
        $this->assertNull($this->report(['ruangan' => 21])->kpis($r->from, $r->to)['bor']);
    }

    public function test_mid_month_caps_bor_charts_and_census_at_today(): void
    {
        $this->seedVisits();
        $this->ranap(8, '2026-11-01 08:00:00', 80, '2026-11-04 08:00:00', ['lama_rawat_hari' => 3]); // 3 hari rawat di 1–3 Nov
        $r = $this->report();   // Bulan ini, hari ini 15 Des
        $this->assertSame('2026-12-15', $r->periodEnd()->toDateString());
        $this->assertCount(15, $r->days());
        $this->assertSame('2026-12-15', last($r->days()));
        $this->assertCount(15, $r->census());

        $s = $r->ringkasan();
        foreach (['kunjungan', 'masukPulang', 'sensus'] as $chart) {
            $this->assertCount(15, $s['charts'][$chart]['labels'], $chart);
            foreach ($s['charts'][$chart]['datasets'] as $ds) {
                $this->assertCount(15, $ds['data'], $chart);
            }
        }
        $this->assertNotContains(null, $s['charts']['sensus']['datasets'][0]['data']);
        $this->assertSame(12.7, $s['kpi']['bor']);    // 19 hari rawat / (10 TT x 15 hari), bukan x 31
        $this->assertSame(2.0, $s['prev']['bor']);    // 1–15 Nov: 3 hari rawat / (10 TT x 15 hari)

        // Rentang 10–20 Des dipotong di 15 Des (6 hari); pembanding 6 hari sebelumnya
        $x = $this->report(['periode' => 'rentang', 'dari' => '2026-12-10', 'sampai' => '2026-12-20']);
        $this->assertSame('2026-12-15', $x->periodEnd()->toDateString());
        $this->assertSame(['2026-12-04', '2026-12-09'], [$x->prevFrom->toDateString(), $x->prevTo->toDateString()]);
        $this->assertCount(6, $x->days());
        $this->assertCount(6, $x->ringkasan()['charts']['sensus']['labels']);
        $this->assertSame(11.7, $x->ringkasan()['kpi']['bor']);   // 7 hari rawat / (10 TT x 6 hari)

        // Periode yang sudah lewat tidak berubah
        $nov = $this->report(['periode' => 'bulanlalu']);
        $this->assertSame('2026-11-30', $nov->periodEnd()->toDateString());
        $this->assertCount(30, $nov->days());
    }

    public function test_filter_penjamin_and_periode(): void
    {
        $this->seedVisits();
        $count = fn (array $q) => $this->report($q)->visits()->count();
        $this->assertSame(4, $count(['penjamin' => 'semua']));
        $this->assertSame(1, $count(['penjamin' => 'umum']));
        $this->assertSame(3, $count(['penjamin' => 'xx']));                 // tidak dikenal => BPJS
        $this->assertSame(2, $count(['periode' => 'bulanlalu']));
        $this->assertSame(0, $count(['periode' => 'hari']));
        $this->assertSame(1, $count(['periode' => 'rentang', 'dari' => '2026-12-05', 'sampai' => '2026-12-08']));
        $this->assertSame(1, $this->report(['periode' => 'rentang', 'dari' => '2026-12-05', 'sampai' => '2026-12-08'])->discharged()->count());
        $this->assertSame(1, $count(['instalasi' => 2]));
        $this->assertSame(2, $count(['ruangan' => 21]));
        $this->assertSame(['periode' => 'rentang', 'penjamin' => 'umum', 'dari' => '2026-12-05', 'sampai' => '2026-12-08'],
            $this->report(['periode' => 'rentang', 'penjamin' => 'umum', 'dari' => '2026-12-05', 'sampai' => '2026-12-08'])->query());
    }

    public function test_pulang_union_counts_each_registration_once(): void
    {
        $pulang = ['status_periksa' => '4'];
        $this->visit(1, '2026-12-02 08:00:00', $pulang + ['pasien_hash' => 'a']);
        $this->visit(2, '2026-12-09 08:00:00', $pulang + ['pasien_hash' => 'a']);                         // pasien sama, kunjungan kedua
        $this->visit(3, '2026-12-09 09:00:00', ['status_periksa' => '1', 'pasien_hash' => 'b']);          // belum pulang
        $this->visit(4, '2026-11-20 08:00:00', $pulang + ['pasien_hash' => 'b']);                         // di luar periode
        $this->visit(9, '2026-12-03 08:00:00', $pulang + ['pasien_hash' => 'e', 'carabayar_id' => 5]);    // Umum
        $igd = ['instalasi_id' => 2, 'instalasi_nama' => 'IGD'];
        $this->ranap(5, '2026-12-05 08:00:00', 30, '2026-12-08 10:00:00', $pulang + $igd + ['pasien_hash' => 'c']); // masuk kedua kelompok
        $this->ranap(6, '2026-11-28 08:00:00', 40, '2026-12-01 10:00:00', $pulang + ['pasien_hash' => 'd']);        // hanya rawat inap
        $this->ranap(7, '2026-12-10 08:00:00', 50, null, ['pasien_hash' => 'f']);

        $k = $this->report()->ringkasan()['kpi'];
        $this->assertSame([3, 2], [$k['pulangRj'], $k['pulangRjPasien']]);
        $this->assertSame([2, 2], [$k['pulang'], $k['pulangPasien']]);
        $this->assertSame([4, 3], [$k['pulangTotal'], $k['pulangTotalPasien']]);   // 1, 2, 5, 6; bukan 3 + 2
        $this->assertSame([5, 4], [$k['kunjungan'], $k['kunjunganPasien']]);
        $this->assertSame([1, 1], [$k['dirawat'], $k['dirawatPasien']]);

        $p = $this->report()->pulang();
        $this->assertSame(4, $p['kpi']['pulangTotal']);
        $this->assertSame(['Rawat Jalan', 'IGD', 'Rawat Inap'], $p['charts']['instalasi']['labels']);
        $this->assertSame([2, 1, 1], $p['charts']['instalasi']['datasets'][0]['data']);
        $this->assertSame(2, $p['total']);                                          // daftar tetap rawat inap
        $this->assertSame(5, $this->report(['penjamin' => 'semua'])->dischargedAll()->count());

        foreach (['ringkasan', 'pulang'] as $tab) {
            $this->actingAs($this->bpjs)->get(route('admin.bpjs.pelayanan.tab', $tab))->assertOk()
                ->assertSeeInOrder(['Total kunjungan pulang', '<b>4</b>', 'dari 3 pasien'], false)
                ->assertSee('RJ/IGD sesuai laporan kunjungan SIMRS; rawat inap dari data admisi');
        }
    }

    public function test_one_patient_two_visits_and_hash_not_synced_yet(): void
    {
        $this->visit(1, '2026-12-02 08:00:00', ['pasien_hash' => 'a', 'total' => 100000]);
        $this->visit(2, '2026-12-09 08:00:00', ['pasien_hash' => 'a', 'total' => 300000]);
        $r = $this->report()->rajal();
        $this->assertSame([2, 1], [$r['rj'], $r['rjPasien']]);
        $this->assertSame([0, 0], [$r['igd'], $r['igdPasien']]);
        $this->assertSame(200000.0, $r['median']);                                  // tagihan tetap per kunjungan
        $this->actingAs($this->bpjs)->get(route('admin.bpjs.pelayanan.tab', 'rajal'))->assertSee('dari 1 pasien');

        SimrsKunjungan::query()->update(['pasien_hash' => null]);
        $this->assertNull($this->report()->rajal()['rjPasien']);
        $this->actingAs($this->bpjs)->get(route('admin.bpjs.pelayanan.tab', 'rajal'))->assertOk()->assertSee('Kunjungan rawat jalan');
    }

    public function test_top_diagnoses_grouped_by_code_and_missing_code_in_one_row(): void
    {
        $add = fn (int $id, ?string $kode, ?string $nama) => $this->ranap($id, '2026-12-05 08:00:00', $id, '2026-12-08 10:00:00', ['diag_kode' => $kode, 'diag_nama' => $nama]);
        $add(1, 'A09', 'Diare');
        $add(2, 'A09', 'Diare akut');
        $add(3, null, 'Demam');
        $add(4, null, 'Batuk');
        $add(5, null, null);
        $top = $this->report()->topDiagnoses();
        $this->assertSame([['A09', 2], [null, 2]], array_map(fn ($d) => [$d['kode'], $d['jumlah']], $top));
        $this->assertSame('Tanpa kode ICD (2)', $top[1]['nama']);
        $this->assertSame([5], array_column($this->report()->klaim()['tanpaDiagnosa'], 'pendaftaran_id'));   // hanya yang ketiga sumbernya kosong
        $this->actingAs($this->bpjs)->get(route('admin.bpjs.pelayanan.tab', 'pulang'))->assertOk()->assertSee('Tanpa kode ICD (2)');
    }

    public function test_tabs_render_from_local_tables_without_simrs_queries(): void
    {
        $this->seedVisits();
        SimrsItemHarian::create(['tanggal' => '2026-12-05', 'carabayar_id' => 6, 'instalasi_id' => 2, 'jenis' => 'tindakan', 'item_id' => 1,
            'item_nama' => 'Visite dokter', 'qty' => 2, 'nilai' => 300000]);
        config(['database.connections.simrs_ro.host' => '203.0.113.1']);
        $connections = [];
        DB::listen(function ($q) use (&$connections) {
            $connections[] = $q->connectionName;
        });

        $this->actingAs($this->bpjs)->get(route('admin.bpjs.pelayanan'))->assertOk()->assertSee('Data per 09:55 · diperbarui tiap 15 menit')->assertDontSee('belum diperbarui lebih dari');
        $tab = fn (string $t, array $q = []) => $this->actingAs($this->bpjs)->get(route('admin.bpjs.pelayanan.tab', [$t] + $q))->assertOk();
        $tab('ringkasan')->assertSee('Masuk rawat inap')->assertSee('12,7%');
        $tab('pulang')->assertSee('A09')->assertSee('Mawar')->assertSee('Rp 5.000.000');
        $tab('biaya')->assertSee('Kamar')->assertSee('Visite dokter');
        $tab('rajal')->assertSee('Poli Dalam');
        $tab('klaim')->assertSee('Tanpa SEP')->assertSee('KELAS 3 / hak 2');
        $tab('tier')->assertSee('Buka halaman penuh');
        $tab('ringkasan', ['periode' => 'rentang', 'dari' => '2026-01-01', 'sampai' => '2026-01-31'])->assertSee('Tidak ada data untuk filter ini');

        $this->assertNotContains('simrs_ro', $connections);
    }

    public function test_csv_export(): void
    {
        $this->seedVisits();
        $res = $this->actingAs($this->bpjs)->get(route('admin.bpjs.pelayanan.export', 'pulang'));
        $res->assertOk();
        $csv = $res->streamedContent();
        $this->assertStringContainsString('"ID pendaftaran";"Tanggal pulang"', $csv);
        $this->assertStringContainsString('5000000', $csv);
        $this->assertStringNotContainsString('dr. Poli', $csv);
        $klaim = $this->actingAs($this->bpjs)->get(route('admin.bpjs.pelayanan.export', 'klaim'))->streamedContent();
        $this->assertStringContainsString('"Tanpa SEP";4', $klaim);
        $this->actingAs($this->bpjs)->get(route('admin.bpjs.pelayanan.export', 'lain'))->assertNotFound();
    }

    public function test_freshness_uses_max_synced_at_and_warns_after_30_minutes(): void
    {
        $this->visit(1, '2026-12-02 08:00:00', ['synced_at' => '2026-12-15 09:00:00']);
        cache()->forever(SimrsSyncKunjunganCommand::CACHE_KEY, '2026-12-15T09:59:00+07:00'); // pelengkap, kalah dari tabel
        $f = PelayananReport::freshness();
        $this->assertSame('2026-12-15 09:00:00', $f['syncedAt']->toDateTimeString());
        $this->assertTrue($f['stale']);
        $this->actingAs($this->bpjs)->get(route('admin.bpjs.pelayanan'))->assertOk()->assertSee('Data per 09:00 · belum diperbarui lebih dari 30 menit')->assertSee('pl-fresh warn', false);
    }

    public function test_comparison_hidden_when_previous_period_before_data_since(): void
    {
        $this->seedVisits();
        $this->assertSame('2026-11-01', PelayananReport::DATA_SINCE);
        $rentang = fn (string $a, string $b) => ['periode' => 'rentang', 'dari' => $a, 'sampai' => $b];
        $prev = fn (PelayananReport $r) => $r->prevFrom->toDateString().'..'.$r->prevTo->toDateString();

        // Bulan ini (1–15 Des): pembanding 1–15 Nov, sudah dalam data.
        $this->assertTrue($this->report()->hasComparison());
        // Bulan lalu (Nov): pembanding Oktober penuh, sebelum go-live.
        $nov = $this->report(['periode' => 'bulanlalu']);
        $this->assertSame('2026-10-01..2026-10-31', $prev($nov));
        $this->assertFalse($nov->hasComparison());
        $this->assertFalse($this->report($rentang('2026-11-01', '2026-11-01'))->hasComparison()); // pembanding 31 Okt
        $this->assertTrue($this->report($rentang('2026-11-02', '2026-11-02'))->hasComparison());  // pembanding tepat 1 Nov
        $this->assertFalse($this->report($rentang('2026-11-01', '2026-11-20'))->hasComparison()); // sebagian sebelum 1 Nov
        $this->assertSame('2026-12-02..2026-12-08', $prev($this->report(['periode' => '7hari'])));
        $this->assertSame('2026-12-14..2026-12-14', $prev($this->report(['periode' => 'hari'])));

        // Month-to-date dipotong di akhir bulan pembanding: 31 Mar vs 1–28 Feb; bulan lalu Maret vs Februari penuh.
        $mar = fn (array $q) => PelayananReport::fromRequest(Request::create('/', 'GET', $q), Carbon::parse('2027-03-31'));
        $this->assertSame('2027-02-01..2027-02-28', $prev($mar([])));
        $this->assertSame('2027-01-01..2027-01-31', $prev($mar(['periode' => 'bulanlalu'])));

        $page = fn (array $q = []) => $this->actingAs($this->bpjs)->get(route('admin.bpjs.pelayanan', $q))->assertOk();
        $tab = fn (array $q = []) => $this->actingAs($this->bpjs)->get(route('admin.bpjs.pelayanan.tab', ['ringkasan'] + $q))->assertOk();

        $page()->assertSee('Periode 1–15 Des 2026 · dibanding 1–15 Nov 2026')->assertDontSee('pembanding belum tersedia');
        $q = ['periode' => 'bulanlalu'];
        $page($q)->assertSee('Periode 1–30 Nov 2026 · pembanding belum tersedia (data SIMRS mulai 1 Nov 2026)')->assertDontSee('dibanding');
        $tab($q)->assertSee('pembanding belum tersedia')->assertDontSee('vs periode sebelumnya')->assertDontSee('▲')->assertDontSee('▼');

        $q = $rentang('2026-12-05', '2026-12-08');
        $page($q)->assertSee('Periode 5–8 Des 2026 · dibanding 1–4 Des 2026')->assertDontSee('pembanding belum tersedia');
        $tab($q)->assertSee('vs periode sebelumnya')->assertDontSee('pembanding belum tersedia');
        $this->assertSame('28 Okt – 3 Nov 2026', PelayananReport::rangeLabel(Carbon::parse('2026-10-28'), Carbon::parse('2026-11-03')));
    }

    // ---------------------------------------------------------------- tagihan kasir

    protected function bayarRow(int $id, ?int $pid, string $tgl, array $x = []): array
    {
        return $x + ['pembayaranpelayanan_id' => $id, 'no_pembayaran' => 'B'.$id, 'tgl_pembayaran' => $tgl, 'pendaftaran_id' => $pid, 'penjualanresep_id' => null,
            'carabayar_id' => 6, 'carabayar_nama' => 'BPJS', 'penjamin_id' => 1, 'total_biayatindakan' => 100000.0, 'total_biayaoa' => 50000.0, 'total_discount' => 10000.0,
            'total_subsidiasuransi' => 140000.0, 'instalasi_akhir_id' => $pid ? 1 : null, 'instalasi_akhir' => $pid ? 'Rawat Jalan' : 'Farmasi'];
    }

    public function test_tagihan_kasir_counts_values_and_filters(): void
    {
        $umum = ['carabayar_id' => 5, 'carabayar_nama' => 'Umum', 'total_subsidiasuransi' => 0];
        SimrsPembayaran::insert([
            $this->bayarRow(1, 10, '2026-11-05 08:00:00'),
            $this->bayarRow(2, 10, '2026-11-06 08:00:00'),                    // pendaftaran sama: tetap 1 transaksi
            $this->bayarRow(3, 11, '2026-11-30 23:59:59', ['instalasi_akhir_id' => 3, 'instalasi_akhir' => 'Rawat Inap']),
            $this->bayarRow(4, null, '2026-11-07 08:00:00', $umum),           // tanpa pendaftaran: dihitung per pembayaran
            $this->bayarRow(5, null, '2026-11-08 08:00:00', $umum),
            $this->bayarRow(6, 12, '2026-12-01 00:00:00'),                    // 1 Des: bukan November
        ]);
        $nov = ['periode' => 'bulanlalu'];
        $k = fn (array $q) => $this->report($q)->kasirKpis();

        $this->assertSame(['transaksi' => 4, 'pembayaran' => 5, 'nilai' => 700000.0, 'dijamin' => 420000.0], $k($nov + ['penjamin' => 'semua']));
        $this->assertSame(['transaksi' => 2, 'pembayaran' => 3, 'nilai' => 420000.0, 'dijamin' => 420000.0], $k($nov));
        $this->assertSame(2, $k($nov + ['penjamin' => 'umum'])['transaksi']);
        $this->assertSame(1, $k($nov + ['penjamin' => 'semua', 'instalasi' => 3])['transaksi']);
        $this->assertSame(1, $k([])['transaksi']);
        $this->assertSame(['transaksi' => 0, 'pembayaran' => 0, 'nilai' => 0.0, 'dijamin' => 0.0], $k(['periode' => 'hari']));

        $c = $this->report($nov + ['penjamin' => 'semua'])->ringkasan()['charts'];
        $this->assertSame(['BPJS (2 transaksi)', 'Umum (2 transaksi)'], $c['kasirCarabayar']['labels']);
        $this->assertEquals([420000, 280000], $c['kasirCarabayar']['datasets'][0]['data']);
        $this->assertEqualsCanonicalizing(['Rawat Jalan (1 transaksi)', 'Farmasi (2 transaksi)', 'Rawat Inap (1 transaksi)'], $c['kasirInstalasi']['labels']);

        $this->actingAs($this->bpjs)->get(route('admin.bpjs.pelayanan.tab', ['ringkasan'] + $nov))->assertOk()
            ->assertSeeInOrder(['Tagihan kasir', 'dari 3 nomor pembayaran', 'Nilai tagihan', 'Dijamin penjamin', 'diskon per item umum belum termasuk', 'Pelayanan', 'Kunjungan'])
            ->assertDontSee('Data kasir belum tersinkron');
    }

    public function test_belum_ada_pembayaran_kasir_list(): void
    {
        $this->seedVisits();
        $klaim = fn (array $q = []) => $this->actingAs($this->bpjs)->get(route('admin.bpjs.pelayanan.tab', ['klaim'] + $q))->assertOk();
        $klaim()->assertSee('Data kasir belum tersinkron');

        $this->visit(8, '2026-12-06 08:00:00', ['status_periksa' => '4']);
        SimrsPembayaran::insert($this->bayarRow(1, 3, '2026-12-08 11:00:00'));
        $rows = collect($this->report()->belumBayar())->keyBy('pendaftaran_id');
        // 2 batal, 3 sudah bayar, 5 masih dirawat, 6 Umum, 7 November
        $this->assertSame([1, 8, 4], $rows->keys()->all());
        $this->assertSame(['pendaftaran_id' => 4, 'instalasi' => 'Rawat Inap', 'ruangan' => 'Mawar', 'carabayar' => 'BPJS', 'tanggal' => '2026-12-10 17:00:00', 'status' => 'Pulang', 'total' => 1000000.0], $rows[4]);
        $this->assertSame(['Belum pulang', 'Pulang'], [$rows[1]['status'], $rows[8]['status']]);

        $klaim()->assertSee('Belum ada pembayaran kasir (3)')->assertSee('Rp 1.000.000');
        $csv = $this->actingAs($this->bpjs)->get(route('admin.bpjs.pelayanan.export', 'belumbayar'))->assertOk()->streamedContent();
        $this->assertStringContainsString('4;"Rawat Inap";Mawar;BPJS', $csv);
        $this->assertStringContainsString('Penjamin: BPJS', $csv);

        // mengikuti filter penjamin; daftar klaim lain tetap BPJS
        $ids = fn (string $p) => array_column($this->report(['penjamin' => $p])->belumBayar(), 'pendaftaran_id');
        $this->assertSame([6], $ids('umum'));
        $this->assertEqualsCanonicalizing([1, 4, 6, 8], $ids('semua'));
        $klaim(['penjamin' => 'umum'])->assertSee('Belum ada pembayaran kasir (1)')->assertSee('Cara bayar')->assertSee('<td>Umum</td>', false);
        $klaim(['penjamin' => 'semua'])->assertSee('Belum ada pembayaran kasir (4)');
        $this->ranap(20, '2026-12-02 08:00:00', 920, '2026-12-05 10:00:00', ['carabayar_id' => 5, 'carabayar_nama' => 'Umum', 'ada_sep' => false]);
        foreach (['tanpaDiagnosa', 'tanpaSep', 'naikKelas', 'lama'] as $key) {
            $this->assertSame($this->report()->klaim()[$key], $this->report(['penjamin' => 'umum'])->klaim()[$key]);
            $this->assertNotContains(20, array_column($this->report(['penjamin' => 'semua'])->klaim()[$key], 'pendaftaran_id'));
        }
        $csv = $this->get(route('admin.bpjs.pelayanan.export', ['belumbayar', 'penjamin' => 'umum']))->assertOk()->streamedContent();
        $this->assertStringContainsString('Penjamin: Umum', $csv);
        $this->assertStringContainsString('"Cara bayar"', $csv);
        $this->assertStringNotContainsString(';BPJS;', $csv);
    }

    public function test_sync_pembayaran_removes_cancelled_inside_the_window_only(): void
    {
        $empty = ['rows' => [], 'items' => [], 'estimasi' => [], 'pulang' => [], 'sep' => [], 'diag' => []];
        SimrsPembayaran::insert([
            $this->bayarRow(1, 10, '2026-10-20 08:00:00'),                    // di luar jendela: tetap
            $this->bayarRow(2, 10, '2026-12-01 08:00:00'),                    // jadi is_deleted di SIMRS: tidak terbaca lagi
            $this->bayarRow(3, 11, '2026-12-02 08:00:00'),
        ]);
        $this->fakeRepo($empty, [], 12, [$this->bayarRow(3, 11, '2026-12-02 08:00:00', ['total_discount' => 0.0]), $this->bayarRow(4, null, '2026-12-03 08:00:00')]);
        $this->artisan('simrs:sync-kunjungan')->assertSuccessful();

        $this->assertEqualsCanonicalizing([1, 3, 4], SimrsPembayaran::pluck('pembayaranpelayanan_id')->all());
        $this->assertSame(0.0, SimrsPembayaran::where('pembayaranpelayanan_id', 3)->first()->total_discount);
    }

    // ---------------------------------------------------------------- sync

    protected function fakeRepo(?array $kunjungan, array $items = [], ?int $beds = 12, array $bayar = []): void
    {
        $this->app->instance(SimrsKunjunganRepository::class, new class($kunjungan, $items, $beds, $bayar) extends SimrsKunjunganRepository
        {
            public ?string $from = null;

            public function __construct(private ?array $k, private array $i, private ?int $b, private array $p) {}

            public function configured(): bool
            {
                return true;
            }

            public function fetchKunjungan(string $from): array
            {
                $this->from = $from;

                return $this->k ?? throw new RuntimeException('koneksi ditolak');
            }

            public function fetchItemHarian(string $from): array
            {
                return array_values(array_filter($this->i, fn ($it) => $it['tanggal'] >= substr($from, 0, 10)));
            }

            public function fetchPembayaran(string $from): array
            {
                return array_values(array_filter($this->p, fn ($b) => $b['tgl_pembayaran'] >= $from));
            }

            public function tempatTidur(): ?int
            {
                return $this->b;
            }
        });
    }

    protected function simrsRow(int $pid, array $x = []): array
    {
        return $x + ['pendaftaran_id' => $pid, 'pasien_id' => 77, 'tgl_pendaftaran' => '2026-12-10 08:00:00', 'instalasi_id' => 3, 'instalasi_nama' => 'Rawat Inap',
            'ruangan_daftar_id' => 1, 'ruangan_daftar_nama' => 'IGD', 'carabayar_id' => 6, 'carabayar_nama' => 'BPJS', 'dokter_id' => 1, 'dokter_nama' => 'dr. A',
            'status_periksa' => 1, 'pasienadmisi_id' => 900, 'tgl_admisi' => '2026-12-10 09:00:00', 'tgl_pulang' => '2026-12-12 07:00:00',
            'ruangan_ranap_id' => 2, 'ruangan_ranap_nama' => 'Mawar', 'kelas_ranap_id' => 1, 'kelas_ranap_nama' => 'KELAS 1', 'dpjp_id' => 3,
            'dpjp_nama' => 'dr. B', 'hak_kelas' => '3'];
    }

    public function test_sync_builds_rows_and_only_touches_the_window(): void
    {
        $this->visit(100, '2026-10-01 08:00:00');                       // di luar jendela: tetap
        $this->visit(101, '2026-12-01 08:00:00');                       // di dalam jendela, hilang dari SIMRS: dihapus
        SimrsItemHarian::create(['tanggal' => '2026-10-05', 'carabayar_id' => 6, 'instalasi_id' => 1, 'jenis' => 'obat', 'item_id' => 9, 'qty' => 1, 'nilai' => 1]);
        SimrsItemHarian::create(['tanggal' => '2026-12-01', 'carabayar_id' => 6, 'instalasi_id' => 1, 'jenis' => 'obat', 'item_id' => 9, 'qty' => 1, 'nilai' => 1]);

        $this->fakeRepo([
            'rows' => [$this->simrsRow(200), $this->simrsRow(201, ['status_periksa' => 402, 'pasienadmisi_id' => null, 'carabayar_id' => 5])],
            'items' => [['pendaftaran_id' => 200, 'jenis' => 'tindakan', 'kelompok' => 'Kamar', 'jumlah' => 6000000.0],
                ['pendaftaran_id' => 200, 'jenis' => 'obat', 'kelompok' => null, 'jumlah' => 1500000.0]],
            'estimasi' => [900 => 10000000.0],
            'pulang' => [200 => ['carakeluar_nama' => 'Dipulangkan', 'is_meninggal' => false]],
            'sep' => [200 => true],
            'diag' => [200 => ['kode' => 'J18', 'nama' => 'Pneumonia', 'sumber' => 'resume']],
        ], [['tanggal' => '2026-12-11', 'carabayar_id' => 6, 'instalasi_id' => 3, 'jenis' => 'tindakan', 'item_id' => 5, 'item_nama' => 'Visite',
            'groupinacbg_nama' => 'Kamar', 'qty' => 2.0, 'nilai' => 200000.0]]);

        $this->artisan('simrs:sync-kunjungan')->assertSuccessful();
        $this->assertSame('2026-11-01 00:00:00', app(SimrsKunjunganRepository::class)->from);

        $this->assertEqualsCanonicalizing([100, 200, 201], SimrsKunjungan::pluck('pendaftaran_id')->all());
        $k = SimrsKunjungan::where('pendaftaran_id', 200)->first();
        $this->assertSame(7500000.0, $k->total);
        $this->assertSame(2, $k->lama_rawat_hari);
        $this->assertTrue($k->naik_kelas);                              // kelas 1, hak 3
        $this->assertTrue($k->ada_sep);
        $this->assertSame('J18', $k->diag_kode);
        $this->assertSame('resume', $k->diag_sumber);
        $this->assertSame('1', $k->status_periksa);
        $this->assertSame(hash('sha256', '77'.config('app.key')), $k->pasien_hash);
        $this->assertArrayNotHasKey('pasien_hash', $k->toArray());
        $this->assertSame('kuning', $k->status_tier);                   // 75% dari estimasi INA-CBG
        $this->assertSame(75.0, $k->persen_batas);
        $this->assertSame('Tanpa kelompok', $k->rincian[1]['kelompok']);
        $batal = SimrsKunjungan::where('pendaftaran_id', 201)->first();
        $this->assertTrue($batal->is_batal);
        $this->assertNull($batal->status_tier);

        $this->assertEqualsCanonicalizing(['2026-10-05', '2026-12-11'], SimrsItemHarian::pluck('tanggal')->map->toDateString()->all());
        $this->assertSame(12, Setting::get(SimrsSyncKunjunganCommand::BED_SETTING));

        Carbon::setTestNow('2027-02-10 10:00:00');
        $this->artisan('simrs:sync-kunjungan')->assertSuccessful();
        $this->assertSame('2027-01-01 00:00:00', app(SimrsKunjunganRepository::class)->from);
        $this->artisan('simrs:sync-kunjungan --full')->assertSuccessful();
        $this->assertSame('2026-11-01 00:00:00', app(SimrsKunjunganRepository::class)->from);
    }

    public function test_failed_sync_keeps_local_data(): void
    {
        $this->visit(101, '2026-12-01 08:00:00');
        SimrsItemHarian::create(['tanggal' => '2026-12-01', 'carabayar_id' => 6, 'instalasi_id' => 1, 'jenis' => 'obat', 'item_id' => 9, 'qty' => 1, 'nilai' => 1]);
        $this->fakeRepo(null);

        $this->artisan('simrs:sync-kunjungan')->assertFailed();
        $this->assertSame(1, SimrsKunjungan::count());
        $this->assertSame(1, SimrsItemHarian::count());
        $this->assertFalse(SyncLog::latest('id')->first()->ok);
    }
}
