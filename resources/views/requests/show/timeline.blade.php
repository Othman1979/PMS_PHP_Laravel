<x-card :title="__('Timeline')">
    <ul class="list-group list-group-flush">
        @foreach ($mr->timeline as $t)
            <li class="list-group-item">
                <div class="d-flex justify-content-between">
                    <span>
                        @if ($t->status_from && $t->status_from === $t->status_to)
                            <span class="badge bg-light text-dark border">{{ $t->changedBy?->isTechnician() ? __('Note') : __('Comments') }}</span>
                        @else
                            @if ($t->status_from)
                                {{ $t->status_from->toBadge() }} <span>{{ app()->getLocale() === 'ar' ? '←' : '→' }}</span>
                            @endif
                            {{ $t->status_to->toBadge() }}
                        @endif
                    </span>
                    <small class="text-muted">{{ $fmt($t->changed_at) }}</small>
                </div>
                <div class="small text-muted">{{ $t->changedBy?->full_name ?? __('System') }}</div>
                @if ($t->note)
                    <div class="mt-1" style="white-space:pre-line">{{ $t->note }}</div>
                @endif
            </li>
        @endforeach
    </ul>
</x-card>
