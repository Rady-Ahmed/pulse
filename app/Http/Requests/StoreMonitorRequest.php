<?php

namespace App\Http\Requests;

use App\Services\PublicUrlValidator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMonitorRequest extends FormRequest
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
        $monitor = $this->route('monitor');
        $monitorId = is_object($monitor) ? $monitor->id : $monitor;

        return [
            'name' => ['required', 'string', 'max:120'],
            'url' => ['required', 'url', 'max:2048', 'regex:/^https?:\/\//i'],
            'method' => ['required', Rule::in(['GET', 'HEAD'])],
            'interval_seconds' => ['required', 'integer', Rule::in([60, 300, 600, 1800, 3600])],
            'timeout_seconds' => ['required', 'integer', 'between:3,30'],
            'expected_status_code' => ['required', 'integer', 'between:100,599'],
            'expected_keyword' => ['nullable', 'string', 'max:255'],
            'failure_threshold' => ['required', 'integer', 'between:1,5'],
            'is_public' => ['nullable', 'boolean'],
            'public_slug' => [
                'nullable',
                'string',
                'max:64',
                'alpha_dash',
                Rule::unique('monitors', 'public_slug')->ignore($monitorId),
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_public' => $this->boolean('is_public'),
            'public_slug' => $this->filled('public_slug') ? strtolower(trim((string) $this->input('public_slug'))) : null,
            'expected_keyword' => $this->filled('expected_keyword') ? trim((string) $this->input('expected_keyword')) : null,
        ]);
    }

    protected function passedValidation(): void
    {
        app(PublicUrlValidator::class)->assertSafe($this->string('url')->toString());
    }
}
