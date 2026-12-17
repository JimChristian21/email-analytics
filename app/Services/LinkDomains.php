<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Lets emails from another brand's address use that brand's domain for every
 * URL a recipient sees (config/links.php). Content is built with APP_URL as
 * usual; the outgoing copy is then rewritten to the link domain, which serves
 * only the app's public, token-based routes.
 */
class LinkDomains
{
    /** Paths a link domain serves; everything else is the private app. */
    public const array PUBLIC_PATHS = ['t/*', 'f/*', 's/*', 'unsubscribe/*', 'email-assets/*'];

    /**
     * The base URL for emails sent from this address, or null for APP_URL.
     */
    public function baseFor(?string $senderAddress): ?string
    {
        $domain = Str::lower(Str::afterLast((string) $senderAddress, '@'));

        return $this->domains()[$domain] ?? null;
    }

    /**
     * Swaps APP_URL for the link domain in the outgoing copy.
     */
    public function rewrite(string $text, ?string $base): string
    {
        if ($base === null) {
            return $text;
        }

        foreach ($this->appRoots() as $root) {
            if ($root !== $base) {
                $text = str_replace($root.'/', $base.'/', $text);
            }
        }

        return $text;
    }

    public function isLinkHost(string $host): bool
    {
        foreach ($this->domains() as $base) {
            if (Str::lower((string) parse_url($base, PHP_URL_HOST)) === Str::lower($host)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The sender domain whose link domain this host is (for the bare root).
     */
    public function senderDomainForHost(string $host): ?string
    {
        foreach ($this->domains() as $domain => $base) {
            if (Str::lower((string) parse_url($base, PHP_URL_HOST)) === Str::lower($host)) {
                return $domain;
            }
        }

        return null;
    }

    /**
     * A redirect target stored with APP_URL, kept on the link domain the
     * request came in on (e.g. an image opened from a tracked click).
     */
    public function forRequest(string $url, Request $request): string
    {
        if (! $this->isLinkHost($request->getHost())) {
            return $url;
        }

        return $this->rewrite($url, $request->getSchemeAndHttpHost());
    }

    /**
     * @return array<string, string>
     */
    private function domains(): array
    {
        $domains = config('links.domains', []);

        return is_array($domains) ? array_filter($domains, 'is_string') : [];
    }

    /**
     * APP_URL, plus the root URLs are generated with right now (the same
     * outside a request; the request's host inside one).
     *
     * @return array<int, string>
     */
    private function appRoots(): array
    {
        $roots = [rtrim((string) config('app.url'), '/'), rtrim(url('/'), '/')];

        return array_values(array_unique(array_filter($roots, fn (string $root) => $root !== '' && ! $this->isLinkHost((string) parse_url($root, PHP_URL_HOST)))));
    }
}
