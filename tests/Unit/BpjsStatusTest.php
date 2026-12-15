<?php

namespace Tests\Unit;

use App\Services\Bpjs\BpjsStatus;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

class BpjsStatusTest extends TestCase
{
    public function test_inacbg_estimate_has_priority(): void
    {
        $this->assertSame('hijau', BpjsStatus::evaluate(7_400, 10_000, 1, 2)['status']);
        $this->assertSame('kuning', BpjsStatus::evaluate(7_500, 10_000, null, null)['status']);
        $this->assertSame('kuning', BpjsStatus::evaluate(9_999, 10_000, null, null)['status']);
        $r = BpjsStatus::evaluate(10_000, 10_000, null, null);
        $this->assertSame(['pembanding' => 'inacbg', 'persen' => 100.0, 'status' => 'merah'], $r);
    }

    public function test_tier_thresholds(): void
    {
        $this->assertSame('hijau', BpjsStatus::evaluate(5_473_527, null, 5_473_528, 9_560_621)['status']);
        $this->assertSame('kuning', BpjsStatus::evaluate(5_473_528, null, 5_473_528, 9_560_621)['status']);
        $this->assertSame('kuning', BpjsStatus::evaluate(9_560_620, null, 5_473_528, 9_560_621)['status']);
        $r = BpjsStatus::evaluate(9_560_621, 0, 5_473_528, 9_560_621);
        $this->assertSame('tier', $r['pembanding']);
        $this->assertSame('merah', $r['status']);
    }

    public function test_no_basis_is_grey(): void
    {
        $this->assertSame(['pembanding' => null, 'persen' => null, 'status' => 'abu'], BpjsStatus::evaluate(50_000_000, null, null, null));
    }

    public function test_initials_and_length_of_stay(): void
    {
        $this->assertSame('B.S.', BpjsStatus::initials('TN. Budi Santoso'));
        $this->assertSame('S.', BpjsStatus::initials('NY SITI'));
        $this->assertSame('-', BpjsStatus::initials(null));

        $now = Carbon::parse('2026-12-15 08:00');
        $this->assertSame(30, BpjsStatus::lamaRawat(Carbon::parse('2026-11-15 23:00'), $now));
        $this->assertFalse(BpjsStatus::perluCek(30));
        $this->assertTrue(BpjsStatus::perluCek(31));
    }
}
