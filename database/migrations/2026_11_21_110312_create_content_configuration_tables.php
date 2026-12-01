<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Ces équipements sont des modèles configurables, pas des instances documentaires.
        Schema::create('equipments', function (Blueprint $table) {
            $table->id();
            $table->string('code', 100)->unique();
            $table->string('label');
            $table->string('family_code', 32)->index();
            $table->timestamps();
        });

        Schema::create('rubrics', function (Blueprint $table) {
            $table->id();
            $table->string('code', 100)->unique();
            $table->string('label');
            $table->string('family_scope', 16)->default('all');
            $table->json('definition');
            $table->timestamps();
        });

        Schema::create('rubric_families', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rubric_id')->constrained('rubrics')->cascadeOnDelete();
            $table->string('family_code', 32);
            $table->unique(['rubric_id', 'family_code']);
        });

        Schema::create('equipment_rubric', function (Blueprint $table) {
            $table->foreignId('equipment_id')->constrained('equipments')->cascadeOnDelete();
            $table->foreignId('rubric_id')->constrained('rubrics')->restrictOnDelete();
            $table->unsignedInteger('position');
            $table->primary(['equipment_id', 'rubric_id']);
            $table->index(['equipment_id', 'position']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('equipment_rubric');
        Schema::dropIfExists('rubric_families');
        Schema::dropIfExists('rubrics');
        Schema::dropIfExists('equipments');
    }
};
