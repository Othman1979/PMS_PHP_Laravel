<?php

namespace App\Http\Controllers\Settings;

use App\Models\Priority;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class PriorityController extends LookupController
{
    protected function blank(): Model
    {
        return new Priority(['is_active' => true, 'show_in_quick' => true, 'color' => '#0d6efd', 'rank' => (int) Priority::query()->max('rank') + 1]);
    }

    /** @return array<string, mixed> */
    protected function validated(Request $request, ?Model $item): array
    {
        $data = $request->validate([
            'name_en' => ['required', 'string', 'max:60'],
            'name_ar' => ['required', 'string', 'max:60'],
            'hint_en' => ['nullable', 'string', 'max:120'],
            'hint_ar' => ['nullable', 'string', 'max:120'],
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'rank' => ['required', 'integer', 'min:0', 'max:99'],
            'sla_hours' => ['nullable', 'integer', 'min:1', 'max:8760'],
        ]);
        foreach (['is_default', 'is_critical', 'show_in_quick', 'is_active'] as $flag) {
            $data[$flag] = $request->boolean($flag);
        }
        if ($data['is_default']) {
            $data['is_active'] = true;
            Priority::query()->when($item, fn (Builder $q) => $q->whereKeyNot($item->getKey()))->update(['is_default' => false]);
        }

        return $data;
    }
}
