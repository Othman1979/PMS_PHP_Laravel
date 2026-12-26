<div class="card mb-3 d-lg-none">
    <div class="card-body">
        <div class="fw-semibold">{{ $mr->equipment?->name ?? __('GeneralFault') }}</div>
        <div class="small text-muted mb-2">{{ implode(' · ', array_filter([$mr->department?->localized_name, $mr->equipment?->location ?? $mr->location])) }}</div>
        <div style="white-space:pre-line">{{ $mr->description }}</div>
        @foreach ($mr->attachments->filter->isImage()->take(3) as $photo)
            <a href="{{ $photo->file_url }}" target="_blank"><img src="{{ $photo->file_url }}" alt="" loading="lazy" class="img-thumbnail me-1 mt-2" style="max-height:120px"></a>
        @endforeach
    </div>
</div>
