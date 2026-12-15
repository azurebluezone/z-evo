<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AiVoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'transcript' => ['required', 'string', 'min:1', 'max:500'],
            'consent' => ['sometimes', 'array'],
            'consent.analytics' => ['sometimes', 'boolean'],
            'consent.marketing' => ['sometimes', 'boolean'],
            'idempotency_key' => ['sometimes', 'string', 'max:64'],
        ];
    }
}
