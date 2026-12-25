@php
    $isEdit = $item->exists;
    $title = ($isEdit ? __('Edit') : __('Add')).' — '.__($titleKey);
@endphp
<x-layouts.app :title="$title">
    <h2>{{ $title }}</h2>
    <div class="row">
        <div class="col-lg-6">
            <form method="post" action="{{ $isEdit ? route($prefix.'.update', $item) : route($prefix.'.store') }}">
                @csrf
                @if ($isEdit) @method('put') @endif
                <x-form.input name="name_ar" :label="__('NameAr')" :value="$item->name_ar" dir="rtl" required maxlength="100" />
                <x-form.input name="name_en" :label="__('NameEn')" :value="$item->name_en" dir="ltr" required maxlength="100" />
                @if ($prefix === 'priorities')
                    <x-form.input name="hint_ar" :label="__('HintAr')" :value="$item->hint_ar" dir="rtl" maxlength="120" placeholder="{{ __('PriorityHintPlaceholder') }}" />
                    <x-form.input name="hint_en" :label="__('HintEn')" :value="$item->hint_en" dir="ltr" maxlength="120" />
                    <div class="row g-3 mb-3">
                        <x-form.input name="color" :label="__('Color')" :value="$item->color" wrap="col-6" type="color" class="form-control-color w-100" />
                        <x-form.input name="rank" :label="__('Rank')" :value="$item->rank" wrap="col-6" type="number" min="0" max="99" required :hint="__('RankHint')" />
                        <x-form.input name="sla_hours" :label="__('SlaHours')" :value="$item->sla_hours" wrap="col-12" type="number" min="1" max="8760" :hint="__('SlaHoursHint')" />
                    </div>
                    @foreach (['is_default' => 'Default', 'is_critical' => 'CriticalFlag', 'show_in_quick' => 'ShowInQuick'] as $flag => $label)
                        <x-form.check :name="$flag" :checked="$item->{$flag}" wrap="mb-2">{{ __($label) }} <span class="text-muted small">{{ __($label.'_Hint') }}</span></x-form.check>
                    @endforeach
                @else
                    <x-form.input name="sort_order" :label="__('SortOrder')" :value="$item->sort_order ?? 0" type="number" min="0" max="999" />
                @endif
                <x-form.check name="is_active" :label="__('Active')" :checked="$item->is_active" />
                <x-form.actions :cancel="route($prefix.'.index')" />
            </form>
        </div>
    </div>
</x-layouts.app>
