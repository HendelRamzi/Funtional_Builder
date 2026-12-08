<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Transition documentaire : une table par migration. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('revision_elements', function (Blueprint $table): void {
            $table->foreignId('revision_id');
            $table->foreignId('functional_document_id');
            $table->foreign(['revision_id', 'functional_document_id'])->references(['id', 'functional_document_id'])->on('document_revisions')->restrictOnDelete();
            $table->uuid('element_id');
            $table->uuid('element_version_id');
            $table->uuid('parent_element_id')->nullable();
            $table->unsignedInteger('position');
            $table->string('family_key', 32)->nullable();
            $table->string('normalized_tag')->nullable();
            $table->string('rubric_origin_key')->nullable();
            $table->primary(['revision_id', 'element_id']);
            $table->foreign(['element_id', 'functional_document_id'])->references(['id', 'functional_document_id'])->on('document_elements')->restrictOnDelete();
            $table->foreign(['element_version_id', 'element_id'])->references(['id', 'element_id'])->on('document_element_versions')->restrictOnDelete();
            $table->foreign(['revision_id', 'parent_element_id'])->references(['revision_id', 'element_id'])->on('revision_elements')->restrictOnDelete();
            $table->unique(['revision_id', 'family_key']);
            $table->unique(['revision_id', 'normalized_tag']);
            $table->unique(['revision_id', 'parent_element_id', 'rubric_origin_key'], 'revision_rubric_origin_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('revision_elements');
    }
};
