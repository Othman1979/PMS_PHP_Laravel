<form method="post" action="{{ route('requests.bulk') }}" id="bulkForm" class="bulk-bar d-none align-items-center gap-2 flex-wrap mb-2" onsubmit="return confirm(@js(__('AreYouSure')))">
    @csrf
    <span class="fw-semibold"><span id="bulkCount">0</span> {{ __('Selected') }}</span>
    <select name="action" class="form-select form-select-sm w-auto" id="bulkAction" required>
        <option value="assign">{{ __('BulkAssign') }}</option>
        <option value="cancel">{{ __('BulkCancel') }}</option>
        <option value="close">{{ __('BulkClose') }}</option>
    </select>
    <span id="bulkTech">
        <select name="technician_id" class="form-select form-select-sm w-auto" required><x-form.options :options="$technicians" text="full_name" :placeholder="__('Technician')" /></select>
    </span>
    <input name="note" class="form-control form-control-sm w-auto" placeholder="{{ __('NoteOptional') }}" data-reason="{{ __('CancelReason') }}" maxlength="1000">
    <button class="btn btn-sm btn-primary">{{ __('Apply') }}</button>
    <button type="button" class="btn btn-sm btn-link" id="bulkClear">{{ __('Cancel') }}</button>
</form>
