<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
        <strong>{{ __('QrCode') }}</strong>
        <a class="btn btn-sm btn-warning fw-bold" href="{{ route('equipment.labels', ['id' => $equipment->id]) }}" target="_blank">{{ __('PrintLabel') }}</a>
    </div>
    <div class="card-body d-flex gap-3 align-items-center">
        <img src="{{ route('equipment.qr', $equipment) }}" alt="QR" width="132" height="132">
        <div class="small">
            <div class="text-muted mb-2">{{ __('QrHint') }}</div>
            <a href="{{ $quickUrl }}" target="_blank" class="text-break">{{ $quickUrl }}</a>
        </div>
    </div>
</div>
