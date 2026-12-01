<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\ContactGroup;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContactCsvExporter
{
    /**
     * @param  Builder<Contact>  $query
     */
    public function download(Builder $query, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            fputcsv($out, ['email', 'first_name', 'last_name', 'company', 'status', 'groups', 'created_at'], escape: '');

            $query->with('groups:id,name')->chunkById(500, function ($contacts) use ($out): void {
                /** @var Contact $contact */
                foreach ($contacts as $contact) {
                    fputcsv($out, array_map($this->sanitise(...), [
                        $contact->email,
                        $contact->first_name,
                        $contact->last_name,
                        $contact->company,
                        $contact->status()->value,
                        $contact->groups->map(fn (ContactGroup $g) => $g->name)->implode('; '),
                        $contact->created_at?->toDateTimeString(),
                    ]), escape: '');
                }
            });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Neutralise spreadsheet formula injection (CSV injection).
     */
    private function sanitise(?string $value): string
    {
        $value = (string) $value;

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
