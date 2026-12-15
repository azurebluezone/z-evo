{{-- backEnd::textarea - the admin's one multiline field. --}}
@props([
    'name',
    'label',
    'value' => null,
    'id' => null,
    'required' => false,
    'rows' => 4,
    'placeholder' => null,
])

@php
    $fieldId = $id ?: 'field-' . \Illuminate\Support\Str::slug($name, '-');
    $fieldKey = rtrim(str_replace(['[', ']'], ['.', ''], $name), '.');
    $hasError = $errors->has($fieldKey);
@endphp

<label for="{{ $fieldId }}" class="form-label">
    {{ $label }}@if($required)<span class="text-danger ms-1" aria-hidden="true">*</span>@endif
</label>

<textarea
    {{ $attributes->merge([
        'name' => $name,
        'id' => $fieldId,
        'rows' => $rows,
        'class' => 'form-control' . ($hasError ? ' is-invalid' : ''),
        'required' => $required,
        'aria-invalid' => $hasError ? 'true' : 'false',
    ]) }}
>{{ old($fieldKey, $value) }}</textarea>

@error($fieldKey)
    <div class="invalid-feedback">{{ $message }}</div>
@enderror
