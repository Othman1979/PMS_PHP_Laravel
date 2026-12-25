<div class="row g-3 mb-4">
    @foreach ([
        'chart_trend' => ['chartTrend', 'Trend30Days'],
        'chart_status' => ['chartStatus', 'RequestsByStatus'],
        'chart_aging' => ['chartAging', 'AgingOpenRequests'],
        'chart_department' => ['chartDept', 'OpenByDepartment'],
    ] as $widget => [$id, $title])
        @if ($show($widget))
            <div class="col-md-6 col-lg">
                <x-card :title="__($title)" class="h-100">
                    <div class="card-body"><div class="chart-box"><canvas id="{{ $id }}"></canvas></div></div>
                </x-card>
            </div>
        @endif
    @endforeach
</div>
