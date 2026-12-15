<?php

namespace Database\Seeders;

use App\Modules\ContentConfiguration\Application\SaveEquipment;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Equipment;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use Illuminate\Database\Seeder;

class DocumentBuilderDemoSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->call(ContentConfigurationSeeder::class);
        if (Equipment::where('code', 'VALVE_DEMO')->exists()) {
            return;
        }
        $ids = [];
        foreach (['Condiciones abrir-cerrar', 'Enclavamientos', 'Alarmas'] as $label) {
            $rubric = Rubric::where('label', $label)->first();
            if (! $rubric) {
                throw new \RuntimeException('Rubrique nécessaire à l’exemple absente : '.$label);
            }
            $ids[] = ['rubric_id' => $rubric->id];
        }
        app(SaveEquipment::class)->handle([
            'code' => 'VALVE_DEMO', 'label' => 'Valve simple — exemple', 'section_code' => 'valve',
            'rubric_selection' => $ids,
        ]);
    }
}
