<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/** Transition documentaire : une table par migration. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('document_comment_threads', 'legacy_document_comment_threads');
    }

    public function down(): void
    {
        Schema::rename('legacy_document_comment_threads', 'document_comment_threads');
    }
};
