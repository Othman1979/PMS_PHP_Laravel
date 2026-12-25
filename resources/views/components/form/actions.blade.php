@props(['cancel', 'label' => null])
<button type="submit" class="btn btn-primary">{{ $label ?? __('Save') }}</button>
<a href="{{ $cancel }}" class="btn btn-outline-secondary">{{ __('Cancel') }}</a>
