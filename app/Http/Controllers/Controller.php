<?php

namespace App\Http\Controllers;

use App\Models\MaintenanceRequest;
use Illuminate\Http\RedirectResponse;

abstract class Controller
{
    /** Back to the request, saying so when someone else changed it first and nothing was done. */
    protected function toRequest(MaintenanceRequest $request, bool $done = true): RedirectResponse
    {
        $redirect = redirect()->route('requests.show', $request);

        if (! $done) {
            return $redirect->with('err', __('Error_StateChanged'))->withInput();
        }

        return $redirect->with('ok', $request->wasChanged('status') ? __('RequestNowIs', ['status' => $request->status->label()]) : __('Saved'));
    }
}
