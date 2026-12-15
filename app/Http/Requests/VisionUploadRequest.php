<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class VisionUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'image' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:max_width=4096,max_height=4096'],
            'consent' => ['required', 'array'],
            'consent.visual' => ['required', 'accepted'],
            'idempotency_key' => ['sometimes', 'string', 'max:64'],
        ];
    }
}
