<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Standard browser hardening headers for every web response.
 *
 * - Pages cannot be framed by other sites (clickjacking), via both the
 *   legacy X-Frame-Options and CSP frame-ancestors.
 * - HSTS is only sent over HTTPS or in production, so local HTTP
 *   development is never pinned to HTTPS by the browser.
 * - X-Powered-By is removed so the PHP version is not advertised.
 */
class SecurityHeaders
{
    public const FRAME_ANCESTORS = "frame-ancestors 'self'";

    public const HSTS = 'max-age=31536000; includeSubDomains';

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;

        // Only fill in headers the response has not set itself.
        $defaults = [
            'X-Frame-Options' => 'SAMEORIGIN',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
        ];

        if ($request->isSecure() || app()->isProduction()) {
            $defaults['Strict-Transport-Security'] = self::HSTS;
        }

        foreach ($defaults as $name => $value) {
            if (! $headers->has($name)) {
                $headers->set($name, $value);
            }
        }

        $headers->set('Content-Security-Policy', $this->contentSecurityPolicy($headers->get('Content-Security-Policy')));

        $headers->remove('X-Powered-By');

        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }

        return $response;
    }

    /**
     * Keep any policy already set by the response and only add
     * frame-ancestors when it does not define one.
     */
    private function contentSecurityPolicy(?string $existing): string
    {
        $existing = trim((string) $existing);

        if ($existing === '') {
            return self::FRAME_ANCESTORS;
        }

        if (str_contains(strtolower($existing), 'frame-ancestors')) {
            return $existing;
        }

        return rtrim($existing, '; ').'; '.self::FRAME_ANCESTORS;
    }
}
