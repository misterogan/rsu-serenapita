@extends('layouts.site')
@php
  $city = $site['seo']['city'] ?: 'Sidikalang';
  $docNames = $doctors->pluck('name')->take(4)->implode(', ');
@endphp
@php $docLabel = $poli->doctorLabel(); @endphp
@section('title', $poli->seoTitle($city))
@section('description', \Illuminate\Support\Str::limit(($poli->description ? rtrim(\App\Support\Rich::plain($poli->description, 400), '. ').'. ' : '').$poli->name.' '.$site['profile']['name'].($docNames ? ' bersama '.$docNames : '').'. Lihat jadwal praktik dan buat janji online.', 158))
@section('breadcrumb_parent', 'Poliklinik|'.route('clinics.index'))
@section('breadcrumb', $poli->name)
@section('content')
<div class="page-head"><div class="wrap"><div class="crumb"><a href="{{ route('home') }}">Beranda</a> / <a href="{{ route('clinics.index') }}">Poliklinik</a> / {{ $poli->name }}</div>
  <h1>{{ $docLabel ? $docLabel.' '.$city : $poli->name }}</h1>
  @if($docLabel)<p>{{ $poli->name }} · {{ $site['profile']['name'] }}</p>@endif
  @if($poli->description)<div class="rich page-lead">{!! \App\Support\Rich::render($poli->description) !!}</div>@else<p>{{ $poli->name.' di '.$site['profile']['name'].', '.$city.'.' }}</p>@endif
</div></div>
<div class="section"><div class="wrap">
  <div class="clinic-info card">
    <div><small>Dokter</small><b>{{ $doctors->count() }} dokter</b></div>
    <div><small>Pendaftaran</small><b>Online, telepon, atau loket</b></div>
    <div><small>Cara bayar</small><b>BPJS, umum, dan asuransi</b></div>
    @if(\App\Support\Links::enabled('appointment'))<a class="btn blue" href="{{ route('appointment', ['poli' => $poli->id]) }}">Buat janji di {{ $poli->name }}</a>@endif
  </div>

  <h2 class="sec" style="margin-top:34px">Dokter dan jadwal praktik</h2>
  @if($doctors->isEmpty())
    <p class="empty">Jadwal dokter untuk poli ini belum tersedia. Hubungi loket pendaftaran untuk informasi.</p>
  @else
  <div class="doc-grid">
    @foreach($doctors as $d)@include('site.partials.doctor-card', ['d' => $d, 'hidePoli' => true])@endforeach
  </div>
  @endif

  @if($others->isNotEmpty())
  <h2 class="sec" style="margin-top:40px">Poliklinik lainnya</h2>
  <div class="clinic-links">@foreach($others as $o)<a href="{{ route('clinics.show', $o->slug()) }}">{{ $o->name }}</a>@endforeach</div>
  @endif
</div></div>
@php
  $ld = ['@context' => 'https://schema.org', '@type' => 'MedicalClinic', 'name' => $poli->name.' – '.$site['profile']['name'], 'url' => route('clinics.show', $poli->slug()), 'telephone' => $site['emergency']?->number,
    'description' => $poli->description ? \App\Support\Rich::plain($poli->description, 300) : null,
    'parentOrganization' => ['@type' => 'Hospital', 'name' => $site['profile']['name'], 'url' => url('/')],
    'address' => ['@type' => 'PostalAddress', 'streetAddress' => $site['profile']['street'], 'addressLocality' => $city, 'addressRegion' => $site['profile']['province'], 'addressCountry' => 'ID'],
    'employee' => $doctors->map(fn ($d) => array_filter(['@type' => 'Physician', 'name' => $d->name, 'description' => ($docLabel ?? $poli->name).' di '.$site['profile']['name'], 'telephone' => $site['emergency']?->number, 'image' => $d->photo ? asset('storage/'.$d->photo) : null]))->values()->all(),
  ];
@endphp
<script type="application/ld+json">{!! json_encode(array_filter($ld, fn ($v) => $v !== null && $v !== [] && $v !== ''), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
@endsection
