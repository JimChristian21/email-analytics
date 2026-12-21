<?php

namespace App\Http\Requests\Contacts;

use App\Http\Requests\Concerns\SortsResults;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Sorting of the email history on a contact's page.
 */
class ContactHistoryRequest extends FormRequest
{
    use SortsResults;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return $this->sortRules();
    }

    protected function sortable(): array
    {
        return [
            'subject' => 'rendered_subject',
            'status' => 'status',
            'opens' => 'opens_count',
            'clicks' => 'clicks_count',
            'sent' => 'sent_at',
        ];
    }
}
