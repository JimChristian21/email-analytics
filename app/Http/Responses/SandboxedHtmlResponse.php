<?php

namespace App\Http\Responses;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Response;

/**
 * Serves user-authored email HTML for previews. The CSP `sandbox` directive
 * gives the document an opaque origin and disables scripts, so even
 * malicious markup cannot touch the application session.
 */
final readonly class SandboxedHtmlResponse implements Responsable
{
    public function __construct(private string $html) {}

    public function toResponse($request): Response
    {
        return new Response($this->html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Security-Policy' => "sandbox; default-src 'none'; img-src * data:; style-src 'unsafe-inline' *; font-src * data:",
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
