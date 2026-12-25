@php
    $needsAttention = array_sum($foodSafety) > 0;
    $branch = array_filter(['branch_id' => $branchId]);
@endphp
<div @class(['card mb-4', 'border-danger' => $needsAttention])>
    <div @class(['card-header d-flex justify-content-between align-items-center', 'bg-danger text-white' => $needsAttention])>
        <strong>{{ __('FoodSafetySection') }}</strong>
        <a @class(['small', 'text-white' => $needsAttention]) href="{{ route('reports.show', ['food-safety', ...$branch]) }}">{{ __('Reports') }}</a>
    </div>
    <ul class="list-group list-group-flush">
        @foreach ([
            ['openFaults', 'OpenFoodSafetyFaults', route('requests.index', ['food_safety' => 1, ...$branch]), 'bg-danger'],
            ['awaitingRelease', 'AwaitingRelease', route('requests.index', ['status' => 'Completed', ...$branch]), 'bg-warning text-dark'],
            ['calibrationExpired', 'Calibration_Expired', route('reports.show', ['calibration', ...$branch]), 'bg-danger'],
            ['calibrationDueSoon', 'Calibration_DueSoon', route('reports.show', ['calibration', ...$branch]), 'bg-warning text-dark'],
            ['awaitingCommissioning', 'AwaitingCommissioning', route('reports.show', ['food-safety', ...$branch]), 'bg-warning text-dark'],
            ['permanentRepairOverdue', 'PermanentRepairOverdue', route('requests.index', ['overdue' => 1, ...$branch]), 'bg-danger'],
        ] as [$key, $label, $url, $class])
            <li class="list-group-item d-flex justify-content-between align-items-center py-2">
                <a class="text-reset text-decoration-none" href="{{ $url }}">{{ __($label) }}</a>
                <span class="badge {{ $foodSafety[$key] > 0 ? $class : 'bg-light text-muted' }}">{{ $foodSafety[$key] }}</span>
            </li>
        @endforeach
    </ul>
</div>
