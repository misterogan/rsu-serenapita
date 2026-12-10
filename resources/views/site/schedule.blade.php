@extends('layouts.site')
@section('title', 'Jadwal Dokter di '.($site['seo']['city'] ?: 'Sidikalang'))
@section('breadcrumb', 'Jadwal dokter')
@section('description', 'Jadwal praktik dokter umum dan spesialis di '.$site['profile']['name'].', '.$site['seo']['city'].', Kabupaten Dairi. Cek jam praktik hari ini dan buat janji online.')
@section('content')
<div class="page-head"><div class="wrap"><div class="crumb"><a href="{{ route('home') }}">Beranda</a> / Jadwal</div><h1>Jadwal praktik dokter</h1><p>Jadwal 7 hari ke depan, diperbarui otomatis dari sistem rumah sakit. Dokter yang cuti ditandai.</p></div></div>
<div class="section"><div class="wrap">
  <div class="table-scroll"><table class="sched">
    <thead><tr><th>Dokter</th>@foreach($days as $d)<th>{{ $d->translatedFormat('D d/m') }}{{ $d->isToday() ? ' · hari ini' : '' }}</th>@endforeach<th></th></tr></thead>
    <tbody>
    @forelse($polis as $p)
      <tr class="group"><td colspan="9"><a href="{{ route('clinics.show', $p->slug()) }}">{{ $p->name }}</a></td></tr>
      @foreach($p->doctors as $doc)
      <tr><th style="text-align:left;font-weight:600"><a href="{{ route('doctors.show', $doc->slug()) }}">{{ $doc->name }}</a></th>
        @foreach($days as $d)
          @php $hours = $doc->hoursText($d->dayOfWeek); @endphp
          @if($doc->onLeave($d))<td class="cuti">Cuti</td>@elseif($hours)<td class="on">{!! str_replace(', ', '<br>', e($hours)) !!}</td>@else<td class="off">—</td>@endif
        @endforeach
        <td>@if(\App\Support\Links::enabled('appointment'))<a href="{{ route('appointment', ['doctor' => $doc->id]) }}" style="font-weight:700;font-size:13px">Buat janji</a>@endif</td></tr>
      @endforeach
    @empty
      <tr><td colspan="9" class="empty">Jadwal belum tersedia.</td></tr>
    @endforelse
    </tbody>
  </table></div>
</div></div>
@php $schedDocs = $polis->flatMap->doctors->values(); @endphp
@if($schedDocs->isNotEmpty())
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => 'Jadwal dokter '.$site['profile']['name'], 'itemListElement' => $schedDocs->map(fn ($d, $k) => ['@type' => 'ListItem', 'position' => $k + 1, 'item' => $d->physicianLd()])->all()], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
@endif
@endsection
