<?php

namespace Tests\Unit;

use App\Services\Bpjs\StokStatus;
use Tests\TestCase;

class StokStatusTest extends TestCase
{
    public function test_status_per_ambang(): void
    {
        // pakai 30 per 30 hari = 1 per hari, jadi stok = sisa hari
        foreach ([[0, 'habis'], [-2, 'habis'], [1, 'kritis'], [6.99, 'kritis'], [7, 'waspada'], [13.99, 'waspada'], [14, 'aman'], [500, 'aman']] as [$stok, $status]) {
            $this->assertSame($status, StokStatus::evaluate($stok, 30)['status'], "stok $stok");
        }
        config(['serenapita.stok.kritis_hari' => 3]);
        $this->assertSame('waspada', StokStatus::evaluate(5, 30)['status']);
    }

    public function test_prioritas_di_bawah_minimal(): void
    {
        $this->assertSame('minimal', StokStatus::evaluate(50, 30, 60)['status']);      // 50 hari, tapi < minimal
        $this->assertSame('minimal', StokStatus::evaluate(3, 30, 60)['status']);       // minimal didahulukan dari kritis
        $this->assertSame('habis', StokStatus::evaluate(0, 30, 60)['status']);         // habis didahulukan dari minimal
        $this->assertSame('minimal', StokStatus::evaluate(0, 0, 5)['status']);         // tanpa pemakaian tetap di bawah minimal
        $this->assertSame('aman', StokStatus::evaluate(60, 30, 60)['status']);         // sama dengan minimal = tidak di bawah
        $this->assertSame(50.0, StokStatus::evaluate(50, 30, 60)['sisa_hari']);
    }

    public function test_tanpa_pemakaian(): void
    {
        $this->assertSame(['per_hari' => 0.0, 'sisa_hari' => null, 'status' => 'diam'], StokStatus::evaluate(10, 0));
        $this->assertSame('diam', StokStatus::evaluate(0, 0)['status']);
        $this->assertSame('diam', StokStatus::evaluate(-1, 0)['status']);
    }

    public function test_saran_jumlah(): void
    {
        $this->assertSame(20, StokStatus::saran(1.0, 10));
        $this->assertSame(0, StokStatus::saran(1.0, 30));
        $this->assertSame(0, StokStatus::saran(1.0, 99));
        $this->assertSame(1, StokStatus::saran(0.0333, 0));   // dibulatkan ke atas
        $this->assertSame(0, StokStatus::saran(0, 0));
        $this->assertSame(10, StokStatus::saran(1.0, 50, 60));                         // minimal 60 > kebutuhan 30
    }

    public function test_mutasi_bila_gudang_cukup_untuk_ambang_kritis(): void
    {
        $this->assertSame('bisa mutasi', StokStatus::tindakan(9, 'kritis', 2.0, 14));     // 2 × 7
        $this->assertSame('perlu pengadaan', StokStatus::tindakan(9, 'kritis', 2.0, 13.9));
        $this->assertSame('bisa mutasi', StokStatus::tindakan(9, 'habis', 2.0, 100));
        $this->assertNull(StokStatus::tindakan(9, 'waspada', 2.0, 100));
        $this->assertNull(StokStatus::tindakan(14, 'kritis', 2.0, 100));                  // bukan Farmasi Central
        $this->assertSame('perlu pengadaan', StokStatus::tindakan(9, 'minimal', 0.0, 0));   // gudang kosong
        $this->assertSame('bisa mutasi', StokStatus::tindakan(9, 'minimal', 0.0, 10, 10));
        $this->assertSame('perlu pengadaan', StokStatus::tindakan(9, 'minimal', 1.0, 9, 10)); // kurang dari kekurangan minimal
        config(['serenapita.stok.kritis_hari' => 10]);
        $this->assertSame('perlu pengadaan', StokStatus::tindakan(9, 'kritis', 2.0, 14));
    }
}
