<?php

namespace Tests\Feature;

use App\Services\Bpjs\SimrsKunjunganRepository;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Query SimrsKunjunganRepository dijalankan ke tiruan tabel SIMRS di SQLite (bukan ke simrs_ro sungguhan). */
class SimrsKunjunganRepositoryTest extends TestCase
{
    protected const FROM = '2026-11-01 00:00:00';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.simrs_ro' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('simrs_ro');
        $db = DB::connection('simrs_ro');

        $tables = [
            'pendaftaran_t' => ['pendaftaran_id', 'pasien_id', 'tgl_pendaftaran', 'instalasi_id', 'ruangan_id', 'carabayar_id', 'pegawai_id', 'status_periksa', 'pasienadmisi_id', 'is_deleted'],
            'instalasi_m' => ['instalasi_id', 'instalasi_nama'],
            'ruangan_m' => ['ruangan_id', 'ruangan_nama'],
            'carabayar_m' => ['carabayar_id', 'carabayar_nama'],
            'pegawai_m' => ['pegawai_id', 'nama_pegawai'],
            'pasienadmisi_t' => ['pasienadmisi_id', 'tgl_admisi', 'tgl_pulang', 'ruangan_id', 'kelaspelayanan_id', 'pegawai_id', 'bpjs_id', 'is_deleted', 'status_ranap'],
            'kelaspelayanan_m' => ['kelaspelayanan_id', 'kelaspelayanan_nama'],
            'bpjs_t' => ['bpjs_id', 'klsrawat', 'pendaftaran_id', 'is_deleted'],
            'pasienpulang_t' => ['pendaftaran_id', 'carakeluar_id', 'is_meninggal', 'is_deleted'],
            'carakeluar_m' => ['carakeluar_id', 'carakeluar_nama'],
            'pasienmorbiditas_t' => ['pasienmorbiditas_id', 'pendaftaran_id', 'kelompokdiagnosa_id', 'diagnosa_pasien', 'is_deleted'],
            'koreksidiagnosa_t' => ['koreksidiagnosa_id', 'pendaftaran_id', 'pasienadmisi_id', 'kelompokdiagnosa_id', 'diagnosa_id', 'is_deleted'],
            'resumemedisri_t' => ['resumemedisri_id', 'pendaftaran_id', 'pasienadmisi_id', 'diag_utama', 'is_deleted'],
            'diagnosa_m' => ['diagnosa_id', 'diagnosa_kode', 'diagnosa_nama'],
            'tindakanpelayanan_t' => ['pendaftaran_id', 'daftartindakan_id', 'tarif_tindakan', 'qty_tindakan', 'tgl_tindakan', 'is_deleted'],
            'daftartindakan_m' => ['daftartindakan_id', 'daftartindakan_nama', 'groupinacbg_id'],
            'obatalkespasien_t' => ['pendaftaran_id', 'obatalkes_id', 'hargajual_oa', 'qty_oa', 'tglpelayanan', 'is_deleted'],
            'obatalkes_m' => ['obatalkes_id', 'obatalkes_nama', 'groupinacbg_id'],
            'groupinacbg_m' => ['groupinacbg_id', 'groupinacbg_nama'],
            'monitorsetdiagnosa_t' => ['monitorsetdiagnosa_id', 'pasienadmisi_id', 'total', 'is_deleted'],
            'pembayaranpelayanan_t' => ['pembayaranpelayanan_id', 'no_pembayaran', 'tgl_pembayaran', 'pendaftaran_id', 'penjualanresep_id', 'carabayar_id', 'penjamin_id',
                'total_biayatindakan', 'total_biayaoa', 'total_discount', 'total_subsidiasuransi', 'is_deleted'],
            'kamartempattidur_m' => ['kamartempattidur_id', 'is_active', 'is_deleted'],
        ];
        foreach ($tables as $name => $cols) {
            $db->statement('CREATE TABLE '.$name.' ('.implode(', ', $cols).')');
        }

        $p = fn ($id, $tgl, $admisi = null, $x = []) => $x + ['pendaftaran_id' => $id, 'pasien_id' => 500 + $id, 'tgl_pendaftaran' => $tgl, 'instalasi_id' => 1, 'ruangan_id' => 1,
            'carabayar_id' => 6, 'pegawai_id' => 1, 'status_periksa' => 1, 'pasienadmisi_id' => $admisi, 'is_deleted' => 0];
        $db->table('pendaftaran_t')->insert([
            $p(1, '2026-12-01 08:00:00'),
            $p(2, '2026-10-15 08:00:00', 20, ['instalasi_id' => 3]), // sebelum jendela, tapi admisi belum pulang
            $p(3, '2026-10-10 08:00:00'),                              // sebelum jendela
            $p(4, '2026-12-02 08:00:00', null, ['is_deleted' => 1]),  // dihapus
            $p(5, '2026-12-03 08:00:00', 50, ['status_periksa' => 402]), // admisi batal (453)
        ]);
        $db->table('pasienadmisi_t')->insert([
            ['pasienadmisi_id' => 20, 'tgl_admisi' => '2026-10-15 09:00:00', 'tgl_pulang' => null, 'ruangan_id' => 2, 'kelaspelayanan_id' => 1, 'pegawai_id' => 2, 'bpjs_id' => 7, 'is_deleted' => 0, 'status_ranap' => 1],
            ['pasienadmisi_id' => 50, 'tgl_admisi' => '2026-12-03 09:00:00', 'tgl_pulang' => null, 'ruangan_id' => 2, 'kelaspelayanan_id' => 1, 'pegawai_id' => 2, 'bpjs_id' => null, 'is_deleted' => 0, 'status_ranap' => 453],
        ]);
        $db->table('instalasi_m')->insert([['instalasi_id' => 1, 'instalasi_nama' => 'Rawat Jalan'], ['instalasi_id' => 3, 'instalasi_nama' => 'Rawat Inap']]);
        $db->table('ruangan_m')->insert([['ruangan_id' => 1, 'ruangan_nama' => 'Poli Dalam'], ['ruangan_id' => 2, 'ruangan_nama' => 'Mawar']]);
        $db->table('carabayar_m')->insert(['carabayar_id' => 6, 'carabayar_nama' => 'BPJS']);
        $db->table('pegawai_m')->insert([['pegawai_id' => 1, 'nama_pegawai' => 'dr. Poli'], ['pegawai_id' => 2, 'nama_pegawai' => 'dr. DPJP']]);
        $db->table('kelaspelayanan_m')->insert(['kelaspelayanan_id' => 1, 'kelaspelayanan_nama' => 'KELAS 1']);
        $db->table('bpjs_t')->insert([
            ['bpjs_id' => 7, 'klsrawat' => '2', 'pendaftaran_id' => 2, 'is_deleted' => 1], // SEP dihapus
            ['bpjs_id' => 8, 'klsrawat' => '3', 'pendaftaran_id' => 1, 'is_deleted' => 0],
        ]);
        $db->table('carakeluar_m')->insert(['carakeluar_id' => 1, 'carakeluar_nama' => 'Dipulangkan']);
        $db->table('pasienpulang_t')->insert(['pendaftaran_id' => 1, 'carakeluar_id' => 1, 'is_meninggal' => 0, 'is_deleted' => 0]);
        $db->table('diagnosa_m')->insert([
            ['diagnosa_id' => 1, 'diagnosa_kode' => 'A', 'diagnosa_nama' => 'Lama'], ['diagnosa_id' => 2, 'diagnosa_kode' => 'B', 'diagnosa_nama' => 'Terbaru'],
        ]);
        $db->table('groupinacbg_m')->insert(['groupinacbg_id' => 1, 'groupinacbg_nama' => 'Kamar']);
        $db->table('daftartindakan_m')->insert(['daftartindakan_id' => 1, 'daftartindakan_nama' => 'Visite', 'groupinacbg_id' => 1]);
        $db->table('obatalkes_m')->insert(['obatalkes_id' => 1, 'obatalkes_nama' => 'Parasetamol', 'groupinacbg_id' => null]);
        $db->table('tindakanpelayanan_t')->insert([
            ['pendaftaran_id' => 2, 'daftartindakan_id' => 1, 'tarif_tindakan' => 100000, 'qty_tindakan' => 1, 'tgl_tindakan' => '2026-12-01 08:00:00', 'is_deleted' => 0],
            ['pendaftaran_id' => 2, 'daftartindakan_id' => 1, 'tarif_tindakan' => 200000, 'qty_tindakan' => 2, 'tgl_tindakan' => '2026-12-01 15:00:00', 'is_deleted' => 0],
            ['pendaftaran_id' => 2, 'daftartindakan_id' => 1, 'tarif_tindakan' => 900000, 'qty_tindakan' => 9, 'tgl_tindakan' => '2026-12-01 16:00:00', 'is_deleted' => 1],
            ['pendaftaran_id' => 2, 'daftartindakan_id' => 1, 'tarif_tindakan' => 50000, 'qty_tindakan' => 1, 'tgl_tindakan' => '2026-10-20 08:00:00', 'is_deleted' => 0],
            ['pendaftaran_id' => 4, 'daftartindakan_id' => 1, 'tarif_tindakan' => 70000, 'qty_tindakan' => 1, 'tgl_tindakan' => '2026-12-02 08:00:00', 'is_deleted' => 0], // pendaftaran dihapus
        ]);
        $db->table('obatalkespasien_t')->insert(['pendaftaran_id' => 1, 'obatalkes_id' => 1, 'hargajual_oa' => 30000, 'qty_oa' => 10, 'tglpelayanan' => '2026-12-01 09:00:00', 'is_deleted' => 0]);
        $db->table('monitorsetdiagnosa_t')->insert([
            ['monitorsetdiagnosa_id' => 1, 'pasienadmisi_id' => 20, 'total' => 9000000, 'is_deleted' => 0],
            ['monitorsetdiagnosa_id' => 2, 'pasienadmisi_id' => 20, 'total' => 8000000, 'is_deleted' => 0],
        ]);
        $db->table('kamartempattidur_m')->insert([
            ['kamartempattidur_id' => 1, 'is_active' => 1, 'is_deleted' => 0],
            ['kamartempattidur_id' => 2, 'is_active' => 0, 'is_deleted' => 0],
            ['kamartempattidur_id' => 3, 'is_active' => 1, 'is_deleted' => 1],
        ]);
    }

    protected function repo(): SimrsKunjunganRepository
    {
        return new class extends SimrsKunjunganRepository
        {
            protected function prepare(Connection $db): void {} // SET ... khusus PostgreSQL
        };
    }

    public function test_window_rows_and_joined_details(): void
    {
        $d = $this->repo()->fetchKunjungan(self::FROM);

        $rows = collect($d['rows'])->keyBy(fn ($r) => (int) $r['pendaftaran_id']);
        $this->assertEqualsCanonicalizing([1, 2, 5], $rows->keys()->all());
        $this->assertSame('Poli Dalam', $rows[1]['ruangan_daftar_nama']);
        $this->assertSame('BPJS', $rows[1]['carabayar_nama']);
        $this->assertSame('Mawar', $rows[2]['ruangan_ranap_nama']);
        $this->assertSame('dr. DPJP', $rows[2]['dpjp_nama']);
        $this->assertSame('2', (string) $rows[2]['hak_kelas']);
        $this->assertNull($rows[5]['pasienadmisi_id']);                 // admisi status_ranap 453 diabaikan

        $this->assertSame(501, (int) $rows[1]['pasien_id']);
        $this->assertSame([], $d['diag']);                              // ketiga sumber kosong
        $this->assertSame([1 => true], $d['sep']);
        $this->assertSame('Dipulangkan', $d['pulang'][1]['carakeluar_nama']);
        $this->assertSame([20 => 8000000.0], $d['estimasi']);           // baris terbaru, bukan MAX
        $tindakan = collect($d['items'])->where('pendaftaran_id', 2)->where('jenis', 'tindakan')->first();
        $this->assertSame(350000.0, $tindakan['jumlah']);               // semua tindakan pasien dalam jendela, kecuali yang dihapus
    }

    protected function insert(string $table, array $x): void
    {
        DB::connection('simrs_ro')->table($table)->insert($x + ['pendaftaran_id' => null, 'is_deleted' => 0]
            + ($table === 'pasienmorbiditas_t' ? [] : ['pasienadmisi_id' => null]) + ($table === 'resumemedisri_t' ? [] : ['kelompokdiagnosa_id' => 2]));
    }

    public function test_diagnosa_priority_koreksi_resume_morbiditas(): void
    {
        $diag = fn () => $this->repo()->fetchKunjungan(self::FROM)['diag'];
        $set = fn (?string $kode, ?string $nama, string $sumber) => ['kode' => $kode, 'nama' => $nama, 'sumber' => $sumber];

        // c. morbiditas: hanya kelompok 2 yang tidak dihapus; array dan kunci "text"
        $this->insert('pasienmorbiditas_t', ['pasienmorbiditas_id' => 1, 'pendaftaran_id' => 1, 'diagnosa_pasien' => '{"text":"Demam tanpa sebab"}']);
        $this->insert('pasienmorbiditas_t', ['pasienmorbiditas_id' => 2, 'pendaftaran_id' => 1, 'kelompokdiagnosa_id' => 3, 'diagnosa_pasien' => '{"kode":"X1","nama":"Sekunder"}']);
        $this->insert('pasienmorbiditas_t', ['pasienmorbiditas_id' => 3, 'pendaftaran_id' => 1, 'diagnosa_pasien' => '{"kode":"X2","nama":"Dihapus"}', 'is_deleted' => 1]);
        $this->insert('pasienmorbiditas_t', ['pasienmorbiditas_id' => 4, 'pendaftaran_id' => 2, 'diagnosa_pasien' => '[{"kode":"M1","nama":"Morbiditas"}]']);
        $this->assertEquals([1 => $set(null, 'Demam tanpa sebab', 'morbiditas'), 2 => $set('M1', 'Morbiditas', 'morbiditas')], $diag());

        // b. resume medis: khusus rawat inap, cocok lewat admisi; array dipakai elemen pertama; yang kosong dilewati
        $this->insert('resumemedisri_t', ['resumemedisri_id' => 1, 'pasienadmisi_id' => 20, 'diag_utama' => '[{"kode":"R1","nama":"Resume"},{"kode":"R2","nama":"Kedua"}]']);
        $this->insert('resumemedisri_t', ['resumemedisri_id' => 2, 'pasienadmisi_id' => 20, 'diag_utama' => '[]']);
        $this->insert('resumemedisri_t', ['resumemedisri_id' => 3, 'pendaftaran_id' => 1, 'diag_utama' => '{"kode":"R9","nama":"Bukan rawat inap"}']);
        $d = $diag();
        $this->assertEquals($set('R1', 'Resume', 'resume'), $d[2]);
        $this->assertSame('morbiditas', $d[1]['sumber']);

        // a. koreksi: id terbesar, cocok lewat pendaftaran atau admisi
        $this->insert('koreksidiagnosa_t', ['koreksidiagnosa_id' => 1, 'pendaftaran_id' => 2, 'diagnosa_id' => 1]);
        $this->insert('koreksidiagnosa_t', ['koreksidiagnosa_id' => 2, 'pasienadmisi_id' => 20, 'diagnosa_id' => 2]);
        $this->insert('koreksidiagnosa_t', ['koreksidiagnosa_id' => 3, 'pendaftaran_id' => 2, 'diagnosa_id' => 1, 'kelompokdiagnosa_id' => 3]);
        $this->insert('koreksidiagnosa_t', ['koreksidiagnosa_id' => 4, 'pendaftaran_id' => 2, 'diagnosa_id' => 1, 'is_deleted' => 1]);
        $this->assertEquals($set('B', 'Terbaru', 'koreksi'), $diag()[2]);
    }

    public function test_diagnosa_json_object_array_and_invalid(): void
    {
        $parse = SimrsKunjunganRepository::diagnosaJson(...);
        $this->assertSame(['kode' => 'J18', 'nama' => 'Pneumonia'], $parse('{"kode":" J18 ","nama":"Pneumonia"}'));
        $this->assertSame(['kode' => 'J18', 'nama' => 'Pneumonia'], $parse('[{"kode":"J18","nama":"Pneumonia"},{"kode":"I10","nama":"Hipertensi"}]'));
        $this->assertSame(['kode' => null, 'nama' => 'Batuk'], $parse('{"text":"Batuk"}', true));
        $this->assertSame(['kode' => 'J18', 'nama' => null], $parse('{"kode":"J18","text":"Batuk"}', true));
        $this->assertNull($parse('{"text":"Batuk"}'));
        foreach (['', '[]', '{}', 'null', 'bukan json', '{"kode":"","nama":""}', null] as $x) {
            $this->assertNull($parse($x, true));
        }
    }

    public function test_pembayaran_skips_deleted_and_sets_instalasi_akhir(): void
    {
        $b = fn (int $id, ?int $pid, array $x = []) => $x + ['pembayaranpelayanan_id' => $id, 'no_pembayaran' => 'B'.$id, 'tgl_pembayaran' => '2026-12-01 08:00:00',
            'pendaftaran_id' => $pid, 'penjualanresep_id' => null, 'carabayar_id' => 6, 'penjamin_id' => 1, 'total_biayatindakan' => 100000, 'total_biayaoa' => null,
            'total_discount' => 0, 'total_subsidiasuransi' => 100000, 'is_deleted' => 0];
        DB::connection('simrs_ro')->table('pembayaranpelayanan_t')->insert([
            $b(1, 1), $b(2, 2), $b(3, null, ['penjualanresep_id' => 9]),
            $b(4, 1, ['is_deleted' => 1]),                                 // batal
            $b(5, 1, ['tgl_pembayaran' => '2026-10-31 23:59:59']),        // sebelum jendela
        ]);
        $rows = collect($this->repo()->fetchPembayaran(self::FROM))->keyBy('pembayaranpelayanan_id');

        $this->assertEqualsCanonicalizing([1, 2, 3], $rows->keys()->all());
        $this->assertSame([1, 'Rawat Jalan'], [$rows[1]['instalasi_akhir_id'], $rows[1]['instalasi_akhir']]);
        $this->assertSame([3, 'Rawat Inap'], [$rows[2]['instalasi_akhir_id'], $rows[2]['instalasi_akhir']]);
        $this->assertSame([null, 'Farmasi'], [$rows[3]['instalasi_akhir_id'], $rows[3]['instalasi_akhir']]);
        $this->assertSame(['BPJS', 0.0, 9], [$rows[1]['carabayar_nama'], $rows[1]['total_biayaoa'], $rows[3]['penjualanresep_id']]);
    }

    public function test_item_harian_grouped_per_day_and_beds(): void
    {
        $items = collect($this->repo()->fetchItemHarian(self::FROM))->keyBy(fn ($i) => $i['jenis'].'|'.$i['tanggal']);

        $this->assertEqualsCanonicalizing(['tindakan|2026-12-01', 'obat|2026-12-01'], $items->keys()->all());
        $this->assertSame(3.0, $items['tindakan|2026-12-01']['qty']);
        $this->assertSame(300000.0, $items['tindakan|2026-12-01']['nilai']);
        $this->assertSame('Kamar', $items['tindakan|2026-12-01']['groupinacbg_nama']);
        $this->assertSame(3, $items['tindakan|2026-12-01']['instalasi_id']);
        $this->assertSame('Parasetamol', $items['obat|2026-12-01']['item_nama']);
        $this->assertSame(1, $this->repo()->tempatTidur());
    }
}
