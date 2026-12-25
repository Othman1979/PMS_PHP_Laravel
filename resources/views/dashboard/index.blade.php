@php
    $user = auth()->user();
    $channel = $user->canWatchAllRequests() ? 'staff' : 'department.'.$user->department_id;
    $canPoll = $user->can(\App\Enums\Permission::DashboardStats);
    $show = fn (string $widget) => in_array($widget, $widgets, true) && ($widget !== 'food_safety' || $foodSafety !== null);
    $side = array_filter(['status_list', 'food_safety', 'warranty', 'pm'], $show);
@endphp
<x-layouts.app :title="__('Dashboard')">
    <x-page-header title-class="d-flex align-items-center gap-2">
        <x-slot:title>
            {{ __('Dashboard') }}
            @if ($canPoll)
                <span id="liveBadge" class="badge rounded-pill bg-secondary fs-6 fw-normal"><span class="live-dot"></span> <span id="liveText">{{ __('Offline') }}</span></span>
            @endif
        </x-slot:title>
        <div class="d-flex gap-2 align-items-center">
            @if ($branches->isNotEmpty())
                <form method="get" action="{{ route('home') }}">
                    <select name="branch_id" class="form-select" aria-label="{{ __('Branch') }}" onchange="this.form.submit()"><x-form.options :options="$branches" :value="$branchId" :placeholder="__('AllBranches')" /></select>
                </form>
            @endif
            <a class="btn btn-primary text-nowrap" href="{{ route('requests.create') }}">+ {{ __('NewRequest') }}</a>
        </div>
    </x-page-header>

    @includeWhen($show('counters'), 'dashboard.widgets.counters')
    @includeWhen($charts !== null, 'dashboard.widgets.charts')

    <div class="row g-4">
        <div class="{{ $side ? 'col-lg-8' : 'col-12' }}">
            @foreach (array_filter(['today_cards', 'recent', 'critical', 'technicians'], $show) as $widget)
                @include('dashboard.widgets.'.$widget)
            @endforeach
        </div>
        @if ($side)
            <div class="col-lg-4">
                @foreach ($side as $widget)
                    @include('dashboard.widgets.'.$widget)
                @endforeach
            </div>
        @endif
    </div>

    <x-slot:scripts>
        @if ($charts !== null)
            <x-script src="lib/chartjs/chart.umd.js" />
            <x-script src="js/pages/dashboard-charts.js" :config="$charts + [
                'byStatus' => $stats['byStatus'],
                't' => ['created' => __('Created'), 'completed' => __('Completed'), 'open' => __('OpenRequests')],
            ]" />
        @endif
        <x-script src="js/pages/dashboard.js" :config="[
            'channel' => $channel,
            'branchDepartments' => $branchDepartmentIds,
            'statsUrl' => $canPoll ? route('dashboard.stats', array_filter(['branch_id' => $branchId])) : null,
            'now' => $now,
            't' => ['newRequest' => __('NewRequest'), 'updated' => __('RequestUpdated'), 'live' => __('Live'), 'offline' => __('Offline')],
        ]" />
    </x-slot:scripts>
</x-layouts.app>
