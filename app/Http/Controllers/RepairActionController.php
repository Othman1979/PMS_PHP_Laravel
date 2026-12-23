<?php

namespace App\Http\Controllers;

use App\Models\RepairAction;

class RepairActionController extends LookupController
{
    protected string $model = RepairAction::class;

    protected string $routePrefix = 'repair-actions';

    protected string $titleKey = 'RepairActions';
}
