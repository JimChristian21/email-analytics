<?php

namespace App\Http\Controllers\Documents;

use App\Http\Controllers\Controller;
use App\Models\Document;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Public: opens a document in the browser. Recipients reach it through the
 * tracked click redirect, which is where the view is recorded.
 */
class DocumentViewController extends Controller
{
    public function __invoke(string $token): StreamedResponse
    {
        $document = Document::query()->where('token', $token)->firstOrFail();
        $disk = Storage::disk(Document::DISK);

        abort_unless($disk->exists($document->path), 404);

        return $disk->response($document->path, $document->original_name, [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
