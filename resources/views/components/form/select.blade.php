@props(['name', 'label' => null, 'labelClass' => null, 'options' => [], 'text' => 'localized_name', 'value' => null, 'placeholder' => null, 'id' => $name, 'wrap' => 'mb-3', 'hint' => null])
@php
    $key = str_replace(['[]', '[', ']'], ['', '.', ''], $name);
    $value = $value instanceof \BackedEnum ? $value->value : $value;
@endphp
<x-form.field :$key :$id :$label :$labelClass :$wrap :$hint>
    <select id="{{ $id }}" name="{{ $name }}" {{ $attributes->class(['form-select', 'is-invalid' => $errors->has($key)]) }}>
        <x-form.options :$options :$text :$placeholder :value="old($key, $value)" />
        {{ $slot }}
    </select>
</x-form.field>
