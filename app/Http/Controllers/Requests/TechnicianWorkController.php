<?php

namespace App\Http\Controllers\Requests;

use App\Enums\RequestStatus;
use App\Http\Controllers\Controller;
use App\Models\MaintenanceRequest;
use App\Services\Requests\RequestRules;
use App\Services\RequestWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TechnicianWorkController extends Controller
{
    public function __construct(private RequestWorkflow $workflow) {}

    public function participate(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        $this->workflow->confirmParticipation($maintenanceRequest, $request->user());

        return redirect()->route('requests.show', $maintenanceRequest);
    }

    public function step(Request $request, MaintenanceRequest $maintenanceRequest, string $step): RedirectResponse
    {
        abort_unless($maintenanceRequest->isLeadTechnician($request->user()), 403);
        $data = $request->validate($step === 'wait-parts' ? RequestRules::postpone() : ['note' => ['nullable', 'string']]);
        $this->workflow->step($maintenanceRequest, $step, $request->user(), $data['note'] ?? null, $data['postpone_reason_id'] ?? null);

        return redirect()->route('requests.show', $maintenanceRequest);
    }

    public function note(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        abort_unless($maintenanceRequest->hasTechnician($request->user()), 403);
        $note = $request->validate(['note' => ['nullable', 'string']])['note'] ?? null;
        if ($note !== null && in_array($maintenanceRequest->status, [RequestStatus::Accepted, ...MaintenanceRequest::COMPLETABLE], true)) {
            $this->workflow->comment($maintenanceRequest, $request->user(), $note);
        }

        return redirect()->route('requests.show', $maintenanceRequest);
    }

    public function complete(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        abort_unless($maintenanceRequest->isLeadTechnician($request->user()), 403);
        if (in_array($maintenanceRequest->status, MaintenanceRequest::COMPLETABLE, true)) {
            $this->workflow->completeFromForm($maintenanceRequest, $request->user(), $request->validate(RequestRules::completion()));
        }

        return redirect()->route('requests.show', $maintenanceRequest);
    }
}
