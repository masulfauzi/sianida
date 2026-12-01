<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Validasi X-SSO-Secret sebelum request memakai kuota limiter backend ujian.
 *
 * Request dengan secret salah/kosong dibatasi per IP dengan counter terpisah,
 * sehingga percobaan tidak sah tidak bisa menghabiskan kuota ujian-back.
 * Secret tidak pernah dipakai sebagai kunci cache dan tidak ditulis ke log.
 */
class EnsureUjianSsoSecret
{
    /** Batas percobaan secret tidak valid per IP per menit. */
    private const INVALID_PER_MINUTE = 30;

    public function handle(Request $request, Closure $next)
    {
        $secret = (string) config('services.ujian_sso.secret');
        $given  = (string) $request->header('X-SSO-Secret', '');

        if ($secret !== '' && hash_equals($secret, $given)) {
            return $next($request);
        }

        $key = 'ujian-sso-invalid:' . sha1((string) $request->ip());

        if (RateLimiter::tooManyAttempts($key, self::INVALID_PER_MINUTE)) {
            $retryAfter = RateLimiter::availableIn($key);

            return response()->json(['message' => 'Too Many Attempts.'], 429, [
                'Retry-After' => $retryAfter,
            ]);
        }

        RateLimiter::hit($key, 60);

        return response()->json(['message' => 'Unauthorized'], 401);
    }
}
