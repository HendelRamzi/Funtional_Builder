<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('revision_id')->constrained('document_revisions')->restrictOnDelete();
            $table->unsignedInteger('save_version');
            $table->uuid('element_id');
            $table->foreign('element_id')->references('id')->on('document_elements')->restrictOnDelete();
            $table->string('operation', 32);
            $table->uuid('previous_version_id')->nullable();
            $table->uuid('new_version_id')->nullable();
            $table->foreign(['previous_version_id', 'element_id'])->references(['id', 'element_id'])->on('document_element_versions')->restrictOnDelete();
            $table->foreign(['new_version_id', 'element_id'])->references(['id', 'element_id'])->on('document_element_versions')->restrictOnDelete();
            $table->json('details')->nullable();
            $table->foreignId('author_id')->constrained('users', indexName: 'revision_change_author_fk')->restrictOnDelete();
            $table->timestamps();
            $table->index(['revision_id', 'save_version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_changes');
    }
};
