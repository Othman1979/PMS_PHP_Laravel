@props(['columns', 'rows', 'totals' => []])
@php
    $badgeColors = ['bg-success' => '#107c10', 'bg-danger' => '#c42b1c', 'bg-warning text-dark' => '#9d5d00', 'bg-primary' => '#1c2b45', 'bg-secondary' => '#5a6270', 'bg-dark' => '#141a24', 'bg-info text-dark' => '#0b7285', 'bg-orange' => '#ca5010'];
@endphp
{{-- mPDF cannot pack a table with a cell across several columns. --}}
@if (count($rows) === 0)
<p class="empty">{{ __('NoData') }}</p>
@else
<table @class(['grid', 'dense' => count($columns) > 12]) autosize="1">
    <thead>
        <tr>
            @foreach ($columns as $column)
                <th>{{ $column->label }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @foreach ($rows as $row)
            <tr>
                @foreach ($columns as $column)
                    @php $value = $row[$column->key] ?? null; @endphp
                    @if ($column->type === 'badge' && $value !== null)
                        @php $color = $row[$column->colorKey] ?? ''; $hex = str_starts_with((string) $color, '#') ? $color : ($badgeColors[$color] ?? '#5a6270'); @endphp
                        <td class="center"><span class="badge" style="background:{{ $hex }}">{{ $value }}</span></td>
                    @else
                        <td @class(['num' => $column->isNumeric() || in_array($column->type, ['date', 'link'], true)])>{{ $column->format($value) }}</td>
                    @endif
                @endforeach
            </tr>
        @endforeach
        @if ($totals !== [])
            <tr class="total">
                @foreach ($columns as $column)
                    <td @class(['num' => $column->isNumeric()])>{{ $loop->first ? __('Total') : (isset($totals[$column->key]) ? $column->format($totals[$column->key]) : '') }}</td>
                @endforeach
            </tr>
        @endif
    </tbody>
</table>
@endif
