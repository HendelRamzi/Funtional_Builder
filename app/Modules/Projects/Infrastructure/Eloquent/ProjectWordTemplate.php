<?php

namespace App\Modules\Projects\Infrastructure\Eloquent;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['version', 'name', 'client_name', 'reference', 'storage_disk', 'path', 'checksum', 'created_by'])]
class ProjectWordTemplate extends Model {}
