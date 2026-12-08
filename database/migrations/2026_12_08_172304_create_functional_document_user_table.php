<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Socle d'acces additif, sans attribution automatique de droits. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('functional_document_user', function (Blueprint $table): void {
            $table->foreignId('functional_document_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('assigned_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->primary(['functional_document_id', 'user_id']);
            $table->index(['user_id', 'functional_document_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('functional_document_user');
    }
};
