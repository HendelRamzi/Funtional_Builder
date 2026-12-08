<?php

namespace App\Modules\Requests\Infrastructure\Eloquent;

use App\Models\User;
use Database\Factories\Modules\Requests\Infrastructure\Eloquent\WorkflowRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Requete generique reutilisable par plusieurs domaines. */
#[UseFactory(WorkflowRequestFactory::class)]
#[Fillable(['id', 'type', 'subject_type', 'subject_id', 'requester_id', 'assignee_id', 'status', 'message', 'payload', 'submitted_at', 'decided_by', 'decided_at', 'decision_message'])]
class WorkflowRequest extends Model
{
    use HasFactory;
    use HasUuids;

    protected $table = 'requests';

    protected function casts(): array
    {
        return ['payload' => 'array', 'submitted_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(RequestEvent::class, 'request_id')->orderBy('id');
    }
}
