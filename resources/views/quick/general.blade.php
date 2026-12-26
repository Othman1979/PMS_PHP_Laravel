<x-layouts.quick :title="__('GeneralFault')">
    <h1 class="quick-step-title">{{ __('GeneralFault') }}</h1>
    <p class="text-muted">{{ __('GeneralFaultHint') }}</p>
    <form method="post" action="{{ route('quick.general.store') }}" enctype="multipart/form-data" data-draft="cmms.draft.report.{{ auth()->id() }}.0">
        @csrf
        @include('quick._draft-notice')
        <section class="quick-step">
            <x-form.select name="department_id" :label="__('Department')" :options="$departments" :value="$defaultDepartment" :placeholder="__('Department')" required />
            <x-form.input name="location" :label="__('FaultLocation')" required maxlength="255" placeholder="{{ __('FaultLocationHint') }}" />
            <x-form.textarea name="description" :label="__('Description')" :wrap="false" class="quick-text" required maxlength="2000" />
        </section>
        <section class="quick-step">
            <h2 class="quick-step-title">{{ __('Priority') }}</h2>
            <div class="quick-prios">
                @foreach ($priorities as $priority)
                    <label class="quick-prio" style="--prio-color: {{ $priority->color }}">
                        <input type="radio" name="priority_id" value="{{ $priority->id }}" @checked((int) old('priority_id', $defaultPriority->id) === $priority->id)>
                        <span class="quick-prio-dot"></span>
                        <span class="quick-prio-title">{{ $priority->label() }}</span>
                    </label>
                @endforeach
            </div>
            <x-form.check name="food_safety_impact" :label="__('FoodSafetyImpactQuestion')" :switch="false" wrap="mt-3" />
        </section>
        <section class="quick-step">
            <x-form.file name="photo" :label="__('AttachFiles').' — '.__('Optional')" :wrap="false" accept="image/*" />
        </section>
        <button class="btn btn-primary quick-send w-100" type="submit">{{ __('Submit') }}</button>
        <a class="btn btn-link w-100 mt-2" href="{{ route('quick.find') }}">{{ __('Back') }}</a>
    </form>

    <x-slot:scripts>
        <x-script src="js/pages/quick-draft.js" :config="['offline' => __('OfflineReportKept')]" />
    </x-slot:scripts>
</x-layouts.quick>
