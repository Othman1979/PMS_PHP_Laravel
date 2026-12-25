@props(['options', 'value' => null, 'text' => 'localized_name', 'placeholder' => null])
@php $selected = (string) ($value instanceof \BackedEnum ? $value->value : $value); @endphp
@if ($placeholder !== null)<option value="">{{ $placeholder }}</option>@endif
@foreach ($options as $key => $option)
    @php
        [$optionValue, $optionText] = match (true) {
            $option instanceof \BackedEnum => [$option->value, $option->label()],
            $option instanceof \Illuminate\Database\Eloquent\Model => [$option->getKey(), $text instanceof \Closure ? $text($option) : $option->{$text}],
            default => [$key, $option],
        };
    @endphp
    <option value="{{ $optionValue }}" @selected($selected === (string) $optionValue)>{{ $optionText }}</option>
@endforeach
