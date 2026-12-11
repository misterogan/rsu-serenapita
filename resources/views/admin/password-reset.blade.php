@extends('layouts.admin', ['current' => 'password-reset'])
@section('title', 'Reset Password User')
@section('content')
<div class="vh"><div><h1>Reset Password User</h1><p>Atur kata sandi baru untuk pengguna lain (minimal 8 karakter). Semua sesi pengguna tersebut akan diakhiri dan ia wajib masuk ulang.</p></div></div>
<div class="card">
  <form class="list-tools" method="get" data-noload><input type="search" name="q" value="{{ request('q') }}" placeholder="Cari nama atau email" aria-label="Cari pengguna"><button class="btn sm">Cari</button><span class="count">{{ $users->total() }} pengguna</span></form>
  <div class="table-scroll"><table class="tbl"><thead><tr><th>Nama</th><th>Email</th><th>Peran</th><th>Aksi</th></tr></thead><tbody>
  @forelse($users as $u)
    @php $bag = 'reset'.$u->id; $locked = $u->id === $me->id || $u->isSuperAdmin(); @endphp
    <tr>
      <td>{{ $u->name }}</td>
      <td>{{ $u->email }}</td>
      <td>{{ $u->role?->name ?? '—' }}</td>
      <td>
        @if($locked)
          <span class="sub">{{ $u->id === $me->id ? 'Akun Anda' : 'Tidak dapat direset' }}</span>
        @else
          <details @if($errors->getBag($bag)->any()) open @endif>
            <summary class="btn sm">Reset</summary>
            <form method="post" action="{{ route('admin.password-reset.update', $u) }}" class="form" style="margin-top:8px;min-width:240px">
              @csrf
              <div class="fld"><label for="pw{{ $u->id }}">Kata sandi baru</label><input id="pw{{ $u->id }}" type="password" name="password" autocomplete="new-password" minlength="8" required>@if($errors->getBag($bag)->has('password'))<div class="err">{{ $errors->getBag($bag)->first('password') }}</div>@endif</div>
              <div class="fld"><label for="pc{{ $u->id }}">Ulangi kata sandi baru</label><input id="pc{{ $u->id }}" type="password" name="password_confirmation" autocomplete="new-password" minlength="8" required></div>
              <button class="btn pri sm" onclick="return confirm('Reset kata sandi {{ e($u->name) }}?')">Simpan kata sandi</button>
            </form>
          </details>
        @endif
      </td>
    </tr>
  @empty<tr><td colspan="4"><div class="empty">Tidak ada pengguna yang cocok.</div></td></tr>@endforelse
  </tbody></table></div>
  {{ $users->links('partials.pagination') }}
</div>
@endsection
