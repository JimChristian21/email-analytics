<?php

namespace App\Http\Controllers\Contacts;

use App\Http\Controllers\Controller;
use App\Http\Requests\Contacts\ContactIndexRequest;
use App\Models\Contact;
use App\Services\ContactCsvExporter;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContactExportController extends Controller
{
    public function __invoke(ContactIndexRequest $request, ContactCsvExporter $exporter): StreamedResponse
    {
        $filters = $request->filters();

        $query = Contact::query()
            ->search($filters['search'])
            ->withStatus($request->status())
            ->inGroup($filters['group']);

        return $exporter->download($query, 'contacts-'.now()->format('Y-m-d').'.csv');
    }
}
