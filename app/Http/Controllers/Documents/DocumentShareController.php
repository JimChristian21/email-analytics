<?php

namespace App\Http\Controllers\Documents;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Services\ShareOpenRecorder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Public: a document's share link, for use outside emails. Counts the open
 * (anonymously), then shows the PDF in the browser.
 */
class DocumentShareController extends Controller
{
    public function __invoke(Request $request, string $token, ShareOpenRecorder $recorder): StreamedResponse
    {
        $document = Document::query()->where('share_token', $token)->firstOrFail();
        $disk = Storage::disk(Document::DISK);

        abort_unless($disk->exists($document->path), 404);

        $recorder->record($document, $request);

        return $disk->response($document->path, $document->original_name, [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            // Never cached, so every open reaches the app and is counted.
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
