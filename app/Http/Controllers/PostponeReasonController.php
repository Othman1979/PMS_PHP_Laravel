<?php

namespace App\Http\Controllers;

use App\Models\PostponeReason;

class PostponeReasonController extends LookupController
{
    protected string $model = PostponeReason::class;

    protected string $routePrefix = 'postpone-reasons';

    protected string $titleKey = 'PostponeReasons';
}
