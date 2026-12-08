<?php

namespace App\Modules\Requests\Infrastructure\Eloquent;

use Database\Factories\Modules\Requests\Infrastructure\Eloquent\RequestEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Historique des decisions distinct du journal documentaire. */
#[UseFactory(RequestEventFactory::class)]
#[Fillable(['request_id', 'event', 'previous_status', 'new_status', 'actor_id', 'comment', 'details'])]
class RequestEvent extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return ['details' => 'array'];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(WorkflowRequest::class, 'request_id');
    }
}
