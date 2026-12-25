@props(['name', 'label' => null, 'labelClass' => null, 'value' => null, 'id' => $name, 'wrap' => 'mb-3', 'hint' => null])
@php
    $key = str_replace(['[]', '[', ']'], ['', '.', ''], $name);
    $value = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value;
@endphp
<x-form.field :$key :$id :$label :$labelClass :$wrap :$hint>
    <input id="{{ $id }}" name="{{ $name }}" @if ($attributes->get('type') !== 'password') value="{{ old($key, $value) }}" @endif {{ $attributes->class(['form-control', 'is-invalid' => $errors->has($key)]) }}>
</x-form.field>
