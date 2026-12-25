<div id="criticalCard" @class(['card border-danger mb-4', 'd-none' => $critical->isEmpty()])>
    <div class="card-header bg-danger text-white"><strong>{{ __('CriticalRequests') }}</strong></div>
    <ul id="criticalList" class="list-group list-group-flush">
        @foreach ($critical as $r)
            <li id="crit-{{ $r->id }}" class="list-group-item d-flex justify-content-between">
                <span><a href="{{ route('requests.show', $r) }}">{{ $r->request_number }}</a> — <span class="c-desc">{{ $r->description }}</span></span>
                {{ $r->status->toBadge() }}
            </li>
        @endforeach
    </ul>
</div>
