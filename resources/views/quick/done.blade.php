<x-layouts.quick :title="__('Quick_Sent')">
    <div class="quick-done">
        <span class="quick-done-icon">
            <x-icon size="44" stroke="3"><path d="M20 6 9 17l-5-5"/></x-icon>
        </span>
        <h1>{{ __('Quick_Sent') }}</h1>
        <div class="quick-done-number">{{ $mr->request_number }}</div>
        <div class="mb-2">
            {{ $mr->status->toBadge() }}
            {{ $mr->priority->toBadge() }}
        </div>
        <div class="fw-bold">{{ $mr->equipment?->name ?? __('GeneralFault').' — '.$mr->location }}</div>
        <p class="text-muted mt-2">{{ __('Quick_SentHint') }}</p>
        <div class="d-grid gap-2 mt-3">
            <a class="btn btn-primary quick-send" href="{{ route('requests.show', $mr) }}">{{ __('Quick_Track') }}</a>
            @if ($mr->equipment)
                <a class="btn btn-outline-secondary btn-lg" href="{{ route('quick.show', $mr->equipment->code) }}">{{ __('Quick_Another') }}</a>
            @else
                <a class="btn btn-outline-secondary btn-lg" href="{{ route('quick.general') }}">{{ __('Quick_AnotherGeneral') }}</a>
            @endif
            @unless (auth()->user()->isEmployee())
                <a class="btn btn-link" href="{{ route('requests.index') }}">{{ __('MyRequests') }}</a>
            @endunless
        </div>
    </div>

    <x-slot:scripts>
        <script>try { localStorage.removeItem(@js('cmms.draft.report.'.auth()->id().'.'.($mr->equipment_id ?? 0))); } catch { /* storage switched off */ }</script>
    </x-slot:scripts>
</x-layouts.quick>
