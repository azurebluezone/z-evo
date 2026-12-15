{{--
    backEnd::input - the admin's one text field.

    A field is not just an <input>: it needs a label tied to the control with
    for/id, the previous value after a failed submit, the validation message
    directly beneath it. Those four things were retyped by hand on every form,
    and the copies had drifted (labels without `for`, errors printed in a
    different position, ids missing entirely).

    There is no hint/subtitle slot: the admin kit keeps a label and its control
    only, so a sentence under a field cannot drift back in.

    Usage
        <x-admin.input name="api_key" label="API key" :value="$courier->api_key" required />

    Props
        name         string  field name; also the default id and the error key
        label        string  visible label
        type         string  text (default) | email | password | url | number | date | color | file
        value        mixed   current value; old() wins after a failed submit
        id           string  override the generated id
        required     bool    adds the required attribute and a * marker
        placeholder  string  accepted for compatibility, never rendered
        autocomplete string

    Any other attribute (readonly, min, max, step, data-*) is passed through.
--}}
@props([
    'name',
    'label',
    'type' => 'text',
    'value' => null,
    'id' => null,
    'required' => false,
    'placeholder' => null,
    'autocomplete' => null,
])

{{-- A placeholder is consumed and deliberately NOT rendered: the admin keeps a
     label and its control only, so no field can carry hint text inside the box. --}}

@php
    $fieldId = $id ?: 'field-' . \Illuminate\Support\Str::slug($name, '-');
    // The form posts seo_meta[meta_title]; Laravel validates and re-flashes it
    // as seo_meta.meta_title. Resolving both here keeps the old value and the
    // error message attached to the control instead of silently disappearing.
    $fieldKey = rtrim(str_replace(['[', ']'], ['.', ''], $name), '.');
    $fieldValue = old($fieldKey, $value);
    $hasError = $errors->has($fieldKey);
@endphp

<label for="{{ $fieldId }}" class="form-label">
    {{ $label }}@if($required)<span class="text-danger ms-1" aria-hidden="true">*</span>@endif
</label>

<input
    {{ $attributes->merge([
        'type' => $type,
        'name' => $name,
        'id' => $fieldId,
        'value' => $fieldValue,
        'class' => 'form-control' . ($hasError ? ' is-invalid' : ''),
        'autocomplete' => $autocomplete,
        'required' => $required,
        'aria-invalid' => $hasError ? 'true' : 'false',
    ]) }}
>

@error($fieldKey)
    <div class="invalid-feedback">{{ $message }}</div>
@enderror
