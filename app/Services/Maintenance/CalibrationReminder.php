<?php

namespace App\Services\Maintenance;

use App\Enums\CalibrationStatus;
use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Equipment;
use App\Models\User;
use App\Services\WebPushService;

class CalibrationReminder
{
    public function __construct(private readonly WebPushService $push) {}

    public function send(int $dueSoonDays = 30): int
    {
        $recipients = User::activeIds(Role::Admin, Role::Coordinator, Role::FoodSafety);
        $devices = Equipment::query()->measuringDevices()->get()
            ->filter(fn (Equipment $equipment) => $equipment->calibrationStatus($dueSoonDays)->needsAttention());

        foreach ($devices as $equipment) {
            $status = $equipment->calibrationStatus($dueSoonDays);
            $this->push->sendLocalized($recipients, fn () => [
                __($status === CalibrationStatus::Expired ? 'Push_CalibrationExpiredTitle' : 'Push_CalibrationDueTitle'),
                "{$equipment->code} - {$equipment->name} — ".($equipment->next_calibration_date?->format('Y-m-d') ?? __('Calibration_Missing')),
            ], route('equipment.show', $equipment, false), 'calibration-'.$equipment->id);
            ActivityLog::record('calibration_reminder', $equipment, $equipment->code.' — '.$status->value);
        }

        return $devices->count();
    }
}
