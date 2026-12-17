<?php

namespace App\Http\Middleware;

use App\Services\LinkDomains;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A link domain (e.g. go.xtrastock.ca) serves only the public, token-based
 * routes recipients use. Its bare root goes to the brand's website; the
 * private app (login, dashboard) is never reachable through it.
 */
class RestrictLinkDomains
{
    public function __construct(private readonly LinkDomains $links) {}

    public function handle(Request $request, Closure $next): Response
    {
        $host = $request->getHost();

        if (! $this->links->isLinkHost($host)) {
            return $next($request);
        }

        if ($request->is('/')) {
            return redirect()->away('https://'.$this->links->senderDomainForHost($host));
        }

        abort_unless($request->is(...LinkDomains::PUBLIC_PATHS), 404);

        return $next($request);
    }
}
