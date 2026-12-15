@extends('layouts.admin', ['current' => 'bpjs'])
@section('title', 'Dasbor BPJS')
@section('content')
<x-admin-head module="bpjs" desc="Tagihan berjalan pasien BPJS rawat inap yang masih dirawat dibanding batas biaya per kelas.">
  <a class="btn sm" href="{{ route('admin.bpjs.pelayanan') }}">Dasbor pelayanan</a>
  @if($isAdmin)<a class="btn sm" href="{{ route('admin.bpjs.tier') }}">Setting tier</a>@endif
</x-admin-head>

@include('admin.bpjs._monitor')
@endsection

@push('scripts')
<script>setTimeout(function () { location.reload(); }, 120000);</script>
@endpush
