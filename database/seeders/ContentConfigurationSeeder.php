<?php

namespace Database\Seeders;

use App\Modules\ContentConfiguration\Application\SaveRubric;
use App\Modules\ContentConfiguration\Domain\InitialRubricDefinitions;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ContentConfigurationSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(InitialRubricDefinitions $definitions, SaveRubric $saveRubric): void
    {
        // Un second lancement n'écrase jamais la configuration modifiée par l'administrateur.
        DB::transaction(function () use ($definitions, $saveRubric): void {
            // Ce catalogue initialise une base vide ; les libellés peuvent ensuite changer.
            if (Rubric::query()->exists()) {
                return;
            }
            foreach ($definitions->all() as $definition) {
                $saveRubric->handle($definition);
            }
        });
    }
}
