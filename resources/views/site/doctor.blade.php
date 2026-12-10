@extends('layouts.site')
@php
  $city = $site['seo']['city'] ?: 'Sidikalang';
  $label = $d->specialtyLabel();
  $sched = $d->scheduleText();
@endphp
@section('title', $d->name.($label ? ' – '.$label : '').' di '.$city)
@section('description', \Illuminate\Support\Str::limit($d->name.($label ? ', '.$label : '').' di '.$site['profile']['name'].', '.$city.'.'.($sched ? ' Jadwal praktik: '.$sched.'.' : '').' Buat janji online.', 158))
@section('breadcrumb_parent', 'Dokter|'.route('doctors'))
@section('breadcrumb', $d->name)
@if($d->photo)@section('og_image', asset('storage/'.$d->photo))@endif
@section('content')
<div class="page-head"><div class="wrap"><div class="crumb"><a href="{{ route('home') }}">Beranda</a> / <a href="{{ route('doctors') }}">Dokter</a> / {{ $d->name }}</div>
  <h1>{{ $d->name }}</h1>
  <p>{{ ($label ?: 'Dokter').' di '.$site['profile']['name'].', '.$city.'.' }}@if($d->poli) Praktik di <a href="{{ route('clinics.show', $d->poli->slug()) }}">{{ $d->poli->name }}</a>.@endif</p>
</div></div>
<div class="section"><div class="wrap">
  <div class="doc-grid">@include('site.partials.doctor-card', ['d' => $d, 'noLink' => true])</div>

  @if($others->isNotEmpty())
  <h2 class="sec" style="margin-top:40px">Dokter lain di {{ $d->poli->name }}</h2>
  <div class="clinic-links">@foreach($others as $o)<a href="{{ route('doctors.show', $o->slug()) }}">{{ $o->name }}</a>@endforeach</div>
  @endif
</div></div>
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org'] + $d->physicianLd(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
@endsection
