<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAlertChannelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $type = $this->input('type');

        return [
            'type' => ['required', Rule::in(['email', 'telegram'])],
            'destination' => array_filter([
                'required',
                'string',
                'max:255',
                $type === 'email' ? 'email' : null,
                $type === 'telegram' ? 'regex:/^-?\d+$/' : null,
            ]),
            'secret' => [
                Rule::requiredIf($type === 'telegram'),
                'nullable',
                'string',
                'max:255',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'destination.regex' => 'Telegram Chat ID must be a numeric ID (e.g., 123456789 or -1001234567890).',
            'secret.required' => 'Telegram bot token is required.',
        ];
    }
}
