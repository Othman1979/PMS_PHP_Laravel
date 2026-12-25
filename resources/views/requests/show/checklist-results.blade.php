<x-card :title="__('ChecklistResults')" class="mb-3">
    <div class="table-responsive">
        <table class="table mb-0">
            <tbody>
                @foreach ($mr->checklistResults as $c)
                    <tr>
                        <td>{{ $c->checklistItem?->localized_text }}</td>
                        <td><span class="badge {{ $c->is_compliant ? 'bg-success' : 'bg-danger' }}">{{ $c->is_compliant ? __('Compliant') : __('NotCompliant') }}</span></td>
                        <td>{{ $c->note }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-card>
