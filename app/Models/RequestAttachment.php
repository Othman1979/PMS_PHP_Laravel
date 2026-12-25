<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['request_id', 'file_url', 'file_name', 'uploaded_by_id'])]
class RequestAttachment extends Model {}
