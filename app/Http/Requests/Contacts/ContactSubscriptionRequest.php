<?php

namespace App\Http\Requests\Contacts;

use App\Enums\SubscriptionAction;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ContactSubscriptionRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', Rule::enum(SubscriptionAction::class)],
        ];
    }

    public function action(): SubscriptionAction
    {
        return SubscriptionAction::from($this->string('action')->toString());
    }
}
