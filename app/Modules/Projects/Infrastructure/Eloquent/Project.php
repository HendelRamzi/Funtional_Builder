<?php

namespace App\Modules\Projects\Infrastructure\Eloquent;

use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocument;
use Database\Factories\Modules\Projects\Infrastructure\Eloquent\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Enregistrement du module Projects, distinct du catalogue de configuration. */
#[Fillable(['name', 'code', 'created_by'])]
#[UseFactory(ProjectFactory::class)]
class Project extends Model
{
    use HasFactory;

    protected $table = 'projects';

    protected function casts(): array
    {
        return [];
    }

    public function documents(): HasMany
    {
        return $this->hasMany(FunctionalDocument::class);
    }
}
