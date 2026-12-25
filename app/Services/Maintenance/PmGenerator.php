<?php

namespace App\Services\Maintenance;

use App\Enums\RequestStatus;
use App\Models\PreventiveMaintenancePlan;
use App\Models\Priority;
use App\Services\RequestWorkflow;
use Illuminate\Support\Facades\DB;

class PmGenerator
{
    public function __construct(private RequestWorkflow $workflow) {}

    public function generateDue(): int
    {
        return PreventiveMaintenancePlan::query()->due()->pluck('id')->filter($this->generate(...))->count();
    }

    /** Reads the plan again under a lock, so a second run at the same moment finds it already moved on. */
    private function generate(int $planId): bool
    {
        return DB::transaction(function () use ($planId) {
            $plan = PreventiveMaintenancePlan::query()->due()->lockForUpdate()->find($planId);
            if ($plan === null || $plan->requests()->whereNotIn('status', RequestStatus::closedValues())->exists()) {
                return false;
            }

            $this->workflow->create(
                null,
                $plan->equipment,
                $plan->equipment->department_id,
                "[PM] {$plan->task_description_en} / {$plan->task_description_ar}",
                Priority::forPreventive(),
                preventive: true,
                planId: $plan->id,
            );

            return $plan->update(['next_due_date' => today()->addDays($plan->frequency_days)]);
        });
    }
}
