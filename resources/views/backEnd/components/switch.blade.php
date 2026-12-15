{{--
    backEnd::switch - an on/off control with a label that is part of the
    control, not a floating word beside it.

    The controller reads an unchecked box as false; no hidden "0" input is
    emitted, because a hidden 0 plus a checked 1 makes the request carry both
    values and leaves the interpretation to whichever one wins.
--}}
@props([
    'name',
    'label' => 'Enabled',
    'checked' => false,
    'value' => '1',
    'id' => null,
    // Some tables read better with the toggle alone (for example the AI
    // features list, where every row is a toggle). The label is then kept
    // for screen readers instead of being dropped, so the switch still has
    // an accessible name.
    'labelHidden' => false,
])

@php
    $fieldId = $id ?: 'switch-' . \Illuminate\Support\Str::slug($name, '-');
    $isChecked = (bool) old($name, $checked);
    $labelClass = $labelHidden ? 'form-check-label visually-hidden' : 'form-check-label';
@endphp

<div class="form-check form-switch">
    <input class="form-check-input" type="checkbox" role="switch"
           name="{{ $name }}" id="{{ $fieldId }}" value="{{ $value }}"
           @checked($isChecked)>
    <label class="{{ $labelClass }}" for="{{ $fieldId }}">{{ $label }}</label>
</div>
