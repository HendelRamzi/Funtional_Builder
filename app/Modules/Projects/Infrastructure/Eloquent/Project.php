<?php

namespace App\Modules\Projects\Infrastructure\Eloquent;

use App\Models\User;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocument;
use Database\Factories\Modules\Projects\Infrastructure\Eloquent\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Enregistrement du module Projects, distinct du catalogue de configuration. */
#[Fillable(['name', 'code', 'created_by', 'project_manager_id', 'lifecycle', 'production_started_at', 'production_started_by'])]
#[UseFactory(ProjectFactory::class)]
class Project extends Model
{
    use HasFactory;

    protected $table = 'projects';

    protected function casts(): array
    {
        return ['production_started_at' => 'datetime'];
    }

    public function documents(): HasMany
    {
        return $this->hasMany(FunctionalDocument::class);
    }

    public function wordTemplates(): HasMany
    {
        return $this->hasMany(ProjectWordTemplate::class);
    }

    public function currentWordTemplate(): HasOne
    {
        return $this->wordTemplates()->one()->ofMany('version', 'max')
            ->whereNull('project_word_templates.detached_at');
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'project_manager_id');
    }
}
