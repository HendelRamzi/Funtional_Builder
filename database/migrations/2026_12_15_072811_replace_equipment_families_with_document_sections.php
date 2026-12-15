<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['equipments', 'rubric_families'] as $name) {
            if (DB::table($name)->whereNotIn('family_code', DB::table('document_section_types')->select('code'))->exists()) {
                throw new RuntimeException("Des codes de $name ne correspondent à aucune section.");
            }
        }

        Schema::table('equipments', fn (Blueprint $table) => $table->renameColumn('family_code', 'section_code'));
        Schema::table('rubrics', fn (Blueprint $table) => $table->renameColumn('family_scope', 'section_scope'));
        Schema::rename('rubric_families', 'rubric_sections');
        Schema::table('rubric_sections', fn (Blueprint $table) => $table->renameColumn('family_code', 'section_code'));

        foreach (['equipments', 'rubric_sections'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->foreign('section_code')->references('code')->on('document_section_types')->restrictOnDelete());
        }
    }

    public function down(): void
    {
        foreach (['equipments', 'rubric_sections'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropForeign(['section_code']));
            Schema::table($name, fn (Blueprint $table) => $table->renameColumn('section_code', 'family_code'));
        }
        Schema::rename('rubric_sections', 'rubric_families');
        Schema::table('rubrics', fn (Blueprint $table) => $table->renameColumn('section_scope', 'family_scope'));
    }
};
