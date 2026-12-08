<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Transition documentaire : une table par migration. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_exports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('revision_id')->constrained('document_revisions')->restrictOnDelete();
            $table->string('template_version');
            $table->string('renderer_version');
            $table->string('storage_disk');
            $table->string('path');
            $table->string('checksum', 64);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_exports');
    }
};
