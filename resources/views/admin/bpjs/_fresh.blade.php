@if($stale)
  <div class="flash err" role="alert">
    Data belum diperbarui lebih dari {{ $staleMinutes ?? \App\Http\Controllers\Admin\BpjsDashboardController::STALE_MINUTES }} menit
    @if($syncedAt)(terakhir {{ $syncedAt->translatedFormat('d M Y H:i') }})@else(belum pernah sinkron)@endif.
    Angka di bawah mungkin sudah tidak sesuai kondisi terkini.
    @if($lastError)<br><small>Sinkron terakhir gagal {{ $lastError->created_at->translatedFormat('d M H:i') }}.</small>@endif
  </div>
@endif
