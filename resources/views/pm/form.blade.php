@php $isEdit = $plan->exists; @endphp
<x-layouts.app :title="$isEdit ? __('EditPlan') : __('AddPlan')">
    <h2>{{ $isEdit ? __('EditPlan') : __('AddPlan') }}</h2>
    <div class="row">
        <div class="col-lg-6">
            <form method="post" action="{{ $isEdit ? route('pm.update', $plan) : route('pm.store') }}">
                @csrf
                @if ($isEdit) @method('PUT') @endif
                <x-form.select name="equipment_id" :label="__('Equipment')" :value="$plan->equipment_id" :options="$equipment" :text="fn ($e) => $e->code.' - '.$e->name" required />
                <x-form.select name="strategy" :label="__('Strategy')" :value="$plan->strategy" :options="\App\Enums\PmStrategy::cases()" />
                <x-form.input name="task_description_en" :label="__('TaskDescriptionEn')" :value="$plan->task_description_en" dir="ltr" required maxlength="500" />
                <x-form.input name="task_description_ar" :label="__('TaskDescriptionAr')" :value="$plan->task_description_ar" dir="rtl" required maxlength="500" />
                <x-form.input name="frequency_days" :label="__('FrequencyDays')" :value="$plan->frequency_days" type="number" min="1" required />
                <x-form.input name="next_due_date" :label="__('NextDueDate')" :value="$plan->next_due_date" type="date" required />
                <x-form.select name="checklist_id" :label="__('LinkedChecklist')" :value="$plan->checklist_id" :options="$checklists" :placeholder="__('None')" />
                <x-form.check name="is_active" :label="__('IsActive')" :checked="$plan->is_active" :switch="false" />
                <x-form.actions :cancel="route('pm.index')" />
            </form>
        </div>
    </div>
</x-layouts.app>
