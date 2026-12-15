@extends('layouts.admin', ['current' => 'bpjs'])
@use('App\Support\Fmt', 'F')
@use('App\Models\BpjsSnapshot', 'S')
@section('title', 'Dasbor BPJS')
@section('content')
<x-admin-head module="bpjs" desc="Tagihan berjalan pasien BPJS rawat inap yang masih dirawat dibanding batas biaya per kelas.">
  @if($isAdmin)<a class="btn sm" href="{{ route('admin.bpjs.tier') }}">Setting tier</a>@endif
</x-admin-head>

@include('admin.bpjs._fresh')
<p class="mg-note">Data per {{ $syncedAt ? $syncedAt->translatedFormat('d M Y H:i') : '-' }} · halaman dimuat ulang otomatis tiap 2 menit.
  @if($usesTier)<br><b>Batas = tier sementara RS, bukan tarif INA-CBG.</b>@endif</p>

<div class="mg-kpis">
  @foreach(S::STATUSES as $k => $label)
    <a class="mg-kpi" style="border-top-color:var(--{{ ['merah' => 'red', 'kuning' => 'amber', 'hijau' => 'green', 'abu' => 'muted'][$k] }})" href="{{ route('admin.bpjs.index', ['status' => $k]) }}">
      <small>{{ $label }}</small><b>{{ $counts[$k] ?? 0 }}</b><span>{{ ['merah' => 'Melewati batas', 'kuning' => 'Waspada', 'hijau' => 'Aman', 'abu' => 'Belum ada batas'][$k] }}</span>
    </a>
  @endforeach
  <div class="mg-kpi"><small>Total pasien</small><b>{{ $jumlah }}</b><span>BPJS rawat inap aktif</span></div>
</div>

<div class="card mg-card">
  <div class="mg-h"><h2>Ringkasan per ruangan</h2></div>
  <table class="mg-tbl"><thead><tr><th>Ruangan</th><th class="r">Pasien</th><th class="r">Merah</th><th class="r">Kuning</th><th class="r">Hijau</th><th class="r">Abu-abu</th><th class="r">Total tagihan</th></tr></thead><tbody>
  @forelse($wards as $w)
    <tr><td><a href="{{ route('admin.bpjs.index', ['ruangan' => $w['ruangan']]) }}">{{ $w['ruangan'] }}</a></td><td class="r">{{ $w['jumlah'] }}</td>
      <td class="r">{{ $w['merah'] ?: '' }}</td><td class="r">{{ $w['kuning'] ?: '' }}</td><td class="r">{{ $w['hijau'] ?: '' }}</td><td class="r">{{ $w['abu'] ?: '' }}</td>
      <td class="r">{{ F::rp($w['total']) }}</td></tr>
  @empty
    <tr><td colspan="7" class="mg-empty">Belum ada data snapshot.</td></tr>
  @endforelse
  </tbody></table>
</div>

<div class="card mg-card">
  <div class="mg-h"><h2>Pasien ({{ $rows->count() }})</h2></div>
  <form method="get" class="mg-custom" style="margin-bottom:12px;display:flex;gap:8px;flex-wrap:wrap;align-items:center">
    <select name="ruangan"><option value="">Semua ruangan</option>@foreach($ruangans as $r)<option @selected($f['ruangan'] === $r)>{{ $r }}</option>@endforeach</select>
    <select name="kelas"><option value="">Semua kelas</option>@foreach($kelases as $k)<option @selected($f['kelas'] === $k)>{{ $k }}</option>@endforeach</select>
    <select name="status"><option value="">Semua status</option>@foreach(S::STATUSES as $k => $label)<option value="{{ $k }}" @selected($f['status'] === $k)>{{ $label }}</option>@endforeach</select>
    <button class="btn sm pri">Terapkan</button>
    @if(array_filter($f))<a class="btn sm" href="{{ route('admin.bpjs.index') }}">Reset</a>@endif
  </form>
  <div style="overflow-x:auto">
  <table class="mg-tbl"><thead><tr>
    <th>Status</th><th>No. RM</th><th>Pasien</th><th>Ruangan</th><th>Kelas / hak</th><th>DPJP</th><th>Admisi</th><th class="r">Hari</th>
    <th class="r">Tagihan</th><th class="r">Batas</th><th class="r">%</th>
  </tr></thead><tbody>
  @forelse($rows as $s)
    <tr>
      <td><span class="badge {{ S::BADGES[$s->status] ?? 'b-grey' }}">{{ S::STATUSES[$s->status] ?? $s->status }}</span></td>
      <td><a href="{{ route('admin.bpjs.show', $s->pendaftaran_id) }}">{{ $s->no_rm }}</a></td>
      <td>{{ $s->inisial }}</td><td>{{ $s->ruangan }}</td>
      <td>{{ $s->kelas }}@if($s->hak_kelas) <small class="mg-note">/ hak {{ $s->hak_kelas }}</small>@endif</td>
      <td>{{ $s->dpjp }}</td><td>{{ $s->tgl_admisi?->translatedFormat('d M Y') }}</td>
      <td class="r">{{ $s->lama_rawat }}@if($s->perlu_cek) <span class="badge b-amber" title="Lama rawat lebih dari 30 hari">perlu dicek</span>@endif</td>
      <td class="r">{{ F::rp($s->total) }}</td>
      <td class="r">@if($s->batas){{ F::rp($s->batas) }}<br><small class="mg-note">{{ $s->pembanding === 'inacbg' ? 'estimasi INA-CBG' : 'tier RS' }}</small>@else<small class="mg-note">belum ada batas</small>@endif</td>
      <td class="r"><b>{{ $s->persen !== null ? F::n($s->persen, 1).'%' : '-' }}</b></td>
    </tr>
  @empty
    <tr><td colspan="11" class="mg-empty">Tidak ada pasien yang cocok.</td></tr>
  @endforelse
  </tbody></table>
  </div>
</div>
@endsection

@push('scripts')
<script>setTimeout(function () { location.reload(); }, 120000);</script>
@endpush
