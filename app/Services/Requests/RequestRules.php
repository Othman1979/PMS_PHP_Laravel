<?php

namespace App\Services\Requests;

use App\Models\Priority;
use App\Models\User;
use App\Services\FileUploadService;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

class RequestRules
{
    /** @return array<string, list<mixed>> a fault reported from the quick screen or the phone */
    public static function quickEntry(): array
    {
        return [
            'description' => ['required', 'string', 'max:2000'],
            'priority_id' => ['nullable', self::active('priorities')->where(fn ($query) => $query
                ->where('show_in_quick', true)->orWhere('id', Priority::default()->id))],
            'fault_type_id' => ['nullable', self::active('fault_types')],
            'food_safety_impact' => ['nullable', 'boolean'],
            'photo' => ['nullable', 'image', ...FileUploadService::rules()],
        ];
    }

    /** @return array<string, list<mixed>> */
    public static function postpone(): array
    {
        return [
            'postpone_reason_id' => ['nullable', 'integer', self::active('postpone_reasons')],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, list<mixed>> */
    public static function completion(): array
    {
        return [
            'fault_type_id' => ['nullable', self::active('fault_types')],
            'fault_cause_id' => ['nullable', self::active('fault_causes')],
            'repair_action_id' => ['nullable', 'integer', self::active('repair_actions')],
            'resolution_notes' => ['nullable', 'string', 'max:2000'],
            'worked_technician_ids' => ['nullable', 'array', 'min:1', 'max:100'],
            'worked_technician_ids.*' => ['required', 'integer', 'distinct'],
            'technician_notes' => ['nullable', 'string', 'max:2000'],
            'cost_labor' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'parts' => ['nullable', 'array'],
            'parts.*.spare_part_id' => ['nullable', 'required_with:parts.*.quantity', 'integer', 'exists:spare_parts,id'],
            'parts.*.quantity' => ['nullable', 'required_with:parts.*.spare_part_id', 'integer', 'min:1'],
            'check' => ['nullable', 'array'],
            'check.*' => ['boolean'],
            'check_note' => ['nullable', 'array'],
            'check_note.*' => ['nullable', 'string', 'max:1000'],
            'is_temporary_repair' => ['nullable', 'boolean'],
            'permanent_repair_due' => ['nullable', 'required_if_accepted:is_temporary_repair', 'date', 'after:'.today()->toDateString()],
        ];
    }

    public static function assignableTechnician(): Exists
    {
        return self::active('users')->whereIn('role', User::assignableRoles())->where(fn ($query) => $query->where('is_developer', false));
    }

    public static function active(string $table): Exists
    {
        return Rule::exists($table, 'id')->where('is_active', true);
    }
}
