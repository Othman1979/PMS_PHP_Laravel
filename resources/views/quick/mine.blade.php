<x-layouts.quick :title="__('MyRequests')">
    <h2 class="quick-step-title">{{ __('MyRequests') }}</h2>
    @if ($requests->isEmpty())
        <div class="text-muted">{{ __('Quick_NoRequests') }}</div>
    @else
        <x-quick-request-list :$requests />
        {{ $requests->links() }}
    @endif
    <a href="{{ route('quick.find') }}" class="btn btn-outline-secondary w-100">{{ __('QuickRequest') }}</a>
</x-layouts.quick>
