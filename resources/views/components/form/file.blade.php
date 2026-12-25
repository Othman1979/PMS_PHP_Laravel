@props(['name', 'label' => null, 'labelClass' => null, 'current' => null, 'currentLabel' => null, 'id' => $name, 'wrap' => 'mb-3', 'hint' => null])
@php $key = str_replace(['[]', '[', ']'], ['', '.', ''], $name); @endphp
<x-form.field :$key :$id :$label :$labelClass :$wrap :$hint>
    <input id="{{ $id }}" type="file" name="{{ $name }}" {{ $attributes->class(['form-control', 'is-invalid' => $errors->has($key)]) }}>
    @if ($current)<a href="{{ $current }}" target="_blank" class="small">{{ $currentLabel ?? __('View') }}</a>@endif
</x-form.field>
