@php $isPriority = $prefix === 'priorities'; @endphp
<x-layouts.app :title="__($titleKey)">
    <x-page-header :title="__($titleKey)">
        <a class="btn btn-primary" href="{{ route($prefix.'.create') }}">+ {{ __('Add') }}</a>
    </x-page-header>
    <p class="text-muted small">{{ __($titleKey.'_Hint') }}</p>
    <div class="table-responsive">
        <table class="table table-hover align-middle">
            <thead>
                <tr>
                    @if ($isPriority)<th></th>@endif
                    <th>{{ __('NameAr') }}</th><th>{{ __('NameEn') }}</th>
                    @if ($isPriority)
                        <th>{{ __('Rank') }}</th><th>{{ __('Options') }}</th>
                    @else
                        <th>{{ __('SortOrder') }}</th>
                    @endif
                    <th>{{ __('Requests') }}</th><th>{{ __('Status') }}</th><th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($items as $item)
                    <tr>
                        @if ($isPriority)
                            <td>{{ $item->toBadge() }}</td>
                        @endif
                        <td dir="rtl">{{ $item->name_ar }}@if ($isPriority && $item->hint_ar) <div class="small text-muted">{{ $item->hint_ar }}</div>@endif</td>
                        <td dir="ltr">{{ $item->name_en }}@if ($isPriority && $item->hint_en) <div class="small text-muted">{{ $item->hint_en }}</div>@endif</td>
                        @if ($isPriority)
                            <td>{{ $item->rank }}</td>
                            <td class="small">
                                @if ($item->is_default)<span class="badge bg-primary">{{ __('Default') }}</span>@endif
                                @if ($item->is_critical)<span class="badge bg-danger">{{ __('CriticalFlag') }}</span>@endif
                                @if ($item->show_in_quick)<span class="badge bg-secondary">{{ __('ShowInQuick') }}</span>@endif
                            </td>
                        @else
                            <td>{{ $item->sort_order }}</td>
                        @endif
                        <td>{{ $item->requests_count }}</td>
                        <td><x-active-badge :active="$item->is_active" /></td>
                        <td class="text-nowrap">
                            <a class="btn btn-sm btn-outline-secondary" href="{{ route($prefix.'.edit', $item) }}">{{ __('Edit') }}</a>
                            @if ($item->requests_count === 0)
                                <x-delete-button :action="route($prefix.'.destroy', $item)" />
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-empty-row cols="8" />
                @endforelse
            </tbody>
        </table>
    </div>
</x-layouts.app>
