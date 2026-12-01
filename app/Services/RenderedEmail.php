<?php

namespace App\Services;

final readonly class RenderedEmail
{
    public function __construct(
        public string $subject,
        /** Personalised HTML as stored for history (no tracking pixel/links). */
        public string $html,
        /** HTML actually sent, including tracking. */
        public string $trackedHtml,
        public ?string $unsubscribeUrl,
    ) {}
}
