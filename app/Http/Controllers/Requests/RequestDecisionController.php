<?php

namespace App\Http\Controllers\Requests;

use App\Enums\RequestStatus;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\MaintenanceRequest;
use App\Models\User;
use App\Services\Requests\RequestRules;
use App\Services\RequestWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RequestDecisionController extends Controller
{
    public function __construct(private RequestWorkflow $workflow) {}

    public function comment(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:1000']]);
        $open = $maintenanceRequest->status !== RequestStatus::Cancelled;
        if ($open) {
            $this->workflow->comment($maintenanceRequest, $request->user(), $data['note']);
        }

        return $this->toRequest($maintenanceRequest, $open);
    }

    public function review(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        $open = in_array($maintenanceRequest->status, [RequestStatus::New, RequestStatus::Reopened], true);
        if ($open) {
            $this->workflow->transition($maintenanceRequest, RequestStatus::UnderReview, $request->user());
        }

        return $this->toRequest($maintenanceRequest, $open);
    }

    public function assign(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        $data = $request->validate([
            'technician_id' => ['required', RequestRules::assignableTechnician()],
            'technician_ids' => ['nullable', 'array', 'max:100'],
            'technician_ids.*' => ['required', 'integer', 'distinct', RequestRules::assignableTechnician()],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $open = in_array($maintenanceRequest->status, MaintenanceRequest::ASSIGNABLE, true);
        if ($open) {
            DB::transaction(function () use ($maintenanceRequest, $request, $data) {
                $this->workflow->assign($maintenanceRequest, User::findOrFail($data['technician_id']), $request->user(), $data['note'] ?? null);
                if (! empty($data['technician_ids'])) {
                    $this->workflow->updateTeam($maintenanceRequest, $request->user(), $data['technician_ids']);
                }
            });
        }

        return $this->toRequest($maintenanceRequest, $open);
    }

    public function team(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        $data = $request->validate([
            'technician_ids' => ['nullable', 'array', 'max:100'],
            'technician_ids.*' => ['required', 'integer', 'distinct'],
            'lead_id' => ['nullable', 'integer'],
        ]);
        $this->workflow->updateTeam($maintenanceRequest, $request->user(), $data['technician_ids'] ?? [], isset($data['lead_id']) ? (int) $data['lead_id'] : null);

        return $this->toRequest($maintenanceRequest);
    }

    public function laborCost(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        $data = $request->validate(['cost_labor' => ['required', 'numeric', 'min:0', 'max:9999999']]);
        if ($maintenanceRequest->status === RequestStatus::Cancelled) {
            return $this->toRequest($maintenanceRequest, false);
        }

        $maintenanceRequest->update($data);
        ActivityLog::record('request_labor_cost', $maintenanceRequest,
            $maintenanceRequest->request_number.': '.number_format((float) $data['cost_labor'], 2));

        return $this->toRequest($maintenanceRequest)->with('ok', __('Saved'));
    }

    public function confirm(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        abort_unless($maintenanceRequest->isRequesterSide($request->user()), 403);
        $note = $request->validate(['note' => ['nullable', 'string', 'max:1000']])['note'] ?? null;
        $open = $maintenanceRequest->status === RequestStatus::Completed;
        if ($open) {
            $this->workflow->confirm($maintenanceRequest, $request->user(), $request->boolean('resolved'), $note);
        }

        return $this->toRequest($maintenanceRequest, $open);
    }

    public function close(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        return $this->toRequest($maintenanceRequest, $this->workflow->close($maintenanceRequest, $request->user()));
    }

    public function release(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        abort_unless($maintenanceRequest->canRelease($request->user()), 403);
        if ($maintenanceRequest->status !== RequestStatus::Completed || ! $maintenanceRequest->requiresRelease() || $maintenanceRequest->isReleased()) {
            return $this->toRequest($maintenanceRequest, false);
        }

        $data = $request->validate([
            'release' => ['nullable', 'array'],
            'release.*' => ['boolean'],
            'release_notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->workflow->release($maintenanceRequest, $request->user(), $data['release'] ?? [], $data['release_notes'] ?? null);

        return $this->toRequest($maintenanceRequest)->with('ok', __('ReleaseSigned'));
    }

    public function foodSafety(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        $data = $request->validate([
            'affected_product' => ['nullable', 'string', 'max:500'],
            'food_safety_decision' => ['required', 'string', 'max:1000'],
        ]);
        $this->workflow->recordFoodSafetyDecision($maintenanceRequest, $request->user(), $data['affected_product'] ?? null, $data['food_safety_decision']);

        return $this->toRequest($maintenanceRequest)->with('ok', __('Saved'));
    }

    public function reopen(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        abort_unless($maintenanceRequest->canReopen($request->user()), 403);
        $note = $request->validate(['note' => ['nullable', 'string']])['note'] ?? null;
        $this->workflow->reopen($maintenanceRequest, $request->user(), $note);

        return $this->toRequest($maintenanceRequest);
    }

    public function cancel(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        abort_unless($maintenanceRequest->canCancel($request->user()), 403);
        $data = $request->validate(['note' => ['required', 'string', 'max:1000']], ['note.required' => __('CancelReasonRequired')]);
        $this->workflow->cancel($maintenanceRequest, $request->user(), $data['note']);

        return $this->toRequest($maintenanceRequest);
    }
}
