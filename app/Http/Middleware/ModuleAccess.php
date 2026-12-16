<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Memastikan peran pengguna boleh membuka menu backoffice tertentu. Beberapa modul (module:bpjs,stok) = cukup salah satu. */
class ModuleAccess
{
    public function handle(Request $request, Closure $next, string ...$modules): Response
    {
        $modules = $modules ?: array_filter([$request->route('resource')]);
        $allowed = collect($modules)->contains(fn ($m) => (bool) $request->user()?->canModule($m));
        abort_unless($allowed, 403, 'Peran Anda tidak memiliki akses ke menu ini.');

        return $next($request);
    }
}
