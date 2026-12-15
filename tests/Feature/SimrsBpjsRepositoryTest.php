<?php

namespace Tests\Feature;

use App\Services\Bpjs\SimrsBpjsRepository;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Query SimrsBpjsRepository dijalankan ke tiruan tabel SIMRS di SQLite (bukan ke simrs_ro sungguhan). */
class SimrsBpjsRepositoryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.simrs_ro' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('simrs_ro');
        $db = DB::connection('simrs_ro');

        $tables = [
            'pasienadmisi_t' => ['pasienadmisi_id', 'pasien_id', 'kelaspelayanan_id', 'ruangan_id', 'pegawai_id', 'bpjs_id', 'is_deleted', 'tgl_pulang', 'status_ranap', 'carabayar_id', 'tgl_admisi'],
            'pendaftaran_t' => ['pendaftaran_id', 'pasienadmisi_id'],
            'pasien_m' => ['pasien_id', 'no_rekam_medik', 'nama_pasien'],
            'kelaspelayanan_m' => ['kelaspelayanan_id', 'kelaspelayanan_nama'],
            'ruangan_m' => ['ruangan_id', 'ruangan_nama'],
            'pegawai_m' => ['pegawai_id', 'nama_pegawai'],
            'bpjs_t' => ['bpjs_id', 'klsrawat'],
            'monitorsetdiagnosa_t' => ['monitorsetdiagnosa_id', 'pasienadmisi_id', 'total', 'is_deleted'],
            'tindakanpelayanan_t' => ['pendaftaran_id', 'daftartindakan_id', 'tarif_tindakan', 'is_deleted'],
            'daftartindakan_m' => ['daftartindakan_id', 'groupinacbg_id'],
            'obatalkespasien_t' => ['pendaftaran_id', 'obatalkes_id', 'hargajual_oa', 'is_deleted'],
            'obatalkes_m' => ['obatalkes_id', 'groupinacbg_id'],
            'groupinacbg_m' => ['groupinacbg_id', 'groupinacbg_nama'],
        ];
        foreach ($tables as $name => $cols) {
            $db->statement('CREATE TABLE '.$name.' ('.implode(', ', $cols).')');
        }

        $admisi = fn ($id, $pulang = null, $carabayar = 6, $status = 1) => ['pasienadmisi_id' => $id, 'pasien_id' => 1, 'kelaspelayanan_id' => 3, 'ruangan_id' => 1,
            'pegawai_id' => 1, 'bpjs_id' => 1, 'is_deleted' => 0, 'tgl_pulang' => $pulang, 'status_ranap' => $status, 'carabayar_id' => $carabayar, 'tgl_admisi' => '2026-12-10 10:00:00'];
        $db->table('pasienadmisi_t')->insert([
            $admisi(10), $admisi(11),
            $admisi(12, '2026-12-14 09:00:00'), // sudah pulang
            $admisi(13, null, 1),               // bukan BPJS
            $admisi(14, null, 6, 453),          // batal periksa
        ]);
        $db->table('pendaftaran_t')->insert([
            ['pendaftaran_id' => 100, 'pasienadmisi_id' => 10], ['pendaftaran_id' => 101, 'pasienadmisi_id' => 11],
            ['pendaftaran_id' => 102, 'pasienadmisi_id' => 12], ['pendaftaran_id' => 103, 'pasienadmisi_id' => 13], ['pendaftaran_id' => 104, 'pasienadmisi_id' => 14],
        ]);
        $db->table('pasien_m')->insert(['pasien_id' => 1, 'no_rekam_medik' => '000123', 'nama_pasien' => 'TN. BUDI SANTOSO']);
        $db->table('kelaspelayanan_m')->insert(['kelaspelayanan_id' => 3, 'kelaspelayanan_nama' => 'KELAS 3']);
        $db->table('ruangan_m')->insert(['ruangan_id' => 1, 'ruangan_nama' => 'Mawar']);
        $db->table('pegawai_m')->insert(['pegawai_id' => 1, 'nama_pegawai' => 'dr. A']);
        $db->table('bpjs_t')->insert(['bpjs_id' => 1, 'klsrawat' => '3']);

        $db->table('monitorsetdiagnosa_t')->insert([
            ['monitorsetdiagnosa_id' => 1, 'pasienadmisi_id' => 10, 'total' => 8000000, 'is_deleted' => 0], // lebih besar tapi lebih lama
            ['monitorsetdiagnosa_id' => 2, 'pasienadmisi_id' => 10, 'total' => 7000000, 'is_deleted' => 0], // terbaru yang valid
            ['monitorsetdiagnosa_id' => 3, 'pasienadmisi_id' => 10, 'total' => 9000000, 'is_deleted' => 1], // dihapus
            ['monitorsetdiagnosa_id' => 4, 'pasienadmisi_id' => 10, 'total' => 0, 'is_deleted' => 0],       // total 0
            ['monitorsetdiagnosa_id' => 5, 'pasienadmisi_id' => 11, 'total' => 6000000, 'is_deleted' => 0], // terbaru
            ['monitorsetdiagnosa_id' => 6, 'pasienadmisi_id' => 12, 'total' => 1000000, 'is_deleted' => 0], // pasien sudah pulang
        ]);
        // Lebih besar tapi lebih lama dari id 5: dengan MAX(total) hasilnya akan salah (9,5 jt).
        $db->table('monitorsetdiagnosa_t')->insert(['monitorsetdiagnosa_id' => 0, 'pasienadmisi_id' => 11, 'total' => 9500000, 'is_deleted' => 0]);

        $db->table('groupinacbg_m')->insert([['groupinacbg_id' => 1, 'groupinacbg_nama' => 'Kamar'], ['groupinacbg_id' => 2, 'groupinacbg_nama' => 'Obat']]);
        $db->table('daftartindakan_m')->insert(['daftartindakan_id' => 1, 'groupinacbg_id' => 1]);
        $db->table('obatalkes_m')->insert(['obatalkes_id' => 1, 'groupinacbg_id' => 2]);
        $db->table('tindakanpelayanan_t')->insert([
            ['pendaftaran_id' => 100, 'daftartindakan_id' => 1, 'tarif_tindakan' => 1000000, 'is_deleted' => 0],
            ['pendaftaran_id' => 100, 'daftartindakan_id' => 1, 'tarif_tindakan' => 500000, 'is_deleted' => 0],
            ['pendaftaran_id' => 100, 'daftartindakan_id' => 1, 'tarif_tindakan' => 9000000, 'is_deleted' => 1],
            ['pendaftaran_id' => 102, 'daftartindakan_id' => 1, 'tarif_tindakan' => 4000000, 'is_deleted' => 0],
        ]);
        $db->table('obatalkespasien_t')->insert(['pendaftaran_id' => 100, 'obatalkes_id' => 1, 'hargajual_oa' => 300000, 'is_deleted' => 0]);
    }

    protected function repo(): SimrsBpjsRepository
    {
        return new class extends SimrsBpjsRepository
        {
            protected function prepare(Connection $db): void {} // SET ... khusus PostgreSQL
        };
    }

    public function test_estimasi_uses_latest_valid_row_per_admission_not_max(): void
    {
        $data = $this->repo()->fetch();

        ksort($data['estimasi']);
        $this->assertSame([10 => 7000000.0, 11 => 6000000.0], $data['estimasi']);
    }

    public function test_only_active_bpjs_inpatients_and_grouped_bill(): void
    {
        $data = $this->repo()->fetch();

        $this->assertEqualsCanonicalizing([100, 101], array_map(fn ($p) => (int) $p['pendaftaran_id'], $data['patients']));
        $items = collect($data['items'])->where('pendaftaran_id', 100)->keyBy('jenis');
        $this->assertSame(1500000.0, $items['tindakan']['jumlah']);
        $this->assertSame('Kamar', $items['tindakan']['kelompok']);
        $this->assertSame(300000.0, $items['obat']['jumlah']);
        $this->assertSame([], collect($data['items'])->where('pendaftaran_id', 102)->all());
    }
}
