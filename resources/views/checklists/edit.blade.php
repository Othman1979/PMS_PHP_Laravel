<x-layouts.app :title="__('Edit').' — '.$checklist->localized_name" dialog-size="lg">
    <h2>{{ $checklist->localized_name }}</h2>
    <div class="row g-4">
        <div class="col-lg-5">
            <x-card :title="__('Edit')">
                <div class="card-body">
                    <form action="{{ route('checklists.update', $checklist) }}" method="post">
                        @csrf
                        @method('PUT')
                        <x-form.input name="name_en" :label="__('ChecklistNameEn')" :value="$checklist->name_en" wrap="mb-2" dir="ltr" required maxlength="200" />
                        <x-form.input name="name_ar" :label="__('ChecklistNameAr')" :value="$checklist->name_ar" wrap="mb-2" dir="rtl" required maxlength="200" />
                        <x-form.select name="category" :label="__('Category')" :value="$checklist->category" :options="\App\Enums\EquipmentCategory::cases()" placeholder="—" />
                        <button class="btn btn-primary">{{ __('Save') }}</button>
                        <a href="{{ route('checklists.index') }}" class="btn btn-outline-secondary">{{ __('Back') }}</a>
                    </form>
                </div>
            </x-card>
        </div>
        <div class="col-lg-7">
            <x-card :title="__('Items')">
                <ul class="list-group list-group-flush">
                    @foreach ($checklist->items as $item)
                        <li class="list-group-item d-flex justify-content-between align-items-center">
                            <span>{{ $item->sort_order }}. {{ $item->localized_text }} <small class="text-muted">({{ $item->text_en }})</small></span>
                            <x-delete-button :action="route('checklists.items.destroy', [$checklist, $item])" />
                        </li>
                    @endforeach
                </ul>
                <div class="card-body border-top">
                    <form action="{{ route('checklists.items.store', $checklist) }}" method="post" class="row g-2">
                        @csrf
                        <div class="col-md-6"><input name="text_en" value="{{ old('text_en') }}" class="form-control form-control-sm" dir="ltr" placeholder="{{ __('ItemTextEn') }}" required maxlength="500"></div>
                        <div class="col-md-5"><input name="text_ar" value="{{ old('text_ar') }}" class="form-control form-control-sm" dir="rtl" placeholder="{{ __('ItemTextAr') }}" required maxlength="500"></div>
                        <div class="col-md-1"><button class="btn btn-sm btn-primary w-100">+</button></div>
                    </form>
                </div>
            </x-card>
        </div>
    </div>
</x-layouts.app>
