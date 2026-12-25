@props(['rows'])
{{-- Follows the table it belongs to; js/pages/long-list.js adds the next rows when this link comes near. --}}
@if ($rows->hasMorePages())
    <div class="text-center"><a class="btn btn-outline-secondary" href="{{ $rows->nextPageUrl() }}" data-more-rows>{{ __('ShowMore') }}</a></div>
@endif
