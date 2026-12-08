<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Transition documentaire : une table par migration. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_element_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('element_id');
            $table->foreign('element_id')->references('id')->on('document_elements')->restrictOnDelete();
            $table->foreignUuid('definition_version_id')->nullable()->constrained('rubric_definition_versions')->restrictOnDelete();
            $table->unsignedInteger('payload_schema_version')->default(1);
            $table->json('payload');
            $table->string('content_hash', 64);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['id', 'element_id']);
            $table->unique(['element_id', 'content_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_element_versions');
    }
};
