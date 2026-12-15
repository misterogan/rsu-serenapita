<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\BpjsTierSetting;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;

/** Setting tier biaya sementara RS per kelas. Hanya Administrator; role Dashboard BPJS hanya bisa melihat dasbor. */
class BpjsTierController extends Controller
{
    public static function isAdmin(?User $user): bool
    {
        return $user?->role?->name === Role::ADMIN;
    }

    public function edit(Request $request)
    {
        abort_unless(self::isAdmin($request->user()), 403);

        return view('admin.bpjs.tier', ['tiers' => BpjsTierSetting::orderBy('kelaspelayanan_id')->get()]);
    }

    public function update(Request $request)
    {
        abort_unless(self::isAdmin($request->user()), 403);
        $data = $request->validate([
            'tier' => 'required|array',
            'tier.*.waspada' => 'nullable|numeric|min:0|max:999999999999',
            'tier.*.batas' => 'nullable|numeric|min:0|max:999999999999',
        ]);
        $tiers = BpjsTierSetting::whereIn('id', array_keys($data['tier']))->get();
        foreach ($tiers as $t) {
            $in = $data['tier'][$t->id];
            $w = isset($in['waspada']) && $in['waspada'] !== '' ? (float) $in['waspada'] : null;
            $b = isset($in['batas']) && $in['batas'] !== '' ? (float) $in['batas'] : null;
            if ($w !== null && $b !== null && $b < $w) {
                return back()->withInput()->withErrors(['tier' => 'Batas '.$t->kelas.' tidak boleh lebih kecil dari nilai waspada.']);
            }
        }
        foreach ($tiers as $t) {
            $in = $data['tier'][$t->id];
            $t->update([
                'waspada' => isset($in['waspada']) && $in['waspada'] !== '' ? $in['waspada'] : null,
                'batas' => isset($in['batas']) && $in['batas'] !== '' ? $in['batas'] : null,
            ]);
        }
        ActivityLog::record('Memperbarui tier biaya BPJS per kelas');

        return redirect()->route('admin.bpjs.tier')->with('ok', 'Tier disimpan. Status pasien ikut berubah pada sinkron berikutnya (maks. 5 menit).');
    }
}
