<x-card :title="__('Attachments')" class="mb-3">
    <div class="card-body">
        @foreach ($mr->attachments as $a)
            @if (preg_match('/\.(jpe?g|png|gif|webp)$/i', $a->file_url))
                <a href="{{ $a->file_url }}" target="_blank"><img src="{{ $a->file_url }}" alt="" loading="lazy" class="img-thumbnail me-2 mb-2" style="max-height:120px"></a>
            @else
                <a href="{{ $a->file_url }}" target="_blank" class="btn btn-sm btn-outline-secondary me-2 mb-2">{{ $a->file_name ?? basename($a->file_url) }}</a>
            @endif
        @endforeach
    </div>
</x-card>
