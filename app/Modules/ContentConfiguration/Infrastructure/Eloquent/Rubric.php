<?php

namespace App\Modules\ContentConfiguration\Infrastructure\Eloquent;

use App\Modules\ContentConfiguration\Application\CompileRubricDefinition;
use App\Modules\ContentConfiguration\Domain\EquipmentText;
use App\Modules\ContentConfiguration\Domain\RubricDefinition;
use App\Modules\ContentConfiguration\Domain\SectionScope;
use Database\Factories\ContentConfiguration\RubricFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Une seule définition est partagée par tous les modèles qui utilisent la rubrique. */
#[Fillable(['label', 'section_scope', 'definition'])]
#[UseFactory(RubricFactory::class)]
class Rubric extends Model
{
    /** @use HasFactory<RubricFactory> */
    use HasFactory;

    protected $attributes = ['section_scope' => 'all'];

    protected static function booted(): void
    {
        static::creating(function (Rubric $rubric): void {
            $rubric->position = (int) static::lockCatalogue()->max('position') + 1;
        });

        static::saving(function (Rubric $rubric): void {
            Validator::make($rubric->getAttributes(), [
                'section_scope' => ['required', Rule::enum(SectionScope::class)],
            ])->validate();
            $rubric->definition = ['groups' => $rubric->compiledDefinition()->groups];

            if ($rubric->exists && $rubric->isDirty('section_scope')) {
                foreach ($rubric->equipments()->get() as $equipment) {
                    if (! $rubric->allowsSection($equipment->section_code)) {
                        throw ValidationException::withMessages(['sections' => __('La restriction exclut un équipement déjà associé.')]);
                    }
                }
            }
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['definition' => 'array', 'section_scope' => SectionScope::class, 'position' => 'integer'];
    }

    #[Scope]
    protected function inCatalogueOrder(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }

    /** @return array<int, int> */
    public static function cataloguePositions(): array
    {
        return [EquipmentText::ID => -1] + static::query()->inCatalogueOrder()->pluck('id')->flip()->all();
    }

    /** @return Collection<int, static> */
    public static function lockCatalogue(): Collection
    {
        return static::query()->orderBy('id')->lockForUpdate()->get(['id', 'position']);
    }

    public function sections(): HasMany
    {
        return $this->hasMany(RubricSection::class);
    }

    public function equipments(): BelongsToMany
    {
        return $this->belongsToMany(Equipment::class, 'equipment_rubric')
            ->using(EquipmentRubric::class)->withPivot('position');
    }

    /** Le DTO public ne dépend pas d'Eloquent et peut être transmis à un autre module. */
    public function compiledDefinition(): RubricDefinition
    {
        return app(CompileRubricDefinition::class)->handle([
            'id' => $this->getKey(), 'label' => $this->label,
            'groups' => $this->definition['groups'] ?? [],
        ]);
    }

    public function allowsSection(string $sectionCode): bool
    {
        return $this->section_scope === SectionScope::All
            || $this->sections->contains(fn (RubricSection $allowed): bool => $allowed->section_code === $sectionCode);
    }
}
