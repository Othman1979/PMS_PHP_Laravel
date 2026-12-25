<x-layouts.app :title="__('ImportEquipment')">
    <h2>{{ __('ImportEquipment') }}</h2>

    <ol class="import-steps">
        <li>{!! __('Import_Step1', ['link' => '<a href="'.route('equipment.import.template').'" data-no-dialog download>'.e(__('DownloadTemplate')).'</a>']) !!}</li>
        <li>{{ __('Import_Step2') }}</li>
        <li>{{ __('Import_Step3') }}</li>
    </ol>

    <form method="post" enctype="multipart/form-data" action="{{ route('equipment.import.preview') }}">
        @csrf
        <x-form.file name="file" :label="__('Import_File')" accept=".xlsx,.xls" required />
        <div class="d-flex gap-2">
            <button class="btn btn-primary">{{ __('Import_Preview') }}</button>
            <a class="btn btn-outline-secondary" href="{{ route('equipment.index') }}">{{ __('Cancel') }}</a>
        </div>
    </form>
</x-layouts.app>
