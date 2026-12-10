<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Doctor;
use App\Models\Poli;
use Illuminate\Http\Request;

class DoctorController extends Controller
{
    public function index(Request $request)
    {
        $q = Doctor::public()->with(['poli', 'leaves'])->orderBy('name');
        if ($poli = $request->query('clinic')) {
            $q->where('poli_id', $poli);
        }
        if ($term = trim((string) $request->query('q'))) {
            $q->where('name', 'like', "%$term%");
        }

        return view('site.doctors', [
            'doctors' => $q->get(),
            'polis' => Poli::where('active', true)->orderBy('sort')->get(),
        ]);
    }

    public function show(string $slug)
    {
        $doctor = Doctor::public()->with(['poli', 'leaves'])->find((int) $slug);
        abort_unless($doctor, 404);
        if ($slug !== $doctor->slug()) {
            return redirect()->route('doctors.show', $doctor->slug(), 301);
        }
        $others = Doctor::public()->where('poli_id', $doctor->poli_id)->where('id', '!=', $doctor->id)->orderBy('name')->get();

        return view('site.doctor', ['d' => $doctor, 'others' => $others]);
    }

    public function schedule()
    {
        $polis = Poli::where('active', true)->orderBy('sort')
            ->with(['doctors' => fn ($q) => $q->public()->with('leaves')->orderBy('name')])->get()
            ->filter(fn ($p) => $p->doctors->isNotEmpty())
            ->each(fn ($p) => $p->doctors->each->setRelation('poli', $p));

        return view('site.schedule', ['polis' => $polis, 'days' => collect(range(0, 6))->map(fn ($i) => today()->addDays($i))]);
    }
}
