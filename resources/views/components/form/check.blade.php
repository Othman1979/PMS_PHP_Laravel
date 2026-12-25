@props(['name', 'label' => null, 'labelClass' => null, 'checked' => false, 'value' => null, 'id' => $name, 'wrap' => 'mb-3', 'hint' => null, 'switch' => true])
<div @class(['form-check', 'form-switch' => $switch, $wrap])>
    @if ($value === null)<input type="hidden" name="{{ $name }}" value="0">@endif
    <input id="{{ $id }}" type="checkbox" name="{{ $name }}" value="{{ $value ?? 1 }}" {{ $attributes->class(['form-check-input']) }} @checked($value === null ? old($name, $checked) : $checked)>
    <label @class(['form-check-label', $labelClass]) for="{{ $id }}">{{ $label ?? $slot }}</label>
    @if ($hint)<div class="form-text">{{ $hint }}</div>@endif
</div>
