<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($this->user()->id),
            ],
            'phone' => ['nullable', 'string', 'max:50'],
            'emergency_contact_name' => ['nullable', 'string', 'max:255'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:50'],
            'email_notifications' => ['boolean'],
            'push_notifications' => ['boolean'],
            'email_digest_frequency' => ['nullable', Rule::in(['none', 'daily', 'weekly'])],
            'email_categories' => ['nullable', 'array'],
            'email_categories.*' => ['string', Rule::in(array_keys(config('notifications.email_categories')))],
            'email_categories_submitted' => ['nullable', 'boolean'],
            'push_categories' => ['nullable', 'array'],
            'push_categories.*' => ['string', Rule::in(array_keys(config('notifications.email_categories')))],
            'push_categories_submitted' => ['nullable', 'boolean'],
            'telegram_chat_id' => ['nullable', 'string', 'max:255'],
        ];
    }
}
