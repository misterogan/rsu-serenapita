@extends('layouts.admin', ['current' => 'bpjs'])
@section('title', 'Setting tier BPJS')
@section('content')
<x-admin-head module="bpjs" title="Setting tier biaya per kelas" desc="Batas sementara RS, dipakai bila estimasi INA-CBG pasien belum ada. Kosongkan bila kelas belum punya batas.">
  <a class="btn sm" href="{{ route('admin.bpjs.index') }}">Kembali ke dasbor</a>
</x-admin-head>

@if($errors->any())<div class="flash err" role="alert">{{ $errors->first() }}</div>@endif
<div class="stk-note">Hijau &lt; waspada · kuning ≥ waspada dan &lt; batas · merah ≥ batas. Perubahan berlaku pada sinkron berikutnya (maks. 5 menit).</div>

<form method="post" action="{{ route('admin.bpjs.tier.update') }}" class="card mg-card">
  @csrf @method('PUT')
  <table class="mg-tbl"><thead><tr><th>ID kelas SIMRS</th><th>Kelas</th><th class="r">Waspada (Rp)</th><th class="r">Batas (Rp)</th></tr></thead><tbody>
  @forelse($tiers as $t)
    <tr><td>{{ $t->kelaspelayanan_id }}</td><td>{{ $t->kelas }}</td>
      <td class="r"><input type="number" min="0" step="1" name="tier[{{ $t->id }}][waspada]" value="{{ old('tier.'.$t->id.'.waspada', $t->waspada !== null ? (int) $t->waspada : '') }}" style="width:150px;text-align:right"></td>
      <td class="r"><input type="number" min="0" step="1" name="tier[{{ $t->id }}][batas]" value="{{ old('tier.'.$t->id.'.batas', $t->batas !== null ? (int) $t->batas : '') }}" style="width:150px;text-align:right"></td></tr>
  @empty
    <tr><td colspan="4" class="mg-empty">Belum ada data tier. Jalankan seeder BpjsTierSettingSeeder.</td></tr>
  @endforelse
  </tbody></table>
  @if($tiers->isNotEmpty())<p style="margin-top:12px"><button class="btn pri">Simpan</button></p>@endif
</form>
@endsection
