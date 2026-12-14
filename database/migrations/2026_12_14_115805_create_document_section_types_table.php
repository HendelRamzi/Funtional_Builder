<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_section_types', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('label')->unique();
            $table->timestamps();
            $table->softDeletes();
        });

        $now = now();
        foreach ([
            'valve' => 'Valves',
            'motor' => 'Moteurs',
            'pid' => 'Controladores',
            'indicator' => 'Indicadores',
            'otros' => 'Otros',
        ] as $code => $label) {
            DB::table('document_section_types')->insert([
                'code' => $code, 'label' => $label, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('document_section_types');
    }
};
