<?php

namespace App\Http\Requests\Documents;

use App\Http\Requests\Concerns\SortsResults;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class DocumentIndexRequest extends FormRequest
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
            'emails' => 'links_count',
            'views' => 'views_count',
            'recipients' => 'viewers_count',
            'share_opens' => 'share_opens_count',
        ];
    }
}
