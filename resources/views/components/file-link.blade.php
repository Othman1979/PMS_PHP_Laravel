@props(['url', 'label' => null])
@if ($url)
    <a href="{{ $url }}" target="_blank">{{ $label ?? __('View') }}</a>
@else
    <span class="text-muted">{{ __('NotAttached') }}</span>
@endif
