<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Behind Cloudflare (proxied DNS), Traefik sees Cloudflare's address, not the visitor's, so
 * every visitor would share one IP: login throttling and audit logs would be wrong.
 *
 * When CLOUDFLARE_PROXY=true and the request really came from a Cloudflare address (checked
 * against Cloudflare's published ranges in config/ceylon.php), the visitor's address from
 * CF-Connecting-IP is used. From anywhere else the header is ignored, so it cannot be faked
 * by calling the server directly.
 */
class CloudflareClientIp
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('ceylon.cloudflare.enabled')) {
            $edge = $request->ip();
            $visitor = $request->headers->get('CF-Connecting-IP');

            if ($edge && $visitor && filter_var($visitor, FILTER_VALIDATE_IP)
                && IpUtils::checkIp($edge, config('ceylon.cloudflare.ranges', []))) {
                // The calling proxy (Traefik) stays trusted, so HTTPS detection is unchanged.
                $request->headers->set('X-Forwarded-For', $visitor);
            }
        }

        return $next($request);
    }
}
