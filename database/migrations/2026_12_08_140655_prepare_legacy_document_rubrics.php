<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/** Transition documentaire : une table par migration. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('document_rubrics', 'legacy_document_rubrics');
    }

    public function down(): void
    {
        Schema::rename('legacy_document_rubrics', 'document_rubrics');
    }
};
