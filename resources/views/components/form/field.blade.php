@props(['key', 'id', 'label' => null, 'labelClass' => null, 'wrap' => 'mb-3', 'hint' => null])
@if ($wrap !== false)<div @class([$wrap])>@endif
    @if ($label)<label @class(['form-label', $labelClass]) for="{{ $id }}">{{ $label }}</label>@endif
    {{ $slot }}
    @error($key)<span class="text-danger small">{{ $message }}</span>@enderror
    @if ($hint)<div class="form-text">{{ $hint }}</div>@endif
@if ($wrap !== false)</div>@endif
