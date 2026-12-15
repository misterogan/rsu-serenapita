@extends('layouts.admin', ['current' => 'bpjs'])
@use('App\Support\Fmt', 'F')
@use('App\Models\BpjsSnapshot', 'S')
@section('title', 'Detail pasien BPJS')
@section('content')
<x-admin-head module="bpjs" :title="'Pasien '.$s->inisial.' · RM '.$s->no_rm">
  <a class="btn sm" href="{{ route('admin.bpjs.index') }}">Kembali</a>
</x-admin-head>

@include('admin.bpjs._fresh')
<p class="mg-note">Data per {{ $syncedAt ? $syncedAt->translatedFormat('d M Y H:i') : '-' }}.
  @if($s->pembanding === 'tier')<b>Batas = tier sementara RS, bukan tarif INA-CBG.</b>@endif</p>

<div class="mg-kpis">
  <div class="mg-kpi"><small>Status</small><b><span class="badge {{ S::BADGES[$s->status] ?? 'b-grey' }}">{{ S::STATUSES[$s->status] ?? $s->status }}</span></b>
    <span>{{ $s->persen !== null ? F::n($s->persen, 1).'% dari batas' : 'belum ada batas' }}</span></div>
  <div class="mg-kpi"><small>Tagihan berjalan</small><b>{{ F::rp($s->total) }}</b><span>Tindakan {{ F::rp($s->tagihan_tindakan) }} · Obat/alkes {{ F::rp($s->tagihan_obat) }}</span></div>
  <div class="mg-kpi"><small>{{ $s->pembanding === 'inacbg' ? 'Estimasi INA-CBG' : 'Batas tier' }}</small><b>{{ $s->batas ? F::rp($s->batas) : '-' }}</b><span>Waspada {{ $s->waspada ? F::rp($s->waspada) : '-' }}</span></div>
  <div class="mg-kpi"><small>Lama rawat</small><b>{{ $s->lama_rawat }} hari</b><span>@if($s->perlu_cek)<span class="badge b-amber">perlu dicek</span>@else sejak {{ $s->tgl_admisi?->translatedFormat('d M Y') }}@endif</span></div>
</div>

<div class="mg-grid">
  <div class="card mg-card">
    <div class="mg-h"><h2>Rincian per kelompok INA-CBG</h2></div>
    <p class="mg-note">{{ $s->ruangan }} · {{ $s->kelas }}@if($s->hak_kelas) (hak kelas {{ $s->hak_kelas }})@endif · DPJP {{ $s->dpjp ?? '-' }}</p>
    <table class="mg-tbl"><thead><tr><th>Kelompok</th><th class="r">Tindakan</th><th class="r">Obat/alkes</th><th class="r">Total</th></tr></thead><tbody>
    @forelse($s->rincian ?? [] as $r)
      <tr><td>{{ $r['kelompok'] }}</td><td class="r">{{ F::rp($r['tindakan']) }}</td><td class="r">{{ F::rp($r['obat']) }}</td><td class="r"><b>{{ F::rp($r['total']) }}</b></td></tr>
    @empty
      <tr><td colspan="4" class="mg-empty">Belum ada tindakan atau obat.</td></tr>
    @endforelse
    </tbody></table>
  </div>

  <div class="card mg-card">
    <div class="mg-h"><h2>Kenaikan tagihan per jam</h2></div>
    @php
      $pts = $hourly->values();
      $W = 600; $H = 220; $pad = 34;
      $max = max([$pts->max('total') ?? 0, $s->batas ?? 0, 1]);
      $n = max($pts->count() - 1, 1);
      $x = fn ($i) => $pad + ($W - 2 * $pad) * $i / $n;
      $y = fn ($v) => $H - $pad - ($H - 2 * $pad) * $v / $max;
      $line = $pts->map(fn ($p, $i) => round($x($i), 1).','.round($y($p->total), 1))->implode(' ');
    @endphp
    @if($pts->count() < 2)
      <p class="mg-empty">Riwayat belum cukup untuk grafik (tercatat {{ $pts->count() }} jam).</p>
    @else
      <svg viewBox="0 0 {{ $W }} {{ $H }}" width="100%" role="img" aria-label="Grafik tagihan per jam">
        <line x1="{{ $pad }}" y1="{{ $H - $pad }}" x2="{{ $W - $pad }}" y2="{{ $H - $pad }}" stroke="var(--line)"/>
        @if($s->batas)
          <line x1="{{ $pad }}" x2="{{ $W - $pad }}" y1="{{ $y($s->batas) }}" y2="{{ $y($s->batas) }}" stroke="var(--red)" stroke-dasharray="5 4"/>
          <text x="{{ $W - $pad }}" y="{{ $y($s->batas) - 4 }}" text-anchor="end" font-size="11" fill="var(--red)">Batas {{ F::rp($s->batas) }}</text>
        @endif
        @if($s->waspada)
          <line x1="{{ $pad }}" x2="{{ $W - $pad }}" y1="{{ $y($s->waspada) }}" y2="{{ $y($s->waspada) }}" stroke="var(--amber)" stroke-dasharray="5 4"/>
        @endif
        <polyline points="{{ $line }}" fill="none" stroke="var(--sky)" stroke-width="2"/>
        <text x="{{ $pad }}" y="{{ $H - 10 }}" font-size="11" fill="var(--muted)">{{ $pts->first()->jam->translatedFormat('d M H:i') }}</text>
        <text x="{{ $W - $pad }}" y="{{ $H - 10 }}" text-anchor="end" font-size="11" fill="var(--muted)">{{ $pts->last()->jam->translatedFormat('d M H:i') }}</text>
      </svg>
    @endif
  </div>
</div>
@endsection
