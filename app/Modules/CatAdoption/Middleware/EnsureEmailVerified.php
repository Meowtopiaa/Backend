<?php

namespace App\Modules\CatAdoption\Middleware;

use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Endpoint pengguna adopsi terbuka untuk semua user_type (keputusan tim 29 Nov, menggantikan ADP-01 "hanya mahasiswa"),
 * tetapi email wajib terverifikasi.
 */
class EnsureEmailVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()->email_verified_at === null) {
            return ApiResponse::error('Verifikasi email terlebih dahulu untuk menggunakan fitur adopsi.', 403, 'EMAIL_NOT_VERIFIED');
        }

        return $next($request);
    }
}
