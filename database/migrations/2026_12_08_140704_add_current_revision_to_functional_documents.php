<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Transition documentaire : une table par migration. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('functional_documents', function (Blueprint $table): void {
            $table->unsignedBigInteger('current_published_revision_id')->nullable();
            $table->foreign(['current_published_revision_id', 'id'])->references(['id', 'functional_document_id'])->on('document_revisions')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('functional_documents', function (Blueprint $table): void {
            $table->dropForeign(['current_published_revision_id', 'id']);
            $table->dropColumn('current_published_revision_id');
        });
    }
};
