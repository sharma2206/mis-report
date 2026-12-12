<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds OWASP-recommended HTTP security headers to every response.
 *
 * Headers applied:
 *   - X-Content-Type-Options   : Prevent MIME sniffing
 *   - X-Frame-Options          : Clickjacking protection
 *   - Referrer-Policy          : Limit referrer leakage
 *   - Permissions-Policy       : Restrict browser feature access
 *   - Content-Security-Policy  : Defence-in-depth XSS mitigation
 *                                (kept permissive for SPA; tighten in production as needed)
 *   - Strict-Transport-Security: Enforce HTTPS (only added over HTTPS)
 *   - X-XSS-Protection         : Disable legacy browser XSS filters
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        // Prevent browsers from MIME-sniffing a response away from the declared Content-Type.
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        // Deny embedding in iframes — prevents clickjacking.
        $response->headers->set('X-Frame-Options', 'DENY');

        // Only send the origin (no path/query) as the Referer header for cross-origin navigation.
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        // Disable unnecessary browser features (interest-cohort removed as it was deprecated).
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        $response->headers->set('X-XSS-Protection', '0');

        if ($request->is('api/v1/*', 'print/*', 'sanctum/csrf-cookie')) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        // Content-Security-Policy — allows self-hosted resources and inline styles
        // (required for Tailwind-generated styles) while blocking unsafe origins.
        // Tighten script-src / style-src in production once a nonce strategy is adopted.
        //
        // In local development Vite dev server serves @react-refresh and other HMR assets.
        // We whitelist standard Vite dev ports (5173, 5174) for both localhost and 127.0.0.1.
        $isDev = app()->environment('local', 'testing');

        $viteOrigins   = $isDev ? ' http://localhost:5173 http://localhost:5174 http://127.0.0.1:5173 http://127.0.0.1:5174' : '';
        $viteWsOrigins = $isDev ? ' ws://localhost:5173 ws://localhost:5174 ws://127.0.0.1:5173 ws://127.0.0.1:5174' : '';
        $scriptPolicy = $isDev
            ? "script-src 'self' 'unsafe-inline' 'unsafe-eval'{$viteOrigins}"
            : "script-src 'self'";
        $scriptElementPolicy = $isDev
            ? "script-src-elem 'self' 'unsafe-inline'{$viteOrigins}"
            : "script-src-elem 'self'";

        $response->headers->set('Content-Security-Policy', implode('; ', [
            "default-src 'self'",
            // script-src controls workers/eval; script-src-elem is set explicitly
            // below to avoid Chrome falling back ambiguously and blocking <script>
            // elements served by the Vite dev server.
            $scriptPolicy,
            // Explicit elem directive — Chrome requires this to be set when the
            // page loads scripts from a cross-origin dev server.
            $scriptElementPolicy,
            // Google Fonts delivers a CSS file from fonts.googleapis.com; the
            // actual font binaries are fetched from fonts.gstatic.com.
            // style-src-elem is set explicitly for the same Chrome fallback reason
            // as script-src-elem above.
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com{$viteOrigins}",
            "style-src-elem 'self' 'unsafe-inline' https://fonts.googleapis.com{$viteOrigins}",
            "img-src 'self' data: blob:",
            "font-src 'self' data: https://fonts.gstatic.com",               // Google Fonts binaries
            "connect-src 'self'{$viteOrigins}{$viteWsOrigins}",              // Vite WebSocket for HMR in dev
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            ...($isDev ? [] : ['upgrade-insecure-requests']),
        ]));

        // Strict-Transport-Security — only sent over HTTPS to avoid breaking HTTP dev.
        if ($request->secure()) {
            $response->headers->set(
                'Strict-Transport-Security',
                'max-age=31536000; includeSubDomains'
            );
        }

        return $response;
    }
}
