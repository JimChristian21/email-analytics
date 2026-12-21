<?php

namespace App\Http\Controllers\Documents;

use App\Http\Controllers\Controller;
use App\Http\Requests\Documents\DocumentIndexRequest;
use App\Http\Requests\Documents\DocumentRequest;
use App\Http\Resources\DocumentResource;
use App\Models\Document;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DocumentController extends Controller
{
    public function index(DocumentIndexRequest $request): Response
    {
        $documents = Document::query()
            ->withCount([
                'links',
                'views',
                'views as viewers_count' => fn ($query) => $query->select(DB::raw('COUNT(DISTINCT email_events.email_recipient_id)')),
                'shareOpens',
            ])
            ->withMax('shareOpens', 'opened_at')
            ->tap(fn ($query) => $request->sort()->apply($query, fn ($query) => $query->latest()))
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('documents/Index', [
            'documents' => DocumentResource::collection($documents),
            'sort' => $request->sort()->toArray(),
            'maxFileKb' => DocumentRequest::MAX_FILE_KB,
        ]);
    }

    public function store(DocumentRequest $request): RedirectResponse
    {
        /** @var UploadedFile $file */
        $file = $request->file('file');

        Document::create([
            'name' => $request->string('name')->toString(),
            'path' => $file->store('documents', Document::DISK),
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => 'application/pdf',
            'size' => $file->getSize(),
        ]);

        $this->toast('Document uploaded. Copy its link into a template or email.');

        return back();
    }

    public function update(DocumentRequest $request, Document $document): RedirectResponse
    {
        $document->update(['name' => $request->string('name')->toString()]);

        $this->toast('Document renamed.');

        return back();
    }

    public function destroy(Document $document): RedirectResponse
    {
        $document->delete();

        $this->toast('Document deleted. Links to it in sent emails no longer open.');

        return back();
    }
}
