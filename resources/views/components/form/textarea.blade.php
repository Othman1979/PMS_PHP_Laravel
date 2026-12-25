@props(['name', 'label' => null, 'labelClass' => null, 'value' => null, 'id' => $name, 'wrap' => 'mb-3', 'hint' => null, 'rows' => 3])
@php $key = str_replace(['[]', '[', ']'], ['', '.', ''], $name); @endphp
<x-form.field :$key :$id :$label :$labelClass :$wrap :$hint>
    <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $rows }}" {{ $attributes->class(['form-control', 'is-invalid' => $errors->has($key)]) }}>{{ old($key, $value) }}</textarea>
</x-form.field>
