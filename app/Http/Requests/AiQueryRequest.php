<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AiQueryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'query' => ['required', 'string', 'min:1', 'max:500'],
            'module' => ['required', 'string', Rule::in(array_keys((array) config('ai.modules')))],
            'consent' => ['sometimes', 'array'],
            'consent.analytics' => ['sometimes', 'boolean'],
            'consent.marketing' => ['sometimes', 'boolean'],
            'idempotency_key' => ['sometimes', 'string', 'max:64'],
        ];
    }
}
