<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Transition documentaire : une table par migration. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_elements', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('functional_document_id')->constrained()->restrictOnDelete();
            $table->string('kind', 16);
            $table->foreignId('equipment_type_id')->nullable()->constrained('equipments')->nullOnDelete();
            $table->foreignId('rubric_id')->nullable()->constrained('rubrics')->nullOnDelete();
            $table->string('source_key')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['id', 'functional_document_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_elements');
    }
};
