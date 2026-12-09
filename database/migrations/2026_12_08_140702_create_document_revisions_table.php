<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('functional_document_id')->constrained()->restrictOnDelete();
            $table->foreignId('base_revision_id')->nullable();
            $table->string('numbering_scheme', 16)->default('alphabetic');
            $table->unsignedInteger('sequence_number')->default(0);
            $table->string('status', 16)->default('draft');
            $table->unsignedInteger('save_version')->default(0);
            $table->json('metadata_snapshot');
            $table->json('initial_reference')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            // NULL leaves published revisions outside the uniqueness rule.
            $table->unsignedBigInteger('open_document_id')->nullable()
                ->virtualAs("CASE WHEN status IN ('draft', 'submitted') THEN functional_document_id END");
            $table->unique('open_document_id', 'one_open_revision');
            $table->unique(['id', 'functional_document_id']);
            $table->unique(['functional_document_id', 'numbering_scheme', 'sequence_number'], 'revision_number_unique');
            $table->foreign(['base_revision_id', 'functional_document_id'], 'revision_base_document_fk')->references(['id', 'functional_document_id'])->on('document_revisions')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_revisions');
    }
};
