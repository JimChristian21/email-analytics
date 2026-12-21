<?php

namespace App\Http\Requests\Contacts;

use App\Http\Requests\Concerns\SortsResults;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ContactGroupIndexRequest extends FormRequest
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
            'name' => 'name',
            'description' => 'description',
            'contacts' => 'contacts_count',
        ];
    }
}
