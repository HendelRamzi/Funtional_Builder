<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Transition documentaire : une table par migration. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rubric_definition_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('rubric_id')->nullable()->constrained('rubrics')->nullOnDelete();
            $table->string('source_key');
            $table->unsignedInteger('version_number');
            $table->json('definition');
            $table->string('content_hash', 64);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['source_key', 'content_hash']);
            $table->unique(['source_key', 'version_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rubric_definition_versions');
    }
};
