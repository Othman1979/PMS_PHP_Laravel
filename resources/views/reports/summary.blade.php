<x-layouts.app :title="$report->title()">
    <x-slot:styles>
        <link rel="stylesheet" href="{{ \App\Support\Asset::url('css/reports.css') }}">
    </x-slot:styles>

    <x-page-header :title="__('Reports')" class="flex-wrap gap-2">
        @include('reports._toolbar', ['printsPage' => true])
    </x-page-header>

    @include('reports._tabs')
    @include('reports._filters')

    <div class="report-print-head d-none"><div class="fw-bold">{{ \App\Support\Branding::fullName() }}</div><h2>{{ $report->title() }}</h2>
        <div class="text-muted small">@foreach ($filters->describe() as $label => $value)<span class="me-3">{{ $label }}: {{ $value }}</span>@endforeach</div>
    </div>

    <div class="row g-3 mb-3 report-cards">
        @foreach ($cards as $card)
            <div class="col-6 col-md-4 col-xl-2">
                <div class="card text-center h-100 {{ $card['tone'] ? 'border-'.$card['tone'] : '' }}"><div class="card-body py-3">
                    <div class="{{ strlen((string) $card['value']) > 9 ? 'fs-4' : 'fs-2' }} fw-semibold text-nowrap">{{ $card['value'] }}</div><div class="small text-muted">{{ $card['label'] }}</div>
                </div></div>
            </div>
        @endforeach
    </div>

    <div class="row g-3 report-sections">
        @foreach ($sections as $section)
            <div class="col-md-6 col-xl-4">
                <div class="card h-100">
                    <div class="card-header">{{ $section['title'] }}</div>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0 report-mini">
                            <thead><tr>
                                @foreach ($section['columns'] as $c)
                                    <th @class(['text-end' => $c->isNumeric()])>{{ $c->label }}</th>
                                @endforeach
                            </tr></thead>
                            <tbody>
                                @forelse ($section['rows']->take($shownRows) as $row)
                                    <tr>
                                        @foreach ($section['columns'] as $c)
                                            <td @class(['text-end num' => $c->isNumeric()])>{{ $c->format($row[$c->key] ?? null) }}</td>
                                        @endforeach
                                    </tr>
                                @empty
                                    <x-empty-row :cols="count($section['columns'])" />
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if ($section['rows']->count() > $shownRows)
                        <div class="card-footer small text-muted">{{ __('MoreRowsInExcel', ['count' => number_format($section['rows']->count() - $shownRows)]) }}</div>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
</x-layouts.app>
