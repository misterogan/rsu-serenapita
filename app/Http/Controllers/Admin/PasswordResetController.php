<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/** Khusus peran super_admin: mereset kata sandi pengguna lain tanpa kata sandi lama. */
class PasswordResetController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $users = User::with('role')
            ->when($q !== '', fn ($w) => $w->where(fn ($s) => $s->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%")))
            ->orderBy('name')->paginate(25)->withQueryString();

        return view('admin.password-reset', ['users' => $users, 'me' => $request->user()]);
    }

    public function update(Request $request, User $user)
    {
        $actor = $request->user();
        abort_if($user->id === $actor->id, 403, 'Kata sandi akun sendiri diganti lewat menu Ganti kata sandi.');
        abort_if($user->isSuperAdmin(), 403, 'Kata sandi akun super_admin lain tidak dapat direset.');

        $data = $request->validateWithBag('reset'.$user->id, ['password' => ['required', 'string', 'min:8', 'confirmed']]);

        DB::transaction(function () use ($user, $data) {
            $user->forceFill(['password' => Hash::make($data['password']), 'remember_token' => null])->save();

            // Paksa masuk ulang: hapus sesi tersimpan (SESSION_DRIVER=database) dan remember_token di atas.
            $conn = DB::connection(config('session.connection'));
            $table = config('session.table', 'sessions');
            if (Schema::connection($conn->getName())->hasTable($table)) {
                $conn->table($table)->where('user_id', $user->id)->delete();
            }
        });

        $ip = $request->ip();
        Log::info('Password reset by super_admin', ['actor_id' => $actor->id, 'target_id' => $user->id, 'ip' => $ip, 'at' => now()->toIso8601String()]);
        ActivityLog::record("Reset kata sandi pengguna {$user->email} (#{$user->id}) oleh #{$actor->id} dari IP {$ip}");

        return back()->with('ok', "Kata sandi {$user->name} berhasil direset. Pengguna harus masuk ulang.");
    }
}
