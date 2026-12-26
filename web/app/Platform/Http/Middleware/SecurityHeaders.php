<?php

declare(strict_types=1);

namespace App\Platform\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

final class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();
        $response = $next($request);

        // A page with a map may read its background from one more place, and draws it in a worker.
        $map = $request->attributes->get('map-host');
        $map = is_string($map) ? " {$map}" : '';

        // Only a page that shows a video or a walk-through may hold another site's player.
        $frames = $request->attributes->get('frame-hosts');
        $frames = is_array($frames) && $frames !== [] ? implode(' ', $frames) : "'none'";

        // Google and Meta may load on this one page, because this visitor said yes.
        $hosts = $request->attributes->get('measure-hosts');
        $count = fn (string $kind): string => is_array($hosts) && isset($hosts[$kind]) ? ' '.implode(' ', $hosts[$kind]) : '';

        $response->headers->add([
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(self), microphone=(self), geolocation=(self), payment=(), usb=(), serial=(), bluetooth=(), display-capture=()',
            // Another website cannot hold on to our window, or read our pages into its own.
            'Cross-Origin-Opener-Policy' => 'same-origin-allow-popups',
            'Cross-Origin-Resource-Policy' => $request->is('property/*', 's/*', 'share-picture.jpg', 'shares/*', 'media/*', 'brand/*') ? 'cross-origin' : 'same-origin',
            'X-Permitted-Cross-Domain-Policies' => 'none',
        ]);

        // The live line is a socket on our own address.
        $live = config('broadcasting.default') === 'reverb' ? ' '.($request->isSecure() ? 'wss' : 'ws').'://'.(config('broadcasting.public_port') === null ? $request->getHttpHost() : $request->getHost().':'.config('broadcasting.public_port')) : '';

        // Vite's development server loads scripts from its own address.
        if (! Vite::isRunningHot()) {
            $response->headers->set('Content-Security-Policy', implode('; ', [
                "default-src 'self'",
                "script-src 'self' 'nonce-{$nonce}'{$count('script')}",
                "style-src 'self' 'unsafe-inline'",
                "img-src 'self' data: blob:{$map}{$count('img')}",
                "font-src 'self'",
                "connect-src 'self'{$map}{$live}{$count('connect')}",
                "worker-src 'self' blob:",
                "frame-src {$frames}",
                "frame-ancestors 'none'",
                "base-uri 'self'",
                "form-action 'self'",
                "object-src 'none'",
            ]));
        }

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
